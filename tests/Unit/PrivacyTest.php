<?php

declare(strict_types=1);

namespace IndianOpinion\SpendMeter\Tests\Unit;

use IndianOpinion\SpendMeter\Privacy;
use IndianOpinion\SpendMeter\Tests\TestCase;
use WpStub;

/**
 * Personal data exporter and eraser for ledger rows keyed by user_id (#16).
 */
final class PrivacyTest extends TestCase
{
    private const EMAIL = 'reader@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->price('acme', 'text-1', '2', '8');
        WpStub::$usersByEmail = [self::EMAIL => 5];
    }

    private function recordAs(int $userId, string $purpose): void
    {
        WpStub::$userId = $userId;
        $this->record(['purpose' => $purpose, 'caller' => 'b', 'provider' => 'acme', 'model' => 'text-1', 'input_tokens' => 1000, 'meta' => ['job' => 'canary']]);
        WpStub::$userId = 1;
    }

    /**
     * @return array<mixed>
     */
    private function registered(string $filter): array
    {
        $out = apply_filters($filter, []);
        $this->assertIsArray($out);

        return $out;
    }

    public function testIssue16ExporterAndEraserAreRegistered(): void
    {
        $this->assertArrayHasKey(Privacy::ID, $this->registered('wp_privacy_personal_data_exporters'));
        $this->assertArrayHasKey(Privacy::ID, $this->registered('wp_privacy_personal_data_erasers'));
    }

    public function testIssue16ExportListsOnlyTheUsersRows(): void
    {
        $this->recordAs(5, 'mine');
        $this->recordAs(6, 'theirs');
        $callback = $this->registered('wp_privacy_personal_data_exporters')[Privacy::ID]['callback'];
        $result = $callback(self::EMAIL, 1);
        $this->assertTrue($result['done']);
        $this->assertCount(1, $result['data']);
        $values = array_column($result['data'][0]['data'], 'value', 'name');
        $this->assertSame('mine', $values['Purpose']);
        $this->assertStringContainsString('canary', $values['Meta']);
        $this->assertSame('0.002 USD', $values['Cost']);
        $this->assertSame(['data' => [], 'done' => true], Privacy::export('nobody@example.test'));
    }

    public function testIssue16EraseClearsUserIdAndMetaAndKeepsTheCost(): void
    {
        $this->recordAs(5, 'mine');
        $this->recordAs(6, 'theirs');
        $callback = $this->registered('wp_privacy_personal_data_erasers')[Privacy::ID]['callback'];
        $result = $callback(self::EMAIL, 1);
        $this->assertTrue($result['items_removed']);
        $this->assertFalse($result['items_retained']);
        $this->assertTrue($result['done']);
        $rows = $this->store->all();
        $this->assertNull($rows[0]['user_id']);
        $this->assertNull($rows[0]['meta']);
        $this->assertSame(self::n('0.002'), (int) $rows[0]['cost']);
        $this->assertSame(6, (int) $rows[1]['user_id']);
        $this->assertNotNull($rows[1]['meta']);
        $this->assertSame([], Privacy::export(self::EMAIL)['data']);
        $this->assertFalse(Privacy::erase(self::EMAIL)['items_removed']);
    }

    public function testIssue16SiteCanKeepTheLinkAndReportRetention(): void
    {
        $this->recordAs(5, 'mine');
        add_filter('spend_meter_privacy_erase', static fn (): bool => false);
        $result = Privacy::erase(self::EMAIL);
        $this->assertFalse($result['items_removed']);
        $this->assertTrue($result['items_retained']);
        $this->assertNotEmpty($result['messages']);
        $this->assertSame(5, (int) $this->store->all()[0]['user_id']);
    }

    public function testIssue16ErasePagesThroughManyRows(): void
    {
        for ($i = 0; $i < Privacy::PAGE + 5; $i++) {
            $this->recordAs(5, 'mine');
        }
        $first = Privacy::erase(self::EMAIL, 1);
        $this->assertFalse($first['done']);
        $second = Privacy::erase(self::EMAIL, 2);
        $this->assertTrue($second['done']);
        $this->assertSame([], Privacy::export(self::EMAIL)['data']);
    }
}
