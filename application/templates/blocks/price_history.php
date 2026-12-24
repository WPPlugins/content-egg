<?php
defined('\ABSPATH') || exit;

use ContentEgg\application\helpers\TemplateHelper;

$view = TemplateHelper::priceHistoryView($items, $params, 365);
if (!$view)
    return;

$svc = $view['svc'];
$verdict = $view['verdict'];
$default_period = $view['default_period'];
$facts = isset($view['facts'][$default_period]) ? $view['facts'][$default_period] : null;
$current_item = $svc['current_item'];
if ($current_item)
    $this->setItem($current_item);
$default_label = '';
foreach ($view['periods'] as $period)
{
    if ($period['days'] === $default_period)
        $default_label = $period['label'];
}
?>

<div class="cegg-ph" data-cegg-ph>

    <?php if ($verdict): ?>
        <div class="cegg-ph-verdict cegg-ph-verdict--<?php echo esc_attr($verdict['level']); ?>">
            <div class="cegg-ph-verdict-title"><?php echo esc_html($verdict['title']); ?></div>
            <div class="cegg-ph-verdict-detail"><?php echo esc_html($verdict['detail']); ?></div>

            <div class="cegg-ph-bar" role="img" aria-label="<?php echo esc_attr($verdict['title'] . '. ' . $verdict['detail']); ?>">
                <div class="cegg-ph-zones">
                    <?php foreach (array('low', 'typical', 'high') as $i => $zone): ?>
                        <span class="cegg-ph-zone cegg-ph-zone--<?php echo esc_attr($zone); ?><?php echo $verdict['level'] === $zone ? ' is-active' : ''; ?>" style="flex-basis:<?php echo esc_attr(round($verdict['bar']['zones'][$i], 2)); ?>%"></span>
                    <?php endforeach; ?>
                </div>
                <?php $marker = round($verdict['bar']['marker'], 2); ?>
                <span class="cegg-ph-marker<?php echo $marker < 12 ? ' is-start' : ($marker > 88 ? ' is-end' : ''); ?>" style="left:<?php echo esc_attr($marker); ?>%">
                    <span class="cegg-ph-marker-tip"><?php echo esc_html($view['current']['price']); ?></span>
                </span>
                <div class="cegg-ph-zone-labels" aria-hidden="true">
                    <?php foreach ($verdict['zone_labels'] as $i => $label): ?>
                        <span style="flex-basis:<?php echo esc_attr(round($verdict['bar']['zones'][$i], 2)); ?>%"><?php echo esc_html($label); ?></span>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if ($verdict['caption']): ?>
                <div class="cegg-ph-verdict-caption"><?php echo esc_html($verdict['caption']); ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="cegg-ph-chart">
        <?php if (count($view['periods']) > 1): ?>
            <div class="cegg-ph-tabs" role="group" aria-label="<?php TemplateHelper::esc_html_e('Price History'); ?>">
                <?php foreach ($view['periods'] as $period): ?>
                    <button type="button" class="cegg-ph-tab" data-ph-period="<?php echo esc_attr($period['days']); ?>" aria-pressed="<?php echo $period['days'] === $default_period ? 'true' : 'false'; ?>"><?php echo esc_html($period['label']); ?></button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="cegg-ph-canvas">
            <?php TemplateHelper::printPriceHistoryCanvas($view['payload']); ?>
        </div>

        <?php if ($view['legend']): ?>
            <?php $limit = $view['legend_limit']; $folded = count($view['legend']) - $limit; ?>
            <div class="cegg-ph-legend">
                <button type="button" class="cegg-ph-legend-item" data-ph-best aria-pressed="<?php echo $view['best_off'] ? 'false' : 'true'; ?>"><i class="cegg-ph-swatch"></i><?php echo esc_html($view['payload']['texts']['best']); ?></button>
                <?php foreach ($view['legend'] as $i => $label): ?>
                    <button type="button" class="cegg-ph-legend-item<?php echo $i >= $limit ? ' is-extra' : ''; ?>" data-ph-offer="<?php echo esc_attr($i); ?>" aria-pressed="<?php echo $i < $view['shop_lines_on'] ? 'true' : 'false'; ?>" <?php echo $i >= $limit ? 'hidden' : ''; ?>><i class="cegg-ph-swatch"></i><?php echo esc_html($label); ?></button>
                <?php endforeach; ?>
                <?php if ($folded > 0): ?>
                    <button type="button" class="cegg-ph-legend-more" data-ph-more aria-expanded="false" data-more="<?php echo esc_attr(sprintf(TemplateHelper::__('+%d more'), $folded)); ?>" data-less="<?php echo esc_attr(TemplateHelper::__('Show less')); ?>"><?php echo esc_html(sprintf(TemplateHelper::__('+%d more'), $folded)); ?></button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($view['facts'] !== array() || !$verdict): ?>
        <div class="cegg-ph-facts">
            <?php if ($facts && $default_label): ?>
                <span class="cegg-ph-facts-period" data-ph-period-label><?php echo esc_html($default_label); ?></span>
            <?php endif; ?>
            <?php if ($facts): ?>
                <?php foreach (array('highest' => 'Highest Price', 'lowest' => 'Lowest Price') as $key => $label): ?>
                    <div class="cegg-ph-fact" data-ph-fact="<?php echo esc_attr($key); ?>">
                        <div class="cegg-ph-fact-label">
                            <?php if ($key === 'highest'): ?>
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M1 8a7 7 0 1 0 14 0A7 7 0 0 0 1 8m15 0A8 8 0 1 1 0 8a8 8 0 0 1 16 0M5.854 10.803a.5.5 0 1 1-.708-.707L9.243 6H6.475a.5.5 0 1 1 0-1h3.975a.5.5 0 0 1 .5.5v3.975a.5.5 0 1 1-1 0V6.707z" /></svg>
                            <?php else: ?>
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M1 8a7 7 0 1 0 14 0A7 7 0 0 0 1 8m15 0A8 8 0 1 1 0 8a8 8 0 0 1 16 0M5.854 5.146a.5.5 0 1 0-.708.708L9.243 9.95H6.475a.5.5 0 1 0 0 1h3.975a.5.5 0 0 0 .5-.5V6.475a.5.5 0 1 0-1 0v2.768z" /></svg>
                            <?php endif; ?>
                            <?php TemplateHelper::esc_html_e($label); ?>
                        </div>
                        <?php $f = $facts[$key]; ?>
                        <div class="cegg-ph-fact-price" data-ph-price><?php echo $f ? esc_html($f['price']) : '&ndash;'; ?></div>
                        <div class="cegg-ph-fact-meta">
                            <span data-ph-shop><?php echo $f && $f['shop'] ? esc_html($f['shop']) : ''; ?></span>
                            <span data-ph-date><?php echo $f ? esc_html($f['date']) : ''; ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <div class="cegg-ph-fact cegg-ph-fact--current" data-ph-fact="current">
                <div class="cegg-ph-fact-label">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14m0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16" /><path d="m10.97 4.97-.02.022-3.473 4.425-2.093-2.094a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-1.071-1.05" /></svg>
                    <?php TemplateHelper::esc_html_e('Current Price'); ?>
                </div>
                <?php if ($view['current']['out']): ?>
                    <div class="cegg-ph-fact-price"><?php echo esc_html($view['payload']['texts']['oos']); ?></div>
                <?php else: ?>
                    <div class="cegg-ph-fact-price"><?php echo esc_html($view['current']['price']); ?></div>
                    <?php if ($current_item): ?>
                        <div class="cegg-ph-fact-meta">
                            <?php TemplateHelper::openATag($current_item, $params, array('class' => 'cegg-ph-shop-link')); ?>
                            <?php TemplateHelper::merchant($current_item); ?>
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M1 8a.5.5 0 0 1 .5-.5h11.793l-3.147-3.146a.5.5 0 0 1 .708-.708l4 4a.5.5 0 0 1 0 .708l-4 4a.5.5 0 0 1-.708-.708L13.293 8.5H1.5A.5.5 0 0 1 1 8" /></svg>
                            <?php TemplateHelper::closeATag(); ?>
                            <span><?php echo esc_html(TemplateHelper::formatDate($current_item['last_update'])); ?></span>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="cegg-ph-foot">
        <?php if ($this->isVisible('disclaimer')): ?>
            <small class="cegg-ph-disclaimer cegg-block-disclaimer"><?php TemplateHelper::disclaimer(); ?></small>
        <?php endif; ?>
        <small class="cegg-ph-since cegg-price-disclaimer"><?php echo esc_html(sprintf(TemplateHelper::__('Since %s'), $view['since'])); ?></small>
    </div>

</div>
