<?php

namespace ContentEgg\application;

defined('\ABSPATH') || exit;

use ContentEgg\application\helpers\CurrencyHelper;
use ContentEgg\application\helpers\LogoHelper;
use ContentEgg\application\components\families\FamilySchema;
use ContentEgg\application\components\families\FamilyStore;
use ContentEgg\application\components\families\FamilyWoo;
use ContentEgg\application\components\families\PriceSummary;
use ContentEgg\application\components\ExternalFeaturedImage;
use ContentEgg\application\components\AggregateOffer;
use ContentEgg\application\components\StructuredData;
use ContentEgg\application\components\ShortcodePreprocessor;
use ContentEgg\application\components\command\CommandFactory;
use ContentEgg\application\components\Pattern;
use ContentEgg\application\admin\GeneralConfig;
use ContentEgg\application\admin\import\AutoImportScheduler;
use ContentEgg\application\admin\import\FeedAutoImportScheduler;
use ContentEgg\application\blocks\productblock\ProductBlock;
use ContentEgg\application\blocks\couponblock\CouponBlock;
use ContentEgg\application\blocks\mediablock\MediaBlock;
use ContentEgg\application\admin\import\ProductImportScheduler;
use ContentEgg\application\admin\ProductMapMaintenance;
use ContentEgg\application\components\LinkIndexIndexer;
use ContentEgg\application\components\ProductIndexer;
use ContentEgg\application\components\OfferCountService;
use ContentEgg\application\components\PostSaveDataNotifier;
use ContentEgg\application\components\TemplateManager;
use ContentEgg\application\EggBlocks\EggBlocksLoader;
use ContentEgg\application\licensing\LicenseGate;

