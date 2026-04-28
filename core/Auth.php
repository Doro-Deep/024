<?php
/**
 * 权限验证类
 * 负责用户认证和权限检查
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

class Auth {
    /**
     * 当前登录用户信息
     * @var array|null
     */
    private static $currentUser = null;
    
    /**
     * 当前用户角色信息
     * @var array|null
     */
    private static $currentRole = null;
    
    /**
     * 获取当前登录用户
     * 
     * @return array|null 用户信息数组，未登录返回null
     */
    public static function user() {
        if (self::$currentUser !== null) {
            return self::$currentUser;
        }
        
        $userId = Session::get('user_id');
        if ($userId === null) {
            return null;
        }
        
        $db = Database::getInstance();
        $user = $db->fetch(
            'SELECT u.*, r.role_name, r.role_code, r.level as role_level 
             FROM users u 
             LEFT JOIN roles r ON u.role_id = r.id 
             WHERE u.id = ? AND u.status = 1',
            [$userId]
        );
        
        if ($user) {
            self::$currentUser = $user;
        }
        
        return self::$currentUser;
    }
    
    /**
     * 检查用户是否已登录
     * 
     * @return bool
     */
    public static function check() {
        return self::user() !== null;
    }
    
    /**
     * 登录用户
     * 
     * @param string $username 用户名
     * @param string $password 密码
     * @return bool|array 成功返回用户信息，失败返回false
     */
    public static function login($username, $password) {
        $db = Database::getInstance();
        
        // 查找用户
        $user = $db->fetch(
            'SELECT u.*, r.role_name, r.role_code, r.level as role_level 
             FROM users u 
             LEFT JOIN roles r ON u.role_id = r.id 
             WHERE u.username = ?',
            [$username]
        );
        
        if (!$user) {
            self::logLoginAttempt($username, false, '用户不存在');
            return false;
        }
        
        // 检查用户状态
        if ($user['status'] == 0) {
            self::logLoginAttempt($username, false, '用户已被禁用');
            return false;
        }
        
        if ($user['status'] == 2) {
            self::logLoginAttempt($username, false, '用户已被限流');
            return false;
        }
        
        // 验证密码
        if (!password_verify($password, $user['password'])) {
            self::logLoginAttempt($username, false, '密码错误');
            return false;
        }
        
        // 登录成功，更新登录信息
        $db->update('users', [
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => self::getClientIp()
        ], 'id = ?', [$user['id']]);
        
        // 设置Session
        Session::start();
        Session::set('user_id', $user['id']);
        Session::regenerate(true);
        
        // 缓存用户信息
        self::$currentUser = $user;
        
        // 记录登录日志
        self::logLoginAttempt($username, true, '登录成功');
        self::logSystemAction('login', 'auth', '用户登录成功', [
            'user_id' => $user['id'],
            'username' => $user['username']
        ]);
        
        return $user;
    }
    
    /**
     * 退出登录
     * 
     * @return void
     */
    public static function logout() {
        $user = self::user();
        if ($user) {
            self::logSystemAction('logout', 'auth', '用户退出登录', [
                'user_id' => $user['id'],
                'username' => $user['username']
            ]);
        }
        
        self::$currentUser = null;
        Session::destroy();
    }
    
    /**
     * 检查用户是否有指定权限（基于角色级别）
     * 
     * @param string|int $requiredLevel 所需权限级别或角色代码
     * @return bool
     */
    public static function hasPermission($requiredLevel) {
        $user = self::user();
        if (!$user) {
            return false;
        }
        
        // 如果是角色代码，查询对应级别
        if (is_string($requiredLevel)) {
            $db = Database::getInstance();
            $role = $db->fetch('SELECT level FROM roles WHERE role_code = ? LIMIT 1', [$requiredLevel]);
            if (!$role) {
                return false;
            }
            $requiredLevel = $role['level'];
        }
        
        return isset($user['role_level']) && $user['role_level'] >= $requiredLevel;
    }
    
    /**
     * 检查是否是超级管理员
     * 
     * @return bool
     */
    public static function isSuperAdmin() {
        return self::hasPermission('super_admin');
    }
    
    /**
     * 检查是否是管理员
     * 
     * @return bool
     */
    public static function isAdmin() {
        return self::hasPermission('admin');
    }
    
    /**
     * 检查是否是审核员
     * 
     * @return bool
     */
    public static function isAuditor() {
        return self::hasPermission('auditor');
    }
    
    /**
     * 检查是否有审核权限
     * 
     * @return bool
     */
    public static function canAudit() {
        return self::isAdmin() || self::isAuditor() || self::isSuperAdmin();
    }
    
    /**
     * 要求用户已登录，否则跳转到登录页
     * 
     * @param string $redirectUrl 登录后跳转URL
     * @return void
     */
    public static function requireLogin($redirectUrl = null) {
        if (!self::check()) {
            if ($redirectUrl) {
                Session::setFlash('redirect_url', $redirectUrl);
            }
            header('Location: ' . BASE_URL . '/login.php');
            exit;
        }
    }
    
    /**
     * 要求用户有指定权限，否则显示403
     * 
     * @param string|int $requiredLevel 所需权限级别
     * @param string $message 错误消息
     * @return void
     */
    public static function requirePermission($requiredLevel, $message = '您没有权限访问此页面') {
        if (!self::hasPermission($requiredLevel)) {
            if (php_sapi_name() === 'cli') {
                echo $message . "\n";
                exit(1);
            }
            
            // 检查是否是AJAX请求
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => $message,
                    'code' => 403
                ]);
                exit;
            }
            
            Session::setFlash('error', $message);
            header('Location: ' . BASE_URL . '/index.php');
            exit;
        }
    }
    
    /**
     * 获取客户端IP地址
     * 
     * @return string
     */
    public static function getClientIp() {
        $ip = '';
        if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        } elseif (isset($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (isset($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        }
        
        // 处理多个IP的情况
        if (strpos($ip, ',') !== false) {
            $ips = explode(',', $ip);
            $ip = trim(end($ips));
        }
        
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '127.0.0.1';
    }
    
    /**
     * 记录登录尝试日志
     * 
     * @param string $username 用户名
     * @param bool $success 是否成功
     * @param string $reason 原因
     * @return void
     */
    private static function logLoginAttempt($username, $success, $reason = '') {
        $db = Database::getInstance();
        $user = self::user();
        
        $db->insert('system_logs', [
            'user_id' => $user ? $user['id'] : null,
            'username' => $username,
            'action' => $success ? 'login_success' : 'login_failed',
            'module' => 'auth',
            'description' => $reason,
            'ip_address' => self::getClientIp(),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'] : '',
            'status' => $success ? 1 : 0,
            'error_message' => $success ? '' : $reason
        ]);
    }
    
    /**
     * 记录系统操作日志
     * 
     * @param string $action 操作类型
     * @param string $module 模块
     * @param string $description 描述
     * @param array $requestData 请求数据
     * @return void
     */
    public static function logSystemAction($action, $module, $description = '', $requestData = []) {
        $db = Database::getInstance();
        $user = self::user();
        
        $db->insert('system_logs', [
            'user_id' => $user ? $user['id'] : null,
            'username' => $user ? $user['username'] : '',
            'action' => $action,
            'module' => $module,
            'description' => $description,
            'request_data' => !empty($requestData) ? json_encode($requestData, JSON_UNESCAPED_UNICODE) : null,
            'ip_address' => self::getClientIp(),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 500) : '',
            'status' => 1
        ]);
    }
    
    /**
     * 生成密码哈希
     * 
     * @param string $password 原始密码
     * @return string
     */
    public static function hashPassword($password) {
        return password_hash($password, PASSWORD_BCRYPT, [
            'cost' => PASSWORD_HASH_COST
        ]);
    }
    
    /**
     * 验证密码
     * 
     * @param string $password 原始密码
     * @param string $hash 哈希值
     * @return bool
     */
    public static function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
}
