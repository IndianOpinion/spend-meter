<?php

declare(strict_types=1);

namespace IndianOpinion\SpendMeter\Admin;

use IndianOpinion\SpendMeter\Plugin;
use IndianOpinion\SpendMeter\Schema;
use Throwable;

/**
 * Admin notices: no prices loaded, ledger columns missing, price option corrupt.
 *
 * The price notices can be dismissed per user. A dismissal is stored in that
 * user's meta with a hash of the message, so the notice comes back when its
 * text changes or when the condition clears and later returns. The ledger
 * notice cannot be dismissed: every pre-spend check is denied until it is
 * fixed.
 */
final class Notices
{
    public const DISMISS_ACTION = 'spend_meter_dismiss_notice';
    public const USER_META = 'spend_meter_dismissed_notices';
    /** Notice keys a user may dismiss. */
    public const DISMISSIBLE = ['no_prices', 'prices_corrupt'];

    public static function render(): void
    {
        echo self::html(Plugin::instance()); // phpcs:ignore -- escaped in html().
    }

    /**
     * Every notice that applies now, keyed by notice name.
     *
     * @return array<string, string>
     */
    public static function entries(Plugin $plugin): array
    {
        if (!Access::allowed() && !Access::allowed(true)) {
            return [];
        }
        $out = [];
        if (!Schema::ready()) {
            try {
                $missing = $plugin->store()->missingColumns();
            } catch (Throwable) {
                $missing = [];
            }
            $out['schema'] = [] === $missing
                ? 'spend-meter: the ledger table is not installed yet. Every pre-spend check is denied until it is.'
                    . ' Visit any admin page or run "wp spend-meter status" to install it.'
                : 'spend-meter: the ledger table is missing columns (' . implode(', ', $missing) . ').'
                    . ' Every pre-spend check is denied with ledger_unavailable until this is fixed.'
                    . ' Deactivate and reactivate the plugin, or add the columns by hand.';
        }
        $prices = $plugin->prices();
        if ($prices->isEmpty()) {
            $out['no_prices'] = 'spend-meter: no prices loaded. Every model is unpriced, so every call is denied unless unpriced models are allowed.'
                . ' Import your own dated prices under Settings, Spend meter, or with "wp spend-meter prices import".';
        }
        if ($prices->corrupt()) {
            $out['prices_corrupt'] = 'spend-meter: the price override option is unreadable, so only the shipped seed is in use. Re-import your price file.';
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    public static function messages(Plugin $plugin): array
    {
        return array_values(self::entries($plugin));
    }

    public static function html(Plugin $plugin): string
    {
        $entries = self::entries($plugin);
        $dismissed = self::dismissed();
        $kept = array_intersect_key($dismissed, $entries);
        if ($kept !== $dismissed) {
            // A condition cleared: forget its dismissal so the notice shows if it returns.
            self::saveDismissed($kept);
        }
        $html = '';
        foreach ($entries as $key => $message) {
            if (!in_array($key, self::DISMISSIBLE, true)) {
                $html .= '<div class="notice notice-warning"><p>' . esc_html($message) . '</p></div>';
                continue;
            }
            if (($kept[$key] ?? null) === self::hash($message)) {
                continue;
            }
            $url = wp_nonce_url(
                add_query_arg(['action' => self::DISMISS_ACTION, 'notice' => $key], admin_url('admin-post.php')),
                self::DISMISS_ACTION
            );
            $html .= '<div class="notice notice-warning"><p>' . esc_html($message)
                . ' <a href="' . esc_url($url) . '">' . esc_html('Dismiss') . '</a></p></div>';
        }

        return $html;
    }

    public static function handleDismiss(): void
    {
        if (!self::processDismiss($_GET)) { // phpcs:ignore -- nonce checked in processDismiss().
            wp_die(esc_html('You are not allowed to do that.'), 403);
        }
        $back = wp_get_referer();
        wp_safe_redirect(is_string($back) && '' !== $back ? $back : admin_url());
        exit;
    }

    /**
     * Store a dismissal for the current user when the capability and nonce
     * checks pass and the notice is showing now.
     *
     * @param array<mixed> $request
     */
    public static function processDismiss(array $request): bool
    {
        if ((!Access::allowed() && !Access::allowed(true)) || !Access::nonceOk($request, self::DISMISS_ACTION)) {
            return false;
        }
        $key = $request['notice'] ?? null;
        if (!is_string($key) || !in_array($key, self::DISMISSIBLE, true)) {
            return false;
        }
        $entries = self::entries(Plugin::instance());
        if (isset($entries[$key])) {
            $dismissed = self::dismissed();
            $dismissed[$key] = self::hash($entries[$key]);
            self::saveDismissed($dismissed);
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    private static function dismissed(): array
    {
        $user = (int) get_current_user_id();
        if ($user <= 0) {
            return [];
        }
        $raw = get_user_meta($user, self::USER_META, true);
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $key => $hash) {
            if (is_string($key) && is_string($hash)) {
                $out[$key] = $hash;
            }
        }

        return $out;
    }

    /**
     * @param array<string, string> $dismissed
     */
    private static function saveDismissed(array $dismissed): void
    {
        $user = (int) get_current_user_id();
        if ($user <= 0) {
            return;
        }
        if ([] === $dismissed) {
            delete_user_meta($user, self::USER_META);
            return;
        }
        update_user_meta($user, self::USER_META, $dismissed);
    }

    private static function hash(string $message): string
    {
        return substr(md5($message), 0, 12);
    }
}
