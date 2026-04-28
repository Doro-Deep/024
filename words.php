<?php
/**
 * 敏感词管理页面
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

require_once __DIR__ . '/includes/init.php';

// 检查登录和权限
Auth::requireLogin();
Auth::requirePermission('admin', '您没有管理敏感词的权限');

$user = Auth::user();
$wordModel = new SensitiveWordModel();

$action = input('action', 'list');
$error = '';
$message = '';

// 处理添加/编辑敏感词
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 验证CSRF令牌
    if (!csrf_verify()) {
        $error = '安全验证失败，请刷新页面重试';
    } else {
        $wordAction = input('word_action', '', 'post');
        
        if ($wordAction === 'add' || $wordAction === 'edit') {
            $word = trim(input('word', '', 'post'));
            $categoryId = (int)input('category_id', 8, 'post');
            $wordType = (int)input('word_type', 1, 'post');
            $replacement = trim(input('replacement', '***', 'post'));
            $riskLevel = (int)input('risk_level', 2, 'post');
            $autoBlock = (int)input('auto_block', 1, 'post');
            $needReview = (int)input('need_review', 0, 'post');
            $status = (int)input('status', 1, 'post');
            
            if (empty($word)) {
                $error = '敏感词不能为空';
            } else {
                $data = [
                    'word' => $word,
                    'category_id' => $categoryId,
                    'word_type' => $wordType,
                    'replacement' => $replacement,
                    'risk_level' => $riskLevel,
                    'auto_block' => $autoBlock,
                    'need_review' => $needReview,
                    'status' => $status
                ];
                
                if ($wordAction === 'add') {
                    $wordId = $wordModel->addWord($data, $user['id']);
                    if ($wordId) {
                        $message = [
                            'type' => 'success',
                            'text' => '敏感词添加成功'
                        ];
                    } else {
                        $error = '敏感词已存在或添加失败';
                    }
                } else {
                    $wordId = (int)input('word_id', 0, 'post');
                    if ($wordId > 0) {
                        $result = $wordModel->updateWord($wordId, $data, $user['id']);
                        if ($result) {
                            $message = [
                                'type' => 'success',
                                'text' => '敏感词更新成功'
                            ];
                        } else {
                            $error = '敏感词已存在或更新失败';
                        }
                    }
                }
                
                // 刷新敏感词缓存
                if (!$error) {
                    $filter = SensitiveWordFilter::getInstance();
                    $filter->reload();
                }
            }
        } elseif ($wordAction === 'delete') {
            $wordId = (int)input('word_id', 0, 'post');
            if ($wordId > 0) {
                $result = $wordModel->delete($wordId);
                if ($result) {
                    $message = [
                        'type' => 'success',
                        'text' => '敏感词删除成功'
                    ];
                    
                    $filter = SensitiveWordFilter::getInstance();
                    $filter->reload();
                } else {
                    $error = '删除失败';
                }
            }
        } elseif ($wordAction === 'import') {
            // 处理文件上传
            if (isset($_FILES['import_file']) && $_FILES['import_file']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['import_file'];
                $fileType = pathinfo($file['name'], PATHINFO_EXTENSION);
                
                if (strtolower($fileType) !== 'csv') {
                    $error = '只支持CSV格式文件';
                } else {
                    $words = $wordModel->parseCsvFile($file['tmp_name']);
                    
                    if (empty($words)) {
                        $error = '文件中没有找到有效的敏感词数据';
                    } else {
                        $updateExisting = (int)input('update_existing', 0, 'post');
                        $importResult = $wordModel->batchImport($words, $user['id'], $updateExisting);
                        
                        $message = [
                            'type' => 'success',
                            'text' => sprintf('导入完成：成功%d条，失败%d条', 
                                $importResult['success'], 
                                $importResult['failed'])
                        ];
                        
                        if (!empty($importResult['errors'])) {
                            Session::setFlash('import_errors', $importResult['errors']);
                        }
                    }
                }
            } else {
                $error = '请选择要导入的文件';
            }
        }
    }
}

// 获取敏感词列表
$page = (int)input('page', 1);
$pageSize = 20;

$filters = [
    'keyword' => input('keyword'),
    'category_id' => input('category_id', '', 'get'),
    'risk_level' => input('risk_level', '', 'get'),
    'status' => input('status', '', 'get')
];

$wordList = $wordModel->getWordList($page, $pageSize, $filters);
$categories = $wordModel->getAllCategories();

// 获取编辑的敏感词
$editWord = null;
if ($action === 'edit') {
    $wordId = (int)input('id', 0);
    if ($wordId > 0) {
        $editWord = $wordModel->find($wordId);
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title>敏感词管理 - 校园内容安全审核过滤系统</title>
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/style.css">
    <style>
        .import-form {
            padding: 20px;
            background: #fafafa;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .word-card {
            background: #fff;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 12px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            border: 1px solid #ebeef5;
        }
        .word-text {
            font-size: 16px;
            font-weight: 600;
            color: #303133;
            margin-bottom: 8px;
        }
        .word-info {
            display: flex;
            gap: 16px;
            font-size: 13px;
            color: #909399;
            flex-wrap: wrap;
        }
        .word-actions {
            display: flex;
            gap: 8px;
            margin-top: 12px;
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
                <a href="<?php echo BASE_URL; ?>/words.php" class="nav-link active">敏感词管理</a>
                <a href="<?php echo BASE_URL; ?>/users.php" class="nav-link">用户管理</a>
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
        <div class="container" style="max-width: 1200px; margin: 0 auto;">
            <!-- 页面标题 -->
            <div class="page-header">
                <h1 class="page-title">敏感词管理</h1>
                <p class="page-description">管理系统敏感词库，支持添加、编辑、删除和批量导入敏感词</p>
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
            
            <?php
            $importErrors = Session::getFlash('import_errors');
            if ($importErrors):
            ?>
            <div class="alert alert-warning">
                <strong>导入错误详情：</strong>
                <ul style="margin-top: 8px; padding-left: 20px;">
                    <?php foreach (array_slice($importErrors, 0, 10) as $error): ?>
                    <li><?php echo e($error); ?></li>
                    <?php endforeach; ?>
                    <?php if (count($importErrors) > 10): ?>
                    <li>... 还有 <?php echo count($importErrors) - 10; ?> 条错误</li>
                    <?php endif; ?>
                </ul>
            </div>
            <?php endif; ?>

            <?php if ($action === 'add' || $action === 'edit'): ?>
            <!-- 添加/编辑敏感词表单 -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <?php echo $action === 'add' ? '➕ 添加敏感词' : '✏️ 编辑敏感词'; ?>
                    </h3>
                    <a href="<?php echo BASE_URL; ?>/words.php" class="btn btn-sm btn-default">返回列表</a>
                </div>
                <div class="card-body">
                    <form method="POST" action="<?php echo BASE_URL; ?>/words.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="word_action" value="<?php echo $action; ?>">
                        <?php if ($action === 'edit' && $editWord): ?>
                        <input type="hidden" name="word_id" value="<?php echo $editWord['id']; ?>">
                        <?php endif; ?>
                        
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                            <div class="form-group">
                                <label class="form-label">敏感词 <span style="color: #f56c6c;">*</span></label>
                                <input type="text" 
                                       name="word" 
                                       class="form-control" 
                                       placeholder="请输入敏感词"
                                       value="<?php echo e($editWord['word'] ?? input('word')); ?>"
                                       required>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">分类</label>
                                <select name="category_id" class="form-control">
                                    <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>"
                                        <?php echo isset($editWord['category_id']) && $editWord['category_id'] == $cat['id'] ? 'selected' : ''; ?>>
                                        <?php echo e($cat['category_name']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">匹配类型</label>
                                <select name="word_type" class="form-control">
                                    <option value="1" <?php echo (isset($editWord['word_type']) && $editWord['word_type'] == 1) ? 'selected' : ''; ?>>精确匹配</option>
                                    <option value="2" <?php echo (isset($editWord['word_type']) && $editWord['word_type'] == 2) ? 'selected' : ''; ?>>模糊匹配</option>
                                    <option value="3" <?php echo (isset($editWord['word_type']) && $editWord['word_type'] == 3) ? 'selected' : ''; ?>>正则匹配</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">替换字符</label>
                                <input type="text" 
                                       name="replacement" 
                                       class="form-control" 
                                       placeholder="***"
                                       value="<?php echo e($editWord['replacement'] ?? input('replacement', '***')); ?>">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">风险等级</label>
                                <select name="risk_level" class="form-control">
                                    <option value="1" <?php echo (isset($editWord['risk_level']) && $editWord['risk_level'] == 1) ? 'selected' : ''; ?>>低风险</option>
                                    <option value="2" <?php echo (!isset($editWord['risk_level']) || $editWord['risk_level'] == 2) ? 'selected' : ''; ?>>中风险</option>
                                    <option value="3" <?php echo (isset($editWord['risk_level']) && $editWord['risk_level'] == 3) ? 'selected' : ''; ?>>高风险</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">自动拦截</label>
                                <select name="auto_block" class="form-control">
                                    <option value="1" <?php echo (!isset($editWord['auto_block']) || $editWord['auto_block'] == 1) ? 'selected' : ''; ?>>是</option>
                                    <option value="0" <?php echo (isset($editWord['auto_block']) && $editWord['auto_block'] == 0) ? 'selected' : ''; ?>>否</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">需要复审</label>
                                <select name="need_review" class="form-control">
                                    <option value="0" <?php echo (!isset($editWord['need_review']) || $editWord['need_review'] == 0) ? 'selected' : ''; ?>>否</option>
                                    <option value="1" <?php echo (isset($editWord['need_review']) && $editWord['need_review'] == 1) ? 'selected' : ''; ?>>是</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">状态</label>
                                <select name="status" class="form-control">
                                    <option value="1" <?php echo (!isset($editWord['status']) || $editWord['status'] == 1) ? 'selected' : ''; ?>>启用</option>
                                    <option value="0" <?php echo (isset($editWord['status']) && $editWord['status'] == 0) ? 'selected' : ''; ?>>禁用</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 0;">
                            <button type="submit" class="btn btn-primary">
                                💾 保存
                            </button>
                            <a href="<?php echo BASE_URL; ?>/words.php" class="btn btn-default" style="margin-left: 12px;">
                                取消
                            </a>
                        </div>
                    </form>
                </div>
            </div>
            <?php elseif ($action === 'import'): ?>
            <!-- 批量导入 -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">📤 批量导入敏感词</h3>
                    <a href="<?php echo BASE_URL; ?>/words.php" class="btn btn-sm btn-default">返回列表</a>
                </div>
                <div class="card-body">
                    <div class="import-form">
                        <h4 style="margin-bottom: 12px; color: #606266;">CSV文件格式说明：</h4>
                        <ul style="color: #909399; line-height: 1.8; margin-bottom: 20px;">
                            <li>第一行为表头，包含以下列：敏感词,分类ID,类型,替换字符,风险等级,自动拦截,需要复审</li>
                            <li>敏感词：必填，要过滤的敏感词</li>
                            <li>分类ID：可选，对应敏感词分类（1-政治敏感, 2-暴力恐怖, 3-色情低俗, 4-赌博相关, 5-毒品相关, 6-侮辱诽谤, 7-广告诈骗, 8-其他违规）</li>
                            <li>类型：可选，1-精确匹配, 2-模糊匹配, 3-正则匹配</li>
                            <li>替换字符：可选，默认***</li>
                            <li>风险等级：可选，1-低风险, 2-中风险, 3-高风险</li>
                            <li>自动拦截：可选，1-是, 0-否</li>
                            <li>需要复审：可选，1-是, 0-否</li>
                        </ul>
                        
                        <form method="POST" action="<?php echo BASE_URL; ?>/words.php?action=import" enctype="multipart/form-data">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="word_action" value="import">
                            
                            <div class="form-group">
                                <label class="form-label">选择CSV文件</label>
                                <input type="file" name="import_file" class="form-control" accept=".csv" required>
                            </div>
                            
                            <div class="form-group">
                                <label style="display: flex; align-items: center; cursor: pointer;">
                                    <input type="checkbox" name="update_existing" value="1" style="margin-right: 8px;">
                                    <span>更新已存在的敏感词</span>
                                </label>
                            </div>
                            
                            <div class="form-group" style="margin-bottom: 0;">
                                <button type="submit" class="btn btn-primary">
                                    📤 开始导入
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <?php else: ?>
            <!-- 搜索和筛选 -->
            <div class="search-form">
                <form method="GET" action="<?php echo BASE_URL; ?>/words.php">
                    <div class="search-row">
                        <div class="search-item">
                            <label class="form-label">关键词</label>
                            <input type="text" 
                                   name="keyword" 
                                   class="form-control" 
                                   placeholder="搜索敏感词..."
                                   value="<?php echo e($filters['keyword']); ?>">
                        </div>
                        <div class="search-item">
                            <label class="form-label">分类</label>
                            <select name="category_id" class="form-control">
                                <option value="">全部分类</option>
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo $cat['id']; ?>"
                                        <?php echo $filters['category_id'] == $cat['id'] ? 'selected' : ''; ?>>
                                    <?php echo e($cat['category_name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="search-item">
                            <label class="form-label">风险等级</label>
                            <select name="risk_level" class="form-control">
                                <option value="">全部等级</option>
                                <option value="3" <?php echo $filters['risk_level'] === '3' ? 'selected' : ''; ?>>高风险</option>
                                <option value="2" <?php echo $filters['risk_level'] === '2' ? 'selected' : ''; ?>>中风险</option>
                                <option value="1" <?php echo $filters['risk_level'] === '1' ? 'selected' : ''; ?>>低风险</option>
                            </select>
                        </div>
                        <div class="search-item">
                            <label class="form-label">状态</label>
                            <select name="status" class="form-control">
                                <option value="">全部状态</option>
                                <option value="1" <?php echo $filters['status'] === '1' ? 'selected' : ''; ?>>启用</option>
                                <option value="0" <?php echo $filters['status'] === '0' ? 'selected' : ''; ?>>禁用</option>
                            </select>
                        </div>
                        <div class="search-actions">
                            <button type="submit" class="btn btn-primary">🔍 搜索</button>
                            <a href="<?php echo BASE_URL; ?>/words.php" class="btn btn-default">重置</a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- 操作栏 -->
            <div class="action-bar">
                <div class="action-left">
                    <a href="<?php echo BASE_URL; ?>/words.php?action=add" class="btn btn-primary">
                        ➕ 添加敏感词
                    </a>
                    <a href="<?php echo BASE_URL; ?>/words.php?action=import" class="btn btn-success">
                        📤 批量导入
                    </a>
                </div>
                <div class="action-right">
                    <span style="color: #909399; font-size: 14px;">
                        共 <?php echo $wordList['pagination']['total']; ?> 条敏感词
                    </span>
                </div>
            </div>

            <!-- 敏感词列表 -->
            <div class="card">
                <div class="card-body">
                    <?php if (!empty($wordList['data'])): ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th width="80">ID</th>
                                <th>敏感词</th>
                                <th width="120">分类</th>
                                <th width="100">风险等级</th>
                                <th width="80">匹配次数</th>
                                <th width="80">状态</th>
                                <th width="150">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($wordList['data'] as $word): ?>
                            <tr>
                                <td><?php echo $word['id']; ?></td>
                                <td>
                                    <div style="font-weight: 500;">
                                        <?php echo e($word['word']); ?>
                                    </div>
                                    <div style="font-size: 12px; color: #909399; margin-top: 4px;">
                                        替换: <?php echo e($word['replacement']); ?>
                                        <?php if ($word['auto_block']): ?>
                                        <span class="badge badge-danger" style="margin-left: 8px;">自动拦截</span>
                                        <?php endif; ?>
                                        <?php if ($word['need_review']): ?>
                                        <span class="badge badge-warning" style="margin-left: 8px;">需复审</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-info">
                                        <?php echo e($word['category_name'] ?: '-'); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?php echo get_risk_level_class($word['risk_level']); ?>">
                                        <?php echo get_risk_level_text($word['risk_level']); ?>
                                    </span>
                                </td>
                                <td><?php echo $word['match_count']; ?></td>
                                <td>
                                    <span class="badge <?php echo $word['status'] ? 'badge-success' : 'badge-danger'; ?>">
                                        <?php echo $word['status'] ? '启用' : '禁用'; ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="<?php echo BASE_URL; ?>/words.php?action=edit&id=<?php echo $word['id']; ?>" 
                                       class="btn btn-sm btn-info">
                                        编辑
                                    </a>
                                    <form method="POST" action="<?php echo BASE_URL; ?>/words.php" 
                                          style="display: inline;"
                                          onsubmit="return confirm('确定要删除这个敏感词吗？');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="word_action" value="delete">
                                        <input type="hidden" name="word_id" value="<?php echo $word['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">
                                            删除
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <!-- 分页 -->
                    <?php if ($wordList['pagination']['total_pages'] > 1): ?>
                    <div style="margin-top: 20px; display: flex; justify-content: center;">
                        <?php
                        $pagination = $wordList['pagination'];
                        $currentPage = $pagination['current_page'];
                        $totalPages = $pagination['total_pages'];
                        
                        $queryParams = $_GET;
                        $queryParams['page'] = '';
                        $baseUrl = BASE_URL . '/words.php?' . http_build_query($queryParams);
                        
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
                        <h4>暂无敏感词</h4>
                        <p style="margin-top: 8px;">
                            <a href="<?php echo BASE_URL; ?>/words.php?action=add" class="btn btn-primary">
                                添加第一个敏感词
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
