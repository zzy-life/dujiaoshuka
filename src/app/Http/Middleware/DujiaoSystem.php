<?php

namespace App\Http\Middleware;

use Closure;

class DujiaoSystem
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        // 仅访问后台路径时按需覆写 Dcat Admin 配置，避免对前台/轮询/API 请求做无效开销
        $adminPrefix = trim((string)config('admin.route.prefix', 'admin'), '/');
        $isAdminRequest = $adminPrefix !== '' && ($request->is($adminPrefix) || $request->is($adminPrefix . '/*'));

        if ($isAdminRequest) {
            $adminOverrides = [];

            // 检测 https，保持后台资源与表单跳转使用 https
            if ($request->getScheme() == 'https') {
                $adminOverrides['https'] = true;
            }

            // 已安装站点同步后台名称与 Logo 到系统设置，避免 config/admin.php 硬编码
            if (file_exists(base_path('install.lock'))) {
                $siteTitle = dujiaoka_config_get('title');
                $textLogo = dujiaoka_config_get('text_logo');
                $imgLogo = dujiaoka_config_get('img_logo');

                if (!empty($siteTitle)) {
                    $adminOverrides['name'] = $siteTitle;
                    $adminOverrides['title'] = $siteTitle . ' - 后台管理';
                }

                // 后台侧边栏 Logo 优先使用系统设置中的图片 Logo 与文字 Logo
                if (!empty($imgLogo) || !empty($textLogo)) {
                    $logoImgUrl = !empty($imgLogo)
                        ? picture_ulr($imgLogo)
                        : '/vendor/dujiaoka-admin/images/logo.jpg';
                    $logoText = !empty($textLogo) ? e($textLogo) : e($siteTitle ?: '后台管理');
                    $safeImgUrl = e($logoImgUrl);

                    $adminOverrides['logo'] = '<img src="' . $safeImgUrl . '" width="35"> &nbsp;' . $logoText;
                    $adminOverrides['logo-mini'] = '<img src="' . $safeImgUrl . '">';
                }
            }

            if (!empty($adminOverrides)) {
                config([
                    'admin' => array_merge(config('admin'), $adminOverrides)
                ]);
            }
        }

        $response = $next($request);

        // 全站禁止搜索引擎索引、归档与摘要，同时阻止 Referer 泄漏敏感订单链接
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet, noimageindex');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        // 交易、收银台、查单与支付路由禁止任何中间层或浏览器缓存
        if ($this->shouldDisableCache($request)) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }

    /**
     * 判断当前请求是否属于敏感交易/查单路径（需要禁用缓存）
     *
     * @param \Illuminate\Http\Request $request
     * @return bool
     */
    private function shouldDisableCache($request): bool
    {
        $noCachePatterns = [
            'buy/*',
            'create-order',
            'bill/*',
            'cashier/*',
            'detail-order-sn/*',
            'order-search',
            'check-order-status/*',
            'search-order-by-*',
            'pay-gateway/*',
            'pay/*',
            'api/cashier/*',
        ];

        foreach ($noCachePatterns as $pattern) {
            if ($request->is($pattern)) {
                return true;
            }
        }

        return false;
    }
}
