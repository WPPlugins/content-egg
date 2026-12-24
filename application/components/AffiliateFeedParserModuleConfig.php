<?php

namespace ContentEgg\application\components;



defined('\ABSPATH') || exit;

/**
 * ParserModuleConfig abstract class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
abstract class AffiliateFeedParserModuleConfig extends AffiliateParserModuleConfig
{

    public function options()
    {
        $options = array_merge(parent::options(), array(
            'entries_per_page' => array(
                'title' => __('Results', 'content-egg'),
                'description' => __('Specify the number of results to display for a single search query.', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => 10,
                'validator' => array(
                    'trim',
                    'absint',
                    array(
                        'call' => array('\ContentEgg\application\helpers\FormValidator', 'less_than_equal_to'),
                        'arg' => 200,
                        'message' => sprintf(__('The field "%s" can not be more than %d.', 'content-egg'), 'Results', 200),
                    ),
                ),
            ),
            'entries_per_page_update' => array(
                'title' => __('Results for updates', 'content-egg'),
                'description' => __('Specify the number of results for automatic updates and autoblogging.', 'content-egg'),
                'callback' => array($this, 'render_input'),
                'default' => 6,
                'validator' => array(
                    'trim',
                    'absint',
                    array(
                        'call' => array('\ContentEgg\application\helpers\FormValidator', 'less_than_equal_to'),
                        'arg' => 200,
                        'message' => sprintf(__('The field "%s" can not be more than %d.', 'content-egg'), 'Results', 200),
                    ),
                ),
            ),
            'partial_url_match' => array(
                'title' => __('Search Partial URL', 'content-egg'),
                'description' => __('Partial URL matching', 'content-egg')
                    . '<p class="description">' . __('Allows you to search for products using a portion of the URL.', 'content-egg') . '</p>',
                'callback' => array($this, 'render_checkbox'),
                'default' => true,
                'section' => 'default',
            ),
            'ignore_query_string' => array(
                'title' => __('Ignore URL query string', 'content-egg'),
                'description' => __('Strip the query string before matching', 'content-egg')
                    . '<p class="description">' . __('Removes parameters (e.g. affiliate tracking tags like ?awc=... or ?utm_source=...) from the URL before searching, so products can still be matched by their base URL.', 'content-egg') . '</p>',
                'callback' => array($this, 'render_checkbox'),
                'default' => false,
                'section' => 'default',
            ),
            'save_img' => array(
                'title' => __('Save images', 'content-egg'),
                'description' => __('Save images on server', 'content-egg'),
                'callback' => array($this, 'render_checkbox'),
                'default' => false,
                'section' => 'default',
            ),
            'filter_variations' => array(
                'title' => __('Filter variations', 'content-egg'),
                'description' => __('Skip product variations during import', 'content-egg')
                    . '<p class="description">' . __('Groups products with similar titles and imports only one representative per group. Useful for catalogs where the same product is listed multiple times for different colors, sizes, or other variants.', 'content-egg') . '</p>',
                'callback' => array($this, 'render_checkbox'),
                'default' => false,
                'section' => 'default',
                'validator' => array(
                    array(
                        'call' => array($this, 'resetFeedData'),
                    ),
                ),
            ),
            'filter_field' => array(
                'title' => __('Filter products by', 'content-egg'),
                'description' => __('Which product field the filter below is matched against.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    'category' => __('Category', 'content-egg'),
                    'title' => __('Title', 'content-egg'),
                    'brand' => __('Brand', 'content-egg'),
                ),
                'default' => 'category',
                'section' => 'default',
                'validator' => array(
                    array(
                        'call' => array($this, 'resetFeedData'),
                    ),
                ),
            ),
            'filter_mode' => array(
                'title' => __('Filter mode', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    FeedProductFilter::MODE_INCLUDE => __('Include matching products', 'content-egg'),
                    FeedProductFilter::MODE_EXCLUDE => __('Exclude matching products', 'content-egg'),
                ),
                'default' => FeedProductFilter::MODE_INCLUDE,
                'section' => 'default',
                'validator' => array(
                    array(
                        'call' => array($this, 'resetFeedData'),
                    ),
                ),
            ),
            'filter_values' => array(
                'title' => __('Filter values', 'content-egg'),
                'description' => __('One value per line. Matching is case-insensitive and partial, so a parent category also matches its subcategories. Leave empty to import every product.', 'content-egg'),
                'callback' => array($this, 'render_textarea'),
                'default' => '',
                'section' => 'default',
                'validator' => array(
                    'trim',
                    '\sanitize_textarea_field',
                    array(
                        'call' => array($this, 'resetFeedData'),
                    ),
                ),
            ),
            'filter_field_2' => array(
                'title' => __('Or filter by', 'content-egg'),
                'description' => __('Optional second field. A product matches if it matches either list.', 'content-egg'),
                'callback' => array($this, 'render_dropdown'),
                'dropdown_options' => array(
                    '' => __('- None -', 'content-egg'),
                    'category' => __('Category', 'content-egg'),
                    'title' => __('Title', 'content-egg'),
                    'brand' => __('Brand', 'content-egg'),
                ),
                'default' => '',
                'section' => 'default',
                'validator' => array(
                    array(
                        'call' => array($this, 'resetFeedData'),
                    ),
                ),
            ),
            'filter_values_2' => array(
                'title' => __('Second filter values', 'content-egg'),
                'description' => __('One value per line.', 'content-egg'),
                'callback' => array($this, 'render_textarea'),
                'default' => '',
                'section' => 'default',
                'validator' => array(
                    'trim',
                    '\sanitize_textarea_field',
                    array(
                        'call' => array($this, 'resetFeedData'),
                    ),
                ),
            ),
        ));

        $options['update_mode']['dropdown_options'] = array(
            'cron' => __('Cron', 'content-egg') . ' (' . __('recommended', 'content-egg') . ')',
            'visit' => __('Page view', 'content-egg'),
            'visit_cron' => __('Page view + Cron', 'content-egg'),
        );

        $options['update_mode']['default'] = 'cron';
        $options['ttl_items']['default'] = 86400;

        // reset feed data when setting are changed
        $options['update_mode']['validator'][] = array(
            'call' => array($this, 'resetFeedData'),
        );

        return $options;
    }

    public function resetFeedData()
    {
        $is_active = $this->get_submitted_value('is_active');
        $module = $this->getModuleInstance();
        $module->refreshFeedData($is_active);

        return true;
    }
}
