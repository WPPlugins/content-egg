<?php

namespace ContentEgg\application\admin\import;

use ContentEgg\application\components\AffiliateFeedParserModule;
use ContentEgg\application\models\FeedProductModel;
use ContentEgg\application\models\ImportQueueModel;

defined('ABSPATH') || exit;

/**
 * FeedImportJobs class file
 *
 * Queues one import task per feed product for Feed Import > Import All and
 * counts the products that could not be queued, so the notice can say so
 * instead of reporting success for tasks that do not exist.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class FeedImportJobs
{
    /**
     * One "id:<feed product ID>" keyword per product. The task finds its
     * product by that ID, not by URL: a product URL is searched as a URL only
     * when it is valid (no spaces, ASCII only) and is split at commas like a
     * keyword list, so many real feed URLs would find nothing.
     *
     * @return string[]
     */
    public static function keywords(FeedProductModel $productModel): array
    {
        $keywords = [];
        foreach ($productModel->getAllIds() as $id)
            $keywords[] = AffiliateFeedParserModule::ID_KEYWORD_PREFIX . $id;

        return $keywords;
    }

    /**
     * @param array<int, string|null>   $keywords One keyword per feed product (see keywords()).
     * @param callable(string): int     $enqueue  Queues one keyword; returns the task ID, 0 on failure.
     * @return array{0: int, 1: int} How many were queued and how many were not.
     */
    public static function enqueueAll(array $keywords, callable $enqueue): array
    {
        $added  = 0;
        $failed = 0;

        foreach ($keywords as $keyword)
        {
            // Passed on as given: the import looks the product up by an
            // exact match on it.
            $keyword = (string) $keyword;

            // An empty keyword cannot be imported, and a longer one than the
            // column holds is rejected by the insert.
            if (trim($keyword) === '' || mb_strlen($keyword, 'UTF-8') > ImportQueueModel::KEYWORD_MAX_LENGTH)
            {
                $failed++;
                continue;
            }

            if ($enqueue($keyword) > 0)
                $added++;
            else
                $failed++;
        }

        return [$added, $failed];
    }
}
