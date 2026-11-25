<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Stats {
    public static function collect(int $days): array {
        global $wpdb;
        $t = Schema::tables();
        $since = gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
        $conversations = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['conversations']} WHERE mode = 'public' AND started_at >= %s", $since));
        $messages = $wpdb->get_row($wpdb->prepare(
            "SELECT SUM(CASE WHEN m.role = 'user' THEN 1 ELSE 0 END) AS visitor, SUM(CASE WHEN m.error <> '' AND m.error NOT LIKE %s THEN 1 ELSE 0 END) AS errors, SUM(CASE WHEN m.error LIKE %s THEN 1 ELSE 0 END) AS limits, AVG(CASE WHEN m.role = 'assistant' AND m.error = '' AND m.response_ms > 0 THEN m.response_ms END) AS response FROM {$t['messages']} m JOIN {$t['conversations']} c ON c.id = m.conversation_id WHERE c.mode = 'public' AND m.created_at >= %s",
            $wpdb->esc_like('limit') . '%',
            $wpdb->esc_like('limit') . '%',
            $since
        ), ARRAY_A);
        $usage = Usage::totals($since);
        $contacts = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['contacts']} WHERE created_at >= %s", $since));
        return array(
            'conversations' => $conversations,
            'visitor_messages' => (int) ($messages['visitor'] ?? 0),
            'errors' => (int) ($messages['errors'] ?? 0),
            'limits' => (int) ($messages['limits'] ?? 0),
            'response_ms' => (int) round((float) ($messages['response'] ?? 0)),
            'calls' => (int) ($usage['calls'] ?? 0),
            'input_tokens' => (int) ($usage['input'] ?? 0) + (int) ($usage['cached'] ?? 0),
            'cached_share' => Pricing::cached_share((int) ($usage['input'] ?? 0), (int) ($usage['cached'] ?? 0)),
            'output_tokens' => (int) ($usage['output'] ?? 0),
            'cost' => (int) ($usage['cost'] ?? 0),
            'average_cost' => $conversations > 0 ? (int) round((int) ($usage['cost'] ?? 0) / $conversations) : 0,
            'contacts' => $contacts,
        );
    }

    public static function render(array $s): void {
        $days = isset($_GET['days']) && is_string($_GET['days']) && in_array($_GET['days'], array('7', '30', '90'), true) ? (int) $_GET['days'] : 30; // phpcs:ignore WordPress.Security.NonceVerification -- read-only view.
        $data = self::collect($days);
        echo '<div class="pmcai-page-title"><div><h2>' . esc_html__('Statistics', 'pms-chat-ai') . '</h2><p>' . esc_html__('Costs are estimates from the token usage reported by the API. Your provider’s bill is final.', 'pms-chat-ai') . '</p></div></div>';
        echo '<div class="pmcai-actions pmcai-periods">';
        foreach (array(7, 30, 90) as $option) {
            /* translators: %d: number of days */
            echo '<a class="button' . ($option === $days ? ' button-primary' : '') . '" href="' . esc_url(Admin::url('stats', array('days' => $option))) . '">' . esc_html(sprintf(__('%d days', 'pms-chat-ai'), $option)) . '</a>';
        }
        echo '</div><div class="pmcai-metrics">';
        $metrics = array(
            array(number_format_i18n($data['conversations']), __('Conversations', 'pms-chat-ai')),
            array(number_format_i18n($data['visitor_messages']), __('Visitor messages', 'pms-chat-ai')),
            array(Pricing::format($data['cost']), __('Estimated cost', 'pms-chat-ai')),
            array(Pricing::format($data['average_cost']), __('Average cost per conversation', 'pms-chat-ai')),
            array(number_format_i18n($data['calls']), __('API calls', 'pms-chat-ai')),
            array(number_format_i18n($data['input_tokens']) . ' / ' . number_format_i18n($data['output_tokens']), __('Input / output tokens', 'pms-chat-ai')),
            array(number_format_i18n($data['cached_share']) . '%', __('Input read from the prompt cache (cheaper)', 'pms-chat-ai')),
            array($data['response_ms'] > 0 ? number_format_i18n($data['response_ms'] / 1000, 1) . ' s' : '—', __('Average response time', 'pms-chat-ai')),
            array(number_format_i18n($data['errors']), __('Errors', 'pms-chat-ai')),
            array(number_format_i18n($data['limits']), __('Messages stopped by limits', 'pms-chat-ai')),
            array(number_format_i18n($data['contacts']), __('Contact requests', 'pms-chat-ai')),
        );
        foreach (apply_filters('pmcai_stats_metrics', $metrics, $days) as $metric) echo '<article><strong>' . esc_html($metric[0]) . '</strong><span>' . esc_html($metric[1]) . '</span></article>';
        echo '</div>';
    }
}
