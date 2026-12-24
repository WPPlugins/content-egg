<?php defined('\ABSPATH') || exit;

use ContentEgg\application\components\feed\FeedNewItemsNotifier;

$tab_url = admin_url('admin.php?page=content-egg-product-import&tab=new-in-feeds');
$periods = array(
    1  => __('Last 24 hours', 'content-egg'),
    7  => __('Last 7 days', 'content-egg'),
    30 => __('Last 30 days', 'content-egg'),
    90 => __('Last 90 days', 'content-egg'),
);
$total_pages = (int) ceil($result['total'] / max(1, $result['per_page']));
?>

<div class="cegg5-container">

    <p class="text-body-secondary mt-4 mb-0">
        <?php esc_html_e('Products added to your feeds after you turn on tracking. Your AI agent can read the same list.', 'content-egg'); ?>
        <a href="<?php echo esc_url('https://ce-docs.keywordrush.com/set-up-products/import-tools/new-in-feeds'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('How it works', 'content-egg'); ?></a>
    </p>

    <!-- ─────────────────── Email notifications ─────────────────── -->
    <form action="<?php echo esc_url(add_query_arg('noheader', 'true', $tab_url)); ?>" method="post" class="d-flex align-items-center gap-2 mt-3">
        <?php wp_nonce_field('cegg_feed_tracking', 'cegg_feed_tracking_nonce'); ?>
        <label for="cegg-notify-mode" class="mb-0"><?php esc_html_e('Email notifications:', 'content-egg'); ?></label>
        <select name="notify_mode" id="cegg-notify-mode" class="form-select form-select-sm w-auto">
            <option value="<?php echo esc_attr(FeedNewItemsNotifier::MODE_OFF); ?>" <?php selected($notify_mode, FeedNewItemsNotifier::MODE_OFF); ?>><?php esc_html_e('Off', 'content-egg'); ?></option>
            <option value="<?php echo esc_attr(FeedNewItemsNotifier::MODE_IMMEDIATE); ?>" <?php selected($notify_mode, FeedNewItemsNotifier::MODE_IMMEDIATE); ?>><?php esc_html_e('After every sync', 'content-egg'); ?></option>
            <option value="<?php echo esc_attr(FeedNewItemsNotifier::MODE_DAILY); ?>" <?php selected($notify_mode, FeedNewItemsNotifier::MODE_DAILY); ?>><?php esc_html_e('Daily digest', 'content-egg'); ?></option>
        </select>
        <button type="submit" name="notify_save" value="1" class="btn btn-sm btn-outline-secondary"><?php esc_html_e('Save', 'content-egg'); ?></button>
        <span class="small text-body-secondary"><?php esc_html_e('To the site admin, covering every feed with tracking on.', 'content-egg'); ?></span>
    </form>

    <!-- ─────────────────── Feeds and tracking ─────────────────── -->
    <form action="<?php echo esc_url(add_query_arg('noheader', 'true', $tab_url)); ?>" method="post" class="mt-3 mb-4">
        <?php wp_nonce_field('cegg_feed_tracking', 'cegg_feed_tracking_nonce'); ?>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Feed', 'content-egg'); ?></th>
                    <th><?php esc_html_e('Tracking', 'content-egg'); ?></th>
                    <th class="text-end"><?php esc_html_e('Actions', 'content-egg'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($feed_modules)) : ?>
                    <tr>
                        <td colspan="3"><?php esc_html_e('No feed modules are active.', 'content-egg'); ?></td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($feed_modules as $module_id => $module) : ?>
                    <?php
                    $module_id  = (string) $module_id;
                    $is_tracked = isset($tracked[$module_id]);
                    $can_track  = $module->getLastImportDate() && $module->getProductCount();
                    ?>
                    <tr>
                        <td><strong><?php echo esc_html($module->getName()); ?></strong></td>
                        <td>
                            <?php if ($is_tracked) : ?>
                                <span class="badge rounded-pill bg-success-subtle text-success-emphasis"><?php esc_html_e('On', 'content-egg'); ?></span>
                                <span class="small text-body-secondary ms-1">
                                    <?php
                                    printf(
                                        /* translators: %s: date */
                                        esc_html__('since %s', 'content-egg'),
                                        esc_html(date_i18n(get_option('date_format'), \ContentEgg\application\components\feed\FeedTracking::enabledAt($module_id)))
                                    );
                                    ?>
                                </span>
                            <?php else : ?>
                                <span class="text-body-secondary"><?php esc_html_e('Off', 'content-egg'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <?php if ($is_tracked && ! empty($autoimport_on[$module_id])) : ?>
                                <span class="small text-body-secondary"><?php esc_html_e('Used by auto-import', 'content-egg'); ?></span>
                            <?php elseif ($is_tracked) : ?>
                                <button
                                    type="submit"
                                    name="tracking_disable"
                                    value="<?php echo esc_attr($module_id); ?>"
                                    class="btn btn-link btn-sm p-0"
                                    onclick='return confirm(<?php echo wp_json_encode(__('Turn off tracking for this feed? Its history is cleared.', 'content-egg'), JSON_HEX_APOS); ?>);'>
                                    <?php esc_html_e('Turn off', 'content-egg'); ?>
                                </button>
                            <?php else : ?>
                                <button
                                    type="submit"
                                    name="tracking_enable"
                                    value="<?php echo esc_attr($module_id); ?>"
                                    class="btn btn-sm btn-outline-primary"
                                    <?php disabled(! $can_track); ?>>
                                    <?php esc_html_e('Turn on', 'content-egg'); ?>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </form>

    <?php foreach ($tracked ? $result['notes'] : array() as $note) : ?>
        <div class="small text-body-secondary mb-2"><?php echo esc_html($note); ?></div>
    <?php endforeach; ?>

    <?php if ($tracked) : ?>
        <!-- ─────────────────── Filters ─────────────────── -->
        <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <input type="hidden" name="page" value="content-egg-product-import">
            <input type="hidden" name="tab" value="new-in-feeds">
            <select name="feed" class="form-select form-select-sm w-auto" aria-label="<?php echo esc_attr__('Feed', 'content-egg'); ?>">
                <option value=""><?php esc_html_e('All tracked feeds', 'content-egg'); ?></option>
                <?php foreach ($tracked as $module_id => $module) : ?>
                    <option value="<?php echo esc_attr($module_id); ?>" <?php selected($filter_feed, $module_id); ?>><?php echo esc_html($module->getName()); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="period" class="form-select form-select-sm w-auto" aria-label="<?php echo esc_attr__('Period', 'content-egg'); ?>">
                <?php foreach ($periods as $days => $label) : ?>
                    <option value="<?php echo (int) $days; ?>" <?php selected($period, $days); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="search" name="s" value="<?php echo esc_attr($search); ?>" class="form-control form-control-sm w-auto" placeholder="<?php echo esc_attr__('Title, brand, EAN or feed ID', 'content-egg'); ?>">
            <button type="submit" class="btn btn-sm btn-outline-secondary"><?php esc_html_e('Filter', 'content-egg'); ?></button>
            <?php if ($result['total']) : ?>
                <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(array('feed' => $filter_feed, 'period' => $period, 's' => $search, 'export' => 'csv'), $tab_url), 'cegg_new_in_feeds_export')); ?>" class="btn btn-sm btn-outline-secondary"><?php esc_html_e('Export CSV', 'content-egg'); ?></a>
            <?php endif; ?>
            <span class="small text-body-secondary ms-auto">
                <?php
                printf(
                    /* translators: %s: number of products */
                    esc_html(_n('%s product', '%s products', $result['total'], 'content-egg')),
                    esc_html(number_format_i18n($result['total']))
                );
                ?>
            </span>
        </form>
    <?php endif; ?>

    <!-- ─────────────────── New products ─────────────────── -->
    <?php if (! $tracked) : ?>
        <p class="text-body-secondary"><?php esc_html_e('Turn on tracking for a feed above. Products added to it after that show up here.', 'content-egg'); ?></p>
    <?php elseif (! $result['items']) : ?>
        <p class="text-body-secondary"><?php esc_html_e('No new products in this period. New products show up here after the next feed sync.', 'content-egg'); ?></p>
    <?php else : ?>
        <table class="wp-list-table widefat striped">
            <thead>
                <tr>
                    <th style="width: 28%"><?php esc_html_e('Title', 'content-egg'); ?></th>
                    <th class="text-end"><?php esc_html_e('Price', 'content-egg'); ?></th>
                    <th><?php esc_html_e('Stock', 'content-egg'); ?></th>
                    <th><?php esc_html_e('EAN', 'content-egg'); ?></th>
                    <th><?php esc_html_e('Brand', 'content-egg'); ?></th>
                    <th><?php esc_html_e('Category', 'content-egg'); ?></th>
                    <th><?php esc_html_e('Feed ID', 'content-egg'); ?></th>
                    <th><?php esc_html_e('Feed', 'content-egg'); ?></th>
                    <th><?php esc_html_e('First seen', 'content-egg'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($result['items'] as $item) : ?>
                    <tr>
                        <td>
                            <?php if ($item['url']) : ?>
                                <a href="<?php echo esc_url($item['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($item['title']); ?></a>
                            <?php else : ?>
                                <?php echo esc_html($item['title']); ?>
                            <?php endif; ?>
                            <?php foreach ($item['attached_to'] as $post_id) : ?>
                                <div class="small text-body-secondary">
                                    <a href="<?php echo esc_url(get_edit_post_link($post_id)); ?>" class="text-body-secondary">
                                        <?php
                                        printf(
                                            /* translators: %d: post ID */
                                            esc_html__('On post #%d', 'content-egg'),
                                            (int) $post_id
                                        );
                                        ?>
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php echo $item['price'] !== null ? esc_html(number_format_i18n($item['price'], 2) . ' ' . $item['currency']) : '—'; ?>
                        </td>
                        <td><?php $item['in_stock'] ? esc_html_e('In stock', 'content-egg') : esc_html_e('Out of stock', 'content-egg'); ?></td>
                        <td><?php echo esc_html($item['ean']); ?></td>
                        <td><?php echo esc_html($item['brand']); ?></td>
                        <td><?php echo esc_html($item['category']); ?></td>
                        <td><code><?php echo esc_html($item['feed_id']); ?></code></td>
                        <td><?php echo esc_html($item['feed_name']); ?></td>
                        <td class="text-nowrap"><?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($item['first_seen_at']))); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($total_pages > 1) : ?>
            <div class="tablenav bottom">
                <div class="tablenav-pages">
                    <?php
                    echo wp_kses_post(paginate_links(array(
                        'base'      => add_query_arg('paged', '%#%'),
                        'format'    => '',
                        'current'   => $paged,
                        'total'     => $total_pages,
                        'prev_text' => '&laquo;',
                        'next_text' => '&raquo;',
                    )));
                    ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
