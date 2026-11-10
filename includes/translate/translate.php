<?php
/**
 * Translation: AI models and translation services, a queue run by cron, and the editor buttons.
 *
 * @package BazaHelper
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/providers.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/engine.php';
require_once __DIR__ . '/content.php';
require_once __DIR__ . '/data-copy.php';
require_once __DIR__ . '/queue.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/family.php';

\BazaHelper\Translate\Queue::boot();
\BazaHelper\Translate\Admin::boot();
\BazaHelper\Translate\Family::boot();
