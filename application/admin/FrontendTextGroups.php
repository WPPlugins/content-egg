<?php

namespace ContentEgg\application\admin;

defined('\ABSPATH') || exit;

/**
 * Sorts the Frontend Texts strings into titled groups for the settings page.
 *
 * Only the layout lives here: the strings themselves, and the keys they are saved under,
 * stay in GeneralConfig::frontendTexts(). A string that no group lists lands in a last
 * "Other" group, so a new string is never hidden from the page.
 *
 * Groups for features of the newest release start collapsed; the search box on the page
 * opens whatever it finds.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class FrontendTextGroups
{

    const OTHER = 'other';

    /**
     * @return array[] id => array('title' => string, 'collapsed' => bool, 'keys' => string[])
     */
    public static function definitions()
    {
        return array(
            'offers' => array(
                'title' => __('Offers and prices', 'content-egg'),
                'collapsed' => false,
                'keys' => array(
                    'EXPERT SCORE', 'Offers:', 'in stock', 'out of stock', 'Refurbished', 'Used', 'See details', 'Get deal',
                    '%d new from %s', '%d used from %s', 'Free shipping', 'OFF', 'Plus %s Cash Back', 'Sign in to earn %s Cash Back',
                    'Price', 'Features', 'Specifications', 'Statistics', 'Current Price', 'Highest Price', 'Lowest Price', 'Since %s',
                    'Shop %d Offers', 'from', 'Free delivery', 'Incl. %s delivery', '%s incl. delivery', '%s at %s',
                    'View Price at %s', 'View on %s', 'Show %d More', '+ Delivery *', '* Delivery cost shown at checkout.',
                    'Price per unit: %s', 'Checkout on Amazon',
                ),
            ),
            'dates' => array(
                'title' => __('Dates and freshness', 'content-egg'),
                'collapsed' => false,
                'keys' => array(
                    'Amazon price updated:', 'Updated:', 'Last updated on %s', 'as of %s', 'Last Amazon price update was: %s',
                    'today', '%s ago', '%d day ago', '%d days ago',
                ),
            ),
            'coupons' => array(
                'title' => __('Coupons', 'content-egg'),
                'collapsed' => false,
                'keys' => array(
                    'Show Code', 'Coupons', 'Start date: %s', 'End date: %s', 'Valid until %s', 'Copy code', 'Copied!',
                    'Copy %s and open the shop', '%1$s — copy %2$s and open the shop', 'ends today', 'ends in %s days',
                ),
            ),
            'search' => array(
                'title' => __('Search results', 'content-egg'),
                'collapsed' => false,
                'keys' => array('Sorry. No products found.', 'Search Results for "%s"'),
            ),
            'history' => array(
                'title' => __('Price history', 'content-egg'),
                'collapsed' => true,
                'keys' => array(
                    'Price History', 'The price is low right now', 'The price is typical right now', 'The price is high right now',
                    '%s below the typical price', '%s above the typical price', 'Typical price: %s', 'Typical price: %1$s – %2$s',
                    'Low', 'Typical', 'High', '30 days', '90 days', '6 months', '1 year', 'Best price', '+%d more', 'Show less',
                    'Out of stock', 'Last price changes',
                ),
            ),
            'drops' => array(
                'title' => __('Price drops', 'content-egg'),
                'collapsed' => true,
                'keys' => array(
                    'Price drops', 'Price drop', 'Lowest in 90 days', 'Lowest price in 90 days', 'Usually %s', 'usually %s',
                    'Dropped today', 'Dropped yesterday', 'Dropped %d days ago', '%1$d%% below the usual %2$s',
                ),
            ),
            'alert_form' => array(
                'title' => __('Price alerts: form', 'content-egg'),
                'collapsed' => true,
                'keys' => array(
                    'Set Alert for', 'Create Your Free Price Drop Alert!', 'Wait For A Price Drop', 'Your Email', 'Desired Price',
                    'SET ALERT', 'You will receive a notification when the price drops.', 'Any drop', 'Custom', 'Any price drop',
                    'Alert me when the price drops', 'Lowest price so far: %s', 'Almost done. Check your inbox to finish setting up your alert.',
                    'Alert me if it drops further', 'We will email you once if the price drops below %s.',
                    'Done. We will email you once if the price drops below %s.', 'You already have an alert for this product.',
                    'Manage your alerts', 'Alerts you on any price drop.', 'Or wait for a lower price', 'e.g. %s', 'Set price',
                    'Product no longer available', 'Get an alert when the price drops', 'Get an email when it is back in stock',
                    '%1$s costs %2$s now.', '%s is out of stock right now.', 'Set alert', 'Notify me', 'Close',
                    'I agree to the %s.', 'Privacy Policy',
                ),
            ),
            'alert_messages' => array(
                'title' => __('Price alerts: messages and errors', 'content-egg'),
                'collapsed' => true,
                'keys' => array(
                    'Your alert is confirmed.', 'Confirm', 'Your alert is already confirmed.', 'All fields are required.',
                    'Please indicate that you have read and agree to the Privacy Policy.', 'Your email address is invalid.',
                    'The price has already been reached.', 'You already tracking this product.',
                    'We are now tracking this product for you. Please verify your email address to be notified of price drops.',
                    'We are now tracking this product for you. Please verify your email address to be notified when it is back in stock.',
                    'Your email has been verified. We will let you know by email when it is back in stock.',
                    'Internal Error. Please notify the administrator.', 'Your session has expired. Please reload the page and try again.',
                    'Invalid request.', 'Product not found.', 'Too many attempts. Please try again later.',
                    'Something went wrong. Please try again.',
                    'Your email has been verified. We will let you know by email when the Price Drops.',
                    'Success!', 'Unsubscribed!', 'You are now unsubscribed from our Price Alerts via email.',
                    'Your subscription has been deleted from our database.',
                ),
            ),
            'alert_page' => array(
                'title' => __('Price alerts: manage page', 'content-egg'),
                'collapsed' => true,
                'keys' => array(
                    'Price Alerts', 'Stop all price alert emails sent to %s?', 'Delete this price alert for %s?', 'Unsubscribe',
                    'Delete', 'Back to the site', 'This link is no longer valid, or the alerts were already removed.',
                    'You have no open price alerts.', 'Current price: %s', 'Awaiting confirmation', 'Save', 'Remove',
                    'Remove all alerts', 'Back in stock', 'Your price alert has been updated.',
                ),
            ),
        );
    }

    /**
     * The groups holding the given strings, in page order, with a trailing "Other" group for
     * strings nobody listed. Keys that a group lists but the strings no longer have are dropped,
     * and a key listed twice stays in the first group only.
     *
     * @param string[] $all_keys every Frontend Texts key, in definition order
     * @return array[] id => array('title' => string, 'collapsed' => bool, 'keys' => string[])
     */
    public static function arrange(array $all_keys)
    {
        $known = array_flip($all_keys);
        $seen = array();
        $groups = array();

        foreach (self::definitions() as $id => $group)
        {
            $keys = array();
            foreach ($group['keys'] as $key)
            {
                if (!isset($known[$key]) || isset($seen[$key]))
                    continue;
                $seen[$key] = true;
                $keys[] = $key;
            }
            if ($keys)
            {
                $group['keys'] = $keys;
                $groups[$id] = $group;
            }
        }

        $rest = array();
        foreach ($all_keys as $key)
        {
            if (!isset($seen[$key]))
                $rest[] = $key;
        }
        if ($rest)
        {
            $groups[self::OTHER] = array(
                'title' => __('Other', 'content-egg'),
                'collapsed' => false,
                'keys' => $rest,
            );
        }

        return $groups;
    }
}
