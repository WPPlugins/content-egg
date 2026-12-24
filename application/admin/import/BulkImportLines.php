<?php

namespace ContentEgg\application\admin\import;

use ContentEgg\application\models\ImportQueueModel;

defined('ABSPATH') || exit;

/**
 * BulkImportLines class file
 *
 * Splits the Bulk Import textarea into one keyword / URL per line. A line
 * longer than the queue's keyword column is set aside and counted: the insert
 * would fail and the task would silently not exist.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class BulkImportLines
{
    public const MAX_LENGTH = ImportQueueModel::KEYWORD_MAX_LENGTH;

    /**
     * @return array{0: string[], 1: int} The lines to queue and how many were too long.
     */
    public static function parse(string $raw): array
    {
        $lines = [];
        $too_long = 0;

        foreach (preg_split('/\R/u', $raw) as $line)
        {
            $line = trim($line);
            if ($line === '')
                continue;

            if (mb_strlen($line, 'UTF-8') > self::MAX_LENGTH)
                $too_long++;
            else
                $lines[] = $line;
        }

        return [$lines, $too_long];
    }
}
