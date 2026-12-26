<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', strtolower(app()->getLocale())) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
    <meta name="referrer" content="no-referrer">
    @if(\request()->getScheme() == "https")
        <meta http-equiv="Content-Security-Policy" content="upgrade-insecure-requests">
    @endif
    <title>收银台 | {{ dujiaoka_config_get('title', '在线支付') }}</title>
    <link rel="shortcut icon" href="{{ dujiaoka_config_get('site_favicon') ? picture_ulr(dujiaoka_config_get('site_favicon')) : '/favicon.ico' }}">
    <style>
        * { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            min-height: 100%;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, "PingFang SC", "Microsoft YaHei", sans-serif;
            background: #f4f6f9;
            color: #1f2937;
        }
        .cashier-page {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            padding: 24px 16px;
        }
        .cashier-brand {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-bottom: 20px;
        }
        .cashier-brand img {
            max-height: 36px;
        }
        .cashier-brand-name {
            font-size: 18px;
            font-weight: 600;
            color: #111827;
        }
        .cashier-card {
            width: 100%;
            max-width: 480px;
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 6px 24px rgba(15, 23, 42, 0.08);
            padding: 28px 24px;
            margin: auto 0;
        }
        .amount-box {
            text-align: center;
            padding: 16px 0 20px;
            border-bottom: 1px solid #eef0f3;
            margin-bottom: 18px;
        }
        .amount-label {
            font-size: 13px;
            color: #6b7280;
            margin-bottom: 6px;
        }
        .amount-value {
            font-size: 36px;
            font-weight: 700;
            color: #dc2626;
            letter-spacing: -0.5px;
        }
        .countdown-badge {
            display: inline-block;
            margin-top: 10px;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 13px;
            background: #fef3c7;
            color: #92400e;
        }
        .countdown-badge.expired {
            background: #fee2e2;
            color: #991b1b;
        }
        .order-meta {
            font-size: 14px;
            margin-bottom: 20px;
        }
        .order-meta-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 6px 0;
        }
        .order-meta-label {
            color: #6b7280;
            flex-shrink: 0;
        }
        .order-meta-val {
            color: #111827;
            text-align: right;
            word-break: break-all;
        }
        .section-title {
            font-size: 14px;
            font-weight: 600;
            color: #374151;
            margin: 0 0 12px;
        }
        .payway-list {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-bottom: 20px;
        }
        @media (max-width: 420px) {
            .payway-list {
                grid-template-columns: 1fr;
            }
        }
        .payway-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 12px;
            border: 1.5px solid #e5e7eb;
            border-radius: 8px;
            cursor: pointer;
            transition: border-color 0.15s, background-color 0.15s;
            font-size: 14px;
            user-select: none;
        }
        .payway-item.active {
            border-color: #2563eb;
            background: #eff6ff;
            color: #1d4ed8;
            font-weight: 600;
        }
        .payway-item input {
            margin: 0;
        }
        .btn-primary {
            width: 100%;
            padding: 12px 16px;
            border: none;
            border-radius: 8px;
            background: #2563eb;
            color: #ffffff;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }
        .btn-primary:hover {
            background: #1d4ed8;
        }
        .btn-primary:disabled {
            background: #9ca3af;
            cursor: not-allowed;
        }
        .btn-secondary {
            width: 100%;
            margin-top: 10px;
            padding: 10px 16px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            background: #ffffff;
            color: #374151;
            font-size: 14px;
            cursor: pointer;
            display: block;
            text-align: center;
            text-decoration: none;
        }
        .btn-secondary:hover {
            background: #f9fafb;
        }
        .btn-link-muted {
            display: block;
            width: 100%;
            margin-top: 12px;
            text-align: center;
            font-size: 13px;
            color: #6b7280;
            text-decoration: none;
        }
        .btn-link-muted:hover {
            color: #374151;
            text-decoration: underline;
        }
        .alert-box {
            padding: 12px 14px;
            border-radius: 8px;
            font-size: 14px;
            margin-bottom: 16px;
        }
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
        }
        .alert-info {
            background: #eff6ff;
            color: #1e40af;
        }
        .alert-success {
            background: #dcfce7;
            color: #166534;
            text-align: center;
        }
        .status-box {
            text-align: center;
            padding: 16px 0;
        }
        .status-icon {
            font-size: 42px;
            margin-bottom: 10px;
        }
        .status-title {
            font-size: 20px;
            font-weight: 600;
            margin: 0 0 8px;
        }
        .status-desc {
            font-size: 14px;
            color: #6b7280;
            margin: 0 0 18px;
        }
        .cashier-footer {
            margin-top: 24px;
            font-size: 12px;
            color: #9ca3af;
            text-align: center;
        }
        .cashier-footer a {
            color: #9ca3af;
            text-decoration: none;
        }
    </style>
