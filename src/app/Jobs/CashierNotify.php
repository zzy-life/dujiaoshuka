<?php

namespace App\Jobs;

use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * 独立收银台支付成功异步回调任务（带 HMAC-SHA256 签名与指数退避重试）
 */
class CashierNotify implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * 最大尝试次数（首次 + 4 次重试）
     *
     * @var int
     */
    public $tries = 5;

    /**
     * 单次任务超时时间（秒）
     *
     * @var int
     */
    public $timeout = 20;

    /**
     * 订单号
     *
     * @var string
     */
    private $orderSN;

    /**
     * 重试退避延迟秒数表
     *
     * @var array
     */
    private $retryDelays = [10, 30, 120, 600];

    public function __construct(string $orderSN)
    {
        $this->orderSN = $orderSN;
    }

    public function handle()
    {
        $order = Order::query()
            ->with('goods')
            ->where('order_sn', $this->orderSN)
            ->first();

        if (!$order) {
            return;
        }
        if ((int)$order->type !== Order::CASHIER_MODE) {
            return;
        }
        if ((int)$order->status !== Order::STATUS_COMPLETED) {
            return;
        }

        $goods = $order->goods;
        // 优先使用建单时锁定的 notify_url，兼容老数据回退读取商品 api_hook
        $notifyUrl = trim((string)($order->notify_url ?: ($goods ? $goods->api_hook : '')));
        $apiSecret = $goods ? trim((string)$goods->api_secret) : '';

        if (empty($notifyUrl) || !preg_match('/^https?:\/\//i', $notifyUrl)) {
            Log::warning('收银台订单缺少合法的异步回调地址', [
                'order_sn' => $order->order_sn,
                'goods_id' => $order->goods_id,
            ]);
            return;
        }
        if ($apiSecret === '') {
            Log::warning('收银台订单所属应用缺少签名密钥，已终止回调', [
                'order_sn' => $order->order_sn,
                'goods_id' => $order->goods_id,
            ]);
            return;
        }

        $payload = [
            'event' => 'order.paid',
            'app_id' => (int)$order->goods_id,
            'order_sn' => $order->order_sn,
            'out_trade_no' => $order->out_trade_no,
            'trade_no' => (string)$order->trade_no,
            'title' => $order->title,
            'amount' => number_format((float)$order->actual_price, 2, '.', ''),
            'status' => 'paid',
            'attach' => $order->attach,
            'paid_at' => $order->updated_at ? $order->updated_at->format('Y-m-d H:i:s') : date('Y-m-d H:i:s'),
        ];

        $rawBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string)time();
        $nonce = Str::random(16);
        $signContent = $timestamp . "\n" . $nonce . "\n" . $rawBody;
        $signature = hash_hmac('sha256', $signContent, $apiSecret);

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'X-App-Id: ' . (int)$order->goods_id,
            'X-Timestamp: ' . $timestamp,
            'X-Nonce: ' . $nonce,
            'X-Signature: ' . $signature,
        ];

        $result = $this->postJson($notifyUrl, $rawBody, $headers);
        $isSuccess = $this->isNotifyAccepted($result['http_code'], $result['body']);

        if ($isSuccess) {
            // 使用查询构造器直写回调状态，避免刷新 orders.updated_at 导致重发回调时 paid_at 漂移
            DB::table('orders')->where('id', $order->id)->update([
                'notify_status' => Order::NOTIFY_STATUS_SUCCESS,
                'notified_at' => Carbon::now(),
            ]);
            return;
        }

        DB::table('orders')->where('id', $order->id)->update([
            'notify_status' => Order::NOTIFY_STATUS_FAIL,
            'notified_at' => Carbon::now(),
        ]);

        Log::warning('收银台异步回调失败', [
            'order_sn' => $order->order_sn,
            'out_trade_no' => $order->out_trade_no,
            'notify_url' => $notifyUrl,
            'attempt' => $this->attempts(),
            'http_code' => $result['http_code'],
            'error' => $result['error'],
            'response_body' => mb_substr((string)$result['body'], 0, 300),
        ]);

        // 未达到最大重试次数时，按退避阶梯重新放回队列
        $attempt = $this->attempts();
        if ($attempt < $this->tries) {
            $delayIndex = min($attempt - 1, count($this->retryDelays) - 1);
            $this->release($this->retryDelays[$delayIndex]);
        }
    }

    /**
     * 发送 HTTP POST JSON 请求
     *
     * @param string $url
     * @param string $rawBody
     * @param array $headers
     * @return array
     */
    private function postJson(string $url, string $rawBody, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $rawBody);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $body = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        return [
            'http_code' => $httpCode,
            'body' => $body === false ? '' : $body,
            'error' => $error,
        ];
    }

    /**
     * 判断上游应用是否确认接收回调
     * 约定：HTTP 2xx 且返回文本 "success"（不区分大小写）或 JSON {"code": 0}
     *
     * @param int $httpCode
     * @param string $body
     * @return bool
     */
    private function isNotifyAccepted(int $httpCode, string $body): bool
    {
        if ($httpCode < 200 || $httpCode >= 300) {
            return false;
        }

        $trimmed = trim($body);
        if (strcasecmp($trimmed, 'success') === 0) {
            return true;
        }

        $decoded = json_decode($trimmed, true);
        if (is_array($decoded) && array_key_exists('code', $decoded) && (int)$decoded['code'] === 0) {
            return true;
        }

        return false;
    }
}
