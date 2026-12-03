<?php
/**
 * Scan views and front controller for static t() calls and check if keys exist in en.php.
 */
$en = include __DIR__ . '/../translations/en.php';
$keySet = array_flip(array_keys($en));

$targets = [__DIR__ . '/../views', __DIR__ . '/../public/index.php'];
$missing = [];

$scanFile = static function (string $path) use ($keySet, &$missing): void {
    $content = file_get_contents($path);
    if ($content === false) {
        return;
    }
    // Only match complete string literals inside t(...) (followed by ',' or ')'),
    // skipping dynamic concatenations like t('rooms.status.' . $status).
    if (preg_match_all("/\bt\(\s*['\"]([a-z0-9_.]+)['\"]\s*[,)]/", $content, $matches)) {
        foreach ($matches[1] as $key) {
            if (!isset($keySet[$key])) {
                $missing[$key][] = basename($path);
            }
        }
    }
};

foreach ($targets as $target) {
    if (is_file($target)) {
        $scanFile($target);
    } elseif (is_dir($target)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target));
        foreach ($it as $file) {
            if ($file->getExtension() === 'php') {
                $scanFile($file->getPathname());
            }
        }
    }
}

if ($missing === []) {
    echo "✓ No missing translation keys found in views or front controller.\n";
} else {
    echo "MISSING KEYS:\n";
    foreach ($missing as $k => $files) {
        $uniqueFiles = implode(', ', array_unique($files));
        echo "  - {$k}  (in: {$uniqueFiles})\n";
    }
    exit(1);
}
