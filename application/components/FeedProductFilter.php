<?php

namespace ContentEgg\application\components;

defined('\ABSPATH') || exit;

/**
 * Decides whether an incoming feed product should be saved to the local
 * database, based on a user-configured field/value list.
 *
 * Matching is a case-insensitive substring test, OR'd across all configured
 * values. An optional second rule (another field with its own value list) is
 * OR'd in as well: a product matches when either rule matches, e.g. "category
 * contains Pokémon OR title contains Riftbound". Substring rather than equality is deliberate: feed category paths
 * are hierarchical (e.g. "Party & Celebration~~Party Supplies~~Party Games"),
 * so a parent path naturally matches all of its children without the user
 * having to enumerate every leaf.
 *
 * In "include" mode a product is kept only when it matches; in "exclude" mode
 * it is kept only when it does not. With no usable values configured the
 * filter is a no-op and keeps everything.
 *
 * Stateless: safe to reuse for every row of an import run.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class FeedProductFilter
{
    public const MODE_INCLUDE = 'include';
    public const MODE_EXCLUDE = 'exclude';

    private bool $exclude;

    /** @var array<int, array{0: string, 1: string[]}> [field, lowercased non-empty needles] per rule. */
    private array $rules = array();

    public function __construct(string $field, string $mode, array $values, string $field2 = '', array $values2 = array())
    {
        $this->exclude = ($mode === self::MODE_EXCLUDE);

        $this->addRule($field, $values);
        $this->addRule($field2, $values2);
    }

    private function addRule(string $field, array $values): void
    {
        if ($field === '')
        {
            return;
        }

        $needles = array();
        foreach ($values as $value)
        {
            $value = trim((string) $value);
            if ($value === '')
            {
                continue;
            }
            $needles[] = mb_strtolower($value);
        }

        if ($needles)
        {
            $this->rules[] = array($field, $needles);
        }
    }

    /**
     * True when the product should be saved, false when it should be skipped.
     */
    public function keeps(array $product): bool
    {
        if (!$this->rules)
        {
            return true;
        }

        $matched = false;
        foreach ($this->rules as list($field, $needles))
        {
            if ($this->matches($product, $field, $needles))
            {
                $matched = true;
                break;
            }
        }

        return $this->exclude ? !$matched : $matched;
    }

    private function matches(array $product, string $field, array $needles): bool
    {
        $haystack = mb_strtolower(trim((string) ($product[$field] ?? '')));
        if ($haystack === '')
        {
            return false;
        }

        foreach ($needles as $needle)
        {
            if (mb_strpos($haystack, $needle) !== false)
            {
                return true;
            }
        }

        return false;
    }

    /**
     * True when no usable values are configured, i.e. the filter would keep
     * every product. Lets callers skip instantiating it altogether.
     */
    public function isEmpty(): bool
    {
        return !$this->rules;
    }
}
