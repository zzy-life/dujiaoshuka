<?php
/**
 * The file was created by Assimon.
 *
 * @author    assimon<ashang@utf8.hk>
 * @copyright assimon<ashang@utf8.hk>
 * @link      http://utf8.hk/
 */
use Illuminate\Support\Facades\Route;


Route::group(['middleware' => ['dujiaoka.boot'],'namespace' => 'Home'], function () {
    // 首页占位页（不暴露商品列表，展示可配文案与备案号）
    Route::get('/', 'HomeController@placeholder');
    // 极验效验
    Route::get('check-geetest', 'HomeController@geetest');
    // 商品详情
    Route::get('buy/{id}', 'HomeController@buy');
    // 提交订单（防恶意刷单限流）
    Route::post('create-order', 'OrderController@createOrder')->middleware('throttle:20,1');
    // 结算页
    Route::get('bill/{orderSN}', 'OrderController@bill');
    // 独立收银台页面与操作（与发卡页隔离）
    Route::get('cashier/{orderSN}', 'CashierController@show');
    Route::post('cashier/{orderSN}/pay', 'CashierController@pay')->middleware('throttle:30,1');
    Route::get('cashier/{orderSN}/status', 'CashierController@status')->middleware('throttle:60,1');
    // 通过订单号详情页
    Route::get('detail-order-sn/{orderSN}', 'OrderController@detailOrderSN');
    // 订单查询页
    Route::get('order-search', 'OrderController@orderSearch');
    // 检查订单状态（前端轮询限流）
    Route::get('check-order-status/{orderSN}', 'OrderController@checkOrderStatus')->middleware('throttle:60,1');
    // 通过订单号查询
    Route::post('search-order-by-sn', 'OrderController@searchOrderBySN')->middleware('throttle:30,1');
    // 通过邮箱查询
    Route::post('search-order-by-email', 'OrderController@searchOrderByEmail')->middleware('throttle:30,1');
    // 通过浏览器查询
    Route::post('search-order-by-browser', 'OrderController@searchOrderByBrowser')->middleware('throttle:30,1');
});

Route::group(['middleware' => ['install.check'],'namespace' => 'Home'], function () {
    // 安装
    Route::get('install', 'HomeController@install');
    // 执行安装
    Route::post('do-install', 'HomeController@doInstall');
});

