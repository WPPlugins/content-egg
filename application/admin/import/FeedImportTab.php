<?php

namespace ContentEgg\application\admin\import;

use ContentEgg\application\admin\AdminNotice;
use ContentEgg\application\admin\import\PresetRepository;
use ContentEgg\application\admin\PluginAdmin;
use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\helpers\AdminHelper;
use ContentEgg\application\helpers\TextHelper;
use ContentEgg\application\models\ImportQueueModel;
use ContentEgg\application\Plugin;



defined('ABSPATH') || exit;

/**
 * FeedImportTab class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */

class FeedImportTab extends AbstractTab
{

    public function __construct()
    {
        parent::__construct('feed', __('Feed Import', 'content-egg'));
    }

    public function enqueueAssets(): void
    {
        wp_enqueue_style('cegg-bootstrap5-full');
    }

    public function render(): void
    {

        if (
            'POST' === $_SERVER['REQUEST_METHOD']
            && isset($_POST['cegg_feed_import_nonce'])
            && wp_verify_nonce($_POST['cegg_feed_import_nonce'], 'cegg_feed_import')
        )
        {
            if (Plugin::isPro() && (isset($_POST['autoimport_enable']) || isset($_POST['autoimport_disable'])))
            {
                $this->handleAutoImport();
            }
            $this->handleFeedImport();
        }

        $preset_options    = PresetRepository::getList();
        $default_preset_id = (int) PresetRepository::getDefaultId();
        $feed_modules      = ModuleManager::getInstance()->getActiveFeedModules();

        $autoimport = null;
        if (Plugin::isPro())
        {
            $autoimport = [];
            $service = new FeedAutoImportService();
            foreach (array_keys($feed_modules) as $module_id)
            {
                $autoimport[$module_id] = $service->statusFor((string) $module_id);
            }
        }

        PluginAdmin::getInstance()->render(
            'feed_import',
            compact('preset_options', 'default_preset_id', 'feed_modules', 'autoimport')
        );
    }

    private function handleAutoImport(): void
    {
        if (! current_user_can('manage_options'))
        {
            wp_die('You are not allowed to change feed auto-import.');
        }

        $service      = new FeedAutoImportService();
        $redirect_url = admin_url('admin.php?page=content-egg-product-import&tab=feed');

        if (isset($_POST['autoimport_disable']))
        {
            $module_id = TextHelper::clearId(wp_unslash($_POST['autoimport_disable']));
            $service->disable($module_id);
            AdminHelper::redirect(AdminNotice::add2Url($redirect_url, 'feed_autoimport_disabled', 'success'));
        }

        $module_id = TextHelper::clearId(wp_unslash($_POST['autoimport_enable'] ?? ''));
        $limits    = isset($_POST['autoimport_limit']) && is_array($_POST['autoimport_limit']) ? wp_unslash($_POST['autoimport_limit']) : [];

        try
        {
            $service->enable($module_id, absint($_POST['preset_id'] ?? 0), $limits[$module_id] ?? '');
            $notice = 'feed_autoimport_enabled';
            $level  = 'success';
        }
        catch (\RuntimeException $e)
        {
            $notice = 'feed_autoimport_failed';
            $level  = 'error';
        }

        AdminHelper::redirect(AdminNotice::add2Url($redirect_url, $notice, $level));
    }

    private function handleFeedImport(): void
    {
        if (! current_user_can('manage_options'))
        {
            wp_die('You are not allowed to run a feed import.');
        }

        $module_id  = TextHelper::clearId($_POST['import_module']   ?? '');
        $preset_id  = absint($_POST['preset_id']                    ?? 0);
        $months_raw = (int) ($_POST['schedule_offset']   ?? 0);

        if (!$preset_id || !$module_id)
        {
            wp_die('Invalid module or preset ID.');
        }

        $preset = PresetRepository::get($preset_id);
        if (!$preset)
        {
            wp_die('Preset not found.');
        }

        if (!ModuleManager::getInstance()->moduleExists($module_id))
        {
            wp_die('The module does not exist.');
        }

        $months = in_array($months_raw, BulkImportTab::ALLOWED_MONTHS, true) ? $months_raw : 0;

        $module = ModuleManager::getInstance()->factory($module_id);
        $keywords = FeedImportJobs::keywords($module->getProductModel());

        $feed_tab_url = admin_url('admin.php?page=content-egg-product-import&tab=feed');

        if (empty($keywords))
        {
            AdminHelper::redirect(AdminNotice::add2Url($feed_tab_url, 'feed_import_no_products', 'error'));
        }

        $queue = ImportQueueModel::model();

        @set_time_limit(180);
        list($added, $failed) = FeedImportJobs::enqueueAll(
            $keywords,
            function (string $keyword) use ($queue, $preset_id, $module_id, $months): int
            {
                $scheduled_at = $months > 0
                    ? BulkImportTab::randomDateWithinMonths($months)->format('Y-m-d H:i:s')
                    : null;

                return $queue->enqueue($preset_id, $module_id, [], $keyword, 0, $scheduled_at);
            }
        );

        if (!$added)
        {
            AdminHelper::redirect(AdminNotice::add2Url($feed_tab_url, 'feed_import_jobs_failed', 'error', $failed));
        }

        ProductImportScheduler::addScheduleEvent();

        $redirect_url = admin_url('admin.php?page=content-egg-product-import&tab=queue');
        if ($failed)
            $redirect_url = AdminNotice::add2Url($redirect_url, 'feed_import_jobs_added_some_failed', 'warning', $failed);
        else
            $redirect_url = AdminNotice::add2Url($redirect_url, 'feed_import_jobs_added', 'success');

        AdminHelper::redirect($redirect_url);
    }
}
