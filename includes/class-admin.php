<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Admin {
    const PAGE = 'pms-chat-ai';
    const CAPABILITY = 'manage_options';

    private static $hook = '';

    public static function boot(): void {
        add_action('admin_menu', array(__CLASS__, 'menu'), 20);
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_filter('admin_body_class', array(__CLASS__, 'body_class'), PHP_INT_MAX);
        add_action('admin_post_pmcai_save', array(__CLASS__, 'save'));
        add_action('admin_post_pmcai_knowledge_sync', array(__CLASS__, 'sync'));
        add_action('admin_post_pmcai_reset_appearance', array(__CLASS__, 'reset_appearance'));
        TestChat::boot();
        History::boot();
    }

    /** Another plugin may append its class without a space and glue it to "pms-ui"; keep the classes apart. */
    public static function body_class($classes): string {
        if (Request::query_key('page') !== self::PAGE) return (string) $classes;
        return ' ' . trim((string) preg_replace('/\bpms-ui(?=\S)/', 'pms-ui ', (string) $classes)) . ' ';
    }

    public static function menu(): void {
        $capability = current_user_can(self::CAPABILITY) ? self::CAPABILITY : History::capability();
        self::$hook = (string) add_submenu_page(PMS_ADMIN_MENU_SLUG, 'PMS Chat AI', 'PMS Chat AI', $capability, self::PAGE, array(__CLASS__, 'page'));
    }

    public static function assets(string $hook): void {
        if ($hook !== self::$hook) return;
        wp_enqueue_style('pmcai-admin', plugins_url('assets/admin.css', PLUGIN_FILE), array(), VERSION);
        if (current_user_can(self::CAPABILITY)) wp_enqueue_script('pmcai-fields', plugins_url('assets/admin-fields.js', PLUGIN_FILE), array(), VERSION, true);
        if (Request::query_key('tab') === 'history') wp_enqueue_script('pmcai-history', plugins_url('assets/admin-history.js', PLUGIN_FILE), array(), VERSION, true);
        if (Request::query_key('tab') === 'appearance' && current_user_can(self::CAPABILITY)) {
            wp_enqueue_script('pmcai-widget', plugins_url('assets/widget.js', PLUGIN_FILE), array(), VERSION, true);
            wp_enqueue_script('pmcai-preview', plugins_url('assets/admin-preview.js', PLUGIN_FILE), array('pmcai-widget'), VERSION, true);
            wp_add_inline_script('pmcai-preview', 'window.pmcaiPreview=' . wp_json_encode(Frontend::config(Settings::get()), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
        }
    }

    public static function tabs(): array {
        $tabs = array(
            'overview' => array(__('Overview', 'pms-chat-ai'), array()),
            'setup' => array(__('Setup wizard', 'pms-chat-ai'), array()),
            'ai' => array(__('AI provider', 'pms-chat-ai'), array('ai')),
            'advisor' => array(__('Advisor', 'pms-chat-ai'), array('role', 'topics', 'sales')),
            'knowledge' => array(__('Knowledge', 'pms-chat-ai'), array('knowledge')),
            'appearance' => array(__('Appearance', 'pms-chat-ai'), array('language', 'appearance')),
            'contact' => array(__('Contact', 'pms-chat-ai'), array('contact', 'reports')),
            'limits' => array(__('History and budget', 'pms-chat-ai'), array('limits')),
            'activation' => array(__('Activation', 'pms-chat-ai'), array('activation')),
            'test' => array(__('Test chat', 'pms-chat-ai'), array()),
            'history' => array(__('History', 'pms-chat-ai'), array()),
            'stats' => array(__('Statistics', 'pms-chat-ai'), array()),
        );
        if (!Settings::pro_active()) $tabs['pro'] = array(__('PRO', 'pms-chat-ai'), array());
        $tabs = apply_filters('pmcai_admin_tabs', $tabs);
        if (!current_user_can(self::CAPABILITY)) $tabs = array_intersect_key($tabs, array_flip(array('history', 'stats')));
        return $tabs;
    }

    public static function url(string $tab, array $args = array()): string {
        return add_query_arg(array_merge(array('page' => self::PAGE, 'tab' => $tab), $args), admin_url('admin.php'));
    }

    public static function page(): void {
        if (!current_user_can(self::CAPABILITY) && !current_user_can(History::capability())) {
            wp_die(esc_html__('You are not allowed to manage PMS Chat AI.', 'pms-chat-ai'), '', array('response' => 403));
        }
        $s = Settings::get();
        $tabs = self::tabs();
        $tab = Request::query_key('tab');
        if (!isset($tabs[$tab])) $tab = !current_user_can(self::CAPABILITY) ? 'history' : (Setup::pending() ? 'setup' : 'overview');
        $public = (bool) $s['activation']['public'];
        echo '<div class="wrap pmcai-admin"><h1 class="screen-reader-text">PMS Chat AI</h1><hr class="wp-header-end">';
        echo '<header class="pmcai-admin__hero"><div><span class="pmcai-admin__mark"><img src="' . esc_url(plugins_url('assets/PMS_Logo.png', PLUGIN_FILE)) . '" alt="PMScripts"></span>';
        echo '<div><h2>PMS Chat AI</h2><p>' . esc_html__('An AI advisor that helps visitors choose products and answers questions about your business.', 'pms-chat-ai') . '</p></div></div>';
        echo '<span class="pmcai-chip ' . ($public ? 'is-good' : '') . '">' . esc_html($public ? __('Public chat on', 'pms-chat-ai') : __('Public chat off', 'pms-chat-ai')) . '</span></header>';
        echo '<div class="pmcai-admin__notices">';
        self::notices($tab);
        echo '</div><div class="pmcai-admin__layout"><nav class="pmcai-tabs" aria-label="' . esc_attr__('PMS Chat AI sections', 'pms-chat-ai') . '">';
        foreach ($tabs as $id => $definition) {
            echo '<a href="' . esc_url(self::url($id)) . '"' . ($id === $tab ? ' class="is-active" aria-current="page"' : '') . '>' . esc_html($definition[0]) . '</a>';
        }
        echo '</nav><main class="pmcai-panel">';
        if ($tab === 'overview') self::overview($s);
        elseif ($tab === 'setup') self::setup($s);
        elseif ($tab === 'pro') self::pro();
        elseif ($tab === 'test') TestChat::render($s);
        elseif ($tab === 'history') History::render($s);
        elseif ($tab === 'stats') Stats::render($s);
        elseif (has_action('pmcai_render_tab_' . $tab)) do_action('pmcai_render_tab_' . $tab, $s);
        else foreach ($tabs[$tab][1] as $section) self::section_card($section, $s, 'tab', $tab);
        echo '</main></div></div>';
    }

    private static function notices(string $tab): void {
        if (Request::query_key('saved') === '1') self::alert('success', __('Settings saved.', 'pms-chat-ai'));
        $error = Request::query_key('pmcai_error');
        if ($error === 'setup_changed') self::alert('error', __('The setup wizard was changed in another window. Reload the page and try again.', 'pms-chat-ai'));
        elseif (strpos($error, 'limit_') === 0) self::alert('error', TestChat::limit_message(substr($error, 6)));
        elseif (in_array($error, array('auth', 'billing', 'spend_limit', 'rate_limit', 'overloaded', 'timeout', 'network', 'server', 'model', 'bad_request', 'refusal', 'empty', 'no_key'), true)) self::alert('error', Provider::error_message($error));
        elseif ($error !== '') self::alert('error', Sections::error_message($error));
        if (Request::query_key('pmcai_synced') === '1') self::alert('success', __('Learning started. Pages are read in the background; the list below shows the progress.', 'pms-chat-ai'));
        if (Request::query_key('pmcai_report') === 'sent') self::alert('success', __('The report was sent.', 'pms-chat-ai'));
        if (Request::query_key('pmcai_report') === 'empty') self::alert('info', __('Nothing to report: no unanswered questions in the last 7 days, so no email was sent.', 'pms-chat-ai'));
        if (Request::query_key('pmcai_test') === 'ok') self::alert('success', __('Connection works. The public chat can now be turned on in the Activation step.', 'pms-chat-ai'));
        $deleted = absint(Request::query_key('pmcai_deleted'));
        if ($deleted > 0) self::alert('success', sprintf(
            /* translators: %d: number of conversations */
            _n('%d conversation was deleted.', '%d conversations were deleted.', $deleted, 'pms-chat-ai'),
            $deleted
        ));
        if (!current_user_can(self::CAPABILITY)) return;
        if ($tab !== 'setup' && Setup::pending()) {
            echo '<div class="pmcai-alert pmcai-alert--info"><p>' . esc_html__('Setup is not finished yet.', 'pms-chat-ai') . ' <a href="' . esc_url(self::url('setup')) . '">' . esc_html__('Continue setup', 'pms-chat-ai') . '</a></p></div>';
        }
        foreach (Alerts::notices(Settings::get()) as $alert) {
            echo '<div class="pmcai-alert pmcai-alert--warning" role="alert"><p>' . esc_html($alert[0]);
            if ($alert[1] !== '') echo ' <a href="' . esc_url($alert[1]) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Open billing', 'pms-chat-ai') . '</a>';
            echo '</p></div>';
        }
        if (!Secrets::available()) {
            self::alert('warning', Sections::error_message('key_storage'));
        }
        do_action('pmcai_admin_notices');
    }

    private static function alert(string $type, string $message): void {
        echo '<div class="pmcai-alert pmcai-alert--' . esc_attr($type) . '" role="' . ($type === 'error' ? 'alert' : 'status') . '"><p>' . esc_html($message) . '</p></div>';
    }

    private static function title(string $title, string $intro): void {
        echo '<div class="pmcai-page-title"><div><h2>' . esc_html($title) . '</h2><p>' . esc_html($intro) . '</p></div></div>';
    }

    private static function overview(array $s): void {
        self::title(__('Overview', 'pms-chat-ai'), __('Current state of your chat advisor.', 'pms-chat-ai'));
        $provider = Catalog::provider($s['ai']['provider']);
        $metrics = array(
            array(Settings::connection_verified($s) ? __('Tested', 'pms-chat-ai') : __('Not tested', 'pms-chat-ai'), $provider['label']),
            array($s['activation']['public'] ? __('On', 'pms-chat-ai') : __('Off', 'pms-chat-ai'), __('Public chat', 'pms-chat-ai')),
            array(Pricing::format(Budget::spent(Budget::periods()['day'])), __('Estimated cost today (UTC)', 'pms-chat-ai')),
            array(Pricing::format(Budget::spent(Budget::periods()['month'])), __('Estimated cost this month (UTC)', 'pms-chat-ai')),
            array((string) count(array_filter(Knowledge::status()['pages'], static function ($row) { return (int) $row['chunks'] > 0; })), __('Knowledge pages', 'pms-chat-ai')),
        );
        echo '<div class="pmcai-metrics">';
        foreach ($metrics as $metric) echo '<article><strong>' . esc_html($metric[0]) . '</strong><span>' . esc_html($metric[1]) . '</span></article>';
        echo '</div><section class="pmcai-card"><h3>' . esc_html__('Configuration', 'pms-chat-ai') . '</h3><ul class="pmcai-checklist">';
        $done = array(
            __('AI provider connected and tested', 'pms-chat-ai') => Settings::connection_verified($s),
            __('Knowledge sources chosen', 'pms-chat-ai') => Knowledge::enabled($s) || (Sections::woocommerce_active() && $s['knowledge']['catalog']),
            __('Setup wizard finished', 'pms-chat-ai') => Setup::state()['complete'],
            __('Public chat turned on', 'pms-chat-ai') => (bool) $s['activation']['public'],
        );
        foreach ($done as $label => $ok) echo '<li class="' . ($ok ? 'is-done' : '') . '">' . esc_html($label) . '</li>';
        echo '</ul><p class="pmcai-muted">' . esc_html(Sections::woocommerce_active()
            ? __('WooCommerce detected: product recommendations can use your catalog.', 'pms-chat-ai')
            : __('WooCommerce not detected: the advisor works with your pages only.', 'pms-chat-ai')) . '</p>';
        echo '<div class="pmcai-actions"><a class="button button-primary" href="' . esc_url(self::url('setup')) . '">' . esc_html__('Open setup wizard', 'pms-chat-ai') . '</a></div></section>';
    }

    private static function setup(array $s): void {
        $state = Setup::state();
        $sections = Sections::all();
        $steps = Setup::steps();
        self::title(__('Setup wizard', 'pms-chat-ai'), sprintf(
            /* translators: %d: number of steps */
            __('%d short steps. Every step is saved, so you can stop and continue later.', 'pms-chat-ai'),
            count($steps)
        ));
        if ($state['paused'] || $state['complete']) {
            echo '<section class="pmcai-card"><p>' . esc_html($state['complete']
                ? __('Setup is finished. You can change every choice in the other tabs or walk through the wizard again.', 'pms-chat-ai')
                : __('Setup is paused.', 'pms-chat-ai')) . '</p>';
            self::wizard_form($state, '', $s, array('resume' => $state['complete'] ? __('Run the wizard again', 'pms-chat-ai') : __('Continue setup', 'pms-chat-ai')));
            echo '</section>';
            return;
        }
        $section = $steps[$state['step']];
        echo '<ol class="pmcai-setup-steps" aria-label="' . esc_attr__('Setup progress', 'pms-chat-ai') . '">';
        foreach ($steps as $i => $id) echo '<li' . ($i === $state['step'] ? ' aria-current="step"' : '') . '>' . esc_html($sections[$id][0]) . '</li>';
        echo '</ol><section class="pmcai-card pmcai-setup">';
        /* translators: 1: step number, 2: number of steps, 3: step title */
        echo '<h3>' . esc_html(sprintf(__('Step %1$d of %2$d: %3$s', 'pms-chat-ai'), $state['step'] + 1, count($steps), $sections[$section][0])) . '</h3>';
        echo '<p>' . esc_html($sections[$section][1]) . '</p>';
        $actions = array();
        if ($state['step'] > 0) $actions['back'] = __('Back', 'pms-chat-ai');
        $actions[$state['step'] === count($steps) - 1 ? 'finish' : 'next'] = $state['step'] === count($steps) - 1 ? __('Save and finish', 'pms-chat-ai') : __('Save and continue', 'pms-chat-ai');
        $actions['pause'] = __('Finish later', 'pms-chat-ai');
        self::wizard_form($state, $section, $s, $actions);
        if ($section === 'ai') TestChat::connection_form('setup');
        echo '</section>';
    }

    private static function wizard_form(array $state, string $section, array $s, array $actions): void {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="pmcai-form">';
        wp_nonce_field('pmcai_save_' . ($section !== '' ? $section : 'setup'));
        echo '<input type="hidden" name="action" value="pmcai_save"><input type="hidden" name="context" value="setup">';
        echo '<input type="hidden" name="section" value="' . esc_attr($section !== '' ? $section : 'setup') . '">';
        echo '<input type="hidden" name="revision" value="' . esc_attr((string) $s['revision']) . '">';
        echo '<input type="hidden" name="setup_revision" value="' . esc_attr((string) $state['revision']) . '">';
        if ($section !== '') Sections::render($section, $s);
        echo '<div class="pmcai-actions">';
        foreach ($actions as $action => $label) {
            $primary = in_array($action, array('next', 'finish', 'resume'), true);
            echo '<button type="submit" class="button' . ($primary ? ' button-primary' : '') . '" name="setup_action" value="' . esc_attr($action) . '"' . ($primary ? '' : ' formnovalidate') . '>' . esc_html($label) . '</button>';
        }
        echo '</div></form>';
    }

    private static function section_card(string $section, array $s, string $context, string $tab): void {
        $sections = Sections::all();
        if (!isset($sections[$section])) return;
        echo '<section class="pmcai-card" id="pmcai-' . esc_attr($section) . '"><h3>' . esc_html($sections[$section][0]) . '</h3><p>' . esc_html($sections[$section][1]) . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="pmcai-form">';
        wp_nonce_field('pmcai_save_' . $section);
        echo '<input type="hidden" name="action" value="pmcai_save"><input type="hidden" name="context" value="' . esc_attr($context) . '">';
        echo '<input type="hidden" name="tab" value="' . esc_attr($tab) . '"><input type="hidden" name="section" value="' . esc_attr($section) . '">';
        echo '<input type="hidden" name="revision" value="' . esc_attr((string) $s['revision']) . '">';
        Sections::render($section, $s);
        echo '<div class="pmcai-actions"><button type="submit" class="button button-primary">' . esc_html__('Save', 'pms-chat-ai') . '</button></div></form>';
        if ($section === 'ai') TestChat::connection_form($tab);
        if ($section === 'knowledge') self::knowledge_status($s);
        if ($section === 'appearance') self::preview($s);
        if ($section === 'reports') self::report_now();
        echo '</section>';
    }

    private static function preview(array $s): void {
        echo '<h4>' . esc_html__('Preview', 'pms-chat-ai') . '</h4><div class="pmcai-actions pmcai-devices">';
        echo '<button type="button" class="button" data-pmcai-device="desktop" aria-pressed="true">' . esc_html__('Computer', 'pms-chat-ai') . '</button>';
        echo '<button type="button" class="button" data-pmcai-device="mobile" aria-pressed="false">' . esc_html__('Phone', 'pms-chat-ai') . '</button></div>';
        echo '<div class="pmcai-preview" data-pmcai-preview><p class="pmcai-muted">' . esc_html__('The preview updates while you change the fields above. Save to apply the changes on your website.', 'pms-chat-ai') . '</p></div>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="pmcai-inline-form">';
        wp_nonce_field('pmcai_reset_appearance');
        echo '<input type="hidden" name="action" value="pmcai_reset_appearance"><button type="submit" class="button">' . esc_html__('Restore default appearance', 'pms-chat-ai') . '</button></form>';
    }

    private static function report_now(): void {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="pmcai-inline-form">';
        wp_nonce_field('pmcai_report_now');
        echo '<input type="hidden" name="action" value="pmcai_report_now"><button type="submit" class="button">' . esc_html__('Send the report for the last 7 days now', 'pms-chat-ai') . '</button></form>';
    }

    public static function reset_appearance(): void {
        if (!current_user_can(self::CAPABILITY)) wp_die(esc_html__('You are not allowed to manage PMS Chat AI.', 'pms-chat-ai'), '', array('response' => 403));
        check_admin_referer('pmcai_reset_appearance');
        $stored = Settings::stored();
        $defaults = Settings::defaults()['appearance'];
        $appearance = $stored['appearance'];
        foreach (array('advisor_name', 'greeting', 'greeting_custom', 'tone', 'length', 'color', 'position', 'offset_side', 'offset_bottom', 'font', 'corners', 'theme', 'shadow') as $key) $appearance[$key] = $defaults[$key];
        Settings::save_section('appearance', $appearance, (int) $stored['revision']);
        self::redirect(self::url('appearance'), array('saved' => '1'));
    }

    private static function knowledge_status(array $s): void {
        $status = Knowledge::status();
        echo '<h4>' . esc_html__('What the advisor has learned', 'pms-chat-ai') . '</h4>';
        if (!Knowledge::enabled($s)) {
            echo '<p class="pmcai-muted">' . esc_html__('No pages selected yet.', 'pms-chat-ai') . '</p>';
        } else {
            $learned = array_filter($status['pages'], static function ($row) { return (int) $row['chunks'] > 0; });
            $pending = Knowledge::pending();
            $map = Knowledge::site_map();
            $forms = array_filter($map['pages'], static function ($page) { return !empty($page['forms']); });
            echo '<p>' . esc_html(sprintf(
                /* translators: 1: learned pages, 2: pages with forms, 3: menu links */
                __('%1$d pages learned, %2$d with forms, %3$d main-menu links.', 'pms-chat-ai'),
                count($learned),
                count($forms),
                count($map['menu'])
            ));
            if ($pending > 0) echo ' ' . esc_html(sprintf(
                /* translators: %d: number of pages */
                _n('%d page is still being read in the background.', '%d pages are still being read in the background.', $pending, 'pms-chat-ai'),
                $pending
            ));
            echo '</p>';
            $labels = array('quote' => __('Quote form', 'pms-chat-ai'), 'booking' => __('Booking', 'pms-chat-ai'), 'contact' => __('Contact form', 'pms-chat-ai'), 'newsletter' => __('Newsletter', 'pms-chat-ai'));
            $rows = array();
            foreach ($status['pages'] as $id => $row) {
                $page = $map['pages'][$id] ?? null;
                $title = $page['title'] ?? (get_the_title((int) $id) ?: '#' . (int) $id);
                if ($row['error'] === 'empty') $state = __('No text found on this page', 'pms-chat-ai');
                elseif ($row['error'] === 'not_public') $state = __('Skipped: the page is not public', 'pms-chat-ai');
                /* translators: 1: number of text fragments, 2: date and time */
                else $state = sprintf(__('%1$d fragments, %2$s', 'pms-chat-ai'), (int) $row['chunks'], wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $row['at']));
                $found = array_values(array_intersect_key($labels, array_flip($page['forms'] ?? array())));
                if ($found) $state .= ' · ' . implode(', ', $found);
                $rows[] = array(!empty($page['forms']) ? 0 : ($row['error'] !== '' ? 1 : 2), $title, $state);
            }
            usort($rows, static function ($a, $b) { return $a[0] <=> $b[0] ?: strcasecmp($a[1], $b[1]); });
            if ($rows) {
                echo '<details class="pmcai-disclosure"><summary>' . esc_html__('Learned pages', 'pms-chat-ai') . '</summary><div class="pmcai-disclosure-body"><table class="widefat striped pmcai-summary"><tbody>';
                foreach ($rows as $row) echo '<tr><th scope="row">' . esc_html($row[1]) . '</th><td>' . esc_html($row[2]) . '</td></tr>';
                echo '</tbody></table></div></details>';
            }
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="pmcai-inline-form">';
        wp_nonce_field('pmcai_knowledge_sync');
        echo '<input type="hidden" name="action" value="pmcai_knowledge_sync"><button type="submit" class="button">' . esc_html__('Learn the website again', 'pms-chat-ai') . '</button>';
        echo '<span class="pmcai-muted">' . esc_html__('Pages are re-read automatically when you edit them and once a week.', 'pms-chat-ai') . '</span></form>';
    }

    private static function pro(): void {
        self::title(__('PMS Chat AI Pro', 'pms-chat-ai'), __('An optional add-on for shops that want more sales features. Everything in this plugin keeps working without it.', 'pms-chat-ai'));
        $features = array(
            __('Matching add-ons, sets and higher-priced alternatives within the visitor’s budget', 'pms-chat-ai'),
            __('Category priorities, exclusions and hand-picked sets', 'pms-chat-ai'),
            __('Conversation filters, statuses, notes and export', 'pms-chat-ai'),
            __('Optional summaries for your team on WhatsApp', 'pms-chat-ai'),
            __('Product, contact and sales statistics', 'pms-chat-ai'),
            __('Multiple chat languages and additional chat templates', 'pms-chat-ai'),
        );
        echo '<section class="pmcai-card"><ul class="pmcai-list">';
        foreach ($features as $feature) echo '<li>' . esc_html($feature) . '</li>';
        echo '</ul><div class="pmcai-actions"><a class="button button-primary" href="' . esc_url('https://pmscripts.com/chat-ai/') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('About PMS Chat AI Pro', 'pms-chat-ai') . '</a>';
        if (class_exists('PMLicenseManager\\Plugin')) echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=pm-licenses')) . '">' . esc_html__('Licences', 'pms-chat-ai') . '</a>';
        echo '</div></section>';
    }

    public static function save(): void {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to manage PMS Chat AI.', 'pms-chat-ai'), '', array('response' => 403));
        }
        $section = Request::key('section');
        $known = $section === 'setup' || isset(Sections::all()[$section]);
        if (!$known) wp_die(esc_html(Sections::error_message('section')), '', array('response' => 400));
        check_admin_referer('pmcai_save_' . $section);
        $context = Request::key('context') === 'setup' ? 'setup' : 'tab';
        $tab = Request::key('tab');
        $back = $context === 'setup' ? self::url('setup') : self::url(isset(self::tabs()[$tab]) ? $tab : 'overview');
        $action = $context === 'setup' ? Request::key('setup_action') : 'save';

        if ($section !== 'setup' && in_array($action, array('save', 'next', 'finish'), true)) {
            $settings = Settings::get();
            $revision = Request::int('revision');
            if ($revision === null) $revision = -1;
            $values = Sections::sanitize($section, $settings);
            if (is_wp_error($values)) self::redirect($back, array('pmcai_error' => $values->get_error_code()));
            $saved = Settings::save_section($section, $values, $revision);
            if (is_wp_error($saved)) self::redirect($back, array('pmcai_error' => $saved->get_error_code()));
            if ($section === 'ai') self::store_key($values['provider']);
            if ($section === 'knowledge') Knowledge::sync_all();
            if ($section === 'limits' && Request::secret('captcha_secret') !== '') Secrets::store('recaptcha', Request::secret('captcha_secret'));
            if ($section === 'reports') Reports::schedule();
        }

        if ($context === 'setup') {
            $setup_revision = Request::int('setup_revision');
            if ($setup_revision === null || !Setup::navigate($action, $setup_revision)) {
                self::redirect($back, array('pmcai_error' => 'setup_changed'));
            }
        }
        self::redirect($back, array('saved' => '1'));
    }

    public static function sync(): void {
        if (!current_user_can(self::CAPABILITY)) wp_die(esc_html__('You are not allowed to manage PMS Chat AI.', 'pms-chat-ai'), '', array('response' => 403));
        check_admin_referer('pmcai_knowledge_sync');
        Knowledge::sync_all();
        self::redirect(self::url('knowledge'), array('pmcai_synced' => '1'));
    }

    private static function store_key(string $provider): void {
        if (Request::flag('forget_key')) {
            Secrets::forget($provider);
            return;
        }
        $key = Request::secret('api_key');
        if ($key !== '') Secrets::store($provider, $key);
    }

    private static function redirect(string $url, array $args): void {
        wp_safe_redirect(add_query_arg($args, $url));
        exit;
    }
}
