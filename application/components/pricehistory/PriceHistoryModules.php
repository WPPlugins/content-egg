<?php

namespace ContentEgg\application\components\pricehistory;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\models\PriceAlertModel;
use ContentEgg\application\models\PriceDropModel;
use ContentEgg\application\models\PriceHistoryModel;

/**
 * PriceHistoryModules class file
 *
 * The Modules panel of Content Egg > Price History: what is stored per module
 * (price points, products, alerts, Price drops rows) and deleting all of it for
 * one module, e.g. Amazon, whose program forbids price history and alerts.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceHistoryModules
{
	const STATS_TRANSIENT = 'cegg_ph_module_stats';
	const STATS_TTL = 600;
	const BATCH = 5000;

	/**
	 * @param array $opts For tests: active (module IDs).
	 * @return array module_id => products, points, alerts, drops (int), tracked (bool); sorted by module ID
	 */
	public static function stats(array $opts = array()): array
	{
		$counts = \get_transient(self::STATS_TRANSIENT);
		if (!is_array($counts))
		{
			$counts = self::count();
			\set_transient(self::STATS_TRANSIENT, $counts, self::STATS_TTL);
		}

		$active = isset($opts['active']) ? (array) $opts['active'] : ModuleManager::getInstance()->getParserModuleIdsByTypes('PRODUCT', true);
		$empty = array('products' => 0, 'points' => 0, 'alerts' => 0, 'drops' => 0);

		$out = array();
		foreach (array_unique(array_merge(array_map('strval', $active), array_keys($counts))) as $module_id)
		{
			$out[$module_id] = array_merge($empty, $counts[$module_id] ?? array());
			$out[$module_id]['tracked'] = !TrackedItems::isExcluded($module_id);
		}
		ksort($out, SORT_STRING);

		return $out;
	}

	public static function forgetStats(): void
	{
		\delete_transient(self::STATS_TRANSIENT);
	}

	/** @return array points, alerts, drops: rows deleted */
	public static function purge(string $module_id): array
	{
		$deleted = array('points' => 0, 'alerts' => 0, 'drops' => 0);
		if ($module_id === '')
		{
			return $deleted;
		}

		// A big site can take a while; a closed tab or a proxy timeout must not
		// stop it halfway. Clicking again resumes: the delete is idempotent.
		if (function_exists('ignore_user_abort'))
		{
			@ignore_user_abort(true);
		}
		if (function_exists('set_time_limit'))
		{
			@set_time_limit(0);
		}
		self::forgetStats();

		$history = PriceHistoryModel::model();
		// The float backup kept after the v2 swap has no id column.
		$tables = array(
			array('points', $history->tableName(), true),
			array('points', $history->stagingTable(), true),
			array('points', $history->legacyTable(), false),
			array('drops', PriceDropModel::model()->tableName(), true),
			array('alerts', PriceAlertModel::model()->tableName(), true),
		);

		foreach ($tables as list($key, $table, $has_id))
		{
			if (self::tableExists($table))
			{
				$deleted[$key] += $has_id ? self::deleteByIdCursor($table, $module_id) : self::deleteAll($table, $module_id);
			}
		}

		self::forgetStats();

		return $deleted;
	}

	/** Grouped counts per module from the tables that exist. */
	private static function count(): array
	{
		$db = PriceHistoryModel::model()->getDb();
		$counts = array();

		$table = PriceHistoryModel::model()->tableName();
		if (self::tableExists($table))
		{
			foreach ((array) $db->get_results('SELECT module_id, COUNT(*) AS points, COUNT(DISTINCT unique_id) AS products FROM ' . $table . ' GROUP BY module_id', \ARRAY_A) as $r)
			{
				$counts[(string) $r['module_id']]['points'] = (int) $r['points'];
				$counts[(string) $r['module_id']]['products'] = (int) $r['products'];
			}
		}

		foreach (array('alerts' => PriceAlertModel::model()->tableName(), 'drops' => PriceDropModel::model()->tableName()) as $key => $table)
		{
			if (!self::tableExists($table))
			{
				continue;
			}
			foreach ((array) $db->get_results('SELECT module_id, COUNT(*) AS n FROM ' . $table . ' GROUP BY module_id', \ARRAY_A) as $r)
			{
				$counts[(string) $r['module_id']][$key] = (int) $r['n'];
			}
		}

		return $counts;
	}

	/**
	 * Deletes in batches, walking the primary key: no index leads with
	 * module_id, so `DELETE ... WHERE module_id LIMIT n` would rescan the table
	 * from the start for every batch. The cursor scans it once in all.
	 */
	private static function deleteByIdCursor(string $table, string $module_id): int
	{
		$db = PriceHistoryModel::model()->getDb();
		$total = 0;
		$cursor = 0;
		while (true)
		{
			$ids = $db->get_col($db->prepare('SELECT id FROM ' . $table . ' WHERE id > %d AND module_id = %s ORDER BY id LIMIT ' . self::BATCH, $cursor, $module_id));
			if (!$ids)
			{
				break;
			}

			$ids = array_map('intval', $ids);
			$n = $db->query('DELETE FROM ' . $table . ' WHERE id IN (' . implode(',', $ids) . ')');
			if ($n === false)
			{
				break;
			}
			$total += (int) $n;
			$cursor = (int) end($ids);

			if (count($ids) < self::BATCH)
			{
				break;
			}
		}

		return $total;
	}

	/** A table without an id column: one statement, one scan. */
	private static function deleteAll(string $table, string $module_id): int
	{
		$db = PriceHistoryModel::model()->getDb();
		$n = $db->query($db->prepare('DELETE FROM ' . $table . ' WHERE module_id = %s', $module_id));

		return $n === false ? 0 : (int) $n;
	}

	private static function tableExists(string $table): bool
	{
		$db = PriceHistoryModel::model()->getDb();

		return (bool) $db->get_var($db->prepare('SHOW TABLES LIKE %s', $db->esc_like($table)));
	}
}
