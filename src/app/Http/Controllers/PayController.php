<?php

namespace App\Http\Controllers;

use App\Exceptions\RuleValidationException;
use App\Http\Controllers\Home\CashierController;
use App\Models\Order;
use App\Service\OrderProcessService;

class PayController extends BaseController
{

    /**
     * 支付网关
     * @var \App\Models\Pay
     */
    protected $payGateway;


    /**
     * 订单
     * @var \App\Models\Order
     */
    protected $order;

    /**
     * 订单服务层
     * @var \App\Service\OrderService
     */
    protected $orderService;

    /**
     * 支付服务层
     * @var \App\Service\PayService
     */
    protected $payService;

    /**
     * 订单处理层.
     * @var OrderProcessService
     */
    protected $orderProcessService;


    public function __construct()
    {
        $this->orderService = app('Service\OrderService');
        $this->payService = app('Service\PayService');
        $this->orderProcessService = app('Service\OrderProcessService');
    }

    /**
     * 订单检测
     *
     * @param string $orderSN
     * @throws RuleValidationException
     *
     * @author    assimon<ashang@utf8.hk>
     * @copyright assimon<ashang@utf8.hk>
     * @link      http://utf8.hk/
     */
    public function checkOrder(string $orderSN)
    {
        // 订单
        $this->order = $this->orderService->detailOrderSN($orderSN);
        if (!$this->order) {
            throw new RuleValidationException(__('dujiaoka.prompt.order_does_not_exist'));
        }
        // 订单过期
        if ($this->order->status == Order::STATUS_EXPIRED) {
            throw new RuleValidationException(__('dujiaoka.prompt.order_is_expired'));
        }
        // 已经支付了
        if ($this->order->status > Order::STATUS_WAIT_PAY) {
            throw new RuleValidationException(__('dujiaoka.prompt.order_already_paid'));
        }
    }

    /**
     * 加载支付网关
     *
     * @param string $orderSN 订单号
     * @param string $payCheck 支付标识
     * @throws RuleValidationException
     *
     * @author    assimon<ashang@utf8.hk>
     * @copyright assimon<ashang@utf8.hk>
     * @link      http://utf8.hk/
     */
    public function loadGateWay(string $orderSN, string $payCheck)
    {
        $this->checkOrder($orderSN);
        // 支付配置
        $this->payGateway = $this->payService->detailByCheck($payCheck);
        if (!$this->payGateway) {
            throw new RuleValidationException(__('dujiaoka.prompt.pay_gateway_does_not_exist'));
        }
        // 临时保存支付方式
        $this->order->pay_id = $this->payGateway->id;
        $this->order->save();
    }

    /**
     * 网关处理.
     *
     * @param string $handle 跳转方法
     * @param string $payway 支付标识
     * @param string $orderSN 订单.
     *
     * @author    assimon<ashang@utf8.hk>
     * @copyright assimon<ashang@utf8.hk>
     * @link      http://utf8.hk/
     */
    public function redirectGateway(string $handle,string $payway, string $orderSN)
    {
        try {
            $this->checkOrder($orderSN);
            $bccomp = bccomp($this->order->actual_price, 0.00, 2);
            // 如果订单金额为0 代表无需支付，直接成功
            if ($bccomp == 0) {
                $this->orderProcessService->completedOrder($this->order->order_sn, 0.00);
                return redirect(url('detail-order-sn', ['orderSN' => $this->order->order_sn]));
            }
            return redirect(url(urldecode($handle), ['payway' => $payway, 'orderSN' => $orderSN]));
        } catch (RuleValidationException $exception) {
            return $this->err($exception->getMessage());
        }

    }

    /**
     * 独立收银台扫码支付渲染纯净收银台扫码页（支持更换支付方式与返回商户），发卡订单保持原主题不变
     *
     * @param string $tpl
     * @param array $data
     * @param string $pageTitle
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    protected function render(string $tpl, $data = [], string $pageTitle = '')
    {
        if (
            $tpl === 'static_pages/qrpay'
            && $this->order
            && (int)$this->order->type === Order::CASHIER_MODE
        ) {
            $payName = $this->payGateway ? (string)$this->payGateway->pay_name : (string)($data['payname'] ?? '');
            return view('common/cashier_qrpay', [
                'order' => $this->order,
                'payName' => $payName,
                'qrCode' => (string)($data['qr_code'] ?? ''),
                'jumpPayUri' => $data['jump_payuri'] ?? null,
                'actualPrice' => $data['actual_price'] ?? (float)$this->order->actual_price,
                'remainSeconds' => CashierController::calculateOrderRemainSeconds($this->order),
                'cashierUrl' => url('cashier/' . $this->order->order_sn),
                'cancelReturnUrl' => CashierController::buildSafeReturnUrl($this->order, 'cancel'),
                'expiredReturnUrl' => CashierController::buildSafeReturnUrl($this->order, 'expired'),
            ]);
        }

        return parent::render($tpl, $data, $pageTitle);
    }

    /**
     * 独立收银台拉起支付失败时退回收银台页提示错误并解锁通道，方便用户改选其他可用支付方式
     *
     * @param string $content
     * @param string $jumpUri
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Http\RedirectResponse|\Illuminate\View\View
     */
    protected function err(string $content, $jumpUri = '')
    {
        if ($this->order && (int)$this->order->type === Order::CASHIER_MODE) {
            CashierController::unlockOrderPay($this->order->order_sn);
            return redirect(url('cashier/' . $this->order->order_sn))->with('cashier_error', $content);
        }

        return parent::err($content, $jumpUri);
    }

}
