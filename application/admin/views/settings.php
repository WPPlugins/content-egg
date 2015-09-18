<?php
/*
 * Некоторые иконы Yusuke Kamiyamane. Доступно по лицензии Creative Commons Attribution 3.0.
 * @link: http://p.yusukekamiyamane.com
 */
?>

<?php if (\ContentEgg\application\Plugin::isFree()): ?>
    <div class="cegg-maincol">
    <?php endif; ?>
    <div class="wrap">
        <h2>
            <?php _e('Content Egg Настройки', 'content-egg'); ?>
            <?php if (\ContentEgg\application\Plugin::isPro()): ?>
                <span class="cegg-pro-label">pro</span>
            <?php endif; ?>
        </h2>

        <?php $modules = \ContentEgg\application\components\ModuleManager::getInstance()->getConfigurableModules(); ?>

        <h2 class="nav-tab-wrapper">
            <a href="?page=content-egg" 
               class="nav-tab<?php if (!empty($_GET['page']) && $_GET['page'] == 'content-egg') echo ' nav-tab-active'; ?>">
                   <?php _e('Общие настройки', 'content-egg'); ?>
            </a>
            <?php foreach ($modules as $module): ?>
                <?php $config = $module->getConfigInstance(); ?>
                <a href="?page=<?php echo esc_attr($config->page_slug()); ?>" 
                   class="nav-tab<?php if (!empty($_GET['page']) && $_GET['page'] == $config->page_slug()) echo ' nav-tab-active'; ?>">
                    <img src="<?php echo ContentEgg\PLUGIN_RES; ?>/img/status-<?php echo $module->isActive() ? 'active' : 'inactive' ?>.png" />
                    <?php echo esc_html($module->getName()); ?>
                </a>
            <?php endforeach; ?>
        </h2> 

        <div class="ui-sortable meta-box-sortables">
            <div class="postbox1">
                <div class="inside">

                    <div class="cegg-wrap">

                        <div class="cegg-maincol">

                            <h3>
                                <?php
                                if (!empty($_GET['page']) && $_GET['page'] == 'content-egg')
                                    _e('Общие настройки', 'content-egg');
                                else
                                    echo esc_html($header);
                                ?>                
                            </h3>

                            <?php settings_errors(); ?>    
                            <form action="options.php" method="POST">
                                <?php settings_fields($page_slug); ?>
                                <table class="form-table">
                                    <?php do_settings_fields($page_slug, 'default'); ?>
                                </table>        
                                <?php submit_button(); ?>
                            </form>

                        </div>

                        <div class="cegg-rightcol">
                            <div>
                                <?php
                                if (!empty($description))
                                    echo '<p>' . $description . '</p>';

                                if (!empty($api_agreement))
                                    echo '<div style="text-align: right;"><small><a href="' . $api_agreement . '" target="_blank">' . __('Условия', 'content-egg') . '</a></small></div>';
                                ?>

                            </div>
                        </div>
                    </div>


                </div>
            </div>
        </div>   
    </div>


    <?php if (\ContentEgg\application\Plugin::isFree()): ?>
    </div>    
    <div class="cegg-rightcol">
        <div class="cegg-box" style="margin-top: 95px;">
            <h2><?php _e('Работай, как профи', 'content-egg'); ?></h2>
            <img src="<?php echo ContentEgg\PLUGIN_RES; ?>/img/ce_pro_header.png" class="cegg-imgcenter" />
            <h4><?php _e('Все включено: контент + монетизация.', 'content-egg'); ?></h4>

            <h3><?php _e('Монетизация:', 'content-egg'); ?></h3>
            <ul>
                <li>Aliexpress</li>
                <?php if (\ContentEgg\application\admin\GeneralConfig::getInstance()->option('lang') == 'ru'): ?>
                    <li>Где Слон</li>
                <?php endif; ?>
                <li>eBay</li>
                <li>CJ Products</li>                
                <li>Affilinet Products</li>
                <li>Linkshare</li>
                <li>Zanox</li>
                <li>...</li>
            </ul>  

            <h3><?php _e('Контент модули:', 'content-egg'); ?></h3>
            <ul>
                <li><?php _e('Bing картинки', 'content-egg'); ?></li>
                <li><?php _e('Flickr фотографии', 'content-egg'); ?></li>
                <li><?php _e('Google книги', 'content-egg'); ?></li>
                <li><?php _e('Google новости', 'content-egg'); ?></li>
                <li><?php _e('Яндекс.Маркет', 'content-egg'); ?></li>
                <li>Twitter</li>
                <li><?php _e('ВКонтакте новости', 'content-egg'); ?></li>
                <li>...</li>
            </ul>
            <p>
                <a class="button-cegg-banner" href="http://www.keywordrush.com/<?php if (!in_array(\get_locale(), array('ru_RU', 'uk'))) echo 'en/' ?>contentegg">Get it now!</a>
            </p>
        </div>
    </div>
<?php endif; ?>