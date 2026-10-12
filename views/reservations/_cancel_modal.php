<?php

declare(strict_types=1);

/**
 * views/reservations/_cancel_modal.php
 * Target modal: #cancelReservationModal
 */
?>

<div class="modal fade" id="cancelReservationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" id="cancelReservationForm" action="">
            <?= csrf_field() ?>
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-x-circle text-danger me-1"></i>
                        <?= e(t('reservations.cancel')) ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">
                        <?= e(t('common.are_you_sure')) ?>
                    </p>
                    <p class="fw-semibold mb-2" id="cancelReservationName"></p>
                    <p class="text-muted small mb-0">
                        <i class="bi bi-info-circle me-1"></i>
                        <?= e(t('reservations.cancel_hint')) ?>
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <?= e(t('common.cancel')) ?>
                    </button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-x-circle me-1"></i><?= e(t('reservations.cancel')) ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('cancelReservationModal');
    if (!modal) return;
    modal.addEventListener('show.bs.modal', function (event) {
        var t = event.relatedTarget;
        if (!t) return;
        document.getElementById('cancelReservationForm').setAttribute('action', t.getAttribute('data-cancel-action') || '');
        document.getElementById('cancelReservationName').textContent = t.getAttribute('data-cancel-name') || '';
    });
})();
</script>
