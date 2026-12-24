<?php

namespace ContentEgg\application\components;

defined('\ABSPATH') || exit;

/**
 * CronLock class file
 *
 * Mutual exclusion for background jobs.
 *
 * WP-Cron does not guarantee that an event runs once: several requests that
 * arrive in the same second (a cache preload, a crawler burst, a server cron
 * plus visitor traffic) can each read the cron array before any of them has
 * rescheduled the event, and all of them run it. A get_transient() /
 * set_transient() pair does not stop that: every process passes the check
 * before any of them writes the flag.
 *
 * The lock is one wp_options row. Taking it is a single INSERT IGNORE, which
 * the UNIQUE option_name key makes atomic: exactly one process inserts the
 * row. The row holds "<expires>|<token>", so a lock left behind by a process
 * that died is taken over once it expires (compare-and-swap on the old value),
 * and a process can only refresh or release a lock that it still owns.
 *
 * The row is written and read with $wpdb directly, never through get_option(),
 * so a persistent object cache cannot serve a stale lock state.
 *
 * A lock must never stop a job for good, so two cases fail open:
 * - a process that dies on a fatal error or exit() releases its locks from a
 *   shutdown function (a process killed outright waits out the TTL);
 * - when the row cannot be inserted at all (a database error, not a held
 *   lock), the job runs unlocked and the error is logged once a day.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
final class CronLock
{
    const OPTION_PREFIX = 'cegg_cronlock_';

    /** Lock values owned by this process, keyed by lock name. */
    private static $owned = array();

    private static $shutdownRegistered = false;

    /**
     * Takes the lock for $ttl seconds. Returns false only when another
     * process holds it.
     */
    public static function acquire(string $name, int $ttl): bool
    {
        global $wpdb;

        $key = self::optionName($name);
        $value = self::newValue($ttl);

        $inserted = self::insert($key, $value);
        if ($inserted === true)
            return self::own($name, $value);

        $current = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key));

        if ($current === null)
        {
            // The insert failed with an error, not because the row exists
            // (e.g. a damaged options table): run unlocked rather than never.
            if ($inserted === null)
                return self::failOpen($name);

            // Released between our insert and our read: one more try.
            $inserted = self::insert($key, $value);
            if ($inserted === true)
                return self::own($name, $value);

            return $inserted === null ? self::failOpen($name) : false;
        }

        if (self::expiresAt($current) > time())
            return false;

        // Expired: take it over, unless another process took it first.
        $taken = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            $value,
            $key,
            $current
        ));

        return $taken === 1 ? self::own($name, $value) : false;
    }

    /**
     * Extends a lock this process owns to $ttl seconds from now. Returns
     * false, and forgets the lock, when it has been lost to another process.
     */
    public static function refresh(string $name, int $ttl): bool
    {
        global $wpdb;

        if (!isset(self::$owned[$name]))
            return false;

        $key = self::optionName($name);
        $old = self::$owned[$name];
        $value = self::newValue($ttl);

        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            $value,
            $key,
            $old
        ));

        if ($updated === 1)
            return self::own($name, $value);

        // MySQL reports 0 rows for an UPDATE that changes nothing, so a
        // refresh within the same second still needs to confirm ownership.
        $current = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key));
        if ($current === $old)
            return true;

        unset(self::$owned[$name]);
        return false;
    }

    /** Releases the lock if this process still owns it. */
    public static function release(string $name): void
    {
        global $wpdb;

        if (!isset(self::$owned[$name]))
            return;

        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            self::optionName($name),
            self::$owned[$name]
        ));

        unset(self::$owned[$name]);
    }

    /** Removes the lock whoever owns it, e.g. when a queue is stopped. */
    public static function clear(string $name): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", self::optionName($name)));
        unset(self::$owned[$name]);
    }

    /** Releases every lock this process still owns. Runs at shutdown. */
    public static function releaseAll(): void
    {
        foreach (array_keys(self::$owned) as $name)
            self::release((string) $name);
    }

    /** Removes every lock row, for uninstall. */
    public static function clearAll(): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like(self::OPTION_PREFIX) . '%'
        ));
        self::$owned = array();
    }

    public static function isOwned(string $name): bool
    {
        return isset(self::$owned[$name]);
    }

    /**
     * Inserts the lock row: true for the one process that created it, false
     * when the row already exists, null on a database error.
     *
     * @phpstan-impure
     */
    private static function insert(string $key, string $value): ?bool
    {
        global $wpdb;

        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
            $key,
            $value
        ));

        if ($inserted === false)
            return null;

        return $inserted === 1;
    }

    private static function own(string $name, string $value): bool
    {
        self::$owned[$name] = $value;

        if (!self::$shutdownRegistered)
        {
            register_shutdown_function(array(__CLASS__, 'releaseAll'));
            self::$shutdownRegistered = true;
        }

        return true;
    }

    private static function failOpen(string $name): bool
    {
        global $wpdb;

        $flag = 'cegg_cronlock_error_logged_' . $name;
        if (!\get_transient($flag))
        {
            \set_transient($flag, 1, DAY_IN_SECONDS);
            error_log('Content Egg: cannot create the "' . $name . '" cron lock, running without it. Database error: ' . $wpdb->last_error);
        }

        return true;
    }

    private static function optionName(string $name): string
    {
        return self::OPTION_PREFIX . $name;
    }

    private static function newValue(int $ttl): string
    {
        return (time() + max(1, $ttl)) . '|' . bin2hex(random_bytes(8));
    }

    private static function expiresAt(string $value): int
    {
        return (int) strtok($value, '|');
    }
}
