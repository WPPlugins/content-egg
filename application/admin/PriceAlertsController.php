<?php

namespace ContentEgg\application\admin;

defined('\ABSPATH') || exit;

use ContentEgg\application\Plugin;
use ContentEgg\application\PriceAlert;
use ContentEgg\application\components\ContentManager;
use ContentEgg\application\components\PriceAlertQueue;
use ContentEgg\application\models\PriceAlertDailyModel;
use ContentEgg\application\models\PriceAlertModel;

/**
 * PriceAlertsController class file
 *
 * Subscribers and statistics of price alerts. Capability is manage_options,
 * unlike Clicks Statistics, because the screen shows email addresses.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceAlertsController
{

    const slug = 'content-egg-price-alerts';
    const PLURAL = 'cegg-price-alerts';
    const RANGES = array(7, 30, 90, 180);
    const DEFAULT_RANGE = 30;
    const TOP_LIMIT = 20;

    private static $lines = array();

    public function __construct()
    {
        if (!GeneralConfig::getInstance()->option('price_alert_enabled'))
            return;

        \add_action('admin_menu', array($this, 'add_admin_menu'));
    }

    public function add_admin_menu(): void
    {
        $hook = \add_submenu_page(
            Plugin::slug,
            __('Price Alerts', 'content-egg') . ' &lsaquo; Content Egg',
            __('Price Alerts', 'content-egg'),
            'manage_options',
            self::slug,
            array($this, 'actionIndex')
        );

        // Before the header is sent, so an action can redirect.
        if ($hook)
            \add_action('load-' . $hook, array($this, 'handleActions'));
    }

    public static function tabUrl(string $tab = 'overview'): string
    {
        return \add_query_arg('tab', $tab, \admin_url('admin.php?page=' . self::slug));
    }

    public static function currentTab(): string
    {
        return (isset($_GET['tab']) && \sanitize_key(\wp_unslash($_GET['tab'])) === 'subscribers') ? 'subscribers' : 'overview';
    }

    public function actionIndex(): void
    {
        if (!\current_user_can('manage_options'))
            \wp_die(\esc_html__('You do not have permission to view this page.', 'content-egg'), '', array('response' => 403));

        $data = array('tab' => self::currentTab(), 'ready' => PriceAlertModel::schemaReady());

        if ($data['ready'])
        {
            if ($data['tab'] === 'subscribers')
            {
                $table = new PriceAlertsTable();
                $table->prepare_items();
                $data['table'] = $table;
                $data['message'] = self::doneMessage();
                $data['export_all'] = self::exportUrl(false);
                $data['export_active'] = self::exportUrl(true);
            }
            else
            {
                // Overview only: the stylesheet would restyle the WordPress list table.
                \wp_enqueue_style('cegg-bootstrap5-full');
                $data += $this->overview();
            }
        }

        PluginAdmin::getInstance()->render('price_alerts_index', $data);
    }

    private function overview(): array
    {
        $days = self::rangeDays(isset($_GET['range']) ? \wp_unslash($_GET['range']) : null);
        list($from, $to) = self::rangeDates($days, \current_time('mysql'));

        $daily = PriceAlertDailyModel::model()->range($from, $to);
        $counts = PriceAlertModel::model()->statusCounts();

        $since = \get_option('cegg_price_alert_stats_since');
        $stats_since = $since ? strtotime((string) $since) : null;

        $summary = self::summary($daily, $counts, $stats_since ? (int) $stats_since : null, $from);

        $stuck_before = date('Y-m-d H:i:s', strtotime(\current_time('mysql')) - PriceAlertQueue::STUCK_AFTER);

        $top = array();
        foreach (PriceAlertModel::model()->topWatched(self::TOP_LIMIT) as $row)
        {
            $line = self::productLine($row['unique_id'], $row['module_id'], $row['post_id']);
            $row += $line;
            $row['gap'] = ($line['price'] !== null && $row['median_target'] !== null) ? $line['price'] - $row['median_target'] : null;
            $top[] = $row;
        }

        return array(
            'days' => $days,
            'ranges' => self::RANGES,
            'summary' => $summary,
            'stuck' => PriceAlertModel::model()->stuckCount($stuck_before),
            'chart' => self::chartOptions($daily, $from, $to),
            'top' => $top,
            'modern' => PriceAlert::isModern(),
        );
    }

    /**
     * The tile numbers for a range. Metrics recorded only since this release
     * come back null when the range starts before it, so the screen prints a
     * dash and not a zero that was never measured.
     *
     * @param array $daily rows of PriceAlertDailyModel::range()
     * @param array $counts statusCounts(): the state now, not in the range
     * @param int|null $stats_since when recording began; null means always
     * @param string $from first day of the range, Y-m-d
     */
    public static function summary(array $daily, array $counts, ?int $stats_since, string $from): array
    {
        $sum = array_fill_keys(PriceAlertDailyModel::METRICS, 0);
        foreach ($daily as $day)
        {
            foreach ($sum as $metric => $total)
                $sum[$metric] = $total + (int) ($day[$metric] ?? 0);
        }

        $recorded = $stats_since === null || (int) strtotime($from) >= $stats_since;

        $out = array(
            'active' => (int) ($counts['active'] ?? 0),
            'pending' => (int) ($counts['pending'] ?? 0),
            'signups' => $sum['signups'],
            'confirmed' => $sum['confirmed'],
            'sent' => $sum['sent'],
            'failed' => $recorded ? $sum['failed'] : null,
            'clicks' => $recorded ? $sum['clicks'] : null,
            'unsubscribed' => $recorded ? $sum['unsubscribed'] : null,
        );

        // Signups were backfilled from the table and confirmations were not: a
        // range that starts earlier would divide a partial count by a full one.
        $out['confirmation_rate'] = ($recorded && $sum['signups'] > 0) ? round($sum['confirmed'] / $sum['signups'] * 100, 1) : null;
        // No click rate: clicks come from modern mail only, while sent counts every
        // mail, and modern sends are not counted apart. The count stands alone.

        return $out;
    }

    /**
     * @param mixed $requested raw request value
     */
    public static function rangeDays($requested): int
    {
        $days = is_scalar($requested) ? (int) $requested : 0;

        return in_array($days, self::RANGES, true) ? $days : self::DEFAULT_RANGE;
    }

    /**
     * The first and last day of a range ending today.
     *
     * @param string $now site time, Y-m-d H:i:s
     */
    public static function rangeDates(int $days, string $now): array
    {
        $to = substr($now, 0, 10);

        return array(date('Y-m-d', strtotime($to) - ($days - 1) * 86400), $to);
    }

    /**
     * Signups and sent per day, every day of the range present.
     */
    public static function chartOptions(array $daily, string $from, string $to): array
    {
        $series = array();
        for ($ts = strtotime($from); $ts <= strtotime($to); $ts += 86400)
        {
            $day = date('Y-m-d', $ts);
            $series[] = array(
                'date' => $day,
                'signups' => (int) ($daily[$day]['signups'] ?? 0),
                'sent' => (int) ($daily[$day]['sent'] ?? 0),
            );
        }

        return array(
            'chartType' => 'Area',
            'data' => $series,
            'xkey' => 'date',
            'ykeys' => array('signups', 'sent'),
            'labels' => array(__('Sign-ups', 'content-egg'), __('Sent', 'content-egg')),
            'lineColors' => array('#1a73e8', '#34a853'),
            'fillOpacity' => 0.15,
            // Area charts stack by default: "sent" would be drawn on top of the
            // sign-ups, at their sum.
            'behaveLikeLine' => true,
            // Shown on hover only, not parked over the last day.
            'hideHover' => 'auto',
            'pointFillColors' => array('#ffffff'),
            'pointStrokeColors' => array('#1a73e8', '#34a853'),
            'lineWidth' => 2,
        );
    }

    /**
     * Title and current price of an alert's product. The title falls back to
     * the post title and then to the unique id, because the product can be gone
     * from the post. Cached for the request: the same product is on many rows.
     *
     * @return array title (string), price (float|null), currency (string)
     */
    public static function productLine($unique_id, $module_id, $post_id): array
    {
        $key = $unique_id . '|' . $module_id . '|' . (int) $post_id;
        if (isset(self::$lines[$key]))
            return self::$lines[$key];

        try
        {
            $product = ContentManager::getProductbyUniqueId($unique_id, $module_id, (int) $post_id);
        }
        catch (\Throwable $e)
        {
            $product = null;
        }

        $title = is_array($product) ? trim(\wp_strip_all_tags((string) ($product['title'] ?? ''))) : '';
        if ($title === '')
            $title = trim((string) \get_the_title((int) $post_id));
        if ($title === '')
            $title = (string) $unique_id;

        $price = (is_array($product) && !empty($product['price'])) ? (float) $product['price'] : null;

        return self::$lines[$key] = array(
            'title' => $title,
            'price' => $price,
            'currency' => is_array($product) ? (string) ($product['currencyCode'] ?? '') : '',
        );
    }

    public static function money($price, string $currency): string
    {
        // With the currency known, the way the site shows prices: "$329.99".
        if ($currency !== '')
        {
            $formatted = (string) \ContentEgg\application\helpers\TemplateHelper::formatPriceCurrency((float) $price, $currency);
            if ($formatted !== '')
                return $formatted;
        }

        return \number_format_i18n((float) $price, 2) . ($currency !== '' ? ' ' . $currency : '');
    }

    private static function exportUrl(bool $active_only): string
    {
        $url = \admin_url('admin.php?page=content-egg-tools&action=subscribers-export' . ($active_only ? '&active_only=1' : ''));

        return \wp_nonce_url($url, 'cegg_subscribers-export');
    }

    // ===========
    // Actions
    // ===========

    /**
     * Row and bulk actions of the subscribers list. Runs on load-, so the
     * result can redirect and a reload does not repeat it.
     */
    public function handleActions(): void
    {
        if (!PriceAlertModel::schemaReady())
            return;

        $row_action = isset($_GET['cegg_pa']) ? \sanitize_key(\wp_unslash($_GET['cegg_pa'])) : '';
        $bulk_action = self::bulkAction();

        if ($row_action === '' && $bulk_action === '')
            return;

        if (!\current_user_can('manage_options'))
            \wp_die(\esc_html__('You do not have permission to do this.', 'content-egg'), '', array('response' => 403));

        if ($row_action !== '')
        {
            $id = isset($_GET['alert']) ? (int) $_GET['alert'] : 0;
            \check_admin_referer('cegg_pa_' . $row_action . '_' . $id);
            $action = $row_action;
            $ids = array($id);
        }
        else
        {
            \check_admin_referer('bulk-' . self::PLURAL);
            $action = $bulk_action;
            $ids = isset($_REQUEST['alert']) ? array_map('intval', (array) \wp_unslash($_REQUEST['alert'])) : array();
        }

        $done = $this->run($action, array_filter($ids));

        $back = ListTableNav::carryArgs($_REQUEST, array('status', 's', 'post_id', 'paged'));
        $back['tab'] = 'subscribers';
        if ($done !== null)
        {
            $back['cegg_pa_done'] = $action;
            $back['n'] = $done;
        }

        \wp_safe_redirect(\add_query_arg($back, \admin_url('admin.php?page=' . self::slug)));
        exit;
    }

    private static function bulkAction(): string
    {
        foreach (array('action', 'action2') as $key)
        {
            $value = isset($_REQUEST[$key]) ? \sanitize_key(\wp_unslash($_REQUEST[$key])) : '';
            if (in_array($value, array('delete', 'retry'), true))
                return $value;
        }

        return '';
    }

    /**
     * @return int|null rows changed; null for an action that does not exist
     */
    private function run(string $action, array $ids): ?int
    {
        $model = PriceAlertModel::model();

        if ($action === 'delete')
        {
            $n = 0;
            foreach ($ids as $id)
                $n += $model->delete($id) ? 1 : 0;

            return $n;
        }

        if ($action === 'retry')
        {
            $n = $model->retryFailed($ids, \current_time('mysql'));
            if ($n)
                PriceAlertQueue::ensureDrain();

            return $n;
        }

        if ($action === 'resend')
        {
            $n = 0;
            foreach ($ids as $id)
                $n += $this->resend($id) ? 1 : 0;

            return $n;
        }

        return null;
    }

    /**
     * The confirmation mail again, through the same path as the first one. The
     * rate limit that protects visitors from each other does not apply: this is
     * the owner's own click.
     */
    private function resend(int $id): bool
    {
        $alert = PriceAlertModel::model()->findByPk($id);
        if (!$alert || (int) $alert['status'] !== PriceAlertModel::STATUS_INACTIVE)
            return false;

        try
        {
            $product = ContentManager::getProductbyUniqueId($alert['unique_id'], $alert['module_id'], (int) $alert['post_id']);
            if (!$product)
                return false;

            return PriceAlert::getInstance()->resendActivationEmail($alert['email'], $product, $alert);
        }
        catch (\Throwable $e)
        {
            return false;
        }
    }

    private static function doneMessage(): string
    {
        if (empty($_GET['cegg_pa_done']))
            return '';

        $n = isset($_GET['n']) ? max(0, (int) $_GET['n']) : 0;

        switch (\sanitize_key(\wp_unslash($_GET['cegg_pa_done'])))
        {
            case 'delete':
                /* translators: %s = number of alerts */
                return sprintf(_n('%s alert deleted.', '%s alerts deleted.', $n, 'content-egg'), \number_format_i18n($n));
            case 'retry':
                /* translators: %s = number of alerts */
                return sprintf(_n('%s alert queued again.', '%s alerts queued again.', $n, 'content-egg'), \number_format_i18n($n));
            case 'resend':
                return $n ? __('Confirmation email sent.', 'content-egg') : __('Confirmation email not sent.', 'content-egg');
        }

        return '';
    }
}
