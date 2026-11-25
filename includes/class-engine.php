<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Engine {
    const MAX_STEPS = 4;
    const GLOBAL_PER_MINUTE = 120;

    /**
     * @return array status (ok|error|limit|invalid), text, error, cost
     */
    public static function reply(array $conversation, string $message, array $s): array {
        $language = $s['language']['chat'];
        $message = trim(wp_check_invalid_utf8($message));
        if ($message === '') return self::result('invalid', '', 'empty');
        if (mb_strlen($message) > (int) $s['limits']['message_chars']) return self::result('invalid', I18n::visitor('too_long', $language), 'too_long');
        $id = (int) $conversation['id'];
        do_action('pmcai_conversation_context', $id);
        $protect = (bool) $s['limits']['abuse_protection'];
        if ($protect && $conversation['mode'] === 'public' && Guard::visitor_blocked()) {
            $result = self::result('ended', I18n::visitor('blocked', $language), 'blocked');
            return $result;
        }
        if ($conversation['mode'] === 'public') {
            $minute = (int) floor(time() / 60);
            if (!Counter::hit('v:' . Counter::visitor() . ':' . $minute, (int) $s['limits']['visitor_per_minute'], 120)) return self::limit('visitor', $s);
            if (!Counter::hit('g:' . $minute, self::GLOBAL_PER_MINUTE, 120)) return self::limit('global', $s);
        }
        if (!Conversations::count_message($id, (int) $s['limits']['messages_per_conversation'])) return self::limit('messages', $s);
        Conversations::add($id, 'user', $message);
        if ($protect && Guard::repeated($id, $message)) return self::strike($conversation, 'spam', $s);

        $provider = self::provider($s);
        if (is_wp_error($provider)) return self::fail($id, $provider->get_error_code(), $language, 0);
        $started = microtime(true);
        $history = Conversations::history($id);
        $guard = Guard::state($provider, $message, array_slice($history, 0, -1), $s);
        Commerce::begin_turn();
        $system = Instructions::system($s);
        $state = $provider->begin(array(
            'system' => $system,
            'messages' => Instructions::with_turn_context(Knowledge::with_context($history, $message, $s), $s, $id),
            'tools' => Tools::definitions($s),
            'max_output' => Instructions::max_output($s['ai']['provider'], $s),
            'purpose' => 'chat',
        ));
        list($checked, $result) = self::call_pair($provider, $guard, $state, $id, $s);
        if (is_wp_error($checked)) $result = $checked;
        elseif (Guard::category($checked) === 'prompt_attack' && $protect) return self::strike($conversation, 'prompt_attack', $s);
        elseif (Guard::blocked(Guard::category($checked))) {
            $redirect = Guard::category($checked) === 'off_topic' ? Guard::reply($checked, $provider->system_text($guard)) : '';
            return self::refuse($id, Guard::category($checked), $s, self::elapsed($started), $redirect);
        }
        $category = is_wp_error($checked) ? '' : Guard::category($checked);
        $text = '';
        $searches = array();
        for ($step = 0; $step < self::MAX_STEPS; $step++) {
            if ($step > 0) $result = self::call($provider, $state, $id, 'chat', $s);
            if (is_wp_error($result)) {
                $code = $result->get_error_code();
                if (strpos($code, 'limit_') === 0) return self::limit(substr($code, 6), $s, $id);
                return self::fail($id, $code, $language, self::elapsed($started));
            }
            if ($result['stop'] !== 'tool') {
                $text = $result['text'];
                break;
            }
            $results = Tools::run($result['tool_calls'], $s, $id);
            $searches = array_merge($searches, Reports::searches($result['tool_calls'], $results));
            Commerce::remember($results);
            $provider->add_results($state, $results);
        }
        if ($text === '') return self::fail($id, 'empty', $language, self::elapsed($started));
        if (Guard::leaks_instructions($text, $system)) return self::refuse($id, 'prompt_attack', $s, self::elapsed($started));
        list($text, $flagged) = Reports::take_marker($text);
        list($text, $products) = Commerce::extract($text, $s);
        if ($text === '' && !$products) return self::fail($id, 'empty', $language, self::elapsed($started));
        $unanswered = Reports::enabled($s) && Reports::unanswered($flagged, $searches, $products, $text);
        Conversations::add($id, 'assistant', $text, self::elapsed($started), '', $unanswered ? Reports::CATEGORY : $category, $products);
        $result = self::result('ok', $text, '', (int) Conversations::get($id)['cost_micro']);
        $result['category'] = $category;
        $result['cards'] = Commerce::cards($products, $s);
        return $result;
    }

    /**
     * @return true|\WP_Error
     */
    public static function test_connection(array $s) {
        $provider = self::provider($s);
        if (is_wp_error($provider)) return $provider;
        $state = $provider->begin(array(
            'system' => 'Reply with the single word OK.',
            'messages' => array(array('role' => 'user', 'text' => 'Connection test')),
            'tools' => array(),
            'max_output' => $s['ai']['provider'] === 'openai' ? 64 : 16,
            'purpose' => 'classify',
        ));
        $result = self::call($provider, $state, 0, 'connection', $s);
        if (is_wp_error($result)) return $result;
        Settings::mark_verified($s['ai']['provider'], $s['ai']['model']);
        return true;
    }

    /**
     * @return array|\WP_Error
     */
    public static function call(Provider $provider, array &$state, int $conversation, string $purpose, array $s) {
        $reservation = self::reserve($provider, $state, $conversation, $s);
        if (is_wp_error($reservation)) return $reservation;
        return self::finish($provider, $reservation, $provider->call($state), $conversation, $purpose, $s);
    }

    /**
     * @return array [classifier result, first answer result], each array or WP_Error
     */
    private static function call_pair(Provider $provider, array &$guard, array &$state, int $conversation, array $s): array {
        $first = self::reserve($provider, $guard, $conversation, $s);
        if (is_wp_error($first)) return array($first, $first);
        $second = self::reserve($provider, $state, $conversation, $s);
        if (is_wp_error($second)) {
            Budget::settle($first, 0);
            return array($second, $second);
        }
        $responses = Provider::send_parallel(array(array($provider, $guard['body']), array($provider, $state['body'])));
        $checked = self::finish($provider, $first, $provider->parse($guard, $responses[0]), $conversation, 'classify', $s);
        $result = self::finish($provider, $second, $provider->parse($state, $responses[1]), $conversation, 'chat', $s);
        return array($checked, $result);
    }

    /**
     * @return int|\WP_Error
     */
    private static function reserve(Provider $provider, array $state, int $conversation, array $s) {
        $estimate = Pricing::estimate($provider->model(), $provider->size($state), (int) ($state['body']['max_output_tokens'] ?? $state['body']['max_tokens'] ?? 1000));
        return Budget::reserve($conversation, $estimate, $s['limits']);
    }

    /**
     * @param array|\WP_Error $result
     * @return array|\WP_Error
     */
    private static function finish(Provider $provider, int $reservation, $result, int $conversation, string $purpose, array $s) {
        $model = $provider->model();
        if (is_wp_error($result)) {
            Budget::settle($reservation, 0);
            Usage::record($conversation, $purpose, $s['ai']['provider'], $model, array(), 0, $result->get_error_code());
            Alerts::after_call($s['ai']['provider'], $result, $s);
            return $result;
        }
        $cost = Pricing::cost($model, $result['usage']);
        Budget::settle($reservation, $cost);
        Usage::record($conversation, $purpose, $s['ai']['provider'], $model, $result['usage'], $cost, $result['stop']);
        Alerts::after_call($s['ai']['provider'], $result, $s);
        return $result;
    }

    /**
     * @return Provider|\WP_Error
     */
    private static function provider(array $s) {
        $key = Secrets::reveal($s['ai']['provider']);
        if ($key === null) return new \WP_Error('no_key', 'no_key');
        if (!Pricing::known($s['ai']['model'])) return new \WP_Error('model', 'model');
        $provider = Provider::make($s['ai']['provider'], $s['ai']['model'], $key);
        return $provider ?: new \WP_Error('model', 'model');
    }

    private static function limit(string $kind, array $s, int $conversation = 0): array {
        $language = $s['language']['chat'];
        if ($conversation > 0) Conversations::add($conversation, 'system', 'limit:' . $kind, 0, 'limit_' . $kind);
        $contact = $s['limits']['on_limit'] === 'contact' && $s['contact']['offer'] !== 'never';
        $result = self::result('limit', I18n::visitor($contact ? 'limit_contact' : 'limit', $language), 'limit_' . $kind);
        $result['contact'] = $contact;
        return $result;
    }

    private static function strike(array $conversation, string $category, array $s): array {
        $id = (int) $conversation['id'];
        $language = $s['language']['chat'];
        $count = Guard::strike($id);
        if ($count >= Guard::STRIKES) {
            $text = I18n::visitor('ended_abuse', $language);
            Conversations::add($id, 'assistant', $text, 0, '', $category);
            Conversations::close($id, 'abuse');
            if ($conversation['mode'] === 'public') Guard::block_visitor();
            $result = self::result('ended', $text, 'abuse');
            $result['category'] = $category;
            return $result;
        }
        $text = sprintf(I18n::visitor('warning', $language), $count, Guard::STRIKES);
        Conversations::add($id, 'assistant', $text, 0, '', $category);
        $result = self::result('ok', $text, '');
        $result['category'] = $category;
        $result['warning'] = $count;
        return $result;
    }

    private static function refuse(int $conversation, string $category, array $s, int $ms, string $text = ''): array {
        if ($text === '') $text = I18n::refusal(Instructions::is_shop($s), $s['language']['chat']);
        Conversations::add($conversation, 'assistant', $text, $ms, '', $category);
        $result = self::result('ok', $text, '', (int) Conversations::get($conversation)['cost_micro']);
        $result['category'] = $category;
        return $result;
    }

    private static function fail(int $conversation, string $code, string $language, int $ms): array {
        Conversations::add($conversation, 'assistant', '', $ms, $code);
        return self::result('error', I18n::visitor('unavailable', $language), $code);
    }

    private static function result(string $status, string $text, string $error, int $cost = 0): array {
        return array('status' => $status, 'text' => $text, 'error' => $error, 'cost' => $cost, 'contact' => false, 'category' => '', 'cards' => array());
    }

    private static function elapsed(float $started): int {
        return (int) round((microtime(true) - $started) * 1000);
    }
}
