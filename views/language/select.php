<?php

declare(strict_types=1);

/**
 * views/language/select.php
 * =========================================================
 * First screen every new visitor sees.
 * Renders a set of tiles — one per supported language.
 *
 * Contract:
 *   - Uses the minimal layout
 *   - POSTs to url('/language/set') with a CSRF token
 *   - The POST body is read by the router in index.php
 * =========================================================
 */

$languages = \App\Core\Translator::languages();
$current   = \App\Core\Translator::current();

$pageTitle = t('language.select_title');
$bodyClass = 'page-language-select';

ob_start();
?>

<div class="card-elevated">

    <div class="brand-mark" aria-label="Welabu Motel Logo WM">
        <?php $wmSize = 36; require BASE_PATH . '/views/partials/wm_logo.php'; ?>
    </div>
    <div class="text-center small fw-semibold text-muted mb-2">
        <?= e((string) setting('hotel.name', config('app.name', 'Welabu Motel'))) ?>
    </div>

    <h1 class="text-center"><?= e(t('language.select_title')) ?></h1>
    <p class="lead text-center"><?= e(t('language.select_hint')) ?></p>

    <form method="post" action="<?= e(url('/language/set')) ?>" id="lang-form" novalidate>

        <?= csrf_field() ?>

        <!-- Hidden input is populated by JS when a tile is clicked,
             or by a fallback radio button if JS is disabled. -->
        <input type="hidden" name="lang" id="lang-input" value="">

        <div class="lang-grid" role="radiogroup" aria-label="<?= e(t('language.select_title')) ?>">

            <?php foreach ($languages as $code => $meta): ?>
                <?php $isCurrent = ($code === $current); ?>
                <label
                    class="lang-option <?= $isCurrent ? 'is-current' : '' ?>"
                    data-code="<?= e($code) ?>"
                    tabindex="0">

                    <input
                        type="radio"
                        name="lang_radio"
                        value="<?= e($code) ?>"
                        class="visually-hidden"
                        <?= $isCurrent ? 'checked' : '' ?>>

                    <span class="flag" aria-hidden="true"><?= e($meta['flag']) ?></span>

                    <span class="name">
                        <?= e($meta['name']) ?>
                        <?php if (!empty($meta['native_name']) && $meta['native_name'] !== $meta['name']): ?>
                            <span class="native"><?= e($meta['native_name']) ?></span>
                        <?php endif; ?>
                    </span>

                    <span class="arrow" aria-hidden="true">
                        <?php if ($isCurrent): ?>
                            <i class="bi bi-check-circle-fill"></i>
                        <?php else: ?>
                            <i class="bi bi-chevron-right"></i>
                        <?php endif; ?>
                    </span>
                </label>
            <?php endforeach; ?>

        </div>

        <button
            type="submit"
            class="btn btn-success w-100 mt-4"
            id="continue-btn"
            disabled>
            <i class="bi bi-arrow-right-circle me-2"></i><?= e(t('language.continue')) ?>
        </button>

        <noscript>
            <p class="text-muted small mt-3 mb-0 text-center">
                JavaScript is disabled. Please select a language and press Continue.
            </p>
        </noscript>

    </form>

</div>

<script>
(function () {
    'use strict';

    const form      = document.getElementById('lang-form');
    const hidden    = document.getElementById('lang-input');
    const btn       = document.getElementById('continue-btn');
    const tiles     = Array.from(document.querySelectorAll('.lang-option'));
    const radios    = Array.from(document.querySelectorAll('input[name="lang_radio"]'));

    function selectTile(tile) {
        const code = tile.dataset.code;
        if (!code) return;

        // Visual state
        tiles.forEach(function (t) {
            t.classList.toggle('is-current', t === tile);
            const arrow = t.querySelector('.arrow');
            if (arrow) {
                arrow.innerHTML = (t === tile)
                    ? '<i class="bi bi-check-circle-fill"></i>'
                    : '<i class="bi bi-chevron-right"></i>';
            }
        });

        // Hidden input (submitted) + radio (fallback for non-JS)
        hidden.value = code;
        radios.forEach(function (r) { r.checked = (r.value === code); });

        // Enable submit
        btn.disabled = false;

        // Autofocus: allow pressing Enter to submit
        btn.focus({ preventScroll: true });
    }

    tiles.forEach(function (tile) {
        tile.addEventListener('click', function (e) {
            e.preventDefault();
            selectTile(tile);
        });

        tile.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                selectTile(tile);
            }
        });
    });

    // If a radio is already checked (e.g., returning visitor),
    // enable the button.
    const preChecked = radios.find(function (r) { return r.checked; });
    if (preChecked) {
        hidden.value = preChecked.value;
        btn.disabled  = false;
    }

    // Final safety: if for some reason neither JS selection nor
    // pre-checked radio set the hidden value, fall back to the
    // selected radio on submit.
    form.addEventListener('submit', function (e) {
        if (!hidden.value) {
            const checked = radios.find(function (r) { return r.checked; });
            if (checked) {
                hidden.value = checked.value;
            } else {
                e.preventDefault();
                alert('Please choose a language.');
            }
        }
    });
})();
</script>

<?php
$content = ob_get_clean();
require BASE_PATH . '/views/layouts/minimal.php';
