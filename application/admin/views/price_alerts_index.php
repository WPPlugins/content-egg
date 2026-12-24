<?php

defined('\ABSPATH') || exit;

use ContentEgg\application\admin\PriceAlertsController;
use ContentEgg\application\admin\PriceAlertsTable;
use ContentEgg\application\helpers\TemplateHelper;

$dash = '&mdash;';

?>
<div class="wrap">
    <h1 class="wp-heading-inline"><?php \esc_html_e('Price Alerts', 'content-egg'); ?></h1>
    <hr class="wp-header-end">

    <?php if (empty($ready)): ?>
        <p><?php \esc_html_e('Reload this page to finish the Price Alerts update.', 'content-egg'); ?></p>
    <?php else: ?>

    <h2 class="nav-tab-wrapper">
        <a href="<?php echo \esc_url(PriceAlertsController::tabUrl('overview')); ?>"
           class="nav-tab<?php echo $tab === 'overview' ? ' nav-tab-active' : ''; ?>"><?php \esc_html_e('Overview', 'content-egg'); ?></a>
        <a href="<?php echo \esc_url(PriceAlertsController::tabUrl('subscribers')); ?>"
           class="nav-tab<?php echo $tab === 'subscribers' ? ' nav-tab-active' : ''; ?>"><?php \esc_html_e('Subscribers', 'content-egg'); ?></a>
    </h2>

    <?php if ($tab === 'subscribers'): ?>

        <?php if ($message): ?>
            <div class="notice notice-success is-dismissible"><p><?php echo \esc_html($message); ?></p></div>
        <?php endif; ?>

        <p>
            <a href="<?php echo \esc_url($export_all); ?>"><?php \esc_html_e('Export all (CSV)', 'content-egg'); ?></a> &middot;
            <a href="<?php echo \esc_url($export_active); ?>"><?php \esc_html_e('Export active (CSV)', 'content-egg'); ?></a>
        </p>

        <style>
            /* The list table is fixed-layout: every column gets its share, or the product is squeezed. */
            #cegg-price-alerts-table .column-email { width: 17%; }
            #cegg-price-alerts-table .column-product { width: 22%; }
            #cegg-price-alerts-table .column-type { width: 8%; }
            #cegg-price-alerts-table .column-target { width: 7%; }
            #cegg-price-alerts-table .column-start_price { width: 8%; }
            #cegg-price-alerts-table .column-status { width: 12%; }
            #cegg-price-alerts-table .column-created { width: 10%; }
            #cegg-price-alerts-table .column-result { width: 12%; }
            #cegg-price-alerts-table .column-email strong { overflow-wrap: anywhere; }
            #cegg-price-alerts-table .column-target,
            #cegg-price-alerts-table .column-start_price { font-variant-numeric: tabular-nums; }
            .cegg-pa-status { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; line-height: 1.8; white-space: nowrap; background: #f0f0f1; color: #50575e; }
            .cegg-pa-status-active { background: #e7f5ec; color: #1a7f45; }
            .cegg-pa-status-pending { background: #fcf3dc; color: #8a5a00; }
            .cegg-pa-status-queued { background: #e8f0fe; color: #1a56c4; }
            .cegg-pa-status-failed { background: #fcebea; color: #b32d2e; }
        </style>

        <form id="cegg-price-alerts-table" method="get">
            <input type="hidden" name="page" value="<?php echo \esc_attr(PriceAlertsController::slug); ?>" />
            <input type="hidden" name="tab" value="subscribers" />
            <?php if ($status = PriceAlertsTable::filters()['status']): ?>
                <input type="hidden" name="status" value="<?php echo \esc_attr($status); ?>" />
            <?php endif; ?>
            <?php $table->views(); ?>
            <?php $table->search_box(__('Search email', 'content-egg'), 'cegg-price-alert-search'); ?>
            <?php $table->display(); ?>
        </form>

    <?php else: ?>

        <style>
            .cegg5-container .card {
                margin-top: 0;
                padding: 0;
                min-width: auto;
                max-width: none;
                border: var(--bs-card-border-width, 1px) solid var(--bs-card-border-color, rgba(0, 0, 0, .125));
                border-radius: var(--bs-card-border-radius, .375rem);
                background-color: var(--bs-card-bg, #fff);
                box-shadow: var(--bs-card-box-shadow, 0 0 #0000);
            }

            .cegg5-container .card-header {
                padding: var(--bs-card-cap-padding-y, .5rem) var(--bs-card-cap-padding-x, 1rem);
                margin-bottom: 0;
                background-color: var(--bs-card-cap-bg, rgba(0, 0, 0, .03));
                border-bottom: var(--bs-card-border-width, 1px) solid var(--bs-card-border-color, rgba(0, 0, 0, .125));
            }

            .cegg5-container .card-body {
                padding: var(--bs-card-spacer-y, 1rem) var(--bs-card-spacer-x, 1rem);
            }
        </style>

        <?php
        $s = $summary;
        $number = function ($value) use ($dash)
        {
            return $value === null ? $dash : \esc_html(\number_format_i18n($value));
        };
        $percent = function ($value) use ($dash)
        {
            return $value === null ? $dash : \esc_html(\number_format_i18n($value, 1)) . '%';
        };
        ?>

        <div class="cegg5-container">

            <div class="btn-group btn-group-sm mt-3 mb-3" role="group">
                <?php foreach ($ranges as $r): ?>
                    <a class="btn btn-outline-secondary<?php echo $r === $days ? ' active' : ''; ?>"
                       href="<?php echo \esc_url(\add_query_arg('range', $r, PriceAlertsController::tabUrl('overview'))); ?>">
                        <?php echo \esc_html(sprintf(_n('%s day', '%s days', $r, 'content-egg'), \number_format_i18n($r))); ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100"><div class="card-body py-3">
                        <div class="text-muted small"><?php \esc_html_e('Active', 'content-egg'); ?></div>
                        <div class="h4 mb-0"><?php echo $number($s['active']); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
                    </div></div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100"><div class="card-body py-3">
                        <div class="text-muted small"><?php \esc_html_e('Awaiting confirmation', 'content-egg'); ?></div>
                        <div class="h4 mb-0"><?php echo $number($s['pending']); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
                    </div></div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100"><div class="card-body py-3">
                        <div class="text-muted small"><?php \esc_html_e('Sent', 'content-egg'); ?></div>
                        <div class="h4 mb-0"><?php echo $number($s['sent']); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
                    </div></div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100"><div class="card-body py-3">
                        <div class="text-muted small"><?php \esc_html_e('Failed', 'content-egg'); ?></div>
                        <div class="h4 mb-0"><?php echo $number($s['failed']); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
                    </div></div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100"><div class="card-body py-3">
                        <div class="text-muted small"><?php \esc_html_e('Confirmation rate', 'content-egg'); ?></div>
                        <div class="h4 mb-0"><?php echo $percent($s['confirmation_rate']); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
                    </div></div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100"><div class="card-body py-3">
                        <div class="text-muted small"><?php \esc_html_e('Clicks', 'content-egg'); ?></div>
                        <div class="h4 mb-0"><?php echo $number($s['clicks']); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
                    </div></div>
                </div>
            </div>

            <?php if ($stuck > 0): ?>
                <p class="text-muted small">
                    <?php echo \esc_html(sprintf(
                        /* translators: %s = number of alerts */
                        _n('%s alert has been queued for over 24 hours.', '%s alerts have been queued for over 24 hours.', $stuck, 'content-egg'),
                        \number_format_i18n($stuck)
                    )); ?>
                </p>
            <?php endif; ?>

            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><?php \esc_html_e('Sign-ups and sent', 'content-egg'); ?></span>
                    <span class="small text-muted">
                        <?php foreach ($chart['labels'] as $i => $label): ?>
                            <span class="ms-3"><span style="display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:6px;vertical-align:-1px;background:<?php echo \esc_attr($chart['lineColors'][$i]); ?>"></span><?php echo \esc_html($label); ?></span>
                        <?php endforeach; ?>
                    </span>
                </div>
                <div class="card-body">
                    <?php TemplateHelper::viewMorrisChart('cegg-price-alerts-chart', $chart, array('style' => 'height: 280px;')); ?>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header"><?php \esc_html_e('Top watched products', 'content-egg'); ?></div>
                <div class="card-body p-0 m-2 mb-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-sm mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th scope="col"><?php \esc_html_e('Product', 'content-egg'); ?></th>
                                    <th scope="col"><?php \esc_html_e('Post', 'content-egg'); ?></th>
                                    <th scope="col" class="text-end"><?php \esc_html_e('Watchers', 'content-egg'); ?></th>
                                    <th scope="col" class="text-end"><?php \esc_html_e('Current price', 'content-egg'); ?></th>
                                    <th scope="col" class="text-end"><?php \esc_html_e('Median target', 'content-egg'); ?></th>
                                    <th scope="col" class="text-end"><?php \esc_html_e('Gap to target', 'content-egg'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($top): ?>
                                    <?php foreach ($top as $row): ?>
                                        <?php
                                        $post_url = $row['post_id'] ? \get_permalink($row['post_id']) : '';
                                        $post_title = $row['post_id'] ? trim((string) \get_the_title($row['post_id'])) : '';
                                        ?>
                                        <tr>
                                            <td title="<?php echo \esc_attr($row['title']); ?>"><?php echo \esc_html(\ContentEgg\application\helpers\TextHelper::truncate($row['title'], 70)); ?></td>
                                            <td>
                                                <?php if ($post_url): ?>
                                                    <a href="<?php echo \esc_url($post_url); ?>"><?php echo \esc_html($post_title !== '' ? $post_title : '#' . $row['post_id']); ?></a>
                                                <?php else: ?>
                                                    <?php echo $dash; // phpcs:ignore WordPress.Security.EscapeOutput ?>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                                <?php if ($row['post_id']): ?>
                                                    <a href="<?php echo \esc_url(\add_query_arg('post_id', (int) $row['post_id'], PriceAlertsController::tabUrl('subscribers'))); ?>"><?php echo \esc_html(\number_format_i18n($row['watchers'])); ?></a>
                                                <?php else: ?>
                                                    <?php echo \esc_html(\number_format_i18n($row['watchers'])); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end"><?php echo $row['price'] === null ? $dash : \esc_html(PriceAlertsController::money($row['price'], $row['currency'])); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
                                            <td class="text-end"><?php echo $row['median_target'] === null ? $dash : \esc_html(PriceAlertsController::money($row['median_target'], $row['currency'])); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
                                            <td class="text-end"><?php echo $row['gap'] === null ? $dash : \esc_html(PriceAlertsController::money($row['gap'], $row['currency'])); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-muted small py-3 text-center"><?php \esc_html_e('No active alerts yet.', 'content-egg'); ?></td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>

    <?php endif; ?>

    <?php endif; ?>
</div>
