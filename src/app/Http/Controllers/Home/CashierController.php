<?php

namespace App\Http\Controllers\Home;

use App\Http\Controllers\BaseController;
use App\Models\Order;
use App\Models\Pay;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * 独立收银台前台控制器（与发卡商城页彻底隔离）
 */
class CashierController extends BaseController
{
    /**
     * 订单服务层
     * @var \App\Service\OrderService
     */
    private $orderService;

    /**
     * 支付服务层
     * @var \App\Service\PayService
     */
    private $payService;

    public function __construct()
    {
        $this->orderService = app('Service\OrderService');
        $this->payService = app('Service\PayService');
    }

    /**
     * 展示独立收银台页面
     * GET /cashier/{orderSN}
     *
     * @param string $orderSN
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function show(Request $request, string $orderSN)
    {
        $order = $this->orderService->detailOrderSN($orderSN);
        if (!$order || (int)$order->type !== Order::CASHIER_MODE) {
            return view('common/cashier', [
                'order' => null,
                'errorMsg' => '收银台订单不存在',
                'payways' => [],
                'remainSeconds' => 0,
                'returnUrl' => null,
                'cancelReturnUrl' => null,
                'expiredReturnUrl' => null,
                'fromReturn' => false,
                'lockedPayId' => null,
            ]);
        }

        // 加载当前终端可用的支付通道（PC / 移动端自动适配）
        $client = Pay::PAY_CLIENT_PC;
        if (app('Jenssegers\Agent')->isMobile()) {
            $client = Pay::PAY_CLIENT_MOBILE;
        }
        $payways = $this->payService->pays($client) ?: [];

        $remainSeconds = self::calculateOrderRemainSeconds($order);
        $returnUrl = self::buildSafeReturnUrl($order, 'paid');
        $cancelReturnUrl = self::buildSafeReturnUrl($order, 'cancel');
        $expiredReturnUrl = self::buildSafeReturnUrl($order, 'expired');
        $fromReturn = $request->query('from') === 'return';
        $lockedPayId = self::getLockedPayId($order->order_sn);

        // 若该订单已锁定支付通道，仅保留已锁定通道防止浏览器回退改换通道导致旧码付款掉单
        if ($lockedPayId !== null) {
            $matchedPayways = [];
            foreach ($payways as $way) {
                if ((int)$way['id'] === $lockedPayId) {
                    $matchedPayways[] = $way;
                    break;
                }
            }
            if (!empty($matchedPayways)) {
                $payways = $matchedPayways;
            } else {
                $lockedGateway = $this->payService->detail($lockedPayId);
                if ($lockedGateway) {
                    $payways = [$lockedGateway->toArray()];
                }
            }
        }

        return view('common/cashier', [
            'order' => $order,
            'errorMsg' => null,
            'payways' => $payways,
            'remainSeconds' => $remainSeconds,
            'returnUrl' => $returnUrl,
            'cancelReturnUrl' => $cancelReturnUrl,
            'expiredReturnUrl' => $expiredReturnUrl,
            'fromReturn' => $fromReturn,
            'lockedPayId' => $lockedPayId,
        ]);
    }

    /**
     * 选择支付方式并发起支付
     * POST /cashier/{orderSN}/pay
     *
     * @param Request $request
     * @param string $orderSN
     * @return \Illuminate\Http\RedirectResponse
     */
    public function pay(Request $request, string $orderSN)
    {
        $order = $this->orderService->detailOrderSN($orderSN);
        if (!$order || (int)$order->type !== Order::CASHIER_MODE) {
            return redirect(url('cashier/' . $orderSN))->with('cashier_error', '订单不存在');
        }

        if ((int)$order->status === Order::STATUS_COMPLETED) {
            return redirect(url('cashier/' . $orderSN));
        }

        if ((int)$order->status === Order::STATUS_EXPIRED || $this->calculateRemainSeconds($order) <= 0) {
            return redirect(url('cashier/' . $orderSN))->with('cashier_error', '订单已过期，请重新发起支付');
        }

        $payId = (int)$request->input('pay_id', 0);
        if ($payId <= 0) {
            return redirect(url('cashier/' . $orderSN))->with('cashier_error', '请选择支付方式');
        }

        // 已拉起过支付的订单锁定原支付通道，禁止中途切换以免旧通道延迟回调验签失败
        $lockedPayId = self::getLockedPayId($order->order_sn);
        if ($lockedPayId !== null && $lockedPayId !== $payId) {
            return redirect(url('cashier/' . $orderSN))->with('cashier_error', '当前订单已发起支付，暂不支持更换支付方式，请继续使用原支付方式或重新下单');
        }

        $payGateway = $this->payService->detail($payId);
        if (!$payGateway) {
            return redirect(url('cashier/' . $orderSN))->with('cashier_error', '所选支付方式不可用');
        }

        // 锁定本次支付通道后，复用现有统一支付网关跳转
        $order->pay_id = $payGateway->id;
        $order->save();
        self::lockOrderPay($order->order_sn, (int)$payGateway->id, self::calculateOrderRemainSeconds($order));

        return redirect(url('pay-gateway', [
            'handle' => urlencode($payGateway->pay_handleroute),
            'payway' => $payGateway->pay_check,
            'orderSN' => $order->order_sn,
        ]));
    }