</head>
<body>
<div class="cashier-page">
    <div style="width: 100%; max-width: 480px; margin: auto 0;">
        <div class="cashier-brand">
            @if(dujiaoka_config_get('img_logo'))
                <img src="{{ picture_ulr(dujiaoka_config_get('img_logo')) }}" alt="">
            @endif
            <span class="cashier-brand-name">{{ dujiaoka_config_get('text_logo') ?: dujiaoka_config_get('title', '安全收银台') }}</span>
        </div>

        <div class="cashier-card">
            @if(!empty($errorMsg))
                <div class="status-box">
                    <div class="status-icon">!</div>
                    <h2 class="status-title">{{ $errorMsg }}</h2>
                    <p class="status-desc">请返回原业务页面重新发起支付。</p>
                </div>
            @elseif((int)$order->status >= \App\Models\Order::STATUS_COMPLETED)
                <div class="status-box">
                    <div class="status-icon" style="color: #16a34a;">✓</div>
                    <h2 class="status-title">支付成功</h2>
                    <p class="status-desc">订单 {{ $order->out_trade_no ?: $order->order_sn }} 已完成支付（¥ {{ number_format((float)$order->actual_price, 2) }}）</p>
                    @if(!empty($returnUrl))
                        <a class="btn-primary" href="{{ $returnUrl }}">立即返回业务页面</a>
                        <p class="status-desc" style="margin-top: 10px; margin-bottom: 0;">页面将在 <span id="redirect-sec">3</span> 秒后自动跳转...</p>
                    @endif
                </div>
            @elseif((int)$order->status === \App\Models\Order::STATUS_EXPIRED || $remainSeconds <= 0)
                <div class="status-box">
                    <div class="status-icon" style="color: #dc2626;">×</div>
                    <h2 class="status-title">订单已过期</h2>
                    <p class="status-desc">订单 {{ $order->out_trade_no ?: $order->order_sn }} 超时未支付，请返回业务页面重新下单。</p>
                    @if(!empty($expiredReturnUrl))
                        <a class="btn-primary" href="{{ $expiredReturnUrl }}">返回业务页面</a>
                    @endif
                </div>
            @else
                @if(!empty($fromReturn))
                    <div class="alert-box alert-info">正在确认支付结果，请稍候片刻，切勿重复付款。</div>
                @endif
                @if(session('cashier_error'))
                    <div class="alert-box alert-error">{{ session('cashier_error') }}</div>
                @endif

                <div class="amount-box">
                    <div class="amount-label">应付金额</div>
                    <div class="amount-value">¥ {{ number_format((float)$order->actual_price, 2) }}</div>
                    <div id="countdown-badge" class="countdown-badge">
                        请在 <span id="countdown-text">--:--</span> 内完成支付
                    </div>
                </div>

                <div class="order-meta">
                    <div class="order-meta-row">
                        <span class="order-meta-label">商品/服务</span>
                        <span class="order-meta-val">{{ $order->title }}</span>
                    </div>
                    <div class="order-meta-row">
                        <span class="order-meta-label">业务单号</span>
                        <span class="order-meta-val">{{ $order->out_trade_no ?: $order->order_sn }}</span>
                    </div>
                    <div class="order-meta-row">
                        <span class="order-meta-label">平台单号</span>
                        <span class="order-meta-val">{{ $order->order_sn }}</span>
                    </div>
                </div>

                @if(empty($payways))
                    <div class="alert-box alert-error">暂无可用支付方式，请联系管理员检查后台支付通道配置。</div>
                @else
                    <form id="cashier-pay-form" action="{{ url('cashier/' . $order->order_sn . '/pay') }}" method="post">
                        {{ csrf_field() }}
                        <p class="section-title">{{ !empty($lockedPayId) ? '当前已锁定支付方式' : '选择支付方式' }}</p>
                        <div class="payway-list">
                            @php
                                // 若预选通道不在当前终端可用列表中，回退选中第一个可用通道，避免提交时未选中报错
                                $paywayIds = array_map('intval', array_column($payways, 'id'));
                                $preferredPayId = (int)($lockedPayId ?: $order->pay_id);
                                if ($preferredPayId > 0 && in_array($preferredPayId, $paywayIds, true)) {
                                    $selectedPayId = $preferredPayId;
                                } else {
                                    $selectedPayId = (int)($payways[0]['id'] ?? 0);
                                }
                            @endphp
                            @foreach($payways as $way)
                                <label class="payway-item {{ (int)$selectedPayId === (int)$way['id'] ? 'active' : '' }}">
                                    <input type="radio"
                                           name="pay_id"
                                           value="{{ $way['id'] }}"
                                           {{ (int)$selectedPayId === (int)$way['id'] ? 'checked' : '' }}>
                                    <span>{{ $way['pay_name'] }}</span>
                                </label>
                            @endforeach
                        </div>
                        <button type="submit" id="cashier-submit-btn" class="btn-primary">{{ !empty($lockedPayId) ? '继续支付' : '立即支付' }}</button>
                    </form>
                    <button type="button" id="cashier-refresh-btn" class="btn-secondary">我已完成支付，刷新状态</button>
                    @if(!empty($cancelReturnUrl))
                        <a id="cashier-return-btn" class="btn-link-muted" href="{{ $cancelReturnUrl }}">取消并返回业务页面</a>
                    @endif
                @endif
            @endif
        </div>
    </div>

    @if(dujiaoka_config_get('icp_number'))
        <footer class="cashier-footer">
            <a href="{{ dujiaoka_config_get('icp_link') ?: 'https://beian.miit.gov.cn/' }}" target="_blank" rel="noopener noreferrer">
                {{ dujiaoka_config_get('icp_number') }}
            </a>
        </footer>
    @endif
