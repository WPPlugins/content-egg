<?php

namespace ContentEgg\application;

use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\components\ModuleTemplateManager;
use ContentEgg\application\helpers\TextHelper;

/**
 * Shortcode class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link http://www.keywordrush.com/
 * @copyright Copyright &copy; 2015 keywordrush.com
 */
class Shortcode {

    const shortcode = 'content-egg';

    private static $instance = null;

    //private $items = array();
    //private $item_pointer = array();
    
    private static $shortcoded_module_ids = array();

    public static function getInstance()
    {
        if (self::$instance == null)
            self::$instance = new self;
        return self::$instance;
    }

    private function __construct()
    {
        \add_shortcode(self::shortcode, array($this, 'viewData'));
        \add_filter( 'term_description', 'shortcode_unautop');
        \add_filter( 'term_description', 'do_shortcode' );
    }

    private function prepareAttr($atts)
    {
        $a = shortcode_atts(array(
            'module' => null,
            'limit' => 0,
            'offset' => 0,
            'next' => 0,
            'template' => '',
            //'order' => 'asc',
                ), $atts);
        //$order_allowed = array('rand', 'title', 'price', 'manufacturer', 'in_stock', 'create_date', 'last_update', 'last_in_stock', 'shop_id');

        $a['next'] = (int) $a['next'];
        $a['limit'] = (int) $a['limit'];
        $a['offset'] = (int) $a['offset'];

        if (ModuleTemplateManager::isCunstomTemplate($a['template']))
        {
            $is_custom = true;
            // del 'custom/' prefix
            $a['template'] = substr($a['template'], 7);
        } else
            $is_custom = false;
            
        $a['template'] = TextHelper::clear($a['template']);
        if ($is_custom)
            $a['template'] = 'custom/' . $a['template'];
        
        if ($a['template'])
        {
            $a['template'] = ModuleTemplateManager::getFullTemplateId($a['template']);
        }

        /*
        if ($a['order'])
        {
            $a['order'] = strtolower($a['order']);
            $o_split = explode(' ', $a['order']);
            $a['order'] = trim($o_split[0]);
            if (isset($o_split[1]))
            {
                $o_split[1] = trim($o_split[1]);
                if ($o_split[1] == 'desc')
                    $a['order_asc_desc'] = $o_split[1];
            }
            if (!in_array($a['order'], $order_allowed))
                $a['order'] = '';
        }
         * 
         */

        return $a;
    }

    public function viewData($atts, $content = "")
    {
        $a = $this->prepareAttr($atts);

        if (empty($a['module']))
            return;
        $module_id = $a['module'];
        if (!ModuleManager::getInstance()->isModuleActive($module_id))
            return;
        
        self::setShortcodedModule($module_id);
        return ModuleViewer::getInstance()->viewModuleData($module_id, null, $a);
    }

    public static function arraySortByColumn(&$arr, $col, $dir = SORT_ASC)
    {
        $sort_col = array();
        foreach ($arr as $key => $row)
        {
            $sort_col[$key] = $row[$col];
        }

        array_multisort($sort_col, $dir, $arr);
    }
    
    public static function getShortcodedModuleIds()
    {
        return self::$shortcoded_module_ids;
    }
    
    public static function setShortcodedModule($module_id)
    {
        self::$shortcoded_module_ids[$module_id] = $module_id;
    }
        
    
    public static function isShortcoded($module_id)
    {
        if (isset(self::$shortcoded_module_ids[$module_id]))
            return true;
        else
            return false;
    }    

}
