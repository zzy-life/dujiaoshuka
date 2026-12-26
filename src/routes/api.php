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

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

// 独立收银台服务端对接 API（按商品 ID + HMAC-SHA256 签名鉴权）
Route::group(['prefix' => 'cashier', 'namespace' => 'Api', 'middleware' => ['cashier.auth']], function () {
    Route::post('orders', 'CashierApiController@createOrder');
    Route::get('orders/{outTradeNo}', 'CashierApiController@queryOrder');
});
