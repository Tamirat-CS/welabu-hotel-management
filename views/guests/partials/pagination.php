<?php

declare(strict_types=1);

/**
 * views/guests/partials/pagination.php
 * =========================================================
 * Reusable pagination.
 *
 * Expected variables:
 *   $pagination = [
 *     'current'    => int,
 *     'last'       => int,
 *     'baseUrl'    => string,           // e.g., url('/guests')
 *     'queryBuild' => callable(int $page): string, // returns query string like "?q=&page=2"
 *   ]
 * =========================================================
 */

$current    = (int) ($pagination['current'] ?? 1);
$last       = (int) ($pagination['last'] ?? 1);
$baseUrl    = (string) ($pagination['baseUrl'] ?? '');
$queryBuild = $pagination['queryBuild'] ?? static fn (int $n): string => '';

if ($last <= 1) {
    return;
}

$pageUrl = static function (int $n) use ($baseUrl, $queryBuild): string {
    return $baseUrl . $queryBuild($n);
};

// Build the "window" of pages to show: current ± 2, with ellipsis
$window = [];
$window[] = 1;
for ($i = max(2, $current - 2); $i <= min($last - 1, $current + 2); $i++) {
    $window[] = $i;
}
if ($last > 1) {
    $window[] = $last;
}
$window = array_values(array_unique($window));
sort($window);
?>

<nav aria-label="pagination" class="mt-3">
    <ul class="pagination pagination-sm justify-content-center mb-0">

        <!-- Prev -->
        <li class="page-item <?= $current <= 1 ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= e($current > 1 ? $pageUrl($current - 1) : '#') ?>">
                <i class="bi bi-chevron-left"></i>
            </a>
        </li>

        <?php
        $prevShown = 0;
        foreach ($window as $p):
            if ($prevShown && $p - $prevShown > 1): ?>
                <li class="page-item disabled">
                    <span class="page-link">…</span>
                </li>
            <?php endif; ?>

            <li class="page-item <?= $p === $current ? 'active' : '' ?>">
                <a class="page-link" href="<?= e($pageUrl($p)) ?>"><?= (int) $p ?></a>
            </li>

            <?php
            $prevShown = $p;
        endforeach;
        ?>

        <!-- Next -->
        <li class="page-item <?= $current >= $last ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= e($current < $last ? $pageUrl($current + 1) : '#') ?>">
                <i class="bi bi-chevron-right"></i>
            </a>
        </li>

    </ul>
</nav>
