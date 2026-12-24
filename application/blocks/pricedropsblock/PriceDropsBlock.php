<?php

namespace ContentEgg\application\blocks\pricedropsblock;

defined('\ABSPATH') || exit;

use ContentEgg\application\components\pricedrops\LegacyMovers;
use ContentEgg\application\components\pricedrops\PriceDropIndex;
use ContentEgg\application\components\pricedrops\PriceDropsQuery;
use ContentEgg\application\components\ShortcodeAtts;
use ContentEgg\application\components\WidgetTemplateManager;

/**
 * PriceDropsBlock class file
 *
 * "Price drops": products that cost less than they usually do, as a block, as
 * [content-egg-price-drops], as the old [content-egg-price-movers] and in the
 * classic widget. One render path for all of them (build()).
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceDropsBlock
{
	const EDITOR_HANDLE = 'content-egg-price-drops-editor';
	const TEMPLATES = array('grid', 'chart', 'verdict', 'list');
	const WIDGET_SLUG = 'cegg_price_movers';

	public static function initAction(): void
	{
		self::registerShortcodes();
		\register_block_type('content-egg/price-drops', array(
			'editor_script' => self::EDITOR_HANDLE,
			// View + editor handles, not 'style': style handles load on every page.
			'view_style_handles' => array('cegg-bootstrap5', 'cegg-products'),
			'editor_style_handles' => array('cegg-bootstrap5', 'cegg-products'),
			'render_callback' => array(__CLASS__, 'render'),
			'attributes' => self::attributes(),
		));
		\add_action('enqueue_block_editor_assets', array(__CLASS__, 'enqueueEditor'));
	}

	public static function enqueueEditor(): void
	{
		$asset_file = __DIR__ . '/block.asset.php';
		$asset = file_exists($asset_file) ? require $asset_file : array('dependencies' => array(), 'version' => false);
		$deps = array_values(array_unique(array_merge(array('wp-blocks', 'wp-i18n', 'wp-element', 'wp-block-editor', 'wp-components'), (array) $asset['dependencies'])));

		\wp_register_script(self::EDITOR_HANDLE, \plugins_url('block.js', __FILE__), $deps, $asset['version']);
	}

	public static function attributes(): array
	{
		return array(
			'template' => array('type' => 'string', 'default' => 'grid'),
			'limit' => array('type' => 'integer', 'default' => 8),
			'columns' => array('type' => 'integer', 'default' => 4),
			'dropped_within' => array('type' => 'integer', 'default' => 60),
			'min_discount' => array('type' => 'integer', 'default' => 5),
			'sort' => array('type' => 'string', 'default' => 'discount'),
			'categories' => array('type' => 'string', 'default' => ''),
			'tags' => array('type' => 'string', 'default' => ''),
			'include_modules' => array('type' => 'string', 'default' => ''),
			'exclude_modules' => array('type' => 'string', 'default' => ''),
			'chart' => array('type' => 'boolean', 'default' => false),
			'link_to' => array('type' => 'string', 'default' => 'post'),
		);
	}

	/** The block's render callback and both shortcodes' (with their own default template). */
	public static function render($atts = array(), $content = ''): string
	{
		return self::build(is_array($atts) ? $atts : array(), false);
	}

	public static function registerShortcodes(): void
	{
		\add_shortcode('content-egg-price-drops', function ($atts) {
			return self::build(array_merge(array('template' => 'grid'), is_array($atts) ? $atts : array()), true);
		});
		// The old tag keeps the old default layout.
		\add_shortcode('content-egg-price-movers', function ($atts) {
			return self::build(array_merge(self::legacyDefaults(), is_array($atts) ? $atts : array()), true);
		});
	}

	/**
	 * What the old [content-egg-price-movers] tag and the classic widget start from:
	 * the list look, and every link to the shop, as the old cards had.
	 */
	public static function legacyDefaults(): array
	{
		return array('template' => 'list', 'link_to' => 'shop');
	}

	/**
	 * Old Price Movers attributes (and the block's own names) as the new ones.
	 * New names win over old ones. Adds `template` (grid, chart, verdict, list
	 * or a custom/... path) and `direction` (drops or increases).
	 */
	public static function fromLegacy(array $atts): array
	{
		$a = $atts;

		if (self::blank($a, 'dropped_within') && !self::blank($a, 'last_update'))
		{
			$a['dropped_within'] = $a['last_update'];
		}
		if (self::blank($a, 'sort') && !self::blank($a, 'drop_type'))
		{
			$a['sort'] = $a['drop_type'] === 'relative' ? 'discount' : ($a['drop_type'] === 'absolute' ? 'savings' : '');
		}
		if (self::blank($a, 'columns') && !self::blank($a, 'cols'))
		{
			$a['columns'] = $a['cols'];
		}
		foreach (array('include' => 'include_modules', 'exclude' => 'exclude_modules') as $kind => $block_name)
		{
			if (self::blank($a, $kind . '_module_ids') && !self::blank($a, $block_name))
			{
				$a[$kind . '_module_ids'] = $a[$block_name];
			}
		}

		$a['template'] = self::template((string) ($a['template'] ?? ''));
		$a['direction'] = (($a['direction'] ?? '') === 'increases') ? 'increases' : 'drops';
		$a['link_to'] = (strtolower((string) ($a['link_to'] ?? '')) === 'shop') ? 'shop' : 'post';

		return $a;
	}

	/**
	 * The HTML. $is_shortcode tells the templates they sit in a post.
	 *
	 * $opts is for tests and the widget: cards (filters => cards), renderer
	 * (items, template, params, is_shortcode => string), params, rest, plus what
	 * PriceDropsQuery::find() and LegacyMovers::items() take.
	 */
	public static function build(array $atts, bool $is_shortcode, array $opts = array()): string
	{
		$a = self::fromLegacy($atts);
		$template = $a['template'];

		if ($a['direction'] === 'increases')
		{
			$items = LegacyMovers::items($a, $opts);
		}
		else
		{
			$filters = PriceDropsQuery::normalize($a, $opts['valid_modules'] ?? null);
			if ($template === 'chart')
			{
				$filters['chart'] = true;
			}
			$cards = isset($opts['cards']) ? call_user_func($opts['cards'], $filters) : PriceDropsQuery::find($filters, $opts);
			$items = PriceDropsQuery::toItems($cards);
			if ($a['link_to'] === 'shop')
			{
				// Without a post link the title and picture fall back to the shop link.
				foreach ($items as $i => $item)
				{
					$items[$i]['_price_drop']['post_url'] = '';
				}
			}
		}

		if (!$items)
		{
			return self::emptyHint($opts);
		}

		$params = isset($opts['params']) ? $opts['params'] : array_merge(ShortcodeAtts::prepare($atts), array('template' => $template));
		$params['columns'] = (int) ($a['columns'] ?? 0);

		if (isset($opts['renderer']))
		{
			return (string) call_user_func($opts['renderer'], $items, $template, $params, $is_shortcode);
		}

		return self::renderTemplate($items, $template, $params, $is_shortcode);
	}

	private static function template(string $name): string
	{
		if (strpos($name, '/') !== false)
		{
			return $name;
		}
		$name = preg_replace('/^(wdgt_)?price_movers_/', '', $name);

		return in_array($name, self::TEMPLATES, true) ? $name : 'grid';
	}

	private static function renderTemplate(array $items, string $template, array $params, bool $is_shortcode): string
	{
		$manager = WidgetTemplateManager::getInstance(self::WIDGET_SLUG);
		$view = strpos($template, '/') !== false ? $template : 'wdgt_price_movers_' . $template;
		if (!$manager->isTemplateExists($view))
		{
			$view = 'wdgt_price_movers_grid';
		}

		$manager->setParams($params);
		$manager->setItems($items);

		return (string) $manager->render($view, array(
			'items' => $items,
			'params' => $params,
			'is_shortcode' => $is_shortcode,
			'cols' => (int) ($params['cols'] ?? 0),
			'btn_text' => '',
		));
	}

	/** Nothing on the page; in the editor a line that says why. */
	private static function emptyHint(array $opts): string
	{
		$rest = $opts['rest'] ?? (defined('REST_REQUEST') && REST_REQUEST);
		if (!$rest)
		{
			return '';
		}

		return '<div class="cegg-pd-empty">' . \esc_html(sprintf(
			/* translators: %d: days of price history a product needs */
			\__('No price drops yet. Products need %d days of price history before a drop can show.', 'content-egg'),
			PriceDropIndex::minHistory()
		)) . '</div>';
	}

	private static function blank(array $a, string $key): bool
	{
		return !isset($a[$key]) || $a[$key] === '' || $a[$key] === 0 || $a[$key] === '0';
	}
}
