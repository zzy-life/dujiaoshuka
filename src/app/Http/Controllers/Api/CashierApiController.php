<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\OrderExpired;
use App\Models\Goods;
use App\Models\Order;
use App\Models\Pay;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * 独立收银台服务端对接 API（按商品实现多应用隔离）
 */
class CashierApiController extends Controller
{
    /**
     * 创建收银单（同应用内相同 out_trade_no 幂等）
     * POST /api/cashier/orders
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function createOrder(Request $request)
    {
        /** @var Goods $app */
        $app = $request->attributes->get('cashier_app');

        $validator = Validator::make($request->all(), [
            'out_trade_no' => ['required', 'string', 'max:128'],
            'title' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'gt:0', 'lte:99999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'return_url' => ['nullable', 'url', 'max:500'],
            'attach' => ['nullable', 'string', 'max:2000'],
            'pay_check' => ['nullable', 'string', 'max:50'],
        ], [
            'out_trade_no.required' => 'out_trade_no 不能为空',
            'title.required' => 'title 不能为空',
            'amount.required' => 'amount 不能为空',
            'amount.gt' => 'amount 必须大于 0',
            'amount.lte' => 'amount 超出允许的最大金额限制',
            'amount.regex' => 'amount 最多保留 2 位小数',
            'return_url.url' => 'return_url 必须是合法的 URL',
        ]);

        if ($validator->fails()) {
            return $this->fail(422, $validator->errors()->first());
        }

        $returnUrl = trim((string)$request->input('return_url', ''));
        if ($returnUrl !== '' && !preg_match('/^https?:\/\//i', $returnUrl)) {
            return $this->fail(422, 'return_url 仅支持 http/https 协议');
        }

        $notifyUrl = trim((string)$app->api_hook);
        if ($notifyUrl === '' || !preg_match('/^https?:\/\//i', $notifyUrl)) {
            return $this->fail(400, '当前应用未配置合法的回调地址(Api Hook)');
        }

        $outTradeNo = trim((string)$request->input('out_trade_no'));
        // 使用精确小数运算格式化金额，避免浮点精度误差
        $amount = bcadd(trim((string)$request->input('amount')), '0', 2);
        // 统一使用后台配置的订单过期时间，确保队列过期与收银台前端倒计时完全一致
        $defaultExpire = (int)dujiaoka_config_get('order_expire_time', 5);
        $expireMinutes = $defaultExpire > 0 ? $defaultExpire : 5;

        // 幂等检查：同一应用下相同外部订单号不重复建单
        $existingOrder = Order::query()
            ->where('goods_id', $app->id)
            ->where('out_trade_no', $outTradeNo)
            ->first();

        if ($existingOrder) {
            if (bccomp((string)$existingOrder->actual_price, $amount, 2) !== 0) {
                return $this->fail(409, '外部订单号已存在且金额不一致');
            }
            return $this->success($this->formatOrderData($existingOrder, $expireMinutes));
        }

        // 若调用方指定了预选支付标识，校验该通道是否可用
        $payId = null;
        $payCheck = trim((string)$request->input('pay_check', ''));
        if ($payCheck !== '') {
            $payGateway = Pay::query()
                ->where('pay_check', $payCheck)
                ->where('is_open', Pay::STATUS_OPEN)
                ->first();
            if (!$payGateway) {
                return $this->fail(422, '指定的支付方式不存在或未启用');
            }
            $payId = $payGateway->id;
        }

        $order = new Order();
        $order->order_sn = strtoupper(Str::random(16));
        $order->out_trade_no = $outTradeNo;
        $order->goods_id = $app->id;
        $order->title = trim((string)$request->input('title'));
        $order->type = Order::CASHIER_MODE;
        $order->goods_price = $amount;
        $order->buy_amount = 1;
        $order->coupon_discount_price = 0;
        $order->wholesale_discount_price = 0;
        $order->total_price = $amount;
        $order->actual_price = $amount;
        $order->search_pwd = '';
        $order->email = '';
        $order->info = '';
        $order->pay_id = $payId;
        $order->buy_ip = (string)$request->getClientIp();
        $order->notify_url = $notifyUrl;
        $order->return_url = $returnUrl !== '' ? $returnUrl : null;
        $order->attach = $request->input('attach');
        $order->status = Order::STATUS_WAIT_PAY;
        $order->notify_status = Order::NOTIFY_STATUS_WAIT;

        try {
            $order->save();
        } catch (QueryException $exception) {
            // 并发重试提交相同 out_trade_no 命中唯一索引冲突时，回查原订单走幂等返回
            $sqlState = (string)($exception->errorInfo[0] ?? $exception->getCode());
            if ($sqlState === '23000') {
                $existingOrder = Order::query()
                    ->where('goods_id', $app->id)
                    ->where('out_trade_no', $outTradeNo)
                    ->first();
                if ($existingOrder) {
                    if (bccomp((string)$existingOrder->actual_price, $amount, 2) !== 0) {
                        return $this->fail(409, '外部订单号已存在且金额不一致');
                    }
                    return $this->success($this->formatOrderData($existingOrder, $expireMinutes));
                }
            }
            throw $exception;
        }

