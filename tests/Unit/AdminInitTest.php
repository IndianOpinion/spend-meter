<?php

declare(strict_types=1);

namespace IndianOpinion\SpendMeter\Tests\Unit;

use IndianOpinion\SpendMeter\Cron;
use IndianOpinion\SpendMeter\Options;
use IndianOpinion\SpendMeter\Schema;
use IndianOpinion\SpendMeter\Tests\TestCase;
use WpStub;

/**
 * admin_init self-heal (schema install and cron) runs only for a user who
 * can manage spend-meter (#17).
 */
final class AdminInitTest extends TestCase
{
    private function pending(): void
    {
        Options::delete(Options::DB_VERSION);
        delete_option(Options::DB_VERSION);
        Cron::unschedule();
        $this->assertSame([], WpStub::$cron);
    }

    public function testIssue17AnonymousAdminAjaxChangesNothing(): void
    {
        $this->pending();
        WpStub::$userId = 0;
        WpStub::$caps = [];
        do_action('admin_init');
        $this->assertSame([], WpStub::$cron);
        $this->assertFalse(Options::get(Options::DB_VERSION, false));
    }

    public function testIssue17SubscriberAndAuthorChangeNothing(): void
    {
        $this->pending();
        WpStub::$userId = 5;
        WpStub::$caps = ['read' => true, 'edit_posts' => true, 'publish_posts' => true];
        do_action('admin_init');
        $this->assertSame([], WpStub::$cron);
        $this->assertFalse(Options::get(Options::DB_VERSION, false));
    }

    public function testIssue17AdministratorStillHeals(): void
    {
        $this->pending();
        do_action('admin_init');
        $this->assertArrayHasKey(Cron::HOURLY, WpStub::$cron);
        $this->assertArrayHasKey(Cron::DAILY, WpStub::$cron);
        $this->assertSame(Schema::VERSION, Options::get(Options::DB_VERSION));
    }

    public function testIssue17ActivatePluginsAloneIsEnough(): void
    {
        $this->pending();
        WpStub::$caps = ['activate_plugins' => true];
        do_action('admin_init');
        $this->assertArrayHasKey(Cron::HOURLY, WpStub::$cron);
    }
}
