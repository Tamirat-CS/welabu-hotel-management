<?php

declare(strict_types=1);

/**
 * views/customer/profile.php
 * =========================================================
 * Customer Profile Page: Edit Full Name, Email (OTP/Receipts),
 * Phone Number, Language, and Change Password.
 * =========================================================
 */

use App\Core\Translator;

/** @var array<string,mixed> $customer */
$pageTitle = t('nav.profile');
$activeTab = 'profile';

ob_start();
?>

<div class="card border-0 shadow-sm dashboard-hero mb-4">
    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <div class="hero-hotel-tag"><i class="bi bi-person-circle"></i> Customer Account Profile</div>
            <h1 class="h4 mb-1"><?= e((string) ($customer['full_name'] ?? '')) ?></h1>
            <p class="text-muted mb-0 small">@<?= e((string) ($customer['username'] ?? '')) ?> &middot; <?= e((string) ($customer['email'] ?? '')) ?></p>
        </div>
        <a href="<?= e(url('/customer/dashboard')) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
        </a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-dark text-white py-2 px-3">
                <h2 class="h6 text-white fw-bold mb-0"><i class="bi bi-envelope-at text-warning me-2"></i><?= e(t('customer.edit_profile')) ?></h2>
            </div>
            <div class="card-body">
                <form method="post" action="<?= e(url('/customer/profile')) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="cp_name" class="form-label fw-semibold"><?= e(t('orders.customer_name')) ?></label>
                        <input type="text" name="full_name" id="cp_name" class="form-control"
                               value="<?= e((string) ($customer['full_name'] ?? '')) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="cp_username" class="form-label fw-semibold"><?= e(t('auth.username')) ?></label>
                        <input type="text" name="username" id="cp_username" class="form-control font-monospace fw-semibold"
                               value="<?= e((string) ($customer['username'] ?? '')) ?>" minlength="3" maxlength="50" pattern="[A-Za-z0-9_.-]+" required>
                    </div>

                    <div class="mb-3">
                        <label for="cp_email" class="form-label fw-semibold">
                            <?= e(t('users.email')) ?>
                            <span class="badge text-bg-warning ms-1" style="font-size:.7rem;">OTP Recovery</span>
                        </label>
                        <input type="email" name="email" id="cp_email" class="form-control"
                               value="<?= e((string) ($customer['email'] ?? '')) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="cp_phone" class="form-label fw-semibold"><?= e(t('users.phone')) ?></label>
                        <input type="tel" name="phone" id="cp_phone" class="form-control"
                               value="<?= e((string) ($customer['phone'] ?? '')) ?>" required>
                    </div>

                    <div class="mb-4">
                        <label for="cp_lang" class="form-label fw-semibold"><?= e(t('users.preferred_lang')) ?></label>
                        <select name="preferred_lang" id="cp_lang" class="form-select">
                            <?php foreach (Translator::languages() as $code => $meta): ?>
                                <option value="<?= e($code) ?>" <?= ($customer['preferred_lang'] ?? 'en') === $code ? 'selected' : '' ?>>
                                    <?= e((string) $meta['flag']) ?> <?= e((string) $meta['native_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check2-circle me-1"></i><?= e(t('common.save_changes')) ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-dark text-white py-2 px-3">
                <h2 class="h6 text-white fw-bold mb-0"><i class="bi bi-shield-lock text-warning me-2"></i><?= e(t('profile.password.title')) ?></h2>
            </div>
            <div class="card-body">
                <form method="post" action="<?= e(url('/customer/profile/password')) ?>" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="cp_curr" class="form-label"><?= e(t('profile.password.current')) ?></label>
                        <input type="password" name="current_password" id="cp_curr" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label for="cp_new" class="form-label"><?= e(t('profile.password.new')) ?></label>
                        <input type="password" name="new_password" id="cp_new" class="form-control" minlength="8" required>
                    </div>
                    <div class="mb-4">
                        <label for="cp_conf" class="form-label"><?= e(t('profile.password.confirm')) ?></label>
                        <input type="password" name="confirm_password" id="cp_conf" class="form-control" minlength="8" required>
                    </div>

                    <button type="submit" class="btn btn-warning">
                        <i class="bi bi-key me-1"></i><?= e(t('profile.password.submit')) ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/customer.php';
