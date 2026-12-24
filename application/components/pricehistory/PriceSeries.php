<?php

namespace ContentEgg\application\components\pricehistory;

defined('\ABSPATH') || exit;

/**
 * PriceSeries class file
 *
 * Turns stored points into daily step series. A series is a list of change
 * points array('d' => 'Y-m-d', 'p' => ?float) in date order: the price holds
 * from that day until the next entry, and p = null means out of stock. Pure.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceSeries
{
	/**
	 * @param array    $points  Points (date, price, in_stock, visible, currency), oldest first.
	 * @param string   $from    First day of the window, Y-m-d.
	 * @param string   $today   Last day, Y-m-d; the series always ends on it.
	 * @param callable $convert function (float $price, ?string $currency): float
	 */
	public static function daily(array $points, string $from, string $today, callable $convert): array
	{
		// The last point of each day wins. A point before the window only
		// matters as the price in force when the window opens.
		$baseline = null;
		$by_day = array();
		foreach ($points as $p)
		{
			if (empty($p['visible']))
			{
				continue;
			}

			$day = substr((string) $p['date'], 0, 10);
			$value = !empty($p['in_stock']) ? round((float) $convert((float) $p['price'], $p['currency'] ?? null), 2) : null;

			if ($day < $from)
			{
				$baseline = $value;
				$has_baseline = true;
				continue;
			}
			$by_day[$day] = $value;
		}

		if (!$by_day && !isset($has_baseline))
		{
			return array();
		}

		ksort($by_day);
		$entries = array();
		if (isset($has_baseline) && !isset($by_day[$from]))
		{
			$entries[] = array('d' => $from, 'p' => $baseline);
		}
		foreach ($by_day as $day => $value)
		{
			$entries[] = array('d' => $day, 'p' => $value);
		}

		$entries = self::compress($entries);

		$last = end($entries);
		if ($last['d'] < $today)
		{
			$entries[] = array('d' => $today, 'p' => $last['p']);
		}

		return $entries;
	}

	/**
	 * The lowest in-stock price among the offers on each day. An offer counts
	 * from its first entry; a day on which every started offer is out of stock
	 * is null.
	 *
	 * @param array[] $series_list
	 */
	public static function best(array $series_list): array
	{
		$series_list = array_values(array_filter($series_list));
		if (!$series_list)
		{
			return array();
		}

		$dates = array();
		foreach ($series_list as $s)
		{
			foreach ($s as $e)
			{
				$dates[$e['d']] = true;
			}
		}
		ksort($dates);

		$out = array();
		foreach (array_keys($dates) as $date)
		{
			$best = null;
			$started = false;
			foreach ($series_list as $s)
			{
				$at = self::at($s, $date);
				if ($at === null)
				{
					continue;
				}
				$started = true;
				if ($at['p'] !== null && ($best === null || $at['p'] < $best))
				{
					$best = $at['p'];
				}
			}
			if ($started)
			{
				$out[] = array('d' => $date, 'p' => $best);
			}
		}

		return self::compress($out, true);
	}

	/**
	 * The entry in force on a day, or null before the series starts.
	 *
	 * @return array|null array('p' => ?float)
	 */
	public static function at(array $series, string $date): ?array
	{
		$found = null;
		foreach ($series as $e)
		{
			if ($e['d'] > $date)
			{
				break;
			}
			$found = array('p' => $e['p']);
		}

		return $found;
	}

	/**
	 * Drops an entry whose value equals the previous one. With $keep_last the
	 * final entry stays whatever it holds: it is the series' end date.
	 */
	private static function compress(array $entries, bool $keep_last = false): array
	{
		$out = array();
		$prev = null;
		$n = count($entries);
		foreach ($entries as $i => $e)
		{
			$is_last = $i === $n - 1;
			if ($out && $e['p'] === $prev && !($keep_last && $is_last))
			{
				continue;
			}
			$out[] = $e;
			$prev = $e['p'];
		}

		return $out;
	}
}
