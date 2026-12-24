<?php

namespace ContentEgg\application\components\feed;

defined('\ABSPATH') || exit;

/**
 * FeedNewItemsNotifier class file
 *
 * One site-wide setting, off by default: email the site admin about products
 * New in feeds finds, either right after the sync that found them or once a
 * day as a digest across every tracked feed.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
final class FeedNewItemsNotifier
{
    const OPTION = 'cegg_feed_new_items_notify';
    const DIGEST_SENT_OPTION = 'cegg_feed_new_items_digest_sent_at';

    const MODE_OFF = 'off';
    const MODE_IMMEDIATE = 'immediate';
    const MODE_DAILY = 'daily';

    /** Example products shown per feed; the headline count is always the true total. */
    const EXAMPLES = 5;

    public static function initAction(): void
    {
        \add_action('cegg_feed_new_items_found', array(__CLASS__, 'onNewItems'), 10, 3);
    }

    public static function isValidMode(string $mode): bool
    {
        return in_array($mode, array(self::MODE_OFF, self::MODE_IMMEDIATE, self::MODE_DAILY), true);
    }

    public static function mode(): string
    {
        $mode = (string) \get_option(self::OPTION, self::MODE_OFF);

        return self::isValidMode($mode) ? $mode : self::MODE_OFF;
    }

    public static function setMode(string $mode): void
    {
        if (!self::isValidMode($mode))
            throw new \InvalidArgumentException('Unknown notification mode: ' . $mode);

        \update_option(self::OPTION, $mode);
    }

    /**
     * Hooked on cegg_feed_new_items_found, fired once per sync that added
     * items to a tracked feed. A no-op unless the mode is "immediate".
     */
    public static function onNewItems(string $module_id, int $new_count, int $now_ts): void
    {
        if (self::mode() !== self::MODE_IMMEDIATE || $new_count < 1)
            return;

        $module = \ContentEgg\application\components\ModuleManager::factory($module_id);

        $result = FeedNewItems::find(array(
            'since'     => \gmdate('Y-m-d\TH:i:s\Z', $now_ts),
            'module_id' => $module_id,
            'per_page'  => self::EXAMPLES,
        ));

        if ($result['total'] < 1)
            return;

        self::send(
            self::immediateSubject($module->getName()),
            self::immediateBody($module->getName(), $result['total'], $result['items'], self::adminUrl())
        );
    }

    /**
     * Hooked into the daily maintenance cron. A no-op unless the mode is
     * "daily". The watermark always advances to now, sent or not: a mail
     * failure costs one digest, never a pile-up of the same items.
     */
    public static function sendDailyDigest(): void
    {
        if (self::mode() !== self::MODE_DAILY)
            return;

        $since = (int) \get_option(self::DIGEST_SENT_OPTION) ?: (time() - \DAY_IN_SECONDS);
        $since_arg = \gmdate('Y-m-d\TH:i:s\Z', $since);

        // Per feed, not one combined query: a feed's true total must survive
        // even when another tracked feed alone outgrows the example page.
        $groups = array();
        foreach (FeedNewItems::trackedModules() as $module_id => $module)
        {
            $result = FeedNewItems::find(array('since' => $since_arg, 'module_id' => $module_id, 'per_page' => self::EXAMPLES));
            if ($result['total'] > 0)
                $groups[$module_id] = array('name' => $module->getName(), 'total' => $result['total'], 'items' => $result['items']);
        }

        \update_option(self::DIGEST_SENT_OPTION, time());

        if (!$groups)
            return;

        self::send(self::digestSubject($groups), self::digestBody($groups, self::adminUrl()));
    }

    public static function immediateSubject(string $feed_name): string
    {
        return sprintf('[Content Egg] New products in %s', $feed_name);
    }

    /**
     * @param int $total The true count; $items holds only a few examples.
     */
    public static function immediateBody(string $feed_name, int $total, array $items, string $admin_url): string
    {
        $lines = array('<p>' . sprintf(
            /* translators: 1: number of products, 2: feed name */
            \esc_html(_n('%1$d new product in %2$s:', '%1$d new products in %2$s:', $total, 'content-egg')),
            $total,
            \esc_html($feed_name)
        ) . '</p>');

        $lines[] = self::itemsList($items, $total);
        $lines[] = self::footer($admin_url);

        return implode("\n", $lines);
    }

    /**
     * @param array<string, array{name: string, total: int, items: array}> $groups module_id => feed name, true total, example items
     */
    public static function digestSubject(array $groups): string
    {
        $total = array_sum(array_map(fn($g) => $g['total'], $groups));

        if (count($groups) === 1)
        {
            $name = reset($groups)['name'];
            return sprintf('[Content Egg] New products: %d in %s', $total, $name);
        }

        return sprintf('[Content Egg] New products: %d in %d feeds', $total, count($groups));
    }

    /**
     * @param array<string, array{name: string, total: int, items: array}> $groups module_id => feed name, true total, example items
     */
    public static function digestBody(array $groups, string $admin_url): string
    {
        $lines = array('<p>' . \esc_html__('New products since yesterday\'s digest:', 'content-egg') . '</p>');

        foreach ($groups as $group)
        {
            $lines[] = '<p><strong>' . \esc_html($group['name']) . '</strong> (' . (int) $group['total'] . ')</p>';
            $lines[] = self::itemsList($group['items'], $group['total']);
        }

        $lines[] = self::footer($admin_url);

        return implode("\n", $lines);
    }

    /**
     * The example items, plus one line for the rest when the true total runs
     * past them.
     */
    private static function itemsList(array $items, int $total): string
    {
        $rows = array();
        foreach ($items as $item)
        {
            $price = $item['price'] !== null ? number_format((float) $item['price'], 2) . ' ' . $item['currency'] : '';
            $rows[] = '<li>' . \esc_html($item['title']) . ($price !== '' ? ' — ' . \esc_html($price) : '') . '</li>';
        }

        $hidden = $total - count($items);
        if ($hidden > 0)
            $rows[] = '<li>' . sprintf(\esc_html__('+ %d more', 'content-egg'), $hidden) . '</li>';

        return '<ul>' . implode('', $rows) . '</ul>';
    }

    private static function footer(string $admin_url): string
    {
        return '<p><a href="' . \esc_url($admin_url) . '">' . \esc_html__('View in Content Egg', 'content-egg') . '</a></p>';
    }

    private static function adminUrl(): string
    {
        return \admin_url('admin.php?page=content-egg-product-import&tab=new-in-feeds');
    }

    private static function send(string $subject, string $body): void
    {
        $to = (string) \get_option('admin_email', '');
        if ($to === '' || !\is_email($to))
            return;

        $ctype = function () { return 'text/html'; };
        \add_filter('wp_mail_content_type', $ctype);
        try
        {
            \wp_mail($to, $subject, $body);
        }
        catch (\Throwable $e)
        {
            // best effort: never let a mail failure surface in cron or on a sync
        }
        finally
        {
            \remove_filter('wp_mail_content_type', $ctype);
        }
    }
}
