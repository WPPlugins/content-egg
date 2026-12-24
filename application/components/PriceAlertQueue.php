<?php

namespace ContentEgg\application\components;

defined('\ABSPATH') || exit;

use ContentEgg\application\models\PriceAlertDailyModel;
use ContentEgg\application\models\PriceAlertModel;
use ContentEgg\application\PriceAlert;

/**
 * PriceAlertQueue class file
 *
 * The site-wide queue for price alert mail. The rows are the queue
 * (notify_date set); one Action Scheduler action, the drain, is the only
 * sender, so the rate limit holds however many posts trigger alerts at once.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceAlertQueue
{

    const GROUP = 'cegg_price_alert';
    const DRAIN_HOOK = 'cegg_price_alert_drain';
    const MAINTENANCE_HOOK = 'cegg_price_alert_maintenance';

    const BATCH_SIZE = 25;
    const DRAIN_INTERVAL = 60;
    const STUCK_AFTER = 86400;
    const INACTIVE_DAYS = 30;
    const STATS_YEARS = 2;

    public static function init(): void
    {
        \add_action(self::DRAIN_HOOK, array(__CLASS__, 'drain'));
        \add_action(self::MAINTENANCE_HOOK, array(__CLASS__, 'maintenance'));
        // Action Scheduler is ready from init onwards. Its own runs come through
        // admin-ajax, cron or the CLI; a visitor's page view has no use for the lookup.
        \add_action('init', array(__CLASS__, 'scheduleMaintenance'), 20);
    }

    /**
     * Recurring, in the same group as the drain. MaintenanceCron would not do:
     * it is scheduled on paid builds only.
     */
    public static function scheduleMaintenance(): void
    {
        if (!\is_admin() && !\wp_doing_cron() && !(defined('WP_CLI') && WP_CLI))
            return;

        if (!function_exists('as_schedule_recurring_action') || !function_exists('as_has_scheduled_action'))
            return;

        // Runs on every admin page load; a broken Action Scheduler store must not show there.
        try
        {
            if (!\as_has_scheduled_action(self::MAINTENANCE_HOOK, array(), self::GROUP))
                \as_schedule_recurring_action(time() + 300, HOUR_IN_SECONDS, self::MAINTENANCE_HOOK, array(), self::GROUP);
        }
        catch (\Throwable $e)
        {
            return;
        }
    }

    public static function clear(): void
    {
        if (!function_exists('as_unschedule_all_actions'))
            return;

        \as_unschedule_all_actions(self::DRAIN_HOOK, null, self::GROUP);
        \as_unschedule_all_actions(self::MAINTENANCE_HOOK, null, self::GROUP);
    }

    /**
     * Drops the waiting drains; the running one is in-progress and unaffected.
     */
    private static function cancelPending(): void
    {
        if (function_exists('as_unschedule_all_actions'))
            \as_unschedule_all_actions(self::DRAIN_HOOK, null, self::GROUP);
    }

    /**
     * Without Action Scheduler, or with the filter off (the emergency switch),
     * alerts go out inside the save through the same sender.
     */
    public static function useQueue(): bool
    {
        return function_exists('as_schedule_single_action') && (bool) \apply_filters('cegg_price_alert_use_queue', true);
    }

    /**
     * @param array $rows the matched rows
     * @param array $trigger unique_id, module_id and post_id of the offer that fired them
     * @return int rows queued
     */
    public static function enqueue(array $rows, array $trigger): int
    {
        $queued = PriceAlertModel::model()->markQueued(array_column($rows, 'id'), $trigger, \current_time('mysql'));
        if ($queued)
            self::ensureDrain();

        return $queued;
    }

    /**
     * A person who confirms while the price already sits at or below the target
     * would otherwise wait for another drop: the drop test is false when the
     * price rose a little since its last drop. The notify_date guard in
     * markQueued() keeps a double send out.
     *
     * @param array $alert the row just confirmed, active and not queued
     * @return bool whether the row was queued
     */
    public static function enqueueIfReached(array $alert): bool
    {
        if (!PriceAlertModel::schemaReady() || !PriceAlert::isPriceAlertAllowed(null, (string) ($alert['module_id'] ?? '')))
            return false;

        if ((int) ($alert['status'] ?? 0) !== PriceAlertModel::STATUS_ACTIVE || !empty($alert['notify_date']))
            return false;

        if ((int) ($alert['alert_type'] ?? 0) === PriceAlertModel::TYPE_BACK_IN_STOCK)
            return self::enqueueIfInStock($alert);

        $offer = ContentManager::getProductbyUniqueId((string) $alert['unique_id'], (string) $alert['module_id'], (int) $alert['post_id']);
        if (!$offer)
            return false;
        $offer += array('unique_id' => (string) $alert['unique_id']);

        if (!PriceAlertSender::targetReached($alert, $offer))
            return false;

        $trigger = array(
            'unique_id' => (string) $alert['unique_id'],
            'module_id' => (string) $alert['module_id'],
            'post_id' => (int) $alert['post_id'],
        );

        // The same switch as a price drop: without a queue nothing would send the row.
        $queued = self::useQueue() ? self::enqueue(array($alert), $trigger) : self::sendNow(array($alert), $trigger, $offer);

        return $queued > 0;
    }

    /**
     * A back-in-stock row confirmed while an offer of its post is already in
     * stock: the stock move it waits for has happened, and no save may come to
     * announce it (a late confirmation, a page cached while out of stock). The
     * cheapest offer that is in stock is the trigger, as on a save.
     *
     * @param array $alert the row just confirmed, active and not queued
     * @return bool whether the row was queued
     */
    private static function enqueueIfInStock(array $alert): bool
    {
        $data = ContentManager::getViewData((string) $alert['module_id'], (int) $alert['post_id']);
        $offers = PriceAlert::availableOffers(is_array($data) ? $data : array());
        if (!$offers)
            return false;

        uasort($offers, function ($a, $b)
        {
            return (float) $a['price'] <=> (float) $b['price'];
        });
        $offer = reset($offers);
        $trigger = array('unique_id' => (string) $offer['unique_id'], 'module_id' => (string) $alert['module_id'], 'post_id' => (int) $alert['post_id']);

        $queued = self::useQueue() ? self::enqueue(array($alert), $trigger) : self::sendNow(array($alert), $trigger, $offer);

        return $queued > 0;
    }

    /**
     * Without a queue the rows go out inside the save, one attempt each. They
     * are marked queued first so that a person with several rows gets one
     * message. Each row is claimed again before it is mailed, so a save that
     * lost a row to another one does not send it.
     *
     * @param array $rows the matched rows
     * @param array $trigger unique_id, module_id and post_id of the offer that fired them
     * @param array $offer that offer, as the save has it
     * @return int rows queued
     */
    public static function sendNow(array $rows, array $trigger, array $offer): int
    {
        $now = \current_time('mysql');
        $queued = PriceAlertModel::model()->markQueued(array_column($rows, 'id'), $trigger, $now);
        if (!$queued)
            return 0;

        PriceAlertSender::takeClosed();
        $closed = array();
        foreach ($rows as $row)
        {
            if (isset($closed[$row['id']]))
                continue;

            // markQueued() stamped this value; the claim compares against it.
            $row['notify_date'] = $now;
            $row['trigger_unique_id'] = $trigger['unique_id'];
            $row['trigger_module_id'] = $trigger['module_id'];
            $row['trigger_post_id'] = $trigger['post_id'];

            $outcome = PriceAlertSender::safeProcess($row, true, $offer);
            if ($outcome === PriceAlertSender::HALTED || $outcome === PriceAlertSender::STUCK)
                break;

            foreach (PriceAlertSender::takeClosed() as $id)
                $closed[$id] = true;
        }

        return $queued;
    }

    /**
     * Makes sure a drain is waiting.
     */
    public static function ensureDrain(int $delay = 0): void
    {
        if (!function_exists('as_schedule_single_action'))
            return;

        // The rows stay queued whatever Action Scheduler does (its store can
        // throw), and the hourly maintenance starts the drain again. The caller
        // may be a post save, which must not break.
        try
        {
            // Pending only: Action Scheduler marks the running action as in-progress
            // before executing it, and as_next_scheduled_action() counts that one
            // too - so a drain asking for its successor would see itself and the
            // chain would stop after the first run.
            $pending = function_exists('as_get_scheduled_actions') ? \as_get_scheduled_actions(array(
                'hook' => self::DRAIN_HOOK,
                'group' => self::GROUP,
                'status' => \ActionScheduler_Store::STATUS_PENDING,
                'per_page' => 1,
            ), 'ids') : array();

            if (!$pending)
                \as_schedule_single_action(time() + $delay, self::DRAIN_HOOK, array(), self::GROUP);
        }
        catch (\Throwable $e)
        {
            return;
        }
    }

    /**
     * Sends up to one batch of due rows, oldest first.
     */
    public static function drain(): void
    {
        if (!PriceAlertModel::schemaReady() || !PriceAlert::isPriceAlertAllowed())
            return;

        $limit = max(1, (int) \apply_filters('cegg_price_alert_batch_size', self::BATCH_SIZE));
        $model = PriceAlertModel::model();

        $rows = $model->due($limit, \current_time('mysql'));

        // Before the loop: if PHP dies mid-batch the chain must not die with it,
        // and the rows left in this batch are still queued.
        if ($rows)
            self::ensureDrain(self::DRAIN_INTERVAL);

        PriceAlertSender::takeClosed();
        $closed = array();
        foreach ($rows as $row)
        {
            // Finished along with another row of the same person.
            if (isset($closed[$row['id']]))
                continue;

            $outcome = PriceAlertSender::safeProcess($row);

            // A mail went out whose state could not be saved. Mailing on would
            // risk the same again, and when even the parking write failed the
            // row is still due, so the successor must not run either.
            if ($outcome === PriceAlertSender::STUCK)
            {
                self::cancelPending();
                return;
            }
            if ($outcome === PriceAlertSender::HALTED)
                break;

            foreach (PriceAlertSender::takeClosed() as $id)
                $closed[$id] = true;
        }

        // Future rows too: a retry waits for its time, and nothing else would wake it.
        if ($model->queuedCount())
            self::ensureDrain(self::DRAIN_INTERVAL);
    }

    /**
     * Hourly: restarts a drain that has gone missing, and cleans up.
     */
    public static function maintenance(): void
    {
        if (!PriceAlertModel::schemaReady())
            return;

        $model = PriceAlertModel::model();
        $now = \current_time('mysql');

        if (PriceAlert::isPriceAlertAllowed() && $model->due(1, $now))
            self::ensureDrain();

        // Unconfirmed links already in inboxes keep working for a while after the update.
        $from = (string) \get_option('cegg_price_alert_cleanup_from', '');
        // Written as a date; a plain timestamp must not be compared as text.
        if (ctype_digit($from))
            $from = date('Y-m-d H:i:s', (int) $from);
        if ($from === '' || $from <= $now)
            $model->deleteStaleInactive(date('Y-m-d H:i:s', strtotime($now) - self::INACTIVE_DAYS * 86400));

        // Finished rows keep the address; on a quiet site no save comes to trim them.
        $model->cleanOld(PriceAlertModel::CLEAN_DELETED_DAYS);

        // Alerts whose post was deleted for good can never fire.
        $model->deleteOrphans();

        PriceAlertDailyModel::model()->prune(date('Y-m-d', strtotime($now) - self::STATS_YEARS * 365 * 86400));
    }
}
