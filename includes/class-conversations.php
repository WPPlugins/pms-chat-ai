<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Conversations {
    const HISTORY = 12;

    public static function token(): string {
        return bin2hex(random_bytes(16));
    }

    public static function valid_token($token): bool {
        return is_string($token) && (bool) preg_match('/^[a-f0-9]{32}$/D', $token);
    }

    public static function hash(string $token): string {
        return hash_hmac('sha256', $token, wp_salt('auth'));
    }

    public static function find(string $hash, string $mode): ?array {
        global $wpdb;
        $t = Schema::tables();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['conversations']} WHERE session_hash = %s AND mode = %s AND status = 'open' ORDER BY id DESC LIMIT 1", $hash, $mode), ARRAY_A);
        return is_array($row) ? $row : null;
    }

    public static function open(string $hash, string $mode, string $language): array {
        global $wpdb;
        $existing = self::find($hash, $mode);
        if ($existing !== null) return $existing;
        $t = Schema::tables();
        $now = current_time('mysql', true);
        $wpdb->insert($t['conversations'], array('session_hash' => $hash, 'mode' => $mode, 'status' => 'open', 'language' => $language, 'started_at' => $now, 'last_activity_at' => $now));
        return self::get((int) $wpdb->insert_id);
    }

    public static function get(int $id): array {
        global $wpdb;
        $t = Schema::tables();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['conversations']} WHERE id = %d", $id), ARRAY_A);
        return is_array($row) ? $row : array();
    }

    public static function close(int $id, string $reason): void {
        global $wpdb;
        $t = Schema::tables();
        $wpdb->query($wpdb->prepare("UPDATE {$t['conversations']} SET status = 'closed', ended_at = %s, end_reason = %s WHERE id = %d AND status = 'open'", current_time('mysql', true), substr($reason, 0, 20), $id));
    }

    public static function count_message(int $id, int $limit): bool {
        global $wpdb;
        $t = Schema::tables();
        $ok = $wpdb->query($wpdb->prepare("UPDATE {$t['conversations']} SET message_count = message_count + 1, last_activity_at = %s WHERE id = %d AND message_count < %d", current_time('mysql', true), $id, $limit));
        return $ok === 1;
    }

    public static function add(int $conversation, string $role, string $content, int $ms = 0, string $error = '', string $category = '', array $products = array()): void {
        global $wpdb;
        $t = Schema::tables();
        $wpdb->insert($t['messages'], array('conversation_id' => $conversation, 'role' => $role, 'content' => $content, 'cards' => $products ? wp_json_encode(array_map('intval', $products)) : null, 'response_ms' => $ms, 'error' => substr($error, 0, 40), 'category' => substr($category, 0, 20), 'created_at' => current_time('mysql', true)));
    }

    public static function messages(int $conversation, int $limit = 0): array {
        global $wpdb;
        $t = Schema::tables();
        $sql = $wpdb->prepare("SELECT id, role, content, cards, error, category, response_ms, created_at FROM {$t['messages']} WHERE conversation_id = %d ORDER BY id DESC", $conversation);
        if ($limit > 0) $sql .= ' LIMIT ' . (int) $limit;
        $rows = $wpdb->get_results($sql, ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above, integer limit.
        return array_reverse(is_array($rows) ? $rows : array());
    }

    public static function products(array $row): array {
        $ids = is_string($row['cards'] ?? null) ? json_decode($row['cards'], true) : array();
        return is_array($ids) ? array_map('intval', $ids) : array();
    }

    public static function history(int $conversation): array {
        $history = array();
        foreach (self::messages($conversation, self::HISTORY) as $row) {
            if ($row['error'] !== '' || !in_array($row['role'], array('user', 'assistant'), true)) continue;
            $history[] = array('role' => $row['role'], 'text' => $row['content']);
        }
        return $history;
    }
}
