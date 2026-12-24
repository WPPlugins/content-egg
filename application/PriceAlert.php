<?php

namespace ContentEgg\application;

defined('\ABSPATH') || exit;

use ContentEgg\application\models\PriceAlertDailyModel;
use ContentEgg\application\models\PriceAlertModel;
use ContentEgg\application\helpers\TextHelper;
use ContentEgg\application\models\PriceHistoryModel;
use ContentEgg\application\components\ContentManager;
use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\helpers\TemplateHelper;
use ContentEgg\application\admin\GeneralConfig;
use ContentEgg\application\components\ContentProduct;
use ContentEgg\application\components\OfferCondition;
use ContentEgg\application\components\pricehistory\TrackedItems;
use ContentEgg\application\components\PriceAlertLimits;
use ContentEgg\application\components\PriceAlertMailer;
use ContentEgg\application\components\PriceAlertPrivacy;
use ContentEgg\application\components\PriceAlertPage;
use ContentEgg\application\components\PriceAlertQueue;
use ContentEgg\application\components\PriceAlertSender;

/**
 * PriceAlert class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceAlert
{

    // Any drop alerts on a fall of this many percent; the filter changes it.
    const ANY_DROP_PERCENT = 1;
    const MODE_ANY_DROP = 'any_drop';
    const MODE_BACK_IN_STOCK = 'back_in_stock';

    private static $instance = null;
    private $tickbox_message;
    private $tickbox_subject;
    private $tickbox_error = false;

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
        // Before the guard: rows already queued must still leave when the
        // drain runs, and the drain itself decides whether alerts are on.
        PriceAlertQueue::init();

        // Also before the guard: a subscriber can always leave, and the links
        // in mail already delivered keep working with alerts switched off.
        // Only validate depends on the switch, inside the method.
        // POST goes on init: a one-click POST from a mail provider can hit any
        // URL, and a URL that is not a page never reaches template_redirect.
        // Priority 20, after this method itself, which is called from init 10.
        \add_action('init', array($this, 'subscriptionPost'), 20);
        \add_action('template_redirect', array($this, 'subscriptionManager'));

        // Also before the guard: a site that switched alerts off still holds the
        // addresses and must be able to export and erase them.
        PriceAlertPrivacy::init();

        // Also before the guard: a post deleted for good takes its alerts along,
        // whether alerts are on or not. A trashed post keeps them.
        \add_action('deleted_post', array($this, 'deletePostAlerts'));

        if (!self::isPriceAlertAllowed())
            return;

        if (\is_admin())
        {
            // anonymous visitors
            \add_action('wp_ajax_nopriv_start_tracking', array($this, 'ajaxTrackProduct'));
            // logged in users
            \add_action('wp_ajax_start_tracking', array($this, 'ajaxTrackProduct'));
            \add_action('wp_ajax_nopriv_cegg_alert_nonce', array($this, 'ajaxNonce'));
            \add_action('wp_ajax_cegg_alert_nonce', array($this, 'ajaxNonce'));
        }

        // Priority 20: init() itself runs on init 10, and a callback added to the
        // priority that is running is never reached.
        if (self::isRehubTheme())
            \add_action('init', array($this, 'registerJs'), 20);

    }

    public function deletePostAlerts($post_id): void
    {
        PriceAlertModel::model()->deleteForPost((int) $post_id);
    }

    /**
     * A fresh nonce for a page that came from a cache: the one printed in its
     * HTML may be older than the 24 hours a nonce lives. The server still
     * demands it on the subscription itself.
     */
    public function ajaxNonce(): void
    {
        \nocache_headers();
        \wp_send_json(array('nonce' => \wp_create_nonce('cegg-price-alert')));
    }

    public function ajaxTrackProduct()
    {
        if (!isset($_POST['nonce']) || !\wp_verify_nonce(sanitize_key($_POST['nonce']), 'cegg-price-alert'))
            $this->jsonError(Translator::translate('Your session has expired. Please reload the page and try again.'));

        $module_id = isset($_POST['module_id']) ? TextHelper::clearModuleId(sanitize_text_field(wp_unslash($_POST['module_id']))) : null;
        $unique_id = isset($_POST['unique_id']) ? TextHelper::clearId(sanitize_text_field(wp_unslash($_POST['unique_id']))) : null;
        $price = isset($_POST['price']) ? (float) TextHelper::parsePriceAmount(sanitize_text_field(wp_unslash($_POST['price']))) : null;
        $post_id = isset($_POST['post_id']) ? intval(wp_unslash($_POST['post_id'])) : null;
        $email = isset($_POST['email']) ? strtolower(sanitize_email(wp_unslash($_POST['email']))) : null;
        $accepted = isset($_POST['accepted']) ? boolval(wp_unslash($_POST['accepted'])) : null;
        $mode = self::requestMode();

        // A bot fills every field it finds. It gets the usual answer and nothing
        // is stored, so it learns nothing from a refusal.
        if (!empty($_POST['cegg_hp_7k2']))
            $this->jsonResult($this->subscribedMessage($mode), 'success');

        if (!$module_id || !$unique_id || !$post_id || TrackedItems::isExcluded($module_id))
            $this->jsonError(Translator::translate('Invalid request.'));

        // find product, check post_id
        $product = ContentManager::getProductbyUniqueId($unique_id, $module_id, $post_id);
        if (!$product || !PriceAlertSender::postAvailable($post_id))
            $this->jsonError(Translator::translate('Product not found.'));

        // The price now is the product's. A sold-out product may have none
        // left; its last stored price stands in for the start of the alert.
        $current_price = !empty($product['price']) ? (float) $product['price'] : 0.0;
        if ($current_price <= 0)
            $current_price = (float) PriceHistoryModel::model()->getLastPriceValue($unique_id, $module_id);

        // The price comes from the product when the visitor asked for any drop,
        // and a back-in-stock request has none.
        if ($mode === self::MODE_ANY_DROP)
        {
            $price = self::anyDropTarget($current_price);
            if ($price <= 0)
                $this->jsonError(Translator::translate('The price has already been reached.'));
        }
        elseif ($mode === self::MODE_BACK_IN_STOCK)
            $price = null;

        if ((!$price && $mode !== self::MODE_BACK_IN_STOCK) || !$email)
            $this->jsonError(Translator::translate('All fields are required.'));

        if (TemplateHelper::getPrivacyUrl() && !$accepted)
            $this->jsonError(Translator::translate('Please indicate that you have read and agree to the Privacy Policy.'));

        if (!\is_email($email))
            $this->jsonError(Translator::translate('Your email address is invalid.'));

        if ($mode === '' && $price >= $current_price)
            $this->jsonError(Translator::translate('The price has already been reached.'));

        // After the checks a visitor can fix by retyping, so a typo does not
        // use up an attempt. Before the lookup, so that probing is counted too.
        if (!PriceAlertLimits::allow($email, PriceAlertLimits::clientIp()))
            $this->jsonError(Translator::translate('Too many attempts. Please try again later.'));

        $where = array(
            'unique_id = %s AND module_id = %s AND email = %s AND status != %d',
            array($unique_id, $module_id, $email, PriceAlertModel::STATUS_DELETED)
        );
        if ($existing = PriceAlertModel::model()->find(array('where' => $where)))
        {
            // Already confirmed. The page answers as for a new alert, so it
            // never tells a visitor what another address has; the mail goes to
            // the address and offers the manage page, where the alert can be
            // changed by whoever can read it.
            if ((int) $existing['status'] !== PriceAlertModel::STATUS_INACTIVE)
            {
                if (PriceAlertLimits::canResend($email))
                    $this->sendExistsEmail($email, $product, $existing);
                $this->jsonResult($this->subscribedMessage($mode), 'success');
            }

            // Not confirmed yet: the mail may have been lost. Same row and key,
            // so a link already in the inbox keeps working. Whether or not the
            // wait allows another mail, the visitor hears the usual answer.
            if (PriceAlertLimits::canResend($email))
                $this->resendActivationEmail($email, $product, $existing);
            $this->jsonResult($this->subscribedMessage($mode), 'success');
        }

        $alert = array(
            'unique_id' => $unique_id,
            'module_id' => $module_id,
            'post_id' => $post_id,
            'email' => $email,
            'price' => $price,
            'start_price' => $current_price,
            'status' => PriceAlertModel::STATUS_INACTIVE,
            'activkey' => \wp_generate_password(16, false),
        );

        // Both only exist on a modern site, whose schema is ready, so the column is there.
        if ($mode === self::MODE_ANY_DROP)
            $alert['alert_type'] = PriceAlertModel::TYPE_ANY_DROP;
        elseif ($mode === self::MODE_BACK_IN_STOCK)
        {
            $alert['alert_type'] = PriceAlertModel::TYPE_BACK_IN_STOCK;
            unset($alert['price']);
        }

        // Only when it differs from 1: the column arrives with the schema
        // upgrade (admin_init), and a frontend subscription can come before it.
        if (!empty($product['vat_factor']) && abs((float) $product['vat_factor'] - 1) > 0.000001)
            $alert['price_factor'] = (float) $product['vat_factor'];

        // A write to a column that does not exist fails without an error, and
        // the subscription would be lost.
        if (PriceAlertModel::schemaReady())
        {
            $currency = (string) ($product['currencyCode'] ?? '');
            if (strlen($currency) === 3)
                $alert['currency_code'] = $currency;
            if ($accepted)
                $alert['consent_date'] = \current_time('mysql');
        }

        // save
        if ($id = PriceAlertModel::model()->save($alert))
        {
            $alert['id'] = (int) $id;
            // email
            $this->sendActivationEmail($email, $product, $alert);
            PriceAlertDailyModel::model()->bump('signups');
            \do_action('cegg_price_alert_subscribed', $alert);
            $this->jsonResult($this->subscribedMessage($mode), 'success');
        }
        else
            $this->jsonError(Translator::translate('Internal Error. Please notify the administrator.'));
    }

    /**
     * The modes of the modern form. Anything else, and every value on a site
     * that is not modern, is the plain target price.
     */
    private static function requestMode(): string
    {
        if (!self::isModern() || empty($_POST['mode']))
            return '';

        $mode = \sanitize_key(\wp_unslash($_POST['mode']));

        return $mode === self::MODE_ANY_DROP || $mode === self::MODE_BACK_IN_STOCK ? $mode : '';
    }

    private function subscribedMessage(string $mode): string
    {
        // The same words for a new alert, one waiting for confirmation and one
        // the address already has: each of them gets a mail.
        if (self::isModern())
            return Translator::translate('Almost done. Check your inbox to finish setting up your alert.');

        if ($mode === self::MODE_BACK_IN_STOCK)
            return Translator::translate('We are now tracking this product for you. Please verify your email address to be notified when it is back in stock.');

        return Translator::translate('We are now tracking this product for you. Please verify your email address to be notified of price drops.');
    }

    /**
     * The price an any-drop alert waits for: a little under the price now. Never
     * the price itself, however small it is or what the filter says, because a
     * target the price already meets would fire on the first save.
     */
    public static function anyDropTarget(float $current): float
    {
        $percent = (float) \apply_filters('cegg_price_alert_any_drop_percent', self::ANY_DROP_PERCENT);

        return min(round($current * (1 - $percent / 100), 2), round($current - 0.01, 2));
    }

    /**
     * The offers of a save that went from out of stock to in stock with a price.
     * An offer the owner keeps out of the best price does not count: it sends
     * no alert of any kind.
     *
     * @return array the new offers, under their keys
     */
    public static function cameBack(array $old_data, array $data): array
    {
        $came = array();
        // A shop that replaces the sold-out offer with a new one (another id) is
        // the product coming back, but only when nothing else was buyable before.
        $nothing_before = !self::availableOffers($old_data);
        foreach (self::availableOffers($data) as $key => $d)
        {
            if (!isset($old_data[$key]))
            {
                if ($nothing_before)
                    $came[$key] = $d;
                continue;
            }

            $before = (int) ($old_data[$key]['stock_status'] ?? ContentProduct::STOCK_STATUS_UNKNOWN);
            if ($before === ContentProduct::STOCK_STATUS_OUT_OF_STOCK)
                $came[$key] = $d;
        }

        return $came;
    }

    /**
     * The offers a person waiting for stock could buy: in stock, with a price,
     * and not left out of the best price by the owner.
     *
     * @return array under their keys
     */
    public static function availableOffers(array $data): array
    {
        $offers = array();
        foreach ($data as $key => $d)
        {
            if (!is_array($d) || empty($d['price']))
                continue;

            if ((int) ($d['stock_status'] ?? ContentProduct::STOCK_STATUS_UNKNOWN) !== ContentProduct::STOCK_STATUS_IN_STOCK)
                continue;

            if (empty($d['unique_id']))
                $d['unique_id'] = (string) $key;

            if (OfferCondition::excludedFromBestPrice($d) || TrackedItems::historyOnly($d))
                continue;

            $offers[$key] = $d;
        }

        return $offers;
    }

    /**
     * Queues the back-in-stock alerts of a post when one of its offers returns.
     * The alerts follow the post, so the cheapest offer that returned is the
     * one the mail reports.
     *
     * @return int rows queued
     */
    public function backInStock(array $old_data, array $data, string $module_id, int $post_id): int
    {
        if (!PriceAlertModel::schemaReady())
            return 0;

        if (!$came = self::cameBack($old_data, $data))
            return 0;

        if (!PriceAlertSender::postAvailable($post_id))
            return 0;

        if (!$rows = PriceAlertModel::model()->backInStockRows($post_id))
            return 0;

        uasort($came, function ($a, $b)
        {
            return (float) $a['price'] <=> (float) $b['price'];
        });
        $offer = reset($came);
        $trigger = array('unique_id' => $offer['unique_id'], 'module_id' => $module_id, 'post_id' => $post_id);

        return PriceAlertQueue::useQueue()
            ? PriceAlertQueue::enqueue($rows, $trigger)
            : PriceAlertQueue::sendNow($rows, $trigger, $offer);
    }

    /**
     * @return bool whether the mail was handed over
     */
    public function sendActivationEmail($email, $product, $alert): bool
    {
        $mail = PriceAlertMailer::render(PriceAlertMailer::KEY_ACTIVATION, $alert, $product, array('post_id' => $alert['post_id']));

        return self::mail($email, $mail['subject'], $mail['html'], $mail['headers'], array(), $mail['text'], $mail['site_name_sender']);
    }

    /**
     * The mail for an address that asks again for an alert it already has.
     */
    public function sendExistsEmail($email, $product, $alert): bool
    {
        $mail = PriceAlertMailer::renderExists($alert, $product);

        return self::mail($email, $mail['subject'], $mail['html'], $mail['headers'], array(), $mail['text'], $mail['site_name_sender']);
    }

    /**
     * The confirmation mail again. The unconfirmed row is deleted 30 days after
     * its create_date, and the link just sent must not die the day after: a
     * resend starts the 30 days over. create_date is an old column, so this
     * works before the schema upgrade.
     *
     * @return bool whether the mail was handed over
     */
    public function resendActivationEmail($email, $product, $alert): bool
    {
        $sent = $this->sendActivationEmail($email, $product, $alert);
        if ($sent && !empty($alert['id']))
            PriceAlertModel::model()->change((int) $alert['id'], array('create_date' => \current_time('mysql')));

        return $sent;
    }

    // wp_send_json() ends the request, which is also how a test stops here.
    private function jsonResult($message, $status = 'success')
    {
        \wp_send_json(array(
            'status' => $status,
            'message' => $message
        ));
    }

    private function jsonError($message)
    {
        $this->jsonResult($message, 'error');
    }

    /**
     * GET: validate acts, unsubscribe and delete only ask, manage shows the
     * list, click counts and redirects. A mail scanner opens every link in a
     * message, so a GET must not remove anything. Manage and click stay live
     * with alerts off and on the classic design: their links are in mail
     * already delivered.
     */
    public function subscriptionManager()
    {
        $action = isset($_GET['ceggaction']) ? \sanitize_key(\wp_unslash($_GET['ceggaction'])) : '';
        if (!$action)
            return;

        switch ($action)
        {
            case 'validate':
                if (self::isPriceAlertAllowed())
                    $this->actionValidateEmail();
                return;
            case 'unsubscribe':
            case 'delete':
                // A POST was taken on init, and that request has ended.
                if (!self::isPostRequest())
                    $this->actionManage($action, false);
                return;
            case 'manage':
                if (!self::isPostRequest())
                    $this->actionManageAlerts(false);
                return;
            case 'rearm':
                if (!self::isPostRequest())
                    $this->actionRearm(false);
                return;
            case 'click':
                if (!self::isPostRequest())
                    $this->actionClick();
                return;
            default:
                return;
        }
    }

    /**
     * POST on init: the confirm form and the RFC 8058 one-click request both
     * land here, whatever URL they were sent to.
     */
    public function subscriptionPost()
    {
        if (!self::isPostRequest())
            return;

        $action = isset($_REQUEST['ceggaction']) ? \sanitize_key(\wp_unslash($_REQUEST['ceggaction'])) : '';
        if ($action === 'manage')
        {
            $this->actionManageAlerts(true);
            return;
        }
        if ($action === 'rearm')
        {
            $this->actionRearm(true);
            return;
        }

        if ($action !== 'unsubscribe' && $action !== 'delete')
            return;

        // The one-click request is defined for unsubscribe only. Removing one
        // alert still needs the person to say so.
        $confirmed = !($action === 'delete' && self::isOneClickPost($_POST));
        $this->actionManage($action, $confirmed);
    }

    /**
     * RFC 8058: the body of a one-click request.
     */
    public static function isOneClickPost(array $post): bool
    {
        return isset($post['List-Unsubscribe']) && is_string($post['List-Unsubscribe'])
            && strtolower(trim($post['List-Unsubscribe'])) === 'one-click';
    }

    private static function isPostRequest(): bool
    {
        return isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST';
    }

    private function actionValidateEmail()
    {
        $email = isset($_GET['email']) ? strtolower(sanitize_email(wp_unslash($_GET['email']))) : '';
        $key = isset($_GET['key']) ? TextHelper::clear(sanitize_text_field(wp_unslash($_GET['key']))) : '';

        if (!$email || !$key)
            return;

        $where = array(
            'email = %s AND activkey = %s AND status = %d',
            array($email, $key, PriceAlertModel::STATUS_INACTIVE)
        );
        $alert = PriceAlertModel::model()->find(array('where' => $where));
        if (!$alert)
        {
            // A second click, or a link from an old mail: the page says so
            // instead of opening as if nothing had been clicked.
            $confirmed = PriceAlertModel::model()->find(array('where' => array(
                'email = %s AND activkey = %s AND status = %d',
                array($email, $key, PriceAlertModel::STATUS_ACTIVE),
            )));
            $this->openTickbox(Translator::translate($confirmed
                ? 'Your alert is already confirmed.'
                : 'This link is no longer valid, or the alerts were already removed.'), '', !$confirmed);

            return;
        }
        $this->confirm($alert);

        $verified = (int) ($alert['alert_type'] ?? 0) === PriceAlertModel::TYPE_BACK_IN_STOCK
            ? 'Your email has been verified. We will let you know by email when it is back in stock.'
            : 'Your email has been verified. We will let you know by email when the Price Drops.';
        $this->openTickbox(Translator::translate($verified), Translator::translate('Success!'));
    }

    /**
     * Starts an alert the person has proved the address for: from the link in
     * the confirmation mail, or from the manage page, which only opens with a
     * key that came by mail.
     */
    private function confirm(array $alert): void
    {
        $alert['status'] = PriceAlertModel::STATUS_ACTIVE;
        PriceAlertModel::model()->save($alert);

        PriceAlertDailyModel::model()->bump('confirmed');
        \do_action('cegg_price_alert_confirmed', $alert);

        if (!PriceAlertModel::schemaReady())
            return;

        // The page must load whatever the queue does.
        try
        {
            PriceAlertQueue::enqueueIfReached($alert);
        }
        catch (\Throwable $e)
        {
            return;
        }
    }

    /**
     * Unsubscribe and delete. Without $confirmed the visitor is asked; with it
     * the link is authenticated by address and key, and a wrong pair gets the
     * same page whether or not the address is known.
     */
    private function actionManage(string $action, bool $confirmed)
    {
        $email = isset($_REQUEST['email']) ? strtolower(\sanitize_email(\wp_unslash($_REQUEST['email']))) : '';
        $key = isset($_REQUEST['key']) ? TextHelper::clear(\sanitize_text_field(\wp_unslash($_REQUEST['key']))) : '';

        if (!$email || !$key)
        {
            // A GET without a link is an ordinary page view.
            if ($confirmed)
                $this->renderInvalidLink();
            return;
        }

        if (!$confirmed)
        {
            $question = $action === 'delete'
                ? sprintf(Translator::translate('Delete this price alert for %s?'), \esc_html($email))
                : sprintf(Translator::translate('Stop all price alert emails sent to %s?'), \esc_html($email));
            PriceAlertPage::render(Translator::translate('Price Alerts'), PriceAlertPage::confirmForm($action, $email, $key, $question));
            return;
        }

        $alert = PriceAlertModel::model()->findByEmailKey($email, $key);
        if (!$alert)
        {
            $this->renderInvalidLink();
            return;
        }

        if ($action === 'delete')
        {
            PriceAlertModel::model()->delete($alert['id']);
            PriceAlertPage::render(Translator::translate('Success!'), '<p>' . \esc_html(Translator::translate('Your subscription has been deleted from our database.')) . '</p>');
            return;
        }

        PriceAlertModel::model()->unsubscribeAll($alert['email']);
        PriceAlertDailyModel::model()->bump('unsubscribed');
        PriceAlertPage::render(Translator::translate('Unsubscribed!'), '<p>' . \esc_html(Translator::translate('You are now unsubscribed from our Price Alerts via email.')) . '</p>');
    }

    /**
     * The page behind the manage link. The link is signed for the address, so
     * it opens the address's list whatever happened to single alerts, an empty
     * one included. Links mailed before the signature carry a row key, and any
     * row of the address still authenticates those. A wrong link gets the same
     * page whether or not the address is known. Changes arrive by POST, on init.
     */
    private function actionManageAlerts(bool $post)
    {
        $email = isset($_REQUEST['email']) ? strtolower(\sanitize_email(\wp_unslash($_REQUEST['email']))) : '';
        $token = isset($_REQUEST['token']) ? strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string) \wp_unslash($_REQUEST['token']))) : '';
        $key = isset($_REQUEST['key']) ? TextHelper::clear(\sanitize_text_field(\wp_unslash($_REQUEST['key']))) : '';

        if (!$email || $token === '' || !PriceAlertMailer::isManageToken($email, $token))
        {
            $alert = $email && $key ? PriceAlertModel::model()->findByEmailKey($email, $key) : null;
            if (!$alert)
            {
                $this->renderInvalidLink();
                return;
            }
            $email = strtolower((string) $alert['email']);
        }

        // The page's own forms carry the signature from here on, so they keep
        // working when the row whose key opened the page is removed.
        $token = PriceAlertMailer::manageToken($email);
        $notice = '';
        $is_error = false;

        if ($post)
        {
            $op = isset($_POST['op']) ? \sanitize_key(\wp_unslash($_POST['op'])) : '';

            if ($op === 'remove_all')
            {
                PriceAlertModel::model()->unsubscribeAll($email);
                PriceAlertDailyModel::model()->bump('unsubscribed');
                PriceAlertPage::render(Translator::translate('Unsubscribed!'), '<p>' . \esc_html(Translator::translate('You are now unsubscribed from our Price Alerts via email.')) . '</p>');
                return;
            }

            // Only this address's open alerts: an id from the request proves nothing.
            $open = array();
            foreach (PriceAlertModel::model()->rowsForEmail($email) as $row)
                $open[(int) $row['id']] = $row;
            $id = isset($_POST['alert']) ? (int) $_POST['alert'] : 0;

            if (isset($open[$id]) && $op === 'remove')
            {
                PriceAlertModel::model()->delete($id);
                $notice = Translator::translate('Your subscription has been deleted from our database.');
            }
            elseif (isset($open[$id]) && $op === 'target')
                list($notice, $is_error) = $this->changeTarget($open[$id]);
            elseif (isset($open[$id]) && $op === 'confirm' && (int) $open[$id]['status'] === PriceAlertModel::STATUS_INACTIVE)
            {
                $this->confirm($open[$id]);
                $notice = Translator::translate('Your alert is confirmed.');
            }
        }

        $items = array();
        foreach (PriceAlertModel::model()->rowsForEmail($email) as $row)
            $items[] = $this->manageItem($row);

        PriceAlertPage::render(Translator::translate('Price Alerts'), PriceAlertPage::manageList($email, $token, $items, $notice, $is_error));
    }

    /**
     * The link in a price drop mail: the same product, any further drop. The
     * key is the finished row's, so only the person the mail went to gets here.
     * A GET shows the offer and one button; the POST starts the alert, already
     * confirmed, as the address is proved by the key.
     */
    private function actionRearm(bool $post)
    {
        $email = isset($_REQUEST['email']) ? strtolower(\sanitize_email(\wp_unslash($_REQUEST['email']))) : '';
        $key = isset($_REQUEST['key']) ? TextHelper::clear(\sanitize_text_field(\wp_unslash($_REQUEST['key']))) : '';

        $row = $email && $key ? PriceAlertModel::model()->findByEmailKey($email, $key) : null;
        if (!$row || !self::isPriceAlertAllowed(null, (string) $row['module_id']) || !PriceAlertModel::schemaReady())
        {
            $this->renderInvalidLink();
            return;
        }

        $email = (string) $row['email'];
        $title = Translator::translate('Price Alerts');
        $product = $this->loadProduct($row);
        $current = $product && !empty($product['price']) ? (float) $product['price'] : 0.0;
        $sold_out = $product && (int) ($product['stock_status'] ?? 0) === ContentProduct::STOCK_STATUS_OUT_OF_STOCK;
        if ($current <= 0 || $sold_out)
        {
            PriceAlertPage::render($title, '<p>' . \esc_html(Translator::translate('Product no longer available')) . '</p>');
            return;
        }

        $currency = (string) ($product['currencyCode'] ?? '');
        $target = self::anyDropTarget($current);

        // One open alert per product and address, as the form keeps it.
        $open = PriceAlertModel::model()->find(array('where' => array(
            'unique_id = %s AND module_id = %s AND email = %s AND status != %d',
            array($row['unique_id'], $row['module_id'], $email, PriceAlertModel::STATUS_DELETED),
        )));
        if ($open)
        {
            PriceAlertPage::render($title, PriceAlertPage::rearmDone(
                Translator::translate('You already have an alert for this product.'),
                PriceAlertMailer::manageUrl($email)
            ));
            return;
        }

        if (!$post)
        {
            PriceAlertPage::render($title, PriceAlertPage::rearmForm(
                $email,
                $key,
                (string) ($product['title'] ?? ''),
                TemplateHelper::formatPriceCurrency($current, $currency),
                TemplateHelper::formatPriceCurrency($target, $currency)
            ));
            return;
        }

        $alert = array(
            'unique_id' => $row['unique_id'],
            'module_id' => $row['module_id'],
            'post_id' => (int) $row['post_id'],
            'email' => $email,
            'price' => $target,
            'start_price' => $current,
            'status' => PriceAlertModel::STATUS_ACTIVE,
            'activkey' => \wp_generate_password(16, false),
            'alert_type' => PriceAlertModel::TYPE_ANY_DROP,
            'consent_date' => \current_time('mysql'),
        );
        if (!empty($product['vat_factor']) && abs((float) $product['vat_factor'] - 1) > 0.000001)
            $alert['price_factor'] = (float) $product['vat_factor'];
        if (strlen($currency) === 3)
            $alert['currency_code'] = $currency;

        if (!$id = PriceAlertModel::model()->save($alert))
        {
            $this->renderInvalidLink();
            return;
        }
        $alert['id'] = (int) $id;

        PriceAlertDailyModel::model()->bump('signups');
        PriceAlertDailyModel::model()->bump('confirmed');
        \do_action('cegg_price_alert_subscribed', $alert);
        \do_action('cegg_price_alert_confirmed', $alert);

        PriceAlertPage::render($title, PriceAlertPage::rearmDone(
            sprintf(Translator::translate('Done. We will email you once if the price drops below %s.'), TemplateHelper::formatPriceCurrency($target, $currency)),
            PriceAlertMailer::manageUrl($email)
        ));
    }

    /**
     * @return array the message to show and whether it is an error
     */
    private function changeTarget(array $alert): array
    {
        $product = $this->loadProduct($alert);
        $current = $product && !empty($product['price']) ? (float) $product['price'] : 0.0;
        if ($current <= 0)
            return array(Translator::translate('Product not found.'), true);

        $target = isset($_POST['target']) ? (float) TextHelper::parsePriceAmount(\sanitize_text_field(\wp_unslash($_POST['target']))) : 0.0;
        if ($target <= 0)
            return array(Translator::translate('All fields are required.'), true);

        if (!$this->updateTarget($alert, $target, $current))
            return array(Translator::translate('The price has already been reached.'), true);

        return array(Translator::translate('Your price alert has been updated.'), false);
    }

    /**
     * Sets the price a person waits for. The figure is theirs now, so an
     * any-drop alert becomes a target one, and a final failure that was waiting
     * for a lower price is cleared. A row already in the queue is left alone:
     * the send re-checks it. A back-in-stock alert has no price to change.
     *
     * @param float $current the price now, in the basis the row holds
     * @return bool false when the target is not below the current price
     */
    public function updateTarget(array $alert, float $target, float $current): bool
    {
        $type = (int) ($alert['alert_type'] ?? PriceAlertModel::TYPE_TARGET);
        if ($type === PriceAlertModel::TYPE_BACK_IN_STOCK)
            return false;

        $target = round($target, 2);
        if ($target <= 0 || $target >= round($current, 2))
            return false;

        $changes = array('price' => $target);

        // The other columns arrive with the schema upgrade; a write to a column
        // that is not there fails. Before it, no row is of type 1 or 2 and none
        // waits on a failure, so the price is all there is to change.
        if (PriceAlertModel::schemaReady())
        {
            $changes['alert_type'] = PriceAlertModel::TYPE_TARGET;
            $changes['retry_below'] = null;
        }

        return PriceAlertModel::model()->change((int) $alert['id'], $changes);
    }

    private function loadProduct(array $alert)
    {
        try
        {
            return ContentManager::getProductbyUniqueId($alert['unique_id'], $alert['module_id'], (int) $alert['post_id']);
        }
        catch (\Throwable $e)
        {
            return null;
        }
    }

    private function manageItem(array $row): array
    {
        $post_id = (int) $row['post_id'];
        $found = $this->loadProduct($row);
        // A post without a page (a draft, an archived type) keeps the product's
        // name and picture, but shows as gone: no price, no link, only Remove.
        // The row stays and comes back with the post.
        $live = PriceAlertSender::postAvailable($post_id);
        $product = $live ? $found : null;

        $title = $found && !empty($found['title']) ? (string) $found['title'] : '';
        if ($title === '' && $post_id)
            $title = (string) \get_the_title($post_id);
        // Neither the product nor its post is there any more: the id would mean
        // nothing to the person.
        if ($title === '')
            $title = Translator::translate('Product no longer available');

        $currency = $product && !empty($product['currencyCode']) ? $product['currencyCode'] : (string) ($row['currency_code'] ?? '');
        // An offer that is out of stock has no price anyone can pay.
        $sold_out = $product && (int) ($product['stock_status'] ?? 0) === ContentProduct::STOCK_STATUS_OUT_OF_STOCK;
        $current = $product && !empty($product['price']) && !$sold_out ? TemplateHelper::formatPriceCurrency($product['price'], $currency) : '';

        $type = (int) ($row['alert_type'] ?? PriceAlertModel::TYPE_TARGET);

        return array(
            'id' => (int) $row['id'],
            'title' => $title,
            'url' => $live ? (string) \get_permalink($post_id) : '',
            'img' => $found && !empty($found['img']) ? (string) $found['img'] : '',
            'current' => $current,
            // Without the product there is no price to compare a new target with.
            'editable' => $product && $type !== PriceAlertModel::TYPE_BACK_IN_STOCK,
            'gone' => !$product,
            'any_drop' => $type === PriceAlertModel::TYPE_ANY_DROP,
            'target' => $type === PriceAlertModel::TYPE_TARGET && $row['price'] !== null ? number_format((float) $row['price'], 2, '.', '') : '',
            // A price to start from for an any-drop alert: 10% under the price now,
            // as the -10% step of the form works it out.
            'example' => $product && !empty($product['price']) && !$sold_out ? number_format(round((float) $product['price'] * 0.9, 2), 2, '.', '') : '',
            'pending' => (int) $row['status'] === PriceAlertModel::STATUS_INACTIVE,
        );
    }

    /**
     * The link in a modern mail. The first click on a row is counted, and the
     * reader goes on to the post whatever happened: a wrong key, a post that is
     * gone and a database that has not been upgraded yet all end at a page.
     */
    private function actionClick()
    {
        $id = isset($_GET['a']) ? (int) $_GET['a'] : 0;
        $key = isset($_GET['key']) ? TextHelper::clear(\sanitize_text_field(\wp_unslash($_GET['key']))) : '';

        $alert = $id && $key ? PriceAlertModel::model()->findByIdKey($id, $key) : null;
        if (!$alert)
        {
            PriceAlertPage::redirect(\home_url('/'));
            return;
        }

        // The column arrives with the schema upgrade. A link from a mail sent
        // after it is the only kind there is, but a downgrade can leave one.
        if (PriceAlertModel::schemaReady() && PriceAlertModel::model()->markClicked((int) $alert['id'], \current_time('mysql')))
            PriceAlertDailyModel::model()->bump('clicks');

        $url = PriceAlertMailer::postUrl($alert);
        PriceAlertPage::redirect($url !== '' ? $url : \home_url('/'));
    }

    private function renderInvalidLink()
    {
        PriceAlertPage::render(Translator::translate('Price Alerts'), '<p>' . \esc_html(Translator::translate('This link is no longer valid, or the alerts were already removed.')) . '</p>');
    }

    public function openTickbox($message, $subject = "", bool $is_error = false)
    {
        $this->tickbox_message = strip_tags($message);
        $this->tickbox_subject = strip_tags($subject);
        $this->tickbox_error = $is_error;
        \add_action('wp_footer', array($this, 'tickboxInlineScript'));
    }

    public function tickboxInlineScript()
    {
        // The modern design confirms in the page; classic keeps the browser alert.
        if (self::isModern())
        {
            $this->printNotice();
            return;
        }

        echo '<script>window.onload = function() {alert("' . esc_js($this->tickbox_message) . '");};</script>';
    }

    /**
     * A dismissible notice at the top of the page, in place of alert(): the
     * person has just come from a mail and is looking for the answer. Inline
     * styles: it appears on any theme and has no stylesheet of its own.
     */
    private function printNotice()
    {
        $error = $this->tickbox_error;
        $tone = $error ? '#b54708' : '#12805c';
        $top = 16 + (\function_exists('is_admin_bar_showing') && \is_admin_bar_showing() ? 32 : 0);
        $icon = $error
            ? '<path d="M12 8v5m0 3.5h.01M10.3 3.9 2.4 17.6A2 2 0 0 0 4.1 20.6h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>'
            : '<path d="M20 6 9 17l-5-5"/>';

        echo '<style>@keyframes cegg-notice-in{from{opacity:0;transform:translate(-50%,-8px)}to{opacity:1;transform:translate(-50%,0)}}'
            . '.cegg-alert-notice{animation:cegg-notice-in .25s ease-out}'
            . '@media (prefers-reduced-motion:reduce){.cegg-alert-notice{animation:none}}</style>';
        echo '<div class="cegg-alert-notice" role="' . ($error ? 'alert' : 'status') . '" style="position:fixed;top:' . (int) $top . 'px;left:50%;transform:translateX(-50%);width:calc(100% - 32px);max-width:460px;box-sizing:border-box;display:flex;gap:12px;align-items:flex-start;padding:14px 44px 14px 16px;background:#fff;color:#1f2328;border:1px solid #d8dde3;border-top:3px solid ' . $tone . ';border-radius:10px;box-shadow:0 12px 32px rgba(16,24,40,.18);z-index:99999;font:15px/1.45 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;text-align:left">';
        echo '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="' . $tone . '" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex:0 0 auto;margin-top:1px">' . $icon . '</svg>';
        echo '<div>';
        if ($this->tickbox_subject !== '')
            echo '<strong style="display:block;font-size:16px;margin-bottom:2px">' . \esc_html($this->tickbox_subject) . '</strong>';
        echo \esc_html($this->tickbox_message);
        echo '</div>';
        echo '<button type="button" aria-label="' . \esc_attr(Translator::translate('Close')) . '" onclick="this.parentNode.parentNode.removeChild(this.parentNode)" style="position:absolute;top:8px;right:10px;padding:2px 6px;border:0;background:none;color:#5d6670;font-size:22px;line-height:1;cursor:pointer">&times;</button>';
        echo '</div>';
    }

    /**
     * The text/plain alternative for the send in progress. Stashed rather than
     * closed over, so the hook can be removed by reference afterwards.
     */
    private static $alt_body = '';
    private static $site_name_sender = false;
    private static $last_mail_error = '';

    /**
     * Why the last mail() call failed, for the sender to keep: mail() returns
     * only a bool. Empty after a send that worked.
     */
    public static function lastMailError(): string
    {
        return self::$last_mail_error;
    }

    /**
     * wp_mail reports a failure through this action and returns false; the
     * message is the only place the reason (an SMTP error, say) is found.
     */
    public static function captureMailError($error): void
    {
        if (is_object($error) && method_exists($error, 'get_error_message'))
            self::$last_mail_error = (string) $error->get_error_message();
    }

    /**
     * @param string $alt_body the plain-text half of a multipart message; wp_mail
     * sends HTML only, and a mail with no text alternative scores worse as spam
     * @param bool $site_name_sender sign with the site title when no From Name is
     * set; modern mail only, so a classic sender name stays as configured
     * @return bool whether wp_mail accepted the message; a mail plugin that throws
     * counts as a failure
     */
    public static function mail($to, $subject, $message, $headers = '', $attachments = array(), $alt_body = '', $site_name_sender = false): bool
    {
        self::$last_mail_error = '';
        \add_action('wp_mail_failed', array(__CLASS__, 'captureMailError'));
        \add_filter('wp_mail_content_type', array(__CLASS__, 'setMailContentType'));
        if (GeneralConfig::getInstance()->option('from_email'))
            \add_filter('wp_mail_from', array(__CLASS__, 'setMailFrom'));

        self::$site_name_sender = (bool) $site_name_sender;
        if (self::fromName() !== '')
            \add_filter('wp_mail_from_name', array(__CLASS__, 'setMailFromName'));

        $alt_body = trim((string) $alt_body);
        if ($alt_body !== '')
        {
            self::$alt_body = $alt_body;
            \add_action('phpmailer_init', array(__CLASS__, 'setAltBody'));
        }

        try
        {
            $sent = (bool) \wp_mail($to, $subject, $message, $headers, $attachments);
        }
        catch (\Throwable $e)
        {
            $sent = false;
            self::$last_mail_error = $e->getMessage() !== '' ? $e->getMessage() : get_class($e);
        }

        if (!$sent && self::$last_mail_error === '')
            self::$last_mail_error = 'wp_mail returned false';

        \remove_action('wp_mail_failed', array(__CLASS__, 'captureMailError'));
        \remove_filter('wp_mail_content_type', array(__CLASS__, 'setMailContentType'));
        \remove_filter('wp_mail_from', array(__CLASS__, 'setMailFrom'));
        \remove_filter('wp_mail_from_name', array(__CLASS__, 'setMailFromName'));
        \remove_action('phpmailer_init', array(__CLASS__, 'setAltBody'));
        self::$alt_body = '';
        self::$site_name_sender = false;

        return $sent;
    }

    /**
     * PHPMailer arrives by reference; AltBody is what makes the message
     * multipart/alternative rather than HTML-only.
     */
    public static function setAltBody($phpmailer): void
    {
        if (self::$alt_body !== '' && is_object($phpmailer))
            $phpmailer->AltBody = self::$alt_body;
    }

    public static function setMailContentType()
    {
        return 'text/html';
    }

    public static function setMailFrom()
    {
        return GeneralConfig::getInstance()->option('from_email');
    }

    public static function setMailFromName()
    {
        return self::fromName();
    }

    /**
     * The configured From Name; the site title when none is set and the send
     * asked for it, else empty, which leaves WordPress to sign the message.
     */
    private static function fromName(): string
    {
        $name = trim((string) GeneralConfig::getInstance()->option('from_name'));
        if ($name === '' && self::$site_name_sender)
            $name = PriceAlertMailer::siteName();

        return $name;
    }

    /**
     * @param array|null $old_data the tracked offers this module had before the
     * save. Given, an offer that could not be bought before (new, sold out or
     * without a price) can fire post-mode alerts (see postBestPrices()); null
     * keeps the plain drop test.
     */
    public function sendAlerts(array $data, $module_id, $post_id, ?array $old_data = null)
    {
        // The new columns arrive with the schema upgrade, which runs on admin_init.
        if (!PriceAlertModel::schemaReady())
        {
            $this->sendAlertsLegacy($data, $module_id, $post_id);
            return;
        }

        // A draft, a trashed post or one moved out of the Content Egg post
        // types has no page to send people to.
        if (!PriceAlertSender::postAvailable($post_id))
            return;

        $mode = GeneralConfig::getInstance()->option('price_alert_mode') == 'post' ? 'post' : 'product';
        $use_queue = PriceAlertQueue::useQueue();

        // Post mode only: the ids the module had for sale, and (read once, when
        // needed) the best prices the post had before this save.
        $buyable_before = null;
        if ($mode == 'post' && $old_data !== null)
        {
            $buyable_before = array();
            foreach (self::priceAlertOffers($old_data) as $old)
                $buyable_before[(string) $old['unique_id']] = true;
        }
        $best_before = null;

        $total = 0;
        foreach ($data as $key => $d)
        {
            $stock_status = isset($d['stock_status']) ? $d['stock_status'] : ContentProduct::STOCK_STATUS_UNKNOWN;
            if (empty($d['unique_id']) || empty($d['price']) || $stock_status == ContentProduct::STOCK_STATUS_OUT_OF_STOCK)
                continue;

            // An item that records history only (see TrackedItems) sends no alert.
            if (TrackedItems::historyOnly($d))
                continue;

            // A used / refurbished offer kept out of the best price sends no alert.
            if (OfferCondition::excludedFromBestPrice($d))
                continue;

            // Price drops? The rule is the same as ever: existing alerts must not
            // all fire at once because the test became a level check.
            $previous_price = PriceHistoryModel::model()->getPreviousPriceValue($d['unique_id'], $module_id);
            $dropped = $previous_price && (float) $previous_price > (float) $d['price'];

            // A post-mode alert follows the post, so an offer that goes on sale
            // below every price the post had is a drop too: one new to the post,
            // or one that was sold out or had no price. Such an offer may have no
            // history of its own, or an older price than the post's.
            if (!$dropped && $buyable_before !== null && !isset($buyable_before[(string) $d['unique_id']]))
            {
                if ($best_before === null)
                    $best_before = self::postBestPrices($old_data, (string) $module_id, (int) $post_id);

                $currency = (string) ($d['currencyCode'] ?? '');
                $dropped = isset($best_before[$currency]) && (float) $d['price'] < $best_before[$currency];
            }

            if (!$dropped)
                continue;

            if (!$rows = PriceAlertModel::model()->matching($d, $module_id, $post_id, $mode))
                continue;

            $trigger = array('unique_id' => $d['unique_id'], 'module_id' => $module_id, 'post_id' => $post_id);

            if ($use_queue)
                $total += PriceAlertQueue::enqueue($rows, $trigger);
            else
                $total += PriceAlertQueue::sendNow($rows, $trigger, $d);
        }

        if ($total && rand(1, 5) == 5)
            PriceAlertModel::model()->cleanOld(PriceAlertModel::CLEAN_DELETED_DAYS);
    }

    /**
     * The lowest price per currency a buyer had on the post before a save of
     * one module: that module's previous offers and the stored offers of the
     * other active modules. Only offers a price alert looks at count (see
     * priceAlertOffers()), of a tracked module.
     *
     * @param array $old_data the module's tracked offers before the save
     * @return array currency code => lowest price
     */
    public static function postBestPrices(array $old_data, string $module_id, int $post_id): array
    {
        $sets = array($old_data);
        foreach (array_keys(ModuleManager::getInstance()->getAffiliteModulesList(true)) as $other)
        {
            $other = (string) $other;
            if ($other === $module_id)
                continue;

            if ($stored = ContentManager::getData($post_id, $other))
                $sets[] = TrackedItems::filter($stored, $other, $post_id, 'current');
        }

        $best = array();
        foreach ($sets as $set)
        {
            foreach (self::priceAlertOffers($set) as $offer)
            {
                $currency = (string) ($offer['currencyCode'] ?? '');
                $price = (float) $offer['price'];
                if (!isset($best[$currency]) || $price < $best[$currency])
                    $best[$currency] = $price;
            }
        }

        return $best;
    }

    /**
     * The offers a price alert looks at, as the drop test in sendAlerts() has
     * them: with a price, not out of stock (an unknown stock status counts),
     * kept in the best price, not history-only. Back in stock is stricter, see
     * availableOffers().
     *
     * @return array under their keys, each with its unique_id
     */
    public static function priceAlertOffers(array $data): array
    {
        $offers = array();
        foreach ($data as $key => $d)
        {
            if (!is_array($d) || empty($d['price']))
                continue;

            if ((int) ($d['stock_status'] ?? ContentProduct::STOCK_STATUS_UNKNOWN) === ContentProduct::STOCK_STATUS_OUT_OF_STOCK)
                continue;

            if (empty($d['unique_id']))
                $d['unique_id'] = (string) $key;

            if (OfferCondition::excludedFromBestPrice($d) || TrackedItems::historyOnly($d))
                continue;

            $offers[$key] = $d;
        }

        return $offers;
    }

    private function sendAlertsLegacy(array $data, $module_id, $post_id)
    {
        $total = 0;
        foreach ($data as $key => $d)
        {
            $stock_status = isset($d['stock_status']) ? $d['stock_status'] : ContentProduct::STOCK_STATUS_UNKNOWN;
            if (empty($d['unique_id']) || empty($d['price']) || $stock_status == ContentProduct::STOCK_STATUS_OUT_OF_STOCK)
                continue;

            // An item that records history only (see TrackedItems) sends no alert.
            if (TrackedItems::historyOnly($d))
                continue;

            // A used / refurbished offer kept out of the best price sends no alert.
            if (OfferCondition::excludedFromBestPrice($d))
                continue;

            // Price drops?
            $previous_price = PriceHistoryModel::model()->getPreviousPriceValue($d['unique_id'], $module_id);
            if (!$previous_price || (float) $previous_price <= (float) $d['price']) //!!!!!
                continue;

            $price_alert_mode = GeneralConfig::getInstance()->option('price_alert_mode');
            if ($price_alert_mode == 'post')
                $where = array('post_id=%s AND status=%d AND price >= %f', array($post_id, PriceAlertModel::STATUS_ACTIVE, $d['price']));
            else
                $where = array('unique_id=%s AND module_id=%s AND status=%d AND price >= %f', array($d['unique_id'], $module_id, PriceAlertModel::STATUS_ACTIVE, $d['price']));

            if (!$subscribers = PriceAlertModel::model()->findAll(array('where' => $where)))
                continue;

            // remove dublicates by email column
            $subscribers = array_reverse(array_values(array_column(array_reverse($subscribers), null, 'email')));

            $total += count($subscribers);
            $this->sendAlertEmails($subscribers, $d, $post_id, (float) $previous_price);
        }

        if ($total && rand(1, 5) == 5)
            PriceAlertModel::model()->cleanOld(PriceAlertModel::CLEAN_DELETED_DAYS);
    }

    private function sendAlertEmails($alerts, $product, $post_id, $previous_price)
    {
        foreach ($alerts as $alert)
        {
            $mail = PriceAlertMailer::render(PriceAlertMailer::KEY_ALERT, $alert, $product, array(
                'post_id' => $post_id,
                'previous_price' => $previous_price,
            ));

            // send alert email
            self::mail($alert['email'], $mail['subject'], $mail['html'], $mail['headers'], array(), $mail['text'], $mail['site_name_sender']);

            // delete alert
            $alert['status'] = PriceAlertModel::STATUS_DELETED;
            $alert['complet_date'] = \current_time('mysql');
            PriceAlertModel::model()->save($alert);
        }
    }

    public static function isPriceAlertAllowed($unique_id = null, $module_id = null)
    {
        // Price history must be on (alerts compare against it), but a product
        // does not need a stored point yet: a stable product's history can be
        // a single row, and a sold-out one may have none.
        if (!GeneralConfig::getInstance()->option('price_history_days'))
            return false;

        if (!GeneralConfig::getInstance()->option('price_alert_enabled'))
            return false;

        // A module the owner stopped tracking (e.g. Amazon) gets no alert form.
        if ($module_id !== null && TrackedItems::isExcluded((string) $module_id))
            return false;

        return true;
    }

    /**
     * The modern design needs the new columns, so an auto-updated site that has
     * not run its upgrade yet stays on classic whatever the option says.
     */
    public static function isModern()
    {
        return PriceAlertModel::schemaReady()
            && GeneralConfig::getInstance()->option('price_alert_design') === 'modern';
    }

    public static function buildTemplate($template, array $tags)
    {
        return PriceAlertMailer::replaceTags((string) $template, $tags);
    }

    // for backward compatibility with Rehub
    public function registerJs()
    {
        \wp_enqueue_script('cegg-price-alert', \ContentEgg\PLUGIN_RES . '/js/price_alert.js', array('jquery'), Plugin::version());
        \wp_localize_script('cegg-price-alert', 'ceggPriceAlert', array(
            'ajaxurl' => \admin_url('admin-ajax.php'),
            'nonce' => \wp_create_nonce('cegg-price-alert'),
            'error' => Translator::translate('Something went wrong. Please try again.'),
        ));
    }

    public static function isRehubTheme()
    {
        return (in_array(basename(\get_template_directory()), array('rehub', 'rehub-theme', 'rehub-theme-new'))) ? true : false;
    }
}
