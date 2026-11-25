<?php
namespace PMChatAI;

if (!defined('ABSPATH')) exit;

final class Setup {
    const OPTION = 'pmcai_setup_v1';

    public static function steps(): array {
        return array_keys(Sections::all());
    }

    public static function state(): array {
        $state = get_option(self::OPTION, null);
        $default = array('step' => 0, 'paused' => false, 'complete' => false, 'revision' => 1);
        if (!is_array($state)) return $default;
        $state = array_merge($default, array_intersect_key($state, $default));
        $state['step'] = max(0, min(count(self::steps()) - 1, (int) $state['step']));
        $state['paused'] = (bool) $state['paused'];
        $state['complete'] = (bool) $state['complete'];
        $state['revision'] = (int) $state['revision'];
        return $state;
    }

    public static function initialize(): void {
        if (get_option(self::OPTION, null) === null) add_option(self::OPTION, self::state(), '', false);
    }

    public static function pending(): bool {
        $state = self::state();
        return !$state['paused'] && !$state['complete'];
    }

    public static function current_section(): string {
        return self::steps()[self::state()['step']];
    }

    public static function navigate(string $action, int $revision): bool {
        $state = self::state();
        if ($revision !== $state['revision']) return false;
        $last = count(self::steps()) - 1;
        if (($state['paused'] || $state['complete']) && $action !== 'resume') return false;
        switch ($action) {
            case 'next':
                $state['step'] = min($last, $state['step'] + 1);
                break;
            case 'back':
                $state['step'] = max(0, $state['step'] - 1);
                break;
            case 'finish':
                if ($state['step'] !== $last) return false;
                $state['complete'] = true;
                break;
            case 'pause':
                $state['paused'] = true;
                break;
            case 'resume':
                if ($state['complete']) $state['step'] = 0;
                $state['paused'] = false;
                $state['complete'] = false;
                break;
            default:
                return false;
        }
        $state['revision']++;
        update_option(self::OPTION, $state, false);
        return true;
    }
}
