<?php
/**
 * Raised when builder data cannot be parsed.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Parse failure (corrupt JSON, unreadable shortcodes).
 */
final class ParseException extends \RuntimeException {
}
