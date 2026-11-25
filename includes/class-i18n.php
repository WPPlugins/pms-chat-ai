<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class I18n {
    private static $catalogs = array();

    public static function chat(string $source, string $language): string {
        $locale = Catalog::locales()[$language] ?? 'en_US';
        if ($locale === 'en_US') return $source;
        if (!isset(self::$catalogs[$locale])) self::$catalogs[$locale] = self::messages($locale);
        $translation = self::$catalogs[$locale][$source] ?? '';
        return is_string($translation) && $translation !== '' ? $translation : $source;
    }

    /**
     * A translation file of this plugin: bundled in the PMScripts.com edition, or the language pack that
     * translate.wordpress.org installs in wp-content/languages/plugins for the WordPress.org edition.
     */
    public static function translation_file(string $locale, string $ext): string {
        foreach (array(dirname(PLUGIN_FILE) . '/languages', WP_LANG_DIR . '/plugins') as $dir) {
            $file = $dir . '/pms-chat-ai-' . $locale . '.' . $ext;
            if (is_readable($file)) return $file;
        }
        return '';
    }

    /** The chat language can differ from the site language, so its texts are read from the catalogue directly. */
    private static function messages(string $locale): array {
        $file = self::translation_file($locale, 'l10n.php');
        if ($file !== '') {
            $data = include $file;
            return is_array($data['messages'] ?? null) ? $data['messages'] : array();
        }
        $file = self::translation_file($locale, 'mo');
        if ($file === '' || !class_exists('MO')) return array();
        $mo = new \MO();
        if (!$mo->import_from_file($file)) return array();
        $messages = array();
        foreach ($mo->entries as $entry) $messages[$entry->singular] = (string) ($entry->translations[0] ?? '');
        return $messages;
    }

    public static function visitor_texts(): array {
        return array(
            /* translators: %s: shop name */
            'refusal_shop' => __('I help with choosing products and questions about shopping at %s. Tell me what you are looking for.', 'pms-chat-ai'),
            'refusal_shop_unnamed' => __('I help with choosing products and questions about shopping in this store. Tell me what you are looking for.', 'pms-chat-ai'),
            /* translators: %s: business name */
            'refusal_business' => __('I help with questions about %s. Tell me what you need.', 'pms-chat-ai'),
            'refusal_business_unnamed' => __('I help with questions about this business. Tell me what you need.', 'pms-chat-ai'),
            'unavailable' => __('Sorry, I cannot answer right now. Please try again in a moment.', 'pms-chat-ai'),
            'limit' => __('The chat is not available at the moment.', 'pms-chat-ai'),
            'limit_contact' => __('The chat is not available at the moment. You can leave your contact details and our team will get back to you.', 'pms-chat-ai'),
            'too_long' => __('Your message is too long. Please shorten it.', 'pms-chat-ai'),
            'advisor' => __('Advisor', 'pms-chat-ai'),
            /* translators: 1: warning number, 2: maximum number of warnings */
            'warning' => __('Warning %1$d of %2$d: please use this chat only for questions about our shop. Further attempts will end the conversation.', 'pms-chat-ai'),
            'ended_abuse' => __('This conversation has been ended. You can start a new one later.', 'pms-chat-ai'),
            'blocked' => __('The chat is not available to you at the moment. Please try again later.', 'pms-chat-ai'),
        );
    }

    public static function visitor(string $key, string $language): string {
        $texts = self::visitor_sources();
        return isset($texts[$key]) ? self::chat($texts[$key], $language) : '';
    }

    private static function visitor_sources(): array {
        return array(
            'refusal_shop' => 'I help with choosing products and questions about shopping at %s. Tell me what you are looking for.',
            'refusal_shop_unnamed' => 'I help with choosing products and questions about shopping in this store. Tell me what you are looking for.',
            'refusal_business' => 'I help with questions about %s. Tell me what you need.',
            'refusal_business_unnamed' => 'I help with questions about this business. Tell me what you need.',
            'unavailable' => 'Sorry, I cannot answer right now. Please try again in a moment.',
            'limit' => 'The chat is not available at the moment.',
            'limit_contact' => 'The chat is not available at the moment. You can leave your contact details and our team will get back to you.',
            'too_long' => 'Your message is too long. Please shorten it.',
            'advisor' => 'Advisor',
            'warning' => 'Warning %1$d of %2$d: please use this chat only for questions about our shop. Further attempts will end the conversation.',
            'ended_abuse' => 'This conversation has been ended. You can start a new one later.',
            'blocked' => 'The chat is not available to you at the moment. Please try again later.',
            'greeting_help' => 'Hi! How can I help you today?',
            'greeting_shopping' => 'Hi! Looking for something specific? I can help you choose.',
            'greeting_service' => 'Hello! Ask me about products, delivery or returns.',
        );
    }

    public static function widget_sources(): array {
        return array(
            'open' => 'Open chat',
            'open_unread' => 'Open chat – new message',
            'teaser' => 'How can we help you?',
            'teaser_close' => 'Close message',
            'close' => 'Close chat',
            'end' => 'End conversation',
            'subtitle' => 'Usually answers within seconds',
            'ai_notice' => 'You are chatting with an AI assistant. Prices and availability come from the shop.',
            'more' => 'Show more',
            'less' => 'Show less',
            'placeholder' => 'Write a message…',
            'send' => 'Send',
            'typing' => 'Writing…',
            'error' => 'Sorry, something went wrong. Please try again.',
            'contact' => 'Leave your contact',
            'contact_intro' => 'Leave your details and our team will contact you. This is optional.',
            'name' => 'Name',
            'email' => 'Email',
            'phone' => 'Phone',
            'message' => 'Message',
            'consent' => 'I agree to be contacted about my question.',
            'consent_required' => 'Please confirm that we may contact you.',
            'send_contact' => 'Send details',
            'contact_saved' => 'Thank you! Our team will contact you.',
            'invalid_email' => 'Please check the email address.',
            'need_contact' => 'Please enter an email address or a phone number.',
            'ended' => 'The conversation has ended.',
            'view' => 'View',
            'add_to_cart' => 'Add to cart',
            'demo_question' => 'I am looking for a linen shirt.',
            'demo_answer' => 'Here is a shirt that matches. Shall I check your size?',
            'demo_product' => 'Linen shirt',
            'end_confirm' => 'End this conversation? The chat history in this window will be cleared.',
            'end_yes' => 'Yes, end it',
            'cancel' => 'Cancel',
            'captcha_notice' => 'This chat is protected by reCAPTCHA. Google’s Privacy Policy and Terms of Service apply.',
            'captcha_failed' => 'We could not confirm that you are not a bot. Please refresh the page and try again.',
        );
    }

    public static function widget_texts(): array {
        return array(
            'open' => __('Open chat', 'pms-chat-ai'),
            'open_unread' => __('Open chat – new message', 'pms-chat-ai'),
            'teaser' => __('How can we help you?', 'pms-chat-ai'),
            'teaser_close' => __('Close message', 'pms-chat-ai'),
            'close' => __('Close chat', 'pms-chat-ai'),
            'end' => __('End conversation', 'pms-chat-ai'),
            'subtitle' => __('Usually answers within seconds', 'pms-chat-ai'),
            'ai_notice' => __('You are chatting with an AI assistant. Prices and availability come from the shop.', 'pms-chat-ai'),
            'more' => __('Show more', 'pms-chat-ai'),
            'less' => __('Show less', 'pms-chat-ai'),
            'placeholder' => __('Write a message…', 'pms-chat-ai'),
            'send' => __('Send', 'pms-chat-ai'),
            'typing' => __('Writing…', 'pms-chat-ai'),
            'error' => __('Sorry, something went wrong. Please try again.', 'pms-chat-ai'),
            'contact' => __('Leave your contact', 'pms-chat-ai'),
            'contact_intro' => __('Leave your details and our team will contact you. This is optional.', 'pms-chat-ai'),
            'name' => __('Name', 'pms-chat-ai'),
            'email' => __('Email', 'pms-chat-ai'),
            'phone' => __('Phone', 'pms-chat-ai'),
            'message' => __('Message', 'pms-chat-ai'),
            'consent' => __('I agree to be contacted about my question.', 'pms-chat-ai'),
            'consent_required' => __('Please confirm that we may contact you.', 'pms-chat-ai'),
            'send_contact' => __('Send details', 'pms-chat-ai'),
            'contact_saved' => __('Thank you! Our team will contact you.', 'pms-chat-ai'),
            'invalid_email' => __('Please check the email address.', 'pms-chat-ai'),
            'need_contact' => __('Please enter an email address or a phone number.', 'pms-chat-ai'),
            'ended' => __('The conversation has ended.', 'pms-chat-ai'),
            'view' => __('View', 'pms-chat-ai'),
            'add_to_cart' => __('Add to cart', 'pms-chat-ai'),
            'demo_question' => __('I am looking for a linen shirt.', 'pms-chat-ai'),
            'demo_answer' => __('Here is a shirt that matches. Shall I check your size?', 'pms-chat-ai'),
            'demo_product' => __('Linen shirt', 'pms-chat-ai'),
            'end_confirm' => __('End this conversation? The chat history in this window will be cleared.', 'pms-chat-ai'),
            'end_yes' => __('Yes, end it', 'pms-chat-ai'),
            'cancel' => __('Cancel', 'pms-chat-ai'),
            'captcha_notice' => __('This chat is protected by reCAPTCHA. Google’s Privacy Policy and Terms of Service apply.', 'pms-chat-ai'),
            'captcha_failed' => __('We could not confirm that you are not a bot. Please refresh the page and try again.', 'pms-chat-ai'),
        );
    }

    public static function site_name(): string {
        return trim(html_entity_decode(wp_strip_all_tags((string) get_bloginfo('name')), ENT_QUOTES, 'UTF-8'));
    }

    public static function refusal(bool $shop, string $language): string {
        $name = self::site_name();
        $key = $shop ? 'refusal_shop' : 'refusal_business';
        if ($name === '') return self::visitor($key . '_unnamed', $language);
        return sprintf(self::visitor($key, $language), $name);
    }

    public static function greeting(array $settings): string {
        $appearance = $settings['appearance'];
        if ($appearance['greeting'] === 'custom' && $appearance['greeting_custom'] !== '') return $appearance['greeting_custom'];
        return self::visitor('greeting_' . $appearance['greeting'], $settings['language']['chat']) ?: self::visitor('greeting_help', $settings['language']['chat']);
    }

    public static function advisor_name(array $settings): string {
        $name = (string) $settings['appearance']['advisor_name'];
        return $name !== '' ? $name : self::visitor('advisor', $settings['language']['chat']);
    }
}
