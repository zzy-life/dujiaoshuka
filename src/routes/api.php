<?php

use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware(['auth:api', 'throttle:60,1'])->get('/user', function (Request $request) {
    return $request->user();
});

// 独立收银台服务端对接 API（按商品 ID + HMAC-SHA256 签名鉴权，放宽服务端出口 IP 限流）
Route::group(['prefix' => 'cashier', 'namespace' => 'Api', 'middleware' => ['throttle:300,1', 'cashier.auth']], function () {
    Route::get('payways', 'CashierApiController@payways');
    Route::post('orders', 'CashierApiController@createOrder');
    Route::get('orders/{outTradeNo}', 'CashierApiController@queryOrder');
    Route::post('orders/{outTradeNo}/close', 'CashierApiController@closeOrder');
});
