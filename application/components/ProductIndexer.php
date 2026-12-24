<?php

namespace ContentEgg\application\components;

defined('\ABSPATH') || exit;

use ContentEgg\application\models\ProductModel;
use ContentEgg\application\helpers\ArrayHelper;

/**
 * ProductIndexer class file
 *
 * Keeps wp_cegg_product in step with the _cegg_data_* post meta it mirrors.
 * Every writer (editor, price updater, import, AI, agents) goes through post
 * meta, so the meta hooks catch them all. Touched (post, module) pairs are
 * collected and re-indexed once, at shutdown.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class ProductIndexer
{
    const REBUILD_HOOK = 'cegg_product_index_rebuild';

    /** "post_id|module_id" => [post_id, module_id or null for every module] */
    private static $queue = array();
    private static $flush_hooked = false;

    public static function initAction()
    {
        \add_action('added_post_meta', array(__CLASS__, 'onMeta'), 10, 3);
        \add_action('updated_post_meta', array(__CLASS__, 'onMeta'), 10, 3);
        \add_action('deleted_post_meta', array(__CLASS__, 'onMeta'), 10, 3);
        \add_action('trashed_post', array(__CLASS__, 'onPost'));
        \add_action('untrashed_post', array(__CLASS__, 'onPost'));
        \add_action('deleted_post', array(__CLASS__, 'onPost'));
        \add_action(self::REBUILD_HOOK, array(__CLASS__, 'rebuild'));
    }

    public static function onMeta($meta_id, $post_id, $meta_key)
    {
        if (strpos((string) $meta_key, ContentManager::META_PREFIX_DATA) !== 0)
            return;

        self::enqueue((int) $post_id, substr($meta_key, strlen(ContentManager::META_PREFIX_DATA)));
    }

    public static function onPost($post_id)
    {
        self::enqueue((int) $post_id, null);
    }

    public static function scheduleRebuild()
    {
        if (!\wp_next_scheduled(self::REBUILD_HOOK))
            \wp_schedule_single_event(time(), self::REBUILD_HOOK);
    }

    public static function rebuild()
    {
        ProductModel::model()->maybeScanProducts(true);
    }

    public static function flush()
    {
        $queue = self::$queue;
        self::$queue = array();
        if (!$queue)
            return;

        $model = ProductModel::model();
        $indexed_keys = array_flip($model->getCeMetaKeys());

        foreach ($queue as $pair)
        {
            list($post_id, $module_id) = $pair;
            $model->deleteFor($post_id, $module_id);

            $post = \get_post($post_id);
            if (!$post || $post->post_status === 'trash')
                continue;

            $rows = array();
            foreach (self::metaRows($post_id, $module_id) as $meta)
            {
                if (!isset($indexed_keys[$meta->meta_key]))
                    continue;
                if (!$data = ArrayHelper::unserializeArray($meta->meta_value))
                    continue;

                $meta_module_id = substr($meta->meta_key, strlen(ContentManager::META_PREFIX_DATA));
                $rows = array_merge($rows, $model->rowsForModuleData($data, $post_id, $meta_module_id, (int) $meta->meta_id));
            }

            if ($rows)
                $model->multipleInsert($rows);
        }
    }

    private static function enqueue(int $post_id, ?string $module_id)
    {
        if ($post_id <= 0)
            return;

        // A whole-post entry covers every module of that post.
        if (isset(self::$queue[$post_id . '|']))
            return;
        if ($module_id === null)
        {
            foreach (array_keys(self::$queue) as $key)
            {
                if (strpos($key, $post_id . '|') === 0)
                    unset(self::$queue[$key]);
            }
        }

        self::$queue[$post_id . '|' . (string) $module_id] = array($post_id, $module_id);

        if (!self::$flush_hooked)
        {
            \add_action('shutdown', array(__CLASS__, 'flush'));
            self::$flush_hooked = true;
        }
    }

    private static function metaRows(int $post_id, ?string $module_id): array
    {
        global $wpdb;

        if ($module_id !== null)
            return $wpdb->get_results($wpdb->prepare("SELECT meta_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $post_id, ContentManager::META_PREFIX_DATA . $module_id));

        return $wpdb->get_results($wpdb->prepare("SELECT meta_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s", $post_id, $wpdb->esc_like(ContentManager::META_PREFIX_DATA) . '%'));
    }
}
