<?php

declare(strict_types=1);

/**
 * includes/router.php
 * =========================================================
 * Tiny path-parameter route matcher.
 *
 * Given a route pattern with {placeholders} and a request path,
 * returns an associative array of the captured values — or null
 * if the pattern doesn't match.
 *
 * Usage:
 *   $params = match_route('/rooms/{id}/edit', '/rooms/42/edit');
 *   // $params = ['id' => '42']
 *
 *   $params = match_route('/rooms/{id}', '/rooms');
 *   // $params = null
 *
 * Notes:
 *   - Placeholders match one or more non-slash characters.
 *   - Values are returned as strings; cast at the call site.
 *   - Matching is exact: the entire path must match the pattern.
 * =========================================================
 */
if (!function_exists('match_route')) {
    function match_route(string $pattern, string $path): ?array
    {
        // Fast path: no placeholders, just compare literally.
        if (!str_contains($pattern, '{')) {
            return $pattern === $path ? [] : null;
        }

        // Build a regex from the pattern, caching per-request.
        static $cache = [];

        if (!isset($cache[$pattern])) {
            // Escape the literal parts, then replace {name} with named capture.
            $regex = preg_replace_callback(
                '#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#',
                static function (array $m): string {
                    // Match anything except '/', name the group.
                    return '(?P<' . $m[1] . '>[^/]+)';
                },
                $pattern
            );

            // Anchor the whole thing.
            $cache[$pattern] = '#^' . $regex . '$#';
        }

        if (!preg_match($cache[$pattern], $path, $matches)) {
            return null;
        }

        // Extract only the named captures (skip numeric keys).
        $params = [];
        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $params[$key] = $value;
            }
        }

        return $params;
    }
}

if (!function_exists('match_any_route')) {
    /**
     * Try a list of patterns and return [pattern, params] for the
     * first one that matches — or null.
     *
     * @param array<int,string> $patterns
     * @return array{0:string,1:array<string,string>}|null
     */
    function match_any_route(array $patterns, string $path): ?array
    {
        foreach ($patterns as $pattern) {
            $params = match_route($pattern, $path);
            if ($params !== null) {
                return [$pattern, $params];
            }
        }
        return null;
    }
}
