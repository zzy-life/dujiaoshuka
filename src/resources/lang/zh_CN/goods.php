<?php

return [
    'labels' => [
        'Goods' => '商品',
        'goods' => '商品',
    ],
    'fields' => [
        'actual_price' => '实际售价',
        'group_id' => '所属分类',
        'api_hook' => '回调地址(Api Hook)',
        'api_secret' => '收银台应用密钥',
        'buy_prompt' => '购买提示',
        'description' => '商品描述',
        'gd_name' => '商品名称',
        'gd_description' => '商品描述',
        'gd_keywords' => '商品关键字',
        'in_stock' => '库存',
        'ord' => '排序权重',
        'other_ipu_cnf' => '其他输入框配置',
        'picture' => '商品图片',
        'retail_price' => '零售价',
        'sales_volume' => '销量',
        'type' => '商品类型',
        'buy_limit_num' => '限制单次购买最大数量',
        'wholesale_price_cnf' => '批发价配置',
        'automatic_delivery' => '自动发货',
        'manual_processing' => '人工处理',
        'cashier_mode' => '独立收银台',
        'is_open' => '是否上架',
        'coupon_id' => '可用优惠码'
    ],
    'options' => [
    ],
    'helps' => [
        'retail_price' => '可以不填写，主要用于展示',
        'picture' => '可不上传，为默认图片',
        'in_stock' => '当商品类型为"人工处理"时，手动填写的库存数量才会生效。"自动发货"类型的商品系统会自动识别库存数量',
        'buy_limit_num' => '防止恶意刷库存，0为不限制客户单次下单最大数量',
        'other_ipu_cnf' => '格式为[唯一标识(英文)=输入框名字=是否必填]，例如：填写 qq_account=QQ账号=true 表示产品详情页会新增一个 [QQ账号] 输入框，客户可在其中输入 [QQ账号]，true 为必填，false 为选填。（一行一个）',
        'wholesale_price_cnf' => '例如：填写 5=3 表示客户购买 5 件或以上时，每件价格为 3 元。一行一个',
        'api_hook' => '发卡商品可选填；"独立收银台"类型商品必填，用于接收该应用的支付成功异步回调（商品ID即 X-App-Id）',
        'api_secret' => '仅"独立收银台"类型使用，用于接口 HMAC-SHA256 签名验签；留空保存将自动生成 64 位随机密钥',

    ]
];
