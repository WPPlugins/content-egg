<?php

namespace ContentEgg\application\admin\import;

use ContentEgg\application\admin\AdminNotice;
use ContentEgg\application\admin\PluginAdmin;
use ContentEgg\application\components\feed\FeedNewItems;
use ContentEgg\application\components\feed\FeedNewItemsNotifier;
use ContentEgg\application\components\feed\FeedTracking;
use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\helpers\AdminHelper;
use ContentEgg\application\helpers\TextHelper;

defined('ABSPATH') || exit;

/**
 * NewInFeedsTab class file
 *
 * Products that appeared in tracked feeds, plus the per-feed switch that
 * turns tracking on. The same list is what content-egg/find-new-feed-items
 * gives the agent.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class NewInFeedsTab extends AbstractTab
{
    const PERIODS = [1, 7, 30, 90];

    public function __construct()
    {
        parent::__construct('new-in-feeds', __('New in feeds', 'content-egg'));
    }

    public function enqueueAssets(): void
    {
        wp_enqueue_style('cegg-bootstrap5-full');
    }

    public function render(): void
    {
        if (
            'POST' === $_SERVER['REQUEST_METHOD']
            && isset($_POST['cegg_feed_tracking_nonce'])
            && wp_verify_nonce($_POST['cegg_feed_tracking_nonce'], 'cegg_feed_tracking')
        )
        {
            $this->handleTracking();
        }

        $feed_modules = ModuleManager::getInstance()->getActiveFeedModules();
        $tracked      = FeedNewItems::trackedModules();

        list($filter_feed, $period, $search) = self::filters($tracked);
        $paged = max(1, absint($_GET['paged'] ?? 1));

        $result = FeedNewItems::find([
            'since'     => self::since($period),
            'module_id' => $filter_feed,
            'search'    => $search,
            'page'      => $paged,
            'per_page'  => FeedNewItems::DEFAULT_PER_PAGE,
        ]);

        $autoimport_on = [];
        foreach (array_keys($feed_modules) as $module_id)
        {
            $autoimport_on[$module_id] = FeedAutoImportSettings::get((string) $module_id) !== null;
        }

        $notify_mode = FeedNewItemsNotifier::mode();

        PluginAdmin::getInstance()->render(
            'new_in_feeds',
            compact('feed_modules', 'tracked', 'filter_feed', 'period', 'search', 'paged', 'result', 'autoimport_on', 'notify_mode')
        );
    }

    /**
     * Runs on the page's load- hook, before any output: streams the current
     * selection as CSV and exits.
     */
    public static function maybeExport(): void
    {
        if (sanitize_key($_GET['tab'] ?? '') !== 'new-in-feeds' || ($_GET['export'] ?? '') !== 'csv')
        {
            return;
        }

        check_admin_referer('cegg_new_in_feeds_export');

        list($filter_feed, $period, $search) = self::filters(FeedNewItems::trackedModules());
        $args = [
            'since'     => self::since($period),
            'module_id' => $filter_feed,
            'search'    => $search,
            'per_page'  => FeedNewItems::MAX_PER_PAGE,
        ];
        $tz = wp_timezone();

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="new-in-feeds-' . wp_date('Y-m-d') . '.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, FeedNewItems::csvHeader(), ',', '"', '\\');

        for ($page = 1;; $page++)
        {
            $result = FeedNewItems::find($args + ['page' => $page]);
            foreach ($result['items'] as $item)
            {
                fputcsv($out, FeedNewItems::csvRow($item, $tz), ',', '"', '\\');
            }

            if (!$result['items'] || $page * $result['per_page'] >= $result['total'])
            {
                break;
            }
        }

        fclose($out);
        exit;
    }

    /**
     * Feed, period and search from the query string, each reset to its
     * default when not valid.
     */
    private static function filters(array $tracked): array
    {
        $filter_feed = TextHelper::clearId(wp_unslash($_GET['feed'] ?? ''));
        if (!isset($tracked[$filter_feed]))
        {
            $filter_feed = '';
        }
        $period = absint($_GET['period'] ?? 7);
        if (!in_array($period, self::PERIODS, true))
        {
            $period = 7;
        }
        $search = sanitize_text_field(wp_unslash($_GET['s'] ?? ''));

        return [$filter_feed, $period, $search];
    }

    private static function since(int $period): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', time() - $period * DAY_IN_SECONDS);
    }

    private function handleTracking(): void
    {
        if (! current_user_can('manage_options'))
        {
            wp_die('You are not allowed to change feed tracking.');
        }

        $redirect_url = admin_url('admin.php?page=content-egg-product-import&tab=new-in-feeds');

        try
        {
            if (isset($_POST['notify_mode']))
            {
                FeedNewItemsNotifier::setMode(sanitize_key(wp_unslash($_POST['notify_mode'])));
                $notice = 'feed_notify_saved';
            }
            elseif (isset($_POST['tracking_disable']))
            {
                FeedTracking::disable(TextHelper::clearId(wp_unslash($_POST['tracking_disable'])));
                $notice = 'feed_tracking_disabled';
            }
            else
            {
                FeedTracking::enable(TextHelper::clearId(wp_unslash($_POST['tracking_enable'] ?? '')));
                $notice = 'feed_tracking_enabled';
            }
            $level = 'success';
        }
        catch (\InvalidArgumentException $e)
        {
            $notice = 'feed_notify_failed';
            $level  = 'error';
        }
        catch (\RuntimeException $e)
        {
            $notice = 'feed_tracking_failed';
            $level  = 'error';
        }

        AdminHelper::redirect(AdminNotice::add2Url($redirect_url, $notice, $level));
    }
}
