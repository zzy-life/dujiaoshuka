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
    <title>扫码支付 | {{ dujiaoka_config_get('title', '在线支付') }}</title>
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
            padding: 8px 0 18px;
            border-bottom: 1px solid #eef0f3;
            margin-bottom: 18px;
        }
        .payway-tag {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 6px;
            font-size: 12px;
            background: #eff6ff;
            color: #1d4ed8;
            font-weight: 600;
            margin-bottom: 8px;
        }
        .amount-value {
            font-size: 34px;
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
        .qr-wrapper {
            text-align: center;
            padding: 16px 0;
        }
        .qr-box {
            display: inline-block;
            padding: 12px;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            background: #ffffff;
        }
        .qr-box img {
            display: block;
            width: 200px;
            height: 200px;
        }
        .qr-tip {
            margin: 10px 0 0;
            font-size: 13px;
            color: #6b7280;
        }
        .order-meta {
            font-size: 13px;
            margin: 12px 0 18px;
            padding: 10px 12px;
            border-radius: 8px;
            background: #f9fafb;
        }
        .order-meta-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 4px 0;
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
        .btn-primary {
            width: 100%;
            padding: 11px 16px;
            border: none;
            border-radius: 8px;
            background: #2563eb;
            color: #ffffff;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: block;
            text-align: center;
            margin-bottom: 10px;
        }
        .btn-primary:hover {
            background: #1d4ed8;
        }
        .btn-secondary {
            width: 100%;
            padding: 10px 16px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            background: #ffffff;
            color: #374151;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
            display: block;
            text-align: center;
            margin-top: 10px;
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
            <div class="amount-box">
                @if(!empty($payName))
                    <div class="payway-tag">{{ $payName }}</div>
                @endif
                <div class="amount-value">¥ {{ number_format((float)$actualPrice, 2) }}</div>
                <div id="countdown-badge" class="countdown-badge {{ $remainSeconds <= 0 ? 'expired' : '' }}">
                    @if($remainSeconds > 0)
                        请在 <span id="countdown-text">--:--</span> 内完成扫码支付
                    @else
                        订单已过期，请返回业务页面重新下单
                    @endif
                </div>
            </div>

            @if($remainSeconds > 0 && !empty($qrCode))
                <div id="qr-section" class="qr-wrapper">
                    <div class="qr-box">
                        <img src="data:image/png;base64,{!! base64_encode(QrCode::format('png')->size(200)->generate($qrCode)) !!}" alt="支付二维码">
                    </div>
                    <p class="qr-tip">请使用对应支付 App 扫描上方二维码完成付款</p>
                </div>
            @endif

            <div class="order-meta">
                <div class="order-meta-row">
                    <span class="order-meta-label">商品/服务</span>
                    <span class="order-meta-val">{{ $order->title }}</span>
                </div>
                <div class="order-meta-row">
                    <span class="order-meta-label">业务单号</span>
                    <span class="order-meta-val">{{ $order->out_trade_no ?: $order->order_sn }}</span>
                </div>
            </div>

            @if($remainSeconds > 0 && Agent::isMobile() && !empty($jumpPayUri))
                <a id="open-app-btn" class="btn-primary" href="{{ $jumpPayUri }}">打开 App 支付</a>
            @endif

            @if($remainSeconds > 0)
                <a id="switch-payway-btn" class="btn-secondary" href="{{ $cashierUrl }}">更换支付方式</a>
                <button type="button" id="cashier-refresh-btn" class="btn-secondary">我已完成支付，刷新状态</button>
            @endif

            @if($remainSeconds <= 0 && !empty($expiredReturnUrl))
                <a class="btn-primary" href="{{ $expiredReturnUrl }}">返回业务页面</a>
            @elseif($remainSeconds > 0 && !empty($cancelReturnUrl))
                <a id="cashier-return-btn" class="btn-link-muted" href="{{ $cancelReturnUrl }}">取消并返回业务页面</a>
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

@if($remainSeconds > 0)
<script>
    (function () {
        var remain = {{ (int)$remainSeconds }};
        var statusUrl = @json(url('cashier/' . $order->order_sn . '/status'));
        var cashierUrl = @json($cashierUrl);
        var expiredReturnUrl = @json($expiredReturnUrl);
        var countdownText = document.getElementById('countdown-text');
        var countdownBadge = document.getElementById('countdown-badge');
        var qrSection = document.getElementById('qr-section');
        var openAppBtn = document.getElementById('open-app-btn');
        var switchPaywayBtn = document.getElementById('switch-payway-btn');
        var refreshBtn = document.getElementById('cashier-refresh-btn');
        var returnBtn = document.getElementById('cashier-return-btn');

        function formatTime(seconds) {
            var m = Math.floor(seconds / 60);
            var s = seconds % 60;
            return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
        }

        function markExpired() {
            if (countdownBadge) {
                countdownBadge.classList.add('expired');
                countdownBadge.textContent = '订单已过期，请返回业务页面重新下单';
            }
            if (qrSection) {
                qrSection.style.display = 'none';
            }
            if (openAppBtn) {
                openAppBtn.style.display = 'none';
            }
            if (switchPaywayBtn) {
                switchPaywayBtn.style.display = 'none';
            }
            if (refreshBtn) {
                refreshBtn.style.display = 'none';
            }
            if (returnBtn && expiredReturnUrl) {
                returnBtn.href = expiredReturnUrl;
                returnBtn.textContent = '返回业务页面';
                returnBtn.className = 'btn-primary';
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
                        window.location.href = res.return_url || cashierUrl;
                    } else if (res.code === 400001) {
                        window.clearInterval(countdownTimer);
                        window.clearInterval(pollTimer);
                        markExpired();
                    }
                })
                .catch(function () {});
        }

        var pollTimer = window.setInterval(checkStatus, 3000);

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
