<?php

declare(strict_types=1);

namespace IndianOpinion\SpendMeter\Tests\Unit;

use IndianOpinion\SpendMeter\Decision;
use IndianOpinion\SpendMeter\Options;
use IndianOpinion\SpendMeter\Tests\TestCase;
use WpStub;

/**
 * Deleting a site on multisite removes its caps entry and cached figures,
 * and keeps its ledger rows (#19).
 */
final class SiteDeletionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        WpStub::$multisite = true;
        WpStub::$sites = [1, 2, 3];
        $this->refresh();
    }

    public function testIssue19DeletingASiteDropsItsCapsAndCaches(): void
    {
        $caps = $this->plugin->caps();
        $caps->set('site', 3, null, 123456, 654321);
        $caps->set('purpose', 3, 'summary', 5, null);
        $caps->set('site', 2, null, 7, null);
        $caps->set('network', 0, null, 99, null);
        set_site_transient('spend_meter_summary_3', ['canary' => true], 300);
        set_site_transient('spend_meter_summary_2', ['keep' => true], 300);
        $networkKey = Decision::networkCacheKey($this->clock->day(), 3);
        set_site_transient($networkKey, ['day' => 1, 'month' => 1], 60);
        $site = new \stdClass();
        $site->blog_id = '3';

        do_action('wp_uninitialize_site', $site);

        $all = $caps->all();
        $this->assertArrayNotHasKey(3, $all['sites']);
        $this->assertSame(7, $all['sites'][2]['day']);
        $this->assertSame(99, $all['network']['day']);
        $this->assertFalse(get_site_transient('spend_meter_summary_3'));
        $this->assertFalse(get_site_transient($networkKey));
        $this->assertSame(['keep' => true], get_site_transient('spend_meter_summary_2'));
        $this->assertArrayNotHasKey(3, (array) (Options::get(Options::CAPS, [])['sites'] ?? []));
    }

    public function testIssue19LedgerRowsOfTheDeletedSiteStay(): void
    {
        WpStub::$blogId = 3;
        $this->record(['purpose' => 'summary', 'caller' => 'b', 'provider' => 'acme', 'model' => 'text-1']);
        $before = count($this->store->all());
        $this->assertGreaterThan(0, $before);
        $site = new \stdClass();
        $site->blog_id = 3;
        do_action('wp_uninitialize_site', $site);
        $this->assertCount($before, $this->store->all());
    }

    public function testIssue19UnknownArgumentIsIgnored(): void
    {
        $this->plugin->caps()->set('site', 3, null, 1, null);
        do_action('wp_uninitialize_site', 'nonsense');
        $this->assertArrayHasKey(3, $this->plugin->caps()->all()['sites']);
    }
}
