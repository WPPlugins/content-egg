<?php defined('\ABSPATH') || exit;

$preset_titles = array_column($preset_options, 'title', 'id');
$columns = $autoimport !== null ? 5 : 4;
?>

<div class="cegg5-container">
    <form action="<?php echo esc_url(add_query_arg('noheader', 'true')); ?>" id="cegg-feed-import" method="post" class="mt-4">
        <?php wp_nonce_field('cegg_feed_import', 'cegg_feed_import_nonce'); ?>

        <!-- ─────────────────── Preset selector ─────────────────── -->
        <div class="row g-4 mb-4">
            <div class="col-12 col-md-6">
                <label for="preset_id" class="form-label">
                    <?php esc_html_e('Import Preset', 'content-egg'); ?>
                </label>
                <select id="preset_id" name="preset_id" class="form-select">
                    <?php foreach ($preset_options as $preset) : ?>
                        <option
                            value="<?php echo esc_attr($preset['id']); ?>"
                            data-type="<?php echo esc_attr($preset['type']); ?>"
                            <?php selected($preset['id'], $default_preset_id); ?>>
                            <?php printf(
                                '%s [%s]',
                                esc_html($preset['title']),
                                esc_html($preset['type'])
                            ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- ─────────────── Schedule selector ─────────────── -->
            <div class="col-12 col-md-6">
                <label for="import_schedule" class="form-label">
                    <?php esc_html_e('Publish when…', 'content-egg'); ?>
                </label>
                <select id="import_schedule" name="schedule_offset" class="form-select">
                    <?php
                    for ($m = 0; $m <= 12; $m++)
                    {
                        printf(
                            '<option value="%1$s">%2$s</option>',
                            esc_attr($m),
                            (0 === $m)
                                ? esc_html__('Immediately', 'content-egg')
                                : sprintf(
                                    /* translators: %d = number of months */
                                    esc_html__('Within %d month(s)', 'content-egg'),
                                    intval($m)
                                )
                        );
                    }
                    ?>
                </select>

            </div>
        </div><!-- /.row -->

        <!-- ────────────────── Feed modules table ────────────────── -->
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Module', 'content-egg'); ?></th>
                    <th><?php esc_html_e('Status', 'content-egg'); ?></th>
                    <th class="text-end"><?php esc_html_e('Products', 'content-egg'); ?></th>
                    <?php if ($autoimport !== null) : ?>
                        <th><?php esc_html_e('Auto-import', 'content-egg'); ?></th>
                    <?php endif; ?>
                    <th class="text-center"><?php esc_html_e('Actions', 'content-egg'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($feed_modules)) : ?>
                    <tr>
                        <td colspan="<?php echo (int) $columns; ?>"><?php esc_html_e('No feed modules are active.', 'content-egg'); ?></td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($feed_modules as $module) : ?>
                        <?php
                        $module_id       = $module->getId();
                        $module_name     = $module->getName();
                        $in_progress     = $module->isImportInProgress();
                        $scheduled       = $module->isImportScheduled();
                        $last_error      = $module->getLastImportError();
                        $last_import     = $module->getLastImportDateReadable();
                        $product_count   = $module->getProductCount();

                        $status_txt = $in_progress  ? __('Feed sync in progress', 'content-egg')
                            : ($scheduled ? __('Feed sync scheduled', 'content-egg')
                                : ($last_error ? __('Error', 'content-egg') : __('Ready', 'content-egg')));

                        /* -------- Dynamic warnings based on product count -------- */
                        $warning_html = '';
                        if ($product_count >= 10000)
                        {
                            $warning_html = '<span class="badge bg-danger ms-1">'
                                . esc_html__('Huge feed', 'content-egg') . '</span>';
                        }
                        elseif ($product_count >= 3000)
                        {
                            $warning_html = '<span class="badge bg-warning text-dark ms-1">'
                                . esc_html__('Large feed', 'content-egg') . '</span>';
                        }

                        /* -------- Confirmation text -------- */
                        $confirm_text = __('This will generate a separate post for each product in the feed.', 'content-egg');
                        if ($product_count >= 10000)
                        {
                            $confirm_text .= ' ' . __('Feed contains more than 10,000 products. Consider importing in stages.', 'content-egg');
                        }
                        elseif ($product_count >= 3000)
                        {
                            $confirm_text .= ' ' . __('Large feed detected. Ensure your hosting can handle it.', 'content-egg');
                        }
                        $confirm_text .= ' ' . __('Do you want to continue?', 'content-egg');
                        ?>
                        <tr>
                            <!-- Module name (link) -->
                            <td>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=content-egg-modules--' . $module_id)); ?>">
                                    <strong><?php echo esc_html($module_name); ?></strong>
                                </a>
                                <?php echo $warning_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                ?>
                            </td>

                            <!-- Status -->
                            <td>
                                <?php
                                if ($in_progress)
                                {
                                    echo '<span class="text-info">' . esc_html($status_txt) . '</span>';
                                }
                                elseif ($scheduled)
                                {
                                    echo '<span class="text-warning">' . esc_html($status_txt) . '</span>';
                                }
                                elseif ($last_error)
                                {
                                    echo '<span class="text-danger">' . esc_html($status_txt) . '</span>';
                                }
                                else
                                {
                                    echo esc_html($status_txt);
                                }
                                ?>

                                <?php if ($last_error) : ?>
                                    <div class="text-muted small"><?php echo esc_html($last_error); ?></div>
                                <?php endif; ?>

                                <?php if ($last_import) : ?>
                                    <div class="text-muted mt-1 small">
                                        <?php
                                        printf(
                                            /* translators: %s = date & time */
                                            esc_html__('Last feed sync: %s', 'content-egg'),
                                            esc_html($last_import)
                                        );
                                        ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Product count -->
                            <td class="text-end">
                                <?php
                                echo $last_import
                                    ? esc_html(number_format_i18n($product_count))
                                    : '—';
                                ?>
                            </td>

                            <?php if ($autoimport !== null) : ?>
                                <td>
                                    <?php
                                    $ai_status  = $autoimport[$module_id] ?? array('rule' => null, 'waiting' => 0);
                                    $ai_rule    = $ai_status['rule'];
                                    $ai_on      = $ai_rule && $ai_rule['enabled'] && $ai_rule['paused'] === '';
                                    $ai_paused  = $ai_rule && $ai_rule['paused'] !== '';
                                    $ai_can_run = $last_import && $product_count;
                                    ?>
                                    <?php if ($ai_on) : ?>
                                        <div class="d-flex align-items-center gap-2 mb-1">
                                            <span class="badge rounded-pill bg-success-subtle text-success-emphasis"><?php esc_html_e('On', 'content-egg'); ?></span>
                                            <span class="fw-semibold"><?php echo esc_html($preset_titles[$ai_rule['preset_id']] ?? '#' . $ai_rule['preset_id']); ?></span>
                                        </div>
                                        <div class="small">
                                            <?php
                                            printf(
                                                /* translators: %d: daily limit */
                                                esc_html__('New feed products become posts, up to %d a day.', 'content-egg'),
                                                (int) $ai_rule['daily_limit']
                                            );
                                            ?>
                                        </div>
                                        <div class="small text-body-secondary">
                                            <?php
                                            if ($ai_rule['last_scan_at'])
                                            {
                                                printf(
                                                    /* translators: 1: time ago, e.g. "2 hours", 2: number of new products */
                                                    esc_html__('Last check: %1$s ago, %2$s new', 'content-egg'),
                                                    esc_html(human_time_diff($ai_rule['last_scan_at'])),
                                                    esc_html(number_format_i18n($ai_rule['last_scan_new']))
                                                );
                                            }
                                            else
                                            {
                                                esc_html_e('First check after the next feed sync.', 'content-egg');
                                            }
                                            if ($ai_status['waiting'] > 0)
                                            {
                                                echo ' · ';
                                                printf(
                                                    /* translators: %s: number of products */
                                                    esc_html__('%s waiting for the daily limit', 'content-egg'),
                                                    esc_html(number_format_i18n($ai_status['waiting']))
                                                );
                                            }
                                            ?>
                                        </div>
                                        <button
                                            type="submit"
                                            name="autoimport_disable"
                                            value="<?php echo esc_attr($module_id); ?>"
                                            class="btn btn-link btn-sm p-0 mt-1"
                                            onclick='return confirm(<?php echo wp_json_encode(__('Turn off auto-import for this feed?', 'content-egg'), JSON_HEX_APOS); ?>);'>
                                            <?php esc_html_e('Turn off', 'content-egg'); ?>
                                        </button>
                                    <?php else : ?>
                                        <?php if ($ai_paused) : ?>
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis"><?php esc_html_e('Paused', 'content-egg'); ?></span>
                                            </div>
                                            <div class="small mb-2">
                                                <?php
                                                if ($ai_rule['paused'] === 'burst')
                                                {
                                                    printf(
                                                        /* translators: %s: number of products */
                                                        esc_html__('%s new products appeared in one sync, so none were imported. Check the feed, then turn on again.', 'content-egg'),
                                                        esc_html(number_format_i18n($ai_rule['burst_count']))
                                                    );
                                                }
                                                else
                                                {
                                                    esc_html_e('The preset was deleted. Select a preset above, then turn on again.', 'content-egg');
                                                }
                                                ?>
                                            </div>
                                        <?php else : ?>
                                            <div class="fw-semibold mb-1"><?php esc_html_e('Import new products automatically', 'content-egg'); ?></div>
                                        <?php endif; ?>
                                        <div class="d-flex align-items-center gap-2">
                                            <label class="small text-nowrap mb-0" for="cegg-ai-limit-<?php echo esc_attr($module_id); ?>"><?php esc_html_e('Max per day', 'content-egg'); ?></label>
                                            <input
                                                type="number"
                                                id="cegg-ai-limit-<?php echo esc_attr($module_id); ?>"
                                                name="autoimport_limit[<?php echo esc_attr($module_id); ?>]"
                                                value="<?php echo (int) ($ai_rule['daily_limit'] ?? 20); ?>"
                                                min="1"
                                                max="500"
                                                class="form-control form-control-sm"
                                                style="width: 5em"
                                                onkeydown="if (event.key === 'Enter') { event.preventDefault(); this.nextElementSibling.click(); }"
                                                <?php disabled(! $ai_can_run); ?>>
                                            <button
                                                type="submit"
                                                name="autoimport_enable"
                                                value="<?php echo esc_attr($module_id); ?>"
                                                class="btn btn-sm btn-outline-primary text-nowrap"
                                                <?php disabled(! $ai_can_run); ?>>
                                                <?php $ai_paused ? esc_html_e('Turn on again', 'content-egg') : esc_html_e('Turn on', 'content-egg'); ?>
                                            </button>
                                        </div>
                                        <div class="small text-body-secondary mt-1">
                                            <?php
                                            if (! $ai_can_run)
                                                esc_html_e('Available after the first feed sync.', 'content-egg');
                                            elseif ($ai_paused)
                                                esc_html_e('Products in the feed now count as already imported.', 'content-egg');
                                            else
                                                esc_html_e('Products the merchant adds from now on become posts with the preset selected above.', 'content-egg');
                                            ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>

                            <!-- Action button -->
                            <td class="text-center">
                                <button
                                    type="submit"
                                    name="import_module"
                                    value="<?php echo esc_attr($module_id); ?>"
                                    class="btn btn-sm btn-success cegg-feed-import-btn"
                                    title="<?php echo esc_attr__('Import all products from this feed', 'content-egg'); ?>"
                                    <?php disabled(! $last_import || ! $product_count); ?>
                                    onclick='return ceggFeedConfirm(this, <?php echo wp_json_encode($confirm_text); ?>);'>
                                    <?php esc_html_e('Import All', 'content-egg'); ?>
                                </button>

                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </form>
</div>

<!-- ───────────── JS helper to confirm + disable button + spinner ───────────── -->
<script>
    function ceggFeedConfirm(btn, msg) {
        if (!confirm(msg)) {
            return false;
        }
        // queue the disable+spinner *after* the native submit
        setTimeout(function() {
            btn.disabled = true;
            btn.innerHTML =
                '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>' +
                '<?php echo esc_js(__('Importing…', 'content-egg')); ?>';
        }, 0);
        return true; // allow the browser to submit
    }
</script>