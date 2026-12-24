<?php

namespace ContentEgg\application\components\email;

defined('\ABSPATH') || exit;

/**
 * EmailTokens class file
 *
 * Which tags each price alert template can actually say.
 *
 * One shared tag list for every template would advertise tags a given email
 * fills with nothing, and the owner following the field's own description would
 * get a sentence with a hole in it.
 *
 * This is the single source for the field descriptions, the editor's tag chips
 * and the preview's sample values, so the screen cannot drift from what
 * PriceAlertMailer::tagsFor() fills. Pure.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class EmailTokens
{

    /** Offered by every template. */
    const BASE = array('SITE_NAME', 'SITE_URL', 'POST_ID', 'POST_URL', 'POST_TITLE', 'PRODUCT_TITLE',
        'PRODUCT_IMAGE', 'PRODUCT_CARD', 'MERCHANT', 'CURRENT_PRICE', 'UNSUBSCRIBE_URL', 'MANAGE_URL');

    const ACTIVATION = array('VALIDATE_URL', 'DESIRED_PRICE');

    const ALERT = array('START_PRICE', 'DESIRED_PRICE', 'SAVED_AMOUNT', 'SAVED_PERCENTAGE', 'LOWEST_PRICE', 'UPDATE_DATE', 'REARM_URL');

    const BACK_IN_STOCK = array('LOWEST_PRICE', 'UPDATE_DATE');

    /**
     * Tags that cannot go in a Subject: header. A product card or an image is
     * markup, and anything ending _URL is simply noise in an inbox list.
     */
    const NOT_IN_SUBJECT = array('PRODUCT_IMAGE', 'PRODUCT_CARD');

    /**
     * Every tag a template's body may use. Pure.
     */
    public static function forKey(string $key): array
    {
        $tokens = self::BASE;

        if ($key === 'activation')
            $tokens = array_merge($tokens, self::ACTIVATION);
        elseif ($key === 'alert')
            $tokens = array_merge($tokens, self::ALERT);
        elseif ($key === 'back_in_stock')
            $tokens = array_merge($tokens, self::BACK_IN_STOCK);

        return array_values(array_unique($tokens));
    }

    /**
     * The tags a classic mail fills, per template. It does not fill the others,
     * so offering them there would print them as text.
     */
    const CLASSIC = array(
        'activation' => array('POST_ID', 'POST_URL', 'POST_TITLE', 'PRODUCT_TITLE', 'VALIDATE_URL', 'UNSUBSCRIBE_URL'),
        'alert' => array('POST_ID', 'POST_URL', 'POST_TITLE', 'PRODUCT_TITLE', 'START_PRICE', 'DESIRED_PRICE',
            'CURRENT_PRICE', 'SAVED_AMOUNT', 'SAVED_PERCENTAGE', 'UPDATE_DATE', 'UNSUBSCRIBE_URL'),
    );

    /**
     * forKey() for a site on the classic design. There is no classic back-in-stock
     * mail, so that template keeps its modern list. Pure.
     */
    public static function forClassic(string $key): array
    {
        return self::CLASSIC[$key] ?? self::forKey($key);
    }

    /**
     * The subset safe in a subject line. Pure.
     */
    public static function subjectTokens(string $key): array
    {
        $tokens = array();

        foreach (self::forKey($key) as $token)
        {
            if (in_array($token, self::NOT_IN_SUBJECT, true))
                continue;
            if (substr($token, -4) === '_URL')
                continue;

            $tokens[] = $token;
        }

        return $tokens;
    }

    /**
     * The `Available tags: <code>…</code>` line under a field. Pure.
     */
    public static function describe(string $key, bool $subject = false): string
    {
        $tokens = $subject ? self::subjectTokens($key) : self::forKey($key);

        if (!$tokens)
            return '';

        $tags = array();
        foreach ($tokens as $token)
            $tags[] = '%' . $token . '%';

        return \__('Available tags:', 'content-egg') . ' <code>' . implode(' ', $tags) . '</code>';
    }

    /**
     * What the preview shows in place of real data.
     *
     * Invented, and deliberately so: a preview must never reach for a real
     * subscriber or a real product. The address is on a reserved domain that
     * cannot receive anything.
     *
     * $real is how the caller supplies the site's own values (its name and
     * URLs), so the links in a preview go where they would go in a real send.
     * Pure: the amounts are plain strings, so this needs no currency, no clock
     * and no site. The card and the image are markup the caller builds, because
     * only it knows the site's accent and image.
     */
    public static function sampleValues(array $real = array()): array
    {
        $samples = array(
            'SITE_NAME' => 'Example Shop',
            'SITE_URL' => 'https://example.com',
            'POST_ID' => '123',
            'POST_URL' => 'https://example.com/best-phones/',
            'POST_TITLE' => 'Best phones of the year',
            'PRODUCT_TITLE' => 'Acme Phone 12 128GB',
            'PRODUCT_IMAGE' => '',
            'PRODUCT_CARD' => '',
            'MERCHANT' => 'Example Store',
            'CURRENT_PRICE' => '$449.00',
            'DESIRED_PRICE' => '$450.00',
            'START_PRICE' => '$549.00',
            'SAVED_AMOUNT' => '$100.00',
            'SAVED_PERCENTAGE' => '18.2',
            'LOWEST_PRICE' => '$429.00',
            'UPDATE_DATE' => '2026-11-06',
            'VALIDATE_URL' => 'https://example.com/best-phones/?ceggaction=validate',
            'UNSUBSCRIBE_URL' => 'https://example.com/?ceggaction=unsubscribe',
            'MANAGE_URL' => 'https://example.com/?ceggaction=manage',
            'REARM_URL' => 'https://example.com/?ceggaction=rearm',
        );

        // Only over keys that exist: an override naming a tag nothing offers
        // would put a value in the preview that no real send could produce.
        foreach ($real as $key => $value)
        {
            if (array_key_exists($key, $samples) && $value !== '')
                $samples[$key] = (string) $value;
        }

        return $samples;
    }
}
