<?php

namespace App\Http\Controllers\Home;

use App\Http\Controllers\BaseController;
use App\Models\Order;
use App\Models\Pay;
use Carbon\Carbon;
use Illuminate\Http\Request;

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
    public function show(string $orderSN)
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

        return view('common/cashier', [
            'order' => $order,
            'errorMsg' => null,
            'payways' => $payways,
            'remainSeconds' => $remainSeconds,
            'returnUrl' => $returnUrl,
            'cancelReturnUrl' => $cancelReturnUrl,
            'expiredReturnUrl' => $expiredReturnUrl,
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

        $payGateway = $this->payService->detail($payId);
        if (!$payGateway) {
            return redirect(url('cashier/' . $orderSN))->with('cashier_error', '所选支付方式不可用');
        }

        // 更新订单选中的支付通道后，复用现有统一支付网关跳转
        $order->pay_id = $payGateway->id;
        $order->save();

        return redirect(url('pay-gateway', [
            'handle' => urlencode($payGateway->pay_handleroute),
            'payway' => $payGateway->pay_check,
            'orderSN' => $order->order_sn,
        ]));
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
