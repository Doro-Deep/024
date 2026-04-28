<?php
/**
 * 敏感词过滤类
 * 基于DFA算法（确定有穷自动机）实现高效的敏感词匹配
 * 
 * 修复版本：
 * 1. 修复中文字符替换偏移量问题
 * 2. 添加依赖注入支持，便于测试
 * 3. 移除构造函数的数据库依赖，支持多种数据源
 * 4. 添加可配置的审核规则
 * 
 * @package CampusContentAudit
 * @version 2.0.0
 */

interface WordProviderInterface {
    /**
     * 获取敏感词列表
     * @return array 格式：[['word' => '敏感词', 'risk_level' => 2, ...], ...]
     */
    public function getWords();
}

class ArrayWordProvider implements WordProviderInterface {
    private $words;
    
    public function __construct(array $words) {
        $this->words = $words;
    }
    
    public function getWords() {
        return $this->words;
    }
}

class DatabaseWordProvider implements WordProviderInterface {
    private $db;
    private $loaded = false;
    private $words = [];
    
    public function __construct($db = null) {
        $this->db = $db;
    }
    
    public function getWords() {
        if ($this->loaded) {
            return $this->words;
        }
        
        try {
            if ($this->db === null) {
                if (!class_exists('Database')) {
                    throw new RuntimeException('Database class not found');
                }
                $this->db = Database::getInstance();
            }
            
            $this->words = $this->db->query(
                'SELECT sw.*, wc.auto_block as category_auto_block, wc.risk_level as category_risk_level 
                 FROM sensitive_words sw 
                 LEFT JOIN word_categories wc ON sw.category_id = wc.id 
                 WHERE sw.status = 1'
            );
            
        } catch (Exception $e) {
            error_log('敏感词库加载失败: ' . $e->getMessage());
            $this->words = [];
        }
        
        $this->loaded = true;
        return $this->words;
    }
}

class SensitiveWordFilter {
    /**
     * 敏感词库根节点 (Trie树)
     * @var array
     */
    private $root = [];
    
    /**
     * 敏感词列表（原始数据）
     * @var array
     */
    private $wordList = [];
    
    /**
     * 敏感词提供者
     * @var WordProviderInterface|null
     */
    private $wordProvider = null;
    
    /**
     * 敏感词替换字符
     * @var string
     */
    private $replaceChar = '*';
    
    /**
     * 审核配置
     * @var array
     */
    private $config = [
        'high_risk_auto_block' => true,
        'medium_risk_need_review' => true,
    ];
    
    /**
     * 单例实例
     * @var SensitiveWordFilter|null
     */
    private static $instance = null;
    
    /**
     * 获取单例实例
     * 
     * @param WordProviderInterface|null $provider 敏感词提供者（用于依赖注入/测试）
     * @return SensitiveWordFilter
     */
    public static function getInstance(WordProviderInterface $provider = null) {
        if (self::$instance === null) {
            self::$instance = new self($provider);
        }
        return self::$instance;
    }
    
    /**
     * 重置单例（用于测试）
     */
    public static function resetInstance() {
        self::$instance = null;
    }
    
    /**
     * 构造函数
     * 
     * @param WordProviderInterface|null $provider 敏感词提供者
     */
    public function __construct(WordProviderInterface $provider = null) {
        $this->wordProvider = $provider;
        
        // 仅在提供了provider或已定义Database类时才加载
        if ($provider !== null || $this->canUseDatabase()) {
            $this->loadWords();
        }
    }
    
    /**
     * 检查是否可以使用数据库
     * @return bool
     */
    private function canUseDatabase() {
        return class_exists('Database');
    }
    
    /**
     * 阻止对象克隆
     */
    private function __clone() {}
    
    /**
     * 设置审核配置
     * 
     * @param array $config 配置项
     */
    public function setConfig(array $config) {
        $this->config = array_merge($this->config, $config);
    }
    
    /**
     * 设置敏感词提供者
     * 
     * @param WordProviderInterface $provider
     */
    public function setWordProvider(WordProviderInterface $provider) {
        $this->wordProvider = $provider;
    }
    
    /**
     * 从提供者加载敏感词
     * 
     * @return void
     */
    public function loadWords() {
        $provider = $this->wordProvider;
        
        // 如果没有设置provider，尝试使用数据库
        if ($provider === null) {
            if ($this->canUseDatabase()) {
                $provider = new DatabaseWordProvider();
            } else {
                return;
            }
        }
        
        $words = $provider->getWords();
        
        if (!empty($words)) {
            $this->wordList = $words;
            $this->buildTree($words);
        }
    }
    
