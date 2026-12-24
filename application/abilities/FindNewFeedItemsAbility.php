<?php

namespace ContentEgg\application\abilities;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\feed\FeedNewItems;

/**
 * FindNewFeedItemsAbility class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */

/**
 * Read-only: what appeared in tracked feeds since a date, so the agent never
 * has to download and diff a feed. Thin: the query is in FeedNewItems.
 */
final class FindNewFeedItemsAbility extends AbilityBase
{
    public function name(): string
    {
        return 'content-egg/find-new-feed-items';
    }

    public function label(): string
    {
        return __('Find New Feed Items', 'content-egg');
    }

    public function description(): string
    {
        return 'Read-only. Lists products that first appeared in tracked feeds at or after "since" (at most '
            . FeedNewItems::MAX_DAYS . ' days back) and are still in the feed, newest first. Tracking is turned on per feed '
            . 'by the user in Content Egg > Product Import > New in feeds; you cannot turn it on, so when a feed is not '
            . 'tracked tell the user where to do it. Remember the time of this call and pass it as "since" next time. '
            . 'To link an item to a post, use content-egg/add-products-to-post with the keyword "id:<feed_id>" for its module. '
            . 'attached_to lists posts that already carry the item, matched by feed id only: a product the merchant '
            . 're-keyed can be on a post under its old id, so check by EAN with a search before attaching. '
            . 'notes reports feeds that changed their product IDs (those items are not listed) or that no feed is tracked.';
    }

    public function inputSchema(): array
    {
        return array(
            'type' => 'object',
            'default' => array(),
            'properties' => array(
                'since' => array(
                    'type' => 'string',
                    'description' => 'Date (2026-11-01, midnight site time) or datetime (2026-11-01T09:30:00Z). Clamped to ' . FeedNewItems::MAX_DAYS . ' days ago.',
                ),
                'module_id' => array(
                    'type' => 'string',
                    'description' => 'Only this feed module, e.g. "Feed__1". Default: all tracked feeds.',
                ),
                'search' => array(
                    'type' => 'string',
                    'description' => 'Matches title, brand, EAN or feed id.',
                ),
                'page' => array('type' => 'integer', 'minimum' => 1, 'default' => 1),
                'per_page' => array('type' => 'integer', 'minimum' => 1, 'maximum' => FeedNewItems::MAX_PER_PAGE, 'default' => FeedNewItems::DEFAULT_PER_PAGE),
            ),
            'required' => array('since'),
            'additionalProperties' => false,
        );
    }

    public function outputSchema(): array
    {
        return array(
            'type' => 'object',
            'properties' => array(
                'items' => array(
                    'type' => 'array',
                    'items' => array(
                        'type' => 'object',
                        'properties' => array(
                            'module_id' => array('type' => 'string'),
                            'feed_name' => array('type' => 'string'),
                            'feed_id' => array('type' => 'string', 'description' => 'Link with keyword "id:<feed_id>".'),
                            'title' => array('type' => 'string'),
                            'price' => array('type' => array('number', 'null')),
                            'currency' => array('type' => 'string'),
                            'in_stock' => array('type' => 'boolean'),
                            'ean' => array('type' => 'string'),
                            'brand' => array('type' => 'string'),
                            'category' => array('type' => 'string'),
                            'url' => array('type' => 'string', 'description' => 'The merchant\'s product page.'),
                            'first_seen_at' => array('type' => 'string', 'description' => 'ISO 8601, UTC.'),
                            'attached_to' => array('type' => 'array', 'items' => array('type' => 'integer'), 'description' => 'Post ids that already carry this item (at most 5).'),
                        ),
                    ),
                ),
                'total' => array('type' => 'integer'),
                'page' => array('type' => 'integer'),
                'per_page' => array('type' => 'integer'),
                'notes' => array('type' => 'array', 'items' => array('type' => 'string')),
            ),
        );
    }

    public function checkPermission($input = null): bool
    {
        return \current_user_can('edit_posts');
    }

    public function execute(array $input): array
    {
        try
        {
            return FeedNewItems::find($input);
        }
        catch (\InvalidArgumentException $e)
        {
            throw new AbilityInputException($e->getMessage());
        }
    }
}
