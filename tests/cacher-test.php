<?php
/**
 * Cacher tests: cache paths, storage lifecycle and regeneration.
 */

require_once __DIR__ . '/bootstrap.php';

webraidy_test_reset();

require_once __DIR__ . '/../includes/class-web-raidy-cacher.php';

$cacher = new WebRaidy\Cacher();
$cache_dir = WP_CONTENT_DIR . '/cache/web-raidy';

// --- get_cache_dir -----------------------------------------------------------

check($cacher->get_cache_dir() === $cache_dir, 'Cache directory path');

// --- get_cache_path validation --------------------------------------------------

check($cacher->get_cache_path(0) === false, 'Zero post id rejected');
check($cacher->get_cache_path(-5) === false, 'Negative post id rejected');
check($cacher->get_cache_path('abc') === false, 'Non numeric post id rejected');

$GLOBALS['test_post_modified'][7] = false;
check($cacher->get_cache_path(7) === false, 'Missing modified time rejected');

$path = $cacher->get_cache_path(42);
check(is_string($path) && str_starts_with($path, $cache_dir . '/'), 'Cache path inside cache dir');
check(str_ends_with($path, '/web_raidy_post_42_1700000000_1.md'), 'Default cache file name: ' . basename((string) $path));

$GLOBALS['test_options']['web_raidy_cache_version'] = 'v 2!';
check(str_ends_with($cacher->get_cache_path(42), '_v2.md'), 'Cache version sanitized into file name');

$GLOBALS['test_options']['web_raidy_cache_version'] = '';
check(str_ends_with($cacher->get_cache_path(42), '_1.md'), 'Empty cache version falls back to 1');
unset($GLOBALS['test_options']['web_raidy_cache_version']);

// --- Missing directory branches (before anything is saved) ----------------------

check(!$cacher->has_cache(42), 'No cache initially');
check($cacher->get_cache(42) === false, 'No cached content initially');
check($cacher->delete_cache(0) === false, 'Delete with invalid id rejected');
check($cacher->delete_cache(42) === false, 'Delete without cache dir returns false');
$cacher->clear_all_cache(); // Must not fail when the directory does not exist.
check(true, 'Clear all without directory is a no-op');

// --- save_cache ------------------------------------------------------------------

check($cacher->save_cache(42, '# Cached content') === true, 'Cache saved');
check(is_dir($cache_dir), 'Cache directory created on demand');
check(file_get_contents($cache_dir . '/.htaccess') === "Order Deny,Allow\nDeny from All\n", '.htaccess protects cache dir');
check($cacher->has_cache(42) === true, 'Cache detected after save');
check($cacher->get_cache(42) === '# Cached content', 'Cached content returned');
check($cacher->save_cache(42, '# Updated') === true, 'Second save reuses existing directory');
check($cacher->get_cache(0) === false, 'Invalid id has no cache path');
check($cacher->save_cache(0, '# Invalid') === false, 'Invalid post id cannot be cached');

// --- delete_cache ------------------------------------------------------------------

file_put_contents($cache_dir . '/web_raidy_post_99_1700000000_1.md', '# Other post');
file_put_contents($cache_dir . '/web_raidy_post_42_1600000000_1.md', '# Stale version');

check($cacher->delete_cache(42) === true, 'Delete reports success');
check(!file_exists($cache_dir . '/web_raidy_post_42_1700000000_1.md'), 'Current cache file deleted');
check(!file_exists($cache_dir . '/web_raidy_post_42_1600000000_1.md'), 'Stale cache files deleted');
check(file_exists($cache_dir . '/web_raidy_post_99_1700000000_1.md'), 'Other posts untouched');
check($cacher->get_cache(42) === false, 'Deleted cache no longer readable');

// --- clear_all_cache -----------------------------------------------------------------

$cacher->save_cache(55, '# Another post');
$cacher->clear_all_cache();
check(glob($cache_dir . '/web_raidy_post_*.md') === [], 'Clear all removes every markdown file');

// --- regenerate_cache ------------------------------------------------------------------

$GLOBALS['test_posts_by_id'][42] = (object) [
    'ID' => 42,
    'post_content' => '<p>Regenerated body</p>',
    'post_author' => 7,
    'post_type' => 'post',
];
$GLOBALS['test_titles'][42] = 'Regen Post';
file_put_contents($cache_dir . '/web_raidy_post_42_old.md', '# Stale');

$regenerated = $cacher->regenerate_cache(42);
check(is_string($regenerated) && str_contains($regenerated, 'Regenerated body'), 'Regeneration converts the post');
check(!file_exists($cache_dir . '/web_raidy_post_42_old.md'), 'Stale cache removed during regeneration');

echo "Cacher tests passed.\n";