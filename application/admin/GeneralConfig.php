<?php

namespace ContentEgg\application\admin;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\Config;
use ContentEgg\application\Plugin;
use ContentEgg\application\admin\PluginAdmin;
use ContentEgg\application\components\ai\AiClient;
use ContentEgg\application\models\PriceAlertModel;
use ContentEgg\application\components\email\EmailTokens;
use ContentEgg\application\components\PriceAlertMailer;
use ContentEgg\application\PriceAlertRestController;
use ContentEgg\application\components\ImageOptimizeService;
use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\components\TemplateManager;
use ContentEgg\application\components\WooSyncScope;
use ContentEgg\application\helpers\WooHelper;
use ContentEgg\application\helpers\TemplateHelper;
use ContentEgg\application\helpers\TextHelper;
use ContentEgg\application\LocalRedirector;
use ContentEgg\application\components\ShopStore;
use ContentEgg\application\components\ShopMigration;
use ContentEgg\application\deals\DealPostType;

/**
 * GeneralConfig class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class GeneralConfig extends Config
{

    private static $affiliate_modules;

    public function page_slug()
    {
        return Plugin::slug() . '';
    }

    public function option_name()
    {
        return 'contentegg_options';
    }

    /**
     * While deals are on, the Deal post type is always a Content Egg post type.
     * Product search, the Product Manager and the REST product routes all gate
     * on this option; asking users to also tick "Deals" there would be one more
     * way for a deal page to have no products.
     */
    public function option($opt_name, $default = null)
    {
        $value = parent::option($opt_name, $default);

        if ($opt_name === 'post_types' && parent::option('deals_enabled'))
        {
            $value = (array) $value;
            if (!in_array(DealPostType::POST_TYPE, $value, true))
                $value[] = DealPostType::POST_TYPE;
        }

        return $value;
    }

    /**
     * The email fields show the built-in text when they are empty (see
     * Config::render_email_body), so a form saved without touching them posts
     * that text back. Stored as typed it would stop following the plugin's
     * default and its translation; it goes back to empty instead.
     */
    public function validate($input)
    {
        $out = parent::validate($input);
        if (!is_array($out))
            return $out;

        $modern = ($out['price_alert_design'] ?? $this->option('price_alert_design')) === 'modern'
            && PriceAlertModel::schemaReady();

        return PriceAlertMailer::withoutDefaultTexts($out, $modern);
    }

    public function add_admin_menu()
    {
        \add_submenu_page(Plugin::slug, __('Settings', 'content-egg') . ' &lsaquo; Content Egg', __('Settings', 'content-egg'), 'manage_options', $this->page_slug, array($this, 'settings_page'));
    }

    private static function frontendTexts()
    {
        return array(
            'EXPERT SCORE' => __('EXPERT SCORE', 'content-egg-tpl'),
            'Amazon price updated:' => __('Amazon price updated:', 'content-egg-tpl'),
            'Updated:' => __('Updated:', 'content-egg-tpl'),
            'Offers:' => __('Offers:', 'content-egg-tpl'),
            'in stock' => __('in stock', 'content-egg-tpl'),
            'out of stock' => __('out of stock', 'content-egg-tpl'),
            'Refurbished' => __('Refurbished', 'content-egg-tpl'),
            'Used' => __('Used', 'content-egg-tpl'),
            'Show Code' => __('Show Code', 'content-egg-tpl'),
            'See details' => __('See details', 'content-egg-tpl'),
            'Get deal' => __('Get deal', 'content-egg-tpl'),
            'Coupons' => __('Coupons', 'content-egg-tpl'),
            'Last updated on %s' => __('Last updated on %s', 'content-egg-tpl'),
            'as of %s' => __('as of %s', 'content-egg-tpl'),
            '%d new from %s' => __('%d new from %s', 'content-egg-tpl'),
            '%d used from %s' => __('%d used from %s', 'content-egg-tpl'),
            'Free shipping' => __('Free shipping', 'content-egg-tpl'),
            'OFF' => __('OFF', 'content-egg-tpl'),
            'Plus %s Cash Back' => __('Plus %s Cash Back', 'content-egg-tpl'),
            'Sign in to earn %s Cash Back' => __('Sign in to earn %s Cash Back', 'content-egg-tpl'),
            'Price' => __('Price', 'content-egg-tpl'),
            'Features' => __('Features', 'content-egg-tpl'),
            'Specifications' => __('Specifications', 'content-egg-tpl'),
            'Statistics' => __('Statistics', 'content-egg-tpl'),
            'Current Price' => __('Current Price', 'content-egg-tpl'),
            'Highest Price' => __('Highest Price', 'content-egg-tpl'),
            'Lowest Price' => __('Lowest Price', 'content-egg-tpl'),
            'Since %s' => __('Since %s', 'content-egg-tpl'),
            'The price is low right now' => __('The price is low right now', 'content-egg-tpl'),
            'The price is typical right now' => __('The price is typical right now', 'content-egg-tpl'),
            'The price is high right now' => __('The price is high right now', 'content-egg-tpl'),
            /* translators: %s: a percentage, such as 9% */
            '%s below the typical price' => __('%s below the typical price', 'content-egg-tpl'),
            /* translators: %s: a percentage, such as 9% */
            '%s above the typical price' => __('%s above the typical price', 'content-egg-tpl'),
            /* translators: %s: the usual price */
            'Typical price: %s' => __('Typical price: %s', 'content-egg-tpl'),
            /* translators: 1: the lower price, 2: the higher price of the usual range */
            'Typical price: %1$s – %2$s' => __('Typical price: %1$s – %2$s', 'content-egg-tpl'),
            'Low' => __('Low', 'content-egg-tpl'),
            'Typical' => __('Typical', 'content-egg-tpl'),
            'High' => __('High', 'content-egg-tpl'),
            '30 days' => __('30 days', 'content-egg-tpl'),
            '90 days' => __('90 days', 'content-egg-tpl'),
            '6 months' => __('6 months', 'content-egg-tpl'),
            '1 year' => __('1 year', 'content-egg-tpl'),
            'Best price' => __('Best price', 'content-egg-tpl'),
            /* translators: %d: how many more shops are folded away */
            '+%d more' => __('+%d more', 'content-egg-tpl'),
            'Show less' => __('Show less', 'content-egg-tpl'),
            'Price drops' => __('Price drops', 'content-egg-tpl'),
            'Price drop' => __('Price drop', 'content-egg-tpl'),
            'Lowest in 90 days' => __('Lowest in 90 days', 'content-egg-tpl'),
            'Lowest price in 90 days' => __('Lowest price in 90 days', 'content-egg-tpl'),
            /* translators: %s: the usual price, such as $229.95 */
            'Usually %s' => __('Usually %s', 'content-egg-tpl'),
            /* translators: %s: the usual price, such as $229.95 */
            'usually %s' => __('usually %s', 'content-egg-tpl'),
            'Dropped today' => __('Dropped today', 'content-egg-tpl'),
            'Dropped yesterday' => __('Dropped yesterday', 'content-egg-tpl'),
            /* translators: %d: how many days ago the price fell */
            'Dropped %d days ago' => __('Dropped %d days ago', 'content-egg-tpl'),
            /* translators: 1: a percentage number such as 26, 2: the usual price */
            '%1$d%% below the usual %2$s' => __('%1$d%% below the usual %2$s', 'content-egg-tpl'),
            'Out of stock' => __('Out of stock', 'content-egg-tpl'),
            'Last price changes' => __('Last price changes', 'content-egg-tpl'),
            'Start date: %s' => __('Start date: %s', 'content-egg-tpl'),
            'End date: %s' => __('End date: %s', 'content-egg-tpl'),
            'Valid until %s' => __('Valid until %s', 'content-egg-tpl'),
            'Copy code' => __('Copy code', 'content-egg-tpl'),
            'Copied!' => __('Copied!', 'content-egg-tpl'),
            'Copy %s and open the shop' => __('Copy %s and open the shop', 'content-egg-tpl'),
            '%1$s — copy %2$s and open the shop' => __('%1$s — copy %2$s and open the shop', 'content-egg-tpl'),
            'ends today' => __('ends today', 'content-egg-tpl'),
            'ends in %s days' => __('ends in %s days', 'content-egg-tpl'),
            'Set Alert for' => __('Set Alert for', 'content-egg-tpl'),
            'Price History' => __('Price History', 'content-egg-tpl'),
            'Create Your Free Price Drop Alert!' => __('Create Your Free Price Drop Alert!', 'content-egg-tpl'),
            'Wait For A Price Drop' => __('Wait For A Price Drop', 'content-egg-tpl'),
            'Your Email' => __('Your Email', 'content-egg-tpl'),
            'Desired Price' => __('Desired Price', 'content-egg-tpl'),
            'SET ALERT' => __('SET ALERT', 'content-egg-tpl'),
            'You will receive a notification when the price drops.' => __('You will receive a notification when the price drops.', 'content-egg-tpl'),
            'Any drop' => __('Any drop', 'content-egg-tpl'),
            'Custom' => __('Custom', 'content-egg-tpl'),
            'Any price drop' => __('Any price drop', 'content-egg-tpl'),
            'Alert me when the price drops' => __('Alert me when the price drops', 'content-egg-tpl'),
            'Lowest price so far: %s' => __('Lowest price so far: %s', 'content-egg-tpl'),
            'Almost done. Check your inbox to finish setting up your alert.' => __('Almost done. Check your inbox to finish setting up your alert.', 'content-egg-tpl'),
            'Alert me if it drops further' => __('Alert me if it drops further', 'content-egg-tpl'),
            /* translators: %s: the price the alert waits for */
            'We will email you once if the price drops below %s.' => __('We will email you once if the price drops below %s.', 'content-egg-tpl'),
            /* translators: %s: the price the alert waits for */
            'Done. We will email you once if the price drops below %s.' => __('Done. We will email you once if the price drops below %s.', 'content-egg-tpl'),
            'You already have an alert for this product.' => __('You already have an alert for this product.', 'content-egg-tpl'),
            'Manage your alerts' => __('Manage your alerts', 'content-egg-tpl'),
            'Alerts you on any price drop.' => __('Alerts you on any price drop.', 'content-egg-tpl'),
            'Or wait for a lower price' => __('Or wait for a lower price', 'content-egg-tpl'),
            /* translators: %s: an example price */
            'e.g. %s' => __('e.g. %s', 'content-egg-tpl'),
            'Set price' => __('Set price', 'content-egg-tpl'),
            'Product no longer available' => __('Product no longer available', 'content-egg-tpl'),
            'Your alert is confirmed.' => __('Your alert is confirmed.', 'content-egg-tpl'),
            'Confirm' => __('Confirm', 'content-egg-tpl'),
            'Your alert is already confirmed.' => __('Your alert is already confirmed.', 'content-egg-tpl'),
            'Get an alert when the price drops' => __('Get an alert when the price drops', 'content-egg-tpl'),
            'Get an email when it is back in stock' => __('Get an email when it is back in stock', 'content-egg-tpl'),
            /* translators: 1: product title, 2: its current price */
            '%1$s costs %2$s now.' => __('%1$s costs %2$s now.', 'content-egg-tpl'),
            /* translators: %s: product title */
            '%s is out of stock right now.' => __('%s is out of stock right now.', 'content-egg-tpl'),
            'Set alert' => __('Set alert', 'content-egg-tpl'),
            'Notify me' => __('Notify me', 'content-egg-tpl'),
            'Close' => __('Close', 'content-egg-tpl'),
            'I agree to the %s.' => __('I agree to the %s.', 'content-egg-tpl'),
            'Privacy Policy' => __('Privacy Policy', 'content-egg-tpl'),
            'Sorry. No products found.' => __('Sorry. No products found.', 'content-egg-tpl'),
            'Search Results for "%s"' => __('Search Results for "%s"', 'content-egg-tpl'),
            'Price per unit: %s' => __('Price per unit: %s', 'content-egg-tpl'),
            'today' => __('today', 'content-egg-tpl'),
            '%s ago' => __('%s ago', 'content-egg-tpl'),
            '%d day ago' => __('%d day ago', 'content-egg-tpl'),
            '%d days ago' => __('%d days ago', 'content-egg-tpl'),
            'Shop %d Offers' => __('Shop %d Offers', 'content-egg-tpl'),
            'from' => __('from', 'content-egg-tpl'),
            'Free delivery' => __('Free delivery', 'content-egg-tpl'),
            'Incl. %s delivery' => __('Incl. %s delivery', 'content-egg-tpl'),
            '%s incl. delivery' => __('%s incl. delivery', 'content-egg-tpl'),
            '%s at %s' => __('%s at %s', 'content-egg-tpl'),
            'View Price at %s' => __('View Price at %s', 'content-egg-tpl'),
            'View on %s' => __('View on %s', 'content-egg-tpl'),
            'Show %d More' => __('Show %d More', 'content-egg-tpl'),
            '+ Delivery *' => __('+ Delivery *', 'content-egg-tpl'),
            '* Delivery cost shown at checkout.' => __('* Delivery cost shown at checkout.', 'content-egg-tpl'),
            'Last Amazon price update was: %s' => __('Last Amazon price update was: %s', 'content-egg-tpl'),
            'Checkout on Amazon' => __('Checkout on Amazon', 'content-egg-tpl'),
            'All fields are required.' => __('All fields are required.', 'content-egg-tpl'),
            'Please indicate that you have read and agree to the Privacy Policy.' => __('Please indicate that you have read and agree to the Privacy Policy.', 'content-egg-tpl'),
            'Your email address is invalid.' => __('Your email address is invalid.', 'content-egg-tpl'),
            'The price has already been reached.' => __('The price has already been reached.', 'content-egg-tpl'),
            'You already tracking this product.' => __('You already tracking this product.', 'content-egg-tpl'),
            'We are now tracking this product for you. Please verify your email address to be notified of price drops.' => __('We are now tracking this product for you. Please verify your email address to be notified of price drops.', 'content-egg-tpl'),
            'We are now tracking this product for you. Please verify your email address to be notified when it is back in stock.' => __('We are now tracking this product for you. Please verify your email address to be notified when it is back in stock.', 'content-egg-tpl'),
            'Your email has been verified. We will let you know by email when it is back in stock.' => __('Your email has been verified. We will let you know by email when it is back in stock.', 'content-egg-tpl'),
            'Internal Error. Please notify the administrator.' => __('Internal Error. Please notify the administrator.', 'content-egg-tpl'),
            'Your session has expired. Please reload the page and try again.' => __('Your session has expired. Please reload the page and try again.', 'content-egg-tpl'),
            'Invalid request.' => __('Invalid request.', 'content-egg-tpl'),
            'Product not found.' => __('Product not found.', 'content-egg-tpl'),
            'Too many attempts. Please try again later.' => __('Too many attempts. Please try again later.', 'content-egg-tpl'),
            'Something went wrong. Please try again.' => __('Something went wrong. Please try again.', 'content-egg-tpl'),
            'Your email has been verified. We will let you know by email when the Price Drops.' => __('Your email has been verified. We will let you know by email when the Price Drops.', 'content-egg-tpl'),
            'Success!' => __('Success!', 'content-egg-tpl'),
            'Unsubscribed!' => __('Unsubscribed!', 'content-egg-tpl'),
            'You are now unsubscribed from our Price Alerts via email.' => __('You are now unsubscribed from our Price Alerts via email.', 'content-egg-tpl'),
            'Your subscription has been deleted from our database.' => __('Your subscription has been deleted from our database.', 'content-egg-tpl'),
            'Stop all price alert emails sent to %s?' => __('Stop all price alert emails sent to %s?', 'content-egg-tpl'),
            'Delete this price alert for %s?' => __('Delete this price alert for %s?', 'content-egg-tpl'),
            'Unsubscribe' => __('Unsubscribe', 'content-egg-tpl'),
            'Delete' => __('Delete', 'content-egg-tpl'),
            'Price Alerts' => __('Price Alerts', 'content-egg-tpl'),
            'Back to the site' => __('Back to the site', 'content-egg-tpl'),
            'This link is no longer valid, or the alerts were already removed.' => __('This link is no longer valid, or the alerts were already removed.', 'content-egg-tpl'),
            'You have no open price alerts.' => __('You have no open price alerts.', 'content-egg-tpl'),
            'Current price: %s' => __('Current price: %s', 'content-egg-tpl'),
            'Awaiting confirmation' => __('Awaiting confirmation', 'content-egg-tpl'),
            'Save' => __('Save', 'content-egg-tpl'),
            'Remove' => __('Remove', 'content-egg-tpl'),
            'Remove all alerts' => __('Remove all alerts', 'content-egg-tpl'),
            'Back in stock' => __('Back in stock', 'content-egg-tpl'),
            'Your price alert has been updated.' => __('Your price alert has been updated.', 'content-egg-tpl'),
        );
    }

    public static function langs()
    {
        return array(
            'ar' => 'Arabic (ar)',
            'bg' => 'Bulgarian (bg)',
            'ca' => 'Catalan (ca)',
            'zh' => 'Chinese (zh)',
            'hr' => 'Croatian (hr)',
            'cs' => 'Czech (cs)',
            'da' => 'Danish (da)',
            'nl' => 'Dutch (nl)',
            'en' => 'English (en)',
            'et' => 'Estonian (et)',
            'tl' => 'Filipino (tl)',
            'fi' => 'Finnish (fi)',
            'fr' => 'French (fr)',
            'de' => 'German (de)',
            'el' => 'Greek (el)',
            'iw' => 'Hebrew (iw)',
            'hi' => 'Hindi (hi)',
            'hu' => 'Hungarian (hu)',
            'is' => 'Icelandic (is)',
            'id' => 'Indonesian (id)',
            'it' => 'Italian (it)',
            'ja' => 'Japanese (ja)',
            'ko' => 'Korean (ko)',
            'lv' => 'Latvian (lv)',
            'lt' => 'Lithuanian (lt)',
            'ms' => 'Malay (ms)',
            'no' => 'Norwegian (no)',
            'fa' => 'Persian (fa)',
            'pl' => 'Polish (pl)',
            'pt' => 'Portuguese (pt)',
            'br' => 'Portuguese (br)',
            'ro' => 'Romanian (ro)',
            'ru' => 'Russian (ru)',
            'sr' => 'Serbian (sr)',
            'sk' => 'Slovak (sk)',
            'sl' => 'Slovenian (sl)',
            'es' => 'Spanish (es)',
            'sv' => 'Swedish (sv)',
            'th' => 'Thai (th)',
            'tr' => 'Turkish (tr)',
            'uk' => 'Ukrainian (uk)',
            'ur' => 'Urdu (ur)',
            'vi' => 'Vietnamese (vi)',
        );
    }

    protected function options()
    {
        $options = array_merge(
            $this->getGeneralOptions(),
            $this->getFrontendOptions(),
            $this->getEggBlocksOptions(),
            $this->getAiOptions(),
            $this->getWooCommerceOptions(),
            $this->getPriceAlertOptions(),
            $this->getFrontendSearchOptions(),
            $this->getShopsOptions(),
            $this->getDealsOptions(),
            $this->getDeprecatedOptions(),
        );

        $options = \apply_filters('cegg_general_config', $options);

        return $options;
    }

    /**
     * Deals is always a Content Egg post type while deals are on (see option()),
     * so its box is shown ticked and locked rather than as a choice that does
     * nothing.
     */
    public function render_post_types($args)
    {
        if (parent::option('deals_enabled'))
            $args['locked_options'] = array(DealPostType::POST_TYPE => __('always on while Deals are enabled', 'content-egg'));

        $this->render_checkbox_list($args);
    }

    /**
     * The scope dropdown, plus a way out for the state that used to be a silent
     * support issue: scope "selected" with nothing selected syncs nothing.
     * Read the options here, not in options(): the Config constructor builds
     * the field list before the stored values are loaded.
     */
    public function render_woo_sync_scope($args)
    {
        $this->render_dropdown($args);

        // "Manually Only" hides the scope and both module lists; otherwise only the
        // list the chosen scope reads is shown. Hidden checkboxes are still
        // submitted, so a hidden list keeps its ticks for a switch back.
        echo '<script>jQuery(function($){'
            . 'var $criteria=$("#label-woocommerce_product_sync"),$scope=$(' . \wp_json_encode('#' . $args['label_for']) . ');'
            . 'function toggle(){var auto=$criteria.val()!=="manually",all=$scope.val()===' . \wp_json_encode(WooSyncScope::SCOPE_ALL) . ';'
            . '$("tr.cegg-woo-scope").toggle(auto);'
            . '$("tr.cegg-woo-scope-selected,.cegg-woo-scope-off").toggle(auto&&!all);'
            . '$("tr.cegg-woo-scope-all").toggle(auto&&all);}'
            . '$criteria.add($scope).on("change",toggle);toggle();'
            . '});</script>';

        if ($args['value'] === WooSyncScope::SCOPE_ALL)
            return;

        if (WooSyncScope::normalizeList($this->option('woocommerce_modules')))
            return;

        // Nothing to switch on for a site without WooCommerce, or one that syncs by hand.
        if (!WooHelper::isWooActive() || $this->option('woocommerce_product_sync') === 'manually')
            return;

        $url = \wp_nonce_url(\add_query_arg(WooSyncScopeSwitch::ACTION, WooSyncScope::SCOPE_ALL), WooSyncScopeSwitch::ACTION);

        echo '<div class="notice notice-warning inline cegg-woo-scope-off"><p>';
        echo esc_html__('Automatic synchronization is off: no module is selected.', 'content-egg');
        echo ' ' . esc_html__('Switching to all modules starts updating WooCommerce prices from your offers.', 'content-egg');
        echo '</p><p><a href="' . esc_url($url) . '" class="button button-primary">'
            . esc_html__('Switch to all modules', 'content-egg') . '</a></p>';
        echo '</div>';
    }

    /**
     * The form lists only the post types registered right now, so saving while
     * WooCommerce is inactive used to drop "product" — and the box stayed unticked
     * after WooCommerce came on. A post type the form doesn't list at save time
     * (not registered, or registered but not public - Deals turned off) keeps the
     * state it had (the default, if the settings were never saved).
     */
    public function keepUnlistedPostTypes($value)
    {
        $value = is_array($value) ? $value : array();
        $listed = $this->getPostTypeList();

        foreach ((array) $this->get_current('post_types') as $type)
        {
            if (is_string($type) && $type !== '' && !isset($listed[$type]))
            {
                $value[$type] = $type;
            }
        }

        return $value;
    }

    /**
     * Sites that saved their settings before WooCommerce was installed have
     * "product" missing from the stored list. Turn it on when WooCommerce is
     * activated; never-saved settings already default to it.
     */
    public static function enableProductPostType($plugin)
    {
        if ($plugin !== 'woocommerce/woocommerce.php')
        {
            return;
        }

        $options = \get_option('contentegg_options', array());
        if (!is_array($options) || !isset($options['post_types']) || !is_array($options['post_types']))
        {
            return;
        }

        if (in_array('product', $options['post_types'], true))
        {
            return;
        }

        $options['post_types']['product'] = 'product';
        \update_option('contentegg_options', $options);
    }

    public function getPostTypeList()
    {
        $post_types = get_post_types(array('public' => true), 'names');
        $post_types = array_diff($post_types, array('attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache'));

        foreach ($post_types as $k => $post_type)
        {
            $post_types[$k] = get_post_type_object($post_type)->labels->name;
        }

        return $post_types;
    }

    private function getGeneralOptions()
    {
        $post_types = self::getPostTypeList();

        $clear_cache_url  = wp_nonce_url(
            get_admin_url(get_current_blog_id(), 'admin.php?page=content-egg-tools&action=clear-logo-cache'),
            'cegg_clear-logo-cache'
        );

        return array(
            'lang' => array(
                'title' => __('Website Language', 'content-egg'),
                'description' => __('Set the language for the frontend display.', 'content-egg'),
                'dropdown_options' => self::langs(),
                'callback' => array($this, 'render_dropdown'),
                'default' => self::getDefaultLang(),
                'section' => __('General settings', 'content-egg'),
            ),
            'external_featured_images' => array(
                'title' => __('External Featured Images', 'content-egg'),
                'description' => __('Enable or disable the use of featured images sourced from external URLs.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'disabled' => __('Disabled - Use internal image', 'content-egg'),
                    'enabled_internal_priority' => __('Enabled - Internal image takes priority', 'content-egg'),
                    'enabled_external_priority' => __('Enabled - External image takes priority', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('General settings', 'content-egg'),
            ),
            'image_proxy' => array(
                'title' => __('Image Proxy', 'content-egg'),
                'description' => sprintf(__('Enable a local proxy for external Amazon images. This may increase server load, so enable only if <a target="_blank" href="%s">necessary</a>.', 'content-egg'), 'https://ce-docs.keywordrush.com/faq/is-content-egg-gdpr-compliant#product-images-and-embedded-content'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'disabled' => __('Disabled', 'content-egg'),
                    'enabled' => __('Enabled', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('General settings', 'content-egg'),
            ),
            'image_optimization' => array(
                'title' => __('Image Optimization', 'content-egg'),
                'description' => __('Resize oversized product images saved on your server ("Save images" option) for faster pages. Product modules only.<br>Runs in the background, so it may take a while to process all images. Originals are replaced.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'disabled' => __('Disabled', 'content-egg'),
                    'enabled' => __('Enabled', 'content-egg'),
                ),
                'default' => 'enabled',
                'section' => __('General settings', 'content-egg'),
            ),
            'image_optimization_max_size' => array(
                'title' => __('Image Max Size (px)', 'content-egg'),
                'description' => sprintf(__('Maximum width or height, in pixels, for locally saved product images (%1$d-%2$d). The default of 1000px comfortably covers all templates, including retina displays. Lowering this value re-scans existing images.', 'content-egg'), ImageOptimizeService::MIN_MAX_SIZE, ImageOptimizeService::MAX_MAX_SIZE),
                'callback' => array($this, 'render_input'),
                'default' => 1000,
                'validator' => array(
                    'trim',
                    array(
                        'call' => array($this, 'imageMaxSizeFilter'),
                        'type' => 'filter',
                    ),
                ),
                'section' => __('General settings', 'content-egg'),
            ),
            'image_optimization_quality' => array(
                'title' => __('Image Quality', 'content-egg'),
                'description' => sprintf(__('JPEG/WebP compression quality (%1$d-100) applied when images are resized.', 'content-egg'), ImageOptimizeService::MIN_QUALITY),
                'callback' => array($this, 'render_input'),
                'default' => 82,
                'validator' => array(
                    'trim',
                    array(
                        'call' => array($this, 'imageQualityFilter'),
                        'type' => 'filter',
                    ),
                ),
                'section' => __('General settings', 'content-egg'),
            ),
            'post_types' => array(
                'title' => 'Post Types',
                'description' => __('Select the post types that you want to integrate with the Content Egg plugin.', 'content-egg'),
                'checkbox_options' => $post_types,
                'callback' => array($this, 'render_post_types'),
                'default' => array('post', 'page', 'product'),
                'validator' => array(
                    array(
                        'call' => array($this, 'keepUnlistedPostTypes'),
                        'type' => 'filter',
                    ),
                ),
                'section' => __('General settings', 'content-egg'),
            ),
            // Two settings, not one, mirroring Cashback Tracker's own pair
            // under WooCommerce: a catalogue whose links are already network
            // deeplinks needs no stamping for the rate to be worth printing,
            // and a site that stamps links may not want a rate in every card.
            //
            // Dropdowns, NOT checkboxes: get_current() returns false for a
            // checkbox missing from a non-empty stored row and never reaches
            // its default, so every existing install would silently upgrade
            // with both switched off. Same reason as coupons_use_cashback_tracker.
            'cashback_tracking' => array(
                'title' => __('Credit purchases to your members', 'content-egg'),
                'description' => sprintf(__('Turn product links into %s tracking links, so a purchase is credited to the signed-in member&rsquo;s cashback account.', 'content-egg'), '<a target="_blank" href="https://www.keywordrush.com/cashbacktracker">Cashback Tracker</a>')
                    . '<p class="description">' . __('A link that already goes through one of your affiliate networks gets the member&rsquo;s tracking id added. A link to any other shop Cashback Tracker knows is replaced with its tracking link &mdash; which means that shop&rsquo;s commission goes through that network instead of any affiliate ID the link carried before. Links to shops it does not know are left exactly as they are.', 'content-egg') . '</p>',
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled' => __('Enabled', 'content-egg'),
                    'disabled' => __('Disabled', 'content-egg'),
                ),
                'default' => 'enabled',
                'section' => __('General settings', 'content-egg'),
            ),
            'cashback_badge' => array(
                'title' => __('Show the cashback rate', 'content-egg'),
                'description' => __('Print the rate beside offers from shops Cashback Tracker knows &mdash; &ldquo;Plus 4.5% Cash Back&rdquo;. Visitors who are not signed in are told what they would earn instead.', 'content-egg')
                    . '<p class="description">' . __('Nothing is shown when your site has cashback features switched off, or when Cashback Tracker is set to credit the post author rather than the reader.', 'content-egg') . '</p>',
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled' => __('Enabled', 'content-egg'),
                    'disabled' => __('Disabled', 'content-egg'),
                ),
                'default' => 'enabled',
                'section' => __('General settings', 'content-egg'),
            ),

            'outofstock_product' => array(
                'title' => __('Out of Stock Products', 'content-egg'),
                'description' => __('Choose how to manage products that are out of stock.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    '' => __('Do nothing', 'content-egg'),
                    'hide_price' => __('Hide price', 'content-egg'),
                    'hide_product' => __('Hide product', 'content-egg'),
                ),
                'default' => '',
                'section' => __('General settings', 'content-egg'),
            ),
            // A dropdown, not a checkbox (see cashback_tracking above): a
            // missing key must read as 'disabled', so existing sites keep
            // treating every offer alike until the owner changes it.
            'exclude_non_new_offers' => array(
                'title' => __('Used and Refurbished Offers', 'content-egg'),
                'description' => __('Choose whether used and refurbished offers can set the best price. The condition comes from the module or feed, or from a clear word in the product title; offers of unknown condition always count as new.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'disabled' => __('Treat like new offers', 'content-egg'),
                    'enabled' => __('Exclude from the best price, WooCommerce price, price history and alerts', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('General settings', 'content-egg'),
            ),

            'vat_normalize' => array(
                'title' => __('Normalize Shop Prices', 'content-egg'),
                'description' => __('Bring every shop\'s prices onto one VAT basis before they are saved. Set each shop\'s VAT basis and rate under Content Egg → Shops. Stored prices and price history are recalculated in the background.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    '' => __('Off', 'content-egg'),
                    'excl' => __('Excluding VAT', 'content-egg'),
                    'incl' => __('Including VAT', 'content-egg'),
                ),
                'default' => '',
                'section' => __('General settings', 'content-egg'),
            ),

            'clicks_track_redirect' => array(
                'title'       => __('Track Clicks With Redirect', 'content-egg'),
                'description' => __('Counts clicks that go through local redirect links (“link cloaking”). You can enable local redirects per module in its settings.', 'content-egg'),
                'callback'    => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled'  => __('Enabled', 'content-egg'),
                    'disabled' => __('Disabled', 'content-egg'),
                ),
                'default' => 'enabled',
                'section'     => __('General settings', 'content-egg'),
            ),

            'clicks_track_direct' => array(
                'title'       => __('Track Clicks Without Redirect', 'content-egg'),
                'description' => __('Count clicks on direct affiliate links (no local redirect). Recommended for programs that prohibit cloaking (e.g., Amazon). Uses a lightweight client-side beacon; no personal data is stored.', 'content-egg')
                    . '<p class="description">' . esc_html__('Note:', 'content-egg') . ' '
                    . esc_html__('After enabling, the plugin will index existing product links in the background. On larger sites this can take several minutes.', 'content-egg')
                    . '</p>',
                'callback'    => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled'  => __('Enabled', 'content-egg'),
                    'disabled' => __('Disabled', 'content-egg'),
                ),
                'default' => 'disabled',
                'validator'   => [
                    ['call' => [$this, 'processClicksTrackDirect'], 'type' => 'filter'],
                ],
                'section'     => __('General settings', 'content-egg'),
            ),
            'clicks_retention_days' => array(
                'title'       => __('Click Stats Retention (days)', 'content-egg'),
                'description' => __('Keep daily click aggregates for this many days. Set 0 to keep forever (no automatic cleanup).', 'content-egg'),
                'callback'    => array($this, 'render_input'),
                'default'     => 180,
                'validator'   => array(
                    'trim',
                ),
                'section'     => __('General settings', 'content-egg'),
            ),
            'send_ga_click_event' => array(
                'title'       => __('GA4 Link Tracking', 'content-egg'),
                'description' =>
                __('Automatically track affiliate link clicks in Google Analytics 4 as custom events for better performance monitoring.', 'content-egg')
                    . '<br>' .
                    __('Note: GA4 must be installed on your site for tracking to function.', 'content-egg')
                    . '<br>' .
                    sprintf(
                        '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                        esc_url('https://ce-docs.keywordrush.com/features/clicks-statistics#id-4.-tracking-clicks-in-google-analytics-ga4'),
                        esc_html__('Learn how to track clicks in GA4', 'content-egg')
                    ),
                'callback'          => array($this, 'render_dropdown'),
                'dropdown_options'  => array(
                    'enabled'  => __('Enabled', 'content-egg'),
                    'disabled' => __('Disabled', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('General settings', 'content-egg'),
            ),

            'filter_bots' => array(
                'title' => __('Bot Filtering', 'content-egg'),
                'description' => __('Prevent bots from triggering parsers.', 'content-egg') .
                    '<p class="description">' . __('When enabled, price and keyword updates will only occur when the page is opened by a non-bot user. If a known bot user agent is detected, parsers will remain inactive.', 'content-egg') . '</p>',
                'callback' => array($this, 'render_checkbox'),
                'default' => true,
                'section' => __('General settings', 'content-egg'),
            ),

            'logo_source' => [
                'title'       => esc_html__('Logo Source', 'content-egg'),
                'description' => sprintf(
                    __('Choose the service for retrieving logos. When the service has no logo for a shop, or its key is missing, the shop\'s website icon is used. Some providers may require attribution—please consult their documentation. %s', 'content-egg'),
                    '<a href="' . esc_url($clear_cache_url) . '" title="' . esc_attr__('Clear all cached logos', 'content-egg') . '">'
                        . esc_html__('Click here to purge cached logos', 'content-egg')
                        . '</a>'
                ),
                'callback'         => [$this, 'render_dropdown'],
                'dropdown_options' => [
                    'favicon'    => esc_html__('Website icon (no key needed)', 'content-egg'),
                    'brandfetch' => esc_html__('Brandfetch', 'content-egg'),
                    'logodev'    => esc_html__('Logo.dev', 'content-egg'),
                ],
                'default'          => 'favicon',
                'section'          => esc_html__('General settings', 'content-egg'),
            ],
            'brandfetch_client_id' => array(
                'title'       => __('Brandfetch Client ID', 'content-egg'),
                'description' => sprintf(
                    __('Enter your Client ID from <a href="%s" target="_blank" rel="noopener noreferrer">Brandfetch Developer Portal</a>.', 'content-egg'),
                    'https://developers.brandfetch.com/dashboard/logo-link'
                ),
                'callback'    => array($this, 'render_input'),
                'default'     => '',
                'section'     => __('General settings', 'content-egg'),
            ),
            'logodev_key' => array(
                'title'       => __('Logo.dev Token', 'content-egg'),
                'description' => sprintf(
                    __('Enter your API Token from <a href="%s" target="_blank" rel="noopener noreferrer">Logo.dev Developer Portal</a>.', 'content-egg'),
                    'https://www.logo.dev/dashboard'
                ),
                'callback'    => array($this, 'render_input'),
                'default'     => '',
                'section'     => __('General settings', 'content-egg'),
            ),
            'logo_hotlinking' => array(
                'title'            => __('Enable Logo Hotlinking', 'content-egg'),
                'description'      => __('Choose whether to hotlink logos directly from the provider’s servers or download and save them locally on your site.', 'content-egg'),
                'callback'         => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled'  => __('Hotlink (serve from provider)', 'content-egg'),
                    'disabled' => __('Save locally', 'content-egg'),
                ),
                'default'          => 'disabled',
                'section'          => __('General settings', 'content-egg'),
            ),

        );
    }

    private function getAiOptions()
    {
        return array(
            'system_ai_key' => array(
                'title' => __('OpenAI API Key', 'content-egg') . ' <span style="color:red;">*</span>',
                'description' => sprintf(
                    __('Paste your <a target="_blank" href="%1$s">OpenAI API key</a>.', 'content-egg'),
                    esc_url('https://platform.openai.com/api-keys')
                ) .
                    '<br>' . __('The key enables system AI-powered features, including the Product Prefill Tool and Product Import Tools.', 'content-egg') .
                    '<br>' . sprintf(__('The plugin uses the <code>%s</code> model for the best balance of performance and cost.', 'content-egg'), \ContentEgg\application\components\ai\SystemPrompt::MODEL) .
                    '<br>' . __('Be sure your OpenAI account has sufficient credit.', 'content-egg'),

                'callback' => array($this, 'render_password'),
                'default' => '',
                'validator' => array('trim'),
                'section' => __('AI', 'content-egg'),
            ),

            'separator' => array(
                'description' => '<hr>',
                'callback' => array($this, 'render_text'),
                'section' => __('AI', 'content-egg'),
            ),
            'ai_language' => array(
                'title' => __('Language', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'description' => __('Select the primary language for your website. The AI will generate all content in this language.', 'content-egg'),
                'dropdown_options' => self::getAiLanguagesList(),
                'default' => self::getDefaultAiLang(),
                'section' => __('AI', 'content-egg'),

            ),
            'ai_model' => array(
                'title' => __('AI Model', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => self::getAiModelList(),
                'default' => 'gpt-6.1-terra',
                'description' => __('Please be cautious with your model settings, as some AI models may be significantly more expensive than others.', 'content-egg') . '<br><br>' .
                    __('Note: Our default prompts are optimized for OpenAI GPT and Claude models. Results may be unpredictable when using other models via OpenRouter.', 'content-egg') . '<br><br>' .
                    __('For pricing details, please visit the <a href="https://platform.openai.com/docs/pricing" target="_blank">Pricing</a> page.', 'content-egg'),
                'section' => __('AI', 'content-egg'),
            ),

            'ai_key' => array(
                'title' => 'AI API key' . ' <span style="color:red;">*</span>',
                'description' => sprintf(
                    __('Add your <a target="_blank" href="%1$s">OpenAI</a>, <a target="_blank" href="%2$s">OpenRouter</a>, or <a target="_blank" href="%3$s">Claude</a> API key according to the AI model you have selected.', 'content-egg'),
                    esc_url('https://platform.openai.com/api-keys'),
                    esc_url('https://openrouter.ai/settings/keys'),
                    esc_url('https://console.anthropic.com/settings/keys')
                ) . '<br>' . __('Ensure you have sufficient funds in your balance!', 'content-egg'),
                'callback' => array($this, 'render_password'),
                'default' => '',
                'validator' => array(
                    'trim',
                ),
                'section' => __('AI', 'content-egg'),
            ),

            'openrouter_models' => array(
                'title' => 'OpenRouter Models',
                'description' => sprintf(__('Specify the <a target="_blank" href="%1$s">models</a> to be used exclusively with OpenRouter. Enter a comma-separated list of model identifiers (e.g., "deepseek/deepseek-r1:free, openai/gpt-4o-mini"). The system will prioritize models in the given order, attempting the first model first and using the subsequent models as fallbacks.', 'content-egg'), esc_url('https://ce-docs.keywordrush.com/ai/openrouter-api#how-to-set-openrouter-models')),
                'callback' => array($this, 'render_input'),
                'default' => '',
                'validator' => array(
                    'trim',
                    array(
                        'call' => array($this, 'openRouterModelsFilter'),
                        'type' => 'filter',
                    ),
                ),
                'section' => __('AI', 'content-egg'),
            ),

            'ai_temperature' => array(
                'title' => __('Creativity level', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => self::getAiCreativitiesList(),
                'default' => '0.75',
                'section' => __('AI', 'content-egg'),

            ),
            'separator2' => array(
                'description' => '<hr>',
                'callback' => array($this, 'render_text'),
                'section' => __('AI', 'content-egg'),
            ),
            'prompt1' => array(
                'title' => sprintf(__('Custom prompt #%d', 'content-egg'), 1),
                'description' => __('For custom prompts, you can use placeholders such as %title%, %description%, %description_html%, %short_description%, %lang%, %features%, %reviews%, %title_new%.', 'content-egg')
                    . ' ' . sprintf(__('<a target="_blank" href="%s">More info...</a>', 'content-egg'), 'https://ce-docs.keywordrush.com/ai/custom-prompts'),
                'callback' => array($this, 'render_textarea'),
                'validator' => array(
                    'trim',
                ),
                'section' => __('AI', 'content-egg'),

            ),
            'prompt2' => array(
                'title' => sprintf(__('Custom prompt #%d', 'content-egg'), 2),
                'callback' => array($this, 'render_textarea'),
                'validator' => array(
                    'trim',
                ),
                'section' => __('AI', 'content-egg'),

            ),
            'prompt3' => array(
                'title' => sprintf(__('Custom prompt #%d', 'content-egg'), 3),
                'callback' => array($this, 'render_textarea'),
                'validator' => array(
                    'trim',
                ),
                'section' => __('AI', 'content-egg'),

            ),
            'prompt4' => array(
                'title' => sprintf(__('Custom prompt #%d', 'content-egg'), 4),
                'callback' => array($this, 'render_textarea'),
                'validator' => array(
                    'trim',
                ),
                'section' => __('AI', 'content-egg'),
            ),
        );
    }

    private function getFrontendOptions()
    {
        $variation_options = array();
        foreach (TemplateManager::getColorVariants() as $i => $variant)
        {
            $variation_option = array(
                'title' => sprintf(__('%s Color', 'content-egg'), ucfirst($variant)),
                'callback' => array($this, 'render_color_picker'),
                'default' => '',
                'validator' => array(
                    'trim',
                ),
                'section' => __('Frontend', 'content-egg'),
            );

            if ($i == 0)
                $variation_option['description'] = __('Choose custom colors if needed, or leave the fields empty to use the default colors for buttons, badges, and other elements.', 'content-egg');

            $variation_options[$variant . '_color'] = $variation_option;
        }

        $options = array(

            'color_mode' => array(
                'title' => __('Color Mode', 'content-egg'),
                'description' => __('Choose between Light or Dark theme settings.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'light' => __('Light mode', 'content-egg'),
                    'dark' => __('Dark mode', 'content-egg'),
                ),
                'default' => 'light',
                'section' => __('Frontend', 'content-egg'),
            ),
            'btn_variant' => array(
                'title' => __('Button Variant', 'content-egg'),
                'description' => __('Select the default style for buttons.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => self::getButtonVariantList(),
                'default' => 'outline-primary',
                'section' => __('Frontend', 'content-egg'),
            ),

            'btn_text_buy_now' => array(
                'title'       => __('Product Button Text (Affiliate)', 'content-egg'),
                'description' => sprintf(
                    __('Text for the external “Buy Now” button. Leave empty to use the default: %1$s. Supports tokens: %2$s', 'content-egg'),
                    '<code>Buy Now</code>',
                    '<code>%MERCHANT%</code>, <code>%DOMAIN%</code>, <code>%PRICE%</code>, <code>%STOCK_STATUS%</code>'
                ),
                'callback'    => array($this, 'render_input'),
                'default'     => '', // empty = use built-in default “Buy Now”
                'validator'   => array('strip_tags'),
                'section'     => __('Frontend', 'content-egg'),
            ),

            'btn_text_bridge' => array(
                'title'       => __('Bridge Button Text (On-Site)', 'content-egg'),
                'description' => sprintf(
                    __('Text for the on-site Bridge button. Leave empty to use the default: %1$s. Supports tokens: %2$s', 'content-egg'),
                    '<code>See Details</code>',
                    '<code>%MERCHANT%</code>, <code>%DOMAIN%</code>, <code>%PRICE%</code>, <code>%STOCK_STATUS%</code>, <code>%SITE_NAME%</code>'
                ),
                'callback'    => array($this, 'render_input'),
                'default'     => '', // empty = use built-in default “See Details”
                'validator'   => array('strip_tags'),
                'section'     => __('Frontend', 'content-egg'),

            ),

            'btn_text_coupon' => array(
                'title' => __('Coupon Button Text', 'content-egg'),
                'description' => sprintf(__('Customize the text for the coupon button, replacing "%s" with your preferred wording.', 'content-egg'), __('Shop Sale', 'content-egg-tpl')),
                'callback' => array($this, 'render_input'),
                'default' => '',
                'validator' => array(
                    'strip_tags',
                ),
                'section' => __('Frontend', 'content-egg'),
            ),

        );

        $options = array_merge($options, $variation_options, array(
            'post_disclaimer_text' => array(
                'title' => __('Post Disclaimer Text', 'content-egg'),
                'description' => __('Enter the disclaimer text that will be displayed at the top or bottom of each post containing Content Egg products. Basic HTML tags are supported.', 'content-egg'),
                'placeholder' => TemplateHelper::getPostDisclimerText(true),
                'callback' => array($this, 'render_textarea'),
                'rows' => 3,
                'default' => '',
                'section' => __('Frontend', 'content-egg'),
            ),
            'post_disclaimer_position' => array(
                'title' => __('Post Disclaimer Position', 'content-egg'),
                'description' => __('Choose where to display the affiliate disclaimer in your posts.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'top' => __('Display at the top of each post', 'content-egg'),
                    'bottom' => __('Display at the bottom of each post', 'content-egg'),
                    'disabled' => __('Do not display the post disclaimer', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('Frontend', 'content-egg'),
            ),
            'block_disclaimer_text' => array(
                'title' => __('Product Block Disclaimer Text', 'content-egg'),
                'description' => __('Enter the disclaimer text that will be displayed after each product block. Basic HTML tags are supported.', 'content-egg'),
                'placeholder' => TemplateHelper::getBlockDisclimerText(true),
                'callback' => array($this, 'render_textarea'),
                'rows' => 3,
                'default' => '',
                'section' => __('Frontend', 'content-egg'),
            ),

            'product_block_disclaimer' => array(
                'title' => __('Product Block Disclaimer', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled' => __('Display disclaimer after each product block', 'content-egg'),
                    'disabled' => __('Do not display the product block disclaimer', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('Frontend', 'content-egg'),
            ),
            'disclaimer_text' => array(
                'title' => __('Amazon Price Disclaimer Text', 'content-egg'),
                'placeholder' => TemplateHelper::getAmazonPriceDisclimerText(true),
                'callback' => array($this, 'render_textarea'),
                'rows' => 3,
                'default' => '',
                'validator' => array(
                    'strip_tags',
                ),
                'section' => __('Frontend', 'content-egg'),
            ),
            'amazon_price_update_display' => array(
                'title' => __('Amazon Price Update Display', 'content-egg'),
                'description' => __('Display the last Amazon price update as required by Amazon\'s operating agreement. Disabling this feature is not recommended.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled' => __('Display the last Amazon price update for each block', 'content-egg'),
                    'disabled' => __('Do not display the Amazon price update information', 'content-egg'),
                ),
                'default' => 'enabled',
                'section' => __('Frontend', 'content-egg'),
            ),
            'rel_attribute' => array(
                'title' => 'Rel Attribute',
                'description' => sprintf(__('<a target="_blank" href="%s">Qualify</a> your affiliate links to Google.', 'content-egg'), 'https://developers.google.com/search/docs/crawling-indexing/qualify-outbound-links'),
                'checkbox_options' => array(
                    'nofollow' => 'nofollow',
                    'sponsored' => 'sponsored',
                    'external' => 'external',
                    'noopener' => 'noopener',
                    'noreferrer' => 'noreferrer',
                    'ugc' => 'ugc',
                ),
                'callback' => array($this, 'render_checkbox_list'),
                'default' => array('nofollow', 'noopener'),
                'section' => __('Frontend', 'content-egg'),
            ),
            'redirect_prefix' => array(
                'title' => __('Redirect Prefix', 'content-egg'),
                'description' => __('Set the path segment used for local redirect URLs. Leave empty to use the default "go".', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => '',
                'validator' => array(
                    array(
                        'call' => array($this, 'processRedirectPrefix'),
                        'type' => 'filter',
                    ),
                    'trim',
                    'allow_empty',
                    array(
                        'call' => array('\ContentEgg\application\helpers\FormValidator', 'alpha_numeric'),
                        'message' => sprintf(__('The field "%s" can contain only Latin letters and digits.', 'content-egg'), __('Redirect prefix', 'content-egg')),
                    ),
                ),
                'section' => __('Frontend', 'content-egg'),
            ),
            'redirect_pass_parameters' => array(
                'title' => __('Pass-through Query Parameters', 'content-egg'),
                'description' => __('Enable or disable the forwarding of query parameters to redirect links.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled' => __('Enabled', 'content-egg'),
                    'disabled' => __('Disabled', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('Frontend', 'content-egg'),
            ),
            'redirect_status_code' => array(
                'title'       => __('Redirect Status Code', 'content-egg'),
                'description' => __('Choose the HTTP status code for local redirects.', 'content-egg'),
                'callback'    => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    '301' => __('301 — Moved Permanently', 'content-egg'),
                    '302' => __('302 — Found (Temporary)', 'content-egg'),
                    '307' => __('307 — Temporary Redirect', 'content-egg'),
                ),
                'default' => '301',
                'section' => __('Frontend', 'content-egg'),
            ),
            'link_destination' => array(
                'title' => __('Link destination preference', 'content-egg'),
                'description' => __(
                    'Select where product links should lead when a Bridge Page is available.
    This setting can be overridden using the <code>link_target</code> shortcode parameter.
    <br>Note: The <em>Both (affiliate and bridge)</em> option is not supported by all templates.
    When unsupported, it will automatically fall back to the <em>Bridge</em> option.',
                    'content-egg'
                ),

                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'affiliate' => __('Prefer Merchant (affiliate)', 'content-egg'),
                    'bridge'    => __('Prefer Bridge Page (on your site)', 'content-egg'),
                    'both'      => __('Both (affiliate and bridge)', 'content-egg'),
                ),
                'default' => 'both',
                'section' => __('Frontend', 'content-egg'),
            ),

            'logos' => array(
                'title' => __('Merchant Logos', 'content-egg'),
                'description' => __('Specify the URLs for your custom logos.', 'content-egg'),
                'callback' => array($this, 'render_logo_fields_block'),
                'validator' => array(
                    array(
                        'call' => array($this, 'formatLogoFields'),
                        'type' => 'filter',
                    ),
                ),
                'default' => array(),
                'section' => __('Frontend', 'content-egg'),
            ),

            'add_schema_markup' => array(
                'title' => __('Add Schema Markup', 'content-egg'),
                'description' => __('Enable Product/AggregateOffer schema markup for posts. Activate this option only if your posts are used for price comparisons or feature single products.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled' => __('Enabled', 'content-egg'),
                    'disabled' => __('Disabled', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('Frontend', 'content-egg'),
            ),

            'frontend_texts' => array(
                'title' => __('Frontend Texts', 'content-egg'),
                'description' => '',
                'callback' => array($this, 'render_translation_block'),
                'validator' => array(
                    array(
                        'call' => array($this, 'frontendTextsSanitize'),
                        'type' => 'filter',
                    ),
                ),
                'section' => __('Frontend', 'content-egg'),
            ),
        ));

        return $options;
    }

    private function getEggBlocksOptions()
    {
        return array(
            'eggb_default_theme' => array(
                'title'            => __('Default Theme', 'content-egg'),
                'description'      => __('Visual personality applied to all Egg Blocks.', 'content-egg'),
                'callback'         => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'default'    => __('Default (warm neutrals)', 'content-egg'),
                    'editorial'  => __('Editorial (Georgia serif, generous leading)', 'content-egg'),
                    'data'       => __('Data (system-ui, tight, spec-sheet)', 'content-egg'),
                    'conversion' => __('Conversion (bold system-ui, affiliate-focused)', 'content-egg'),
                    'magazine'   => __('Magazine (elegant weight-400)', 'content-egg'),
                ),
                'default'          => 'default',
                'section'          => __('Egg Blocks', 'content-egg'),
            ),
            'eggb_color_scheme' => array(
                'title'            => __('Color Scheme', 'content-egg'),
                'description'      => __('Default dark/light mode for all Egg Blocks. "Auto" follows the visitor\'s OS preference via CSS and loads the dark stylesheet. Individual blocks can override this.', 'content-egg'),
                'callback'         => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'light' => __('Light', 'content-egg'),
                    'auto'  => __('Auto (OS preference)', 'content-egg'),
                    'dark'  => __('Dark', 'content-egg'),
                ),
                'default'          => 'light',
                'section'          => __('Egg Blocks', 'content-egg'),
            ),
            'product_manager_ui' => array(
                'title'            => __('Product manager interface', 'content-egg'),
                'description'      => __('Where products are managed on the post edit screen:', 'content-egg')
                    . '<ul style="list-style:disc;margin:.4em 0 0;padding-left:0px;">'
                    . '<li>' . __('In-editor sidebar — a compact Products panel beside the editor.', 'content-egg') . '</li>'
                    . '<li>' . __('Full product manager — the full search &amp; manage screen, shown as a metabox.', 'content-egg') . '</li>'
                    . '<li>' . __('Classic metabox — the older interface. Deprecated; it will be removed in a future version.', 'content-egg') . '</li>'
                    . '</ul>',
                'callback'         => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'sidebar'   => __('In-editor sidebar', 'content-egg'),
                    'workspace' => __('Full product manager', 'content-egg'),
                    'metabox'   => __('Classic metabox (legacy — deprecated)', 'content-egg'),
                ),
                // New installs get the modern sidebar; existing installs are
                // pinned to the classic metabox by Installer::upgrade_v93() so a
                // plugin update never silently swaps their product UI.
                'default'          => 'sidebar',
                'section'          => __('Egg Blocks', 'content-egg'),
            ),
        );
    }

    private function getWooCommerceOptions()
    {
        return array(
            // First, because "Manually Only" turns off everything the scope rows below configure.
            'woocommerce_product_sync' => array(
                'title' => __('Automatic Synchronization Criteria', 'content-egg'),
                'description' => __('Choose the method for selecting products to automatically synchronize with WooCommerce.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'min_price' => __('Minimum Price', 'content-egg'),
                    'max_price' => __('Maximum Price', 'content-egg'),
                    'random' => __('Random', 'content-egg'),
                    'manually' => __('Manually Only', 'content-egg'),
                ),
                'default' => 'min_price',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            // Only the rows that apply are shown; render_woo_sync_scope() switches them.
            'woocommerce_sync_scope' => array(
                'title' => __('Automatic Synchronization Scope', 'content-egg'),
                'description' => __('Choose which modules are automatically synchronized with WooCommerce.', 'content-egg'),
                'callback' => array($this, 'render_woo_sync_scope'),
                'dropdown_options' => array(
                    'selected' => __('Only selected modules', 'content-egg'),
                    'all' => __('All product modules', 'content-egg'),
                ),
                'default' => 'selected',
                'section' => __('WooCommerce', 'content-egg'),
                'row_class' => 'cegg-woo-scope',
            ),
            'woocommerce_modules' => array(
                'title' => __('Automatic Synchronization Modules', 'content-egg'),
                'description' => __('Select the modules to be automatically synchronized with WooCommerce.', 'content-egg'),
                'checkbox_options' => self::getAffiliteModulesList(),
                'callback' => array($this, 'render_checkbox_list'),
                'default' => array(),
                'section' => __('WooCommerce', 'content-egg'),
                'row_class' => 'cegg-woo-scope-selected',
            ),
            'woocommerce_modules_exclude' => array(
                'title' => __('Excluded from Automatic Synchronization', 'content-egg'),
                'description' => __('Modules that are never synchronized automatically.', 'content-egg'),
                'checkbox_options' => WooSyncScope::productModules(),
                'callback' => array($this, 'render_checkbox_list'),
                'default' => array(),
                'section' => __('WooCommerce', 'content-egg'),
                'row_class' => 'cegg-woo-scope-all',
            ),
            'woocommerce_attributes_sync' => array(
                'title' => __('Import Product Attributes', 'content-egg'),
                'description' => __('Automatically import attributes for synchronized products.', 'content-egg'),
                'callback' => array($this, 'render_checkbox'),
                'default' => false,
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'woocommerce_attributes_filter' => array(
                'title' => __('Global Attributes Filter', 'content-egg'),
                'description' => sprintf(__('Configure how WooCommerce attributes are created during synchronization. For more details, please refer to our <a target="_blank" href="%s">documentation</a>.', 'content-egg'), 'https://ce-docs.keywordrush.com/woocommerce/attributes-synchronization'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    '' => __('Default filter', 'content-egg'),
                    'whitelist' => __('Whitelist Attribute Names', 'content-egg'),
                    'blacklist' => __('Blacklist Attribute Names', 'content-egg'),
                ),
                'default' => 'whitelist',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'woocommerce_attributes_list' => array(
                'title' => __('Attributes List', 'content-egg'),
                'description' => __('Specify a comma-separated list of WooCommerce global (filterable) attributes for inclusion in the whitelist or blacklist.', 'content-egg'),
                'callback' => array($this, 'render_textarea'),
                'default' => '',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'woocommerce_echo_update_date' => array(
                'title' => __('Update Date Display', 'content-egg'),
                'description' => __('Choose to show the price update date for WooCommerce products.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    '' => __('Disabled', 'content-egg'),
                    'amazon' => __('Amazon Only', 'content-egg'),
                    'all' => __('All Modules', 'content-egg'),
                ),
                'default' => 'amazon',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'woocommerce_variant_switcher' => array(
                'title' => __('Variant Switcher', 'content-egg'),
                'description' => __('Shown on products that belong to a variant family, between the price and the Buy button.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'chips' => __('Chips', 'content-egg'),
                    'list' => __('List', 'content-egg'),
                    '' => __('Disabled', 'content-egg'),
                ),
                'default' => 'chips',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'woocommerce_family_archive' => array(
                'title' => __('Variant Families in Shop', 'content-egg'),
                'description' => __('Show every variant in the shop and category pages, or only one product per variant family. Search results always show every variant.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'all' => __('Show every variant', 'content-egg'),
                    'one' => __('One product per family', 'content-egg'),
                ),
                'default' => 'all',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'woocommerce_echo_price_per_unit' => array(
                'title' => __('Price Per Unit', 'content-egg'),
                'description' => __('Display the price per unit.', 'content-egg') .
                    '<p class="description">' .
                    __('This option is only applicable to Amazon and eBay modules.', 'content-egg') . '<br>' .
                    '</p>',
                'callback' => array($this, 'render_checkbox'),
                'default' => false,
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'woocommerce_btn_text' => array(
                'title' => __('Buy Button Text', 'content-egg'),
                'description' => __('Customize the button text for external WooCommerce products.', 'content-egg') . ' ' . __('You can use tags like %MERCHANT%, %DOMAIN%, %PRICE%, and %STOCK_STATUS% for dynamic content.', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => '',
                'validator' => array(
                    'strip_tags',
                ),
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'aggregate_offer' => array(
                'title' => __('AggregateOffer Markup', 'content-egg'),
                'description' => __('Add AggregateOffer to the product\'s structured data. This is useful for price comparison sites.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'disabled' => __('Disabled', 'content-egg'),
                    'enabled' => __('Enabled', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'woocommerce_sync_full_description' => array(
                'title' => __('Description', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    '' => __('Disabled', 'content-egg'),
                    'fill' => __('Fill only when empty', 'content-egg'),
                ),
                'default' => '',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'woocommerce_sync_short_description' => array(
                'title' => __('Short Description', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    '' => __('Disabled', 'content-egg'),
                    'fill' => __('Fill only when empty', 'content-egg'),
                    'replace' => __('Replace on every sync', 'content-egg'),
                ),
                'default' => '',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'woocommerce_sync_gallery' => array(
                'title' => __('Gallery Images', 'content-egg'),
                'description' => __('Automatically sync product gallery images when available. Note: Gallery image support may vary by module.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    '' => __('Disabled', 'content-egg'),
                    'external' => __('Use external URLs for additional images', 'content-egg'),
                    'local' => __('Download images to the WP Media Library', 'content-egg'),
                ),
                'default' => 'external',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'sync_woo_brand' => array(
                'title' => __('Brand Taxonomy', 'content-egg'),
                'description' => __('Sync manufacturer or store domain with the WooCommerce Brand taxonomy.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'brand' => __('Manufacturer', 'content-egg'),
                    'store' => __('Store domain', 'content-egg'),
                    'disabled' => __('Disabled', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'sync_brand' => array(
                'title' => __('ReHub Brand Mapping', 'content-egg'),
                'description' => __('Sync manufacturer or store domain with the Brand taxonomy in the ReHub theme.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'brand' => __('Manufacturer', 'content-egg'),
                    'store' => __('Store domain', 'content-egg'),
                    'disabled' => __('Disabled', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'outofstock_woo' => array(
                'title' => __('Out of Stock Products', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    '' => __('Do Nothing', 'content-egg'),
                    'hide_price' => __('Hide WooCommerce Price', 'content-egg'),
                    'hide_product' => __('Set Catalog Visibility to Hidden', 'content-egg'),
                    'move_to_trash' => __('Move WooCommerce Product to Trash', 'content-egg'),
                ),
                'default' => '',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'sync_gtin' => array(
                'title'            => __('Sync GTIN (WooCommerce native)', 'content-egg'),
                'description'      => __('Synchronize the Content Egg GTIN/EAN to WooCommerce’s native product identifier field.', 'content-egg'),
                'callback'         => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled'  => __('Enabled', 'content-egg'),
                    'disabled' => __('Disabled', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('WooCommerce', 'content-egg'),
            ),

            'sync_ean' => array(
                'title'            => __('Sync EAN (EAN for WooCommerce plugin)', 'content-egg'),
                'description'      => __('Copy the EAN from Content Egg to the EAN for WooCommerce field (meta: _alg_ean). Requires the EAN for WooCommerce plugin to be active.', 'content-egg'),
                'callback'         => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled'  => __('Enabled', 'content-egg'),
                    'disabled' => __('Disabled', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('WooCommerce', 'content-egg'),
            ),

            'sync_isbn' => array(
                'title'            => __('Sync ISBN (EAN for WooCommerce plugin)', 'content-egg'),
                'description'      => __('Copy the ISBN from Content Egg to the EAN for WooCommerce field (meta: _alg_isbn). Requires the EAN for WooCommerce plugin to be active.', 'content-egg'),
                'callback'         => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled'  => __('Enabled', 'content-egg'),
                    'disabled' => __('Disabled', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('WooCommerce', 'content-egg'),
            ),

            'woocommerce_shortcode_single' => array(
                'title' => __('Add Shortcode to Single Product Pages', 'content-egg'),
                'description' => __(
                    'Insert any Content Egg shortcode into the product summary, such as a price comparison block.',
                    'content-egg'
                ) . '<br>' . sprintf(
                    __('For example: %s', 'content-egg'),
                    '[content-egg-block template=offers_logo_btn hide=title]'
                ),
                'callback' => array($this, 'render_textarea'),
                'default' => '',
                'section' => __('WooCommerce', 'content-egg'),
                'validator' => array(
                    array(
                        'call' => array($this, 'formatHtmlField'),
                        'type' => 'filter',
                    ),
                ),
            ),
            'woocommerce_shortcode_archive' => array(
                'title' => __('Add Shortcode to Archive Pages', 'content-egg'),
                'description' => __(
                    'Insert any Content Egg shortcode into the shop and archive pages, such as a price comparison block.',
                    'content-egg'
                ) . '<br>' . sprintf(
                    __('For example: %s', 'content-egg'),
                    '[content-egg-block template=price_comparison limit=3]'
                ),
                'callback' => array($this, 'render_textarea'),
                'default' => '',
                'section' => __('WooCommerce', 'content-egg'),
                'validator' => array(
                    array(
                        'call' => array($this, 'formatHtmlField'),
                        'type' => 'filter',
                    ),
                ),
            ),
            'amazon_checkout_button' => array(
                'title'       => __('Amazon Checkout Button', 'content-egg'),
                'description' => __(
                    'Replaces the WooCommerce checkout button with a “Checkout on Amazon” button when the cart contains Amazon products. ' .
                        'See setup guide: <a href="https://ce-docs.keywordrush.com/faq/checkout-on-amazon-feature" target="_blank">Checkout on Amazon Feature</a>.',
                    'content-egg'
                ),
                'callback'    => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled'  => __('Enable Amazon checkout button', 'content-egg'),
                    'disabled' => __('Disable Amazon checkout button', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('WooCommerce', 'content-egg'),
            ),
            'woocommerce_offers_count_badge_hook' => array(
                'title' => __('Offers Count Badge Position', 'content-egg'),
                'description' => __(
                    'Choose where to display the offers count badge in WooCommerce product loops (shop/category/tag/search). ' .
                        'Learn more in the <a href="https://ce-docs.keywordrush.com/woocommerce/offers-count-badge-and-shortcodes" target="_blank">Offers Count Badge & Shortcodes documentation</a>.',
                    'content-egg'
                ),

                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'woocommerce_before_shop_loop_item_title' => __('Before product title (near image)', 'content-egg'),
                    'woocommerce_shop_loop_item_title'        => __('Inside product title area', 'content-egg'),
                    'woocommerce_after_shop_loop_item_title'  => __('After title (before price in many themes)', 'content-egg'),
                    'woocommerce_after_shop_loop_item'        => __('After product item (near button)', 'content-egg'),
                    'disabled'                                => __('Disabled (do not output automatically)', 'content-egg'),
                ),
                'default' => 'disabled',
                'section' => __('WooCommerce', 'content-egg'),
            ),

        );
    }

    private function getPriceAlertOptions()
    {
        $total_price_alerts = PriceAlertModel::model()->count('status = ' . PriceAlertModel::STATUS_ACTIVE);
        $sent_price_alerts = PriceAlertModel::model()->count('status = ' . PriceAlertModel::STATUS_DELETED
            . ' AND TIMESTAMPDIFF( DAY, complet_date, "' . \current_time('mysql') . '") <= ' . PriceAlertModel::CLEAN_DELETED_DAYS);

        return array(
            'price_history_days' => array(
                'title' => __('Price History', 'content-egg'),
                'description' => __('Specify the duration for retaining price history. Set to 0 to disable price history tracking.', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => 365,
                'validator' => array(
                    'trim',
                    'absint',
                    array(
                        'call' => array('\ContentEgg\application\helpers\FormValidator', 'less_than_equal_to'),
                        'arg' => 1875,
                        'message' => sprintf(__('The field "%s" can\'t be more than %d.', 'content-egg'), __('Price history', 'content-egg'), 1875),
                    ),
                ),
                'section' => __('Price alerts', 'content-egg'),
            ),
            'price_drops_days' => array(
                'title' => __('Price Drop Tracking Window', 'content-egg'),
                'description' => __('Set how far back to look for the highest earlier price of a product. It is saved as the old price of each new price point.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    '1.' => __('The last 1 day', 'content-egg'),
                    '2.' => sprintf(__('The last %d days', 'content-egg'), 2),
                    '3.' => sprintf(__('The last %d days', 'content-egg'), 3),
                    '4.' => sprintf(__('The last %d days', 'content-egg'), 4),
                    '5.' => sprintf(__('The last %d days', 'content-egg'), 5),
                    '6.' => sprintf(__('The last %d days', 'content-egg'), 6),
                    '7.' => sprintf(__('The last %d days', 'content-egg'), 7),
                    '21.' => sprintf(__('The last %d days', 'content-egg'), 21),
                    '30.' => sprintf(__('The last %d days', 'content-egg'), 30),
                    '90.' => sprintf(__('The last %d days', 'content-egg'), 90),
                    '180.' => sprintf(__('The last %d days', 'content-egg'), 180),
                    '360.' => sprintf(__('The last %d days', 'content-egg'), 360),
                ),
                'default' => '90.',
                'section' => __('Price alerts', 'content-egg'),
            ),
            'price_drops_min_history' => array(
                'title' => __('Price drops: minimum history', 'content-egg'),
                'description' => __('How many days of price history a product needs before it can appear in the Price drops block. The discount is counted against the usual price of the days before the drop.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    '7.' => sprintf(__('%d days', 'content-egg'), 7),
                    '14.' => sprintf(__('%d days', 'content-egg'), 14),
                    '30.' => sprintf(__('%d days', 'content-egg'), 30),
                ),
                'default' => '7.',
                'section' => __('Price alerts', 'content-egg'),
            ),
            'price_alert_enabled' => array(
                'title' => __('Enable Price Alerts', 'content-egg'),
                'description' => __('Allow visitors to subscribe to email notifications when product prices drop.', 'content-egg') .
                    '<p class="description">' .
                    sprintf(__('Currently active subscriptions: <strong>%d</strong>.', 'content-egg'), $total_price_alerts) . '<br>' .
                    sprintf(__('Notifications sent in the last %d days: <strong>%d</strong>.', 'content-egg'), PriceAlertModel::CLEAN_DELETED_DAYS, $sent_price_alerts) .
                    '</p>' .
                    '<p class="description">' .
                    __('Note: The "Price history" option must be enabled for alerts to work.', 'content-egg') . '<br>' .
                    __('Privacy recommendation: Go to Settings → Privacy and select a Privacy Policy page.', 'content-egg') .
                    '</p>',
                'callback' => array($this, 'render_checkbox'),
                'default'  => true,
                'section'  => __('Price alerts', 'content-egg'),
            ),

            'price_alert_mode' => array(
                'title' => __('Alert Trigger Scope', 'content-egg'),
                'description' => __('Choose how price drop alerts should be triggered: per individual product or for any product within a post.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'product' => __('Per product - alert for each product separately', 'content-egg'),
                    'post'    => __('Per post - one alert for any product in the post', 'content-egg'),
                ),
                'default' => 'product',
                'section' => __('Price alerts', 'content-egg'),
            ),

            'price_alert_design' => array(
                'title' => __('Alert Design', 'content-egg'),
                'description' => __('Modern adds new emails, a new sign-up form, a manage page and back-in-stock alerts. Subscribers keep their alerts when you switch.', 'content-egg') . ' ' .
                    __('Classic is deprecated.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'classic' => __('Classic (deprecated)', 'content-egg'),
                    'modern'  => __('Modern', 'content-egg'),
                ),
                'default' => 'classic',
                'section' => __('Price alerts', 'content-egg'),
            ),

            'from_name' => array(
                'title' => __('Sender Name', 'content-egg'),
                'description' => __('This name will be shown as the sender in the “From” field of all email alerts sent by the Content Egg plugin.', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => '',
                'validator' => array(
                    'trim',
                    'allow_empty',
                ),
                'section' => __('Price alerts', 'content-egg'),
            ),
            'from_email' => array(
                'title' => __('Sender Email Address', 'content-egg'),
                'description' => __('This email address will appear in the “From” field of all email alerts.', 'content-egg') . ' ' .
                    __('To reduce the risk of emails being marked as spam, use an address that matches your website domain.', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => '',
                'validator' => array(
                    'trim',
                    'allow_empty',
                    array(
                        'call' => array('\ContentEgg\application\helpers\FormValidator', 'valid_email'),
                        'message' => __('The email address is not valid.', 'content-egg'),
                    ),
                ),
                'section' => __('Price alerts', 'content-egg'),
            ),

            'email_subject_activation' => array(
                'title' => __('Activation Email Subject', 'content-egg'),
                'description' => sprintf(
                    __('You can use the following tags in your email subject: %s.', 'content-egg'),
                    '%POST_TITLE%, %PRODUCT_TITLE%'
                ) . ' ' .
                    __('Leave empty to use the default subject.', 'content-egg'),
                'callback' => array($this, 'render_email_subject'),
                'default' => '',
                'validator' => array(
                    '\wp_strip_all_tags',
                    'trim',
                    'allow_empty',
                ),
                'section' => __('Price alerts', 'content-egg'),
            ),

            'email_template_activation' => array(
                'title' => __('Activation Email Content Template', 'content-egg'),
                'description' => sprintf(
                    __('You can use the following tags in your email template: %s.', 'content-egg'),
                    '%POST_ID%, %POST_URL%, %POST_TITLE%, %PRODUCT_TITLE%, %VALIDATE_URL%, %UNSUBSCRIBE_URL%'
                ) .
                    '<br>' .
                    sprintf(__('%s is a required tag.', 'content-egg'), '%VALIDATE_URL%') . ' ' .
                    sprintf(__('Example usage: %s', 'content-egg'), \esc_html('<a href="%VALIDATE_URL%">%VALIDATE_URL%</a>')),
                'callback' => array($this, 'render_email_body'),
                'default'  => '',
                'section'  => __('Price alerts', 'content-egg'),
                'validator' => array(
                    array('call' => array('\ContentEgg\application\components\email\EmailLayout', 'stripStyleBlocks'), 'type' => 'filter'),
                    '\wp_kses_post',
                    'trim',
                ),
            ),

            'email_subject_alert' => array(
                'title' => __('Price Alert Email Subject', 'content-egg'),
                'description' => sprintf(
                    __('You can use the following tags in your email subject: %s.', 'content-egg'),
                    '%POST_TITLE%, %PRODUCT_TITLE%, %START_PRICE%, %DESIRED_PRICE%, %CURRENT_PRICE%, %SAVED_AMOUNT%, %SAVED_PERCENTAGE%'
                ) . ' ' .
                    __('Leave empty to use the default subject.', 'content-egg'),
                'callback' => array($this, 'render_email_subject'),
                'default' => '',
                'validator' => array(
                    '\wp_strip_all_tags',
                    'trim',
                    'allow_empty',
                ),
                'section' => __('Price alerts', 'content-egg'),
            ),

            'email_template_alert' => array(
                'title' => __('Price Alert Email Content Template', 'content-egg'),
                'description' => sprintf(
                    __('You can use the following tags in your email template: %s.', 'content-egg'),
                    '%POST_ID%, %POST_URL%, %POST_TITLE%, %PRODUCT_TITLE%, %START_PRICE%, %DESIRED_PRICE%, %CURRENT_PRICE%, %SAVED_AMOUNT%, %SAVED_PERCENTAGE%, %UPDATE_DATE%, %UNSUBSCRIBE_URL%'
                ) .
                    '<br>' .
                    __('Use these tags to personalize alert emails when a price drops below the user’s desired amount.', 'content-egg'),
                'callback' => array($this, 'render_email_body'),
                'default'  => '',
                'section'  => __('Price alerts', 'content-egg'),
                'validator' => array(
                    array('call' => array('\ContentEgg\application\components\email\EmailLayout', 'stripStyleBlocks'), 'type' => 'filter'),
                    '\wp_kses_post',
                    'trim',
                ),
            ),

            'email_subject_back_in_stock' => array(
                'title' => __('Back in Stock Email Subject', 'content-egg'),
                'description' => \ContentEgg\application\components\email\EmailTokens::describe('back_in_stock', true) . ' ' .
                    __('Leave empty to use the default subject.', 'content-egg'),
                'callback' => array($this, 'render_email_subject'),
                'default' => '',
                'validator' => array(
                    '\wp_strip_all_tags',
                    'trim',
                    'allow_empty',
                ),
                'section' => __('Price alerts', 'content-egg'),
            ),

            'email_template_back_in_stock' => array(
                'title' => __('Back in Stock Email Content Template', 'content-egg'),
                'description' => \ContentEgg\application\components\email\EmailTokens::describe('back_in_stock') .
                    '<br>' .
                    __('Leave empty to use the default email.', 'content-egg'),
                'callback' => array($this, 'render_email_body'),
                'default'  => '',
                'section'  => __('Price alerts', 'content-egg'),
                'validator' => array(
                    array('call' => array('\ContentEgg\application\components\email\EmailLayout', 'stripStyleBlocks'), 'type' => 'filter'),
                    '\wp_kses_post',
                    'trim',
                ),
            ),

            'email_signature' => array(
                'title' => __('Email Signature', 'content-egg'),
                'description' => __('Add a custom signature that will appear at the bottom of all price alert emails. You may include text, links, or basic HTML.', 'content-egg'),
                'callback' => array($this, 'render_textarea'),
                'default'  => '',
                'section'  => __('Price alerts', 'content-egg'),
                'validator' => array(
                    '\wp_kses_post',
                    'trim',
                ),
            ),

            'email_logo' => array(
                'title' => __('Email Logo', 'content-egg'),
                'description' => __('Enter the address of an image to show at the top of modern emails. Leave empty to show the site name.', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => '',
                'validator' => array(
                    'trim',
                    'allow_empty',
                    array(
                        'call' => array('\ContentEgg\application\helpers\FormValidator', 'valid_url'),
                        'message' => __('The logo address is not valid.', 'content-egg'),
                    ),
                ),
                'section' => __('Price alerts', 'content-egg'),
            ),

            'email_accent' => array(
                'title' => __('Email Accent Color', 'content-egg'),
                'description' => __('Enter a color such as #2563eb for the buttons and links of modern emails. Leave empty to use the button color.', 'content-egg'),
                'callback' => array($this, 'render_color_picker'),
                'default' => '',
                'validator' => array(
                    'trim',
                    'allow_empty',
                    array(
                        'call' => array('\ContentEgg\application\components\email\EmailLayout', 'isColor'),
                        'message' => __('The color is not valid.', 'content-egg'),
                    ),
                ),
                'section' => __('Price alerts', 'content-egg'),
            ),

            'email_footer' => array(
                'title' => __('Email Footer Text', 'content-egg'),
                'description' => __('Enter the line shown under modern emails in place of the default one.', 'content-egg'),
                'callback' => array($this, 'render_textarea'),
                'default' => '',
                'validator' => array(
                    '\wp_strip_all_tags',
                    'trim',
                    'allow_empty',
                ),
                'section' => __('Price alerts', 'content-egg'),
            ),

        );
    }

    private function getFrontendSearchOptions()
    {
        return array(
            'search_modules' => array(
                'title' => __('Search modules', 'content-egg'),
                'description' => __('Select the modules to include in the frontend search.', 'content-egg') . ' ' .
                    __('We recommend choosing no more than 1-2 modules for optimal performance.', 'content-egg') . '<br>' .
                    __('Please note that AE modules may slow down the search functionality and are not recommended for this purpose.', 'content-egg') . '<br>' .
                    __('Don\'t forget to add the search widget or use the shortcode [content-egg-search-form].', 'content-egg'),
                'checkbox_options' => self::getAffiliteModulesList(),
                'callback' => array($this, 'render_checkbox_list'),
                'default' => array(),
                'section' => __('Frontend search', 'content-egg'),
            ),
            'search_page_tpl' => array(
                'title' => __('Search Page Template', 'content-egg'),
                'description' => __('Define the template for the search page content.', 'content-egg') . ' ' .
                    sprintf(__('You can include shortcodes such as: %s.', 'content-egg'), '[content-egg-block template=offers_list]'),
                'callback' => array($this, 'render_textarea'),
                'default' => '[content-egg-block template=offers_list]',
                'section' => __('Frontend search', 'content-egg'),
            ),
        );
    }

    private function getShopsOptions()
    {
        $section = __('Shops', 'content-egg');

        return array(
            'shops_pointer' => array(
                'title' => __('Shops', 'content-egg'),
                'callback' => array($this, 'render_shops_pointer'),
                'default' => '',
                'section' => $section,
            ),
            'coupons_display' => array(
                'title' => __('Coupons in product blocks', 'content-egg'),
                'description' => __('Where a shop coupon appears next to that shop&rsquo;s offer.', 'content-egg')
                    . '<p class="description">' . __('Templates with no room for it &mdash; and any template you copied into content-egg-templates/ &mdash; fall back to the strip.', 'content-egg') . '</p>',
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'inline' => __('Inside the offer row', 'content-egg'),
                    'attached' => __('In a strip below the block', 'content-egg'),
                    'attached_before' => __('In a strip above the block', 'content-egg'),
                    'cards' => __('As coupon cards below the block', 'content-egg'),
                    'off' => __('Do not show coupons', 'content-egg'),
                ),
                'default' => 'inline',
                'section' => $section,
            ),
            'coupon_types' => array(
                'title' => __('Which coupons in the row and strip', 'content-egg'),
                'description' => __('A deal has no code. Next to a buy button that already links to the shop it adds a line and nothing the reader could not get by clicking, so codes only is the default.', 'content-egg')
                    . '<p class="description">' . __('Coupon cards always show both &mdash; there a deal is the whole offer, with its own title and button, rather than a redundant line beside one.', 'content-egg') . '</p>',
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'codes' => __('Codes only', 'content-egg'),
                    'codes_and_deals' => __('Codes and deals', 'content-egg'),
                ),
                'default' => 'codes',
                'section' => $section,
            ),
            'coupons_limit' => array(
                'title' => __('Coupons per shop', 'content-egg'),
                'description' => __('How many coupons render beside one shop&rsquo;s offer.', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => 1,
                'validator' => array(
                    'trim',
                    array(
                        'call' => array($this, 'couponsLimitFilter'),
                        'type' => 'filter',
                    ),
                ),
                'section' => $section,
            ),
            'coupons_expiry_notice_days' => array(
                'title' => __('Show &ldquo;ends in N days&rdquo; within', 'content-egg'),
                'description' => __('Days. A permanent code should not wear a date, so this only appears when the end is close. Set 0 to never show it.', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => 7,
                'validator' => array(
                    'trim',
                    array(
                        'call' => 'absint',
                        'type' => 'filter',
                    ),
                ),
                'section' => $section,
            ),
            // A dropdown, NOT a checkbox. get_current() returns false for a
            // checkbox missing from a non-empty stored row and never reaches its
            // default, so every existing install would silently upgrade with
            // this switched off - and a missing coupon looks like a bug, not a
            // setting. A dropdown falls through to get_default().
            'coupons_use_cashback_tracker' => array(
                'title' => __('Cashback Tracker coupons', 'content-egg'),
                'description' => __('Pour the coupons Cashback Tracker imports from your affiliate networks into the same slots. Your own coupons always win.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'enabled' => __('Use them', 'content-egg'),
                    'disabled' => __('Ignore them', 'content-egg'),
                ),
                'default' => 'enabled',
                'section' => $section,
            ),
        );
    }

    private function getDealsOptions()
    {
        $section = __('Deals', 'content-egg');
        $toggle = array(
            'enabled' => __('Enabled', 'content-egg'),
            'disabled' => __('Disabled', 'content-egg'),
        );

        // Default-on settings are dropdowns, not checkboxes: Config::get_current()
        // reads an unsaved checkbox as false on any install that already has
        // saved options, so a default-on checkbox would ship switched off.
        return array(
            'deals_enabled' => array(
                'title' => __('Enable deals', 'content-egg'),
                'description' => __('Adds a Deal post type with ready-made deal pages, a deals archive and deal voting.', 'content-egg'),
                'callback' => array($this, 'render_checkbox'),
                'default' => false,
                'section' => $section,
            ),
            'deals_slug' => array(
                'title' => __('Deal URL slug', 'content-egg'),
                'description' => __('The URL base of a single deal, e.g. /deal/my-deal/.', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => 'deal',
                'validator' => array(
                    'trim',
                    'sanitize_title',
                    array(
                        'call' => array($this, 'dealSlugsDiffer'),
                        'message' => __('The deal slug and the archive slug must differ.', 'content-egg'),
                    ),
                ),
                'section' => $section,
            ),
            'deals_archive_slug' => array(
                'title' => __('Deals archive slug', 'content-egg'),
                'description' => $this->dealsArchiveDescription(),
                'callback' => array($this, 'render_input'),
                'default' => 'deals',
                'validator' => array(
                    'trim',
                    'sanitize_title',
                    array(
                        'call' => array($this, 'dealSlugsDiffer'),
                        'arg' => 'deals_archive_slug',
                        'message' => __('The deal slug and the archive slug must differ.', 'content-egg'),
                    ),
                ),
                'section' => $section,
            ),
            'deals_price_threshold' => array(
                'title' => __('Expire when the price rises by (%)', 'content-egg'),
                'description' => __('A deal expires when its price rises more than this above the price it was published at.', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => 5,
                'validator' => array(
                    'trim',
                    'absint',
                    array(
                        'call' => array('\ContentEgg\application\helpers\FormValidator', 'less_than_equal_to'),
                        'arg' => 100,
                        'message' => sprintf(__('The field "%s" can\'t be more than %d.', 'content-egg'), __('Expire when the price rises by (%)', 'content-egg'), 100),
                    ),
                ),
                'section' => $section,
            ),
            'deals_auto_reactivate' => array(
                'title' => __('Reactivate automatically', 'content-egg'),
                'description' => __('Bring a deal back when the product is back in stock or its price falls back. Deals that ended or that you expired by hand never come back on their own.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => $toggle,
                'default' => 'enabled',
                'section' => $section,
            ),
            'deals_hide_expired' => array(
                'title' => __('Hide expired deals from listings', 'content-egg'),
                'description' => __('Expired deals keep their page either way.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => $toggle,
                'default' => 'enabled',
                'section' => $section,
            ),
            'deals_noindex_expired' => array(
                'title' => __('Noindex expired deals', 'content-egg'),
                'description' => __('Ask search engines not to index a deal page once the deal has expired.', 'content-egg'),
                'callback' => array($this, 'render_checkbox'),
                'default' => false,
                'section' => $section,
            ),
            'deals_btn_text' => array(
                'title' => __('Deal button text', 'content-egg'),
                'description' => sprintf(
                    __('Text for the buy button on a deal page. Leave empty to use the default: %1$s. Supports tokens: %2$s', 'content-egg'),
                    '<code>Get deal at %MERCHANT%</code>',
                    '<code>%MERCHANT%</code>, <code>%DOMAIN%</code>, <code>%PRICE%</code>, <code>%STOCK_STATUS%</code>'
                ),
                'callback' => array($this, 'render_input'),
                'default' => '',
                'validator' => array('strip_tags'),
                'section' => $section,
            ),
            'deals_voting' => array(
                'title' => __('Deal voting', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => $toggle,
                'default' => 'enabled',
                'section' => $section,
            ),
            'deals_voting_logged_in' => array(
                'title' => __('Only logged-in users can vote', 'content-egg'),
                'callback' => array($this, 'render_checkbox'),
                'default' => false,
                'section' => $section,
            ),
            'deals_hot_score' => array(
                'title' => __('Hot deal score', 'content-egg'),
                'description' => __('Deals whose vote score reaches this number get a "Hot" badge. 0 turns the badge off.', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => 50,
                'validator' => array('trim', 'absint'),
                'section' => $section,
            ),
            'deals_per_page' => array(
                'title' => __('Deals per archive page', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => 24,
                'validator' => array('trim', 'absint'),
                'section' => $section,
            ),
        );
    }

    /**
     * The single-deal and archive slugs share one rewrite space: equal slugs
     * would send every deal URL to the archive. Runs on both fields, compared
     * as they resolve (an empty slug falls back to its default). deals_slug is
     * validated first, so the archive check sees the single slug that will
     * actually be saved - a rejected archive keeps its current value.
     */
    /**
     * Links the live deals archive (opens in a new tab) once Deals are on and the
     * post type is registered; the plain example before that.
     */
    private function dealsArchiveDescription(): string
    {
        $url = \post_type_exists(DealPostType::POST_TYPE) ? \get_post_type_archive_link(DealPostType::POST_TYPE) : '';
        if (!$url)
            return __('The URL of the deals listing, e.g. /deals/.', 'content-egg');

        return sprintf(
            /* translators: %s: link to the deals listing */
            __('The URL of the deals listing: %s', 'content-egg'),
            '<a href="' . \esc_url($url) . '" target="_blank" rel="noopener">' . \esc_html($url) . '</a>'
        );
    }

    public function dealSlugsDiffer($value, $field = 'deals_slug')
    {
        $other = $field === 'deals_slug' ? 'deals_archive_slug' : 'deals_slug';
        try
        {
            $other_value = $this->get_submitted_value($other);
        }
        catch (\Exception $e)
        {
            $other_value = $this->option($other);
        }

        $resolve = function ($slug, $name)
        {
            $slug = \sanitize_title(trim((string) $slug));

            return $slug !== '' ? $slug : ($name === 'deals_slug' ? 'deal' : 'deals');
        };

        return $resolve($value, $field) !== $resolve($other_value, $other);
    }

    public function couponsLimitFilter($value)
    {
        $value = (int) $value;

        if ($value < 1)
            $value = 1;
        if ($value > 10)
            $value = 10;

        return $value;
    }

    public function render_shops_pointer($args)
    {
        $shops = ShopStore::all();
        $count = count($shops);

        $coupons = 0;
        foreach ($shops as $shop)
            $coupons += isset($shop['coupons']) ? count($shop['coupons']) : 0;

        echo '<p>';
        printf(
            /* translators: 1: number of shops, 2: number of coupons */
            \esc_html__('%1$s shops, %2$s coupons.', 'content-egg'),
            '<strong>' . \esc_html(\number_format_i18n($count)) . '</strong>',
            '<strong>' . \esc_html(\number_format_i18n($coupons)) . '</strong>'
        );
        echo '</p>';

        echo '<p><a class="button" href="' . \esc_url(\admin_url('admin.php?page=content-egg-shops')) . '">'
            . \esc_html__('Manage shops and coupons', 'content-egg') . '</a></p>';

        echo '<p class="description">' . \esc_html__('Content Egg finds shops in your product data automatically. That screen is where you customize one — its display name, its logo, or a coupon code shown beside its offers.', 'content-egg') . '</p>';
    }

    private function getDeprecatedOptions()
    {
        return array(
            'popup_type' => array(
                'title' => __('Popup type', 'content-egg') . ' (' . __('Deprecated', 'content-egg') . ')',
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'popover' => __('Popover', 'content-egg'),
                    'modal' => __('Modal', 'content-egg'),
                ),
                'default' => 'popover',
                'section' => __('Deprecated', 'content-egg'),
            ),
            'button_color' => array(
                'title' => __('Button Color', 'content-egg'),
                'description' => __('Please use the "Button Variant" and "Colors" options instead.', 'content-egg'),
                'callback' => array($this, 'render_color_picker'),
                'default' => '#d9534f',
                'validator' => array(
                    'trim',
                ),
                'section' => __('Deprecated', 'content-egg'),
            ),
            'price_color' => array(
                'title' => __('Price Color', 'content-egg'),
                'description' => __('Please use the "Colors" options instead.', 'content-egg'),
                'callback' => array($this, 'render_color_picker'),
                'default' => '#dc3545',
                'validator' => array(
                    'trim',
                ),
                'section' => __('Deprecated', 'content-egg'),
            ),
            'show_stock_status' => array(
                'title' => __('Stock Status', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'show_status' => __('Show stock status', 'content-egg'),
                    'hide_status' => __('Hide stock status', 'content-egg'),
                    'show_outofstock' => __('Show OutOfStock status only', 'content-egg'),
                    'show_instock' => __('Show InStock status only', 'content-egg'),
                ),
                'default' => 'show_status',
                'section' => __('Deprecated', 'content-egg'),
            ),
        );
    }

    public static function getAiLanguagesList()
    {
        return array_combine(array_values(self::getAiLanguages()), array_values(self::getAiLanguages()));
    }

    public static function getBtnVariants()
    {
        return array('primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark', 'link', 'outline-primary', 'outline-secondary', 'outline-success', 'outline-danger', 'outline-warning', 'outline-info', 'outline-light', 'outline-dark');
    }

    public static function getAiLanguages()
    {
        $list = array(
            'ar' => 'Arabic',
            'bg' => 'Bulgarian',
            'hr' => 'Croatian',
            'cs' => 'Czech',
            'da' => 'Danish',
            'nl' => 'Dutch',
            'en' => 'English',
            'et' => 'Estonian',
            'tl' => 'Filipino',
            'fi' => 'Finnish',
            'fr' => 'French',
            'de' => 'German',
            'el' => 'Greek',
            'iw' => 'Hebrew',
            'hi' => 'Hindi',
            'hu' => 'Hungarian',
            'id' => 'Indonesian',
            'it' => 'Italian',
            'ja' => 'Japanese',
            'ko' => 'Korean',
            'lv' => 'Latvian',
            'lt' => 'Lithuanian',
            'ms' => 'Malay',
            'no' => 'Norwegian',
            'pl' => 'Polish',
            'pt' => 'Portuguese',
            'pt_BR' => 'Portuguese (Brazil)',
            'pt_PT' => 'Portuguese (Portugal)',
            'ro' => 'Romanian',
            'sk' => 'Slovak',
            'sl' => 'Slovenian',
            'es' => 'Spanish',
            'sv' => 'Swedish',
            'th' => 'Thai',
            'tr' => 'Turkish',
            'uk' => 'Ukrainian',
            'vi' => 'Vietnamese',
        );

        ksort($list);
        return $list;
    }

    public static function getAiCreativitiesList()
    {
        return array(
            '0.0' => __('Min (more factual, but repetitive)', 'content-egg'),
            '0.5' => __('Low', 'content-egg'),
            '0.75' => __('Optimal', 'content-egg') . ' ' . __('(recommended)', 'content-egg'),
            '1.0' => __('Optimal+', 'content-egg'),
            '1.2' => __('High', 'content-egg'),
            '1.5' => __('Max (less factual, but creative)', 'content-egg'),
        );
    }

    public static function getAiDefaultLang()
    {
        $parts = explode('_', \get_locale());
        $lang = strtolower(reset($parts));
        $languages = self::getAiLanguages();

        if (isset($languages[$lang]))
            return $languages[$lang];
        else
            return 'English';
    }

    public static function getAiModelList($exclude_openroute = false)
    {
        $models = AiClient::models();
        $res = array();

        foreach ($models as $key => $model)
        {
            if ($exclude_openroute && strpos($key, 'openrouter/') === 0)
            {
                continue;
            }

            $res[$key] = $model['name'];
        }

        return $res;
    }

    public static function getDefaultAiLang()
    {
        $parts = explode('_', \get_locale());
        $lang = strtolower(reset($parts));
        $languages = self::getAiLanguages();

        if (isset($languages[$lang]))
            return $languages[$lang];
        else
            return 'English';
    }

    public static function getDefaultLang()
    {
        $locale = \get_locale();
        $lang = explode('_', $locale);
        if (array_key_exists($lang[0], self::langs()))
            return $lang[0];
        else
            return 'en';
    }

    public function settings_page()
    {

        \wp_enqueue_style('cegg-bootstrap5-full', '', Plugin::version());
        \wp_enqueue_script('jquery-ui-tabs');
        \wp_enqueue_style('contentegg-admin-ui-css', \ContentEgg\PLUGIN_RES . '/css/jquery-ui.min.css', false, \ContentEgg\application\Plugin::version);
        $this->enqueueEmailEditor();

        PluginAdmin::render('settings', array('page_slug' => $this->page_slug()));
    }

    /**
     * The email body fields live in the Price alerts tab of this screen. The
     * visual editor only exists on the modern design, so only then is it loaded.
     */
    private function enqueueEmailEditor()
    {
        if (\ContentEgg\application\PriceAlert::isModern())
            \wp_enqueue_editor();

        \wp_enqueue_script(
            'cegg-price-alert-email',
            \ContentEgg\PLUGIN_RES . '/js/price_alert_email_admin.js',
            array(),
            Plugin::version(),
            true
        );

        $tags = $classic_tags = $subjects = $examples = array();
        foreach (array('activation', 'alert', 'back_in_stock') as $key)
        {
            $tags[$key] = EmailTokens::forKey($key);
            $classic_tags[$key] = EmailTokens::forClassic($key);

            // What an empty subject or body sends, for each design, so the
            // examples follow the design dropdown before the page is saved.
            foreach (array('classic' => false, 'modern' => true) as $design => $modern)
            {
                $subjects[$key][$design] = PriceAlertMailer::exampleSubject($key, $modern);
                $examples[$key][$design] = PriceAlertMailer::exampleBody($key, $modern);
            }
        }

        \wp_localize_script('cegg-price-alert-email', 'ceggPriceAlertEmail', array(
            'restUrl' => \rest_url(PriceAlertRestController::NAMESPACE . '/price-alerts/email/'),
            'nonce' => \wp_create_nonce('wp_rest'),
            'tags' => $tags,
            'classicTags' => $classic_tags,
            'subjects' => $subjects,
            'examples' => $examples,
            'buttons' => array(
                'activation' => array('url' => '%VALIDATE_URL%', 'label' => __('Confirm my alert', 'content-egg-tpl')),
                'alert' => array('url' => '%POST_URL%', 'label' => __('View offer', 'content-egg-tpl')),
                'back_in_stock' => array('url' => '%POST_URL%', 'label' => __('View offer', 'content-egg-tpl')),
            ),
            'i18n' => array(
                'insert' => __('Insert:', 'content-egg'),
                'button' => __('Button', 'content-egg'),
                'confirmReset' => __('Replace this message with the default?', 'content-egg'),
                'working' => __('Working…', 'content-egg'),
                'sentTo' => __('Test email sent to %s.', 'content-egg'),
                'failed' => __('Could not complete the request.', 'content-egg'),
                'subject' => __('Subject:', 'content-egg'),
            ),
        ));
    }

    private static function getAffiliteModulesList()
    {
        if (self::$affiliate_modules === null)
        {
            self::$affiliate_modules = ModuleManager::getInstance()->getAffiliteModulesList(true);
        }
        return self::$affiliate_modules;
    }

    public function render_logo_fields_line($args)
    {
        $i = isset($args['_field']) ? $args['_field'] : 0;
        $name = isset($args['value'][$i]['name']) ? $args['value'][$i]['name'] : '';
        $value = isset($args['value'][$i]['value']) ? $args['value'][$i]['value'] : '';

        echo '<input name="' . \esc_attr($args['option_name']) . '['
            . \esc_attr($args['name']) . '][' . esc_attr($i) . '][name]" value="'
            . \esc_attr($name) . '" class="text" placeholder="' . \esc_attr(__('Domain name', 'content-egg')) . '"  type="text"/>';
        echo '<input name="' . \esc_attr($args['option_name']) . '['
            . \esc_attr($args['name']) . '][' . esc_attr($i) . '][value]" value="'
            . \esc_attr($value) . '" class="regular-text ltr" placeholder="' . \esc_attr(__('Logo URL', 'content-egg')) . '"  type="text"/>';
    }

    public function render_logo_fields_block($args)
    {
        if (is_array($args['value']))
            $total = count($args['value']) + 3;
        else
            $total = 3;

        for ($i = 0; $i < $total; $i++)
        {
            echo '<div style="padding-bottom: 5px;">';
            $args['_field'] = $i;
            $this->render_logo_fields_line($args);
            echo '</div>';
        }
        if ($args['description'])
            echo '<p class="description">' . esc_html($args['description']) . '</p>';
    }

    public function formatLogoFields($values)
    {
        $results = array();
        foreach ($values as $k => $value)
        {
            $name = trim(\sanitize_text_field($value['name']));
            if ($host = TextHelper::getHostName($values[$k]['name']))
                $name = $host;

            $value = trim(\sanitize_text_field($value['value']));

            if (!$name || !$value)
                continue;

            if (!filter_var($value, FILTER_VALIDATE_URL))
                continue;

            if (in_array($name, array_column($results, 'name')))
                continue;

            $result = array('name' => $name, 'value' => $value);
            $results[] = $result;
        }

        return $results;
    }

    public function render_translation_row($args)
    {
        $field_name = $args['_field_name'];
        $value = isset($args['value'][$field_name]) ? $args['value'][$field_name] : '';

        echo '<input value="' . \esc_attr($field_name) . '" class="regular-text ltr" type="text" readonly />';
        echo ' &#x203A; ';
        echo '<input name="' . \esc_attr($args['option_name']) . '['
            . \esc_attr($args['name']) . '][' . \esc_attr($field_name) . ']" value="'
            . \esc_attr($value) . '" class="regular-text ltr" placeholder="' . \esc_attr(__('Translated string', 'content-egg')) . '"  type="text"/>';
    }

    public function render_translation_block($args)
    {
        if (!$args['value'])
            $args['value'] = array();

        $groups = FrontendTextGroups::arrange(array_keys(self::frontendTexts()));

        echo '<div id="cegg-ft">';
        echo '<p class="cegg-ft-bar"><input type="search" class="regular-text cegg-ft-search" autocomplete="off" placeholder="'
            . \esc_attr(__('Search texts', 'content-egg')) . '" aria-label="' . \esc_attr(__('Search texts', 'content-egg')) . '" />'
            . ' <span class="cegg-ft-none" hidden>' . \esc_html(__('Nothing found.', 'content-egg')) . '</span></p>';

        foreach ($groups as $id => $group)
        {
            $filled = 0;
            foreach ($group['keys'] as $str)
            {
                if (isset($args['value'][$str]) && $args['value'][$str] !== '')
                    $filled++;
            }

            echo '<details class="cegg-ft-group" data-collapsed="' . ($group['collapsed'] ? '1' : '0') . '"' . ($group['collapsed'] ? '' : ' open') . '>';
            echo '<summary><strong>' . \esc_html($group['title']) . '</strong> <span class="cegg-ft-count">'
                . \esc_html($filled ? sprintf('%d / %d', $filled, count($group['keys'])) : (string) count($group['keys'])) . '</span></summary>';
            foreach ($group['keys'] as $str)
            {
                echo '<div class="cegg-ft-row">';
                $args['_field_name'] = $str;
                $this->render_translation_row($args);
                echo '</div>';
            }
            echo '</details>';
        }
        echo '</div>';

        if ($args['description'])
            echo '<p class="description">' . esc_html($args['description']) . '</p>';
?>
        <style>
            #cegg-ft .cegg-ft-bar { margin: 0 0 8px; }
            #cegg-ft .cegg-ft-group { margin: 0 0 6px; border: 1px solid #dcdcde; border-radius: 4px; background: #fff; }
            #cegg-ft .cegg-ft-group > summary { cursor: pointer; padding: 8px 12px; }
            #cegg-ft .cegg-ft-group[open] > summary { border-bottom: 1px solid #dcdcde; }
            #cegg-ft .cegg-ft-count { margin-left: 6px; color: #787c82; font-size: 12px; }
            #cegg-ft .cegg-ft-row { padding: 4px 12px; }
            #cegg-ft .cegg-ft-group[open] > .cegg-ft-row:last-child { padding-bottom: 10px; }
            #cegg-ft .cegg-ft-group > .cegg-ft-row:first-of-type { padding-top: 10px; }
            #cegg-ft .cegg-ft-none { color: #787c82; }
        </style>
        <script type="text/javascript">
            (function () {
                var wrap = document.getElementById('cegg-ft');
                if (!wrap || wrap.dataset.ceggInit) return;
                wrap.dataset.ceggInit = '1';

                var input = wrap.querySelector('.cegg-ft-search');
                var none = wrap.querySelector('.cegg-ft-none');
                var groups = Array.prototype.slice.call(wrap.querySelectorAll('.cegg-ft-group'));

                // Enter in the search box must not submit the settings form.
                input.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') e.preventDefault();
                });

                function text(row) {
                    var v = '';
                    row.querySelectorAll('input').forEach(function (i) { v += ' ' + i.value; });
                    return v.toLowerCase();
                }

                input.addEventListener('input', function () {
                    var q = input.value.trim().toLowerCase();
                    var shown = 0;
                    groups.forEach(function (g) {
                        var hits = 0;
                        g.querySelectorAll('.cegg-ft-row').forEach(function (row) {
                            var ok = !q || text(row).indexOf(q) !== -1;
                            row.hidden = !ok;
                            if (ok) hits++;
                        });
                        g.hidden = hits === 0;
                        // A search opens the groups it found something in; clearing it restores the defaults.
                        g.open = q ? hits > 0 : g.dataset.collapsed !== '1';
                        shown += hits;
                    });
                    none.hidden = !q || shown > 0;
                });
            })();
        </script>
<?php
    }

    public function frontendTextsSanitize($values)
    {
        foreach ($values as $k => $value)
        {
            $values[$k] = trim(\sanitize_text_field($value));
        }

        return $values;
    }

    public function render_merchant_line($args)
    {
        $i = isset($args['_field']) ? $args['_field'] : 0;
        $name = isset($args['value'][$i]['name']) ? $args['value'][$i]['name'] : '';
        $value = isset($args['value'][$i]['shop_info']) ? $args['value'][$i]['shop_info'] : '';
        $value2 = isset($args['value'][$i]['shop_coupons']) ? $args['value'][$i]['shop_coupons'] : '';

        // Disable browser autocorrect on this technical domain field: it otherwise rewrites
        // values like "simracinghub_nl" to "simracinghub.nl" before submit, corrupting the save.
        echo '<input style="margin-bottom: 5px;" name="' . \esc_attr($args['option_name']) . '['
            . \esc_attr($args['name']) . '][' . esc_attr($i) . '][name]" value="'
            . \esc_attr($name) . '" class="regular-text ltr" placeholder="' . \esc_attr(__('Domain name', 'content-egg')) . '"  type="text" spellcheck="false" autocorrect="off" autocapitalize="off" autocomplete="off"/>';

        $settings = array(
            'textarea_name' => \esc_attr($args['option_name']) . '[' . \esc_attr($args['name']) . '][' . esc_attr($i) . '][shop_info]',
            'textarea_rows' => 7,

        );
        echo '<h4>Shop info:</h4>';

        \wp_editor($value, 'shop_info_area' . $i, $settings);

        $settings = array(
            'textarea_name' => \esc_attr($args['option_name']) . '[' . \esc_attr($args['name']) . '][' . esc_attr($i) . '][shop_coupons]',
            'textarea_rows' => 7,

        );
        echo '<h4>Shop coupons:</h4>';
        \wp_editor($value2, 'shop_coupons_area' . $i, $settings);

        echo '<br><hr>';
    }

    public function render_merchants_block($args)
    {
        if (is_array($args['value']))
            $total = count($args['value']) + 1;
        else
            $total = 1;

        for ($i = 0; $i < $total; $i++)
        {
            echo '<div style="padding-bottom: 20px;">';
            $args['_field'] = $i;
            $this->render_merchant_line($args);
            echo '</div>';
        }
        if ($args['description'])
            echo '<p class="description">' . esc_html($args['description']) . '</p>';
    }

    public function formatHtmlField($value)
    {
        return \wp_kses_post($value);
    }

    public function formatMerchantFields($values)
    {
        $results = array();

        foreach ($values as $k => $value)
        {
            $name = strtolower(trim(\sanitize_text_field($value['name'])));
            if ($host = TextHelper::getHostName($values[$k]['name']))
                $name = $host;

            if (!$name)
                continue;

            if (in_array($name, array_column($results, 'name')))
                continue;

            $shop_info = \wp_kses_post($value['shop_info']);
            $shop_coupons = \wp_kses_post($value['shop_coupons']);

            $result = array('name' => $name, 'shop_info' => $shop_info, 'shop_coupons' => $shop_coupons);
            $results[] = $result;
        }

        return $results;
    }

    public function render_merchant_names_block($args)
    {
        if (is_array($args['value']))
            $total = count($args['value']) + 1;
        else
            $total = 1;

        $prefix = \esc_attr($args['option_name']) . '[' . \esc_attr($args['name']) . ']';

        echo '<div id="cegg-merchant-names">';
        echo '<div class="cegg-mn-rows">';
        for ($i = 0; $i < $total; $i++)
        {
            $domain = isset($args['value'][$i]['domain']) ? $args['value'][$i]['domain'] : '';
            $name = isset($args['value'][$i]['name']) ? $args['value'][$i]['name'] : '';

            echo '<div class="cegg-mn-row" style="margin-bottom: 5px;">';
            echo '<input name="' . $prefix . '[' . \esc_attr($i) . '][domain]" value="' . \esc_attr($domain)
                . '" class="regular-text ltr" placeholder="' . \esc_attr(__('Domain name, e.g. amazon.com', 'content-egg')) . '" type="text" spellcheck="false" autocorrect="off" autocapitalize="off" autocomplete="off" />';
            echo ' &rarr; ';
            echo '<input name="' . $prefix . '[' . \esc_attr($i) . '][name]" value="' . \esc_attr($name)
                . '" class="regular-text ltr" placeholder="' . \esc_attr(__('Merchant name, e.g. Amazon', 'content-egg')) . '" type="text" spellcheck="false" autocorrect="off" autocapitalize="off" autocomplete="off" />';
            echo '</div>';
        }
        echo '</div>'; // .cegg-mn-rows

        echo '<p><button type="button" class="button cegg-mn-add">' . \esc_html(__('+ Add merchant', 'content-egg')) . '</button></p>';

        if ($args['description'])
            echo '<p class="description">' . \esc_html($args['description']) . '</p>';

        echo '</div>'; // #cegg-merchant-names
?>
        <script type="text/javascript">
            (function () {
                var wrap = document.getElementById('cegg-merchant-names');
                if (!wrap || wrap.dataset.ceggInit) return;
                wrap.dataset.ceggInit = '1';

                var rows = wrap.querySelector('.cegg-mn-rows');
                var addBtn = wrap.querySelector('.cegg-mn-add');
                var next = rows.querySelectorAll('.cegg-mn-row').length;

                addBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    var all = rows.querySelectorAll('.cegg-mn-row');
                    var clone = all[all.length - 1].cloneNode(true);
                    clone.querySelectorAll('input').forEach(function (input) {
                        input.value = '';
                        // Re-index so each row posts as a distinct array entry
                        input.name = input.name.replace(/\[\d+\]\[(domain|name)\]$/, '[' + next + '][$1]');
                    });
                    rows.appendChild(clone);
                    next++;
                    var first = clone.querySelector('input');
                    if (first) first.focus();
                });
            })();
        </script>
<?php
    }

    public function formatMerchantNames($values)
    {
        $results = array();

        if (!is_array($values))
            return $results;

        foreach ($values as $value)
        {
            if (!is_array($value))
                continue;

            $domain = isset($value['domain']) ? $value['domain'] : '';
            $name = isset($value['name']) ? $value['name'] : '';

            if ($host = TextHelper::getHostName($domain))
                $domain = $host;
            else
                $domain = strtolower(trim(\sanitize_text_field($domain)));

            $name = trim(\wp_strip_all_tags((string) $name));

            if (!$domain || !$name)
                continue;

            if (in_array($domain, array_column($results, 'domain')))
                continue;

            $results[] = array('domain' => $domain, 'name' => $name);
        }

        return $results;
    }

    /**
     * Mapped display name for a shop domain, from the "Merchant Names" block,
     * or '' when there is no mapping. Cached per request (mirrors TemplateHelper::getShopInfo()).
     */
    public static function getMappedMerchantName($domain)
    {
        if (!$domain)
            return '';

        $shop = ShopStore::get($domain);

        // A stored record wins even when its name is empty - that is a cleared
        // display name, not a missing one. Falling back on empty would make the
        // field impossible to clear.
        if ($shop !== null)
            return $shop['name'];

        // The archive, not the live merchant_names option: once that field
        // definition leaves options(), Config::validate() stops carrying it and
        // the next settings save deletes it. See ShopMigration.
        return self::legacyMerchantName(ShopStore::normalizeDomain($domain));
    }

    private static function legacyMerchantName($domain)
    {
        static $map = null;

        if ($map === null)
        {
            $map = array();
            $legacy = ShopMigration::legacy();
            $rows = isset($legacy['merchant_names']) && is_array($legacy['merchant_names'])
                ? $legacy['merchant_names']
                : array();

            foreach ($rows as $row)
            {
                if (!is_array($row) || empty($row['domain']) || !isset($row['name']) || $row['name'] === '')
                    continue;

                $key = ShopStore::normalizeDomain($row['domain']);

                if ($key !== '' && !isset($map[$key]))
                    $map[$key] = $row['name'];
            }
        }

        return isset($map[$domain]) ? $map[$domain] : '';
    }

    public static function isShopInfoAvailable()
    {
        foreach (ShopStore::all() as $shop)
        {
            if (!empty($shop['info']))
                return true;
        }

        $legacy = ShopMigration::legacy();

        if (empty($legacy['merchants']) || !is_array($legacy['merchants']))
            return false;

        foreach ($legacy['merchants'] as $merchant)
        {
            if (!empty($merchant['shop_info']))
                return true;
        }

        return false;
    }

    public function getButtonVariantList()
    {
        $keys = self::getBtnVariants();
        $values = array_map(function ($item)
        {
            return ucwords(str_replace('-', ' ', $item));
        }, $keys);
        return array_combine($keys, $values);
    }

    public function openRouterModelsFilter($value)
    {
        return TextHelper::commaList($value);
    }

    public function imageMaxSizeFilter($value)
    {
        $value = (int) $value;

        if ($value <= 0)
            return ImageOptimizeService::DEFAULT_MAX_SIZE;

        return min(max($value, ImageOptimizeService::MIN_MAX_SIZE), ImageOptimizeService::MAX_MAX_SIZE);
    }

    public function imageQualityFilter($value)
    {
        $value = (int) $value;

        if ($value <= 0)
            return ImageOptimizeService::DEFAULT_QUALITY;

        return min(max($value, ImageOptimizeService::MIN_QUALITY), 100);
    }

    public function importOptions(array $options): array
    {
        $optionName = $this->option_name();

        if (empty($options[$optionName]) || ! is_array($options[$optionName]))
        {
            return [];
        }

        $incoming = $options[$optionName];
        $current  = $this->getOptionValues();

        $filtered = array_intersect_key($incoming, $current);
        $merged   = array_merge($current, $filtered);

        if (update_option($optionName, $merged))
        {
            return [$optionName => $merged];
        }

        return [];
    }

    public function processRedirectPrefix($value): string
    {
        $old = (string) $this->option('redirect_prefix');
        $new = TextHelper::clear((string) $value);

        if ($new === $old)
        {
            return $new;
        }

        $prefix = ($new !== '') ? $new : LocalRedirector::DEFAULT_PREFIX;

        // Flush once to apply the new /{prefix}/{slug} rule
        LocalRedirector::flushRules($prefix);

        return $new;
    }

    public function processClicksTrackDirect($value)
    {
        $old = (string) $this->option('clicks_track_direct');
        $new = (string) $value;

        if ($new === $old)
        {
            return $new;
        }

        if ($new === 'enabled')
        {
            // Backfill all posts for modules with local redirect OFF (direct mode)
            if (!wp_next_scheduled('cegg_link_index_backfill_once', ['direct', null]))
            {
                wp_schedule_single_event(time() + 5, 'cegg_link_index_backfill_once', ['direct', null]);
            }
        }
        else
        {
            // Disabled: cancel any pending direct-mode backfills
            while ($ts = wp_next_scheduled('cegg_link_index_backfill_once', ['direct', null]))
            {
                wp_unschedule_event($ts, 'cegg_link_index_backfill_once', ['direct', null]);
            }
        }

        return $new;
    }
}
