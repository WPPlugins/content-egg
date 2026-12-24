<?php

namespace ContentEgg\application;

defined('\ABSPATH') || exit;

use ContentEgg\application\models\AutoblogModel;
use ContentEgg\application\components\Scheduler;
use ContentEgg\application\components\CronLock;

/**
 * AutoblogScheduler class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class AutoblogScheduler extends Scheduler
{
    const CRON_TAG = 'cegg_autoblog_cron';
    const AUTOBLOG_LIMIT = 10;
    const LOCK_NAME = 'autoblog';

    /** Refreshed after every autoblog, so a long healthy run keeps it. */
    const LOCK_TTL = 2100;

    public static function getCronTag()
    {
        return self::CRON_TAG;
    }

    public static function run()
    {
        // Overlapping runs would pick the same due autoblogs and create duplicate posts.
        if (!CronLock::acquire(self::LOCK_NAME, self::LOCK_TTL))
            return;

        try
        {
            @set_time_limit(1800);
            $params = array(
                'select' => 'id',
                'where' => 'status = 1 AND (last_run IS NULL OR TIMESTAMPDIFF(SECOND, last_run, "' . \current_time('mysql') . '") > run_frequency)',
                'order' => 'last_run  ASC',
                'limit' => self::AUTOBLOG_LIMIT
            );

            $autoblogs = AutoblogModel::model()->findAll($params);
            foreach ($autoblogs as $autoblog)
            {
                AutoblogModel::model()->run($autoblog['id']);
                CronLock::refresh(self::LOCK_NAME, self::LOCK_TTL);
            }
        }
        finally
        {
            CronLock::release(self::LOCK_NAME);
        }

        if (!AutoblogModel::isActiveAutoblogs())
            AutoblogScheduler::clearScheduleEvent();
    }

    public static function maybeAddScheduleEvent()
    {
        if (AutoblogModel::isActiveAutoblogs())
            AutoblogScheduler::addScheduleEvent();
    }
}
