/**
 * 校园内容安全审核过滤系统 - 主要JavaScript脚本
 * @version 1.0.0
 */

// 全局配置
const CONFIG = {
    baseUrl: window.location.origin,
    csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || ''
};

// 工具函数
const Utils = {
    /**
     * 显示消息提示
     * @param {string} message - 消息内容
     * @param {string} type - 消息类型: success, error, warning, info
     * @param {number} duration - 显示时长（毫秒）
     */
    showMessage(message, type = 'info', duration = 3000) {
        const toast = document.createElement('div');
        const icons = {
            success: '✓',
            error: '✕',
            warning: '⚠',
            info: 'ℹ'
        };
        const colors = {
            success: '#67c23a',
            error: '#f56c6c',
            warning: '#e6a23c',
            info: '#409eff'
        };
        
        toast.className = 'toast-message';
        toast.innerHTML = `
            <span style="margin-right: 8px;">${icons[type]}</span>
            <span>${message}</span>
        `;
        toast.style.cssText = `
            position: fixed;
            top: 80px;
            left: 50%;
            transform: translateX(-50%);
            padding: 12px 20px;
            background-color: ${colors[type]};
            color: #fff;
            border-radius: 4px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            z-index: 9999;
            font-size: 14px;
            display: flex;
            align-items: center;
            animation: toastIn 0.3s ease;
        `;
        
        document.body.appendChild(toast);
        
        setTimeout(() => {
            toast.style.animation = 'toastOut 0.3s ease';
            setTimeout(() => toast.remove(), 300);
        }, duration);
    },
    
    /**
     * 确认对话框
     * @param {string} message - 确认消息
     * @returns {Promise<boolean>}
     */
    confirm(message) {
        return new Promise((resolve) => {
            const overlay = document.createElement('div');
            overlay.className = 'modal-overlay show';
            overlay.innerHTML = `
                <div class="modal" style="max-width: 400px;">
                    <div class="modal-header">
                        <h3 class="modal-title">确认操作</h3>
                        <button class="modal-close" type="button">&times;</button>
                    </div>
                    <div class="modal-body">
                        <p style="margin: 0; color: #606266;">${message}</p>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-default btn-cancel" type="button">取消</button>
                        <button class="btn btn-danger btn-confirm" type="button">确认</button>
                    </div>
                </div>
            `;
            
            document.body.appendChild(overlay);
            
            const close = (result) => {
                overlay.remove();
                resolve(result);
            };
            
            overlay.querySelector('.modal-close').onclick = () => close(false);
            overlay.querySelector('.btn-cancel').onclick = () => close(false);
            overlay.querySelector('.btn-confirm').onclick = () => close(true);
            
            overlay.onclick = (e) => {
                if (e.target === overlay) close(false);
            };
        });
    },
    
    /**
     * AJAX请求封装
     * @param {string} url - 请求URL
     * @param {object} options - 请求选项
     * @returns {Promise<object>}
     */
    async ajax(url, options = {}) {
        const defaultOptions = {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin'
        };
        
        if (CONFIG.csrfToken) {
            defaultOptions.headers['X-CSRF-Token'] = CONFIG.csrfToken;
        }
        
        const finalOptions = { ...defaultOptions, ...options };
        
        if (finalOptions.method === 'POST' && finalOptions.body) {
            if (typeof finalOptions.body === 'object') {
                finalOptions.body = JSON.stringify(finalOptions.body);
            }
        }
        
        try {
            const response = await fetch(url, finalOptions);
            const data = await response.json();
            return data;
        } catch (error) {
            console.error('AJAX请求失败:', error);
            return { success: false, message: '网络请求失败' };
        }
    },
    
    /**
     * 获取表单数据
     * @param {HTMLFormElement} form - 表单元素
     * @returns {object}
     */
    getFormData(form) {
        const formData = new FormData(form);
        const data = {};
        for (const [key, value] of formData.entries()) {
            data[key] = value;
        }
        return data;
    },
    
    /**
     * 格式化日期
     * @param {string|Date} date - 日期
     * @param {string} format - 格式
     * @returns {string}
     */
    formatDate(date, format = 'YYYY-MM-DD HH:mm:ss') {
        const d = new Date(date);
        const year = d.getFullYear();
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        const hours = String(d.getHours()).padStart(2, '0');
        const minutes = String(d.getMinutes()).padStart(2, '0');
        const seconds = String(d.getSeconds()).padStart(2, '0');
        
        return format
            .replace('YYYY', year)
            .replace('MM', month)
            .replace('DD', day)
            .replace('HH', hours)
            .replace('mm', minutes)
            .replace('ss', seconds);
    },
    
    /**
     * 防抖函数
     * @param {Function} fn - 函数
     * @param {number} delay - 延迟时间
     * @returns {Function}
     */
    debounce(fn, delay = 300) {
        let timer = null;
        return function(...args) {
            if (timer) clearTimeout(timer);
            timer = setTimeout(() => fn.apply(this, args), delay);
        };
    },
    
    /**
     * 节流函数
     * @param {Function} fn - 函数
     * @param {number} delay - 间隔时间
     * @returns {Function}
     */
    throttle(fn, delay = 300) {
        let lastTime = 0;
        return function(...args) {
            const now = Date.now();
            if (now - lastTime >= delay) {
                lastTime = now;
                fn.apply(this, args);
            }
        };
    }
};

// 添加CSS动画
const style = document.createElement('style');
style.textContent = `
    @keyframes toastIn {
        from { opacity: 0; transform: translate(-50%, -20px); }
        to { opacity: 1; transform: translate(-50%, 0); }
    }
    @keyframes toastOut {
        from { opacity: 1; transform: translate(-50%, 0); }
        to { opacity: 0; transform: translate(-50%, -20px); }
    }
`;
document.head.appendChild(style);

