<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class History {
    const PER_PAGE = 10;

    public static function boot(): void {
        add_action('admin_post_pmcai_delete_conversation', array(__CLASS__, 'delete'));
        add_action('admin_post_pmcai_delete_conversations', array(__CLASS__, 'delete_many'));
    }

    public static function capability(): string {
        $capability = Settings::get()['limits']['history_capability'];
        return $capability === 'manage_woocommerce' && Sections::woocommerce_active() ? 'manage_woocommerce' : 'manage_options';
    }

    public static function render(array $s): void {
        $id = isset($_GET['conversation']) && is_string($_GET['conversation']) ? absint($_GET['conversation']) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- read-only view.
        if ($id > 0) {
            self::single($id, $s);
            return;
        }
        global $wpdb;
        $t = Schema::tables();
        $page = isset($_GET['paged']) && is_string($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1; // phpcs:ignore WordPress.Security.NonceVerification -- read-only view.
        $where = implode(' AND ', array_merge(array("c.mode = 'public'"), (array) apply_filters('pmcai_history_where', array())));
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t['conversations']} c WHERE {$where}"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- conditions are prepared by their providers.
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT c.*, (SELECT COUNT(*) FROM {$t['contacts']} k WHERE k.conversation_id = c.id) AS contacts FROM {$t['conversations']} c WHERE {$where} ORDER BY c.id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            self::PER_PAGE,
            ($page - 1) * self::PER_PAGE
        ), ARRAY_A);
        echo '<div class="pmcai-page-title"><div><h2>' . esc_html__('Conversations', 'pms-chat-ai') . '</h2><p>' . esc_html(sprintf(
            /* translators: %d: number of days */
            __('Conversations with visitors. They are deleted automatically after %d days.', 'pms-chat-ai'),
            (int) $s['limits']['retention_days']
        )) . '</p></div></div><section class="pmcai-card">';
        do_action('pmcai_history_toolbar', $s);
        if (!$rows) {
            echo '<p>' . esc_html__('No conversations yet.', 'pms-chat-ai') . '</p></section>';
            return;
        }
        $confirm = __('Delete the selected conversations? This cannot be undone.', 'pms-chat-ai');
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="pmcai-history" data-pmcai-confirm="' . esc_attr($confirm) . '">';
        wp_nonce_field('pmcai_delete_conversations');
        echo '<input type="hidden" name="action" value="pmcai_delete_conversations"><input type="hidden" name="paged" value="' . esc_attr((string) $page) . '">';
        echo '<div class="pmcai-table-scroll"><table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" class="pmcai-select-all" aria-label="' . esc_attr__('Select all conversations on this page', 'pms-chat-ai') . '"></td><th>' . esc_html__('Started', 'pms-chat-ai') . '</th><th>' . esc_html__('Messages', 'pms-chat-ai') . '</th><th>' . esc_html__('Contact', 'pms-chat-ai') . '</th><th>' . esc_html__('Estimated cost', 'pms-chat-ai') . '</th><th>' . esc_html__('Status', 'pms-chat-ai') . '</th>';
        $columns = (array) apply_filters('pmcai_history_columns', array());
        foreach ($columns as $label => $callback) echo '<th>' . esc_html($label) . '</th>';
        echo '<th></th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $started = self::date($row['started_at']);
            $badges = (int) $row['contacts'] > 0 ? array(__('Contact left', 'pms-chat-ai')) : array();
            $badges = (array) apply_filters('pmcai_history_badges', $badges, $row);
            echo '<tr' . ($badges ? ' class="pmcai-row-lead"' : '') . '><th scope="row" class="check-column"><input type="checkbox" name="conversations[]" value="' . esc_attr((string) (int) $row['id']) . '" aria-label="' . esc_attr(sprintf(
                /* translators: %s: date and time */
                __('Select the conversation from %s', 'pms-chat-ai'),
                $started
            )) . '"></th><td>' . esc_html($started) . '</td><td>' . esc_html((string) (int) $row['message_count']) . '</td><td>' . ($badges ? wp_kses(self::badges($badges), array('span' => array('class' => true))) : '—') . '</td><td>' . esc_html(Pricing::format((int) $row['cost_micro'])) . '</td><td>' . esc_html($row['status'] === 'open' ? __('Open', 'pms-chat-ai') : __('Ended', 'pms-chat-ai')) . '</td>';
            foreach ($columns as $callback) echo '<td>' . esc_html((string) call_user_func($callback, $row)) . '</td>';
            echo '<td class="pmcai-row-actions"><a class="button" href="' . esc_url(Admin::url('history', array('conversation' => (int) $row['id']))) . '">' . esc_html__('View', 'pms-chat-ai') . '</a><button type="submit" name="conversation" value="' . esc_attr((string) (int) $row['id']) . '" class="button button-link-delete" data-pmcai-confirm="' . esc_attr__('Delete this conversation? This cannot be undone.', 'pms-chat-ai') . '">' . esc_html__('Delete', 'pms-chat-ai') . '</button></td></tr>';
        }
        echo '</tbody></table></div><div class="pmcai-history__footer"><button type="submit" class="button button-link-delete pmcai-delete-selected" disabled>' . esc_html__('Delete selected', 'pms-chat-ai') . '</button>';
        self::pagination($page, $pages, $total);
        echo '</div></form></section>';
    }

    private static function badges(array $badges): string {
        return implode(' ', array_map(static function ($badge) { return '<span class="pmcai-badge">' . esc_html((string) $badge) . '</span>'; }, $badges));
    }

    /** A visitor message with an email address or a phone number. */
    public static function has_contact(string $text): bool {
        return (bool) preg_match('/[^\s@<>]+@[^\s@<>]+\.[a-z]{2,}/i', $text) || (bool) preg_match('/(?:\+|\b)\d(?:[\s().-]?\d){6,}/', $text);
    }

    private static function pagination(int $page, int $pages, int $total): void {
        $first = ($page - 1) * self::PER_PAGE + 1;
        echo '<div class="pmcai-pagination"><span class="pmcai-muted">' . esc_html(sprintf(
            /* translators: 1: first shown, 2: last shown, 3: total number of conversations */
            __('%1$d–%2$d of %3$d', 'pms-chat-ai'),
            $first,
            min($total, $first + self::PER_PAGE - 1),
            $total
        )) . '</span>';
        if ($pages > 1) {
            $links = paginate_links(array(
                'base' => add_query_arg('paged', '%#%', remove_query_arg(array('paged', 'pmcai_deleted', 'conversation'))),
                'format' => '',
                'current' => $page,
                'total' => $pages,
                'mid_size' => 1,
                'prev_text' => '‹<span class="screen-reader-text"> ' . esc_html__('Previous page', 'pms-chat-ai') . '</span>',
                'next_text' => '›<span class="screen-reader-text"> ' . esc_html__('Next page', 'pms-chat-ai') . '</span>',
            ));
            if (is_string($links)) echo '<nav class="pmcai-pagination__links" aria-label="' . esc_attr__('Conversation pages', 'pms-chat-ai') . '">' . wp_kses_post($links) . '</nav>';
        }
        echo '</div>';
    }

    private static function single(int $id, array $s): void {
        $conversation = Conversations::get($id);
        echo '<p><a href="' . esc_url(Admin::url('history')) . '">← ' . esc_html__('All conversations', 'pms-chat-ai') . '</a></p>';
        if (!$conversation || $conversation['mode'] !== 'public') {
            echo '<section class="pmcai-card"><p>' . esc_html__('This conversation no longer exists.', 'pms-chat-ai') . '</p></section>';
            return;
        }
        echo '<section class="pmcai-card"><h3>' . esc_html(self::date($conversation['started_at'])) . '</h3>';
        $facts = array(
            __('Messages', 'pms-chat-ai') => (string) (int) $conversation['message_count'],
            __('Estimated cost', 'pms-chat-ai') => Pricing::format((int) $conversation['cost_micro']),
            __('Status', 'pms-chat-ai') => $conversation['status'] === 'open' ? __('Open', 'pms-chat-ai') : __('Ended', 'pms-chat-ai'),
        );
        if (is_string($conversation['summary']) && $conversation['summary'] !== '') $facts[__('Summary', 'pms-chat-ai')] = $conversation['summary'];
        echo '<table class="widefat striped pmcai-summary"><tbody>';
        foreach ($facts as $label => $value) echo '<tr><th scope="row">' . esc_html($label) . '</th><td>' . esc_html($value) . '</td></tr>';
        foreach (Contacts::for_conversation($id) as $contact) {
            $details = array_filter(array($contact['name'], $contact['email'], $contact['phone']));
            echo '<tr><th scope="row">' . esc_html__('Contact left by the visitor', 'pms-chat-ai') . '</th><td>' . esc_html(implode(' · ', $details)) . ($contact['message'] !== '' ? '<br>' . nl2br(esc_html($contact['message'])) : '') . '</td></tr>';
        }
        echo '</tbody></table>';
        do_action('pmcai_history_detail', $id, $s);
        echo '<div class="pmcai-transcript">';
        foreach (Conversations::messages($id) as $row) {
            if ($row['role'] === 'user') {
                $lead = self::has_contact($row['content']);
                echo '<div class="pmcai-bubble is-user' . ($lead ? ' is-lead' : '') . '" dir="auto">' . ($lead ? '<span class="pmcai-badge">' . esc_html__('Contact details', 'pms-chat-ai') . '</span> ' : '') . esc_html($row['content']) . '</div>';
                do_action('pmcai_history_message', $row, $s);
            } elseif ($row['error'] !== '') {
                echo '<div class="pmcai-bubble is-error">' . esc_html(TestChat::reason($row['error'])) . '</div>';
            } elseif ($row['role'] === 'assistant') {
                echo '<div class="pmcai-bubble is-assistant" dir="auto">' . nl2br(esc_html($row['content'])) . '</div>';
                do_action('pmcai_history_message', $row, $s);
                TestChat::cards(Conversations::products($row), $s);
            }
        }
        echo '</div><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="pmcai-inline-form">';
        wp_nonce_field('pmcai_delete_conversation_' . $id);
        echo '<input type="hidden" name="action" value="pmcai_delete_conversation"><input type="hidden" name="conversation" value="' . esc_attr((string) $id) . '">';
        echo '<button type="submit" class="button button-link-delete" data-pmcai-confirm="' . esc_attr__('Delete this conversation? This cannot be undone.', 'pms-chat-ai') . '">' . esc_html__('Delete this conversation', 'pms-chat-ai') . '</button></form></section>';
    }

    public static function delete(): void {
        if (!current_user_can(self::capability())) wp_die(esc_html__('You are not allowed to manage PMS Chat AI.', 'pms-chat-ai'), '', array('response' => 403));
        $id = isset($_POST['conversation']) && is_string($_POST['conversation']) ? absint($_POST['conversation']) : 0;
        check_admin_referer('pmcai_delete_conversation_' . $id);
        if ($id > 0) Lifecycle::delete($id);
        wp_safe_redirect(add_query_arg('pmcai_deleted', '1', Admin::url('history')));
        exit;
    }

    public static function delete_many(): void {
        if (!current_user_can(self::capability())) wp_die(esc_html__('You are not allowed to manage PMS Chat AI.', 'pms-chat-ai'), '', array('response' => 403));
        check_admin_referer('pmcai_delete_conversations');
        $single = isset($_POST['conversation']) && is_string($_POST['conversation']) ? absint($_POST['conversation']) : 0;
        $ids = $single > 0 ? array($single) : array_slice(Request::ids('conversations'), 0, self::PER_PAGE);
        global $wpdb;
        $t = Schema::tables();
        $deleted = 0;
        foreach ($ids as $id) {
            if ($wpdb->get_var($wpdb->prepare("SELECT mode FROM {$t['conversations']} WHERE id = %d", $id)) !== 'public') continue;
            Lifecycle::delete($id);
            $deleted++;
        }
        $back = wp_get_referer();
        $back = is_string($back) && strpos($back, 'page=' . Admin::PAGE) !== false ? remove_query_arg(array('pmcai_deleted', 'conversation'), $back) : Admin::url('history');
        wp_safe_redirect(add_query_arg('pmcai_deleted', (string) $deleted, $back));
        exit;
    }

    private static function date(string $gmt): string {
        $time = strtotime($gmt . ' UTC');
        return $time ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $time) : '';
    }
}
