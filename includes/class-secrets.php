<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Secrets {
    const OPTION = 'pmcai_api_keys';
    const CONTEXT = 'pm-chat-ai/api-keys/v1';

    public static function available(): bool {
        return function_exists('sodium_crypto_secretbox') && function_exists('sodium_crypto_generichash');
    }

    public static function store(string $provider, string $key): bool {
        if (!self::available() || (Catalog::provider($provider) === null && $provider !== 'recaptcha')) return false;
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $keys = self::all();
        $keys[$provider] = array(
            'cipher' => base64_encode(sodium_crypto_secretbox($key, $nonce, self::encryption_key())),
            'nonce' => base64_encode($nonce),
            'hint' => substr($key, -4),
            'saved' => time(),
        );
        return self::persist($keys);
    }

    public static function forget(string $provider): void {
        $keys = self::all();
        unset($keys[$provider]);
        self::persist($keys);
    }

    public static function has_key(string $provider): bool {
        return self::reveal($provider) !== null;
    }

    public static function hint(string $provider): string {
        $keys = self::all();
        return isset($keys[$provider]['hint']) && is_string($keys[$provider]['hint']) ? $keys[$provider]['hint'] : '';
    }

    public static function reveal(string $provider): ?string {
        $keys = self::all();
        $entry = $keys[$provider] ?? null;
        if (!self::available() || !is_array($entry) || !is_string($entry['cipher'] ?? null) || !is_string($entry['nonce'] ?? null)) {
            return null;
        }
        $cipher = base64_decode($entry['cipher'], true);
        $nonce = base64_decode($entry['nonce'], true);
        if ($cipher === false || $nonce === false || strlen($nonce) !== SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return null;
        $plain = sodium_crypto_secretbox_open($cipher, $nonce, self::encryption_key());
        return is_string($plain) && $plain !== '' ? $plain : null;
    }

    public static function looks_valid(string $provider, string $key): bool {
        $definition = Catalog::provider($provider);
        if ($definition === null) return false;
        return strpos($key, $definition['key_prefix']) === 0 && (bool) preg_match('/^[A-Za-z0-9_\-]{20,300}$/D', $key);
    }

    private static function all(): array {
        $keys = get_option(self::OPTION, array());
        return is_array($keys) ? $keys : array();
    }

    private static function persist(array $keys): bool {
        if (get_option(self::OPTION, null) === null) return add_option(self::OPTION, $keys, '', false);
        update_option(self::OPTION, $keys, false);
        return true;
    }

    private static function encryption_key(): string {
        return sodium_crypto_generichash(self::CONTEXT . wp_salt('auth'), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }
}
