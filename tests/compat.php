<?php

declare(strict_types=1);

// WordPress provides this on PHP 7.4. Standalone tests run without WordPress.
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