    /**
     * 从数组直接设置敏感词（用于测试）
     * 
     * @param array $words 敏感词数组
     * @return void
     */
    public function setWordsFromArray(array $words) {
        $this->clear();
        
        foreach ($words as $word) {
            if (is_string($word)) {
                $this->addWord($word);
            } elseif (is_array($word) && isset($word['word'])) {
                $this->addWord($word['word'], $word);
            }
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
        
        // 检查是否已存在（避免重复）
        $exists = false;
        foreach ($this->wordList as $existing) {
            $existingWord = is_array($existing) ? ($existing['word'] ?? '') : $existing;
            if ($existingWord === $word) {
                $exists = true;
                break;
            }
        }
        
        if (!$exists) {
            $this->wordList[] = array_merge(['word' => $word], $info);
            $this->insertWord($word, $info);
        }
    }
    
    /**
     * 批量添加敏感词
     * 
     * @param array $words 敏感词数组
     * @return void
     */
    public function addWords(array $words) {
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
    private function buildTree(array $words) {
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
    private function insertWord($word, array $info = []) {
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
        if (empty($this->root)) {
            return $hasMatch ? false : [];
        }
        
        $text = trim($text);
        if (empty($text)) {
            return $hasMatch ? false : [];
        }
        
        // 将文本转换为字符数组（多字节安全）
        $chars = [];
        $length = mb_strlen($text, 'UTF-8');
        for ($i = 0; $i < $length; $i++) {
            $chars[] = mb_substr($text, $i, 1, 'UTF-8');
        }
        
        $matches = [];
        
        for ($i = 0; $i < $length; $i++) {
            $current = $this->root;
            $matchStart = $i;
            $matchEnd = -1;
            $matchInfo = null;
            
            for ($j = $i; $j < $length; $j++) {
                $char = $chars[$j];
                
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
                $matchWord = implode('', array_slice($chars, $matchStart, $matchEnd - $matchStart + 1));
                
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
     * 修复版本：使用字符数组从后往前替换，避免偏移量问题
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
        
        // 将文本转换为字符数组（多字节安全）
        $chars = [];
        $length = mb_strlen($text, 'UTF-8');
        for ($i = 0; $i < $length; $i++) {
            $chars[] = mb_substr($text, $i, 1, 'UTF-8');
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
                    $merged[count($merged) - 1] = $last;
                } else {
                    $merged[] = $match;
                }
            }
        }
        
        // 从后往前替换，避免位置偏移问题
        // 这是关键修复：从后往前替换，前面的索引不会受影响
        for ($i = count($merged) - 1; $i >= 0; $i--) {
            $match = $merged[$i];
            $start = $match['start'];
            $end = $match['end'];
            $length = $end - $start + 1;
            
            // 创建替换数组
            $replacement = array_fill(0, $length, $replaceChar);
            
            // 替换字符数组中的对应位置
            array_splice($chars, $start, $length, $replacement);
        }
        
        // 重新组合为字符串
        return implode('', $chars);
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
        $highRiskAutoBlock = $this->config['high_risk_auto_block'] ?? 
            (defined('HIGH_RISK_AUTO_BLOCK') ? HIGH_RISK_AUTO_BLOCK : true);
        
        $mediumRiskNeedReview = $this->config['medium_risk_need_review'] ?? 
            (defined('MEDIUM_RISK_NEED_REVIEW') ? MEDIUM_RISK_NEED_REVIEW : true);
        
        if ($autoBlock || ($riskLevel >= 3 && $highRiskAutoBlock)) {
            $result['passed'] = false;
            $result['message'] = '内容包含违规敏感词，已被拦截';
        } elseif ($needReview || ($riskLevel >= 2 && $mediumRiskNeedReview)) {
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
     * 检查是否已加载敏感词
     * 
     * @return bool
     */
    public function isLoaded() {
        return !empty($this->root);
    }
    
    /**
     * 清空敏感词库
     * 
     * @return void
     */
    public function clear() {
        $this->root = [];
        $this->wordList = [];
    }
    
    /**
     * 重新加载敏感词库
     * 
     * @return void
     */
    public function reload() {
        $this->clear();
        $this->loadWords();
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
    
    /**
     * 获取Trie树结构（用于调试）
     * 
     * @return array
     */
    public function getTree() {
        return $this->root;
    }
}
