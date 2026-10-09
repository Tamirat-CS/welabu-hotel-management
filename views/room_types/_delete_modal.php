<?php

declare(strict_types=1);

/**
 * views/room_types/_delete_modal.php
 *
 * Deactivate confirmation modal. Target: #deleteRoomTypeModal
 */
?>

<div class="modal fade" id="deleteRoomTypeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" id="deleteRoomTypeForm" action="">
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
                    <p class="mb-2">
                        <?= e(t('room_types.delete_confirm')) ?>
                    </p>
                    <p class="fw-semibold mb-2" id="deleteRoomTypeName"></p>
                    <p class="text-muted small mb-0" id="deleteRoomTypeExtra"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <?= e(t('common.cancel')) ?>
                    </button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-slash-circle me-1"></i><?= e(t('common.delete')) ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('deleteRoomTypeModal');
    if (!modal) return;

    modal.addEventListener('show.bs.modal', function (event) {
        var trigger = event.relatedTarget;
        if (!trigger) return;

        var action = trigger.getAttribute('data-delete-action') || '';
        var name   = trigger.getAttribute('data-delete-name')   || '';
        var extra  = trigger.getAttribute('data-delete-extra')  || '';

        document.getElementById('deleteRoomTypeForm').setAttribute('action', action);
        document.getElementById('deleteRoomTypeName').textContent = name;
        var extraEl = document.getElementById('deleteRoomTypeExtra');
        extraEl.textContent = extra;
        extraEl.style.display = extra ? '' : 'none';
    });
})();
</script>
