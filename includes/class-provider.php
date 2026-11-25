<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

abstract class Provider {
    protected $model;
    protected $key;

    public function __construct(string $model, string $key) {
        $this->model = $model;
        $this->key = $key;
    }

    public static function make(string $provider, string $model, string $key): ?Provider {
        if ($provider === 'openai') return new OpenAI($model, $key);
        if ($provider === 'anthropic') return new Anthropic($model, $key);
        return null;
    }

    public function model(): string {
        return $this->model;
    }

    /**
     * @param array $request system, messages [[role, text]], tools [[name, description, schema]], max_output, purpose, schema
     */
    abstract public function begin(array $request): array;

    abstract public function endpoint(): array;

    /**
     * @param array|\WP_Error $response status, json
     * @return array|\WP_Error text, tool_calls [[id, name, arguments]], usage, stop
     */
    abstract public function parse(array &$state, $response);

    /**
     * @return array|\WP_Error
     */
    public function call(array &$state) {
        return $this->parse($state, self::send_parallel(array(array($this, $state['body'])))[0]);
    }

    /**
     * @param array $jobs [[Provider, body]]
     * @return array status/json arrays or WP_Error, in the same order
     */
    public static function send_parallel(array $jobs): array {
        $out = array();
        $pending = array();
        foreach ($jobs as $i => $job) {
            list($url, $headers) = $job[0]->endpoint();
            $args = self::args($headers, $job[1]);
            $pre = apply_filters('pre_http_request', false, $args, $url);
            if ($pre !== false) {
                $out[$i] = self::normalise($pre);
                continue;
            }
            $pending[$i] = array($url, $args);
        }
        $parallel = count($pending) > 1 && class_exists('WpOrg\\Requests\\Requests') && !defined('WP_PROXY_HOST');
        if (!$parallel) {
            foreach ($pending as $i => $request) $out[$i] = self::normalise(wp_remote_post($request[0], $request[1]));
        } else {
            $requests = array();
            foreach ($pending as $i => $request) {
                $requests[$i] = array('url' => $request[0], 'headers' => $request[1]['headers'], 'data' => $request[1]['body'], 'type' => 'POST');
            }
            try {
                $responses = \WpOrg\Requests\Requests::request_multiple($requests, array(
                    'timeout' => 30,
                    'connect_timeout' => 10,
                    'follow_redirects' => false,
                    'max_bytes' => 2097152,
                    'verify' => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
                    'useragent' => 'WordPress/' . get_bloginfo('version') . '; ' . home_url('/'),
                ));
            } catch (\Throwable $e) {
                $responses = array();
            }
            foreach ($pending as $i => $request) {
                $response = $responses[$i] ?? null;
                if ($response instanceof \WpOrg\Requests\Response) {
                    $json = json_decode((string) $response->body, true);
                    $out[$i] = array('status' => (int) $response->status_code, 'json' => is_array($json) ? $json : array());
                } else {
                    $message = $response instanceof \Throwable ? strtolower($response->getMessage()) : '';
                    $out[$i] = new \WP_Error(strpos($message, 'timed out') !== false || strpos($message, 'timeout') !== false ? 'timeout' : 'network', 'request');
                }
            }
        }
        ksort($out);
        return $out;
    }

    /**
     * @param array $results [[id, content, error]]
     */
    abstract public function add_results(array &$state, array $results): void;

    /** The instructions of a request as plain text, whatever shape the provider uses. */
    public function system_text(array $state): string {
        $body = (array) ($state['body'] ?? array());
        if (isset($body['instructions'])) return (string) $body['instructions'];
        $system = $body['system'] ?? '';
        if (!is_array($system)) return (string) $system;
        $parts = array();
        foreach ($system as $block) {
            if (is_array($block) && is_string($block['text'] ?? null)) $parts[] = $block['text'];
        }
        return implode("\n", $parts);
    }

    public function size(array $state): int {
        return strlen((string) wp_json_encode($state['body']));
    }

    public static function error_message(string $code): string {
        $messages = array(
            'auth' => __('The API key was rejected. Check that you copied the whole key and that it has not been deleted.', 'pms-chat-ai'),
            'billing' => __('Your API account has no credits left. Add credits in your provider’s billing settings.', 'pms-chat-ai'),
            'spend_limit' => __('The spending limit set in your provider account has been reached.', 'pms-chat-ai'),
            'rate_limit' => __('The provider’s rate limit was reached. Try again in a moment.', 'pms-chat-ai'),
            'overloaded' => __('The provider is temporarily overloaded. Try again in a moment.', 'pms-chat-ai'),
            'timeout' => __('The provider did not answer in time. Try again in a moment.', 'pms-chat-ai'),
            'network' => __('Could not connect to the provider from this server.', 'pms-chat-ai'),
            'server' => __('The provider reported a temporary error. Try again later.', 'pms-chat-ai'),
            'model' => __('The selected model is not available for this API key.', 'pms-chat-ai'),
            'bad_request' => __('The provider rejected the request.', 'pms-chat-ai'),
            'refusal' => __('The provider declined to answer this message.', 'pms-chat-ai'),
            'empty' => __('The provider returned an empty answer.', 'pms-chat-ai'),
            'no_key' => __('No API key is saved for the selected provider.', 'pms-chat-ai'),
        );
        return $messages[$code] ?? $messages['server'];
    }

    private static function args(array $headers, array $body): array {
        return array(
            'headers' => array_merge(array('Content-Type' => 'application/json'), $headers),
            'body' => wp_json_encode($body),
            'timeout' => 30,
            'redirection' => 0,
            'sslverify' => true,
            'limit_response_size' => 2097152,
            'data_format' => 'body',
        );
    }

    /**
     * @return array|\WP_Error status, json
     */
    private static function normalise($response) {
        if (is_wp_error($response)) {
            $message = strtolower($response->get_error_message());
            return new \WP_Error(strpos($message, 'timed out') !== false || strpos($message, 'timeout') !== false ? 'timeout' : 'network', 'request');
        }
        $json = json_decode((string) wp_remote_retrieve_body($response), true);
        return array('status' => (int) wp_remote_retrieve_response_code($response), 'json' => is_array($json) ? $json : array());
    }

    protected static function arguments($value): array {
        if (is_array($value)) return $value;
        $decoded = is_string($value) ? json_decode($value, true) : null;
        return is_array($decoded) ? $decoded : array();
    }
}
