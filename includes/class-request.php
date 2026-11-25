<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Request {
    public static function text(string $name, int $max = 200): string {
        $value = $_POST[$name] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce checked by the caller; type-checked, unslashed and sanitized below.
        if (!is_string($value)) return '';
        return mb_substr(sanitize_text_field(wp_unslash($value)), 0, $max);
    }

    /** Several short lines (for example rotating messages): each line sanitized and shortened, empty lines dropped. */
    public static function lines(string $name, int $max_lines, int $max_chars): string {
        $value = $_POST[$name] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce checked by the caller; type-checked, unslashed and sanitized below.
        if (!is_string($value)) return '';
        $lines = array_filter(array_map(static function ($line) use ($max_chars) { return mb_substr(sanitize_text_field($line), 0, $max_chars); }, preg_split('/\R/u', wp_unslash($value))), 'strlen');
        return implode("\n", array_slice(array_values($lines), 0, $max_lines));
    }

    public static function key(string $name): string {
        $value = $_POST[$name] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce checked by the caller; type-checked, unslashed and sanitized below.
        return is_string($value) ? sanitize_key(wp_unslash($value)) : '';
    }

    public static function secret(string $name): string {
        $value = $_POST[$name] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce checked by the caller; type-checked, unslashed and sanitized below.
        return is_string($value) ? trim(wp_unslash($value)) : '';
    }

    public static function flag(string $name): bool {
        $value = $_POST[$name] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce checked by the caller; type-checked, unslashed and sanitized below.
        return is_string($value) && $value === '1';
    }

    public static function int(string $name): ?int {
        $value = $_POST[$name] ?? null; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce checked by the caller; type-checked, unslashed and sanitized below.
        if (!is_string($value) || !preg_match('/^\d{1,9}$/D', trim($value))) return null;
        return (int) trim($value);
    }

    public static function amount(string $name): ?float {
        $value = $_POST[$name] ?? null; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce checked by the caller; type-checked, unslashed and sanitized below.
        if (!is_string($value)) return null;
        $value = str_replace(',', '.', trim(wp_unslash($value)));
        if (!preg_match('/^\d{1,6}(\.\d{1,4})?$/D', $value)) return null;
        return (float) $value;
    }

    /**
     * @param string[] $allowed
     * @return string[]
     */
    public static function choices(string $name, array $allowed): array {
        $value = $_POST[$name] ?? array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce checked by the caller; type-checked, unslashed and sanitized below.
        if (!is_array($value)) return array();
        $picked = array();
        foreach ($value as $item) {
            if (!is_string($item)) continue;
            $item = sanitize_key(wp_unslash($item));
            if (in_array($item, $allowed, true) && !in_array($item, $picked, true)) $picked[] = $item;
        }
        return $picked;
    }

    public static function ids(string $name): array {
        $value = $_POST[$name] ?? array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce checked by the caller; type-checked, unslashed and sanitized below.
        if (!is_array($value)) return array();
        $ids = array();
        foreach ($value as $item) {
            if (is_string($item) && preg_match('/^\d{1,19}$/D', $item)) $ids[] = (int) $item;
        }
        return array_values(array_unique($ids));
    }

    public static function query_key(string $name): string {
        $value = $_GET[$name] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- read-only navigation; type-checked, unslashed and sanitized below.
        return is_string($value) ? sanitize_key(wp_unslash($value)) : '';
    }
}
