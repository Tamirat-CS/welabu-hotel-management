<?php

declare(strict_types=1);

/**
 * views/rooms/_delete_modal.php
 * Target modal: #deleteRoomModal
 */
?>

<div class="modal fade" id="deleteRoomModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" id="deleteRoomForm" action="">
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
                    <p class="mb-2"><?= e(t('rooms.delete_confirm')) ?></p>
                    <p class="fw-semibold mb-2" id="deleteRoomName"></p>
                    <p class="text-muted small mb-0">
                        <i class="bi bi-info-circle me-1"></i>
                        Rooms with active reservations are deactivated instead of deleted.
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
    var modal = document.getElementById('deleteRoomModal');
    if (!modal) return;
    modal.addEventListener('show.bs.modal', function (event) {
        var t = event.relatedTarget;
        if (!t) return;
        document.getElementById('deleteRoomForm').setAttribute('action', t.getAttribute('data-delete-action') || '');
        document.getElementById('deleteRoomName').textContent = t.getAttribute('data-delete-name') || '';
    });
})();
</script>
