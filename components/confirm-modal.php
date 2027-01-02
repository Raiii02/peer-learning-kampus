<?php

/**
 * Reusable PEERS Action Confirmation Modal Component
 */
?>
<div id="studyConfirmModal" class="study-confirm-overlay" role="dialog" aria-modal="true" aria-labelledby="studyConfirmTitle">
    <div class="study-confirm-card">
        <div class="study-confirm-header">
            <h2 id="studyConfirmTitle" class="study-confirm-title">Konfirmasi Aksi</h2>
            <p id="studyConfirmSubtitle" class="study-confirm-subtitle">Apakah kamu yakin ingin melanjutkan?</p>
        </div>

        <div id="studyConfirmBox" class="study-confirm-box" hidden>
            <div id="studyConfirmHeading" class="study-confirm-heading">Ringkasan:</div>
            <ul id="studyConfirmList" class="study-confirm-list"></ul>
        </div>

        <div id="studyConfirmAlertBox" class="study-confirm-alert is-info" hidden>
            <span id="studyConfirmAlertText"></span>
        </div>

        <div class="study-confirm-actions">
            <button type="button" id="studyConfirmBtnCancel" class="study-btn-cancel" onclick="closeStudyConfirmModal()">Batal</button>
            <button type="button" id="studyConfirmBtnSubmit" class="study-btn-submit">Lanjutkan</button>
        </div>
    </div>
</div>

<script src="<?= peers_base_url(); ?>/assets/js/confirm-modal.js?v=<?= function_exists('peers_asset_ver') ? peers_asset_ver('assets/js/confirm-modal.js') : 1; ?>"></script>