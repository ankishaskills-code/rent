<?php

namespace Tests;

use App\Services\Sms\SmsGateway;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\FakeSmsGateway;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    protected FakeSmsGateway $sms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sms = new FakeSmsGateway;
        $this->app->instance(SmsGateway::class, $this->sms);
        if ($this->paidPlans) {
            \App\Models\Setting::updateOrCreate(['key' => 'paid_plans_enabled'], ['group' => 'billing', 'value' => true, 'is_public' => true]);
        }
    }

    /** Tests of paid plans switch them on (they start off at launch, when everything is free). */
    protected bool $paidPlans = false;
}
