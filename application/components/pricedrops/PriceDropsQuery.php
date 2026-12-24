<?php

namespace ContentEgg\application\components\pricedrops;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\ContentManager;
use ContentEgg\application\components\ContentProduct;
use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\components\pricehistory\PriceSeries;
use ContentEgg\application\models\PriceDropModel;
use ContentEgg\application\components\pricehistory\TrackedItems;
use ContentEgg\application\models\PriceHistoryModel;

/**
 * PriceDropsQuery class file
 *
 * What the Price drops block, the shortcodes, the classic widget and the
 * agent ability show: the rows of the drops table that pass the filters, one
 * card per product, exactly `limit` cards when that many exist.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceDropsQuery
{
	const SORTS = array('discount', 'newest', 'savings');
	const WITHIN = array(7, 14, 30, 60, 90);
	// Cards one block may show. The old Price Movers shortcode had no cap and sites used 200.
	const MAX_LIMIT = 200;
	// Rows read per query: enough for MAX_LIMIT cards after duplicates and skips.
	const FETCH_CAP = 1500;
	const CACHE_SECONDS = 300;
	const CACHE_GROUP = 'cegg_price_drops';

	/**
	 * The filters a block, shortcode or ability may pass, brought to safe values.
	 *
	 * @param string[]|null $valid_modules Parser module ids; null asks ModuleManager.
	 */
	public static function normalize(array $a, ?array $valid_modules = null): array
	{
		$limit = isset($a['limit']) && is_numeric($a['limit']) ? (int) $a['limit'] : 8;

		$within = isset($a['dropped_within']) ? (int) $a['dropped_within'] : 0;
		if ($within <= 0)
		{
			$within = 60;
		}
		else
		{
			$allowed = array_values(array_filter(self::WITHIN, function ($w) use ($within) {
				return $w >= $within;
			}));
			$within = $allowed ? $allowed[0] : 90;
		}

		$min = isset($a['min_discount']) && is_numeric($a['min_discount']) ? (int) $a['min_discount'] : 5;
		$sort = isset($a['sort']) ? (string) $a['sort'] : 'discount';

		if ($valid_modules === null)
		{
			$valid_modules = ModuleManager::getInstance()->getParserModulesIdList(true, true);
		}

		return array(
			'limit' => max(1, min(self::MAX_LIMIT, $limit)),
			'dropped_within' => $within,
			'min_discount' => max(1, min(95, $min)),
			'sort' => in_array($sort, self::SORTS, true) ? $sort : 'discount',
			'categories' => self::ids($a['categories'] ?? array()),
			'tags' => self::ids($a['tags'] ?? array()),
			'include_module_ids' => array_values(array_intersect(self::words($a['include_module_ids'] ?? array()), $valid_modules)),
			'exclude_module_ids' => array_values(array_intersect(self::words($a['exclude_module_ids'] ?? array()), $valid_modules)),
			'chart' => self::flag($a['chart'] ?? false),
		);
	}

	/**
	 * The cards, best first. Each: item (the Content Egg item), post_id,
	 * post_url, drop (price, usual, discount, saving, drop_date, lowest_90,
	 * currency, range), spark (inline SVG, '' unless `chart`).
	 *
	 * $opts is for tests: today, cache (false), valid_modules, active (module
	 * ids), item (uid, mid, post_id => ?array), permalink (post_id => string),
	 * spark (row, item, today => string).
	 */
	public static function find(array $filters, array $opts = array()): array
	{
		$f = self::normalize($filters, $opts['valid_modules'] ?? null);
		$today = isset($opts['today']) ? (string) $opts['today'] : (string) \current_time('Y-m-d');

		$use_cache = ($opts['cache'] ?? true) !== false && function_exists('wp_cache_get');
		$cache_key = 'cegg_pd_' . md5(self::encode($f) . $today);
		if ($use_cache)
		{
			$hit = \wp_cache_get($cache_key, self::CACHE_GROUP);
			if (is_array($hit))
			{
				return $hit;
			}
		}

		// Read in SQL, not only checked per card: rows of a module that was switched
		// off must not take the places of the row limit.
		$active = isset($opts['active']) ? array_values((array) $opts['active']) : array_keys(ModuleManager::getInstance()->getAffiliateParsers(true, true));
		$active = TrackedItems::trackedModules($active);
		if (!$active)
		{
			return array();
		}

		$rows = self::rows($f, $today, $active);
		if (!$rows)
		{
			return array();
		}

		// One group per product: the same EAN, or the same offer. The best
		// discount of a group is tried first, the next one when it is skipped.
		$groups = array();
		foreach ($rows as $r)
		{
			$key = $r['ean'] !== '' ? 'e:' . $r['ean'] : 'o:' . $r['unique_id'] . '|' . $r['module_id'];
			$groups[$key][] = $r;
		}
		foreach ($groups as $key => $list)
		{
			usort($list, function ($a, $b) {
				return $b['discount'] <=> $a['discount'];
			});
			$groups[$key] = $list;
		}
		uasort($groups, function ($a, $b) use ($f) {
			return self::compare($a[0], $b[0], $f['sort']);
		});

		$cards = array();
		foreach ($groups as $list)
		{
			foreach ($list as $row)
			{
				$card = self::card($row, $active, $opts);
				if ($card !== null)
				{
					$cards[] = $card;
					break;
				}
			}
			if (count($cards) >= $f['limit'])
			{
				break;
			}
		}

		usort($cards, function ($a, $b) use ($f) {
			return self::compare($a['row'], $b['row'], $f['sort']);
		});

		foreach ($cards as $i => $c)
		{
			$spark = '';
			if ($f['chart'])
			{
				$spark = isset($opts['spark'])
					? (string) call_user_func($opts['spark'], $c['row'], $c['item'], $today)
					: self::buildSpark($c['row'], $c['item'], $today);
			}
			$cards[$i] = array('item' => $c['item'], 'post_id' => $c['post_id'], 'post_url' => $c['post_url'], 'drop' => $c['drop'], 'spark' => $spark);
		}

		if ($use_cache)
		{
			\wp_cache_set($cache_key, $cards, self::CACHE_GROUP, self::CACHE_SECONDS);
		}

		return $cards;
	}

	/**
	 * What templates read: the item with `_price_drop` (the new fields) and
	 * `_price_movers` (the fields the old Price Movers templates and custom
	 * templates read: price_old is the usual price, the dates are the drop date).
	 *
	 * @return array[] items
	 */
	public static function toItems(array $cards): array
	{
		$items = array();
		foreach ($cards as $c)
		{
			$d = $c['drop'];
			$when = (int) strtotime($d['drop_date'] . ' UTC');
			$item = $c['item'];
			$item['_price_drop'] = array(
				'price' => $d['price'], 'usual' => $d['usual'], 'discount' => $d['discount'], 'saving' => $d['saving'],
				'drop_date' => $d['drop_date'], 'lowest_90' => $d['lowest_90'], 'currency' => $d['currency'], 'range' => $d['range'],
				'post_id' => $c['post_id'], 'post_url' => $c['post_url'], 'spark' => $c['spark'],
			);
			$item['_price_movers'] = array(
				'unique_id' => $item['unique_id'] ?? '', 'module_id' => $item['module_id'] ?? '', 'post_id' => $c['post_id'],
				'price' => $d['price'], 'price_old' => $d['usual'],
				'discount_percent' => $d['discount'], 'discount_value' => $d['saving'],
				'price_old_date' => $when, 'create_date' => $when,
			);
			$items[] = $item;
		}

		return $items;
	}

	/** Rows passing the filters, in the chosen order, typed. */
	private static function rows(array $f, string $today, array $active): array
	{
		$types = PriceDropModel::postTypes();
		if (!$types)
		{
			return array();
		}

		$model = PriceDropModel::model();
		$db = $model->getDb();
		$params = array();

		$sql = 'SELECT d.* FROM ' . $model->tableName() . ' d INNER JOIN ' . $db->posts . ' po ON po.ID = d.post_id'
			. " WHERE po.post_status = 'publish' AND po.post_type IN (" . implode(', ', array_fill(0, count($types), '%s')) . ')';
		$params = array_merge($params, $types);

		$sql .= ' AND d.drop_date >= %s AND d.discount >= %d AND (d.discount < ' . PriceDropRule::GLITCH_PCT . ' OR d.confirmed = 1)';
		$params[] = gmdate('Y-m-d', (int) strtotime($today . ' UTC') - $f['dropped_within'] * 86400);
		$params[] = $f['min_discount'];

		foreach (array('category' => $f['categories'], 'post_tag' => $f['tags']) as $taxonomy => $ids)
		{
			if (!$ids)
			{
				continue;
			}
			if ($taxonomy === 'category')
			{
				$ids = self::withChildren($ids);
			}
			$sql .= ' AND EXISTS (SELECT 1 FROM ' . $db->term_relationships . ' tr INNER JOIN ' . $db->term_taxonomy . ' tt ON tt.term_taxonomy_id = tr.term_taxonomy_id'
				. " WHERE tr.object_id = po.ID AND tt.taxonomy = '" . $taxonomy . "' AND tt.term_id IN (" . implode(', ', array_fill(0, count($ids), '%d')) . '))';
			$params = array_merge($params, $ids);
		}

		$sql .= ' AND d.module_id IN (' . implode(', ', array_fill(0, count($active), '%s')) . ')';
		$params = array_merge($params, $active);

		if ($f['include_module_ids'])
		{
			$sql .= ' AND d.module_id IN (' . implode(', ', array_fill(0, count($f['include_module_ids']), '%s')) . ')';
			$params = array_merge($params, $f['include_module_ids']);
		}
		if ($f['exclude_module_ids'])
		{
			$sql .= ' AND d.module_id NOT IN (' . implode(', ', array_fill(0, count($f['exclude_module_ids']), '%s')) . ')';
			$params = array_merge($params, $f['exclude_module_ids']);
		}

		$order = array(
			'discount' => 'd.discount DESC, d.drop_date DESC, d.id DESC',
			'newest' => 'd.drop_date DESC, d.discount DESC, d.id DESC',
			'savings' => 'd.saving_usd DESC, d.discount DESC, d.id DESC',
		);
		$sql .= ' ORDER BY ' . $order[$f['sort']] . ' LIMIT ' . self::FETCH_CAP;

		$rows = (array) $db->get_results($db->prepare($sql, $params), \ARRAY_A);

		return array_map(function ($r) {
			return array(
				'id' => (int) $r['id'],
				'unique_id' => (string) $r['unique_id'],
				'module_id' => (string) $r['module_id'],
				'post_id' => (int) $r['post_id'],
				'price' => (float) $r['price'],
				'usual' => (float) $r['usual'],
				'currency_code' => (string) ($r['currency_code'] ?? ''),
				'discount' => (int) $r['discount'],
				'saving_usd' => (float) $r['saving_usd'],
				'drop_date' => (string) $r['drop_date'],
				'lowest_90' => !empty($r['lowest_90']),
				'ean' => (string) ($r['ean'] ?? ''),
				'range' => json_decode((string) ($r['range_json'] ?? ''), true) ?: array(),
			);
		}, $rows);
	}

	private static function card(array $row, array $active, array $opts): ?array
	{
		if (!in_array($row['module_id'], $active, true))
		{
			return null;
		}

		$item = isset($opts['item'])
			? call_user_func($opts['item'], $row['unique_id'], $row['module_id'], $row['post_id'])
			: ContentManager::getProductbyUniqueId($row['unique_id'], $row['module_id'], $row['post_id']);
		if (!is_array($item))
		{
			return null;
		}
		// Not buyable now: not a deal, whatever the "out of stock" setting says.
		if (isset($item['stock_status']) && (int) $item['stock_status'] === ContentProduct::STOCK_STATUS_OUT_OF_STOCK)
		{
			return null;
		}

		$url = isset($opts['permalink']) ? call_user_func($opts['permalink'], $row['post_id']) : \get_permalink($row['post_id']);

		return array(
			'row' => $row,
			'item' => $item,
			'post_id' => $row['post_id'],
			'post_url' => $url ? (string) $url : '',
			'drop' => array(
				'price' => $row['price'],
				'usual' => $row['usual'],
				'discount' => $row['discount'],
				'saving' => round($row['usual'] - $row['price'], 2),
				'drop_date' => $row['drop_date'],
				'lowest_90' => $row['lowest_90'],
				'currency' => $row['currency_code'] !== '' ? $row['currency_code'] : strtoupper((string) ($item['currencyCode'] ?? '')),
				'range' => $row['range'],
			),
		);
	}

	private static function buildSpark(array $row, array $item, string $today): string
	{
		$from = PriceDropSpark::window($row['drop_date'], $today);
		$currency = strtoupper((string) ($item['currencyCode'] ?? $row['currency_code']));
		$points = PriceHistoryModel::model()->points($row['unique_id'], $row['module_id'], $from);
		$series = PriceSeries::daily($points, $from, $today, PriceDropIndex::converter($currency));

		return PriceDropSpark::svg($series, $row['usual'], $from, $today);
	}

	private static function compare(array $a, array $b, string $sort): int
	{
		$keys = array(
			'discount' => array('discount', 'drop_date', 'id'),
			'newest' => array('drop_date', 'discount', 'id'),
			'savings' => array('saving_usd', 'discount', 'id'),
		);
		foreach ($keys[$sort] as $k)
		{
			if ($a[$k] != $b[$k])
			{
				return $b[$k] <=> $a[$k];
			}
		}

		return 0;
	}

	/** A category and its subcategories, so a rubric page shows its sub-rubrics too. */
	private static function withChildren(array $ids): array
	{
		if (!function_exists('get_term_children'))
		{
			return $ids;
		}
		$all = $ids;
		foreach ($ids as $id)
		{
			$children = \get_term_children($id, 'category');
			if (is_array($children))
			{
				$all = array_merge($all, array_map('intval', $children));
			}
		}

		return array_values(array_unique($all));
	}

	private static function ids($v): array
	{
		$list = is_array($v) ? $v : explode(',', (string) $v);

		return array_values(array_unique(array_filter(array_map('intval', array_filter($list, 'is_numeric')))));
	}

	private static function words($v): array
	{
		$list = is_array($v) ? $v : explode(',', (string) $v);
		$list = array_map(function ($w) {
			return trim((string) $w);
		}, $list);

		return array_values(array_unique(array_filter($list, 'strlen')));
	}

	private static function encode($data): string
	{
		return function_exists('wp_json_encode') ? (string) \wp_json_encode($data) : (string) json_encode($data);
	}

	private static function flag($v): bool
	{
		return $v === true || in_array(strtolower(trim((string) $v)), array('1', 'true', 'yes', 'on'), true);
	}
}