    /**
     * 锁定订单已发起支付的通道 ID（缓存时长覆盖剩余有效期）
     *
     * @param string $orderSN
     * @param int $payId
     * @param int $remainSeconds
     * @return void
     */
    public static function lockOrderPay(string $orderSN, int $payId, int $remainSeconds): void
    {
        $ttl = $remainSeconds > 0 ? $remainSeconds + 60 : 360;
        Cache::put('cashier_pay_locked:' . $orderSN, $payId, $ttl);
    }

    /**
     * 获取订单已锁定的支付通道 ID（未锁定返回 null）
     *
     * @param string $orderSN
     * @return int|null
     */
    public static function getLockedPayId(string $orderSN): ?int
    {
        $locked = Cache::get('cashier_pay_locked:' . $orderSN);
        return $locked ? (int)$locked : null;
    }

    /**
     * 通道拉起失败时解除支付方式锁定，允许用户改选其他可用通道
     *
     * @param string $orderSN
     * @return void
     */
    public static function unlockOrderPay(string $orderSN): void
    {
        Cache::forget('cashier_pay_locked:' . $orderSN);
    }

    /**
     * 轮询收银单支付状态
     * GET /cashier/{orderSN}/status
     *
     * @param string $orderSN
     * @return \Illuminate\Http\JsonResponse
     */
    public function status(string $orderSN)
    {
        $order = $this->orderService->detailOrderSN($orderSN);
        if (!$order || (int)$order->type !== Order::CASHIER_MODE) {
            return response()->json([
                'code' => 404,
                'status' => 'not_found',
                'return_url' => null,
            ]);
        }

        if ((int)$order->status >= Order::STATUS_COMPLETED) {
            return response()->json([
                'code' => 200,
                'status' => 'paid',
                'return_url' => $this->buildReturnUrl($order),
            ]);
        }

        if ((int)$order->status === Order::STATUS_EXPIRED || self::calculateOrderRemainSeconds($order) <= 0) {
            return response()->json([
                'code' => 400001,
                'status' => 'expired',
                'return_url' => self::buildSafeReturnUrl($order, 'expired'),
            ]);
        }

        return response()->json([
            'code' => 400000,
            'status' => 'wait_pay',
            'remain_seconds' => self::calculateOrderRemainSeconds($order),
            'return_url' => null,
        ]);
    }

    /**
     * 计算收银单剩余可支付秒数（供收银台页与扫码页共用，保证倒计时一致）
     *
     * @param Order $order
     * @return int
     */
    public static function calculateOrderRemainSeconds(Order $order): int
    {
        if ((int)$order->status !== Order::STATUS_WAIT_PAY) {
            return 0;
        }
        $expireMinutes = (int)dujiaoka_config_get('order_expire_time', 5);
        if ($expireMinutes <= 0) {
            $expireMinutes = 5;
        }
        $createdAt = $order->created_at ?: Carbon::now();
        $expireAt = $createdAt->copy()->addMinutes($expireMinutes);
        $diff = $expireAt->timestamp - time();
        return $diff > 0 ? $diff : 0;
    }

    private function calculateRemainSeconds(Order $order): int
    {
        return self::calculateOrderRemainSeconds($order);
    }

    /**
     * 构造带订单参数的上游回跳 URL（仅允许 http/https）
     *
     * @param Order $order
     * @param string $status paid | cancel | expired
     * @return string|null
     */
    public static function buildSafeReturnUrl(Order $order, string $status = 'paid'): ?string
    {
        $rawUrl = trim((string)$order->return_url);
        if ($rawUrl === '' || !preg_match('/^https?:\/\//i', $rawUrl)) {
            return null;
        }

        $query = http_build_query([
            'order_sn' => $order->order_sn,
            'out_trade_no' => $order->out_trade_no,
            'status' => $status,
        ]);

        $separator = strpos($rawUrl, '?') === false ? '?' : '&';
        return $rawUrl . $separator . $query;
    }

    private function buildReturnUrl(Order $order): ?string
    {
        return self::buildSafeReturnUrl($order);
    }
}
