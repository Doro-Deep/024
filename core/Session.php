<?php
/**
 * Session管理类
 * 提供安全的Session操作接口
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

class Session {
    /**
     * Session是否已启动
     * @var bool
     */
    private static $started = false;
    
    /**
     * 启动Session
     * 
     * @return void
     */
    public static function start() {
        if (self::$started) {
            return;
        }
        
        // 设置Session名称
        if (session_name() !== SESSION_NAME) {
            session_name(SESSION_NAME);
        }
        
        // 设置Session安全选项
        ini_set('session.use_only_cookies', 1);
        ini_set('session.use_strict_mode', 1);
        ini_set('session.cookie_httponly', 1);
        ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) ? 1 : 0);
        ini_set('session.cookie_samesite', 'Lax');
        
        // 设置Session生命周期
        session_set_cookie_params(
            SESSION_LIFETIME,
            '/',
            '',
            isset($_SERVER['HTTPS']),
            true
        );
        
        // 启动Session
        session_start();
        
        // 防止Session固定攻击
        if (!isset($_SESSION['_created_at'])) {
            self::regenerate(true);
        }
        
        // 定期刷新Session ID
        $refreshInterval = 1800; // 30分钟
        if (isset($_SESSION['_last_regenerate']) && 
            (time() - $_SESSION['_last_regenerate'] > $refreshInterval)) {
            self::regenerate(true);
        }
        
        self::$started = true;
    }
    
    /**
     * 检查Session是否已启动
     * 
     * @return bool
     */
    public static function isStarted() {
        return self::$started;
    }
    
    /**
     * 设置Session值
     * 
     * @param string $key 键名
     * @param mixed $value 值
     * @return void
     */
    public static function set($key, $value) {
        if (!self::$started) {
            self::start();
        }
        $_SESSION[$key] = $value;
    }
    
    /**
     * 获取Session值
     * 
     * @param string $key 键名
     * @param mixed $default 默认值
     * @return mixed
     */
    public static function get($key, $default = null) {
        if (!self::$started) {
            self::start();
        }
        return isset($_SESSION[$key]) ? $_SESSION[$key] : $default;
    }
    
    /**
     * 检查Session键是否存在
     * 
     * @param string $key 键名
     * @return bool
     */
    public static function has($key) {
        if (!self::$started) {
            self::start();
        }
        return isset($_SESSION[$key]);
    }
    
    /**
     * 删除Session值
     * 
     * @param string $key 键名
     * @return void
     */
    public static function remove($key) {
        if (!self::$started) {
            self::start();
        }
        if (isset($_SESSION[$key])) {
            unset($_SESSION[$key]);
        }
    }
    
    /**
     * 清空所有Session数据
     * 
     * @return void
     */
    public static function clear() {
        if (!self::$started) {
            self::start();
        }
        $_SESSION = [];
    }
    
    /**
     * 重新生成Session ID
     * 
     * @param bool $deleteOldSession 是否删除旧的Session数据
     * @return bool
     */
    public static function regenerate($deleteOldSession = true) {
        if (!self::$started) {
            self::start();
        }
        $result = session_regenerate_id($deleteOldSession);
        $_SESSION['_created_at'] = time();
        $_SESSION['_last_regenerate'] = time();
        return $result;
    }
    
    /**
     * 销毁Session
     * 
     * @return void
     */
    public static function destroy() {
        if (!self::$started) {
            self::start();
        }
        
        // 清空Session数据
        $_SESSION = [];
        
        // 删除Session Cookie
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        
        // 销毁Session
        session_destroy();
        self::$started = false;
    }
    
    /**
     * 获取Session ID
     * 
     * @return string
     */
    public static function getId() {
        if (!self::$started) {
            self::start();
        }
        return session_id();
    }
    
    /**
     * 设置Flash消息（一次性消息）
     * 
     * @param string $key 键名
     * @param mixed $value 值
     * @return void
     */
    public static function setFlash($key, $value) {
        self::set('_flash_' . $key, [
            'value' => $value,
            'count' => 0
        ]);
    }
    
    /**
     * 获取Flash消息
     * 
     * @param string $key 键名
     * @param mixed $default 默认值
     * @return mixed
     */
    public static function getFlash($key, $default = null) {
        $flashKey = '_flash_' . $key;
        $flash = self::get($flashKey);
        
        if ($flash === null) {
            return $default;
        }
        
        // 增加访问计数
        $flash['count']++;
        
        // 如果访问超过1次，则删除
        if ($flash['count'] > 1) {
            self::remove($flashKey);
        } else {
            self::set($flashKey, $flash);
        }
        
        return $flash['value'];
    }
    
    /**
     * 检查是否有Flash消息
     * 
     * @param string $key 键名
     * @return bool
     */
    public static function hasFlash($key) {
        return self::has('_flash_' . $key);
    }
}
