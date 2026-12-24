<?php

namespace ContentEgg\application\components\feed;

defined('\ABSPATH') || exit;

use ContentEgg\application\admin\import\FeedAutoImportSettings;
use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\models\FeedSeenModel;

/**
 * FeedTracking class file
 *
 * New in feeds tracking, turned on per feed by the user. While it is on, each
 * sync records the IDs the feed did not have before. Feed auto-import relies
 * on it, so tracking cannot be turned off while auto-import is on.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
final class FeedTracking
{
    const OPTION = 'cegg_feed_tracking';
    const ANOMALY_OPTION = 'cegg_feed_seen_anomaly';

    public static function isTracked(string $module_id): bool
    {
        return isset(self::all()[$module_id]);
    }

    public static function trackedModuleIds(): array
    {
        return array_map('strval', array_keys(self::all()));
    }

    public static function enabledAt(string $module_id): int
    {
        return (int) (self::all()[$module_id] ?? 0);
    }

    /**
     * Start tracking: everything in the feed now is the baseline.
     *
     * @throws \RuntimeException When the feed is not active or has no synced products.
     */
    public static function enable(string $module_id): void
    {
        if (self::isTracked($module_id))
            return;

        $modules = ModuleManager::getInstance()->getActiveFeedModules();
        $module = $modules[$module_id] ?? null;
        if (!$module || !$module->getLastImportDate() || !$module->getProductCount())
            throw new \RuntimeException('The feed has no synced products yet.');

        $seen = FeedSeenModel::model();
        $seen->deleteByModule($module_id);
        $seen->insertUnseen($module_id, $module->getProductModel()->tableName(), true, null, \current_time('mysql', true));

        $all = self::all();
        $all[$module_id] = time();
        \update_option(self::OPTION, $all, false);
    }

    /**
     * @throws \RuntimeException While feed auto-import is on for the feed.
     */
    public static function disable(string $module_id): void
    {
        if (FeedAutoImportSettings::get($module_id) !== null)
            throw new \RuntimeException('Used by auto-import. Turn off auto-import first.');

        self::forget($module_id);
    }

    /**
     * Drop the feed's tracking without checks (the module is being deleted).
     */
    public static function forget(string $module_id): void
    {
        $all = self::all();
        if (isset($all[$module_id]))
        {
            unset($all[$module_id]);
            \update_option(self::OPTION, $all, false);
        }

        self::setAnomaly($module_id, null);
        FeedSeenModel::model()->deleteByModule($module_id);
    }

    /**
     * The last ID change the guard swallowed for this feed.
     *
     * @return array{at: int, count: int}|null
     */
    public static function anomaly(string $module_id): ?array
    {
        $all = \get_option(self::ANOMALY_OPTION, array());

        return is_array($all) && isset($all[$module_id]) ? (array) $all[$module_id] : null;
    }

    public static function setAnomaly(string $module_id, ?array $anomaly): void
    {
        $all = \get_option(self::ANOMALY_OPTION, array());
        if (!is_array($all))
            $all = array();

        if ($anomaly === null)
        {
            if (!isset($all[$module_id]))
                return;
            unset($all[$module_id]);
        }
        else
        {
            $all[$module_id] = $anomaly;
        }

        \update_option(self::ANOMALY_OPTION, $all, false);
    }

    private static function all(): array
    {
        $stored = \get_option(self::OPTION, array());

        return is_array($stored) ? $stored : array();
    }
}
