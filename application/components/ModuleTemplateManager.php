<?php

namespace ContentEgg\application\components;

use ContentEgg\application\helpers\TextHelper;

/**
 * ModuleTemplateManager class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link http://www.keywordrush.com/
 * @copyright Copyright &copy; 2015 keywordrush.com
 */
class ModuleTemplateManager {

    const TEMPLATE_DIR = 'templates';
    const CUSTOM_TEMPLATE_DIR = 'content-egg-templates';
    const TEMPLATE_PREFIX_DATA = 'data_';

    private $module_id;
    private $templates_data = null;

    public function __construct($module_id)
    {
        $this->module_id = $module_id;
    }

    public function getTempateDir()
    {
        return \ContentEgg\PLUGIN_PATH . 'application/modules/' . $this->module_id . '/' . self::TEMPLATE_DIR;
    }

    public function getModuleId()
    {
        return $this->module_id;
    }

    public function getCustomTempateDirs()
    {
        return array(
            \get_stylesheet_directory() . '/' . self::CUSTOM_TEMPLATE_DIR . '/' . $this->module_id, //child theme		
            \get_template_directory() . '/' . self::CUSTOM_TEMPLATE_DIR . '/' . $this->module_id, // theme
            \ABSPATH . 'wp-content/' . self::CUSTOM_TEMPLATE_DIR . '/' . $this->module_id,
        );
    }

    public function getTemplatesList($prefix)
    {
        $templates = array();
        foreach ($this->getCustomTempateDirs() as $dir)
        {
            $templates = array_merge($templates, $this->scanTemplates($dir, $prefix, true));
        }
        $templates = array_merge($templates, $this->scanTemplates($this->getTempateDir(), $prefix, false));
        $templates = \apply_filters('content_egg_module_templates', $templates, $this->getModuleId());
        return $templates;
    }

    private function scanTemplates($path, $prefix, $custom = false)
    {
        if ($custom && !is_dir($path))
            return array();

        $tpl_files = glob($path . '/' . $prefix . '*.php');
        if (!$tpl_files)
            return array();

        $templates = array();
        foreach ($tpl_files as $file)
        {
            $template_id = basename($file, '.php');
            if ($custom)
                $template_id = 'custom/' . $template_id;

            $data = get_file_data($file, array('name' => 'Name'));
            if ($data && !empty($data['name']))
                $templates[$template_id] = strip_tags($data['name']);
            else
                $templates[$template_id] = $template_id;
            if ($custom)
                $templates[$template_id] .= ' ' . __('[пользовательский]', 'content-egg');
        }
        return $templates;
    }

    public function render($view_name, $_data = null)
    {
        if (is_array($_data))
            extract($_data, EXTR_PREFIX_SAME, 'data');
        else
            $data = $_data;

        $file = $this->getViewPath($view_name);
        if (!$file)
            return '';

        ob_start();
        ob_implicit_flush(false);
        include $file;
        $res = ob_get_clean();
        return $res;
    }

    private function getViewPath($view_name)
    {
        $view_name = str_replace('.', '', $view_name);
        if (substr($view_name, 0, 7) == 'custom/')
        {
            $view_name = substr($view_name, 7);
            foreach ($this->getCustomTempateDirs() as $custom_dir)
            {
                $tpl_path = $custom_dir;
                $file = $tpl_path . DIRECTORY_SEPARATOR . TextHelper::clear($view_name) . '.php';
                if (is_file($file) && is_readable($file))
                    return $file;
            }

            return false;
        } else
        {
            $tpl_path = $this->getTempateDir();
            $file = $tpl_path . DIRECTORY_SEPARATOR . TextHelper::clear($view_name) . '.php';
            if (is_file($file) && is_readable($file))
                return $file;
            else
                return false;
        }
    }

    public function getDataTemplatesList($short_mode = false)
    {
        if ($this->templates_data === null)
        {
            $this->templates_data = self::getTemplatesList(self::TEMPLATE_PREFIX_DATA);
        }

        if ($short_mode)
        {
            $list = array();
            foreach ($this->templates_data as $id => $name)
            {
                $custom = '';
                if (self::isCunstomTemplate($id))
                {
                    $parts = explode('/', $id);
                    $custom = 'custom/';
                    $id = $parts[1];
                }

                // del 'data_' prefix
                $list[$custom . substr($id, 5)] = $name;
            }
            return $list;
        }

        return $this->templates_data;
    }

    public static function getFullTemplateId($short_id)
    {
        $custom = '';
        if (self::isCunstomTemplate($short_id))
        {
            $parts = explode('/', $short_id);
            $custom = 'custom/';
            $id = $parts[1];
        } else
            $id = $short_id;
        
        // check _data prefix
        if (substr($id, 0, 5) !== self::TEMPLATE_PREFIX_DATA)
        {
            $id = self::TEMPLATE_PREFIX_DATA . $id;
        }
        return $custom . $id;
    }
    
    public static function isCunstomTemplate($template_id)
    {
        if (substr($template_id, 0, 7) == 'custom/')
                return true;
        else
                return false;        
    }

    public function isDataTemplateExists($tpl)
    {
        return array_key_exists($tpl, $this->getDataTemplatesList());
    }

}
