# 校园内容安全审核过滤系统 - 安装指南

## 系统要求

### 软件环境
- PHP >= 7.4 (推荐 PHP 8.0+)
- MySQL >= 5.7 或 MariaDB >= 10.2
- Web服务器: Apache 或 Nginx
- 浏览器: Chrome、Firefox、Safari、Edge 等现代浏览器

### PHP扩展要求
- PDO MySQL 扩展
- JSON 扩展
- MBString 扩展
- Session 扩展
- Fileinfo 扩展

---

## 安装步骤

### 第一步：准备环境

#### 1.1 安装集成环境（推荐初学者）

对于Windows系统，推荐使用以下集成环境之一：

**选项A: XAMPP（推荐）**
1. 下载地址: https://www.apachefriends.org/zh_cn/download.html
2. 下载 PHP 8.0+ 版本
3. 安装并启动 Apache 和 MySQL 服务

**选项B: phpStudy**
1. 下载地址: https://www.xp.cn/
2. 安装后启动 Web 服务和 MySQL

**选项C: WampServer**
1. 下载地址: https://www.wampserver.com/en/
2. 安装后启动服务

#### 1.2 手动配置环境（高级用户）

如果已有独立的PHP和MySQL环境，请确保：
- PHP配置文件 `php.ini` 中启用以下扩展：
```ini
extension=pdo_mysql
extension=json
extension=mbstring
extension=session
```

### 第二步：导入数据库

#### 2.1 创建数据库

1. 打开 phpMyAdmin 或其他MySQL管理工具
2. 创建新数据库，名称建议为 `campus_content_audit`
3. 字符集选择 `utf8mb4`，排序规则选择 `utf8mb4_unicode_ci`

#### 2.2 执行SQL脚本

1. 找到项目目录下的 `database/schema.sql` 文件
2. 在 phpMyAdmin 中选择刚创建的数据库
3. 点击"导入"选项卡
4. 选择 `schema.sql` 文件并执行

**或者使用命令行：**
```bash
mysql -u root -p campus_content_audit < /path/to/database/schema.sql
```

**脚本内容说明：**
- 创建10个核心数据表
- 初始化1个统计视图
- 插入默认的角色数据
- 插入默认的敏感词分类
- 插入演示敏感词
- 插入3个默认管理员账户

### 第三步：配置项目

#### 3.1 修改数据库配置

找到 `config/database.php` 文件，修改数据库连接参数：

```php
// 默认配置（如果使用默认设置无需修改）
'host' => env('DB_HOST', 'localhost'),
'port' => env('DB_PORT', 3306),
'database' => env('DB_DATABASE', 'campus_content_audit'),
'username' => env('DB_USERNAME', 'root'),
'password' => env('DB_PASSWORD', ''),
```

如果你的MySQL有密码，请修改：
```php
'password' => env('DB_PASSWORD', '你的密码'),
```

#### 3.2 修改系统配置（可选）

找到 `config/config.php` 文件，根据需要修改：

```php
// 基础URL配置（重要！）
define('BASE_URL', 'http://localhost:8080'); // 根据实际部署修改

// 审核配置
define('AUTO_AUDIT_ENABLED', true);    // 是否启用自动审核
define('HIGH_RISK_AUTO_BLOCK', true);  // 高风险自动拦截
define('MEDIUM_RISK_NEED_REVIEW', true); // 中风险需要复审

// 限流配置
define('PUBLISH_LIMIT_PER_HOUR', 10); // 每小时发布限制
define('PUBLISH_LIMIT_PER_DAY', 50);   // 每天发布限制

// 违规配置
define('VIOLATION_LIMIT_WARNING', 3);  // 违规警告次数
define('VIOLATION_LIMIT_BLOCK', 5);     // 违规封禁次数
```

### 第四步：部署项目

#### 4.1 使用XAMPP

1. 找到XAMPP安装目录下的 `htdocs` 文件夹
2. 将项目文件夹 `024` 复制到 `htdocs` 目录下
3. 确保目录结构为：`xampp/htdocs/024/`

#### 4.2 使用phpStudy

1. 打开phpStudy，点击"网站" -> "创建网站"
2. 填写以下信息：
   - 域名：`localhost` 或自定义域名
   - 根目录：选择项目文件夹路径
   - PHP版本：选择 PHP 7.4+
3. 点击"确认"创建

#### 4.3 使用Nginx配置示例

```nginx
server {
    listen 80;
    server_name localhost;
    root /path/to/024;
    index index.php index.html;

    location ~ \.php$ {
        fastcgi_pass 127.0.0.1:9000;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location /assets/ {
        expires 30d;
        add_header Cache-Control "public, immutable";
    }
}
```

### 第五步：验证安装

#### 5.1 检查目录权限

确保以下目录有写入权限：
- `uploads/` - 上传文件目录
- `logs/` - 日志目录