</div>

@if(!empty($order) && (int)$order->status >= \App\Models\Order::STATUS_COMPLETED && !empty($returnUrl))
<script>
    (function () {
        var sec = 3;
        var el = document.getElementById('redirect-sec');
        var timer = window.setInterval(function () {
            sec -= 1;
            if (el) {
                el.textContent = String(sec > 0 ? sec : 0);
            }
            if (sec <= 0) {
                window.clearInterval(timer);
                window.location.href = @json($returnUrl);
            }
        }, 1000);
    })();
</script>
@elseif(!empty($order) && (int)$order->status === \App\Models\Order::STATUS_WAIT_PAY && $remainSeconds > 0)
<script>
    (function () {
        var remain = {{ (int)$remainSeconds }};
        var statusUrl = @json(url('cashier/' . $order->order_sn . '/status'));
        var expiredReturnUrl = @json($expiredReturnUrl);
        var countdownText = document.getElementById('countdown-text');
        var countdownBadge = document.getElementById('countdown-badge');
        var submitBtn = document.getElementById('cashier-submit-btn');
        var refreshBtn = document.getElementById('cashier-refresh-btn');
        var returnBtn = document.getElementById('cashier-return-btn');

        // 切换支付方式高亮
        var items = document.querySelectorAll('.payway-item');
        items.forEach(function (item) {
            item.addEventListener('click', function () {
                items.forEach(function (el) { el.classList.remove('active'); });
                item.classList.add('active');
            });
        });

        function formatTime(seconds) {
            var m = Math.floor(seconds / 60);
            var s = seconds % 60;
            return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
        }

        function markExpired() {
            if (countdownBadge) {
                countdownBadge.classList.add('expired');
                countdownBadge.textContent = '订单已过期，请返回业务页面重新发起支付';
            }
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = '订单已过期';
            }
            if (returnBtn && expiredReturnUrl) {
                returnBtn.href = expiredReturnUrl;
                returnBtn.textContent = '返回业务页面';
                returnBtn.className = 'btn-secondary';
            }
        }

        if (countdownText) {
            countdownText.textContent = formatTime(remain);
        }

        var countdownTimer = window.setInterval(function () {
            remain -= 1;
            if (remain <= 0) {
                window.clearInterval(countdownTimer);
                window.clearInterval(pollTimer);
                markExpired();
                return;
            }
            if (countdownText) {
                countdownText.textContent = formatTime(remain);
            }
        }, 1000);

        function checkStatus() {
            fetch(statusUrl, { credentials: 'same-origin' })
                .then(function (resp) { return resp.json(); })
                .then(function (res) {
                    if (res.code === 200) {
                        window.clearInterval(countdownTimer);
                        window.clearInterval(pollTimer);
                        if (res.return_url) {
                            window.location.href = res.return_url;
                        } else {
                            window.location.reload();
                        }
                    } else if (res.code === 400001) {
                        window.clearInterval(countdownTimer);
                        window.clearInterval(pollTimer);
                        markExpired();
                    }
                })
                .catch(function () {});
        }

        var pollTimer = window.setInterval(checkStatus, 3000);
        @if(!empty($fromReturn))
        // 从支付渠道同步回跳时立即主动查单一次，缩短等待延迟
        checkStatus();
        @endif

        if (refreshBtn) {
            refreshBtn.addEventListener('click', function () {
                checkStatus();
            });
        }
    })();
</script>
@endif
</body>
</html>
