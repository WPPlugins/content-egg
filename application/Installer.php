<?php

namespace ContentEgg\application;

defined('\ABSPATH') || exit;

use ContentEgg\application\Plugin;
use ContentEgg\application\admin\GeneralConfig;
use ContentEgg\application\admin\import\AutoImportScheduler;
use ContentEgg\application\admin\import\FeedAutoImportScheduler;
use ContentEgg\application\components\AffiliateFeedParserModule;
use ContentEgg\application\components\feed\FeedImportPendingException;
use ContentEgg\application\admin\import\PresetRepository;
use ContentEgg\application\admin\import\ProductImportScheduler;
use ContentEgg\application\admin\LicConfig;
use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\components\OfferCountService;
use ContentEgg\application\components\ShopMigration;
use ContentEgg\application\helpers\LogoHelper;
use ContentEgg\application\deals\DealKeysBackfill;
use ContentEgg\application\models\LinkIndexModel;

/**
 * Installer class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class Installer
{
    const API_URL = 'https://www.keywordrush.com/api/v1';
    const API_URL2 = '';
    const TIMEOUT   = 15;

    private static $instance = null;

    public static function getInstance()
    {
        if (self::$instance == null)
            self::$instance = new self;

        return self::$instance;
    }

    private function __construct()
    {

        if (!empty($GLOBALS['pagenow']) && $GLOBALS['pagenow'] == 'plugins.php')
        {
            \add_action('admin_init', array($this, 'requirements'), 0);
        }

        \add_action('admin_init', array($this, 'upgrade'));
        \add_action('admin_init', array($this, 'retryAlertSchema'));
        \add_action('admin_init', array($this, 'redirect_after_activation'));
    }

    static public function dbVesrion()
    {
        return Plugin::db_version;
    }

    static function getApiUrl()
    {
        return self::API_URL;
    }

    public static function activate()
    {
        if (!\current_user_can('activate_plugins'))
        {
            return;
        }

        self::requirements();

        \add_option(Plugin::slug . '_do_activation_redirect', true);
        // Fresh = this plugin never ran its upgrade ladder here. The activation
        // date alone cannot say so: it is missing on installs older than the
        // option and on sites activated through WP-CLI, and a reactivation of
        // such a site must not be mistaken for a first install.
        $is_fresh_install = \get_option(Plugin::slug . '_db_version') === false
            && \add_option(Plugin::slug . '_first_activation_date', time());
        self::upgradeTables();

        MaintenanceScheduler::activate();
        AutoblogScheduler::maybeAddScheduleEvent();
        ProductPrefillScheduler::maybeAddScheduleEvent();
        ProductImportScheduler::maybeAddScheduleEvent();
        AutoImportScheduler::maybeAddScheduleEvent();
        if (Plugin::isPro())
            FeedAutoImportScheduler::maybeAddScheduleEvent();

        // Fresh installs get image optimization on by default; existing
        // installs are seeded 'disabled' in upgrade_v94() (opt-in - we never
        // silently start modifying files already on disk).
        if ($is_fresh_install)
        {
            self::seedImageOptimizationDefault('enabled');
            self::seedFreshInstallDefaults();
        }

        ImageOptimizeScheduler::maybeAddScheduleEvent();
        if (Plugin::isPaidBuild())
        {
            MaintenanceCron::schedule();
        }
        PresetRepository::maybeInstallBuiltInPresets();
        self::scheduleDueFeedSyncs();
    }

    public static function deactivate()
    {
        MaintenanceScheduler::deactivate();
        ModuleUpdateScheduler::clearScheduleEvent();
        AutoblogScheduler::clearScheduleEvent();
        ProductPrefillScheduler::clearScheduleEvent();
        ProductImportScheduler::clearScheduleEvent();
        AutoImportScheduler::clearScheduleEvent();
        FeedAutoImportScheduler::clearScheduleEvents();
        ImageOptimizeScheduler::clearScheduleEvent();
        VatRecalcScheduler::clear();
        MaintenanceCron::clear();
        \ContentEgg\application\components\PriceAlertQueue::clear();
        \ContentEgg\application\components\pricehistory\PriceHistoryMaintenance::clear();
        self::clearFeedSyncEvents();
        \wp_clear_scheduled_hook(\ContentEgg\application\deals\DealsCron::HOOK);
        \wp_clear_scheduled_hook(DealKeysBackfill::HOOK);
        \wp_clear_scheduled_hook(OfferCountService::BACKFILL_HOOK);
    }

    /**
     * Kick off background feed syncs for active feed modules whose catalog
     * is empty or stale, so feeds refresh right after (re)activation instead
     * of waiting for the first search.
     */
    private static function scheduleDueFeedSyncs()
    {
        foreach (ModuleManager::getInstance()->getModules(true) as $module)
        {
            if (!$module instanceof AffiliateFeedParserModule)
            {
                continue;
            }

            try
            {
                $module->maybeScheduleImport();
            }
            catch (FeedImportPendingException $e)
            {
                // Expected when the catalog is empty: the sync is scheduled.
            }
            catch (\Throwable $e)
            {
                // Never block plugin activation on a misconfigured feed.
            }
        }
    }

    /**
     * Remove pending feed-sync single events so no orphaned cron entries
     * are left behind after deactivation.
     */
    private static function clearFeedSyncEvents()
    {
        foreach (ModuleManager::getInstance()->getModules() as $module)
        {
            if (!$module instanceof AffiliateFeedParserModule)
            {
                continue;
            }

            $hook = 'cegg_' . $module->getId() . '_init_products';
            $args = array('module_id' => $module->getId());

            \wp_clear_scheduled_hook($hook, $args);

            if (function_exists('as_unschedule_all_actions'))
            {
                \as_unschedule_all_actions($hook, $args, AffiliateFeedParserModule::AS_GROUP);
            }
        }
    }

    public static function requirements()
    {
        $php_min_version = '7.4.33';
        $extensions = array(
            'simplexml',
            'mbstring',
            'hash',
        );

        $errors = array();
        $name = get_file_data(\ContentEgg\PLUGIN_FILE, array('Plugin Name'), 'plugin');

        global $wp_version;
        if (version_compare(Plugin::wp_requires, $wp_version, '>'))
            $errors[] = sprintf('You are using WordPress %s. <em>%s</em> requires at least <strong>WordPress %s</strong>.', $wp_version, $name[0], Plugin::wp_requires);

        $php_current_version = phpversion();
        if (version_compare($php_min_version, $php_current_version, '>'))
            $errors[] = sprintf('PHP is installed on your server %s. <em>%s</em> requires at least <strong>PHP %s</strong>.', $php_current_version, $name[0], $php_min_version);

        foreach ($extensions as $extension)
        {
            if (!extension_loaded($extension))
                $errors[] = sprintf('Requires extension <strong>%s</strong>.', $extension);
        }
        if (!$errors)
            return;
        unset($_GET['activate']);
        \deactivate_plugins(\plugin_basename(\ContentEgg\PLUGIN_FILE));
        $e = sprintf('<div class="error"><p>%1$s</p><p><em>%2$s</em> ' . 'cannot be installed!' . '</p></div>', join('</p><p>', $errors), $name[0]);
        \wp_die(wp_kses_post($e));
    }

    public static function uninstall()
    {
        if (!\current_user_can('activate_plugins'))
            return;

        \delete_option(Plugin::slug . '_db_version');
        \delete_option(Plugin::slug . '_env_install');
        \delete_option('cegg_pm_ui_prompt');
        \delete_option(Plugin::getShortSlug() . '_sys_status');
        \delete_option(Plugin::getShortSlug() . '_sys_deadline');
        \ContentEgg\application\components\CronLock::clearAll();
        if (Plugin::isPro())
        {
            \delete_option(LicConfig::getInstance()->option_name());
        }
    }

    public static function retryAlertSchema()
    {
        \ContentEgg\application\models\PriceAlertModel::model()->retrySchema();
    }

    public static function upgrade()
    {
        $db_version = \get_option(Plugin::slug . '_db_version');

        if ((int) $db_version >= (int) self::dbVesrion())
            return;

        self::upgradeTables();
        // dbDelta reports nothing when it fails; the alert code stays on the
        // legacy path until the columns are there.
        \ContentEgg\application\models\PriceAlertModel::model()->verifySchema();

        if ($db_version < 50)
            self::upgrade_v50();

        if ($db_version < 53)
            self::upgrade_v53();

        if ($db_version < 56)
            self::upgrade_v56();

        if ($db_version < 80)
            self::upgrade_v80();

        if ($db_version < 83)
            self::upgrade_v83();

        if ($db_version < 86)
            self::upgrade_v86();

        if ($db_version < 90)
            self::upgrade_v90();

        if ($db_version < 91)
            self::upgrade_v91();

        // Truthy $db_version ⇒ an EXISTING install being upgraded (a fresh
        // install reaches this ladder with $db_version = 0/false and must keep
        // the new "sidebar" default instead of being pinned).
        if ($db_version && $db_version < 93)
            self::upgrade_v93();

        if ($db_version && $db_version < 94)
            self::upgrade_v94();

        if ($db_version < 95)
            self::upgrade_v95();

        // Truthy $db_version ⇒ an existing install. A fresh one has nothing to
        // carry over and takes the new defaults.
        if ($db_version && $db_version < 96)
            self::upgrade_v96();

        if ($db_version && $db_version < 99)
            self::upgrade_v99();

        if ($db_version && $db_version < 100)
            self::upgrade_v100();

        if ($db_version && $db_version < 101)
            self::upgrade_v101();

        if ($db_version && $db_version < 105)
            self::upgrade_v105();

        if ($db_version && $db_version < 106)
            self::upgrade_v106();

        // A fresh install has the decimal table already and only records that.
        if ($db_version < 107)
            self::upgrade_v107($db_version);

        // The drops table is filled in the background.
        if ($db_version < 108)
            \ContentEgg\application\components\pricedrops\PriceDropIndex::startBackfill();

        // 109: upgradeTables() widened the import queue keyword column to
        // VARCHAR(2048); nothing else to do.

        if ($db_version && $db_version < 110)
            self::upgrade_v110();

        if (Plugin::isPaidBuild())
            MaintenanceCron::schedule();

        // The product index is rebuilt in the background when its version is
        // stale (fresh install, or an update that changed what it holds).
        \ContentEgg\application\models\ProductModel::model()->maybeScanProducts();

        \update_option(Plugin::slug . '_db_version', self::dbVesrion());
        // A request that read the old version earlier must see the new one now.
        \ContentEgg\application\models\PriceAlertModel::resetSchemaCache();
    }

    private static function upgradeTables()
    {
        $models = array('AutoblogModel', 'PriceHistoryModel', 'PriceAlertModel', 'ProductModel', 'PrefillQueueModel', 'ImportQueueModel', 'AutoImportRuleModel', 'ProductMapModel', 'LinkIndexModel', 'LinkClicksDailyModel', 'FeedSeenModel', 'PriceAlertDailyModel', 'PriceDropModel');
        $sql = '';
        foreach ($models as $model)
        {
            $m = "\\ContentEgg\\application\\models\\" . $model;
            $sql .= $m::model()->getDump();
            $sql .= "\r\n";
        }
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

        dbDelta($sql);
    }

    /**
     * Folds merchant_names + merchants into ShopStore BEFORE their field
     * definitions leave GeneralConfig.
     *
     * The order is load-bearing: Config::validate() rebuilds the option from
     * defined keys only, so the first settings save after their removal deletes
     * both. Running unconditionally (not gated on a truthy $db_version) so a
     * fresh install also gets the migrated flag and never re-runs later.
     */
    private static function upgrade_v95()
    {
        ShopMigration::run();
    }

    /**
     * cashback_integration => cashback_tracking + cashback_badge.
     *
     * Both new fields default to 'enabled', and Config::get_current() falls
     * through to the default for any key missing from the stored row - so
     * without this an install that had deliberately switched the integration
     * OFF would come back from an update stamping links and printing rates
     * again. Carrying the old value across is the whole point.
     *
     * Written straight to the option rather than through GeneralConfig:
     * validate() rebuilds the row from currently defined keys only, and
     * cashback_integration is no longer one of them.
     */
    private static function upgrade_v96()
    {
        $name = GeneralConfig::getInstance()->option_name();
        $stored = \get_option($name);

        if (!is_array($stored))
            return;

        $migrated = self::migrateCashbackOption($stored);

        if ($migrated !== $stored)
            \update_option($name, $migrated);
    }

    /**
     * Clearbit no longer serves images, so every logo it was asked for was
     * cached as a blank marker and keeps being served after the default moves
     * to the website icon. Drop those markers once so the logos are fetched
     * again. Only the markers: the same directory can hold logos the user
     * placed there by hand. Existing installs only: a fresh install has
     * nothing cached.
     *
     * The same step pins the settings whose default differs between a fresh
     * and an existing install, so an existing site keeps today's behaviour
     * even if it is later reactivated and misread as fresh.
     */
    private static function upgrade_v99()
    {
        LogoHelper::purgeBlankLogoMarkers();

        $name = GeneralConfig::getInstance()->option_name();
        $stored = \get_option($name);

        // Never create the row: a site that never saved settings has none.
        if (!is_array($stored))
            return;

        $pinned = self::pinExistingInstallDefaults($stored);

        if ($pinned !== $stored)
            \update_option($name, $pinned);
    }

    /**
     * Deal keys and end-date sources for existing deals, in WP-cron batches
     * (DealKeysBackfill) so a large site never times out on this admin request.
     */
    private static function upgrade_v100()
    {
        DealKeysBackfill::start();
    }

    /**
     * woocommerce_sync_description => woocommerce_sync_full_description +
     * woocommerce_sync_short_description. Written straight to the option, as
     * in upgrade_v96(): the old key is no longer a defined field.
     */
    /**
     * cegg_feed_seen was redefined before its first release; nothing in it
     * needs keeping.
     */
    private static function upgrade_v105()
    {
        global $wpdb;
        $wpdb->query('DROP TABLE IF EXISTS `' . $wpdb->prefix . 'cegg_feed_seen`');
        self::upgradeTables();
    }

    /**
     * Price alerts 2: the columns and the daily table arrive through
     * upgradeTables(). The history the stats screen shows from day one is
     * backfilled; the rest of the metrics begin now. No email is sent, and the
     * design stays classic: price_alert_design is never written here, because
     * this ladder runs on admin_init and cron would read the new value first.
     */
    private static function upgrade_v106()
    {
        $now = \current_time('mysql');
        $since = date('Y-m-d', strtotime($now) - 180 * 86400);

        \ContentEgg\application\models\PriceAlertDailyModel::model()->backfill($since);

        \update_option('cegg_price_alert_stats_since', $now, false);
        // Links already in inboxes keep working for 30 days after the update.
        \update_option('cegg_price_alert_cleanup_from', date('Y-m-d H:i:s', strtotime($now) + 30 * 86400), false);
    }

    /**
     * Price history 2: the decimal table is built next to the old one and
     * filled in the background (PriceHistoryMigration). The retention default
     * of 180 days becomes 365 for sites that never changed it.
     */
    private static function upgrade_v107($db_version)
    {
        if ($db_version)
        {
            $name = GeneralConfig::getInstance()->option_name();
            $stored = \get_option($name);
            if (is_array($stored))
            {
                $raised = \ContentEgg\application\components\pricehistory\PriceHistoryMigration::raiseRetention($stored);
                if ($raised !== $stored)
                    \update_option($name, $raised);
            }
        }

        \ContentEgg\application\components\pricehistory\PriceHistoryMigration::start();
    }

    /**
     * OpenAI shut down the GPT-5 models (and is shutting down GPT-4o / GPT-4.1):
     * the AI Model setting and import presets move to the replacement, so the
     * settings page shows the model that is actually called.
     */
    private static function upgrade_v110()
    {
        $name = GeneralConfig::getInstance()->option_name();
        $stored = \get_option($name);

        if (is_array($stored))
        {
            $migrated = self::migrateRetiredAiModel($stored);
            if ($migrated !== $stored)
                \update_option($name, $migrated);
        }

        $preset_ids = \get_posts(array(
            'post_type'   => \ContentEgg\application\admin\import\PresetPostType::POST_TYPE,
            'post_status' => 'any',
            'numberposts' => -1,
            'fields'      => 'ids',
        ));

        foreach ($preset_ids as $id)
        {
            $preset = \get_post_meta($id, PresetRepository::META_KEY, true);
            if (!is_array($preset))
                continue;

            $migrated = self::migrateRetiredAiModel($preset);
            if ($migrated !== $preset)
                \update_post_meta($id, PresetRepository::META_KEY, $migrated);
        }
    }

    /**
     * Replaces a retired OpenAI model in the 'ai_model' key. Pure.
     */
    public static function migrateRetiredAiModel(array $stored): array
    {
        if (!empty($stored['ai_model']))
            $stored['ai_model'] = \ContentEgg\application\components\ai\AiClient::resolveModel($stored['ai_model']);

        return $stored;
    }

    private static function upgrade_v101()
    {
        $name = GeneralConfig::getInstance()->option_name();
        $stored = \get_option($name);

        if (!is_array($stored))
            return;

        $migrated = self::migrateDescriptionSyncOption($stored);

        if ($migrated !== $stored)
            \update_option($name, $migrated);
    }

    /**
     * The old single dropdown, split into one setting per field. "Full" filled
     * the description and replaced the short description on every sync;
     * "Short" filled the short description only. Pure.
     */
    public static function migrateDescriptionSyncOption(array $stored): array
    {
        if (!array_key_exists('woocommerce_sync_description', $stored))
            return $stored;

        $map = array(
            'full' => array('fill', 'replace'),
            'short' => array('', 'fill'),
        );
        list($full, $short) = $map[(string) $stored['woocommerce_sync_description']] ?? array('', '');

        if (!isset($stored['woocommerce_sync_full_description']))
            $stored['woocommerce_sync_full_description'] = $full;

        if (!isset($stored['woocommerce_sync_short_description']))
            $stored['woocommerce_sync_short_description'] = $short;

        unset($stored['woocommerce_sync_description']);

        return $stored;
    }

    /**
     * What an existing install's stored settings row gets when it is upgraded
     * to db_version 99, as a value in and a value out.
     *
     * The new settings are added only where the key is absent (an explicit
     * value is never touched), with the value that keeps today's behaviour.
     * A stored Clearbit logo source is moved to the website icon: Clearbit no
     * longer serves images and the dropdown has no such option any more.
     * Pure.
     *
     * @param array $stored
     * @return array
     */
    public static function pinExistingInstallDefaults(array $stored): array
    {
        $pins = array(
            'woocommerce_sync_scope' => 'selected',
            'exclude_non_new_offers' => 'disabled',
        );

        foreach ($pins as $key => $value)
        {
            if (!array_key_exists($key, $stored))
                $stored[$key] = $value;
        }

        if (isset($stored['logo_source']) && $stored['logo_source'] === 'clearbit')
            $stored['logo_source'] = 'favicon';

        return $stored;
    }

    /**
     * The rename itself, as a value in and a value out.
     *
     * Separated from the option read/write because getting it wrong is silent:
     * the site simply comes back from an update with a setting the operator
     * had switched off switched on again, and nothing says so. Pure.
     */
    public static function migrateCashbackOption(array $stored)
    {
        if (!isset($stored['cashback_integration']))
            return $stored;

        $was = (string) $stored['cashback_integration'] === 'enabled' ? 'enabled' : 'disabled';

        // A key the operator has somehow already set wins over the old one.
        if (!isset($stored['cashback_tracking']))
            $stored['cashback_tracking'] = $was;

        if (!isset($stored['cashback_badge']))
            $stored['cashback_badge'] = $was;

        unset($stored['cashback_integration']);

        return $stored;
    }

    private static function upgrade_v50()
    {
        global $wpdb;
        $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'cegg_awin_product');
    }

    private static function upgrade_v53()
    {
        global $wpdb;
        $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'cegg_daisycon_product');
    }

    private static function upgrade_v56()
    {
        ModuleUpdateScheduler::clearScheduleEvent();
        ModuleUpdateScheduler::addScheduleEvent('ten_min');
    }

    private static function upgrade_v80()
    {
        PresetRepository::maybeInstallBuiltInPresets();
    }

    private static function upgrade_v83()
    {
        MaintenanceScheduler::activate();
    }

    private static function upgrade_v86()
    {
        LocalRedirector::flushRules();

        if (!wp_next_scheduled('cegg_link_index_backfill_once'))
        {
            wp_schedule_single_event(time() + 5, 'cegg_link_index_backfill_once', ['redirect', null]);
        }
    }

    private static function upgrade_v88()
    {
        $module_ids = array_keys(ModuleManager::getInstance()->getContentModules(false));
        foreach ($module_ids as $module_id)
        {
            LinkIndexModel::model()->deleteByModule($module_id);
        }
    }

    private static function upgrade_v90()
    {
        OfferCountService::startBackfill();
    }

    private static function upgrade_v91()
    {
        \wp_clear_scheduled_hook('cegg_system_cron');
        \update_option(Plugin::getShortSlug() . '_sys_status', 'valid');
        \delete_option(Plugin::getShortSlug() . '_sys_deadline');
        \delete_option(Plugin::getShortSlug() . '_sys_last_email');
    }

    /**
     * Product-manager interface default flipped to "sidebar" (the modern React
     * UI). Pin EXISTING installs to the classic metabox they have been using so
     * a plugin update never silently swaps their product UI. The setting did not
     * exist before this version, so an absent key means "never chosen": write
     * "metabox" for it. New installs skip this upgrade (see the truthy guard in
     * upgrade()) and pick up the "sidebar" default from GeneralConfig.
     */
    private static function upgrade_v93()
    {
        $slug = 'contentegg_options'; // GeneralConfig::option_name()
        $options = \get_option($slug, array());
        if (!is_array($options))
            $options = array();

        if (!array_key_exists('product_manager_ui', $options))
        {
            $options['product_manager_ui'] = 'metabox';
            \update_option($slug, $options);
            // Flag a one-time admin notice inviting this existing install to try
            // the new interface (ProductManagerUiNotice). Only set when we pinned.
            \update_option('cegg_pm_ui_prompt', 1);
        }
    }

    private static function upgrade_v94()
    {
        // Existing installs: image optimization is opt-in. Fresh installs
        // are seeded 'enabled' in activate(). The worker only runs when the
        // key is physically present in the saved options array.
        self::seedImageOptimizationDefault('disabled');
    }

    /**
     * Settings whose default differs between a new site and an existing one.
     *
     * Applied at activation of a fresh install only. It is deliberately not an
     * upgrade step: those run on admin_init, so cron and REST would read the
     * new defaults before the pin was written, and an existing site would have
     * its behaviour changed rather than preserved. A key that is absent from
     * the stored row reads as the field's own default, which is today's
     * behaviour.
     *
     * Pure: the stored row in, the row to store out. An explicit value is
     * never overwritten.
     *
     * @param array $stored
     * @return array
     */
    public static function freshInstallDefaults(array $stored): array
    {
        $defaults = array(
            // WooCommerce auto-sync reads every product module, not only the ticked ones.
            'woocommerce_sync_scope' => 'all',
            // Price comparison leaves used and refurbished offers out.
            'exclude_non_new_offers' => 'enabled',
            // New installs start on the modern price alert design; an existing
            // site keeps classic until the owner switches.
            'price_alert_design' => 'modern',
        );

        foreach ($defaults as $key => $value)
        {
            if (!array_key_exists($key, $stored))
                $stored[$key] = $value;
        }

        return $stored;
    }

    private static function seedFreshInstallDefaults()
    {
        $option_name = GeneralConfig::getInstance()->option_name();
        $options = \get_option($option_name);

        if (!is_array($options))
            $options = array();

        $seeded = self::freshInstallDefaults($options);
        if ($seeded !== $options)
            \update_option($option_name, $seeded);
    }

    private static function seedImageOptimizationDefault($value)
    {
        $option_name = GeneralConfig::getInstance()->option_name();
        $options = \get_option($option_name);

        if (!is_array($options))
            $options = array();

        if (isset($options['image_optimization']))
            return;

        $options['image_optimization'] = $value;
        \update_option($option_name, $options);
    }

    public function redirect_after_activation()
    {
        if (\get_option(Plugin::slug . '_do_activation_redirect', false))
        {
            \delete_option(Plugin::slug . '_do_activation_redirect');
            \wp_safe_redirect(\get_admin_url(\get_current_blog_id(), 'admin.php?page=' . Plugin::slug));
        }
    }

    public static function apiRequest(array $body = array())
    {
        $api_urls = array_filter([static::API_URL, static::API_URL2]);

        foreach ($api_urls as $url)
        {
            $response = function_exists('curl_version') && function_exists('curl_exec')
                ? static::requestWithCurl($url, $body)
                : static::requestWithWpRemote($url, $body);

            if (false === $response)
            {
                continue;
            }

            if ($response['code'] >= 200 && $response['code'] <= 404 && '' !== $response['body'])
            {
                return $response;
            }
        }

        return false;
    }

    protected static function requestWithCurl($url, array $body)
    {
        $ch = \curl_init($url);

        \curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => \http_build_query($body, '', '&'),
            CURLOPT_USERAGENT      => Plugin::getName() . '/' . Plugin::version() . '; ' . \get_bloginfo('url'),
            CURLOPT_TIMEOUT        => static::TIMEOUT,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $raw  = \curl_exec($ch);
        $code = \curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if (\curl_errno($ch))
        {
            \curl_close($ch);
            return false;
        }

        \curl_close($ch);

        return [
            'body' => $raw,
            'code' => (int) $code,
        ];
    }

    protected static function requestWithWpRemote($url, array $body)
    {
        $response = wp_remote_post($url, [
            'body'       => $body,
            'timeout'    => static::TIMEOUT,
            'user-agent' => Plugin::getName() . '/' . Plugin::version() . '; ' . get_bloginfo('url'),
        ]);

        if (is_wp_error($response))
        {
            return false;
        }

        return [
            'body' => wp_remote_retrieve_body($response),
            'code' => (int) wp_remote_retrieve_response_code($response),
        ];
    }
}
