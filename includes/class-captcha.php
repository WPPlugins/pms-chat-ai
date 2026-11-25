<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Captcha {
    const URL = 'https://www.google.com/recaptcha/api/siteverify';
    const ACTION = 'pmcai_chat';
    const HUMAN_HOURS = 6;

    public static function enabled(array $s): bool {
        return !empty($s['limits']['captcha']) && $s['limits']['captcha_site'] !== '' && Secrets::has_key('recaptcha');
    }

    /**
     * @return true|\WP_Error
     */
    public static function verify(string $response, array $s) {
        if ($response === '' || strlen($response) > 4000) return new \WP_Error('captcha', 'missing');
        $secret = Secrets::reveal('recaptcha');
        if ($secret === null) return new \WP_Error('captcha', 'secret');
        $reply = wp_remote_post(self::URL, array('timeout' => 10, 'redirection' => 0, 'body' => array('secret' => $secret, 'response' => $response)));
        if (is_wp_error($reply)) return new \WP_Error('captcha_unavailable', 'network');
        $data = json_decode((string) wp_remote_retrieve_body($reply), true);
        if (!is_array($data) || empty($data['success'])) return new \WP_Error('captcha', 'invalid');
        if (($data['action'] ?? '') !== self::ACTION) return new \WP_Error('captcha', 'action');
        $host = wp_parse_url(home_url('/'), PHP_URL_HOST);
        if (isset($data['hostname']) && $data['hostname'] !== $host) return new \WP_Error('captcha', 'hostname');
        if ((float) ($data['score'] ?? 0) < (float) $s['limits']['captcha_threshold']) return new \WP_Error('captcha', 'score');
        return true;
    }

    public static function check_secret(string $secret): bool {
        $reply = wp_remote_post(self::URL, array('timeout' => 10, 'redirection' => 0, 'body' => array('secret' => $secret, 'response' => 'pmcai-key-check')));
        if (is_wp_error($reply)) return true;
        $data = json_decode((string) wp_remote_retrieve_body($reply), true);
        return !(is_array($data) && in_array('invalid-input-secret', (array) ($data['error-codes'] ?? array()), true));
    }

    public static function mark_human(string $token): void {
        set_transient('pmcai_human_' . substr(Conversations::hash($token), 0, 40), 1, self::HUMAN_HOURS * HOUR_IN_SECONDS);
    }

    public static function is_human(string $token): bool {
        return (bool) get_transient('pmcai_human_' . substr(Conversations::hash($token), 0, 40));
    }
}
