<?php

namespace ContentEgg\application\components;

defined('\ABSPATH') || exit;

/**
 * PriceAlertLimits class file
 *
 * Abuse limits for the subscribe request. They live in transients, which need
 * no schema, so they apply on every site, including one that has not run its
 * upgrade yet. Server side only: Rehub's own forms are covered too.
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */
class PriceAlertLimits
{

    const WINDOW = 3600;
    const RESEND_WAIT = 900;

    /**
     * Attempts per window. The IP figure is loose on purpose: REMOTE_ADDR may
     * be a proxy shared by many visitors. A figure of 0 or less switches that
     * limit off.
     */
    public static function limits(): array
    {
        $limits = \apply_filters('cegg_price_alert_rate_limits', array('email' => 5, 'ip' => 20));
        $limits = is_array($limits) ? $limits : array();

        return array(
            'email' => (int) ($limits['email'] ?? 5),
            'ip' => (int) ($limits['ip'] ?? 20),
        );
    }

    public static function clientIp(): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) \wp_unslash($_SERVER['REMOTE_ADDR']) : '';

        return trim((string) \apply_filters('cegg_price_alert_client_ip', $ip));
    }

    /**
     * Counts one attempt and says whether it may go on. A refused attempt is
     * not counted, so it does not stretch the wait.
     */
    public static function allow(string $email, string $ip): bool
    {
        $limits = self::limits();

        // Hashed: a transient name must not hold an address in the clear.
        $keys = array();
        $email = strtolower(trim($email));
        if ($limits['email'] > 0 && $email !== '')
            $keys['cegg_pa_e_' . md5($email)] = $limits['email'];
        if ($limits['ip'] > 0 && $ip !== '')
            $keys['cegg_pa_i_' . md5($ip)] = $limits['ip'];

        $now = time();
        $state = array();
        foreach ($keys as $key => $max)
        {
            $s = \get_transient($key);
            // A fixed window from the first attempt, not one that slides on every try.
            if (!is_array($s) || !isset($s['count'], $s['until']) || $s['until'] <= $now)
                $s = array('count' => 0, 'until' => $now + self::WINDOW);
            if ($s['count'] >= $max)
                return false;
            $state[$key] = $s;
        }

        foreach ($state as $key => $s)
        {
            $s['count']++;
            \set_transient($key, $s, max(1, $s['until'] - $now));
        }

        return true;
    }

    /**
     * Whether a confirmation mail may go to this address again. True once per
     * wait: asking claims the slot.
     */
    public static function canResend(string $email): bool
    {
        $key = 'cegg_pa_r_' . md5(strtolower(trim($email)));
        if (\get_transient($key))
            return false;

        \set_transient($key, 1, self::RESEND_WAIT);

        return true;
    }
}
