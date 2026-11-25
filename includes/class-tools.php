<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Tools {
    public static function definitions(array $s): array {
        $tools = array();
        foreach (self::registry($s) as $name => $tool) {
            $tools[] = array('name' => $name, 'description' => $tool['description'], 'schema' => $tool['schema']);
        }
        return $tools;
    }

    public static function run(array $calls, array $s, int $conversation = 0): array {
        $registry = self::registry($s);
        $results = array();
        foreach ($calls as $call) {
            $tool = $registry[$call['name']] ?? null;
            if ($tool === null) {
                $results[] = array('id' => $call['id'], 'content' => wp_json_encode(array('error' => 'unknown_tool')), 'error' => true);
                continue;
            }
            $output = call_user_func($tool['handler'], is_array($call['arguments']) ? $call['arguments'] : array(), $s, $conversation);
            $results[] = array('id' => $call['id'], 'content' => (string) wp_json_encode($output), 'error' => is_array($output) && isset($output['error']));
        }
        return $results;
    }

    private static function registry(array $s): array {
        return (array) apply_filters('pmcai_tools', array(), $s);
    }
}
