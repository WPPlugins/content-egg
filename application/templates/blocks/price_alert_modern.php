<?php
defined('\ABSPATH') || exit;

use ContentEgg\application\helpers\TemplateHelper;
use ContentEgg\application\components\ContentProduct;
use ContentEgg\application\admin\GeneralConfig;

// Included by price_alert_inline.php on the modern design, after its own guard.
// The field names and classes are the classic form's, so the one script in
// price_alert_script.php drives both.

$privacy_url = TemplateHelper::getPrivacyUrl();
// Back in stock follows the post, so it is offered only when every offer the
// block shows is out of stock. A caller that passes one item gets that item's answer.
$out_of_stock = true;
foreach (!empty($items) && is_array($items) ? $items : array($item) as $shown)
{
    if ((int) ($shown['stock_status'] ?? ContentProduct::STOCK_STATUS_UNKNOWN) !== ContentProduct::STOCK_STATUS_OUT_OF_STOCK)
    {
        $out_of_stock = false;
        break;
    }
}

$current = (float) ($item['price'] ?? 0);
$currency = $item['currencyCode'] ?? '';
$cur_position = TemplateHelper::getCurrencyPos($currency);
$email_id = 'cegg-email-' . $item['unique_id'];

// The lowest price is worth a line only when it says something the current
// price does not.
$lowest = $out_of_stock ? null : TemplateHelper::priceHistoryMin($item['unique_id'], $item['module_id']);
if ($lowest && (empty($lowest['price']) || (float) $lowest['price'] >= $current))
    $lowest = null;

// The form takes the colour of the site's buttons: the block's own variant,
// else the default from the settings. Outline variants give their colour.
$variant = !empty($params['btn_variant']) ? (string) $params['btn_variant'] : (string) GeneralConfig::getInstance()->option('btn_variant');
$variant = preg_replace('/^outline-/', '', $variant);
if ($variant === 'light')
    $variant = 'dark';
if (!in_array($variant, array('primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark'), true))
    $variant = 'primary';

$btn_text = !empty($params['btn_text']) ? $params['btn_text'] : TemplateHelper::__($out_of_stock ? 'Notify me' : 'Set alert');
// Shop titles run to a paragraph; the line under the heading needs the name only.
$product = !empty($item['title']) ? \ContentEgg\application\helpers\TextHelper::truncate((string) $item['title'], 80) : '';

// Each step shows the price it stands for, worked out the way the form sends it.
$steps = array();
if (!$out_of_stock && $current > 0)
{
    foreach (array(5, 10, 20) as $percent)
    {
        $target = round($current * (1 - $percent / 100), 2);
        if ($target >= $current)
            $target = round($current - 0.01, 2);
        $steps[$percent] = $target;
    }
}

