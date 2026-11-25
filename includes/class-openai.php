<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class OpenAI extends Provider {
    const URL = 'https://api.openai.com/v1/responses';

    public function begin(array $request): array {
        $input = array();
        foreach ($request['messages'] as $message) {
            $input[] = array('role' => $message['role'] === 'assistant' ? 'assistant' : 'user', 'content' => (string) $message['text']);
        }
        $body = array(
            'model' => $this->model,
            'instructions' => (string) $request['system'],
            'input' => $input,
            'max_output_tokens' => (int) $request['max_output'],
            'store' => false,
            'reasoning' => array('effort' => $this->effort((string) ($request['purpose'] ?? 'chat'))),
            'prompt_cache_key' => self::cache_key((string) ($request['purpose'] ?? 'chat'), (string) $request['system'], $this->model),
        );
        if (!empty($request['tools'])) {
            $body['tools'] = array();
            foreach ($request['tools'] as $tool) {
                $body['tools'][] = array('type' => 'function', 'name' => $tool['name'], 'description' => $tool['description'], 'parameters' => $tool['schema'], 'strict' => true);
            }
            $body['tool_choice'] = 'auto';
        }
        if (!empty($request['schema'])) {
            $body['text'] = array('format' => array('type' => 'json_schema', 'name' => $request['schema']['name'], 'schema' => $request['schema']['schema'], 'strict' => true));
        }
        return array('body' => $body);
    }

    public function endpoint(): array {
        return array(self::URL, array('Authorization' => 'Bearer ' . $this->key));
    }

    public function parse(array &$state, $response) {
        if (is_wp_error($response)) return $response;
        $json = $response['json'];
        if ($response['status'] !== 200) return new \WP_Error(self::classify($response['status'], $json), 'http_' . $response['status']);
        $text = '';
        $calls = array();
        foreach ((array) ($json['output'] ?? array()) as $item) {
            if (!is_array($item)) continue;
            if (($item['type'] ?? '') === 'message') {
                foreach ((array) ($item['content'] ?? array()) as $part) {
                    if (($part['type'] ?? '') === 'output_text') $text .= (string) ($part['text'] ?? '');
                    if (($part['type'] ?? '') === 'refusal') return new \WP_Error('refusal', 'refusal');
                }
            } elseif (($item['type'] ?? '') === 'function_call') {
                $calls[] = array('id' => (string) ($item['call_id'] ?? ''), 'name' => (string) ($item['name'] ?? ''), 'arguments' => self::arguments($item['arguments'] ?? ''));
            }
        }
        $usage = (array) ($json['usage'] ?? array());
        // input_tokens includes cache reads and cache writes; each part has its own price.
        $cached = (int) ($usage['input_tokens_details']['cached_tokens'] ?? 0);
        $written = (int) ($usage['input_tokens_details']['cache_write_tokens'] ?? 0);
        $result = array(
            'text' => trim($text),
            'tool_calls' => $calls,
            'usage' => array(
                'input' => max(0, (int) ($usage['input_tokens'] ?? 0) - $cached - $written),
                'cached' => $cached,
                'cache_write' => $written,
                'output' => (int) ($usage['output_tokens'] ?? 0),
                'reasoning' => (int) ($usage['output_tokens_details']['reasoning_tokens'] ?? 0),
            ),
            'stop' => $calls ? 'tool' : ((($json['status'] ?? '') === 'incomplete') ? 'length' : 'end'),
        );
        if ($calls) {
            foreach ((array) $json['output'] as $item) {
                if (is_array($item)) $state['body']['input'][] = $item;
            }
        }
        return $result;
    }

    public function add_results(array &$state, array $results): void {
        foreach ($results as $result) {
            $state['body']['input'][] = array('type' => 'function_call_output', 'call_id' => $result['id'], 'output' => (string) $result['content']);
        }
    }

    /**
     * Routes requests that share the same instructions to the same prompt cache. Built only from the site
     * address, the purpose, the model and the instructions, so it never identifies a visitor.
     */
    public static function cache_key(string $purpose, string $system, string $model): string {
        return 'pmcai-' . substr(hash('sha256', home_url('/') . "\n" . $purpose . "\n" . $model . "\n" . $system), 0, 32);
    }

    private function effort(string $purpose): string {
        return $purpose === 'classify' && $this->model !== 'gpt-6.1-sol' ? 'none' : 'low';
    }

    private static function classify(int $status, array $json): string {
        $error = (array) ($json['error'] ?? array());
        $code = (string) ($error['code'] ?? '');
        $type = (string) ($error['type'] ?? '');
        if ($status === 401) return 'auth';
        if ($status === 404 || $code === 'model_not_found') return 'model';
        if ($status === 429) {
            if (in_array($code, array('organization_spend_limit_exceeded', 'project_spend_limit_exceeded', 'organization_usage_limit_exceeded'), true)) return 'spend_limit';
            if (in_array($code, array('credit_balance_exhausted', 'insufficient_quota'), true) || $type === 'insufficient_quota') return 'billing';
            return 'rate_limit';
        }
        if ($status === 503) return 'overloaded';
        if ($status >= 500) return 'server';
        return 'bad_request';
    }
}
