<?php

namespace ContentEgg\application\models;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\ContentManager;
use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\components\ContentProduct;
use ContentEgg\application\components\ProductScanState;
use ContentEgg\application\components\ProductIndexer;
use ContentEgg\application\helpers\ArrayHelper;

/**
 * ProductModel class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class ProductModel extends Model
{

    const PRODUCTS_TTL = 3600;

    /** Bump to force one background rebuild on update (see maybeScanProducts()). */
    const INDEX_VERSION = 2;
    const INDEX_VERSION_OPTION = 'cegg_product_index_version';

    public function tableName()
    {
        return $this->getDb()->prefix . 'cegg_product';
    }

    public function getDump()
    {

        return "CREATE TABLE " . $this->tableName() . " (
                    id int(11) unsigned NOT NULL auto_increment,
                    unique_id varchar(255) NOT NULL,
                    module_id varchar(255) NOT NULL,
                    meta_id bigint(20) unsigned DEFAULT NULL,
                    post_id bigint(20) unsigned DEFAULT 0,
                    create_date datetime NOT NULL,
                    last_update datetime NOT NULL default '0000-00-00 00:00:00',
                    stock_status tinyint(1) DEFAULT 0,
                    last_in_stock datetime NOT NULL default '0000-00-00 00:00:00',
                    price float(12,2) DEFAULT NULL,
                    price_old float(12,2) DEFAULT NULL,
                    currency_code char(3) DEFAULT NULL,
                    title text,
                    img text,
                    url text,
                    domain varchar(255) DEFAULT NULL,
                    PRIMARY KEY  (id),
                    KEY uid (unique_id(80),module_id(30)),
                    KEY post_id (post_id)
                    ) $this->charset_collate;";
    }

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function attributeLabels()
    {
        return array(
            'id' => 'ID',
            'title' => __('Title', 'content-egg'),
            'stock_status' => __('Stock', 'content-egg'),
            'price' => __('Price', 'content-egg'),
        );
    }

    public function scanProducts()
    {
        global $wpdb;
        $per_page  = 100;
        $meta_keys = $this->getCeMetaKeys();

        if (empty($meta_keys))
        {
            return;
        }

        // --- 1.  Build the “posts in good standing” clause  --------------------
        $placeholders = implode(',', array_fill(0, count($meta_keys), '%s'));
        $sql_base = "
        FROM {$wpdb->postmeta}   pm
        INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
        WHERE p.post_status <> %s
          AND pm.meta_key IN ($placeholders)
    ";

        // --- 2.  How many rows are we going to process?  ----------------------
        $count_sql  = $wpdb->prepare("SELECT COUNT(*) $sql_base", array_merge(['trash'], $meta_keys));

        $total      = (int) $wpdb->get_var($count_sql);
        if (! $total)
        {
            return;
        }

        // --- 3.  Page through the rows  ---------------------------------------
        for ($offset = 0; $offset < $total; $offset += $per_page)
        {
            $paged_sql = $wpdb->prepare(
                "SELECT pm.* $sql_base LIMIT %d OFFSET %d",
                array_merge(['trash'], $meta_keys, [$per_page, $offset])
            );

            $products = $wpdb->get_results($paged_sql);
            $this->processProducts($products);
        }
    }

    public function getCeMetaKeys()
    {
        $module_ids = array_keys(ModuleManager::getInstance()->getAffiliateParsers(true, true));
        $meta_keys = array();
        foreach ($module_ids as $module_id)
        {
            $meta_keys[] = ContentManager::META_PREFIX_DATA . $module_id;
        }

        return $meta_keys;
    }

    /**
     * The table is kept current by ProductIndexer. A full rebuild runs inline only
     * when forced (the admin "Scan" button); otherwise a stale index is rebuilt in
     * the background and the request never waits for it.
     */
    public function maybeScanProducts($forced = false)
    {
        if ($forced)
        {
            $this->truncateTable();
            ProductModel::model()->scanProducts();
            ProductScanState::touch();
            $this->markIndexCurrent();

            return true;
        }

        if (!$this->isIndexCurrent())
            ProductIndexer::scheduleRebuild();

        return false;
    }

    public function isIndexCurrent(): bool
    {
        return (int) \get_option(self::INDEX_VERSION_OPTION, 0) === self::INDEX_VERSION;
    }

    public function markIndexCurrent(): void
    {
        \update_option(self::INDEX_VERSION_OPTION, self::INDEX_VERSION, false);
    }

    public function deleteFor(int $post_id, ?string $module_id = null): void
    {
        $where = array('post_id = %d', array($post_id));
        if ($module_id !== null)
            $where = array('post_id = %d AND module_id = %s', array($post_id, $module_id));

        $this->deleteAll($where);
    }

    public function getLastSync()
    {
        return ProductScanState::get();
    }

    private function processProducts(array $metas)
    {
        $all_products = array();
        foreach ($metas as $meta)
        {
            // null for corrupted data
            if (!$data = ArrayHelper::unserializeArray($meta->meta_value))
            {
                continue;
            }

            $module_id = str_replace(ContentManager::META_PREFIX_DATA, '', $meta->meta_key);
            $all_products = array_merge($all_products, $this->rowsForModuleData($data, (int) $meta->post_id, $module_id, (int) $meta->meta_id));
        }
        if ($all_products)
        {
            $this->multipleInsert($all_products);
        }
    }

    public function rowsForModuleData(array $data, int $post_id, string $module_id, int $meta_id): array
    {
        $products = array();
        foreach ($data as $unique_id => $d)
        {
            if (!$unique_id)
            {
                continue;
            }

            $product = array(
                'last_update' => '',
                'stock_status' => ContentProduct::STOCK_STATUS_UNKNOWN,
                'price' => 0,
                'price_old' => 0,
                'currency_code' => '',
                'title' => '',
                'img' => '',
                'url' => '',
                'domain' => '',
            );
            foreach ($product as $k => $v)
            {
                if (isset($d[$k]))
                {
                    $product[$k] = $d[$k];
                }
                elseif (strstr($k, '_'))
                {
                    $pieces = explode('_', $k);
                    for ($i = 1; $i < count($pieces); $i++)
                    {
                        $pieces[$i] = ucfirst($pieces[$i]);
                    }
                    $kd = join('', $pieces);
                    if (isset($d[$kd]))
                    {
                        $product[$k] = $d[$kd];
                    }
                }
            }

            if ($product['last_update'])
            {
                $product['last_update'] = date("Y-m-d H:i:s", $product['last_update']);
            }
            else
            {
                $product['last_update'] = null;
            }

            $product['id'] = null;
            $product['create_date'] = \current_time('mysql');
            $product['unique_id'] = $d['unique_id'];
            $product['module_id'] = $module_id;
            $product['meta_id'] = $meta_id;
            $product['post_id'] = $post_id;

            $products[] = $product;
        }

        return $products;
    }

    static public function getStockStatuses()
    {
        return array(
            ContentProduct::STOCK_STATUS_IN_STOCK => __('In stock', 'content-egg'),
            ContentProduct::STOCK_STATUS_OUT_OF_STOCK => __('Out of stock', 'content-egg'),
            ContentProduct::STOCK_STATUS_UNKNOWN => __('Unknown', 'content-egg'),
        );
    }

    static public function getStockStatus($status_id)
    {
        $statuses = ProductModel::getStockStatuses();
        if (isset($status[$status_id]))
        {
            return $status[$status_id];
        }
        else
        {
            return null;
        }
    }
}
