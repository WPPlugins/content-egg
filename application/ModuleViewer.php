<?php

namespace ContentEgg\application;

use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\components\ContentManager;
use ContentEgg\application\components\ModuleTemplateManager;

/**
 * ModuleViewer class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link http://www.keywordrush.com/
 * @copyright Copyright &copy; 2015 keywordrush.com
 */
class ModuleViewer {

    private static $instance = null;
    private $module_data_pointer = array();

    public static function getInstance()
    {

        if (self::$instance == null)
            self::$instance = new self;

        return self::$instance;
    }

    private function __construct()
    {
        
    }

    public function init()
    {
        // priority = 12 because do_shortcode() is registered as a default filter on 'the_content' with a priority of 11. 
        \add_filter('the_content', array($this, 'viewData'), 12);
    }

    public function viewData($content)
    {       
        /*
        if (!is_single())
            return $content;
         * 
         */
        foreach (ModuleManager::getInstance()->getModules(true) as $module)
        {
            $embed_at = $module->config('embed_at');
            if ($embed_at != 'post_bottom' && $embed_at != 'post_top')
                continue;

            if (Shortcode::isShortcoded($module->getId()))
                continue;

            $render = $this->viewModuleData($module->getId());
            if ($embed_at == 'post_bottom')
                $content = $content . $render;
            elseif ($embed_at == 'post_top')
                $content = $render . $content;
        }
        return $content;
    }

    public function viewModuleData($module_id, $post_id = null, $params = array())
    {
        if (!$post_id)
        {
            global $post;
            $post_id = $post->ID;
        }
        $module = ModuleManager::factory($module_id);
        $data = \get_post_meta($post_id, ContentManager::META_PREFIX_DATA . $module->getId(), true);
        if (!$data)
            return '';

        // next param
        if (!empty($params['next']))
        {
            if (!isset($this->module_data_pointer[$module_id]))
                $this->module_data_pointer[$module_id] = 0;
            $data = array_splice($data, $this->module_data_pointer[$module_id], $params['next']);
            if (count($data) < $params['next'])
                $params['next'] = count($data);
            $this->module_data_pointer[$module_id] += $params['next'];
        } elseif (!empty($params['limit']))
        {
            if (!isset($params['offset']))
                $params['offset'] = 0;
                
            $data = array_splice($data, $params['offset'], $params['limit']);
            $this->module_data_pointer[$module_id] = $params['offset'] + $params['limit'];
        }

        // template
        $tpl_manager = new ModuleTemplateManager($module->getId());
        if (!empty($params['template']) && $tpl_manager->isDataTemplateExists($params['template']))
            $template = $params['template'];
        else
            $template = $module->config('template');

        return $tpl_manager->render($template, array('items' => $data, 'title' => $module->config('tpl_title')));
    }

}
