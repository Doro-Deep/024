<?php
/**
 * 敏感词模型
 * 处理敏感词相关的数据操作
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

class SensitiveWordModel extends Model {
    /**
     * 表名
     * @var string
     */
    protected $table = 'sensitive_words';
    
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
        'word', 'category_id', 'word_type', 'match_pattern', 'replacement',
        'risk_level', 'auto_block', 'need_review', 'match_count', 'status',
        'created_by', 'updated_by'
    ];
    
    /**
     * 检查敏感词是否已存在
     * 
     * @param string $word 敏感词
     * @param int $excludeId 排除的ID
     * @return bool
     */
    public function wordExists($word, $excludeId = 0) {
        $where = 'word = ?';
        $params = [$word];
        
        if ($excludeId > 0) {
            $where .= ' AND id != ?';
            $params[] = $excludeId;
        }
        
        return $this->exists($where, $params);
    }
    
    /**
     * 添加敏感词
     * 
     * @param array $data 敏感词数据
     * @param int $userId 操作人ID
     * @return int|false
     */
    public function addWord($data, $userId = null) {
        // 检查是否已存在
        if ($this->wordExists($data['word'])) {
            return false;
        }
        
        // 设置默认值
        $data['word_type'] = $data['word_type'] ?? 1;
        $data['replacement'] = $data['replacement'] ?? '***';
        $data['risk_level'] = $data['risk_level'] ?? 2;
        $data['auto_block'] = $data['auto_block'] ?? 1;
        $data['need_review'] = $data['need_review'] ?? 0;
        $data['match_count'] = 0;
        $data['status'] = $data['status'] ?? 1;
        
        if ($userId !== null) {
            $data['created_by'] = $userId;
            $data['updated_by'] = $userId;
        }
        
        return $this->create($data);
    }
    
    /**
     * 更新敏感词
     * 
     * @param int $id 敏感词ID
     * @param array $data 更新数据
     * @param int $userId 操作人ID
     * @return bool
     */
    public function updateWord($id, $data, $userId = null) {
        // 检查词是否已被其他记录使用
        if (isset($data['word']) && $this->wordExists($data['word'], $id)) {
            return false;
        }
        
        if ($userId !== null) {
            $data['updated_by'] = $userId;
        }
        
        return $this->update($id, $data) > 0;
    }
    
    /**
     * 批量导入敏感词
     * 
     * @param array $words 敏感词数组
     * @param int $userId 操作人ID
     * @param bool $updateExisting 是否更新已存在的
     * @return array 导入结果 ['success' => 成功数量, 'failed' => 失败数量, 'errors' => 错误列表]
     */
    public function batchImport($words, $userId = null, $updateExisting = false) {
        $result = [
            'success' => 0,
            'failed' => 0,
            'errors' => []
        ];
        
        $this->db->beginTransaction();
        
        try {
            foreach ($words as $index => $wordData) {
                // 必须字段检查
                if (!isset($wordData['word']) || trim($wordData['word']) === '') {
                    $result['failed']++;
                    $result['errors'][] = "第{$index}行：敏感词不能为空";
                    continue;
                }
                
                $wordData['word'] = trim($wordData['word']);
                
                // 检查是否已存在
                $existing = $this->findOne('word = ?', [$wordData['word']]);
                
                if ($existing) {
                    if ($updateExisting) {
                        // 更新已存在的
                        if ($userId !== null) {
                            $wordData['updated_by'] = $userId;
                        }
                        $this->update($existing['id'], $wordData);
                        $result['success']++;
                    } else {
                        $result['failed']++;
                        $result['errors'][] = "第{$index}行：敏感词 '{$wordData['word']}' 已存在";
                    }
                } else {
                    // 添加新的
                    $wordId = $this->addWord($wordData, $userId);
                    if ($wordId) {
                        $result['success']++;
                    } else {
                        $result['failed']++;
                        $result['errors'][] = "第{$index}行：添加敏感词 '{$wordData['word']}' 失败";
                    }
                }
            }
            
            $this->db->commit();
            
            // 刷新敏感词过滤器缓存
            $filter = SensitiveWordFilter::getInstance();
            $filter->reload();
            
        } catch (Exception $e) {
            $this->db->rollBack();
            $result['errors'][] = '导入过程中发生错误：' . $e->getMessage();
        }
        
        return $result;
    }
    
    /**
     * 获取敏感词列表（分页）
     * 
     * @param int $page 页码
     * @param int $pageSize 每页条数
     * @param array $filters 过滤条件
     * @return array
     */
    public function getWordList($page = 1, $pageSize = 10, $filters = []) {
        $where = '1=1';
        $params = [];
        
        // 关键词搜索
        if (!empty($filters['keyword'])) {
            $where .= ' AND (sw.word LIKE ?)';
            $keyword = '%' . $filters['keyword'] . '%';
            $params[] = $keyword;
        }
        
        // 分类过滤
        if (!empty($filters['category_id'])) {
            $where .= ' AND sw.category_id = ?';
            $params[] = $filters['category_id'];
        }
        
        // 风险等级过滤
        if (isset($filters['risk_level']) && $filters['risk_level'] !== '') {
            $where .= ' AND sw.risk_level = ?';
            $params[] = $filters['risk_level'];
        }
        
        // 状态过滤
        if (isset($filters['status']) && $filters['status'] !== '') {
            $where .= ' AND sw.status = ?';
            $params[] = $filters['status'];
        }
        
        $sql = 'SELECT sw.*, wc.category_name, wc.category_code 
                FROM sensitive_words sw 
                LEFT JOIN word_categories wc ON sw.category_id = wc.id 
                WHERE ' . $where . ' 
                ORDER BY sw.created_at DESC';
        
        $page = max(1, (int)$page);
        $pageSize = max(1, min(100, (int)$pageSize));
        $offset = ($page - 1) * $pageSize;
        
        // 获取总数
        $countSql = 'SELECT COUNT(*) as count 
                     FROM sensitive_words sw 
                     LEFT JOIN word_categories wc ON sw.category_id = wc.id 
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
     * 获取所有分类
     * 
     * @return array
     */
    public function getAllCategories() {
        return $this->db->query(
            'SELECT * FROM word_categories WHERE status = 1 ORDER BY sort_order ASC, id ASC'
        );
    }
    
    /**
     * 增加匹配次数
     * 
     * @param int $wordId 敏感词ID
     * @param int $count 增加次数
     * @return bool
     */
    public function incrementMatchCount($wordId, $count = 1) {
        return $this->db->query(
            'UPDATE sensitive_words SET match_count = match_count + ? WHERE id = ?',
            [$count, $wordId]
        );
    }
    
    /**
     * 解析CSV文件为敏感词数组
     * 
     * @param string $filePath CSV文件路径
     * @return array
     */
    public function parseCsvFile($filePath) {
        $words = [];
        
        if (!file_exists($filePath)) {
            return $words;
        }
        
        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            return $words;
        }
        
        // 跳过第一行（表头）
        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            return $words;
        }
        
        // 标准化表头
        $header = array_map('trim', $header);
        $header = array_map('strtolower', $header);
        
        while (($data = fgetcsv($handle)) !== false) {
            if (count($data) < 1) {
                continue;
            }
            
            $wordData = [];
            
            foreach ($header as $index => $field) {
                $value = isset($data[$index]) ? trim($data[$index]) : '';
                
                switch ($field) {
                    case 'word':
                    case '敏感词':
                        $wordData['word'] = $value;
                        break;
                    case 'category_id':
                    case '分类id':
                        $wordData['category_id'] = (int)$value ?: 8; // 默认其他违规
                        break;
                    case 'word_type':
                    case '类型':
                        $wordData['word_type'] = (int)$value ?: 1;
                        break;
                    case 'replacement':
                    case '替换':
                        $wordData['replacement'] = $value ?: '***';
                        break;
                    case 'risk_level':
                    case '风险等级':
                        $wordData['risk_level'] = (int)$value ?: 2;
                        break;
                    case 'auto_block':
                    case '自动拦截':
                        $wordData['auto_block'] = (int)$value ?: 1;
                        break;
                    case 'need_review':
                    case '需要复审':
                        $wordData['need_review'] = (int)$value ?: 0;
                        break;
                }
            }
            
            if (isset($wordData['word']) && $wordData['word'] !== '') {
                // 默认分类
                if (!isset($wordData['category_id'])) {
                    $wordData['category_id'] = 8; // 其他违规
                }
                $words[] = $wordData;
            }
        }
        
        fclose($handle);
        return $words;
    }
    
    /**
     * 导出敏感词到CSV
     * 
     * @param array $filters 过滤条件
     * @return string CSV内容
     */
    public function exportToCsv($filters = []) {
        $list = $this->getWordList(1, 10000, $filters);
        $words = $list['data'];
        
        $csv = "敏感词,分类ID,类型,替换字符,风险等级,自动拦截,需要复审,匹配次数,状态\n";
        
        foreach ($words as $word) {
            $csv .= implode(',', [
                '"' . str_replace('"', '""', $word['word']) . '"',
                $word['category_id'],
                $word['word_type'],
                '"' . $word['replacement'] . '"',
                $word['risk_level'],
                $word['auto_block'],
                $word['need_review'],
                $word['match_count'],
                $word['status']
            ]) . "\n";
        }
        
        return $csv;
    }
}
