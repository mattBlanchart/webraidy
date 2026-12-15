<?php
/**
 * Cacher tests: cache paths, storage lifecycle and regeneration.
 */

use PHPUnit\Framework\TestCase;

final class CacherTest extends TestCase
{
    private WebRaidy\Cacher $cacher;
    private string $cacheDir;

    protected function setUp(): void
    {
        parent::setUp();

        webraidy_test_reset();

        $this->cacher = new WebRaidy\Cacher();
        $this->cacheDir = WP_CONTENT_DIR . '/cache/web-raidy';
    }

    public function testCacheDirectoryPath(): void
    {
        $this->assertSame($this->cacheDir, $this->cacher->get_cache_dir());
    }

    public function testGetCachePathRejectsInvalidPostIds(): void
    {
        $this->assertFalse($this->cacher->get_cache_path(0), 'Zero post id rejected');
        $this->assertFalse($this->cacher->get_cache_path(-5), 'Negative post id rejected');
        $this->assertFalse($this->cacher->get_cache_path('abc'), 'Non numeric post id rejected');

        $GLOBALS['test_post_modified'][7] = false;
        $this->assertFalse($this->cacher->get_cache_path(7), 'Missing modified time rejected');
    }

    public function testGetCachePathBuildsVersionedFileName(): void
    {
        $path = $this->cacher->get_cache_path(42);

        $this->assertIsString($path);
        $this->assertStringStartsWith($this->cacheDir . '/', (string) $path, 'Cache path inside cache dir');
        $this->assertStringEndsWith('/web_raidy_post_42_1700000000_1.md', (string) $path, 'Default cache file name');

        $GLOBALS['test_options']['web_raidy_cache_version'] = 'v 2!';
        $this->assertStringEndsWith('_v2.md', (string) $this->cacher->get_cache_path(42), 'Cache version sanitized into file name');

        $GLOBALS['test_options']['web_raidy_cache_version'] = '';
        $this->assertStringEndsWith('_1.md', (string) $this->cacher->get_cache_path(42), 'Empty cache version falls back to 1');
    }

    public function testMissingDirectoryBranches(): void
    {
        $this->assertFalse($this->cacher->has_cache(42), 'No cache initially');
        $this->assertFalse($this->cacher->get_cache(42), 'No cached content initially');
        $this->assertFalse($this->cacher->delete_cache(0), 'Delete with invalid id rejected');
        $this->assertFalse($this->cacher->delete_cache(42), 'Delete without cache dir returns false');

        // Must not fail when the directory does not exist.
        $this->cacher->clear_all_cache();
        $this->assertTrue(true, 'Clear all without directory is a no-op');
    }

    public function testSaveCacheCreatesDirectoryAndHtaccess(): void
    {
        $this->assertTrue($this->cacher->save_cache(42, '# Cached content'), 'Cache saved');
        $this->assertDirectoryExists($this->cacheDir, 'Cache directory created on demand');
        $this->assertSame(
            "Order Deny,Allow\nDeny from All\n",
            (string) file_get_contents($this->cacheDir . '/.htaccess'),
            '.htaccess protects cache dir'
        );
        $this->assertTrue($this->cacher->has_cache(42), 'Cache detected after save');
        $this->assertSame('# Cached content', $this->cacher->get_cache(42), 'Cached content returned');

        $this->assertTrue($this->cacher->save_cache(42, '# Updated'), 'Second save reuses existing directory');
        $this->assertFalse($this->cacher->get_cache(0), 'Invalid id has no cache path');
        $this->assertFalse($this->cacher->save_cache(0, '# Invalid'), 'Invalid post id cannot be cached');
    }

    public function testDeleteCacheRemovesCurrentAndStaleFiles(): void
    {
        $this->cacher->save_cache(42, '# Cached content');
        file_put_contents($this->cacheDir . '/web_raidy_post_99_1700000000_1.md', '# Other post');
        file_put_contents($this->cacheDir . '/web_raidy_post_42_1600000000_1.md', '# Stale version');

        $this->assertTrue($this->cacher->delete_cache(42), 'Delete reports success');
        $this->assertFileDoesNotExist($this->cacheDir . '/web_raidy_post_42_1700000000_1.md', 'Current cache file deleted');
        $this->assertFileDoesNotExist($this->cacheDir . '/web_raidy_post_42_1600000000_1.md', 'Stale cache files deleted');
        $this->assertFileExists($this->cacheDir . '/web_raidy_post_99_1700000000_1.md', 'Other posts untouched');
        $this->assertFalse($this->cacher->get_cache(42), 'Deleted cache no longer readable');
    }

    public function testClearAllCacheRemovesEveryMarkdownFile(): void
    {
        $this->cacher->save_cache(42, '# Cached content');
        $this->cacher->save_cache(55, '# Another post');

        $this->cacher->clear_all_cache();

        $this->assertSame([], glob($this->cacheDir . '/web_raidy_post_*.md'), 'Clear all removes every markdown file');
    }

    public function testRegenerateCacheConvertsPostAndRemovesStaleFiles(): void
    {
        $GLOBALS['test_posts_by_id'][42] = (object) [
            'ID' => 42,
            'post_content' => '<p>Regenerated body</p>',
            'post_author' => 7,
            'post_type' => 'post',
        ];
        $GLOBALS['test_titles'][42] = 'Regen Post';

        // The cache directory must exist for stale files to be placed in it.
        $this->cacher->save_cache(99, '# Placeholder');
        file_put_contents($this->cacheDir . '/web_raidy_post_42_old.md', '# Stale');

        $regenerated = $this->cacher->regenerate_cache(42);

        $this->assertIsString($regenerated);
        $this->assertStringContainsString('Regenerated body', (string) $regenerated, 'Regeneration converts the post');
        $this->assertFileDoesNotExist($this->cacheDir . '/web_raidy_post_42_old.md', 'Stale cache removed during regeneration');
    }
}