<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Alerts {
    const OPTION = 'pmcai_alerts';
    const MAIL_INTERVAL = DAY_IN_SECONDS;

    public static function after_call(string $provider, $result, array $s): void {
        $alerts = self::all();
        if (is_wp_error($result)) {
            $code = $result->get_error_code();
            if (!in_array($code, array('billing', 'spend_limit'), true)) return;
            $alerts['provider'] = array('code' => $code, 'provider' => $provider, 'at' => time());
            self::save($alerts);
            self::mail('provider', $s);
            return;
        }
        if (isset($alerts['provider'])) {
            unset($alerts['provider']);
            self::save($alerts);
        }
        $remaining = self::remaining($s);
        if ($remaining !== null && $remaining <= Budget::micro((float) $s['limits']['balance_warning'])) {
            $alerts['balance'] = array('remaining' => $remaining, 'at' => time());
            self::save($alerts);
            self::mail('balance', $s);
        } elseif (isset($alerts['balance'])) {
            unset($alerts['balance']);
            self::save($alerts);
        }
    }

    public static function remaining(array $s): ?int {
        $balance = (float) $s['limits']['balance'];
        $date = (string) $s['limits']['balance_date'];
        if ($balance <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) return null;
        global $wpdb;
        $t = Schema::tables();
        $spent = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(cost_micro),0) FROM {$t['usage']} WHERE created_at >= %s", $date . ' 00:00:00'));
        return Budget::micro($balance) - $spent;
    }

    public static function notices(array $s): array {
        $alerts = self::all();
        $notices = array();
        if (isset($alerts['provider'])) {
            $provider = Catalog::provider((string) $alerts['provider']['provider']);
            $notices[] = array(
                Provider::error_message((string) $alerts['provider']['code']),
                $provider ? $provider['links']['billing'] : '',
            );
        }
        if (isset($alerts['balance'])) {
            $provider = Catalog::provider($s['ai']['provider']);
            /* translators: %s: estimated remaining balance */
            $notices[] = array(sprintf(__('Your estimated API balance is low: about %s left. Check the balance and add credits in your provider account.', 'pms-chat-ai'), Pricing::format(max(0, (int) $alerts['balance']['remaining']))), $provider ? $provider['links']['billing'] : '');
        }
        return $notices;
    }

    private static function mail(string $kind, array $s): void {
        $alerts = self::all();
        $sent = (int) ($alerts['mailed'][$kind] ?? 0);
        if (time() - $sent < self::MAIL_INTERVAL) return;
        $to = is_email($s['contact']['notify_email']) ? $s['contact']['notify_email'] : (string) get_option('admin_email');
        if (!is_email($to)) return;
        $notices = self::notices($s);
        $body = '';
        foreach ($notices as $notice) $body .= $notice[0] . ($notice[1] !== '' ? "\n" . $notice[1] : '') . "\n\n";
        $body .= admin_url('admin.php?page=pms-chat-ai');
        /* translators: %s: site name */
        wp_mail($to, sprintf(__('[%s] PMS Chat AI: check your API account', 'pms-chat-ai'), I18n::site_name()), $body);
        $alerts['mailed'][$kind] = time();
        self::save($alerts);
    }

    private static function all(): array {
        $alerts = get_option(self::OPTION, array());
        return is_array($alerts) ? $alerts : array();
    }

    private static function save(array $alerts): void {
        update_option(self::OPTION, $alerts, false);
    }
}
