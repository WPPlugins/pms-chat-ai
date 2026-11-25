<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Catalog {
    public static function providers(): array {
        return array(
            'openai' => array(
                'label' => 'OpenAI',
                'default_model' => 'gpt-6-luna',
                'models' => array(
                    'gpt-6-luna' => __('GPT-6 Luna — recommended, lowest cost', 'pms-chat-ai'),
                    'gpt-5.6-luna' => __('GPT-5.6 Luna — low cost', 'pms-chat-ai'),
                    'gpt-6.1-sol' => __('GPT-6.1 Sol — more capable, about 20× the cost', 'pms-chat-ai'),
                ),
                'key_prefix' => 'sk-',
                'links' => array(
                    'account' => 'https://platform.openai.com/',
                    'billing' => 'https://platform.openai.com/settings/organization/billing',
                    'keys' => 'https://platform.openai.com/settings/organization/api-keys',
                    'limits' => 'https://platform.openai.com/settings/organization/limits',
                    'pricing' => 'https://developers.openai.com/api/docs/pricing',
                ),
            ),
            'anthropic' => array(
                'label' => 'Anthropic (Claude)',
                'default_model' => 'claude-haiku-5-5',
                'models' => array(
                    'claude-haiku-5-5' => __('Claude Haiku 5.5 — recommended, lowest cost', 'pms-chat-ai'),
                    'claude-sonnet-5-5' => __('Claude Sonnet 5.5 — more capable, about 20× the cost', 'pms-chat-ai'),
                ),
                'key_prefix' => 'sk-ant-',
                'links' => array(
                    'account' => 'https://platform.claude.com/',
                    'billing' => 'https://platform.claude.com/settings/billing',
                    'keys' => 'https://platform.claude.com/settings/keys',
                    'limits' => 'https://platform.claude.com/usage/limits',
                    'pricing' => 'https://platform.claude.com/docs/en/about-claude/pricing',
                ),
            ),
        );
    }

    public static function provider(string $id): ?array {
        $providers = self::providers();
        return $providers[$id] ?? null;
    }

    public static function roles(): array {
        return array(
            'products' => __('Product advisor', 'pms-chat-ai'),
            'support' => __('Customer service', 'pms-chat-ai'),
            'both' => __('Both', 'pms-chat-ai'),
        );
    }

    public static function topics(): array {
        return array(
            'products' => __('Products', 'pms-chat-ai'),
            'services' => __('Services, packages and quotes', 'pms-chat-ai'),
            'sizes' => __('Sizes and attributes', 'pms-chat-ai'),
            'sets' => __('Sets and matching products', 'pms-chat-ai'),
            'promotions' => __('Promotions', 'pms-chat-ai'),
            'shipping' => __('Delivery and payment', 'pms-chat-ai'),
            'returns' => __('Returns and complaints', 'pms-chat-ai'),
            'company' => __('Company, showroom and contact', 'pms-chat-ai'),
        );
    }

    public static function availability(): array {
        return array(
            'in_stock' => __('Only products in stock', 'pms-chat-ai'),
            'backorder' => __('Also products available on backorder', 'pms-chat-ai'),
        );
    }

    public static function no_match(): array {
        return array(
            'ask' => __('Say so and ask about other criteria', 'pms-chat-ai'),
            'contact' => __('Say so and offer contact with the team', 'pms-chat-ai'),
        );
    }

    public static function greetings(): array {
        return array(
            'help' => __('Hi! How can I help you today?', 'pms-chat-ai'),
            'shopping' => __('Hi! Looking for something specific? I can help you choose.', 'pms-chat-ai'),
            'service' => __('Hello! Ask me about products, delivery or returns.', 'pms-chat-ai'),
            'custom' => __('Custom greeting (type it below)', 'pms-chat-ai'),
        );
    }

    public static function tones(): array {
        return array(
            'professional' => __('Professional', 'pms-chat-ai'),
            'friendly' => __('Friendly', 'pms-chat-ai'),
            'elegant' => __('Elegant', 'pms-chat-ai'),
            'humorous' => __('Humorous', 'pms-chat-ai'),
            'arrogant' => __('Playfully arrogant (never rude to customers)', 'pms-chat-ai'),
        );
    }

    public static function lengths(): array {
        return array(
            'short' => __('Short (1–2 sentences)', 'pms-chat-ai'),
            'normal' => __('Normal (up to a short paragraph)', 'pms-chat-ai'),
        );
    }

    public static function languages(): array {
        return array(
            'pl' => 'Polski',
            'en' => 'English',
            'sv' => 'Svenska',
        );
    }

    public static function locales(): array {
        return array('pl' => 'pl_PL', 'en' => 'en_US', 'sv' => 'sv_SE');
    }

    public static function days(): array {
        return array(
            'mon' => __('Mon', 'pms-chat-ai'),
            'tue' => __('Tue', 'pms-chat-ai'),
            'wed' => __('Wed', 'pms-chat-ai'),
            'thu' => __('Thu', 'pms-chat-ai'),
            'fri' => __('Fri', 'pms-chat-ai'),
            'sat' => __('Sat', 'pms-chat-ai'),
            'sun' => __('Sun', 'pms-chat-ai'),
        );
    }

    public static function places(): array {
        return array(
            'home' => __('Home page', 'pms-chat-ai'),
            'pages' => __('Pages', 'pms-chat-ai'),
            'posts' => __('Blog posts', 'pms-chat-ai'),
            'shop' => __('Shop and categories', 'pms-chat-ai'),
            'product' => __('Product pages', 'pms-chat-ai'),
            'cart' => __('Cart', 'pms-chat-ai'),
            'checkout' => __('Checkout', 'pms-chat-ai'),
        );
    }

    public static function contact_offers(): array {
        return array(
            'unknown' => __('When the advisor cannot answer', 'pms-chat-ai'),
            'request' => __('Only when the customer asks for contact', 'pms-chat-ai'),
            'never' => __('Never', 'pms-chat-ai'),
        );
    }

    public static function contact_fields(): array {
        return array(
            'name' => __('Name', 'pms-chat-ai'),
            'email' => __('Email', 'pms-chat-ai'),
            'phone' => __('Phone', 'pms-chat-ai'),
        );
    }

    public static function retention(): array {
        return array(
            '30' => __('30 days', 'pms-chat-ai'),
            '90' => __('90 days', 'pms-chat-ai'),
            '180' => __('180 days', 'pms-chat-ai'),
            '365' => __('365 days', 'pms-chat-ai'),
        );
    }

    public static function history_capabilities(): array {
        return array(
            'manage_options' => __('Administrators', 'pms-chat-ai'),
            'manage_woocommerce' => __('Administrators and shop managers', 'pms-chat-ai'),
        );
    }

    public static function on_limit(): array {
        return array(
            'message' => __('Show a short message that the chat is unavailable', 'pms-chat-ai'),
            'contact' => __('Show the message and the contact form', 'pms-chat-ai'),
        );
    }

    public static function fonts(): array {
        return array(
            'inherit' => __('Same as the website', 'pms-chat-ai'),
            'system' => __('System font', 'pms-chat-ai'),
        );
    }

    /** How the chat button appears when a page opens (played once; skipped when the visitor prefers reduced motion). */
    public static function entrances(): array {
        return array(
            'none' => __('No animation', 'pms-chat-ai'),
            'fade' => __('Fade in', 'pms-chat-ai'),
            'slide' => __('Slide up', 'pms-chat-ai'),
            'pop' => __('Pop', 'pms-chat-ai'),
            'bounce' => __('Bounce', 'pms-chat-ai'),
            'side' => __('Slide in from the side', 'pms-chat-ai'),
            'wiggle' => __('Wiggle', 'pms-chat-ai'),
        );
    }

    /** How long the message next to the chat button stays, in seconds; 0 keeps it until it is closed. */
    public static function teaser_times(): array {
        $out = array();
        foreach (array(6, 10, 15, 30, 60) as $seconds) {
            /* translators: %d: number of seconds */
            $out[(string) $seconds] = sprintf(__('Disappears after %d seconds', 'pms-chat-ai'), $seconds);
        }
        $out['0'] = __('Stays until the visitor closes it', 'pms-chat-ai');
        return $out;
    }

    /** How often the message appears on pages other than the home page, per visit; 0 = every time. */
    public static function teaser_counts(): array {
        return array(
            '1' => __('Once per visit', 'pms-chat-ai'),
            '2' => __('Up to 2 times per visit', 'pms-chat-ai'),
            '3' => __('Up to 3 times per visit', 'pms-chat-ai'),
            '5' => __('Up to 5 times per visit', 'pms-chat-ai'),
            '0' => __('Every time a page opens', 'pms-chat-ai'),
        );
    }

    public static function corners(): array {
        return array(
            'small' => __('Small', 'pms-chat-ai'),
            'medium' => __('Medium', 'pms-chat-ai'),
            'large' => __('Large', 'pms-chat-ai'),
        );
    }

    public static function themes(): array {
        return array(
            'light' => __('Light', 'pms-chat-ai'),
            'dark' => __('Dark', 'pms-chat-ai'),
        );
    }

    public static function positions(): array {
        return array(
            'right' => __('Bottom right', 'pms-chat-ai'),
            'left' => __('Bottom left', 'pms-chat-ai'),
        );
    }
}
