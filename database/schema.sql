-- ============================================
-- 校园内容安全审核过滤系统 - 数据库设计
-- 数据库名: campus_content_audit
-- 字符集: utf8mb4
-- 创建时间: 2026-04-28
-- ============================================

-- 创建数据库
CREATE DATABASE IF NOT EXISTS campus_content_audit 
DEFAULT CHARACTER SET utf8mb4 
DEFAULT COLLATE utf8mb4_unicode_ci;

USE campus_content_audit;

-- ============================================
-- 1. 用户角色表 (roles)
-- 定义系统中的角色类型和权限级别
-- ============================================
CREATE TABLE IF NOT EXISTS roles (
    id INT PRIMARY KEY AUTO_INCREMENT COMMENT '角色ID',
    role_name VARCHAR(50) NOT NULL UNIQUE COMMENT '角色名称',
    role_code VARCHAR(50) NOT NULL UNIQUE COMMENT '角色代码',
    description VARCHAR(255) COMMENT '角色描述',
    level INT NOT NULL DEFAULT 1 COMMENT '权限级别（数字越大权限越高）',
    status TINYINT DEFAULT 1 COMMENT '状态：1-启用，0-禁用',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
    INDEX idx_role_code (role_code),
    INDEX idx_level (level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户角色表';

-- 初始化角色数据
INSERT INTO roles (role_name, role_code, description, level, status) VALUES
('超级管理员', 'super_admin', '拥有系统所有权限，可以管理其他管理员', 100, 1),
('系统管理员', 'admin', '负责系统配置和敏感词管理', 90, 1),
('审核员', 'auditor', '负责内容审核和人工复审', 80, 1),
('教师用户', 'teacher', '可以发布内容，查看自己的审核记录', 30, 1),
('学生用户', 'student', '可以发布内容，查看自己的审核记录', 20, 1),
('普通用户', 'user', '基础用户权限', 10, 1);

-- ============================================
-- 2. 用户表 (users)
-- 存储系统用户信息
-- ============================================
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT COMMENT '用户ID',
    username VARCHAR(50) NOT NULL UNIQUE COMMENT '用户名',
    password VARCHAR(255) NOT NULL COMMENT '密码（加密存储）',
    email VARCHAR(100) COMMENT '邮箱',
    phone VARCHAR(20) COMMENT '手机号',
    real_name VARCHAR(50) COMMENT '真实姓名',
    student_id VARCHAR(50) COMMENT '学号（学生用户）',
    role_id INT NOT NULL DEFAULT 6 COMMENT '角色ID，关联roles表',
    avatar VARCHAR(255) COMMENT '头像URL',
    status TINYINT DEFAULT 1 COMMENT '状态：1-正常，0-禁用，2-限流',
    violation_count INT DEFAULT 0 COMMENT '违规次数',
    last_login_at TIMESTAMP NULL COMMENT '最后登录时间',
    last_login_ip VARCHAR(45) COMMENT '最后登录IP',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
    INDEX idx_username (username),
    INDEX idx_role_id (role_id),
    INDEX idx_status (status),
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户表';

-- 初始化管理员账号（密码: admin123，需要在应用中使用password_hash加密）
INSERT INTO users (username, password, email, real_name, role_id, status) VALUES
('super_admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'super@example.com', '超级管理员', 1, 1),
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin@example.com', '系统管理员', 2, 1),
('auditor', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'auditor@example.com', '审核员', 3, 1);

-- ============================================
-- 3. 敏感词分类表 (word_categories)
-- 对敏感词进行分类管理
-- ============================================
CREATE TABLE IF NOT EXISTS word_categories (
    id INT PRIMARY KEY AUTO_INCREMENT COMMENT '分类ID',
    category_name VARCHAR(50) NOT NULL COMMENT '分类名称',
    category_code VARCHAR(50) NOT NULL UNIQUE COMMENT '分类代码',
    description VARCHAR(255) COMMENT '分类描述',
    risk_level TINYINT DEFAULT 2 COMMENT '风险等级：1-低，2-中，3-高',
    auto_block TINYINT DEFAULT 1 COMMENT '是否自动拦截：1-是，0-否',
    sort_order INT DEFAULT 0 COMMENT '排序',
    status TINYINT DEFAULT 1 COMMENT '状态：1-启用，0-禁用',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
    INDEX idx_category_code (category_code),
    INDEX idx_risk_level (risk_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='敏感词分类表';

-- 初始化敏感词分类
INSERT INTO word_categories (category_name, category_code, description, risk_level, auto_block, sort_order, status) VALUES
('政治敏感', 'political', '涉及政治敏感内容的词汇', 3, 1, 1, 1),
('暴力恐怖', 'violence', '涉及暴力、恐怖内容的词汇', 3, 1, 2, 1),
('色情低俗', 'pornographic', '涉及色情、低俗内容的词汇', 3, 1, 3, 1),
('赌博相关', 'gambling', '涉及赌博内容的词汇', 2, 1, 4, 1),
('毒品相关', 'drug', '涉及毒品内容的词汇', 3, 1, 5, 1),
('侮辱诽谤', 'defamation', '涉及侮辱、诽谤他人的词汇', 2, 1, 6, 1),
('广告诈骗', 'fraud', '涉及广告、诈骗内容的词汇', 2, 0, 7, 1),
('其他违规', 'other', '其他违规内容的词汇', 1, 0, 8, 1);

-- ============================================
-- 4. 敏感词表 (sensitive_words)
-- 存储系统中的敏感词库
-- ============================================
CREATE TABLE IF NOT EXISTS sensitive_words (
    id INT PRIMARY KEY AUTO_INCREMENT COMMENT '敏感词ID',
    word VARCHAR(100) NOT NULL COMMENT '敏感词',
    category_id INT NOT NULL COMMENT '分类ID，关联word_categories表',
    word_type TINYINT DEFAULT 1 COMMENT '词类型：1-精确匹配，2-模糊匹配，3-正则匹配',
    match_pattern VARCHAR(255) COMMENT '匹配模式（用于正则匹配）',
    replacement VARCHAR(100) DEFAULT '***' COMMENT '替换内容',
    risk_level TINYINT DEFAULT 2 COMMENT '风险等级：1-低，2-中，3-高（覆盖分类设置）',
    auto_block TINYINT DEFAULT 1 COMMENT '是否自动拦截：1-是，0-否（覆盖分类设置）',
    need_review TINYINT DEFAULT 0 COMMENT '是否需要人工复审：1-是，0-否',
    match_count INT DEFAULT 0 COMMENT '匹配次数统计',
    status TINYINT DEFAULT 1 COMMENT '状态：1-启用，0-禁用',
    created_by INT COMMENT '创建人ID',
    updated_by INT COMMENT '更新人ID',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
    UNIQUE INDEX uk_word (word),
    INDEX idx_category_id (category_id),
    INDEX idx_risk_level (risk_level),
    INDEX idx_status (status),
    FOREIGN KEY (category_id) REFERENCES word_categories(id) ON DELETE RESTRICT,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='敏感词表';

-- 初始化一些示例敏感词
INSERT INTO sensitive_words (word, category_id, word_type, replacement, risk_level, auto_block, need_review, status) VALUES
('法轮功', 1, 1, '***', 3, 1, 0, 1),
('台独', 1, 1, '***', 3, 1, 0, 1),
('藏独', 1, 1, '***', 3, 1, 0, 1),
('杀人', 2, 1, '***', 3, 1, 0, 1),
('炸弹', 2, 1, '***', 3, 1, 0, 1),
('色情', 3, 1, '***', 3, 1, 0, 1),
('赌博', 4, 1, '***', 2, 1, 0, 1),
('海洛因', 5, 1, '***', 3, 1, 0, 1),
('傻逼', 6, 1, '***', 2, 1, 0, 1),
('诈骗', 7, 1, '***', 2, 0, 1, 1);

-- ============================================
-- 5. 内容分类表 (content_categories)
-- 对发布内容进行分类
-- ============================================
CREATE TABLE IF NOT EXISTS content_categories (
    id INT PRIMARY KEY AUTO_INCREMENT COMMENT '分类ID',
    category_name VARCHAR(50) NOT NULL COMMENT '分类名称',
    category_code VARCHAR(50) NOT NULL UNIQUE COMMENT '分类代码',
    description VARCHAR(255) COMMENT '分类描述',
    need_audit TINYINT DEFAULT 1 COMMENT '是否需要审核：1-是，0-否',
    sort_order INT DEFAULT 0 COMMENT '排序',
    status TINYINT DEFAULT 1 COMMENT '状态：1-启用，0-禁用',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
    INDEX idx_category_code (category_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='内容分类表';

-- 初始化内容分类
INSERT INTO content_categories (category_name, category_code, description, need_audit, sort_order, status) VALUES
('新闻公告', 'news', '校园新闻和公告', 1, 1, 1),
('学习交流', 'study', '学习资料分享和讨论', 1, 2, 1),
('活动通知', 'activity', '校园活动通知', 1, 3, 1),
('二手交易', 'secondhand', '二手物品交易', 1, 4, 1),
('求职招聘', 'job', '求职和招聘信息', 1, 5, 1),
('生活服务', 'life', '校园生活服务', 1, 6, 1);

-- ============================================
-- 6. 内容表 (contents)
-- 存储用户发布的内容
-- ============================================
CREATE TABLE IF NOT EXISTS contents (
    id INT PRIMARY KEY AUTO_INCREMENT COMMENT '内容ID',
    title VARCHAR(200) NOT NULL COMMENT '标题',
    content TEXT NOT NULL COMMENT '内容正文',
    user_id INT NOT NULL COMMENT '发布用户ID',
    category_id INT NOT NULL COMMENT '内容分类ID',
    ip_address VARCHAR(45) COMMENT '发布IP地址',
    user_agent VARCHAR(500) COMMENT '用户代理信息',
    audit_status TINYINT DEFAULT 0 COMMENT '审核状态：0-待审核，1-审核通过，2-审核不通过，3-待复审',
    risk_level TINYINT DEFAULT 0 COMMENT '风险等级：0-正常，1-低风险，2-中风险，3-高风险',
    matched_words TEXT COMMENT '匹配到的敏感词（JSON格式）',
    auto_audit_result TINYINT NULL COMMENT '自动审核结果：1-通过，0-不通过',
    auto_audit_time TIMESTAMP NULL COMMENT '自动审核时间',
    auditor_id INT NULL COMMENT '审核人ID',
    audit_comment TEXT COMMENT '审核意见',
    audit_time TIMESTAMP NULL COMMENT '审核时间',
    is_top TINYINT DEFAULT 0 COMMENT '是否置顶：1-是，0-否',
    view_count INT DEFAULT 0 COMMENT '浏览次数',
    status TINYINT DEFAULT 1 COMMENT '状态：1-正常，0-删除',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
    INDEX idx_user_id (user_id),
    INDEX idx_category_id (category_id),
    INDEX idx_audit_status (audit_status),
    INDEX idx_risk_level (risk_level),
    INDEX idx_created_at (created_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES content_categories(id) ON DELETE RESTRICT,
    FOREIGN KEY (auditor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='内容表';

-- ============================================
-- 7. 内容审核记录表 (content_audit_logs)
-- 存储内容审核的详细记录
-- ============================================
CREATE TABLE IF NOT EXISTS content_audit_logs (
    id INT PRIMARY KEY AUTO_INCREMENT COMMENT '记录ID',
    content_id INT NOT NULL COMMENT '内容ID',
    user_id INT NOT NULL COMMENT '用户ID（发布者）',
    auditor_id INT NULL COMMENT '审核人ID',
    audit_type TINYINT NOT NULL COMMENT '审核类型：1-自动审核，2-人工审核，3-复审',
    before_status TINYINT NOT NULL COMMENT '审核前状态',
    after_status TINYINT NOT NULL COMMENT '审核后状态',
    risk_level TINYINT DEFAULT 0 COMMENT '风险等级',
    matched_words TEXT COMMENT '匹配到的敏感词（JSON格式）',
    audit_comment TEXT COMMENT '审核意见',
    ip_address VARCHAR(45) COMMENT '审核IP地址',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
    INDEX idx_content_id (content_id),
    INDEX idx_user_id (user_id),
    INDEX idx_auditor_id (auditor_id),
    INDEX idx_audit_type (audit_type),
    INDEX idx_created_at (created_at),
    FOREIGN KEY (content_id) REFERENCES contents(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (auditor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='内容审核记录表';

-- ============================================
-- 8. 用户限流记录表 (user_rate_limits)
-- 记录用户发布内容的频率，用于限流控制
-- ============================================
CREATE TABLE IF NOT EXISTS user_rate_limits (
    id INT PRIMARY KEY AUTO_INCREMENT COMMENT '记录ID',
    user_id INT NOT NULL COMMENT '用户ID',
    action_type VARCHAR(50) NOT NULL COMMENT '操作类型：publish-发布内容，comment-评论，login-登录',
    action_count INT DEFAULT 0 COMMENT '操作次数',
    time_window_start TIMESTAMP NOT NULL COMMENT '时间窗口开始时间',
    time_window_end TIMESTAMP NOT NULL COMMENT '时间窗口结束时间',
    is_limited TINYINT DEFAULT 0 COMMENT '是否被限流：1-是，0-否',
    limited_reason VARCHAR(255) COMMENT '限流原因',
    limited_until TIMESTAMP NULL COMMENT '限流截止时间',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
    INDEX idx_user_id (user_id),
    INDEX idx_action_type (action_type),
    INDEX idx_time_window (time_window_start, time_window_end),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户限流记录表';

-- ============================================
-- 9. 系统操作日志表 (system_logs)
-- 记录系统中的关键操作日志
-- ============================================
CREATE TABLE IF NOT EXISTS system_logs (
    id INT PRIMARY KEY AUTO_INCREMENT COMMENT '日志ID',
    user_id INT NULL COMMENT '操作用户ID',
    username VARCHAR(50) COMMENT '用户名',
    action VARCHAR(100) NOT NULL COMMENT '操作类型',
    module VARCHAR(50) NOT NULL COMMENT '操作模块',
    description TEXT COMMENT '操作描述',
    request_data TEXT COMMENT '请求数据（JSON格式）',
    response_data TEXT COMMENT '响应数据（JSON格式）',
    ip_address VARCHAR(45) COMMENT 'IP地址',
    user_agent VARCHAR(500) COMMENT '用户代理',
    status TINYINT DEFAULT 1 COMMENT '操作状态：1-成功，0-失败',
    error_message TEXT COMMENT '错误信息',
    execution_time DECIMAL(10,3) COMMENT '执行时间（秒）',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
    INDEX idx_user_id (user_id),
    INDEX idx_action (action),
    INDEX idx_module (module),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='系统操作日志表';

-- ============================================
-- 10. 系统配置表 (system_configs)
-- 存储系统配置参数
-- ============================================
CREATE TABLE IF NOT EXISTS system_configs (
    id INT PRIMARY KEY AUTO_INCREMENT COMMENT '配置ID',
    config_key VARCHAR(100) NOT NULL UNIQUE COMMENT '配置键',
    config_value TEXT COMMENT '配置值',
    description VARCHAR(255) COMMENT '配置描述',
    config_group VARCHAR(50) DEFAULT 'general' COMMENT '配置分组',
    sort_order INT DEFAULT 0 COMMENT '排序',
    is_visible TINYINT DEFAULT 1 COMMENT '是否在界面显示：1-是，0-否',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
    INDEX idx_config_key (config_key),
    INDEX idx_config_group (config_group)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='系统配置表';

-- 初始化系统配置
INSERT INTO system_configs (config_key, config_value, description, config_group, sort_order, is_visible) VALUES
('site_name', '校园内容安全审核系统', '网站名称', 'general', 1, 1),
('publish_limit_per_hour', '10', '每小时发布内容限制次数', 'limit', 1, 1),
('publish_limit_per_day', '50', '每天发布内容限制次数', 'limit', 2, 1),
('violation_limit_warning', '3', '违规警告次数阈值', 'violation', 1, 1),
('violation_limit_block', '5', '违规封禁次数阈值', 'violation', 2, 1),
('auto_audit_enabled', '1', '是否启用自动审核：1-启用，0-禁用', 'audit', 1, 1),
('high_risk_auto_block', '1', '高风险内容自动拦截：1-是，0-否', 'audit', 2, 1),
('medium_risk_need_review', '1', '中风险内容需要复审：1-是，0-否', 'audit', 3, 1),
('log_retention_days', '90', '日志保留天数', 'log', 1, 1);

-- ============================================
-- 创建视图：内容审核统计视图
-- ============================================
CREATE VIEW v_audit_statistics AS
SELECT 
    DATE(created_at) AS audit_date,
    COUNT(*) AS total_count,
    SUM(CASE WHEN audit_status = 0 THEN 1 ELSE 0 END) AS pending_count,
    SUM(CASE WHEN audit_status = 1 THEN 1 ELSE 0 END) AS passed_count,
    SUM(CASE WHEN audit_status = 2 THEN 1 ELSE 0 END) AS rejected_count,
    SUM(CASE WHEN audit_status = 3 THEN 1 ELSE 0 END) AS review_count,
    SUM(CASE WHEN risk_level = 3 THEN 1 ELSE 0 END) AS high_risk_count,
    SUM(CASE WHEN risk_level = 2 THEN 1 ELSE 0 END) AS medium_risk_count,
    SUM(CASE WHEN risk_level = 1 THEN 1 ELSE 0 END) AS low_risk_count
FROM contents
WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
GROUP BY DATE(created_at)
ORDER BY audit_date DESC;

-- ============================================
-- 数据库创建完成
-- ============================================