在Windows下通常无需额外设置。

#### 5.2 访问系统

1. 启动 Apache/Nginx 和 MySQL 服务
2. 打开浏览器，访问：
   - http://localhost/024/login.php （使用XAMPP）
   - 或你配置的域名

3. 你应该看到登录页面

#### 5.3 测试登录

使用以下演示账户登录：

| 用户名 | 密码 | 角色 | 权限级别 |
|--------|------|------|----------|
| super_admin | password | 超级管理员 | 最高权限 |
| admin | password | 系统管理员 | 管理权限 |
| auditor | password | 审核员 | 审核权限 |

---

## 目录结构说明

```
024/
├── assets/                 # 静态资源目录
│   ├── css/
│   │   └── style.css       # 主样式文件
│   └── js/
│       └── main.js         # 主脚本文件
├── config/                 # 配置文件目录
│   ├── config.php          # 系统配置
│   └── database.php        # 数据库配置
├── core/                   # 核心类库目录
│   ├── Auth.php            # 权限验证类
│   ├── Database.php        # 数据库操作类
│   ├── Model.php           # 模型基类
│   ├── Session.php         # Session管理类
│   └── SensitiveWordFilter.php  # 敏感词过滤类（DFA算法）
├── database/               # 数据库目录
│   └── schema.sql          # 数据库架构文件
├── includes/               # 公共包含目录
│   ├── functions.php       # 公共函数库
│   └── init.php            # 应用初始化文件
├── logs/                   # 日志目录（需可写）
├── models/                 # 模型目录
│   ├── ContentModel.php    # 内容模型
│   ├── RateLimitModel.php  # 限流模型
│   ├── SensitiveWordModel.php  # 敏感词模型
│   ├── SystemLogModel.php  # 系统日志模型
│   └── UserModel.php       # 用户模型
├── uploads/                # 上传目录（需可写）
├── audit.php               # 内容审核页面
├── content.php             # 内容管理页面
├── index.php               # 首页/仪表盘
├── login.php               # 登录页面
├── logout.php              # 退出登录
├── logs.php                # 系统日志页面
├── users.php               # 用户管理页面
└── words.php               # 敏感词管理页面
```

---

## 常见问题

### Q1: 连接数据库失败

**检查项：**
1. MySQL服务是否已启动
2. 数据库配置中的用户名、密码是否正确
3. 数据库是否已创建
4. 防火墙是否阻止了3306端口

**解决方案：**
```php
// 在 config/database.php 中检查配置
'database' => 'campus_content_audit',  // 确保数据库存在
'username' => 'root',                   // 确保用户名正确
'password' => '',                       // 确保密码正确
```

### Q2: 页面显示空白或500错误

**检查项：**
1. 检查PHP版本是否 >= 7.4
2. 检查PHP扩展是否完整
3. 查看 `logs/` 目录下的错误日志

**解决方案：**
```php
// 在 config/config.php 中开启调试模式
define('APP_DEBUG', true);  // 开发环境设为true
```

### Q3: 敏感词过滤不生效

**检查项：**
1. 数据库中是否有敏感词数据
2. 敏感词状态是否为"启用"
3. 检查 `sensitive_words` 表数据

**解决方案：**
- 检查 `words.php` 页面是否能看到敏感词
- 确保 `schema.sql` 已完整执行

### Q4: 权限不足错误

**检查项：**
1. 是否使用正确的账户登录
2. 用户角色是否正确分配

**解决方案：**
- 使用 `super_admin` 账户登录（最高权限）
- 在 `users.php` 页面检查用户角色配置

### Q5: 上传文件失败

**检查项：**
1. `uploads/` 目录是否存在且可写
2. PHP上传限制是否足够

**解决方案：**
```php
// 在 php.ini 中检查
upload_max_filesize = 2M
post_max_size = 8M
```

---

## 安全建议

### 生产环境部署

1. **关闭调试模式**
```php
// config/config.php
define('APP_DEBUG', false);
```

2. **修改默认密码**
   - 登录后修改所有默认账户的密码

3. **配置HTTPS**
   - 生产环境建议使用SSL证书

4. **限制数据库权限**
   - 为应用创建专用的数据库用户
   - 只授予必要的权限

5. **定期备份**
   - 定期备份数据库和上传文件

### 开发环境

1. 可以开启调试模式方便排查问题
2. 使用 `super_admin` 账户测试所有功能
3. 可以添加测试敏感词验证审核功能

---

## 技术支持

如果在安装或使用过程中遇到问题，请检查：

1. 浏览器控制台是否有JavaScript错误
2. PHP错误日志
3. 项目 `logs/` 目录下的日志文件
4. 网络连接是否正常

本项目适合作为PHP课程作业和练手项目，代码结构清晰，注释详细，便于学习和二次开发。
