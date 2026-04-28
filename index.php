<?php
/**
 * 首页/仪表盘
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

require_once __DIR__ . '/includes/init.php';

// 检查登录
Auth::requireLogin();

$user = Auth::user();
$contentModel = new ContentModel();
$systemLogModel = new SystemLogModel();

// 获取统计数据
$todayStats = $contentModel->getTodayStatistics();
$auditStats = $contentModel->getAuditStatistics();

// 获取最近的审核记录
$recentContents = $contentModel->getContentList(1, 10, [
    'audit_status' => ''
]);

// 获取系统日志
$recentLogs = $systemLogModel->getLogList(1, 10);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title>仪表盘 - 校园内容安全审核过滤系统</title>
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/style.css">
    <style>
        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: linear-gradient(135deg, #fff 0%, #f5f7fa 100%);
            border-radius: 12px;
            padding: 24px;
            display: flex;
            align-items: center;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.05);
            border: 1px solid #ebeef5;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
        }
        .stat-icon {
            width: 64px;
            height: 64px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            margin-right: 20px;
            flex-shrink: 0;
        }
        .stat-icon-primary {
            background: linear-gradient(135deg, #409eff 0%, #66b1ff 100%);
        }
        .stat-icon-success {
            background: linear-gradient(135deg, #67c23a 0%, #85ce61 100%);
        }
        .stat-icon-danger {
            background: linear-gradient(135deg, #f56c6c 0%, #f78989 100%);
        }
        .stat-icon-warning {
            background: linear-gradient(135deg, #e6a23c 0%, #ebb563 100%);
        }
        .stat-info {
            flex: 1;
        }
        .stat-value {
            font-size: 32px;
            font-weight: 700;
            color: #303133;
            line-height: 1.2;
        }
        .stat-label {
            font-size: 14px;
            color: #909399;
            margin-top: 4px;
        }
        .stat-change {
            font-size: 12px;
            margin-top: 8px;
            display: flex;
            align-items: center;
        }
        .stat-change.up {
            color: #67c23a;
        }
        .stat-change.down {
            color: #f56c6c;
        }
        .card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.05);
            border: 1px solid #ebeef5;
            overflow: hidden;
        }
        .card-header {
            padding: 16px 20px;
            border-bottom: 1px solid #ebeef5;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .card-title {
            font-size: 16px;
            font-weight: 600;
            color: #303133;
        }
        .card-body {
            padding: 20px;
        }
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        .table th,
        .table td {
            padding: 12px 16px;
            text-align: left;
            border-bottom: 1px solid #ebeef5;
        }
        .table th {
            background: #fafafa;
            font-weight: 600;
            color: #909399;
            font-size: 13px;
        }
        .table tr:hover {
            background: #fafafa;
        }
        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }
        .badge-primary { background: #ecf5ff; color: #409eff; }
        .badge-success { background: #f0f9eb; color: #67c23a; }
        .badge-danger { background: #fef0f0; color: #f56c6c; }
        .badge-warning { background: #fdf6ec; color: #e6a23c; }
        .badge-info { background: #f4f4f5; color: #909399; }
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #909399;
        }
        .empty-icon {
            font-size: 48px;
            margin-bottom: 12px;
            opacity: 0.5;
        }
    </style>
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
                <a href="<?php echo BASE_URL; ?>/index.php" class="nav-link active">仪表盘</a>
                <?php if (Auth::canAudit()): ?>
                <a href="<?php echo BASE_URL; ?>/audit.php" class="nav-link">内容审核</a>
                <?php endif; ?>
                <?php if (Auth::isAdmin() || Auth::isSuperAdmin()): ?>
                <a href="<?php echo BASE_URL; ?>/words.php" class="nav-link">敏感词管理</a>
                <a href="<?php echo BASE_URL; ?>/users.php" class="nav-link">用户管理</a>
                <a href="<?php echo BASE_URL; ?>/logs.php" class="nav-link">系统日志</a>
                <?php endif; ?>
                <div class="user-dropdown">
                    <div class="user-info">
                        <div class="user-avatar"><?php echo e(mb_substr($user['username'], 0, 1)); ?></div>
                        <span><?php echo e($user['real_name'] ?: $user['username']); ?></span>
                        <span class="badge badge-primary" style="margin-left: 8px;"><?php echo e($user['role_name']); ?></span>
                    </div>
                    <div class="user-menu">
                        <a href="#" class="user-menu-item">👤 个人中心</a>
                        <a href="#" class="user-menu-item">⚙️ 系统设置</a>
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
                <h1 class="page-title">仪表盘</h1>
                <p class="page-description">欢迎回来，<?php echo e($user['real_name'] ?: $user['username']); ?>！</p>
            </div>

            <!-- 统计卡片 -->
            <div class="dashboard-grid">
                <div class="stat-card">
                    <div class="stat-icon stat-icon-primary">📝</div>
                    <div class="stat-info">
                        <div class="stat-value"><?php echo $todayStats['total_count']; ?></div>
                        <div class="stat-label">今日发布内容</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon stat-icon-success">✅</div>
                    <div class="stat-info">
                        <div class="stat-value"><?php echo $todayStats['passed_count']; ?></div>
                        <div class="stat-label">审核通过</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon stat-icon-danger">❌</div>
                    <div class="stat-info">
                        <div class="stat-value"><?php echo $todayStats['rejected_count']; ?></div>
                        <div class="stat-label">审核不通过</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon stat-icon-warning">⏳</div>
                    <div class="stat-info">
                        <div class="stat-value"><?php echo $todayStats['pending_count'] + $todayStats['review_count']; ?></div>
                        <div class="stat-label">待审核/待复审</div>
                    </div>
                </div>
            </div>

            <!-- 内容列表和日志 -->
            <div class="row" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(600px, 1fr)); gap: 20px;">
                <!-- 最近内容 -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">📋 最近发布的内容</h3>
                        <a href="<?php echo BASE_URL; ?>/content.php" class="btn btn-sm btn-default">查看全部</a>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($recentContents['data'])): ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>标题</th>
                                    <th>作者</th>
                                    <th>审核状态</th>
                                    <th>风险等级</th>
                                    <th>发布时间</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentContents['data'] as $content): ?>
                                <tr>
                                    <td style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                        <?php echo e(str_truncate($content['title'], 20)); ?>
                                    </td>
                                    <td><?php echo e($content['author_name'] ?: '-'); ?></td>
                                    <td>
                                        <span class="badge <?php echo get_audit_status_class($content['audit_status']); ?>">
                                            <?php echo get_audit_status_text($content['audit_status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($content['risk_level'] > 0): ?>
                                        <span class="badge <?php echo get_risk_level_class($content['risk_level']); ?>">
                                            <?php echo get_risk_level_text($content['risk_level']); ?>
                                        </span>
                                        <?php else: ?>
                                        <span class="badge badge-info">正常</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo time_ago($content['created_at']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-icon">📭</div>
                            <p>暂无内容</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- 系统日志 -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">📊 系统操作日志</h3>
                        <a href="<?php echo BASE_URL; ?>/logs.php" class="btn btn-sm btn-default">查看全部</a>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($recentLogs['data'])): ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>操作</th>
                                    <th>模块</th>
                                    <th>用户</th>
                                    <th>状态</th>
                                    <th>时间</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentLogs['data'] as $log): ?>
                                <tr>
                                    <td><?php echo e($log['action']); ?></td>
                                    <td><span class="badge badge-primary"><?php echo e($log['module']); ?></span></td>
                                    <td><?php echo e($log['username'] ?: '-'); ?></td>
                                    <td>
                                        <span class="badge <?php echo $log['status'] ? 'badge-success' : 'badge-danger'; ?>">
                                            <?php echo $log['status'] ? '成功' : '失败'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo time_ago($log['created_at']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <div class="empty-state">
                            <div class="empty-icon">📋</div>
                            <p>暂无日志记录</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- 快速操作 -->
            <div class="card" style="margin-top: 20px;">
                <div class="card-header">
                    <h3 class="card-title">⚡ 快速操作</h3>
                </div>
                <div class="card-body">
                    <div style="display: flex; gap: 16px; flex-wrap: wrap;">
                        <a href="<?php echo BASE_URL; ?>/content.php?action=publish" class="btn btn-primary">
                            ✏️ 发布新内容
                        </a>
                        <?php if (Auth::canAudit()): ?>
                        <a href="<?php echo BASE_URL; ?>/audit.php" class="btn btn-success">
                            🔍 审核待处理内容
                        </a>
                        <?php endif; ?>
                        <?php if (Auth::isAdmin() || Auth::isSuperAdmin()): ?>
                        <a href="<?php echo BASE_URL; ?>/words.php?action=import" class="btn btn-warning">
                            📤 导入敏感词
                        </a>
                        <a href="<?php echo BASE_URL; ?>/logs.php" class="btn btn-info">
                            📊 查看统计报表
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script src="<?php echo ASSETS_URL; ?>/js/main.js"></script>
</body>
</html>
