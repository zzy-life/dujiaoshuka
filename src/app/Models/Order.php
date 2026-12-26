<?php

namespace App\Models;

use App\Events\OrderUpdated;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends BaseModel
{

    use SoftDeletes;

    protected $table = 'orders';

    /**
     * 待支付
     */
    const STATUS_WAIT_PAY = 1;

    /**
     * 待处理
     */
    const STATUS_PENDING = 2;

    /**
     * 处理中
     */
    const STATUS_PROCESSING = 3;

    /**
     * 已完成
     */
    const STATUS_COMPLETED = 4;

    /**
     * 失败
     */
    const STATUS_FAILURE = 5;

    /**
     * 过期
     */
    const STATUS_EXPIRED = -1;

    /**
     * 异常
     */
    const STATUS_ABNORMAL = 6;

    /**
     * 优惠券未回退
     */
    const COUPON_BACK_WAIT = 0;

    /**
     * 优惠券已回退
     */
    const COUPON_BACK_OK = 1;

    /**
     * 收银台异步回调状态：未通知
     */
    const NOTIFY_STATUS_WAIT = 0;

    /**
     * 收银台异步回调状态：通知成功
     */
    const NOTIFY_STATUS_SUCCESS = 1;

    /**
     * 收银台异步回调状态：通知失败
     */
    const NOTIFY_STATUS_FAIL = 2;

    protected $dispatchesEvents = [
        'updated' => OrderUpdated::class
    ];


    /**
     * 状态映射（全部状态）
     *
     * @return array
     *
     * @author    assimon<ashang@utf8.hk>
     * @copyright assimon<ashang@utf8.hk>
     * @link      http://utf8.hk/
     */
    public static function getStatusMap()
    {
        return self::getCardStatusMap();
    }

    /**
     * 发卡模式订单状态映射
     *
     * @return array
     */
    public static function getCardStatusMap()
    {
        return [
            self::STATUS_WAIT_PAY => admin_trans('order.fields.status_wait_pay'),
            self::STATUS_PENDING => admin_trans('order.fields.status_pending'),
            self::STATUS_PROCESSING => admin_trans('order.fields.status_processing'),
            self::STATUS_COMPLETED => admin_trans('order.fields.status_completed'),
            self::STATUS_FAILURE => admin_trans('order.fields.status_failure'),
            self::STATUS_ABNORMAL => admin_trans('order.fields.status_abnormal'),
            self::STATUS_EXPIRED => admin_trans('order.fields.status_expired'),
        ];
    }

    /**
     * 独立收银台模式订单状态映射
     * 收银台无人工处理/发卡失败/库存异常等发卡流程状态
     *
     * @return array
     */
    public static function getCashierStatusMap()
    {
        return [
            self::STATUS_WAIT_PAY => admin_trans('order.fields.status_wait_pay'),
            self::STATUS_COMPLETED => admin_trans('order.fields.status_completed'),
            self::STATUS_EXPIRED => admin_trans('order.fields.status_expired'),
        ];
    }

    /**
     * 按订单类型返回允许的状态映射
     *
     * @param int $type
     * @return array
     */
    public static function getStatusMapByType(int $type)
    {
        if ($type === self::CASHIER_MODE) {
            return self::getCashierStatusMap();
        }
        return self::getCardStatusMap();
    }

    /**
     * 类型映射
     *
     * @return array
     *
     * @author    assimon<ashang@utf8.hk>
     * @copyright assimon<ashang@utf8.hk>
     * @link      http://utf8.hk/
     */
    public static function getTypeMap()
    {
        return [
            self::AUTOMATIC_DELIVERY => admin_trans('goods.fields.automatic_delivery'),
            self::MANUAL_PROCESSING => admin_trans('goods.fields.manual_processing'),
            self::CASHIER_MODE => admin_trans('goods.fields.cashier_mode'),
        ];
    }

    /**
     * 收银台回调状态映射
     *
     * @return array
     */
    public static function getNotifyStatusMap()
    {
        return [
            self::NOTIFY_STATUS_WAIT => admin_trans('order.fields.notify_status_wait'),
            self::NOTIFY_STATUS_SUCCESS => admin_trans('order.fields.notify_status_success'),
            self::NOTIFY_STATUS_FAIL => admin_trans('order.fields.notify_status_fail'),
        ];
    }

    /**
     * 关联商品
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     *
     * @author    assimon<ashang@utf8.hk>
     * @copyright assimon<ashang@utf8.hk>
     * @link      http://utf8.hk/
     */
    public function goods()
    {
        return $this->belongsTo(Goods::class, 'goods_id');
    }

    /**
     * 关联优惠券
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     *
     * @author    assimon<ashang@utf8.hk>
     * @copyright assimon<ashang@utf8.hk>
     * @link      http://utf8.hk/
     */
    public function coupon()
    {
        return $this->belongsTo(Coupon::class, 'coupon_id');
    }

    /**
     * 关联支付
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     *
     * @author    assimon<ashang@utf8.hk>
     * @copyright assimon<ashang@utf8.hk>
     * @link      http://utf8.hk/
     */
    public function pay()
    {
        return $this->belongsTo(Pay::class, 'pay_id');
    }

}
