<?php

declare(strict_types=1);

/**
 * views/maintenance/_resolve_modal.php
 * Target modal: #resolveModal
 */
?>

<div class="modal fade" id="resolveModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" id="resolveForm" action="">
            <?= csrf_field() ?>
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-check2-circle text-success me-1"></i>
                        <?= e(t('maintenance.status.resolved')) ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">
                        <?= e(t('rooms.room_number')) ?>
                        <span class="fw-semibold" id="resolveRoomNumber">—</span>
                    </p>
                    <p class="text-muted small">
                        <?= e(t('maintenance.resolved_ok')) ?>
                    </p>
                    <label for="resolveNote" class="form-label small">
                        <?= e(t('common.notes')) ?>
                        <span class="text-muted">(<?= e(t('common.optional')) ?>)</span>
                    </label>
                    <textarea name="note" id="resolveNote" class="form-control" rows="2" maxlength="500"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <?= e(t('common.cancel')) ?>
                    </button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check2 me-1"></i><?= e(t('common.confirm')) ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('resolveModal');
    if (!modal) return;
    modal.addEventListener('show.bs.modal', function (event) {
        var t = event.relatedTarget;
        if (!t) return;
        var id = t.getAttribute('data-report-id') || '';
        var rn = t.getAttribute('data-room-number') || '';
        document.getElementById('resolveForm').setAttribute('action', '<?= e(url('/maintenance')) ?>/' + id + '/resolve');
        document.getElementById('resolveRoomNumber').textContent = rn;
    });
})();
</script>
