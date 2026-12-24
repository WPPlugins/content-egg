<?php
/*
 * Name: List
 */

use ContentEgg\application\components\pricedrops\PriceDropView;
use ContentEgg\application\helpers\TemplateHelper;

defined('\ABSPATH') || exit;
?>
<div class="cegg-pd cegg-pd--list" <?php $this->colorMode(); ?>>
    <?php foreach ($items as $i => $item): ?>
        <?php
        $pd = PriceDropView::fromItem($item);
        if (!$pd)
            continue;
        $this->setItem($item, $i);
        $cur = !empty($pd['currency']) ? $pd['currency'] : ($item['currencyCode'] ?? '');
        ?>
        <?php $has_img = $this->isVisible('img'); ?>
        <div class="cegg-pd-row<?php echo $has_img ? '' : ' cegg-pd-row--bare'; ?>">
            <?php if ($has_img): ?>
                <?php PriceDropView::openLink($pd, $item, $params, 'cegg-pd-row__thumb'); ?>
                <?php TemplateHelper::displayImage($item, 112, 112, array('class' => 'cegg-pd-row__img')); ?>
                <?php PriceDropView::closeLink($pd); ?>
            <?php endif; ?>
            <div class="cegg-pd-row__body">
                <?php if ($this->isVisible('title')): ?>
                    <div class="cegg-pd-card__title cegg-text-truncate-2">
                        <?php PriceDropView::openLink($pd, $item, $params, 'cegg-pd-card__link'); ?><?php echo esc_html($item['title'] ?? ''); ?><?php PriceDropView::closeLink($pd); ?>
                    </div>
                <?php endif; ?>
                <?php PriceDropView::renderDeal($pd, $cur, true); ?>
                <?php if (!empty($pd['spark'])): ?>
                    <div class="cegg-pd-chart cegg-pd-chart--tiny"><?php echo $pd['spark']; // phpcs:ignore -- inline SVG built from numbers 
                                                                    ?></div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