        // 延时队列处理超时未支付订单过期
        OrderExpired::dispatch($order->order_sn)->delay(Carbon::now()->addMinutes($expireMinutes));

        return $this->success($this->formatOrderData($order, $expireMinutes));
    }

    /**
     * 查询收银单状态（仅允许查询本应用创建的订单）
     * GET /api/cashier/orders/{outTradeNo}
     *
     * @param Request $request
     * @param string $outTradeNo
     * @return \Illuminate\Http\JsonResponse
     */
    public function queryOrder(Request $request, string $outTradeNo)
    {
        /** @var Goods $app */
        $app = $request->attributes->get('cashier_app');

        $order = Order::query()
            ->where('goods_id', $app->id)
            ->where('type', Order::CASHIER_MODE)
            ->where('out_trade_no', $outTradeNo)
            ->first();

        if (!$order) {
            return $this->fail(404, '订单不存在');
        }

        $defaultExpire = (int)dujiaoka_config_get('order_expire_time', 5);
        return $this->success($this->formatOrderData($order, $defaultExpire > 0 ? $defaultExpire : 5));
    }

    /**
     * 主动关闭未支付的收银单（防与支付回调并发竞争，加行锁处理）
     * POST /api/cashier/orders/{outTradeNo}/close
     *
     * @param Request $request
     * @param string $outTradeNo
     * @return \Illuminate\Http\JsonResponse
     */
    public function closeOrder(Request $request, string $outTradeNo)
    {
        /** @var Goods $app */
        $app = $request->attributes->get('cashier_app');

        DB::beginTransaction();
        try {
            $order = Order::query()
                ->where('goods_id', $app->id)
                ->where('type', Order::CASHIER_MODE)
                ->where('out_trade_no', $outTradeNo)
                ->lockForUpdate()
                ->first();

            if (!$order) {
                DB::rollBack();
                return $this->fail(404, '订单不存在');
            }

            if ((int)$order->status === Order::STATUS_EXPIRED) {
                // 订单已关闭/过期，按幂等成功返回当前状态
                DB::commit();
            } elseif ((int)$order->status === Order::STATUS_WAIT_PAY) {
                $order->status = Order::STATUS_EXPIRED;
                $order->save();
                DB::commit();
            } else {
                DB::rollBack();
                return $this->fail(409, '订单已支付或当前状态不允许关闭');
            }
        } catch (\Exception $exception) {
            DB::rollBack();
            return $this->fail(500, '关闭订单失败，请稍后重试');
        }

        $defaultExpire = (int)dujiaoka_config_get('order_expire_time', 5);
        return $this->success($this->formatOrderData($order, $defaultExpire > 0 ? $defaultExpire : 5));
    }

    /**
     * 查询当前启用的支付通道列表（仅返回对接所需公开标识）
     * GET /api/cashier/payways
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function payways(Request $request)
    {
        $client = strtolower(trim((string)$request->query('client', 'all')));

        $query = Pay::query()
            ->where('is_open', Pay::STATUS_OPEN)
            ->orderBy('id', 'asc');

        if ($client === 'pc') {
            $query->whereIn('pay_client', [Pay::PAY_CLIENT_PC, Pay::PAY_CLIENT_ALL]);
        } elseif ($client === 'mobile') {
            $query->whereIn('pay_client', [Pay::PAY_CLIENT_MOBILE, Pay::PAY_CLIENT_ALL]);
        }

        $payways = $query->get(['pay_check', 'pay_name', 'pay_method', 'pay_client']);
        $list = [];
        foreach ($payways as $way) {
            $list[] = [
                'pay_check' => (string)$way->pay_check,
                'pay_name' => (string)$way->pay_name,
                'pay_method' => (int)$way->pay_method,
                'pay_client' => (int)$way->pay_client,
            ];
        }

        return $this->success($list);
    }

    /**
     * 格式化对外返回的收银单数据
     *
     * @param Order $order
     * @param int $expireMinutes
     * @return array
     */
    private function formatOrderData(Order $order, int $expireMinutes): array
    {
        $createdAt = $order->created_at ?: Carbon::now();
        $expiredAt = $createdAt->copy()->addMinutes($expireMinutes);

        return [
            'app_id' => (int)$order->goods_id,
            'order_sn' => $order->order_sn,
            'out_trade_no' => $order->out_trade_no,
            'trade_no' => (string)$order->trade_no,
            'title' => $order->title,
            'amount' => number_format((float)$order->actual_price, 2, '.', ''),
            'status' => (int)$order->status,
            'is_paid' => (int)$order->status === Order::STATUS_COMPLETED,
            'notify_status' => (int)$order->notify_status,
            'attach' => $order->attach,
            'cashier_url' => url('cashier/' . $order->order_sn),
            'created_at' => $createdAt->format('Y-m-d H:i:s'),
            'expired_at' => $expiredAt->format('Y-m-d H:i:s'),
        ];
    }

    private function success(array $data)
    {
        return response()->json([
            'code' => 0,
            'msg' => 'ok',
            'data' => $data,
        ]);
    }

    private function fail(int $code, string $msg)
    {
        return response()->json([
            'code' => $code,
            'msg' => $msg,
            'data' => null,
        ], $code >= 400 && $code < 600 ? $code : 400);
    }
}
