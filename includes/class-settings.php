<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Settings {
    const OPTION = 'pmcai_settings';

    public static function defaults(): array {
        $language = self::locale_language();
        $hours = array();
        foreach (array_keys(Catalog::days()) as $day) {
            $hours[$day] = array('open' => !in_array($day, array('sat', 'sun'), true), 'from' => '09:00', 'to' => '17:00');
        }
        return apply_filters('pmcai_default_settings', array(
            'revision' => 0,
            'language' => array('admin' => $language, 'chat' => $language),
            'ai' => array(
                'provider' => 'openai',
                'model' => 'gpt-6-luna',
                'verified' => array(),
            ),
            'role' => array('role' => 'both'),
            'knowledge' => array(
                'source' => 'auto',
                'excluded' => array(),
                'pages' => array(),
                'catalog' => true,
                'categories' => array(),
            ),
            'topics' => array('allowed' => array_keys(Catalog::topics())),
            'sales' => array(
                'suggestions' => 3,
                'availability' => 'in_stock',
                'no_match' => 'contact',
            ),
            'appearance' => array(
                'advisor_name' => '',
                'greeting' => 'help',
                'greeting_custom' => '',
                'suggestions' => array(),
                'tone' => 'friendly',
                'length' => 'short',
                'schedule' => 'always',
                'chat_hours' => $hours,
                'support_hours' => $hours,
                'places' => array('home', 'pages', 'posts', 'shop', 'product'),
                'color' => '#79459b',
                'position' => 'right',
                'offset_side' => 20,
                'offset_bottom' => 20,
                'font' => 'inherit',
                'corners' => 'medium',
                'theme' => 'light',
                'shadow' => true,
                'layer' => 99990,
                'entrance' => 'none',
                'teaser' => false,
                'teaser_text' => '',
                'teaser_hide' => 6,
                'teaser_home' => true,
                'teaser_times' => 2,
                'show_branding' => false,
            ),
            'contact' => array(
                'offer' => 'unknown',
                'fields' => array('name', 'email'),
                'notify_email' => (string) get_option('admin_email', ''),
            ),
            'limits' => array(
                'retention_days' => 90,
                'history_capability' => 'manage_options',
                'messages_per_conversation' => 20,
                'message_chars' => 500,
                'conversation_cost' => 0.05,
                'daily_cost' => 1.0,
                'monthly_cost' => 20.0,
                'visitor_per_minute' => 6,
                'on_limit' => 'contact',
                'balance' => 0.0,
                'balance_date' => '',
                'balance_warning' => 5.0,
                'delete_on_uninstall' => false,
                'abuse_protection' => true,
                'captcha' => false,
                'captcha_site' => '',
                'captcha_threshold' => 0.5,
            ),
            'reports' => array(
                'weekly' => false,
                'email' => '',
            ),
            'activation' => array('public' => false),
        ));
    }

    public static function locale_language(): string {
        $language = substr(strtolower((string) get_locale()), 0, 2);
        return isset(Catalog::locales()[$language]) ? $language : 'en';
    }

    public static function admin_locale(): string {
        $saved = get_option(self::OPTION, array());
        $language = is_array($saved) && is_string($saved['language']['admin'] ?? null) ? $saved['language']['admin'] : self::locale_language();
        $locales = Catalog::locales();
        return $locales[$language] ?? 'en_US';
    }

    public static function get(): array {
        $settings = self::stored();
        if (self::branding_locked()) $settings['appearance']['show_branding'] = true;
        return $settings;
    }

    public static function stored(): array {
        $saved = get_option(self::OPTION, array());
        return self::merge(self::defaults(), is_array($saved) ? $saved : array());
    }

    public static function branding_locked(): bool {
        return DISTRIBUTION_CHANNEL === 'store' && !self::pro_active();
    }

    public static function pro_active(): bool {
        return (bool) apply_filters('pmcai_pro_active', false);
    }

    /**
     * @return array|\WP_Error
     */
    public static function save_section(string $section, array $values, int $expected_revision) {
        $current = self::stored();
        if ($expected_revision !== (int) $current['revision']) {
            return new \WP_Error('conflict', __('Settings were changed in another window. Reload the page and try again.', 'pms-chat-ai'));
        }
        if (!array_key_exists($section, self::defaults()) || $section === 'revision') {
            return new \WP_Error('section', __('Unknown settings section.', 'pms-chat-ai'));
        }
        $next = $current;
        $next[$section] = $values;
        $next['revision'] = (int) $current['revision'] + 1;
        if (!self::write($current, $next)) {
            return new \WP_Error('conflict', __('Settings were changed in another window. Reload the page and try again.', 'pms-chat-ai'));
        }
        return $next;
    }

    private static function write(array $current, array $next): bool {
        global $wpdb;
        $stored = get_option(self::OPTION, null);
        if ($stored === null) {
            return add_option(self::OPTION, $next, '', false);
        }
        $old = maybe_serialize($stored);
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            maybe_serialize($next),
            self::OPTION,
            $old
        ));
        wp_cache_delete(self::OPTION, 'options');
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');
        return $updated === 1;
    }

    public static function mark_verified(string $provider, string $model): void {
        $settings = self::stored();
        $settings['ai']['verified'] = array('provider' => $provider, 'model' => $model, 'at' => time());
        self::save_section('ai', $settings['ai'], (int) $settings['revision']);
    }

    public static function connection_verified(array $settings): bool {
        $verified = $settings['ai']['verified'];
        return is_array($verified)
            && ($verified['provider'] ?? '') === $settings['ai']['provider']
            && ($verified['model'] ?? '') === $settings['ai']['model']
            && Secrets::has_key($settings['ai']['provider']);
    }

    private static function merge(array $defaults, array $saved): array {
        foreach ($defaults as $key => $default) {
            if (!array_key_exists($key, $saved)) continue;
            $value = $saved[$key];
            if (is_array($default) && is_array($value)) {
                $defaults[$key] = self::is_list($default) || $default === array() ? $value : self::merge($default, $value);
            } elseif (gettype($default) === gettype($value)) {
                $defaults[$key] = $value;
            }
        }
        return $defaults;
    }

    private static function is_list(array $value): bool {
        return $value !== array() && array_keys($value) === range(0, count($value) - 1);
    }
}
