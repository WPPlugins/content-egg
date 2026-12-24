<?php

namespace ContentEgg\application\admin;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\ExternalFeaturedImage;

/**
 * ExternalGalleryAdmin class file
 *
 * External gallery images in the WooCommerce product editor: the Product
 * gallery box gets an "Add external image URL" link. Removing and reordering
 * work through WooCommerce's own box.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class ExternalGalleryAdmin
{
    const NONCE = 'cegg_external_gallery';
    const MAX_SLOTS = 9;

    public static function initAction()
    {
        \add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueueScript'), 20);
        \add_action('wp_ajax_cegg_add_external_gallery_image', array(__CLASS__, 'ajaxAddImage'));
    }

    public static function enqueueScript($hook)
    {
        if (!in_array($hook, array('post.php', 'post-new.php'), true))
            return;

        $screen = \get_current_screen();
        if (!$screen || $screen->post_type !== 'product' || !\wp_script_is('wc-admin-product-meta-boxes', 'enqueued'))
            return;

        global $post;
        if (empty($post->ID))
            return;

        // Both plugins can be active: the link belongs to the one that owns the images.
        if (!ExternalFeaturedImage::ownsExternalImages($post->ID))
            return;

        $config = array(
            'nonce' => \wp_create_nonce(self::NONCE),
            'postId' => (int) $post->ID,
            'i18n' => array(
                'add' => __('Add external image URL', 'content-egg'),
                'prompt' => __('Image URL:', 'content-egg'),
                'error' => __('The image could not be added.', 'content-egg'),
            ),
        );

        \wp_add_inline_script('wc-admin-product-meta-boxes', 'window.ceggExternalGallery = ' . \wp_json_encode($config) . ';' . self::script());
    }

    private static function script()
    {
        return <<<'JS'
jQuery(function ($) {
    var cfg = window.ceggExternalGallery;
    var $list = $('#product_images_container ul.product_images');
    var $add = $('.add_product_images a').first();
    if (!cfg || !$list.length || !$add.length)
        return;

    var $link = $('<a href="#" />').text(cfg.i18n.add);
    // Same padding as WooCommerce's own link, right below it.
    $('<p class="cegg-add-external-image hide-if-no-js" />')
        .css({ padding: '0 12px 12px', marginTop: '-12px' })
        .append($link)
        .insertAfter($add.closest('p'));

    $link.on('click', function (event) {
        event.preventDefault();

        var url = window.prompt(cfg.i18n.prompt);
        if (!url || !$.trim(url))
            return;

        $.post(window.ajaxurl, {
            action: 'cegg_add_external_gallery_image',
            nonce: cfg.nonce,
            post_id: cfg.postId,
            url: $.trim(url),
            gallery: $('#product_image_gallery').val()
        }).done(function (response) {
            if (!response || !response.success) {
                window.alert(response && response.data && response.data.message ? response.data.message : cfg.i18n.error);
                return;
            }

            var $item = $('<li class="image" />')
                .attr('data-attachment_id', response.data.id)
                .attr('data-media_type', 'image')
                .attr('data-source_type', 'attachment')
                .append($('<img />').attr('src', response.data.src))
                .append($('<ul class="actions" />').append($('<li />').append(
                    $('<a href="#" class="delete tips" />')
                        .attr('title', $add.data('delete'))
                        .attr('data-tip', $add.data('delete'))
                        .text($add.data('text'))
                )));
            $list.append($item);

            // WooCommerce rebuilds its hidden gallery fields in the sortable's update handler.
            var update = $list.sortable('option', 'update');
            if (typeof update === 'function')
                update();
        }).fail(function () {
            window.alert(cfg.i18n.error);
        });
    });
});
JS;
    }

    public static function ajaxAddImage()
    {
        if (!\check_ajax_referer(self::NONCE, 'nonce', false))
            \wp_send_json_error(array('message' => __('Invalid nonce', 'content-egg')));

        $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
        if (!$post_id || \get_post_type($post_id) !== 'product' || !\current_user_can('edit_post', $post_id))
            \wp_send_json_error(array('message' => __('You don\'t have access to this page.', 'content-egg')));

        $url = isset($_POST['url']) ? \esc_url_raw(trim((string) \wp_unslash($_POST['url'])), array('http', 'https')) : '';
        if (!$url || !\wp_http_validate_url($url))
            \wp_send_json_error(array('message' => __('Enter a valid image URL.', 'content-egg')));

        if (!self::isImageUrl($url))
            \wp_send_json_error(array('message' => __('This URL does not open an image.', 'content-egg')));

        // Slots the gallery uses right now, unsaved edits included.
        $posted = isset($_POST['gallery']) ? explode(',', (string) \wp_unslash($_POST['gallery'])) : array();
        $slot = self::freeSlot($posted, $post_id);
        if ($slot === null)
            \wp_send_json_error(array('message' => __('A gallery can hold up to 9 external images.', 'content-egg')));

        ExternalFeaturedImage::updateExternalMeta($url, $post_id, $slot);
        ExternalFeaturedImage::markGalleryManaged($post_id);

        \wp_send_json_success(array(
            'id' => ExternalFeaturedImage::generateFakeId($post_id, $slot),
            'src' => $url,
        ));
    }

    /**
     * First external slot (1-9) of this product that the posted gallery does
     * not use yet, null when all nine are taken.
     */
    public static function freeSlot(array $gallery_ids, $post_id)
    {
        $used = array();
        foreach ($gallery_ids as $id)
        {
            $key = ExternalFeaturedImage::getSlotKey(trim((string) $id), $post_id);
            if ($key !== false)
                $used[] = $key;
        }

        $free = array_values(array_diff(range(1, self::MAX_SLOTS), $used));

        return $free ? $free[0] : null;
    }

    /**
     * The URL answers 200 with an image content type. Fetched with the safe
     * HTTP API, so private and local hosts are refused.
     */
    public static function isImageUrl($url)
    {
        $response = \wp_safe_remote_get($url, array(
            'timeout' => 10,
            'redirection' => 3,
            'limit_response_size' => 512 * 1024,
        ));

        if (\is_wp_error($response) || (int) \wp_remote_retrieve_response_code($response) !== 200)
            return false;

        $type = \wp_remote_retrieve_header($response, 'content-type');
        if (is_array($type))
            $type = end($type);

        return stripos((string) $type, 'image/') === 0;
    }
}
