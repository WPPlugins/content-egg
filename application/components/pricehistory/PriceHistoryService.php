<?php

namespace ContentEgg\application\components\pricehistory;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\OfferCondition;
use ContentEgg\application\helpers\CurrencyHelper;
use ContentEgg\application\helpers\TemplateHelper;
use ContentEgg\application\models\PriceHistoryModel;

/**
 * PriceHistoryService class file
 *
 * The one reader of the price history. The block, the alert form, the emails
 * and Deals all take their numbers from here, so they agree.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceHistoryService
{
	/** The periods a visitor can pick, in days. */
	const PERIODS = array(30, 90, 180, 365);
	const DEFAULT_DAYS = 365;

	/**
	 * The payload for a set of offers, or null when there is nothing worth
	 * drawing (fewer than two days of history).
	 *
	 * $opts: currency (display currency, '' = the first offer's), days
	 * (default 365). For tests: today (Y-m-d), convert (price, from, to),
	 * label (item), current (in-stock items => the offer to show as current).
	 *
	 * @return array|null currency, today, first_date, best (d, p, m), offers
	 *                    (label, unique_id, module_id, series), periods, stats
	 *                    (period => PriceStats::period), typical, verdict,
	 *                    current_item
	 */
	public static function forItems(array $items, array $opts = array()): ?array
	{
		// A module the owner stopped tracking (e.g. Amazon) is never shown.
		$items = array_values(TrackedItems::withoutExcluded($items));
		if (!$items)
		{
			return null;
		}

		$today = isset($opts['today']) ? (string) $opts['today'] : (string) \current_time('Y-m-d');
		$days = isset($opts['days']) ? max(1, (int) $opts['days']) : self::DEFAULT_DAYS;
		$from = self::addDays($today, -$days);
		$currency = !empty($opts['currency']) ? strtoupper((string) $opts['currency']) : ($items ? strtoupper((string) ($items[0]['currencyCode'] ?? '')) : '');

		$convert = isset($opts['convert']) ? $opts['convert'] : array(CurrencyHelper::class, 'convertCurrency');
		$to_display = function ($price, $source) use ($convert, $currency) {
			return ($source && $currency && $source !== $currency) ? (float) call_user_func($convert, $price, $source, $currency) : $price;
		};

		$model = PriceHistoryModel::model();
		$offers = array();
		$labels = array();
		foreach ($items as $item)
		{
			if (empty($item['unique_id']) || empty($item['module_id']))
			{
				continue;
			}
			// Not a price a new buyer can get: left out, its stored points and
			// its current price alike.
			if (OfferCondition::excludedFromBestPrice($item))
			{
				continue;
			}

			$item_currency = strtoupper((string) ($item['currencyCode'] ?? ''));
			$points = $model->points((string) $item['unique_id'], (string) $item['module_id'], $from);
			$series = PriceSeries::daily($points, $from, $today, function ($price, $point_currency) use ($to_display, $item_currency) {
				return $to_display($price, $point_currency ? strtoupper($point_currency) : $item_currency);
			});
			if (!$series)
			{
				continue;
			}

			$series = self::withLivePrice($series, $item, $item_currency, $to_display);

			$label = isset($opts['label']) ? (string) call_user_func($opts['label'], $item) : (string) TemplateHelper::getMerchantName($item);
			if ($label === '')
			{
				$label = (string) $item['module_id'];
			}
			$labels[$label] = ($labels[$label] ?? 0) + 1;
			if ($labels[$label] > 1)
			{
				$label .= ' (' . $labels[$label] . ')';
			}

			$offers[] = array('label' => $label, 'unique_id' => (string) $item['unique_id'], 'module_id' => (string) $item['module_id'], 'series' => $series);
		}

		if (!$offers)
		{
			return null;
		}

		$best = PriceSeries::best(array_column($offers, 'series'));
		// Two days make a line. A caller that can show a lone point asks for one (min_points => 1).
		if (count($best) < max(1, isset($opts['min_points']) ? (int) $opts['min_points'] : 2))
		{
			return null;
		}
		foreach ($best as $i => $entry)
		{
			$best[$i]['m'] = null;
			if ($entry['p'] === null)
			{
				continue;
			}
			foreach ($offers as $offer)
			{
				$at = PriceSeries::at($offer['series'], $entry['d']);
				if ($at !== null && $at['p'] === $entry['p'])
				{
					$best[$i]['m'] = $offer['label'];
					break;
				}
			}
		}

		$first_date = $best[0]['d'];
		$age = self::diffDays($first_date, $today);
		$periods = array();
		foreach (self::PERIODS as $i => $period)
		{
			if ($period > $days)
			{
				break;
			}
			if ($i === 0 || $age > self::PERIODS[$i - 1])
			{
				$periods[] = $period;
			}
		}

		// A window shorter than the shortest tab (a custom template asking for a
		// week) still has that one tab: the chart clamps to the days there are.
		if (!$periods)
		{
			$periods[] = self::PERIODS[0];
		}

		$stats = array();
		foreach ($periods as $period)
		{
			$stats[$period] = PriceStats::period($best, self::addDays($today, -$period), $today);
		}

		$typical = PriceStats::typical($best, $today);
		$last = end($best);

		return array(
			'currency' => $currency,
			'today' => $today,
			'first_date' => $first_date,
			'best' => $best,
			'offers' => $offers,
			'periods' => $periods,
			'stats' => $stats,
			'typical' => $typical,
			'verdict' => PriceStats::verdict($typical, $last['p']),
			'current_item' => self::currentItem($items, $opts),
		);
	}

	/** Lowest price ever stored for an item (retention window): array(price, date as timestamp) or null. */
	public static function lowest(string $unique_id, string $module_id): ?array
	{
		if (TrackedItems::isExcluded($module_id))
		{
			return null;
		}

		return self::extreme(PriceHistoryModel::model()->getMinPrice($unique_id, $module_id));
	}

	public static function highest(string $unique_id, string $module_id): ?array
	{
		if (TrackedItems::isExcluded($module_id))
		{
			return null;
		}

		return self::extreme(PriceHistoryModel::model()->getMaxPrice($unique_id, $module_id));
	}

	/**
	 * The points that count as a price for the last $days days plus the one in
	 * force when they open, as create_date / price rows.
	 *
	 * @return array[]
	 */
	public static function countedRows(string $unique_id, string $module_id, int $days): array
	{
		if (TrackedItems::isExcluded($module_id))
		{
			return array();
		}

		$from = self::addDays((string) \current_time('Y-m-d'), -$days);
		$rows = array();
		foreach (PriceHistoryModel::model()->points($unique_id, $module_id, $from) as $p)
		{
			if ($p['in_stock'] && $p['visible'])
			{
				$rows[] = array('create_date' => $p['date'], 'price' => $p['price']);
			}
		}

		return $rows;
	}

	private static function extreme($row): ?array
	{
		return $row ? array('price' => (float) $row['price'], 'date' => strtotime($row['create_date'])) : null;
	}

	/**
	 * A stored series ends with the last stored price carried to today. If the
	 * offer says otherwise right now (the table has not caught up, or an old
	 * site never recorded sold-out points), today takes the offer's word.
	 */
	private static function withLivePrice(array $series, array $item, string $item_currency, callable $to_display): array
	{
		$stock = isset($item['stock_status']) ? (int) $item['stock_status'] : 0;
		$live = false;
		if ($stock === PointRecorder::OUT_OF_STOCK)
		{
			$live = null;
		}
		elseif (isset($item['price']) && (float) $item['price'] > 0)
		{
			$live = round($to_display((float) $item['price'], $item_currency), 2);
		}
		if ($live === false)
		{
			return $series;
		}

		$i = count($series) - 1;
		$stored = $series[$i]['p'];
		if (($live === null) !== ($stored === null) || ($live !== null && abs($live - $stored) >= 0.01))
		{
			$series[$i]['p'] = $live;
		}

		return $series;
	}

	private static function currentItem(array $items, array $opts): ?array
	{
		$candidates = array();
		foreach ($items as $item)
		{
			if (empty($item['unique_id']) || OfferCondition::excludedFromBestPrice($item))
			{
				continue;
			}
			if ((int) ($item['stock_status'] ?? 0) === PointRecorder::OUT_OF_STOCK || empty($item['price']))
			{
				continue;
			}
			$candidates[] = $item;
		}
		if (!$candidates)
		{
			return null;
		}

		$pick = isset($opts['current']) ? $opts['current'] : array(TemplateHelper::class, 'getLowestPriceItem');
		$item = call_user_func($pick, $candidates);

		return is_array($item) ? $item : null;
	}

	private static function ts(string $day): int
	{
		return (int) strtotime($day . ' 00:00:00 UTC');
	}

	private static function diffDays(string $a, string $b): int
	{
		return (int) round((self::ts($b) - self::ts($a)) / 86400);
	}

	private static function addDays(string $day, int $n): string
	{
		return gmdate('Y-m-d', self::ts($day) + $n * 86400);
	}
}