/**
 * Plugin class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class Plugin
{
    const version = '12.2.1';
    const db_version = 110;
    const wp_requires = '6.0';
    const slug = 'content-egg';
    const short_slug = 'cegg';
    const name = 'Content Egg';
    const product_id = 302;
    const website = 'https://www.keywordrush.com';
    const supportUri = 'https://www.keywordrush.com/contact';
    const panelUri = 'https://www.keywordrush.com/panel';

    private static $instance = null;
    private static $is_pro = null;
    private static $is_envato = null;
    private static $is_blocked = null;

    public static function getInstance()
    {
        if (self::$instance == null)
            self::$instance = new self;

        return self::$instance;
    }

    public static function registerComponents()
    {
        LocalRedirector::initAction();

        // Register widgets early
        \add_action('widgets_init', function ()
        {
            \register_widget(\ContentEgg\application\PriceMoversWidget::class);
            \register_widget(\ContentEgg\application\ProductSearchWidget::class);
        });
    }

    private function __construct()
    {
        $this->loadTextdomain();

        // Self-hosted plugin updates + wordpress.org slug-collision defense.
        // Registered on the core boot (not admin-only) so the WordPress background
        // update cron sees the plugin too. The defense (keeping the same-slug free
        // plugin from overwriting Pro) must run for EVERY Pro install regardless of
        // license state; advertising updates still gates on a server-issued token
        // and an unblocked license.
        if (self::isPro())
        {
            $offer_updates = (string) \get_option(LicenseGate::OPT_TOKEN, '') !== '' && !self::isBlocked();
            new Autoupdate(null, null, $offer_updates);
        }

        if (self::isFree() || (self::isPro() && self::isActivated()) || (self::isEnvato() && self::isActivated()))
        {
            EggShortcode::getInstance();
            BlockShortcode::getInstance();
            ShortcodePreprocessor::initAction();
            Pattern::initAction();
            ProductBlock::initAction();
            CouponBlock::initAction();
            MediaBlock::initAction();
            \ContentEgg\application\blocks\pricedropsblock\PriceDropsBlock::initAction();
            \ContentEgg\application\deals\Deals::init();

            // Group the four core data blocks (products, coupons, images, videos)
            // under their own "Content Egg" inserter category, separate from the
            // editorial "Egg Blocks". Priority 11 keeps it above Egg Blocks.
            add_filter('block_categories_all', function (array $categories): array
            {
                array_unshift($categories, array(
                    'slug'  => 'content-egg',
                    'title' => 'Content Egg',
                    'icon'  => null,
                ));
                return $categories;
            }, 11);
            EggBlocksLoader::initAction();
            GalleryScheduler::initAction();
            ProductMapMaintenance::initAction();
            LinkIndexIndexer::initAction();
            ProductIndexer::initAction();
            \add_action('wp_loaded', array($this, 'registerScripts'));

            if (!\is_admin())
            {
                \add_action('amp_post_template_css', array($this, 'registerAmpStyles'));
                ModuleViewer::getInstance()->init();
                ModuleUpdateVisit::getInstance()->init();
                CurrencyHelper::getInstance(GeneralConfig::getInstance()->option('lang'));
                ProductSearch::initAction();
                StructuredData::initAction();
            }
            ImageProxy::getInstance()->init();
            PriceAlert::getInstance()->init();
            \ContentEgg\application\components\pricehistory\PriceHistoryMigration::init();
            \ContentEgg\application\components\pricehistory\PriceHistoryMaintenance::init();
            \ContentEgg\application\components\pricedrops\PriceDropIndex::init();
            MaintenanceScheduler::initAction();
            AutoblogScheduler::initAction();
            ModuleUpdateScheduler::initAction();
            ProductPrefillScheduler::initAction();
            ImageOptimizeScheduler::initAction();
            VatRecalcScheduler::initAction();
            LogoHelper::initAction();
            FamilyStore::initAction();
            FamilySchema::initAction();
            PriceSummary::initAction();
            require_once \ContentEgg\PLUGIN_PATH . 'application/EggBlocks/blocks/variant-switcher/VariantSwitcherRenderer.php';
            \ContentEgg\application\EggBlocks\blocks\variantswitcher\VariantSwitcherRenderer::initShortcode();
            ProductImportScheduler::initAction();
            AutoImportScheduler::initAction();
            \ContentEgg\application\components\feed\FeedNewItems::initAction();
            \ContentEgg\application\components\feed\FeedNewItemsNotifier::initAction();
            if (self::isPro())
                FeedAutoImportScheduler::initAction();
            LinkIndexScheduler::initAction();
            WooIntegrator::initAction();
            // Registered here, not in WooIntegrator: that one bails out while WooCommerce is inactive.
            \add_action('activated_plugin', array(GeneralConfig::class, 'enableProductPostType'));
            FamilyWoo::initAction();
            OfferCountService::initAction();
            PostSaveDataNotifier::initAction();
            AmazonWooCheckout::initAction();
            ExternalFeaturedImage::initAction();
            AggregateOffer::initAction();
            AffiliateDisclaimer::initAction();
            ClicksRestController::getInstance()->init();
            BlockRenderRestController::getInstance()->init();
            ModulesRestController::getInstance()->init();
            PostProductsRestController::getInstance()->init();
            SiteProductsRestController::getInstance()->init();
            AgentAccessRestController::getInstance()->init();
            PriceAlertRestController::getInstance()->init();
            if (!self::isFree())
            {
                DataRestController::getInstance()->init();
            }

            CommandFactory::initAction();
            abilities\AbilitiesRegistrar::initAction();
        }

        if (self::isPaidBuild())
            MaintenanceCron::register();
    }

    public function registerScripts()
    {
        \wp_register_style('cegg-bootstrap5', \ContentEgg\PLUGIN_RES . '/site/bootstrap/css/cegg-bootstrap.min.css', array(), Plugin::version());
        \wp_register_style('cegg-bootstrap5-full', \ContentEgg\PLUGIN_RES . '/site/bootstrap/css/cegg-bootstrap.full.min.css', array(), Plugin::version());
        \wp_register_style('cegg-products', \ContentEgg\PLUGIN_RES . '/site/css/cegg-products.min.css', array(), Plugin::version());
        // Attach color-variant CSS to the handle so it travels with cegg-products
        // wherever it's loaded (including the iframed block editor canvas).
        if ($variant_css = TemplateManager::getVariantCss())
        {
            \wp_add_inline_style('cegg-products', $variant_css);
        }
        \wp_register_script('cegg-bootstrap5', \ContentEgg\PLUGIN_RES . '/site/bootstrap/js/bootstrap.min.js');
        \wp_register_script('cegg-chartjs', \ContentEgg\PLUGIN_RES . '/vendor/chartjs/chart.js');
        \wp_register_script('cegg-chartjs-adapter-date-fns', \ContentEgg\PLUGIN_RES . '/vendor/chartjs/chartjs-adapter-date-fns.js', array('cegg-chartjs'));
        \wp_register_script('cegg-price-history-chart', \ContentEgg\PLUGIN_RES . '/js/cegg-price-history-chart-min.js', array('cegg-chartjs-adapter-date-fns'), Plugin::version(), true);
        \wp_register_script('cegg-products-view', \ContentEgg\PLUGIN_RES . '/js/cegg-products-view-min.js', array(), Plugin::version());

        //deprecated
        \wp_register_style('egg-bootstrap', \ContentEgg\PLUGIN_RES . '/bootstrap/css/egg-bootstrap.min.css', array(), Plugin::version());
        \wp_register_script('bootstrap', \ContentEgg\PLUGIN_RES . '/bootstrap/js/bootstrap.min.js', array('jquery'), null, false);
        \wp_register_script('bootstrap-tab', \ContentEgg\PLUGIN_RES . '/bootstrap/js/tab.js', array('jquery'), null, false);
        \wp_register_script('bootstrap-tooltip', \ContentEgg\PLUGIN_RES . '/bootstrap/js/tooltip.js', array('jquery'), null, false);
        \wp_register_script('bootstrap-modal', \ContentEgg\PLUGIN_RES . '/bootstrap/js/modal.js', array('jquery'), null, false);
        \wp_register_script('bootstrap-popover', \ContentEgg\PLUGIN_RES . '/bootstrap/js/popover.js', array('bootstrap-tooltip'), null, false);
        \wp_register_style('egg-products', \ContentEgg\PLUGIN_RES . '/css/products.css', array(), Plugin::version());
        \wp_register_script('raphaeljs', \ContentEgg\PLUGIN_RES . '/js/morrisjs/raphael.min.js', array('jquery'));
        \wp_register_script('morrisjs', \ContentEgg\PLUGIN_RES . '/js/morrisjs/morris.min.js', array('raphaeljs'));
        \wp_register_style('morrisjs', \ContentEgg\PLUGIN_RES . '/js/morrisjs/morris.min.css');
    }

    public static function isDevEnvironment()
    {
        if (defined('CONTENT_EGG_DEBUG') && CONTENT_EGG_DEBUG)
            return true;
        else
            return false;
    }

    public static function version()
    {
        return self::version;
    }

    public static function slug()
    {
        return self::getSlug();
    }

    public static function getSlug()
    {
        return self::slug;
    }

    public static function getShortSlug()
    {
        return self::short_slug;
    }

    public static function getName()
    {
        return self::name;
    }

    public static function getApiBase()
    {
        return Installer::API_URL;
    }

    public static function isFree()
    {
        return !self::isPro();
    }

    public static function isPro()
    {
        if (self::$is_pro === null)
        {
            if (class_exists("\\ContentEgg\\application\\Autoupdate", true))
                self::$is_pro = true;
            else
                self::$is_pro = false;
        }
        return self::$is_pro;
    }

    public static function isEnvato()
    {
        if (self::$is_envato === null)
        {
            if (isset($_SERVER['KEYWORDRUSH_DEVELOPMENT']) && $_SERVER['KEYWORDRUSH_DEVELOPMENT'] == '16203273895503427')
                self::$is_envato = false;
            elseif (class_exists("\\ContentEgg\\application\\admin\\EnvatoConfig", true) || \get_option(Plugin::slug . '_env_install'))
                self::$is_envato = true;
            else
                self::$is_envato = false;
        }
        return self::$is_envato;
    }

    public static function isActivated()
    {
        if (self::isPro() && \ContentEgg\application\admin\LicConfig::getInstance()->option('license_key', false))
            return true;
        else
            return false;
    }

    public static function isInactiveEnvato()
    {
        if (self::isEnvato() && !self::isActivated())
            return true;
        else
            return false;
    }

    public static function isPaidBuild(): bool
    {
        if (class_exists('\\ContentEgg\\application\\Autoupdate', true))
            return true;
        if (\file_exists(\ContentEgg\PLUGIN_PATH . 'application/modules/Bolcom/ExtraDataBolcom.php'))
            return true;
        if (class_exists('\\ContentEgg\\application\\admin\\EnvatoConfig', true) || \get_option(self::slug . '_env_install'))
            return true;
        return false;
    }

    public static function isBlocked(): bool
    {
        if (self::$is_blocked === null)
        {
            if (!self::isPaidBuild())
                self::$is_blocked = false;
            else
                self::$is_blocked = (new LicenseGate())->isBlocked();
        }
        return self::$is_blocked;
    }

    public static function canDeactivateLicense(): bool
    {
        return (new LicenseGate())->canDeactivate();
    }

    public static function apiRequest($body)
    {
        return Installer::apiRequest($body);
    }

    public function loadTextdomain()
    {
        // plugin admin
        \load_plugin_textdomain('content-egg', false, dirname(\plugin_basename(\ContentEgg\PLUGIN_FILE)) . '/languages/');

        // frontend templates
        $lang = GeneralConfig::getInstance()->option('lang');
        $mo_files = array();
        if (defined('LOCO_LANG_DIR'))
            $mo_files[] = \trailingslashit(LOCO_LANG_DIR) . 'plugins/content-egg-tpl-' . $lang . '.mo'; // loco lang dir
        $mo_files[] = \trailingslashit(WP_LANG_DIR) . 'plugins/content-egg-tpl-' . $lang . '.mo'; // wp lang dir
        $mo_files[] = \ContentEgg\PLUGIN_PATH . 'languages/tpl/content-egg-tpl-' . strtoupper($lang) . '.mo'; // plugin lang dir
        foreach ($mo_files as $mo_file)
        {
            if (file_exists($mo_file) && is_readable($mo_file))
            {
                if (\load_textdomain('content-egg-tpl', $mo_file))
                    return;
            }
        }
    }

    public static function getPluginDomain()
    {
        return 'https://www.keywordrush.com/';
    }

    public static function pluginSiteUrl(string $campaign = 'general', string $page = 'landing', ?string $content = null): string
    {
        $base = rtrim(self::getPluginDomain(), '/');
        $path = ($page === 'pricing') ? '/contentegg/pricing' : '/contentegg';

        $utmSource = Plugin::isFree() ? 'cefree' : 'cepro';

        $params = [
            'utm_source'   => $utmSource,
            'utm_medium'   => 'referral',
            'utm_campaign' => $campaign,
            'utm_content'  => $content,
        ];

        $params = array_filter($params, static function ($v)
        {
            return $v !== null && $v !== '';
        });

        $query = http_build_query($params);

        return $base . $path . ($query !== '' ? ('?' . $query) : '');
    }

    public static function pluginLandingUrl(string $campaign = 'general', ?string $content = null): string
    {
        return self::pluginSiteUrl($campaign, 'landing', $content);
    }

    public static function pluginPricingUrl(string $campaign = 'general', ?string $content = null): string
    {
        return self::pluginSiteUrl($campaign, 'pricing', $content);
    }

    public static function pluginDocsUrl()
    {
        return 'https://ce-docs.keywordrush.com';
    }

    public function registerAmpStyles()
    {
        echo '.egg-container table td{padding:0} .egg-container .btn,.egg-container .cegg-price{white-space:nowrap;font-weight:700}.cegg-couponcode,.cegg-gridbox a{text-decoration:none}.egg-container .cegg-gridbox{box-shadow:0 8px 16px -6px #eee;border:1px solid #ddd;margin-bottom:25px;padding:20px}.egg-container .egg-listcontainer .row-products>div{margin-bottom:12px}.egg-container .btn{display:inline-block;padding:7px 14px;margin-bottom:0;font-size:14px;line-height:1.42857143;text-align:center;vertical-align:middle;touch-action:manipulation;cursor:pointer;user-select:none;background-image:none;border:1px solid transparent;border-radius:4px}.egg-container .btn-danger{color:#fff;background-color:#5cb85c;border-color:#4cae4c;text-decoration:none}.egg-container .panel-default{border:1px solid #ddd;padding:20px}.cegg-price-alert-wrap,.cegg-price-tracker-item div[id$=chart]{display:none}.cegg-price-tracker-panel .btn{margin-bottom:6px}.egg-container .cegg-no-top-margin{margin-top:0}.egg-container .cegg-mb5{margin-bottom:5px}.egg-container .cegg-mb10{margin-bottom:10px}.egg-container .cegg-mb15{margin-bottom:15px}.egg-container .cegg-mb20{margin-bottom:20px}.egg-container .cegg-mb25{margin-bottom:25px}.egg-container .cegg-mb30{margin-bottom:30px}.egg-container .cegg-mb35{margin-bottom:35px}.egg-container .cegg-lineh-20{line-height:20px}.egg-container .cegg-mr10{margin-right:10px}.egg-container .cegg-mr5{margin-right:5px}.egg-container .btn.cegg-btn-big{padding:13px 60px;line-height:1;font-size:20px;font-weight:700}.cegg-couponcode{text-align:center;background:#efffda;padding:8px;display:block;border:2px dashed #5cb85c;margin-bottom:12px}.cegg-bordered-box{border:2px solid #ededed;padding:25px}.cegg-price-tracker-item .cegg-price{font-size:22px;font-weight:700}.egg-list-coupons .btn{font-size:16px;font-weight:700;display:block}.cegg-listlogo-title{line-height:18px;font-size:15px}.cegg-list-withlogos .cegg-price,.egg-listcontainer .cegg-price{font-weight:700;font-size:20px;color:#5aaf0b}.egg-container .cegg-list-withlogos .btn{font-weight:700;font-size:15px;padding:8px 16px}.cegg-price-row strike{opacity:.42;font-size:90%}.cegg-list-logo-title{font-weight:700;font-size:17px}.egg-container .cegg-btn-grid .btn{display:block;margin-bottom:10px}#cegg_market .cegg-image-container img{max-height:350px}.cegg-review-block{padding:20px;border:1px solid #eee}.cegg-line-hr{clear:both;border-top:1px solid #eee;height:1px}.amp-wp-article-content .cegg-btn-row amp-img,.amp-wp-article-content .cegg-desc-cell amp-img,.amp-wp-article-content .cegg-price-tracker-panel .cegg-mb5 amp-img,.amp-wp-article-content .producttitle amp-img{display:inline-block;margin:0 4px 0 0;vertical-align:middle}.egg-container .cegg-promotion{top:25px;left:0;position:absolute;z-index:10}.egg-container .cegg-discount{background-color:#eb5e58;border-radius:0 4px 4px 0;color:#fff;display:inline-block;font-size:16px;padding:3px 5px}.cegg-thumb{position:relative}'
            . '@media (max-width: 767px) {body .egg-container .hidden-xs {display: none;} body .egg-container .visible-xs {display: block;}} body .egg-container .visible-xs {display: none;}';
    }

    public static function isTooMuchNicheActive()
    {
        return in_array('too-much-niche/too-much-niche.php', apply_filters('active_plugins', get_option('active_plugins')));
    }
}
