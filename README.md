# ITCRY WOOPAY

一个给 WooCommerce 使用的支付插件，支持码支付（Codepay）和易支付（Easypay）。本文既适合已有 WordPress 网站的用户，也包含一台全新 Ubuntu 服务器从零安装到可收款的完整步骤。

> 当前插件版本：`1.0.3`  
> 插件本身免费开源，但你仍需要向所使用的支付服务商申请商户 ID 和密钥。

## 支持的支付方式

| 接口 | 支付方式 |
| --- | --- |
| 码支付 | 支付宝、微信支付、QQ 钱包 |
| 易支付 | 支付宝、微信支付、QQ 钱包、聚合收银台、USDT-TRC20 |

插件会校验异步通知签名和订单金额，支持自定义支付成功跳转地址，也可以使用 WooCommerce 默认订单完成页。

## 安装前准备

无论选择哪种安装方法，都需要准备：

1. 一个域名，并能修改域名 DNS。
2. 一台服务器。全新安装教程以 **Ubuntu 24.04 LTS** 为例，建议至少 2 核 CPU、2 GB 内存、20 GB 磁盘。
3. 码支付或易支付服务商提供的商户 ID、商户密钥和 HTTPS 网关地址。
4. 服务器的 80、443 端口没有被其他程序占用。

如果你已经有可正常使用的 WordPress 和 WooCommerce，直接看“方法一”。

## 方法一：已有 WordPress，上传安装包

