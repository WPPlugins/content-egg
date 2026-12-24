<?php

namespace ContentEgg\application\components\email;

defined('\ABSPATH') || exit;

/**
 * EmailLayout class file
 *
 * The shell every modern price alert email arrives in. Without it the owner's
 * message body would be the whole document handed to wp_mail: no doctype, no
 * head, no charset of our own and no width, so clients render it as unstyled
 * text across the full window.
 *
 * The owner could not fix that by pasting in a real template either: the body
 * passes through wp_kses_post, which strips <style> but keeps its CSS as text,
 * printing the stylesheet at the top of the message. So the ceiling was never
 * taste, it was the sanitizer, and only inline styles were reachable.
 *
 * This class is not sanitized, because it is ours. That is what lets it carry a
 * real <style> block. Owner content still passes through kses_post, which is the
 * right sanitizer once the body is content rather than a document: it permits
 * links, lists, tables and inline styles, which is everything the editor emits.
 *
 * Pure throughout. $brand carries every value, so nothing here reads an option
 * or a clock and the whole class is testable without a site.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class EmailLayout
{

    /** Outlook stops honouring a wider table, and 600px is the long-standing floor. */
    const WIDTH = 600;

    /**
     * The box a header logo is fitted inside, never upscaled to fill.
     *
     * Both dimensions matter because an owner's logo may be a wordmark or an
     * emblem, and capping only the width rendered a square one ~180px tall.
     */
    const LOGO_WIDTH = 180;
    const LOGO_HEIGHT = 60;

    const FONT = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";

    const INK = '#1f2933';
    const MUTED = '#6b7280';
    const PAGE = '#f4f5f7';
    const CARD = '#ffffff';
    const RULE = '#e5e7eb';

    /**
     * The class an owner marks a call-to-action with. They cannot hand-write
     * inline CSS in an editor, and a head stylesheet does not survive Outlook,
     * so a class this layout inlines is the one route to a real button.
     */
    const BUTTON_CLASS = 'cegg-btn';

    const PREHEADER_CLASS = 'cegg-preheader';

    /**
     * The whole $brand shape, so a caller assembling one from here can never
     * hand render() a key short. Pure.
     */
    public static function defaults(): array
    {
        return array(
            'site_name' => '',
            'site_url' => '',
            'logo_url' => '',
            // 0 means unmeasured, which is not the same as 0 wide. Only a logo
            // the caller could resolve to a real image has a number here.
            'logo_width' => 0,
            'accent' => '#2563eb',
            'footer' => '',
            // Drops the masthead and the footer text. The links below stay.
            'plain' => false,
            'direction' => 'ltr',
            'unsubscribe_url' => '',
            'manage_url' => '',
            // The line an inbox shows under the subject; not shown in the mail.
            'preheader' => '',
        );
    }

    /**
     * $content is owner-authored, already tag-replaced and already sanitized by
     * the config layer. Pure.
     */
    public static function render(string $content, array $brand): string
    {
        $brand = array_merge(self::defaults(), $brand);

        $accent = self::color((string) $brand['accent'], self::defaults()['accent']);
        $dir = ((string) $brand['direction']) === 'rtl' ? 'rtl' : 'ltr';
        $plain = !empty($brand['plain']);
        $align = $dir === 'rtl' ? 'right' : 'left';

        // Tag replacement runs before this, so a template line that was only a
        // tag is an empty paragraph by now.
        $content = self::dropEmptyParagraphs($content);

        // Buttons first: buttonStyle() gives them a style attribute, which is
        // exactly what stops linkColor() from also painting them link-coloured.
        $content = self::buttonStyle($content, $accent);

        // Links inherit nothing useful from a <style> block in Outlook, so the
        // colour is written onto each one that has no opinion of its own.
        $content = self::linkColor($content, $accent);

        $inner = '';
        if (!$plain)
            $inner .= self::header($brand, $accent, $align);

        $inner .= '<tr><td style="padding:32px;font:16px/1.6 ' . self::FONT
            . ';color:' . self::INK . ';text-align:' . $align . '">' . $content . '</td></tr>';

        // Not conditional on $plain: the person must always be able to get out,
        // whatever the owner's template or settings say.
        $inner .= self::footer($brand, $align, $plain);

        $html = '<!doctype html>' . "\n"
            . '<html dir="' . $dir . '">' . "\n"
            . '<head>' . "\n"
            . '<meta charset="utf-8">' . "\n"
            . '<meta name="viewport" content="width=device-width,initial-scale=1">' . "\n"
            . '<meta name="x-apple-disable-message-reformatting">' . "\n"
            . '<title>' . \esc_html((string) $brand['site_name']) . '</title>' . "\n"
            . '<style>' . self::css($accent) . '</style>' . "\n"
            . '</head>' . "\n"
            . '<body style="margin:0;padding:0;background:' . self::PAGE . ';">' . "\n"
            . self::preheader((string) $brand['preheader'])
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"'
            . ' style="background:' . self::PAGE . ';padding:24px 12px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" class="cegg-card" width="' . self::WIDTH . '" cellpadding="0" cellspacing="0" border="0"'
            . ' style="width:' . self::WIDTH . 'px;max-width:100%;background:' . self::CARD
            . ';border-radius:8px;overflow:hidden;">'
            . $inner
            . '</table>'
            . '</td></tr></table>' . "\n"
            . '</body></html>';

        return (string) \apply_filters('cegg_email_layout', $html, $content, $brand);
    }

    /**
     * Hidden in the mail, read by the inbox list. The filler after the text
     * keeps the list from running on into the body ("KeywordRush.com Hello,").
     */
    protected static function preheader(string $text): string
    {
        if (trim($text) === '')
            return '';

        return '<div class="' . self::PREHEADER_CLASS . '" style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">'
            . \esc_html($text) . str_repeat('&#847;&zwnj;&nbsp;', 60) . '</div>' . "\n";
    }

    protected static function header(array $brand, string $accent, string $align): string
    {
        $name = (string) $brand['site_name'];
        $url = (string) $brand['site_url'];
        $logo = (string) $brand['logo_url'];

        if ($logo !== '')
        {
            // The attribute is for the Word-engine Outlooks alone. They ignore
            // max-width and max-height both, so this number is the only cap
            // they honour - which is why it has to already account for the
            // height, and why logoWidth() expresses a height cap as a width.
            $attr = (int) $brand['logo_width'];
            if ($attr < 1)
                $attr = self::LOGO_WIDTH;

            // Every other client ignores the attribute and fits the logo
            // itself. Both dimensions stay auto so the maxima can shrink it on
            // whichever side runs out first, and a logo smaller than the box is
            // left at its own size rather than stretched blurry to fill it.
            $mark = '<img src="' . \esc_url($logo) . '" alt="' . \esc_attr($name)
                . '" width="' . $attr . '" style="display:block;width:auto;max-width:' . self::LOGO_WIDTH
                . 'px;height:auto;max-height:' . self::LOGO_HEIGHT . 'px;border:0;">';
        }
        else
        {
            $mark = '<span style="font:600 20px/1.2 ' . self::FONT . ';color:' . $accent . ';">'
                . \esc_html($name) . '</span>';
        }

        if ($url !== '')
            $mark = '<a href="' . \esc_url($url) . '" style="text-decoration:none;color:' . $accent . ';">' . $mark . '</a>';

        return '<tr><td style="padding:24px 32px 0;text-align:' . $align . ';">' . $mark . '</td></tr>'
            . '<tr><td style="padding:16px 32px 0;"><div style="height:3px;background:' . $accent . ';border-radius:2px;"></div></td></tr>';
    }

    protected static function footer(array $brand, string $align, bool $plain): string
    {
        $name = (string) $brand['site_name'];
        $url = (string) $brand['site_url'];

        $lines = '';

        if (!$plain)
        {
            $text = (string) $brand['footer'];
            if (trim($text) === '' && $name !== '')
            {
                /* translators: %s = the site name */
                $text = sprintf(\__('You are receiving this because you set a price alert at %s.', 'content-egg-tpl'), $name);
            }

            if (trim($text) !== '')
                $lines .= '<div>' . \esc_html($text) . '</div>';
        }

        $links = array();
        foreach (array(
            'manage_url' => \__('Manage your alerts', 'content-egg-tpl'),
            'unsubscribe_url' => \__('Unsubscribe', 'content-egg-tpl'),
        ) as $field => $label)
        {
            if ((string) $brand[$field] !== '')
                $links[] = '<a href="' . \esc_url((string) $brand[$field]) . '" style="color:' . self::MUTED . ';text-decoration:underline;">' . \esc_html($label) . '</a>';
        }
        if ($links)
            $lines .= '<div style="padding-top:8px;">' . implode(' &middot; ', $links) . '</div>';

        if (!$plain && $url !== '')
        {
            $lines .= '<div style="padding-top:8px;"><a href="' . \esc_url($url)
                . '" style="color:' . self::MUTED . ';">' . \esc_html(self::hostOf($url)) . '</a></div>';
        }

        if ($lines === '')
            return '';

        return '<tr><td style="padding:0 32px;"><div style="height:1px;background:' . self::RULE . ';margin-top:32px;"></div></td></tr>'
            . '<tr><td style="padding:16px 32px 28px;font:12px/1.6 ' . self::FONT
            . ';color:' . self::MUTED . ';text-align:' . $align . ';">' . $lines . '</td></tr>';
    }

    /**
     * For the clients that honour a head stylesheet. Everything structural is
     * also written inline, so a client that drops this loses nothing but the
     * narrow-screen padding. Pure.
     */
    protected static function css(string $accent): string
    {
        return 'a{color:' . $accent . '}'
            . 'img{border:0;line-height:100%;outline:none;text-decoration:none}'
            . 'table{border-collapse:collapse}'
            . 'p{margin:0 0 16px}'
            . 'p:last-child{margin-bottom:0}'
            . 'ul,ol{margin:0 0 16px;padding-left:22px}'
            . 'h1,h2,h3{margin:0 0 12px;line-height:1.3}'
            . '@media (max-width:620px){'
            . '.cegg-card{width:100%!important}'
            . '.cegg-card td{padding-left:20px!important;padding-right:20px!important}'
            . '}';
    }

    /**
     * Colours every <a> that has no style of its own. One that does was styled
     * deliberately, and is left exactly as written. Pure.
     */
    public static function linkColor(string $html, string $accent): string
    {
        $accent = self::color($accent, self::defaults()['accent']);

        return (string) preg_replace_callback('/<a\b([^>]*)>/i', function ($m) use ($accent)
        {
            $attrs = $m[1];

            if (preg_match('/\bstyle\s*=/i', $attrs))
                return $m[0];

            return '<a' . rtrim($attrs) . ' style="color:' . $accent . '">';
        }, $html);
    }

    /**
     * Drops paragraphs left empty by an unfilled tag.
     *
     * %DESIRED_PRICE% is blank on any-drop alerts, and a template that gives it
     * a line of its own then renders a stray gap mid-message. A paragraph
     * holding an image or any other element is content and is kept. Pure.
     */
    public static function dropEmptyParagraphs(string $html): string
    {
        return (string) preg_replace('#<p\b[^>]*>(?:\s|&nbsp;|<br\s*/?>)*</p\s*>#i', '', $html);
    }

    /**
     * Inlines the button style onto every link marked with BUTTON_CLASS.
     *
     * One that already carries a style attribute was styled deliberately and is
     * left exactly as written. Pure.
     */
    public static function buttonStyle(string $html, string $accent): string
    {
        $accent = self::color($accent, self::defaults()['accent']);

        $style = 'display:inline-block;padding:12px 24px;background:' . $accent
            . ';color:#ffffff;font:600 15px/1.2 ' . self::FONT
            . ';text-decoration:none;border-radius:6px;';

        return (string) preg_replace_callback('/<a\b([^>]*)>/i', function ($m) use ($style)
        {
            $attrs = $m[1];

            if (!preg_match('/\bclass\s*=\s*["\']([^"\']*)["\']/i', $attrs, $c))
                return $m[0];
            if (!in_array(self::BUTTON_CLASS, preg_split('/\s+/', trim($c[1])), true))
                return $m[0];
            if (preg_match('/\bstyle\s*=/i', $attrs))
                return $m[0];

            return '<a' . rtrim($attrs) . ' style="' . $style . '">';
        }, $html);
    }

    /**
     * Removes <style> blocks AND their contents.
     *
     * wp_kses_post drops the tag but keeps the CSS as text, so an owner who
     * pasted a template got the stylesheet printed as the first line of the
     * message. This runs before kses, so kses never sees it. Pure.
     */
    public static function stripStyleBlocks(string $html): string
    {
        $html = (string) preg_replace('#<style\b[^>]*>.*?</style\s*>#is', '', $html);

        // An unclosed <style> would otherwise leak the rest of the document.
        return (string) preg_replace('#<style\b[^>]*>.*$#is', '', $html);
    }

    /**
     * The text/plain alternative part. wp_mail sends HTML only, and a missing
     * alternative costs measurable spam score on transactional mail. Pure.
     */
    public static function toPlainText(string $html): string
    {
        $text = self::stripStyleBlocks($html);
        // The inbox line is not part of the mail.
        $text = (string) preg_replace('#<div class="' . self::PREHEADER_CLASS . '"[^>]*>.*?</div>\s*#is', '', $text);
        $text = (string) preg_replace('#<(script|head)\b[^>]*>.*?</\1\s*>#is', '', $text);

        // Anchors first: strip_tags would throw the destination away.
        $text = (string) preg_replace_callback('#<a\b[^>]*href\s*=\s*["\']([^"\']*)["\'][^>]*>(.*?)</a\s*>#is', function ($m)
        {
            $label = trim(strip_tags($m[2]));
            $href = trim($m[1]);

            if ($href === '' || $label === '')
                return $label !== '' ? $label : $href;
            if ($label === $href)
                return $href;

            return $label . ' (' . $href . ')';
        }, $text);

        $text = (string) preg_replace('#<br\s*/?>#i', "\n", $text);

        // A cell separator, or a two-column table reads as "Was90".
        $text = (string) preg_replace('#</t[dh]\s*>#i', "\t", $text);

        // Rows and list items are single-spaced: they are a list, and
        // double-spacing turns a five-row summary into a page of scrolling.
        $text = (string) preg_replace('#</(tr|li)\s*>#i', "\n", $text);
        $text = (string) preg_replace('#</(p|div|h[1-6]|table|blockquote)\s*>#i', "\n\n", $text);
        $text = (string) preg_replace('#<li\b[^>]*>#i', '- ', $text);

        $text = strip_tags($text);
        $text = html_entity_decode($text, \ENT_QUOTES, 'UTF-8');

        $text = str_replace("\r\n", "\n", $text);
        // A row's last cell leaves a trailing tab, and an empty cell (a missing
        // product image) a leading one; strip both before the blank-line
        // collapse, or a "blank" line holding one survives it.
        $text = (string) preg_replace('/[ \t]+\n/', "\n", $text);
        $text = (string) preg_replace('/^[ \t]+/m', '', $text);
        $text = (string) preg_replace('/[ \t]+$/', '', $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    /**
     * The width to display a logo of $w x $h at, fitted inside the header box.
     *
     * Width is the only dimension every email client obeys: max-width and
     * max-height are both ignored by the Word-engine Outlooks, which read the
     * width attribute instead. So the height cap has to be enforced BY the
     * width, and that is what this converts.
     *
     * Never upscales - a small logo is sharp at its own size and blurry
     * stretched to fill the box. Returns 0 when the dimensions are unknown,
     * which is the caller's signal to fall back rather than render a
     * zero-width image. Pure.
     */
    public static function logoWidth(int $w, int $h): int
    {
        if ($w < 1 || $h < 1)
            return 0;

        $scale = min(self::LOGO_WIDTH / $w, self::LOGO_HEIGHT / $h, 1.0);

        return max(1, (int) round($w * $scale));
    }

    /**
     * A hex colour or the fallback. This value is written into a style
     * attribute, so it is re-derived rather than trusted. Pure.
     */
    public static function color(string $value, string $fallback): string
    {
        return self::isColor($value) ? trim($value) : $fallback;
    }

    /**
     * Pure.
     */
    public static function isColor($value): bool
    {
        return is_string($value) && preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', trim($value)) === 1;
    }

    /**
     * Pure.
     */
    protected static function hostOf(string $url): string
    {
        $host = parse_url($url, \PHP_URL_HOST);

        return is_string($host) && $host !== '' ? preg_replace('/^www\./i', '', $host) : $url;
    }
}
