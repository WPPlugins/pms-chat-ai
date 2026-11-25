<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Counter {
    public static function hit(string $key, int $limit, int $ttl): bool {
        global $wpdb;
        $t = Schema::tables();
        $now = current_time('mysql', true);
        $expires = gmdate('Y-m-d H:i:s', time() + $ttl);
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t['counters']} (counter_key, counter_value, expires_at) VALUES (%s, 0, %s)", $key, $expires));
        $wpdb->query($wpdb->prepare("UPDATE {$t['counters']} SET counter_value = 0, expires_at = %s WHERE counter_key = %s AND expires_at < %s", $expires, $key, $now));
        $ok = $wpdb->query($wpdb->prepare("UPDATE {$t['counters']} SET counter_value = counter_value + 1 WHERE counter_key = %s AND counter_value < %d", $key, $limit));
        return $ok === 1;
    }

    // One visitor per network address (an IPv6 /64 counts as one), so changing the browser name does not reset limits.
    public static function visitor(): string {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) $ip = substr(bin2hex((string) inet_pton($ip)), 0, 16) . '::/64';
        return substr(hash_hmac('sha256', $ip, wp_salt('nonce')), 0, 32);
    }

    public static function cleanup(): void {
        global $wpdb;
        $t = Schema::tables();
        $wpdb->query($wpdb->prepare("DELETE FROM {$t['counters']} WHERE expires_at < %s", gmdate('Y-m-d H:i:s', time() - 3600)));
    }
}
