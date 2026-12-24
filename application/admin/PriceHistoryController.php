<?php

namespace ContentEgg\application\admin;

defined('\ABSPATH') || exit;

use ContentEgg\application\Plugin;
use ContentEgg\application\components\pricehistory\PriceHistoryModules;
use ContentEgg\application\models\PriceHistoryModel;
use ContentEgg\application\models\ProductModel;

/**
 * PriceHistoryController class file
 *
 * Content Egg > Price History: find a product, see its stored points on a
 * chart and in a table, hide, restore or delete a wrong point, clear a
 * product's history, download it as CSV. Capability is manage_options.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceHistoryController
{

    const slug = 'content-egg-price-history';
    const PLURAL = 'cegg-price-history';
    const POINT_LIMIT = 500;

    public function __construct()
    {
        if (!GeneralConfig::getInstance()->option('price_history_days'))
            return;

        \add_action('admin_menu', array($this, 'add_admin_menu'));
    }

    public function add_admin_menu(): void
    {
        $hook = \add_submenu_page(
            Plugin::slug,
            __('Price History', 'content-egg') . ' &lsaquo; Content Egg',
            __('Price History', 'content-egg'),
            'manage_options',
            self::slug,
            array($this, 'actionIndex')
        );

        // Before the header is sent, so an action can redirect or send the CSV.
        if ($hook)
            \add_action('load-' . $hook, array($this, 'handleActions'));
    }

    public static function itemUrl(string $unique_id, string $module_id): string
    {
        return \add_query_arg(array('page' => self::slug, 'u' => $unique_id, 'm' => $module_id), \admin_url('admin.php'));
    }

    /** The product this page shows, or array() for the list. */
    private static function requestedItem(): array
    {
        $u = isset($_GET['u']) ? \sanitize_text_field(\wp_unslash($_GET['u'])) : '';
        $m = isset($_GET['m']) ? \sanitize_text_field(\wp_unslash($_GET['m'])) : '';

        return ($u !== '' && $m !== '') ? array('unique_id' => $u, 'module_id' => $m) : array();
    }

    private static function nonceAction(string $action, array $item, int $id): string
    {
        return 'cegg_ph_' . $action . '_' . ($id ?: $item['unique_id'] . '|' . $item['module_id']);
    }

    public static function actionUrl(string $action, array $item, int $id = 0): string
    {
        $args = array('page' => self::slug, 'u' => $item['unique_id'], 'm' => $item['module_id'], 'cegg_ph' => $action);
        if ($id)
            $args['point'] = $id;

        return \wp_nonce_url(\add_query_arg($args, \admin_url('admin.php')), self::nonceAction($action, $item, $id));
    }

    public function actionIndex(): void
    {
        if (!\current_user_can('manage_options'))
            \wp_die(\esc_html__('You do not have permission to view this page.', 'content-egg'), '', array('response' => 403));

        $data = array('ready' => PriceHistoryModel::state() === PriceHistoryModel::STATE_DONE, 'notice' => self::takeNotice());

        if ($data['ready'])
        {
            $item = self::requestedItem();
            if ($item)
            {
                $data['view'] = 'item';
                $data += $this->itemData($item);
                \wp_enqueue_script('cegg-price-history-admin', \ContentEgg\PLUGIN_RES . '/js/price_history_admin.js', array('cegg-chartjs-adapter-date-fns'), Plugin::version(), true);
            }
            else
            {
                $data['view'] = 'list';
                $data['modules'] = PriceHistoryModules::stats();
                $table = new PriceHistoryTable();
                $table->prepare_items();
                $data['table'] = $table;
            }
        }

        PluginAdmin::getInstance()->render('price_history_index', $data);
    }

    private function itemData(array $item): array
    {
        $points = PriceHistoryModel::model()->itemPoints($item['unique_id'], $item['module_id'], self::POINT_LIMIT);

        return array(
            'item' => $item,
            'product' => PriceHistoryTable::productRow($item['unique_id'], $item['module_id']),
            'points' => $points,
            'limited' => count($points) >= self::POINT_LIMIT,
            'chart' => self::chartData($points),
            'export_url' => self::actionUrl('export', $item),
            'clear_url' => self::actionUrl('clear', $item),
        );
    }

    /**
     * What the page's chart script draws: counted points ascending, hidden and
     * sold-out points flagged so they show as markers of their own.
     */
    public static function chartData(array $points): array
    {
        $rows = array();
        foreach (array_reverse($points) as $p)
        {
            $rows[] = array(
                'd' => $p['date'],
                'p' => $p['price'],
                'oos' => !$p['in_stock'],
                'v' => $p['visibility'],
            );
        }

        return array(
            'points' => $rows,
            'currency' => (string) (isset($points[0]['currency']) ? $points[0]['currency'] : ''),
            'now' => \current_time('mysql'),
            'texts' => array(
                'shown' => __('Shown', 'content-egg'),
                'auto' => __('Hidden (automatic)', 'content-egg'),
                'owner' => __('Hidden (by you)', 'content-egg'),
                'oos' => __('Out of stock', 'content-egg'),
                'price' => __('Price', 'content-egg'),
            ),
        );
    }

    public static function moduleNonceAction(string $action, string $module_id): string
    {
        return 'cegg_phm_' . $action . '_' . $module_id;
    }

    /** The Modules panel posts here: turn tracking off or on, or delete a module's data. */
    private function handleModuleAction(): void
    {
        if (!\current_user_can('manage_options'))
            \wp_die(\esc_html__('You do not have permission to do this.', 'content-egg'), '', array('response' => 403));

        $action = \sanitize_key(\wp_unslash($_POST['cegg_phm']));
        $module_id = isset($_POST['module']) ? \sanitize_text_field(\wp_unslash($_POST['module'])) : '';
        // The "another module" list picks the module in the form, so its nonce cannot name it.
        \check_admin_referer(self::moduleNonceAction($action, isset($_POST['pick']) ? '*' : $module_id));

        self::setNotice(PriceHistoryActions::applyModule($action, $module_id));
        // phm=1 keeps the Modules panel open after its own action.
        \wp_safe_redirect(\add_query_arg(array('page' => self::slug, 'phm' => 1), \admin_url('admin.php')));
        exit;
    }

    public function handleActions(): void
    {
        if (isset($_POST['cegg_phm']))
        {
            $this->handleModuleAction();
        }

        $action = isset($_GET['cegg_ph']) ? \sanitize_key(\wp_unslash($_GET['cegg_ph'])) : '';
        if ($action === '')
            return;

        if (!\current_user_can('manage_options'))
            \wp_die(\esc_html__('You do not have permission to do this.', 'content-egg'), '', array('response' => 403));

        $item = self::requestedItem();
        if (!$item)
            return;

        $id = isset($_GET['point']) ? (int) $_GET['point'] : 0;
        \check_admin_referer(self::nonceAction($action, $item, $id));

        if ($action === 'export')
        {
            \nocache_headers();
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="price-history-' . \sanitize_file_name($item['module_id'] . '-' . $item['unique_id']) . '.csv"');
            echo PriceHistoryActions::csv($item['unique_id'], $item['module_id']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            exit;
        }

        $result = PriceHistoryActions::apply($action, array('id' => $id) + $item);
        self::setNotice($result);

        // After clearing there is nothing left to show for the product: back to the list.
        $back = ($action === 'clear' && $result['ok']) ? array('page' => self::slug) : array('page' => self::slug, 'u' => $item['unique_id'], 'm' => $item['module_id']);
        \wp_safe_redirect(\add_query_arg($back, \admin_url('admin.php')));
        exit;
    }

    private static function setNotice(array $result): void
    {
        \set_transient('cegg_ph_notice_' . \get_current_user_id(), $result, 60);
    }

    private static function takeNotice(): ?array
    {
        $key = 'cegg_ph_notice_' . \get_current_user_id();
        $n = \get_transient($key);
        if (!is_array($n))
            return null;

        \delete_transient($key);

        return $n;
    }
}
