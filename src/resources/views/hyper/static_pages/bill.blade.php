@extends('hyper.layouts.default')
@section('content')
<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="page-title-box">
            {{-- 确认订单 --}}
            <h4 class="page-title">{{ __('hyper.bill_title') }}</h4>
        </div>
    </div>
</div>
<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card card-body">
                <div class="mx-auto">
                    {{-- 订单编号 --}}
                <div class="mb-1"><label>{{ __('hyper.bill_order_number') }}：</label><span>{{ $order_sn }}</span></div>
                {{-- 商品名称 --}}
                <div class="mb-1"><label>{{ __('hyper.bill_product_name') }}：</label><span>{{ $title }}</span></div>
                {{-- 商品单价 --}}
                <div class="mb-1"><label>{{ __('hyper.bill_commodity_price') }}：</label><span>{{ $goods_price }}</span></div>
                {{-- 购买数量 --}}
                <div class="mb-1"><label>{{ __('hyper.bill_purchase_quantity') }}：</label><span>x {{ $buy_amount }}</span></div>
                @if(!empty($coupon))
                {{-- 优惠码 --}}
                <div class="mb-1"><label>{{ __('hyper.bill_promo_code') }}：</label><span>{{ $coupon['coupon'] }}</span></div>
                {{-- 优惠金额 --}}
                <div class="mb-1"><label>{{ __('hyper.bill_discounted_price') }}：</label><span>{{ $coupon_discount_price }}</span></div>
                @endif
                {{-- 商品总价 --}}
                <div class="mb-1"><label>{{ __('hyper.bill_actual_payment') }}：</label><span>{{ $actual_price }}</span></div>
                {{-- 电子邮箱 --}}
                <div class="mb-1"><label>{{ __('hyper.bill_email') }}：</label><span>{{ $email }}</span></div>
                @if(!empty($info))
                {{-- 订单资料 --}}
                <div class="mb-1"><label>{{ __('hyper.bill_order_information') }}：</label>
                    <span id="order-info-content">{{ $info  }}</span>
                </div>
                @endif
                {{-- 支付方式 --}}
                <div class="mb-1"><label>{{ __('hyper.bill_payment_method') }}：</label><span>{{ $pay['pay_name'] }}</span></div>
            </div>
            <div class="text-center">
                {{-- 立即支付 --}}
                <a id="pay-now-btn" href="{{ url('pay-gateway', ['handle' => urlencode($pay['pay_handleroute']),'payway' => $pay['pay_check'], 'orderSN' => $order_sn]) }}"
                   class="btn btn-danger">
                    {{ __('hyper.bill_pay_immediately') }}
                </a>
                <div id="order-expired-tip" class="alert alert-warning mt-3 d-none" role="alert">
                    {{ __('hyper.order_pay_timeout') }}
                </div>
            </div>
        </div>
    </div>
</div>


@stop

@section('js')
<script>
    // 仅在已支付且已有发货内容时提示，避免人工代充订单未支付时误弹窗
    var isPaidWithInfo = {{ ($status > \App\Models\Order::STATUS_WAIT_PAY && !empty($info)) ? 'true' : 'false' }};
    if (isPaidWithInfo) {
        $.NotificationApp.send("通知标题","支付成功！请复制激活码！","top-center","rgba(0,0,0,0.2)","success");
    }
    var getting = {
        url:'{{ url('check-order-status', ['orderSN' => $order_sn]) }}',
        dataType:'json',
        success:function(res) {
            if (res.code == 400001) {
                window.clearInterval(timer);
                $.NotificationApp.send("{{ __('hyper.qrpay_notice') }}","{{ __('hyper.order_pay_timeout') }}","top-center","rgba(0,0,0,0.2)","warning");
                $('#pay-now-btn').addClass('disabled').attr('aria-disabled', 'true').attr('href', 'javascript:void(0);');
                $('#order-expired-tip').removeClass('d-none');
            }
            if (res.code == 200) {
                window.clearInterval(timer);
                $.NotificationApp.send("{{ __('hyper.qrpay_notice') }}","{{ __('hyper.payment_successful') }}","top-center","rgba(0,0,0,0.2)","success");
                setTimeout("window.location.href ='{{ url('detail-order-sn', ['orderSN' => $order_sn]) }}'",3000);
            }
        }
    };
    var timer = window.setInterval(function(){$.ajax(getting)},5000);
   
</script>
@stop
