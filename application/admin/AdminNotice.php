<?php

namespace ContentEgg\application\admin;

defined('\ABSPATH') || exit;

/**
 * AdminNotice class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class AdminNotice
{
    const GET_NOTICE_PARAM = 'egg-notice';
    const GET_LEVEL_PARAM = 'egg-notice-level';
    const GET_ID_PARAM = 'egg-notice-id';

    protected static $instance = null;

    public function getMassages()
    {
        return array(
            'autoblog_saved' => __('Task for autoblogging is saved.', 'content-egg') . ' <a href="?page=content-egg-autoblog&action=run&id=%%ID%%&_wpnonce=' . \wp_create_nonce('cegg_autoblog_run') . '">' . __('Run now', 'content-egg') . '</a>',
            'autoblog_create_error' => __('While saving task error was occurred.', 'content-egg'),
            'autoblog_csv_file_error' => __('Error while handling file with keywords.', 'content-egg'),
            'autoblog_batch_created' => __('Tasks for autoblogging are saved.', 'content-egg') . ' %%ID%%.',
            'license_reset_error' => __('License can\'t be deactivated. Write to support of plugin.', 'content-egg'),
            'license_reset_success' => __('The license has been deactivated.', 'content-egg') . ' ' . __('You must deactivate and delete Content Egg from your current domain to use plugin on a new domain.', 'content-egg'),
            'module_deleted' => __('The module has been successfully deleted.', 'content-egg'),
            'prefill_stopped' => __('Prefill process was stopped.', 'content-egg'),
            'prefill_started' => __('Prefill has started and is running in the background using WP-Cron. You can safely close this page and return later to check the progress.', 'content-egg'),
            'module_settings_imported' => __('Module settings have been imported.', 'content-egg'),
            'plugin_settings_imported' => __('Plugin settings have been imported.', 'content-egg'),
            'settings_import_error' => __('Import failed: no valid settings were found. Please check your file and try again.', 'content-egg'),
            'feed_reseted' => __('The feed data has been reset. Reloading products in the background...', 'content-egg'),
            'feed_cache_cleared' => __('The cached feed file has been deleted. The next sync will download the feed again.', 'content-egg'),
            'feed_sync_scheduled' => __('Feed sync has been scheduled and will run in the background shortly. Reload this page to check the status.', 'content-egg'),
            'feed_sync_in_progress' => __('A feed sync is already running. Please wait until it completes.', 'content-egg'),
            'plugin_purged_cached_logos' => __('Cached logos have been purged.', 'content-egg'),
            'product_import_stopped' => __('All pending product import tasks have been stopped.', 'content-egg'),
            'preset_saved'         => __('Preset saved successfully.', 'content-egg'),
            'preset_saved_prompts_renamed' => __('Preset saved. Some custom prompt names were already in use or reserved and have been adjusted — check the Custom Prompts section.', 'content-egg'),
            'preset_deleted'       => __('Preset deleted.', 'content-egg'),
            'preset_delete_error'  => __('You must have at least one preset. You cannot delete the last one.', 'content-egg'),
            'preset_in_use'        => __('Cannot delete this preset because it’s still used by active import jobs.', 'content-egg'),
            'presets_reset'        => __('All presets have been reset to default settings.', 'content-egg'),
            'import_truncate_success' => __('Cleared all completed and failed jobs from the import queue.', 'content-egg'),
            'import_restart_success' => __('All failed import jobs have been restarted.', 'content-egg'),
            'bulk_import_jobs_added' => __('Bulk import jobs have been added to the queue.', 'content-egg'),
            'bulk_import_jobs_added_some_too_long' => __('Bulk import jobs have been added to the queue, except %%ID%% line(s) longer than 2,048 characters.', 'content-egg'),
            'bulk_import_lines_too_long' => __('Nothing was added to the queue: %%ID%% line(s) are longer than 2,048 characters.', 'content-egg'),
            'feed_import_jobs_added' => __('Feed import jobs have been added to the queue.', 'content-egg'),
            'feed_import_jobs_added_some_failed' => __('Feed import jobs have been added to the queue, except %%ID%% product(s) that could not be queued.', 'content-egg'),
            'feed_import_jobs_failed' => __('Nothing was added to the queue: %%ID%% product(s) could not be queued.', 'content-egg'),
            'feed_import_no_products' => __('Nothing was added to the queue: the feed has no products. Sync the feed first.', 'content-egg'),
            'feed_autoimport_enabled' => __('Auto-import is on. New products from this feed will be imported automatically.', 'content-egg'),
            'feed_autoimport_disabled' => __('Auto-import is off for this feed.', 'content-egg'),
            'feed_tracking_enabled' => __('Tracking is on. Products added to this feed from now on will show up here.', 'content-egg'),
            'feed_tracking_disabled' => __('Tracking is off for this feed.', 'content-egg'),
            'feed_tracking_failed' => __('Tracking could not be changed. Sync the feed first, or turn off auto-import for it.', 'content-egg'),
            'feed_notify_saved' => __('Notification setting saved.', 'content-egg'),
            'feed_notify_failed' => __('Notification setting could not be saved.', 'content-egg'),
            'feed_autoimport_failed' => __('Auto-import could not be turned on. Sync the feed first and check the selected preset.', 'content-egg'),
            'autoimport_rule_deleted' => __('Auto-import rule has been deleted.', 'content-egg'),
            'autoimport_rule_saved' => __('Auto-import rule has been saved.', 'content-egg'),
            'autoimport_rule_resumed' => __('Auto-import rule has been resumed.', 'content-egg'),
            'autoimport_rule_paused' => __('Auto-import rule has been paused.', 'content-egg'),
            'autoimport_rule_processed' => __('Auto-import rule has been processed.', 'content-egg'),
        );
    }

    public static function getInstance()
    {
        if (self::$instance == null)
            self::$instance = new self;

        return self::$instance;
    }

    private function __construct()
    {
        //$this->adminInit();
    }

    public function adminInit()
    {
        \add_action('admin_notices', array($this, 'displayNotice'));
    }

    public function getMessage($message_id = null)
    {
        if (!$message_id && !empty($_GET[self::GET_NOTICE_PARAM]))
            $message_id = sanitize_key(wp_unslash($_GET[self::GET_NOTICE_PARAM]));
        else
            return '';

        $all = $this->getMassages();
        if (!array_key_exists($message_id, $all))
            return '';

        $message = $all[$message_id];

        if (!empty($_GET[self::GET_ID_PARAM]))
        {
            $id = intval(wp_unslash($_GET[self::GET_ID_PARAM]));
            $message = str_replace('%%ID%%', (string)$id, $message);
        }

        return $message;
    }

    public function displayNotice()
    {
        if (empty($_GET[self::GET_NOTICE_PARAM]))
            return;

        $level = 'info';
        if (!empty($_GET[self::GET_LEVEL_PARAM]))
        {
            $level = sanitize_key(wp_unslash($_GET[self::GET_LEVEL_PARAM]));
            if (!in_array($level, array('error', 'warning', 'info', 'success')))
                $level = 'info';
        }
        echo '<div class="notice notice-' . esc_attr($level) . ' is-dismissible"><p>' . wp_kses_post($this->getMessage()) . '</p></div>';
    }

    public static function add2Url($url, $message, $level = null, $id = null)
    {
        $url = add_query_arg(self::GET_NOTICE_PARAM, $message, $url);
        if ($level)
            $url = add_query_arg(self::GET_LEVEL_PARAM, $level, $url);
        if ($id)
            $url = add_query_arg(self::GET_ID_PARAM, $id, $url);
        return $url;
    }
}
