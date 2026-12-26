# 独角数卡 · 定制版

应用源码在 `src/`。向 `main` 推送后，[GitHub Actions](https://github.com/zzy-life/dujiaoshuka/actions) 构建镜像、检查 Laravel 版本并发布到 `ghcr.io/zzy-life/dujiaoshuka`。**不会自动更新服务器。** 已有网站请直接看第二节，切勿重新安装。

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

1. 编辑 `src/`，例如支付宝逻辑在 `src/app/Http/Controllers/Pay/AlipayController.php`，订单页在 `src/resources/views/hyper/static_pages/bill.blade.php`。提交到 `main` 或通过 PR 合并。不要提交生产密钥、订单或备份。
2. 等待 Actions 成功。镜像标签为 `latest` 和完整的 40 位提交 SHA。生产环境建议用完整 SHA 替换 `latest`，便于准确回退。
3. 备份后在服务器原部署目录运行（假设应用服务名为 `web`，数据库和 Redis 已启动）：

```bash
docker compose pull web && docker compose up -d --no-deps --force-recreate web
docker compose ps
docker compose logs --tail=80 web
```

4. 验证首页、后台、历史订单和测试支付回调。若异常，将 `image` 改回旧镜像或上一完整 SHA，重新创建 `web`。启动脚本会尝试执行数据库迁移；若结构不兼容，单独回退镜像不够，需按备份恢复并核对新增订单。

当前 Dockerfile 使用 `stilleshan/dujiaoka:latest` 提供 PHP、启动脚本和 `vendor`。修改 Composer 依赖或前端构建源文件时，需另行安装依赖或编译资源，当前工作流不会自动执行这些步骤。基础镜像使用旧版 PHP，上线前应评估安全更新并在测试环境验证。
