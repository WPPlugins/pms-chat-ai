<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Pricing {
    const VERSION = '2026-10-31';

    public static function table(): array {
        return array(
            'gpt-6-luna' => array('input' => 0.10, 'cached' => 0.01, 'cache_write' => 0.125, 'output' => 0.50, 'long_after' => 272000, 'long_input' => 2.0, 'long_output' => 1.5),
            'gpt-5.6-luna' => array('input' => 0.20, 'cached' => 0.02, 'cache_write' => 0.25, 'output' => 1.20, 'long_after' => 272000, 'long_input' => 2.0, 'long_output' => 1.5),
            'gpt-6.1-sol' => array('input' => 2.00, 'cached' => 0.10, 'cache_write' => 2.50, 'output' => 10.00, 'long_after' => 272000, 'long_input' => 2.0, 'long_output' => 1.5),
            'claude-haiku-5-5' => array('input' => 0.10, 'cached' => 0.01, 'cache_write' => 0.125, 'output' => 0.50, 'long_after' => 100000, 'long_input' => 5.0, 'long_output' => 5.0),
            'claude-sonnet-5-5' => array('input' => 2.00, 'cached' => 0.20, 'cache_write' => 2.50, 'output' => 10.00, 'long_after' => 0, 'long_input' => 1.0, 'long_output' => 1.0),
        );
    }

    public static function known(string $model): bool {
        return isset(self::table()[$model]);
    }

    /**
     * @param array $usage input, cached, cache_write, output (reasoning is part of output)
     */
    public static function cost(string $model, array $usage): int {
        $price = self::table()[$model] ?? null;
        if ($price === null) return 0;
        $input = (int) ($usage['input'] ?? 0);
        $cached = (int) ($usage['cached'] ?? 0);
        $written = (int) ($usage['cache_write'] ?? 0);
        $output = (int) ($usage['output'] ?? 0);
        $prompt = $input + $cached + $written;
        $long = $price['long_after'] > 0 && $prompt > $price['long_after'];
        $in = $long ? $price['long_input'] : 1.0;
        $out = $long ? $price['long_output'] : 1.0;
        $micro = $input * $price['input'] * $in + $cached * $price['cached'] * $in + $written * $price['cache_write'] * $in + $output * $price['output'] * $out;
        return (int) ceil($micro);
    }

    /**
     * Upper bound reserved before a call: the whole prompt may be written to the prompt cache, which costs more
     * than plain input; the real cost (with cheaper cache reads) is settled from the reported usage.
     */
    public static function estimate(string $model, int $prompt_bytes, int $max_output): int {
        $tokens = (int) ceil($prompt_bytes / 2);
        $price = self::table()[$model] ?? null;
        $key = $price !== null && $price['cache_write'] > $price['input'] ? 'cache_write' : 'input';
        return self::cost($model, array($key => $tokens, 'output' => $max_output));
    }

    /** Share of the prompt tokens read from the prompt cache, 0–100. */
    public static function cached_share(int $input, int $cached): int {
        $total = $input + $cached;
        return $total > 0 ? (int) round($cached * 100 / $total) : 0;
    }

    public static function format(int $micro): string {
        return '$' . number_format($micro / 1000000, $micro > 0 && $micro < 10000 ? 4 : 2, '.', '');
    }
}
