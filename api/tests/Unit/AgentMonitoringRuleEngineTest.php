<?php

namespace Tests\Unit;

use App\Helpers\AgentMonitoringRuleEngine;
use App\Helpers\LogSheetResourceRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AgentMonitoringRuleEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_rule_engine_detects_compliance_violation(): void
    {
        $this->createMasterLocation();
        $id = DB::table('log_sheet_wtp')->insertGetId([
            'lokasi' => 'LOC001',
            'operator_name' => 'Operator A',
            'ph' => 9.2,
        ], 'log_id');

        $definition = LogSheetResourceRegistry::find('wtp');
        $row = DB::table('log_sheet_wtp')->where('log_id', $id)->first();
        AgentMonitoringRuleEngine::analyzeAndStore('wtp', $definition, $row, ['ph']);

        $this->assertDatabaseHas('agent_monitoring_events', [
            'parameter' => 'ph',
            'status' => 'critical',
            'severity' => 'high',
        ]);
    }

    public function test_rule_engine_detects_missing_value(): void
    {
        $this->createMasterLocation();
        $id = DB::table('log_sheet_wtp')->insertGetId([
            'lokasi' => 'LOC001',
            'operator_name' => 'Operator A',
            'ph' => null,
        ], 'log_id');

        $definition = LogSheetResourceRegistry::find('wtp');
        $row = DB::table('log_sheet_wtp')->where('log_id', $id)->first();
        AgentMonitoringRuleEngine::analyzeAndStore('wtp', $definition, $row, ['ph']);

        $this->assertDatabaseHas('agent_monitoring_events', [
            'parameter' => 'ph',
            'status' => 'missing',
            'severity' => 'medium',
        ]);
    }

    public function test_rule_engine_detects_outlier_shift_change(): void
    {
        $this->createMasterLocation();
        DB::table('log_sheet_wtp')->insert([
            'lokasi' => 'LOC001',
            'operator_name' => 'Operator A',
            'cond' => 10,
        ]);
        $id = DB::table('log_sheet_wtp')->insertGetId([
            'lokasi' => 'LOC001',
            'operator_name' => 'Operator A',
            'cond' => 20,
        ], 'log_id');

        $definition = LogSheetResourceRegistry::find('wtp');
        $row = DB::table('log_sheet_wtp')->where('log_id', $id)->first();
        AgentMonitoringRuleEngine::analyzeAndStore('wtp', $definition, $row, ['cond']);

        $this->assertDatabaseHas('agent_monitoring_events', [
            'parameter' => 'cond',
            'status' => 'outlier',
            'severity' => 'medium',
        ]);
    }

    public function test_rule_engine_returns_no_event_for_normal_value(): void
    {
        $this->createMasterLocation();
        $id = DB::table('log_sheet_wtp')->insertGetId([
            'lokasi' => 'LOC001',
            'operator_name' => 'Operator A',
            'ph' => 7.2,
        ], 'log_id');

        $definition = LogSheetResourceRegistry::find('wtp');
        $row = DB::table('log_sheet_wtp')->where('log_id', $id)->first();
        AgentMonitoringRuleEngine::analyzeAndStore('wtp', $definition, $row, ['ph']);

        $this->assertDatabaseCount('agent_monitoring_events', 0);
    }

    private function createMasterLocation(): void
    {
        DB::table('master_locations')->insert([
            'location_code' => 'LOC001',
            'location_name' => 'DM WATER',
            'ph_min' => 6.5,
            'ph_max' => 8.5,
            'cond_max' => 100,
        ]);
    }
}
