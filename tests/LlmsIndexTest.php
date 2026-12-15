<?php
/**
 * llms.txt index tests: query var registration and endpoint handling.
 */

use PHPUnit\Framework\TestCase;

final class LlmsIndexTest extends TestCase
{
    private WebRaidy\LLMS_Index $index;

    protected function setUp(): void
    {
        parent::setUp();

        webraidy_test_reset();

        $this->index = new WebRaidy\LLMS_Index();
    }

    /**
     * Invoke a private LLMS_Index method.
     */
    private function invoke(string $method, mixed ...$args): mixed
    {
        $reflection = new ReflectionMethod($this->index, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($this->index, $args);
    }

    public function testInitRegistersHooks(): void
    {
        $this->index->init();

        $this->assertContains(
            [$this->index, 'add_query_var'],
            $GLOBALS['test_filters']['query_vars'] ?? [],
            'query_vars filter registered'
        );
        $this->assertContains(
            [$this->index, 'handle_llms_txt'],
            $GLOBALS['test_actions']['template_redirect'] ?? [],
            'template_redirect hook registered'
        );
    }

    public function testAddQueryVarAppendsEndpointVar(): void
    {
        $this->assertSame(['existing', 'web_raidy_llms_txt'], $this->index->add_query_var(['existing']));
    }

    public function testHandleLlmsTxtIgnoresRequestWithoutQueryVar(): void
    {
        $GLOBALS['wp_query'] = new WP_Query([]);

        ob_start();
        $this->index->handle_llms_txt();
        $output = (string) ob_get_clean();

        $this->assertSame('', $output, 'Endpoint ignored without query var');
        $this->assertSame([], $GLOBALS['test_status_headers'], 'No status header sent without query var');
    }

    public function testGetLlmsTxtOmitsEmptyDescription(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = [
            'enabled' => 1,
            'post_types' => ['post'],
            'cache_enabled' => false,
        ];

        // Empty description is omitted.
        $GLOBALS['test_bloginfo']['description'] = '';
        $noDescription = (string) $this->invoke('get_llms_txt');

        $this->assertStringNotContainsString('> ', $noDescription, 'Empty description omitted');
        $this->assertStringStartsWith("# Example & Co\n", $noDescription, 'Heading still present without description');
    }

    public function testGetLlmsTxtHasNoContentSectionForPrivateOnlySite(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = [
            'enabled' => 1,
            'post_types' => ['private_book'],
            'cache_enabled' => false,
        ];

        // No publicly queryable post types: no content section.
        $privateOnly = (string) $this->invoke('get_llms_txt');

        $this->assertStringNotContainsString('## Content', $privateOnly, 'Private-only site has no content section');
    }

    public function testHandleLlmsTxtOutputsIndexViaSubprocess(): void
    {
        // The full path calls exit, so run in a child process.
        $negotiatorPath = var_export(dirname(__DIR__) . '/includes/class-web-raidy-content-negotiator.php', true);
        $llmsPath = var_export(dirname(__DIR__) . '/includes/class-web-raidy-llms-index.php', true);

        $result = webraidy_test_subprocess(
            "require_once " . $negotiatorPath . ";\n"
            . "require_once " . $llmsPath . ";\n"
            . "webraidy_test_reset();\n"
            . "\$GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1, 'post_types' => ['post'], 'cache_enabled' => false];\n"
            . "\$GLOBALS['wp_query'] = new WP_Query([]);\n"
            . "\$GLOBALS['wp_query']->query_vars['web_raidy_llms_txt'] = 1;\n"
            . "\$index = new WebRaidy\\LLMS_Index();\n"
            . "\$index->handle_llms_txt();"
        );

        $this->assertSame(0, $result['status'], 'Endpoint subprocess exited cleanly');
        $this->assertStringContainsString('# Example & Co', $result['output'], 'Endpoint outputs index heading');
        $this->assertStringContainsString('## Content', $result['output'], 'Endpoint outputs content section');
    }
}