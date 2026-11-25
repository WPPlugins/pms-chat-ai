<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Frontend {
    public static function boot(): void {
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue'));
    }

    public static function enqueue(): void {
        $s = apply_filters('pmcai_request_settings', Settings::get(), null);
        if (!self::visible($s)) return;
        wp_enqueue_script('pmcai-widget', plugins_url('assets/widget.js', PLUGIN_FILE), array(), VERSION, array('in_footer' => true, 'strategy' => 'defer'));
        wp_add_inline_script('pmcai-widget', 'window.pmcaiChat=' . wp_json_encode(self::config($s), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
    }

    public static function visible(array $s, ?int $now = null): bool {
        if (!$s['activation']['public'] || is_admin() || is_feed() || is_embed() || is_404()) return false;
        if (function_exists('is_account_page') && is_account_page()) return false;
        if (!in_array(self::place(), $s['appearance']['places'], true)) return false;
        return self::open_now($s, $now);
    }

    public static function place(): string {
        if (function_exists('is_cart') && is_cart()) return 'cart';
        if (function_exists('is_checkout') && is_checkout()) return 'checkout';
        if (function_exists('is_product') && is_product()) return 'product';
        if (function_exists('is_shop') && (is_shop() || is_product_taxonomy())) return 'shop';
        if (is_front_page() || is_home()) return 'home';
        if (is_page()) return 'pages';
        if (is_singular('post') || is_archive() || is_search()) return 'posts';
        return 'pages';
    }

    public static function open_now(array $s, ?int $now = null): bool {
        if ($s['appearance']['schedule'] !== 'hours') return true;
        $time = new \DateTimeImmutable('@' . ($now ?? time()));
        $time = $time->setTimezone(wp_timezone());
        $day = strtolower($time->format('D'));
        $row = $s['appearance']['chat_hours'][$day] ?? null;
        if (!is_array($row) || empty($row['open'])) return false;
        $clock = $time->format('H:i');
        return $clock >= $row['from'] && $clock < $row['to'];
    }

    public static function config(array $s): array {
        $a = $s['appearance'];
        $language = $s['language']['chat'];
        $texts = array();
        foreach (I18n::widget_sources() as $key => $source) $texts[$key] = I18n::chat($source, $language);
        return apply_filters('pmcai_widget_config', array(
            'rest' => esc_url_raw(rest_url(Rest::NS . '/')),
            'origin' => home_url('/'),
            'links' => Knowledge::trusted_links(),
            'css' => plugins_url('assets/widget.css', PLUGIN_FILE) . '?ver=' . VERSION,
            'logo' => plugins_url('assets/PMS_Favicon.png', PLUGIN_FILE),
            'name' => I18n::advisor_name($s),
            'greeting' => I18n::greeting($s),
            'suggestions' => array_values(array_map('strval', (array) $a['suggestions'])),
            'language' => $language,
            'maxChars' => (int) $s['limits']['message_chars'],
            'branding' => (bool) $a['show_branding'],
            'contact' => array('offer' => $s['contact']['offer'], 'fields' => array_values($s['contact']['fields'])),
            'appearance' => array('color' => $a['color'], 'position' => $a['position'], 'side' => (int) $a['offset_side'], 'bottom' => (int) $a['offset_bottom'], 'theme' => $a['theme'], 'corners' => $a['corners'], 'shadow' => (bool) $a['shadow'], 'layer' => (int) $a['layer'], 'entrance' => (string) ($a['entrance'] ?? 'none'), 'teaser' => !empty($a['teaser']), 'teaser_text' => (string) ($a['teaser_text'] ?? ''), 'teaser_hide' => (int) ($a['teaser_hide'] ?? 6), 'teaser_home' => !empty($a['teaser_home']), 'teaser_times' => (int) ($a['teaser_times'] ?? 2), 'font' => $a['font'], 'name' => I18n::advisor_name($s)),
            'texts' => $texts,
            'home' => !is_admin() && self::place() === 'home',
            'demoPrice' => function_exists('wc_price') ? html_entity_decode(wp_strip_all_tags(wc_price(129)), ENT_QUOTES, 'UTF-8') : '129.00',
            'events' => '',
            'captcha' => Captcha::enabled($s) ? $s['limits']['captcha_site'] : '',
        ), $s);
    }
}
