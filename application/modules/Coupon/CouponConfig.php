<?php

namespace ContentEgg\application\modules\Coupon;

use ContentEgg\application\components\AffiliateParserModuleConfig;

/**
 * CouponConfig class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link http://www.keywordrush.com/
 * @copyright Copyright &copy; 2017 keywordrush.com
 */
class CouponConfig extends AffiliateParserModuleConfig {

    public function options()
    {
        $options = array(
            'save_img' => array(
                'title' => __('Save images', 'content-egg'),
                'description' => __('Save images on server', 'content-egg'),
                'callback' => array($this, 'render_checkbox'),
                'default' => false,
                'section' => 'default',
            ),
        );

        $parent = parent::options();
        unset($parent['ttl']);
        unset($parent['update_mode']);
        return array_merge($parent, $options);
    }

}
