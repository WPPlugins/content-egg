<?php

namespace ContentEgg\application\models;

defined('\ABSPATH') || exit;

use ContentEgg\application\helpers\TextHelper;
use ContentEgg\application\Plugin;

/**
 * PriceAlertModel class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceAlertModel extends Model
{

	const STATUS_INACTIVE = 0;
	const STATUS_ACTIVE = 1;
	const STATUS_DELETED = 3;
	const CLEAN_DELETED_DAYS = 180;

	// db_version that carries the columns and the daily table below.
	const SCHEMA_VERSION = 106;
	// Set when the upgrade ran but the columns are missing (dbDelta fails without a word).
	const SCHEMA_FAILED_OPTION = 'cegg_price_alert_schema_failed';

	const TYPE_TARGET = 0;
	const TYPE_ANY_DROP = 1;
	const TYPE_BACK_IN_STOCK = 2;

	private static $schema_ready = null;

	public function tableName()
	{
		return $this->getDb()->prefix . 'cegg_price_alert';
	}

	public function getDump()
	{
		return "CREATE TABLE " . $this->tableName() . " (
                    id bigint(20) unsigned NOT NULL auto_increment,
                    unique_id varchar(255) NOT NULL,
                    module_id varchar(255) NOT NULL,
                    post_id bigint(20) unsigned DEFAULT NULL,
                    create_date datetime NOT NULL,
                    complet_date datetime NOT NULL default '0000-00-00 00:00:00',
                    email varchar(255) NOT NULL,
                    price decimal(14,2) DEFAULT NULL,
                    start_price decimal(14,2) DEFAULT NULL,
                    price_factor float(10,6) NOT NULL DEFAULT 1,
                    status tinyint(1) DEFAULT 0,
                    activkey varchar(16) NOT NULL,
                    alert_type tinyint(1) NOT NULL DEFAULT 0,
                    currency_code varchar(3) NOT NULL DEFAULT '',
                    notify_date datetime DEFAULT NULL,
                    queued_date datetime DEFAULT NULL,
                    trigger_unique_id varchar(255) NOT NULL DEFAULT '',
                    trigger_module_id varchar(255) NOT NULL DEFAULT '',
                    trigger_post_id bigint(20) unsigned DEFAULT NULL,
                    attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
                    last_error varchar(255) NOT NULL DEFAULT '',
                    retry_below decimal(14,2) DEFAULT NULL,
                    clicked_date datetime DEFAULT NULL,
                    consent_date datetime DEFAULT NULL,
                    PRIMARY KEY  (id),
                    KEY uid (unique_id(80),module_id(30)),
                    KEY status (status),
                    KEY email (email(60)),
                    KEY notify_date (notify_date)
                    ) $this->charset_collate;";
	}

	public static function model($className = __CLASS__)
	{
		return parent::model($className);
	}

	/**
	 * Whether the 106 columns exist. Installer::upgrade() runs on admin_init
	 * only, so an auto-updated site can run this code for days on the old
	 * table, and $wpdb->insert() with an unknown column fails without an
	 * exception. Every write to a new column is gated on this. The version
	 * says the upgrade ran; the failure flag says dbDelta did not deliver, and
	 * the site stays on the legacy path until a retry does.
	 */
	public static function schemaReady()
	{
		if (self::$schema_ready === null)
		{
			self::$schema_ready = (int) \get_option(Plugin::slug . '_db_version') >= self::SCHEMA_VERSION
				&& !\get_option(self::SCHEMA_FAILED_OPTION);
		}

		return self::$schema_ready;
	}

	public static function resetSchemaCache()
	{
		self::$schema_ready = null;
	}

	/**
	 * Whether the last two columns of the 106 schema are in the table. One
	 * query: dbDelta applies a dump in one go, so these stand for the rest.
	 */
	public function newColumnsExist(): bool
	{
		$fields = $this->getDb()->get_col('SHOW COLUMNS FROM ' . $this->tableName() . " WHERE Field IN ('notify_date','consent_date')");

		return is_array($fields) && count($fields) === 2;
	}

	/**
	 * Records whether the upgrade delivered the columns. db_version is not held
	 * back: running the whole ladder again on an old install is the bigger risk.
	 *
	 * @return bool the columns exist
	 */
	public function verifySchema(): bool
	{
		$exist = $this->newColumnsExist();
		if ($exist)
			\delete_option(self::SCHEMA_FAILED_OPTION);
		else
			\update_option(self::SCHEMA_FAILED_OPTION, 1, false);
		self::resetSchemaCache();

		return $exist;
	}

	/**
	 * admin_init: after a failed upgrade, tries the alert table again.
	 */
	public function retrySchema(): void
	{
		if (!\get_option(self::SCHEMA_FAILED_OPTION))
			return;

		require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
		\dbDelta($this->getDump());

		$this->verifySchema();
	}

	public function save(array $item)
	{
		if (empty($item['create_date']))
		{
			$item['create_date'] = \current_time('mysql');
		}
		if (!isset($item['status']))
		{
			$item['status'] = self::STATUS_INACTIVE;
		}
		if (!isset($item['activkey']))
		{
			$item['activkey'] = TextHelper::randomPassword(16);
		}

		return parent::save($item);
	}

	/**
	 * The active rows an offer's new price reaches, that are not queued already
	 * and not waiting for a lower price after a final failure. Back-in-stock rows
	 * have no price, so the comparison leaves them out. In post mode the row is
	 * matched by post, and by currency when it holds one, because a target of 100
	 * in dollars says nothing about an offer in euros.
	 */
	public function matching(array $offer, $module_id, $post_id, $mode)
	{
		$price = (float) $offer['price'];

		$where = 'status = %d AND notify_date IS NULL AND (retry_below IS NULL OR retry_below > %f) AND price >= %f';
		$values = array(self::STATUS_ACTIVE, $price, $price);

		if ($mode == 'post')
		{
			$where .= " AND post_id = %d AND (currency_code = '' OR currency_code = %s)";
			$values[] = (int) $post_id;
			$values[] = (string) ($offer['currencyCode'] ?? '');
		}
		else
		{
			$where .= ' AND unique_id = %s AND module_id = %s';
			$values[] = $offer['unique_id'];
			$values[] = $module_id;
		}

		$rows = $this->findAll(array('where' => array($where, $values), 'order' => 'id ASC'));

		return $rows ? $rows : array();
	}

	/**
	 * The active back-in-stock rows of a post that are not queued yet. They
	 * subscribe to the post, whichever shop returns first, so the offer plays
	 * no part in the match.
	 */
	public function backInStockRows(int $post_id): array
	{
		$rows = $this->findAll(array(
			'where' => array(
				'status = %d AND alert_type = %d AND notify_date IS NULL AND post_id = %d',
				array(self::STATUS_ACTIVE, self::TYPE_BACK_IN_STOCK, $post_id)
			),
			'order' => 'id ASC',
		));

		return $rows ? $rows : array();
	}

	/**
	 * Puts rows in the queue, stamped with the offer that fired them. Only rows
	 * that are still unqueued change, so two saves at once cannot queue a row
	 * twice. A final failure left retry_below on a row; queued again, it must
	 * no longer read as failed.
	 *
	 * @return int rows queued
	 */
	public function markQueued(array $ids, array $trigger, $now)
	{
		$ids = self::idList($ids);
		if (!$ids)
			return 0;

		$db = $this->getDb();
		$sql = $db->prepare(
			'UPDATE ' . $this->tableName() . ' SET notify_date = %s, queued_date = %s, retry_below = NULL, trigger_unique_id = %s, trigger_module_id = %s, trigger_post_id = %d
			WHERE status = %d AND notify_date IS NULL AND id IN (' . $ids . ')',
			array($now, $now, (string) $trigger['unique_id'], (string) $trigger['module_id'], (int) $trigger['post_id'], self::STATUS_ACTIVE)
		);

		return (int) $db->query($sql);
	}

	/**
	 * Takes a row for sending: moves its notify_date from the value the caller
	 * read to a lease, in one statement. Of two runs that read the same row,
	 * only the first changes it, so only the first mails.
	 *
	 * @return bool false when another run got there first
	 */
	public function claim($id, $read, $lease): bool
	{
		$db = $this->getDb();

		return (int) $db->query($db->prepare(
			'UPDATE ' . $this->tableName() . ' SET notify_date = %s WHERE id = %d AND status = %d AND notify_date = %s',
			array((string) $lease, (int) $id, self::STATUS_ACTIVE, (string) $read)
		)) > 0;
	}

	/**
	 * The rows to send now, oldest first.
	 */
	public function due($limit, $now)
	{
		$rows = $this->findAll(array(
			'where' => array('status = %d AND notify_date IS NOT NULL AND notify_date <= %s', array(self::STATUS_ACTIVE, $now)),
			'order' => 'notify_date ASC, id ASC',
			'limit' => max(1, (int) $limit),
		));

		return $rows ? $rows : array();
	}

	/**
	 * Rows that were due and have waited since before $before: the drain is not
	 * running.
	 */
	public function stuckCount($before)
	{
		return (int) $this->count(array(
			'status = %d AND notify_date IS NOT NULL AND notify_date <= %s AND queued_date < %s',
			array(self::STATUS_ACTIVE, \current_time('mysql'), $before)
		));
	}

	/**
	 * Waiting rows, due or not.
	 */
	public function queuedCount()
	{
		return (int) $this->count(array('status = %d AND notify_date IS NOT NULL', array(self::STATUS_ACTIVE)));
	}

	public function deleteStaleInactive($before)
	{
		$db = $this->getDb();

		return (int) $db->query($db->prepare(
			'DELETE FROM ' . $this->tableName() . ' WHERE status = %d AND create_date < %s',
			array(self::STATUS_INACTIVE, $before)
		));
	}

	/**
	 * The alerts of a post that is gone for good. Their product went with it,
	 * so they can never fire, and the manage page has nothing to show for them.
	 */
	public function deleteForPost(int $post_id)
	{
		if ($post_id <= 0)
			return 0;

		$db = $this->getDb();

		return (int) $db->query($db->prepare('DELETE FROM ' . $this->tableName() . ' WHERE post_id = %d', array($post_id)));
	}

	/**
	 * The same for posts deleted before deleteForPost() was hooked, or while
	 * the plugin was off. Only a post that no longer exists: one in the trash
	 * can still be restored.
	 */
	public function deleteOrphans()
	{
		$db = $this->getDb();

		return (int) $db->query('DELETE a FROM ' . $this->tableName() . ' a LEFT JOIN ' . $db->posts
			. ' p ON p.ID = a.post_id WHERE a.post_id > 0 AND p.ID IS NULL');
	}

	/**
	 * Writes some columns of one row. save() would stamp create_date again on a
	 * partial row, and a NULL must reach the column as NULL.
	 *
	 * @return bool false when the database refused the write; wpdb::update()
	 * reports that without throwing
	 */
	public function change($id, array $changes)
	{
		$formats = array();
		foreach ($changes as $value)
			$formats[] = is_int($value) ? '%d' : (is_float($value) ? '%f' : '%s');

		return $this->getDb()->update($this->tableName(), $changes, array('id' => (int) $id), $formats, array('%d')) !== false;
	}

	/**
	 * The other waiting rows of this person that the same trigger fired for the
	 * same post: one message covers them all. The post is part of the match: the
	 * same product on two posts is two messages, each linking to its own post.
	 *
	 * @return int[] their ids
	 */
	public function siblingsFor(array $alert)
	{
		$db = $this->getDb();

		$ids = $db->get_col($db->prepare(
			'SELECT id FROM ' . $this->tableName() . ' WHERE status = %d AND notify_date IS NOT NULL AND id != %d AND email = %s AND trigger_unique_id = %s AND trigger_module_id = %s AND trigger_post_id = %d',
			array(self::STATUS_ACTIVE, (int) $alert['id'], (string) $alert['email'], (string) $alert['trigger_unique_id'], (string) $alert['trigger_module_id'], (int) $alert['trigger_post_id'])
		));

		return $ids ? array_map('intval', $ids) : array();
	}

	/**
	 * Finishes the siblings of a row whose message has just gone out.
	 *
	 * @return int[] the ids closed
	 */
	public function closeSiblings(array $alert, $now)
	{
		$ids = $this->siblingsFor($alert);
		if (!$ids)
			return array();

		$db = $this->getDb();
		$db->query($db->prepare(
			'UPDATE ' . $this->tableName() . " SET status = %d, complet_date = %s, notify_date = NULL, attempts = 0, last_error = '' WHERE id IN (" . self::idList($ids) . ')',
			array(self::STATUS_DELETED, $now)
		));

		return $ids;
	}

	/**
	 * Retry failed: lifts the guard a final failure set and queues the rows.
	 *
	 * @return int rows queued
	 */
	public function retryFailed(array $ids, $now)
	{
		$ids = self::idList($ids);
		if (!$ids)
			return 0;

		$db = $this->getDb();

		return (int) $db->query($db->prepare(
			'UPDATE ' . $this->tableName() . " SET retry_below = NULL, attempts = 0, last_error = '', notify_date = %s, queued_date = %s
			WHERE status = %d AND notify_date IS NULL AND retry_below IS NOT NULL AND id IN (" . $ids . ')',
			array($now, $now, self::STATUS_ACTIVE)
		));
	}

	/**
	 * What the admin screen calls a row. A failed row waits for a lower price
	 * with its queue stamp cleared, so failed is tested before queued.
	 * statusCounts() and whereForFilters() spell the same rule in SQL.
	 */
	public static function derivedStatus(array $row): string
	{
		$status = (int) ($row['status'] ?? self::STATUS_INACTIVE);

		if ($status === self::STATUS_DELETED)
			return 'sent';
		if ($status === self::STATUS_INACTIVE)
			return 'pending';
		if (($row['retry_below'] ?? null) !== null)
			return 'failed';
		if (($row['notify_date'] ?? null) !== null)
			return 'queued';

		return 'active';
	}

	/**
	 * Rows per derived status, for the filter links.
	 *
	 * @return array status => count, every status present
	 */
	public function statusCounts(): array
	{
		$counts = array('pending' => 0, 'active' => 0, 'queued' => 0, 'failed' => 0, 'sent' => 0);

		$rows = $this->getDb()->get_results(
			'SELECT CASE
				WHEN status = ' . self::STATUS_DELETED . " THEN 'sent'
				WHEN status = " . self::STATUS_INACTIVE . " THEN 'pending'
				WHEN retry_below IS NOT NULL THEN 'failed'
				WHEN notify_date IS NOT NULL THEN 'queued'
				ELSE 'active' END AS derived, COUNT(*) AS n
			FROM " . $this->tableName() . ' GROUP BY derived',
			ARRAY_A
		);

		foreach ((array) $rows as $row)
		{
			if (isset($counts[$row['derived']]))
				$counts[$row['derived']] = (int) $row['n'];
		}

		return $counts;
	}

	/**
	 * The WHERE of the subscribers list: [sql, values]. Filters: status (a
	 * derived one), s (part of the email) and post_id.
	 */
	public function whereForFilters(array $filters): array
	{
		$where = array('1 = 1');
		$values = array();

		$status = (string) ($filters['status'] ?? '');
		if ($status === 'pending')
			$where[] = 'status = ' . self::STATUS_INACTIVE;
		elseif ($status === 'sent')
			$where[] = 'status = ' . self::STATUS_DELETED;
		elseif ($status === 'failed')
			$where[] = 'status = ' . self::STATUS_ACTIVE . ' AND retry_below IS NOT NULL';
		elseif ($status === 'queued')
			$where[] = 'status = ' . self::STATUS_ACTIVE . ' AND retry_below IS NULL AND notify_date IS NOT NULL';
		elseif ($status === 'active')
			$where[] = 'status = ' . self::STATUS_ACTIVE . ' AND retry_below IS NULL AND notify_date IS NULL';

		$search = trim((string) ($filters['s'] ?? ''));
		if ($search !== '')
		{
			$where[] = 'email LIKE %s';
			$values[] = '%' . $this->getDb()->esc_like($search) . '%';
		}

		if ((int) ($filters['post_id'] ?? 0) > 0)
		{
			$where[] = 'post_id = %d';
			$values[] = (int) $filters['post_id'];
		}

		return array(implode(' AND ', $where), $values);
	}

	public function countFiltered(array $filters): int
	{
		return (int) $this->count($this->whereForFilters($filters));
	}

	/**
	 * One page of the subscribers list, newest first.
	 */
	public function page(array $filters, int $limit, int $offset): array
	{
		$rows = $this->findAll(array(
			'where' => $this->whereForFilters($filters),
			'order' => 'id DESC',
			'limit' => max(1, $limit),
			'offset' => max(0, $offset),
		));

		return $rows ? $rows : array();
	}

	/**
	 * The products with the most active watchers. The median target is worked
	 * out in PHP from the targets of those products only, because MySQL has no
	 * median. Back-in-stock rows have no target, and an any-drop target is
	 * computed from the price at sign-up, so only typed targets count.
	 *
	 * @return array rows: unique_id, module_id, post_id, watchers, median_target (float|null)
	 */
	public function topWatched(int $limit): array
	{
		$db = $this->getDb();

		$top = $db->get_results($db->prepare(
			'SELECT unique_id, module_id, post_id, COUNT(*) AS watchers FROM ' . $this->tableName()
			. ' WHERE status = %d GROUP BY unique_id, module_id, post_id ORDER BY watchers DESC, MAX(id) DESC LIMIT %d',
			array(self::STATUS_ACTIVE, max(1, $limit))
		), ARRAY_A);

		if (!$top)
			return array();

		$conditions = array();
		$values = array(self::STATUS_ACTIVE, self::TYPE_TARGET);
		foreach ($top as $row)
		{
			$conditions[] = '(unique_id = %s AND module_id = %s AND post_id = %d)';
			array_push($values, $row['unique_id'], $row['module_id'], (int) $row['post_id']);
		}

		$targets = $db->get_results($db->prepare(
			'SELECT unique_id, module_id, post_id, price FROM ' . $this->tableName()
			. ' WHERE status = %d AND alert_type = %d AND price IS NOT NULL AND (' . implode(' OR ', $conditions) . ')',
			$values
		), ARRAY_A);

		$by_product = array();
		foreach ((array) $targets as $t)
			$by_product[self::productKey($t)][] = (float) $t['price'];

		$out = array();
		foreach ($top as $row)
		{
			$out[] = array(
				'unique_id' => $row['unique_id'],
				'module_id' => $row['module_id'],
				'post_id' => (int) $row['post_id'],
				'watchers' => (int) $row['watchers'],
				'median_target' => self::median($by_product[self::productKey($row)] ?? array()),
			);
		}

		return $out;
	}

	private static function productKey(array $row): string
	{
		return strtolower($row['unique_id'] . '|' . $row['module_id'] . '|' . (int) $row['post_id']);
	}

	/**
	 * @param float[] $values
	 */
	public static function median(array $values): ?float
	{
		if (!$values)
			return null;

		sort($values);
		$n = count($values);
		$mid = intdiv($n, 2);

		return round($n % 2 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2, 2);
	}

	private static function idList(array $ids)
	{
		return implode(',', array_filter(array_map('intval', $ids)));
	}

	public function cleanOld($days, $optimize = false, $date_field = 'complet_date')
	{
		$this->deleteAll('status = ' . self::STATUS_DELETED . ' AND TIMESTAMPDIFF( DAY, ' . $date_field . ', "' . \current_time('mysql') . '") > ' . $days);
		if ($optimize)
		{
			$this->optimizeTable();
		}
	}

	/**
	 * Every row of this address, finished ones too: a finished row keeps the
	 * address, and the person asked to be forgotten. The counts survive in the
	 * daily table.
	 */
	public function unsubscribeAll($email)
	{
		$sql = 'DELETE FROM ' . $this->tableName() . ' WHERE email = %s';
		$this->getDb()->query($this->getDb()->prepare($sql, $email));
	}

	/**
	 * Every row of this address in any status, a page at a time, for the
	 * personal data export. Selects every column that exists, so it runs
	 * before the schema upgrade too.
	 */
	public function allForEmail($email, $limit, $offset)
	{
		return $this->findAll(array(
			'where' => array('email = %s', array($email)),
			'order' => 'id ASC',
			'limit' => (int) $limit,
			'offset' => (int) $offset,
		));
	}

	/**
	 * The row a mail link points at, in any status: an unsubscribe link must
	 * keep working after the alert has fired, and any row of the address
	 * authenticates the person.
	 */
	public function findByEmailKey($email, $key)
	{
		if ((string) $email === '' || (string) $key === '')
			return null;

		$row = $this->find(array('where' => array('email = %s AND activkey = %s', array($email, $key))));

		return $row ? $row : null;
	}

	/**
	 * The row a click link points at. The key is the row's own, so the link
	 * reveals no address, and the row is found in any status: the alert has
	 * usually fired by the time it is clicked.
	 */
	public function findByIdKey($id, $key)
	{
		if ((int) $id < 1 || (string) $key === '')
			return null;

		$row = $this->find(array('where' => array('id = %d AND activkey = %s', array((int) $id, (string) $key))));

		return $row ? $row : null;
	}

	/**
	 * What a person can still manage: alerts waiting for confirmation and
	 * active ones. Finished rows are not theirs to change.
	 */
	public function rowsForEmail(string $email): array
	{
		$rows = $this->findAll(array(
			'where' => array('email = %s AND status != %d', array((string) $email, self::STATUS_DELETED)),
			'order' => 'id ASC',
		));

		return $rows ? $rows : array();
	}

	/**
	 * Stamps the first click. The condition is in the statement, so two clicks
	 * at once (a mail scanner and the person) count once.
	 *
	 * @return bool true for the first click only
	 */
	public function markClicked(int $id, string $now): bool
	{
		$db = $this->getDb();

		return (int) $db->query($db->prepare(
			'UPDATE ' . $this->tableName() . ' SET clicked_date = %s WHERE id = %d AND clicked_date IS NULL',
			array((string) $now, (int) $id)
		)) > 0;
	}

	/**
	 * Targets set in one basis, restated in another. price_factor is the
	 * factor in effect when the subscriber typed the target. Idempotent.
	 */
	public function convertForItem($unique_id, $module_id, $factor)
	{
		$t = $this->tableName();
		// retry_below is a price in the same basis as the target. It exists after
		// the schema upgrade only, and is NULL on most rows; ROUND(NULL) is NULL.
		$retry = self::schemaReady() ? ', retry_below = ROUND(retry_below / price_factor * %.10F, 2)' : '';
		$sql = "UPDATE {$t} SET
			price = ROUND(price / price_factor * %.10F, 2),
			start_price = ROUND(start_price / price_factor * %.10F, 2)" . $retry . ",
			price_factor = %.10F
			WHERE unique_id = %s AND module_id = %s AND status != %d AND ABS(price_factor - %.10F) > 0.000001";
		$args = array((float) $factor, (float) $factor);
		if ($retry !== '')
			$args[] = (float) $factor;
		array_push($args, (float) $factor, $unique_id, $module_id, self::STATUS_DELETED, (float) $factor);
		$this->getDb()->query($this->getDb()->prepare($sql, $args));
	}

	public static function getStatus($id)
	{
		$statuses = self::getStatuses();
		if (isset($statuses[$id]))
		{
			return $statuses[$id];
		}
		else
		{
			return null;
		}
	}

	public static function getStatuses()
	{
		return array(
			self::STATUS_INACTIVE => 'INACTIVE',
			self::STATUS_ACTIVE   => 'ACTIVE',
			self::STATUS_DELETED  => 'DELETED',
		);
	}
}
