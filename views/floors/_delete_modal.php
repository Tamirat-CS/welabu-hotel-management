<?php

declare(strict_types=1);

/**
 * views/floors/_delete_modal.php
 *
 * Shared delete-confirmation modal. Target: #deleteFloorModal
 *
 * Any button with data-bs-target="#deleteFloorModal" plus:
 *   data-delete-action="URL"
 *   data-delete-name="Display name"
 *   data-delete-extra="(optional warning)"
 * will populate this modal.
 */
?>

<div class="modal fade" id="deleteFloorModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" id="deleteFloorForm" action="">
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
                        <?= e(t('floors.delete_confirm')) ?>
                    </p>
                    <p class="fw-semibold mb-2" id="deleteFloorName"></p>
                    <p class="text-muted small mb-0" id="deleteFloorExtra"></p>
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
    var modal = document.getElementById('deleteFloorModal');
    if (!modal) return;

    modal.addEventListener('show.bs.modal', function (event) {
        var trigger = event.relatedTarget;
        if (!trigger) return;

        var action = trigger.getAttribute('data-delete-action') || '';
        var name   = trigger.getAttribute('data-delete-name')   || '';
        var extra  = trigger.getAttribute('data-delete-extra')  || '';

        document.getElementById('deleteFloorForm').setAttribute('action', action);
        document.getElementById('deleteFloorName').textContent = name;
        var extraEl = document.getElementById('deleteFloorExtra');
        extraEl.textContent = extra;
        extraEl.style.display = extra ? '' : 'none';
    });
})();
</script>
