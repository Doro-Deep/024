<?php
/**
 * 内容管理页面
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
$rateLimitModel = new RateLimitModel();

$action = input('action', 'list');
$error = '';
$message = '';

// 处理发布内容
if ($action === 'publish' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // 验证CSRF令牌
    if (!csrf_verify()) {
        $error = '安全验证失败，请刷新页面重试';
    } else {
        // 检查限流
        $limitCheck = $rateLimitModel->checkPublishLimit($user['id']);
        
        if (!$limitCheck['can']) {
            $error = $limitCheck['message'];
        } else {
            $title = trim(input('title', '', 'post'));
            $contentText = trim(input('content', '', 'post'));
            $categoryId = (int)input('category_id', 1, 'post');
            
            // 验证输入
            if (empty($title)) {
                $error = '请输入标题';
            } elseif (mb_strlen($title, 'UTF-8') > 200) {
                $error = '标题不能超过200个字符';
            } elseif (empty($contentText)) {
                $error = '请输入内容';
            } else {
                // 发布内容
                $contentId = $contentModel->publish([
                    'title' => $title,
                    'content' => $contentText,
                    'user_id' => $user['id'],
                    'category_id' => $categoryId
                ]);
                
                if ($contentId) {
                    // 记录发布操作
                    $rateLimitModel->recordPublish($user['id']);
                    
                    // 获取审核结果
                    $content = $contentModel->find($contentId);
                    
                    $statusText = get_audit_status_text($content['audit_status']);
                    
                    if ($content['audit_status'] == 2) {
                        $message = [
                            'type' => 'danger',
                            'text' => "内容发布完成，但检测到违规内容，已被拦截。状态：{$statusText}"
                        ];
                    } elseif ($content['audit_status'] == 3) {
                        $message = [
                            'type' => 'warning',
                            'text' => "内容发布完成，需要人工复审。状态：{$statusText}"
                        ];
                    } else {
                        $message = [
                            'type' => 'success',
                            'text' => "内容发布成功！状态：{$statusText}"
                        ];
                    }
                    
                    // 跳转到列表页
                    Session::setFlash('message', $message);
                    header('Location: ' . BASE_URL . '/content.php');
                    exit;
                } else {
                    $error = '发布失败，请稍后重试';
                }
            }
        }
    }
}

// 获取内容列表
$page = (int)input('page', 1);
$pageSize = 15;

$filters = [
    'keyword' => input('keyword'),
    'audit_status' => input('audit_status', '', 'get'),
    'risk_level' => input('risk_level', '', 'get'),
    'start_date' => input('start_date'),
    'end_date' => input('end_date')
];

// 普通用户只能查看自己的内容
if (!Auth::canAudit()) {
    $filters['user_id'] = $user['id'];
}

$contentList = $contentModel->getContentList($page, $pageSize, $filters);
$categories = $contentModel->getAllCategories();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title>内容管理 - 校园内容安全审核过滤系统</title>
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/style.css">
    <style>
        .content-detail {
            max-height: 120px;
            overflow: hidden;
            text-overflow: ellipsis;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            line-height: 1.6;
            color: #606266;
        }
        .form-textarea {
            min-height: 200px;
            resize: vertical;
        }
        .matched-word-highlight {
            background: #fef0f0;
            color: #f56c6c;
            padding: 2px 4px;
            border-radius: 2px;
            margin: 0 2px;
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
                <a href="<?php echo BASE_URL; ?>/content.php" class="nav-link active">内容管理</a>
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
                <h1 class="page-title">内容管理</h1>
                <p class="page-description">
                    <?php if (Auth::canAudit()): ?>
                    管理所有用户发布的内容，查看审核状态和历史记录
                    <?php else: ?>
                    管理您发布的内容，查看审核状态和历史记录
                    <?php endif; ?>
                </p>
            </div>

            <!-- 消息提示 -->
            <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo e($error); ?></div>
            <?php endif; ?>
            
            <?php 
            $flashMessage = Session::getFlash('message');
            if ($flashMessage): 
            ?>
            <div class="alert alert-<?php echo e($flashMessage['type']); ?>">
                <?php echo e($flashMessage['text']); ?>
            </div>
            <?php endif; ?>

            <?php if ($action === 'publish'): ?>
            <!-- 发布内容表单 -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">✏️ 发布新内容</h3>
                    <a href="<?php echo BASE_URL; ?>/content.php" class="btn btn-sm btn-default">返回列表</a>
                </div>
                <div class="card-body">
                    <form method="POST" action="<?php echo BASE_URL; ?>/content.php?action=publish">
                        <?php echo csrf_field(); ?>
                        
                        <div class="form-group">
                            <label class="form-label">标题 <span style="color: #f56c6c;">*</span></label>
                            <input type="text" 
                                   name="title" 
                                   class="form-control" 
                                   placeholder="请输入内容标题"
                                   value="<?php echo e(input('title')); ?>"
                                   maxlength="200"
                                   required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">内容分类</label>
                            <select name="category_id" class="form-control">
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo $cat['id']; ?>" 
                                        <?php echo input('category_id') == $cat['id'] ? 'selected' : ''; ?>>
                                    <?php echo e($cat['category_name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">内容正文 <span style="color: #f56c6c;">*</span></label>
                            <textarea name="content" 
                                      class="form-control form-textarea" 
                                      placeholder="请输入内容正文...">
                                <?php echo e(input('content')); ?>
                            </textarea>
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 0;">
                            <button type="submit" class="btn btn-primary btn-lg">
                                📤 发布内容
                            </button>
                            <a href="<?php echo BASE_URL; ?>/content.php" class="btn btn-default btn-lg" style="margin-left: 12px;">
                                取消
                            </a>
                        </div>
                    </form>
                </div>
            </div>
            <?php else: ?>
            <!-- 搜索和筛选 -->
            <div class="search-form">
                <form method="GET" action="<?php echo BASE_URL; ?>/content.php">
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
                                <option value="">全部状态</option>
                                <option value="0" <?php echo $filters['audit_status'] === '0' ? 'selected' : ''; ?>>待审核</option>
                                <option value="1" <?php echo $filters['audit_status'] === '1' ? 'selected' : ''; ?>>审核通过</option>
                                <option value="2" <?php echo $filters['audit_status'] === '2' ? 'selected' : ''; ?>>审核不通过</option>
                                <option value="3" <?php echo $filters['audit_status'] === '3' ? 'selected' : ''; ?>>待复审</option>
                            </select>
                        </div>
                        <div class="search-item">
                            <label class="form-label">风险等级</label>
                            <select name="risk_level" class="form-control">
                                <option value="">全部等级</option>
                                <option value="0" <?php echo $filters['risk_level'] === '0' ? 'selected' : ''; ?>>正常</option>
                                <option value="1" <?php echo $filters['risk_level'] === '1' ? 'selected' : ''; ?>>低风险</option>
                                <option value="2" <?php echo $filters['risk_level'] === '2' ? 'selected' : ''; ?>>中风险</option>
                                <option value="3" <?php echo $filters['risk_level'] === '3' ? 'selected' : ''; ?>>高风险</option>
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
                            <a href="<?php echo BASE_URL; ?>/content.php" class="btn btn-default">重置</a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- 操作栏 -->
            <div class="action-bar">
                <div class="action-left">
                    <a href="<?php echo BASE_URL; ?>/content.php?action=publish" class="btn btn-primary">
                        ➕ 发布新内容
                    </a>
                </div>
                <div class="action-right">
                    <span style="color: #909399; font-size: 14px;">
                        共 <?php echo $contentList['pagination']['total']; ?> 条记录
                    </span>
                </div>
            </div>

            <!-- 内容列表 -->
            <div class="card">
                <div class="card-body">
                    <?php if (!empty($contentList['data'])): ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th width="50">ID</th>
                                <th>标题</th>
                                <th width="120">作者</th>
                                <th width="100">分类</th>
                                <th width="100">审核状态</th>
                                <th width="100">风险等级</th>
                                <th width="120">发布时间</th>
                                <th width="150">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($contentList['data'] as $content): ?>
                            <tr>
                                <td><?php echo $content['id']; ?></td>
                                <td>
                                    <div style="font-weight: 500; margin-bottom: 4px;">
                                        <?php echo e($content['title']); ?>
                                    </div>
                                    <div class="content-detail">
                                        <?php echo e(str_truncate($content['content'], 100)); ?>
                                    </div>
                                </td>
                                <td>
                                    <?php echo e($content['author_name'] ?: '-'); ?>
                                </td>
                                <td>
                                    <span class="badge badge-info">
                                        <?php echo e($content['category_name'] ?: '-'); ?>
                                    </span>
                                </td>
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
                                <td>
                                    <small style="color: #909399;">
                                        <?php echo e($content['created_at']); ?>
                                    </small>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-info" 
                                            data-toggle="modal"
                                            data-target="#content-detail-modal"
                                            data-title="<?php echo e($content['title']); ?>"
                                            data-content="<?php echo e($content['content']); ?>"
                                            data-matched-words="<?php echo e($content['matched_words']); ?>"
                                            data-audit-status="<?php echo $content['audit_status']; ?>"
                                            data-audit-comment="<?php echo e($content['audit_comment']); ?>">
                                        查看
                                    </button>
                                    <a href="<?php echo BASE_URL; ?>/content.php?action=history&id=<?php echo $content['id']; ?>" 
                                       class="btn btn-sm btn-default">
                                        历史
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <!-- 分页 -->
                    <?php if ($contentList['pagination']['total_pages'] > 1): ?>
                    <div style="margin-top: 20px; display: flex; justify-content: center;">
                        <?php
                        $pagination = $contentList['pagination'];
                        $currentPage = $pagination['current_page'];
                        $totalPages = $pagination['total_pages'];
                        
                        $queryParams = $_GET;
                        $queryParams['page'] = '';
                        $baseUrl = BASE_URL . '/content.php?' . http_build_query($queryParams);
                        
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
                        <div class="empty-icon">📭</div>
                        <h4>暂无内容</h4>
                        <p style="margin-top: 8px;">
                            <a href="<?php echo BASE_URL; ?>/content.php?action=publish" class="btn btn-primary">
                                发布第一条内容
                            </a>
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- 内容详情模态框 -->
    <div class="modal-overlay" id="content-detail-modal">
        <div class="modal" style="max-width: 800px;">
            <div class="modal-header">
                <h3 class="modal-title" id="modal-content-title">内容详情</h3>
                <button class="modal-close" type="button">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">内容正文</label>
                    <div id="modal-content-body" style="padding: 16px; background: #fafafa; border-radius: 8px; line-height: 1.8; max-height: 300px; overflow-y: auto;">
                    </div>
                </div>
                <div class="form-group" id="modal-matched-words-group" style="display: none;">
                    <label class="form-label">匹配到的敏感词</label>
                    <div id="modal-matched-words"></div>
                </div>
                <div class="form-group" id="modal-audit-comment-group" style="display: none;">
                    <label class="form-label">审核意见</label>
                    <div id="modal-audit-comment" style="padding: 12px; background: #f5f7fa; border-radius: 4px; color: #606266;"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" type="button" onclick="this.closest('.modal-overlay').classList.remove('show')">关闭</button>
            </div>
        </div>
    </div>

    <script src="<?php echo ASSETS_URL; ?>/js/main.js"></script>
    <script>
        // 内容详情模态框
        document.querySelectorAll('[data-target="#content-detail-modal"]').forEach(btn => {
            btn.addEventListener('click', function() {
                const title = this.dataset.title;
                const content = this.dataset.content;
                const matchedWords = this.dataset.matchedWords;
                const auditComment = this.dataset.auditComment;
                
                document.getElementById('modal-content-title').textContent = title;
                document.getElementById('modal-content-body').textContent = content;
                
                // 处理匹配的敏感词
                const matchedWordsGroup = document.getElementById('modal-matched-words-group');
                const matchedWordsDiv = document.getElementById('modal-matched-words');
                
                if (matchedWords && matchedWords !== 'null') {
                    try {
                        const words = JSON.parse(matchedWords);
                        if (words.length > 0) {
                            matchedWordsGroup.style.display = 'block';
                            matchedWordsDiv.innerHTML = words.map(w => 
                                `<span class="badge badge-danger" style="margin-right: 8px; margin-bottom: 8px; display: inline-block;">
                                    ${e(w.word || w)}
                                    ${w.info?.risk_level ? `(风险等级: ${w.info.risk_level})` : ''}
                                </span>`
                            ).join('');
                        } else {
                            matchedWordsGroup.style.display = 'none';
                        }
                    } catch (e) {
                        matchedWordsGroup.style.display = 'none';
                    }
                } else {
                    matchedWordsGroup.style.display = 'none';
                }
                
                // 处理审核意见
                const auditCommentGroup = document.getElementById('modal-audit-comment-group');
                const auditCommentDiv = document.getElementById('modal-audit-comment');
                
                if (auditComment && auditComment.trim()) {
                    auditCommentGroup.style.display = 'block';
                    auditCommentDiv.textContent = auditComment;
                } else {
                    auditCommentGroup.style.display = 'none';
                }
                
                document.getElementById('content-detail-modal').classList.add('show');
            });
        });
        
        function e(str) {
            return str
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }
    </script>
</body>
</html>
