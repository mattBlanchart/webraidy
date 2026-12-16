<?php
/**
 * Logging seam for Web-rAIdy plugin.
 */

namespace WebRaidy;

defined('ABSPATH') || exit;

/**
 * Class responsible for routing plugin log messages.
 *
 * Production code logs through error_log(). Tests swap in a sink via
 * set_sink() to capture messages deterministically, independently of the
 * host's PHP logging configuration (see tests/bootstrap.php).
 */
class Logger {

    /**
     * Optional callable invoked with each message instead of error_log().
     *
     * @var callable|null
     */
    private static $sink = null;

    /**
     * Log a message through the active sink, or error_log() by default.
     *
     * @param string $message Message to log.
     */
    public static function log($message) {
        $sink = self::$sink;

        if ($sink !== null) {
            call_user_func($sink, $message);

            return;
        }

        error_log($message);
    }

    /**
     * Replace the active sink; pass null to restore error_log() routing.
     *
     * Non-callable values are ignored so a bad sink can never break logging.
     *
     * @param callable|null $sink Sink callable, or null for default routing.
     */
    public static function set_sink($sink) {
        self::$sink = is_callable($sink) ? $sink : null;
    }
}