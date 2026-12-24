<?php

namespace ContentEgg\application\admin\import;

defined('ABSPATH') || exit;

/**
 * FeedAutoImportSettings class file
 *
 * Feed auto-import rules, at most one per feed module, kept in a single
 * non-autoloaded option keyed by module ID.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link    https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
final class FeedAutoImportSettings
{
    const OPTION = 'cegg_feed_autoimport';

    const PAUSED_BURST = 'burst';
    const PAUSED_PRESET_MISSING = 'preset_missing';

    /** 'notify' is reserved for a later review-first mode. */
    const MODE_AUTO = 'auto';

    public static function normalize(array $raw): array
    {
        $paused = (string) ($raw['paused'] ?? '');
        if (!in_array($paused, array(self::PAUSED_BURST, self::PAUSED_PRESET_MISSING), true))
            $paused = '';

        return array(
            'enabled'       => !empty($raw['enabled']),
            'mode'          => self::MODE_AUTO,
            'preset_id'     => max(0, (int) ($raw['preset_id'] ?? 0)),
            'daily_limit'   => FeedAutoImportPolicy::clampDailyLimit($raw['daily_limit'] ?? null),
            'enabled_at'    => (int) ($raw['enabled_at'] ?? 0),
            'paused'        => $paused,
            'last_scan_at'  => (int) ($raw['last_scan_at'] ?? 0),
            'last_scan_new' => (int) ($raw['last_scan_new'] ?? 0),
            'burst_count'   => (int) ($raw['burst_count'] ?? 0),
        );
    }

    public static function all(): array
    {
        $stored = \get_option(self::OPTION, array());

        return is_array($stored) ? $stored : array();
    }

    public static function get(string $module_id): ?array
    {
        $all = self::all();

        return isset($all[$module_id]) && is_array($all[$module_id]) ? self::normalize($all[$module_id]) : null;
    }

    public static function save(string $module_id, array $rule): void
    {
        $all = self::all();
        $all[$module_id] = self::normalize($rule);
        \update_option(self::OPTION, $all, false);
    }

    /**
     * Change fields of an existing rule. Work that read the rule earlier (a
     * sync, a tick) uses this, so a rule turned off meanwhile stays off.
     */
    public static function update(string $module_id, array $changes): void
    {
        $rule = self::get($module_id);
        if ($rule === null)
            return;

        self::save($module_id, array_merge($rule, $changes));
    }

    public static function delete(string $module_id): void
    {
        $all = self::all();
        if (!isset($all[$module_id]))
            return;

        unset($all[$module_id]);
        \update_option(self::OPTION, $all, false);
    }

    /**
     * Module IDs whose rule is on and not paused.
     */
    public static function activeModuleIds(): array
    {
        $ids = array();
        foreach (self::all() as $module_id => $raw)
        {
            $rule = self::normalize(is_array($raw) ? $raw : array());
            if ($rule['enabled'] && $rule['paused'] === '')
                $ids[] = (string) $module_id;
        }

        return $ids;
    }

    public static function hasActive(): bool
    {
        return (bool) self::activeModuleIds();
    }
}
