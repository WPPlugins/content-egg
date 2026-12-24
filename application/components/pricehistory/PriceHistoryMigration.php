<?php

namespace ContentEgg\application\components\pricehistory;

defined('\ABSPATH') || exit;

use ContentEgg\application\admin\GeneralConfig;
use ContentEgg\application\models\PriceHistoryModel;

/**
 * PriceHistoryMigration class file
 *
 * Moves the history from the old float table to the decimal one without
 * locking it. The decimal layout is built in a staging table; background
 * batches copy the rows older than the start time, while every new point is
 * written to both tables. When the copy reaches the start time the tables are
 * swapped with one RENAME. The old table stays 30 days as a backup.
 *
 * State lives in the option PriceHistoryModel::SCHEMA_V2_OPTION:
 * state (copying|done), t0, cursor, raw (the old table has price_raw),
 * swap_date, legacy_dropped, error.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceHistoryMigration
{
	const BATCH_HOOK = 'cegg_price_history_migrate';
	const GROUP = 'cegg_price_history';
	const BATCH_ROWS = 5000;
	const LEGACY_KEEP_DAYS = 30;

	public static function init(): void
	{
		\add_action(self::BATCH_HOOK, array(__CLASS__, 'runWithinBudget'));
		\add_action('init', array(__CLASS__, 'ensureScheduled'), 20);
	}

	/** Existing sites only copy; a fresh install already has the decimal table. */
	public static function start(): void
	{
		if (PriceHistoryModel::state() !== null)
		{
			return;
		}

		$model = PriceHistoryModel::model();
		$db    = $model->getDb();
		$main  = $model->tableName();

		if (!$db->get_var($db->prepare('SHOW TABLES LIKE %s', array($db->esc_like($main)))))
		{
			return;
		}

		PriceHistoryModel::resetModeCache();
		if ($model->isV2())
		{
			self::save(array('state' => PriceHistoryModel::STATE_DONE));
			PriceHistoryModel::resetModeCache();

			return;
		}

		$first = $db->get_var('SELECT MIN(create_date) FROM ' . $main);
		$t0    = \current_time('mysql');
		self::ensureStaging();
		$raw = (bool) $db->get_var("SHOW COLUMNS FROM " . $main . " LIKE 'price_raw'");

		if (!$first)
		{
			self::save(array('state' => PriceHistoryModel::STATE_COPYING, 't0' => $t0, 'cursor' => $t0, 'raw' => $raw));
			PriceHistoryModel::resetModeCache();
			self::finalize(self::stateData());

			return;
		}

		self::save(array('state' => PriceHistoryModel::STATE_COPYING, 't0' => $t0, 'cursor' => $first, 'raw' => $raw));
		PriceHistoryModel::resetModeCache();
		self::schedule(0);
	}

	/**
	 * What one scheduled action does: batches back to back for a few seconds,
	 * so the copy does not wait a cron tick between slices. Stops when it is
	 * done or a batch failed (a failed one reschedules itself later).
	 */
	public static function runWithinBudget(): void
	{
		$seconds = (float) \apply_filters('cegg_price_history_batch_seconds', 10);
		$end = microtime(true) + $seconds;
		do
		{
			self::runBatch();
			$st = self::stateData();
		}
		while (($st['state'] ?? null) === PriceHistoryModel::STATE_COPYING && empty($st['error']) && microtime(true) < $end);
	}

	/** One batch: copies the next slice of rows older than t0, or swaps when none is left. */
	public static function runBatch(): void
	{
		$st = self::stateData();
		if (($st['state'] ?? null) !== PriceHistoryModel::STATE_COPYING)
		{
			return;
		}

		$cursor = (string) $st['cursor'];
		$t0     = (string) $st['t0'];
		if ($cursor >= $t0)
		{
			self::finalize($st);

			return;
		}

		$model = PriceHistoryModel::model();
		$db    = $model->getDb();
		$main  = $model->tableName();
		$stg   = $model->stagingTable();

		$boundary = $db->get_var($db->prepare(
			'SELECT create_date FROM ' . $main . ' WHERE create_date >= %s AND create_date < %s ORDER BY create_date ASC LIMIT 1 OFFSET %d',
			array($cursor, $t0, (int) \apply_filters('cegg_price_history_batch_rows', self::BATCH_ROWS))
		));
		if (!$boundary)
		{
			$boundary = $t0;
		}
		elseif ($boundary <= $cursor)
		{
			// More rows share one second than a batch holds.
			$boundary = gmdate('Y-m-d H:i:s', strtotime($cursor . ' UTC') + 1);
		}

		// A batch that died half way is simply done again.
		$db->query($db->prepare('DELETE FROM ' . $stg . ' WHERE create_date >= %s AND create_date < %s', array($cursor, $boundary)));

		$raw = !empty($st['raw']) ? 'price_raw' : 'NULL';
		$ok  = $db->query($db->prepare(
			'INSERT INTO ' . $stg . ' (unique_id, module_id, create_date, price, price_raw, price_old, price_old_date, post_id, is_latest)'
			. ' SELECT unique_id, module_id, create_date, price, ' . $raw . ', price_old, price_old_date, post_id, is_latest FROM ' . $main
			. ' WHERE create_date >= %s AND create_date < %s',
			array($cursor, $boundary)
		));

		if ($ok === false)
		{
			$st['error'] = (string) $db->last_error;
			self::save($st);
			self::schedule(300);

			return;
		}

		unset($st['error']);
		$st['cursor'] = $boundary;
		self::save($st);
		self::schedule(1);
	}

	/** While copying, a waiting batch must exist; an emptied queue would stall the move. */
	public static function ensureScheduled(): void
	{
		if (PriceHistoryModel::state() !== PriceHistoryModel::STATE_COPYING)
		{
			return;
		}
		if (!\is_admin() && !\wp_doing_cron() && !(defined('WP_CLI') && WP_CLI))
		{
			return;
		}

		self::schedule(0);
	}

	public static function clear(): void
	{
		if (function_exists('as_unschedule_all_actions'))
		{
			\as_unschedule_all_actions(self::BATCH_HOOK, null, self::GROUP);
		}
	}

	/** The old table is a backup for 30 days after the swap. */
	public static function dropLegacyIfDue(): void
	{
		$st = self::stateData();
		if (($st['state'] ?? null) !== PriceHistoryModel::STATE_DONE || empty($st['swap_date']) || !empty($st['legacy_dropped']))
		{
			return;
		}
		if (strtotime((string) $st['swap_date'] . ' UTC') + self::LEGACY_KEEP_DAYS * 86400 > strtotime(\current_time('mysql') . ' UTC'))
		{
			return;
		}

		$model = PriceHistoryModel::model();
		$model->getDb()->query('DROP TABLE IF EXISTS ' . $model->legacyTable());
		$st['legacy_dropped'] = true;
		self::save($st);
	}

	/**
	 * Rows the old table took between the start time and the moment both tables
	 * began to receive writes exist only there: copy them, then swap. The twin
	 * check allows for the float column: above 131072 it holds only every
	 * 0.0156, so 159999.99 is 159999.98 there.
	 */
	private static function finalize(array $st): void
	{
		$model  = PriceHistoryModel::model();
		$db     = $model->getDb();
		$main   = $model->tableName();
		$stg    = $model->stagingTable();
		$legacy = $model->legacyTable();

		$raw = !empty($st['raw']) ? 'm.price_raw' : 'NULL';
		$db->query($db->prepare(
			'INSERT INTO ' . $stg . ' (unique_id, module_id, create_date, price, price_raw, price_old, price_old_date, post_id, is_latest)'
			. ' SELECT m.unique_id, m.module_id, m.create_date, m.price, ' . $raw . ', m.price_old, m.price_old_date, m.post_id, m.is_latest FROM ' . $main . ' m'
			. ' WHERE m.create_date >= %s AND NOT EXISTS (SELECT 1 FROM ' . $stg . ' s WHERE s.unique_id = m.unique_id AND s.module_id = m.module_id AND s.create_date = m.create_date AND ABS(s.price - m.price) <= GREATEST(0.005, m.price * 0.000001))',
			array((string) $st['t0'])
		));

		$ok = $db->query('RENAME TABLE `' . $main . '` TO `' . $legacy . '`, `' . $stg . '` TO `' . $main . '`');
		if ($ok === false)
		{
			$st['error'] = (string) $db->last_error;
			self::save($st);
			self::schedule(300);

			return;
		}

		unset($st['error'], $st['cursor']);
		$st['state']     = PriceHistoryModel::STATE_DONE;
		$st['swap_date'] = \current_time('mysql');
		self::save($st);
		PriceHistoryModel::resetModeCache();
	}

	private static function ensureStaging(): void
	{
		$model = PriceHistoryModel::model();
		$db    = $model->getDb();
		if ($db->get_var($db->prepare('SHOW TABLES LIKE %s', array($db->esc_like($model->stagingTable())))))
		{
			return;
		}

		require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
		\dbDelta($model->getDump());
	}

	/** Pending only: the running action is in-progress, and would hide its own successor. */
	private static function schedule(int $delay): void
	{
		if (!\apply_filters('cegg_price_history_migration_schedule', true))
		{
			return;
		}

		try
		{
			if (function_exists('as_schedule_single_action'))
			{
				$pending = function_exists('as_get_scheduled_actions') ? \as_get_scheduled_actions(array(
					'hook' => self::BATCH_HOOK,
					'group' => self::GROUP,
					'status' => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => 1,
				), 'ids') : array();

				if (!$pending)
				{
					\as_schedule_single_action(time() + $delay, self::BATCH_HOOK, array(), self::GROUP);
				}
			}
			elseif (function_exists('wp_schedule_single_event') && !\wp_next_scheduled(self::BATCH_HOOK))
			{
				\wp_schedule_single_event(time() + max(1, $delay), self::BATCH_HOOK);
			}
		}
		catch (\Throwable $e)
		{
			return;
		}
	}

	private static function stateData(): array
	{
		$o = \get_option(PriceHistoryModel::SCHEMA_V2_OPTION);

		return is_array($o) ? $o : array();
	}

	private static function save(array $state): void
	{
		\update_option(PriceHistoryModel::SCHEMA_V2_OPTION, $state);
	}

	/**
	 * The retention setting's old default was 180 days; the year tab needs 365.
	 * A value the owner chose is left alone.
	 *
	 * @param array $stored The stored General settings.
	 */
	public static function raiseRetention(array $stored): array
	{
		if (isset($stored['price_history_days']) && (int) $stored['price_history_days'] === 180)
		{
			$stored['price_history_days'] = 365;
		}

		return $stored;
	}
}
