<?php
/**
 * 内容审核页面
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

require_once __DIR__ . '/includes/init.php';

// 检查登录和权限
Auth::requireLogin();
Auth::requirePermission('auditor', '您没有审核权限');

$user = Auth::user();
$contentModel = new ContentModel();

$action = input('action', 'list');
$error = '';
$message = '';

// 处理审核操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 验证CSRF令牌
    if (!csrf_verify()) {
        $error = '安全验证失败，请刷新页面重试';
    } else {
        $contentId = (int)input('content_id', 0, 'post');
        $auditAction = input('audit_action', '', 'post');
        $comment = trim(input('comment', '', 'post'));
        
        if ($contentId <= 0) {
            $error = '无效的内容ID';
        } elseif (!in_array($auditAction, ['pass', 'reject'])) {
            $error = '无效的审核操作';
        } else {
            $content = $contentModel->find($contentId);
            
            if (!$content) {
                $error = '内容不存在';
            } elseif ($content['audit_status'] == 1) {
                $error = '该内容已审核通过，无法再次审核';
            } else {
                $newStatus = $auditAction === 'pass' ? 1 : 2;
                
                $result = $contentModel->manualAudit(
                    $contentId,
                    $user['id'],
                    $newStatus,
                    $comment ?: ($auditAction === 'pass' ? '人工审核通过' : '人工审核不通过')
                );
                
                if ($result) {
                    $message = [
                        'type' => 'success',
                        'text' => $auditAction === 'pass' ? '审核通过成功' : '审核拒绝成功'
                    ];
                } else {
                    $error = '审核操作失败，请稍后重试';
                }
            }
        }
    }
}

// 获取内容列表
$page = (int)input('page', 1);
$pageSize = 15;

// 默认显示待审核和待复审的内容
$auditStatus = input('audit_status', '');
if ($auditStatus === '') {
    $auditStatus = '0,3'; // 待审核和待复审
}

$filters = [
    'keyword' => input('keyword'),
    'audit_status' => input('audit_status'),
    'risk_level' => input('risk_level', '', 'get'),
    'start_date' => input('start_date'),
    'end_date' => input('end_date')
];

// 只显示需要审核的内容
if ($filters['audit_status'] === '') {
    $filters['audit_status'] = '0,3';
}

$contentList = $contentModel->getContentList($page, $pageSize, $filters);
$todayStats = $contentModel->getTodayStatistics();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title>内容审核 - 校园内容安全审核过滤系统</title>
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/style.css">
    <style>
        .stat-small {
            display: flex;
            gap: 24px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .stat-small-item {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }
        .stat-small-icon {
            width: 40px;
            height: 40px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            margin-right: 12px;
        }
        .stat-small-value {
            font-size: 24px;
            font-weight: 600;
            color: #303133;
        }
        .stat-small-label {
            font-size: 12px;
            color: #909399;
        }
        .audit-card {
            background: #fff;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 16px;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.05);
            border-left: 4px solid;
        }
        .audit-card-pending { border-left-color: #e6a23c; }
        .audit-card-review { border-left-color: #409eff; }
        .audit-card-passed { border-left-color: #67c23a; }
        .audit-card-rejected { border-left-color: #f56c6c; }
        
        .audit-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 12px;
        }
        .audit-title {
            font-size: 16px;
            font-weight: 600;
            color: #303133;
            margin: 0;
        }
        .audit-meta {
            display: flex;
            gap: 16px;
            font-size: 13px;
            color: #909399;
        }
        .audit-content {
            padding: 12px 16px;
            background: #fafafa;
            border-radius: 6px;
            line-height: 1.8;
            color: #606266;
            max-height: 150px;
            overflow-y: auto;
            margin-bottom: 12px;
        }
        .matched-words {
            margin-bottom: 12px;
        }
        .matched-word {
            display: inline-block;
            padding: 4px 10px;
            background: #fef0f0;
            color: #f56c6c;
            border-radius: 4px;
            font-size: 13px;
            margin-right: 8px;
            margin-bottom: 4px;
        }
        .audit-actions {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .audit-comment {
            flex: 1;
            max-width: 300px;
        }
        .risk-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .risk-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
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
                <a href="<?php echo BASE_URL; ?>/audit.php" class="nav-link active">内容审核</a>
                <?php if (Auth::isAdmin() || Auth::isSuperAdmin()): ?>
                <a href="<?php echo BASE_URL; ?>/words.php" class="nav-link">敏感词管理</a>
                <a href="<?php echo BASE_URL; ?>/users.php" class="nav-link">用户管理</a>
                <a href="<?php echo BASE_URL; ?>/logs.php" class="nav-link">系统日志</a>
                <?php endif; ?>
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
        <div class="container" style="max-width: 1200px; margin: 0 auto;">
            <!-- 页面标题 -->
            <div class="page-header">
                <h1 class="page-title">内容审核</h1>
                <p class="page-description">人工审核用户发布的内容，处理违规内容</p>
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

            <!-- 统计卡片 -->
            <div class="stat-small">
                <div class="stat-small-item">
                    <div class="stat-small-icon" style="background: #fdf6ec; color: #e6a23c;">⏳</div>
                    <div>
                        <div class="stat-small-value"><?php echo $todayStats['pending_count']; ?></div>
                        <div class="stat-small-label">待审核</div>
                    </div>
                </div>
                <div class="stat-small-item">
                    <div class="stat-small-icon" style="background: #ecf5ff; color: #409eff;">🔍</div>
                    <div>
                        <div class="stat-small-value"><?php echo $todayStats['review_count']; ?></div>
                        <div class="stat-small-label">待复审</div>
                    </div>
                </div>
                <div class="stat-small-item">
                    <div class="stat-small-icon" style="background: #f0f9eb; color: #67c23a;">✅</div>
                    <div>
                        <div class="stat-small-value"><?php echo $todayStats['passed_count']; ?></div>
                        <div class="stat-small-label">今日通过</div>
                    </div>
                </div>
                <div class="stat-small-item">
                    <div class="stat-small-icon" style="background: #fef0f0; color: #f56c6c;">❌</div>
                    <div>
                        <div class="stat-small-value"><?php echo $todayStats['rejected_count']; ?></div>
                        <div class="stat-small-label">今日拒绝</div>
                    </div>
                </div>
                <div class="stat-small-item">
                    <div class="stat-small-icon" style="background: #fef0f0; color: #f56c6c;">⚠️</div>
                    <div>
                        <div class="stat-small-value"><?php echo $todayStats['risk_count']; ?></div>
                        <div class="stat-small-label">风险内容</div>
                    </div>
                </div>
            </div>

            <!-- 搜索和筛选 -->
            <div class="search-form">
                <form method="GET" action="<?php echo BASE_URL; ?>/audit.php">
                    <div class="search-row">
                        <div class="search-item">
                            <label class="form-label">关键词</label>
                            <input type="text" 
                                   name="keyword" 
                                   class="form-control" 
                                   placeholder="搜索标题或内容..."
                                   value="<?php echo e($filters['keyword']); ?>">
                        </div>
                        <div class="search-item">
                            <label class="form-label">审核状态</label>
                            <select name="audit_status" class="form-control">
                                <option value="0,3" <?php echo $filters['audit_status'] === '0,3' ? 'selected' : ''; ?>>待审核/待复审</option>
                                <option value="0" <?php echo $filters['audit_status'] === '0' ? 'selected' : ''; ?>>待审核</option>
                                <option value="3" <?php echo $filters['audit_status'] === '3' ? 'selected' : ''; ?>>待复审</option>
                                <option value="1" <?php echo $filters['audit_status'] === '1' ? 'selected' : ''; ?>>审核通过</option>
                                <option value="2" <?php echo $filters['audit_status'] === '2' ? 'selected' : ''; ?>>审核不通过</option>
                                <option value="" <?php echo $filters['audit_status'] === '' ? 'selected' : ''; ?>>全部</option>
                            </select>
                        </div>
                        <div class="search-item">
                            <label class="form-label">风险等级</label>
                            <select name="risk_level" class="form-control">
                                <option value="">全部等级</option>
                                <option value="3" <?php echo $filters['risk_level'] === '3' ? 'selected' : ''; ?>>高风险</option>
                                <option value="2" <?php echo $filters['risk_level'] === '2' ? 'selected' : ''; ?>>中风险</option>
                                <option value="1" <?php echo $filters['risk_level'] === '1' ? 'selected' : ''; ?>>低风险</option>
                                <option value="0" <?php echo $filters['risk_level'] === '0' ? 'selected' : ''; ?>>正常</option>
                            </select>
                        </div>
                        <div class="search-actions">
                            <button type="submit" class="btn btn-primary">🔍 搜索</button>
                            <a href="<?php echo BASE_URL; ?>/audit.php" class="btn btn-default">重置</a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- 内容列表 -->
            <div style="margin-bottom: 20px;">
                <span style="color: #909399; font-size: 14px;">
                    共 <?php echo $contentList['pagination']['total']; ?> 条待审核内容
                </span>
            </div>

            <?php if (!empty($contentList['data'])): ?>
                <?php foreach ($contentList['data'] as $content): ?>
                <?php
                $statusClass = '';
                switch ($content['audit_status']) {
                    case 0: $statusClass = 'audit-card-pending'; break;
                    case 3: $statusClass = 'audit-card-review'; break;
                    case 1: $statusClass = 'audit-card-passed'; break;
                    case 2: $statusClass = 'audit-card-rejected'; break;
                }
                ?>
                <div class="audit-card <?php echo $statusClass; ?>">
                    <div class="audit-header">
                        <div>
                            <h3 class="audit-title"><?php echo e($content['title']); ?></h3>
                            <div class="audit-meta" style="margin-top: 8px;">
                                <span>作者：<?php echo e($content['author_name'] ?: '-'); ?></span>
                                <span>分类：<?php echo e($content['category_name'] ?: '-'); ?></span>
                                <span>发布时间：<?php echo e($content['created_at']); ?></span>
                                <span class="risk-badge">
                                    风险等级：
                                    <?php if ($content['risk_level'] > 0): ?>
                                    <span class="badge <?php echo get_risk_level_class($content['risk_level']); ?>">
                                        <?php echo get_risk_level_text($content['risk_level']); ?>
                                    </span>
                                    <?php else: ?>
                                    <span class="badge badge-info">正常</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                        <div>
                            <span class="badge <?php echo get_audit_status_class($content['audit_status']); ?>" style="font-size: 14px; padding: 6px 12px;">
                                <?php echo get_audit_status_text($content['audit_status']); ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="audit-content">
                        <?php echo nl2br(e($content['content'])); ?>
                    </div>
                    
                    <?php if (!empty($content['matched_words']) && $content['matched_words'] !== 'null'): ?>
                    <?php
                    $matchedWords = json_decode($content['matched_words'], true);
                    if (!empty($matchedWords)):
                    ?>
                    <div class="matched-words">
                        <span style="color: #909399; font-size: 13px; margin-right: 8px;">匹配到的敏感词：</span>
                        <?php foreach ($matchedWords as $word): ?>
                        <span class="matched-word">
                            <?php echo e($word['word'] ?? $word); ?>
                            <?php if (isset($word['info']['risk_level'])): ?>
                            (风险等级: <?php echo $word['info']['risk_level']; ?>)
                            <?php endif; ?>
                        </span>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                    
                    <?php if (!empty($content['audit_comment'])): ?>
                    <div style="margin-bottom: 12px; padding: 10px 14px; background: #f5f7fa; border-radius: 4px;">
                        <span style="color: #909399; font-size: 13px;">上次审核意见：</span>
                        <span style="color: #606266;"><?php echo e($content['audit_comment']); ?></span>
                        <?php if (!empty($content['auditor_name'])): ?>
                        <span style="color: #909399; font-size: 12px; margin-left: 8px;">
                            - <?php echo e($content['auditor_name']); ?>
                        </span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (in_array($content['audit_status'], [0, 3])): ?>
                    <form method="POST" action="<?php echo BASE_URL; ?>/audit.php" class="audit-actions">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="content_id" value="<?php echo $content['id']; ?>">
                        
                        <div class="audit-comment">
                            <input type="text" 
                                   name="comment" 
                                   class="form-control" 
                                   placeholder="审核意见（可选）">
                        </div>
                        
                        <button type="submit" 
                                name="audit_action" 
                                value="pass" 
                                class="btn btn-success">
                            ✅ 通过
                        </button>
                        
                        <button type="submit" 
                                name="audit_action" 
                                value="reject" 
                                class="btn btn-danger">
                            ❌ 拒绝
                        </button>
                        
                        <a href="<?php echo BASE_URL; ?>/content.php?action=history&id=<?php echo $content['id']; ?>" 
                           class="btn btn-default btn-sm">
                            📋 历史
                        </a>
                    </form>
                    <?php else: ?>
                    <div style="display: flex; gap: 10px;">
                        <a href="<?php echo BASE_URL; ?>/content.php?action=history&id=<?php echo $content['id']; ?>" 
                           class="btn btn-default btn-sm">
                            📋 查看审核历史
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>

                <!-- 分页 -->
                <?php if ($contentList['pagination']['total_pages'] > 1): ?>
                <div style="margin-top: 30px; display: flex; justify-content: center;">
                    <?php
                    $pagination = $contentList['pagination'];
                    $currentPage = $pagination['current_page'];
                    $totalPages = $pagination['total_pages'];
                    
                    $queryParams = $_GET;
                    $queryParams['page'] = '';
                    $baseUrl = BASE_URL . '/audit.php?' . http_build_query($queryParams);
                    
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
                <div class="empty-icon">🎉</div>
                <h4>暂无待审核内容</h4>
                <p style="margin-top: 8px; color: #909399;">所有内容都已审核完毕</p>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <script src="<?php echo ASSETS_URL; ?>/js/main.js"></script>
</body>
</html>
