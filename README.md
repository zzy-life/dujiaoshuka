# 独角数卡 · 定制版

应用源码位于 `src/`。推送 Git 标签（如 `v1.0.0`）后，[GitHub Actions](https://github.com/zzy-life/dujiaoshuka/actions) 会自动构建镜像、校验 Laravel 版本并发布到 `ghcr.io/zzy-life/dujiaoshuka`（推送分支不再触发）。**不会自动更新服务器。** 已有网站请直接看第二节，切勿重新安装。

### 相比原版的主要定制改动
- **发卡与独立收银台并存**：新增“独立收银台”商品类型，按商品实现多应用密钥与回调隔离，提供独立收银页与扫码页，并禁止收银台商品从发卡前台下单或被公开查单页暴露。
- **全站反收录与首页隔离**：首页改为极简占位页（不再对外暴露商品列表），全站禁止搜索引擎收录并阻断 Referer 泄漏，敏感支付与查单路由禁用缓存。
- **安全与并发加固**：支付回调履约加数据库行锁防并发重复发卡/重复回调，收银台 API 支持 HMAC-SHA256 签名与 `X-Nonce` 防重放，补齐前台下单与查单限流。

## 1. 全新安装（空数据库）

准备 Linux amd64、Docker、Docker Compose v2 和 OpenSSL。使用独立目录，勿放在网站公开目录或 Git 仓库内。以下命令以 root 执行，仅在首次安装时生成密码。

```bash
mkdir /opt/dujiaoshuka && cd /opt/dujiaoshuka
umask 077
printf 'DB_PASSWORD=%s\nROOT_PASSWORD=%s\nINSTALL=true\n' "$(openssl rand -hex 24)" "$(openssl rand -hex 24)" > .env
mkdir storage uploads
touch env.conf
chown 1000:1000 env.conf storage uploads
chmod 600 env.conf
chmod 755 uploads
```

`.env` 供 Compose 读取，`env.conf` 是网站配置，由安装程序写入。两个文件都要保密。在同一目录保存 `compose.yaml`：

```yaml
services:
  web:
    image: ghcr.io/zzy-life/dujiaoshuka:latest
    restart: unless-stopped
    ports:
      - '127.0.0.1:5678:80'
    environment:
      INSTALL: ${INSTALL:-false}
    volumes:
      - ./env.conf:/dujiaoka/.env
      - ./storage:/dujiaoka/storage
      - ./uploads:/dujiaoka/public/uploads
    depends_on:
      db:
        condition: service_healthy
      redis:
        condition: service_started
  db:
    image: mariadb:10.11
    restart: unless-stopped
    environment:
      MARIADB_DATABASE: dujiaoka
      MARIADB_USER: dujiaoka
      MARIADB_PASSWORD: ${DB_PASSWORD:?missing DB_PASSWORD}
      MARIADB_ROOT_PASSWORD: ${ROOT_PASSWORD:?missing ROOT_PASSWORD}
    volumes:
      - dbdata:/var/lib/mysql
    healthcheck:
      test: ['CMD', 'healthcheck.sh', '--connect', '--innodb_initialized']
      interval: 5s
      timeout: 5s
      retries: 30
  redis:
    image: redis:alpine
    restart: unless-stopped
    command: redis-server --appendonly yes
    volumes:
      - redisdata:/data
volumes:
  dbdata:
  redisdata:
```

```bash
docker compose config -q && docker compose up -d
docker compose ps
docker compose logs --tail=50 web
```

安装期间不要公开端口或开启公网反代。在自己电脑上运行 `ssh -L 15678:127.0.0.1:5678 用户名@服务器地址`，保持连接，浏览器打开 `http://127.0.0.1:15678/install`。

| 安装项 | 填写值 |
| --- | --- |
| 数据库主机、端口 | `db`、`3306` |
| 数据库名、用户名 | 均为 `dujiaoka` |
| 数据库密码 | `.env` 的 `DB_PASSWORD`，不是 root 密码 |
| Redis 主机、端口、密码 | `redis`、`6379`、无密码（按页面提示留空或填 `null`） |
| 网站 URL、后台路径 | 实际 HTTPS 地址、自选后台路径，记下路径 |

安装成功后，将 `.env` 的 `INSTALL=true` 改为 `INSTALL=false`。检查 `env.conf` 的 `APP_KEY` 已生成、`APP_DEBUG=false`，HTTPS 站点设置 `ADMIN_HTTPS=true`。重建 web：

```bash
docker compose up -d --no-deps --force-recreate web
```

通过受限访问的 HTTPS 反向代理访问后台，首次登录后立即修改默认管理员密码。代理目标为 `http://127.0.0.1:5678`，转发原始 Host、客户端地址和 `X-Forwarded-Proto`。确认安装页已关闭、后台及上传正常后再开放访问。

## 2. 已有网站切换镜像

在原部署目录操作，**不要用上面的新装模板覆盖原 Compose 文件**。先暂停写入并备份数据库、Redis、原 Compose 配置、`env.conf`、`storage/`、`uploads/`。记录运行中的镜像，保留旧镜像用于回退：

```bash
docker inspect -f '{{.Config.Image}} {{.Image}}' "$(docker compose ps -q web)"
```

仅将原 `web` 的 `image` 改成 `ghcr.io/zzy-life/dujiaoshuka:latest`，确认 `INSTALL: "false"`。保留原端口、网络、挂载、数据库版本、密码和 `APP_KEY`。按下一节更新。不要执行 `docker compose down -v`，不要访问安装向导。

## 3. 修改代码、更新与回滚

1. 编辑 `src/`，例如支付宝逻辑在 `src/app/Http/Controllers/Pay/AlipayController.php`，订单页在 `src/resources/views/hyper/static_pages/bill.blade.php`。提交到 `main` 后打版本标签并推送以触发镜像构建（不要提交生产密钥、订单或备份）：

```bash
git tag v1.0.0
git push origin v1.0.0
```

2. 等待 Actions 成功。镜像标签包含 Git 标签名（如 `v1.0.0`）、完整 40 位提交 SHA 和 `latest`。生产环境建议将 `compose.yaml` 中的 `latest` 替换为固定版本标签（如 `:v1.0.0`），便于准确升级与回退。
3. 备份后在服务器原部署目录运行（假设应用服务名为 `web`，数据库和 Redis 已启动）：

```bash
docker compose pull web && docker compose up -d --no-deps --force-recreate web
docker compose ps
docker compose logs --tail=80 web
```

4. 涉及表结构变更的版本，容器启动脚本会自动尝试执行数据库迁移；若未自动执行，请手动运行 `docker compose exec web php artisan migrate --force`。
5. 验证首页、后台、历史订单和测试支付回调。若异常，将 `image` 改回旧版本标签或上一完整 SHA，重新创建 `web`。若数据结构不兼容，单独回退镜像不够，需按备份恢复并核对新增订单。

当前 Dockerfile 使用 `stilleshan/dujiaoka:latest` 提供 PHP、启动脚本和 `vendor`。修改 Composer 依赖或前端构建源文件时，需另行安装依赖或编译资源，当前工作流不会自动执行这些步骤。基础镜像使用旧版 PHP，上线前应评估安全更新并在测试环境验证。

## 4. 独立收银台对接文档

### 4.1 后台配置接入应用

每个外部业务应用对应后台一个类型为**独立收银台**的商品，各应用独立的回调地址与密钥互不干扰，且该商品无法从发卡前台 `/buy/{id}` 访问。

1. 登录后台，进入 `商品管理 -> 新增`。
2. `商品类型` 选择 **独立收银台**（表单会自动隐藏发卡专用的价格、库存、卡密等字段），确认 `是否上架` 为开启状态。
3. 填写 `回调地址(Api Hook)`（仅支持 `http://` 或 `https://`，用于接收支付成功异步通知）。
4. `收银台应用密钥` 留空保存会自动生成 64 位随机密钥（`api_secret`），也可自行填写。
5. 保存后在商品**详情页或编辑页**获取：
   - **商品 ID**：对接时的 `X-App-Id`
   - **收银台应用密钥**：对接时的 `api_secret`

> 后台 `订单管理` 支持按 **发卡订单 / 独立收银台** 筛选视图，收银台订单仅允许在 `待支付 / 已完成 / 已过期` 三种状态间流转。

### 4.2 签名规范（HMAC-SHA256）

所有服务端 API 请求与本系统发出的异步回调，均使用相同的请求头和签名算法：

| 请求头 | 说明 |
| --- | --- |
| `X-App-Id` | 后台收银台商品 ID |
| `X-Timestamp` | Unix 秒级时间戳（允许 ±300 秒偏差） |
| `X-Nonce` | 随机字符串，长度 8~64 位（同一应用 600 秒内不可重复，用于防重放） |
| `X-Signature` | 小写十六进制 `HMAC-SHA256` 签名 |

签名原文（三段用换行符 `\n` 拼接，`GET` 或无请求体时 `raw_body` 为空字符串）：

```text
{X-Timestamp}\n{X-Nonce}\n{raw_body}
```

计算方式：

```text
X-Signature = hex_lowercase(hmac_sha256("{X-Timestamp}\n{X-Nonce}\n{raw_body}", api_secret))
```

统一错误响应格式：

```json
{
  "code": 401,
  "msg": "签名校验失败",
  "data": null
}
```

常见 HTTP / 业务错误码：
- `400`：应用未配置合法回调地址
- `401`：缺少鉴权头、时间戳过期、签名错误、`X-Nonce` 重放或应用已停用
- `404`：订单不存在（或不属于当前应用）
- `409`：同一 `out_trade_no` 金额不一致，或关单时订单已支付
- `422`：请求参数不合法或指定的 `pay_check` 不存在/未启用

### 4.3 创建收银单

- **接口**：`POST /api/cashier/orders`
- **Content-Type**：`application/json`
- **幂等规则**：同一应用下重复提交相同的 `out_trade_no`，若金额一致则直接返回原订单与收银台链接；若金额不一致返回 `409`。
- **订单超时**：统一使用后台 `系统设置 -> 订单过期时间(分钟)` 配置。

请求参数：

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `out_trade_no` | string | 是 | 上游业务系统唯一订单号（最长 128） |
| `title` | string | 是 | 收银台展示的订单标题（最长 200） |
| `amount` | string/number | 是 | 订单金额（元，大于 0，最多 2 位小数） |
| `return_url` | string | 否 | 支付完成后浏览器同步回跳地址（仅 `http/https`，最长 500） |
| `attach` | string | 否 | 透传扩展参数，异步回调原样返回（最长 2000） |
| `pay_check` | string | 否 | 预选支付通道标识（如 `zfbf2f`），不传则由用户在收银台自选 |

响应示例：

```json
{
  "code": 0,
  "msg": "ok",
  "data": {
    "app_id": 12,
    "order_sn": "A1B2C3D4E5F6G7H8",
    "out_trade_no": "BIZ202612260001",
    "trade_no": "",
    "title": "会员续费1个月",
    "amount": "29.90",
    "status": 1,
    "is_paid": false,
    "notify_status": 0,
    "attach": "{\"uid\":10086}",
    "cashier_url": "https://pay.example.com/cashier/A1B2C3D4E5F6G7H8",
    "created_at": "2026-12-26 21:15:00",
    "expired_at": "2026-12-26 21:20:00"
  }
}
```

拿到 `data.cashier_url` 后，将用户浏览器重定向或新开页面访问该地址即可完成支付。若下单时传入了 `return_url`：
- 支付成功后自动回跳至 `return_url` 并附带 `order_sn`、`out_trade_no`、`status=paid`；
- 用户主动返回或订单过期点击返回时，会附带 `status=cancel` 或 `status=expired`；
- **安全提示**：`return_url` 查询参数未签名，仅作页面引导，**严禁作为发货或入账依据**，必须以异步回调或服务端查单结果为准。订单过期后重新发起支付需更换新的 `out_trade_no`。

`curl` 示例：

```bash
BASE_URL="https://pay.example.com"
APP_ID="12"
APP_SECRET="你的64位api_secret"
TS=$(date +%s)
NONCE="nonce12345678"
BODY='{"out_trade_no":"BIZ202612260001","title":"会员续费1个月","amount":"29.90","return_url":"https://app.example.com/pay/result","attach":"{\"uid\":10086}"}'
SIGN=$(printf "%s\n%s\n%s" "$TS" "$NONCE" "$BODY" | openssl dgst -sha256 -hmac "$APP_SECRET" | awk '{print $2}')

curl -X POST "${BASE_URL}/api/cashier/orders" \
  -H "Content-Type: application/json" \
  -H "X-App-Id: ${APP_ID}" \
  -H "X-Timestamp: ${TS}" \
  -H "X-Nonce: ${NONCE}" \
  -H "X-Signature: ${SIGN}" \
  -d "${BODY}"
```

### 4.4 查询收银单状态

- **接口**：`GET /api/cashier/orders/{out_trade_no}`
- 仅允许查询当前 `X-App-Id` 创建的收银单（跨应用隔离），返回结构与建单响应一致。
- `status` 状态值：`1` 待支付、`4` 已完成、`-1` 已过期；`notify_status`：`0` 未通知、`1` 通知成功、`2` 通知失败。

`curl` 示例：

```bash
OUT_TRADE_NO="BIZ202612260001"
TS=$(date +%s)
NONCE="nonce87654321"
SIGN=$(printf "%s\n%s\n" "$TS" "$NONCE" | openssl dgst -sha256 -hmac "$APP_SECRET" | awk '{print $2}')

curl -X GET "${BASE_URL}/api/cashier/orders/${OUT_TRADE_NO}" \
  -H "X-App-Id: ${APP_ID}" \
  -H "X-Timestamp: ${TS}" \
  -H "X-Nonce: ${NONCE}" \
  -H "X-Signature: ${SIGN}"
```

### 4.5 主动关闭未支付收银单

- **接口**：`POST /api/cashier/orders/{out_trade_no}/close`
- 上游取消订单或改价时可主动关闭本应用下待支付收银单（置为已过期 `-1`）；已过期订单重复关闭按幂等成功返回；已支付订单返回 `409`。

`curl` 示例：

```bash
OUT_TRADE_NO="BIZ202612260001"
TS=$(date +%s)
NONCE="nonceclose1234"
SIGN=$(printf "%s\n%s\n" "$TS" "$NONCE" | openssl dgst -sha256 -hmac "$APP_SECRET" | awk '{print $2}')

curl -X POST "${BASE_URL}/api/cashier/orders/${OUT_TRADE_NO}/close" \
  -H "X-App-Id: ${APP_ID}" \
  -H "X-Timestamp: ${TS}" \
  -H "X-Nonce: ${NONCE}" \
  -H "X-Signature: ${SIGN}"
```

### 4.6 查询可用支付通道

- **接口**：`GET /api/cashier/payways`（可选查询参数 `?client=all|pc|mobile`）
- 返回后台当前已启用的支付通道 `pay_check`、`pay_name`、`pay_method`（`1` 跳转 / `2` 扫码）、`pay_client`（`1` PC / `2` 移动端 / `3` 通用），用于建单时传入 `pay_check`。

`curl` 示例：

```bash
TS=$(date +%s)
NONCE="noncepayway123"
SIGN=$(printf "%s\n%s\n" "$TS" "$NONCE" | openssl dgst -sha256 -hmac "$APP_SECRET" | awk '{print $2}')

curl -X GET "${BASE_URL}/api/cashier/payways?client=all" \
  -H "X-App-Id: ${APP_ID}" \
  -H "X-Timestamp: ${TS}" \
  -H "X-Nonce: ${NONCE}" \
  -H "X-Signature: ${SIGN}"
```

### 4.7 支付成功异步回调

订单支付成功后，队列会向对应商品配置的 `api_hook` 发起 `POST`（`Content-Type: application/json; charset=utf-8`），并携带 `X-App-Id`、`X-Timestamp`、`X-Nonce`、`X-Signature` 请求头。

回调请求体示例：

```json
{
  "event": "order.paid",
  "app_id": 12,
  "order_sn": "A1B2C3D4E5F6G7H8",
  "out_trade_no": "BIZ202612260001",
  "trade_no": "20261226220014xxxx",
  "title": "会员续费1个月",
  "amount": "29.90",
  "status": "paid",
  "attach": "{\"uid\":10086}",
  "paid_at": "2026-12-26 21:16:30"
}
```

上游业务系统处理要求：
1. 按 4.2 节规范校验时间戳与 `X-Signature` 签名（务必直接使用 HTTP 原始请求体 `raw_body` 验签，不要 JSON 解码后再重新序列化），并核对 `app_id`、`out_trade_no` 与订单金额。
2. 保证发货/入账逻辑幂等（同一笔订单可能因重试收到多次回调）。
3. 处理成功后返回 **HTTP `2xx`**，且响应体为纯文本 `success`（不区分大小写）或 JSON `{"code":0}`。
4. 若未按约定响应或请求超时（10 秒），系统将按 `10s / 30s / 120s / 600s` 最多自动重试 4 次；也可在后台 `订单管理` 中点击 **重发回调** 手动补发。
