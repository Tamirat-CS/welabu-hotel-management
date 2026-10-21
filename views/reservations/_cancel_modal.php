<?php

declare(strict_types=1);

/**
 * views/reservations/_cancel_modal.php
 * Target modal: #cancelReservationModal
 *
 * Phase 27: added the "refund_payments" checkbox. When checked,
 * POST /reservations/{id}/cancel will cancel the reservation AND
 * refund any paid/partially_paid payments on it, all in one
 * transaction. Leave unchecked for a plain cancel (no refunds).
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
                    <p class="text-muted small mb-3">
                        <i class="bi bi-info-circle me-1"></i>
                        <?= e(t('reservations.cancel_hint')) ?>
                    </p>

                    <hr>

                    <div class="form-check">
                        <input class="form-check-input"
                               type="checkbox"
                               name="refund_payments"
                               value="1"
                               id="refundPaymentsCheck">
                        <label class="form-check-label fw-semibold" for="refundPaymentsCheck">
                            <?= e(t('reservations.cancel.refund_checkbox')) ?>
                        </label>
                        <div class="form-text">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            <?= e(t('reservations.cancel.refund_help')) ?>
                        </div>
                    </div>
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
        // Reset the checkbox every time the modal opens
        var cb = document.getElementById('refundPaymentsCheck');
        if (cb) cb.checked = false;
    });
})();
</script>
