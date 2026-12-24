<?php

namespace ContentEgg\application\admin\import;

use ContentEgg\application\components\ContentManager;
use ContentEgg\application\components\feed\FeedImportPendingException;
use ContentEgg\application\components\feed\FeedTracking;
use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\models\FeedSeenModel;
use ContentEgg\application\models\ImportQueueModel;

defined('ABSPATH') || exit;

/**
 * FeedAutoImportService class file
 *
 * Feed auto-import: products that appear in a feed after the user turned the
 * feature on are queued through the regular import queue with the rule's
 * preset. Products present at that moment are the baseline and are left to
 * Import All.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link    https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
final class FeedAutoImportService
{
    private FeedSeenModel $seen;

    public function __construct()
    {
        $this->seen = FeedSeenModel::model();
    }

    /**
     * Turn auto-import on: everything in the feed right now becomes known.
     *
     * @throws \RuntimeException When the feed is not active, not synced yet, or the preset is missing.
     */
    public function enable(string $module_id, int $preset_id, $daily_limit): void
    {
        $module = $this->activeFeedModule($module_id);
        if (!$module)
            throw new \RuntimeException('The feed module is not active.');

        if (!$module->getLastImportDate() || !$module->getProductCount())
            throw new \RuntimeException('The feed has no synced products yet.');

        if (!$this->presetExists($preset_id))
            throw new \RuntimeException('Preset not found.');

        // Everything the feed has now is left to Import All.
        FeedTracking::enable($module_id);
        $this->seen->setAiStatusAll($module_id, FeedSeenModel::AI_KNOWN);

        FeedAutoImportSettings::save($module_id, array(
            'enabled'     => true,
            'preset_id'   => $preset_id,
            'daily_limit' => $daily_limit,
            'enabled_at'  => time(),
        ));

        FeedAutoImportScheduler::addScheduleEvent();
    }

    public function disable(string $module_id): void
    {
        FeedAutoImportSettings::delete($module_id);
        // Tracking and its history stay; only auto-import's state goes.
        $this->seen->setAiStatusAll($module_id, null);

        if (!FeedAutoImportSettings::hasActive())
            FeedAutoImportScheduler::clearScheduleEvents();
    }

    /**
     * Move new products of every active rule into the import queue.
     */
    public function drain(): void
    {
        $modules = ModuleManager::getInstance()->getActiveFeedModules();

        foreach (FeedAutoImportSettings::activeModuleIds() as $module_id)
        {
            if (!isset($modules[$module_id]))
                continue;

            try
            {
                $this->drainModule($module_id, (array) FeedAutoImportSettings::get($module_id));
            }
            catch (\Throwable $e)
            {
                error_log('Content Egg feed auto-import failed for ' . $module_id . ': ' . $e->getMessage());
            }
        }
    }

    /**
     * @return int Jobs queued.
     */
    public function drainModule(string $module_id, array $rule): int
    {
        $module = ModuleManager::getInstance()->factory($module_id);

        // Feed syncs only run when something queries the module; an enabled
        // rule is reason enough to keep the catalog fresh.
        try
        {
            $module->maybeScheduleImport();
        }
        catch (FeedImportPendingException $e)
        {
        }
        catch (\Throwable $e)
        {
        }

        $preset_id = (int) $rule['preset_id'];
        if (!$this->presetExists($preset_id))
        {
            FeedAutoImportSettings::update($module_id, array('paused' => FeedAutoImportSettings::PAUSED_PRESET_MISSING));
            return 0;
        }
        $preset = PresetRepository::get($preset_id);
        $post_type = (string) ($preset['post_type'] ?? 'post');

        $since = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
        $budget = FeedAutoImportPolicy::remainingBudget((int) $rule['daily_limit'], $this->seen->countQueuedSince($module_id, $since));

        $queue = ImportQueueModel::model();
        $queued = 0;
        $feed_table = $module->getProductModel()->tableName();
        foreach ($this->seen->takeAiNew($module_id, $feed_table, $budget) as $row)
        {
            try
            {
                $product = $this->fetchProduct($module_id, (string) $row['product_id']);
            }
            catch (\Throwable $e)
            {
                $product = null;
            }

            if (!$product)
            {
                // In the feed but not found by its ID (e.g. an ID the keyword
                // parser cannot carry): never retried, so it cannot hold the queue.
                $this->seen->markAi($module_id, $row['item_key'], FeedSeenModel::AI_KNOWN, null, self::now());
                continue;
            }

            $unique_id = (string) $product['unique_id'];
            if (ImportDuplicateCheck::existingPostId($post_type, $module_id, $unique_id) || $queue->existsJobByUniqueId($unique_id))
            {
                $this->seen->markAi($module_id, $row['item_key'], FeedSeenModel::AI_DUPLICATE, null, self::now());
                continue;
            }

            $job_id = $queue->enqueue($preset_id, $module_id, $product);
            if (!$job_id)
                continue;

            $this->seen->markAi($module_id, $row['item_key'], FeedSeenModel::AI_QUEUED, $job_id, self::now());
            $queued++;
        }

        if ($queued)
            ProductImportScheduler::addScheduleEvent();

        return $queued;
    }

    /**
     * Exact lookup by the feed's own product ID ("id:" keyword).
     */
    protected function fetchProduct(string $module_id, string $product_id): ?array
    {
        $parser = ModuleManager::getInstance()->parserFactory($module_id);
        $parser->getConfigInstance()->applyCustomOptions(array('entries_per_page' => 1));

        $raw = $parser->doMultipleRequests('id:' . $product_id);
        $items = ContentManager::dataPresavePrepare($raw, $module_id, 0) ?: array();

        foreach ($items as $item)
        {
            if (!empty($item['unique_id']))
                return $item;
        }

        return null;
    }

    /**
     * @return array{rule: ?array, waiting: int}
     */
    public function statusFor(string $module_id): array
    {
        $rule = FeedAutoImportSettings::get($module_id);

        return array(
            'rule'    => $rule,
            'waiting' => $rule ? $this->seen->countAi($module_id, FeedSeenModel::AI_NEW) : 0,
        );
    }

    private function activeFeedModule(string $module_id)
    {
        $modules = ModuleManager::getInstance()->getActiveFeedModules();

        return $modules[$module_id] ?? null;
    }

    private function presetExists(int $preset_id): bool
    {
        if ($preset_id <= 0)
            return false;

        $post = \get_post($preset_id);
        if (!$post || $post->post_type !== PresetPostType::POST_TYPE || $post->post_status === 'trash')
            return false;

        return (bool) PresetRepository::get($preset_id);
    }

    private static function now(): string
    {
        return \current_time('mysql', true);
    }
}
