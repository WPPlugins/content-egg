<?php
/*
 * Name: Verdict
 */

use ContentEgg\application\components\pricedrops\PriceDropView;
use ContentEgg\application\helpers\TemplateHelper;

defined('\ABSPATH') || exit;

$today = \current_time('Y-m-d');
?>
<div class="cegg-pd cegg-pd--verdict" <?php $this->colorMode(); ?>>
    <div class="cegg-pd-grid" style="--cegg-pd-cols: <?php echo (int) PriceDropView::columns($params); ?>">
        <?php foreach ($items as $i => $item): ?>
            <?php
            $pd = PriceDropView::fromItem($item);
            if (!$pd)
                continue;
            $this->setItem($item, $i);
            $cur = !empty($pd['currency']) ? $pd['currency'] : ($item['currencyCode'] ?? '');
            $bar = PriceDropView::bar($pd);
            ?>
            <article class="cegg-pd-card">
                <?php if ($this->isVisible('img')): ?>
                    <?php PriceDropView::openLink($pd, $item, $params, 'cegg-pd-card__media'); ?>
                    <?php TemplateHelper::displayImage($item, 300, 225, array('class' => 'cegg-pd-card__img')); ?>
                    <?php PriceDropView::closeLink($pd); ?>
                <?php endif; ?>

                <div class="cegg-pd-card__body">
                    <?php if ($this->isVisible('title')): ?>
                        <div class="cegg-pd-card__title cegg-text-truncate-2">
                            <?php PriceDropView::openLink($pd, $item, $params, 'cegg-pd-card__link'); ?><?php echo esc_html($item['title'] ?? ''); ?><?php PriceDropView::closeLink($pd); ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($pd['discount'] > 0): ?>
                        <div class="cegg-pd-verdict">
                            <div class="cegg-pd-verdict__title"><?php echo esc_html(PriceDropView::headline($pd)); ?></div>
                            <div class="cegg-pd-verdict__detail"><?php echo esc_html(sprintf(TemplateHelper::__('%1$d%% below the usual %2$s'), $pd['discount'], TemplateHelper::formatPriceCurrency($pd['usual'], $cur))); ?></div>
                            <?php if ($bar): ?>
                                <div class="cegg-pd-bar" aria-hidden="true">
                                    <?php foreach ($bar['zones'] as $z => $width): ?>
                                        <span class="cegg-pd-bar__zone<?php echo $z === 0 ? ' is-low' : ''; ?>" style="flex-basis:<?php echo esc_attr(round($width, 2)); ?>%"></span>
                                    <?php endforeach; ?>
                                    <i class="cegg-pd-bar__marker" style="left:<?php echo esc_attr(round($bar['marker'], 2)); ?>%"></i>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="cegg-pd-price">
                        <span class="cegg-pd-price__now"><?php echo esc_html(TemplateHelper::formatPriceCurrency($pd['price'], $cur)); ?></span>
                        <?php if ($pd['usual'] > 0 && $pd['discount'] > 0): ?>
                            <span class="cegg-pd-usual"><?php echo esc_html(sprintf(TemplateHelper::__('usually %s'), TemplateHelper::formatPriceCurrency($pd['usual'], $cur))); ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($pd['spark'])): ?>
                        <div class="cegg-pd-chart"><?php echo $pd['spark']; // phpcs:ignore -- inline SVG built from numbers 
                                                    ?></div>
                    <?php endif; ?>

                    <div class="cegg-pd-card__meta">
                        <?php if ($this->isVisible('merchant')): ?>
                            <?php TemplateHelper::merchant($item); ?>
                        <?php endif; ?>
                        <?php if ($pd['drop_date']): ?>
                            <span class="cegg-pd-ago"><?php echo esc_html(PriceDropView::ago($pd['drop_date'], $today)); ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if ($this->isVisible('button')): ?>
                        <div class="d-grid cegg-pd-card__cta"><?php TemplateHelper::button($item, PriceDropView::buttonParams($params), array('class' => 'cegg-pd-btn')); ?></div>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</div>
