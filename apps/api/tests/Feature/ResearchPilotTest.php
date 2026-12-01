<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ResearchPilotTest extends TestCase
{
    public function test_unapproved_or_misconfigured_pilot_cannot_reach_authentication_or_health(): void
    {
        $environment = app()->environment();
        try {
            $this->getJson('/api/v1/research-pilot/profile')->assertNotFound();
            $this->withHeader('X-TeleNapas-Mode', 'research-pilot')
                ->postJson('/api/v1/auth/patient/login', [])->assertStatus(503);
            config(['database.connections.'.config('database.default').'.url' => 'mysql://fixture@localhost/telenapas_research']);
            $this->getJson('/api/v1/health')->assertStatus(503);
            config(['database.connections.'.config('database.default').'.url' => 'mysql://fixture@localhost/telenapas_synthetic_uat_test']);
            $this->getJson('/api/v1/health')->assertStatus(503);
            config(['database.connections.'.config('database.default').'.url' => null]);
            app()->instance('env', 'research');
            $this->getJson('/api/v1/health')->assertStatus(503);
            $this->postJson('/api/v1/auth/staff/login', [])->assertStatus(503);
            config(['research_pilot.enabled' => true, 'app.debug' => false]);
            $this->getJson('/api/v1/research-pilot/profile')->assertStatus(503);
            $database = DB::connection();
            $name = $database->getDatabaseName();
            $database->setDatabaseName('telenapas_research');
            try {
                $this->getJson('/api/v1/research-pilot/profile')->assertStatus(503);
            } finally {
                $database->setDatabaseName($name);
            }
            config(['assessment.synthetic_uat' => true, 'research_pilot.export_enabled' => true]);
            $this->getJson('/api/v1/synthetic-uat/profile')->assertStatus(503);
            $this->getJson('/api/v1/research/pilot/exports/daily')->assertStatus(503);
        } finally {
            app()->instance('env', $environment);
        }
    }
}
