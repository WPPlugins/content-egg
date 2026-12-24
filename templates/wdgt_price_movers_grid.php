<?php
/*
 * Name: Grid
 */

use ContentEgg\application\components\pricedrops\PriceDropView;
use ContentEgg\application\helpers\TemplateHelper;

defined('\ABSPATH') || exit;

$today = \current_time('Y-m-d');
?>
<div class="cegg-pd cegg-pd--grid" <?php $this->colorMode(); ?>>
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
                <?php
                // The percent off is shown big next to the price; the picture keeps the 90-day badge.
                $badges = function () use ($pd) {
                    if (!empty($pd['lowest_90']))
                        echo '<span class="cegg-pd-low">' . esc_html(TemplateHelper::__('Lowest in 90 days')) . '</span>';
                };
                $has_img = $this->isVisible('img');
                ?>
                <?php if ($has_img): ?>
                    <?php PriceDropView::openLink($pd, $item, $params, 'cegg-pd-card__media'); ?>
                    <?php $badges(); ?>
                    <?php TemplateHelper::displayImage($item, 300, 300, array('class' => 'cegg-pd-card__img')); ?>
                    <?php PriceDropView::closeLink($pd); ?>
                <?php endif; ?>

                <div class="cegg-pd-card__body">
                    <?php if (!$has_img): ?>
                        <div class="cegg-pd-card__badges"><?php $badges(); ?></div>
                    <?php endif; ?>
                    <?php if ($this->isVisible('merchant')): ?>
                        <div class="cegg-pd-card__store"><?php TemplateHelper::merchant($item); ?></div>
                    <?php endif; ?>

                    <?php if ($this->isVisible('title')): ?>
                        <div class="cegg-pd-card__title cegg-text-truncate-2">
                            <?php PriceDropView::openLink($pd, $item, $params, 'cegg-pd-card__link'); ?><?php echo esc_html($item['title'] ?? ''); ?><?php PriceDropView::closeLink($pd); ?>
                        </div>
                    <?php endif; ?>

                    <?php PriceDropView::renderDeal($pd, $cur); ?>

                    <?php if (!empty($pd['spark'])): ?>
                        <div class="cegg-pd-chart"><?php echo $pd['spark']; // phpcs:ignore -- inline SVG built from numbers 
                                                    ?></div>
                    <?php endif; ?>

                    <div class="cegg-pd-card__foot">
                        <?php if ($pd['drop_date']): ?>
                            <span class="cegg-pd-ago"><?php echo esc_html(PriceDropView::ago($pd['drop_date'], $today)); ?></span>
                        <?php endif; ?>
                        <?php if ($this->isVisible('button')): ?>
                            <div class="d-grid"><?php TemplateHelper::button($item, PriceDropView::buttonParams($params), array('class' => 'cegg-pd-btn')); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</div>
