<?php

namespace ContentEgg\application\components\pricehistory;

defined('\ABSPATH') || exit;

/**
 * OutlierRule class file
 *
 * A price that jumps far from the previous one for a single update and then
 * returns to it was a parser or shop glitch, not a price. Pure.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class OutlierRule
{
	/** A jump of more than this share of the earlier price is suspect. */
	const SPIKE_RATIO = 0.7;
	/** The price is back when it is within this share of the earlier price. */
	const RETURN_RATIO = 0.1;

	/**
	 * @param float $before  The price before the suspect point.
	 * @param float $suspect The suspect point's price.
	 * @param float $now     The price that arrived after it.
	 */
	public static function isSpike(float $before, float $suspect, float $now): bool
	{
		if ($before <= 0)
		{
			return false;
		}

		$t = (array) \apply_filters('cegg_price_history_outlier_thresholds', array(
			'spike' => self::SPIKE_RATIO,
			'return' => self::RETURN_RATIO,
		));
		$spike = isset($t['spike']) ? (float) $t['spike'] : self::SPIKE_RATIO;
		$return = isset($t['return']) ? (float) $t['return'] : self::RETURN_RATIO;

		return abs($suspect - $before) / $before > $spike
			&& abs($now - $before) / $before <= $return;
	}
}
