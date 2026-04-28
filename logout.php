<?php
/**
 * 退出登录页面
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

require_once __DIR__ . '/includes/init.php';

// 记录登出日志
if (Auth::check()) {
    Auth::logSystemAction('logout', 'auth', '用户退出登录');
}

// 退出登录
Auth::logout();

// 设置成功消息
Session::setFlash('message', [
    'type' => 'success',
    'text' => '您已成功退出登录'
]);

// 跳转到登录页
header('Location: ' . BASE_URL . '/login.php');
exit;
