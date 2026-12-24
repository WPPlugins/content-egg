<?php

namespace ContentEgg\application\admin;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\pricehistory\PriceHistoryModules;
use ContentEgg\application\components\pricehistory\TrackedItems;
use ContentEgg\application\models\PriceHistoryModel;

/**
 * PriceHistoryActions class file
 *
 * What the Price History page can do to stored points. The controller checks
 * who is asking and the nonce; this class does the change and says what
 * happened.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceHistoryActions
{
	const ACTIONS = array('hide', 'restore', 'delete', 'clear');
	const MODULE_ACTIONS = array('track', 'untrack', 'purge');

	/**
	 * The Modules panel: switch price tracking for a module off or on, or
	 * delete everything stored for it.
	 *
	 * @param string $action track | untrack | purge
	 * @return array ok (bool), message (string)
	 */
	public static function applyModule(string $action, string $module_id): array
	{
		if (!in_array($action, self::MODULE_ACTIONS, true) || $module_id === '')
		{
			return array('ok' => false, 'message' => __('Unknown action.', 'content-egg'));
		}
		if (PriceHistoryModel::state() !== PriceHistoryModel::STATE_DONE)
		{
			return array('ok' => false, 'message' => __('The price history is being updated to the new table. Try again in a few minutes.', 'content-egg'));
		}

		switch ($action)
		{
			case 'untrack':
				TrackedItems::setTracked($module_id, false);
				PriceHistoryModules::forgetStats();

				return array('ok' => true, 'message' => sprintf(__('Price tracking is off for %s. Stored data is kept until you delete it.', 'content-egg'), $module_id));
			case 'track':
				TrackedItems::setTracked($module_id, true);
				PriceHistoryModules::forgetStats();

				return array('ok' => true, 'message' => sprintf(__('Price tracking is on for %s.', 'content-egg'), $module_id));
			default:
				$n = PriceHistoryModules::purge($module_id);

				return array('ok' => true, 'message' => sprintf(
					/* translators: 1: module name, 2: "3 price points", 3: "1 alert", 4: "0 price drops" */
					__('Deleted for %1$s: %2$s, %3$s, %4$s.', 'content-egg'),
					$module_id,
					sprintf(_n('%d price point', '%d price points', $n['points'], 'content-egg'), $n['points']),
					sprintf(_n('%d alert', '%d alerts', $n['alerts'], 'content-egg'), $n['alerts']),
					sprintf(_n('%d price drop', '%d price drops', $n['drops'], 'content-egg'), $n['drops'])
				));
		}
	}

	/**
	 * @param string $action hide | restore | delete | clear
	 * @param array  $args   id (a point) or unique_id and module_id (an item)
	 * @return array ok (bool), message (string)
	 */
	public static function apply(string $action, array $args): array
	{
		$model = PriceHistoryModel::model();

		if (!in_array($action, self::ACTIONS, true))
		{
			return array('ok' => false, 'message' => __('Unknown action.', 'content-egg'));
		}
		if (PriceHistoryModel::state() !== PriceHistoryModel::STATE_DONE)
		{
			return array('ok' => false, 'message' => __('The price history is being updated to the new table. Try again in a few minutes.', 'content-egg'));
		}

		$id = (int) ($args['id'] ?? 0);

		switch ($action)
		{
			case 'hide':
				$ok = $model->setVisibility($id, PriceHistoryModel::VIS_OWNER_HIDDEN);

				return array('ok' => $ok, 'message' => $ok ? __('The point is hidden. Charts and alerts ignore it.', 'content-egg') : __('The point could not be hidden.', 'content-egg'));
			case 'restore':
				$ok = $model->setVisibility($id, PriceHistoryModel::VIS_OWNER_KEPT);

				return array('ok' => $ok, 'message' => $ok ? __('The point is shown again and will not be hidden automatically.', 'content-egg') : __('The point could not be restored.', 'content-egg'));
			case 'delete':
				$ok = $model->deletePoint($id);

				return array('ok' => $ok, 'message' => $ok ? __('The point is deleted.', 'content-egg') : __('The point could not be deleted.', 'content-egg'));
			default:
				$n = $model->clearItem((string) ($args['unique_id'] ?? ''), (string) ($args['module_id'] ?? ''));

				return array('ok' => $n > 0, 'message' => $n > 0 ? sprintf(__('The history of this product is cleared (%d points).', 'content-egg'), $n) : __('There was nothing to clear.', 'content-egg'));
		}
	}

	/** One line per stored point, newest first, as CSV text. */
	public static function csv(string $unique_id, string $module_id): string
	{
		$out = "date,price,currency,stock,status\n";
		foreach (PriceHistoryModel::model()->itemPoints($unique_id, $module_id, 100000) as $p)
		{
			$out .= implode(',', array(
				$p['date'],
				number_format($p['price'], 2, '.', ''),
				(string) ($p['currency'] ?? ''),
				$p['in_stock'] ? 'in stock' : 'out of stock',
				self::statusWord($p['visibility']),
			)) . "\n";
		}

		return $out;
	}

	/** The state of a point in words that are the same in every language (the CSV is data, not interface). */
	public static function statusWord(int $visibility): string
	{
		switch ($visibility)
		{
			case PriceHistoryModel::VIS_AUTO_HIDDEN:
				return 'hidden (automatic)';
			case PriceHistoryModel::VIS_OWNER_HIDDEN:
				return 'hidden (by you)';
			case PriceHistoryModel::VIS_OWNER_KEPT:
				return 'shown (kept by you)';
			default:
				return 'shown';
		}
	}
}
