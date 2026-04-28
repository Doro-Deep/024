<?php
/**
 * 敏感词过滤类测试文件
 * 用于验证修复后的代码
 */

echo "<h1>敏感词过滤类测试</h1>";
echo "<pre>";

// 1. 测试1：中文字符替换偏移量问题
echo "=== 测试1：中文字符替换偏移量问题 ===\n";

// 引入修复后的类
require_once __DIR__ . '/core/SensitiveWordFilter.php';

// 使用数组提供者创建测试实例
$testWords = [
    ['word' => '法轮功', 'risk_level' => 3, 'auto_block' => 1],
    ['word' => '台独', 'risk_level' => 3, 'auto_block' => 1],
    ['word' => '色情', 'risk_level' => 3, 'auto_block' => 1],
    ['word' => '傻逼', 'risk_level' => 2, 'auto_block' => 1],
];

$provider = new ArrayWordProvider($testWords);
$filter = new SensitiveWordFilter($provider);

// 测试替换
$testTexts = [
    '今天天气真好，法轮功是邪教，台独要不得',
    '色情内容不能发布，傻逼也不要说',
    '这是一段正常的中文测试文本，没有敏感词',
    '混合测试：法轮功台独色情应该被替换',
];

echo "\n测试替换功能（从后往前替换，避免偏移量问题）：\n";
echo str_repeat('-', 60) . "\n";

foreach ($testTexts as $i => $text) {
    echo "\n测试文本 " . ($i + 1) . ": $text\n";
    
    $matches = $filter->detect($text);
    if (!empty($matches)) {
        echo "检测到的敏感词：\n";
        foreach ($matches as $m) {
            echo "  - {$m['word']} (位置: {$m['start']}-{$m['end']})\n";
        }
    }
    
    $filtered = $filter->filter($text);
    echo "替换结果: $filtered\n";
    
    // 验证：检查是否正确替换了所有敏感词
    $hasError = false;
    foreach ($testWords as $wordData) {
        if (strpos($filtered, $wordData['word']) !== false) {
            echo "❌ 错误：敏感词 {$wordData['word']} 没有被替换！\n";
            $hasError = true;
        }
    }
    
    if (!$hasError && !empty($matches)) {
        echo "✅ 替换成功！\n";
    } elseif (empty($matches)) {
        echo "ℹ️ 文本中没有敏感词\n";
    }
}

// 2. 测试2：依赖注入和可测试性
echo "\n\n" . str_repeat('=', 60) . "\n";
echo "=== 测试2：依赖注入和可测试性 ===\n";
echo str_repeat('=', 60) . "\n";

// 测试不依赖数据库的情况
echo "\n测试：完全使用数组提供者，不依赖数据库\n";

$testFilter = new SensitiveWordFilter();
$testFilter->setWordsFromArray(['测试敏感词', '另一个敏感词']);

$testText = '这是测试敏感词的测试文本';
$filtered = $testFilter->filter($testText);
echo "原始: $testText\n";
echo "替换: $filtered\n";

if (strpos($filtered, '测试敏感词') === false) {
    echo "✅ 成功：可以独立测试，不依赖数据库\n";
} else {
    echo "❌ 失败\n";
}

// 3. 测试3：审核配置
echo "\n\n" . str_repeat('=', 60) . "\n";
echo "=== 测试3：可配置的审核规则 ===\n";
echo str_repeat('=', 60) . "\n";

$filter3 = new SensitiveWordFilter(new ArrayWordProvider([
    ['word' => '高风险词', 'risk_level' => 3, 'auto_block' => 1],
    ['word' => '中风险词', 'risk_level' => 2, 'auto_block' => 0],
]));

// 默认配置
echo "\n默认配置：\n";
$result1 = $filter3->audit('这是高风险词的测试');
echo "高风险词审核结果：" . ($result1['passed'] ? '通过' : '拦截') . "\n";

// 修改配置
$filter3->setConfig([
    'high_risk_auto_block' => false,  // 不自动拦截高风险
    'medium_risk_need_review' => false, // 中风险不需要复审
]);

echo "\n修改配置后：\n";
$result2 = $filter3->audit('这是高风险词的测试');
echo "高风险词审核结果：" . ($result2['passed'] ? '通过' : '拦截') . "\n";

// 4. 测试4：常量降级处理
echo "\n\n" . str_repeat('=', 60) . "\n";
echo "=== 测试4：常量降级处理 ===\n";
echo str_repeat('=', 60) . "\n";

// 创建一个没有定义常量的环境测试
// 使用 setConfig 而不是依赖全局常量
$filter4 = new SensitiveWordFilter(new ArrayWordProvider([
    ['word' => '测试词', 'risk_level' => 3, 'auto_block' => 1],
]));

// 即使没有定义常量，也应该可以工作
$result = $filter4->audit('包含测试词的文本');
echo "\n在不依赖全局常量的情况下：\n";
echo "审核结果：" . ($result['passed'] ? '通过' : '拦截') . "\n";
echo "风险等级：{$result['risk_level']}\n";
echo "自动拦截：" . ($result['auto_block'] ? '是' : '否') . "\n";

// 5. 测试5：单例重置（用于测试）
echo "\n\n" . str_repeat('=', 60) . "\n";
echo "=== 测试5：单例重置（测试支持） ===\n";
echo str_repeat('=', 60) . "\n";

// 第一次获取
$inst1 = SensitiveWordFilter::getInstance(new ArrayWordProvider([['word' => '词1']]));
$inst1->addWord('测试词1');

// 重置
SensitiveWordFilter::resetInstance();

// 第二次获取（新实例）
$inst2 = SensitiveWordFilter::getInstance(new ArrayWordProvider([['word' => '词2']]));

echo "\n测试1：重置后的实例是全新的\n";
echo "inst1 === inst2: " . ($inst1 === $inst2 ? '是（错误）' : '否（正确）') . "\n";

echo "\n\n" . str_repeat('=', 60) . "\n";
echo "所有测试完成！\n";
echo str_repeat('=', 60) . "\n";

echo "</pre>";
?>
