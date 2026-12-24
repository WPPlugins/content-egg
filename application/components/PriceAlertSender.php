<?php

namespace ContentEgg\application\components;

defined('\ABSPATH') || exit;

use ContentEgg\application\admin\GeneralConfig;
use ContentEgg\application\components\pricehistory\TrackedItems;
use ContentEgg\application\models\PriceAlertDailyModel;
use ContentEgg\application\models\PriceAlertModel;
use ContentEgg\application\models\PriceHistoryModel;
use ContentEgg\application\PriceAlert;

/**
 * PriceAlertSender class file
 *
 * Sends one queued price alert: re-checks that the send still holds, mails,
 * and writes the outcome. The drain calls it for every row; the synchronous
 * path calls it for the rows an offer just matched.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceAlertSender
{

    const SEND = 'send';
    const RELEASE = 'release';

    const SENT = 'sent';
    const RELEASED = 'released';
    const RETRY = 'retry';
    const FAILED = 'failed';
    // The mail went out but its "sent" state could not be saved. HALTED: the row
    // was parked by a second, smaller write. STUCK: even that failed, so the row
    // is still due and another run would mail it again.
    const HALTED = 'halted';
    const STUCK = 'stuck';
    // Another run holds the row: it is that run's to send.
    const SKIPPED = 'skipped';

    // Seconds a claimed row stays out of the queue. A run that dies leaves the
    // row due again after this.
    const LEASE = 900;

    // Seconds to wait after the 1st, 2nd and 3rd failed attempt. The 4th is final.
    const RETRY_DELAYS = array(900, 3600, 21600);

    private static $closed = array();

    /**
     * Whether a post still has a page for the alerts on it: published, of a
     * public type that Content Egg is on for (General > Post types). The rows
     * of a post that is not stay as they are and come back with the post.
     * A site with its own idea of a retired page, an archive post type or a
     * meta flag, says so with cegg_price_alert_post_available.
     */
    public static function postAvailable(int $post_id): bool
    {
        $post = $post_id ? \get_post($post_id) : null;

        $available = $post
            && $post->post_status === 'publish'
            && \is_post_type_viewable($post->post_type)
            && in_array($post->post_type, (array) GeneralConfig::getInstance()->option('post_types'), true);

        return (bool) \apply_filters('cegg_price_alert_post_available', $available, $post_id, $post);
    }

    /**
     * Whether the send still holds. When it does not the row is released and
     * stays active: the price may come back.
     */
    public static function decide(array $alert, ?array $offer, bool $post_available, bool $excluded): string
    {
        if (!$post_available || $offer === null)
            return self::RELEASE;

        if ((int) ($alert['status'] ?? 0) !== PriceAlertModel::STATUS_ACTIVE)
            return self::RELEASE;

        if ((int) ($offer['stock_status'] ?? ContentProduct::STOCK_STATUS_UNKNOWN) === ContentProduct::STOCK_STATUS_OUT_OF_STOCK || $excluded)
            return self::RELEASE;

        // Back in stock waits for stock, not for a price.
        if ((int) ($alert['alert_type'] ?? 0) === PriceAlertModel::TYPE_BACK_IN_STOCK)
            return self::SEND;

        $target = (float) ($alert['price'] ?? 0);
        $price = (float) ($offer['price'] ?? 0);

        return $target > 0 && $price > 0 && $price <= $target ? self::SEND : self::RELEASE;
    }

    /**
     * Whether an offer has reached the row's target now. The same test as the
     * send, so a row queued on this answer is not released by the drain. A
     * back-in-stock row has no target to reach.
     */
    public static function targetReached(array $alert, array $offer): bool
    {
        if ((int) ($alert['alert_type'] ?? 0) === PriceAlertModel::TYPE_BACK_IN_STOCK)
            return false;

        $post_id = (int) $alert['post_id'];

        return self::decide($alert, $offer, self::postAvailable($post_id), OfferCondition::excludedFromBestPrice($offer)) === self::SEND;
    }

    /**
     * Seconds until the next attempt after the given failed attempt, 0 when
     * that attempt was the last.
     */
    public static function retryDelay(int $attempts): int
    {
        return self::RETRY_DELAYS[$attempts - 1] ?? 0;
    }

    /**
     * The columns to write after a failed attempt. $attempts counts the one
     * that just failed. A final failure (the last attempt, or the only one on
     * the synchronous path) leaves the queue and sets retry_below, so the row
     * does not cycle on every save at a price that keeps failing.
     */
    public static function failureChanges(int $attempts, bool $sync, float $current_price, string $now, string $error): array
    {
        // A mail plugin's message may hold bytes the column refuses; a failed write
        // here would stop the attempts from advancing.
        $error = \wp_check_invalid_utf8($error, true);
        // Invalid UTF-8 makes the pattern fail with null; keep the text as it is then.
        $error = trim(preg_replace('/\s+/u', ' ', $error) ?? $error);
        $changes = array('last_error' => \mb_substr($error, 0, 255));

        $delay = self::retryDelay($attempts);
        if ($sync || $delay === 0)
        {
            $changes['notify_date'] = null;
            $changes['attempts'] = 0;
            $changes['retry_below'] = $current_price;

            return $changes;
        }

        $changes['attempts'] = $attempts;
        // UTC arithmetic, so a daylight saving change cannot shift the retry.
        $changes['notify_date'] = (new \DateTime($now, new \DateTimeZone('UTC')))->modify('+' . $delay . ' seconds')->format('Y-m-d H:i:s');

        return $changes;
    }

    /**
     * @param array $alert the row, with its trigger_* columns set
     * @param bool $sync true on the synchronous path: one attempt, then final
     * @param array|null $offer the offer in hand. The synchronous path passes it,
     * because it runs inside the save, before the stored data can be read back.
     * @return string sent, released, retry, failed, skipped, halted or stuck; on
     * the last two the caller must stop its run
     */
    public static function processRow(array $alert, bool $sync = false, ?array $offer = null): string
    {
        $model = PriceAlertModel::model();
        $id = (int) $alert['id'];
        $now = \current_time('mysql');

        // Before anything is read or sent: of two overlapping runs only the one
        // that moves notify_date mails this row. UTC arithmetic, as the retry.
        $read = (string) ($alert['notify_date'] ?? '');
        $lease = (new \DateTime($now, new \DateTimeZone('UTC')))->modify('+' . self::LEASE . ' seconds')->format('Y-m-d H:i:s');
        if ($read === '' || !$model->claim($id, $read, $lease))
            return self::SKIPPED;
        $alert['notify_date'] = $lease;

        $unique_id = (string) (!empty($alert['trigger_unique_id']) ? $alert['trigger_unique_id'] : $alert['unique_id']);
        $module_id = (string) (!empty($alert['trigger_module_id']) ? $alert['trigger_module_id'] : $alert['module_id']);
        $post_id = (int) (!empty($alert['trigger_post_id']) ? $alert['trigger_post_id'] : $alert['post_id']);
        // The row as the mailer and the siblings query see it.
        $alert['trigger_unique_id'] = $unique_id;
        $alert['trigger_module_id'] = $module_id;
        $alert['trigger_post_id'] = $post_id;

        if ($offer === null)
            $offer = ContentManager::getProductbyUniqueId($unique_id, $module_id, $post_id) ?: null;
        if ($offer !== null)
            $offer += array('unique_id' => $unique_id);

        // Also a module the owner stopped tracking (Price History > Modules):
        // rows queued before the switch are released, not mailed.
        $excluded = TrackedItems::isExcluded($module_id) || ($offer !== null && OfferCondition::excludedFromBestPrice($offer));
        if (self::decide($alert, $offer, self::postAvailable($post_id), $excluded) === self::RELEASE)
        {
            $model->change($id, array('notify_date' => null, 'attempts' => 0));

            return self::RELEASED;
        }

        $sent = null;
        $error = '';

        // A site can take the mail over: non-null replaces it, true counts as sent.
        $pre = \apply_filters('cegg_price_alert_pre_send', null, $alert, $offer);
        if ($pre !== null)
        {
            $sent = (bool) $pre;
            $error = 'cegg_price_alert_pre_send returned false';
        }
        else
        {
            $key = (int) ($alert['alert_type'] ?? 0) === PriceAlertModel::TYPE_BACK_IN_STOCK ? PriceAlertMailer::KEY_BACK_IN_STOCK : PriceAlertMailer::KEY_ALERT;
            $previous = PriceHistoryModel::model()->getPreviousPriceValue($offer['unique_id'], $module_id);
            $mail = PriceAlertMailer::render($key, $alert, $offer, array(
                'post_id' => $post_id,
                'previous_price' => $previous ? (float) $previous : null,
            ));

            $sent = PriceAlert::mail($alert['email'], $mail['subject'], $mail['html'], $mail['headers'], array(), $mail['text'], $mail['site_name_sender']);
            $error = PriceAlert::lastMailError();
        }

        if ($sent)
        {
            $saved = $model->change($id, array(
                'status' => PriceAlertModel::STATUS_DELETED,
                'complet_date' => $now,
                'notify_date' => null,
                'attempts' => 0,
                'last_error' => '',
            ));

            if ($saved)
            {
                // Before the hook: a listener that throws must not leave them queued.
                self::$closed = array_merge(self::$closed, $model->closeSiblings($alert, $now));
                $outcome = self::SENT;
            }
            else
            {
                // The person has the mail, and the row is still due: the next run
                // would send it again. A smaller write may still go through; it also
                // sets retry_below, so a later save at this price cannot queue it.
                $parked = $model->change($id, array(
                    'notify_date' => null,
                    'attempts' => 0,
                    'retry_below' => (float) ($offer['price'] ?? 0),
                    'last_error' => 'Mail sent, but the sent state could not be saved',
                ));
                $outcome = $parked ? self::HALTED : self::STUCK;
            }

            PriceAlertDailyModel::model()->bump('sent');
            try
            {
                \do_action('cegg_price_alert_sent', $alert, $offer);
            }
            catch (\Throwable $e)
            {
                // The mail went out and its state is written; a failure here is not a failed send.
            }

            return $outcome;
        }

        return self::fail($alert, $sync, (float) ($offer['price'] ?? 0), $now, $error);
    }

    /**
     * processRow() for a caller that must go on whatever happens: an exception
     * (a mail plugin, unreadable post meta) counts as a failed attempt, so one
     * bad row cannot block the queue or break the save that triggered it.
     */
    public static function safeProcess(array $alert, bool $sync = false, ?array $offer = null): string
    {
        try
        {
            return self::processRow($alert, $sync, $offer);
        }
        catch (\Throwable $e)
        {
            try
            {
                // The offer may be unknown here; the target is the nearest price there is.
                $price = (float) ($offer['price'] ?? $alert['price'] ?? 0);

                return self::fail($alert, $sync, $price, \current_time('mysql'), $e->getMessage() !== '' ? $e->getMessage() : get_class($e));
            }
            catch (\Throwable $inner)
            {
                // The database is the likely cause; the row keeps its place and is tried again.
                return self::RETRY;
            }
        }
    }

    /**
     * Ids of the rows the last sends finished along with their own, and forget
     * them. A loop over a batch skips these: the row in memory is stale.
     */
    public static function takeClosed(): array
    {
        $ids = self::$closed;
        self::$closed = array();

        return $ids;
    }

    private static function fail(array $alert, bool $sync, float $price, string $now, string $error): string
    {
        $attempts = (int) ($alert['attempts'] ?? 0) + 1;
        $changes = self::failureChanges($attempts, $sync, $price, $now, $error);
        PriceAlertModel::model()->change((int) $alert['id'], $changes);

        if (!array_key_exists('retry_below', $changes))
            return self::RETRY;

        PriceAlertDailyModel::model()->bump('failed');
        \do_action('cegg_price_alert_failed', $alert, $changes['last_error']);

        return self::FAILED;
    }
}
