<?php
/**
 * 公共函数库
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

/**
 * 安全输出HTML内容
 * 
 * @param string $str 输入字符串
 * @return string
 */
function e($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

/**
 * JSON响应输出
 * 
 * @param bool $success 是否成功
 * @param string $message 消息
 * @param array $data 数据
 * @param int $code HTTP状态码
 * @return void
 */
function json_response($success, $message = '', $data = [], $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    
    $response = [
        'success' => $success,
        'message' => $message,
        'data' => $data
    ];
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * JSON成功响应
 * 
 * @param array $data 数据
 * @param string $message 消息
 * @return void
 */
function json_success($data = [], $message = '操作成功') {
    json_response(true, $message, $data, 200);
}

/**
 * JSON错误响应
 * 
 * @param string $message 错误消息
 * @param int $code 错误码
 * @return void
 */
function json_error($message = '操作失败', $code = 400) {
    json_response(false, $message, [], $code);
}

/**
 * 重定向
 * 
 * @param string $url 目标URL
 * @param int $statusCode HTTP状态码
 * @return void
 */
function redirect($url, $statusCode = 302) {
    header('Location: ' . $url, true, $statusCode);
    exit;
}

/**
 * 获取请求参数
 * 
 * @param string $key 参数名
 * @param mixed $default 默认值
 * @param string $method 请求方法 'get', 'post', 'both'
 * @return mixed
 */
function input($key = null, $default = null, $method = 'both') {
    $input = [];
    
    switch (strtolower($method)) {
        case 'get':
            $input = $_GET;
            break;
        case 'post':
            $input = $_POST;
            break;
        default:
            $input = array_merge($_GET, $_POST);
    }
    
    // 检查JSON输入
    if (empty($input)) {
        $rawInput = file_get_contents('php://input');
        if ($rawInput) {
            $jsonInput = json_decode($rawInput, true);
            if (is_array($jsonInput)) {
                $input = $jsonInput;
            }
        }
    }
    
    if ($key === null) {
        return $input;
    }
    
    return isset($input[$key]) ? $input[$key] : $default;
}

/**
 * 检查是否是AJAX请求
 * 
 * @return bool
 */
function is_ajax() {
    return isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

/**
 * 检查是否是POST请求
 * 
 * @return bool
 */
function is_post() {
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/**
 * 检查是否是GET请求
 * 
 * @return bool
 */
function is_get() {
    return $_SERVER['REQUEST_METHOD'] === 'GET';
}

/**
 * 生成CSRF令牌
 * 
 * @return string
 */
function csrf_token() {
    if (!Session::has(CSRF_TOKEN_NAME)) {
        Session::set(CSRF_TOKEN_NAME, bin2hex(random_bytes(32)));
    }
    return Session::get(CSRF_TOKEN_NAME);
}

/**
 * 验证CSRF令牌
 * 
 * @param string $token 令牌
 * @return bool
 */
function csrf_verify($token = null) {
    if ($token === null) {
        $token = input('_token', '', 'post');
    }
    
    $sessionToken = Session::get(CSRF_TOKEN_NAME);
    
    return $sessionToken !== null && hash_equals($sessionToken, $token);
}

/**
 * 生成CSRF隐藏字段
 * 
 * @return string
 */
function csrf_field() {
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

/**
 * 格式化日期时间
 * 
 * @param string|int $date 日期时间字符串或时间戳
 * @param string $format 格式
 * @return string
 */
function format_date($date, $format = 'Y-m-d H:i:s') {
    if (is_numeric($date)) {
        return date($format, $date);
    }
    
    $timestamp = strtotime($date);
    return $timestamp ? date($format, $timestamp) : $date;
}

/**
 * 友好的时间显示
 * 
 * @param string|int $date 日期时间
 * @return string
 */
function time_ago($date) {
    $timestamp = is_numeric($date) ? $date : strtotime($date);
    $diff = time() - $timestamp;
    
    if ($diff < 60) {
        return '刚刚';
    } elseif ($diff < 3600) {
        return floor($diff / 60) . '分钟前';
    } elseif ($diff < 86400) {
        return floor($diff / 3600) . '小时前';
    } elseif ($diff < 604800) {
        return floor($diff / 86400) . '天前';
    } elseif ($diff < 2592000) {
        return floor($diff / 604800) . '周前';
    } elseif ($diff < 31536000) {
        return floor($diff / 2592000) . '个月前';
    } else {
        return floor($diff / 31536000) . '年前';
    }
}

/**
 * 生成随机字符串
 * 
 * @param int $length 长度
 * @param string $type 类型: alnum, alpha, numeric, nozero, special
 * @return string
 */
function str_random($length = 16, $type = 'alnum') {
    $chars = [
        'alnum' => '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ',
        'alpha' => 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ',
        'numeric' => '0123456789',
        'nozero' => '123456789',
        'special' => '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ!@#$%^&*()'
    ];
    
    $charSet = $chars[$type] ?? $chars['alnum'];
    $charLength = strlen($charSet);
    $result = '';
    
    for ($i = 0; $i < $length; $i++) {
        $result .= $charSet[random_int(0, $charLength - 1)];
    }
    
    return $result;
}

/**
 * 截断字符串
 * 
 * @param string $str 输入字符串
 * @param int $length 截断长度
 * @param string $suffix 后缀
 * @return string
 */
function str_truncate($str, $length, $suffix = '...') {
    $str = trim($str);
    $strLength = mb_strlen($str, 'UTF-8');
    
    if ($strLength <= $length) {
        return $str;
    }
    
    return mb_substr($str, 0, $length, 'UTF-8') . $suffix;
}

/**
 * 分页HTML生成
 * 
 * @param array $pagination 分页数据
 * @param string $url 基础URL
 * @return string
 */
function pagination_html($pagination, $url) {
    if ($pagination['total_pages'] <= 1) {
        return '';
    }
    
    $currentPage = $pagination['current_page'];
    $totalPages = $pagination['total_pages'];
    
    $html = '<nav class="pagination" aria-label="分页导航">';
    $html .= '<ul class="pagination-list">';
    
    // 上一页
    if ($currentPage > 1) {
        $html .= sprintf(
            '<li class="pagination-item"><a href="%s&page=%d" class="pagination-link">上一页</a></li>',
            $url,
            $currentPage - 1
        );
    }
    
    // 页码
    $startPage = max(1, $currentPage - 2);
    $endPage = min($totalPages, $currentPage + 2);
    
    if ($startPage > 1) {
        $html .= sprintf(
            '<li class="pagination-item"><a href="%s&page=1" class="pagination-link">1</a></li>',
            $url
        );
        if ($startPage > 2) {
            $html .= '<li class="pagination-item"><span class="pagination-ellipsis">...</span></li>';
        }
    }
    
    for ($i = $startPage; $i <= $endPage; $i++) {
        $active = $i == $currentPage ? ' pagination-link-active' : '';
        $html .= sprintf(
            '<li class="pagination-item"><a href="%s&page=%d" class="pagination-link%s">%d</a></li>',
            $url,
            $i,
            $active,
            $i
        );
    }
    
    if ($endPage < $totalPages) {
        if ($endPage < $totalPages - 1) {
            $html .= '<li class="pagination-item"><span class="pagination-ellipsis">...</span></li>';
        }
        $html .= sprintf(
            '<li class="pagination-item"><a href="%s&page=%d" class="pagination-link">%d</a></li>',
            $url,
            $totalPages,
            $totalPages
        );
    }
    
    // 下一页
    if ($currentPage < $totalPages) {
        $html .= sprintf(
            '<li class="pagination-item"><a href="%s&page=%d" class="pagination-link">下一页</a></li>',
            $url,
            $currentPage + 1
        );
    }
    
    $html .= '</ul></nav>';
    
    return $html;
}

/**
 * 获取风险等级文本
 * 
 * @param int $level 风险等级
 * @return string
 */
function get_risk_level_text($level) {
    $levels = [
        0 => '正常',
        1 => '低风险',
        2 => '中风险',
        3 => '高风险'
    ];
    return $levels[$level] ?? '未知';
}

/**
 * 获取风险等级样式类
 * 
 * @param int $level 风险等级
 * @return string
 */
function get_risk_level_class($level) {
    $classes = [
        0 => 'risk-normal',
        1 => 'risk-low',
        2 => 'risk-medium',
        3 => 'risk-high'
    ];
    return $classes[$level] ?? 'risk-unknown';
}

/**
 * 获取审核状态文本
 * 
 * @param int $status 状态码
 * @return string
 */
function get_audit_status_text($status) {
    $statuses = [
        0 => '待审核',
        1 => '审核通过',
        2 => '审核不通过',
        3 => '待复审'
    ];
    return $statuses[$status] ?? '未知';
}

/**
 * 获取审核状态样式类
 * 
 * @param int $status 状态码
 * @return string
 */
function get_audit_status_class($status) {
    $classes = [
        0 => 'status-pending',
        1 => 'status-passed',
        2 => 'status-rejected',
        3 => 'status-review'
    ];
    return $classes[$status] ?? 'status-unknown';
}

/**
 * 记录调试日志
 * 
 * @param mixed $data 日志数据
 * @param string $type 日志类型
 * @return void
 */
function debug_log($data, $type = 'debug') {
    $logFile = LOG_PATH . '/debug_' . date('Y-m-d') . '.log';
    $logMessage = sprintf(
        "[%s] [%s] %s\n",
        date('Y-m-d H:i:s'),
        strtoupper($type),
        is_array($data) || is_object($data) ? json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : (string)$data
    );
    error_log($logMessage, 3, $logFile);
}
