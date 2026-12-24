<?php

namespace ContentEgg\application\components;

defined('\ABSPATH') || exit;

use ContentEgg\application\models\ProductModel;
use ContentEgg\application\helpers\TemplateHelper;

/**
 * SiteProductLibrary class file
 *
 * Finds products already stored in any post of the site (via the
 * wp_cegg_product index) so a block can bind them by reference, and resolves
 * such references back for the editor.
 *
 * Visibility follows ProductsAccess: a result is offered only if the current
 * user may read its post AND the page being edited may show it — what you can
 * pick is exactly what will render.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class SiteProductLibrary
{
    const PER_PAGE = 20;
    const MIN_QUERY = 2;
    const MAX_REFS = 100;
    const BATCH_SIZE = 50;
    const MAX_BATCHES = 5;

    /**
     * One page of results the user can pick, starting at SQL row $offset.
     * Rows the user may not pick are dropped after the query, so further rows
     * are read (a few batches at most) until the page is full.
     *
     * @return array{items: array, has_more: bool, next_offset: int, index_building: bool}
     */
    public static function search(string $q, string $module_id, int $context_post_id, int $offset): array
    {
        global $wpdb;

        $model = ProductModel::model();
        $index_building = !$model->isIndexCurrent();
        if ($index_building)
            $model->maybeScanProducts(); // only schedules the background rebuild

        $q = trim($q);
        $empty = array('items' => array(), 'has_more' => false, 'next_offset' => 0, 'index_building' => $index_building);
        if (mb_strlen($q) < self::MIN_QUERY)
            return $empty;

        $coupon_ids = self::couponModuleIds();
        if ($module_id !== '' && in_array($module_id, $coupon_ids, true))
            return $empty;

        $table = $model->tableName();
        $where = array('p.post_status NOT IN (\'trash\', \'auto-draft\', \'inherit\')', 'i.title LIKE %s');
        $args = array('%' . $wpdb->esc_like($q) . '%');
        if ($module_id !== '')
        {
            $where[] = 'i.module_id = %s';
            $args[] = $module_id;
        }
        if ($coupon_ids)
        {
            $where[] = 'i.module_id NOT IN (' . implode(',', array_fill(0, count($coupon_ids), '%s')) . ')';
            $args = array_merge($args, $coupon_ids);
        }

        // GROUP BY: a background rebuild can briefly leave duplicate rows.
        // ORDER BY ends on the full key so pages never shift or overlap.
        $sql = "SELECT i.post_id, i.module_id, i.unique_id, MAX(i.title) AS title, MAX(i.img) AS img, MAX(i.price) AS price,
                    MAX(i.currency_code) AS currency_code, MAX(i.stock_status) AS stock_status, MAX(i.url) AS url, MAX(i.domain) AS domain
             FROM {$table} i INNER JOIN {$wpdb->posts} p ON p.ID = i.post_id
             WHERE " . implode(' AND ', $where) . "
             GROUP BY i.post_id, i.module_id, i.unique_id
             ORDER BY title ASC, i.post_id ASC, i.module_id ASC, i.unique_id ASC
             LIMIT %d OFFSET %d";

        $offset = max(0, $offset);
        $items = array();
        $allowed = array();
        $has_more = false;
        for ($batch = 0; $batch < self::MAX_BATCHES && count($items) < self::PER_PAGE; $batch++)
        {
            $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($args, array(self::BATCH_SIZE, $offset))), ARRAY_A);
            $has_more = count($rows) === self::BATCH_SIZE;

            foreach ($rows as $row)
            {
                $offset++;
                $post_id = (int) $row['post_id'];
                if (!isset($allowed[$post_id]))
                    $allowed[$post_id] = self::isPickable($post_id, $context_post_id);
                if ($allowed[$post_id])
                    $items[] = self::toSiteProduct($row, $post_id);

                if (count($items) >= self::PER_PAGE)
                {
                    // Rows left in this batch, or a full batch: there may be more.
                    $has_more = $has_more || $row !== end($rows);
                    break;
                }
            }

            if (!$has_more)
                break;
        }

        return array('items' => $items, 'has_more' => $has_more, 'next_offset' => $offset, 'index_building' => $index_building);
    }

    /**
     * @param array $refs [{post_id, module_id, unique_id}]
     */
    public static function resolve(array $refs, int $context_post_id): array
    {
        $items = array();
        foreach (array_slice(array_values($refs), 0, self::MAX_REFS) as $ref)
        {
            $post_id = (int) ($ref['post_id'] ?? 0);
            $module_id = (string) ($ref['module_id'] ?? '');
            $unique_id = (string) ($ref['unique_id'] ?? '');
            $out = array('post_id' => $post_id, 'module_id' => $module_id, 'unique_id' => $unique_id);

            $post = $post_id > 0 ? \get_post($post_id) : null;
            if (!$post || $post->post_status === 'trash')
                $items[] = $out + array('status' => 'unavailable', 'reason' => 'post_missing');
            elseif (!ProductsAccess::canShowFor($post_id, $context_post_id) || !\current_user_can('read_post', $post_id))
                $items[] = $out + array('status' => 'unavailable', 'reason' => 'no_access');
            elseif (!$product = self::liveProduct($unique_id, $module_id, $post_id))
                $items[] = $out + array('status' => 'unavailable', 'reason' => 'product_missing');
            else
                $items[] = $out + array('status' => 'ok', 'product' => self::toSiteProduct($product + array('module_id' => $module_id), $post_id));
        }

        return array('items' => $items);
    }

    private static function isPickable(int $post_id, int $context_post_id): bool
    {
        return \current_user_can('read_post', $post_id) && ProductsAccess::canShowFor($post_id, $context_post_id);
    }

    private static function liveProduct(string $unique_id, string $module_id, int $post_id): ?array
    {
        if ($module_id === '' || $unique_id === '' || !ModuleManager::getInstance()->moduleExists($module_id))
            return null;

        $product = ContentManager::getProductbyUniqueId($unique_id, $module_id, $post_id);

        return is_array($product) ? $product : null;
    }

    /** Index rows and live items use the same keys except currency. */
    private static function toSiteProduct(array $d, int $post_id): array
    {
        $url = (string) ($d['orig_url'] ?? $d['url'] ?? '');
        $domain = (string) ($d['domain'] ?? '');
        if ($domain === '' && $url !== '')
            $domain = preg_replace('~^www\.~', '', (string) parse_url($url, PHP_URL_HOST));

        $post = \get_post($post_id);
        $price = isset($d['price']) && $d['price'] !== '' ? (float) $d['price'] : null;
        $currency_code = (string) ($d['currency_code'] ?? $d['currencyCode'] ?? '');

        return array(
            'post_id' => $post_id,
            'module_id' => (string) $d['module_id'],
            'unique_id' => (string) $d['unique_id'],
            'title' => (string) ($d['title'] ?? ''),
            'img' => (string) ($d['img'] ?? ''),
            'price' => $price,
            'currency_code' => $currency_code,
            // Same formatter the picker's other tabs get from the server (formatPrice.js).
            '_priceFormatted' => $price ? TemplateHelper::formatPriceCurrency($price, $currency_code) : '',
            'stock_status' => (int) ($d['stock_status'] ?? 0),
            'domain' => $domain,
            'post_title' => $post ? \get_the_title($post) : '',
            'post_status' => $post ? $post->post_status : '',
            'edit_url' => (string) \get_edit_post_link($post_id, 'raw'),
        );
    }

    private static function couponModuleIds(): array
    {
        return array_values(ModuleManager::getInstance()->getParserModuleIdsByTypes(ParserModule::PARSER_TYPE_COUPON, false));
    }
}
