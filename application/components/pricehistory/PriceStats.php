<?php

namespace ContentEgg\application\components\pricehistory;

defined('\ABSPATH') || exit;

/**
 * PriceStats class file
 *
 * Facts of a period, the typical price range and the verdict, computed from a
 * series (see PriceSeries). Out-of-stock days never count as a price. Pure.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceStats
{
	/** The typical range needs this many days of history. */
	const MIN_SPAN_DAYS = 30;
	const TYPICAL_DAYS = 90;

	/**
	 * @return array lowest, highest (array(price, date) or null), current (?float), first_date (?string)
	 */
	public static function period(array $series, string $from, string $today): array
	{
		$result = array('lowest' => null, 'highest' => null, 'current' => null, 'first_date' => null);
		if (!$series)
		{
			return $result;
		}

		$result['first_date'] = $series[0]['d'];
		$last = end($series);
		$result['current'] = $last['p'];

		foreach (self::segments($series, $from, $today) as $seg)
		{
			if ($seg['p'] === null)
			{
				continue;
			}
			// Strictly beyond: the date is when the price was first reached.
			if ($result['lowest'] === null || $seg['p'] < $result['lowest']['price'])
			{
				$result['lowest'] = array('price' => $seg['p'], 'date' => $seg['start']);
			}
			if ($result['highest'] === null || $seg['p'] > $result['highest']['price'])
			{
				$result['highest'] = array('price' => $seg['p'], 'date' => $seg['start']);
			}
		}

		return $result;
	}

	/**
	 * The usual price range of the last $days days: percentiles of the in-stock
	 * prices, each weighted by the days it held. Null when there is too little
	 * history or only one price.
	 *
	 * $min_span and $allow_single relax the checks for the usual price before a
	 * price drop (see PriceDropRule): there the history is counted by the
	 * caller and one steady price is the normal case.
	 *
	 * @return array|null p25, p50, p75, low, high
	 */
	public static function typical(array $series, string $today, int $days = self::TYPICAL_DAYS, int $min_span = self::MIN_SPAN_DAYS, bool $allow_single = false): ?array
	{
		$from = self::addDays($today, -$days);
		$weights = array();
		$total = 0;
		$first_stock = null;
		foreach (self::segments($series, $from, $today) as $seg)
		{
			if ($seg['p'] === null)
			{
				continue;
			}
			if ($first_stock === null)
			{
				$first_stock = $seg['start'];
			}
			$key = (string) $seg['p'];
			$weights[$key] = ($weights[$key] ?? 0) + $seg['days'];
			$total += $seg['days'];
		}

		if ($first_stock === null || self::diffDays($first_stock, $today) < $min_span || (!$allow_single && count($weights) < 2))
		{
			return null;
		}

		$prices = array_map('floatval', array_keys($weights));
		sort($prices);

		$at = function (float $q) use ($prices, $weights, $total): float {
			$run = 0;
			foreach ($prices as $p)
			{
				$run += $weights[(string) $p];
				if ($run >= $q * $total)
				{
					return $p;
				}
			}

			return end($prices);
		};

		return array(
			'p25' => $at(0.25),
			'p50' => $at(0.5),
			'p75' => $at(0.75),
			'low' => $prices[0],
			'high' => end($prices),
		);
	}

	/**
	 * @return array|null level ('low'|'typical'|'high'), pct (signed int against the median)
	 */
	public static function verdict(?array $typical, ?float $current): ?array
	{
		if ($typical === null || $current === null || $typical['p50'] <= 0)
		{
			return null;
		}

		// A price equal to the usual one is typical even when most days held
		// it and the quartiles collapse onto it.
		if ($current <= $typical['p25'] && $current < $typical['p50'])
		{
			$level = 'low';
		}
		elseif ($current >= $typical['p75'] && $current > $typical['p50'])
		{
			$level = 'high';
		}
		else
		{
			$level = 'typical';
		}

		return array('level' => $level, 'pct' => (int) round(($current - $typical['p50']) / $typical['p50'] * 100));
	}

	/**
	 * The series cut to [$from, $today] as segments: p, start (Y-m-d, not
	 * before $from), days held. The last segment includes $today.
	 */
	private static function segments(array $series, string $from, string $today): array
	{
		$entries = array();
		foreach ($series as $e)
		{
			if ($e['d'] > $today)
			{
				break;
			}
			if ($e['d'] <= $from)
			{
				// The price in force when the window opens.
				$entries = array(array('d' => $from, 'p' => $e['p']));
				continue;
			}
			$entries[] = $e;
		}

		$segments = array();
		$n = count($entries);
		foreach ($entries as $i => $e)
		{
			$end = $i + 1 < $n ? $entries[$i + 1]['d'] : self::addDays($today, 1);
			$days = self::diffDays($e['d'], $end);
			if ($days > 0)
			{
				$segments[] = array('p' => $e['p'], 'start' => $e['d'], 'days' => $days);
			}
		}

		return $segments;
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
