<?php
/*
 * Name: Chart
 */

use ContentEgg\application\components\pricedrops\PriceDropView;
use ContentEgg\application\helpers\TemplateHelper;

defined('\ABSPATH') || exit;

$today = \current_time('Y-m-d');
?>
<div class="cegg-pd cegg-pd--chart" <?php $this->colorMode(); ?>>
    <div class="cegg-pd-grid" style="--cegg-pd-cols: <?php echo (int) PriceDropView::columns($params); ?>">
        <?php foreach ($items as $i => $item): ?>
            <?php
            $pd = PriceDropView::fromItem($item);
            if (!$pd)
                continue;
            $this->setItem($item, $i);
            $cur = !empty($pd['currency']) ? $pd['currency'] : ($item['currencyCode'] ?? '');
            ?>
            <article class="cegg-pd-card">
                <div class="cegg-pd-card__top">
                    <?php if ($this->isVisible('img')): ?>
                        <?php PriceDropView::openLink($pd, $item, $params, 'cegg-pd-card__thumb'); ?>
                        <?php TemplateHelper::displayImage($item, 128, 128, array('class' => 'cegg-pd-card__img')); ?>
                        <?php PriceDropView::closeLink($pd); ?>
                    <?php endif; ?>
                    <div class="cegg-pd-card__heading">
                        <?php if ($this->isVisible('title')): ?>
                            <div class="cegg-pd-card__title cegg-text-truncate-2">
                                <?php PriceDropView::openLink($pd, $item, $params, 'cegg-pd-card__link'); ?><?php echo esc_html($item['title'] ?? ''); ?><?php PriceDropView::closeLink($pd); ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($this->isVisible('merchant')): ?>
                            <div class="cegg-pd-card__store"><?php TemplateHelper::merchant($item); ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($pd['spark'])): ?>
                    <div class="cegg-pd-chart cegg-pd-chart--tall">
                        <?php if ($pd['usual'] > 0): ?>
                            <span class="cegg-pd-chart__tag"><?php echo esc_html(sprintf(TemplateHelper::__('usually %s'), TemplateHelper::formatPriceCurrency($pd['usual'], $cur))); ?></span>
                        <?php endif; ?>
                        <?php echo $pd['spark']; // phpcs:ignore -- inline SVG built from numbers 
                        ?>
                    </div>
                <?php endif; ?>

                <div class="cegg-pd-price">
                    <span class="cegg-pd-price__now"><?php echo esc_html(TemplateHelper::formatPriceCurrency($pd['price'], $cur)); ?></span>
                    <?php if ($pd['discount'] > 0): ?>
                        <span class="cegg-pd-price__off">&minus;<?php echo esc_html(TemplateHelper::formatPriceCurrency($pd['saving'], $cur)); ?> (&minus;<?php echo (int) $pd['discount']; ?>%)</span>
                    <?php endif; ?>
                    <?php if (!empty($pd['lowest_90'])): ?>
                        <span class="cegg-pd-low cegg-pd-low--inline"><?php TemplateHelper::esc_html_e('Lowest in 90 days'); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($pd['drop_date']): ?>
                    <div class="cegg-pd-ago"><?php echo esc_html(PriceDropView::ago($pd['drop_date'], $today)); ?></div>
                <?php endif; ?>
                <?php if ($this->isVisible('button')): ?>
                    <div class="d-grid cegg-pd-card__cta"><?php TemplateHelper::button($item, PriceDropView::buttonParams($params), array('class' => 'cegg-pd-btn')); ?></div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</div>
