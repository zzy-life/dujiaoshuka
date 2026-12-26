<?php

namespace App\Admin\Controllers;

use App\Admin\Actions\Post\BatchRestore;
use App\Admin\Actions\Post\Restore;
use App\Admin\Repositories\Goods;
use App\Models\Carmis;
use App\Models\Coupon;
use App\Models\GoodsGroup as GoodsGroupModel;
use Dcat\Admin\Admin;
use Dcat\Admin\Form;
use Dcat\Admin\Grid;
use Dcat\Admin\Show;
use Dcat\Admin\Http\Controllers\AdminController;
use App\Models\Goods as GoodsModel;

class GoodsController extends AdminController
{


    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        return Grid::make(new Goods(['group', 'coupon']), function (Grid $grid) {
            $grid->model()->orderBy('id', 'DESC');
            $grid->column('id')->sortable();
            $grid->column('picture')->image('', 100, 100);
            $grid->column('gd_name');
            $grid->column('gd_description');
            $grid->column('gd_keywords');
            $grid->column('group.gp_name', admin_trans('goods.fields.group_id'));
            $grid->column('type')
                ->using(GoodsModel::getGoodsTypeMap())
                ->label([
                    GoodsModel::AUTOMATIC_DELIVERY => Admin::color()->success(),
                    GoodsModel::MANUAL_PROCESSING => Admin::color()->info(),
                    GoodsModel::CASHIER_MODE => Admin::color()->primary(),
                ]);
            $grid->column('retail_price')->display(function ($value) {
                return (int)$this->type === GoodsModel::CASHIER_MODE ? '-' : $value;
            });
            $grid->column('actual_price')->sortable()->display(function ($value) {
                return (int)$this->type === GoodsModel::CASHIER_MODE ? '-' : $value;
            });
            $grid->column('in_stock')->display(function () {
                // 自动发货显示未售卡密数；独立收银台无库存概念
                if ($this->type == GoodsModel::AUTOMATIC_DELIVERY) {
                    return Carmis::query()->where('goods_id', $this->id)
                        ->where('status', Carmis::STATUS_UNSOLD)
                        ->count();
                } elseif ($this->type == GoodsModel::CASHIER_MODE) {
                    return '-';
                } else {
                    return $this->in_stock;
                }
            });
            $grid->column('sales_volume')->display(function ($value) {
                return (int)$this->type === GoodsModel::CASHIER_MODE ? '-' : $value;
            });
            $grid->column('ord')->editable()->sortable();
            $grid->column('is_open')->switch();
            $grid->column('created_at')->sortable();
            $grid->column('updated_at');
            $grid->filter(function (Grid\Filter $filter) {
                $filter->equal('id');
                $filter->like('gd_name');
                $filter->equal('type')->select(GoodsModel::getGoodsTypeMap());
                $filter->equal('group_id')->select(GoodsGroupModel::query()->pluck('gp_name', 'id'));
                $filter->scope(admin_trans('dujiaoka.trashed'))->onlyTrashed();
                $filter->equal('coupon.coupons_id', admin_trans('goods.fields.coupon_id'))->select(
                    Coupon::query()->pluck('coupon', 'id')
                );
            });
            $grid->actions(function (Grid\Displayers\Actions $actions) {
                if (request('_scope_') == admin_trans('dujiaoka.trashed')) {
                    $actions->append(new Restore(GoodsModel::class));
                }
            });
            $grid->batchActions(function (Grid\Tools\BatchActions $batch) {
                if (request('_scope_') == admin_trans('dujiaoka.trashed')) {
                    $batch->add(new BatchRestore(GoodsModel::class));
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
        return Show::make($id, new Goods(), function (Show $show) {
            $isCashier = (int)$show->model()->type === GoodsModel::CASHIER_MODE;

            $show->id('id');
            $show->field('gd_name');
            $show->field('type')->as(function ($type) {
                $map = GoodsModel::getGoodsTypeMap();
                return $map[$type] ?? '';
            });
            $show->field('ord');
            $show->field('is_open')->as(function ($isOpen) {
                if ($isOpen == GoodsGroupModel::STATUS_OPEN) {
                    return admin_trans('dujiaoka.status_open');
                } else {
                    return admin_trans('dujiaoka.status_close');
                }
            });

            if ($isCashier) {
                // 独立收银台商品仅展示回调地址与应用密钥，隐藏价格/库存/卡密等发卡字段
                $show->api_hook()->unescape()->as(function ($apiHook) {
                    return  "<textarea class=\"form-control field_wholesale_price_cnf _normal_\"  rows=\"10\" cols=\"30\">" . e($apiHook) . "</textarea>";
                });
                $show->field('api_secret');
            } else {
                // 发卡商品仅展示发卡相关字段，不展示收银台应用密钥
                $show->field('gd_description');
                $show->field('gd_keywords');
                $show->field('picture')->image();
                $show->field('retail_price');
                $show->field('actual_price');
                $show->field('in_stock')->as(function ($value) {
                    if ((int)$this->type === GoodsModel::AUTOMATIC_DELIVERY) {
                        return Carmis::query()->where('goods_id', $this->id)
                            ->where('status', Carmis::STATUS_UNSOLD)
                            ->count();
                    }
                    return $value;
                });
                $show->field('sales_volume');
                $show->wholesale_price_cnf()->unescape()->as(function ($wholesalePriceCnf) {
                    return  "<textarea class=\"form-control field_wholesale_price_cnf _normal_\"  rows=\"10\" cols=\"30\">" . e($wholesalePriceCnf) . "</textarea>";
                });
                $show->other_ipu_cnf()->unescape()->as(function ($otherIpuCnf) {
                    return  "<textarea class=\"form-control field_wholesale_price_cnf _normal_\"  rows=\"10\" cols=\"30\">" . e($otherIpuCnf) . "</textarea>";
                });
                $show->api_hook()->unescape()->as(function ($apiHook) {
                    return  "<textarea class=\"form-control field_wholesale_price_cnf _normal_\"  rows=\"10\" cols=\"30\">" . e($apiHook) . "</textarea>";
                });
            }
        });
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        return Form::make(new Goods(), function (Form $form) {
            $form->display('id');
            $form->text('gd_name')->required();
            $form->select('group_id')->options(
                GoodsGroupModel::query()->pluck('gp_name', 'id')
            )->required();
            $form->radio('type')->options(GoodsModel::getGoodsTypeMap())->default(GoodsModel::AUTOMATIC_DELIVERY)->required();

            // 发卡模式专用字段（切换为独立收银台时自动隐藏）
            $form->text('gd_description');
            $form->text('gd_keywords');
            $form->image('picture')->autoUpload()->uniqueName()->help(admin_trans('goods.helps.picture'));
            $form->currency('retail_price')->default(0)->help(admin_trans('goods.helps.retail_price'));
            $form->currency('actual_price')->default(0);
            $form->number('in_stock')->default(0)->help(admin_trans('goods.helps.in_stock'));
            $form->number('sales_volume')->default(0);
            $form->number('buy_limit_num')->default(0)->help(admin_trans('goods.helps.buy_limit_num'));
            $form->editor('buy_prompt');
            $form->editor('description');
            $form->textarea('other_ipu_cnf')->help(admin_trans('goods.helps.other_ipu_cnf'));
            $form->textarea('wholesale_price_cnf')->help(admin_trans('goods.helps.wholesale_price_cnf'));

            // 通用 / 收银台核心配置字段
            $form->textarea('api_hook')->help(admin_trans('goods.helps.api_hook'));
            $form->text('api_secret')->help(admin_trans('goods.helps.api_secret'));
            $form->number('ord')->default(1)->help(admin_trans('dujiaoka.ord'));
            $form->switch('is_open')->default(GoodsModel::STATUS_OPEN);

            // 根据商品类型按需展示表单项：独立收银台隐藏价格/库存/卡密等发卡字段，发卡商品隐藏应用密钥
            $cashierModeValue = GoodsModel::CASHIER_MODE;
            $toggleScript = <<<JS
(function () {
    var cashierType = '{$cashierModeValue}';
    var cardOnlyFields = [
        'gd_description', 'gd_keywords', 'picture', 'retail_price',
        'actual_price', 'in_stock', 'sales_volume', 'buy_limit_num',
        'buy_prompt', 'description', 'other_ipu_cnf', 'wholesale_price_cnf'
    ];
    var cashierOnlyFields = ['api_secret'];

    function setFieldsVisible(names, visible) {
        names.forEach(function (name) {
            var \$group = \$('[name="' + name + '"]').closest('.form-group');
            if (\$group.length) {
                \$group.toggle(visible);
            }
        });
    }

    function applyGoodsFormLayout() {
        var currentType = \$('input[name="type"]:checked').val();
        if (!currentType) {
            return;
        }
        var isCashier = String(currentType) === cashierType;
        setFieldsVisible(cardOnlyFields, !isCashier);
        setFieldsVisible(cashierOnlyFields, isCashier);
    }

    \$(document)
        .off('change.goodsTypeToggle ifChecked.goodsTypeToggle', 'input[name="type"]')
        .on('change.goodsTypeToggle ifChecked.goodsTypeToggle', 'input[name="type"]', applyGoodsFormLayout);

    applyGoodsFormLayout();
})();
JS;
            Admin::script($toggleScript);

            // 保存前处理：列表行内局部更新（如切换上架开关/修改排序）不传 type，直接放行；完整表单提交按类型校验
            $form->saving(function (Form $form) {
                if ($form->type === null) {
                    return;
                }

                if (empty($form->gd_description)) {
                    $form->gd_description = (string)$form->gd_name;
                }
                if (empty($form->gd_keywords)) {
                    $form->gd_keywords = (string)$form->gd_name;
                }

                if ((int)$form->type === GoodsModel::CASHIER_MODE) {
                    $apiHook = trim((string)$form->api_hook);
                    if (empty($apiHook) || !preg_match('/^https?:\/\//i', $apiHook)) {
                        return $form->response()->error('独立收银台商品必须配置合法的回调地址(Api Hook，支持 http/https)');
                    }
                    $form->api_hook = $apiHook;

                    $apiSecret = trim((string)$form->api_secret);
                    if (empty($apiSecret)) {
                        $form->api_secret = bin2hex(random_bytes(32));
                    } else {
                        $form->api_secret = $apiSecret;
                    }

                    // 隐藏的发卡数值字段兜底为 0，避免空值写入数据库报错
                    $form->retail_price = $form->retail_price !== null && $form->retail_price !== '' ? $form->retail_price : 0;
                    $form->actual_price = $form->actual_price !== null && $form->actual_price !== '' ? $form->actual_price : 0;
                    $form->in_stock = $form->in_stock !== null && $form->in_stock !== '' ? $form->in_stock : 0;
                    $form->sales_volume = $form->sales_volume !== null && $form->sales_volume !== '' ? $form->sales_volume : 0;
                    $form->buy_limit_num = $form->buy_limit_num !== null && $form->buy_limit_num !== '' ? $form->buy_limit_num : 0;
                } else {
                    if ($form->actual_price === null || $form->actual_price === '') {
                        return $form->response()->error('发卡商品必须填写实际售价');
                    }
                }
            });
        });
    }
}
