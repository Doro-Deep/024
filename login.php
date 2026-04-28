<?php
/**
 * 登录页面
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

require_once __DIR__ . '/includes/init.php';

// 检查是否已登录
if (Auth::check()) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$error = '';
$message = Session::getFlash('message');

// 处理登录请求
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 验证CSRF令牌
    if (!csrf_verify()) {
        $error = '安全验证失败，请刷新页面重试';
    } else {
        $username = trim(input('username', '', 'post'));
        $password = input('password', '', 'post');
        $remember = input('remember', 0, 'post');
        
        // 验证输入
        if (empty($username)) {
            $error = '请输入用户名';
        } elseif (empty($password)) {
            $error = '请输入密码';
        } else {
            // 尝试登录
            $user = Auth::login($username, $password);
            
            if ($user) {
                // 登录成功
                Session::setFlash('message', [
                    'type' => 'success',
                    'text' => '登录成功，欢迎回来！'
                ]);
                
                // 记住登录状态
                if ($remember) {
                    // 这里可以实现记住密码功能
                }
                
                header('Location: ' . BASE_URL . '/index.php');
                exit;
            } else {
                $error = '用户名或密码错误';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title>登录 - 校园内容安全审核过滤系统</title>
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/style.css">
    <style>
        .login-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
        }
        .login-card {
            width: 100%;
            max-width: 420px;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
        }
        .login-header {
            padding: 40px 40px 20px;
            text-align: center;
        }
        .login-logo {
            width: 72px;
            height: 72px;
            margin: 0 auto 20px;
            background: linear-gradient(135deg, #409eff, #67c23a);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 28px;
            font-weight: bold;
            box-shadow: 0 8px 24px rgba(64, 158, 255, 0.3);
        }
        .login-title {
            font-size: 24px;
            font-weight: 600;
            color: #303133;
            margin-bottom: 8px;
        }
        .login-subtitle {
            color: #909399;
            font-size: 14px;
        }
        .login-body {
            padding: 20px 40px 40px;
        }
        .login-footer {
            padding: 20px 40px;
            background: #fafafa;
            text-align: center;
            color: #909399;
            font-size: 12px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #606266;
        }
        .form-control {
            width: 100%;
            height: 44px;
            padding: 10px 16px;
            font-size: 14px;
            border: 1px solid #dcdfe6;
            border-radius: 8px;
            transition: border-color 0.3s, box-shadow 0.3s;
        }
        .form-control:focus {
            outline: none;
            border-color: #409eff;
            box-shadow: 0 0 0 3px rgba(64, 158, 255, 0.1);
        }
        .input-icon {
            position: relative;
        }
        .input-icon .form-control {
            padding-left: 44px;
        }
        .input-icon .icon {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #c0c4cc;
            font-size: 18px;
        }
        .btn-login {
            width: 100%;
            height: 44px;
            font-size: 16px;
            font-weight: 500;
            border: none;
            border-radius: 8px;
            background: linear-gradient(135deg, #409eff, #66b1ff);
            color: #fff;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 4px 12px rgba(64, 158, 255, 0.3);
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(64, 158, 255, 0.4);
        }
        .btn-login:active {
            transform: translateY(0);
        }
        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .alert-danger {
            background: #fef0f0;
            color: #f56c6c;
            border: 1px solid #fde2e2;
        }
        .alert-success {
            background: #f0f9eb;
            color: #67c23a;
            border: 1px solid #e1f3d8;
        }
        .alert-icon {
            margin-right: 8px;
            font-size: 16px;
        }
        .checkbox-group {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .checkbox-item {
            display: flex;
            align-items: center;
            cursor: pointer;
        }
        .checkbox-item input {
            margin-right: 8px;
        }
        .forgot-link {
            color: #909399;
            font-size: 14px;
            text-decoration: none;
        }
        .forgot-link:hover {
            color: #409eff;
        }
        .demo-accounts {
            margin-top: 24px;
            padding: 16px;
            background: #f5f7fa;
            border-radius: 8px;
        }
        .demo-accounts h4 {
            margin-bottom: 12px;
            color: #606266;
            font-size: 13px;
        }
        .demo-account {
            display: flex;
            justify-content: space-between;
            padding: 8px 12px;
            background: #fff;
            border-radius: 4px;
            margin-bottom: 8px;
            font-size: 13px;
        }
        .demo-account:last-child {
            margin-bottom: 0;
        }
        .demo-role {
            color: #909399;
        }
    </style>
</head>
<body class="login-page">
    <div class="login-card">
        <div class="login-header">
            <div class="login-logo">审</div>
            <h1 class="login-title">校园内容安全审核系统</h1>
            <p class="login-subtitle">请登录您的账户以继续</p>
        </div>
        
        <div class="login-body">
            <?php if ($error): ?>
            <div class="alert alert-danger">
                <span class="alert-icon">✕</span>
                <?php echo e($error); ?>
            </div>
            <?php endif; ?>
            
            <?php if ($message): ?>
            <div class="alert alert-<?php echo e($message['type']); ?>">
                <span class="alert-icon"><?php echo $message['type'] === 'success' ? '✓' : '⚠'; ?></span>
                <?php echo e($message['text']); ?>
            </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <?php echo csrf_field(); ?>
                
                <div class="form-group">
                    <label class="form-label">用户名</label>
                    <div class="input-icon">
                        <span class="icon">👤</span>
                        <input type="text" 
                               name="username" 
                               class="form-control" 
                               placeholder="请输入用户名" 
                               value="<?php echo e(input('username')); ?>"
                               required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">密码</label>
                    <div class="input-icon">
                        <span class="icon">🔒</span>
                        <input type="password" 
                               name="password" 
                               class="form-control" 
                               placeholder="请输入密码"
                               required>
                    </div>
                </div>
                
                <div class="checkbox-group">
                    <label class="checkbox-item">
                        <input type="checkbox" name="remember" value="1">
                        <span>记住我</span>
                    </label>
                    <a href="#" class="forgot-link">忘记密码？</a>
                </div>
                
                <button type="submit" class="btn-login">登 录</button>
            </form>
            
            <div class="demo-accounts">
                <h4>🗝️ 演示账户（密码均为: password）</h4>
                <div class="demo-account">
                    <span>super_admin</span>
                    <span class="demo-role">超级管理员</span>
                </div>
                <div class="demo-account">
                    <span>admin</span>
                    <span class="demo-role">系统管理员</span>
                </div>
                <div class="demo-account">
                    <span>auditor</span>
                    <span class="demo-role">审核员</span>
                </div>
            </div>
        </div>
        
        <div class="login-footer">
            <p>© 2026 校园内容安全审核过滤系统 | 仅供学习使用</p>
        </div>
    </div>
    
    <script src="<?php echo ASSETS_URL; ?>/js/main.js"></script>
</body>
</html>
