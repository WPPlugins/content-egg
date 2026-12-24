<?php

/**
 * Server-side render for eggb/price-history block.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner blocks content (unused).
 * @var WP_Block $block      Block instance.
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/PriceHistoryRenderer.php';

$html = \ContentEgg\application\EggBlocks\blocks\pricehistory\PriceHistoryRenderer::render($attributes);
if ($html === '') {
    return;
}

$variant = sanitize_html_class((string) ($attributes['variant'] ?? 'default'));
$wrapper_attributes = get_block_wrapper_attributes(['class' => 'eggb-price-history-wrap eggb-price-history-wrap--' . $variant]);
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
echo '<div ' . $wrapper_attributes . '>' . $html . '</div>';
