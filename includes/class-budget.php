<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Budget {
    const STALE_SECONDS = 600;

    public static function periods(): array {
        return array('day' => 'day-' . gmdate('Ymd'), 'month' => 'month-' . gmdate('Ym'));
    }

    /**
     * @return int|\WP_Error Reservation id.
     */
    public static function reserve(int $conversation, int $amount, array $limits) {
        global $wpdb;
        $amount = max(1, $amount);
        self::release_stale();
        $t = Schema::tables();
        $now = current_time('mysql', true);
        $periods = self::periods();
        $caps = array('day' => self::micro($limits['daily_cost']), 'month' => self::micro($limits['monthly_cost']));
        $taken = array();
        foreach ($periods as $kind => $period) {
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t['budget']} (period, spent_micro, reserved_micro, updated_at) VALUES (%s, 0, 0, %s)", $period, $now));
            $ok = $wpdb->query($wpdb->prepare(
                "UPDATE {$t['budget']} SET reserved_micro = reserved_micro + %d, updated_at = %s WHERE period = %s AND spent_micro + reserved_micro + %d <= %d",
                $amount, $now, $period, $amount, $caps[$kind]
            ));
            if ($ok !== 1) {
                self::undo($taken, $amount, $conversation, false);
                return new \WP_Error('limit_' . $kind, $kind);
            }
            $taken[] = $period;
        }
        if ($conversation > 0) {
            $ok = $wpdb->query($wpdb->prepare(
                "UPDATE {$t['conversations']} SET reserved_micro = reserved_micro + %d WHERE id = %d AND cost_micro + reserved_micro + %d <= %d",
                $amount, $conversation, $amount, self::micro($limits['conversation_cost'])
            ));
            if ($ok !== 1) {
                self::undo($taken, $amount, $conversation, false);
                return new \WP_Error('limit_conversation', 'conversation');
            }
        }
        $wpdb->insert($t['reservations'], array(
            'conversation_id' => $conversation,
            'day_period' => $periods['day'],
            'month_period' => $periods['month'],
            'amount_micro' => $amount,
            'created_at' => $now,
        ));
        return (int) $wpdb->insert_id;
    }

    public static function settle(int $reservation, int $actual): void {
        $row = self::take($reservation);
        if ($row === null) return;
        self::apply($row, $actual);
    }

    public static function release_stale(): void {
        global $wpdb;
        $t = Schema::tables();
        $before = gmdate('Y-m-d H:i:s', time() - self::STALE_SECONDS);
        $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$t['reservations']} WHERE created_at < %s LIMIT 50", $before));
        foreach ((array) $ids as $id) {
            $row = self::take((int) $id);
            if ($row !== null) self::apply($row, 0);
        }
    }

    public static function spent(string $period): int {
        global $wpdb;
        $t = Schema::tables();
        return (int) $wpdb->get_var($wpdb->prepare("SELECT spent_micro FROM {$t['budget']} WHERE period = %s", $period));
    }

    public static function reserved(string $period): int {
        global $wpdb;
        $t = Schema::tables();
        return (int) $wpdb->get_var($wpdb->prepare("SELECT reserved_micro FROM {$t['budget']} WHERE period = %s", $period));
    }

    public static function micro(float $usd): int {
        return (int) round($usd * 1000000);
    }

    private static function take(int $reservation): ?array {
        global $wpdb;
        $t = Schema::tables();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['reservations']} WHERE id = %d", $reservation), ARRAY_A);
        if (!$row) return null;
        $deleted = $wpdb->query($wpdb->prepare("DELETE FROM {$t['reservations']} WHERE id = %d", $reservation));
        return $deleted === 1 ? $row : null;
    }

    private static function apply(array $row, int $actual): void {
        global $wpdb;
        $t = Schema::tables();
        $amount = (int) $row['amount_micro'];
        $now = current_time('mysql', true);
        foreach (array($row['day_period'], $row['month_period']) as $period) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$t['budget']} SET reserved_micro = CASE WHEN reserved_micro >= %d THEN reserved_micro - %d ELSE 0 END, spent_micro = spent_micro + %d, updated_at = %s WHERE period = %s",
                $amount, $amount, $actual, $now, $period
            ));
        }
        if ((int) $row['conversation_id'] > 0) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$t['conversations']} SET reserved_micro = CASE WHEN reserved_micro >= %d THEN reserved_micro - %d ELSE 0 END, cost_micro = cost_micro + %d WHERE id = %d",
                $amount, $amount, $actual, (int) $row['conversation_id']
            ));
        }
    }

    private static function undo(array $periods, int $amount, int $conversation, bool $with_conversation): void {
        global $wpdb;
        $t = Schema::tables();
        foreach ($periods as $period) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$t['budget']} SET reserved_micro = CASE WHEN reserved_micro >= %d THEN reserved_micro - %d ELSE 0 END WHERE period = %s",
                $amount, $amount, $period
            ));
        }
        if ($with_conversation && $conversation > 0) {
            $wpdb->query($wpdb->prepare("UPDATE {$t['conversations']} SET reserved_micro = CASE WHEN reserved_micro >= %d THEN reserved_micro - %d ELSE 0 END WHERE id = %d", $amount, $amount, $conversation));
        }
    }
}