// 页面加载完成后执行
document.addEventListener('DOMContentLoaded', function() {
    // 初始化CSRF token
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    if (csrfMeta) {
        CONFIG.csrfToken = csrfMeta.content;
    }
    
    // 自动隐藏警告消息
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        const closeBtn = alert.querySelector('.alert-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', () => {
                alert.style.animation = 'fadeOut 0.3s ease';
                setTimeout(() => alert.remove(), 300);
            });
        }
    });
    
    // 表单验证
    const forms = document.querySelectorAll('form[data-validate]');
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            const requiredFields = form.querySelectorAll('[required]');
            let valid = true;
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    field.classList.add('form-error');
                    valid = false;
                    
                    // 显示错误提示
                    field.focus();
                    Utils.showMessage('请填写必填项', 'warning');
                }
            });
            
            if (!valid) {
                e.preventDefault();
            }
        });
    });
    
    // 删除确认
    const deleteButtons = document.querySelectorAll('[data-delete]');
    deleteButtons.forEach(btn => {
        btn.addEventListener('click', async function(e) {
            e.preventDefault();
            
            const message = this.dataset.delete || '确定要删除此项吗？';
            const confirmed = await Utils.confirm(message);
            
            if (confirmed) {
                const url = this.href || this.dataset.url;
                const form = this.closest('form');
                
                if (form) {
                    form.submit();
                } else if (url) {
                    window.location.href = url;
                }
            }
        });
    });
    
    // 批量操作
    const batchSelectAll = document.getElementById('batch-select-all');
    if (batchSelectAll) {
        batchSelectAll.addEventListener('change', function() {
            const checkboxes = document.querySelectorAll('input[name="ids[]"]');
            checkboxes.forEach(cb => cb.checked = this.checked);
        });
    }
    
    // 文件上传预览
    const fileInputs = document.querySelectorAll('input[type="file"][data-preview]');
    fileInputs.forEach(input => {
        input.addEventListener('change', function(e) {
            const previewId = this.dataset.preview;
            const preview = document.getElementById(previewId);
            
            if (preview && this.files.length > 0) {
                const file = this.files[0];
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    if (preview.tagName === 'IMG') {
                        preview.src = e.target.result;
                        preview.style.display = 'block';
                    } else {
                        preview.textContent = file.name;
                    }
                };
                
                reader.readAsDataURL(file);
            }
        });
    });
    
    // 模态框
    const modalTriggers = document.querySelectorAll('[data-toggle="modal"]');
    modalTriggers.forEach(trigger => {
        trigger.addEventListener('click', function(e) {
            e.preventDefault();
            const target = this.dataset.target;
            const modal = document.querySelector(target);
            
            if (modal) {
                modal.classList.add('show');
            }
        });
    });
    
    // 关闭模态框
    const modalCloseButtons = document.querySelectorAll('.modal-close, [data-dismiss="modal"]');
    modalCloseButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            const modal = this.closest('.modal-overlay');
            if (modal) {
                modal.classList.remove('show');
            }
        });
    });
    
    // 点击遮罩层关闭模态框
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('modal-overlay')) {
            e.target.classList.remove('show');
        }
    });
    
    // 内容预览
    const previewButtons = document.querySelectorAll('[data-preview-content]');
    previewButtons.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            
            const title = this.dataset.title || '内容预览';
            const content = this.dataset.content || '';
            const matchedWords = this.dataset.matchedWords ? JSON.parse(this.dataset.matchedWords) : [];
            
            // 高亮匹配的敏感词
            let highlightedContent = content;
            matchedWords.forEach(word => {
                const regex = new RegExp(Utils.escapeRegExp(word.word || word), 'gi');
                highlightedContent = highlightedContent.replace(regex, 
                    '<span style="background-color: #fef0f0; color: #f56c6c; padding: 2px 4px; border-radius: 2px;">$&</span>');
            });
            
            const overlay = document.createElement('div');
            overlay.className = 'modal-overlay show';
            overlay.innerHTML = `
                <div class="modal" style="max-width: 800px;">
                    <div class="modal-header">
                        <h3 class="modal-title">${title}</h3>
                        <button class="modal-close" type="button">&times;</button>
                    </div>
                    <div class="modal-body" style="max-height: 500px; overflow-y: auto;">
                        <div style="white-space: pre-wrap; line-height: 1.8; color: #333;">${highlightedContent}</div>
                        ${matchedWords.length > 0 ? `
                            <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #ebeef5;">
                                <h4 style="margin-bottom: 10px; color: #606266;">匹配到的敏感词：</h4>
                                <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                    ${matchedWords.map(word => `
                                        <span class="badge badge-danger">
                                            ${word.word || word}
                                            ${word.info?.risk_level ? `(风险等级: ${word.info.risk_level})` : ''}
                                        </span>
                                    `).join('')}
                                </div>
                            </div>
                        ` : ''}
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-default" type="button" onclick="this.closest('.modal-overlay').classList.remove('show')">关闭</button>
                    </div>
                </div>
            `;
            
            document.body.appendChild(overlay);
            
            overlay.querySelector('.modal-close').onclick = () => overlay.remove();
            overlay.onclick = (e) => {
                if (e.target === overlay) overlay.remove();
            };
        });
    });
    
    // 搜索表单自动提交
    const searchForms = document.querySelectorAll('.search-form');
    searchForms.forEach(form => {
        const inputs = form.querySelectorAll('input[type="text"], select');
        inputs.forEach(input => {
            input.addEventListener('change', Utils.debounce(function() {
                form.submit();
            }, 500));
        });
    });
    
    console.log('校园内容安全审核过滤系统 - JavaScript已加载');
});

// 导出到全局
window.Utils = Utils;
window.CONFIG = CONFIG;
