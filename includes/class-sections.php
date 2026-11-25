<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Sections {
    public static function all(): array {
        return array(
            'language' => array(__('Language', 'pms-chat-ai'), __('Language of this panel and of the chat on your site.', 'pms-chat-ai')),
            'ai' => array(__('AI provider', 'pms-chat-ai'), __('Connect your own API account. Usage is billed by the provider directly to you.', 'pms-chat-ai')),
            'role' => array(__('Role', 'pms-chat-ai'), __('What the advisor should help visitors with.', 'pms-chat-ai')),
            'knowledge' => array(__('Knowledge sources', 'pms-chat-ai'), __('The advisor answers only from the pages and products you allow.', 'pms-chat-ai')),
            'topics' => array(__('Allowed topics', 'pms-chat-ai'), __('Questions outside these topics receive a short, polite refusal.', 'pms-chat-ai')),
            'sales' => array(__('Recommendations', 'pms-chat-ai'), __('How the advisor suggests products.', 'pms-chat-ai')),
            'appearance' => array(__('Appearance and availability', 'pms-chat-ai'), __('How the chat looks, speaks and when it is shown.', 'pms-chat-ai')),
            'contact' => array(__('Contact', 'pms-chat-ai'), __('When the advisor offers contact with your team and which details a visitor may leave.', 'pms-chat-ai')),
            'limits' => array(__('History and budget', 'pms-chat-ai'), __('Data retention, access and enforced cost limits.', 'pms-chat-ai')),
            'reports' => array(__('Weekly report', 'pms-chat-ai'), __('Weekly email with questions your site doesn’t answer yet.', 'pms-chat-ai')),
            'activation' => array(__('Test and activation', 'pms-chat-ai'), __('Review the configuration and turn on the public chat.', 'pms-chat-ai')),
        );
    }

    public static function woocommerce_active(): bool {
        return class_exists('WooCommerce') && function_exists('wc_get_products');
    }

    public static function render(string $section, array $s): void {
        $method = 'render_' . $section;
        if (method_exists(__CLASS__, $method)) self::$method($s);
        do_action('pmcai_render_section', $section, $s);
    }

    /**
     * @return array|\WP_Error Validated section values.
     */
    public static function sanitize(string $section, array $s) {
        $method = 'sanitize_' . $section;
        if (!method_exists(__CLASS__, $method)) return new \WP_Error('section', self::error_message('section'));
        $values = self::$method($s);
        if (is_wp_error($values)) return $values;
        return apply_filters('pmcai_sanitize_section', $values, $section, $s);
    }

    public static function error_message(string $code): string {
        $messages = array(
            'section' => __('Unknown settings section.', 'pms-chat-ai'),
            'conflict' => __('Settings were changed in another window. Reload the page and try again.', 'pms-chat-ai'),
            'key_format' => __('This does not look like an API key for the selected provider. Copy the whole key from the provider’s API keys page.', 'pms-chat-ai'),
            'key_storage' => __('The key could not be stored securely: the sodium PHP extension is not available on this server.', 'pms-chat-ai'),
            'topics_empty' => __('Choose at least one allowed topic.', 'pms-chat-ai'),
            'places_empty' => __('Choose at least one place where the chat is shown.', 'pms-chat-ai'),
            'hours' => __('Check the opening hours: use the HH:MM format and an end time later than the start time.', 'pms-chat-ai'),
            'color' => __('Use a colour in the #RRGGBB format.', 'pms-chat-ai'),
            'greeting_custom' => __('Type your custom greeting or choose one of the ready greetings.', 'pms-chat-ai'),
            'contact_fields' => __('Allow at least an email address or a phone number, so your team can reply.', 'pms-chat-ai'),
            'notify_email' => __('Enter a valid email address for contact notifications.', 'pms-chat-ai'),
            'report_email' => __('Enter a valid email address for the weekly report, or leave it empty.', 'pms-chat-ai'),
            'limits' => __('Check the limits: every value must be a number within the allowed range, and the monthly limit cannot be lower than the daily limit.', 'pms-chat-ai'),
            'captcha_keys' => __('reCAPTCHA needs a site key and a secret key copied from the reCAPTCHA admin console (version 3).', 'pms-chat-ai'),
            'captcha_secret' => __('Google rejected this reCAPTCHA secret key. Copy the secret key of the same v3 site again.', 'pms-chat-ai'),
            'balance' => __('Check the balance: enter an amount in USD and the date it was shown in your provider account (not in the future).', 'pms-chat-ai'),
            'public_requires_connection' => __('Test the connection with the AI provider before turning on the public chat.', 'pms-chat-ai'),
        );
        return $messages[$code] ?? __('The value could not be saved.', 'pms-chat-ai');
    }

    private static function render_language(array $s): void {
        echo '<div class="pmcai-grid">';
        self::select('admin_language', Catalog::languages(), $s['language']['admin'], __('Panel language', 'pms-chat-ai'));
        self::select('chat_language', Catalog::languages(), $s['language']['chat'], __('Chat language', 'pms-chat-ai'), __('The advisor answers visitors in this language.', 'pms-chat-ai'));
        echo '</div>';
    }

    private static function sanitize_language(array $s) {
        $admin = Request::key('admin_language');
        $chat = Request::key('chat_language');
        $languages = Catalog::languages();
        return array(
            'admin' => isset($languages[$admin]) ? $admin : $s['language']['admin'],
            'chat' => isset($languages[$chat]) ? $chat : $s['language']['chat'],
        );
    }

    private static function render_ai(array $s): void {
        $providers = Catalog::providers();
        self::radios('provider', wp_list_pluck($providers, 'label'), $s['ai']['provider'], __('Provider', 'pms-chat-ai'));
        echo '<div class="pmcai-grid">';
        echo '<label class="pmcai-field"><span>' . esc_html__('Model', 'pms-chat-ai') . '</span><select name="model">';
        foreach ($providers as $id => $provider) {
            echo '<optgroup label="' . esc_attr($provider['label']) . '">';
            foreach ($provider['models'] as $model => $label) {
                echo '<option value="' . esc_attr($model) . '"' . selected($s['ai']['model'], $model, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</optgroup>';
        }
        echo '</select><small>' . esc_html__('If the model does not belong to the selected provider, the provider’s recommended model is used.', 'pms-chat-ai') . '</small></label>';
        $hint = Secrets::hint($s['ai']['provider']);
        echo '<label class="pmcai-field"><span>' . esc_html__('API key', 'pms-chat-ai') . '</span>';
        self::secret_field('api_key', '', 200);
        echo '<small>' . esc_html($hint !== ''
            /* translators: %s: last four characters of the saved API key */
            ? sprintf(__('A key ending in …%s is saved. Leave empty to keep it.', 'pms-chat-ai'), $hint)
            : __('No key saved for this provider yet.', 'pms-chat-ai')) . '</small></label>';
        echo '</div>';
        if ($hint !== '') self::toggle('forget_key', false, __('Remove the saved key for the selected provider', 'pms-chat-ai'));
        $status = Settings::connection_verified($s)
            ? array('is-good', __('Connection tested', 'pms-chat-ai'))
            : array('', __('Connection not tested', 'pms-chat-ai'));
        echo '<p><span class="pmcai-chip ' . esc_attr($status[0]) . '">' . esc_html($status[1]) . '</span></p>';
        echo '<div class="pmcai-guides">';
        foreach ($providers as $id => $provider) self::provider_guide($id, $provider);
        echo '</div>';
    }

    private static function provider_guide(string $id, array $provider): void {
        $links = $provider['links'];
        /* translators: %s: provider name */
        echo '<details class="pmcai-disclosure"><summary>' . esc_html(sprintf(__('How to get an API key: %s', 'pms-chat-ai'), $provider['label'])) . '</summary><div class="pmcai-disclosure-body"><ol class="pmcai-steps">';
        echo '<li>' . esc_html__('Create an API account or sign in:', 'pms-chat-ai') . ' ' . wp_kses(self::link($links['account']), self::LINK) . '</li>';
        echo '<li>' . esc_html__('Add prepaid credits in the billing settings. The plugin never asks for card details.', 'pms-chat-ai') . ' ' . wp_kses(self::link($links['billing']), self::LINK) . '</li>';
        echo '<li>' . esc_html__('Create a new secret key, copy it once and paste it above.', 'pms-chat-ai') . ' ' . wp_kses(self::link($links['keys']), self::LINK) . '</li>';
        echo '<li>' . esc_html__('Optionally set a monthly spending limit in your provider account as an extra safeguard.', 'pms-chat-ai') . ' ' . wp_kses(self::link($links['limits']), self::LINK) . '</li>';
        echo '</ol><p>' . esc_html(
            $id === 'anthropic'
                ? __('A Claude.ai subscription (Pro or Max) does not include API usage. The API is billed separately in the Claude Console.', 'pms-chat-ai')
                : __('A ChatGPT subscription (Plus, Pro, Business) does not include API usage. The API is billed separately on the OpenAI platform.', 'pms-chat-ai')
        ) . '</p><p>' . esc_html__('The final amount is always the one shown by your provider. The plugin’s cost figures are estimates based on the token usage reported by the API.', 'pms-chat-ai') . ' ' . wp_kses(self::link($links['pricing'], __('Pricing', 'pms-chat-ai')), self::LINK) . '</p></div></details>';
    }

    private static function sanitize_ai(array $s) {
        $provider = Request::key('provider');
        $definition = Catalog::provider($provider);
        if ($definition === null) return new \WP_Error('section', self::error_message('section'));
        $model = Request::text('model', 60);
        if (!isset($definition['models'][$model])) $model = $definition['default_model'];
        $key = Request::secret('api_key');
        if ($key !== '' && !Secrets::looks_valid($provider, $key)) return new \WP_Error('key_format', self::error_message('key_format'));
        if ($key !== '' && !Secrets::available()) return new \WP_Error('key_storage', self::error_message('key_storage'));
        return array('provider' => $provider, 'model' => $model, 'verified' => $s['ai']['verified']);
    }

    private static function render_role(array $s): void {
        self::radios('role', Catalog::roles(), $s['role']['role'], __('The advisor works as', 'pms-chat-ai'));
        if (!self::woocommerce_active()) {
            echo '<p class="pmcai-muted">' . esc_html__('WooCommerce is not active, so the advisor answers from your selected pages only.', 'pms-chat-ai') . '</p>';
        }
    }

    private static function sanitize_role(array $s) {
        $role = Request::key('role');
        return array('role' => isset(Catalog::roles()[$role]) ? $role : $s['role']['role']);
    }

    private static function render_knowledge(array $s): void {
        self::radios('source', array(
            'auto' => __('Learn the whole website automatically (recommended)', 'pms-chat-ai'),
            'selected' => __('Use only the pages I select', 'pms-chat-ai'),
        ), (string) ($s['knowledge']['source'] ?? 'auto'), __('How the advisor learns your website', 'pms-chat-ai'));
        echo '<p class="pmcai-muted">' . esc_html__('Automatic learning reads every public page, service, portfolio item, course and recent post the way visitors see them, including page-builder content, finds contact, booking and quote forms and follows your main menu. Changed pages are re-read automatically. Cart, checkout, account, password-protected and noindex pages are never used.', 'pms-chat-ai') . '</p>';
        $candidates = Knowledge::sources(array_replace_recursive($s, array('knowledge' => array('source' => 'auto', 'excluded' => array()))));
        $excluded = array_map('intval', (array) ($s['knowledge']['excluded'] ?? array()));
        echo '<details class="pmcai-disclosure"><summary>' . esc_html(sprintf(
            /* translators: %d: number of pages */
            __('Pages to skip in automatic learning (%d skipped)', 'pms-chat-ai'),
            count(array_intersect($excluded, $candidates))
        )) . '</summary><div class="pmcai-disclosure-body"><div class="pmcai-checks">';
        foreach ($candidates as $id) self::check('excluded[]', (string) $id, in_array($id, $excluded, true), (get_the_title($id) ?: __('(no title)', 'pms-chat-ai')) . ' · ' . self::type_label($id));
        echo '</div></div></details>';
        $pages = self::eligible_pages();
        echo '<details class="pmcai-disclosure"><summary>' . esc_html__('Pages for “Use only the pages I select”', 'pms-chat-ai') . '</summary><div class="pmcai-disclosure-body">';
        if (!$pages) echo '<p class="pmcai-muted">' . esc_html__('There are no published public pages yet.', 'pms-chat-ai') . '</p>';
        echo '<div class="pmcai-checks">';
        foreach ($pages as $page) {
            self::check('pages[]', (string) $page->ID, in_array((int) $page->ID, array_map('intval', $s['knowledge']['pages']), true), get_the_title($page) ?: __('(no title)', 'pms-chat-ai'));
        }
        echo '</div><small>' . esc_html__('Only published pages without a password are listed. Cart, checkout and account pages are never used.', 'pms-chat-ai') . '</small></div></details>';
        if (!self::woocommerce_active()) return;
        self::toggle('catalog', (bool) $s['knowledge']['catalog'], __('Use the WooCommerce product catalog (current prices and stock)', 'pms-chat-ai'));
        $categories = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false));
        if (is_array($categories) && $categories) {
            echo '<fieldset class="pmcai-fieldset"><legend>' . esc_html__('Product categories', 'pms-chat-ai') . '</legend><div class="pmcai-checks">';
            foreach ($categories as $term) {
                self::check('categories[]', (string) $term->term_id, in_array((int) $term->term_id, array_map('intval', $s['knowledge']['categories']), true), $term->name);
            }
            echo '</div><small>' . esc_html__('Leave all unchecked to use every visible category.', 'pms-chat-ai') . '</small></fieldset>';
        }
    }

    private static function sanitize_knowledge(array $s) {
        $allowed = wp_list_pluck(self::eligible_pages(), 'ID');
        $pages = array_values(array_intersect(Request::ids('pages'), array_map('intval', $allowed)));
        $categories = array();
        if (self::woocommerce_active()) {
            foreach (Request::ids('categories') as $id) {
                $term = get_term($id, 'product_cat');
                if ($term instanceof \WP_Term) $categories[] = $id;
            }
        }
        $source = Request::key('source') === 'selected' ? 'selected' : 'auto';
        $candidates = Knowledge::sources(array_replace_recursive($s, array('knowledge' => array('source' => 'auto', 'excluded' => array()))));
        return array(
            'source' => $source,
            'excluded' => array_values(array_intersect(Request::ids('excluded'), $candidates)),
            'pages' => $pages,
            'catalog' => self::woocommerce_active() ? Request::flag('catalog') : (bool) $s['knowledge']['catalog'],
            'categories' => $categories,
        );
    }

    private static function type_label(int $id): string {
        $type = get_post_type_object((string) get_post_type($id));
        return $type ? (string) $type->labels->singular_name : '';
    }

    public static function eligible_pages(): array {
        $excluded = array();
        if (function_exists('wc_get_page_id')) {
            foreach (array('cart', 'checkout', 'myaccount') as $page) {
                $id = (int) wc_get_page_id($page);
                if ($id > 0) $excluded[] = $id;
            }
        }
        $pages = get_posts(array(
            'post_type' => 'page',
            'post_status' => 'publish',
            'has_password' => false,
            'posts_per_page' => 300,
            'orderby' => 'title',
            'order' => 'ASC',
            'exclude' => $excluded,
            'suppress_filters' => false,
        ));
        return is_array($pages) ? $pages : array();
    }

    private static function render_topics(array $s): void {
        echo '<fieldset class="pmcai-fieldset"><legend>' . esc_html__('The advisor may talk about', 'pms-chat-ai') . '</legend><div class="pmcai-checks">';
        foreach (Catalog::topics() as $id => $label) self::check('allowed[]', $id, in_array($id, $s['topics']['allowed'], true), $label);
        echo '</div></fieldset>';
        echo '<div class="pmcai-callout"><p>' . esc_html__('Always refused: homework, programming, general knowledge and anything unrelated to your business. Totals and discounts are calculated only with real prices from your site, never with numbers made up by the visitor.', 'pms-chat-ai') . '</p></div>';
    }

    private static function sanitize_topics(array $s) {
        $allowed = Request::choices('allowed', array_keys(Catalog::topics()));
        if (!$allowed) return new \WP_Error('topics_empty', self::error_message('topics_empty'));
        return array('allowed' => $allowed);
    }

    private static function render_sales(array $s): void {
        echo '<div class="pmcai-grid">';
        self::select('suggestions', array('1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5'), (string) $s['sales']['suggestions'], __('Maximum products in one answer', 'pms-chat-ai'));
        self::select('availability', Catalog::availability(), $s['sales']['availability'], __('Recommend', 'pms-chat-ai'));
        self::select('no_match', Catalog::no_match(), $s['sales']['no_match'], __('When nothing matches', 'pms-chat-ai'));
        echo '</div>';
        if (!Settings::pro_active()) {
            echo '<p class="pmcai-muted">' . esc_html__('Matching add-ons, sets and higher-priced alternatives are part of PMS Chat AI Pro.', 'pms-chat-ai') . '</p>';
        }
    }

    private static function sanitize_sales(array $s) {
        $suggestions = Request::int('suggestions');
        $availability = Request::key('availability');
        $no_match = Request::key('no_match');
        return array(
            'suggestions' => ($suggestions !== null && $suggestions >= 1 && $suggestions <= 5) ? $suggestions : $s['sales']['suggestions'],
            'availability' => isset(Catalog::availability()[$availability]) ? $availability : $s['sales']['availability'],
            'no_match' => isset(Catalog::no_match()[$no_match]) ? $no_match : $s['sales']['no_match'],
        );
    }

    private static function render_appearance(array $s): void {
        $a = $s['appearance'];
        echo '<div class="pmcai-grid">';
        self::input('advisor_name', $a['advisor_name'], __('Advisor name', 'pms-chat-ai'), __('Shown in the chat header, for example “Anna” or “Shop advisor”. Leave empty for “Advisor”.', 'pms-chat-ai'), 'text', 40);
        self::select('greeting', Catalog::greetings(), $a['greeting'], __('Greeting', 'pms-chat-ai'));
        echo '</div><fieldset class="pmcai-fieldset"><legend>' . esc_html__('Suggested questions under the greeting', 'pms-chat-ai') . '</legend><div class="pmcai-grid">';
        for ($i = 0; $i < 4; $i++) {
            /* translators: %d: button number */
            self::input('suggestions[]', $a['suggestions'][$i] ?? '', sprintf(__('Button %d', 'pms-chat-ai'), $i + 1), '', 'text', 60);
        }
        echo '</div><small>' . esc_html__('Visitors can click a button instead of typing. Up to 60 characters each, in the chat language. Leave empty to hide.', 'pms-chat-ai') . '</small></fieldset><div class="pmcai-grid">';
        self::input('greeting_custom', $a['greeting_custom'], __('Custom greeting', 'pms-chat-ai'), __('Used when “Custom greeting” is selected. Up to 200 characters, written in the chat language.', 'pms-chat-ai'), 'text', 200);
        self::select('tone', Catalog::tones(), $a['tone'], __('Tone', 'pms-chat-ai'));
        self::select('length', Catalog::lengths(), $a['length'], __('Answer length', 'pms-chat-ai'));
        self::select('position', Catalog::positions(), $a['position'], __('Chat button position', 'pms-chat-ai'));
        self::input('offset_side', (string) $a['offset_side'], __('Distance from the side (px)', 'pms-chat-ai'), __('0–200. Move the chat button away from other buttons, such as “back to top”.', 'pms-chat-ai'), 'number');
        self::input('offset_bottom', (string) $a['offset_bottom'], __('Distance from the bottom (px)', 'pms-chat-ai'), __('0–200.', 'pms-chat-ai'), 'number');
        self::input('color', $a['color'], __('Main colour', 'pms-chat-ai'), __('Format #RRGGBB. The text colour on it is chosen automatically for good contrast.', 'pms-chat-ai'), 'text', 7);
        self::select('font', Catalog::fonts(), $a['font'], __('Font', 'pms-chat-ai'));
        self::select('corners', Catalog::corners(), $a['corners'], __('Rounded corners', 'pms-chat-ai'));
        self::select('theme', Catalog::themes(), $a['theme'], __('Style', 'pms-chat-ai'));
        echo '</div>';
        self::toggle('shadow', (bool) $a['shadow'], __('Shadow under the chat button and window', 'pms-chat-ai'));
        echo '<div class="pmcai-grid">';
        self::select('entrance', Catalog::entrances(), (string) $a['entrance'], __('Chat button entrance', 'pms-chat-ai'), __('Played once when a page opens. Visitors who prefer less motion see no animation.', 'pms-chat-ai'));
        echo '</div>';
        self::toggle('teaser', (bool) $a['teaser'], __('Show a short message next to the chat button', 'pms-chat-ai'), false, __('Appears once the page has loaded and the button can be seen. It also disappears when the chat is opened.', 'pms-chat-ai'));
        echo '<div class="pmcai-grid">';
        echo '<label class="pmcai-field"><span>' . esc_html__('Message text', 'pms-chat-ai') . '</span><textarea name="teaser_text" rows="3">' . esc_textarea((string) $a['teaser_text']) . '</textarea><small>' . esc_html__('Up to 5 messages, one per line, each up to 80 characters, in the chat language. With several, the next one is shown each time. Leave empty for “How can we help you?”.', 'pms-chat-ai') . '</small></label>';
        echo '</div><div class="pmcai-grid">';
        self::select('teaser_hide', Catalog::teaser_times(), (string) (int) ($a['teaser_hide'] ?? 6), __('How long the message stays', 'pms-chat-ai'));
        self::select('teaser_times', Catalog::teaser_counts(), (string) (int) ($a['teaser_times'] ?? 2), __('On other pages', 'pms-chat-ai'));
        echo '</div>';
        self::toggle('teaser_home', !empty($a['teaser_home']), __('Show it every time on the home page', 'pms-chat-ai'), false, __('Even when the visitor closed it before or it disappeared by itself.', 'pms-chat-ai'));
        echo '<div class="pmcai-grid">';
        echo '</div>';
        echo '<div class="pmcai-grid">';
        self::input('layer', (string) $a['layer'], __('Layer (z-index)', 'pms-chat-ai'), __('Decides what stays on top when parts of the page overlap: a higher number sits above a lower one. If the chat button shows on top of your opened menu or pop-ups, lower it (for example to 999). If the button hides behind other elements, raise it. The open chat window always comes to the front. Default 99990.', 'pms-chat-ai'), 'number');
        echo '</div>';
        echo '<fieldset class="pmcai-fieldset"><legend>' . esc_html__('Where the chat is shown', 'pms-chat-ai') . '</legend><div class="pmcai-checks">';
        foreach (Catalog::places() as $id => $label) self::check('places[]', $id, in_array($id, $a['places'], true), $label);
        echo '</div></fieldset>';
        self::radios('schedule', array('always' => __('Always (24/7)', 'pms-chat-ai'), 'hours' => __('Only during the hours below', 'pms-chat-ai')), $a['schedule'], __('Chat availability', 'pms-chat-ai'));
        self::hours('chat_hours', $a['chat_hours'], __('Chat hours', 'pms-chat-ai'));
        self::hours('support_hours', $a['support_hours'], __('Your team’s working hours (the advisor uses them when talking about contact)', 'pms-chat-ai'));
        $locked = Settings::branding_locked();
        self::toggle('show_branding', (bool) $a['show_branding'], __('Show “Powered by PMS” in the chat window', 'pms-chat-ai'), $locked,
            $locked
                ? __('The free package from PMScripts.com always shows the PMS credit. The WordPress.org version and PMS Chat AI Pro let you turn it off.', 'pms-chat-ai')
                : __('Optional. The chat works the same way with the credit turned off.', 'pms-chat-ai'));
    }

    private static function sanitize_appearance(array $s) {
        $a = $s['appearance'];
        $color = sanitize_hex_color(Request::text('color', 7));
        if (!is_string($color) || strlen($color) !== 7) return new \WP_Error('color', self::error_message('color'));
        $greeting = Request::key('greeting');
        if (!isset(Catalog::greetings()[$greeting])) $greeting = $a['greeting'];
        $greeting_custom = Request::text('greeting_custom', 200);
        if ($greeting === 'custom' && $greeting_custom === '') return new \WP_Error('greeting_custom', self::error_message('greeting_custom'));
        $suggestions = array();
        $raw = $_POST['suggestions'] ?? array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce checked by the caller; type-checked, unslashed and sanitized below.
        foreach (is_array($raw) ? array_slice($raw, 0, 4) : array() as $item) {
            $item = is_string($item) ? trim(mb_substr(sanitize_text_field(wp_unslash($item)), 0, 60)) : '';
            if ($item !== '') $suggestions[] = $item;
        }
        $places = Request::choices('places', array_keys(Catalog::places()));
        if (!$places) return new \WP_Error('places_empty', self::error_message('places_empty'));
        $chat_hours = self::sanitize_hours('chat_hours');
        $support_hours = self::sanitize_hours('support_hours');
        if ($chat_hours === null || $support_hours === null) return new \WP_Error('hours', self::error_message('hours'));
        $pick = static function (string $name, array $options, string $fallback): string {
            $value = Request::key($name);
            return isset($options[$value]) ? $value : $fallback;
        };
        return array(
            'advisor_name' => Request::text('advisor_name', 40),
            'greeting' => $greeting,
            'greeting_custom' => $greeting_custom,
            'suggestions' => $suggestions,
            'tone' => $pick('tone', Catalog::tones(), $a['tone']),
            'length' => $pick('length', Catalog::lengths(), $a['length']),
            'schedule' => $pick('schedule', array('always' => 1, 'hours' => 1), $a['schedule']),
            'chat_hours' => $chat_hours,
            'support_hours' => $support_hours,
            'places' => $places,
            'color' => strtolower($color),
            'position' => $pick('position', Catalog::positions(), $a['position']),
            'offset_side' => max(0, min(200, Request::int('offset_side') ?? (int) $a['offset_side'])),
            'offset_bottom' => max(0, min(200, Request::int('offset_bottom') ?? (int) $a['offset_bottom'])),
            'font' => $pick('font', Catalog::fonts(), $a['font']),
            'corners' => $pick('corners', Catalog::corners(), $a['corners']),
            'theme' => $pick('theme', Catalog::themes(), $a['theme']),
            'shadow' => Request::flag('shadow'),
            'layer' => max(1, min(2147483000, Request::int('layer') ?? (int) $a['layer'])),
            'entrance' => $pick('entrance', Catalog::entrances(), (string) ($a['entrance'] ?? 'none')),
            'teaser' => Request::flag('teaser'),
            'teaser_text' => Request::lines('teaser_text', 5, 80),
            'teaser_home' => Request::flag('teaser_home'),
            'teaser_times' => (int) $pick('teaser_times', Catalog::teaser_counts(), (string) (int) ($a['teaser_times'] ?? 2)),
            'teaser_hide' => (int) $pick('teaser_hide', Catalog::teaser_times(), (string) (int) ($a['teaser_hide'] ?? 6)),
            'show_branding' => Settings::branding_locked() ? (bool) Settings::stored()['appearance']['show_branding'] : Request::flag('show_branding'),
        );
    }

    private static function sanitize_hours(string $name): ?array {
        $raw = $_POST[$name] ?? array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce checked by the caller; type-checked, unslashed and sanitized below.
        if (!is_array($raw)) return null;
        $hours = array();
        foreach (array_keys(Catalog::days()) as $day) {
            $row = isset($raw[$day]) && is_array($raw[$day]) ? $raw[$day] : array();
            $from = is_string($row['from'] ?? null) ? trim(wp_unslash($row['from'])) : '';
            $to = is_string($row['to'] ?? null) ? trim(wp_unslash($row['to'])) : '';
            $open = is_string($row['open'] ?? null) && $row['open'] === '1';
            $valid = static function (string $time): bool {
                return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time);
            };
            if (!$valid($from) || !$valid($to) || ($open && strcmp($from, $to) >= 0)) return null;
            $hours[$day] = array('open' => $open, 'from' => $from, 'to' => $to);
        }
        return $hours;
    }

    private static function render_contact(array $s): void {
        $c = $s['contact'];
        self::radios('offer', Catalog::contact_offers(), $c['offer'], __('Offer contact with your team', 'pms-chat-ai'));
        echo '<fieldset class="pmcai-fieldset"><legend>' . esc_html__('Details a visitor may leave (always optional)', 'pms-chat-ai') . '</legend><div class="pmcai-checks">';
        foreach (Catalog::contact_fields() as $id => $label) self::check('fields[]', $id, in_array($id, $c['fields'], true), $label);
        echo '</div></fieldset><div class="pmcai-grid">';
        self::input('notify_email', $c['notify_email'], __('Send new contact requests to', 'pms-chat-ai'), __('Email address of your team.', 'pms-chat-ai'), 'email', 200);
        echo '</div>';
        echo '<p class="pmcai-muted">' . esc_html__('Visitors can always chat without leaving any contact details.', 'pms-chat-ai') . '</p>';
    }

    private static function sanitize_contact(array $s) {
        $offer = Request::key('offer');
        if (!isset(Catalog::contact_offers()[$offer])) $offer = $s['contact']['offer'];
        $fields = Request::choices('fields', array_keys(Catalog::contact_fields()));
        $email = sanitize_email(Request::text('notify_email', 200));
        if ($offer !== 'never') {
            if (!in_array('email', $fields, true) && !in_array('phone', $fields, true)) return new \WP_Error('contact_fields', self::error_message('contact_fields'));
            if (!is_email($email)) return new \WP_Error('notify_email', self::error_message('notify_email'));
        }
        return array('offer' => $offer, 'fields' => $fields, 'notify_email' => is_email($email) ? $email : '');
    }

    private static function render_reports(array $s): void {
        $r = $s['reports'];
        self::toggle('weekly', !empty($r['weekly']), __('Send a weekly email with questions your site doesn’t answer yet', 'pms-chat-ai'), false, __('Off by default. Every Monday you get the questions the advisor could not answer from your pages, grouped and counted, with links to the conversations. Sent only when there is something to report; visitor emails and phone numbers are removed.', 'pms-chat-ai'));
        echo '<div class="pmcai-grid">';
        self::input('report_email', (string) $r['email'], __('Send the report to', 'pms-chat-ai'), __('Leave empty to use the address for contact requests.', 'pms-chat-ai'), 'email', 200);
        echo '</div>';
    }

    private static function sanitize_reports(array $s) {
        $email = sanitize_email(Request::text('report_email', 200));
        if (Request::text('report_email', 200) !== '' && !is_email($email)) return new \WP_Error('report_email', self::error_message('report_email'));
        return array('weekly' => Request::flag('weekly'), 'email' => is_email($email) ? $email : '');
    }

    private static function render_limits(array $s): void {
        $l = $s['limits'];
        echo '<h4>' . esc_html__('History', 'pms-chat-ai') . '</h4><div class="pmcai-grid">';
        self::select('retention_days', Catalog::retention(), (string) $l['retention_days'], __('Delete conversations after', 'pms-chat-ai'));
        self::select('history_capability', Catalog::history_capabilities(), $l['history_capability'], __('Who can read conversations', 'pms-chat-ai'));
        echo '</div><h4>' . esc_html__('Limits', 'pms-chat-ai') . '</h4><div class="pmcai-grid">';
        self::input('messages_per_conversation', (string) $l['messages_per_conversation'], __('Messages per conversation', 'pms-chat-ai'), __('2–200 visitor messages.', 'pms-chat-ai'), 'number', 3);
        self::input('message_chars', (string) $l['message_chars'], __('Maximum message length (characters)', 'pms-chat-ai'), __('100–4000.', 'pms-chat-ai'), 'number', 4);
        self::input('visitor_per_minute', (string) $l['visitor_per_minute'], __('Messages per visitor per minute', 'pms-chat-ai'), __('1–60. Protects against abuse.', 'pms-chat-ai'), 'number', 2);
        self::input('conversation_cost', self::amount($l['conversation_cost']), __('Maximum cost of one conversation (USD)', 'pms-chat-ai'), __('Estimated from API usage.', 'pms-chat-ai'), 'text', 10);
        self::input('daily_cost', self::amount($l['daily_cost']), __('Daily cost limit (USD)', 'pms-chat-ai'), '', 'text', 10);
        self::input('monthly_cost', self::amount($l['monthly_cost']), __('Monthly cost limit (USD)', 'pms-chat-ai'), '', 'text', 10);
        self::select('on_limit', Catalog::on_limit(), $l['on_limit'], __('When a limit is reached', 'pms-chat-ai'));
        echo '</div>';
        echo '<div class="pmcai-callout"><p>' . esc_html__('Limits are enforced before every API request, also when many visitors write at the same time. They are estimates based on the provider’s token prices; your provider’s bill is final.', 'pms-chat-ai') . '</p></div>';
        echo '<h4>' . esc_html__('Estimated API balance (optional)', 'pms-chat-ai') . '</h4><p class="pmcai-muted">' . esc_html__('Providers do not share the account balance with plugins. Enter the balance shown in your provider account and the date; the plugin subtracts the estimated costs since then and warns you below the threshold. Leave the balance empty to turn this off.', 'pms-chat-ai') . '</p><div class="pmcai-grid">';
        self::input('balance', $l['balance'] > 0 ? self::amount($l['balance']) : '', __('Balance on that day (USD)', 'pms-chat-ai'), '', 'text', 10);
        self::input('balance_date', $l['balance_date'], __('Date of the balance', 'pms-chat-ai'), '', 'date', 10);
        self::input('balance_warning', self::amount($l['balance_warning']), __('Warn below (USD)', 'pms-chat-ai'), __('Shown in this panel and sent by email at most once a day.', 'pms-chat-ai'), 'text', 10);
        $remaining = Alerts::remaining($s);
        /* translators: %s: estimated remaining balance */
        if ($remaining !== null) echo '<p><span class="pmcai-chip">' . esc_html(sprintf(__('Estimated balance now: %s', 'pms-chat-ai'), Pricing::format(max(0, $remaining)))) . '</span></p>';
        echo '</div>';
        echo '<h4>' . esc_html__('Bot protection (Google reCAPTCHA v3)', 'pms-chat-ai') . '</h4>';
        self::toggle('captcha', (bool) $l['captcha'], __('Check with reCAPTCHA v3 that a person starts the conversation', 'pms-chat-ai'), false, __('Optional. Google’s script loads only after the visitor opens the chat. Create v3 keys for this domain in the reCAPTCHA admin console and mention reCAPTCHA in your privacy policy and cookie settings.', 'pms-chat-ai'));
        echo '<div class="pmcai-grid">';
        echo '<label class="pmcai-field"><span>' . esc_html__('Site key', 'pms-chat-ai') . '</span>';
        self::secret_field('captcha_site', (string) $l['captcha_site'], 100);
        echo '</label>';
        $hint = Secrets::hint('recaptcha');
        echo '<label class="pmcai-field"><span>' . esc_html__('Secret key', 'pms-chat-ai') . '</span>';
        self::secret_field('captcha_secret', '', 100);
        echo '<small>' . esc_html($hint !== ''
            /* translators: %s: last four characters of the saved secret */
            ? sprintf(__('A secret ending in …%s is saved. Leave empty to keep it.', 'pms-chat-ai'), $hint)
            : __('No secret saved yet.', 'pms-chat-ai')) . '</small></label>';
        self::select('captcha_threshold', array('0.3' => __('Lenient (0.3)', 'pms-chat-ai'), '0.5' => __('Balanced (0.5)', 'pms-chat-ai'), '0.7' => __('Strict (0.7)', 'pms-chat-ai')), self::amount((float) $l['captcha_threshold']), __('Minimum score', 'pms-chat-ai'));
        echo '</div><p class="pmcai-muted">' . wp_kses(self::link('https://www.google.com/recaptcha/admin', __('reCAPTCHA admin console', 'pms-chat-ai')), self::LINK) . '</p>';
        self::toggle('abuse_protection', (bool) $l['abuse_protection'], __('Warn about abuse and end the conversation after the third attempt', 'pms-chat-ai'), false, __('Attempts to trick the advisor and repeated spam count as abuse. After the third one the conversation ends and the visitor can start a new one after 30 minutes. Off-topic questions are only redirected.', 'pms-chat-ai'));
        self::toggle('delete_on_uninstall', (bool) $l['delete_on_uninstall'], __('Delete all PMS Chat AI data when the plugin is deleted', 'pms-chat-ai'), false, __('Deactivating the plugin never deletes data.', 'pms-chat-ai'));
    }

    private static function sanitize_limits(array $s) {
        $retention = Request::text('retention_days', 3);
        $capability = Request::key('history_capability');
        $on_limit = Request::key('on_limit');
        $messages = Request::int('messages_per_conversation');
        $chars = Request::int('message_chars');
        $per_minute = Request::int('visitor_per_minute');
        $conversation = Request::amount('conversation_cost');
        $daily = Request::amount('daily_cost');
        $monthly = Request::amount('monthly_cost');
        $captcha = Request::flag('captcha');
        $captcha_site = Request::text('captcha_site', 100);
        $captcha_secret = Request::secret('captcha_secret');
        $threshold = Request::text('captcha_threshold', 3);
        if ($captcha_site !== '' && !preg_match('/^[A-Za-z0-9_-]{20,100}$/D', $captcha_site)) return new \WP_Error('captcha_keys', self::error_message('captcha_keys'));
        if ($captcha_secret !== '' && !preg_match('/^[A-Za-z0-9_-]{20,100}$/D', $captcha_secret)) return new \WP_Error('captcha_keys', self::error_message('captcha_keys'));
        if ($captcha && ($captcha_site === '' || ($captcha_secret === '' && !Secrets::has_key('recaptcha')))) return new \WP_Error('captcha_keys', self::error_message('captcha_keys'));
        if ($captcha_secret !== '' && !Captcha::check_secret($captcha_secret)) return new \WP_Error('captcha_secret', self::error_message('captcha_secret'));
        $balance_raw = Request::text('balance', 12);
        $balance = $balance_raw === '' ? 0.0 : Request::amount('balance');
        $balance_date = Request::text('balance_date', 10);
        $warning = Request::amount('balance_warning');
        if ($balance === null || $warning === null || ($balance > 0 && !self::valid_date($balance_date))) {
            return new \WP_Error('balance', self::error_message('balance'));
        }
        $in = static function ($value, $min, $max): bool {
            return $value !== null && $value >= $min && $value <= $max;
        };
        if (!isset(Catalog::retention()[$retention]) || !isset(Catalog::history_capabilities()[$capability]) || !isset(Catalog::on_limit()[$on_limit])
            || !$in($messages, 2, 200) || !$in($chars, 100, 4000) || !$in($per_minute, 1, 60)
            || !$in($conversation, 0.001, 100) || !$in($daily, 0.01, 10000) || !$in($monthly, 0.01, 100000) || $monthly < $daily) {
            return new \WP_Error('limits', self::error_message('limits'));
        }
        return array(
            'retention_days' => (int) $retention,
            'history_capability' => $capability,
            'messages_per_conversation' => $messages,
            'message_chars' => $chars,
            'conversation_cost' => $conversation,
            'daily_cost' => $daily,
            'monthly_cost' => $monthly,
            'visitor_per_minute' => $per_minute,
            'on_limit' => $on_limit,
            'balance' => $balance,
            'balance_date' => $balance > 0 ? $balance_date : '',
            'balance_warning' => $warning,
            'delete_on_uninstall' => Request::flag('delete_on_uninstall'),
            'abuse_protection' => Request::flag('abuse_protection'),
            'captcha' => $captcha,
            'captcha_site' => $captcha_site,
            'captcha_threshold' => in_array($threshold, array('0.3', '0.5', '0.7'), true) ? (float) $threshold : 0.5,
        );
    }

    private static function render_activation(array $s): void {
        $provider = Catalog::provider($s['ai']['provider']);
        $rows = array(
            __('Provider and model', 'pms-chat-ai') => $provider['label'] . ' · ' . ($provider['models'][$s['ai']['model']] ?? $s['ai']['model']),
            __('Connection', 'pms-chat-ai') => Settings::connection_verified($s) ? __('Tested', 'pms-chat-ai') : __('Not tested', 'pms-chat-ai'),
            __('Role', 'pms-chat-ai') => Catalog::roles()[$s['role']['role']] ?? '',
            __('Knowledge pages', 'pms-chat-ai') => ($s['knowledge']['source'] ?? 'auto') === 'auto' ? __('Whole website, automatically', 'pms-chat-ai') : (string) count($s['knowledge']['pages']),
            __('Product catalog', 'pms-chat-ai') => self::woocommerce_active() ? ($s['knowledge']['catalog'] ? __('Used', 'pms-chat-ai') : __('Not used', 'pms-chat-ai')) : __('WooCommerce not active', 'pms-chat-ai'),
            __('Allowed topics', 'pms-chat-ai') => implode(', ', array_intersect_key(Catalog::topics(), array_flip($s['topics']['allowed']))),
            __('Chat language', 'pms-chat-ai') => Catalog::languages()[$s['language']['chat']] ?? '',
            __('Weekly report', 'pms-chat-ai') => !empty($s['reports']['weekly']) ? __('On', 'pms-chat-ai') : __('Off', 'pms-chat-ai'),
            /* translators: 1: daily limit, 2: monthly limit, both in USD */
            __('Cost limits', 'pms-chat-ai') => sprintf(__('%1$s USD per day, %2$s USD per month', 'pms-chat-ai'), self::amount($s['limits']['daily_cost']), self::amount($s['limits']['monthly_cost'])),
        );
        echo '<table class="widefat striped pmcai-summary"><tbody>';
        foreach ($rows as $label => $value) echo '<tr><th scope="row">' . esc_html($label) . '</th><td>' . esc_html($value) . '</td></tr>';
        echo '</tbody></table>';
        echo '<p class="pmcai-muted">' . esc_html__('Before going public, test the advisor privately. Only administrators see the private test.', 'pms-chat-ai') . '</p>';
        $verified = Settings::connection_verified($s);
        self::toggle('public', (bool) $s['activation']['public'], __('Show the chat to visitors', 'pms-chat-ai'), !$verified && !$s['activation']['public'],
            $verified ? __('You can turn the public chat off at any time.', 'pms-chat-ai') : self::error_message('public_requires_connection'));
    }

    private static function sanitize_activation(array $s) {
        $public = Request::flag('public');
        if ($public && !Settings::connection_verified($s)) return new \WP_Error('public_requires_connection', self::error_message('public_requires_connection'));
        return array('public' => $public);
    }

    private static function valid_date(string $date): bool {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m)) return false;
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && $date <= gmdate('Y-m-d');
    }

    private static function amount(float $value): string {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    const LINK = array('a' => array('href' => true, 'target' => true, 'rel' => true));

    private static function link(string $url, string $label = ''): string {
        return '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($label !== '' ? $label : preg_replace('#^https?://#', '', $url)) . '</a>';
    }

    /**
     * A masked key field with a Show button (shown by admin-fields.js). Saved secrets are never put back into the
     * page, so the button reveals only what the owner types; the site key is public and is shown with its value.
     */
    private static function secret_field(string $name, string $value, int $max): void {
        echo '<span class="pmcai-secret"><input type="password" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" maxlength="' . esc_attr((string) $max) . '" autocomplete="off" spellcheck="false">'
            . '<button type="button" class="pmcai-reveal" data-pmcai-reveal data-show="' . esc_attr__('Show', 'pms-chat-ai') . '" data-hide="' . esc_attr__('Hide', 'pms-chat-ai') . '" aria-pressed="false" hidden>' . esc_html__('Show', 'pms-chat-ai') . '</button></span>';
    }

    private static function input(string $name, string $value, string $label, string $help = '', string $type = 'text', int $max = 200): void {
        echo '<label class="pmcai-field"><span>' . esc_html($label) . '</span><input type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '"';
        if ($type !== 'number') echo ' maxlength="' . esc_attr((string) $max) . '"';
        echo '>';
        if ($help !== '') echo '<small>' . esc_html($help) . '</small>';
        echo '</label>';
    }

    private static function select(string $name, array $options, string $value, string $label, string $help = ''): void {
        echo '<label class="pmcai-field"><span>' . esc_html($label) . '</span><select name="' . esc_attr($name) . '">';
        foreach ($options as $key => $text) echo '<option value="' . esc_attr((string) $key) . '"' . selected($value, (string) $key, false) . '>' . esc_html($text) . '</option>';
        echo '</select>';
        if ($help !== '') echo '<small>' . esc_html($help) . '</small>';
        echo '</label>';
    }

    private static function radios(string $name, array $options, string $value, string $legend): void {
        echo '<fieldset class="pmcai-fieldset"><legend>' . esc_html($legend) . '</legend><div class="pmcai-choices">';
        foreach ($options as $key => $text) {
            echo '<label class="pmcai-choice"><input type="radio" name="' . esc_attr($name) . '" value="' . esc_attr((string) $key) . '"' . checked($value, (string) $key, false) . '> <span>' . esc_html($text) . '</span></label>';
        }
        echo '</div></fieldset>';
    }

    private static function check(string $name, string $value, bool $checked, string $label): void {
        echo '<label class="pmcai-choice"><input type="checkbox" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '"' . checked($checked, true, false) . '> <span>' . esc_html($label) . '</span></label>';
    }

    private static function toggle(string $name, bool $checked, string $label, bool $disabled = false, string $help = ''): void {
        echo '<label class="pmcai-toggle"><input type="checkbox" name="' . esc_attr($name) . '" value="1"' . checked($checked, true, false) . disabled($disabled, true, false) . '><span aria-hidden="true"></span> ' . esc_html($label) . '</label>';
        if ($help !== '') echo '<p class="pmcai-help">' . esc_html($help) . '</p>';
    }

    private static function hours(string $name, array $hours, string $legend): void {
        echo '<details class="pmcai-disclosure"><summary>' . esc_html($legend) . '</summary><div class="pmcai-disclosure-body">';
        echo '<fieldset class="pmcai-fieldset"><legend class="screen-reader-text">' . esc_html($legend) . '</legend><div class="pmcai-hours">';
        foreach (Catalog::days() as $day => $label) {
            $row = $hours[$day] ?? array('open' => false, 'from' => '09:00', 'to' => '17:00');
            $base = $name . '[' . $day . ']';
            echo '<div class="pmcai-hours__row"><label class="pmcai-choice"><input type="checkbox" name="' . esc_attr($base . '[open]') . '" value="1"' . checked(!empty($row['open']), true, false) . '> <span>' . esc_html($label) . '</span></label>';
            /* translators: %s: day of the week */
            echo '<input type="time" name="' . esc_attr($base . '[from]') . '" value="' . esc_attr($row['from']) . '" aria-label="' . esc_attr(sprintf(__('%s from', 'pms-chat-ai'), $label)) . '">';
            /* translators: %s: day of the week */
            echo '<input type="time" name="' . esc_attr($base . '[to]') . '" value="' . esc_attr($row['to']) . '" aria-label="' . esc_attr(sprintf(__('%s to', 'pms-chat-ai'), $label)) . '"></div>';
        }
        echo '</div></fieldset></div></details>';
    }
}
