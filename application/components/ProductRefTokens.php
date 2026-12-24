<?php

namespace ContentEgg\application\components;

defined('\ABSPATH') || exit;

/**
 * ProductRefTokens class file
 *
 * Tokens of a `products=` / `chosen_products` list may name the post a product
 * lives in: "123/Amazon:B08XYZ" is product Amazon:B08XYZ stored in post 123.
 * Only a leading "<digits>/" followed by a composite "module_id:unique_id" is a
 * post prefix; every other token is a legacy token (composite or bare unique_id)
 * and keeps its old meaning, so unique_ids containing "/" or ":" never change
 * behavior.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class ProductRefTokens
{
    public static function parse(string $token): array
    {
        if (preg_match('~^(\d+)/(.+)$~s', $token, $m) && (int) $m[1] > 0 && ($pos = strpos($m[2], ':')) !== false)
        {
            return array(
                'post_id' => (int) $m[1],
                'module_id' => substr($m[2], 0, $pos),
                'unique_id' => substr($m[2], $pos + 1),
                'token' => $token,
            );
        }

        $pos = strpos($token, ':');

        return array(
            'post_id' => 0,
            'module_id' => $pos !== false ? substr($token, 0, $pos) : '',
            'unique_id' => $pos !== false ? substr($token, $pos + 1) : $token,
            'token' => $token,
        );
    }

    /**
     * @return array{local: string[], foreign: array<int, array<int, array{module_id: string, unique_id: string, token: string}>>}
     */
    public static function split(array $tokens): array
    {
        $local = array();
        $foreign = array();
        foreach ($tokens as $token)
        {
            $ref = self::parse((string) $token);
            if ($ref['post_id'] > 0)
            {
                $foreign[$ref['post_id']][] = array(
                    'module_id' => $ref['module_id'],
                    'unique_id' => $ref['unique_id'],
                    'token' => $ref['token'],
                );
            }
            else
                $local[] = (string) $token;
        }

        return array('local' => $local, 'foreign' => $foreign);
    }

    public static function format(int $post_id, string $module_id, string $unique_id): string
    {
        return $post_id . '/' . $module_id . ':' . $unique_id;
    }
}
