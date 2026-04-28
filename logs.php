<?php
/**
 * 系统日志页面
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

require_once __DIR__ . '/includes/init.php';

// 检查登录和权限
Auth::requireLogin();
Auth::requirePermission('admin', '您没有查看系统日志的权限');

$user = Auth::user();
$logModel = new SystemLogModel();

// 获取日志列表
$page = (int)input('page', 1);
$pageSize = 20;

$filters = [
    'keyword' => input('keyword'),
    'module' => input('module', '', 'get'),
    'action' => input('action', '', 'get'),
    'status' => input('status', '', 'get'),
    'start_date' => input('start_date'),
    'end_date' => input('end_date')
];

$logList = $logModel->getLogList($page, $pageSize, $filters);
$modules = $logModel->getModules();
$actions = $logModel->getActions();

// 获取统计数据
$actionStats = $logModel->getActionStatistics(
    $filters['start_date'] ?: date('Y-m-d', strtotime('-7 days')),
    $filters['end_date'] ?: date('Y-m-d')
);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title>系统日志 - 校园内容安全审核过滤系统</title>
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/style.css">
    <style>
        .log-detail {
            background: #fafafa;
            border-radius: 4px;
            padding: 12px;
            font-size: 12px;
            max-height: 300px;
            overflow-y: auto;
            word-break: break-all;
        }
        .log-detail pre {
            margin: 0;
            white-space: pre-wrap;
        }
        .stat-card-small {
            background: #fff;
            border-radius: 8px;
            padding: 16px;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }
        .stat-card-small .value {
            font-size: 28px;
            font-weight: 600;
            color: #303133;
        }
        .stat-card-small .label {
            font-size: 13px;
            color: #909399;
            margin-top: 4px;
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
                <a href="<?php echo BASE_URL; ?>/index.php" class="nav-link">仪表盘</a>
                <a href="<?php echo BASE_URL; ?>/content.php" class="nav-link">内容管理</a>
                <?php if (Auth::canAudit()): ?>
                <a href="<?php echo BASE_URL; ?>/audit.php" class="nav-link">内容审核</a>
                <?php endif; ?>
                <a href="<?php echo BASE_URL; ?>/words.php" class="nav-link">敏感词管理</a>
                <a href="<?php echo BASE_URL; ?>/users.php" class="nav-link">用户管理</a>
                <a href="<?php echo BASE_URL; ?>/logs.php" class="nav-link active">系统日志</a>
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
                <h1 class="page-title">系统日志</h1>
                <p class="page-description">查看系统操作日志和统计数据</p>
            </div>

            <!-- 统计卡片 -->
            <?php if (!empty($actionStats)): ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 16px; margin-bottom: 20px;">
                <?php
                $totalCount = 0;
                $successCount = 0;
                $failCount = 0;
                foreach ($actionStats as $stat) {
                    $totalCount += $stat['total_count'];
                    $successCount += $stat['success_count'];
                    $failCount += $stat['fail_count'];
                }
                ?>
                <div class="stat-card-small">
                    <div class="value" style="color: #409eff;"><?php echo $totalCount; ?></div>
                    <div class="label">总操作数</div>
                </div>
                <div class="stat-card-small">
                    <div class="value" style="color: #67c23a;"><?php echo $successCount; ?></div>
                    <div class="label">成功操作</div>
                </div>
                <div class="stat-card-small">
                    <div class="value" style="color: #f56c6c;"><?php echo $failCount; ?></div>
                    <div class="label">失败操作</div>
                </div>
                <div class="stat-card-small">
                    <div class="value" style="color: #e6a23c;"><?php echo count($actionStats); ?></div>
                    <div class="label">操作类型</div>
                </div>
            </div>
            <?php endif; ?>

            <!-- 搜索和筛选 -->
            <div class="search-form">
                <form method="GET" action="<?php echo BASE_URL; ?>/logs.php">
                    <div class="search-row">
                        <div class="search-item">
                            <label class="form-label">关键词</label>
                            <input type="text" 
                                   name="keyword" 
                                   class="form-control" 
                                   placeholder="搜索用户名、操作、描述..."
                                   value="<?php echo e($filters['keyword']); ?>">
                        </div>
                        <div class="search-item">
                            <label class="form-label">模块</label>
                            <select name="module" class="form-control">
                                <option value="">全部模块</option>
                                <?php foreach ($modules as $module): ?>
                                <option value="<?php echo e($module); ?>"
                                        <?php echo $filters['module'] === $module ? 'selected' : ''; ?>>
                                    <?php echo e($module); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="search-item">
                            <label class="form-label">操作</label>
                            <select name="action" class="form-control">
                                <option value="">全部操作</option>
                                <?php foreach ($actions as $action): ?>
                                <option value="<?php echo e($action); ?>"
                                        <?php echo $filters['action'] === $action ? 'selected' : ''; ?>>
                                    <?php echo e($action); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="search-item">
                            <label class="form-label">状态</label>
                            <select name="status" class="form-control">
                                <option value="">全部状态</option>
                                <option value="1" <?php echo $filters['status'] === '1' ? 'selected' : ''; ?>>成功</option>
                                <option value="0" <?php echo $filters['status'] === '0' ? 'selected' : ''; ?>>失败</option>
                            </select>
                        </div>
                        <div class="search-item">
                            <label class="form-label">开始日期</label>
                            <input type="date" 
                                   name="start_date" 
                                   class="form-control"
                                   value="<?php echo e($filters['start_date']); ?>">
                        </div>
                        <div class="search-item">
                            <label class="form-label">结束日期</label>
                            <input type="date" 
                                   name="end_date" 
                                   class="form-control"
                                   value="<?php echo e($filters['end_date']); ?>">
                        </div>
                        <div class="search-actions">
                            <button type="submit" class="btn btn-primary">🔍 搜索</button>
                            <a href="<?php echo BASE_URL; ?>/logs.php" class="btn btn-default">重置</a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- 操作栏 -->
            <div class="action-bar">
                <div class="action-left">
                    <span style="color: #909399; font-size: 14px;">
                        共 <?php echo $logList['pagination']['total']; ?> 条日志记录
                    </span>
                </div>
                <div class="action-right">
                    <span style="color: #909399; font-size: 12px;">
                        日志保留天数：<?php echo LOG_RETENTION_DAYS; ?> 天
                    </span>
                </div>
            </div>

            <!-- 日志列表 -->
            <div class="card">
                <div class="card-body">
                    <?php if (!empty($logList['data'])): ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th width="80">ID</th>
                                <th width="100">用户</th>
                                <th width="100">模块</th>
                                <th width="120">操作</th>
                                <th>描述</th>
                                <th width="80">状态</th>
                                <th width="120">IP地址</th>
                                <th width="150">时间</th>
                                <th width="100">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logList['data'] as $log): ?>
                            <tr>
                                <td><?php echo $log['id']; ?></td>
                                <td>
                                    <?php if ($log['username']): ?>
                                    <span style="font-weight: 500;"><?php echo e($log['username']); ?></span>
                                    <?php else: ?>
                                    <span style="color: #909399;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-primary"><?php echo e($log['module']); ?></span>
                                </td>
                                <td><?php echo e($log['action']); ?></td>
                                <td>
                                    <div style="max-width: 300px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                        <?php echo e($log['description'] ?: '-'); ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge <?php echo $log['status'] ? 'badge-success' : 'badge-danger'; ?>">
                                        <?php echo $log['status'] ? '成功' : '失败'; ?>
                                    </span>
                                </td>
                                <td>
                                    <span style="font-family: monospace; font-size: 12px;">
                                        <?php echo e($log['ip_address']); ?>
                                    </span>
                                </td>
                                <td>
                                    <small style="color: #909399;">
                                        <?php echo e($log['created_at']); ?>
                                    </small>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-info" 
                                            onclick="showLogDetail(<?php echo htmlspecialchars(json_encode($log), ENT_QUOTES); ?>);">
                                        详情
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <!-- 分页 -->
                    <?php if ($logList['pagination']['total_pages'] > 1): ?>
                    <div style="margin-top: 20px; display: flex; justify-content: center;">
                        <?php
                        $pagination = $logList['pagination'];
                        $currentPage = $pagination['current_page'];
                        $totalPages = $pagination['total_pages'];
                        
                        $queryParams = $_GET;
                        $queryParams['page'] = '';
                        $baseUrl = BASE_URL . '/logs.php?' . http_build_query($queryParams);
                        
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
                        <div class="empty-icon">📋</div>
                        <h4>暂无日志记录</h4>
                        <p style="margin-top: 8px; color: #909399;">
                            系统操作日志将记录在这里
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <!-- 日志详情模态框 -->
    <div class="modal-overlay" id="log-detail-modal">
        <div class="modal" style="max-width: 900px;">
            <div class="modal-header">
                <h3 class="modal-title">日志详情</h3>
                <button class="modal-close" type="button">&times;</button>
            </div>
            <div class="modal-body" id="log-detail-content">
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" type="button" onclick="this.closest('.modal-overlay').classList.remove('show')">关闭</button>
            </div>
        </div>
    </div>

    <script src="<?php echo ASSETS_URL; ?>/js/main.js"></script>
    <script>
        function showLogDetail(log) {
            const content = document.getElementById('log-detail-content');
            
            let requestData = '-';
            if (log.request_data && log.request_data !== 'null') {
                try {
                    requestData = JSON.stringify(JSON.parse(log.request_data), null, 2);
                } catch (e) {
                    requestData = log.request_data;
                }
            }
            
            let responseData = '-';
            if (log.response_data && log.response_data !== 'null') {
                try {
                    responseData = JSON.stringify(JSON.parse(log.response_data), null, 2);
                } catch (e) {
                    responseData = log.response_data;
                }
            }
            
            content.innerHTML = `
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 20px;">
                    <div>
                        <div style="color: #909399; font-size: 12px; margin-bottom: 4px;">日志ID</div>
                        <div style="font-weight: 500;">${log.id}</div>
                    </div>
                    <div>
                        <div style="color: #909399; font-size: 12px; margin-bottom: 4px;">用户</div>
                        <div style="font-weight: 500;">${log.username || '-'}</div>
                    </div>
                    <div>
                        <div style="color: #909399; font-size: 12px; margin-bottom: 4px;">模块</div>
                        <div><span class="badge badge-primary">${log.module}</span></div>
                    </div>
                    <div>
                        <div style="color: #909399; font-size: 12px; margin-bottom: 4px;">操作</div>
                        <div style="font-weight: 500;">${log.action}</div>
                    </div>
                    <div>
                        <div style="color: #909399; font-size: 12px; margin-bottom: 4px;">状态</div>
                        <div>
                            <span class="badge ${log.status ? 'badge-success' : 'badge-danger'}">
                                ${log.status ? '成功' : '失败'}
                            </span>
                        </div>
                    </div>
                    <div>
                        <div style="color: #909399; font-size: 12px; margin-bottom: 4px;">IP地址</div>
                        <div style="font-family: monospace;">${log.ip_address || '-'}</div>
                    </div>
                    <div>
                        <div style="color: #909399; font-size: 12px; margin-bottom: 4px;">执行时间</div>
                        <div>${log.execution_time ? log.execution_time + 's' : '-'}</div>
                    </div>
                    <div>
                        <div style="color: #909399; font-size: 12px; margin-bottom: 4px;">创建时间</div>
                        <div>${log.created_at}</div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">描述</label>
                    <div class="log-detail">${log.description || '-'}</div>
                </div>
                
                ${log.error_message ? `
                <div class="form-group">
                    <label class="form-label" style="color: #f56c6c;">错误信息</label>
                    <div class="log-detail" style="background: #fef0f0; color: #f56c6c;">${log.error_message}</div>
                </div>
                ` : ''}
                
                <div class="form-group">
                    <label class="form-label">请求数据</label>
                    <div class="log-detail"><pre>${requestData}</pre></div>
                </div>
                
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label">响应数据</label>
                    <div class="log-detail"><pre>${responseData}</pre></div>
                </div>
            `;
            
            document.getElementById('log-detail-modal').classList.add('show');
        }
        
        // 关闭模态框
        document.querySelector('#log-detail-modal .modal-close').onclick = function() {
            document.getElementById('log-detail-modal').classList.remove('show');
        };
        
        document.getElementById('log-detail-modal').onclick = function(e) {
            if (e.target === this) {
                this.classList.remove('show');
            }
        };
    </script>
</body>
</html>
