<?php

namespace App\Admin\Controllers;

use App\Admin\Actions\Post\BatchRestore;
use App\Admin\Actions\Post\ResendCashierNotify;
use App\Admin\Actions\Post\Restore;
use App\Admin\Repositories\Order;
use App\Models\Coupon;
use App\Models\Goods;
use App\Models\Pay;
use Dcat\Admin\Admin;
use Dcat\Admin\Form;
use Dcat\Admin\Grid;
use Dcat\Admin\Show;
use Dcat\Admin\Http\Controllers\AdminController;
use App\Models\Order as OrderModel;

class OrderController extends AdminController
{


    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        return Grid::make(new Order(['goods', 'coupon', 'pay']), function (Grid $grid) {
            // 按当前视图隔离列展示：发卡视图不展示收银台列，收银台视图不展示发卡列
            $currentScope = (string)request('_scope_', '');
            $isCashierScope = $currentScope === 'cashier';
            $isCardScope = $currentScope === 'card';

            $grid->model()->orderBy('id', 'DESC');
            $grid->column('id')->sortable();
            // 订单号与外部业务单号保留一键复制并限制最大显示宽度，防止撑宽表格
            $this->applyMaxWidthCopyable($grid->column('order_sn'), 'order_sn');
            if (!$isCardScope) {
                $this->applyMaxWidthCopyable($grid->column('out_trade_no'), 'out_trade_no');
            }
            $grid->column('type')->using(OrderModel::getTypeMap())
                ->label([
                    OrderModel::AUTOMATIC_DELIVERY => Admin::color()->success(),
                    OrderModel::MANUAL_PROCESSING => Admin::color()->info(),
                    OrderModel::CASHIER_MODE => Admin::color()->primary(),
                ]);
            if (!$isCashierScope) {
                $grid->column('email')->copyable();
            }
            $grid->column('goods.gd_name', admin_trans('order.fields.goods_id'));
            if (!$isCashierScope) {
                $grid->column('goods_price')->display(function ($value) {
                    return (int)$this->type === OrderModel::CASHIER_MODE ? '-' : $value;
                });
                $grid->column('buy_amount')->display(function ($value) {
                    return (int)$this->type === OrderModel::CASHIER_MODE ? '-' : $value;
                });
                $grid->column('total_price')->display(function ($value) {
                    return (int)$this->type === OrderModel::CASHIER_MODE ? '-' : $value;
                });
                $grid->column('coupon_discount_price')->display(function ($value) {
                    return (int)$this->type === OrderModel::CASHIER_MODE ? '-' : $value;
                });
                $grid->column('wholesale_discount_price')->display(function ($value) {
                    return (int)$this->type === OrderModel::CASHIER_MODE ? '-' : $value;
                });
            }
            $grid->column('actual_price');
            $grid->column('pay.pay_name', admin_trans('order.fields.pay_id'));
            // 第三方支付订单号保留一键复制并限制最大显示宽度，防止撑宽表格
            $this->applyMaxWidthCopyable($grid->column('trade_no'), 'trade_no');
            // 按当前视图分流可选状态：独立收银台视图仅提供 待支付 / 已完成 / 已过期
            if ($isCashierScope) {
                $statusOptions = OrderModel::getCashierStatusMap();
            } elseif ($isCardScope) {
                $statusOptions = OrderModel::getCardStatusMap();
            } else {
                $statusOptions = OrderModel::getStatusMap();
            }
            $grid->column('status')->select($statusOptions);
            if (!$isCardScope) {
                $grid->column('notify_status')->display(function ($value) {
                    // 仅独立收银台订单展示回调状态，避免发卡订单产生干扰
                    if ((int)$this->type !== OrderModel::CASHIER_MODE) {
                        return '-';
                    }
                    $map = OrderModel::getNotifyStatusMap();
                    return $map[$value] ?? '-';
                });
            }
            $grid->column('created_at');
            $grid->column('updated_at')->sortable();
            $grid->disableCreateButton();
            $grid->filter(function (Grid\Filter $filter) use ($isCashierScope, $isCardScope, $statusOptions) {
                $filter->equal('order_sn');
                if (!$isCardScope) {
                    $filter->equal('out_trade_no');
                }
                $filter->like('title');
                if (!$isCashierScope) {
                    // 按卡密/订单详情模糊筛选（自动发货卡密保存在 orders.info 字段）
                    $filter->like('info', '卡密');
                }
                $filter->equal('status')->select($statusOptions);
                if (!$isCardScope) {
                    $filter->equal('notify_status')->select(OrderModel::getNotifyStatusMap());
                }
                if (!$isCashierScope) {
                    $filter->equal('email');
                }
                $filter->equal('trade_no');
                $filter->equal('type')->select(OrderModel::getTypeMap());
                if ($isCashierScope) {
                    $goodsOptions = Goods::query()->where('type', Goods::CASHIER_MODE)->pluck('gd_name', 'id');
                } elseif ($isCardScope) {
                    $goodsOptions = Goods::query()->where('type', '!=', Goods::CASHIER_MODE)->pluck('gd_name', 'id');
                } else {
                    $goodsOptions = Goods::query()->pluck('gd_name', 'id');
                }
                $filter->equal('goods_id')->select($goodsOptions);
                if (!$isCashierScope) {
                    $filter->equal('coupon_id')->select(Coupon::query()->pluck('coupon', 'id'));
                }
                $filter->equal('pay_id')->select(Pay::query()->pluck('pay_name', 'id'));
                $filter->whereBetween('created_at', function ($q) {
                    $start = $this->input['start'] ?? null;
                    $end = $this->input['end'] ?? null;
                    if ($start !== null && $start !== '') {
                        $q->where('created_at', '>=', $start);
                    }
                    if ($end !== null && $end !== '') {
                        $q->where('created_at', '<=', $end);
                    }
                })->datetime(['useCurrent' => 'day']);
                $filter->scope('card', '发卡订单')->whereIn('type', [
                    OrderModel::AUTOMATIC_DELIVERY,
                    OrderModel::MANUAL_PROCESSING,
                ]);
                $filter->scope('cashier', '独立收银台')->where('type', OrderModel::CASHIER_MODE);
                $filter->scope(admin_trans('dujiaoka.trashed'))->onlyTrashed();
            });

            // 订单列表创建时间筛选：首次选择起止日期时默认归零到 00:00:00（不带当前时分秒），后续允许手动微调时间
            $createdAtScript = <<<'JS'
(function () {
    var selector = 'input[name="created_at[start]"], input[name="created_at[end]"]';

    $(document)
        .off('dp.show.orderCreatedAt dp.change.orderCreatedAt', selector)
        .on('dp.show.orderCreatedAt', selector, function () {
            var $input = $(this);
            var picker = $input.data('DateTimePicker');
            if (!picker || $input.val() !== '') {
                return;
            }
            var viewDate = picker.viewDate();
            if (viewDate && viewDate.format('HH:mm:ss') !== '00:00:00') {
                picker.viewDate(viewDate.clone().startOf('day'));
            }
        })
        .on('dp.change.orderCreatedAt', selector, function (e) {
            if (!e.date || e.oldDate) {
                return;
            }
            if (e.date.format('HH:mm:ss') === '00:00:00') {
                return;
            }
            var picker = $(this).data('DateTimePicker');
            if (picker) {
                picker.date(e.date.clone().startOf('day'));
            }
        });
})();
JS;
            Admin::script($createdAtScript);
            $grid->actions(function (Grid\Displayers\Actions $actions) {
                if (request('_scope_') == admin_trans('dujiaoka.trashed')) {
                    $actions->append(new Restore(OrderModel::class));
                } elseif (
                    (int)$actions->row->type === OrderModel::CASHIER_MODE
                    && (int)$actions->row->status === OrderModel::STATUS_COMPLETED
                ) {
                    $actions->append(new ResendCashierNotify());
                }
            });
            $grid->batchActions(function (Grid\Tools\BatchActions $batch) {
                if (request('_scope_') == admin_trans('dujiaoka.trashed')) {
                    $batch->add(new BatchRestore(OrderModel::class));
                }
            });
        });
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     *
     * @return Show
     */
    protected function detail($id)
    {
        return Show::make($id, new Order(['goods', 'coupon', 'pay']), function (Show $show) {
            $isCashier = (int)$show->model()->type === OrderModel::CASHIER_MODE;

            $show->field('id');
            $show->field('order_sn');
            if ($isCashier) {
                $show->field('out_trade_no');
            }
            $show->field('title');
            $show->field('type')->using(OrderModel::getTypeMap());
            $show->field('goods.gd_name', admin_trans('order.fields.goods_id'));
            $show->field('actual_price');
            $show->field('pay.pay_name', admin_trans('order.fields.pay_id'));
            $show->field('trade_no');
            $show->field('status')->using(OrderModel::getStatusMapByType((int)$show->model()->type));

            if ($isCashier) {
                $show->field('notify_status')->using(OrderModel::getNotifyStatusMap());
                $show->field('notified_at');
                $show->field('notify_url');
                $show->field('return_url');
                $show->field('attach');
            } else {
                $show->field('email');
                $show->field('goods_price');
                $show->field('buy_amount');
                $show->field('coupon.coupon', admin_trans('order.fields.coupon_id'));
                $show->field('coupon_discount_price');
                $show->field('wholesale_discount_price');
                $show->field('total_price');
                $show->field('info')->unescape()->as(function ($info) {
                    return  "<textarea class=\"form-control field_wholesale_price_cnf _normal_\"  rows=\"10\" cols=\"30\">" . e($info) . "</textarea>";
                });
                $show->field('search_pwd');
            }

            $show->field('buy_ip');
            $show->field('created_at');
            $show->field('updated_at');
            $show->disableEditButton();
        });
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        return Form::make(new Order(['goods', 'coupon', 'pay']), function (Form $form) {
            $orderType = (int)$form->model()->type;
            $isCashier = $orderType === OrderModel::CASHIER_MODE;

            $form->display('id');
            $form->display('order_sn');
            if ($isCashier) {
                $form->display('out_trade_no');
            }
            $form->text('title');
            $form->display('type')->with(function ($value) {
                $map = OrderModel::getTypeMap();
                return $map[$value] ?? $value;
            });
            $form->display('goods.gd_name', admin_trans('order.fields.goods_id'));
            $form->display('actual_price');
            $form->display('pay.pay_name', admin_trans('order.fields.pay_id'));
            $form->display('trade_no');

            if ($isCashier) {
                $form->radio('status')
                    ->options(OrderModel::getCashierStatusMap())
                    ->help('独立收银台仅支持待支付、已完成、已过期；手动改为已完成不会自动回调，如需通知请在列表点击“重发回调”');
                $form->display('notify_url');
                $form->display('return_url');
                $form->display('attach');
            } else {
                $form->display('goods_price');
                $form->display('buy_amount');
                $form->display('coupon.coupon', admin_trans('order.fields.coupon_id'));
                $form->display('coupon_discount_price');
                $form->display('wholesale_discount_price');
                $form->display('total_price');
                $form->display('email');
                $form->textarea('info');
                $form->radio('status')->options(OrderModel::getCardStatusMap());
                $form->text('search_pwd');
            }

            $form->display('buy_ip');
            $form->display('created_at');
            $form->display('updated_at');

            // 兜底校验（含列表页行内 select 直接更新）：禁止把收银台订单改成发卡专属状态
            $form->saving(function (Form $form) {
                $currentType = (int)$form->model()->type;
                if ($currentType === 0 && $form->getKey()) {
                    $existing = OrderModel::query()->find($form->getKey());
                    if ($existing) {
                        $currentType = (int)$existing->type;
                    }
                }

                if ($currentType === OrderModel::CASHIER_MODE && $form->status !== null && $form->status !== '') {
                    $allowedStatuses = array_keys(OrderModel::getCashierStatusMap());
                    if (!in_array((int)$form->status, $allowedStatuses, true)) {
                        return $form->response()->error('独立收银台订单仅支持：待支付、已完成、已过期');
                    }
                }
            });
        });
    }

    /**
     * 为长单号列统一配置一键复制与最大显示宽度（悬停查看完整单号，复制仍为完整原值）
     *
     * @param \Dcat\Admin\Grid\Column $column
     * @param string $field
     * @return void
     */
    private function applyMaxWidthCopyable($column, string $field): void
    {
        $column->copyable()->display(function ($html) use ($field) {
            $raw = (string)$this->{$field};
            if ($raw === '') {
                return '-';
            }
            return '<div style="max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="' . e($raw) . '">' . $html . '</div>';
        });
    }
}
