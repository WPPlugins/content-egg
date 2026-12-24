<?php

namespace ContentEgg\application\components\command;

use ContentEgg\application\components\AffiliateFeedParserModule;
use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\components\feed\FeedImportStatus;

defined('\ABSPATH') || exit;

/**
 * SyncFeedCommand class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class SyncFeedCommand extends AbstractCommand
{
    /**
     * Runs the existing TTL-gated sync path for one feed module. Makes no
     * WP_CLI:: calls, so it can be exercised from a plain-PHP smoke test.
     */
    public function syncModule(AffiliateFeedParserModule $module, bool $force): array
    {
        $previous_date = $module->getLastImportDate();

        $ran = false;
        $reason = null;
        $error = null;

        try
        {
            if ($force)
            {
                $module->requestForceRefresh();
                $module->setLastImportDate(0);
            }

            $ran = $module->maybeImportProducts();

            // A feed that fails to parse (missing mapped columns, an empty
            // file) does not throw: the import keeps the previous catalog and
            // records the failure in its status.
            if ($ran)
            {
                $status = $module->importStatus()->get();
                if ($status['state'] === FeedImportStatus::STATE_FAILED)
                {
                    $ran = false;
                    $error = $status['error'] !== '' ? $status['error'] : 'The feed import failed.';
                }
            }

            if (!$ran && $error === null)
            {
                $reason = $module->isImportTime() ? 'skipped' : 'not_due';
            }
        }
        catch (\Throwable $e)
        {
            if (strpos($e->getMessage(), 'in progress') !== false)
                $reason = 'running';
            else
                $error = $e->getMessage();
        }
        finally
        {
            // A force that never actually imported (blocked by the running
            // lock, retry throttle, or the cegg_allow_feed_import filter)
            // must not leave the real last-import date zeroed out.
            if ($force && !$ran)
            {
                $module->setLastImportDate($previous_date);
            }
        }

        return array(
            'module_id'     => $module->getId(),
            'ran'           => $ran,
            'reason'        => $reason,
            'product_count' => (int) $module->getProductCount(),
            'error'         => $error,
        );
    }

    /**
     * {@inheritdoc}
     */
    public function __invoke($arguments, $options)
    {
        $module_id = isset($arguments[0]) ? $arguments[0] : null;
        $all = !empty($options['all']);
        $force = !empty($options['force']);

        if ($module_id !== null && $all)
            \WP_CLI::error('Pass a module_id or --all, not both.');

        if ($module_id === null && !$all)
            \WP_CLI::error('Pass a module_id or --all.');

        if ($all)
        {
            $modules = array_filter(
                ModuleManager::getInstance()->getModules(true),
                function ($m) { return $m->isFeedModule(); }
            );
        }
        else
        {
            if (
                !ModuleManager::getInstance()->isModuleActive($module_id)
                || !ModuleManager::factory($module_id)->isFeedModule()
            )
                \WP_CLI::error(sprintf('The "%s" module either doesn\'t exist, is not active, or is not a feed module.', $module_id));

            $modules = array(ModuleManager::factory($module_id));
        }

        foreach ($modules as $module)
        {
            // One module's unexpected failure (syncModule() already catches
            // everything maybeImportProducts() can throw; this is the last
            // line of defense against anything else) must not abort an
            // --all run partway through.
            try
            {
                $result = $this->syncModule($module, $force);
            }
            catch (\Throwable $e)
            {
                \WP_CLI::warning(sprintf('%s: %s', $module->getId(), $e->getMessage()));
                continue;
            }

            if ($result['ran'])
            {
                \WP_CLI::success(sprintf('%s: synced, %d products in the feed.', $result['module_id'], $result['product_count']));
            }
            elseif ($result['error'] !== null)
            {
                \WP_CLI::warning(sprintf('%s: %s', $result['module_id'], $result['error']));
            }
            elseif ($result['reason'] === 'not_due')
            {
                \WP_CLI::log(sprintf('%s: not due yet.', $result['module_id']));
            }
            elseif ($result['reason'] === 'running')
            {
                \WP_CLI::log(sprintf('%s: already running, skipped.', $result['module_id']));
            }
            else
            {
                \WP_CLI::log(sprintf('%s: skipped.', $result['module_id']));
            }
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getDescription()
    {
        return 'Sync one feed module, or every active feed module, without waiting for a visitor to trigger it.';
    }

    /**
     * {@inheritdoc}
     */
    public function getSynopsis()
    {
        return array(
            array(
                'type'        => 'positional',
                'name'        => 'module_id',
                'description' => 'The feed module ID to sync. Omit when using --all.',
                'optional'    => true,
            ),
            array(
                'type'        => 'flag',
                'name'        => 'all',
                'description' => 'Sync every active feed module instead of a single one.',
                'optional'    => true,
                'default'     => false,
            ),
            array(
                'type'        => 'flag',
                'name'        => 'force',
                'description' => 'Sync now regardless of the feed sync interval.',
                'optional'    => true,
                'default'     => false,
            ),
        );
    }

    /**
     * {@inheritdoc}
     */
    protected function getCommandName()
    {
        return 'sync-feed';
    }
}
