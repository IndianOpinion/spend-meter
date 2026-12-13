<?php

declare(strict_types=1);

namespace IndianOpinion\SpendMeter\Tests\Unit;

use IndianOpinion\SpendMeter\Admin\Notices;
use IndianOpinion\SpendMeter\Tests\TestCase;
use IndianOpinion\SpendMeter\Uninstaller;
use WpStub;

/**
 * The "no prices loaded" notice can be dismissed per user (#14).
 */
final class NoticesTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    private function dismissRequest(string $notice = 'no_prices'): array
    {
        return ['action' => Notices::DISMISS_ACTION, 'notice' => $notice, '_wpnonce' => wp_create_nonce(Notices::DISMISS_ACTION)];
    }

    public function testIssue14NoPricesNoticeHasADismissLink(): void
    {
        $html = Notices::html($this->plugin);
        $this->assertStringContainsString('no prices loaded', $html);
        $this->assertStringContainsString('action=' . Notices::DISMISS_ACTION, $html);
        $this->assertStringContainsString('notice=no_prices', $html);
        $this->assertStringContainsString('_wpnonce=', $html);
    }

    public function testIssue14DismissalIsPerUserAndSurvivesReloads(): void
    {
        $this->assertTrue(Notices::processDismiss($this->dismissRequest()));
        $this->assertStringNotContainsString('no prices loaded', Notices::html($this->plugin));
        $this->assertStringNotContainsString('no prices loaded', Notices::html($this->plugin));
        WpStub::$userId = 2;
        $this->assertStringContainsString('no prices loaded', Notices::html($this->plugin));
    }

    public function testIssue14NoticeReturnsWhenTheConditionClearsAndComesBack(): void
    {
        Notices::processDismiss($this->dismissRequest());
        $this->price('acme', 'text-1', '2', '8');
        $this->assertStringNotContainsString('no prices loaded', Notices::html($this->plugin));
        $this->assertSame([], WpStub::$userMeta[1] ?? []);
        $this->plugin->prices()->unsetOverride('acme', 'text-1');
        $this->plugin->resetPrices();
        $this->assertStringContainsString('no prices loaded', Notices::html($this->plugin));
    }

    public function testIssue14DismissNeedsNonceCapabilityAndAKnownNotice(): void
    {
        $bad = $this->dismissRequest();
        $bad['_wpnonce'] = 'wrong';
        $this->assertFalse(Notices::processDismiss($bad));
        $this->assertFalse(Notices::processDismiss($this->dismissRequest('schema')));
        $this->assertFalse(Notices::processDismiss($this->dismissRequest('anything')));
        WpStub::$caps = ['read' => true];
        $this->assertFalse(Notices::processDismiss($this->dismissRequest()));
        $this->assertSame([], WpStub::$userMeta);
    }

    public function testIssue14HookIsRegisteredAndUninstallRemovesTheMeta(): void
    {
        $this->assertTrue(has_action('admin_post_' . Notices::DISMISS_ACTION));
        Notices::processDismiss($this->dismissRequest());
        $this->assertNotEmpty(WpStub::$userMeta[1][Notices::USER_META] ?? null);
        Uninstaller::run($this->plugin);
        $this->assertArrayNotHasKey(Notices::USER_META, WpStub::$userMeta[1] ?? []);
    }
}
