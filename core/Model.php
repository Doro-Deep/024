<?php
/**
 * 模型基类
 * 提供基础的CRUD操作
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

abstract class Model {
    /**
     * 表名
     * @var string
     */
    protected $table = '';
    
    /**
     * 主键字段名
     * @var string
     */
    protected $primaryKey = 'id';
    
    /**
     * 允许批量赋值的字段
     * @var array
     */
    protected $fillable = [];
    
    /**
     * 数据库实例
     * @var Database
     */
    protected $db;
    
    /**
     * 构造函数
     */
    public function __construct() {
        $this->db = Database::getInstance();
        
        // 如果没有指定表名，使用类名自动推断
        if (empty($this->table)) {
            $className = get_class($this);
            $className = substr($className, 0, -5); // 移除'Model'后缀
            $this->table = strtolower($className);
        }
    }
    
    /**
     * 获取数据库实例
     * 
     * @return Database
     */
    public function getDb() {
        return $this->db;
    }
    
    /**
     * 获取表名
     * 
     * @return string
     */
    public function getTable() {
        return $this->table;
    }
    
    /**
     * 根据ID查找记录
     * 
     * @param int $id 主键值
     * @return array|null
     */
    public function find($id) {
        return $this->db->findById($this->table, $id, $this->primaryKey);
    }
    
    /**
     * 根据条件查找单条记录
     * 
     * @param string $where 条件语句
     * @param array $params 参数
     * @return array|null
     */
    public function findOne($where, $params = []) {
        $sql = sprintf('SELECT * FROM `%s` WHERE %s LIMIT 1', $this->table, $where);
        return $this->db->fetch($sql, $params);
    }
    
    /**
     * 获取所有记录
     * 
     * @param string $order 排序
     * @return array
     */
    public function findAll($order = '') {
        $sql = sprintf('SELECT * FROM `%s`', $this->table);
        if ($order) {
            $sql .= ' ORDER BY ' . $order;
        }
        return $this->db->query($sql);
    }
    
    /**
     * 根据条件查询记录
     * 
     * @param string $where 条件语句
     * @param array $params 参数
     * @param string $order 排序
     * @param int $limit 限制条数
     * @param int $offset 偏移量
     * @return array
     */
    public function findBy($where, $params = [], $order = '', $limit = 0, $offset = 0) {
        $sql = sprintf('SELECT * FROM `%s` WHERE %s', $this->table, $where);
        if ($order) {
            $sql .= ' ORDER BY ' . $order;
        }
        if ($limit > 0) {
            $sql .= sprintf(' LIMIT %d', $limit);
            if ($offset > 0) {
                $sql .= sprintf(' OFFSET %d', $offset);
            }
        }
        return $this->db->query($sql, $params);
    }
    
    /**
     * 创建新记录
     * 
     * @param array $data 数据
     * @return int 插入ID
     */
    public function create($data) {
        // 过滤字段，只保留fillable中定义的字段
        if (!empty($this->fillable)) {
            $data = array_intersect_key($data, array_flip($this->fillable));
        }
        
        // 添加时间戳
        if (!isset($data['created_at'])) {
            $data['created_at'] = date('Y-m-d H:i:s');
        }
        if (!isset($data['updated_at'])) {
            $data['updated_at'] = date('Y-m-d H:i:s');
        }
        
        return $this->db->insert($this->table, $data);
    }
    
    /**
     * 根据ID更新记录
     * 
     * @param int $id 主键值
     * @param array $data 数据
     * @return int 影响行数
     */
    public function update($id, $data) {
        // 过滤字段
        if (!empty($this->fillable)) {
            $data = array_intersect_key($data, array_flip($this->fillable));
        }
        
        // 更新时间戳
        $data['updated_at'] = date('Y-m-d H:i:s');
        
        return $this->db->update(
            $this->table,
            $data,
            sprintf('`%s` = ?', $this->primaryKey),
            [$id]
        );
    }
    
    /**
     * 根据条件更新记录
     * 
     * @param array $data 数据
     * @param string $where 条件语句
     * @param array $params 参数
     * @return int 影响行数
     */
    public function updateBy($data, $where, $params = []) {
        // 过滤字段
        if (!empty($this->fillable)) {
            $data = array_intersect_key($data, array_flip($this->fillable));
        }
        
        // 更新时间戳
        $data['updated_at'] = date('Y-m-d H:i:s');
        
        return $this->db->update($this->table, $data, $where, $params);
    }
    
    /**
     * 根据ID删除记录
     * 
     * @param int $id 主键值
     * @return int 影响行数
     */
    public function delete($id) {
        return $this->db->delete(
            $this->table,
            sprintf('`%s` = ?', $this->primaryKey),
            [$id]
        );
    }
    
    /**
     * 根据条件删除记录
     * 
     * @param string $where 条件语句
     * @param array $params 参数
     * @return int 影响行数
     */
    public function deleteBy($where, $params = []) {
        return $this->db->delete($this->table, $where, $params);
    }
    
    /**
     * 统计记录数
     * 
     * @param string $where 条件语句
     * @param array $params 参数
     * @return int
     */
    public function count($where = '1=1', $params = []) {
        return $this->db->count($this->table, $where, $params);
    }
    
    /**
     * 检查记录是否存在
     * 
     * @param string $where 条件语句
     * @param array $params 参数
     * @return bool
     */
    public function exists($where, $params = []) {
        return $this->count($where, $params) > 0;
    }
    
    /**
     * 分页查询
     * 
     * @param int $page 页码
     * @param int $pageSize 每页条数
     * @param string $where 条件语句
     * @param array $params 参数
     * @param string $order 排序
     * @return array 包含data和pagination的数组
     */
    public function paginate($page = 1, $pageSize = 10, $where = '1=1', $params = [], $order = '') {
        $page = max(1, (int)$page);
        $pageSize = max(1, min(100, (int)$pageSize));
        
        $offset = ($page - 1) * $pageSize;
        $total = $this->count($where, $params);
        $totalPages = (int)ceil($total / $pageSize);
        
        $data = $this->findBy($where, $params, $order, $pageSize, $offset);
        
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
     * 批量插入
     * 
     * @param array $rows 数据行数组
     * @param bool $ignoreErrors 是否忽略错误
     * @return bool
     */
    public function batchInsert($rows, $ignoreErrors = false) {
        if (empty($rows)) {
            return true;
        }
        
        // 获取字段列表
        $columns = array_keys($rows[0]);
        
        // 构建SQL
        $ignore = $ignoreErrors ? 'IGNORE' : '';
        $sql = sprintf(
            '%s INSERT INTO `%s` (`%s`) VALUES ',
            $ignore,
            $this->table,
            implode('`, `', $columns)
        );
        
        $placeholders = [];
        $params = [];
        
        foreach ($rows as $row) {
            $rowPlaceholders = array_fill(0, count($columns), '?');
            $placeholders[] = '(' . implode(', ', $rowPlaceholders) . ')';
            
            foreach ($columns as $column) {
                $params[] = $row[$column] ?? null;
            }
        }
        
        $sql .= implode(', ', $placeholders);
        
        $this->db->query($sql, $params);
        return true;
    }
}
