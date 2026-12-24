<?php

namespace ContentEgg\application;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\CEWidget;
use ContentEgg\application\components\WidgetTemplateManager;
use ContentEgg\application\blocks\pricedropsblock\PriceDropsBlock;

/**
 * PriceMoversWidget class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceMoversWidget extends CEWidget
{

    public function slug()
    {
        return 'cegg_price_movers';
    }

    public function description()
    {
        return __('Displays products that cost less than they usually do.', 'content-egg');
    }

    protected function name()
    {
        return __('CE: Price Movers', 'content-egg');
    }

    public function classname()
    {
        return 'widget cegg_widget_products';
    }

    public function settings($force = false)
    {
        return array(
            'title' => array(
                'type'    => 'text',
                'default' => __('Price Drops', 'content-egg-tpl'),
                'title'   => __('Title', 'content-egg'),
            ),

            'limit' => array(
                'type'    => 'number',
                'min'     => 1,
                'max'     => 30,
                'default' => 5,
                'title'   => __('Number of products to show', 'content-egg'),
            ),

            'template' => array(
                'type'    => 'select',
                'default' => 'wdgt_price_movers_list',
                'title'   => __('Template', 'content-egg'),
                'options' => WidgetTemplateManager::getInstance($this->slug())->getTemplatesList(),
            ),

            'sort' => array(
                'type'    => 'select',
                'default' => 'discount',
                'title'   => __('Sort', 'content-egg'),
                'options' => array(
                    'discount' => __('Biggest discount', 'content-egg'),
                    'savings'  => __('Biggest saving', 'content-egg'),
                    'newest'   => __('Newest drop', 'content-egg'),
                ),
            ),

            'last_update' => array(
                'type'    => 'select',
                'default' => 60,
                'title'   => __('Dropped within', 'content-egg'),
                'options' => array(
                    7  => sprintf(__('%d days', 'content-egg'), 7),
                    14 => sprintf(__('%d days', 'content-egg'), 14),
                    30 => sprintf(__('%d days', 'content-egg'), 30),
                    60 => sprintf(__('%d days', 'content-egg'), 60),
                    90 => sprintf(__('%d days', 'content-egg'), 90),
                ),
            ),

            'min_discount' => array(
                'type'    => 'number',
                'min'     => 1,
                'max'     => 95,
                'default' => 5,
                'title'   => __('Minimum discount (%)', 'content-egg'),
            ),

            'chart' => array(
                'type'    => 'checkbox',
                'default' => 0,
                'title'   => __('Show the 30-day chart', 'content-egg'),
            ),

            'link_to' => array(
                'type'    => 'select',
                'default' => 'shop',
                'title'   => __('Title and picture link to', 'content-egg'),
                'options' => array(
                    'shop' => __('The shop', 'content-egg'),
                    'post' => __('The post with the product', 'content-egg'),
                ),
            ),

            'direction' => array(
                'type'    => 'select',
                'default' => 'drops',
                'title'   => __('Price Change Type', 'content-egg'),
                'options' => array(
                    'drops'     => __('Show price drops', 'content-egg'),
                    'increases' => __('Show price increases', 'content-egg'),
                ),
            ),

            'include_module_ids' => array(
                'type'    => 'text',
                'default' => '',
                'title'   => __('Include Module IDs (comma-separated)', 'content-egg'),
            ),

            'exclude_module_ids' => array(
                'type'    => 'text',
                'default' => '',
                'title'   => __('Exclude Module IDs (comma-separated)', 'content-egg'),
            ),
        );
    }

    public function widget($args, $instance)
    {
        // A widget saved before the redesign has drop_type and no sort: the
        // block's mapping reads it.
        // A widget saved before link_to existed keeps sending clicks to the shop.
        $html = PriceDropsBlock::build(array_merge(PriceDropsBlock::legacyDefaults(), is_array($instance) ? $instance : array()), false);
        if ($html === '')
            return;

        $this->beforeWidget($args, $instance);
        echo $html; // phpcs:ignore -- the templates escape their output
        $this->afterWidget($args, $instance);
    }
}
