<?php

namespace ContentEgg\application\components\pricehistory;

defined('\ABSPATH') || exit;

/**
 * PriceHistoryView class file
 *
 * What the Price history block shows, worked out from a PriceHistoryService
 * payload: the verdict sentence and its range bar, the tabs, the facts of each
 * period and the data the chart script draws. Pure: formatting and
 * translation arrive as callables, so the block and the EggBlocks block look
 * the same and the numbers can be tested.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceHistoryView
{
	/** The tab opened when the block names none. */
	const DEFAULT_PERIOD = 180;
	/** Shops listed under the chart before "+N more". */
	const LEGEND_LIMIT = 5;
	/** The most shop lines the chart draws at once (the same number as MAX_LINES in cegg-price-history-chart.js). */
	const MAX_SHOP_LINES = 6;
	/** No zone of the range bar is narrower than this share (percent). */
	const MIN_ZONE = 18.0;

	/**
	 * @param array $svc  PriceHistoryService::forItems() payload (not null).
	 * @param array $fmt  price (float => string, with currency), date (Y-m-d => string), t (msgid => translated string).
	 * @param array $opts period (int, 0 = default), hide (names: verdict, stores, facts, best), locale (BCP 47 for the chart),
	 *                    date_format (the WordPress date format the chart applies to its dates),
	 *                    stores_limit (shops listed before "+N more", default 5).
	 */
	public static function build(array $svc, array $fmt, array $opts = array()): array
	{
		$hide = isset($opts['hide']) ? (array) $opts['hide'] : array();
		// The formatter may return a symbol as an HTML entity (&euro;). The chart
		// script puts these strings into the page as text, so they are plain text here;
		// the template escapes them when it prints them.
		$format_price = $fmt['price'];
		$price = function ($value) use ($format_price)
		{
			return html_entity_decode((string) $format_price($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		};
		$date = $fmt['date'];
		$t = $fmt['t'];

		$periods = array();
		foreach ($svc['periods'] as $days)
		{
			$periods[] = array('days' => $days, 'label' => $t(self::periodLabel($days)));
		}
		$default = self::defaultPeriod($svc['periods'], isset($opts['period']) ? (int) $opts['period'] : 0);

		$current = end($svc['best']);
		$current_price = $current['p'];

		$facts = array();
		if (!in_array('facts', $hide, true))
		{
			foreach ($svc['stats'] as $days => $s)
			{
				$facts[$days] = array(
					'lowest' => self::fact($s['lowest'], $svc['best'], $price, $date),
					'highest' => self::fact($s['highest'], $svc['best'], $price, $date),
				);
			}
		}

		$offers = array();
		$legend = array();
		if (!in_array('stores', $hide, true) && count($svc['offers']) > 1)
		{
			// Cheapest now first, sold-out shops last: the legend leads with the
			// shops a reader is likely to buy from, and the rest can fold away.
			$sorted = $svc['offers'];
			usort($sorted, function ($a, $b) {
				return self::nowPrice($a) <=> self::nowPrice($b);
			});
			foreach ($sorted as $o)
			{
				$legend[] = $o['label'];
				$series = array();
				foreach ($o['series'] as $e)
				{
					$series[] = array($e['d'], $e['p']);
				}
				$offers[] = array('l' => $o['label'], 's' => $series);
			}
		}

		// The best line can give way to the shop lines, but only when there are some: a page
		// with one offer, or with the shop lines hidden, would be left without a line.
		$best_off = in_array('best', $hide, true) && $offers !== array();

		// With the best line off the shop lines carry the chart, so the first ones start switched on.
		$legend_limit = !empty($opts['stores_limit']) ? max(1, (int) $opts['stores_limit']) : self::LEGEND_LIMIT;
		$shop_lines_on = $best_off ? min(count($offers), $legend_limit, self::MAX_SHOP_LINES) : 0;

		$best = array();
		foreach ($svc['best'] as $e)
		{
			$best[] = array($e['d'], $e['p'], $e['m'] ?? null);
		}

		return array(
			'default_period' => $default,
			'periods' => $periods,
			'verdict' => in_array('verdict', $hide, true) ? null : self::verdict($svc, $price, $t),
			'facts' => $facts,
			'current' => array('price' => $current_price === null ? null : $price($current_price), 'out' => $current_price === null),
			'since' => $date($svc['first_date']),
			'legend' => $legend,
			'best_off' => $best_off,
			'shop_lines_on' => $shop_lines_on,
			'legend_limit' => $legend_limit,
			'payload' => array(
				'currency' => $svc['currency'],
				'locale' => (string) ($opts['locale'] ?? ''),
				'today' => $svc['today'],
				'periods' => $svc['periods'],
				'default' => $default,
				'best' => $best,
				'offers' => $offers,
				'date_format' => (string) ($opts['date_format'] ?? ''),
				'facts' => $facts,
				'best_off' => $best_off,
				'shop_lines_on' => $shop_lines_on,
				'texts' => array('best' => $t('Best price'), 'oos' => $t('Out of stock')),
			),
		);
	}

	/** An offer's price today; sold out sorts after every price. */
	private static function nowPrice(array $offer): float
	{
		$last = end($offer['series']);

		return $last['p'] === null ? INF : (float) $last['p'];
	}

	private static function periodLabel(int $days): string
	{
		switch ($days)
		{
			case 30:
				return '30 days';
			case 90:
				return '90 days';
			case 180:
				return '6 months';
			default:
				return '1 year';
		}
	}

	/** The asked-for tab if it exists; else the longest one up to 180 days; else the longest. */
	private static function defaultPeriod(array $periods, int $asked): int
	{
		if ($asked && in_array($asked, $periods, true))
		{
			return $asked;
		}
		$fit = array_filter($periods, function ($p) {
			return $p <= self::DEFAULT_PERIOD;
		});

		return (int) ($fit ? max($fit) : max($periods));
	}

	/** One lowest/highest fact: price, date and the shop that had the price on that day. */
	private static function fact(?array $f, array $best, callable $price, callable $date): ?array
	{
		if ($f === null)
		{
			return null;
		}

		$shop = null;
		foreach ($best as $e)
		{
			if ($e['d'] > $f['date'])
			{
				break;
			}
			$shop = $e['m'] ?? null;
		}

		return array('price' => $price($f['price']), 'date' => $date($f['date']), 'shop' => $shop);
	}

	private static function verdict(array $svc, callable $price, callable $t): ?array
	{
		$v = $svc['verdict'];
		$typical = $svc['typical'];
		if (!$v || !$typical)
		{
			return null;
		}

		$range = $price($typical['p25']) === $price($typical['p75'])
			? sprintf($t('Typical price: %s'), $price($typical['p25']))
			: sprintf($t('Typical price: %1$s – %2$s'), $price($typical['p25']), $price($typical['p75']));
		$pct = abs((int) $v['pct']) . '%';
		$detail = $range;
		$caption = null;
		if ($v['level'] === 'low')
		{
			$detail = sprintf($t('%s below the typical price'), $pct);
			$caption = $range;
		}
		elseif ($v['level'] === 'high')
		{
			$detail = sprintf($t('%s above the typical price'), $pct);
			$caption = $range;
		}

		$last = end($svc['best']);

		return array(
			'level' => $v['level'],
			'title' => $t('The price is ' . $v['level'] . ' right now'),
			'detail' => $detail,
			'caption' => $caption,
			'bar' => self::bar($typical, (float) $last['p'], $v['level']),
			'zone_labels' => array($t('Low'), $t('Typical'), $t('High')),
		);
	}

	/**
	 * Three zones (low, typical, high) sized by their price spans, none
	 * narrower than MIN_ZONE, and the marker inside the zone of the verdict.
	 *
	 * @return array zones (3 percentages summing to 100), marker (percent from the left)
	 */
	public static function bar(array $typ, float $current, string $level): array
	{
		$lo = min($typ['low'], $current);
		$hi = max($typ['high'], $current);
		$span = array(max($typ['p25'] - $lo, 0), max($typ['p75'] - $typ['p25'], 0), max($hi - $typ['p75'], 0));
		$total = array_sum($span);
		$zones = $total > 0 ? array_map(function ($s) use ($total) {
			return $s / $total * 100;
		}, $span) : array(100 / 3, 100 / 3, 100 / 3);

		$short = 0.0;
		$room = 0.0;
		foreach ($zones as $z)
		{
			if ($z < self::MIN_ZONE)
			{
				$short += self::MIN_ZONE - $z;
			}
			else
			{
				$room += $z;
			}
		}
		foreach ($zones as $i => $z)
		{
			$zones[$i] = $z < self::MIN_ZONE ? self::MIN_ZONE : $z - $short * $z / $room;
		}

		if ($level === 'low')
		{
			$from = $lo;
			$to = $typ['p25'];
			$start = 0.0;
			$width = $zones[0];
		}
		elseif ($level === 'high')
		{
			$from = $typ['p75'];
			$to = $hi;
			$start = $zones[0] + $zones[1];
			$width = $zones[2];
		}
		else
		{
			$from = $typ['p25'];
			$to = $typ['p75'];
			$start = $zones[0];
			$width = $zones[1];
		}
		$frac = $to > $from ? ($current - $from) / ($to - $from) : 0.5;
		$frac = max(0.0, min(1.0, $frac));

		return array('zones' => $zones, 'marker' => max(2.0, min(98.0, $start + $frac * $width)));
	}
}