1. 打开本项目的 [Releases 页面](https://github.com/amxiazai/itcry-woo-pay/releases)，下载最新版本中的 `itcry-woo-pay-v*.zip`。不要下载 GitHub 自动生成的 “Source code”。
2. 登录 WordPress 后台。
3. 依次点击“插件”→“安装插件”→“上传插件”。
4. 选择刚下载的 ZIP 文件，点击“现在安装”，然后点击“启用插件”。
5. 确认 WooCommerce 已安装并启用。如果没有，进入“插件”→“安装插件”，搜索 `WooCommerce` 后安装并启用。
6. 继续阅读“配置支付接口”。

如果后台提示“目标文件夹已存在”，先在“插件”→“已安装插件”中停用并删除旧版，再重新上传。删除插件文件通常不会删除 WooCommerce 订单，但操作前仍建议备份网站和数据库。

## 方法二：全新 Ubuntu 服务器从零安装

下面会安装 WordPress、MariaDB、WooCommerce 运行环境和自动 HTTPS。每个代码框都可以整段复制执行。

### 第 1 步：解析域名

在域名服务商后台添加一条 `A` 记录：

- 主机记录：例如 `shop`
- 记录值：你的服务器公网 IPv4 地址

例如域名是 `shop.example.com`。等待几分钟后，在自己电脑执行：

```bash
ping shop.example.com
```

显示的 IP 与服务器公网 IP 一致后再继续。HTTPS 证书申请依赖正确的域名解析。

### 第 2 步：登录服务器并安装 Docker

在自己电脑的终端登录服务器，把 `服务器IP` 换成真实地址：

```bash
ssh root@服务器IP
```

登录成功后执行：

```bash
apt update
apt install -y docker.io docker-compose-v2 git unzip openssl
systemctl enable --now docker
docker --version
docker compose version
```

最后两条命令都显示版本号，说明 Docker 安装成功。

### 第 3 步：下载项目

```bash
cd /opt
git clone https://github.com/amxiazai/itcry-woo-pay.git
cd /opt/itcry-woo-pay/deploy
cp .env.example .env
```

如果仓库是私有的，请先在 GitHub 登录后创建有读取权限的 Personal Access Token，再使用 GitHub 提供的私有仓库克隆方式。

### 第 4 步：填写域名和密码

先生成两个随机密码：

```bash
openssl rand -hex 24
openssl rand -hex 24
```

记下两行结果，然后编辑配置：

```bash
nano .env
```

修改下面三项：

- `DOMAIN`：只填域名，例如 `shop.example.com`，不要加 `https://`。
- `MYSQL_PASSWORD`：填第一行随机密码。
- `MYSQL_ROOT_PASSWORD`：填第二行随机密码。

按 `Ctrl+O`、回车保存，再按 `Ctrl+X` 退出。不要把 `.env` 发给别人或提交到 Git。

### 第 5 步：放行防火墙并启动

如果服务器启用了 UFW，执行：

```bash
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable
```

启动网站：

```bash
docker compose up -d
docker compose ps
```

`wordpress`、`db`、`caddy` 三个服务都显示 `Up` 或 `running` 即为正常。首次启动通常需要 1～3 分钟。

如果未启动成功，查看日志：

```bash
docker compose logs --tail=100
```

### 第 6 步：完成 WordPress 初始化

1. 浏览器打开 `https://你的域名`。
2. 选择“简体中文”，填写站点标题、管理员用户名、管理员密码和邮箱。
3. 管理员用户名不要使用 `admin`，密码请使用页面生成的强密码并妥善保存。
4. 登录 WordPress 后台，进入“插件”→“已安装插件”，启用 `ITCRY WOOPAY`。
5. 进入“插件”→“安装插件”，搜索并安装、启用 `WooCommerce`。
6. 按 WooCommerce 引导填写商店地址、货币和商品信息。

至此，新的 WordPress 网站和本支付插件已经安装完成。

## 配置支付接口

### 1. 填写接口资料

进入 WordPress 后台左侧的“ITCRY支付”。

码支付标签页填写：

- 码支付下单地址：服务商提供的完整 HTTPS 地址。
- 码支付 ID。
- 通讯密钥。
- 商品名称：可提交真实商品名，也可统一使用自定义名称。
- 自定义同步跳转地址：选填；留空会回到 WooCommerce 默认订单页。

易支付标签页填写：

- 支付网关地址：例如 `https://pay.example.com`，必须是 HTTPS。
- 商户 ID。
- 商户密钥。
- 商品名称和同步跳转地址的规则与上面相同。

填写完成后点击“保存设置”。商户密钥属于敏感信息，不要截图公开，也不要发给不可信的人。

### 2. 启用结账支付方式

进入“WooCommerce”→“设置”→“付款”，打开需要的支付方式，例如“易支付 - 微信支付”，然后保存。

只启用服务商后台真实支持的方式。接口 `type` 不匹配时，支付平台可能报“支付类型不存在”。

### 3. 支付平台回调地址

多数平台会从订单请求中自动读取回调地址。如果服务商后台要求手工填写，请使用：

```text
易支付异步通知：https://你的域名/?wc-api=itcry_woo_pay_easypay_notify
码支付异步通知：https://你的域名/?wc-api=itcry_woo_pay_codepay_notify
```

不要给回调地址加登录验证、Cloudflare Challenge 或 IP 限制，否则订单无法自动变为“处理中/已完成”。

## 上线前检查

用最低金额创建一个真实测试商品，并完成一笔支付。逐项确认：

- 结账页能看到已启用的支付方式。
- 点击付款后能进入正确的支付平台，金额与订单一致。
- 支付完成后能返回网站。
- WooCommerce 订单状态会自动更新，并有支付成功的订单备注。
- WordPress 的“WooCommerce”→“状态”中没有严重错误。

测试通过前不要正式接单。

## 日常维护

在服务器进入部署目录：

```bash
cd /opt/itcry-woo-pay/deploy
```

常用命令：

```bash
# 查看运行状态
docker compose ps

# 查看最近日志
docker compose logs --tail=100

# 重启全部服务
docker compose restart

# 停止服务（不会删除数据库）
docker compose down

# 更新服务器上的插件源码
cd /opt/itcry-woo-pay
git pull --ff-only
cd deploy
docker compose restart wordpress
```

升级前请先备份数据库和网站文件。不要执行 `docker compose down -v`，其中的 `-v` 会删除数据库卷。

## 备份数据库

```bash
cd /opt/itcry-woo-pay/deploy
mkdir -p backups
set -a
. ./.env
set +a
docker compose exec -T db mariadb-dump -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" > "backups/wordpress-$(date +%F-%H%M).sql"
```

确认 `backups` 中出现 SQL 文件后，再把备份下载到另一台设备保存。网站上传的图片位于 Docker 卷中，也需要定期做服务器快照或卷备份。

## 制作可上传的安装包（维护者）

项目根目录执行：

```bash
./scripts/build-release.sh
```

脚本会读取插件版本并生成 `dist/itcry-woo-pay-v版本号.zip`。压缩包内的顶层目录固定为 `itcry-woo-pay`，可直接在 WordPress 后台上传。

## 常见问题

### 上传后提示“找不到有效的插件”

请使用 Releases 中的 `itcry-woo-pay-v*.zip`，不要使用 GitHub 自动生成的 Source code 压缩包。

### 点击付款后提示“生成支付链接失败”

检查接口地址是否为完整 HTTPS 地址，并确认商户 ID、密钥都已保存。

### 已付款，但订单状态没有变化

1. 检查支付平台后台的异步通知记录。
2. 确认回调地址能从公网访问且返回内容不是防火墙验证页。
3. 确认订单金额没有被支付平台修改。
4. 查看 `docker compose logs --tail=100 wordpress` 或主机的 PHP 错误日志。

### 浏览器打不开网站或 HTTPS 证书失败

确认域名 A 记录指向本机公网 IP，安全组和 UFW 均放行 80、443 端口，并确保没有 Nginx、Apache 等其他程序占用端口。

## 兼容性与许可

- WordPress：5.0 或更高
- WooCommerce：5.0 或更高
- PHP：8.0 或更高
- 许可协议：[GPL-3.0](LICENSE)

生产环境建议使用仍受官方安全支持的 WordPress、WooCommerce 和 PHP 版本，并在备份后及时升级。
