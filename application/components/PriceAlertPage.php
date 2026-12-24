<?php

namespace ContentEgg\application\components;

defined('\ABSPATH') || exit;

use ContentEgg\application\Translator;

/**
 * PriceAlertPage class file
 *
 * A standalone page for the links in a price alert mail. It does not load the
 * theme: a link may be opened by a mail scanner or a one-click client, and the
 * page has to look the same on every site.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceAlertPage
{

    private static $on_exit = null;

    /**
     * Replaces the end of the request, so a test can step past it. A page that
     * is already out must not be followed by the theme, which is why render()
     * ends the request when nothing is set here.
     */
    public static function onExit(?callable $callback): void
    {
        self::$on_exit = $callback;
    }

    /**
     * @param string $html trusted markup; the caller escapes what it puts in
     */
    public static function render(string $title, string $html): void
    {
        \nocache_headers();
        \status_header(200);
        if (!headers_sent())
        {
            header('Content-Type: text/html; charset=UTF-8');
            header('X-Robots-Tag: noindex, nofollow');
        }

        $lang = (string) \get_bloginfo('language');
        if ($lang === '')
            $lang = 'en';

        echo '<!doctype html>' . "\n";
        echo '<html lang="' . \esc_attr($lang) . '"><head><meta charset="utf-8">';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<meta name="robots" content="noindex, nofollow">';
        echo '<title>' . \esc_html($title) . '</title>';
        $brand = PriceAlertMailer::brand(array());
        $accent = (string) $brand['accent'];

        echo '<style>' . self::css($accent) . '</style></head><body>';
        echo '<div class="wrap">';
        echo '<main>' . self::masthead($brand) . '<h1>' . \esc_html($title) . '</h1>' . $html . '</main>';
        echo '<p class="back"><a href="' . \esc_url(\home_url('/')) . '">' . \esc_html(Translator::translate('Back to the site')) . '</a></p>';
        echo '</div></body></html>';

        self::finish();
    }

    /**
     * A form that posts to the front page: the request is handled on init, so
     * the address of the page that showed it does not matter.
     *
     * @param string $action the ceggaction to confirm, unsubscribe or delete
     * @param string $question already translated, already escaped
     */
    public static function confirmForm(string $action, string $email, string $key, string $question): string
    {
        $button = $action === 'delete' ? 'Delete' : 'Unsubscribe';

        return '<form method="post" action="' . \esc_url(\home_url('/')) . '">'
            . '<p>' . $question . '</p>'
            . '<input type="hidden" name="ceggaction" value="' . \esc_attr($action) . '">'
            . '<input type="hidden" name="email" value="' . \esc_attr($email) . '">'
            . '<input type="hidden" name="key" value="' . \esc_attr($key) . '">'
            . '<button type="submit" class="primary">' . \esc_html(Translator::translate($button)) . '</button>'
            . '</form>';
    }

    /**
     * Sends the reader on. The address is always one the plugin built from a
     * stored post, never a value from the request, and wp_safe_redirect() keeps
     * it on this site anyway. It falls back to the admin address for a host it
     * does not allow, which would send a reader into the login screen, so the
     * check is made here with the front page as the fallback. Not cached: a
     * cached redirect would count once and then never again.
     */
    public static function redirect(string $url): void
    {
        \nocache_headers();
        \wp_safe_redirect(\wp_validate_redirect($url, \home_url('/')));

        self::finish();
    }

    /**
     * The page behind "Alert me if it drops further": what the alert will do,
     * and one button that posts it.
     *
     * @param string $current the price now, formatted
     * @param string $target the price the alert waits for, formatted
     */
    public static function rearmForm(string $email, string $key, string $product, string $current, string $target): string
    {
        $out = '';
        if ($product !== '')
            $out .= '<p class="product">' . \esc_html($product) . '</p>';
        $out .= '<div class="meta">' . \esc_html(sprintf(Translator::translate('Current price: %s'), $current)) . '</div>';
        $out .= '<p class="lead">' . \esc_html(sprintf(Translator::translate('We will email you once if the price drops below %s.'), $target)) . '</p>';

        return $out . '<form method="post" action="' . \esc_url(\home_url('/')) . '">'
            . '<input type="hidden" name="ceggaction" value="rearm">'
            . '<input type="hidden" name="email" value="' . \esc_attr($email) . '">'
            . '<input type="hidden" name="key" value="' . \esc_attr($key) . '">'
            . '<button type="submit" class="primary">' . \esc_html(Translator::translate('Alert me if it drops further')) . '</button>'
            . '</form>';
    }

    /**
     * @param string $message already translated
     */
    public static function rearmDone(string $message, string $manage_url): string
    {
        return '<p class="note" role="status">' . \esc_html($message) . '</p>'
            . '<p><a href="' . \esc_url($manage_url) . '">' . \esc_html(Translator::translate('Manage your alerts')) . '</a></p>';
    }

    /**
     * The list of a person's open alerts, each with its own change and remove
     * buttons, and one button for all. The forms post to the front page, like
     * the confirm form.
     *
     * @param array $items per alert: id, title, url, current (formatted, may be
     * empty), target (the field's value), editable (a target can be changed),
     * any_drop, pending (not confirmed yet)
     * @param string $notice already translated, shown above the list
     */
    public static function manageList(string $email, string $token, array $items, string $notice = '', bool $is_error = false): string
    {
        $out = '';
        if ($notice !== '')
            $out .= '<p class="note' . ($is_error ? ' error' : '') . '" role="' . ($is_error ? 'alert' : 'status') . '">' . \esc_html($notice) . '</p>';

        if (!$items)
            return $out . '<p>' . \esc_html(Translator::translate('You have no open price alerts.')) . '</p>';

        $hidden = function ($alert_id = null) use ($email, $token)
        {
            return '<input type="hidden" name="ceggaction" value="manage">'
                . '<input type="hidden" name="email" value="' . \esc_attr($email) . '">'
                . '<input type="hidden" name="token" value="' . \esc_attr($token) . '">'
                . ($alert_id === null ? '' : '<input type="hidden" name="alert" value="' . \esc_attr((string) $alert_id) . '">');
        };

        // One form per action. In a shared form, Enter in the price field
        // would press the first button in it, and that may be Remove.
        $action = function ($alert_id, string $op, string $label, string $class) use ($hidden)
        {
            return '<form class="act" method="post" action="' . \esc_url(\home_url('/')) . '">' . $hidden($alert_id)
                . '<button type="submit" class="' . $class . '" name="op" value="' . $op . '">' . \esc_html(Translator::translate($label)) . '</button></form>';
        };

        $out .= '<ul class="alerts">';
        foreach ($items as $item)
        {
            $out .= '<li><div class="item">';
            if (!empty($item['img']))
                $out .= '<img class="thumb" src="' . \esc_url($item['img']) . '" alt="" loading="lazy">';

            $out .= '<div class="body"><div class="head"><div class="title">';
            $out .= $item['url'] !== '' ? '<a href="' . \esc_url($item['url']) . '" title="' . \esc_attr($item['title']) . '">' . \esc_html($item['title']) . '</a>' : \esc_html($item['title']);
            $out .= '</div>' . $action($item['id'], 'remove', 'Remove', 'link danger') . '</div>';

            $meta = '';
            $gone = !empty($item['gone']);
            if ($gone && $item['title'] !== Translator::translate('Product no longer available'))
                $meta .= '<span>' . \esc_html(Translator::translate('Product no longer available')) . '</span>';
            if ($item['current'] !== '')
                $meta .= '<span class="price">' . \esc_html(sprintf(Translator::translate('Current price: %s'), $item['current'])) . '</span>';
            if (empty($item['editable']) && !$gone)
                $meta .= '<span>' . \esc_html(Translator::translate('Get an email when it is back in stock')) . '</span>';
            if ($meta !== '')
                $out .= '<div class="meta">' . $meta . '</div>';
            // How the alert works now, so the empty field below is not read as a
            // price that went missing.
            if (!empty($item['editable']) && !empty($item['any_drop']))
                $out .= '<div class="mode">' . \esc_html(Translator::translate('Alerts you on any price drop.')) . '</div>';

            // Being on this page proves the address: the link came by mail.
            if (!empty($item['pending']))
                $out .= '<div class="pending"><span class="badge wait">' . \esc_html(Translator::translate('Awaiting confirmation')) . '</span>'
                    . $action($item['id'], 'confirm', 'Confirm', 'primary small') . '</div>';

            if (!empty($item['editable']))
            {
                $field = 'cegg-target-' . (int) $item['id'];
                $any = !empty($item['any_drop']);
                // On an any-drop alert the field is the other choice: a price
                // turns it into an alert for that price.
                $placeholder = $any && !empty($item['example'])
                    ? ' placeholder="' . \esc_attr(sprintf(Translator::translate('e.g. %s'), $item['example'])) . '"'
                    : '';
                $out .= '<form class="row" method="post" action="' . \esc_url(\home_url('/')) . '">' . $hidden($item['id'])
                    . '<label for="' . $field . '">' . \esc_html(Translator::translate($any ? 'Or wait for a lower price' : 'Desired Price')) . '</label>'
                    . '<input type="text" inputmode="decimal" id="' . $field . '" name="target" value="' . \esc_attr((string) $item['target']) . '"' . $placeholder . '>'
                    . '<button type="submit" class="secondary" name="op" value="target">' . \esc_html(Translator::translate($any ? 'Set price' : 'Save')) . '</button></form>';
            }

            $out .= '</div></div></li>';
        }
        $out .= '</ul>';

        $out .= '<div class="all">' . $action(null, 'remove_all', 'Remove all alerts', 'link danger') . '</div>';

        return $out;
    }

    /**
     * The site, the way the mail that sent the reader here shows it: the
     * email logo when there is one, else the name, in the email accent.
     */
    private static function masthead(array $brand): string
    {
        $name = (string) $brand['site_name'];
        $logo = (string) $brand['logo_url'];
        if ($name === '' && $logo === '')
            return '';

        $mark = $logo !== ''
            ? '<img src="' . \esc_url($logo) . '" alt="' . \esc_attr($name) . '">'
            : \esc_html($name);

        return '<header class="site"><a href="' . \esc_url(\home_url('/')) . '">' . $mark . '</a></header>';
    }

    private static function finish(): void
    {
        if (self::$on_exit)
        {
            call_user_func(self::$on_exit);

            return;
        }

        exit;
    }

    private static function css(string $accent): string
    {
        $accent = preg_match('/^#[0-9a-f]{3,8}$/i', $accent) ? $accent : '#2563eb';

        return ':root{--accent:' . $accent . ';--ink:#1f2328;--muted:#5d6670;--line:#e3e6ea;--page:#f3f4f6;--card:#fff;--danger:#b42318;--ok:#0f7a43;--okbg:#e9f6ef;--warn:#8a5a00;--warnbg:#fdf3dc;--soft:#f1f3f5;--errbg:#fdecea}'
            . '@media (prefers-color-scheme:dark){:root{--ink:#e7e9ec;--muted:#a0a7b0;--line:#30353b;--page:#16181b;--card:#1e2125;--danger:#f97066;--ok:#6fd39b;--okbg:#17301f;--warn:#f5c56b;--warnbg:#3a2e13;--soft:#272b30;--errbg:#3b1d1a}}'
            . '*{box-sizing:border-box}'
            . 'body{margin:0;padding:32px 16px 48px;background:var(--page);color:var(--ink);font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased}'
            . '.wrap{max-width:560px;margin:0 auto}'
            . '.site{margin:0 0 24px;padding-bottom:16px;border-bottom:3px solid var(--accent)}.site a{color:var(--accent);font-weight:600;font-size:20px;text-decoration:none}.site img{display:block;max-width:180px;max-height:48px;height:auto}'
            . 'main{padding:28px;background:var(--card);border-radius:12px;box-shadow:0 1px 2px rgba(16,24,40,.06)}'
            . 'h1{margin:0 0 20px;font-size:22px;line-height:1.3}'
            . 'main p{margin:0 0 16px}'
            . 'a{color:var(--accent)}'
            . 'button{font:inherit;cursor:pointer}'
            . 'button.primary,button.secondary{padding:9px 18px;border-radius:8px;font-weight:600;line-height:1.3}'
            . 'button.primary{border:1px solid var(--accent);background:var(--accent);color:#fff}'
            . 'button.small{padding:5px 14px;font-size:14px}'
            . 'form.act{display:inline;margin:0}'
            . '.pending{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:10px}'
            . 'button.secondary{border:1px solid var(--line);background:var(--card);color:var(--ink)}'
            . 'button.secondary:hover{border-color:var(--accent);color:var(--accent)}'
            . 'button.link{padding:0;border:0;background:none;color:var(--muted);font-size:14px;text-decoration:underline;text-underline-offset:2px}'
            . 'button.link.danger:hover{color:var(--danger)}'
            . 'button:focus-visible,input:focus-visible,a:focus-visible{outline:2px solid var(--accent);outline-offset:2px}'
            . 'ul.alerts{margin:0;padding:0;list-style:none}'
            . 'ul.alerts li{padding:18px 0;border-top:1px solid var(--line)}ul.alerts li:first-child{padding-top:0;border-top:0}'
            . '.item{display:flex;gap:16px;align-items:flex-start}'
            . '.thumb{flex:0 0 64px;width:64px;height:64px;object-fit:contain;border-radius:8px;background:#fff;border:1px solid var(--line)}'
            . '.body{flex:1;min-width:0}'
            . '.head{display:flex;gap:12px;align-items:baseline;justify-content:space-between}'
            . '.title{font-weight:600;line-height:1.35;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}.title a{color:var(--ink);text-decoration:none}.title a:hover{color:var(--accent);text-decoration:underline}'
            . '.meta{display:flex;flex-wrap:wrap;gap:6px 10px;align-items:center;margin-top:4px;font-size:14px;color:var(--muted)}'
            . '.mode{margin-top:4px;font-size:14px;color:var(--ink)}'
            . '.product{margin:0 0 4px;font-weight:600;font-size:17px}.lead{margin:12px 0 20px}'
            . '.badge{display:inline-block;padding:1px 8px;border-radius:999px;background:var(--soft);color:var(--muted);font-size:12px;font-weight:600;line-height:1.7}'
            . '.badge.wait{background:var(--warnbg);color:var(--warn)}'
            . '.row{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:12px}'
            . '.row label{font-size:14px;color:var(--muted)}'
            . '.row input{width:8em;padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:var(--card);color:var(--ink);font:inherit;font-variant-numeric:tabular-nums}'
            . '.all{margin:20px 0 0;padding-top:16px;border-top:1px solid var(--line)}'
            . '.note{margin:0 0 20px;padding:10px 14px;border-radius:8px;background:var(--okbg);color:var(--ok);font-size:15px}'
            . '.note.error{background:var(--errbg);color:var(--danger)}'
            . '.back{margin:20px 0 0;text-align:center;font-size:14px}.back a{color:var(--muted)}'
            . '@media (max-width:480px){main{padding:20px}.thumb{flex-basis:48px;width:48px;height:48px}}';
    }
}
