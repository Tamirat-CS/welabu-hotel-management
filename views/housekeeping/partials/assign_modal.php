<?php

declare(strict_types=1);

/**
 * views/housekeeping/partials/assign_modal.php
 * Target: #assignModal
 *
 * Expected variables:
 *   $staff  (array<int,array<string,mixed>>)
 */
?>

<div class="modal fade" id="assignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" id="assignForm" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="room_id" id="assignRoomId" value="">

            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-person-check me-1 text-success"></i>
                        <?= e(t('housekeeping.assigned')) ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">
                        <?= e(t('rooms.room_number')) ?>
                        <span class="fw-semibold" id="assignRoomNumber">—</span>
                    </p>

                    <label for="assignStaff" class="form-label">
                        <?= e(t('housekeeping.assigned')) ?>
                    </label>
                    <select name="assigned_to" id="assignStaff" class="form-select">
                        <option value="0"><?= e(t('common.none')) ?></option>
                        <?php foreach ($staff as $s): ?>
                            <option value="<?= (int) $s['id'] ?>">
                                <?= e((string) $s['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <?= e(t('common.cancel')) ?>
                    </button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check2 me-1"></i><?= e(t('common.save')) ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('assignModal');
    if (!modal) return;

    modal.addEventListener('show.bs.modal', function (event) {
        var t = event.relatedTarget;
        if (!t) return;

        var roomId     = t.getAttribute('data-room-id')       || '';
        var roomNumber = t.getAttribute('data-room-number')   || '';
        var assignedId = t.getAttribute('data-assigned-to-id')|| '0';

        document.getElementById('assignForm').setAttribute('action', '<?= e(url('/housekeeping')) ?>/' + roomId + '/assign');
        document.getElementById('assignRoomId').value = roomId;
        document.getElementById('assignRoomNumber').textContent = roomNumber;

        // Pre-select current assignee
        var sel = document.getElementById('assignStaff');
        if (sel) {
            for (var i = 0; i < sel.options.length; i++) {
                sel.options[i].selected = (sel.options[i].value === assignedId);
            }
        }
    });
})();
</script>
