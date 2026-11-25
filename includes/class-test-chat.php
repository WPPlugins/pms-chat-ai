<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class TestChat {
    const META = 'pmcai_test_token';

    public static function boot(): void {
        add_action('admin_post_pmcai_test_connection', array(__CLASS__, 'connection'));
        add_action('admin_post_pmcai_test_message', array(__CLASS__, 'message'));
        add_action('admin_post_pmcai_test_reset', array(__CLASS__, 'reset'));
    }

    public static function connection_form(string $back): void {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="pmcai-inline-form">';
        wp_nonce_field('pmcai_test_connection');
        echo '<input type="hidden" name="action" value="pmcai_test_connection"><input type="hidden" name="back" value="' . esc_attr($back) . '">';
        echo '<button type="submit" class="button">' . esc_html__('Test connection', 'pms-chat-ai') . '</button>';
        echo '<span class="pmcai-muted">' . esc_html__('Save the key first. The test sends one very short request, which costs a fraction of a cent.', 'pms-chat-ai') . '</span></form>';
    }

    public static function connection(): void {
        self::guard('pmcai_test_connection');
        $back = Request::key('back') === 'setup' ? Admin::url('setup') : Admin::url('ai');
        $result = Engine::test_connection(Settings::get());
        self::redirect($back, is_wp_error($result) ? array('pmcai_error' => $result->get_error_code()) : array('pmcai_test' => 'ok'));
    }

    public static function render(array $s): void {
        echo '<div class="pmcai-page-title"><div><h2>' . esc_html__('Test chat', 'pms-chat-ai') . '</h2><p>' . esc_html__('A private conversation visible only to administrators. It uses the current settings, your API key and the cost limits.', 'pms-chat-ai') . '</p></div></div>';
        $conversation = Conversations::find(self::hash(), 'test');
        echo '<section class="pmcai-card"><div class="pmcai-transcript" aria-live="polite">';
        echo '<div class="pmcai-bubble is-assistant"><span>' . esc_html(I18n::advisor_name($s)) . '</span>' . esc_html(I18n::greeting($s)) . '</div>';
        if ($conversation !== null) {
            foreach (Conversations::messages((int) $conversation['id']) as $row) {
                if ($row['role'] === 'user') {
                    echo '<div class="pmcai-bubble is-user">' . esc_html($row['content']) . '</div>';
                } elseif ($row['error'] !== '') {
                    echo '<div class="pmcai-bubble is-error">' . esc_html(self::reason($row['error'])) . '</div>';
                } elseif ($row['role'] === 'assistant') {
                    /* translators: %s: response time in seconds */
                    echo '<div class="pmcai-bubble is-assistant"><span>' . esc_html(I18n::advisor_name($s)) . ' · ' . esc_html(sprintf(__('%s s', 'pms-chat-ai'), number_format_i18n($row['response_ms'] / 1000, 1))) . '</span>' . nl2br(Knowledge::linkify($row['content'])) . '</div>';
                    self::cards(Conversations::products($row), $s);
                }
            }
        }
        echo '</div>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="pmcai-form" data-pmcai-test-chat>';
        wp_nonce_field('pmcai_test_message');
        echo '<input type="hidden" name="action" value="pmcai_test_message">';
        echo '<label class="pmcai-field"><span>' . esc_html__('Your message', 'pms-chat-ai') . '</span><textarea name="message" rows="3" maxlength="' . esc_attr((string) $s['limits']['message_chars']) . '" required></textarea></label>';
        echo '<div class="pmcai-actions"><button type="submit" class="button button-primary">' . esc_html__('Send', 'pms-chat-ai') . '</button></div></form>';
        if ($conversation !== null) {
            $usage = self::usage((int) $conversation['id']);
            /* translators: 1: number of API calls, 2: input tokens, 3: output tokens, 4: estimated cost */
            echo '<p class="pmcai-muted">' . esc_html(sprintf(__('This conversation: %1$d API calls, %2$d input tokens, %3$d output tokens, estimated cost %4$s.', 'pms-chat-ai'), $usage['calls'], $usage['input'] + $usage['cached'], $usage['output'], Pricing::format($usage['cost']))) . '</p>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('pmcai_test_reset');
            echo '<input type="hidden" name="action" value="pmcai_test_reset"><button type="submit" class="button">' . esc_html__('Start a new test conversation', 'pms-chat-ai') . '</button></form>';
        }
        echo '</section>';
    }

    public static function cards(array $ids, array $s): void {
        $cards = Commerce::cards($ids, $s);
        if (!$cards) return;
        echo '<div class="pmcai-cards">';
        foreach ($cards as $card) {
            echo '<a class="pmcai-card-product" href="' . esc_url($card['url']) . '" target="_blank" rel="noopener">';
            if ($card['image'] !== '') echo '<img src="' . esc_url($card['image']) . '" alt="" loading="lazy">';
            echo '<strong>' . esc_html($card['name']) . '</strong><span>' . ($card['regular_price'] ? '<del>' . esc_html($card['regular_price']) . '</del> ' : '') . esc_html($card['price']) . '</span></a>';
        }
        echo '</div>';
    }

    public static function message(): void {
        self::guard('pmcai_test_message');
        $value = $_POST['message'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce checked by the caller; type-checked, unslashed and sanitized below.
        $message = is_string($value) ? sanitize_textarea_field(wp_unslash($value)) : '';
        $s = Settings::get();
        $conversation = Conversations::open(self::hash(), 'test', $s['language']['chat']);
        Engine::reply($conversation, $message, $s);
        self::redirect(Admin::url('test'), array());
    }

    public static function reset(): void {
        self::guard('pmcai_test_reset');
        $conversation = Conversations::find(self::hash(), 'test');
        if ($conversation !== null) Conversations::close((int) $conversation['id'], 'admin');
        self::redirect(Admin::url('test'), array());
    }

    public static function reason(string $code): string {
        if (strpos($code, 'limit_') === 0) return self::limit_message(substr($code, 6));
        return Provider::error_message($code);
    }

    public static function limit_message(string $kind): string {
        $messages = array(
            'day' => __('The daily cost limit has been reached.', 'pms-chat-ai'),
            'month' => __('The monthly cost limit has been reached.', 'pms-chat-ai'),
            'conversation' => __('The cost limit for this conversation has been reached.', 'pms-chat-ai'),
            'messages' => __('The message limit for this conversation has been reached.', 'pms-chat-ai'),
            'visitor' => __('Too many messages in a short time.', 'pms-chat-ai'),
            'global' => __('Too many messages on the whole site in a short time.', 'pms-chat-ai'),
        );
        return $messages[$kind] ?? $messages['day'];
    }

    private static function usage(int $conversation): array {
        global $wpdb;
        $t = Schema::tables();
        $row = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS calls, COALESCE(SUM(input_tokens),0) AS input, COALESCE(SUM(cached_tokens),0) AS cached, COALESCE(SUM(output_tokens),0) AS output, COALESCE(SUM(cost_micro),0) AS cost FROM {$t['usage']} WHERE conversation_id = %d", $conversation), ARRAY_A);
        return array_map('intval', is_array($row) ? $row : array());
    }

    private static function hash(): string {
        $user = get_current_user_id();
        $token = get_user_meta($user, self::META, true);
        if (!Conversations::valid_token($token)) {
            $token = Conversations::token();
            update_user_meta($user, self::META, $token);
        }
        return Conversations::hash('test-' . $user . '-' . $token);
    }

    private static function guard(string $nonce): void {
        if (!current_user_can(Admin::CAPABILITY)) wp_die(esc_html__('You are not allowed to manage PMS Chat AI.', 'pms-chat-ai'), '', array('response' => 403));
        check_admin_referer($nonce);
    }

    private static function redirect(string $url, array $args): void {
        wp_safe_redirect(add_query_arg($args, $url));
        exit;
    }
}
