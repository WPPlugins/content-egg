<?php

namespace ContentEgg\application\models;

defined('\ABSPATH') || exit;

/**
 * PriceAlertDailyModel class file
 *
 * One row per day with the alert counters the admin screen reads.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceAlertDailyModel extends Model
{

	const METRICS = array('signups', 'confirmed', 'sent', 'failed', 'clicks', 'unsubscribed');

	public function tableName()
	{
		return $this->getDb()->prefix . 'cegg_price_alert_daily';
	}

	public function getDump()
	{
		return "CREATE TABLE " . $this->tableName() . " (
                    stat_date date NOT NULL,
                    signups int(10) unsigned NOT NULL DEFAULT 0,
                    confirmed int(10) unsigned NOT NULL DEFAULT 0,
                    sent int(10) unsigned NOT NULL DEFAULT 0,
                    failed int(10) unsigned NOT NULL DEFAULT 0,
                    clicks int(10) unsigned NOT NULL DEFAULT 0,
                    unsubscribed int(10) unsigned NOT NULL DEFAULT 0,
                    PRIMARY KEY  (stat_date)
                    ) $this->charset_collate;";
	}

	public static function model($className = __CLASS__)
	{
		return parent::model($className);
	}

	/**
	 * Adds to today's counter. A stats write must never affect delivery, so
	 * nothing here throws.
	 */
	public function bump($metric, $by = 1)
	{
		// The table arrives with the schema upgrade; before it, there is nothing to write to.
		if (!PriceAlertModel::schemaReady())
			return;

		$by = (int) $by;
		if (!in_array($metric, self::METRICS, true) || $by < 1)
			return;

		try
		{
			// Same clock as the alert columns (current_time), not UTC.
			$date = substr(\current_time('mysql'), 0, 10);
			$db = $this->getDb();
			$db->query($db->prepare(
				'INSERT INTO ' . $this->tableName() . ' (stat_date, ' . $metric . ') VALUES (%s, %d)
				ON DUPLICATE KEY UPDATE ' . $metric . ' = ' . $metric . ' + VALUES(' . $metric . ')',
				$date,
				$by
			));
		}
		catch (\Throwable $e)
		{
			return;
		}
	}

	/**
	 * Drops the days before a Y-m-d date.
	 */
	public function prune($before)
	{
		$db = $this->getDb();
		$db->query($db->prepare('DELETE FROM ' . $this->tableName() . ' WHERE stat_date < %s', $before));
	}

	/**
	 * Rows between two Y-m-d dates, inclusive, keyed by date. Days with no
	 * activity have no row.
	 */
	public function range($from, $to)
	{
		$db = $this->getDb();
		$rows = $db->get_results(
			$db->prepare('SELECT * FROM ' . $this->tableName() . ' WHERE stat_date BETWEEN %s AND %s ORDER BY stat_date', $from, $to),
			ARRAY_A
		);

		$out = array();
		foreach ((array) $rows as $row)
		{
			$date = $row['stat_date'];
			unset($row['stat_date']);
			$out[$date] = array_map('intval', $row);
		}

		return $out;
	}

	/**
	 * Fills signups and sent from the alert table, one grouped query each, for
	 * rows created or finished since $since (Y-m-d). It sets the day's value
	 * rather than adding to it, so running it twice changes nothing. Rows of
	 * people who unsubscribed were deleted, so signups are a lower bound.
	 */
	public function backfill($since)
	{
		$db = $this->getDb();
		$alerts = PriceAlertModel::model()->tableName();
		$table = $this->tableName();
		$since = substr($since, 0, 10) . ' 00:00:00';

		$db->query($db->prepare(
			"INSERT INTO {$table} (stat_date, signups)
			SELECT DATE(create_date), COUNT(*) FROM {$alerts} WHERE create_date >= %s GROUP BY DATE(create_date)
			ON DUPLICATE KEY UPDATE signups = VALUES(signups)",
			$since
		));

		// Unfinished rows keep the zero date, which the range test excludes.
		$db->query($db->prepare(
			"INSERT INTO {$table} (stat_date, sent)
			SELECT DATE(complet_date), COUNT(*) FROM {$alerts} WHERE status = " . PriceAlertModel::STATUS_DELETED . " AND complet_date >= %s GROUP BY DATE(complet_date)
			ON DUPLICATE KEY UPDATE sent = VALUES(sent)",
			$since
		));
	}
}
