<?php
/**
 * 系统配置文件
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

// 基础配置
define('APP_NAME', '校园内容安全审核系统');
define('APP_VERSION', '1.0.0');
define('APP_DEBUG', true); // 开发模式设为true，生产环境设为false

// 时区设置
date_default_timezone_set('Asia/Shanghai');

// 错误报告级别
if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

// 路径配置
define('ROOT_PATH', dirname(__DIR__));
define('CONFIG_PATH', ROOT_PATH . '/config');
define('CORE_PATH', ROOT_PATH . '/core');
define('MODEL_PATH', ROOT_PATH . '/models');
define('CONTROLLER_PATH', ROOT_PATH . '/controllers');
define('VIEW_PATH', ROOT_PATH . '/views');
define('ASSETS_PATH', ROOT_PATH . '/assets');
define('UPLOAD_PATH', ROOT_PATH . '/uploads');
define('API_PATH', ROOT_PATH . '/api');
define('INCLUDES_PATH', ROOT_PATH . '/includes');

// URL配置
define('BASE_URL', 'http://localhost:8080'); // 请根据实际部署修改
define('ASSETS_URL', BASE_URL . '/assets');
define('UPLOAD_URL', BASE_URL . '/uploads');

// 会话配置
define('SESSION_NAME', 'CAMPUS_AUDIT_SESS');
define('SESSION_LIFETIME', 86400); // 24小时

// 安全配置
define('CSRF_TOKEN_NAME', 'csrf_token');
define('PASSWORD_HASH_COST', 10);

// 审核配置
define('AUTO_AUDIT_ENABLED', true);
define('HIGH_RISK_AUTO_BLOCK', true);
define('MEDIUM_RISK_NEED_REVIEW', true);

// 限流配置
define('PUBLISH_LIMIT_PER_HOUR', 10); // 每小时发布限制
define('PUBLISH_LIMIT_PER_DAY', 50);   // 每天发布限制

// 违规配置
define('VIOLATION_LIMIT_WARNING', 3);  // 违规警告次数
define('VIOLATION_LIMIT_BLOCK', 5);     // 违规封禁次数

// 日志配置
define('LOG_RETENTION_DAYS', 90);       // 日志保留天数
define('LOG_PATH', ROOT_PATH . '/logs');

// 创建必要的目录
if (!is_dir(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0755, true);
}
if (!is_dir(LOG_PATH)) {
    mkdir(LOG_PATH, 0755, true);
}

/**
 * 环境变量获取函数
 * 模拟Laravel的env()函数
 * 
 * @param string $key 环境变量名
 * @param mixed $default 默认值
 * @return mixed
 */
function env($key, $default = null) {
    $value = getenv($key);
    if ($value === false) {
        return $default;
    }
    // 处理布尔值
    switch (strtolower($value)) {
        case 'true':
        case '(true)':
            return true;
        case 'false':
        case '(false)':
            return false;
        case 'null':
        case '(null)':
            return null;
    }
    return $value;
}
