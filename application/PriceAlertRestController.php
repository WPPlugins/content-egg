<?php

namespace ContentEgg\application;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\email\EmailLayout;
use ContentEgg\application\components\PriceAlertMailer;

/**
 * PriceAlertRestController class file
 *
 * The settings screen previews and test-sends an email from what is typed in
 * the form, saved or not. Both routes go through one render, so a preview
 * cannot show something a test send would not produce.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceAlertRestController
{

    const NAMESPACE = 'content-egg/v1';

    const KEYS = array(PriceAlertMailer::KEY_ACTIVATION, PriceAlertMailer::KEY_ALERT, PriceAlertMailer::KEY_BACK_IN_STOCK);

    private static $instance = null;

    public static function getInstance(): self
    {
        if (self::$instance === null)
            self::$instance = new self;

        return self::$instance;
    }

    public function init(): void
    {
        \add_action('rest_api_init', array($this, 'registerRoutes'));
    }

    public function registerRoutes(): void
    {
        foreach (array('preview', 'test') as $action)
        {
            \register_rest_route(self::NAMESPACE, '/price-alerts/email/(?P<key>[a-z_]+)/' . $action, array(
                'methods' => \WP_REST_Server::CREATABLE,
                'callback' => array($this, $action),
                'permission_callback' => array($this, 'canManage'),
            ));
        }
    }

    public function canManage(): bool
    {
        return \current_user_can('manage_options');
    }

    public function preview(\WP_REST_Request $request)
    {
        $key = (string) $request->get_param('key');
        if (!in_array($key, self::KEYS, true))
            return self::error('cegg_unknown_email', \__('Unknown email template.', 'content-egg'), 404);

        $rendered = self::renderPreview(
            $key,
            (string) $request->get_param('subject'),
            (string) $request->get_param('body'),
            (string) $request->get_param('design')
        );

        return \rest_ensure_response(array('subject' => $rendered['subject'], 'html' => $rendered['html']));
    }

    /**
     * Delivered to the WordPress admin address, never to a subscriber.
     */
    public function test(\WP_REST_Request $request)
    {
        $key = (string) $request->get_param('key');
        if (!in_array($key, self::KEYS, true))
            return self::error('cegg_unknown_email', \__('Unknown email template.', 'content-egg'), 404);

        $to = (string) \get_option('admin_email');
        if (!\is_email($to))
            return self::error('cegg_no_recipient', \__('The WordPress admin email address is not valid.', 'content-egg'), 400);

        $rendered = self::renderPreview(
            $key,
            (string) $request->get_param('subject'),
            (string) $request->get_param('body'),
            (string) $request->get_param('design')
        );

        /* translators: %s: the email subject */
        $subject = sprintf(\__('[Test] %s', 'content-egg'), $rendered['subject']);

        $sent = PriceAlert::mail($to, $subject, $rendered['html'], '', array(), $rendered['text'], $rendered['site_name_sender']);
        if (!$sent)
            return self::error('cegg_send_failed', \__('The email could not be sent.', 'content-egg'), 500);

        return \rest_ensure_response(array('sent' => true, 'to' => $to));
    }

    /**
     * The body goes through what a save applies, in the same order, so the
     * preview shows what would be stored and not what was typed. An empty or
     * unknown design follows the site.
     *
     * @return array subject, html, text, site_name_sender
     */
    public static function renderPreview(string $key, string $subject, string $body, string $design): array
    {
        if ($design !== 'classic' && $design !== 'modern')
            $design = PriceAlert::isModern() ? 'modern' : 'classic';

        $body = trim(\wp_kses_post(EmailLayout::stripStyleBlocks($body)));

        // Subjects are saved with tags stripped.
        $subject = trim(\wp_strip_all_tags($subject));

        return PriceAlertMailer::renderSample($key, $subject, $body, $design);
    }

    private static function error(string $code, string $message, int $status)
    {
        return new \WP_REST_Response(array('code' => $code, 'message' => $message), $status);
    }
}
