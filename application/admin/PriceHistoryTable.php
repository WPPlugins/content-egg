<?php

namespace ContentEgg\application\admin;

defined('\ABSPATH') || exit;

use ContentEgg\application\helpers\TemplateHelper;
use ContentEgg\application\helpers\TextHelper;
use ContentEgg\application\models\PriceHistoryModel;
use ContentEgg\application\models\ProductModel;

/**
 * PriceHistoryTable class file
 *
 * The products that have a price history, newest change first. Extends
 * WP_List_Table directly: the rows come from the product index joined to the
 * history, not from one table.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
if (!class_exists('\WP_List_Table'))
{
    require_once(\ABSPATH . 'wp-admin/includes/class-wp-list-table.php');
}

class PriceHistoryTable extends \WP_List_Table
{

    const per_page = 20;

    public function __construct()
    {
        parent::__construct(array(
            'singular' => 'cegg-price-history',
            'plural' => PriceHistoryController::PLURAL,
            'ajax' => false,
        ));
    }

    public function get_columns()
    {
        return array(
            'title' => __('Product', 'content-egg'),
            'shop' => __('Shop', 'content-egg'),
            'price' => __('Price', 'content-egg'),
            'points' => __('Points', 'content-egg'),
            'last' => __('Last change', 'content-egg'),
        );
    }

    /** One index row for a product: its newest, with the post it lives in. */
    public static function productRow(string $unique_id, string $module_id): ?array
    {
        global $wpdb;
        $t = ProductModel::model()->tableName();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT unique_id, module_id, post_id, title, img, domain, price, currency_code, stock_status FROM $t WHERE unique_id = %s AND module_id = %s ORDER BY last_update DESC LIMIT 1",
            $unique_id,
            $module_id
        ), ARRAY_A);

        return $row ?: null;
    }

    public function prepare_items()
    {
        global $wpdb;
        $products = ProductModel::model()->tableName();
        $history = PriceHistoryModel::model()->tableName();

        $s = isset($_GET['s']) ? trim(\sanitize_text_field(\wp_unslash($_GET['s']))) : '';
        $page = max(1, $this->get_pagenum());
        $offset = ($page - 1) * self::per_page;

        // One row per product (its newest index row) that has at least one point.
        $where = "EXISTS (SELECT 1 FROM $history h WHERE h.unique_id = p.unique_id AND h.module_id = p.module_id)";
        $args = array();
        if ($s !== '')
        {
            $like = '%' . $wpdb->esc_like($s) . '%';
            $where .= ' AND (p.title LIKE %s OR p.domain LIKE %s OR p.module_id LIKE %s OR p.unique_id = %s OR p.post_id = %d)';
            array_push($args, $like, $like, $like, $s, (int) $s);
        }
        $from = "FROM $products p JOIN (SELECT MAX(id) id FROM $products GROUP BY unique_id, module_id) x ON x.id = p.id WHERE $where";

        $total = (int) $wpdb->get_var($args ? $wpdb->prepare("SELECT COUNT(*) $from", $args) : "SELECT COUNT(*) $from");
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT p.unique_id, p.module_id, p.post_id, p.title, p.img, p.domain, p.price, p.currency_code, p.stock_status $from ORDER BY p.last_update DESC LIMIT %d OFFSET %d",
            array_merge($args, array(self::per_page, $offset))
        ), ARRAY_A);

        // Points and the last change for the rows on this page only.
        $stats = array();
        if ($rows)
        {
            $ids = array_values(array_unique(array_column($rows, 'unique_id')));
            $marks = implode(',', array_fill(0, count($ids), '%s'));
            foreach ((array) $wpdb->get_results($wpdb->prepare(
                "SELECT unique_id, module_id, COUNT(*) c, MAX(create_date) last FROM $history WHERE unique_id IN ($marks) GROUP BY unique_id, module_id",
                $ids
            ), ARRAY_A) as $r)
            {
                $stats[$r['module_id'] . '|' . $r['unique_id']] = $r;
            }
        }
        foreach ($rows as $i => $r)
        {
            $st = $stats[$r['module_id'] . '|' . $r['unique_id']] ?? array('c' => 0, 'last' => '');
            $rows[$i]['points'] = (int) $st['c'];
            $rows[$i]['last'] = (string) $st['last'];
        }

        $this->items = $rows;
        $this->_column_headers = array($this->get_columns(), array(), array());
        $this->set_pagination_args(array('total_items' => $total, 'per_page' => self::per_page));
    }

    public function column_title($item)
    {
        $title = trim((string) $item['title']) === '' ? __('(no title)', 'content-egg') : TextHelper::truncate($item['title'], 80);
        $url = PriceHistoryController::itemUrl($item['unique_id'], $item['module_id']);
        $actions = array(
            'view' => sprintf('<a href="%s">%s</a>', \esc_url($url), __('Points', 'content-egg')),
            'post' => sprintf('<a href="%s">%s</a>', \esc_url(\get_edit_post_link($item['post_id'])), sprintf(__('Post ID: %d', 'content-egg'), $item['post_id'])),
        );

        return '<strong><a class="row-title" href="' . \esc_url($url) . '" title="' . \esc_attr($item['title']) . '">' . \esc_html($title) . '</a></strong>' . $this->row_actions($actions);
    }

    public function column_shop($item)
    {
        return \esc_html($item['domain'] ?: $item['module_id']);
    }

    public function column_price($item)
    {
        if ((int) $item['stock_status'] === -1)
            return \esc_html__('Out of stock', 'content-egg');

        return $item['price'] ? \esc_html(TemplateHelper::formatPriceCurrency($item['price'], $item['currency_code'])) : '&ndash;';
    }

    public function column_points($item)
    {
        return (int) $item['points'];
    }

    public function column_last($item)
    {
        return $item['last'] ? \esc_html(TemplateHelper::formatDate($item['last'])) : '&ndash;';
    }

    public function no_items()
    {
        \esc_html_e('No product has a price history yet. Points are saved when a product price changes.', 'content-egg');
    }
}
