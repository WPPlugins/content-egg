<?php

namespace ContentEgg\application\components;

defined('\ABSPATH') || exit;

use ContentEgg\application\helpers\ImageHelper;
use ContentEgg\application\helpers\TextHelper;
use ContentEgg\application\Plugin;

/**
 * ParserModule abstract class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
abstract class ParserModule extends Module
{

    const PARSER_TYPE_CONTENT = 'CONTENT';
    const PARSER_TYPE_PRODUCT = 'PRODUCT';
    const PARSER_TYPE_COUPON = 'COUPON';
    const PARSER_TYPE_IMAGE = 'IMAGE';
    const PARSER_TYPE_VIDEO = 'VIDEO';
    const PARSER_TYPE_OTHER = 'OTHER';

    abstract public function doRequest($keyword, $query_params = array(), $is_autoupdate = false);

    abstract public function getParserType();

    public function isActive()
    {
        if ($this->is_active === null)
        {
            if ($this->getConfigInstance()->option('is_active'))
            {
                $this->is_active = true;
            }
            else
            {
                $this->is_active = false;
            }
        }

        return $this->is_active;
    }

    final public function isParser()
    {
        return true;
    }

    public function isUrlSearchAllowed()
    {
        return false;
    }

    /**
     * The one store domain this module's URL search accepts (no "www."), or ''
     * when it isn't tied to a single store. The Product Manager uses it to send
     * a pasted product URL only to the module of that store.
     */
    public function getUrlSearchHost()
    {
        return '';
    }

    /**
     * Whether the module supports keyword/product search at all. Base is true;
     * manual-entry modules (e.g. Offer), whose doRequest() returns nothing,
     * override this to false so the product-manager Search tab hides them.
     */
    public function isSearchable()
    {
        return true;
    }

    /**
     * Whether the module can search by a GTIN/EAN/UPC code. Base is false;
     * modules that branch on TextHelper::isEan() in their search override this.
     * Used to adapt the product-manager search placeholder.
     */
    public function isGtinSearchAllowed()
    {
        return false;
    }

    /**
     * The module's own search-input hint, or '' for the generic one derived
     * from its search capabilities. For modules that can't take a keyword
     * (e.g. Magalu: product URL or SKU only). The
     * content_egg_keyword_input_placeholder filter still has the last word.
     */
    public function getSearchPlaceholder()
    {
        return '';
    }

    public function presavePrepare($data, $post_id)
    {
        global $post;
        $data = parent::presavePrepare($data, $post_id);

        // do not save images for revisions & search results
        if (($post && wp_is_post_revision($post_id)) || $post_id < 0)
        {
            return $data;
        }

        $old_data = ContentManager::getData($post_id, $this->getId());

        foreach ($data as $key => $item)
        {
            // A scraper can return a response that identifies the product but is
            // missing price/availability data - e.g. a degraded or wrong-locale
            // page. That parses to price 0 / stock_status "unknown", neither of
            // which is a real product state, so it must not stomp a previously
            // known good value. Automatic items updates only: in a manual save
            // (metabox, Product Manager) an empty price is the user clearing it.
            if (isset($old_data[$key]) && ContentManager::isItemsUpdateInProgress())
            {
                $item = $data[$key] = self::preserveStaleFields($item, $old_data[$key]);
            }

            // fill domain
            if (empty($item['domain']))
            {
                if (!empty($item['orig_url']))
                {
                    $url = $item['orig_url'];
                }
                elseif (!empty($item['img']))
                {
                    $url = $item['img'];
                }
                else
                {
                    $url = $item['url'];
                }

                if ($url)
                {
                    $domain = TextHelper::getHostName($url);
                    if (!in_array($domain, array('buscape.com.br', 'avlws.com')))
                    {
                        $data[$key]['domain'] = $item['domain'] = $domain;
                    }
                }
            }
            // save img
            if ($this->config('save_img') && !wp_is_post_revision($post_id))
            {
                // The metabox round-trips img_file, so a non-empty img_file here means this item
                // already has a locally saved image. If its img no longer matches the saved one,
                // the user edited or removed the image URL in the metabox and we must honor that
                // instead of restoring the previously saved value.
                //
                // An automatic items update is the one caller that legitimately re-supplies the
                // module's remote img over the local URL saved for the offer - several modules
                // refresh it in doRequestItems() - which by value alone is indistinguishable from
                // such an edit. Reading it as one re-downloads an image we already have on every
                // price update, leaving product-1.jpg, product-2.jpg, ... behind.
                $old_img = isset($old_data[$key]['img']) ? $old_data[$key]['img'] : '';
                $user_changed_img = (!empty($item['img_file']) && $item['img'] !== $old_img
                    && !ContentManager::isItemsUpdateInProgress());
                if ($user_changed_img)
                {
                    // drop the stale local reference so a new URL is downloaded and a removed image stays removed
                    $item['img_file'] = '';
                }

                // check old_data also. need for fix behavior with "preview changes" button and by keyword update
                if (!$user_changed_img && isset($old_data[$key]) && !empty($old_data[$key]['img_file']) && file_exists(ImageHelper::getFullImgPath($old_data[$key]['img_file'])))
                {
                    // image exists
                    $item['img'] = $old_data[$key]['img'];
                    $item['img_file'] = $old_data[$key]['img_file'];
                }
                elseif (!empty($item['img']) && empty($item['img_file']))
                {
                    $local_img_name = ImageHelper::saveImgLocaly($item['img'], $item['title']);
                    if ($local_img_name)
                    {
                        $uploads = \wp_upload_dir();
                        $item['img'] = $uploads['url'] . '/' . $local_img_name;
                        $item['img_file'] = ltrim(trailingslashit($uploads['subdir']), '\/') . $local_img_name;
                    }
                }
                $data[$key] = $item;
            }
        }

        return $data;
    }

    /**
     * Keep a previously stored price/stock_status when the freshly parsed item
     * reports "no data" (price 0, stock_status 0/unknown) for that field - a
     * partial scraper response must not erase a previously known good value.
     */
    public static function preserveStaleFields(array $item, array $old_item)
    {
        if (empty($item['price']) && !empty($old_item['price']))
        {
            $item['price'] = $old_item['price'];
            if (isset($old_item['priceOld']))
                $item['priceOld'] = $old_item['priceOld'];
        }

        if (array_key_exists('stock_status', $item) && (int) $item['stock_status'] === 0 && isset($old_item['stock_status']))
        {
            $item['stock_status'] = $old_item['stock_status'];
        }

        return $item;
    }

    /**
     * Fill the stored attribute rows ("features") from a fresh parse, only when
     * the stored item has none. Products imported while a parser dropped the
     * attributes get them on the next items update; attributes that exist
     * (and any edits to them) are never overwritten.
     */
    public static function fillMissingFeatures(array $item, $features)
    {
        if (!empty($item['features']) || empty($features) || !is_array($features))
            return $item;

        $item['features'] = array_values($features);

        return $item;
    }

    public static function getFullImgPath($img_path)
    {
        // Delegate to the hardened, traversal-safe resolver.
        return ImageHelper::getFullImgPath($img_path);
    }

    public function defaultTemplateName()
    {
        return 'data_simple';
    }

    public function viewDataPrepare($data)
    {
        if (!is_array($data) || empty($data))
        {
            return $data;
        }

        return $data;
    }

    public function getAccessToken($force = false)
    {
        $transient_name = Plugin::slug() . '-' . $this->getId() . '-access_token';
        $token = \get_transient($transient_name);

        if (!$token || $force)
        {
            list($token, $expires_in) = $this->requestAccessToken();

            \set_transient($transient_name, $token, (int) $expires_in);
        }

        return $token;
    }

    public function isFeedParser()
    {
        if ($this->getIdStatic() == ModuleManager::FEED_MODULES_PREFIX)
        {
            return true;
        }
        else
        {
            return false;
        }
    }

    public function doMultipleRequests($keyword, $query_params = array(), $is_autoupdate = false)
    {
        list($keywords, $groups) = ContentManager::prepareMultipleKeywords($keyword);

        $this->search_notice = null;
        $this->resetFailedRows();
        $results = array();
        $failed = 0;
        foreach ($keywords as $i => $keyword)
        {
            if ($i && $this->getId() == 'Amazon' && \apply_filters('cegg_amazon_one_request_per_second', true))
                sleep(1);

            try
            {
                $data = $this->doRequest($keyword, $query_params, $is_autoupdate);
            }
            catch (\Exception $e)
            {
                $kcount     = count($keywords);
                $code       = (int) $e->getCode();
                $retryable  = [408, 425, 429, 500, 502, 503, 504]; // timeouts, rate limit, transient 5xx

                // If multiple keywords AND error is retryable → skip to next keyword,
                // and remember the row so its group's old products can be kept.
                if ($kcount > 1 && in_array($code, $retryable, true))
                {
                    $failed++;
                    if (!empty($groups[$i]))
                        $this->failed_rows['groups'][] = $groups[$i];
                    else
                        $this->failed_rows['ungrouped'] = true;

                    continue;
                }

                // Otherwise, rethrow (single keyword, or non-retryable error)
                throw new \RuntimeException(
                    $this->formatErrorMessage($e->getMessage()),
                    (int) ($code ?: 0)
                );
            }

            if (!empty($groups[$i]))
            {
                foreach ($data as $key => $d)
                {
                    $data[$key]->group = $groups[$i];
                }
            }

            foreach ($data as $key => $d)
            {
                $data[$key]->module_id = $this->getId();
            }

            $results = array_merge($results, $data);
        }

        $this->failed_rows['groups'] = array_values(array_unique($this->failed_rows['groups']));
        $this->failed_rows['all'] = $keywords && $failed === count($keywords);

        $results = self::filterDuplicateItems($results);

        return $results;
    }

    /**
     * Rows the last doMultipleRequests() skipped on a retryable error:
     * 'groups' => their group names, 'ungrouped' => a skipped row had no group,
     * 'all' => every row was skipped.
     */
    protected $failed_rows = array('groups' => array(), 'ungrouped' => false, 'all' => false);

    public function getLastFailedRows(): array
    {
        return $this->failed_rows;
    }

    protected function resetFailedRows()
    {
        $this->failed_rows = array('groups' => array(), 'ungrouped' => false, 'all' => false);
    }

    /**
     * Sanitize an exception message before it is shown in the metabox search
     * results (rendered via ng-bind-html). Default: plain text, all tags
     * stripped. Modules may override to allow safe inline HTML — e.g. an
     * actionable link in an error hint.
     */
    protected function formatErrorMessage($message)
    {
        return esc_html(wp_strip_all_tags($message));
    }

    protected $search_notice = null;

    /**
     * A soft, user-facing notice about the last interactive search — guidance
     * rather than a failure (e.g. "no results, try a direct URL"). Shown as an
     * info notice in the metabox, separate from thrown errors; null when none.
     */
    public function getSearchNotice()
    {
        return $this->search_notice;
    }

    /**
     * Declarative search-filter descriptors for editor UIs (REST GET /modules).
     * Keys must match the query params the search pipeline understands.
     */
    public function getSearchFilters()
    {
        return array();
    }

    private static function filterDuplicateItems(array $items)
    {
        $results = array();

        foreach ($items as $item)
        {
            $dup = false;
            foreach ($results as $result)
            {
                if ($item->unique_id == $result->unique_id)
                {
                    $dup = true;
                    break;
                }
            }

            if (!$dup)
            {
                $results[] = $item;
            }
        }

        return $results;
    }
}
