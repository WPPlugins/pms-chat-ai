<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Privacy {
    public static function boot(): void {
        add_filter('wp_privacy_personal_data_exporters', array(__CLASS__, 'exporters'));
        add_filter('wp_privacy_personal_data_erasers', array(__CLASS__, 'erasers'));
        add_action('admin_init', array(__CLASS__, 'policy'));
    }

    public static function exporters(array $exporters): array {
        $exporters['pms-chat-ai'] = array('exporter_friendly_name' => 'PMS Chat AI', 'callback' => array(__CLASS__, 'export'));
        return $exporters;
    }

    public static function erasers(array $erasers): array {
        $erasers['pms-chat-ai'] = array('eraser_friendly_name' => 'PMS Chat AI', 'callback' => array(__CLASS__, 'erase'));
        return $erasers;
    }

    public static function export(string $email, int $page = 1): array {
        $items = array();
        foreach (self::contacts($email) as $contact) {
            $data = array(
                array('name' => __('Name', 'pms-chat-ai'), 'value' => $contact['name']),
                array('name' => __('Email', 'pms-chat-ai'), 'value' => $contact['email']),
                array('name' => __('Phone', 'pms-chat-ai'), 'value' => $contact['phone']),
                array('name' => __('Message', 'pms-chat-ai'), 'value' => $contact['message']),
                array('name' => __('Date', 'pms-chat-ai'), 'value' => $contact['created_at']),
            );
            $transcript = array();
            foreach (Conversations::messages((int) $contact['conversation_id']) as $row) {
                if ($row['error'] === '' && in_array($row['role'], array('user', 'assistant'), true)) $transcript[] = ($row['role'] === 'user' ? '> ' : '') . $row['content'];
            }
            if ($transcript) $data[] = array('name' => __('Conversation', 'pms-chat-ai'), 'value' => implode("\n", $transcript));
            $items[] = array('group_id' => 'pms-chat-ai', 'group_label' => 'PMS Chat AI', 'item_id' => 'pmcai-contact-' . (int) $contact['id'], 'data' => $data);
        }
        return array('data' => $items, 'done' => true);
    }

    public static function erase(string $email, int $page = 1): array {
        $removed = false;
        foreach (self::contacts($email) as $contact) {
            Lifecycle::delete((int) $contact['conversation_id']);
            $removed = true;
        }
        return array('items_removed' => $removed, 'items_retained' => false, 'messages' => array(), 'done' => true);
    }

    public static function policy(): void {
        if (!function_exists('wp_add_privacy_policy_content')) return;
        $text = '<p>' . esc_html__('This website uses an AI chat advisor (PMS Chat AI). Messages you type in the chat are sent to the AI provider chosen by the site owner (OpenAI or Anthropic) to generate answers, together with the relevant product and page information. Conversations are stored on this website and deleted automatically after the retention period set by the site owner. Contact details are stored only if you enter them in the contact form and agree to be contacted. The chat creates a random conversation identifier in your browser only after you open it. During a visit it also keeps short-lived markers in the browser so that its greeting, hints and suggestions are not repeated too often.', 'pms-chat-ai') . '</p>';
        wp_add_privacy_policy_content('PMS Chat AI', wp_kses_post($text));
    }

    private static function contacts(string $email): array {
        global $wpdb;
        $t = Schema::tables();
        $email = sanitize_email($email);
        if ($email === '') return array();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['contacts']} WHERE email = %s", $email), ARRAY_A);
        return is_array($rows) ? $rows : array();
    }
}
