<?php

namespace ContentEgg\application\EggBlocks\blocks\pricehistory;

defined('ABSPATH') || exit;

/**
 * Server side of eggb/price-history.
 *
 * The block draws nothing itself: it turns its attributes into the
 * [content-egg-block template="price_history"] shortcode, so the page and the
 * editor show the same block as everywhere else, from the same service.
 */
class PriceHistoryRenderer
{
    private const PERIODS = [30, 90, 180, 365];

    public static function render(array $attributes): string
    {
        $post_id = function_exists('get_the_ID') ? (int) \get_the_ID() : 0;
        $shortcode = self::shortcode($attributes, $post_id);

        return (string) \do_shortcode($shortcode);
    }

    /**
     * @param array $attributes Block attributes.
     * @param int   $post_id    The post being rendered: used when no product is bound, or a bound one names no post.
     */
    public static function shortcode(array $attributes, int $post_id): string
    {
        // Products come from one post, the one of the first bound product.
        $ids = [];
        $source_post = 0;
        foreach ((array) ($attributes['items'] ?? []) as $item)
        {
            $ref = is_array($item['product_ref'] ?? null) ? $item['product_ref'] : [];
            $uid = self::cleanId((string) ($ref['unique_id'] ?? ''));
            if ($uid === '')
            {
                continue;
            }
            $ref_post = (int) ($ref['post_id'] ?? 0) ?: $post_id;
            if ($source_post === 0)
            {
                $source_post = $ref_post;
            }
            if ($ref_post === $source_post)
            {
                $ids[] = $uid;
            }
        }
        $post_id = $source_post ?: $post_id;

        // Coupons have their own block; a chart block does not carry the shop's coupon strip along.
        $atts = ['template' => 'price_history', 'post_id' => (string) $post_id, 'coupons_display' => 'off'];
        if ($ids)
        {
            $atts['products'] = implode(',', $ids);
        }

        $period = (int) ($attributes['period'] ?? 0);
        if (in_array($period, self::PERIODS, true))
        {
            $atts['period'] = (string) $period;
        }

        $limit = (int) ($attributes['stores_limit'] ?? 0);
        if ($limit > 0)
        {
            $atts['stores_limit'] = (string) min(50, $limit);
        }

        $compact = ($attributes['variant'] ?? '') === 'compact';
        $hide = [];
        foreach (['verdict' => 'show_verdict', 'stores' => 'show_stores', 'facts' => 'show_facts', 'best' => 'show_best'] as $part => $key)
        {
            $on = !array_key_exists($key, $attributes) || \rest_sanitize_boolean($attributes[$key]);
            // compact keeps the verdict and the chart, whose best line is part of it
            if (!$on || ($compact && !in_array($part, ['verdict', 'best'], true)))
            {
                $hide[] = $part;
            }
        }
        if ($hide)
        {
            $atts['hide'] = implode(',', $hide);
        }

        $scheme = (string) ($attributes['color_scheme'] ?? 'auto');
        if ($scheme === 'light' || $scheme === 'dark')
        {
            $atts['color_mode'] = $scheme;
        }

        $out = '[content-egg-block';
        foreach ($atts as $key => $value)
        {
            $out .= ' ' . $key . '="' . $value . '"';
        }

        return $out . ']';
    }

    /** A unique id is shortcode data: nothing that could end the attribute or the tag. */
    private static function cleanId(string $uid): string
    {
        return (string) preg_replace('/\s+/', '', str_replace(['"', "'", '[', ']', ',', '<', '>'], '', \sanitize_text_field($uid)));
    }
}
