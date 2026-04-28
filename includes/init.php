<?php
/**
 * 应用初始化文件
 * 加载所有必要的类库和配置
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

// 加载配置文件
require_once dirname(__DIR__) . '/config/config.php';

// 自动加载类
spl_autoload_register(function ($className) {
    $classMap = [
        'Database' => CORE_PATH . '/Database.php',
        'Session' => CORE_PATH . '/Session.php',
        'Auth' => CORE_PATH . '/Auth.php',
        'Model' => CORE_PATH . '/Model.php',
        'SensitiveWordFilter' => CORE_PATH . '/SensitiveWordFilter.php',
    ];
    
    if (isset($classMap[$className])) {
        require_once $classMap[$className];
        return;
    }
    
    // 尝试从models目录加载
    $modelFile = MODEL_PATH . '/' . $className . '.php';
    if (file_exists($modelFile)) {
        require_once $modelFile;
        return;
    }
    
    // 尝试从controllers目录加载
    $controllerFile = CONTROLLER_PATH . '/' . $className . '.php';
    if (file_exists($controllerFile)) {
        require_once $controllerFile;
        return;
    }
});

// 启动Session
Session::start();

// 加载公共函数
require_once INCLUDES_PATH . '/functions.php';

// 设置错误处理
if (APP_DEBUG) {
    set_error_handler(function ($errno, $errstr, $errfile, $errline) {
        if (!(error_reporting() & $errno)) {
            return false;
        }
        
        $errorTypes = [
            E_ERROR => 'E_ERROR',
            E_WARNING => 'E_WARNING',
            E_PARSE => 'E_PARSE',
            E_NOTICE => 'E_NOTICE',
            E_CORE_ERROR => 'E_CORE_ERROR',
            E_CORE_WARNING => 'E_CORE_WARNING',
            E_COMPILE_ERROR => 'E_COMPILE_ERROR',
            E_COMPILE_WARNING => 'E_COMPILE_WARNING',
            E_USER_ERROR => 'E_USER_ERROR',
            E_USER_WARNING => 'E_USER_WARNING',
            E_USER_NOTICE => 'E_USER_NOTICE',
            E_STRICT => 'E_STRICT',
            E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
            E_DEPRECATED => 'E_DEPRECATED',
            E_USER_DEPRECATED => 'E_USER_DEPRECATED'
        ];
        
        $type = $errorTypes[$errno] ?? 'Unknown';
        $message = sprintf("[%s] %s in %s on line %d\n", $type, $errstr, $errfile, $errline);
        
        // 记录日志
        $logFile = LOG_PATH . '/error_' . date('Y-m-d') . '.log';
        error_log($message, 3, $logFile);
        
        // 调试模式显示错误
        echo '<div style="background:#ffcccc;padding:10px;margin:5px;border:1px solid #ff0000;">';
        echo '<strong>PHP Error:</strong> ' . e($errstr) . '<br>';
        echo '<strong>File:</strong> ' . e($errfile) . '<br>';
        echo '<strong>Line:</strong> ' . $errline;
        echo '</div>';
        
        return true;
    });
    
    set_exception_handler(function ($exception) {
        $message = sprintf(
            "[Uncaught Exception] %s in %s on line %d\nStack trace:\n%s",
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine(),
            $exception->getTraceAsString()
        );
        
        $logFile = LOG_PATH . '/exception_' . date('Y-m-d') . '.log';
        error_log($message, 3, $logFile);
        
        echo '<div style="background:#ffcccc;padding:10px;margin:5px;border:1px solid #ff0000;">';
        echo '<h3>Uncaught Exception</h3>';
        echo '<p><strong>Message:</strong> ' . e($exception->getMessage()) . '</p>';
        echo '<p><strong>File:</strong> ' . e($exception->getFile()) . '</p>';
        echo '<p><strong>Line:</strong> ' . $exception->getLine() . '</p>';
        echo '<pre>' . e($exception->getTraceAsString()) . '</pre>';
        echo '</div>';
    });
}

// 输出缓冲区
if (!ob_get_level()) {
    ob_start();
}
