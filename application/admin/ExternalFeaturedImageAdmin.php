<?php

namespace ContentEgg\application\admin;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\ExternalFeaturedImage;

/**
 * ExternalFeaturedImageAdmin class file
 *
 * The external featured image in the WooCommerce Product image box: "Remove
 * featured image" removes it, picking a media file replaces it (when the
 * external image has priority), and a link sets another external URL. Any of
 * these keeps sync from putting the image back.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class ExternalFeaturedImageAdmin
{
    const NONCE = 'cegg_external_featured';

    public static function initAction()
    {
        // Before core's handler, which has nothing to delete for a purely external image.
        \add_action('wp_ajax_set-post-thumbnail', array(__CLASS__, 'handleRemove'), 1);
        \add_action('added_post_meta', array(__CLASS__, 'onThumbnailMeta'), 10, 3);
        \add_action('updated_post_meta', array(__CLASS__, 'onThumbnailMeta'), 10, 3);
        \add_filter('admin_post_thumbnail_html', array(__CLASS__, 'appendSetLink'), 20, 2);
        \add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueueScript'), 20);
        \add_action('wp_ajax_cegg_set_external_featured_image', array(__CLASS__, 'ajaxSetImage'));
        \add_action('wp_ajax_cegg_remove_external_featured_image', array(__CLASS__, 'ajaxRemoveImage'));
    }

    /**
     * The block editor saves the featured image through the REST API, not
     * through the set-post-thumbnail ajax handled below.
     */
    public static function initRest()
    {
        foreach (\get_post_types(array('show_in_rest' => true)) as $post_type)
        {
            if (\post_type_supports($post_type, 'thumbnail'))
                \add_action('rest_after_insert_' . $post_type, array(__CLASS__, 'onRestSave'), 10, 3);
        }
    }

    /**
     * Replace or remove in the block editor: the same outcome as in the classic
     * box, or the external image comes back after reload.
     *
     * @param \WP_Post         $post
     * @param \WP_REST_Request $request
     * @param bool             $creating
     */
    public static function onRestSave($post, $request, $creating)
    {
        if ($creating || !$request->has_param('featured_media'))
            return;

        $post_id = (int) $post->ID;
        if (!ExternalFeaturedImage::getExternalImageMeta($post_id))
            return;

        $media_id = (int) $request['featured_media'];

        // The fake id the editor was given for the external image: nothing changed.
        if ((string) $media_id === ExternalFeaturedImage::generateFakeId($post_id, 0))
            return;

        // A media file under internal priority already wins over the external image.
        if ($media_id > 0 && !ExternalFeaturedImage::isExternalPriority())
            return;

        ExternalFeaturedImage::removeExternalFeaturedImage($post_id);
        ExternalFeaturedImage::markFeaturedManaged($post_id);
    }

    /**
     * A request of core's "set post thumbnail" ajax: a post id and a numeric thumbnail id.
     */
    public static function isThumbnailSetRequest(array $request)
    {
        return !empty($request['post_id']) && is_numeric($request['post_id'])
            && isset($request['thumbnail_id']) && is_numeric($request['thumbnail_id']);
    }

    /**
     * "Remove featured image" on a product with external images.
     */
    public static function handleRemove()
    {
        if (!self::isThumbnailSetRequest($_POST) || (int) $_POST['thumbnail_id'] !== -1)
            return;

        $post_id = (int) $_POST['post_id'];
        if (!ExternalFeaturedImage::ownsExternalImages($post_id))
            return;

        // The same checks as core, which answers the error when they fail.
        $json = !empty($_REQUEST['json']);
        if (!\current_user_can('edit_post', $post_id) || !\check_ajax_referer($json ? "update-post_$post_id" : "set_post_thumbnail-$post_id", false, false))
            return;

        $html = self::removeImage($post_id);
        if ($json)
            \wp_send_json_success($html);

        \wp_die($html);
    }

    /**
     * Remove the external featured image and keep sync from putting it back.
     * Returns the rebuilt Product image box.
     */
    private static function removeImage($post_id)
    {
        ExternalFeaturedImage::removeExternalFeaturedImage($post_id);
        ExternalFeaturedImage::markFeaturedManaged($post_id);
        \delete_post_thumbnail($post_id);

        return \_wp_post_thumbnail_html(null, $post_id);
    }

    /**
     * A media file picked in the box while the external image has priority would
     * stay hidden behind the external one.
     */
    public static function onThumbnailMeta($meta_id, $post_id, $meta_key)
    {
        if ($meta_key !== '_thumbnail_id' || !\wp_doing_ajax())
            return;

        if (!isset($_POST['action']) || $_POST['action'] !== 'set-post-thumbnail')
            return;

        if (!ExternalFeaturedImage::isExternalPriority() || !ExternalFeaturedImage::getExternalImageMeta($post_id))
            return;

        ExternalFeaturedImage::removeExternalFeaturedImage($post_id);
        ExternalFeaturedImage::markFeaturedManaged($post_id);
    }

    public static function appendSetLink($html, $post_id)
    {
        if (!ExternalFeaturedImage::ownsExternalImages($post_id))
            return $html;

        $html .= '<p class="hide-if-no-js"><a href="#" class="cegg-set-external-image">' . \esc_html__('Set external image URL', 'content-egg') . '</a></p>';

        // Core has no remove link for an image that is not an attachment.
        if (ExternalFeaturedImage::getExternalImageMeta($post_id))
            $html .= '<p class="hide-if-no-js"><a href="#" class="cegg-remove-external-image" style="color:#b32d2e">' . \esc_html__('Remove external image', 'content-egg') . '</a></p>';

        return $html;
    }

    public static function enqueueScript($hook)
    {
        if (!in_array($hook, array('post.php', 'post-new.php'), true))
            return;

        $screen = \get_current_screen();
        if (!$screen || $screen->post_type !== 'product' || !\wp_script_is('wc-admin-product-meta-boxes', 'enqueued'))
            return;

        global $post;
        if (empty($post->ID) || !ExternalFeaturedImage::ownsExternalImages($post->ID))
            return;

        $config = array(
            'nonce' => \wp_create_nonce(self::NONCE),
            'postId' => (int) $post->ID,
            'i18n' => array(
                'prompt' => __('Image URL:', 'content-egg'),
                'error' => __('The image could not be changed.', 'content-egg'),
            ),
        );

        \wp_add_inline_script('wc-admin-product-meta-boxes', 'window.ceggExternalFeatured = ' . \wp_json_encode($config) . ';' . self::script());
    }

    private static function script()
    {
        return <<<'JS'
jQuery(function ($) {
    var cfg = window.ceggExternalFeatured;
    if (!cfg)
        return;

    function show(response) {
        if (!response || !response.success) {
            window.alert(response && response.data && response.data.message ? response.data.message : cfg.i18n.error);
            return;
        }
        $('.inside', '#postimagediv').html(response.data.html);
    }

    // The box is rebuilt after every change, so the clicks are delegated.
    $('#postimagediv').on('click', '.cegg-remove-external-image', function (event) {
        event.preventDefault();

        $.post(window.ajaxurl, {
            action: 'cegg_remove_external_featured_image',
            nonce: cfg.nonce,
            post_id: cfg.postId
        }).done(show).fail(function () {
            window.alert(cfg.i18n.error);
        });
    });

    $('#postimagediv').on('click', '.cegg-set-external-image', function (event) {
        event.preventDefault();

        var url = window.prompt(cfg.i18n.prompt);
        if (!url || !$.trim(url))
            return;

        $.post(window.ajaxurl, {
            action: 'cegg_set_external_featured_image',
            nonce: cfg.nonce,
            post_id: cfg.postId,
            url: $.trim(url)
        }).done(show).fail(function () {
            window.alert(cfg.i18n.error);
        });
    });
});
JS;
    }

    public static function ajaxRemoveImage()
    {
        if (!\check_ajax_referer(self::NONCE, 'nonce', false))
            \wp_send_json_error(array('message' => __('Invalid nonce', 'content-egg')));

        $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
        if (!$post_id || \get_post_type($post_id) !== 'product' || !\current_user_can('edit_post', $post_id) || !ExternalFeaturedImage::ownsExternalImages($post_id))
            \wp_send_json_error(array('message' => __('You don\'t have access to this page.', 'content-egg')));

        \wp_send_json_success(array('html' => self::removeImage($post_id)));
    }

    public static function ajaxSetImage()
    {
        if (!\check_ajax_referer(self::NONCE, 'nonce', false))
            \wp_send_json_error(array('message' => __('Invalid nonce', 'content-egg')));

        $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
        if (!$post_id || \get_post_type($post_id) !== 'product' || !\current_user_can('edit_post', $post_id))
            \wp_send_json_error(array('message' => __('You don\'t have access to this page.', 'content-egg')));

        $url = isset($_POST['url']) ? \esc_url_raw(trim((string) \wp_unslash($_POST['url'])), array('http', 'https')) : '';
        if (!$url || !\wp_http_validate_url($url))
            \wp_send_json_error(array('message' => __('Enter a valid image URL.', 'content-egg')));

        if (!ExternalGalleryAdmin::isImageUrl($url))
            \wp_send_json_error(array('message' => __('This URL does not open an image.', 'content-egg')));

        ExternalFeaturedImage::updateExternalMeta($url, $post_id, 0);
        // A media file would win over the URL in the internal-priority mode.
        \delete_post_thumbnail($post_id);
        ExternalFeaturedImage::markFeaturedManaged($post_id);

        \wp_send_json_success(array('html' => \_wp_post_thumbnail_html(null, $post_id)));
    }
}
