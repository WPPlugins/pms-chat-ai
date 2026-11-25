<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Contacts {
    public static function boot(): void {
        add_filter('pmcai_tools', array(__CLASS__, 'tools'), 7, 2);
    }

    /**
     * Contact form in the chat window.
     *
     * @return int|\WP_Error Contact id.
     */
    public static function save(int $conversation, array $input, array $s) {
        if ($s['contact']['offer'] === 'never') return new \WP_Error('contact_disabled', 'contact_disabled');
        if (empty($input['consent'])) return new \WP_Error('consent', 'consent');
        return self::store($conversation, $input, $s['contact']['fields'], $s);
    }

    /**
     * The advisor passes a visitor's request to be contacted (a phone number is enough) with a short summary.
     */
    public static function tools(array $tools, array $s): array {
        if ($s['contact']['offer'] === 'never') return $tools;
        $tools['save_contact_request'] = array(
            'description' => 'Pass the visitor\'s request to be contacted to the team by email, with a short summary of the conversation. A phone number or an email is enough. Use only after the visitor agreed that the team may contact them; not needed when a quote was already sent to the team.',
            'schema' => array(
                'type' => 'object',
                'properties' => array(
                    'name' => array('type' => 'string', 'description' => 'Empty when not given.'),
                    'email' => array('type' => 'string', 'description' => 'Empty when not given.'),
                    'phone' => array('type' => 'string', 'description' => 'With the country code when given; empty when not given.'),
                    'summary' => array('type' => 'string', 'description' => 'Two to five short sentences for the team: what the visitor needs, choices and questions so far, when they prefer to be contacted.'),
                    'visitor_agreed' => array('type' => 'boolean', 'description' => 'True only if the visitor agreed that the team may contact them.'),
                ),
                'required' => array('name', 'email', 'phone', 'summary', 'visitor_agreed'),
                'additionalProperties' => false,
            ),
            'handler' => static function (array $a, array $s, int $conversation = 0) {
                if (empty($a['visitor_agreed'])) return array('error' => 'consent_required', 'note' => 'Ask whether the team may contact them.');
                foreach (self::for_conversation($conversation) as $row) {
                    if (($row['phone'] !== '' && $row['phone'] === preg_replace('/[^0-9+ ()\-]/', '', (string) ($a['phone'] ?? ''))) || ($row['email'] !== '' && $row['email'] === sanitize_email((string) ($a['email'] ?? '')))) {
                        return array('error' => 'already_saved', 'note' => 'The team already has this contact request.');
                    }
                }
                $input = array('name' => (string) ($a['name'] ?? ''), 'email' => (string) ($a['email'] ?? ''), 'phone' => (string) ($a['phone'] ?? ''), 'message' => (string) ($a['summary'] ?? ''));
                $id = $conversation > 0 ? self::store($conversation, $input, array('name', 'email', 'phone'), $s) : new \WP_Error('reachable', 'reachable');
                if (is_wp_error($id)) {
                    $notes = array('email' => 'The email address is not valid.', 'phone' => 'The phone number is not valid.', 'reachable' => 'A phone number or an email is needed.');
                    return array('error' => 'contact_missing', 'note' => $notes[$id->get_error_code()] ?? 'The request could not be saved.');
                }
                return array('saved' => true, 'note' => 'Tell the visitor the team will contact them.');
            },
        );
        return $tools;
    }

    /**
     * @return int|\WP_Error Contact id.
     */
    private static function store(int $conversation, array $input, array $allowed, array $s) {
        $name = in_array('name', $allowed, true) && is_string($input['name'] ?? null) ? mb_substr(sanitize_text_field($input['name']), 0, 100) : '';
        $raw_email = in_array('email', $allowed, true) && is_string($input['email'] ?? null) ? trim($input['email']) : '';
        if ($raw_email !== '' && !is_email($raw_email)) return new \WP_Error('email', 'email');
        $email = sanitize_email($raw_email);
        $phone = in_array('phone', $allowed, true) && is_string($input['phone'] ?? null) ? preg_replace('/[^0-9+ ()\-]/', '', mb_substr($input['phone'], 0, 30)) : '';
        $message = is_string($input['message'] ?? null) ? mb_substr(sanitize_textarea_field($input['message']), 0, 1000) : '';
        if ($email !== '' && !is_email($email)) return new \WP_Error('email', 'email');
        if ($phone !== '' && strlen(preg_replace('/\D/', '', $phone)) < 6) return new \WP_Error('phone', 'phone');
        if ($email === '' && $phone === '') return new \WP_Error('reachable', 'reachable');
        global $wpdb;
        $t = Schema::tables();
        $now = current_time('mysql', true);
        $wpdb->insert($t['contacts'], array('conversation_id' => $conversation, 'name' => $name, 'email' => $email, 'phone' => $phone, 'message' => $message, 'consent_at' => $now, 'created_at' => $now));
        $id = (int) $wpdb->insert_id;
        self::notify($id, $s);
        do_action('pmcai_contact_saved', $id, $conversation, $s);
        return $id;
    }

    public static function for_conversation(int $conversation): array {
        global $wpdb;
        $t = Schema::tables();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['contacts']} WHERE conversation_id = %d ORDER BY id", $conversation), ARRAY_A);
        return is_array($rows) ? $rows : array();
    }

    private static function notify(int $id, array $s): void {
        $to = $s['contact']['notify_email'];
        if (!is_email($to)) return;
        global $wpdb;
        $t = Schema::tables();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['contacts']} WHERE id = %d", $id), ARRAY_A);
        if (!$row) return;
        $lines = array();
        foreach (array('name' => __('Name', 'pms-chat-ai'), 'email' => __('Email', 'pms-chat-ai'), 'phone' => __('Phone', 'pms-chat-ai')) as $field => $label) {
            if ($row[$field] !== '') $lines[] = $label . ': ' . $row[$field];
        }
        if ($row['message'] !== '') $lines[] = "\n" . $row['message'];
        $lines[] = "\n" . admin_url('admin.php?page=pms-chat-ai&tab=history&conversation=' . (int) $row['conversation_id']);
        /* translators: %s: site name */
        wp_mail($to, sprintf(__('[%s] New contact request from the chat', 'pms-chat-ai'), I18n::site_name()), implode("\n", $lines));
    }
}
