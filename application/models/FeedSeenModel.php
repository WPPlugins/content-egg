<?php

namespace ContentEgg\application\models;

defined('\ABSPATH') || exit;

/**
 * FeedSeenModel class file
 *
 * When each feed product ID first appeared in a tracked feed. New in feeds
 * reads first_seen_at; feed auto-import keeps its own state in ai_status.
 * Rows outlive the products, so a product that leaves the feed and comes back
 * is not new again, and one whose post was deleted is never queued again.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class FeedSeenModel extends Model
{
    const AI_KNOWN = 'known';
    const AI_NEW = 'new';
    const AI_QUEUED = 'queued';
    const AI_DUPLICATE = 'duplicate';

    public function tableName()
    {
        return $this->getDb()->prefix . 'cegg_feed_seen';
    }

    public function getDump()
    {
        return "CREATE TABLE " . $this->tableName() . " (
            module_id      VARCHAR(64)     NOT NULL,
            item_key       CHAR(32)        NOT NULL,
            product_id     VARCHAR(255)    NOT NULL,
            first_seen_at  DATETIME        NOT NULL,
            is_baseline    TINYINT(1)      NOT NULL DEFAULT 0,
            ai_status      ENUM('known','new','queued','duplicate') NULL DEFAULT NULL,
            queued_at      DATETIME        NULL,
            job_id         BIGINT UNSIGNED NULL,
            PRIMARY KEY  (module_id,item_key),
            KEY idx_module_new (module_id,is_baseline,first_seen_at),
            KEY idx_module_ai (module_id,ai_status,first_seen_at),
            KEY idx_module_queued (module_id,queued_at)
        ) $this->charset_collate;";
    }

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    /**
     * Remember every feed ID not seen yet. The primary key dedupes, so one
     * set-based statement does it whatever the feed size.
     *
     * @return int Rows added.
     */
    public function insertUnseen(string $module_id, string $feed_table, bool $is_baseline, ?string $ai_status, string $now_gmt): int
    {
        $db = $this->getDb();

        $result = $db->query($db->prepare(
            'INSERT IGNORE INTO `' . $this->tableName() . '` (module_id, item_key, product_id, first_seen_at, is_baseline, ai_status)'
                . ' SELECT %s, MD5(f.id), f.id, %s, %d, ' . ($ai_status === null ? 'NULL' : '%s') . ' FROM `' . $feed_table . '` f',
            ...array_merge(array($module_id, $now_gmt, $is_baseline ? 1 : 0), $ai_status === null ? array() : array($ai_status))
        ));

        return $result === false ? 0 : (int) $result;
    }

    public function countUnseen(string $module_id, string $feed_table): int
    {
        $db = $this->getDb();

        return (int) $db->get_var($db->prepare(
            'SELECT COUNT(*) FROM `' . $feed_table . '` f'
                . ' LEFT JOIN `' . $this->tableName() . '` s ON s.module_id = %s AND s.item_key = MD5(f.id)'
                . ' WHERE s.item_key IS NULL',
            $module_id
        ));
    }

    public function countRows(string $module_id): int
    {
        $db = $this->getDb();

        return (int) $db->get_var($db->prepare('SELECT COUNT(*) FROM `' . $this->tableName() . '` WHERE module_id = %s', $module_id));
    }

    /**
     * New items of several feeds, newest first. Only rows still in their feed
     * are returned; the feed table supplies the fields.
     *
     * @param array<string, string> $feeds module_id => feed table
     */
    public function findNew(array $feeds, string $since_gmt, string $search, int $limit, int $offset): array
    {
        if (!$feeds || $limit < 1)
            return array();

        $db = $this->getDb();
        list($union, $args) = $this->newItemsUnion($feeds, $since_gmt, $search);

        $args[] = $limit;
        $args[] = max(0, $offset);

        // The union carries only seen-table columns, so feeds whose tables
        // differ in collation can be listed together; fields come after.
        $keys = $db->get_results($db->prepare(
            'SELECT * FROM (' . $union . ') n ORDER BY first_seen_at DESC, module_id, product_id LIMIT %d OFFSET %d',
            ...$args
        ), \ARRAY_A) ?: array();

        $ids = array();
        foreach ($keys as $key)
            $ids[$key['module_id']][] = $key['product_id'];

        $fields = array();
        foreach ($ids as $module_id => $module_ids)
        {
            $placeholders = implode(',', array_fill(0, count($module_ids), '%s'));
            $found = $db->get_results($db->prepare(
                'SELECT id, title, price, stock_status, ean, brand, category, orig_url, product FROM `' . $feeds[$module_id] . '` WHERE id IN (' . $placeholders . ')',
                ...$module_ids
            ), \ARRAY_A) ?: array();

            foreach ($found as $row)
                $fields[$module_id][md5((string) $row['id'])] = $row;
        }

        $rows = array();
        foreach ($keys as $key)
        {
            $row = $fields[$key['module_id']][$key['item_key']] ?? null;
            if ($row === null)
                continue;

            unset($row['id']);
            $rows[] = array(
                'module_id'     => $key['module_id'],
                'product_id'    => $key['product_id'],
                'first_seen_at' => $key['first_seen_at'],
            ) + $row;
        }

        return $rows;
    }

    /**
     * @param array<string, string> $feeds module_id => feed table
     */
    public function countNew(array $feeds, string $since_gmt, string $search): int
    {
        if (!$feeds)
            return 0;

        $db = $this->getDb();
        list($union, $args) = $this->newItemsUnion($feeds, $since_gmt, $search);

        return (int) $db->get_var($db->prepare('SELECT COUNT(*) FROM (' . $union . ') n', ...$args));
    }

    /**
     * One SELECT per feed over the seen table, kept to rows still in the feed
     * (EXISTS, so a feed file that repeats an id lists it once).
     */
    private function newItemsUnion(array $feeds, string $since_gmt, string $search): array
    {
        $db = $this->getDb();
        $like = $search !== '' ? '%' . $db->esc_like($search) . '%' : '';

        $selects = array();
        $args = array();
        foreach ($feeds as $module_id => $feed_table)
        {
            $sql = 'SELECT s.module_id, s.item_key, s.product_id, s.first_seen_at FROM `' . $this->tableName() . '` s'
                . ' WHERE s.module_id = %s AND s.is_baseline = 0 AND s.first_seen_at >= %s'
                . ' AND EXISTS (SELECT 1 FROM `' . $feed_table . '` f WHERE ' . $this->feedIdMatch($feed_table) . ' AND MD5(f.id) = s.item_key';
            $args[] = (string) $module_id;
            $args[] = $since_gmt;

            if ($like !== '')
            {
                $sql .= ' AND (f.title LIKE %s OR f.brand LIKE %s OR f.ean LIKE %s OR f.id LIKE %s)';
                array_push($args, $like, $like, $like, $like);
            }

            $selects[] = '(' . $sql . '))';
        }

        return array(implode(' UNION ALL ', $selects), $args);
    }

    /**
     * Join condition from a seen row to its feed row, on the feed's id index.
     * Feed tables keep the collation they were created with, which may not be
     * this table's; the seen side is converted to it. A numeric id column
     * compares by value.
     */
    private function feedIdMatch(string $feed_table): string
    {
        static $cache = array();

        if (!isset($cache[$feed_table]))
        {
            $column = $this->getDb()->get_row('SHOW FULL COLUMNS FROM `' . $feed_table . "` LIKE 'id'", \ARRAY_A);
            $collation = (string) ($column['Collation'] ?? '');

            if ($collation === '' || !preg_match('/^([a-z0-9]+)_[a-z0-9_]+$/', $collation, $m))
                $cache[$feed_table] = 'f.id = s.product_id';
            else
                $cache[$feed_table] = 'f.id = CONVERT(s.product_id USING ' . $m[1] . ') COLLATE ' . $collation;
        }

        return $cache[$feed_table];
    }

    public function setAiStatusAll(string $module_id, ?string $ai_status): void
    {
        $db = $this->getDb();

        if ($ai_status === null)
        {
            $db->query($db->prepare(
                'UPDATE `' . $this->tableName() . '` SET ai_status = NULL, queued_at = NULL, job_id = NULL WHERE module_id = %s',
                $module_id
            ));
            return;
        }

        $db->query($db->prepare('UPDATE `' . $this->tableName() . '` SET ai_status = %s WHERE module_id = %s', $ai_status, $module_id));
    }

    /**
     * Oldest auto-import rows waiting their turn whose product is in the feed
     * right now. Rows for products that left the feed are passed over, so they
     * never use up the budget.
     *
     * @return array<int, array{item_key: string, product_id: string}>
     */
    public function takeAiNew(string $module_id, string $feed_table, int $limit): array
    {
        if ($limit < 1)
            return array();

        $db = $this->getDb();

        // The feed table drives the join: the seen table is looked up by its
        // primary key, whatever the type of the feed's id column.
        return $db->get_results($db->prepare(
            'SELECT s.item_key, s.product_id FROM `' . $feed_table . '` f'
                . ' STRAIGHT_JOIN `' . $this->tableName() . '` s ON s.module_id = %s AND s.item_key = MD5(f.id)'
                . ' WHERE s.ai_status = %s ORDER BY s.first_seen_at, s.item_key LIMIT %d',
            $module_id,
            self::AI_NEW,
            $limit
        ), \ARRAY_A) ?: array();
    }

    public function markAi(string $module_id, string $item_key, string $ai_status, ?int $job_id, string $now_gmt): void
    {
        $data = array('ai_status' => $ai_status);
        if ($ai_status === self::AI_QUEUED)
        {
            $data['queued_at'] = $now_gmt;
            $data['job_id'] = $job_id;
        }

        $this->getDb()->update($this->tableName(), $data, array('module_id' => $module_id, 'item_key' => $item_key));
    }

    public function countQueuedSince(string $module_id, string $since_gmt): int
    {
        $db = $this->getDb();

        return (int) $db->get_var($db->prepare(
            'SELECT COUNT(*) FROM `' . $this->tableName() . '` WHERE module_id = %s AND queued_at >= %s',
            $module_id,
            $since_gmt
        ));
    }

    public function countAi(string $module_id, string $ai_status): int
    {
        $db = $this->getDb();

        return (int) $db->get_var($db->prepare(
            'SELECT COUNT(*) FROM `' . $this->tableName() . '` WHERE module_id = %s AND ai_status = %s',
            $module_id,
            $ai_status
        ));
    }

    /**
     * Forget the oldest rows of a feed until at most $keep remain. Only rows
     * whose product is not in the feed and that auto-import never queued are
     * candidates, so the result may stay above $keep.
     *
     * @return int Rows deleted.
     */
    public function prune(string $module_id, string $feed_table, int $keep): int
    {
        $excess = $this->countRows($module_id) - max(0, $keep);
        if ($excess <= 0)
            return 0;

        $db = $this->getDb();

        $keys = $db->get_col($db->prepare(
            'SELECT s.item_key FROM `' . $this->tableName() . '` s'
                . " WHERE s.module_id = %s AND (s.ai_status IS NULL OR s.ai_status NOT IN ('queued','duplicate'))"
                . ' AND NOT EXISTS (SELECT 1 FROM `' . $feed_table . '` f WHERE ' . $this->feedIdMatch($feed_table) . ')'
                . ' ORDER BY s.first_seen_at, s.item_key LIMIT %d',
            $module_id,
            $excess
        ));

        $deleted = 0;
        foreach (array_chunk($keys, 500) as $chunk)
        {
            $placeholders = implode(',', array_fill(0, count($chunk), '%s'));
            $deleted += (int) $db->query($db->prepare(
                'DELETE FROM `' . $this->tableName() . '` WHERE module_id = %s AND item_key IN (' . $placeholders . ')',
                ...array_merge(array($module_id), $chunk)
            ));
        }

        return $deleted;
    }

    public function deleteByModule(string $module_id): void
    {
        $this->getDb()->delete($this->tableName(), array('module_id' => $module_id));
    }
}
