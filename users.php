<?php
/**
 * 用户管理页面
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

require_once __DIR__ . '/includes/init.php';

// 检查登录和权限
Auth::requireLogin();
Auth::requirePermission('admin', '您没有管理用户的权限');

$user = Auth::user();
$userModel = new UserModel();
$rateLimitModel = new RateLimitModel();

$action = input('action', 'list');
$error = '';
$message = '';

// 处理用户操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 验证CSRF令牌
    if (!csrf_verify()) {
        $error = '安全验证失败，请刷新页面重试';
    } else {
        $userAction = input('user_action', '', 'post');
        
        if ($userAction === 'add' || $userAction === 'edit') {
            $username = trim(input('username', '', 'post'));
            $password = input('password', '', 'post');
            $email = trim(input('email', '', 'post'));
            $phone = trim(input('phone', '', 'post'));
            $realName = trim(input('real_name', '', 'post'));
            $studentId = trim(input('student_id', '', 'post'));
            $roleId = (int)input('role_id', 6, 'post');
            $status = (int)input('status', 1, 'post');
            
            if (empty($username)) {
                $error = '用户名不能为空';
            } elseif ($userAction === 'add' && empty($password)) {
                $error = '密码不能为空';
            } else {
                $data = [
                    'username' => $username,
                    'email' => $email,
                    'phone' => $phone,
                    'real_name' => $realName,
                    'student_id' => $studentId,
                    'role_id' => $roleId,
                    'status' => $status
                ];
                
                if ($userAction === 'add') {
                    if ($userModel->usernameExists($username)) {
                        $error = '用户名已存在';
                    } else {
                        $data['password'] = $password;
                        $userId = $userModel->createUser($data);
                        if ($userId) {
                            $message = [
                                'type' => 'success',
                                'text' => '用户添加成功'
                            ];
                        } else {
                            $error = '添加失败';
                        }
                    }
                } else {
                    $userId = (int)input('user_id', 0, 'post');
                    if ($userId > 0) {
                        if ($userModel->usernameExists($username, $userId)) {
                            $error = '用户名已存在';
                        } else {
                            if (!empty($password)) {
                                $userModel->updatePassword($userId, $password);
                            }
                            $result = $userModel->update($userId, $data);
                            if ($result) {
                                $message = [
                                    'type' => 'success',
                                    'text' => '用户更新成功'
                                ];
                            } else {
                                $error = '更新失败';
                            }
                        }
                    }
                }
            }
        } elseif ($userAction === 'delete') {
            $userId = (int)input('user_id', 0, 'post');
            if ($userId > 0) {
                if ($userId == $user['id']) {
                    $error = '不能删除当前登录的用户';
                } else {
                    $result = $userModel->delete($userId);
                    if ($result) {
                        $message = [
                            'type' => 'success',
                            'text' => '用户删除成功'
                        ];
                    } else {
                        $error = '删除失败';
                    }
                }
            }
        } elseif ($userAction === 'reset_violation') {
            $userId = (int)input('user_id', 0, 'post');
            if ($userId > 0) {
                $result = $userModel->resetViolation($userId);
                if ($result) {
                    $message = [
                        'type' => 'success',
                        'text' => '用户违规记录已重置'
                    ];
                } else {
                    $error = '操作失败';
                }
            }
        } elseif ($userAction === 'limit') {
            $userId = (int)input('user_id', 0, 'post');
            $reason = trim(input('reason', '', 'post'));
            $duration = (int)input('duration', 3600, 'post');
            
            if ($userId > 0) {
                $result = $rateLimitModel->limitUser($userId, 'publish', $reason, $duration);
                if ($result) {
                    $message = [
                        'type' => 'success',
                        'text' => '用户已被限流'
                    ];
                } else {
                    $error = '操作失败';
                }
            }
        } elseif ($userAction === 'unlimit') {
            $userId = (int)input('user_id', 0, 'post');
            if ($userId > 0) {
                $rateLimitModel->unlimitUser($userId);
                $userModel->update($userId, ['status' => 1]);
                $message = [
                    'type' => 'success',
                    'text' => '用户限流已解除'
                ];
            }
        }
    }
}

// 获取用户列表
$page = (int)input('page', 1);
$pageSize = 20;

$filters = [
    'keyword' => input('keyword'),
    'role_id' => input('role_id', '', 'get'),
    'status' => input('status', '', 'get')
];

$userList = $userModel->getUserList($page, $pageSize, $filters);
$roles = $userModel->getAllRoles();
$violationUsers = $userModel->getViolationUsers();

// 获取编辑的用户
$editUser = null;
if ($action === 'edit') {
    $userId = (int)input('id', 0);
    if ($userId > 0) {
        $editUser = $userModel->findWithRole($userId);
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title>用户管理 - 校园内容安全审核过滤系统</title>
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/style.css">
</head>
<body>
    <!-- 头部导航 -->
    <header class="header">
        <div class="header-inner">
            <div class="logo">
                <div class="logo-icon">审</div>
                <span>校园内容安全审核系统</span>
            </div>
            <div class="nav">
                <a href="<?php echo BASE_URL; ?>/index.php" class="nav-link">仪表盘</a>
                <a href="<?php echo BASE_URL; ?>/content.php" class="nav-link">内容管理</a>
                <?php if (Auth::canAudit()): ?>
                <a href="<?php echo BASE_URL; ?>/audit.php" class="nav-link">内容审核</a>
                <?php endif; ?>
                <a href="<?php echo BASE_URL; ?>/words.php" class="nav-link">敏感词管理</a>
                <a href="<?php echo BASE_URL; ?>/users.php" class="nav-link active">用户管理</a>
                <a href="<?php echo BASE_URL; ?>/logs.php" class="nav-link">系统日志</a>
                <div class="user-dropdown">
                    <div class="user-info">
                        <div class="user-avatar"><?php echo e(mb_substr($user['username'], 0, 1)); ?></div>
                        <span><?php echo e($user['real_name'] ?: $user['username']); ?></span>
                    </div>
                    <div class="user-menu">
                        <a href="<?php echo BASE_URL; ?>/logout.php" class="user-menu-item" style="color: #f56c6c;">🚪 退出登录</a>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- 主内容区 -->
    <main class="main-content" style="padding: 20px;">
        <div class="container" style="max-width: 1400px; margin: 0 auto;">
            <!-- 页面标题 -->
            <div class="page-header">
                <h1 class="page-title">用户管理</h1>
                <p class="page-description">管理系统用户，分配角色权限，处理违规用户</p>
            </div>

            <!-- 消息提示 -->
            <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo e($error); ?></div>
            <?php endif; ?>
            
            <?php 
            $flashMessage = Session::getFlash('message');
            if ($flashMessage || $message): 
                $msg = $flashMessage ?: $message;
            ?>
            <div class="alert alert-<?php echo e($msg['type']); ?>">
                <?php echo e($msg['text']); ?>
            </div>
            <?php endif; ?>

            <?php if ($action === 'add' || $action === 'edit'): ?>
            <!-- 添加/编辑用户表单 -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <?php echo $action === 'add' ? '➕ 添加用户' : '✏️ 编辑用户'; ?>
                    </h3>
                    <a href="<?php echo BASE_URL; ?>/users.php" class="btn btn-sm btn-default">返回列表</a>
                </div>
                <div class="card-body">
                    <form method="POST" action="<?php echo BASE_URL; ?>/users.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="user_action" value="<?php echo $action; ?>">
                        <?php if ($action === 'edit' && $editUser): ?>
                        <input type="hidden" name="user_id" value="<?php echo $editUser['id']; ?>">
                        <?php endif; ?>
                        
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                            <div class="form-group">
                                <label class="form-label">用户名 <span style="color: #f56c6c;">*</span></label>
                                <input type="text" 
                                       name="username" 
                                       class="form-control" 
                                       placeholder="请输入用户名"
                                       value="<?php echo e($editUser['username'] ?? input('username')); ?>"
                                       <?php echo $action === 'edit' ? 'readonly' : ''; ?>
                                       required>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">密码 <?php echo $action === 'edit' ? '(留空表示不修改)' : '<span style="color: #f56c6c;">*</span>'; ?></label>
                                <input type="password" 
                                       name="password" 
                                       class="form-control" 
                                       placeholder="请输入密码">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">真实姓名</label>
                                <input type="text" 
                                       name="real_name" 
                                       class="form-control" 
                                       placeholder="请输入真实姓名"
                                       value="<?php echo e($editUser['real_name'] ?? input('real_name')); ?>">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">学号</label>
                                <input type="text" 
                                       name="student_id" 
                                       class="form-control" 
                                       placeholder="请输入学号"
                                       value="<?php echo e($editUser['student_id'] ?? input('student_id')); ?>">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">邮箱</label>
                                <input type="email" 
                                       name="email" 
                                       class="form-control" 
                                       placeholder="请输入邮箱"
                                       value="<?php echo e($editUser['email'] ?? input('email')); ?>">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">手机号</label>
                                <input type="tel" 
                                       name="phone" 
                                       class="form-control" 
                                       placeholder="请输入手机号"
                                       value="<?php echo e($editUser['phone'] ?? input('phone')); ?>">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">角色</label>
                                <select name="role_id" class="form-control">
                                    <?php foreach ($roles as $role): ?>
                                    <?php if ($role['level'] <= $user['role_level'] || Auth::isSuperAdmin()): ?>
                                    <option value="<?php echo $role['id']; ?>"
                                        <?php echo isset($editUser['role_id']) && $editUser['role_id'] == $role['id'] ? 'selected' : ''; ?>>
                                        <?php echo e($role['role_name']); ?> (权限级别: <?php echo $role['level']; ?>)
                                    </option>
                                    <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">状态</label>
                                <select name="status" class="form-control">
                                    <option value="1" <?php echo (!isset($editUser['status']) || $editUser['status'] == 1) ? 'selected' : ''; ?>>正常</option>
                                    <option value="2" <?php echo (isset($editUser['status']) && $editUser['status'] == 2) ? 'selected' : ''; ?>>限流</option>
                                    <option value="0" <?php echo (isset($editUser['status']) && $editUser['status'] == 0) ? 'selected' : ''; ?>>禁用</option>
                                </select>
                            </div>
                            
                            <?php if ($editUser && $editUser['violation_count'] > 0): ?>
                            <div class="form-group">
                                <label class="form-label">违规记录</label>
                                <div style="padding: 12px; background: #fef0f0; border-radius: 4px; color: #f56c6c;">
                                    累计违规 <?php echo $editUser['violation_count']; ?> 次
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 0;">
                            <button type="submit" class="btn btn-primary">
                                💾 保存
                            </button>
                            <a href="<?php echo BASE_URL; ?>/users.php" class="btn btn-default" style="margin-left: 12px;">
                                取消
                            </a>
                        </div>
                    </form>
                </div>
            </div>
            <?php else: ?>
            <!-- 违规用户警告 -->
            <?php if (!empty($violationUsers)): ?>
            <div class="alert alert-warning">
                <strong>⚠️ 违规用户警告：</strong>
                有 <?php echo count($violationUsers); ?> 位用户存在违规记录
            </div>
            <?php endif; ?>

            <!-- 搜索和筛选 -->
            <div class="search-form">
                <form method="GET" action="<?php echo BASE_URL; ?>/users.php">
                    <div class="search-row">
                        <div class="search-item">
                            <label class="form-label">关键词</label>
                            <input type="text" 
                                   name="keyword" 
                                   class="form-control" 
                                   placeholder="搜索用户名、姓名、邮箱..."
                                   value="<?php echo e($filters['keyword']); ?>">
                        </div>
                        <div class="search-item">
                            <label class="form-label">角色</label>
                            <select name="role_id" class="form-control">
                                <option value="">全部角色</option>
                                <?php foreach ($roles as $role): ?>
                                <option value="<?php echo $role['id']; ?>"
                                        <?php echo $filters['role_id'] == $role['id'] ? 'selected' : ''; ?>>
                                    <?php echo e($role['role_name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="search-item">
                            <label class="form-label">状态</label>
                            <select name="status" class="form-control">
                                <option value="">全部状态</option>
                                <option value="1" <?php echo $filters['status'] === '1' ? 'selected' : ''; ?>>正常</option>
                                <option value="2" <?php echo $filters['status'] === '2' ? 'selected' : ''; ?>>限流</option>
                                <option value="0" <?php echo $filters['status'] === '0' ? 'selected' : ''; ?>>禁用</option>
                            </select>
                        </div>
                        <div class="search-actions">
                            <button type="submit" class="btn btn-primary">🔍 搜索</button>
                            <a href="<?php echo BASE_URL; ?>/users.php" class="btn btn-default">重置</a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- 操作栏 -->
            <div class="action-bar">
                <div class="action-left">
                    <a href="<?php echo BASE_URL; ?>/users.php?action=add" class="btn btn-primary">
                        ➕ 添加用户
                    </a>
                </div>
                <div class="action-right">
                    <span style="color: #909399; font-size: 14px;">
                        共 <?php echo $userList['pagination']['total']; ?> 位用户
                    </span>
                </div>
            </div>

            <!-- 用户列表 -->
            <div class="card">
                <div class="card-body">
                    <?php if (!empty($userList['data'])): ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th width="80">ID</th>
                                <th>用户名</th>
                                <th width="120">角色</th>
                                <th width="100">违规次数</th>
                                <th width="100">状态</th>
                                <th width="150">最后登录</th>
                                <th width="200">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($userList['data'] as $u): ?>
                            <tr>
                                <td><?php echo $u['id']; ?></td>
                                <td>
                                    <div style="display: flex; align-items: center;">
                                        <div style="width: 36px; height: 36px; border-radius: 50%; background: linear-gradient(135deg, #409eff, #67c23a); display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 500; margin-right: 12px;">
                                            <?php echo e(mb_substr($u['username'], 0, 1)); ?>
                                        </div>
                                        <div>
                                            <div style="font-weight: 500;"><?php echo e($u['username']); ?></div>
                                            <div style="font-size: 12px; color: #909399;">
                                                <?php if ($u['real_name']): ?>
                                                <?php echo e($u['real_name']); ?>
                                                <?php endif; ?>
                                                <?php if ($u['email']): ?>
                                                | <?php echo e($u['email']); ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-primary">
                                        <?php echo e($u['role_name']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($u['violation_count'] > 0): ?>
                                    <span class="badge badge-danger">
                                        <?php echo $u['violation_count']; ?> 次
                                    </span>
                                    <?php else: ?>
                                    <span class="badge badge-success">0 次</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($u['status'] == 1): ?>
                                    <span class="badge badge-success">正常</span>
                                    <?php elseif ($u['status'] == 2): ?>
                                    <span class="badge badge-warning">限流</span>
                                    <?php else: ?>
                                    <span class="badge badge-danger">禁用</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo $u['last_login_at'] ? time_ago($u['last_login_at']) : '-'; ?>
                                </td>
                                <td>
                                    <a href="<?php echo BASE_URL; ?>/users.php?action=edit&id=<?php echo $u['id']; ?>" 
                                       class="btn btn-sm btn-info">
                                        编辑
                                    </a>
                                    
                                    <?php if ($u['violation_count'] > 0): ?>
                                    <form method="POST" action="<?php echo BASE_URL; ?>/users.php" style="display: inline;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="user_action" value="reset_violation">
                                        <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-default" 
                                                onclick="return confirm('确定要重置该用户的违规记录吗？');">
                                            重置违规
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    
                                    <?php if ($u['status'] == 2 || $u['status'] == 0): ?>
                                    <form method="POST" action="<?php echo BASE_URL; ?>/users.php" style="display: inline;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="user_action" value="unlimit">
                                        <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-success"
                                                onclick="return confirm('确定要解除该用户的限流吗？');">
                                            解除限流
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    
                                    <?php if ($u['id'] != $user['id']): ?>
                                    <form method="POST" action="<?php echo BASE_URL; ?>/users.php" 
                                          style="display: inline;"
                                          onsubmit="return confirm('确定要删除该用户吗？此操作不可恢复。');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="user_action" value="delete">
                                        <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">
                                            删除
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <!-- 分页 -->
                    <?php if ($userList['pagination']['total_pages'] > 1): ?>
                    <div style="margin-top: 20px; display: flex; justify-content: center;">
                        <?php
                        $pagination = $userList['pagination'];
                        $currentPage = $pagination['current_page'];
                        $totalPages = $pagination['total_pages'];
                        
                        $queryParams = $_GET;
                        $queryParams['page'] = '';
                        $baseUrl = BASE_URL . '/users.php?' . http_build_query($queryParams);
                        
                        if ($currentPage > 1):
                        ?>
                        <a href="<?php echo $baseUrl; ?>&page=<?php echo $currentPage - 1; ?>" 
                           class="btn btn-sm btn-default" 
                           style="margin-right: 4px;">
                            上一页
                        </a>
                        <?php endif; ?>
                        
                        <?php
                        $startPage = max(1, $currentPage - 2);
                        $endPage = min($totalPages, $currentPage + 2);
                        
                        for ($i = $startPage; $i <= $endPage; $i++):
                        ?>
                        <a href="<?php echo $baseUrl; ?>&page=<?php echo $i; ?>" 
                           class="btn btn-sm <?php echo $i == $currentPage ? 'btn-primary' : 'btn-default'; ?>" 
                           style="margin-right: 4px;">
                            <?php echo $i; ?>
                        </a>
                        <?php endfor; ?>
                        
                        <?php if ($currentPage < $totalPages): ?>
                        <a href="<?php echo $baseUrl; ?>&page=<?php echo $currentPage + 1; ?>" 
                           class="btn btn-sm btn-default">
                            下一页
                        </a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-icon">👥</div>
                        <h4>暂无用户</h4>
                        <p style="margin-top: 8px;">
                            <a href="<?php echo BASE_URL; ?>/users.php?action=add" class="btn btn-primary">
                                添加第一个用户
                            </a>
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <script src="<?php echo ASSETS_URL; ?>/js/main.js"></script>
</body>
</html>
