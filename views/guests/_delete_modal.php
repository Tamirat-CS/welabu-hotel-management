<?php

declare(strict_types=1);

/**
 * views/guests/_delete_modal.php
 * Target: #deleteGuestModal
 */
?>

<div class="modal fade" id="deleteGuestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" id="deleteGuestForm" action="">
            <?= csrf_field() ?>
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-exclamation-triangle text-danger me-1"></i>
                        <?= e(t('common.are_you_sure')) ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2"><?= e(t('guests.delete_confirm')) ?></p>
                    <p class="fw-semibold mb-2" id="deleteGuestName"></p>
                    <p class="text-muted small mb-0">
                        <i class="bi bi-info-circle me-1"></i>
                        <?= e(t('guests.soft_delete_hint')) ?>
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <?= e(t('common.cancel')) ?>
                    </button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-trash me-1"></i><?= e(t('common.delete')) ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('deleteGuestModal');
    if (!modal) return;
    modal.addEventListener('show.bs.modal', function (event) {
        var t = event.relatedTarget;
        if (!t) return;
        document.getElementById('deleteGuestForm').setAttribute('action', t.getAttribute('data-delete-action') || '');
        document.getElementById('deleteGuestName').textContent = t.getAttribute('data-delete-name') || '';
    });
})();
</script>
