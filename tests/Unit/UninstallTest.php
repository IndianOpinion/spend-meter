<?php

declare(strict_types=1);

namespace IndianOpinion\SpendMeter\Tests\Unit;

use IndianOpinion\SpendMeter\Cron;
use IndianOpinion\SpendMeter\Options;
use IndianOpinion\SpendMeter\Plugin;
use IndianOpinion\SpendMeter\Logger;
use IndianOpinion\SpendMeter\Tests\Support\TransientWpdb;
use IndianOpinion\SpendMeter\Tests\TestCase;
use IndianOpinion\SpendMeter\Uninstaller;
use WpStub;

/**
 * Uninstall and deactivation: section 6.
 */
final class UninstallTest extends TestCase
{
    public function testT75UninstallRemovesOptionsAndTable(): void
    {
        $this->price('acme', 'text-1', '2', '8');
        $this->setCaps('1');
        $this->plugin->kill()->setPurpose('x', true, 'cli');
        $this->check();
        $this->plugin->widget()->summary(1);
        Cron::schedule();
        $this->assertNotEmpty(WpStub::$cron);
        Uninstaller::run($this->plugin);
        foreach (Options::all() as $name) {
            $this->assertArrayNotHasKey($name, WpStub::$options, $name);
        }
        $this->assertSame([], WpStub::$cron);
        $this->assertSame([], array_filter(array_keys(WpStub::$transients), static fn (string $k): bool => str_contains($k, 'spend_meter_summary')));
        $this->assertTrue($this->store->dropped);
    }

    public function testT75KeepsTheTableWhenAsked(): void
    {
        $this->plugin->settings()->save(['keep_ledger' => true], false);
        $this->refresh();
        Uninstaller::run($this->plugin);
        $this->assertFalse($this->store->dropped);
        $this->assertArrayNotHasKey(Options::SETTINGS, WpStub::$options);
    }

    public function testDeactivationRemovesCronOnly(): void
    {
        Plugin::activate();
        $this->assertArrayHasKey(Cron::HOURLY, WpStub::$cron);
        $this->assertArrayHasKey(Cron::DAILY, WpStub::$cron);
        do_action('deactivate_spend-meter');
        $this->assertSame([], WpStub::$cron);
        $this->assertArrayHasKey(Options::DB_VERSION, WpStub::$options);
        $this->assertFalse($this->store->dropped);
    }

    public function testMultisiteUninstallRemovesNetworkOptions(): void
    {
        WpStub::$multisite = true;
        WpStub::$sites = [1, 2];
        $this->refresh();
        Options::set(Options::CAPS, ['network' => ['day' => 1, 'month' => null]]);
        set_site_transient('spend_meter_summary_2', ['x'], 60);
        Uninstaller::run($this->plugin);
        $this->assertSame([], WpStub::$siteOptions);
        $this->assertFalse(get_site_transient('spend_meter_summary_2'));
    }

    public function testIssue13UninstallRemovesLoggerAndFlashTransients(): void
    {
        global $wpdb;
        $wpdb = new TransientWpdb();
        try {
            Logger::setSink(static function (string $line): void {
            });
            Logger::error('caps_corrupt', 'x');
            set_transient('spend_meter_flash_7', ['ok' => true], 300);
            set_site_transient('spend_meter_network_2026-11-13_1', ['day' => 1, 'month' => 1], 60);
            set_transient('other_plugin_flag', 1, 60);
            $this->assertNotFalse(get_transient('spend_meter_log_' . substr(md5('caps_corrupt'), 0, 12)));
            Uninstaller::run($this->plugin);
            $left = array_filter(array_keys(WpStub::$transients), static fn (string $k): bool => str_contains($k, 'spend_meter'));
            $this->assertSame([], array_values($left));
            $this->assertSame(1, get_transient('other_plugin_flag'));
            $this->assertCount(1, $wpdb->queries);
            $this->assertStringContainsString('DELETE FROM `wp_options`', $wpdb->queries[0]);
            $this->assertStringContainsString('_transient\\\\_timeout\\\\_spend\\\\_meter\\\\_%', $wpdb->queries[0]);
        } finally {
            $wpdb = null;
        }
    }

    public function testIssue13MultisiteSweepCoversEverySiteAndSitemeta(): void
    {
        global $wpdb;
        $wpdb = new TransientWpdb();
        try {
            WpStub::$multisite = true;
            WpStub::$sites = [1, 3];
            $this->refresh();
            Uninstaller::run($this->plugin);
            $this->assertCount(3, $wpdb->queries);
            $this->assertStringContainsString('`wp_options`', $wpdb->queries[0]);
            $this->assertStringContainsString('`wp_3_options`', $wpdb->queries[1]);
            $this->assertStringContainsString('DELETE FROM `wp_sitemeta` WHERE meta_key LIKE', $wpdb->queries[2]);
        } finally {
            $wpdb = null;
        }
    }

    public function testIssue13SweepIsSkippedWithoutWpdb(): void
    {
        global $wpdb;
        $wpdb = null;
        set_transient('spend_meter_flash_7', ['ok' => true], 300);
        Uninstaller::run($this->plugin);
        $this->assertTrue($this->store->dropped);
    }
}
