<?php

/**
 * Reusable StudyMate Action Confirmation Modal Component
 */
?>
<style>
    .study-confirm-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.75);
        z-index: 10000;
        display: flex;
        justify-content: center;
        align-items: center;
        padding: 1.25rem;
        backdrop-filter: blur(6px);
        animation: fadeInStudyModal 0.2s ease-in-out;
    }

    .study-confirm-card {
        background: var(--bg-card, #1e293b);
        border: 1px solid var(--border-color, rgba(139, 92, 246, 0.25));
        box-shadow: 0 20px 40px -5px rgba(0, 0, 0, 0.4), 0 0 20px rgba(139, 92, 246, 0.15);
        border-radius: 20px;
        max-width: 520px;
        width: 100%;
        padding: 2rem;
        color: var(--text-main, #f8fafc);
        font-family: var(--font-body);
    }

    .study-confirm-badge {
        display: none;
    }

    .study-confirm-title {
        font-family: var(--font-heading);
        font-size: 1.5rem;
        font-weight: 800;
        color: var(--text-main, #f8fafc);
        margin: 0 0 0.5rem 0;
        letter-spacing: -0.02em;
    }

    .study-confirm-subtitle {
        font-size: 0.95rem;
        color: var(--text-muted, #94a3b8);
        margin: 0 0 1.5rem 0;
        line-height: 1.55;
    }

    .study-confirm-box {
        background: var(--bg-main, rgba(99, 102, 241, 0.06));
        border: 1px solid var(--border-color, rgba(139, 92, 246, 0.2));
        border-radius: 14px;
        padding: 1.25rem 1.5rem;
        margin-bottom: 1.25rem;
    }

    .study-confirm-heading {
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--text-main, #f8fafc);
        margin: 0 0 0.75rem 0;
    }

    .study-confirm-list {
        margin: 0;
        padding-left: 1.25rem;
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 0.4rem 1rem;
        font-size: 0.875rem;
        color: var(--text-muted, #cbd5e1);
    }

    .study-confirm-list li {
        font-weight: 500;
    }

    .study-confirm-alert {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        background: rgba(99, 102, 241, 0.08);
        border: 1px solid rgba(99, 102, 241, 0.2);
        border-radius: 12px;
        padding: 0.85rem 1.25rem;
        margin-bottom: 1.5rem;
        color: var(--text-main, #f8fafc);
        font-weight: 500;
        font-size: 0.9rem;
    }

    .study-confirm-actions {
        display: flex;
        gap: 0.875rem;
        justify-content: flex-end;
        align-items: center;
    }

    .study-btn-cancel {
        height: 42px;
        min-width: 110px;
        padding: 0 1.5rem;
        border-radius: 10px;
        font-weight: 600;
        font-size: 0.9rem;
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid var(--border-color, rgba(255, 255, 255, 0.15));
        color: var(--text-main, #ffffff);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s ease;
        cursor: pointer;
    }

    .study-btn-cancel:hover {
        background: rgba(255, 255, 255, 0.15);
    }

    .study-btn-submit {
        height: 42px;
        min-width: 130px;
        padding: 0 1.75rem;
        border-radius: 10px;
        font-weight: 700;
        font-size: 0.9rem;
        background: var(--primary-color, #6366f1);
        color: #ffffff !important;
        border: 1px solid var(--primary-color, #6366f1);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 12px rgba(99, 102, 241, 0.35);
        transition: transform 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
        cursor: pointer;
    }

    .study-btn-submit:hover {
        background: #4f46e5 !important;
        transform: translateY(-1px);
        box-shadow: 0 6px 16px rgba(99, 102, 241, 0.45);
    }

    @keyframes fadeInStudyModal {
        from {
            opacity: 0;
            transform: scale(0.96);
        }

        to {
            opacity: 1;
            transform: scale(1);
        }
    }

    @media (max-width: 640px) {
        .study-confirm-card {
            padding: 1.5rem;
            border-radius: 16px;
        }

        .study-confirm-actions {
            flex-direction: column-reverse;
            gap: 0.75rem;
        }

        .study-btn-cancel,
        .study-btn-submit {
            width: 100%;
        }
    }
</style>

<div id="studyConfirmModal" class="study-confirm-overlay" style="display: none;">
    <div class="study-confirm-card">
        <div class="study-confirm-header">
            <h2 id="studyConfirmTitle" class="study-confirm-title">Confirm Action</h2>
            <p id="studyConfirmSubtitle" class="study-confirm-subtitle">
                Are you sure you want to proceed?
            </p>
        </div>

        <div id="studyConfirmBox" class="study-confirm-box">
            <div id="studyConfirmHeading" class="study-confirm-heading">Summary of updates:</div>
            <ul id="studyConfirmList" class="study-confirm-list">
                <!-- Dynamic Bullet Items -->
            </ul>
        </div>

        <div id="studyConfirmAlertBox" class="study-confirm-alert">
            <span style="font-size: 1.1rem;">ℹ️</span>
            <span id="studyConfirmAlertText">Your action will be processed.</span>
        </div>

        <div class="study-confirm-actions">
            <button type="button" id="studyConfirmBtnCancel" class="btn btn-outline study-btn-cancel" onclick="closeStudyConfirmModal()">Cancel</button>
            <button type="button" id="studyConfirmBtnSubmit" class="btn btn-primary study-btn-submit">Confirm</button>
        </div>
    </div>
</div>

<script>
    window.pendingConfirmForm = null;
    window.pendingConfirmCallback = null;

    function confirmAction(options) {
        var titleEl = document.getElementById('studyConfirmTitle');
        var subtitleEl = document.getElementById('studyConfirmSubtitle');
        var headingEl = document.getElementById('studyConfirmHeading');
        var listEl = document.getElementById('studyConfirmList');
        var alertEl = document.getElementById('studyConfirmAlertText');
        var alertBox = document.getElementById('studyConfirmAlertBox');
        var badgeEl = document.getElementById('studyConfirmBadge');
        var submitBtn = document.getElementById('studyConfirmBtnSubmit');
        var modal = document.getElementById('studyConfirmModal');

        if (!modal) return true;

        // Badge visibility
        if (options.hideBadge === true || options.showBadge === false) {
            if (badgeEl) badgeEl.style.display = 'none';
        } else {
            if (badgeEl) badgeEl.style.display = 'inline-flex';
        }

        titleEl.textContent = options.title || 'Confirm Action';
        subtitleEl.textContent = options.subtitle || 'Are you sure you want to proceed?';

        // Bullet items list box visibility
        var boxEl = document.getElementById('studyConfirmBox');
        if (options.items && Array.isArray(options.items) && options.items.length > 0) {
            boxEl.style.display = 'block';
            headingEl.textContent = options.heading || 'This action will remove:';
            listEl.innerHTML = '';
            options.items.forEach(function(item) {
                var li = document.createElement('li');
                li.textContent = item;
                listEl.appendChild(li);
            });
        } else {
            boxEl.style.display = 'none';
        }

        // Alert banner box visibility
        if (options.alertText === null || options.alertText === '' || options.showAlert === false) {
            if (alertBox) alertBox.style.display = 'none';
        } else {
            if (alertBox) alertBox.style.display = 'flex';
            if (alertEl) alertEl.textContent = options.alertText;
        }

        submitBtn.textContent = options.confirmText || 'Confirm';

        // Button style
        if (options.buttonStyle === 'danger') {
            submitBtn.style.background = 'var(--danger-color, #ef4444)';
            submitBtn.style.borderColor = 'var(--danger-color, #ef4444)';
            submitBtn.style.boxShadow = '0 4px 12px rgba(239, 68, 68, 0.35)';
        } else {
            submitBtn.style.background = 'var(--primary-color, #6366f1)';
            submitBtn.style.borderColor = 'var(--primary-color, #6366f1)';
            submitBtn.style.boxShadow = '0 4px 12px rgba(99, 102, 241, 0.35)';
        }

        window.pendingConfirmForm = options.form || null;
        window.pendingConfirmCallback = options.callback || null;

        modal.style.display = 'flex';
        return false;
    }

    function closeStudyConfirmModal() {
        var modal = document.getElementById('studyConfirmModal');
        if (modal) modal.style.display = 'none';
        window.pendingConfirmForm = null;
        window.pendingConfirmCallback = null;
    }

    document.addEventListener('DOMContentLoaded', function() {
        var submitBtn = document.getElementById('studyConfirmBtnSubmit');
        if (submitBtn) {
            submitBtn.addEventListener('click', function() {
                var targetForm = window.pendingConfirmForm;
                var targetCallback = window.pendingConfirmCallback;
                closeStudyConfirmModal();

                if (targetForm && typeof targetForm.submit === 'function') {
                    targetForm.submit();
                } else if (typeof targetCallback === 'function') {
                    targetCallback();
                }
            });
        }

        window.addEventListener('click', function(e) {
            var modal = document.getElementById('studyConfirmModal');
            if (e.target === modal) {
                closeStudyConfirmModal();
            }
        });
    });
</script>