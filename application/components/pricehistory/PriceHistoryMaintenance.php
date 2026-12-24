<?php

namespace ContentEgg\application\components\pricehistory;

defined('\ABSPATH') || exit;

use ContentEgg\application\admin\GeneralConfig;
use ContentEgg\application\components\pricedrops\PriceDropIndex;
use ContentEgg\application\models\PriceDropModel;
use ContentEgg\application\models\PriceHistoryModel;

/**
 * PriceHistoryMaintenance class file
 *
 * The daily job: deletes points older than the retention (keeping, for every
 * item, the point in force when the window opens) and drops the backup of the
 * old table. It waits while the move to the decimal table is running.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceHistoryMaintenance
{
	const HOOK = 'cegg_price_history_maintenance';

	public static function init(): void
	{
		\add_action(self::HOOK, array(__CLASS__, 'run'));
		\add_action('init', array(__CLASS__, 'schedule'), 20);
	}

	public static function schedule(): void
	{
		if (!\is_admin() && !\wp_doing_cron() && !(defined('WP_CLI') && WP_CLI))
		{
			return;
		}
		if (!function_exists('as_schedule_recurring_action') || !function_exists('as_has_scheduled_action'))
		{
			return;
		}

		try
		{
			if (!\as_has_scheduled_action(self::HOOK, array(), PriceHistoryMigration::GROUP))
			{
				\as_schedule_recurring_action(time() + 600, DAY_IN_SECONDS, self::HOOK, array(), PriceHistoryMigration::GROUP);
			}
		}
		catch (\Throwable $e)
		{
			return;
		}
	}

	public static function clear(): void
	{
		if (function_exists('as_unschedule_all_actions'))
		{
			\as_unschedule_all_actions(self::HOOK, null, PriceHistoryMigration::GROUP);
		}
		PriceHistoryMigration::clear();
		PriceDropIndex::clear();
	}

	public static function run(): void
	{
		$state = PriceHistoryModel::state();
		if ($state === PriceHistoryModel::STATE_COPYING)
		{
			PriceHistoryMigration::ensureScheduled();

			return;
		}
		if ($state !== PriceHistoryModel::STATE_DONE)
		{
			return;
		}

		$days = (int) GeneralConfig::getInstance()->option('price_history_days');
		if ($days > 0)
		{
			PriceHistoryModel::model()->pruneOlderThan($days);
		}

		if (PriceDropModel::schemaReady())
		{
			try
			{
				PriceDropIndex::reevaluate();
			}
			catch (\Throwable $e)
			{
				// The drops are a view of the history: never stop the cleanup below.
			}
		}

		PriceHistoryMigration::dropLegacyIfDue();
	}
}
