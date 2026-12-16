<?php
/**
 * Logger seam tests: sink capture and sink replacement.
 */

use PHPUnit\Framework\TestCase;

final class LoggerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        webraidy_test_reset();
    }

    public function testLogRoutesThroughActiveSink(): void
    {
        \WebRaidy\Logger::log('captured message');

        $this->assertSame(
            ['captured message'],
            webraidy_test_logged_messages(),
            'Message captured through the sink installed by webraidy_test_reset()'
        );
    }

    public function testSetSinkReplacesPreviousSink(): void
    {
        $GLOBALS['custom_logs'] = [];
        \WebRaidy\Logger::set_sink(function ($message) {
            $GLOBALS['custom_logs'][] = $message;
        });

        \WebRaidy\Logger::log('routed to custom sink');

        $this->assertSame(['routed to custom sink'], $GLOBALS['custom_logs'], 'New sink receives messages');
        $this->assertSame([], webraidy_test_logged_messages(), 'Previous sink no longer used');
    }
}