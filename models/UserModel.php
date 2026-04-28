<?php
/**
 * 用户模型
 * 处理用户相关的数据操作
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

class UserModel extends Model {
    /**
     * 表名
     * @var string
     */
    protected $table = 'users';
    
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
        'username', 'password', 'email', 'phone', 'real_name',
        'student_id', 'role_id', 'avatar', 'status', 'violation_count'
    ];
    
    /**
     * 根据用户名查找用户（包含角色信息）
     * 
     * @param string $username 用户名
     * @return array|null
     */
    public function findByUsername($username) {
        $sql = 'SELECT u.*, r.role_name, r.role_code, r.level as role_level 
                FROM users u 
                LEFT JOIN roles r ON u.role_id = r.id 
                WHERE u.username = ?';
        return $this->db->fetch($sql, [$username]);
    }
    
    /**
     * 根据ID查找用户（包含角色信息）
     * 
     * @param int $id 用户ID
     * @return array|null
     */
    public function findWithRole($id) {
        $sql = 'SELECT u.*, r.role_name, r.role_code, r.level as role_level 
                FROM users u 
                LEFT JOIN roles r ON u.role_id = r.id 
                WHERE u.id = ?';
        return $this->db->fetch($sql, [$id]);
    }
    
    /**
     * 用户名是否已存在
     * 
     * @param string $username 用户名
     * @param int $excludeId 排除的用户ID（用于更新时）
     * @return bool
     */
    public function usernameExists($username, $excludeId = 0) {
        $where = 'username = ?';
        $params = [$username];
        
        if ($excludeId > 0) {
            $where .= ' AND id != ?';
            $params[] = $excludeId;
        }
        
        return $this->exists($where, $params);
    }
    
    /**
     * 创建新用户
     * 
     * @param array $data 用户数据
     * @return int|false 成功返回用户ID，失败返回false
     */
    public function createUser($data) {
        // 检查用户名是否已存在
        if ($this->usernameExists($data['username'])) {
            return false;
        }
        
        // 加密密码
        $data['password'] = Auth::hashPassword($data['password']);
        
        // 设置默认角色（普通用户）
        if (!isset($data['role_id'])) {
            $data['role_id'] = 6; // 普通用户
        }
        
        return $this->create($data);
    }
    
    /**
     * 更新用户密码
     * 
     * @param int $userId 用户ID
     * @param string $newPassword 新密码
     * @return bool
     */
    public function updatePassword($userId, $newPassword) {
        $hashedPassword = Auth::hashPassword($newPassword);
        return $this->update($userId, ['password' => $hashedPassword]) > 0;
    }
    
    /**
     * 验证旧密码
     * 
     * @param int $userId 用户ID
     * @param string $oldPassword 旧密码
     * @return bool
     */
    public function verifyPassword($userId, $oldPassword) {
        $user = $this->find($userId);
        if (!$user) {
            return false;
        }
        return Auth::verifyPassword($oldPassword, $user['password']);
    }
    
    /**
     * 增加用户违规次数
     * 
     * @param int $userId 用户ID
     * @param int $count 增加次数
     * @return bool
     */
    public function incrementViolation($userId, $count = 1) {
        $user = $this->find($userId);
        if (!$user) {
            return false;
        }
        
        $newCount = $user['violation_count'] + $count;
        $status = $user['status'];
        
        // 检查是否达到限流条件
        if ($newCount >= VIOLATION_LIMIT_BLOCK) {
            $status = 0; // 禁用
        } elseif ($newCount >= VIOLATION_LIMIT_WARNING) {
            $status = 2; // 限流
        }
        
        return $this->update($userId, [
            'violation_count' => $newCount,
            'status' => $status
        ]) > 0;
    }
    
    /**
     * 重置用户违规次数
     * 
     * @param int $userId 用户ID
     * @return bool
     */
    public function resetViolation($userId) {
        return $this->update($userId, [
            'violation_count' => 0,
            'status' => 1
        ]) > 0;
    }
    
    /**
     * 获取用户列表（分页）
     * 
     * @param int $page 页码
     * @param int $pageSize 每页条数
     * @param array $filters 过滤条件
     * @return array
     */
    public function getUserList($page = 1, $pageSize = 10, $filters = []) {
        $where = '1=1';
        $params = [];
        
        // 关键词搜索
        if (!empty($filters['keyword'])) {
            $where .= ' AND (u.username LIKE ? OR u.real_name LIKE ? OR u.email LIKE ?)';
            $keyword = '%' . $filters['keyword'] . '%';
            $params[] = $keyword;
            $params[] = $keyword;
            $params[] = $keyword;
        }
        
        // 角色过滤
        if (!empty($filters['role_id'])) {
            $where .= ' AND u.role_id = ?';
            $params[] = $filters['role_id'];
        }
        
        // 状态过滤
        if (isset($filters['status']) && $filters['status'] !== '') {
            $where .= ' AND u.status = ?';
            $params[] = $filters['status'];
        }
        
        $sql = 'SELECT u.*, r.role_name, r.role_code, r.level as role_level 
                FROM users u 
                LEFT JOIN roles r ON u.role_id = r.id 
                WHERE ' . $where . ' 
                ORDER BY u.created_at DESC';
        
        $countSql = 'SELECT COUNT(*) as count 
                     FROM users u 
                     LEFT JOIN roles r ON u.role_id = r.id 
                     WHERE ' . $where;
        
        $page = max(1, (int)$page);
        $pageSize = max(1, min(100, (int)$pageSize));
        $offset = ($page - 1) * $pageSize;
        
        // 获取总数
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
     * 获取所有角色列表
     * 
     * @return array
     */
    public function getAllRoles() {
        return $this->db->query(
            'SELECT * FROM roles WHERE status = 1 ORDER BY level DESC'
        );
    }
    
    /**
     * 获取违规用户列表
     * 
     * @param int $limit 限制条数
     * @return array
     */
    public function getViolationUsers($limit = 10) {
        return $this->db->query(
            'SELECT u.*, r.role_name 
             FROM users u 
             LEFT JOIN roles r ON u.role_id = r.id 
             WHERE u.violation_count > 0 AND u.status != 1 
             ORDER BY u.violation_count DESC 
             LIMIT ?',
            [$limit]
        );
    }
}
