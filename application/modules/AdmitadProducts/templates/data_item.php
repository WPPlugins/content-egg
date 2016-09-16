<?php
/*
  Name: Product card
 */

__('Product card', 'content-egg-tpl');

use ContentEgg\application\helpers\TemplateHelper;
?>

<?php
\wp_enqueue_style('egg-bootstrap');
\wp_enqueue_style('content-egg-products');
?>

<div class="egg-container egg-item">
    <?php if ($title): ?>
        <h3><?php echo esc_html($title); ?></h3>
    <?php endif; ?>

    <div class="products">
        <?php foreach ($items as $item): ?>
            <div class="row">
                <div class="col-md-5">
                    <?php if ($item['img']): ?>
                        <a rel="nofollow" target="_blank" href="<?php echo $item['url']; ?>">                    
                            <img src="<?php echo $item['img']; ?>" alt="<?php echo esc_attr($item['title']); ?>" class="img-responsive" />
                        </a>
                    <?php endif; ?>
                </div>
                <div class="col-md-7">
                    <h2 class="media-heading"><?php echo $item['title']; ?><?php if ($item['manufacturer']): ?>, <?php echo esc_html($item['manufacturer']); ?><?php endif; ?></h2>

                    <div class="well-lg">

                        <div class="row">
                            <div class="col-md-6">
                                <?php if ($item['priceOld']): ?>
                                    <span class="text-muted">
                                        <strike>
                                            <?php echo TemplateHelper::formatPriceCurrency($item['priceOld'], $item['currencyCode']); ?>                           
                                        </strike></span><br>
                                <?php endif; ?>

                                <?php if ($item['price']): ?>
                                    <span class="cegg-price">
                                        <?php echo TemplateHelper::formatPriceCurrency($item['price'], $item['currencyCode']); ?>                           
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6 text-center text-muted">
                                <a rel="nofollow" target="_blank" href="<?php echo $item['url']; ?>" class="btn btn-success"><?php _e('BUY THIS ITEM', 'content-egg-tpl'); ?></a>
                                <?php if (!empty($item['extra']['domain'])): ?>
                                    <br>
                                    <small><?php echo esc_html($item['extra']['domain']); ?></small>
                                <?php endif; ?>
                            </div>
                        </div>  

                        <?php if ($item['description']): ?>
                            <p><?php echo $item['description']; ?></p>
                        <?php endif; ?>
                            
                        <?php if ($item['extra']['param']): ?>
                            <h4><?php _e('Features', 'content-egg-tpl'); ?></h4>
                            <ul>
                                <?php foreach ($item['extra']['param'] as $fname => $fvalue): ?>
                                    <li><?php echo '<strong>' . esc_html($fname) . '</strong>' . ': ' . esc_html($fvalue); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
