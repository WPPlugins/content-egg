<?php

namespace ContentEgg\application\components\pricehistory;

defined('\ABSPATH') || exit;

/**
 * PointRecorder class file
 *
 * Decides whether one product update writes a price history point. Pure: no
 * database, no WordPress.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PointRecorder
{
	const IN_STOCK = 1;
	const OUT_OF_STOCK = -1;

	/**
	 * @param array|null $last  The newest stored point (price, in_stock) or null.
	 * @param array      $offer A Content Egg item (price, stock_status, currencyCode).
	 * @return array|null price (float), stock_status (1 or -1), currency_code (?string); null = write nothing.
	 */
	public static function decide(?array $last, array $offer): ?array
	{
		$price = isset($offer['price']) && $offer['price'] !== '' ? (float) $offer['price'] : 0.0;
		$stock = isset($offer['stock_status']) ? (int) $offer['stock_status'] : 0;
		$currency = !empty($offer['currencyCode']) ? (string) $offer['currencyCode'] : null;

		if ($stock === self::OUT_OF_STOCK)
		{
			// A product never seen in stock has no history to interrupt, and a
			// product already recorded as out of stock has nothing new to say.
			if ($last === null || empty($last['in_stock']))
			{
				return null;
			}

			// Shops often drop the price when a product sells out; the last
			// in-stock price is what the gap interrupts.
			return array(
				'price' => $price > 0 ? $price : (float) $last['price'],
				'stock_status' => self::OUT_OF_STOCK,
				'currency_code' => $currency,
			);
		}

		if ($price <= 0)
		{
			return null;
		}

		// Compared as cents, so 159999.99 equals itself whatever the column type.
		if ($last !== null && !empty($last['in_stock']) && sprintf('%.2f', $price) === sprintf('%.2f', (float) $last['price']))
		{
			return null;
		}

		return array(
			'price' => $price,
			'stock_status' => self::IN_STOCK,
			'currency_code' => $currency,
		);
	}
}
