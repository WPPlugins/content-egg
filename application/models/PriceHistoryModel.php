<?php

namespace ContentEgg\application\models;

defined('\ABSPATH') || exit;

use ContentEgg\application\admin\GeneralConfig;
use ContentEgg\application\components\ContentProduct;
use ContentEgg\application\components\OfferCondition;
use ContentEgg\application\components\pricedrops\PriceDropIndex;
use ContentEgg\application\components\pricehistory\OutlierRule;
use ContentEgg\application\components\pricehistory\PointRecorder;
use ContentEgg\application\helpers\TextHelper;

/**
 * PriceHistoryModel class file
 *
 * Two table layouts exist side by side during an upgrade: the old float table
 * (no id, no stock status) and the decimal one. isV2() says which one the main
 * table is; while the copy between them runs, writes go to both.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceHistoryModel extends Model
{
	// visibility column: 0 and 3 count, 1 and 2 are hidden
	const VIS_SHOWN = 0;
	const VIS_AUTO_HIDDEN = 1;
	const VIS_OWNER_HIDDEN = 2;
	const VIS_OWNER_KEPT = 3;

	// array('state' => 'copying'|'done', ...): where the move to the decimal table is
	const SCHEMA_V2_OPTION = 'cegg_price_history_schema';
	const STATE_COPYING = 'copying';
	const STATE_DONE = 'done';
	// where the last pruning run stopped: array('u' => unique_id, 'm' => module_id)
	const PRUNE_CURSOR_OPTION = 'cegg_price_history_prune_cursor';
	const PRUNE_BATCH = 200;

	/** SQL for rows that count as a price: in stock and not hidden. */
	const COUNTED_SQL = 'stock_status <> -1 AND visibility IN (0,3)';
	/** SQL for rows the owner and the outlier rule left visible; a sold-out point is one of them. */
	const VISIBLE_SQL = 'visibility IN (0,3)';

	private static $v2 = null;

	public function tableName()
	{
		return $this->getDb()->prefix . 'cegg_price_history';
	}

	/** The decimal table the copy fills while the float table is still the main one. */
	public function stagingTable()
	{
		return $this->getDb()->prefix . 'cegg_price_history_v2';
	}

	/** The float table kept as a backup after the swap. */
	public function legacyTable()
	{
		return $this->getDb()->prefix . 'cegg_price_history_legacy';
	}

	public static function state(): ?string
	{
		$o = \get_option(self::SCHEMA_V2_OPTION);

		return is_array($o) && isset($o['state']) ? (string) $o['state'] : null;
	}

	public static function resetModeCache(): void
	{
		self::$v2 = null;
	}

	/**
	 * Whether the main table has the decimal layout. A site that has not been
	 * upgraded yet has no stored state; its table is told apart by a column.
	 */
	public function isV2(): bool
	{
		if (self::$v2 !== null)
		{
			return self::$v2;
		}

		$state = self::state();
		if ($state === self::STATE_DONE)
		{
			return self::$v2 = true;
		}
		if ($state === self::STATE_COPYING)
		{
			return self::$v2 = false;
		}

		$col = $this->getDb()->get_var("SHOW COLUMNS FROM " . $this->tableName() . " LIKE 'visibility'");

		return self::$v2 = !empty($col);
	}

	/**
	 * Tables a new point is written to, each with whether it has the decimal layout.
	 *
	 * @return array[] array(table, is_v2)
	 */
	private function writeTargets(): array
	{
		if ($this->isV2())
		{
			return array(array($this->tableName(), true));
		}
		if (self::state() === self::STATE_COPYING)
		{
			return array(array($this->tableName(), false), array($this->stagingTable(), true));
		}

		return array(array($this->tableName(), false));
	}

	/**
	 * The table the dump creates. While a float table is the main one, the
	 * decimal layout goes to the staging table, so dbDelta never alters the
	 * live table.
	 */
	private function dumpTableName(): string
	{
		$main = $this->tableName();
		$state = self::state();
		if ($state === self::STATE_DONE)
		{
			return $main;
		}
		if ($state === self::STATE_COPYING)
		{
			return $this->stagingTable();
		}

		$db = $this->getDb();
		if (!$db->get_var($db->prepare('SHOW TABLES LIKE %s', array($db->esc_like($main)))))
		{
			return $main;
		}

		return $db->get_var("SHOW COLUMNS FROM " . $main . " LIKE 'visibility'") ? $main : $this->stagingTable();
	}

	public function getDump()
	{

		return "CREATE TABLE " . $this->dumpTableName() . " (
                    id bigint(20) unsigned NOT NULL auto_increment,
                    unique_id varchar(255) NOT NULL,
                    module_id varchar(255) NOT NULL,
                    create_date datetime NOT NULL,
                    price decimal(14,2) NOT NULL,
                    price_raw decimal(14,2) DEFAULT NULL,
                    price_old decimal(14,2) DEFAULT NULL,
                    price_old_date datetime DEFAULT NULL,
                    post_id bigint(20) unsigned DEFAULT NULL,
                    is_latest tinyint(1) DEFAULT 0,
                    stock_status tinyint(1) NOT NULL DEFAULT 1,
                    currency_code char(3) DEFAULT NULL,
                    visibility tinyint(1) NOT NULL DEFAULT 0,
                    PRIMARY KEY  (id),
                    KEY item_date (unique_id(80),module_id(30),create_date),
                    KEY create_date (create_date),
                    KEY price (price),
                    KEY price_old (price_old),
                    KEY is_latest (is_latest)
                    ) $this->charset_collate;";
	}

	public static function model($className = __CLASS__)
	{
		return parent::model($className);
	}

	/**
	 * Writes one point to every table that takes it. An out-of-stock point has
	 * no place in the float table, which has no stock column.
	 */
	public function save(array $item)
	{
		$item['is_latest'] = 1;
		if (empty($item['create_date']))
		{
			$item['create_date'] = \current_time('mysql');
		}

		$in_stock = !isset($item['stock_status']) || (int) $item['stock_status'] !== PointRecorder::OUT_OF_STOCK;

		if ($in_stock && empty($item['price_old']))
		{
			$old_data = $this->getOldPrice($item['unique_id'], $item['module_id']);
			if ($old_data)
			{
				$item['price_old']      = $old_data['price'];
				$item['price_old_date'] = $old_data['create_date'];
			}
		}

		foreach ($this->writeTargets() as $target)
		{
			list($table, $is_v2) = $target;
			$row = $item;
			if ($is_v2)
			{
				$row += array('stock_status' => PointRecorder::IN_STOCK, 'visibility' => self::VIS_SHOWN);
			}
			else
			{
				if (!$in_stock)
				{
					continue;
				}
				unset($row['stock_status'], $row['currency_code'], $row['visibility']);
			}

			$this->getDb()->update($table, array('is_latest' => 0), array(
				'unique_id' => $item['unique_id'],
				'module_id' => $item['module_id']
			));
			$this->getDb()->insert($table, $row);
		}

		\do_action('content_egg_price_history_save', $item);

		return true;
	}

	/**
	 * Every stored point of an item, newest first, hidden ones included: what the admin page lists.
	 * Decimal table only; the old one has no ids to act on.
	 *
	 * @return array[] points (see toPoint) with id
	 */
	public function itemPoints(string $unique_id, string $module_id, int $limit = 500): array
	{
		return $this->isV2() && self::state() === self::STATE_DONE ? $this->lastPoints($unique_id, $module_id, $limit) : array();
	}

	/** Changes are made only on the finished decimal table, never during the copy. */
	private function canEdit(): bool
	{
		return self::state() === self::STATE_DONE && $this->isV2();
	}

	/**
	 * The owner's ruling on one point: hidden by the owner, or kept (the outlier
	 * rule never hides a kept point again).
	 */
	public function setVisibility(int $id, int $visibility): bool
	{
		if ($id < 1 || !$this->canEdit() || !in_array($visibility, array(self::VIS_OWNER_HIDDEN, self::VIS_OWNER_KEPT), true))
		{
			return false;
		}

		return $this->getDb()->update($this->tableName(), array('visibility' => $visibility), array('id' => $id)) !== false;
	}

	/** Deletes one point. If it was the item's latest, the next newest one becomes the latest. */
	public function deletePoint(int $id): bool
	{
		if ($id < 1 || !$this->canEdit())
		{
			return false;
		}

		$db  = $this->getDb();
		$t   = $this->tableName();
		$row = $db->get_row($db->prepare('SELECT unique_id, module_id, is_latest FROM ' . $t . ' WHERE id = %d', array($id)), \ARRAY_A);
		if (!$row)
		{
			return false;
		}

		$db->delete($t, array('id' => $id));

		if (!empty($row['is_latest']))
		{
			$next = $db->get_row($db->prepare(
				'SELECT id FROM ' . $t . ' WHERE unique_id = %s AND module_id = %s ORDER BY create_date DESC, id DESC LIMIT 1',
				array($row['unique_id'], $row['module_id'])
			), \ARRAY_A);
			if ($next)
			{
				$db->update($t, array('is_latest' => 1), array('id' => (int) $next['id']));
			}
		}

		return true;
	}

	/** Deletes the whole history of one item. */
	public function clearItem(string $unique_id, string $module_id): int
	{
		if ($unique_id === '' || $module_id === '' || !$this->canEdit())
		{
			return 0;
		}

		return (int) $this->getDb()->delete($this->tableName(), array('unique_id' => $unique_id, 'module_id' => $module_id));
	}

	/**
	 * Deletes points older than $days, except for each item the newest visible
	 * point before the cutoff: it is the price in force when the retention
	 * window opens (a sold-out point is that price too: the product was out of
	 * stock). Decimal table only.
	 *
	 * Works through the items in key order, 200 at a time, so no statement is
	 * big; a run stops at its time budget and the next one continues after the
	 * last item done (the cursor option), so a table of millions of old rows
	 * is trimmed over a few days without one long DELETE.
	 *
	 * @param float $seconds Time budget of this run.
	 * @return int rows deleted
	 */
	public function pruneOlderThan(int $days, float $seconds = 20.0): int
	{
		if (!$this->isV2() || $days < 1)
		{
			return 0;
		}

		$db      = $this->getDb();
		$t       = $this->tableName();
		$cutoff  = $this->localCutoff($days);
		$end     = microtime(true) + $seconds;
		$cursor  = \get_option(self::PRUNE_CURSOR_OPTION);
		$u       = is_array($cursor) && isset($cursor['u']) ? (string) $cursor['u'] : '';
		$m       = is_array($cursor) && isset($cursor['m']) ? (string) $cursor['m'] : '';
		$deleted = 0;

		do
		{
			$items = (array) $db->get_results($db->prepare(
				'SELECT DISTINCT unique_id, module_id FROM ' . $t . ' WHERE create_date < %s AND (unique_id > %s OR (unique_id = %s AND module_id > %s)) ORDER BY unique_id, module_id LIMIT %d',
				array($cutoff, $u, $u, $m, self::PRUNE_BATCH)
			), \ARRAY_A);
			if (!$items)
			{
				\delete_option(self::PRUNE_CURSOR_OPTION);

				return $deleted;
			}

			$ids   = array_values(array_unique(array_column($items, 'unique_id')));
			$list  = implode(',', array_fill(0, count($ids), '%s'));
			$sql   = 'DELETE h FROM ' . $t . ' h LEFT JOIN ('
				. 'SELECT unique_id, module_id, MAX(create_date) keep_date FROM ' . $t . ' WHERE create_date < %s AND ' . self::VISIBLE_SQL . ' AND unique_id IN (' . $list . ') GROUP BY unique_id, module_id'
				. ') k ON k.unique_id = h.unique_id AND k.module_id = h.module_id AND k.keep_date = h.create_date'
				. ' WHERE h.create_date < %s AND h.unique_id IN (' . $list . ') AND k.keep_date IS NULL';
			$deleted += (int) $db->query($db->prepare($sql, array_merge(array($cutoff), $ids, array($cutoff), $ids)));

			$last = end($items);
			$u    = (string) $last['unique_id'];
			$m    = (string) $last['module_id'];
			\update_option(self::PRUNE_CURSOR_OPTION, array('u' => $u, 'm' => $m), false);
		}
		while (microtime(true) < $end);

		return $deleted;
	}

	/** Midnight-free "now minus N days" on the WP clock, for window starts. */
	private function localCutoff(int $days): string
	{
		return gmdate('Y-m-d H:i:s', strtotime(\current_time('mysql') . ' UTC') - $days * 86400);
	}

	private function countedSql(): string
	{
		return $this->isV2() ? ' AND ' . self::COUNTED_SQL : '';
	}

	/**
	 * A stored row as a point (see PriceSeries). The old table has no stock,
	 * visibility or currency columns: every row there is a shown, in-stock point.
	 */
	private function toPoint(array $row): array
	{
		$visibility = isset($row['visibility']) ? (int) $row['visibility'] : self::VIS_SHOWN;

		return array(
			'id'         => isset($row['id']) ? (int) $row['id'] : 0,
			'date'       => (string) $row['create_date'],
			'price'      => (float) $row['price'],
			'in_stock'   => !isset($row['stock_status']) || (int) $row['stock_status'] !== PointRecorder::OUT_OF_STOCK,
			'visible'    => $visibility === self::VIS_SHOWN || $visibility === self::VIS_OWNER_KEPT,
			'visibility' => $visibility,
			'currency'   => !empty($row['currency_code']) ? (string) $row['currency_code'] : null,
		);
	}

	private function pointColumns(): string
	{
		return $this->isV2() ? 'id, create_date, price, stock_status, visibility, currency_code' : 'create_date, price';
	}

	private function pointOrder(string $dir): string
	{
		return $this->isV2() ? "create_date $dir, id $dir" : "create_date $dir";
	}

	/**
	 * The newest points of an item, newest first, hidden ones included.
	 *
	 * @return array[]
	 */
	public function lastPoints(string $unique_id, string $module_id, int $limit = 2): array
	{
		$db  = $this->getDb();
		$sql = $db->prepare(
			'SELECT ' . $this->pointColumns() . ' FROM ' . $this->tableName() . ' WHERE unique_id = %s AND module_id = %s ORDER BY ' . $this->pointOrder('DESC') . ' LIMIT %d',
			array($unique_id, $module_id, $limit)
		);

		return array_map(array($this, 'toPoint'), (array) $db->get_results($sql, \ARRAY_A));
	}

	/** Points of one offer that are hidden as errors (by the plugin or the owner). The old float table has none. */
	public function hiddenCount(string $unique_id, string $module_id): int
	{
		if (!$this->isV2())
		{
			return 0;
		}

		$db = $this->getDb();

		return (int) $db->get_var($db->prepare(
			'SELECT COUNT(*) FROM ' . $this->tableName() . ' WHERE unique_id = %s AND module_id = %s AND visibility IN (' . self::VIS_AUTO_HIDDEN . ',' . self::VIS_OWNER_HIDDEN . ')',
			array($unique_id, $module_id)
		));
	}

	/**
	 * The points an item's chart needs, oldest first: the newest visible point
	 * before $from (the price in force when the window opens, a sold-out one
	 * included, so a product sold out since before the window is a gap and not
	 * an in-stock line) and every point
	 * from $from on, hidden ones included (readers skip them).
	 *
	 * @param string $from Y-m-d or a full datetime
	 * @return array[]
	 */
	public function points(string $unique_id, string $module_id, string $from): array
	{
		$db      = $this->getDb();
		$from_dt = strlen($from) === 10 ? $from . ' 00:00:00' : $from;
		$cols    = $this->pointColumns();
		$table   = $this->tableName();

		$base = $db->get_row($db->prepare(
			'SELECT ' . $cols . ' FROM ' . $table . ' WHERE unique_id = %s AND module_id = %s AND create_date < %s' . ($this->isV2() ? ' AND ' . self::VISIBLE_SQL : '') . ' ORDER BY ' . $this->pointOrder('DESC') . ' LIMIT 1',
			array($unique_id, $module_id, $from_dt)
		), \ARRAY_A);

		$rows = (array) $db->get_results($db->prepare(
			'SELECT ' . $cols . ' FROM ' . $table . ' WHERE unique_id = %s AND module_id = %s AND create_date >= %s ORDER BY ' . $this->pointOrder('ASC'),
			array($unique_id, $module_id, $from_dt)
		), \ARRAY_A);

		if ($base)
		{
			array_unshift($rows, $base);
		}

		return array_map(array($this, 'toPoint'), $rows);
	}

	/**
	 * $suspect is the newest stored point, $before the one under it, $now the
	 * price just written. A one-update jump that returned is hidden, unless
	 * the owner already ruled on the point.
	 */
	private function markSpike(array $suspect, array $before, float $now): void
	{
		if ($suspect['visibility'] !== self::VIS_SHOWN || !$suspect['in_stock'] || !$before['in_stock'] || !$before['visible'] || !$suspect['id'])
		{
			return;
		}

		if (OutlierRule::isSpike($before['price'], $suspect['price'], $now))
		{
			$this->getDb()->update($this->tableName(), array('visibility' => self::VIS_AUTO_HIDDEN), array('id' => $suspect['id']));
		}
	}

	private function getOldPrice($unique_id, $module_id)
	{
		// price known date
		$price_drops_days = (int) GeneralConfig::getInstance()->option('price_drops_days');
		$sql              = 'SELECT create_date FROM ' . $this->tableName() . ' WHERE unique_id = %s AND module_id = %s AND create_date <= %s' . $this->countedSql() . ' ORDER BY create_date DESC LIMIT 1';
		$sql              = $this->getDb()->prepare($sql, array($unique_id, $module_id, $this->localCutoff($price_drops_days)));
		$known_date       = $this->getDb()->get_var($sql);

		$where = '';
		if ($known_date)
		{
			$where = $this->getDb()->prepare('create_date > %s', array($known_date));
		}
		else
		{
			$where = $this->getDb()->prepare('create_date >= %s', array($this->localCutoff($price_drops_days)));
		}
		$where .= $this->countedSql();

		$sql = 'SELECT t.*
            FROM ' . $this->tableName() . ' t
            WHERE price=(SELECT MAX(price) FROM ' . $this->tableName() . ' WHERE unique_id = %s AND module_id = %s AND ' . $where . ')
            AND unique_id = %s AND module_id = %s AND ' . $where;

		$sql      = $this->getDb()->prepare($sql, array($unique_id, $module_id, $unique_id, $module_id));
		$old_data = $this->getDb()->get_row($sql, \ARRAY_A);

		return $old_data;
	}

	public function getLastPriceValue($unique_id, $module_id, $offset = null)
	{
		$params = array(
			'select' => 'price',
			'where'  => array('unique_id = %s AND module_id = %s', array($unique_id, $module_id)),
			'order'  => 'create_date DESC',
			'limit'  => 1
		);
		if ($offset)
		{
			$params['offset'] = $offset;
		}
		$row = $this->find($params);
		if (!$row)
		{
			return null;
		}

		return $row['price'];
	}

	/**
	 * The price before the newest one that counts: out-of-stock and hidden points
	 * are no price. Sold out and back at a lower price still reads as a drop.
	 */
	public function getPreviousPriceValue($unique_id, $module_id)
	{
		if (!$this->isV2())
		{
			return $this->getLastPriceValue($unique_id, $module_id, 1);
		}

		$row = $this->find(array(
			'select' => 'price',
			'where'  => array('unique_id = %s AND module_id = %s AND ' . self::COUNTED_SQL, array($unique_id, $module_id)),
			'order'  => 'create_date DESC, id DESC',
			'limit'  => 1,
			'offset' => 1,
		));

		return $row ? $row['price'] : null;
	}

	public function getFirstDateValue($unique_id, $module_id)
	{
		$params = array(
			'select' => 'create_date',
			'where'  => array('unique_id = %s AND module_id = %s', array($unique_id, $module_id)),
			'order'  => 'create_date ASC',
			'limit'  => 1
		);
		$row    = $this->find($params);
		if (!$row)
		{
			return null;
		}

		return $row['create_date'];
	}

	public function getLastPrices($unique_id, $module_id, $limit = 5)
	{
		$params = array(
			'where' => array('unique_id = %s AND module_id = %s', array($unique_id, $module_id)),
			'order' => 'create_date DESC',
			'limit' => $limit,
		);

		return $this->findAll($params);
	}

	public function getMaxPrice($unique_id, $module_id)
	{
		$where = $this->prepareWhere((array(
			'unique_id = %s AND module_id = %s' . $this->countedSql(),
			array($unique_id, $module_id)
		)));
		$sql   = 'SELECT t.* FROM ' . $this->tableName() . ' t';
		$sql   .= ' JOIN (SELECT unique_id, MAX(price) maxPrice FROM ' . $this->tableName() . $where . ') t2 ON t.price = t2.maxPrice AND t.unique_id = t2.unique_id';
		if ($this->isV2())
		{
			$sql .= ' WHERE t.stock_status <> -1 AND t.visibility IN (0,3)';
		}

		return $this->getDb()->get_row($sql . ';', \ARRAY_A);
	}

	public function getMinPrice($unique_id, $module_id)
	{
		$where = $this->prepareWhere((array(
			'unique_id = %s AND module_id = %s' . $this->countedSql(),
			array($unique_id, $module_id)
		)));
		$sql   = 'SELECT t.* FROM ' . $this->tableName() . ' t';
		$sql   .= ' JOIN (SELECT unique_id, MIN(price) minPrice FROM ' . $this->tableName() . $where . ') t2 ON t.price = t2.minPrice AND t.unique_id = t2.unique_id';
		if ($this->isV2())
		{
			$sql .= ' WHERE t.stock_status <> -1 AND t.visibility IN (0,3)';
		}

		return $this->getDb()->get_row($sql . ';', \ARRAY_A);
	}

	public function saveData(array $data, $module_id, $post_id = null, array $basis_only = array())
	{
		if (!$post_id)
		{
			global $post;
			if (!empty($post))
			{
				$post_id = $post->ID;
			}
		}
		$saved   = 0;
		$changed = array();
		foreach ($data as $key => $d)
		{
			if (empty($d['unique_id']))
			{
				continue;
			}

			// A used / refurbished offer the owner keeps out of the best price
			// would drag the history (and the alerts built on it) below what a
			// new buyer can get.
			if (OfferCondition::excludedFromBestPrice($d))
			{
				continue;
			}

			// VAT basis changed, price did not: no point. ContentManager::saveData()
			// has already restated the item's history in the new basis.
			if (in_array($key, $basis_only, true))
			{
				continue;
			}

			$last_points = $this->lastPoints($d['unique_id'], $module_id, 2);
			$decision    = PointRecorder::decide($last_points ? $last_points[0] : null, $d);
			if (!$decision)
			{
				continue;
			}

			// The float table, and the copy that fills the decimal one, have
			// no room for sold-out points; they start once the copy is done.
			if ($decision['stock_status'] === PointRecorder::OUT_OF_STOCK && !$this->isV2())
			{
				continue;
			}

			$save = array(
				'unique_id'     => $d['unique_id'],
				'module_id'     => $module_id,
				'price'         => $decision['price'],
				'post_id'       => $post_id,
				'stock_status'  => $decision['stock_status'],
				'currency_code' => $decision['currency_code'],
			);
			// Only when present: the column arrives with the schema upgrade
			// (admin_init), and a cron save can run before it.
			if (isset($d['price_raw']) && $d['price_raw'] !== '' && $decision['stock_status'] === PointRecorder::IN_STOCK)
			{
				$save['price_raw'] = $d['price_raw'];
			}
			$this->save($save);
			$saved++;
			$changed[] = (string) $d['unique_id'];

			if ($this->isV2() && $decision['stock_status'] === PointRecorder::IN_STOCK && count($last_points) === 2)
			{
				$this->markSpike($last_points[0], $last_points[1], $decision['price']);
			}
		}

		// The drops table follows the prices (and never breaks this write).
		PriceDropIndex::afterSave($data, (string) $module_id, $changed);
	}

	/**
	 * Every point of one item onto factor x the shop's own price. Idempotent:
	 * it always starts from price_raw (NULL on rows written before the
	 * feature, when the stored price was the shop's own price), and price_old
	 * is scaled only on a row whose price actually moves.
	 * price_old must stay the first assignment: MySQL and MariaDB evaluate
	 * single-table SET clauses left to right with updated values, and it
	 * needs the price and price_raw as they were before this update. It is
	 * scaled by the new/old price ratio; the factor is sent with 10 decimals,
	 * not the 6 of a plain %f, so prices agree with the PHP-side
	 * round(raw x factor, 2) up to the largest values.
	 */
	public function convertForItem($unique_id, $module_id, $factor)
	{
		$f = (float) $factor;
		foreach ($this->writeTargets() as $target)
		{
			$t = $target[0];
			$sql = "UPDATE {$t} SET
			price_old = IF(price > 0 AND price_old IS NOT NULL AND ABS(ROUND(COALESCE(price_raw, price) * %.10F, 2) - price) >= 0.005, ROUND(price_old * COALESCE(price_raw, price) * %.10F / price, 2), price_old),
			price_raw = COALESCE(price_raw, price),
			price = ROUND(COALESCE(price_raw, price) * %.10F, 2)
			WHERE unique_id = %s AND module_id = %s";
			$this->getDb()->query($this->getDb()->prepare($sql, $f, $f, $f, $unique_id, $module_id));
		}
	}

	public function getPriceMovers(array $params = array(), $double_limit = false)
	{
		$defaults = array(
			'limit'              => 5,
			'last_update'        => 7,
			'drop_type'          => 'absolute',
			'direction'          => 'drops',
			'include_module_ids' => array(),
			'exclude_module_ids' => array(),
		);

		$params                = \wp_parse_args($params, $defaults);
		$params['limit']       = (int) $params['limit'];
		$params['last_update'] = (int) $params['last_update'];

		// ------------------------------------------------------------
		// Direction (drops or increases)
		// ------------------------------------------------------------
		if ($params['direction'] === 'drops')
		{
			$order           = 'DESC';
			$direction_where = 'price_old - price >= 0';
		}
		else
		{
			$order           = 'ASC';
			$direction_where = 'price_old - price <= 0';
		}

		// ------------------------------------------------------------
		// Limit handling (optionally doubled by caller)
		// ------------------------------------------------------------
		$limit = $params['limit'];
		if ($double_limit)
		{
			$limit *= 2;
		}

		// ------------------------------------------------------------
		// Calculate price change expression (absolute or relative)
		// ------------------------------------------------------------
		$change = ($params['drop_type'] === 'relative')
			? '(100 - (price * 100) / price_old)'
			: '(price_old - price)';

		// ------------------------------------------------------------
		// Dynamic WHERE clauses for module_id inclusion / exclusion
		// ------------------------------------------------------------
		$where_extra  = array();
		$query_params = array();

		// INCLUDED module IDs
		if (!empty($params['include_module_ids']))
		{
			$include_ids = TextHelper::getArrayFromCommaList($params['include_module_ids']);
			$include_ids  = array_map('strval', (array) $include_ids);
			$placeholders = implode(', ', array_fill(0, count($include_ids), '%s'));
			$where_extra[] = "price_history.module_id IN ($placeholders)";
			$query_params  = array_merge($query_params, $include_ids);
		}

		// EXCLUDED module IDs
		if (!empty($params['exclude_module_ids']))
		{
			$exclude_ids = TextHelper::getArrayFromCommaList($params['exclude_module_ids']);
			$exclude_ids  = array_map('strval', (array) $exclude_ids);
			$placeholders = implode(', ', array_fill(0, count($exclude_ids), '%s'));
			$where_extra[] = "price_history.module_id NOT IN ($placeholders)";
			$query_params  = array_merge($query_params, $exclude_ids);
		}

		$sql = "
        SELECT
            price_history.*,
            {$change} AS pchange
        FROM {$this->tableName()} AS price_history
        INNER JOIN {$this->getDb()->posts} AS post
            ON post.ID = price_history.post_id
            AND post.post_status = 'publish'
        WHERE {$direction_where}
          AND price_history.is_latest = 1
          AND price_history.create_date >= %s
    ";
		if ($this->isV2())
		{
			$sql .= "\n          AND price_history.stock_status <> -1 AND price_history.visibility IN (0,3)";
		}

		// Extra WHERE filters (module_id include / exclude)
		if (!empty($where_extra))
		{
			$sql .= "\n    AND " . implode(' AND ', $where_extra);
		}

		$sql .= "
        ORDER BY
            pchange {$order}
        LIMIT {$limit}
    ";

		// Prepend the last_update parameter so it matches the first %d
		array_unshift($query_params, $this->localCutoff($params['last_update']));

		$prepared_sql = $this->getDb()->prepare($sql, $query_params);
		$results      = $this->getDb()->get_results($prepared_sql, \ARRAY_A);

		return $results;
	}
}
