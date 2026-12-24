<?php

namespace ContentEgg\application\admin\import;

defined('ABSPATH') || exit;

/**
 * FeedAutoImportPolicy class file
 *
 * The numbers behind feed auto-import: daily limit, per-tick cap and the
 * burst guard that pauses a rule instead of flooding the site when a feed
 * suddenly shows a large share of unseen IDs.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link    https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
final class FeedAutoImportPolicy
{
    const DEFAULT_DAILY_LIMIT = 20;
    const MIN_DAILY_LIMIT = 1;
    const MAX_DAILY_LIMIT = 500;
    const TICK_CAP = 50;
    const BURST_MIN = 200;
    const BURST_SHARE = 0.25;

    public static function isBurst(int $new_count, int $feed_count, int $min = self::BURST_MIN, float $share = self::BURST_SHARE): bool
    {
        return $new_count > $min && $new_count > $feed_count * $share;
    }

    public static function remainingBudget(int $daily_limit, int $queued_last_24h, int $tick_cap = self::TICK_CAP): int
    {
        return max(0, min($daily_limit - $queued_last_24h, $tick_cap));
    }

    public static function clampDailyLimit($value): int
    {
        if (!is_numeric($value))
            return self::DEFAULT_DAILY_LIMIT;

        return max(self::MIN_DAILY_LIMIT, min((int) $value, self::MAX_DAILY_LIMIT));
    }
}
