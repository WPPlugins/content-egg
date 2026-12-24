<?php

namespace ContentEgg\application\components\feed;

defined('\ABSPATH') || exit;

use ContentEgg\application\admin\import\FeedAutoImportPolicy;
use ContentEgg\application\admin\import\FeedAutoImportScheduler;
use ContentEgg\application\admin\import\FeedAutoImportSettings;
use ContentEgg\application\components\ContentProduct;
use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\models\FeedSeenModel;
use ContentEgg\application\models\ProductModel;
use ContentEgg\application\Plugin;

/**
 * FeedNewItems class file
 *
 * New in feeds: records the IDs a tracked feed gains on each sync, and
 * answers "what appeared since <date>" for the agent ability and the admin tab.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
final class FeedNewItems
{
    const MAX_DAYS = 90;
    const DEFAULT_PER_PAGE = 50;
    const MAX_PER_PAGE = 100;

    public static function initAction(): void
    {
        \add_action('cegg_feed_products_synced', array(__CLASS__, 'onFeedSynced'), 10, 2);
    }

    /**
     * Runs inside the feed import after the new catalog is swapped in. A
     * failure here must never fail that sync.
     */
    public static function onFeedSynced($module_id, $product_count): void
    {
        try
        {
            self::track((string) $module_id, (int) $product_count);
        }
        catch (\Throwable $e)
        {
            error_log('Content Egg feed tracking failed for ' . $module_id . ': ' . $e->getMessage());
        }
    }

    /**
     * "since" as a UTC timestamp: a date (midnight in $tz) or a datetime
     * ($tz unless it carries an offset), no earlier than MAX_DAYS ago.
     *
     * @return int|null Null when it is not a valid date.
     */
    public static function parseSince(string $since, \DateTimeZone $tz, int $now): ?int
    {
        $since = trim($since);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(.*)$/s', $since, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]))
            return null;

        try
        {
            $date = $m[4] === ''
                ? new \DateTimeImmutable($since . ' 00:00:00', $tz)
                : new \DateTimeImmutable($since, $tz);
        }
        catch (\Exception $e)
        {
            return null;
        }

        return max($date->getTimestamp(), $now - self::MAX_DAYS * 86400);
    }

    /**
     * @return array{0: int, 1: int} page, per page
     */
    public static function clampPaging($page, $per_page): array
    {
        $page = is_numeric($page) ? max(1, (int) $page) : 1;
        $per_page = is_numeric($per_page) ? max(1, min((int) $per_page, self::MAX_PER_PAGE)) : self::DEFAULT_PER_PAGE;

        return array($page, $per_page);
    }

    /**
     * Items that first appeared in tracked feeds at or after "since" and are
     * still in their feed, newest first.
     *
     * @param array $args since (required), module_id, search, page, per_page
     * @return array{items: array, total: int, page: int, per_page: int, notes: string[]}
     * @throws \InvalidArgumentException On a bad "since" or an untracked module_id.
     */
    public static function find(array $args): array
    {
        $since = self::parseSince((string) ($args['since'] ?? ''), \wp_timezone(), time());
        if ($since === null)
            throw new \InvalidArgumentException('since must be a date like 2026-11-01 or a datetime.');

        list($page, $per_page) = self::clampPaging($args['page'] ?? null, $args['per_page'] ?? null);
        $search = trim((string) ($args['search'] ?? ''));
        $only = trim((string) ($args['module_id'] ?? ''));

        if ($only !== '' && !FeedTracking::isTracked($only))
            throw new \InvalidArgumentException(self::untrackedMessage($only));

        $modules = self::trackedModules($only);
        $feeds = array();
        foreach ($modules as $module_id => $module)
            $feeds[$module_id] = $module->getProductModel()->tableName();

        $seen = FeedSeenModel::model();
        $since_gmt = gmdate('Y-m-d H:i:s', $since);
        $rows = $seen->findNew($feeds, $since_gmt, $search, $per_page, ($page - 1) * $per_page);
        $attached = self::attachedPosts($rows);

        $items = array();
        foreach ($rows as $row)
            $items[] = self::toItem($row, $modules[$row['module_id']], $attached[$row['module_id']][(string) $row['product_id']] ?? array());

        return array(
            'items'    => $items,
            'total'    => $seen->countNew($feeds, $since_gmt, $search),
            'page'     => $page,
            'per_page' => $per_page,
            'notes'    => self::notes($modules, $since),
        );
    }

    /**
     * Bound the history of feeds that rotate their IDs. A normal feed is left
     * alone; one holding more than 3 x its size (and 10,000 rows) is trimmed
     * back to 2 x, forgetting the oldest IDs that are gone from the feed.
     *
     * @return int Rows deleted.
     */
    public static function runRetention(): int
    {
        $seen = FeedSeenModel::model();
        $deleted = 0;

        foreach (self::trackedModules() as $module_id => $module)
        {
            $feed_count = (int) $module->getProductCount();
            // An empty catalog is a broken sync, not a feed that rotates its IDs.
            if ($feed_count === 0)
                continue;

            $rows = $seen->countRows($module_id);
            if ($rows > 3 * $feed_count && $rows > 10000)
                $deleted += $seen->prune($module_id, $module->getProductModel()->tableName(), 2 * $feed_count);
        }

        return $deleted;
    }

    public static function csvHeader(): array
    {
        return array('Title', 'Price', 'Currency', 'Stock', 'EAN', 'Brand', 'Category', 'Feed ID', 'Feed', 'First seen', 'URL', 'Posts');
    }

    /**
     * One CSV line for an item from find(). Text that a spreadsheet would run
     * as a formula gets a leading quote.
     */
    public static function csvRow(array $item, \DateTimeZone $tz): array
    {
        $text = static function ($value): string
        {
            $value = (string) $value;
            return $value !== '' && strpos("=+-@\t\r", $value[0]) !== false ? "'" . $value : $value;
        };

        $first_seen = (new \DateTimeImmutable($item['first_seen_at']))->setTimezone($tz)->format('Y-m-d H:i');

        return array(
            $text($item['title']),
            $item['price'] === null ? '' : number_format((float) $item['price'], 2, '.', ''),
            $text($item['currency']),
            $item['in_stock'] ? 'In stock' : 'Out of stock',
            $text($item['ean']),
            $text($item['brand']),
            $text($item['category']),
            $text($item['feed_id']),
            $text($item['feed_name']),
            $first_seen,
            $text($item['url']),
            implode(' ', array_map('intval', $item['attached_to'])),
        );
    }

    public static function untrackedMessage(string $module_id): string
    {
        return sprintf('Tracking is off for %s. Ask the user to turn it on in Content Egg → Product Import → New in feeds.', $module_id);
    }

    /**
     * Active feed modules with tracking on, keyed by module id.
     */
    public static function trackedModules(string $only = ''): array
    {
        $modules = array();
        foreach (ModuleManager::getInstance()->getActiveFeedModules() as $module_id => $module)
        {
            $module_id = (string) $module_id;
            if (($only === '' || $only === $module_id) && FeedTracking::isTracked($module_id))
                $modules[$module_id] = $module;
        }

        return $modules;
    }

    private static function toItem(array $row, $module, array $post_ids): array
    {
        $product = !empty($row['product']) ? @unserialize($row['product'], array('allowed_classes' => false)) : array();
        $currency = is_array($product) && !empty($product['currency']) ? (string) $product['currency'] : (string) $module->config('currency');

        return array(
            'module_id'     => (string) $row['module_id'],
            'feed_name'     => (string) $module->getName(),
            'feed_id'       => (string) $row['product_id'],
            'title'         => (string) $row['title'],
            'price'         => $row['price'] !== null ? (float) $row['price'] : null,
            'currency'      => $currency,
            'in_stock'      => (int) $row['stock_status'] !== ContentProduct::STOCK_STATUS_OUT_OF_STOCK,
            'ean'           => (string) $row['ean'],
            'brand'         => (string) $row['brand'],
            'category'      => (string) $row['category'],
            'url'           => (string) $row['orig_url'],
            'first_seen_at' => gmdate('Y-m-d\TH:i:s\Z', strtotime($row['first_seen_at'] . ' UTC')),
            'attached_to'   => $post_ids,
        );
    }

    /**
     * Posts that already carry each offer, from the product index.
     *
     * @return array<string, array<string, int[]>> module_id => feed id => post ids (at most 5)
     */
    private static function attachedPosts(array $rows): array
    {
        $by_module = array();
        foreach ($rows as $row)
            $by_module[$row['module_id']][] = (string) $row['product_id'];

        $db = ProductModel::model()->getDb();
        $table = ProductModel::model()->tableName();
        $attached = array();
        foreach ($by_module as $module_id => $ids)
        {
            $placeholders = implode(',', array_fill(0, count($ids), '%s'));
            $found = $db->get_results($db->prepare(
                // The index can lag behind deleted posts; only posts that exist count.
                'SELECT DISTINCT i.unique_id, i.post_id FROM `' . $table . '` i JOIN `' . $db->posts . "` p ON p.ID = i.post_id AND p.post_status NOT IN ('trash','auto-draft')"
                    . ' WHERE i.module_id = %s AND i.unique_id IN (' . $placeholders . ') ORDER BY i.post_id',
                ...array_merge(array($module_id), $ids)
            ), \ARRAY_A) ?: array();

            foreach ($found as $f)
            {
                $list = &$attached[$module_id][(string) $f['unique_id']];
                if (count((array) $list) < 5)
                    $list[] = (int) $f['post_id'];
                unset($list);
            }
        }

        return $attached;
    }

    private static function notes(array $modules, int $since): array
    {
        if (!FeedTracking::trackedModuleIds())
            return array('No feed is tracked. Ask the user to turn tracking on in Content Egg → Product Import → New in feeds.');

        $notes = array();
        foreach ($modules as $module_id => $module)
        {
            $enabled_at = FeedTracking::enabledAt($module_id);
            if ((int) $module->getLastImportDate() < $enabled_at)
            {
                $notes[] = sprintf(
                    '%s (%s) has not synced since tracking started on %s; new products show up after its next sync.',
                    $module->getName(),
                    $module_id,
                    \wp_date('Y-m-d', $enabled_at)
                );
            }

            $anomaly = FeedTracking::anomaly($module_id);
            if ($anomaly && (int) $anomaly['at'] >= $since)
            {
                $notes[] = sprintf(
                    '%s (%s) changed its product IDs on %s; %d items were treated as existing.',
                    $module->getName(),
                    $module_id,
                    \wp_date('Y-m-d', (int) $anomaly['at']),
                    (int) $anomaly['count']
                );
            }
        }

        return $notes;
    }

    private static function track(string $module_id, int $product_count): void
    {
        if (!FeedTracking::isTracked($module_id))
            return;

        $seen = FeedSeenModel::model();
        $feed_table = ModuleManager::getInstance()->factory($module_id)->getProductModel()->tableName();
        $now_ts = time();
        $now = \gmdate('Y-m-d H:i:s', $now_ts);

        if ($seen->countRows($module_id) === 0)
        {
            $seen->insertUnseen($module_id, $feed_table, true, null, $now);
            return;
        }

        $count = $seen->countUnseen($module_id, $feed_table);

        $threshold = (array) \apply_filters(
            'cegg_feed_id_change_threshold',
            array('min' => FeedAutoImportPolicy::BURST_MIN, 'share' => FeedAutoImportPolicy::BURST_SHARE),
            $module_id
        );
        $min   = (int) ($threshold['min'] ?? FeedAutoImportPolicy::BURST_MIN);
        $share = (float) ($threshold['share'] ?? FeedAutoImportPolicy::BURST_SHARE);

        $autoimport = Plugin::isPro() && in_array($module_id, FeedAutoImportSettings::activeModuleIds(), true);

        $new_count = 0;
        if (FeedAutoImportPolicy::isBurst($count, $product_count, $min, $share))
        {
            $seen->insertUnseen($module_id, $feed_table, true, null, $now);
            FeedTracking::setAnomaly($module_id, array('at' => time(), 'count' => $count));

            if ($autoimport)
                FeedAutoImportSettings::update($module_id, array('paused' => FeedAutoImportSettings::PAUSED_BURST, 'burst_count' => $count));
        }
        elseif ($count > 0)
        {
            $new_count = $seen->insertUnseen($module_id, $feed_table, false, $autoimport ? FeedSeenModel::AI_NEW : null, $now);

            if ($autoimport && $new_count > 0)
                FeedAutoImportScheduler::scheduleRunSoon();
        }

        FeedAutoImportSettings::update($module_id, array('last_scan_at' => time(), 'last_scan_new' => $new_count));

        if ($new_count > 0)
            \do_action('cegg_feed_new_items_found', $module_id, $new_count, $now_ts);
    }
}