?>
<div class="cegg-pa cegg-price-alert-card<?php TemplateHelper::border($params, ''); ?>" style="--cegg-pa-accent:var(--cegg-<?php echo \esc_attr($variant); ?>);--cegg-pa-accent-rgb:var(--cegg-<?php echo \esc_attr($variant); ?>-rgb);">
    <div class="cegg-pa-head">
        <svg class="cegg-pa-icon" xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
            <path d="M8 16a2 2 0 0 0 2-2H6a2 2 0 0 0 2 2M8 1.918l-.797.161A4 4 0 0 0 4 6c0 .628-.134 2.197-.459 3.742-.16.767-.376 1.566-.663 2.258h10.244c-.287-.692-.502-1.49-.663-2.258C12.134 8.197 12 6.628 12 6a4 4 0 0 0-3.203-3.92zM14.22 12c.223.447.481.801.78 1H1c.299-.199.557-.553.78-1C2.68 10.2 3 6.88 3 6c0-2.42 1.72-4.44 4.005-4.901a1 1 0 1 1 1.99 0A5 5 0 0 1 13 6c0 .88.32 4.2 1.22 6" />
        </svg>
        <div class="cegg-pa-intro">
            <div class="cegg-pa-title">
                <?php if (!empty($title)) : ?>
                    <?php echo \esc_html($title); ?>
                <?php else : ?>
                    <?php TemplateHelper::esc_html_e($out_of_stock ? 'Get an email when it is back in stock' : 'Get an alert when the price drops'); ?>
                <?php endif; ?>
            </div>
            <?php if ($product) : ?>
                <div class="cegg-pa-lead">
                    <?php if ($out_of_stock) : ?>
                        <?php echo \esc_html(sprintf(TemplateHelper::__('%s is out of stock right now.'), $product)); ?>
                    <?php elseif ($current > 0) : ?>
                        <?php echo wp_kses_post(sprintf(TemplateHelper::__('%1$s costs %2$s now.'), \esc_html($product), '<span class="cegg-pa-num">' . \esc_html(TemplateHelper::formatPriceCurrency($current, $currency)) . '</span>')); ?>
                        <?php if ($lowest) : ?>
                            <?php echo \esc_html(sprintf(TemplateHelper::__('Lowest price so far: %s'), TemplateHelper::formatPriceCurrency($lowest['price'], $currency))); ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <form class="cegg-price-alert-form" data-cegg-current="<?php echo \esc_attr($current); ?>">
        <input type="hidden" name="module_id" value="<?php echo \esc_attr($item['module_id']); ?>">
        <input type="hidden" name="unique_id" value="<?php echo \esc_attr($item['unique_id']); ?>">
        <input type="hidden" name="post_id" value="<?php echo \esc_attr(get_the_ID()); ?>">
        <input type="hidden" name="mode" value="<?php echo $out_of_stock ? 'back_in_stock' : 'any_drop'; ?>">
        <div style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden" aria-hidden="true">
            <input type="text" name="cegg_hp_7k2" value="" tabindex="-1" autocomplete="off">
        </div>

        <div class="cegg-pa-fields">
            <?php if (!$out_of_stock) : ?>
                <fieldset class="cegg-pa-steps">
                    <legend class="cegg-pa-sr"><?php TemplateHelper::esc_html_e('Alert me when the price drops'); ?></legend>
                    <div class="cegg-pa-grid">
                        <label class="cegg-pa-step">
                            <input class="cegg-pa-radio" type="radio" name="cegg_pa_choice" value="any_drop" data-cegg-choice="any_drop" checked>
                            <span class="cegg-pa-chip"><span class="cegg-pa-chip-main"><?php TemplateHelper::esc_html_e('Any drop'); ?></span></span>
                        </label>
                        <?php foreach ($steps as $percent => $target) : ?>
                            <label class="cegg-pa-step">
                                <input class="cegg-pa-radio" type="radio" name="cegg_pa_choice" value="<?php echo \esc_attr($percent); ?>" data-cegg-choice="percent" data-cegg-percent="<?php echo \esc_attr($percent); ?>" data-cegg-target="<?php echo \esc_attr($target); ?>">
                                <span class="cegg-pa-chip">
                                    <span class="cegg-pa-chip-pct">&minus;<?php echo \esc_html($percent); ?>%</span>
                                    <span class="cegg-pa-chip-main cegg-pa-num"><?php echo \esc_html(TemplateHelper::formatPriceCurrency($target, $currency)); ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                        <label class="cegg-pa-step">
                            <input class="cegg-pa-radio" type="radio" name="cegg_pa_choice" value="custom" data-cegg-choice="custom">
                            <span class="cegg-pa-chip"><span class="cegg-pa-chip-main"><?php TemplateHelper::esc_html_e('Custom'); ?></span></span>
                        </label>
                    </div>
                </fieldset>
            <?php endif; ?>

            <?php if (!$out_of_stock) : ?>
                <div class="cegg-pa-price input-group" hidden>
                    <?php if ($cur_position == 'left' || $cur_position == 'left_space') : ?>
                        <span class="input-group-text"><?php echo \esc_html(TemplateHelper::getCurrencySymbol($currency)); ?></span>
                    <?php endif; ?>
                    <input value="" type="number" class="form-control" name="price" id="cegg-price-<?php echo \esc_attr($item['unique_id']); ?>" placeholder="<?php TemplateHelper::esc_html_e('Desired Price'); ?>" aria-label="<?php TemplateHelper::esc_html_e('Desired Price'); ?>" step="any" min="0" inputmode="decimal">
                    <?php if ($cur_position == 'right' || $cur_position == 'right_space') : ?>
                        <span class="input-group-text"><?php echo \esc_html(TemplateHelper::getCurrencySymbol($currency)); ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="cegg-pa-row">
                <input value="<?php echo \esc_attr(TemplateHelper::getCurrentUserEmail()); ?>" type="email" class="form-control cegg-pa-email" name="email" id="<?php echo \esc_attr($email_id); ?>" placeholder="<?php TemplateHelper::esc_html_e('Your Email'); ?>" aria-label="<?php TemplateHelper::esc_html_e('Your Email'); ?>" autocomplete="email" required>
                <button class="btn btn-<?php echo \esc_attr($variant); ?> cegg-pa-submit" type="submit"><?php echo \esc_html($btn_text); ?></button>
            </div>

            <?php if ($privacy_url) : ?>
                <label class="cegg-pa-agree price-alert-agree-label">
                    <input type="checkbox" name="accepted" value="1" required>
                    <span><?php $privacy_link = '<a target="_blank" href="' . \esc_attr($privacy_url) . '">' . TemplateHelper::__('Privacy Policy') . '</a>'; ?><?php echo wp_kses_post(sprintf(TemplateHelper::__('I agree to the %s.'), $privacy_link)); ?></span>
                </label>
            <?php endif; ?>
        </div>

        <div class="spinner-border spinner-border-sm cegg-pa-spinner cegg-price-loading-image" role="status" style="display: none;">
            <span class="cegg-pa-sr">Loading...</span>
        </div>
        <div class="cegg-pa-done cegg-price-alert-result-succcess" role="status" style="display: none;"></div>
        <div class="cegg-pa-error cegg-price-alert-result-error" role="alert" style="display: none;"></div>
    </form>
</div>

<?php
if (!function_exists('cegg_price_alert_choices_js')):

    // Delegated, so a form added to the page later works too. A step fills the
    // price field; the server only hears about "any drop" through the mode.
    function cegg_price_alert_choices_js()
    {
?>
        <script>
            "use strict";
            (function() {
                document.addEventListener('change', function(event) {
                    var radio = event.target;
                    if (!radio.matches || !radio.matches('.cegg-price-alert-form .cegg-pa-radio'))
                        return;

                    var form = radio.closest('.cegg-price-alert-form');
                    var price = form.querySelector('input[name="price"]');
                    var box = form.querySelector('.cegg-pa-price');
                    var choice = radio.getAttribute('data-cegg-choice');
                    var custom = choice === 'custom';

                    form.querySelector('input[name="mode"]').value = choice === 'any_drop' ? 'any_drop' : '';
                    if (box)
                        box.hidden = !custom;
                    if (!price)
                        return;

                    price.required = custom;
                    if (choice === 'percent')
                        price.value = radio.getAttribute('data-cegg-target');
                    else if (!custom)
                        price.value = '';
                    if (custom)
                        price.focus();
                });
            })();
        </script>
<?php
    }
    cegg_price_alert_choices_js();
endif;

include __DIR__ . '/price_alert_script.php';
