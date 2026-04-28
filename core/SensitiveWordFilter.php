<?php
/**
 * 敏感词过滤类
 * 基于DFA算法（确定有穷自动机）实现高效的敏感词匹配
 * 校园内容安全审核过滤系统
 * 
 * @package CampusContentAudit
 * @version 1.0.0
 */

class SensitiveWordFilter {
    /**
     * 敏感词库根节点
     * @var array
     */
    private $root = [];
    
    /**
     * 敏感词列表（原始数据）
     * @var array
     */
    private $wordList = [];
    
    /**
     * 是否已经构建树
     * @var bool
     */
    private $built = false;
    
    /**
     * 敏感词替换字符
     * @var string
     */
    private $replaceChar = '*';
    
    /**
     * 单例实例
     * @var SensitiveWordFilter|null
     */
    private static $instance = null;
    
    /**
     * 获取单例实例
     * 
     * @return SensitiveWordFilter
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * 构造函数
     * 私有化，防止直接实例化
     */
    private function __construct() {
        $this->loadFromDatabase();
    }
    
    /**
     * 阻止对象克隆
     */
    private function __clone() {}
    
    /**
     * 从数据库加载敏感词
     * 
     * @return void
     */
    public function loadFromDatabase() {
        try {
            $db = Database::getInstance();
            
            // 查询所有启用的敏感词
            $words = $db->query(
                'SELECT sw.*, wc.auto_block as category_auto_block, wc.risk_level as category_risk_level 
                 FROM sensitive_words sw 
                 LEFT JOIN word_categories wc ON sw.category_id = wc.id 
                 WHERE sw.status = 1'
            );
            
            if (empty($words)) {
                return;
            }
            
            $this->wordList = $words;
            
            // 构建DFA树
            $this->buildTree($words);
            $this->built = true;
            
        } catch (Exception $e) {
            // 记录错误但不中断
            error_log('敏感词库加载失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 手动添加敏感词
     * 
     * @param string $word 敏感词
     * @param array $info 额外信息
     * @return void
     */
    public function addWord($word, $info = []) {
        $word = trim($word);
        if (empty($word)) {
            return;
        }
        
        $this->wordList[] = array_merge(['word' => $word], $info);
        $this->insertWord($word, $info);
        $this->built = true;
    }
    
    /**
     * 批量添加敏感词
     * 
     * @param array $words 敏感词数组
     * @return void
     */
    public function addWords($words) {
        foreach ($words as $word) {
            if (is_array($word)) {
                $this->addWord($word['word'] ?? '', $word);
            } else {
                $this->addWord($word);
            }
        }
    }
    
    /**
     * 构建DFA树
     * 
     * @param array $words 敏感词列表
     * @return void
     */
    private function buildTree($words) {
        $this->root = [];
        
        foreach ($words as $wordData) {
            $word = trim($wordData['word'] ?? '');
            if (empty($word)) {
                continue;
            }
            $this->insertWord($word, $wordData);
        }
    }
    
    /**
     * 向树中插入单个敏感词
     * 
     * @param string $word 敏感词
     * @param array $info 词信息
     * @return void
     */
    private function insertWord($word, $info = []) {
        $current = &$this->root;
        $length = mb_strlen($word, 'UTF-8');
        
        for ($i = 0; $i < $length; $i++) {
            $char = mb_substr($word, $i, 1, 'UTF-8');
            
            if (!isset($current[$char])) {
                $current[$char] = [];
            }
            
            $current = &$current[$char];
            
            // 如果是最后一个字符，标记为结束节点
            if ($i === $length - 1) {
                $current['__end__'] = [
                    'word' => $word,
                    'info' => $info
                ];
            }
        }
    }
    
    /**
     * 检测文本中是否包含敏感词
     * 
     * @param string $text 待检测文本
     * @param bool $hasMatch 是否只检测是否存在
     * @return bool|array 如果hasMatch为true返回bool，否则返回匹配结果
     */
    public function detect($text, $hasMatch = false) {
        if (!$this->built || empty($this->root)) {
            return $hasMatch ? false : [];
        }
        
        $text = trim($text);
        if (empty($text)) {
            return $hasMatch ? false : [];
        }
        
        $matches = [];
        $length = mb_strlen($text, 'UTF-8');
        
        for ($i = 0; $i < $length; $i++) {
            $current = $this->root;
            $matchStart = $i;
            $matchEnd = -1;
            $matchInfo = null;
            
            for ($j = $i; $j < $length; $j++) {
                $char = mb_substr($text, $j, 1, 'UTF-8');
                
                if (!isset($current[$char])) {
                    break;
                }
                
                $current = $current[$char];
                
                // 检查是否是结束节点
                if (isset($current['__end__'])) {
                    $matchEnd = $j;
                    $matchInfo = $current['__end__'];
                }
            }
            
            // 如果找到匹配
            if ($matchEnd >= $matchStart && $matchInfo !== null) {
                $matchWord = mb_substr($text, $matchStart, $matchEnd - $matchStart + 1, 'UTF-8');
                
                $matches[] = [
                    'word' => $matchWord,
                    'original_word' => $matchInfo['word'],
                    'start' => $matchStart,
                    'end' => $matchEnd,
                    'info' => $matchInfo['info'] ?? []
                ];
                
                // 跳过已匹配的字符
                $i = $matchEnd;
            }
        }
        
        if ($hasMatch) {
            return !empty($matches);
        }
        
        return $matches;
    }
    
    /**
     * 过滤文本，替换敏感词
     * 
     * @param string $text 待过滤文本
     * @param string|null $replaceChar 替换字符
     * @return string 过滤后的文本
     */
    public function filter($text, $replaceChar = null) {
        if ($replaceChar === null) {
            $replaceChar = $this->replaceChar;
        }
        
        $matches = $this->detect($text);
        if (empty($matches)) {
            return $text;
        }
        
        // 按起始位置排序
        usort($matches, function($a, $b) {
            return $a['start'] - $b['start'];
        });
        
        // 合并重叠的匹配
        $merged = [];
        foreach ($matches as $match) {
            if (empty($merged)) {
                $merged[] = $match;
            } else {
                $last = end($merged);
                if ($match['start'] <= $last['end'] + 1) {
                    // 重叠或相邻，合并
                    $last['end'] = max($last['end'], $match['end']);
                    $last['word'] = mb_substr($text, $last['start'], $last['end'] - $last['start'] + 1, 'UTF-8');
                    $merged[count($merged) - 1] = $last;
                } else {
                    $merged[] = $match;
                }
            }
        }
        
        // 替换敏感词
        $result = $text;
        $offset = 0;
        
        foreach ($merged as $match) {
            $length = $match['end'] - $match['start'] + 1;
            $replacement = str_repeat($replaceChar, $length);
            
            $result = mb_substr($result, 0, $match['start'] + $offset, 'UTF-8') .
                      $replacement .
                      mb_substr($result, $match['end'] + $offset + 1, null, 'UTF-8');
            
            $offset += mb_strlen($replacement, 'UTF-8') - $length;
        }
        
        return $result;
    }
    
    /**
     * 综合检测文本，返回详细的审核结果
     * 
     * @param string $text 待检测文本
     * @return array 审核结果
     */
    public function audit($text) {
        $result = [
            'passed' => true,
            'risk_level' => 0,
            'matched_words' => [],
            'auto_block' => false,
            'need_review' => false,
            'message' => '内容审核通过'
        ];
        
        $matches = $this->detect($text);
        
        if (empty($matches)) {
            return $result;
        }
        
        $result['matched_words'] = $matches;
        $riskLevel = 0;
        $autoBlock = false;
        $needReview = false;
        
        foreach ($matches as $match) {
            $info = $match['info'] ?? [];
            
            // 确定风险等级（取最高）
            $wordRisk = $info['risk_level'] ?? $info['category_risk_level'] ?? 2;
            if ($wordRisk > $riskLevel) {
                $riskLevel = $wordRisk;
            }
            
            // 检查是否需要自动拦截
            $wordAutoBlock = $info['auto_block'] ?? $info['category_auto_block'] ?? 1;
            if ($wordAutoBlock) {
                $autoBlock = true;
            }
            
            // 检查是否需要人工复审
            if (isset($info['need_review']) && $info['need_review']) {
                $needReview = true;
            }
        }
        
        $result['risk_level'] = $riskLevel;
        $result['auto_block'] = $autoBlock;
        $result['need_review'] = $needReview;
        
        // 根据风险等级和配置确定是否通过
        if ($autoBlock || ($riskLevel >= 3 && HIGH_RISK_AUTO_BLOCK)) {
            $result['passed'] = false;
            $result['message'] = '内容包含违规敏感词，已被拦截';
        } elseif ($needReview || ($riskLevel >= 2 && MEDIUM_RISK_NEED_REVIEW)) {
            $result['passed'] = true;
            $result['need_review'] = true;
            $result['message'] = '内容需人工复审';
        } else {
            $result['passed'] = true;
            $result['message'] = '内容包含低风险敏感词，已放行';
        }
        
        return $result;
    }
    
    /**
     * 获取敏感词列表
     * 
     * @return array
     */
    public function getWordList() {
        return $this->wordList;
    }
    
    /**
     * 清空敏感词库
     * 
     * @return void
     */
    public function clear() {
        $this->root = [];
        $this->wordList = [];
        $this->built = false;
    }
    
    /**
     * 重新加载敏感词库
     * 
     * @return void
     */
    public function reload() {
        $this->clear();
        $this->loadFromDatabase();
    }
    
    /**
     * 设置替换字符
     * 
     * @param string $char 替换字符
     * @return void
     */
    public function setReplaceChar($char) {
        $this->replaceChar = is_string($char) && strlen($char) > 0 ? $char[0] : '*';
    }
}
