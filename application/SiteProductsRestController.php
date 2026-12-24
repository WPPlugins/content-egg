<?php

namespace ContentEgg\application;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\SiteProductLibrary;

/**
 * SiteProductsRestController class file
 *
 * Editor endpoints for the picker's "Site products" tab: search products stored
 * in any post (Pro) and resolve refs bound from other posts (any edition — the
 * editor needs it to show such rows, which render in Free too).
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class SiteProductsRestController extends \WP_REST_Controller
{
    protected $namespace = 'cegg/v1';

    private static $instance = null;

    public static function getInstance()
    {
        if (self::$instance == null)
            self::$instance = new self;

        return self::$instance;
    }

    private function __construct()
    {
    }

    public function init()
    {
        \add_action('rest_api_init', array($this, 'register_routes'));
    }

    public function register_routes()
    {
        \register_rest_route(
            $this->namespace,
            '/site-products',
            array(
                array(
                    'methods' => \WP_REST_Server::READABLE,
                    'callback' => array($this, 'search'),
                    'permission_callback' => array($this, 'permissions_check'),
                    'args' => array(
                        'context_post_id' => array('type' => 'integer', 'required' => true),
                        'q' => array('type' => 'string', 'default' => ''),
                        'module_id' => array('type' => 'string', 'default' => ''),
                        'offset' => array('type' => 'integer', 'default' => 0, 'minimum' => 0),
                    ),
                ),
            )
        );

        \register_rest_route(
            $this->namespace,
            '/site-products/resolve',
            array(
                array(
                    'methods' => \WP_REST_Server::CREATABLE,
                    'callback' => array($this, 'resolve'),
                    'permission_callback' => array($this, 'permissions_check'),
                    'args' => array(
                        'context_post_id' => array('type' => 'integer', 'required' => true),
                        'refs' => array('type' => 'array', 'default' => array()),
                    ),
                ),
            )
        );
    }

    public function permissions_check($request)
    {
        $post_id = (int) $request['context_post_id'];

        if (!\get_post($post_id))
            return new \WP_Error('cegg_not_found', \__('Invalid post ID.', 'content-egg'), array('status' => 404));

        return \current_user_can('edit_post', $post_id);
    }

    public function search($request)
    {
        if (!Plugin::isPro())
            return new \WP_Error('cegg_pro_required', \__('Available in Content Egg Pro', 'content-egg'), array('status' => 403));

        return \rest_ensure_response(SiteProductLibrary::search(
            (string) $request['q'],
            \sanitize_text_field((string) $request['module_id']),
            (int) $request['context_post_id'],
            (int) $request['offset']
        ));
    }

    public function resolve($request)
    {
        $refs = is_array($request['refs']) ? $request['refs'] : array();

        return \rest_ensure_response(SiteProductLibrary::resolve(
            array_filter($refs, 'is_array'),
            (int) $request['context_post_id']
        ));
    }
}
