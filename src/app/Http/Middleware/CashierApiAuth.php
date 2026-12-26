<?php

namespace App\Http\Middleware;

use App\Models\Goods;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * 独立收银台 API 签名鉴权中间件
 *
 * 按商品实现多应用隔离：
 * - X-App-Id 对应 goods.id（商品类型须为独立收银台且已上架）
 * - X-Timestamp 为 Unix 秒级时间戳（允许 ±300 秒偏差）
 * - X-Nonce 为至少 8 位的随机串
 * - X-Signature 为 HMAC-SHA256("{timestamp}\n{nonce}\n{raw_body}", goods.api_secret)
 */
class CashierApiAuth
{
    /**
     * 允许的时间戳最大偏差（秒）
     */
    const MAX_TIMESTAMP_DRIFT = 300;

    public function handle($request, Closure $next)
    {
        $appId = trim((string)$request->header('X-App-Id', ''));
        $timestamp = trim((string)$request->header('X-Timestamp', ''));
        $nonce = trim((string)$request->header('X-Nonce', ''));
        $signature = trim((string)$request->header('X-Signature', ''));

        if ($appId === '' || !ctype_digit($appId)) {
            return $this->unauthorized('缺少或非法的 X-App-Id');
        }
        if ($timestamp === '' || !ctype_digit($timestamp)) {
            return $this->unauthorized('缺少或非法的 X-Timestamp');
        }
        if (strlen($nonce) < 8 || strlen($nonce) > 64) {
            return $this->unauthorized('X-Nonce 长度须在 8 到 64 位之间');
        }
        if ($signature === '') {
            return $this->unauthorized('缺少 X-Signature');
        }

        if (abs(time() - (int)$timestamp) > self::MAX_TIMESTAMP_DRIFT) {
            return $this->unauthorized('请求时间戳已过期');
        }

        $app = Goods::query()
            ->where('id', (int)$appId)
            ->where('type', Goods::CASHIER_MODE)
            ->where('is_open', Goods::STATUS_OPEN)
            ->first();

        if (!$app) {
            return $this->unauthorized('应用不存在或已停用');
        }

        $secret = trim((string)$app->api_secret);
        if ($secret === '') {
            return $this->unauthorized('该应用未配置签名密钥');
        }

        $rawBody = (string)$request->getContent();
        $signContent = $timestamp . "\n" . $nonce . "\n" . $rawBody;
        $expectedSignature = hash_hmac('sha256', $signContent, $secret);

        if (!hash_equals($expectedSignature, strtolower($signature))) {
            return $this->unauthorized('签名校验失败');
        }

        // 验签通过后再记录 X-Nonce 防重放，TTL 覆盖整个 ±300 秒时间戳有效窗口（600 秒）
        $nonceCacheKey = 'cashier_api_nonce:' . $app->id . ':' . hash('sha256', $nonce);
        if (!Cache::add($nonceCacheKey, 1, self::MAX_TIMESTAMP_DRIFT * 2)) {
            return $this->unauthorized('请求已重复，请更换 X-Nonce');
        }

        // 将鉴权通过的应用（商品）挂载到当前请求，供后续控制器复用
        $request->attributes->set('cashier_app', $app);

        return $next($request);
    }

    private function unauthorized(string $msg)
    {
        return response()->json([
            'code' => 401,
            'msg' => $msg,
            'data' => null,
        ], 401);
    }
}
