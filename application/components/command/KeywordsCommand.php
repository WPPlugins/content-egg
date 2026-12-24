<?php

namespace ContentEgg\application\components\command;

use ContentEgg\application\components\ContentManager;
use ContentEgg\application\components\UpdateSettingsService;

defined('\ABSPATH') || exit;

/**
 * Read and write a post's auto-update keyword rows (keyword -> product group).
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class KeywordsCommand
{
    /**
     * Show a post's auto-update keyword rows for a module.
     *
     * ## OPTIONS
     *
     * <post_id>
     * : The post ID.
     *
     * <module_id>
     * : The module ID, e.g. Ebay2.
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     * ---
     *
     * ## EXAMPLES
     *
     *     wp cegg keywords get 123 Ebay2 --format=json
     */
    public function get($args, $assoc_args)
    {
        list($post_id, $module_id) = $this->target($args);
        $rows = UpdateSettingsService::getKeywordRows($post_id, $module_id);

        if (($assoc_args['format'] ?? 'table') === 'json')
        {
            \WP_CLI::line((string) \wp_json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return;
        }

        if (!$rows)
        {
            \WP_CLI::line('No keyword set.');
            return;
        }

        \WP_CLI\Utils\format_items('table', $rows, array('keyword', 'group'));
    }

    /**
     * Replace a post's auto-update keyword rows for a module.
     *
     * Rows are a JSON array: [{"keyword": "...", "group": "..."}, ...].
     * Up to 1000 rows when every row has a group, otherwise 30.
     * "," and "->" are not allowed in keywords or groups.
     *
     * ## OPTIONS
     *
     * <post_id>
     * : The post ID.
     *
     * <module_id>
     * : The module ID, e.g. Ebay2.
     *
     * [<file>]
     * : JSON file with the rows. Use "-" or omit to read from STDIN.
     *
     * [--update]
     * : Search for products right away instead of waiting for the next scheduled update.
     *
     * ## EXAMPLES
     *
     *     wp cegg keywords set 123 Ebay2 rows.json --update
     *     cat rows.json | wp cegg keywords set 123 Ebay2
     */
    public function set($args, $assoc_args)
    {
        list($post_id, $module_id) = $this->target($args);

        $source = $args[2] ?? '-';
        $json = $source === '-' ? stream_get_contents(STDIN) : @file_get_contents($source);
        if ($json === false)
            \WP_CLI::error(sprintf('Cannot read "%s".', $source));

        $rows = json_decode((string) $json, true);
        if (!is_array($rows) || ($rows && array_keys($rows) !== range(0, count($rows) - 1)))
            \WP_CLI::error('Expected a JSON array of {"keyword": "...", "group": "..."} objects.');

        $this->save($post_id, $module_id, $rows, !empty($assoc_args['update']));
    }

    /**
     * Remove a post's auto-update keyword for a module.
     *
     * ## OPTIONS
     *
     * <post_id>
     * : The post ID.
     *
     * <module_id>
     * : The module ID, e.g. Ebay2.
     *
     * ## EXAMPLES
     *
     *     wp cegg keywords clear 123 Ebay2
     */
    public function clear($args, $assoc_args)
    {
        list($post_id, $module_id) = $this->target($args);
        $this->save($post_id, $module_id, array(), false);
    }

    private function save(int $post_id, string $module_id, array $rows, bool $update)
    {
        $result = UpdateSettingsService::setKeywordRows($post_id, $module_id, $rows);
        if ($result['error'] !== '')
            \WP_CLI::error($result['error']);

        if ($result['keyword'] === '')
        {
            \WP_CLI::success(sprintf('Keyword removed for %s on post %d.', $module_id, $post_id));
            return;
        }

        $count = count(UpdateSettingsService::getKeywordRows($post_id, $module_id));
        \WP_CLI::success(sprintf('%d keyword rows saved for %s on post %d.', $count, $module_id, $post_id));

        if (!$update)
            return;

        $r = ContentManager::updateByKeyword($post_id, $module_id);
        if ($r === 1)
            \WP_CLI::success('Products updated.');
        elseif ($r === -1)
            \WP_CLI::warning('No products found.');
        else
            \WP_CLI::warning('The update did not run or failed. Products were left as they were.');
    }

    private function target(array $args): array
    {
        if (count($args) < 2)
            \WP_CLI::error('Usage: <post_id> <module_id>');

        return array((int) $args[0], (string) $args[1]);
    }
}
