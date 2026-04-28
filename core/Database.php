<?php
/**
 * 数据库操作类
 * 基于PDO的单例模式数据库连接类
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

class Database {
    /**
     * 单例实例
     * @var Database|null
     */
    private static $instance = null;
    
    /**
     * PDO连接实例
     * @var PDO|null
     */
    private $pdo = null;
    
    /**
     * 最后执行的SQL语句
     * @var string
     */
    private $lastSql = '';
    
    /**
     * 最后执行的参数
     * @var array
     */
    private $lastParams = [];
    
    /**
     * 构造函数
     * 私有化，防止直接实例化
     * 
     * @param array $config 数据库配置
     */
    private function __construct($config) {
        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $config['host'],
                $config['port'],
                $config['database'],
                $config['charset']
            );
            
            $this->pdo = new PDO(
                $dsn,
                $config['username'],
                $config['password'],
                $config['options']
            );
            
        } catch (PDOException $e) {
            throw new Exception('数据库连接失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 阻止对象克隆
     */
    private function __clone() {}
    
    /**
     * 获取单例实例
     * 
     * @param array $config 数据库配置
     * @return Database
     */
    public static function getInstance($config = null) {
        if (self::$instance === null) {
            if ($config === null) {
                // 从配置文件加载
                $dbConfig = require CONFIG_PATH . '/database.php';
                $config = $dbConfig['connections'][$dbConfig['default']];
            }
            self::$instance = new self($config);
        }
        return self::$instance;
    }
    
    /**
     * 获取PDO实例
     * 
     * @return PDO
     */
    public function getPdo() {
        return $this->pdo;
    }
    
    /**
     * 执行查询语句（SELECT）
     * 
     * @param string $sql SQL语句
     * @param array $params 参数绑定
     * @return array 查询结果
     */
    public function query($sql, $params = []) {
        $this->lastSql = $sql;
        $this->lastParams = $params;
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $this->logError($e, $sql, $params);
            throw new Exception('查询执行失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 执行单行查询
     * 
     * @param string $sql SQL语句
     * @param array $params 参数绑定
     * @return array|null 查询结果
     */
    public function fetch($sql, $params = []) {
        $result = $this->query($sql, $params);
        return !empty($result) ? $result[0] : null;
    }
    
    /**
     * 执行插入语句
     * 
     * @param string $table 表名
     * @param array $data 数据数组 ['column' => 'value']
     * @return int 插入的ID
     */
    public function insert($table, $data) {
        $columns = array_keys($data);
        $placeholders = array_fill(0, count($columns), '?');
        
        $sql = sprintf(
            'INSERT INTO `%s` (`%s`) VALUES (%s)',
            $table,
            implode('`, `', $columns),
            implode(', ', $placeholders)
        );
        
        $this->lastSql = $sql;
        $this->lastParams = array_values($data);
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(array_values($data));
            return (int)$this->pdo->lastInsertId();
        } catch (PDOException $e) {
            $this->logError($e, $sql, $data);
            throw new Exception('插入执行失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 执行更新语句
     * 
     * @param string $table 表名
     * @param array $data 更新数据
     * @param string $where 条件语句
     * @param array $params 条件参数
     * @return int 影响行数
     */
    public function update($table, $data, $where, $params = []) {
        $setParts = [];
        $allParams = [];
        
        foreach ($data as $column => $value) {
            $setParts[] = sprintf('`%s` = ?', $column);
            $allParams[] = $value;
        }
        
        $allParams = array_merge($allParams, $params);
        
        $sql = sprintf(
            'UPDATE `%s` SET %s WHERE %s',
            $table,
            implode(', ', $setParts),
            $where
        );
        
        $this->lastSql = $sql;
        $this->lastParams = $allParams;
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($allParams);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            $this->logError($e, $sql, $allParams);
            throw new Exception('更新执行失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 执行删除语句
     * 
     * @param string $table 表名
     * @param string $where 条件语句
     * @param array $params 条件参数
     * @return int 影响行数
     */
    public function delete($table, $where, $params = []) {
        $sql = sprintf('DELETE FROM `%s` WHERE %s', $table, $where);
        
        $this->lastSql = $sql;
        $this->lastParams = $params;
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            $this->logError($e, $sql, $params);
            throw new Exception('删除执行失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 获取表记录数
     * 
     * @param string $table 表名
     * @param string $where 条件语句
     * @param array $params 条件参数
     * @return int 记录数
     */
    public function count($table, $where = '1=1', $params = []) {
        $sql = sprintf('SELECT COUNT(*) as count FROM `%s` WHERE %s', $table, $where);
        $result = $this->fetch($sql, $params);
        return (int)($result['count'] ?? 0);
    }
    
    /**
     * 根据ID查找记录
     * 
     * @param string $table 表名
     * @param int $id ID值
     * @param string $idField ID字段名
     * @return array|null
     */
    public function findById($table, $id, $idField = 'id') {
        $sql = sprintf('SELECT * FROM `%s` WHERE `%s` = ? LIMIT 1', $table, $idField);
        return $this->fetch($sql, [$id]);
    }
    
    /**
     * 开始事务
     * 
     * @return bool
     */
    public function beginTransaction() {
        return $this->pdo->beginTransaction();
    }
    
    /**
     * 提交事务
     * 
     * @return bool
     */
    public function commit() {
        return $this->pdo->commit();
    }
    
    /**
     * 回滚事务
     * 
     * @return bool
     */
    public function rollBack() {
        return $this->pdo->rollBack();
    }
    
    /**
     * 检查是否在事务中
     * 
     * @return bool
     */
    public function inTransaction() {
        return $this->pdo->inTransaction();
    }
    
    /**
     * 获取最后执行的SQL
     * 
     * @return string
     */
    public function getLastSql() {
        return $this->lastSql;
    }
    
    /**
     * 获取最后执行的参数
     * 
     * @return array
     */
    public function getLastParams() {
        return $this->lastParams;
    }
    
    /**
     * 记录数据库错误日志
     * 
     * @param PDOException $e 异常对象
     * @param string $sql SQL语句
     * @param array $params 参数
     */
    private function logError(PDOException $e, $sql, $params) {
        $logMessage = sprintf(
            "[%s] Database Error: %s\nSQL: %s\nParams: %s\n",
            date('Y-m-d H:i:s'),
            $e->getMessage(),
            $sql,
            json_encode($params, JSON_UNESCAPED_UNICODE)
        );
        
        $logFile = LOG_PATH . '/db_error_' . date('Y-m-d') . '.log';
        error_log($logMessage, 3, $logFile);
    }
    
    /**
     * 析构函数
     */
    public function __destruct() {
        $this->pdo = null;
    }
}
