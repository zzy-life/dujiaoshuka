<?php

namespace App\Admin\Actions\Post;

use App\Jobs\CashierNotify;
use App\Models\Order;
use Dcat\Admin\Grid\RowAction;
use Illuminate\Http\Request;

/**
 * 后台手动重发独立收银台支付成功回调
 */
class ResendCashierNotify extends RowAction
{
    public function title()
    {
        return admin_trans('order.fields.resend_notify');
    }

    public function handle(Request $request)
    {
        $orderId = $this->getKey();
        $order = Order::query()->find($orderId);

        if (!$order) {
            return $this->response()->error('订单不存在');
        }
        if ((int)$order->type !== Order::CASHIER_MODE) {
            return $this->response()->error('仅独立收银台订单支持重发回调');
        }
        if ((int)$order->status !== Order::STATUS_COMPLETED) {
            return $this->response()->error('仅已完成支付的订单支持重发回调');
        }

        // 派发异步回调队列，立即尝试重新通知上游应用
        CashierNotify::dispatch($order->order_sn);

        return $this->response()->success('已加入重发回调队列，请稍后刷新查看回调状态')->refresh();
    }

    public function confirm()
    {
        return ['确定要重新发送该笔收银台订单的支付成功回调吗？'];
    }
}
