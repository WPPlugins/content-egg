<?php

namespace ContentEgg\application\components\pricedrops;

defined('\ABSPATH') || exit;

use ContentEgg\application\admin\GeneralConfig;
use ContentEgg\application\components\pricehistory\PriceHistoryView;
use ContentEgg\application\components\pricehistory\PriceStats;
use ContentEgg\application\helpers\TemplateHelper;

/**
 * PriceDropView class file
 *
 * The numbers and words a Price drops card shows, for all four templates.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceDropView
{
	/** "Dropped today", "Dropped yesterday", "Dropped N days ago". */
	public static function ago(string $drop_date, string $today, ?callable $t = null): string
	{
		$t = $t ?: array(TemplateHelper::class, '__');
		$days = max(0, (int) round(((int) strtotime($today . ' UTC') - (int) strtotime($drop_date . ' UTC')) / 86400));

		if ($days === 0)
		{
			return (string) call_user_func($t, 'Dropped today');
		}
		if ($days === 1)
		{
			return (string) call_user_func($t, 'Dropped yesterday');
		}

		return sprintf((string) call_user_func($t, 'Dropped %d days ago'), $days);
	}

	/** The line over a card: the 90-day low when the badge applies, else "Price drop". */
	public static function headline(array $pd, ?callable $t = null): string
	{
		$t = $t ?: array(TemplateHelper::class, '__');

		return (string) call_user_func($t, !empty($pd['lowest_90']) ? 'Lowest price in 90 days' : 'Price drop');
	}

	/** Columns of the grid: the block's, the old shortcode's `cols`, else 4; 1 to 6. */
	public static function columns(array $params): int
	{
		$cols = (int) ($params['columns'] ?? 0) ?: (int) ($params['cols'] ?? 0);

		return $cols > 0 ? min(6, $cols) : 4;
	}

	/**
	 * The loud part of a Grid or List card: the percent off, the usual price to strike
	 * through and the amount saved. All zero when the price did not fall.
	 *
	 * @return array pct (int), was (float), save (float)
	 */
	public static function deal(array $pd): array
	{
		$pct = (int) ($pd['discount'] ?? 0);
		$usual = (float) ($pd['usual'] ?? 0);
		if ($pct <= 0 || $usual <= 0)
		{
			return array('pct' => 0, 'was' => 0.0, 'save' => 0.0);
		}
		$save = (float) ($pd['saving'] ?? 0);
		if ($save <= 0)
		{
			$save = round($usual - (float) ($pd['price'] ?? 0), 2);
		}

		return array('pct' => $pct, 'was' => $usual, 'save' => max(0.0, $save));
	}

	/**
	 * Prints the price part of a Grid or List card: "26% OFF", the usual price struck
	 * through, today's price and the amount saved. A card without a discount shows the price only.
	 */
	public static function renderDeal(array $pd, string $currency, bool $compact = false): void
	{
		$d = self::deal($pd);
		$money = function ($v) use ($currency) {
			return \esc_html(TemplateHelper::formatPriceCurrency($v, $currency));
		};

		echo '<div class="cegg-pd-deal' . ($compact ? ' cegg-pd-deal--compact' : '') . '">';
		if ($d['pct'] > 0)
		{
			echo '<div class="cegg-pd-deal__off"><span class="cegg-pd-deal__pct">' . (int) $d['pct'] . '%</span>'
				. '<span class="cegg-pd-deal__lbl">' . \esc_html(TemplateHelper::__('OFF')) . '</span></div>';
		}
		echo '<div class="cegg-pd-deal__prices">';
		if ($d['was'] > 0)
		{
			$usually = sprintf(TemplateHelper::__('Usually %s'), TemplateHelper::formatPriceCurrency($d['was'], $currency));
			echo '<del class="cegg-pd-deal__was" title="' . \esc_attr($usually) . '">' . $money($d['was']) . '</del>';
		}
		echo '<div class="cegg-pd-deal__row"><span class="cegg-pd-price__now">' . $money($pd['price'] ?? 0) . '</span>';
		if ($d['save'] > 0)
		{
			echo '<span class="cegg-pd-deal__save">&#9660;' . $money($d['save']) . '</span>';
		}
		echo '</div></div></div>';
	}

	/**
	 * What a card shows, from `_price_drop` or, for an item built the old way
	 * (direction=increases, a custom query), from `_price_movers`.
	 */
	public static function fromItem(array $item): ?array
	{
		if (!empty($item['_price_drop']))
		{
			return $item['_price_drop'];
		}
		if (empty($item['_price_movers']))
		{
			return null;
		}

		$m = $item['_price_movers'];

		return array(
			'price' => (float) ($m['price'] ?? 0),
			'usual' => (float) ($m['price_old'] ?? 0),
			'discount' => (int) ($m['discount_percent'] ?? 0),
			'saving' => (float) ($m['discount_value'] ?? 0),
			// Only a drop has a drop date; the old query's price increases must not read "Dropped N days ago".
			'drop_date' => (!empty($m['price_old_date']) && (int) ($m['discount_percent'] ?? 0) > 0) ? gmdate('Y-m-d', (int) $m['price_old_date']) : '',
			'lowest_90' => false,
			'currency' => strtoupper((string) ($item['currencyCode'] ?? '')),
			'range' => array(),
			'post_url' => '',
			'spark' => '',
		);
	}

	/**
	 * The low / typical / high bar of the Price History block, over the usual
	 * range before the drop; null without a range.
	 *
	 * @return array|null zones (3 percentages), marker (percent from the left)
	 */
	public static function bar(array $pd): ?array
	{
		$r = $pd['range'] ?? array();
		foreach (array('p25', 'p50', 'p75', 'low', 'high') as $k)
		{
			if (!isset($r[$k]))
			{
				return null;
			}
		}

		$verdict = PriceStats::verdict($r, (float) $pd['price']);

		return PriceHistoryView::bar($r, (float) $pd['price'], $verdict ? $verdict['level'] : 'typical');
	}
	/**
	 * Opens the link of a card's title or picture: to the post that holds the
	 * product, or (the old way, no post) to the shop. Pair with closeLink().
	 */
	public static function openLink(array $pd, array $item, array $params, string $class): void
	{
		if (!empty($pd['post_url']))
		{
			echo '<a class="' . \esc_attr($class) . '" href="' . \esc_url($pd['post_url']) . '">';

			return;
		}

		TemplateHelper::openATag($item, $params, array('class' => $class));
	}

	public static function closeLink(array $pd): void
	{
		if (!empty($pd['post_url']))
		{
			echo '</a>';

			return;
		}

		TemplateHelper::closeATag();
	}
	/**
	 * The params for TemplateHelper::button(): a card's button is solid, in the
	 * colour of the site's Button Variant (outline-primary becomes primary).
	 * A variant chosen on the shortcode or block is kept as it is.
	 */
	public static function buttonParams(array $params, ?string $global = null): array
	{
		if (empty($params['btn_variant']))
		{
			$global = $global ?? (string) GeneralConfig::getInstance()->option('btn_variant');
			$variant = preg_replace('/^outline-/', '', trim($global));
			$params['btn_variant'] = $variant !== '' ? $variant : 'primary';
		}

		return $params;
	}
}
