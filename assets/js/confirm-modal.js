window.pendingConfirmForm = null;
window.pendingConfirmCallback = null;

function confirmAction(options) {
    options = options || {};
    if (options.form && options.form.dataset.confirmApproved === '1') {
        delete options.form.dataset.confirmApproved;
        return true;
    }
    const modal = document.getElementById('studyConfirmModal');
    if (!modal) return true;

    const titleEl = document.getElementById('studyConfirmTitle');
    const subtitleEl = document.getElementById('studyConfirmSubtitle');
    const boxEl = document.getElementById('studyConfirmBox');
    const headingEl = document.getElementById('studyConfirmHeading');
    const listEl = document.getElementById('studyConfirmList');
    const alertBox = document.getElementById('studyConfirmAlertBox');
    const alertEl = document.getElementById('studyConfirmAlertText');
    const cancelBtn = document.getElementById('studyConfirmBtnCancel');
    const submitBtn = document.getElementById('studyConfirmBtnSubmit');

    titleEl.textContent = options.title || 'Konfirmasi Aksi';
    subtitleEl.textContent = options.subtitle || 'Apakah kamu yakin ingin melanjutkan?';
    cancelBtn.textContent = options.cancelText || 'Batal';
    submitBtn.textContent = options.confirmText || 'Lanjutkan';

    if (Array.isArray(options.items) && options.items.length > 0) {
        boxEl.hidden = false;
        headingEl.textContent = options.heading || 'Detail:';
        listEl.innerHTML = '';
        options.items.forEach((item) => {
            const li = document.createElement('li');
            li.textContent = item;
            listEl.appendChild(li);
        });
    } else {
        boxEl.hidden = true;
    }

    if (options.alertText) {
        alertBox.hidden = false;
        alertBox.classList.toggle('is-info', options.buttonStyle !== 'danger');
        alertEl.textContent = options.alertText;
    } else {
        alertBox.hidden = true;
    }

    submitBtn.classList.toggle('is-danger', options.buttonStyle === 'danger');

    window.pendingConfirmForm = options.form || null;
    window.pendingConfirmCallback = options.callback || null;

    modal.classList.add('is-open');
    return false;
}

function closeStudyConfirmModal() {
    const modal = document.getElementById('studyConfirmModal');
    if (modal) modal.classList.remove('is-open');
    window.pendingConfirmForm = null;
    window.pendingConfirmCallback = null;
}

document.addEventListener('DOMContentLoaded', () => {
    const submitBtn = document.getElementById('studyConfirmBtnSubmit');
    const modal = document.getElementById('studyConfirmModal');

    if (submitBtn) {
        submitBtn.addEventListener('click', () => {
            const targetForm = window.pendingConfirmForm;
            const targetCallback = window.pendingConfirmCallback;
            closeStudyConfirmModal();

            if (targetForm) {
                targetForm.dataset.confirmApproved = '1';
                if (typeof targetForm.requestSubmit === 'function') {
                    targetForm.requestSubmit();
                } else {
                    targetForm.submit();
                }
            } else if (typeof targetCallback === 'function') {
                targetCallback();
            }
        });
    }

    if (modal) {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeStudyConfirmModal();
        });
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeStudyConfirmModal();
    });
});
