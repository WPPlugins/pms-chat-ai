<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Anthropic extends Provider {
    const URL = 'https://api.anthropic.com/v1/messages';
    const VERSION = '2023-06-01';

    public function begin(array $request): array {
        $messages = array();
        foreach ($request['messages'] as $message) {
            $role = $message['role'] === 'assistant' ? 'assistant' : 'user';
            $count = count($messages);
            if ($count > 0 && $messages[$count - 1]['role'] === $role) {
                $messages[$count - 1]['content'] .= "\n\n" . (string) $message['text'];
            } else {
                $messages[] = array('role' => $role, 'content' => (string) $message['text']);
            }
        }
        $body = array(
            'model' => $this->model,
            'max_tokens' => (int) $request['max_output'],
            'messages' => $messages,
            'thinking' => array('type' => $this->model === 'claude-sonnet-5-5' ? 'between_tools' : 'disabled'),
            'output_config' => array('effort' => 'low'),
        );
        // Prompt caching: tools and the system text are the same on every turn, so one breakpoint after the
        // system text caches both (render order tools, system, messages). Per-turn data goes into the last message.
        $system = (string) $request['system'];
        if ($system !== '') $body = array_slice($body, 0, 2, true) + array('system' => array(array('type' => 'text', 'text' => $system, 'cache_control' => array('type' => 'ephemeral')))) + array_slice($body, 2, null, true);
        if (!empty($request['tools'])) {
            $body['tools'] = array();
            foreach ($request['tools'] as $tool) {
                $body['tools'][] = array('name' => $tool['name'], 'description' => $tool['description'], 'input_schema' => $tool['schema'], 'strict' => true);
            }
            $body['tool_choice'] = array('type' => 'auto');
        }
        if (!empty($request['schema'])) {
            $body['output_config']['format'] = array('type' => 'json_schema', 'schema' => $request['schema']['schema']);
        }
        return array('body' => $body);
    }

    public function endpoint(): array {
        return array(self::URL, array('x-api-key' => $this->key, 'anthropic-version' => self::VERSION));
    }

    public function parse(array &$state, $response) {
        if (is_wp_error($response)) return $response;
        $json = $response['json'];
        if ($response['status'] !== 200) return new \WP_Error(self::classify($response['status'], $json), 'http_' . $response['status']);
        $stop = (string) ($json['stop_reason'] ?? '');
        if ($stop === 'refusal') return new \WP_Error('refusal', 'refusal');
        $text = '';
        $calls = array();
        foreach ((array) ($json['content'] ?? array()) as $block) {
            if (!is_array($block)) continue;
            if (($block['type'] ?? '') === 'text') $text .= (string) ($block['text'] ?? '');
            if (($block['type'] ?? '') === 'tool_use') {
                $calls[] = array('id' => (string) ($block['id'] ?? ''), 'name' => (string) ($block['name'] ?? ''), 'arguments' => self::arguments($block['input'] ?? array()));
            }
        }
        $usage = (array) ($json['usage'] ?? array());
        if ($calls) $state['body']['messages'][] = array('role' => 'assistant', 'content' => $json['content']);
        return array(
            'text' => trim($text),
            'tool_calls' => $calls,
            'usage' => array(
                'input' => (int) ($usage['input_tokens'] ?? 0),
                'cached' => (int) ($usage['cache_read_input_tokens'] ?? 0),
                'cache_write' => (int) ($usage['cache_creation_input_tokens'] ?? 0),
                'output' => (int) ($usage['output_tokens'] ?? 0),
                'reasoning' => (int) ($usage['output_tokens_details']['thinking_tokens'] ?? 0),
            ),
            'stop' => $calls ? 'tool' : ($stop === 'max_tokens' ? 'length' : 'end'),
        );
    }

    public function add_results(array &$state, array $results): void {
        $blocks = array();
        foreach ($results as $result) {
            $blocks[] = array('type' => 'tool_result', 'tool_use_id' => $result['id'], 'content' => (string) $result['content'], 'is_error' => (bool) $result['error']);
        }
        $state['body']['messages'][] = array('role' => 'user', 'content' => $blocks);
    }

    private static function classify(int $status, array $json): string {
        $type = (string) ($json['error']['type'] ?? '');
        if ($status === 401 || $type === 'authentication_error') return 'auth';
        if ($status === 402 || $type === 'billing_error') return 'billing';
        if ($status === 404 || $type === 'not_found_error') return 'model';
        if ($status === 429) return 'rate_limit';
        if ($status === 529 || $type === 'overloaded_error') return 'overloaded';
        if ($status === 504) return 'timeout';
        if ($status >= 500) return 'server';
        return 'bad_request';
    }
}
