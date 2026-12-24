<?php

namespace ContentEgg\application\admin\import;

defined('ABSPATH') || exit;

use ContentEgg\application\components\CronLock;

/**
 * FeedAutoImportScheduler class file
 *
 * Wires feed auto-import to feed syncs and runs the hourly tick that keeps
 * enabled feeds fresh and moves new products into the import queue.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link    https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
final class FeedAutoImportScheduler
{
    public const CRON_TAG_TICK = 'cegg_feed_autoimport_tick';

    public static function initAction(): void
    {
        add_action(self::CRON_TAG_TICK, [__CLASS__, 'tick']);
    }

    public static function addScheduleEvent(): void
    {
        if (! wp_next_scheduled(self::CRON_TAG_TICK))
        {
            wp_schedule_event(time() + 300, 'hourly', self::CRON_TAG_TICK);
        }
    }

    public static function scheduleRunSoon(): void
    {
        $next = wp_next_scheduled(self::CRON_TAG_TICK);
        if ($next && $next <= time() + 60)
        {
            return;
        }

        wp_schedule_single_event(time() + 30, self::CRON_TAG_TICK);
    }

    public static function tick(): void
    {
        if (!CronLock::acquire('feed_autoimport', 15 * MINUTE_IN_SECONDS))
        {
            return;
        }

        try
        {
            @set_time_limit(600);

            (new FeedAutoImportService())->drain();
        }
        finally
        {
            CronLock::release('feed_autoimport');
        }

        if (!FeedAutoImportSettings::hasActive())
        {
            self::clearScheduleEvents();
        }
    }

    public static function clearScheduleEvents(): void
    {
        wp_clear_scheduled_hook(self::CRON_TAG_TICK);
    }

    public static function maybeAddScheduleEvent(): void
    {
        if (FeedAutoImportSettings::hasActive())
        {
            self::addScheduleEvent();
        }
    }
}
