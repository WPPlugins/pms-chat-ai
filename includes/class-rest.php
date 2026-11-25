<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Rest {
    const NS = 'pmcai/v1';
    const CONTACTS_PER_HOUR = 30;

    public static function boot(): void {
        add_action('rest_api_init', array(__CLASS__, 'routes'));
    }

    public static function routes(): void {
        $public = static function () {
            return true;
        };
        register_rest_route(self::NS, '/session', array('methods' => 'POST', 'callback' => array(__CLASS__, 'session'), 'permission_callback' => $public));
        register_rest_route(self::NS, '/message', array('methods' => 'POST', 'callback' => array(__CLASS__, 'message'), 'permission_callback' => $public));
        register_rest_route(self::NS, '/history', array('methods' => 'POST', 'callback' => array(__CLASS__, 'history'), 'permission_callback' => $public));
        register_rest_route(self::NS, '/contact', array('methods' => 'POST', 'callback' => array(__CLASS__, 'contact'), 'permission_callback' => $public));
        register_rest_route(self::NS, '/end', array('methods' => 'POST', 'callback' => array(__CLASS__, 'end'), 'permission_callback' => $public));
    }

    public static function session(\WP_REST_Request $request) {
        $s = apply_filters('pmcai_request_settings', Settings::get(), $request);
        if (!$s['activation']['public']) return self::error('chat_disabled', 403);
        $minute = (int) floor(time() / 60);
        if (!Counter::hit('s:' . Counter::visitor() . ':' . $minute, 10, 120)) return self::error('rate_limited', 429);
        $token = Conversations::token();
        if (Captcha::enabled($s)) {
            $captcha = $request->get_param('captcha');
            $checked = Captcha::verify(is_string($captcha) ? $captcha : '', $s);
            if (is_wp_error($checked)) return self::error($checked->get_error_code(), $checked->get_error_code() === 'captcha' ? 403 : 503);
            Captcha::mark_human($token);
        }
        return new \WP_REST_Response(array(
            'token' => $token,
            'name' => I18n::advisor_name($s),
            'greeting' => I18n::greeting($s),
            'language' => $s['language']['chat'],
        ), 200);
    }

    public static function message(\WP_REST_Request $request) {
        $s = apply_filters('pmcai_request_settings', Settings::get(), $request);
        if (!$s['activation']['public']) return self::error('chat_disabled', 403);
        $token = $request->get_param('token');
        $message = $request->get_param('message');
        if (!Conversations::valid_token($token) || !is_string($message)) return self::error('invalid_request', 400);
        if (Captcha::enabled($s) && !Captcha::is_human($token)) return self::error('captcha', 403);
        $conversation = Conversations::open(Conversations::hash($token), 'public', $s['language']['chat']);
        $nudge = $request->get_param('nudge');
        if (is_string($nudge) && $nudge !== '') self::nudge((int) $conversation['id'], substr($nudge, 0, 64), $s);
        $result = Engine::reply($conversation, $message, $s);
        $status = array('ok' => 200, 'invalid' => 400, 'limit' => 429, 'error' => 502, 'ended' => 200)[$result['status']] ?? 500;
        return new \WP_REST_Response(array('status' => $result['status'], 'text' => $result['text'], 'cards' => $result['cards'], 'contact' => $result['contact'], 'ended' => $result['status'] === 'ended'), $status);
    }

    public static function history(\WP_REST_Request $request) {
        $s = apply_filters('pmcai_request_settings', Settings::get(), $request);
        if (!$s['activation']['public']) return self::error('chat_disabled', 403);
        $token = $request->get_param('token');
        if (!Conversations::valid_token($token)) return self::error('invalid_request', 400);
        if (Captcha::enabled($s) && !Captcha::is_human($token)) return self::error('captcha', 403);
        $conversation = Conversations::find(Conversations::hash($token), 'public');
        $messages = array();
        if ($conversation !== null) {
            do_action('pmcai_conversation_context', (int) $conversation['id']);
            foreach (Conversations::messages((int) $conversation['id'], 50) as $row) {
                if ($row['error'] === '' && in_array($row['role'], array('user', 'assistant'), true)) $messages[] = array('role' => $row['role'], 'text' => $row['content'], 'cards' => Commerce::cards(Conversations::products($row), $s));
            }
        }
        return new \WP_REST_Response(array('messages' => $messages), 200);
    }

    public static function contact(\WP_REST_Request $request) {
        $s = apply_filters('pmcai_request_settings', Settings::get(), $request);
        if (!$s['activation']['public']) return self::error('chat_disabled', 403);
        $token = $request->get_param('token');
        if (!Conversations::valid_token($token)) return self::error('invalid_request', 400);
        if (Captcha::enabled($s) && !Captcha::is_human($token)) return self::error('captcha', 403);
        if (!Counter::hit('k:' . Counter::visitor() . ':' . (int) floor(time() / 3600), 5, 7200)) return self::error('rate_limited', 429);
        // A ceiling for the whole site, so no number of addresses can flood the team's inbox.
        if (!Counter::hit('kg:' . (int) floor(time() / 3600), self::CONTACTS_PER_HOUR, 7200)) return self::error('rate_limited', 429);
        $conversation = Conversations::open(Conversations::hash($token), 'public', $s['language']['chat']);
        $saved = Contacts::save((int) $conversation['id'], array(
            'name' => $request->get_param('name'),
            'email' => $request->get_param('email'),
            'phone' => $request->get_param('phone'),
            'message' => $request->get_param('message'),
            'consent' => $request->get_param('consent') === true || $request->get_param('consent') === '1',
        ), $s);
        if (is_wp_error($saved)) return self::error($saved->get_error_code(), 400);
        return new \WP_REST_Response(array('saved' => true), 200);
    }

    public static function end(\WP_REST_Request $request) {
        $token = $request->get_param('token');
        if (!Conversations::valid_token($token)) return self::error('invalid_request', 400);
        $conversation = Conversations::find(Conversations::hash($token), 'public');
        if ($conversation !== null) Conversations::close((int) $conversation['id'], 'visitor');
        return new \WP_REST_Response(array('ended' => true), 200);
    }

    /**
     * A suggestion the widget showed before the visitor wrote is added to the conversation, so the
     * advisor knows what "yes, show me" refers to. The widget sends only a key; the text comes from the server.
     */
    private static function nudge(int $conversation, string $key, array $s): void {
        $nudge = apply_filters('pmcai_nudge', null, $key, $s);
        if (!is_array($nudge) || !is_string($nudge['text'] ?? null) || $nudge['text'] === '') return;
        foreach (Conversations::messages($conversation, 20) as $row) {
            if ($row['role'] === 'assistant' && $row['content'] === $nudge['text']) return;
        }
        Conversations::add($conversation, 'assistant', $nudge['text'], 0, '', '', array_map('intval', (array) ($nudge['products'] ?? array())));
    }

    private static function error(string $code, int $status): \WP_REST_Response {
        return new \WP_REST_Response(array('status' => 'error', 'code' => $code), $status);
    }
}
