<?php

namespace ContentEgg\application\models;

defined('\ABSPATH') || exit;

use ContentEgg\application\Plugin;

/**
 * PriceDropModel class file
 *
 * One row per offer that is a price drop right now (see PriceDropRule and
 * PriceDropIndex). The Price drops block reads it with one indexed query
 * instead of rebuilding every offer's history on each page view.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceDropModel extends Model
{
	// db_version that carries the table.
	const SCHEMA_VERSION = 108;
	// Posts of this type have their own block.
	const EXCLUDED_POST_TYPES = array('cegg_deal');

	private static $schema_ready = null;

	public function tableName()
	{
		return $this->getDb()->prefix . 'cegg_price_drops';
	}

	public function getDump()
	{
		return "CREATE TABLE " . $this->tableName() . " (
                    id bigint(20) unsigned NOT NULL auto_increment,
                    unique_id varchar(255) NOT NULL,
                    module_id varchar(255) NOT NULL,
                    post_id bigint(20) unsigned NOT NULL DEFAULT 0,
                    price decimal(14,2) NOT NULL DEFAULT 0,
                    usual decimal(14,2) NOT NULL DEFAULT 0,
                    currency_code char(3) DEFAULT NULL,
                    discount tinyint(3) unsigned NOT NULL DEFAULT 0,
                    saving_usd decimal(14,2) NOT NULL DEFAULT 0,
                    drop_date date NOT NULL,
                    lowest_90 tinyint(1) NOT NULL DEFAULT 0,
                    confirmed tinyint(1) NOT NULL DEFAULT 1,
                    ean varchar(32) NOT NULL DEFAULT '',
                    range_json text,
                    updated datetime NOT NULL,
                    PRIMARY KEY  (id),
                    KEY offer (unique_id(120),module_id(60)),
                    KEY drop_date (drop_date),
                    KEY discount (discount),
                    KEY post_id (post_id),
                    KEY ean (ean)
                    ) $this->charset_collate;";
	}

	public static function model($className = __CLASS__)
	{
		return parent::model($className);
	}

	/** Whether the table exists yet: it arrives with the schema upgrade. */
	public static function schemaReady(): bool
	{
		if (self::$schema_ready === null)
		{
			self::$schema_ready = (int) \get_option(Plugin::slug . '_db_version') >= self::SCHEMA_VERSION;
		}

		return self::$schema_ready;
	}

	public static function resetSchemaCache(): void
	{
		self::$schema_ready = null;
	}

	/**
	 * Writes the offer's row: updated in place when there is one (its id stays,
	 * which the daily walk over the table relies on), inserted otherwise.
	 */
	public function upsert(array $row): void
	{
		$db = $this->getDb();
		$id = (int) $db->get_var($db->prepare(
			'SELECT id FROM ' . $this->tableName() . ' WHERE unique_id = %s AND module_id = %s ORDER BY id LIMIT 1',
			array($row['unique_id'], $row['module_id'])
		));

		if ($id)
		{
			$db->update($this->tableName(), $row, array('id' => $id));

			return;
		}

		$db->insert($this->tableName(), $row);
	}

	public function forget(string $unique_id, string $module_id): void
	{
		$this->getDb()->delete($this->tableName(), array('unique_id' => $unique_id, 'module_id' => $module_id));
	}

	public function deleteByPost(int $post_id): void
	{
		$this->getDb()->delete($this->tableName(), array('post_id' => $post_id));
	}

	public function get(string $unique_id, string $module_id): ?array
	{
		$db = $this->getDb();
		$row = $db->get_row($db->prepare(
			'SELECT * FROM ' . $this->tableName() . ' WHERE unique_id = %s AND module_id = %s LIMIT 1',
			array($unique_id, $module_id)
		), \ARRAY_A);

		return $row ?: null;
	}

	/**
	 * Which of these offers of one module already have a row.
	 *
	 * @param string[] $unique_ids
	 * @return string[]
	 */
	public function existingKeys(string $module_id, array $unique_ids): array
	{
		$unique_ids = array_values(array_unique(array_map('strval', $unique_ids)));
		if (!$unique_ids)
		{
			return array();
		}

		$db = $this->getDb();
		$sql = 'SELECT unique_id FROM ' . $this->tableName() . ' WHERE module_id = %s AND unique_id IN (' . implode(', ', array_fill(0, count($unique_ids), '%s')) . ')';
		$rows = (array) $db->get_results($db->prepare($sql, array_merge(array($module_id), $unique_ids)), \ARRAY_A);

		return array_map('strval', array_column($rows, 'unique_id'));
	}

	/** Post types a drop may sit in: the ones Content Egg works with, without Deal posts. */
	public static function postTypes(): array
	{
		$types = (array) \ContentEgg\application\admin\GeneralConfig::getInstance()->option('post_types');

		return array_values(array_diff(array_map('strval', $types), self::EXCLUDED_POST_TYPES));
	}

	/**
	 * The most recently published post that holds the offer (through the
	 * product index), or 0.
	 */
	public function latestPostFor(string $unique_id, string $module_id, int $exclude_post = 0): int
	{
		$found = $this->indexPostFor($unique_id, $module_id, $exclude_post);

		// A developer can answer for an offer the index does not hold (a virtual offer).
		return (int) \apply_filters('cegg_price_drop_post_for', $found, $unique_id, $module_id, $exclude_post);
	}

	private function indexPostFor(string $unique_id, string $module_id, int $exclude_post): int
	{
		$types = self::postTypes();
		if (!$types)
		{
			return 0;
		}

		$db = $this->getDb();
		$sql = 'SELECT p.post_id FROM ' . ProductModel::model()->tableName() . ' p'
			. ' INNER JOIN ' . $db->posts . ' po ON po.ID = p.post_id'
			. " WHERE p.unique_id = %s AND p.module_id = %s AND po.post_status = 'publish'"
			. ' AND po.post_type IN (' . implode(', ', array_fill(0, count($types), '%s')) . ')'
			. ($exclude_post ? ' AND p.post_id <> ' . (int) $exclude_post : '')
			. ' ORDER BY po.post_date DESC LIMIT 1';

		return (int) $db->get_var($db->prepare($sql, array_merge(array($unique_id, $module_id), $types)));
	}
}
