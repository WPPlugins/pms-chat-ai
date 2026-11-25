<?php
/**
 * Plugin Name:       PMS Chat AI Lite
 * Plugin URI:        https://pmscripts.com/chat-ai/
 * Description:       AI sales and customer-service advisor that answers visitors in a chat window on your site, using your own OpenAI or Anthropic API key.
 * Version:           0.2.43
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            PMS
 * Author URI:        https://pmscripts.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pms-chat-ai
 * Domain Path:       /languages
 */

namespace PMChatAI;

if (!defined('ABSPATH')) exit;

require_once __DIR__ . '/includes/pms-admin-theme.php';

const VERSION = '0.2.43';
const DISTRIBUTION_CHANNEL = 'wordpressorg';
const PLUGIN_FILE = __FILE__;

require_once __DIR__ . '/includes/pms-admin-menu.php';
require_once __DIR__ . '/includes/class-catalog.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-secrets.php';
require_once __DIR__ . '/includes/class-schema.php';
require_once __DIR__ . '/includes/class-request.php';
require_once __DIR__ . '/includes/class-sections.php';
require_once __DIR__ . '/includes/class-i18n.php';
require_once __DIR__ . '/includes/class-pricing.php';
require_once __DIR__ . '/includes/class-budget.php';
require_once __DIR__ . '/includes/class-counter.php';
require_once __DIR__ . '/includes/class-usage.php';
require_once __DIR__ . '/includes/class-provider.php';
require_once __DIR__ . '/includes/class-openai.php';
require_once __DIR__ . '/includes/class-anthropic.php';
require_once __DIR__ . '/includes/class-instructions.php';
require_once __DIR__ . '/includes/class-conversations.php';
require_once __DIR__ . '/includes/class-tools.php';
require_once __DIR__ . '/includes/class-knowledge.php';
require_once __DIR__ . '/includes/class-guard.php';
require_once __DIR__ . '/includes/class-commerce.php';
require_once __DIR__ . '/includes/class-alerts.php';
require_once __DIR__ . '/includes/class-reports.php';
require_once __DIR__ . '/includes/class-engine.php';
require_once __DIR__ . '/includes/class-contacts.php';
require_once __DIR__ . '/includes/class-lifecycle.php';
require_once __DIR__ . '/includes/class-privacy.php';
require_once __DIR__ . '/includes/class-history.php';
require_once __DIR__ . '/includes/class-stats.php';
require_once __DIR__ . '/includes/class-captcha.php';
require_once __DIR__ . '/includes/class-frontend.php';
require_once __DIR__ . '/includes/class-rest.php';
require_once __DIR__ . '/includes/class-test-chat.php';
require_once __DIR__ . '/includes/class-setup.php';
require_once __DIR__ . '/includes/class-admin.php';
require_once __DIR__ . '/includes/class-plugin.php';

register_activation_hook(__FILE__, array(Plugin::class, 'activate'));
register_deactivation_hook(__FILE__, array(Plugin::class, 'deactivate'));

Plugin::boot();
