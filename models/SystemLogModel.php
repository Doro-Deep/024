<?php
/**
 * 系统日志模型
 * 处理系统操作日志的数据操作
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

class SystemLogModel extends Model {
    /**
     * 表名
     * @var string
     */
    protected $table = 'system_logs';
    
    /**
     * 主键
     * @var string
     */
    protected $primaryKey = 'id';
    
    /**
     * 记录系统操作日志
     * 
     * @param string $action 操作类型
     * @param string $module 模块
     * @param string $description 描述
     * @param array $requestData 请求数据
     * @param array $responseData 响应数据
     * @param int $userId 用户ID
     * @param string $username 用户名
     * @param bool $status 状态
     * @param string $errorMessage 错误信息
     * @return int
     */
    public function log($action, $module, $description = '', $requestData = [], 
                        $responseData = [], $userId = null, $username = '', 
                        $status = true, $errorMessage = '') {
        $data = [
            'user_id' => $userId,
            'username' => $username,
            'action' => $action,
            'module' => $module,
            'description' => $description,
            'request_data' => !empty($requestData) ? 
                json_encode($requestData, JSON_UNESCAPED_UNICODE) : null,
            'response_data' => !empty($responseData) ? 
                json_encode($responseData, JSON_UNESCAPED_UNICODE) : null,
            'ip_address' => Auth::getClientIp(),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? 
                substr($_SERVER['HTTP_USER_AGENT'], 0, 500) : '',
            'status' => $status ? 1 : 0,
            'error_message' => $errorMessage
        ];
        
        return $this->create($data);
    }
    
    /**
     * 获取日志列表（分页）
     * 
     * @param int $page 页码
     * @param int $pageSize 每页条数
     * @param array $filters 过滤条件
     * @return array
     */
    public function getLogList($page = 1, $pageSize = 20, $filters = []) {
        $where = '1=1';
        $params = [];
        
        // 关键词搜索
        if (!empty($filters['keyword'])) {
            $where .= ' AND (sl.username LIKE ? OR sl.description LIKE ? OR sl.action LIKE ?)';
            $keyword = '%' . $filters['keyword'] . '%';
            $params[] = $keyword;
            $params[] = $keyword;
            $params[] = $keyword;
        }
        
        // 模块过滤
        if (!empty($filters['module'])) {
            $where .= ' AND sl.module = ?';
            $params[] = $filters['module'];
        }
        
        // 操作过滤
        if (!empty($filters['action'])) {
            $where .= ' AND sl.action = ?';
            $params[] = $filters['action'];
        }
        
        // 状态过滤
        if (isset($filters['status']) && $filters['status'] !== '') {
            $where .= ' AND sl.status = ?';
            $params[] = $filters['status'];
        }
        
        // 用户过滤
        if (!empty($filters['user_id'])) {
            $where .= ' AND sl.user_id = ?';
            $params[] = $filters['user_id'];
        }
        
        // 时间范围
        if (!empty($filters['start_date'])) {
            $where .= ' AND DATE(sl.created_at) >= ?';
            $params[] = $filters['start_date'];
        }
        if (!empty($filters['end_date'])) {
            $where .= ' AND DATE(sl.created_at) <= ?';
            $params[] = $filters['end_date'];
        }
        
        $sql = 'SELECT sl.*, u.username as user_name, u.real_name as user_real_name
                FROM system_logs sl 
                LEFT JOIN users u ON sl.user_id = u.id 
                WHERE ' . $where . ' 
                ORDER BY sl.created_at DESC';
        
        $page = max(1, (int)$page);
        $pageSize = max(1, min(100, (int)$pageSize));
        $offset = ($page - 1) * $pageSize;
        
        // 获取总数
        $countSql = 'SELECT COUNT(*) as count 
                     FROM system_logs sl 
                     LEFT JOIN users u ON sl.user_id = u.id 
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
     * 获取所有模块列表
     * 
     * @return array
     */
    public function getModules() {
        $result = $this->db->query(
            'SELECT DISTINCT module FROM system_logs ORDER BY module'
        );
        return array_column($result, 'module');
    }
    
    /**
     * 获取所有操作类型列表
     * 
     * @return array
     */
    public function getActions() {
        $result = $this->db->query(
            'SELECT DISTINCT action FROM system_logs ORDER BY action'
        );
        return array_column($result, 'action');
    }
    
    /**
     * 清理过期日志
     * 
     * @param int $days 保留天数
     * @return int 删除的记录数
     */
    public function cleanExpired($days = LOG_RETENTION_DAYS) {
        $sql = 'DELETE FROM ' . $this->table . ' 
                WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)';
        
        $this->db->query($sql, [$days]);
        return 0;
    }
    
    /**
     * 获取操作统计
     * 
     * @param string $startDate 开始日期
     * @param string $endDate 结束日期
     * @return array
     */
    public function getActionStatistics($startDate = null, $endDate = null) {
        if ($startDate === null) {
            $startDate = date('Y-m-d', strtotime('-7 days'));
        }
        if ($endDate === null) {
            $endDate = date('Y-m-d');
        }
        
        $sql = 'SELECT 
                    module,
                    action,
                    COUNT(*) as total_count,
                    SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as success_count,
                    SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as fail_count
                FROM system_logs 
                WHERE DATE(created_at) BETWEEN ? AND ?
                GROUP BY module, action
                ORDER BY module, total_count DESC';
        
        return $this->db->query($sql, [$startDate, $endDate]);
    }
    
    /**
     * 获取最近的错误日志
     * 
     * @param int $limit 限制条数
     * @return array
     */
    public function getRecentErrors($limit = 20) {
        return $this->findBy(
            'status = 0',
            [],
            'created_at DESC',
            $limit
        );
    }
    
    /**
     * 获取用户操作日志
     * 
     * @param int $userId 用户ID
     * @param int $limit 限制条数
     * @return array
     */
    public function getUserLogs($userId, $limit = 50) {
        return $this->findBy(
            'user_id = ?',
            [$userId],
            'created_at DESC',
            $limit
        );
    }
}
