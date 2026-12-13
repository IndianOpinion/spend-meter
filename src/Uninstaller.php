<?php

declare(strict_types=1);

namespace IndianOpinion\SpendMeter;

use Throwable;

/**
 * Removes every option, network option, transient and cron event the plugin
 * created, and drops the ledger table unless the "keep the ledger" setting is
 * on or SPEND_METER_KEEP_LEDGER is true. Run export first.
 */
final class Uninstaller
{
    public static function keepLedger(Plugin $plugin): bool
    {
        if (defined('SPEND_METER_KEEP_LEDGER') && true === constant('SPEND_METER_KEEP_LEDGER')) {
            return true;
        }

        return $plugin->settings()->all()['keep_ledger'];
    }

    /**
     * Delete transients whose names are not known in advance: the logger's
     * throttle keys (spend_meter_log_*, one per kind) and the settings
     * screen's flash notice (spend_meter_flash_*, one per user), plus any
     * spend_meter_* site transient left from an earlier day.
     *
     * They live in each site's options table (and in sitemeta for site
     * transients on multisite), so they are removed by name prefix. With a
     * persistent object cache they are not in the database at all and expire
     * on their own within ten minutes.
     *
     * @param array<int, int> $blogIds
     */
    public static function deleteTransientRows(array $blogIds): void
    {
        global $wpdb;
        if (!is_object($wpdb)) {
            return;
        }
        foreach (['prepare', 'query', 'esc_like', 'get_blog_prefix'] as $method) {
            if (!method_exists($wpdb, $method)) {
                return;
            }
        }
        $like = static fn (string $prefix): string => $wpdb->esc_like($prefix) . '%';
        $tables = [];
        foreach ($blogIds as $blogId) {
            $tables[] = $wpdb->get_blog_prefix($blogId) . 'options';
        }
        $prefixes = ['_transient_spend_meter_', '_transient_timeout_spend_meter_'];
        if (!is_multisite()) {
            $prefixes[] = '_site_transient_spend_meter_';
            $prefixes[] = '_site_transient_timeout_spend_meter_';
        }
        $where = implode(' OR ', array_fill(0, count($prefixes), 'option_name LIKE %s'));
        foreach (array_unique($tables) as $table) {
            $sql = $wpdb->prepare('DELETE FROM `' . $table . '` WHERE ' . $where, ...array_map($like, $prefixes));
            if (is_string($sql)) {
                $wpdb->query($sql);
            }
        }
        if (is_multisite() && isset($wpdb->sitemeta) && is_string($wpdb->sitemeta)) {
            $sql = $wpdb->prepare(
                'DELETE FROM `' . $wpdb->sitemeta . '` WHERE meta_key LIKE %s OR meta_key LIKE %s',
                $like('_site_transient_spend_meter_'),
                $like('_site_transient_timeout_spend_meter_')
            );
            if (is_string($sql)) {
                $wpdb->query($sql);
            }
        }
    }

    public static function run(Plugin $plugin): void
    {
        $keep = self::keepLedger($plugin);
        Cron::unschedule();
        foreach (Options::all() as $name) {
            Options::delete($name);
            delete_option($name);
        }
        $blogIds = [(int) get_current_blog_id()];
        if (is_multisite() && function_exists('get_sites')) {
            $blogIds = array_map('intval', (array) get_sites(['fields' => 'ids', 'number' => 0]));
        }
        $clock = $plugin->clock();
        foreach ($blogIds as $blogId) {
            delete_site_transient('spend_meter_summary_' . $blogId);
            wp_cache_delete('spend_meter_summary_' . $blogId, 'spend_meter');
            delete_site_transient(Decision::networkCacheKey($clock->day(), $blogId));
        }
        delete_site_transient('spend_meter_summary_network');
        self::deleteTransientRows($blogIds);
        if (!$keep) {
            try {
                $plugin->store()->drop();
            } catch (Throwable $e) {
                Logger::error('uninstall', 'ledger table could not be dropped: ' . $e->getMessage());
            }
        }
    }
}
