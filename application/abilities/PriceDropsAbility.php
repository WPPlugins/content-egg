<?php

namespace ContentEgg\application\abilities;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\pricedrops\PriceDropsQuery;

/**
 * PriceDropsAbility class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */

/**
 * Read-only: the list the Price drops block shows, for an agent. Thin: the
 * rule and the query are in PriceDropRule and PriceDropsQuery.
 */
final class PriceDropsAbility extends AbilityBase
{
    const DEFAULT_LIMIT = 20;
    const MAX_LIMIT = 48;

    public function name(): string
    {
        return 'content-egg/price-drops';
    }

    public function label(): string
    {
        return __('Price Drops', 'content-egg');
    }

    public function description(): string
    {
        return 'Lists products on this site that cost less than they usually do. Read-only; the same list as the '
            . 'Price drops block. The discount is counted against the usual price of the 90 days BEFORE the drop '
            . '(time-weighted median of in-stock days, hidden price errors left out), so a price that was high for a '
            . 'week is no deal and a drop that holds for weeks keeps its discount. One entry per product (the same '
            . 'EAN or the same offer counts once, the biggest discount wins), biggest discount first. Filters: '
            . 'dropped_within days (7, 14, 30, 60, 90), min_discount percent, sort (discount, newest, savings), '
            . 'post categories and tags (term ids), module ids. Each item has the product, its post (post_id, '
            . 'post_title, post_url), price, usual_price, discount_percent, saving, currency, drop_date, '
            . 'lowest_in_90 (true only with 90 days of history) and the shop url. Use it to pick what to write '
            . 'or feature, for example a weekly deals post; check one product with get-price-history.';
    }

    public function inputSchema(): array
    {
        return array(
            'type' => 'object',
            'default' => array(),
            'properties' => array(
                'limit' => array('type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'default' => self::DEFAULT_LIMIT),
                'dropped_within' => array('type' => 'integer', 'enum' => PriceDropsQuery::WITHIN, 'default' => 60, 'description' => 'Only drops that happened within this many days.'),
                'min_discount' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 95, 'default' => 5, 'description' => 'Smallest discount, in percent.'),
                'sort' => array('type' => 'string', 'enum' => PriceDropsQuery::SORTS, 'default' => 'discount'),
                'categories' => array('type' => 'array', 'items' => array('type' => 'integer'), 'description' => 'Post category term ids; subcategories are included.'),
                'tags' => array('type' => 'array', 'items' => array('type' => 'integer'), 'description' => 'Post tag term ids.'),
                'module_ids' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'Only these modules, e.g. Amazon.'),
                'exclude_module_ids' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'Leave these modules out.'),
            ),
            'additionalProperties' => false,
        );
    }

    public function outputSchema(): array
    {
        $num = array('type' => 'number');

        return array(
            'type' => 'object',
            'properties' => array(
                'count' => array('type' => 'integer'),
                'items' => array(
                    'type' => 'array',
                    'items' => array(
                        'type' => 'object',
                        'properties' => array(
                            'title' => array('type' => 'string'),
                            'post_id' => array('type' => 'integer'),
                            'post_title' => array('type' => 'string'),
                            'post_url' => array('type' => 'string'),
                            'unique_id' => array('type' => 'string'),
                            'module_id' => array('type' => 'string'),
                            'merchant' => array('type' => 'string'),
                            'price' => $num,
                            'usual_price' => $num,
                            'discount_percent' => array('type' => 'integer'),
                            'saving' => $num,
                            'currency' => array('type' => 'string'),
                            'drop_date' => array('type' => 'string', 'description' => 'Y-m-d, site time.'),
                            'lowest_in_90' => array('type' => 'boolean'),
                            'url' => array('type' => 'string', 'description' => 'The shop link.'),
                        ),
                    ),
                ),
            ),
        );
    }

    public function checkPermission($input = null): bool
    {
        return \current_user_can('edit_posts');
    }

    public function execute(array $input): array
    {
        $items = array();
        foreach (PriceDropsQuery::find(self::filters($input)) as $card)
        {
            $items[] = self::shape($card, (string) \get_the_title((int) $card['post_id']));
        }

        return array('count' => count($items), 'items' => $items);
    }

    /** The query filters for an input; the agent default is 20 cards, the block's is 8. */
    public static function filters(array $input): array
    {
        return array(
            'limit' => (int) ($input['limit'] ?? self::DEFAULT_LIMIT),
            'dropped_within' => (int) ($input['dropped_within'] ?? 60),
            'min_discount' => (int) ($input['min_discount'] ?? 5),
            'sort' => (string) ($input['sort'] ?? 'discount'),
            'categories' => (array) ($input['categories'] ?? array()),
            'tags' => (array) ($input['tags'] ?? array()),
            'include_module_ids' => (array) ($input['module_ids'] ?? array()),
            'exclude_module_ids' => (array) ($input['exclude_module_ids'] ?? array()),
        );
    }

    /** One card as the flat item an agent reads. Pure. */
    public static function shape(array $card, string $post_title): array
    {
        $item = $card['item'];
        $d = $card['drop'];

        return array(
            'title' => (string) ($item['title'] ?? ''),
            'post_id' => (int) $card['post_id'],
            'post_title' => $post_title,
            'post_url' => (string) $card['post_url'],
            'unique_id' => (string) ($item['unique_id'] ?? ''),
            'module_id' => (string) ($item['module_id'] ?? ''),
            'merchant' => (string) ($item['merchant'] ?? ($item['domain'] ?? '')),
            'price' => (float) $d['price'],
            'usual_price' => (float) $d['usual'],
            'discount_percent' => (int) $d['discount'],
            'saving' => (float) $d['saving'],
            'currency' => (string) $d['currency'],
            'drop_date' => (string) $d['drop_date'],
            'lowest_in_90' => (bool) $d['lowest_90'],
            'url' => (string) ($item['url'] ?? ''),
        );
    }
}
