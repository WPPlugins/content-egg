<?php

defined('\ABSPATH') || exit;

use ContentEgg\application\admin\PriceHistoryController;
use ContentEgg\application\helpers\TemplateHelper;
use ContentEgg\application\models\PriceHistoryModel;

?>
<div class="wrap">
    <h1 class="wp-heading-inline"><?php \esc_html_e('Price History', 'content-egg'); ?></h1>
    <?php if (!empty($view) && $view === 'item'): ?>
        <a href="<?php echo \esc_url(\admin_url('admin.php?page=' . PriceHistoryController::slug)); ?>" class="page-title-action"><?php \esc_html_e('All products', 'content-egg'); ?></a>
    <?php endif; ?>
    <hr class="wp-header-end">

    <?php if (!empty($notice)): ?>
        <div class="notice notice-<?php echo $notice['ok'] ? 'success' : 'error'; ?> is-dismissible"><p><?php echo \esc_html($notice['message']); ?></p></div>
    <?php endif; ?>

    <?php if (empty($ready)): ?>
        <p><?php \esc_html_e('The price history is being moved to a new table in the background. This page is available when that is done, usually within minutes.', 'content-egg'); ?></p>
    <?php elseif ($view === 'list'): ?>

        <?php if (!empty($modules)):
            $module_name = function (string $id): string {
                $mm = \ContentEgg\application\components\ModuleManager::getInstance();

                return $mm->moduleExists($id) ? (string) $mm->getModuleNameById($id) : $id;
            };
            // Rows for modules with stored data or tracking off; the rest can be turned off from the list below.
            $listed = array_filter($modules, function ($m) {
                return $m['points'] || $m['alerts'] || $m['drops'] || !$m['tracked'];
            });
            $others = array_diff_key($modules, $listed);
            $off = array_map($module_name, array_map('strval', array_keys(array_filter($modules, function ($m) {
                return !$m['tracked'];
            }))));
            // Closed by default; open again right after one of its own actions.
            $open = !empty($_GET['phm']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        ?>
            <details class="cegg-phm"<?php echo $open ? ' open' : ''; ?> style="max-width:60em;margin:16px 0">
            <summary style="cursor:pointer">
                <h2 style="display:inline-block;margin:0"><?php \esc_html_e('Modules', 'content-egg'); ?></h2>
                <span class="description">
                    &nbsp;<?php echo $off
                        ? \esc_html(sprintf(__('Price tracking is off for: %s', 'content-egg'), implode(', ', $off)))
                        : \esc_html__('Turn price tracking off for a module or delete its stored data', 'content-egg'); ?>
                </span>
            </summary>
            <table class="widefat striped" style="max-width:60em">
                <thead>
                    <tr>
                        <th><?php \esc_html_e('Module', 'content-egg'); ?></th>
                        <th class="num"><?php \esc_html_e('Products', 'content-egg'); ?></th>
                        <th class="num"><?php \esc_html_e('Price points', 'content-egg'); ?></th>
                        <th class="num"><?php \esc_html_e('Alerts', 'content-egg'); ?></th>
                        <th class="num"><?php \esc_html_e('Price drops', 'content-egg'); ?></th>
                        <th><?php \esc_html_e('Price tracking', 'content-egg'); ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($listed as $module_id => $m):
                        $module_id = (string) $module_id;
                        $name = $module_name($module_id);
                        $has_data = $m['points'] || $m['alerts'] || $m['drops'];
                        $toggle = $m['tracked'] ? 'untrack' : 'track';
                    ?>
                        <tr>
                            <td>
                                <strong><?php echo \esc_html($name); ?></strong>
                                <?php if ($name !== $module_id): ?><br><code><?php echo \esc_html($module_id); ?></code><?php endif; ?>
                            </td>
                            <td class="num"><?php echo \esc_html(\number_format_i18n($m['products'])); ?></td>
                            <td class="num"><?php echo \esc_html(\number_format_i18n($m['points'])); ?></td>
                            <td class="num"><?php echo \esc_html(\number_format_i18n($m['alerts'])); ?></td>
                            <td class="num"><?php echo \esc_html(\number_format_i18n($m['drops'])); ?></td>
                            <td>
                                <form method="post" style="display:inline">
                                    <?php \wp_nonce_field(PriceHistoryController::moduleNonceAction($toggle, $module_id)); ?>
                                    <input type="hidden" name="cegg_phm" value="<?php echo \esc_attr($toggle); ?>">
                                    <input type="hidden" name="module" value="<?php echo \esc_attr($module_id); ?>">
                                    <?php echo $m['tracked'] ? \esc_html__('On', 'content-egg') : '<strong>' . \esc_html__('Off', 'content-egg') . '</strong>'; ?>
                                    &middot;
                                    <button type="submit" class="button-link"><?php echo $m['tracked'] ? \esc_html__('Turn off', 'content-egg') : \esc_html__('Turn on', 'content-egg'); ?></button>
                                </form>
                            </td>
                            <td>
                                <?php if ($has_data):
                                    $confirm = sprintf(
                                        /* translators: 1: module name, 2: price points, 3: alerts, 4: price drops */
                                        __('Delete everything stored for %1$s: %2$s price points, %3$s alerts and %4$s price drops? This cannot be undone.', 'content-egg'),
                                        $name,
                                        \number_format_i18n($m['points']),
                                        \number_format_i18n($m['alerts']),
                                        \number_format_i18n($m['drops'])
                                    );
                                ?>
                                    <form method="post" style="display:inline" onsubmit="return confirm(<?php echo \esc_attr(\wp_json_encode($confirm)); ?>);">
                                        <?php \wp_nonce_field(PriceHistoryController::moduleNonceAction('purge', $module_id)); ?>
                                        <input type="hidden" name="cegg_phm" value="purge">
                                        <input type="hidden" name="module" value="<?php echo \esc_attr($module_id); ?>">
                                        <button type="submit" class="button-link button-link-delete"><?php \esc_html_e('Delete data', 'content-egg'); ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$listed): ?>
                        <tr><td colspan="7"><?php \esc_html_e('No module has stored price data yet.', 'content-egg'); ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
            <?php if ($others): ?>
                <form method="post" style="margin:8px 0">
                    <?php \wp_nonce_field(PriceHistoryController::moduleNonceAction('untrack', '*')); ?>
                    <input type="hidden" name="cegg_phm" value="untrack">
                    <input type="hidden" name="pick" value="1">
                    <label for="cegg-phm-pick"><?php \esc_html_e('Turn off price tracking for another module:', 'content-egg'); ?></label>
                    <select name="module" id="cegg-phm-pick">
                        <?php foreach (array_keys($others) as $module_id): ?>
                            <option value="<?php echo \esc_attr((string) $module_id); ?>"><?php echo \esc_html($module_name((string) $module_id)); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="button"><?php \esc_html_e('Turn off', 'content-egg'); ?></button>
                </form>
            <?php endif; ?>
            <p class="description" style="max-width:60em">
                <?php \esc_html_e('Some affiliate programs, such as Amazon Associates, do not allow price history or price alerts for their products.', 'content-egg'); ?>
                <a href="<?php echo \esc_url('https://ce-docs.keywordrush.com/updating-products/price-history#amazon-and-other-programs-that-forbid-price-tracking'); ?>" target="_blank"><?php \esc_html_e('Learn more', 'content-egg'); ?></a>
            </p>
            </details>
        <?php endif; ?>

        <p class="description" style="max-width:60em"><?php \esc_html_e('Every product with a stored price history. Open one to see its points, hide a wrong price, or clear its history.', 'content-egg'); ?></p>
        <form method="get">
            <input type="hidden" name="page" value="<?php echo \esc_attr(PriceHistoryController::slug); ?>">
            <?php $table->search_box(__('Search products', 'content-egg'), 'cegg-ph'); ?>
            <?php $table->display(); ?>
        </form>

    <?php else: ?>
        <?php
        $title = $product && trim((string) $product['title']) !== '' ? $product['title'] : $item['unique_id'];
        $nonce_note = '';
        ?>
        <style>
            .cegg-ph-admin-head { display: flex; gap: 16px; align-items: center; margin: 12px 0 16px; }
            .cegg-ph-admin-head img { width: 64px; height: 64px; object-fit: contain; background: #fff; border: 1px solid #dcdcde; border-radius: 6px; }
            .cegg-ph-admin-head h2 { margin: 0 0 4px; font-size: 1.15rem; }
            .cegg-ph-admin-chart { max-width: 1100px; padding: 12px 16px; background: #fff; border: 1px solid #dcdcde; border-radius: 6px; }
            .cegg-ph-admin-table { max-width: 1100px; margin-top: 16px; }
            .cegg-ph-admin-table td, .cegg-ph-admin-table th { vertical-align: middle; }
            .cegg-ph-admin-table .price { font-variant-numeric: tabular-nums; font-weight: 600; }
            .cegg-ph-admin-table .state-auto { color: #b32d2e; }
            .cegg-ph-admin-table .state-owner { color: #787c82; }
            .cegg-ph-admin-table tr.is-hidden td:not(.actions) { opacity: .7; }
            .cegg-ph-admin-legend { margin: 8px 0 0; color: #50575e; font-size: 12px; }
        </style>

        <div class="cegg-ph-admin-head">
            <?php if ($product && !empty($product['img'])): ?>
                <img src="<?php echo \esc_url($product['img']); ?>" alt="">
            <?php endif; ?>
            <div>
                <h2><?php echo \esc_html($title); ?></h2>
                <div class="description">
                    <?php echo \esc_html($product ? ($product['domain'] ?: $item['module_id']) : $item['module_id']); ?>
                    <?php if ($product): ?>
                        &middot; <a href="<?php echo \esc_url(\get_edit_post_link($product['post_id'])); ?>"><?php echo \esc_html(sprintf(__('Post ID: %d', 'content-egg'), $product['post_id'])); ?></a>
                    <?php endif; ?>
                </div>
                <p style="margin:8px 0 0">
                    <a class="button" href="<?php echo \esc_url($export_url); ?>"><?php \esc_html_e('Export CSV', 'content-egg'); ?></a>
                    <a class="button button-link-delete" href="<?php echo \esc_url($clear_url); ?>" onclick="return confirm(<?php echo \esc_attr(wp_json_encode(__('Delete the whole price history of this product? This cannot be undone.', 'content-egg'))); ?>);"><?php \esc_html_e('Clear history', 'content-egg'); ?></a>
                </p>
            </div>
        </div>

        <div class="cegg-ph-admin-chart">
            <?php if ($points): ?>
                <canvas id="cegg-ph-admin-chart" height="90" data-ph-admin="<?php echo \esc_attr(wp_json_encode($chart, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)); ?>"></canvas>
                <p class="cegg-ph-admin-legend"><?php \esc_html_e('Filled points count. A red ring is a point the plugin hid as a one-update spike; a grey ring is one you hid; a square is an out-of-stock point.', 'content-egg'); ?></p>
            <?php else: ?>
                <p><?php \esc_html_e('No points are stored for this product.', 'content-egg'); ?></p>
            <?php endif; ?>
        </div>

        <?php if ($points): ?>
            <table class="widefat striped cegg-ph-admin-table">
                <thead>
                    <tr>
                        <th><?php \esc_html_e('Date', 'content-egg'); ?></th>
                        <th><?php \esc_html_e('Price', 'content-egg'); ?></th>
                        <th><?php \esc_html_e('Stock', 'content-egg'); ?></th>
                        <th><?php \esc_html_e('Status', 'content-egg'); ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($points as $p): ?>
                        <?php
                        $hidden = !$p['visible'];
                        $state_class = $p['visibility'] === PriceHistoryModel::VIS_AUTO_HIDDEN ? 'state-auto' : ($p['visibility'] === PriceHistoryModel::VIS_OWNER_HIDDEN ? 'state-owner' : '');
                        $state_text = array(
                            PriceHistoryModel::VIS_SHOWN => __('Shown', 'content-egg'),
                            PriceHistoryModel::VIS_AUTO_HIDDEN => __('Hidden (automatic)', 'content-egg'),
                            PriceHistoryModel::VIS_OWNER_HIDDEN => __('Hidden (by you)', 'content-egg'),
                            PriceHistoryModel::VIS_OWNER_KEPT => __('Shown (kept by you)', 'content-egg'),
                        );
                        ?>
                        <tr class="<?php echo $hidden ? 'is-hidden' : ''; ?>">
                            <td><?php echo \esc_html(TemplateHelper::formatDatetime($p['date'])); ?></td>
                            <td class="price"><?php echo \esc_html(TemplateHelper::formatPriceCurrency($p['price'], $p['currency'] ?: ($product['currency_code'] ?? ''))); ?></td>
                            <td><?php echo $p['in_stock'] ? \esc_html__('In stock', 'content-egg') : \esc_html__('Out of stock', 'content-egg'); ?></td>
                            <td class="<?php echo \esc_attr($state_class); ?>"><?php echo \esc_html($state_text[$p['visibility']] ?? ''); ?></td>
                            <td class="actions">
                                <?php if ($hidden): ?>
                                    <a href="<?php echo \esc_url(PriceHistoryController::actionUrl('restore', $item, $p['id'])); ?>"><?php \esc_html_e('Restore', 'content-egg'); ?></a>
                                <?php else: ?>
                                    <a href="<?php echo \esc_url(PriceHistoryController::actionUrl('hide', $item, $p['id'])); ?>"><?php \esc_html_e('Hide', 'content-egg'); ?></a>
                                <?php endif; ?>
                                &middot;
                                <a class="submitdelete" href="<?php echo \esc_url(PriceHistoryController::actionUrl('delete', $item, $p['id'])); ?>"><?php \esc_html_e('Delete', 'content-egg'); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($limited): ?>
                <p class="description"><?php echo \esc_html(sprintf(__('The latest %d points are listed. The CSV has all of them.', 'content-egg'), PriceHistoryController::POINT_LIMIT)); ?></p>
            <?php endif; ?>
        <?php endif; ?>

    <?php endif; ?>
</div>
