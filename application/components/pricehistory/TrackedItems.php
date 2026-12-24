<?php

namespace ContentEgg\application\components\pricehistory;

defined('\ABSPATH') || exit;

/**
 * TrackedItems class file
 *
 * The items whose price is tracked (history, price alerts, back in stock) are
 * the stored items of a save. A developer can change that list with the
 * cegg_price_tracked_items filter, for example to add a virtual offer that is
 * built from several stored ones. Without a callback the list is returned as
 * it came.
 *
 * An item carrying FLAG gets history points but no price alert, no back-in-stock
 * alert and no Price drops row. The flag lives only in the in-memory list.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class TrackedItems
{
	const FLAG = '_cegg_history_only';

	/**
	 * Module IDs the owner switched price tracking off for (Content Egg >
	 * Price History > Modules), e.g. Amazon, whose program forbids price
	 * history and price alerts. Empty by default.
	 */
	const OPTION = 'cegg_price_untracked_modules';

	/** @return string[] */
	public static function untrackedModules(): array
	{
		$ids = \get_option(self::OPTION, array());
		if (!is_array($ids))
		{
			return array();
		}

		return array_values(array_unique(array_filter(array_map('strval', $ids), 'strlen')));
	}

	public static function isExcluded(string $module_id): bool
	{
		return $module_id !== '' && in_array($module_id, self::untrackedModules(), true);
	}

	public static function setTracked(string $module_id, bool $tracked): void
	{
		$ids = array_values(array_diff(self::untrackedModules(), array($module_id)));
		if (!$tracked && $module_id !== '')
		{
			$ids[] = $module_id;
		}

		\update_option(self::OPTION, $ids, true);
	}

	/** @param string[] $module_ids @return string[] the ones still tracked, in order */
	public static function trackedModules(array $module_ids): array
	{
		return array_values(array_diff(array_map('strval', $module_ids), self::untrackedModules()));
	}

	/** The items whose module still tracks prices, under their keys. */
	public static function withoutExcluded(array $items): array
	{
		$untracked = self::untrackedModules();
		if (!$untracked)
		{
			return $items;
		}

		return array_filter($items, function ($item) use ($untracked) {
			return !is_array($item) || !in_array((string) ($item['module_id'] ?? ''), $untracked, true);
		});
	}

	/**
	 * @param array  $items     Items of one module, under their keys.
	 * @param string $module_id
	 * @param int    $post_id
	 * @param string $context   'current' (the items being saved) or 'previous' (the stored items before the save).
	 */
	public static function filter(array $items, string $module_id, int $post_id, string $context): array
	{
		// An excluded module records no history, sends no alert and makes no
		// Price drops row - whatever a developer's filter would add.
		if (self::isExcluded($module_id))
		{
			return array();
		}

		$filtered = \apply_filters('cegg_price_tracked_items', $items, $module_id, $post_id, $context);

		return is_array($filtered) ? $filtered : $items;
	}

	/** Whether an item records history only. */
	public static function historyOnly($item): bool
	{
		return is_array($item) && !empty($item[self::FLAG]);
	}
}
