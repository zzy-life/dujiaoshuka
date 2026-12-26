<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', strtolower(app()->getLocale())) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
    <meta name="referrer" content="no-referrer">
    <title>{{ dujiaoka_config_get('title', '站点维护中') }}</title>
    <link rel="shortcut icon" href="{{ dujiaoka_config_get('site_favicon') ? picture_ulr(dujiaoka_config_get('site_favicon')) : '/favicon.ico' }}">
    <style>
        html, body {
            height: 100%;
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: #f8f9fa;
            color: #212529;
        }
        .placeholder-wrapper {
            min-height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            align-items: center;
            padding: 24px;
            box-sizing: border-box;
        }
        .placeholder-main {
            margin: auto 0;
            text-align: center;
        }
        .placeholder-logo {
            max-height: 56px;
            margin-bottom: 18px;
        }
        .placeholder-title {
            font-size: 28px;
            font-weight: 600;
            margin: 0;
        }
        .placeholder-footer {
            font-size: 13px;
            color: #6c757d;
            text-align: center;
            padding-bottom: 8px;
        }
        .placeholder-footer a {
            color: #6c757d;
            text-decoration: none;
        }
        .placeholder-footer a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
<div class="placeholder-wrapper">
    <main class="placeholder-main">
        @if(dujiaoka_config_get('img_logo'))
            <img class="placeholder-logo" src="{{ picture_ulr(dujiaoka_config_get('img_logo')) }}" alt="{{ dujiaoka_config_get('text_logo', '') }}">
        @endif
        <h1 class="placeholder-title">{{ dujiaoka_config_get('home_notice') ?: '网站建设中' }}</h1>
    </main>
    @if(dujiaoka_config_get('icp_number'))
        <footer class="placeholder-footer">
            <a href="{{ dujiaoka_config_get('icp_link') ?: 'https://beian.miit.gov.cn/' }}" target="_blank" rel="noopener noreferrer">
                {{ dujiaoka_config_get('icp_number') }}
            </a>
        </footer>
    @endif
</div>
</body>
</html>
