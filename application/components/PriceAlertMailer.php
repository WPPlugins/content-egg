<?php

namespace ContentEgg\application\components;

defined('\ABSPATH') || exit;

use ContentEgg\application\admin\GeneralConfig;
use ContentEgg\application\components\email\EmailLayout;
use ContentEgg\application\components\email\EmailTokens;
use ContentEgg\application\helpers\TemplateHelper;
use ContentEgg\application\helpers\TextHelper;
use ContentEgg\application\components\pricehistory\PriceHistoryService;
use ContentEgg\application\PriceAlert;
use ContentEgg\application\models\PriceAlertModel;

/**
 * PriceAlertMailer class file
 *
 * Builds the price alert emails for both designs: subject, HTML, plain text and
 * headers. Sending stays in PriceAlert::mail().
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceAlertMailer
{

    const KEY_ACTIVATION = 'activation';
    const KEY_ALERT = 'alert';
    const KEY_BACK_IN_STOCK = 'back_in_stock';
    // Not a setting: the reply to a second request for an alert the address has.
    const KEY_EXISTS = 'exists';

    const SECRET_OPTION = 'cegg_price_alert_link_secret';

    /**
     * One pass, so a value (a product title, say) can never expand another tag.
     * Case-insensitive, because stored templates may hold %post_url%. Unknown
     * tags stay as written.
     *
     * The pattern lists the known tags rather than matching any %WORD%: an
     * unknown %OFF% next to a real tag would otherwise consume the % that opens
     * it, and %OFF%CURRENT_PRICE% would stay unfilled.
     */
    public static function replaceTags(string $text, array $tags): string
    {
        $tags = array_change_key_case($tags, CASE_UPPER);
        unset($tags['']);
        if (!$tags)
            return $text;

        // Longest first, so a tag that starts another still wins as a whole.
        $names = array_map('strval', array_keys($tags));
        usort($names, function ($a, $b)
        {
            return strlen($b) <=> strlen($a);
        });

        $pattern = '/' . implode('|', array_map(function ($name)
        {
            return preg_quote($name, '/');
        }, $names)) . '/i';

        $result = preg_replace_callback($pattern, function ($m) use ($tags)
        {
            return (string) $tags[strtoupper($m[0])];
        }, $text);

        return $result ?? $text;
    }

    /**
     * A subject is plain text: entities decoded, and no line break that could
     * start a new header.
     */
    public static function subjectText(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // A title cut mid-character by a bad import is not valid UTF-8, and the
        // /u pattern then returns null; the subject must not go blank over it.
        $collapsed = preg_replace('/\s+/u', ' ', $value);
        if ($collapsed === null)
            $collapsed = preg_replace('/\s+/', ' ', $value);

        return trim((string) $collapsed);
    }

    /**
     * The site title as plain text, else the host, so a subject is never
     * "Welcome to ".
     */
    public static function siteName(): string
    {
        return self::subjectText(self::siteNameHtml());
    }

    /**
     * The savings against the price the person saw. start_price belongs to the
     * offer they subscribed to; for any other offer (post mode) the previous
     * price of that offer is the base. An offer new to the post has none, so
     * the price they saw is the base again, when it is in the same currency.
     */
    public static function savings(array $alert, array $offer, ?float $previous_price): array
    {
        $result = array('start' => null, 'amount' => null, 'percent' => null);

        $same_offer = isset($alert['unique_id'], $offer['unique_id']) && (string) $alert['unique_id'] === (string) $offer['unique_id'];
        if ($same_offer)
            $start = (float) ($alert['start_price'] ?? 0);
        elseif ($previous_price)
            $start = $previous_price;
        else
        {
            $row_currency = (string) ($alert['currency_code'] ?? '');
            $same_currency = $row_currency === '' || $row_currency === (string) ($offer['currencyCode'] ?? '');
            $start = $same_currency ? (float) ($alert['start_price'] ?? 0) : 0.0;
        }
        if ($start <= 0)
            return $result;

        $result['start'] = $start;

        $price = (float) ($offer['price'] ?? 0);
        if ($price <= 0 || $price >= $start)
            return $result;

        $result['amount'] = round($start - $price, 2);
        $result['percent'] = round(100 - (100 * $price) / $start, 2);

        return $result;
    }

    /**
     * A template written as plain text gets paragraphs; one with block markup is
     * the owner's layout and stays exactly as written.
     */
    public static function paragraphs(string $body): string
    {
        if (preg_match('/<\s*\/?\s*(?:p|div|table|ul|ol|h[1-6]|br)\b/i', $body))
            return $body;

        return \wpautop($body);
    }

    /**
     * Alerts of type 1 and 2 only exist because the site was on modern, so they
     * keep the modern mail whatever the design is now. Type 0 follows the site.
     */
    public static function designFor(array $alert): string
    {
        if ((int) ($alert['alert_type'] ?? 0) > 0)
            return 'modern';

        return PriceAlert::isModern() ? 'modern' : 'classic';
    }

    public static function unsubscribeUrl(string $email, string $key): string
    {
        return \add_query_arg(array(
            'ceggaction' => 'unsubscribe',
            'email' => urlencode($email),
            'key' => urlencode($key),
        ), \home_url('/'));
    }

    /**
     * The manage page of an address. The link is signed for the address, not
     * for one alert, so it keeps working after any alert is removed or has
     * fired. Links mailed before carry a row key instead; the page takes both.
     */
    public static function manageUrl(string $email): string
    {
        return \add_query_arg(array(
            'ceggaction' => 'manage',
            'email' => urlencode($email),
            'token' => self::manageToken($email),
        ), \home_url('/'));
    }

    public static function manageToken(string $email): string
    {
        return substr(\hash_hmac('sha256', 'manage|' . strtolower(trim($email)), self::linkSecret()), 0, 32);
    }

    public static function isManageToken(string $email, string $token): bool
    {
        if ($email === '' || strlen($token) !== 32)
            return false;

        return \hash_equals(self::manageToken($email), $token);
    }

    /**
     * The site's own key for signed links. Made once and kept apart from the
     * WordPress salts, so rotating those does not break links in mail.
     */
    private static function linkSecret(): string
    {
        $secret = (string) \get_option(self::SECRET_OPTION, '');
        if (strlen($secret) >= 32)
            return $secret;

        // INSERT IGNORE, then read it back: when two requests make the key at
        // once, the first row stays and both sign with it. add_option() is an
        // upsert, and the last writer would void links the first one mailed.
        $db = PriceAlertModel::model()->getDb();
        $db->query($db->prepare(
            'INSERT IGNORE INTO ' . $db->options . ' (option_name, option_value, autoload) VALUES (%s, %s, %s)',
            self::SECRET_OPTION,
            bin2hex(random_bytes(32)),
            'no'
        ));
        \wp_cache_delete(self::SECRET_OPTION, 'options');
        \wp_cache_delete('notoptions', 'options');
        $secret = (string) $db->get_var($db->prepare('SELECT option_value FROM ' . $db->options . ' WHERE option_name = %s', self::SECRET_OPTION));
        if (strlen($secret) >= 32)
            return $secret;

        // The database took nothing: a key from the salts, the same on every
        // request, rather than links that fail at once.
        return \hash_hmac('sha256', 'cegg_price_alert_link', \wp_salt('auth'));
    }

    /**
     * The link in a price drop mail that asks for the next drop. It opens a page
     * with one button: a mail scanner that follows it starts nothing.
     */
    public static function rearmUrl(string $email, string $key): string
    {
        return \add_query_arg(array(
            'ceggaction' => 'rearm',
            'email' => urlencode($email),
            'key' => urlencode($key),
        ), \home_url('/'));
    }

    /**
     * Where a button in a modern email goes: through ceggaction=click, which
     * counts the first click and sends the reader on to the post. The link
     * carries the row's id and key, so it reveals no address. A row that is not
     * stored (a preview or a test send) has nothing to count and links to the
     * post directly.
     */
    public static function clickUrl(array $alert): string
    {
        if (empty($alert['id']) || empty($alert['activkey']))
            return self::postUrl($alert);

        return \add_query_arg(array(
            'ceggaction' => 'click',
            'a' => (int) $alert['id'],
            'key' => urlencode((string) $alert['activkey']),
        ), \home_url('/'));
    }

    /**
     * The post the alert is about, at its offer, as the click handler sends the
     * reader. An empty string when the post is gone.
     */
    public static function postUrl(array $alert): string
    {
        $post_id = (int) (!empty($alert['trigger_post_id']) ? $alert['trigger_post_id'] : ($alert['post_id'] ?? 0));
        $unique_id = (string) (!empty($alert['trigger_unique_id']) ? $alert['trigger_unique_id'] : ($alert['unique_id'] ?? ''));

        $url = $post_id ? \get_permalink($post_id) : false;
        if (!$url)
            return '';

        return $url . ($unique_id !== '' ? '#' . urlencode($unique_id) : '');
    }

    /**
     * RFC 8058 one-click unsubscribe: mail clients show their own button and
     * post to the URL, which is what keeps a sender out of the spam folder.
     */
    public static function unsubscribeHeaders(string $url): array
    {
        $url = preg_replace('/[\x00-\x20<>]/', '', $url);

        return array(
            'List-Unsubscribe: <' . $url . '>',
            'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
        );
    }

    /**
     * @param string $key one of the KEY_* constants
     * @param array $alert the subscription row
     * @param array $offer the product the mail is about
     * @param array $context post_id, previous_price
     * @return array subject, html, text, headers, site_name_sender (modern mail
     * signs with the site title when no From Name is set)
     */
    public static function render(string $key, array $alert, array $offer, array $context): array
    {
        // No classic back-in-stock email exists: that alert type is only ever
        // created by the modern form, so it is always modern.
        $modern = $key === self::KEY_BACK_IN_STOCK || self::designFor($alert) === 'modern';
        $headers = self::unsubscribeHeaders(self::unsubscribeUrl($alert['email'], $alert['activkey']));

        if ($modern)
            return self::renderModern($key, $alert, $offer, $context) + array('headers' => $headers, 'site_name_sender' => true);

        return self::renderClassic(
            $key,
            $alert,
            $offer,
            $context,
            (string) self::option('email_template_' . $key),
            (string) self::option('email_subject_' . $key)
        ) + array('headers' => $headers);
    }

    /**
     * The classic mail, with the owner's template and subject passed in so the
     * settings screen can render what is typed and not yet saved.
     *
     * $context may carry a 'sample' array (post_url, post_title, update_date):
     * the preview has no post to ask, and these three are the only values the
     * classic builders would otherwise read from one.
     *
     * @return array subject, html, text, site_name_sender
     */
    public static function renderClassic(string $key, array $alert, array $offer, array $context, string $template, string $subject_template): array
    {
        $post_id = (int) ($context['post_id'] ?? $alert['post_id'] ?? 0);
        $previous_price = isset($context['previous_price']) ? (float) $context['previous_price'] : null;
        $sample = (array) ($context['sample'] ?? array());

        $mail = $key === self::KEY_ACTIVATION
            ? self::classicActivation($alert, $offer, $post_id, $template, $sample)
            : self::classicAlert($alert, $offer, $post_id, $previous_price, $template, $sample);

        if ($subject_template !== '')
            $subject = self::replaceTags($subject_template, $mail['subject_tags']);
        else
            $subject = $mail['subject'];

        $html = $mail['body'] . self::signature();

        return array(
            'subject' => self::subjectText($subject),
            'html' => $html,
            // Classic mail has always been HTML only; a text part would make it multipart.
            'text' => '',
            'site_name_sender' => false,
        );
    }

    private static function classicActivation(array $alert, array $offer, int $post_id, string $template, array $sample): array
    {
        $title = self::productTitle($offer);
        $post_url = $sample['post_url'] ?? \get_permalink($post_id);
        $unsubscribe_url = self::unsubscribeUrl($alert['email'], $alert['activkey']);

        $uri = \add_query_arg(array(
            'ceggaction' => 'validate',
            'email' => urlencode($alert['email']),
            'key' => urlencode($alert['activkey']),
        ), $sample['post_url'] ?? \get_permalink($alert['post_id']));
        $uri .= '#' . urlencode($alert['unique_id']);

        $tags = array(
            '%POST_ID%' => $post_id,
            '%POST_URL%' => $post_url,
            '%POST_TITLE%' => $sample['post_title'] ?? \get_the_title($post_id),
            '%PRODUCT_TITLE%' => \esc_html($title),
            '%VALIDATE_URL%' => \esc_url($uri),
            '%UNSUBSCRIBE_URL%' => $unsubscribe_url,
        ) + self::retiredModernTags($alert, $offer);

        if ($template)
            $body = self::replaceTags(self::paragraphs($template), $tags);
        else
            $body = self::replaceTags(self::classicDefaultBody(self::KEY_ACTIVATION), $tags);

        return array(
            'subject' => sprintf(\__('Welcome to %s', 'content-egg-tpl'), self::siteName()),
            'subject_tags' => self::subjectTags($tags, $offer),
            'body' => $body,
        );
    }

    private static function classicAlert(array $alert, array $offer, int $post_id, ?float $previous_price, string $template, array $sample): array
    {
        $title = self::productTitle($offer);
        $currency = $offer['currencyCode'] ?? '';
        $post_url = ($sample['post_url'] ?? \get_permalink($post_id)) . '#' . urlencode($offer['unique_id']);
        $unsubscribe_url = self::unsubscribeUrl($alert['email'], $alert['activkey']);
        $update_date = $sample['update_date'] ?? TemplateHelper::getLastUpdateFormatted($alert['module_id'], $post_id);

        $savings = self::savings($alert, $offer, $previous_price);
        $desired_price = TemplateHelper::formatPriceCurrency($alert['price'] ?? null, $currency);
        $current_price = TemplateHelper::formatPriceCurrency($offer['price'], $currency);
        $start_price = TemplateHelper::formatPriceCurrency($savings['start'], $currency);
        $saved_amount = TemplateHelper::formatPriceCurrency($savings['amount'], $currency);
        $saved_percentage = $savings['percent'] ?? '';

        $tags = array(
            '%POST_ID%' => $post_id,
            '%POST_URL%' => $post_url,
            '%POST_TITLE%' => $sample['post_title'] ?? \get_the_title($post_id),
            '%PRODUCT_TITLE%' => \esc_html($title),
            '%SAVED_AMOUNT%' => $saved_amount,
            '%SAVED_PERCENTAGE%' => $saved_percentage,
            '%DESIRED_PRICE%' => $desired_price,
            '%CURRENT_PRICE%' => $current_price,
            '%START_PRICE%' => $start_price,
            '%UPDATE_DATE%' => $update_date,
            '%UNSUBSCRIBE_URL%' => $unsubscribe_url,
        ) + self::retiredModernTags($alert, $offer);

        if ($template)
            $body = self::replaceTags(self::paragraphs($template), $tags);
        else
            $body = self::replaceTags(self::classicDefaultBody(self::KEY_ALERT), $tags);

        return array(
            'subject' => sprintf(\__('Price alert: "%s"', 'content-egg-tpl'), self::subjectTitle($offer)),
            'subject_tags' => self::subjectTags($tags, $offer),
            'body' => $body,
        );
    }

    /**
     * A site that switches back to classic keeps the template it wrote on
     * modern. These tags exist on modern only; without a value they would print
     * as written. The card, image and lowest price have no classic form and
     * come out empty. Any other unknown tag stays as the owner wrote it.
     */
    private static function retiredModernTags(array $alert, array $offer): array
    {
        return array(
            '%SITE_NAME%' => self::siteNameHtml(),
            '%SITE_URL%' => \esc_url(\home_url()),
            '%MANAGE_URL%' => \esc_url(self::manageUrl((string) ($alert['email'] ?? ''))),
            '%MERCHANT%' => \esc_html(self::merchantName($offer)),
            '%PRODUCT_IMAGE%' => '',
            '%PRODUCT_CARD%' => '',
            '%LOWEST_PRICE%' => '',
        );
    }

    /**
     * The modern mail: the owner's body, or the default, filled and wrapped in
     * the layout. The text part is made from the finished document, so the
     * footer links reach people who read plain text too.
     */
    private static function renderModern(string $key, array $alert, array $offer, array $context): array
    {
        $tags = self::tagsFor($key, $alert, $offer, $context);

        // A subject is not HTML: the title is plain and the markup tags are empty.
        $subject_tags = self::subjectTags($tags, $offer);
        $subject_tags['%PRODUCT_CARD%'] = '';
        $subject_tags['%PRODUCT_IMAGE%'] = '';

        $template = (string) self::option('email_template_' . $key);
        $default_subject = self::defaultSubject($key, $offer);

        // A back-in-stock request is confirmed with the same mail as a price
        // alert, so the built-in text has to say which one it is. Text the
        // owner wrote is theirs and is sent as written.
        if ($key === self::KEY_ACTIVATION && (int) ($alert['alert_type'] ?? 0) === 2)
        {
            $default_subject = sprintf(\__('Confirm your back-in-stock alert for "%s"', 'content-egg-tpl'), self::subjectTitle($offer));
            if (trim($template) === '')
                $template = self::stockActivationBody();
        }

        return self::composeModern(
            $key,
            $template,
            (string) self::option('email_subject_' . $key),
            $tags,
            $subject_tags,
            $default_subject,
            array(
                'unsubscribe_url' => self::unsubscribeUrl($alert['email'], $alert['activkey']),
                'manage_url' => self::manageUrl($alert['email']),
            ),
            (int) ($alert['alert_type'] ?? 0) === 2
        );
    }

    /**
     * The address asked again for an alert it already has. The mail points to
     * the manage page; it has no template of its own and no classic version.
     */
    public static function renderExists(array $alert, array $offer): array
    {
        $tags = self::tagsFor(self::KEY_ACTIVATION, $alert, $offer, array('post_id' => $alert['post_id']));
        $subject_tags = self::subjectTags($tags, $offer);
        $subject_tags['%PRODUCT_CARD%'] = '';
        $subject_tags['%PRODUCT_IMAGE%'] = '';

        $p = function (string $text)
        {
            return '<p>' . htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8', false) . '</p>';
        };
        $template = $p(\__('Hello,', 'content-egg-tpl'))
            . $p(\__('You asked for an alert for %PRODUCT_TITLE%. This address already has one, so nothing new was set up.', 'content-egg-tpl'))
            . $p(\__('To change the price you are waiting for, or to remove the alert, open your alerts page.', 'content-egg-tpl'))
            . '<p><a class="' . EmailLayout::BUTTON_CLASS . '" href="%MANAGE_URL%">' . \esc_html(\__('Manage my alerts', 'content-egg-tpl')) . '</a></p>'
            . $p(\__('If you did not ask for this, ignore this email.', 'content-egg-tpl'));

        $mail = self::composeModern(
            self::KEY_EXISTS,
            $template,
            '',
            $tags,
            $subject_tags,
            sprintf(\__('You already have an alert for "%s"', 'content-egg-tpl'), self::subjectTitle($offer)),
            array(
                'unsubscribe_url' => self::unsubscribeUrl($alert['email'], $alert['activkey']),
                'manage_url' => self::manageUrl($alert['email']),
            )
        );

        return $mail + array(
            'headers' => self::unsubscribeHeaders(self::unsubscribeUrl($alert['email'], $alert['activkey'])),
            'site_name_sender' => true,
        );
    }

    /**
     * The part of the modern mail that does not depend on where the values come
     * from, so the settings preview goes through exactly the code a send does.
     *
     * @param string $template the owner's body; empty means the modern default
     * @param string $subject the owner's subject; empty means $default_subject
     * @param array $tags '%NAME%' => HTML-safe value, for the body
     * @param array $subject_tags the same for the subject
     * @param array $links unsubscribe_url, manage_url
     */
    private static function composeModern(string $key, string $template, string $subject, array $tags, array $subject_tags, string $default_subject, array $links, bool $stock = false): array
    {
        $body = trim($template) !== '' ? self::paragraphs($template) : self::defaultBody($key);

        // A tag alone on a line is wrapped in <p> by paragraphs(), and a table
        // is not allowed inside one.
        $body = (string) preg_replace('#<p>\s*(%PRODUCT_CARD%)\s*</p>#i', '$1', $body);
        $body = self::replaceTags($body, $tags);

        // The modern default has no signature: the footer does that job.
        if (trim((string) self::option('email_signature')) !== '')
            $body .= self::paragraphs((string) self::option('email_signature'));

        $body = (string) \apply_filters('cegg_price_alert_email_body', $body, $key, $tags);

        $brand = self::brand($links);
        $brand['preheader'] = self::preheader($key, $stock, $subject_tags);
        $html = EmailLayout::render($body, $brand);

        $subject = $subject !== '' ? self::replaceTags($subject, $subject_tags) : $default_subject;

        return array(
            'subject' => self::subjectText($subject),
            'html' => $html,
            'text' => EmailLayout::toPlainText($html),
        );
    }

    /**
     * What the settings screen shows for a template: the given subject, body
     * and design over invented values, never a real subscriber or product. A
     * back-in-stock email has no classic version, so it is modern whatever the
     * design asked for, as render() does.
     *
     * @param string $template the body as it would be stored; empty means the default
     * @return array subject, html, text, site_name_sender
     */
    public static function renderSample(string $key, string $subject, string $template, string $design): array
    {
        $values = EmailTokens::sampleValues(array(
            'SITE_NAME' => self::siteName(),
            'SITE_URL' => (string) \home_url(),
        ));

        $offer = array(
            'unique_id' => 'sample',
            'module_id' => 'Sample',
            'title' => $values['PRODUCT_TITLE'],
            'price' => 449.0,
            'currencyCode' => 'USD',
            'merchant' => $values['MERCHANT'],
            'domain' => 'example.com',
        );
        $alert = array(
            'id' => 0,
            'email' => 'subscriber@example.com',
            'activkey' => 'sample',
            'post_id' => (int) $values['POST_ID'],
            'unique_id' => 'sample',
            'module_id' => 'Sample',
            'price' => 450.0,
            'start_price' => 549.0,
            'alert_type' => 0,
        );

        if ($key !== self::KEY_BACK_IN_STOCK && $design !== 'modern')
        {
            $context = array(
                'post_id' => $alert['post_id'],
                'previous_price' => 549.0,
                'sample' => array(
                    'post_url' => $values['POST_URL'],
                    'post_title' => $values['POST_TITLE'],
                    'update_date' => $values['UPDATE_DATE'],
                ),
            );

            return self::renderClassic($key, $alert, $offer, $context, $template, $subject);
        }

        $tags = array();
        foreach ($values as $name => $value)
            $tags['%' . $name . '%'] = substr($name, -4) === '_URL' ? \esc_url($value) : \esc_html($value);

        // Where the card's button goes is the click handler's business; here it
        // goes to the sample post.
        $savings = array('start' => 549.0, 'amount' => 100.0, 'percent' => 18.2);
        $card = self::productCard($offer, $savings, $alert);
        $tags['%PRODUCT_CARD%'] = (string) preg_replace('/(class="' . preg_quote(EmailLayout::BUTTON_CLASS, '/') . '" href=")[^"]*"/', '$1' . \esc_url($values['POST_URL']) . '"', $card);
        $tags['%PRODUCT_IMAGE%'] = '';

        $subject_tags = $tags;
        $subject_tags['%PRODUCT_TITLE%'] = $values['PRODUCT_TITLE'];
        $subject_tags['%PRODUCT_CARD%'] = '';

        $mail = self::composeModern(
            $key,
            $template,
            $subject,
            $tags,
            $subject_tags,
            self::defaultSubject($key, $offer),
            array('unsubscribe_url' => $values['UNSUBSCRIBE_URL'], 'manage_url' => $values['MANAGE_URL'])
        );

        return $mail + array('site_name_sender' => true);
    }

    /**
     * The layout's brand: the owner's settings over the layout defaults. An
     * empty accent follows the button colour, which is what an owner who never
     * opened the email settings expects. The unsubscribe and manage links are
     * the footer's, so they arrive here and not through the body.
     *
     * @param array $links unsubscribe_url, manage_url
     */
    public static function brand(array $links): array
    {
        $accent = trim((string) self::option('email_accent'));
        if ($accent === '')
            $accent = trim((string) self::option('button_color'));

        $logo = trim((string) self::option('email_logo'));

        return array_merge(EmailLayout::defaults(), array(
            'site_name' => self::siteName(),
            'site_url' => (string) \home_url(),
            'logo_url' => $logo,
            'logo_width' => self::logoWidth($logo),
            'accent' => EmailLayout::color($accent, EmailLayout::defaults()['accent']),
            'footer' => trim((string) self::option('email_footer')),
            'direction' => \is_rtl() ? 'rtl' : 'ltr',
            'unsubscribe_url' => (string) ($links['unsubscribe_url'] ?? ''),
            'manage_url' => (string) ($links['manage_url'] ?? ''),
        ));
    }

    /**
     * The width to display the configured logo at, or 0 when it cannot be known
     * without fetching the image. Only a logo in the media library can be
     * measured here; one typed in by hand points anywhere, so the layout falls
     * back to its plain width cap.
     */
    private static function logoWidth(string $url): int
    {
        if ($url === '' || !$id = (int) \attachment_url_to_postid($url))
            return 0;

        $meta = \wp_get_attachment_metadata($id);
        if (!is_array($meta))
            return 0;

        return EmailLayout::logoWidth((int) ($meta['width'] ?? 0), (int) ($meta['height'] ?? 0));
    }

    /**
     * Every tag the modern templates can use, keyed '%NAME%'. All of them are
     * filled for every template, so a template may borrow a tag from another.
     * A superset of EmailTokens::forKey(), which is what the screen offers.
     *
     * @param array $context post_id, previous_price
     */
    public static function tagsFor(string $key, array $alert, array $offer, array $context): array
    {
        $post_id = (int) ($context['post_id'] ?? $alert['post_id'] ?? 0);
        $previous_price = isset($context['previous_price']) ? (float) $context['previous_price'] : null;

        $unique_id = (string) ($offer['unique_id'] ?? $alert['unique_id'] ?? '');
        $module_id = (string) ($offer['module_id'] ?? $alert['trigger_module_id'] ?? $alert['module_id'] ?? '');

        // The offer in hand is the one the mail is about, and where its buttons go.
        $alert = array_merge($alert, array('trigger_post_id' => $post_id, 'trigger_unique_id' => $unique_id));

        $title = self::productTitle($offer);
        $currency = $offer['currencyCode'] ?? '';
        $savings = $key === self::KEY_ALERT
            ? self::savings($alert, $offer, $previous_price)
            : array('start' => null, 'amount' => null, 'percent' => null);

        // The confirmation is about the alert, not yet about a click on the offer.
        $post_url = $key === self::KEY_ACTIVATION ? (string) \get_permalink($post_id) : self::clickUrl($alert);

        $validate_url = \add_query_arg(array(
            'ceggaction' => 'validate',
            'email' => urlencode($alert['email']),
            'key' => urlencode($alert['activkey']),
        ), \get_permalink($alert['post_id'])) . '#' . urlencode($alert['unique_id']);

        $tags = array(
            '%POST_ID%' => $post_id,
            '%POST_URL%' => \esc_url($post_url),
            '%POST_TITLE%' => \esc_html(\get_the_title($post_id)),
            '%PRODUCT_TITLE%' => \esc_html($title),
            '%PRODUCT_IMAGE%' => self::productImage($offer, $title, 240),
            '%PRODUCT_CARD%' => self::productCard($offer, $savings, $alert),
            '%MERCHANT%' => \esc_html(self::merchantName($offer)),
            // Any-drop alerts have no target to show.
            '%DESIRED_PRICE%' => (int) ($alert['alert_type'] ?? 0) === 0 ? \esc_html(TemplateHelper::formatPriceCurrency($alert['price'] ?? null, $currency)) : '',
            '%CURRENT_PRICE%' => \esc_html(TemplateHelper::formatPriceCurrency($offer['price'] ?? null, $currency)),
            '%START_PRICE%' => \esc_html(TemplateHelper::formatPriceCurrency($savings['start'], $currency)),
            '%SAVED_AMOUNT%' => \esc_html(TemplateHelper::formatPriceCurrency($savings['amount'], $currency)),
            '%SAVED_PERCENTAGE%' => $savings['percent'] ?? '',
            '%LOWEST_PRICE%' => self::lowestPrice($unique_id, $module_id, $currency),
            '%UPDATE_DATE%' => \esc_html(TemplateHelper::getLastUpdateFormatted($module_id, $post_id)),
            '%VALIDATE_URL%' => \esc_url($validate_url),
            '%UNSUBSCRIBE_URL%' => \esc_url(self::unsubscribeUrl($alert['email'], $alert['activkey'])),
            '%MANAGE_URL%' => \esc_url(self::manageUrl($alert['email'])),
            '%REARM_URL%' => \esc_url(self::rearmUrl($alert['email'], $alert['activkey'])),
            '%SITE_NAME%' => self::siteNameHtml(),
            '%SITE_URL%' => \esc_url(\home_url()),
        );

        return (array) \apply_filters('cegg_price_alert_email_tokens', $tags, $key, $alert, $offer);
    }

    /**
     * The owner's body when none is stored, with tags still in it so the preview
     * and "reset to default" can show it. One call to action each: the card
     * carries it where there is a product to look at, the confirmation carries
     * it where there is not.
     */
    public static function defaultBody(string $key): string
    {
        $p = function (string $text)
        {
            return '<p>' . htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8', false) . '</p>';
        };

        switch ($key)
        {
            case self::KEY_ACTIVATION:
                return $p(\__('Hello,', 'content-egg-tpl'))
                    . $p(\__('You set a price alert for %PRODUCT_TITLE%. Please confirm your email address and we will start watching the price.', 'content-egg-tpl'))
                    . '<p><a class="' . EmailLayout::BUTTON_CLASS . '" href="%VALIDATE_URL%">' . \esc_html(\__('Confirm my alert', 'content-egg-tpl')) . '</a></p>'
                    . $p(\__('If you did not ask for this, ignore this email and no alert will be sent.', 'content-egg-tpl'));

            case self::KEY_BACK_IN_STOCK:
                return $p(\__('Good news!', 'content-egg-tpl'))
                    . $p(\__('%PRODUCT_TITLE% is back in stock.', 'content-egg-tpl'))
                    . '%PRODUCT_CARD%'
                    . $p(\__('This was a one-time alert, so we won\'t email you about this product again.', 'content-egg-tpl'));

            default:
                return $p(\__('Good news!', 'content-egg-tpl'))
                    . $p(\__('The price of %PRODUCT_TITLE% has dropped.', 'content-egg-tpl'))
                    . '%PRODUCT_CARD%'
                    . $p(\__('This was a one-time alert, so we won\'t email you about this price again.', 'content-egg-tpl'))
                    . '<p><a href="%REARM_URL%">' . \esc_html(\__('Alert me if it drops further', 'content-egg-tpl')) . '</a></p>';
        }
    }

    private static function defaultSubject(string $key, array $offer): string
    {
        return self::defaultSubjectFor($key, self::subjectTitle($offer));
    }

    /**
     * The line an inbox shows under the subject. Without it the list shows the
     * start of the mail, which is the site name and "Hello,". It says what the
     * mail is for, so it holds whatever text the owner wrote.
     */
    private static function preheader(string $key, bool $stock, array $subject_tags): string
    {
        switch ($key)
        {
            case self::KEY_ACTIVATION:
                $text = $stock
                    ? \__('Confirm your email address and we will tell you when it is back in stock.', 'content-egg-tpl')
                    : \__('Confirm your email address to start the price alert.', 'content-egg-tpl');
                break;
            case self::KEY_BACK_IN_STOCK:
                $text = \__('It is available to order again.', 'content-egg-tpl');
                break;
            case self::KEY_EXISTS:
                $text = \__('Change or remove it on your alerts page.', 'content-egg-tpl');
                break;
            default:
                $text = self::replaceTags(\__('The price has dropped to %CURRENT_PRICE%.', 'content-egg-tpl'), $subject_tags);
                // No price to put in it: say what happened without one.
                if (preg_match('/%[A-Z_]+%/', $text) || strpos($text, ' to .') !== false)
                    $text = \__('The price has dropped.', 'content-egg-tpl');
        }

        return self::subjectText((string) \apply_filters('cegg_price_alert_email_preheader', $text, $key, $stock));
    }

    /**
     * The built-in confirmation for a back-in-stock request: the activation
     * default with the promise it makes.
     */
    private static function stockActivationBody(): string
    {
        $p = function (string $text)
        {
            return '<p>' . htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8', false) . '</p>';
        };

        return $p(\__('Hello,', 'content-egg-tpl'))
            . $p(\__('You asked to hear when %PRODUCT_TITLE% is back in stock. Please confirm your email address and we will let you know as soon as it is.', 'content-egg-tpl'))
            . '<p><a class="' . EmailLayout::BUTTON_CLASS . '" href="%VALIDATE_URL%">' . \esc_html(\__('Confirm my alert', 'content-egg-tpl')) . '</a></p>'
            . $p(\__('If you did not ask for this, ignore this email and no alert will be sent.', 'content-egg-tpl'));
    }

    private static function defaultSubjectFor(string $key, string $title): string
    {
        switch ($key)
        {
            case self::KEY_ACTIVATION:
                return sprintf(\__('Confirm your price alert for "%s"', 'content-egg-tpl'), $title);
            case self::KEY_BACK_IN_STOCK:
                return sprintf(\__('Back in stock: "%s"', 'content-egg-tpl'), $title);
            default:
                return sprintf(\__('Price alert: "%s"', 'content-egg-tpl'), $title);
        }
    }

    /**
     * The classic mail when the owner stored no template, with its tags still
     * in it. The real send fills them, and the settings screen shows it as the
     * example to start from, so the two cannot drift apart.
     */
    public static function classicDefaultBody(string $key): string
    {
        if ($key === self::KEY_ACTIVATION)
        {
            $body = '<p>' . \__('Hello,', 'content-egg-tpl') . '<br></p>';
            $body .= '<p>' . sprintf(\__('You have successfully set a price drop alert for %s.', 'content-egg-tpl'), '%PRODUCT_TITLE%') . '</p>';
            $body .= '<p>' . \__('We will not send you any price alerts until you verified your email address.', 'content-egg-tpl');
            $body .= ' ' . sprintf(\__('Please open this link to validate your email address:<br> <a href="%s">%s</a>', 'content-egg-tpl'), '%VALIDATE_URL%', '%VALIDATE_URL%') . '</p>';
            $body .= '<p>' . sprintf(\__('If you don\'t want to receive any price alerts from us in the future, <a href="%s">please click here</a>.', 'content-egg-tpl'), '%UNSUBSCRIBE_URL%') . '</p>';

            return $body;
        }

        $body = '<p>' . \__('Good news!', 'content-egg-tpl') . '<br></p>';
        $body .= '<p>' . \__('The price target you set for the item has been reached.', 'content-egg-tpl');
        $body .= '<p>' . sprintf(\__('<a href="%s">Save %s (%s%%) on %s</a>', 'content-egg-tpl'), '%POST_URL%', '%SAVED_AMOUNT%', '%SAVED_PERCENTAGE%', '%PRODUCT_TITLE%');
        $body .= '<ul>';
        $body .= '<li>' . sprintf(\__('Desired Price: %s', 'content-egg-tpl'), '%DESIRED_PRICE%') . '</li>';
        $body .= '<li>' . sprintf(\__('Current Price: <strong>%s</strong>', 'content-egg-tpl'), '%CURRENT_PRICE%')
            . ' (' . \__('as of', 'content-egg-tpl') . ' %UPDATE_DATE%)</li>';
        $body .= '<li>' . sprintf(\__('Price dropped from %s to %s', 'content-egg-tpl'), '%START_PRICE%', '%CURRENT_PRICE%') . '</li>';
        $body .= '</ul><br>';
        $body .= sprintf(\__('<a href="%s">More info...</a>', 'content-egg-tpl'), '%POST_URL%');
        $body .= '</p><br>';

        $body .= '<p>' . sprintf(\__('This present alert has now expired. You may <a href="%s">create a new alert</a> for this item.', 'content-egg-tpl'), '%POST_URL%');
        $body .= '<br>' . sprintf(\__('If you don\'t want to receive any price alerts from us in the future, <a href="%s">please click here</a>.', 'content-egg-tpl'), '%UNSUBSCRIBE_URL%') . '</p>';

        return $body;
    }

    /**
     * The text a mail uses when the owner leaves the body empty, tags included,
     * set out one paragraph to a line. Shown in the settings screen as the
     * example to copy from. Back in stock has no classic version.
     */
    public static function exampleBody(string $key, bool $modern): string
    {
        $html = $modern || $key === self::KEY_BACK_IN_STOCK
            ? self::defaultBody($key)
            : self::classicDefaultBody($key);

        // One block per line in the editor's code view, the card included.
        return trim(str_replace(array('</p>', '%PRODUCT_CARD%'), array("</p>\n", "%PRODUCT_CARD%\n"), $html));
    }

    /**
     * The subject a mail uses when the owner leaves it empty, with the product
     * title as the tag that would hold it.
     */
    public static function exampleSubject(string $key, bool $modern): string
    {
        // The classic confirmation greets the visitor by site, not by product.
        if (!$modern && $key === self::KEY_ACTIVATION)
            return sprintf(\__('Welcome to %s', 'content-egg-tpl'), self::siteName());

        return self::defaultSubjectFor($key, '%PRODUCT_TITLE%');
    }

    /**
     * Whether a subject or body from the settings form is just the built-in
     * text. The form shows the built-in text in an empty field, so on save it
     * is stored as empty again: an owner who never changed it keeps getting the
     * current default, in every later release, instead of a frozen copy.
     *
     * @param string $kind 'subject' or 'body'
     */
    public static function isDefaultText(string $kind, string $key, bool $modern, string $text): bool
    {
        if (trim($text) === '')
            return true;

        if ($kind === 'subject')
            return trim($text) === self::exampleSubject($key, $modern);

        return self::normalizeBody($text) === self::normalizeBody(self::exampleBody($key, $modern));
    }

    /**
     * The validated settings with every email subject and body that is just
     * the built-in text set back to empty.
     */
    public static function withoutDefaultTexts(array $options, bool $modern): array
    {
        foreach (array(self::KEY_ACTIVATION, self::KEY_ALERT, self::KEY_BACK_IN_STOCK) as $key)
        {
            foreach (array('subject' => 'email_subject_', 'body' => 'email_template_') as $kind => $prefix)
            {
                $name = $prefix . $key;
                if (isset($options[$name]) && is_string($options[$name]) && self::isDefaultText($kind, $key, $modern, $options[$name]))
                    $options[$name] = '';
            }
        }

        return $options;
    }

    /**
     * What the visual editor may change without the owner changing anything:
     * whitespace between tags, <br /> spelling, entities, and a lone tag
     * such as %PRODUCT_CARD% getting wrapped in a paragraph.
     */
    private static function normalizeBody(string $html): string
    {
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $html = (string) preg_replace('#<p>\s*(%[A-Z_]+%)\s*</p>#i', '$1', $html);
        $html = (string) preg_replace('#<br\s*/?>#i', '<br>', $html);

        return (string) preg_replace('/\s+/u', '', $html);
    }

    /**
     * The product as a block: image, title, shop, the old and new price and a
     * button. Tables and inline styles only, because that is what every mail
     * client agrees on. Everything the offer supplies is escaped.
     *
     * @param array $savings what savings() returns
     * @param array $alert the row, with its trigger_* columns saying where the button goes
     */
    public static function productCard(array $offer, array $savings, array $alert): string
    {
        $title = self::productTitle($offer);
        $currency = $offer['currencyCode'] ?? '';
        $font = EmailLayout::FONT;

        $image = self::productImage($offer, $title, 96);
        $image_cell = $image !== '' ? '<td width="96" valign="top" style="padding:16px 0 16px 16px;">' . $image . '</td>' : '';

        $lines = '<div style="font:600 16px/1.4 ' . $font . ';color:' . EmailLayout::INK . ';">' . \esc_html($title) . '</div>';

        if ($merchant = self::merchantName($offer))
            $lines .= '<div style="font:13px/1.4 ' . $font . ';color:' . EmailLayout::MUTED . ';padding-top:2px;">' . \esc_html($merchant) . '</div>';

        $price = '';
        if ($savings['amount'] !== null)
        {
            $price .= '<span style="font:14px/1.4 ' . $font . ';color:' . EmailLayout::MUTED . ';text-decoration:line-through;">'
                . \esc_html(TemplateHelper::formatPriceCurrency($savings['start'], $currency)) . '</span> ';
        }
        $price .= '<strong style="font:700 20px/1.4 ' . $font . ';color:' . EmailLayout::INK . ';">'
            . \esc_html(TemplateHelper::formatPriceCurrency($offer['price'] ?? null, $currency)) . '</strong>';
        if ($savings['percent'] !== null)
        {
            $price .= ' <span style="font:600 13px/1.4 ' . $font . ';color:#047857;">-'
                . \esc_html(rtrim(rtrim(number_format((float) $savings['percent'], 1, '.', ''), '0'), '.')) . '%</span>';
        }
        $lines .= '<div style="padding-top:10px;">' . $price . '</div>';

        $lines .= '<div style="padding-top:14px;"><a class="' . EmailLayout::BUTTON_CLASS . '" href="' . \esc_url(self::clickUrl($alert)) . '">'
            . \esc_html(\__('View offer', 'content-egg-tpl')) . '</a></div>';

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"'
            . ' style="margin:0 0 16px;border:1px solid ' . EmailLayout::RULE . ';border-radius:8px;">'
            . '<tr>' . $image_cell . '<td valign="top" style="padding:16px;">' . $lines . '</td></tr></table>';
    }

    private static function productImage(array $offer, string $title, int $width): string
    {
        $src = \esc_url(trim((string) ($offer['img'] ?? '')));
        if ($src === '')
            return '';

        return '<img src="' . $src . '" alt="' . \esc_attr($title) . '" width="' . $width
            . '" style="display:block;width:' . $width . 'px;max-width:100%;height:auto;border:0;">';
    }

    private static function merchantName(array $offer): string
    {
        if (empty($offer['merchant']) && empty($offer['domain']))
            return '';

        return (string) TemplateHelper::getMerchantName($offer + array('merchant' => '', 'domain' => ''));
    }

    /**
     * The lowest price on record for the offer. History is a courtesy here: a
     * database that fails must not stop the mail.
     */
    private static function lowestPrice(string $unique_id, string $module_id, $currency): string
    {
        if ($unique_id === '' || $module_id === '')
            return '';

        try
        {
            $row = PriceHistoryService::lowest($unique_id, $module_id);
        }
        catch (\Throwable $e)
        {
            return '';
        }

        return is_array($row) && !empty($row['price']) ? \esc_html(TemplateHelper::formatPriceCurrency($row['price'], $currency)) : '';
    }

    /**
     * The body tags with the title unescaped: a subject is not HTML.
     */
    private static function subjectTags(array $tags, array $offer): array
    {
        $tags['%PRODUCT_TITLE%'] = self::subjectTitle($offer);

        return $tags;
    }

    /**
     * What the body shows, to be escaped there. Kept as it always was, so a
     * classic body does not change.
     */
    private static function productTitle(array $offer): string
    {
        return TextHelper::truncate((string) ($offer['title'] ?? ''));
    }

    /**
     * Decoded before it is cut, so the cut cannot land inside an entity.
     */
    private static function subjectTitle(array $offer): string
    {
        return TextHelper::truncate(self::subjectText((string) ($offer['title'] ?? '')));
    }

    private static function signature(): string
    {
        if ($signature = self::option('email_signature'))
            return $signature;

        return "<pre class=\"moz-signature\" cols=\"72\">--\r\n" . sprintf(\__('Thank You,', 'content-egg-tpl') . "\r\n" . \__('The %s Team', 'content-egg-tpl') . "\r\n%s", self::siteNameHtml(), \get_home_url()) . "</pre>";
    }

    /**
     * get_bloginfo() returns the title already HTML-encoded, which the body wants.
     */
    private static function siteNameHtml(): string
    {
        $name = (string) \get_bloginfo('name');
        if (trim($name) === '')
            $name = (string) parse_url(\home_url(), PHP_URL_HOST);

        return $name;
    }

    private static function option(string $name)
    {
        return GeneralConfig::getInstance()->option($name);
    }
}
