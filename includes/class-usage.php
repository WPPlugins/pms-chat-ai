<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Usage {
    public static function record(int $conversation, string $purpose, string $provider, string $model, array $usage, int $cost, string $status): void {
        global $wpdb;
        $t = Schema::tables();
        $wpdb->insert($t['usage'], array(
            'conversation_id' => $conversation,
            'purpose' => substr($purpose, 0, 20),
            'provider' => substr($provider, 0, 20),
            'model' => substr($model, 0, 60),
            'input_tokens' => (int) ($usage['input'] ?? 0) + (int) ($usage['cache_write'] ?? 0),
            'cached_tokens' => (int) ($usage['cached'] ?? 0),
            'output_tokens' => (int) ($usage['output'] ?? 0),
            'reasoning_tokens' => (int) ($usage['reasoning'] ?? 0),
            'price_version' => Pricing::VERSION,
            'cost_micro' => $cost,
            'status' => substr($status, 0, 20),
            'created_at' => current_time('mysql', true),
        ));
    }

    public static function totals(string $since): array {
        global $wpdb;
        $t = Schema::tables();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS calls, COALESCE(SUM(input_tokens),0) AS input, COALESCE(SUM(cached_tokens),0) AS cached, COALESCE(SUM(output_tokens),0) AS output, COALESCE(SUM(reasoning_tokens),0) AS reasoning, COALESCE(SUM(cost_micro),0) AS cost FROM {$t['usage']} WHERE created_at >= %s",
            $since
        ), ARRAY_A);
        return array_map('intval', is_array($row) ? $row : array());
    }
}
