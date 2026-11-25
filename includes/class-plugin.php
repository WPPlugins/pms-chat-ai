<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Plugin {
    public static function deactivate(): void {
        wp_clear_scheduled_hook('pmcai_daily');
        wp_clear_scheduled_hook(Lifecycle::HOOK);
        wp_clear_scheduled_hook(Knowledge::EVENT);
        wp_clear_scheduled_hook(Reports::HOOK);
    }

    public static function boot(): void {
        add_action('init', array(__CLASS__, 'load_textdomain'), 1);
        add_action('plugins_loaded', array(Schema::class, 'maybe_upgrade'));
        pms_admin_menu_register_product('pms-chat-ai', 'PMS Chat AI', Admin::CAPABILITY, 'AI sales and customer-service advisor for your website.');
        pms_admin_menu_redirect_after_activation(PLUGIN_FILE, Admin::PAGE, Admin::CAPABILITY);
        Rest::boot();
        Knowledge::boot();
        Commerce::boot();
        Contacts::boot();
        Lifecycle::boot();
        Reports::boot();
        add_action('init', array(__CLASS__, 'schedule'));
        Privacy::boot();
        Frontend::boot();
        add_action('pmcai_daily', array(Counter::class, 'cleanup'));
        add_action('pmcai_daily', array(Budget::class, 'release_stale'));
        if (is_admin()) Admin::boot();
        do_action('pmcai_loaded');
    }

    public static function load_textdomain(): void {
        $locale = Settings::admin_locale();
        unload_textdomain('pms-chat-ai');
        if ($locale === 'en_US') return;
        // WordPress reads the .l10n.php file next to the .mo path when it exists.
        $file = I18n::translation_file($locale, 'mo');
        if ($file === '') $file = preg_replace('/\.l10n\.php$/', '.mo', I18n::translation_file($locale, 'l10n.php'));
        if ($file !== '') load_textdomain('pms-chat-ai', $file, determine_locale());
    }

    public static function schedule(): void {
        if (!wp_next_scheduled('pmcai_daily')) wp_schedule_event(time() + 3600, 'daily', 'pmcai_daily');
        Lifecycle::schedule();
        Reports::schedule();
    }

    public static function activate(): void {
        Schema::install();
        Setup::initialize();
        Knowledge::enqueue(Knowledge::sources(Settings::get()));
        if (!wp_next_scheduled('pmcai_daily')) wp_schedule_event(time() + 3600, 'daily', 'pmcai_daily');
        Lifecycle::schedule();
    }
}
