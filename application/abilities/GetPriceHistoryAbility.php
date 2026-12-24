<?php

namespace ContentEgg\application\abilities;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\ContentManager;
use ContentEgg\application\components\pricehistory\PriceHistoryService;
use ContentEgg\application\models\PriceHistoryModel;

/**
 * GetPriceHistoryAbility class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */

/**
 * Read-only: what the Price History block draws, as data. Thin: the numbers
 * come from PriceHistoryService::forItems().
 */
final class GetPriceHistoryAbility extends AbilityBase
{
    const DAYS = array(30, 90, 180, 365);

    public function name(): string
    {
        return 'content-egg/get-price-history';
    }

    public function label(): string
    {
        return __('Get Price History', 'content-egg');
    }

    public function description(): string
    {
        return 'Reads the stored price history of a post\'s products. Read-only; the numbers the Price History '
            . 'block draws: the best price over time (best), a line per shop (offers), the highest, lowest and '
            . 'current price for each period (stats; 30, 90, 180 or 365 days, as far back as there is history), the '
            . 'usual price range (usual_range), a verdict (low, typical or high against the usual price, with the '
            . 'percentage) and how many points were hidden as price errors (hidden_points). Pass post_id; add '
            . 'unique_id and module_id together for one offer. All prices are in one currency (the first offer\'s). '
            . 'has_history is false when no product of the post has a price saved on an earlier day. Use it before '
            . 'writing "is it a good time to buy" copy: quote these numbers, never invent a trend.';
    }

    public function inputSchema(): array
    {
        return array(
            'type' => 'object',
            'properties' => array(
                'post_id' => array('type' => 'integer', 'description' => 'The post whose products to read.'),
                'unique_id' => array('type' => 'string', 'description' => 'With module_id: only this offer.'),
                'module_id' => array('type' => 'string', 'description' => 'With unique_id: only this offer.'),
                'days' => array('type' => 'integer', 'enum' => self::DAYS, 'default' => 365, 'description' => 'How far back to read.'),
            ),
            'required' => array('post_id'),
            'additionalProperties' => false,
        );
    }

    public function outputSchema(): array
    {
        $point = array('type' => 'object', 'properties' => array('price' => array('type' => 'number'), 'date' => array('type' => 'string')));

        return array(
            'type' => 'object',
            'properties' => array(
                'post_id' => array('type' => 'integer'),
                'has_history' => array('type' => 'boolean'),
                'currency' => array('type' => 'string'),
                'first_date' => array('type' => 'string', 'description' => 'Y-m-d of the first price saved.'),
                'periods' => array('type' => 'array', 'items' => array('type' => 'integer')),
                'best' => array('type' => 'array', 'description' => 'The lowest in-stock price among the offers on each day it changes: d (Y-m-d), p (price, null = sold out everywhere), m (the shop).', 'items' => array('type' => 'object', 'properties' => array('d' => array('type' => 'string'), 'p' => array('type' => array('number', 'null')), 'm' => array('type' => array('string', 'null'))))),
                'offers' => array('type' => 'array', 'items' => array('type' => 'object', 'properties' => array('label' => array('type' => 'string'), 'unique_id' => array('type' => 'string'), 'module_id' => array('type' => 'string'), 'series' => array('type' => 'array', 'items' => array('type' => 'object', 'properties' => array('d' => array('type' => 'string'), 'p' => array('type' => array('number', 'null')))))))),
                'stats' => array('type' => 'object', 'description' => 'Per period (the keys of "periods"): lowest and highest {price, date}, current, first_date.', 'additionalProperties' => array('type' => 'object', 'properties' => array('lowest' => array('type' => array('object', 'null'), 'properties' => $point['properties']), 'highest' => array('type' => array('object', 'null'), 'properties' => $point['properties']), 'current' => array('type' => array('number', 'null')), 'first_date' => array('type' => array('string', 'null'))))),
                'usual_range' => array('type' => array('object', 'null'), 'description' => 'p25, p50 (the usual price), p75, low, high of the last 90 days; null with under 30 days of history.', 'properties' => array('p25' => array('type' => 'number'), 'p50' => array('type' => 'number'), 'p75' => array('type' => 'number'), 'low' => array('type' => 'number'), 'high' => array('type' => 'number'))),
                'verdict' => array('type' => array('object', 'null'), 'properties' => array('level' => array('type' => 'string', 'enum' => array('low', 'typical', 'high')), 'pct' => array('type' => 'integer', 'description' => 'Signed percent against the usual price.'))),
                'hidden_points' => array('type' => 'integer', 'description' => 'Price points hidden as errors, by the plugin or by the owner.'),
            ),
        );
    }

    public function checkPermission($input = null): bool
    {
        return PostScope::canEditPost($input);
    }

    public function execute(array $input): array
    {
        $post = PostScope::requirePost($input);
        $post_id = (int) $post->ID;

        $by_module = array();
        foreach (PostScope::attachedModuleIds($post_id) as $module_id)
        {
            $by_module[$module_id] = (array) ContentManager::getData($post_id, $module_id);
        }

        $items = self::selection($input, $by_module);
        $days = in_array((int) ($input['days'] ?? 365), self::DAYS, true) ? (int) ($input['days'] ?? 365) : 365;
        $history = $items ? PriceHistoryService::forItems($items, array('days' => $days)) : null;

        $hidden = 0;
        if ($history)
        {
            $model = PriceHistoryModel::model();
            foreach ($history['offers'] as $offer)
            {
                $hidden += $model->hiddenCount($offer['unique_id'], $offer['module_id']);
            }
        }

        return self::shape($post_id, $history, $hidden);
    }

    /**
     * The items to read: every product of the post, or the one offer named by
     * unique_id + module_id. Pure.
     *
     * @param array $by_module module_id => items of that module on the post
     * @return array[] items, each with unique_id and module_id
     */
    public static function selection(array $input, array $by_module): array
    {
        $uid = trim((string) ($input['unique_id'] ?? ''));
        $mid = trim((string) ($input['module_id'] ?? ''));
        if (($uid === '') !== ($mid === ''))
        {
            throw new AbilityInputException('Pass unique_id and module_id together, or neither.');
        }

        $all = array();
        foreach ($by_module as $module_id => $data)
        {
            foreach ((array) $data as $item)
            {
                if (!empty($item['unique_id']))
                {
                    $item['module_id'] = (string) ($item['module_id'] ?? $module_id);
                    $all[] = $item;
                }
            }
        }

        if ($uid === '')
        {
            return $all;
        }

        foreach ($all as $item)
        {
            if ((string) $item['unique_id'] === $uid && (string) $item['module_id'] === $mid)
            {
                return array($item);
            }
        }

        $held = array_map(function ($i) {
            return $i['module_id'] . ':' . $i['unique_id'];
        }, $all);
        throw new AbilityInputException("The post has no offer {$mid}:{$uid}. It holds: " . ($held ? implode(', ', array_slice($held, 0, 30)) : '(none)') . '.');
    }

    /** PriceHistoryService output as the ability returns it. Pure. */
    public static function shape(int $post_id, ?array $history, int $hidden): array
    {
        if (!$history)
        {
            return array('post_id' => $post_id, 'has_history' => false);
        }

        return array(
            'post_id' => $post_id,
            'has_history' => true,
            'currency' => (string) $history['currency'],
            'first_date' => (string) $history['first_date'],
            'periods' => array_values($history['periods']),
            'best' => $history['best'],
            'offers' => $history['offers'],
            'stats' => $history['stats'],
            'usual_range' => $history['typical'],
            'verdict' => $history['verdict'],
            'hidden_points' => $hidden,
        );
    }
}
