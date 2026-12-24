<?php

namespace ContentEgg\application\components\pricedrops;

defined('\ABSPATH') || exit;

use ContentEgg\application\admin\GeneralConfig;
use ContentEgg\application\components\ContentManager;
use ContentEgg\application\components\ContentProduct;
use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\components\pricehistory\TrackedItems;
use ContentEgg\application\models\PriceHistoryModel;

/**
 * LegacyMovers class file
 *
 * The old Price Movers list, kept for the one thing the new Price drops query
 * does not do: direction=increases. It is the old query and the old item loop,
 * unchanged, so a site that shows price increases sees no difference.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class LegacyMovers
{
	/**
	 * $a: limit, last_update, drop_type, direction, include_module_ids,
	 * exclude_module_ids. $opts is for tests: active (module ids), item
	 * (uid, mid, post_id => ?array).
	 *
	 * @return array[] items, each with `_price_movers`
	 */
	public static function items(array $a, array $opts = array()): array
	{
		$limit = isset($a['limit']) && (int) $a['limit'] > 0 ? min(30, (int) $a['limit']) : 5;
		$instance = array(
			'limit' => $limit,
			'last_update' => isset($a['last_update']) && (int) $a['last_update'] > 0 ? (int) $a['last_update'] : 7,
			'drop_type' => (($a['drop_type'] ?? '') === 'relative') ? 'relative' : 'absolute',
			'direction' => ($a['direction'] ?? 'drops') === 'increases' ? 'increases' : 'drops',
			'include_module_ids' => $a['include_module_ids'] ?? '',
			'exclude_module_ids' => $a['exclude_module_ids'] ?? '',
		);

		$products = PriceHistoryModel::model()->getPriceMovers($instance, true);
		$active = isset($opts['active']) ? (array) $opts['active'] : array_keys(ModuleManager::getInstance()->getAffiliateParsers(true, true));
		$active = TrackedItems::trackedModules($active);
		$outofstock_product = GeneralConfig::getInstance()->option('outofstock_product');

		$items = array();
		foreach ($products as $product)
		{
			if (!in_array($product['module_id'], $active))
			{
				continue;
			}

			$item = isset($opts['item'])
				? call_user_func($opts['item'], $product['unique_id'], $product['module_id'], $product['post_id'])
				: ContentManager::getProductbyUniqueId($product['unique_id'], $product['module_id'], $product['post_id'], $instance);
			if (!$item)
			{
				continue;
			}

			if ($outofstock_product == 'hide_product' && isset($item['stock_status']) && $item['stock_status'] == ContentProduct::STOCK_STATUS_OUT_OF_STOCK)
			{
				continue;
			}

			$product['discount_percent'] = ceil(100 - ($product['price'] * 100) / $product['price_old']);
			$product['discount_value'] = $product['price_old'] - $product['price'];
			$product['create_date'] = strtotime($product['create_date']);
			$product['price_old_date'] = strtotime($product['price_old_date']);
			$item['_price_movers'] = $product;
			$items[] = $item;

			if (count($items) >= $limit)
			{
				break;
			}
		}

		return $items;
	}
}
