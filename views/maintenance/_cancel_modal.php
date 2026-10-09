<?php

declare(strict_types=1);

/**
 * views/maintenance/_cancel_modal.php
 * Target modal: #cancelModal
 */
?>

<div class="modal fade" id="cancelModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" id="cancelForm" action="">
            <?= csrf_field() ?>
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-x-circle text-danger me-1"></i>
                        <?= e(t('maintenance.status.cancelled')) ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">
                        <?= e(t('rooms.room_number')) ?>
                        <span class="fw-semibold" id="cancelRoomNumber">—</span>
                    </p>
                    <p class="text-muted small"><?= e(t('maintenance.cancel_confirm')) ?></p>
                    <label for="cancelReason" class="form-label small">
                        <?= e(t('maintenance.reason')) ?>
                        <span class="text-danger">*</span>
                    </label>
                    <textarea name="reason" id="cancelReason" class="form-control" rows="2" maxlength="300" required></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <?= e(t('common.cancel')) ?>
                    </button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-x-circle me-1"></i><?= e(t('common.confirm')) ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('cancelModal');
    if (!modal) return;
    modal.addEventListener('show.bs.modal', function (event) {
        var t = event.relatedTarget;
        if (!t) return;
        var id = t.getAttribute('data-report-id') || '';
        var rn = t.getAttribute('data-room-number') || '';
        document.getElementById('cancelForm').setAttribute('action', '<?= e(url('/maintenance')) ?>/' + id + '/cancel');
        document.getElementById('cancelRoomNumber').textContent = rn;
        document.getElementById('cancelReason').value = '';
    });
})();
</script>
