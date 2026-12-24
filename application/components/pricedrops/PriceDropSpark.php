<?php

namespace ContentEgg\application\components\pricedrops;

defined('\ABSPATH') || exit;

/**
 * PriceDropSpark class file
 *
 * The mini chart on a price drop card: an inline SVG step line (a price holds
 * until it changes), a dashed line at the usual price and a dot on today. No
 * JavaScript. Out-of-stock days break the line. Pure.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceDropSpark
{
	const DAYS = 30;
	const LEAD_DAYS = 7;
	const MAX_DAYS = 90;

	/**
	 * First day of the chart: the last 30 days, or 7 days before the drop when
	 * the drop is older, never more than 90 days back, so the fall is visible.
	 */
	public static function window(string $drop_date, string $today): string
	{
		$start = min(self::addDays($today, -self::DAYS), self::addDays($drop_date, -self::LEAD_DAYS));

		return max($start, self::addDays($today, -self::MAX_DAYS));
	}

	/**
	 * @param array $series PriceSeries::daily output (change points, p null = out of stock)
	 */
	public static function svg(array $series, float $usual, string $from, string $today, int $width = 220, int $height = 44): string
	{
		$days = self::expand($series, $from, $today);
		$n = count($days);
		$prices = array_filter($days, function ($p) {
			return $p !== null;
		});
		if ($n < 2 || count($prices) < 2)
		{
			return '';
		}

		$min = min(min($prices), $usual);
		$max = max(max($prices), $usual);
		if ($max <= $min)
		{
			$max = $min + 1;
		}
		$pad = ($max - $min) * 0.02;
		$min -= $pad;
		$max += $pad;
		$y = function (float $v) use ($height, $min, $max): string {
			return self::num(($height - 2) - ($v - $min) / ($max - $min) * ($height - 8));
		};

		$segments = array();
		$cur = null;
		$start_x = '0';
		$prev = null;
		foreach ($days as $i => $p)
		{
			$x = self::num($i * $width / ($n - 1));
			if ($p === null)
			{
				if ($cur !== null)
				{
					$segments[] = array($cur . ' H' . $x, $start_x);
					$cur = null;
				}
				$prev = null;
				continue;
			}
			if ($cur === null)
			{
				$cur = 'M' . $x . ' ' . $y($p);
				$start_x = $x;
			}
			elseif ($p !== $prev)
			{
				$cur .= ' H' . $x . ' V' . $y($p);
			}
			$prev = $p;
		}
		if ($cur !== null)
		{
			$segments[] = array($cur . ' H' . self::num($width), $start_x);
		}

		$line = array();
		$area = array();
		foreach ($segments as $seg)
		{
			$line[] = $seg[0];
			$area[] = $seg[0] . ' V' . $height . ' H' . $seg[1] . ' Z';
		}

		$uy = $y($usual);
		$svg = '<svg class="cegg-pd-spark" viewBox="0 0 ' . $width . ' ' . $height . '" preserveAspectRatio="none" aria-hidden="true">';
		$svg .= '<path class="cegg-pd-spark__area" d="' . implode(' ', $area) . '"/>';
		$svg .= '<line class="cegg-pd-spark__usual" x1="0" x2="' . $width . '" y1="' . $uy . '" y2="' . $uy . '"/>';
		$svg .= '<path class="cegg-pd-spark__line" d="' . implode(' ', $line) . '" vector-effect="non-scaling-stroke"/>';
		$last = end($days);
		if ($last !== null)
		{
			$svg .= '<circle class="cegg-pd-spark__dot" cx="' . self::num($width - 3) . '" cy="' . $y($last) . '" r="3"/>';
		}

		return $svg . '</svg>';
	}

	/** One price (or null) per day of [$from, $today]. Days before the first entry are null. */
	private static function expand(array $series, string $from, string $today): array
	{
		$out = array();
		$i = 0;
		$n = count($series);
		$cur = null;
		$started = false;
		for ($d = $from; $d <= $today; $d = self::addDays($d, 1))
		{
			while ($i < $n && $series[$i]['d'] <= $d)
			{
				$cur = $series[$i]['p'];
				$started = true;
				$i++;
			}
			$out[] = $started ? $cur : null;
		}

		return $out;
	}

	private static function num(float $v): string
	{
		return rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
	}

	private static function addDays(string $day, int $n): string
	{
		return gmdate('Y-m-d', (int) strtotime($day . ' 00:00:00 UTC') + $n * 86400);
	}
}
