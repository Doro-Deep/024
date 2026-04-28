<?php
/**
 * 内容模型
 * 处理内容相关的数据操作
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

class ContentModel extends Model {
    /**
     * 表名
     * @var string
     */
    protected $table = 'contents';
    
    /**
     * 主键
     * @var string
     */
    protected $primaryKey = 'id';
    
    /**
     * 可批量赋值字段
     * @var array
     */
    protected $fillable = [
        'title', 'content', 'user_id', 'category_id', 'ip_address', 'user_agent',
        'audit_status', 'risk_level', 'matched_words', 'auto_audit_result',
        'auto_audit_time', 'auditor_id', 'audit_comment', 'audit_time',
        'is_top', 'view_count', 'status'
    ];
    
    /**
     * 发布内容
     * 
     * @param array $data 内容数据
     * @return int 内容ID
     */
    public function publish($data) {
        // 设置初始状态
        $data['audit_status'] = 0; // 待审核
        $data['risk_level'] = 0;
        $data['view_count'] = 0;
        $data['is_top'] = 0;
        $data['status'] = 1;
        
        // 添加IP和UserAgent
        $data['ip_address'] = Auth::getClientIp();
        $data['user_agent'] = isset($_SERVER['HTTP_USER_AGENT']) ? 
            substr($_SERVER['HTTP_USER_AGENT'], 0, 500) : '';
        
        $contentId = $this->create($data);
        
        // 执行自动审核
        if ($contentId && AUTO_AUDIT_ENABLED) {
            $this->autoAudit($contentId, $data['content']);
        }
        
        return $contentId;
    }
    
    /**
     * 自动审核内容
     * 
     * @param int $contentId 内容ID
     * @param string $contentText 内容文本
     * @return array 审核结果
     */
    public function autoAudit($contentId, $contentText) {
        $filter = SensitiveWordFilter::getInstance();
        $result = $filter->audit($contentText);
        
        $updateData = [
            'auto_audit_result' => $result['passed'] ? 1 : 0,
            'auto_audit_time' => date('Y-m-d H:i:s'),
            'risk_level' => $result['risk_level'],
            'matched_words' => json_encode($result['matched_words'], JSON_UNESCAPED_UNICODE)
        ];
        
        // 确定审核状态
        if ($result['auto_block'] || (!$result['passed'])) {
            $updateData['audit_status'] = 2; // 审核不通过
        } elseif ($result['need_review']) {
            $updateData['audit_status'] = 3; // 待复审
        } else {
            $updateData['audit_status'] = 1; // 审核通过
        }
        
        // 更新内容状态
        $this->update($contentId, $updateData);
        
        // 记录审核日志
        $content = $this->find($contentId);
        if ($content) {
            $this->recordAuditLog(
                $contentId,
                $content['user_id'],
                null,
                1, // 自动审核
                0, // 审核前状态（待审核）
                $updateData['audit_status'],
                $result['risk_level'],
                $result['matched_words'],
                $result['message']
            );
            
            // 如果审核不通过，增加用户违规次数
            if ($updateData['audit_status'] == 2 && $result['risk_level'] >= 2) {
                $userModel = new UserModel();
                $userModel->incrementViolation($content['user_id']);
            }
        }
        
        // 更新敏感词匹配次数
        $wordModel = new SensitiveWordModel();
        foreach ($result['matched_words'] as $match) {
            if (isset($match['info']['id'])) {
                $wordModel->incrementMatchCount($match['info']['id']);
            }
        }
        
        return $result;
    }
    
    /**
     * 人工审核内容
     * 
     * @param int $contentId 内容ID
     * @param int $auditorId 审核人ID
     * @param int $newStatus 新状态
     * @param string $comment 审核意见
     * @return bool
     */
    public function manualAudit($contentId, $auditorId, $newStatus, $comment = '') {
        $content = $this->find($contentId);
        if (!$content) {
            return false;
        }
        
        $oldStatus = $content['audit_status'];
        
        // 更新内容状态
        $updateData = [
            'audit_status' => $newStatus,
            'auditor_id' => $auditorId,
            'audit_comment' => $comment,
            'audit_time' => date('Y-m-d H:i:s')
        ];
        
        $success = $this->update($contentId, $updateData) > 0;
        
        if ($success) {
            // 记录审核日志
            $this->recordAuditLog(
                $contentId,
                $content['user_id'],
                $auditorId,
                2, // 人工审核
                $oldStatus,
                $newStatus,
                $content['risk_level'],
                json_decode($content['matched_words'], true) ?: [],
                $comment
            );
            
            // 如果审核不通过，增加用户违规次数
            if ($newStatus == 2) {
                $userModel = new UserModel();
                $userModel->incrementViolation($content['user_id']);
            }
        }
        
        return $success;
    }
    
    /**
     * 记录审核日志
     * 
     * @param int $contentId 内容ID
     * @param int $userId 用户ID
     * @param int|null $auditorId 审核人ID
     * @param int $auditType 审核类型
     * @param int $beforeStatus 审核前状态
     * @param int $afterStatus 审核后状态
     * @param int $riskLevel 风险等级
     * @param array $matchedWords 匹配的敏感词
     * @param string $comment 审核意见
     * @return int
     */
    public function recordAuditLog($contentId, $userId, $auditorId, $auditType, 
                                   $beforeStatus, $afterStatus, $riskLevel = 0, 
                                   $matchedWords = [], $comment = '') {
        $logData = [
            'content_id' => $contentId,
            'user_id' => $userId,
            'auditor_id' => $auditorId,
            'audit_type' => $auditType,
            'before_status' => $beforeStatus,
            'after_status' => $afterStatus,
            'risk_level' => $riskLevel,
            'matched_words' => !empty($matchedWords) ? 
                json_encode($matchedWords, JSON_UNESCAPED_UNICODE) : null,
            'audit_comment' => $comment,
            'ip_address' => Auth::getClientIp()
        ];
        
        return $this->db->insert('content_audit_logs', $logData);
    }
    
    /**
     * 获取内容列表（分页）
     * 
     * @param int $page 页码
     * @param int $pageSize 每页条数
     * @param array $filters 过滤条件
     * @return array
     */
    public function getContentList($page = 1, $pageSize = 10, $filters = []) {
        $where = 'c.status = 1';
        $params = [];
        
        // 关键词搜索
        if (!empty($filters['keyword'])) {
            $where .= ' AND (c.title LIKE ? OR c.content LIKE ?)';
            $keyword = '%' . $filters['keyword'] . '%';
            $params[] = $keyword;
            $params[] = $keyword;
        }
        
        // 用户过滤
        if (!empty($filters['user_id'])) {
            $where .= ' AND c.user_id = ?';
            $params[] = $filters['user_id'];
        }
        
        // 分类过滤
        if (!empty($filters['category_id'])) {
            $where .= ' AND c.category_id = ?';
            $params[] = $filters['category_id'];
        }
        
        // 审核状态过滤
        if (isset($filters['audit_status']) && $filters['audit_status'] !== '') {
            $where .= ' AND c.audit_status = ?';
            $params[] = $filters['audit_status'];
        }
        
        // 风险等级过滤
        if (isset($filters['risk_level']) && $filters['risk_level'] !== '') {
            $where .= ' AND c.risk_level = ?';
            $params[] = $filters['risk_level'];
        }
        
        // 时间范围
        if (!empty($filters['start_date'])) {
            $where .= ' AND DATE(c.created_at) >= ?';
            $params[] = $filters['start_date'];
        }
        if (!empty($filters['end_date'])) {
            $where .= ' AND DATE(c.created_at) <= ?';
            $params[] = $filters['end_date'];
        }
        
        $sql = 'SELECT c.*, 
                       u.username as author_name, u.real_name as author_real_name,
                       cc.category_name,
                       au.username as auditor_name, au.real_name as auditor_real_name
                FROM contents c 
                LEFT JOIN users u ON c.user_id = u.id 
                LEFT JOIN content_categories cc ON c.category_id = cc.id 
                LEFT JOIN users au ON c.auditor_id = au.id 
                WHERE ' . $where . ' 
                ORDER BY c.created_at DESC';
        
        $page = max(1, (int)$page);
        $pageSize = max(1, min(100, (int)$pageSize));
        $offset = ($page - 1) * $pageSize;
        
        // 获取总数
        $countSql = 'SELECT COUNT(*) as count 
                     FROM contents c 
                     LEFT JOIN users u ON c.user_id = u.id 
                     LEFT JOIN content_categories cc ON c.category_id = cc.id 
                     WHERE ' . $where;
        $countResult = $this->db->fetch($countSql, $params);
        $total = (int)($countResult['count'] ?? 0);
        $totalPages = (int)ceil($total / $pageSize);
        
        // 获取数据
        $dataSql = $sql . sprintf(' LIMIT %d OFFSET %d', $pageSize, $offset);
        $data = $this->db->query($dataSql, $params);
        
        return [
            'data' => $data,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $pageSize,
                'total' => $total,
                'total_pages' => $totalPages,
                'from' => $offset + 1,
                'to' => min($offset + $pageSize, $total),
                'has_more' => $page < $totalPages
            ]
        ];
    }
    
    /**
     * 获取内容的审核历史记录
     * 
     * @param int $contentId 内容ID
     * @param int $limit 限制条数
     * @return array
     */
    public function getAuditHistory($contentId, $limit = 20) {
        $sql = 'SELECT cal.*, 
                       u.username as author_name,
                       au.username as auditor_name, au.real_name as auditor_real_name
                FROM content_audit_logs cal 
                LEFT JOIN users u ON cal.user_id = u.id 
                LEFT JOIN users au ON cal.auditor_id = au.id 
                WHERE cal.content_id = ? 
                ORDER BY cal.created_at DESC 
                LIMIT ?';
        
        return $this->db->query($sql, [$contentId, $limit]);
    }
    
    /**
     * 获取所有内容分类
     * 
     * @return array
     */
    public function getAllCategories() {
        return $this->db->query(
            'SELECT * FROM content_categories WHERE status = 1 ORDER BY sort_order ASC'
        );
    }
    
    /**
     * 获取审核统计数据
     * 
     * @param string $startDate 开始日期
     * @param string $endDate 结束日期
     * @return array
     */
    public function getAuditStatistics($startDate = null, $endDate = null) {
        if ($startDate === null) {
            $startDate = date('Y-m-d', strtotime('-30 days'));
        }
        if ($endDate === null) {
            $endDate = date('Y-m-d');
        }
        
        $sql = 'SELECT 
                    DATE(created_at) as audit_date,
                    COUNT(*) as total_count,
                    SUM(CASE WHEN audit_status = 0 THEN 1 ELSE 0 END) as pending_count,
                    SUM(CASE WHEN audit_status = 1 THEN 1 ELSE 0 END) as passed_count,
                    SUM(CASE WHEN audit_status = 2 THEN 1 ELSE 0 END) as rejected_count,
                    SUM(CASE WHEN audit_status = 3 THEN 1 ELSE 0 END) as review_count,
                    SUM(CASE WHEN risk_level = 3 THEN 1 ELSE 0 END) as high_risk_count,
                    SUM(CASE WHEN risk_level = 2 THEN 1 ELSE 0 END) as medium_risk_count,
                    SUM(CASE WHEN risk_level = 1 THEN 1 ELSE 0 END) as low_risk_count
                FROM contents 
                WHERE DATE(created_at) BETWEEN ? AND ?
                GROUP BY DATE(created_at)
                ORDER BY audit_date DESC';
        
        return $this->db->query($sql, [$startDate, $endDate]);
    }
    
    /**
     * 获取今日审核统计
     * 
     * @return array
     */
    public function getTodayStatistics() {
        $today = date('Y-m-d');
        
        $sql = 'SELECT 
                    COUNT(*) as total_count,
                    SUM(CASE WHEN audit_status = 0 THEN 1 ELSE 0 END) as pending_count,
                    SUM(CASE WHEN audit_status = 1 THEN 1 ELSE 0 END) as passed_count,
                    SUM(CASE WHEN audit_status = 2 THEN 1 ELSE 0 END) as rejected_count,
                    SUM(CASE WHEN audit_status = 3 THEN 1 ELSE 0 END) as review_count,
                    SUM(CASE WHEN risk_level >= 2 THEN 1 ELSE 0 END) as risk_count
                FROM contents 
                WHERE DATE(created_at) = ?';
        
        return $this->db->fetch($sql, [$today]) ?: [
            'total_count' => 0,
            'pending_count' => 0,
            'passed_count' => 0,
            'rejected_count' => 0,
            'review_count' => 0,
            'risk_count' => 0
        ];
    }
    
    /**
     * 增加浏览次数
     * 
     * @param int $contentId 内容ID
     * @return bool
     */
    public function incrementView($contentId) {
        return $this->db->query(
            'UPDATE contents SET view_count = view_count + 1 WHERE id = ?',
            [$contentId]
        );
    }
}
