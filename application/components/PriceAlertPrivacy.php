<?php

namespace ContentEgg\application\components;

defined('\ABSPATH') || exit;

use ContentEgg\application\models\PriceAlertModel;

/**
 * PriceAlertPrivacy class file
 *
 * WordPress personal data tools for price alert subscribers: Tools > Export
 * Personal Data, Tools > Erase Personal Data and the suggested policy text.
 * Registered whether or not alerts are switched on, because the rows outlive
 * the switch.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceAlertPrivacy
{

    const GROUP_ID = 'content-egg-price-alerts';
    const PER_PAGE = 100;

    public static function init(): void
    {
        \add_filter('wp_privacy_personal_data_exporters', array(__CLASS__, 'registerExporter'));
        \add_filter('wp_privacy_personal_data_erasers', array(__CLASS__, 'registerEraser'));
        \add_action('admin_init', array(__CLASS__, 'addPolicyContent'));
    }

    public static function registerExporter(array $exporters): array
    {
        $exporters[self::GROUP_ID] = array(
            'exporter_friendly_name' => \__('Content Egg price alerts', 'content-egg'),
            'callback' => array(__CLASS__, 'exporter'),
        );

        return $exporters;
    }

    public static function registerEraser(array $erasers): array
    {
        $erasers[self::GROUP_ID] = array(
            'eraser_friendly_name' => \__('Content Egg price alerts', 'content-egg'),
            'callback' => array(__CLASS__, 'eraser'),
        );

        return $erasers;
    }

    /**
     * One export item per alert, finished ones included: a finished row keeps
     * the address until it is erased.
     */
    public static function exporter($email, $page = 1): array
    {
        $page = max(1, (int) $page);
        $rows = PriceAlertModel::model()->allForEmail((string) $email, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $rows = is_array($rows) ? $rows : array();

        $items = array();
        foreach ($rows as $row)
        {
            $items[] = array(
                'group_id' => self::GROUP_ID,
                'group_label' => \__('Price alerts', 'content-egg'),
                'group_item_id' => 'content-egg-price-alert-' . (int) $row['id'],
                'item_id' => 'content-egg-price-alert-' . (int) $row['id'],
                'data' => self::fields($row),
            );
        }

        return array(
            'data' => $items,
            'done' => count($rows) < self::PER_PAGE,
        );
    }

    /**
     * Rows of an address are removed in one query, so the eraser is done in a
     * single step. items_removed says whether there was anything to remove.
     */
    public static function eraser($email, $page = 1): array
    {
        $model = PriceAlertModel::model();
        $found = $model->allForEmail((string) $email, 1, 0);
        $removed = !empty($found);
        if ($removed)
            $model->unsubscribeAll((string) $email);

        return array(
            'items_removed' => $removed,
            'items_retained' => false,
            'messages' => array(),
            'done' => true,
        );
    }

    public static function addPolicyContent(): void
    {
        if (!function_exists('wp_add_privacy_policy_content'))
            return;

        $text = '<p class="privacy-policy-tutorial">' . \__('Suggested text for the section about price alerts.', 'content-egg') . '</p>';
        $text .= '<p>' . \__('If you subscribe to a price alert, we store your email address, the product and the target price you chose, the page you subscribed on, and the time you subscribed. We use them only to email you about that product: a confirmation request and the alert itself. Every email contains a link to unsubscribe. When you unsubscribe or ask us to erase your data, we delete your address and your alerts. Only anonymous daily totals remain.', 'content-egg') . '</p>';

        \wp_add_privacy_policy_content(\__('Content Egg price alerts', 'content-egg'), \wp_kses_post($text));
    }

    private static function fields(array $row): array
    {
        $types = array(
            PriceAlertModel::TYPE_TARGET => \__('Target price', 'content-egg'),
            PriceAlertModel::TYPE_ANY_DROP => \__('Any price drop', 'content-egg'),
            PriceAlertModel::TYPE_BACK_IN_STOCK => \__('Back in stock', 'content-egg'),
        );
        $statuses = array(
            PriceAlertModel::STATUS_INACTIVE => \__('Awaiting confirmation', 'content-egg'),
            PriceAlertModel::STATUS_ACTIVE => \__('Active', 'content-egg'),
            PriceAlertModel::STATUS_DELETED => \__('Finished', 'content-egg'),
        );

        $type = (int) ($row['alert_type'] ?? 0);
        $status = (int) ($row['status'] ?? 0);

        $fields = array(
            array('name' => \__('Email', 'content-egg'), 'value' => (string) $row['email']),
            array('name' => \__('Product', 'content-egg'), 'value' => (string) $row['unique_id']),
            array('name' => \__('Module', 'content-egg'), 'value' => (string) $row['module_id']),
        );
        if (!empty($row['post_id']))
            $fields[] = array('name' => \__('Page', 'content-egg'), 'value' => (string) \get_permalink((int) $row['post_id']));

        $fields[] = array('name' => \__('Alert type', 'content-egg'), 'value' => $types[$type] ?? (string) $type);
        if ($type === PriceAlertModel::TYPE_TARGET && $row['price'] !== null)
            $fields[] = array('name' => \__('Target price', 'content-egg'), 'value' => trim($row['price'] . ' ' . ($row['currency_code'] ?? '')));

        $fields[] = array('name' => \__('Status', 'content-egg'), 'value' => $statuses[$status] ?? (string) $status);
        $fields[] = array('name' => \__('Subscribed', 'content-egg'), 'value' => (string) $row['create_date']);

        // Dates the row has not reached are left out, not shown as zeros.
        // notify_date is the queue stamp (a due time, then a lease), not a send:
        // the time of the mail is complet_date.
        $optional = array(
            'consent_date' => \__('Consent given', 'content-egg'),
            'clicked_date' => \__('Clicked the email link', 'content-egg'),
            'complet_date' => \__('Finished', 'content-egg'),
        );
        foreach ($optional as $column => $label)
        {
            $value = (string) ($row[$column] ?? '');
            if ($value !== '' && strpos($value, '0000-00-00') !== 0)
                $fields[] = array('name' => $label, 'value' => $value);
        }

        return $fields;
    }
}
