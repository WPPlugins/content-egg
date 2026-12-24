<?php

namespace ContentEgg\application\components\pricedrops;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\pricehistory\PriceStats;

/**
 * PriceDropRule class file
 *
 * Decides whether an offer's price is a drop, from its daily series (see
 * PriceSeries::daily: change points, null price = out of stock, the last
 * entry on today). The discount is counted against the usual price of the 90
 * days BEFORE the drop, so a price that has stayed low for weeks keeps its
 * discount. Pure.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceDropRule
{
	/** A discount this deep shows only once a later price check confirmed it. */
	const GLITCH_PCT = 90;
	const USUAL_DAYS = 90;
	const LOWEST_DAYS = 90;

	/**
	 * @return array|null price, usual, discount (int, floored), drop_date,
	 *                    lowest_90 (bool), range (p25, p50, p75, low, high)
	 */
	public static function evaluate(array $series, string $today, int $min_history): ?array
	{
		$series = array_values(array_filter($series, function ($e) use ($today) {
			return $e['d'] <= $today;
		}));
		if (!$series)
		{
			return null;
		}

		$current = end($series)['p'];
		if ($current === null)
		{
			return null;
		}

		// The last in-stock entry priced above today's price; the drop starts
		// with the first in-stock entry after it.
		$higher = null;
		foreach ($series as $i => $e)
		{
			if ($e['p'] !== null && $e['p'] > $current)
			{
				$higher = $i;
			}
		}
		if ($higher === null)
		{
			return null;
		}
		$drop_date = null;
		for ($j = $higher + 1, $n = count($series); $j < $n; $j++)
		{
			if ($series[$j]['p'] !== null)
			{
				$drop_date = $series[$j]['d'];
				break;
			}
		}
		if ($drop_date === null)
		{
			return null;
		}

		if (self::stockDaysBefore($series, $drop_date) < $min_history)
		{
			return null;
		}

		$range = PriceStats::typical($series, self::addDays($drop_date, -1), self::USUAL_DAYS, 0, true);
		if ($range === null || $range['p50'] <= 0)
		{
			return null;
		}

		$usual = $range['p50'];
		$saving = round($usual - $current, 2);
		if ($saving <= 0)
		{
			return null;
		}
		// The epsilon keeps whole-number prices from losing a percent to float error.
		$discount = (int) floor($saving * 100 / $usual + 1e-9);
		if ($discount < 1)
		{
			return null;
		}

		return array(
			'price' => (float) $current,
			'usual' => (float) $usual,
			'discount' => $discount,
			'drop_date' => $drop_date,
			'lowest_90' => self::isLowest($series, (float) $current, $today),
			'range' => $range,
		);
	}

	public static function needsConfirmation(int $discount): bool
	{
		return $discount >= self::GLITCH_PCT;
	}

	/** In-stock days in the usual-price window that ends the day before $drop_date. */
	private static function stockDaysBefore(array $series, string $drop_date): int
	{
		$from = self::addDays($drop_date, -self::USUAL_DAYS);
		$days = 0;
		$n = count($series);
		foreach ($series as $i => $e)
		{
			if ($e['d'] >= $drop_date)
			{
				break;
			}
			if ($e['p'] === null)
			{
				continue;
			}
			$start = max($e['d'], $from);
			$end = $i + 1 < $n ? min($series[$i + 1]['d'], $drop_date) : $drop_date;
			if ($end > $start)
			{
				$days += self::diffDays($start, $end);
			}
		}

		return $days;
	}

	private static function isLowest(array $series, float $current, string $today): bool
	{
		$first = null;
		foreach ($series as $e)
		{
			if ($e['p'] !== null)
			{
				$first = $e['d'];
				break;
			}
		}
		if ($first === null || self::diffDays($first, $today) < self::LOWEST_DAYS)
		{
			return false;
		}

		$period = PriceStats::period($series, self::addDays($today, -self::LOWEST_DAYS), $today);

		return $period['lowest'] !== null && $current <= $period['lowest']['price'];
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
