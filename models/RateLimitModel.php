<?php
/**
 * 限流模型
 * 处理用户发布内容的频率限制
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

class RateLimitModel extends Model {
    /**
     * 表名
     * @var string
     */
    protected $table = 'user_rate_limits';
    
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
        'user_id', 'action_type', 'action_count', 'time_window_start',
        'time_window_end', 'is_limited', 'limited_reason', 'limited_until'
    ];
    
    /**
     * 检查用户是否可以执行操作（检查限流）
     * 
     * @param int $userId 用户ID
     * @param string $actionType 操作类型
     * @param int $limit 限制次数
     * @param int $windowSeconds 时间窗口（秒）
     * @return array ['can' => bool, 'message' => string, 'remaining' => int]
     */
    public function canPerformAction($userId, $actionType, $limit, $windowSeconds) {
        // 检查用户是否处于限流状态
        $limited = $this->checkUserLimited($userId, $actionType);
        if ($limited) {
            return [
                'can' => false,
                'message' => '您已被限制操作，请稍后再试',
                'remaining' => 0,
                'limited_until' => $limited['limited_until'] ?? null
            ];
        }
        
        $now = time();
        $windowStart = $now - ($now % $windowSeconds);
        $windowEnd = $windowStart + $windowSeconds;
        
        // 查找当前时间窗口的记录
        $record = $this->findOne(
            'user_id = ? AND action_type = ? AND time_window_start = ?',
            [$userId, $actionType, date('Y-m-d H:i:s', $windowStart)]
        );
        
        if ($record) {
            $remaining = $limit - $record['action_count'];
            if ($remaining <= 0) {
                return [
                    'can' => false,
                    'message' => sprintf('操作次数已达上限（每%s小时%d次），请稍后再试', 
                        $windowSeconds / 3600, $limit),
                    'remaining' => 0,
                    'reset_at' => date('Y-m-d H:i:s', $windowEnd)
                ];
            }
            
            return [
                'can' => true,
                'message' => '可以操作',
                'remaining' => $remaining,
                'limit' => $limit
            ];
        }
        
        return [
            'can' => true,
            'message' => '可以操作',
            'remaining' => $limit,
            'limit' => $limit
        ];
    }
    
    /**
     * 记录操作（增加计数）
     * 
     * @param int $userId 用户ID
     * @param string $actionType 操作类型
     * @param int $windowSeconds 时间窗口（秒）
     * @return bool
     */
    public function recordAction($userId, $actionType, $windowSeconds) {
        $now = time();
        $windowStart = $now - ($now % $windowSeconds);
        $windowEnd = $windowStart + $windowSeconds;
        
        // 查找或创建记录
        $record = $this->findOne(
            'user_id = ? AND action_type = ? AND time_window_start = ?',
            [$userId, $actionType, date('Y-m-d H:i:s', $windowStart)]
        );
        
        if ($record) {
            return $this->update($record['id'], [
                'action_count' => $record['action_count'] + 1
            ]) > 0;
        } else {
            return $this->create([
                'user_id' => $userId,
                'action_type' => $actionType,
                'action_count' => 1,
                'time_window_start' => date('Y-m-d H:i:s', $windowStart),
                'time_window_end' => date('Y-m-d H:i:s', $windowEnd),
                'is_limited' => 0
            ]) > 0;
        }
    }
    
    /**
     * 检查用户是否被限流
     * 
     * @param int $userId 用户ID
     * @param string $actionType 操作类型
     * @return array|false 限流信息或false
     */
    public function checkUserLimited($userId, $actionType = null) {
        $where = 'user_id = ? AND is_limited = 1 AND limited_until > NOW()';
        $params = [$userId];
        
        if ($actionType !== null) {
            $where .= ' AND action_type = ?';
            $params[] = $actionType;
        }
        
        $record = $this->findOne($where, $params);
        return $record ? $record : false;
    }
    
    /**
     * 限制用户
     * 
     * @param int $userId 用户ID
     * @param string $actionType 操作类型
     * @param string $reason 原因
     * @param int $durationSeconds 持续时间（秒）
     * @return bool
     */
    public function limitUser($userId, $actionType, $reason = '', $durationSeconds = 3600) {
        $now = time();
        
        $data = [
            'user_id' => $userId,
            'action_type' => $actionType,
            'is_limited' => 1,
            'limited_reason' => $reason,
            'limited_until' => date('Y-m-d H:i:s', $now + $durationSeconds),
            'time_window_start' => date('Y-m-d H:i:s', $now),
            'time_window_end' => date('Y-m-d H:i:s', $now + $durationSeconds)
        ];
        
        return $this->create($data) > 0;
    }
    
    /**
     * 解除用户限流
     * 
     * @param int $userId 用户ID
     * @param string $actionType 操作类型（null表示解除所有）
     * @return bool
     */
    public function unlimitUser($userId, $actionType = null) {
        $where = 'user_id = ?';
        $params = [$userId];
        
        if ($actionType !== null) {
            $where .= ' AND action_type = ?';
            $params[] = $actionType;
        }
        
        return $this->updateBy([
            'is_limited' => 0,
            'limited_until' => null,
            'limited_reason' => null
        ], $where, $params);
    }
    
    /**
     * 检查发布内容限流
     * 
     * @param int $userId 用户ID
     * @return array
     */
    public function checkPublishLimit($userId) {
        // 检查每小时限制
        $hourlyCheck = $this->canPerformAction(
            $userId, 
            'publish', 
            PUBLISH_LIMIT_PER_HOUR, 
            3600 // 1小时
        );
        
        if (!$hourlyCheck['can']) {
            return $hourlyCheck;
        }
        
        // 检查每天限制
        $dailyCheck = $this->canPerformAction(
            $userId, 
            'publish_daily', 
            PUBLISH_LIMIT_PER_DAY, 
            86400 // 1天
        );
        
        if (!$dailyCheck['can']) {
            return $dailyCheck;
        }
        
        return [
            'can' => true,
            'message' => '可以发布',
            'hourly_remaining' => $hourlyCheck['remaining'],
            'daily_remaining' => $dailyCheck['remaining']
        ];
    }
    
    /**
     * 记录发布操作
     * 
     * @param int $userId 用户ID
     * @return bool
     */
    public function recordPublish($userId) {
        // 记录每小时计数
        $this->recordAction($userId, 'publish', 3600);
        
        // 记录每天计数
        $this->recordAction($userId, 'publish_daily', 86400);
        
        return true;
    }
    
    /**
     * 获取用户的限流记录列表
     * 
     * @param int $userId 用户ID
     * @param int $limit 限制条数
     * @return array
     */
    public function getUserLimitRecords($userId, $limit = 10) {
        return $this->findBy(
            'user_id = ?',
            [$userId],
            'created_at DESC',
            $limit
        );
    }
    
    /**
     * 获取当前被限流的用户列表
     * 
     * @param int $page 页码
     * @param int $pageSize 每页条数
     * @return array
     */
    public function getLimitedUsers($page = 1, $pageSize = 20) {
        $where = 'is_limited = 1 AND limited_until > NOW()';
        
        return $this->paginate($page, $pageSize, $where, [], 'created_at DESC');
    }
    
    /**
     * 清理过期的限流记录
     * 
     * @return int 清理的记录数
     */
    public function cleanExpired() {
        $sql = 'DELETE FROM ' . $this->table . ' 
                WHERE time_window_end < DATE_SUB(NOW(), INTERVAL 7 DAY)
                AND is_limited = 0';
        
        $this->db->query($sql);
        return $this->db->getPdo()->lastInsertId() ? 0 : 0; // 简化处理
    }
}
