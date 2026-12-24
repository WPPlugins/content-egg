<?php

namespace ContentEgg\application;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\ModuleManager;
use ContentEgg\application\components\BlockTemplateManager;
use ContentEgg\application\components\ShortcodeAtts;
use ContentEgg\application\components\ProductsAccess;
use ContentEgg\application\components\ProductRefTokens;

use function ContentEgg\prn;
use function ContentEgg\prnx;;

/**
 * BlockShortcode class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class BlockShortcode extends EggShortcode
{
    const shortcode = 'content-egg-block';

    private static $instance = null;

    public static function getInstance()
    {
        if (self::$instance == null)
            self::$instance = new self;
        return self::$instance;
    }

    private function __construct()
    {
        \add_shortcode(self::shortcode, array($this, 'viewDataShortcode'));
    }

    public function viewDataShortcode($atts, $content = '')
    {
        return $this->viewData($atts, $content);
    }

    protected function renderAsyncPlaceholder($post_id, array $a, $content = '')
    {
        $html = $this->buildAsyncPlaceholderHtml(
            'cegg-block-',
            'cegg-block',
            'block',
            $post_id,
            $a,
            $content
        );

        return $this->getAsyncInlineCssOnce() . $html;
    }

    public function viewData($atts, $content = '', $only_return_data = false)
    {
        $a = ShortcodeAtts::prepare($atts);

        if (empty($a['post_id']))
        {
            global $post;
            if (empty($post))
                return '';

            $post_id = $post->ID;
        }
        else
        {
            $post_id = $a['post_id'];
            if (!ProductsAccess::canShow($post_id))
                return '';
        }

        // Products bound from other posts ("123/Amazon:B08"): drop the ones this
        // page may not show. Done here, before an async placeholder is signed, so
        // the payload never carries a token the async request would let through.
        // A list left empty renders nothing rather than every product of the post.
        if (!empty($a['products']) && is_array($a['products']))
        {
            $a['products'] = array_values(array_filter($a['products'], function ($token)
            {
                $ref = ProductRefTokens::parse((string) $token);
                return $ref['post_id'] <= 0 || ProductsAccess::canShow($ref['post_id']);
            }));
            if (!$a['products'])
                return '';
        }

        if (empty($a['template']))
            return '';

        if ($a['template'] != 'block_greenshift')
        {
            $tpl_manager = BlockTemplateManager::getInstance();

            if (!$tpl_manager->isTemplateExists($a['template']))
                return '';

            $template_file = $tpl_manager->getViewPath($a['template']);
            if (!$template_file)
                return '';

            // Get supported modules for this tpl
            $headers = \get_file_data($template_file, array(
                'module_ids'   => 'Modules',
                'module_types' => 'Module Types',
                'shortcoded'   => 'Shortcoded'
            ));

            $supported_module_ids = array();

            if ($headers && !empty($headers['module_ids']))
            {
                $supported_module_ids = explode(',', $headers['module_ids']);
                $supported_module_ids = array_map('trim', $supported_module_ids);
            }
            elseif ($headers && !empty($headers['module_types']))
            {
                $module_types = explode(',', $headers['module_types']);
                $module_types = array_map('trim', $module_types);
                $supported_module_ids = ModuleManager::getInstance()->getParserModuleIdsByTypes($module_types, true);
            }
            elseif (!$headers || empty($headers['module_types']))
                $module_types = 'PRODUCT';

            if ($headers && !empty($headers['shortcoded']))
                $a['shortcoded'] = filter_var($headers['shortcoded'], FILTER_VALIDATE_BOOLEAN);
        }
        else
        {
            $a['shortcoded'] = true;
            $supported_module_ids = ModuleManager::getInstance()->getParserModuleIdsByTypes('PRODUCT', true);
        }

        if (!$supported_module_ids)
            return '';

        /**
         * Async mode (frontend only)
         * - Do NOT use for editor preview or internal data-only calls.
         */
        if (!$this->isEditorRenderRequest() && !$only_return_data && !empty($a['async']))
        {
            return $this->renderAsyncPlaceholder($post_id, $a, $content);
        }

        if ($a['modules'])
            $module_ids = $a['modules'];
        else
            $module_ids = ModuleManager::getInstance()->getParserModulesIdList(true);

        $module_ids = array_intersect($module_ids, $supported_module_ids);

        if ($a['exclude_modules'])
            $module_ids = array_diff($module_ids, $a['exclude_modules']);

        return ModuleViewer::getInstance()->viewBlockData($module_ids, $post_id, $a, $content, $only_return_data);
    }
}
