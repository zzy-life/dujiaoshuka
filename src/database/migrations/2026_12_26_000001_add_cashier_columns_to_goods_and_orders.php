<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 为 goods 与 orders 表扩展独立收银台所需字段（纯增量变更，兼容已有生产库平滑升级）
 */
class AddCashierColumnsToGoodsAndOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('goods') && !Schema::hasColumn('goods', 'api_secret')) {
            Schema::table('goods', function (Blueprint $table) {
                $table->string('api_secret', 128)
                    ->nullable()
                    ->after('api_hook')
                    ->comment('独立收银台应用签名密钥');
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (!Schema::hasColumn('orders', 'out_trade_no')) {
                    $table->string('out_trade_no', 128)
                        ->nullable()
                        ->after('order_sn')
                        ->comment('上游业务系统订单号');
                }
                if (!Schema::hasColumn('orders', 'notify_url')) {
                    $table->string('notify_url', 500)
                        ->nullable()
                        ->after('trade_no')
                        ->comment('独立收银台异步回调地址');
                }
                if (!Schema::hasColumn('orders', 'return_url')) {
                    $table->string('return_url', 500)
                        ->nullable()
                        ->after('notify_url')
                        ->comment('独立收银台同步回跳地址');
                }
                if (!Schema::hasColumn('orders', 'attach')) {
                    $table->text('attach')
                        ->nullable()
                        ->after('return_url')
                        ->comment('上游业务透传参数');
                }
                if (!Schema::hasColumn('orders', 'notify_status')) {
                    $table->tinyInteger('notify_status')
                        ->default(0)
                        ->after('status')
                        ->comment('异步回调状态 0未通知 1成功 2失败');
                }
                if (!Schema::hasColumn('orders', 'notified_at')) {
                    $table->timestamp('notified_at')
                        ->nullable()
                        ->after('notify_status')
                        ->comment('最近一次异步回调时间');
                }
            });

            // 同一收银台商品(应用)下外部单号唯一，MySQL 允许多个 NULL 不影响发卡订单
            // 先检测索引是否已存在，避免全新安装导入 install.sql 后再执行 migrate 时报重复索引错
            if (!$this->hasIndex('orders', 'uniq_goods_out_trade_no')) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->unique(['goods_id', 'out_trade_no'], 'uniq_goods_out_trade_no');
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('orders')) {
            if ($this->hasIndex('orders', 'uniq_goods_out_trade_no')) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->dropUnique('uniq_goods_out_trade_no');
                });
            }
            Schema::table('orders', function (Blueprint $table) {
                $dropCols = [];
                foreach (['out_trade_no', 'notify_url', 'return_url', 'attach', 'notify_status', 'notified_at'] as $col) {
                    if (Schema::hasColumn('orders', $col)) {
                        $dropCols[] = $col;
                    }
                }
                if (!empty($dropCols)) {
                    $table->dropColumn($dropCols);
                }
            });
        }

        if (Schema::hasTable('goods') && Schema::hasColumn('goods', 'api_secret')) {
            Schema::table('goods', function (Blueprint $table) {
                $table->dropColumn('api_secret');
            });
        }
    }

    /**
     * 检查数据表是否已存在指定索引
     *
     * @param string $table
     * @param string $indexName
     * @return bool
     */
    private function hasIndex(string $table, string $indexName): bool
    {
        $fullTable = DB::getTablePrefix() . $table;
        $rows = DB::select("SHOW INDEX FROM `{$fullTable}` WHERE Key_name = ?", [$indexName]);
        return !empty($rows);
    }
}
