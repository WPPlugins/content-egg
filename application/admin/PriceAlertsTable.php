<?php

namespace ContentEgg\application\admin;

defined('\ABSPATH') || exit;

use ContentEgg\application\models\PriceAlertModel;

/**
 * PriceAlertsTable class file
 *
 * The subscribers list. Extends WP_List_Table directly, like ShopsTable:
 * MyListTable cannot express the derived status.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
if (!class_exists('\WP_List_Table'))
{
    require_once(\ABSPATH . 'wp-admin/includes/class-wp-list-table.php');
}

class PriceAlertsTable extends \WP_List_Table
{

    const per_page = 20;

    private $counts = array();

    public function __construct()
    {
        parent::__construct(array(
            'singular' => 'cegg-price-alert',
            'plural' => PriceAlertsController::PLURAL,
            'ajax' => false,
        ));
    }

    /**
     * res/js/common.js counts the ticked rows inside .content-egg-all-tables
     * before it lets a bulk action through; the plural of this table is
     * another name, and without the class Apply does nothing.
     */
    protected function get_table_classes()
    {
        $classes = parent::get_table_classes();
        $classes[] = 'content-egg-all-tables';

        return $classes;
    }

    public static function statusLabels(): array
    {
        return array(
            'pending' => __('Awaiting confirmation', 'content-egg'),
            'active' => __('Active', 'content-egg'),
            'queued' => __('Queued', 'content-egg'),
            'failed' => __('Failed', 'content-egg'),
            'sent' => __('Sent', 'content-egg'),
        );
    }

    private static function typeLabels(): array
    {
        return array(
            PriceAlertModel::TYPE_TARGET => __('Target price', 'content-egg'),
            PriceAlertModel::TYPE_ANY_DROP => __('Any drop', 'content-egg'),
            PriceAlertModel::TYPE_BACK_IN_STOCK => __('Back in stock', 'content-egg'),
        );
    }

    public function get_columns()
    {
        return array(
            'cb' => '<input type="checkbox" />',
            'email' => __('Email', 'content-egg'),
            'product' => __('Product', 'content-egg'),
            'type' => __('Type', 'content-egg'),
            'target' => __('Target', 'content-egg'),
            'start_price' => __('Start price', 'content-egg'),
            'status' => __('Status', 'content-egg'),
            'created' => __('Created', 'content-egg'),
            'result' => __('Sent or error', 'content-egg'),
        );
    }

    public function column_cb($item)
    {
        return sprintf('<input type="checkbox" name="alert[]" value="%d" />', (int) $item['id']);
    }

    public function column_email($item)
    {
        $id = (int) $item['id'];
        $status = PriceAlertModel::derivedStatus($item);

        $actions = array();
        if ($status === 'pending')
            $actions['resend'] = $this->actionLink('resend', $id, __('Resend confirmation', 'content-egg'));
        if ($status === 'failed')
            $actions['retry'] = $this->actionLink('retry', $id, __('Retry failed', 'content-egg'));
        $actions['delete'] = $this->actionLink('delete', $id, __('Delete', 'content-egg'), 'content-egg-delete');

        return '<strong>' . \esc_html($item['email']) . '</strong>' . $this->row_actions($actions);
    }

    private function actionLink(string $action, int $id, string $label, string $class = ''): string
    {
        $url = \add_query_arg(
            array_merge(
                ListTableNav::carryArgs($_REQUEST, array('status', 's', 'post_id', 'paged')),
                array('page' => PriceAlertsController::slug, 'tab' => 'subscribers', 'cegg_pa' => $action, 'alert' => $id)
            ),
            \admin_url('admin.php')
        );

        return '<a' . ($class !== '' ? ' class="' . \esc_attr($class) . '"' : '') . ' href="'
            . \esc_url(\wp_nonce_url($url, 'cegg_pa_' . $action . '_' . $id)) . '">' . \esc_html($label) . '</a>';
    }

    public function column_product($item)
    {
        $line = PriceAlertsController::productLine($item['unique_id'], $item['module_id'], $item['post_id']);
        // Shop titles run to a paragraph; the full one is on hover.
        $out = '<span title="' . \esc_attr($line['title']) . '">' . \esc_html(\ContentEgg\application\helpers\TextHelper::truncate($line['title'], 70)) . '</span>';

        $post_id = (int) $item['post_id'];
        if ($post_id && ($url = \get_permalink($post_id)))
        {
            $post_title = trim((string) \get_the_title($post_id));
            $out .= '<br /><a class="description" href="' . \esc_url($url) . '">'
                . \esc_html($post_title !== '' ? $post_title : '#' . $post_id) . '</a>';
        }

        return $out;
    }

    public function column_type($item)
    {
        $types = self::typeLabels();

        return \esc_html($types[(int) $item['alert_type']] ?? $types[PriceAlertModel::TYPE_TARGET]);
    }

    public function column_target($item)
    {
        if ((int) $item['alert_type'] === PriceAlertModel::TYPE_BACK_IN_STOCK || $item['price'] === null)
            return '&mdash;';

        return \esc_html(PriceAlertsController::money($item['price'], (string) $item['currency_code']));
    }

    public function column_start_price($item)
    {
        if ($item['start_price'] === null)
            return '&mdash;';

        return \esc_html(PriceAlertsController::money($item['start_price'], (string) $item['currency_code']));
    }

    public function column_status($item)
    {
        $labels = self::statusLabels();
        $status = PriceAlertModel::derivedStatus($item);

        return '<span class="cegg-pa-status cegg-pa-status-' . \esc_attr($status) . '">' . \esc_html($labels[$status]) . '</span>';
    }

    public function column_created($item)
    {
        return \esc_html(substr((string) $item['create_date'], 0, 16));
    }

    public function column_result($item)
    {
        $status = PriceAlertModel::derivedStatus($item);

        if ($status === 'sent' && strpos((string) $item['complet_date'], '0000') !== 0)
            return \esc_html(substr((string) $item['complet_date'], 0, 16));

        if ((string) $item['last_error'] !== '')
            return \esc_html($item['last_error']);

        return '&mdash;';
    }

    public function no_items()
    {
        \esc_html_e('No alerts found.', 'content-egg');
    }

    protected function get_views()
    {
        $current = self::filters()['status'];
        $base = PriceAlertsController::tabUrl('subscribers');
        $carry = ListTableNav::carryArgs($_REQUEST, array('s', 'post_id'));

        $labels = array('' => __('All', 'content-egg')) + self::statusLabels();
        $counts = array('' => array_sum($this->counts)) + $this->counts;

        $views = array();
        foreach ($labels as $key => $label)
        {
            $url = \add_query_arg($carry, $base);
            if ($key !== '')
                $url = \add_query_arg('status', $key, $url);

            $views[$key === '' ? 'all' : $key] = sprintf(
                '<a href="%s"%s>%s <span class="count">(%s)</span></a>',
                \esc_url($url),
                $current === $key ? ' class="current"' : '',
                \esc_html($label),
                \esc_html(\number_format_i18n($counts[$key] ?? 0))
            );
        }

        return $views;
    }

    public function get_bulk_actions()
    {
        return array(
            'retry' => __('Retry failed', 'content-egg'),
            'delete' => __('Delete', 'content-egg'),
        );
    }

    /**
     * The post filter, next to the bulk actions.
     */
    protected function extra_tablenav($which)
    {
        if ($which !== 'top')
            return;

        $post_id = self::filters()['post_id'];

        echo '<div class="alignleft actions">';
        echo '<label class="screen-reader-text" for="cegg-pa-post">' . \esc_html__('Post ID', 'content-egg') . '</label>';
        echo '<input type="number" min="1" id="cegg-pa-post" name="post_id" placeholder="' . \esc_attr__('Post ID', 'content-egg')
            . '" value="' . ($post_id ? \esc_attr($post_id) : '') . '" />';
        \submit_button(__('Filter', 'content-egg'), '', 'filter_action', false);
        echo '</div>';
    }

    /**
     * @return array status (string), s (string), post_id (int)
     */
    public static function filters(): array
    {
        $status = isset($_REQUEST['status']) ? \sanitize_key(\wp_unslash($_REQUEST['status'])) : '';
        if (!isset(self::statusLabels()[$status]))
            $status = '';

        return array(
            'status' => $status,
            's' => isset($_REQUEST['s']) ? trim(\sanitize_text_field(\wp_unslash($_REQUEST['s']))) : '',
            'post_id' => isset($_REQUEST['post_id']) ? max(0, (int) $_REQUEST['post_id']) : 0,
        );
    }

    public function prepare_items()
    {
        $this->_column_headers = array($this->get_columns(), array(), array());

        $model = PriceAlertModel::model();
        $filters = self::filters();

        $this->counts = $model->statusCounts();

        $total = $model->countFiltered($filters);
        $paged = ListTableNav::clampPage(isset($_REQUEST['paged']) ? $_REQUEST['paged'] : 1, $total, self::per_page);

        $this->items = $model->page($filters, self::per_page, ($paged - 1) * self::per_page);

        $this->set_pagination_args(array(
            'total_items' => $total,
            'per_page' => self::per_page,
            'total_pages' => (int) ceil($total / self::per_page),
        ));
    }
}
