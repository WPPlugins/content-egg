<?php

namespace ContentEgg\application\components\pricedrops;

defined('\ABSPATH') || exit;

use ContentEgg\application\admin\GeneralConfig;
use ContentEgg\application\components\pricehistory\PriceSeries;
use ContentEgg\application\components\pricehistory\TrackedItems;
use ContentEgg\application\helpers\CurrencyHelper;
use ContentEgg\application\models\PriceDropModel;
use ContentEgg\application\models\PriceHistoryModel;

/**
 * PriceDropIndex class file
 *
 * Keeps the drops table in step with the stored prices: an offer is
 * re-evaluated when a price is saved for it and by the daily maintenance. The
 * rule itself is PriceDropRule.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceDropIndex
{
	const SERIES_DAYS = 180;
	// A drop older than this is of no use to any "Dropped within" choice.
	const KEEP_DAYS = 90;
	const MIN_HISTORY_CHOICES = array(7, 14, 30);
	// The update that wrote a point also stamps the item: only a check this much
	// later counts as the price having been confirmed.
	const CONFIRM_MARGIN = 3600;

	const BACKFILL_HOOK = 'cegg_price_drops_backfill';
	// state (running|done) and the last history id handled.
	const BACKFILL_OPTION = 'cegg_price_drops_backfill';
	// The last drops row the daily walk handled (0 = start from the top).
	const CURSOR_OPTION = 'cegg_price_drops_cursor';
	const WALK_BATCH = 200;
	const BACKFILL_BATCH = 500;

	public static function init(): void
	{
		\add_action(self::BACKFILL_HOOK, array(__CLASS__, 'runBackfill'));
		\add_action('init', array(__CLASS__, 'ensureBackfillScheduled'), 20);
		\add_action('transition_post_status', array(__CLASS__, 'onTransition'), 10, 3);
		\add_action('deleted_post', array(__CLASS__, 'repoint'));
	}

	/**
	 * Re-evaluates one offer and writes or removes its row.
	 *
	 * $item is the Content Egg item array (currency, ean, last_update as a GMT
	 * timestamp); null means the offer is gone. $opts is for tests: today
	 * (Y-m-d), convert (price, from, to).
	 */
	public static function refreshOffer(string $unique_id, string $module_id, ?array $item, array $opts = array()): void
	{
		$model = PriceDropModel::model();
		if ($item === null)
		{
			$model->forget($unique_id, $module_id);

			return;
		}

		$today = isset($opts['today']) ? (string) $opts['today'] : (string) \current_time('Y-m-d');
		$from = gmdate('Y-m-d', (int) strtotime($today . ' UTC') - self::SERIES_DAYS * 86400);
		$currency = strtoupper((string) ($item['currencyCode'] ?? ''));
		$convert = isset($opts['convert']) ? $opts['convert'] : array(CurrencyHelper::class, 'convertCurrency');
		$to_item = self::converter($currency, $convert);

		$points = PriceHistoryModel::model()->points($unique_id, $module_id, $from);
		$series = PriceSeries::daily($points, $from, $today, $to_item);
		$drop = $series ? PriceDropRule::evaluate($series, $today, self::minHistory()) : null;
		if ($drop === null || $drop['drop_date'] < gmdate('Y-m-d', (int) strtotime($today . ' UTC') - self::KEEP_DAYS * 86400))
		{
			$model->forget($unique_id, $module_id);

			return;
		}

		$post_id = $model->latestPostFor($unique_id, $module_id);
		if (!$post_id)
		{
			$model->forget($unique_id, $module_id);

			return;
		}

		$saving = round($drop['usual'] - $drop['price'], 2);
		$saving_usd = ($currency === '' || $currency === 'USD') ? $saving : round((float) call_user_func($convert, $saving, $currency, 'USD'), 2);

		$model->upsert(array(
			'unique_id' => $unique_id,
			'module_id' => $module_id,
			'post_id' => $post_id,
			'price' => $drop['price'],
			'usual' => $drop['usual'],
			'currency_code' => $currency !== '' ? $currency : null,
			'discount' => $drop['discount'],
			'saving_usd' => $saving_usd,
			'drop_date' => $drop['drop_date'],
			'lowest_90' => $drop['lowest_90'] ? 1 : 0,
			'confirmed' => self::confirmed($drop['discount'], $points, $item) ? 1 : 0,
			'ean' => trim((string) ($item['ean'] ?? '')),
			'range_json' => json_encode($drop['range']),
			'updated' => \current_time('mysql'),
		));
	}

	/**
	 * After PriceHistoryModel::saveData(): refreshes the offers that got a new
	 * point and the offers that already have a row (their price check may have
	 * confirmed or dropped them). Never breaks the history write.
	 *
	 * @param array    $data     The items saved for the module.
	 * @param string[] $changed  unique_ids that got a new point.
	 */
	public static function afterSave(array $data, string $module_id, array $changed): void
	{
		if (!PriceDropModel::schemaReady())
		{
			return;
		}

		try
		{
			$ids = array();
			foreach ($data as $d)
			{
				if (!empty($d['unique_id']) && !TrackedItems::historyOnly($d))
				{
					$ids[] = (string) $d['unique_id'];
				}
			}
			if (!$ids)
			{
				return;
			}

			$todo = array_flip(array_merge(array_map('strval', $changed), PriceDropModel::model()->existingKeys($module_id, $ids)));
			foreach ($data as $d)
			{
				if (!empty($d['unique_id']) && !TrackedItems::historyOnly($d) && isset($todo[(string) $d['unique_id']]))
				{
					self::refreshOffer((string) $d['unique_id'], $module_id, $d);
				}
			}
		}
		catch (\Throwable $e)
		{
			return;
		}
	}

	// ------------------------------------------------------------------
	// Daily walk, backfill, post cleanup
	// ------------------------------------------------------------------

	/**
	 * Re-evaluates the table's rows (the window slides and offers change):
	 * first drops what is older than the "Dropped within" choices can show,
	 * then walks the rest from a stored cursor, in batches, within a time
	 * budget. Returns how many rows were looked at.
	 *
	 * $opts is for tests: today, convert, item (uid, mid, post_id => ?array).
	 */
	public static function reevaluate(float $seconds = 20.0, array $opts = array()): int
	{
		$model = PriceDropModel::model();
		$db = $model->getDb();
		$table = $model->tableName();
		$today = isset($opts['today']) ? (string) $opts['today'] : (string) \current_time('Y-m-d');
		$db->query($db->prepare('DELETE FROM ' . $table . ' WHERE drop_date < %s', array(gmdate('Y-m-d', (int) strtotime($today . ' UTC') - self::KEEP_DAYS * 86400))));

		$end = microtime(true) + $seconds;
		$done = 0;
		do
		{
			$cursor = (int) \get_option(self::CURSOR_OPTION, 0);
			$rows = (array) $db->get_results($db->prepare(
				'SELECT id, unique_id, module_id, post_id FROM ' . $table . ' WHERE id > %d ORDER BY id LIMIT %d',
				array($cursor, self::WALK_BATCH)
			), \ARRAY_A);

			if (!$rows)
			{
				\update_option(self::CURSOR_OPTION, 0, false);
				break;
			}

			foreach ($rows as $row)
			{
				self::refreshFromStore((string) $row['unique_id'], (string) $row['module_id'], (int) $row['post_id'], $opts);
				$cursor = (int) $row['id'];
				$done++;
			}
			self::release(array_column($rows, 'post_id'), $opts);
			\update_option(self::CURSOR_OPTION, $cursor, false);
		}
		while (count($rows) === self::WALK_BATCH && microtime(true) < $end);

		return $done;
	}

	/** One-time fill for a site that updates to the table: runs in the background. */
	public static function startBackfill(): void
	{
		\update_option(self::BACKFILL_OPTION, array('state' => 'running', 'cursor' => 0), false);
		self::scheduleBackfill(0);
	}

	/** While it runs, a waiting action must exist (an emptied queue would stall it). */
	public static function ensureBackfillScheduled(): void
	{
		$st = \get_option(self::BACKFILL_OPTION);
		if (!is_array($st) || ($st['state'] ?? '') !== 'running')
		{
			return;
		}
		if (!\is_admin() && !\wp_doing_cron() && !(defined('WP_CLI') && WP_CLI))
		{
			return;
		}

		self::scheduleBackfill(0);
	}

	public static function clear(): void
	{
		if (function_exists('as_unschedule_all_actions'))
		{
			\as_unschedule_all_actions(self::BACKFILL_HOOK, null, \ContentEgg\application\components\pricehistory\PriceHistoryMigration::GROUP);
		}
	}

	/**
	 * What one scheduled action does: batches back to back for a few seconds.
	 * Offers whose newest price point is within 90 days are candidates (an
	 * older last change cannot be a drop a block can still show).
	 *
	 * $opts is for tests: seconds, batch, today, convert, item.
	 */
	public static function runBackfill(array $opts = array()): void
	{
		$st = \get_option(self::BACKFILL_OPTION);
		if (!is_array($st) || ($st['state'] ?? '') !== 'running')
		{
			return;
		}

		$history = PriceHistoryModel::model();
		// The copy to the decimal table has to finish first: the old table has
		// no stock status or visibility to read.
		if (PriceHistoryModel::state() !== PriceHistoryModel::STATE_DONE || !$history->isV2())
		{
			self::scheduleBackfill(300);

			return;
		}

		$seconds = isset($opts['seconds']) ? (float) $opts['seconds'] : (float) \apply_filters('cegg_price_drops_batch_seconds', 10);
		$batch = isset($opts['batch']) ? (int) $opts['batch'] : self::BACKFILL_BATCH;
		$today = isset($opts['today']) ? (string) $opts['today'] : (string) \current_time('Y-m-d');
		$cutoff = gmdate('Y-m-d H:i:s', (int) strtotime($today . ' 00:00:00 UTC') - self::KEEP_DAYS * 86400);
		$db = $history->getDb();
		$end = microtime(true) + $seconds;

		do
		{
			$rows = (array) $db->get_results($db->prepare(
				'SELECT id, unique_id, module_id, post_id FROM ' . $history->tableName()
				. ' WHERE id > %d AND is_latest = 1 AND create_date >= %s AND stock_status <> -1 AND visibility IN (0,3) ORDER BY id LIMIT %d',
				array((int) ($st['cursor'] ?? 0), $cutoff, $batch)
			), \ARRAY_A);

			foreach ($rows as $row)
			{
				self::refreshFromStore((string) $row['unique_id'], (string) $row['module_id'], (int) $row['post_id'], $opts);
				$st['cursor'] = (int) $row['id'];
			}
			self::release(array_column($rows, 'post_id'), $opts);

			if (count($rows) < $batch)
			{
				$st['state'] = 'done';
			}
			\update_option(self::BACKFILL_OPTION, $st, false);
		}
		while (($st['state'] ?? '') === 'running' && microtime(true) < $end);

		if (($st['state'] ?? '') === 'running')
		{
			self::scheduleBackfill(1);
		}
	}

	/** A post leaving "publish" hands its offers on; becoming published changes nothing here. */
	public static function onTransition($new_status, $old_status, $post): void
	{
		if ($old_status === 'publish' && $new_status !== 'publish' && is_object($post) && !empty($post->ID))
		{
			self::repoint((int) $post->ID);
		}
	}

	/**
	 * The offers whose row points at $post_id: each moves to another published
	 * post that holds it, or its row goes.
	 *
	 * $opts is for tests (item, today, convert).
	 */
	public static function repoint(int $post_id, array $opts = array()): void
	{
		if (!PriceDropModel::schemaReady() && !isset($opts['item']))
		{
			return;
		}

		try
		{
			$model = PriceDropModel::model();
			$db = $model->getDb();
			$rows = (array) $db->get_results($db->prepare('SELECT unique_id, module_id FROM ' . $model->tableName() . ' WHERE post_id = %d', array($post_id)), \ARRAY_A);
			foreach ($rows as $row)
			{
				$other = $model->latestPostFor((string) $row['unique_id'], (string) $row['module_id']);
				if (!$other || $other === $post_id)
				{
					$model->forget((string) $row['unique_id'], (string) $row['module_id']);
					continue;
				}
				self::refreshFromStore((string) $row['unique_id'], (string) $row['module_id'], $other, $opts);
			}
		}
		catch (\Throwable $e)
		{
			return;
		}
	}

	/** The item from the post's stored data, then a full re-evaluation; a missing item removes the row. */
	private static function refreshFromStore(string $unique_id, string $module_id, int $post_id, array $opts): void
	{
		// A module that was switched off has no drops to show: its rows go.
		$active = self::activeModules($opts);
		if ($active !== null && !in_array($module_id, $active, true))
		{
			PriceDropModel::model()->forget($unique_id, $module_id);

			return;
		}

		$item = isset($opts['item'])
			? call_user_func($opts['item'], $unique_id, $module_id, $post_id)
			: \ContentEgg\application\components\ContentManager::getProductbyUniqueId($unique_id, $module_id, $post_id);

		self::refreshOffer($unique_id, $module_id, is_array($item) ? $item : null, $opts);
	}

	/**
	 * After the offers of a post are removed (the post's data was saved without
	 * them, or deleted): a row that sits on this post moves to another published
	 * post that holds the offer, or goes. Never breaks the save.
	 *
	 * @param array[] $items The removed items.
	 */
	public static function afterRemoved(array $items, string $module_id, int $post_id, array $opts = array()): void
	{
		if (!PriceDropModel::schemaReady() && !isset($opts['item']))
		{
			return;
		}

		try
		{
			$model = PriceDropModel::model();
			foreach ($items as $item)
			{
				$uid = (string) ($item['unique_id'] ?? '');
				if ($uid === '')
				{
					continue;
				}
				$row = $model->get($uid, $module_id);
				if (!$row || (int) $row['post_id'] !== $post_id)
				{
					continue;
				}

				$other = $model->latestPostFor($uid, $module_id, $post_id);
				if (!$other)
				{
					$model->forget($uid, $module_id);
					continue;
				}
				self::refreshFromStore($uid, $module_id, $other, $opts);
			}
		}
		catch (\Throwable $e)
		{
			return;
		}
	}

	/** Module ids that are active affiliate parsers; null when that cannot be asked (tests). */
	private static function activeModules(array $opts): ?array
	{
		if (isset($opts['active']))
		{
			return array_values((array) $opts['active']);
		}
		if (!class_exists('\\ContentEgg\\application\\components\\ModuleManager'))
		{
			return null;
		}

		return array_keys(\ContentEgg\application\components\ModuleManager::getInstance()->getAffiliateParsers(true, true));
	}

	/**
	 * A batch reads every post it touches through ContentManager, which keeps the
	 * view data and the post's meta in memory for the rest of the request. A
	 * long walk would grow without bound, so each batch lets go of what it loaded.
	 *
	 * @param array $post_ids Posts the batch touched.
	 */
	private static function release(array $post_ids, array $opts): void
	{
		$post_ids = array_values(array_unique(array_map('intval', $post_ids)));

		if (isset($opts['release']))
		{
			call_user_func($opts['release'], $post_ids);

			return;
		}

		if (class_exists('\\ContentEgg\\application\\components\\ContentManager'))
		{
			\ContentEgg\application\components\ContentManager::resetViewDataCache();
		}
		foreach ($post_ids as $id)
		{
			\wp_cache_delete($id, 'post_meta');
		}
	}

	private static function scheduleBackfill(int $delay): void
	{
		try
		{
			if (function_exists('as_schedule_single_action'))
			{
				$group = \ContentEgg\application\components\pricehistory\PriceHistoryMigration::GROUP;
				$pending = function_exists('as_get_scheduled_actions') ? \as_get_scheduled_actions(array(
					'hook' => self::BACKFILL_HOOK,
					'group' => $group,
					'status' => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => 1,
				), 'ids') : array();

				if (!$pending)
				{
					\as_schedule_single_action(time() + $delay, self::BACKFILL_HOOK, array(), $group);
				}
			}
		}
		catch (\Throwable $e)
		{
			return;
		}
	}

	/**
	 * function (float $price, ?string $point_currency): float - a point's price
	 * in the item's currency (a shop that changed currency keeps one line).
	 */
	public static function converter(string $currency, $convert = null): callable
	{
		$convert = $convert ?: array(CurrencyHelper::class, 'convertCurrency');

		return function ($price, $point_currency) use ($convert, $currency) {
			$source = $point_currency ? strtoupper((string) $point_currency) : $currency;

			return ($source && $currency && $source !== $currency) ? (float) call_user_func($convert, $price, $source, $currency) : $price;
		};
	}

	public static function minHistory(): int
	{
		$days = (int) GeneralConfig::getInstance()->option('price_drops_min_history');

		return in_array($days, self::MIN_HISTORY_CHOICES, true) ? $days : self::MIN_HISTORY_CHOICES[0];
	}

	/**
	 * A discount from PriceDropRule::GLITCH_PCT up counts only when the offer
	 * was checked again after the newest price point was written (an unchanged
	 * price writes no point, so a later check is the only confirmation).
	 * The item's last_update is a GMT timestamp, point dates are site time.
	 */
	private static function confirmed(int $discount, array $points, array $item): bool
	{
		if (!PriceDropRule::needsConfirmation($discount))
		{
			return true;
		}

		$newest = null;
		foreach ($points as $p)
		{
			if (!empty($p['visible']) && !empty($p['in_stock']))
			{
				$newest = $p['date'];
			}
		}
		if ($newest === null)
		{
			return false;
		}

		$point_gmt = (int) strtotime(\get_gmt_from_date((string) $newest) . ' UTC');

		return (int) ($item['last_update'] ?? 0) >= $point_gmt + self::CONFIRM_MARGIN;
	}
}
