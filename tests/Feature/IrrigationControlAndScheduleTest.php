<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\IrrigationLog;
use App\Models\IrrigationSchedule;
use App\Models\Media;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Services\IoT\DrawerIrrigationStateResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IrrigationControlAndScheduleTest extends TestCase
{
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private User $teacherA;

    private User $teacherB;

    private Device $deviceA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schoolA = School::create([
            'npsn' => '30300111',
            'name' => 'SMK Pertanian A',
            'slug' => 'smk-pertanian-a',
            'status' => 'active',
        ]);

        $this->schoolB = School::create([
            'npsn' => '30300222',
            'name' => 'SMK Pertanian B',
            'slug' => 'smk-pertanian-b',
            'status' => 'active',
        ]);

        SchoolLicense::create([
            'school_id' => $this->schoolA->id,
            'license_number' => 'LIC-TEST-A',
            'status' => 'active',
            'entitlement_type' => 'first_year_included',
            'start_date' => now()->subMonth(),
            'expiration_date' => now()->addYear(),
        ]);

        SchoolLicense::create([
            'school_id' => $this->schoolB->id,
            'license_number' => 'LIC-TEST-B',
            'status' => 'active',
            'entitlement_type' => 'first_year_included',
            'start_date' => now()->subMonth(),
            'expiration_date' => now()->addYear(),
        ]);

        $this->teacherA = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->schoolA->id,
            'password_changed_at' => now(),
        ]);

        $this->teacherB = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->schoolB->id,
            'password_changed_at' => now(),
        ]);

        $this->deviceA = Device::create([
            'school_id' => $this->schoolA->id,
            'code' => 'TK-IRRIG-A',
            'name' => 'Kit Irigasi A',
            'is_active' => true,
            'drawer_switch_modes' => ['1' => 'auto', '2' => 'manual', '3' => 'auto'],
        ]);
    }

    public function test_manual_watering_allows_multi_auto_slots_and_blocks_manual_table_slot(): void
    {
        $this->actingAs($this->teacherA)
            ->post('/irrigation/manual', [
                'device_id' => $this->deviceA->id,
                'media_slots' => [1, 2, 3],
                'action' => 'start',
                'duration_seconds' => 30,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('irrigation_logs', [
            'device_id' => $this->deviceA->id,
            'media_slot' => 1,
            'action' => 'start',
            'status' => 'simulated',
        ]);

        $this->assertDatabaseHas('irrigation_logs', [
            'device_id' => $this->deviceA->id,
            'media_slot' => 2,
            'action' => 'blocked',
            'status' => 'blocked_manual',
        ]);

        $this->assertDatabaseHas('irrigation_logs', [
            'device_id' => $this->deviceA->id,
            'media_slot' => 3,
            'action' => 'start',
            'status' => 'simulated',
        ]);

        $log1 = IrrigationLog::where('device_id', $this->deviceA->id)->where('media_slot', 1)->firstOrFail();
        $this->assertNotNull($log1->planned_end_at);
        $this->assertSame(30, (int) $log1->started_at->diffInSeconds($log1->planned_end_at));
    }

    public function test_manual_watering_is_idempotent_on_double_start_and_orphan_stop(): void
    {
        // Stop when slot 1 is already standby should not create an orphan stop log
        $this->actingAs($this->teacherA)
            ->postJson('/irrigation/manual', [
                'device_id' => $this->deviceA->id,
                'media_slots' => [1],
                'action' => 'stop',
            ])
            ->assertOk()
            ->assertJsonPath('result.already_stopped_slots.0', 1);

        $this->assertSame(0, IrrigationLog::count());

        // Start slot 1 twice -> only 1 start log created
        $this->actingAs($this->teacherA)
            ->postJson('/irrigation/manual', [
                'device_id' => $this->deviceA->id,
                'media_slots' => [1],
                'action' => 'start',
                'duration_seconds' => 60,
            ])
            ->assertOk()
            ->assertJsonPath('result.allowed_slots.0', 1);

        $this->actingAs($this->teacherA)
            ->postJson('/irrigation/manual', [
                'device_id' => $this->deviceA->id,
                'media_slots' => [1],
                'action' => 'start',
                'duration_seconds' => 60,
            ])
            ->assertOk()
            ->assertJsonPath('result.already_running_slots.0', 1);

        $this->assertSame(1, IrrigationLog::where('device_id', $this->deviceA->id)->where('media_slot', 1)->count());
    }

    public function test_scheduler_auto_closes_expired_manual_safety_timers(): void
    {
        $startedAt = now()->subMinutes(5);
        $plannedEndAt = now()->subMinute();

        $manualLog = IrrigationLog::create([
            'school_id' => $this->schoolA->id,
            'device_id' => $this->deviceA->id,
            'media_slot' => 1,
            'trigger_source' => 'manual_web',
            'action' => 'start',
            'status' => 'simulated',
            'started_at' => $startedAt,
            'planned_end_at' => $plannedEndAt,
            'ended_at' => null,
        ]);

        $this->artisan('irrigation:process-due')->assertExitCode(0);

        $manualLog->refresh();
        $this->assertNotNull($manualLog->ended_at);
        $this->assertSame(240, $manualLog->duration_seconds);

        $this->assertDatabaseHas('irrigation_logs', [
            'device_id' => $this->deviceA->id,
            'media_slot' => 1,
            'trigger_source' => 'manual_web',
            'action' => 'stop',
            'duration_seconds' => 240,
            'status' => 'simulated',
        ]);
    }

    public function test_state_resolver_unifies_manual_schedule_telemetry_and_switch_states(): void
    {
        Media::create([
            'school_id' => $this->schoolA->id,
            'device_id' => $this->deviceA->id,
            'media_slot' => 1,
            'name' => 'Bedeng Cabai',
            'status' => 'active',
            'plants' => ['Cabai Rawit'],
            'planted_at' => now()->subDays(10),
        ]);

        TelemetryReading::create([
            'device_id' => $this->deviceA->id,
            'media_slot' => 1,
            'provenance' => 'hardware',
            'humidity' => 64.5,
            'temperature' => 26.2,
            'recorded_at' => now()->subMinutes(2),
        ]);

        $schedule = IrrigationSchedule::create([
            'school_id' => $this->schoolA->id,
            'device_id' => $this->deviceA->id,
            'media_slot' => 3,
            'name' => 'Siram Sore',
            'schedule_type' => 'daily_fixed',
            'duration_seconds' => 30,
            'daily_times' => ['17:00'],
            'next_run_at' => now()->addHours(2),
            'is_active' => true,
        ]);

        // Active schedule watering session on slot 3
        IrrigationLog::create([
            'school_id' => $this->schoolA->id,
            'device_id' => $this->deviceA->id,
            'media_slot' => 3,
            'irrigation_schedule_id' => $schedule->id,
            'trigger_source' => 'schedule',
            'action' => 'start',
            'duration_seconds' => 30,
            'status' => 'simulated',
            'started_at' => now()->subSeconds(10),
            'ended_at' => now()->addSeconds(20),
        ]);

        $resolved = app(DrawerIrrigationStateResolver::class)->resolve($this->deviceA);

        $this->assertSame('standby', $resolved['slots'][1]['valve_state']);
        $this->assertSame(64.5, $resolved['slots'][1]['telemetry']['humidity']);
        $this->assertSame('Cabai Rawit', $resolved['slots'][1]['media']['plant_name']);

        $this->assertSame('locked_manual', $resolved['slots'][2]['valve_state']);

        $this->assertSame('watering_schedule', $resolved['slots'][3]['valve_state']);
        $this->assertTrue($resolved['slots'][3]['is_watering']);
        $this->assertSame('Siram Sore', $resolved['slots'][3]['active_session']['schedule_name']);

        $this->assertSame(2, $resolved['kpi']['auto_ready_count']);
        $this->assertSame(1, $resolved['kpi']['active_watering_count']);
    }

    public function test_schedule_multi_slot_creation_conflict_detection_and_update(): void
    {
        // Multi-slot create via JSON
        $this->actingAs($this->teacherA)
            ->postJson('/irrigation/schedules', [
                'device_id' => $this->deviceA->id,
                'media_slots' => [1, 3],
                'name' => 'Siram Pagi & Sore',
                'schedule_type' => 'daily_fixed',
                'duration_seconds' => 20,
                'daily_times' => ['07:00', '17:00'],
            ])
            ->assertCreated();

        $this->assertSame(2, IrrigationSchedule::where('device_id', $this->deviceA->id)->count());

        // Duplicate time on Media 1 must trigger validation conflict
        $this->actingAs($this->teacherA)
            ->postJson('/irrigation/schedules', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 1,
                'name' => 'Jadwal Bentrok',
                'schedule_type' => 'daily_fixed',
                'duration_seconds' => 15,
                'daily_times' => ['07:00'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('daily_times');

        // Edit existing schedule on Media 1
        $schedule = IrrigationSchedule::where('device_id', $this->deviceA->id)->where('media_slot', 1)->firstOrFail();
        $this->actingAs($this->teacherA)
            ->putJson("/irrigation/schedules/{$schedule->id}", [
                'media_slot' => 1,
                'name' => 'Siram Pagi Updated',
                'schedule_type' => 'daily_fixed',
                'duration_seconds' => 45,
                'daily_times' => ['06:30', '17:30'],
            ])
            ->assertOk();

        $this->assertDatabaseHas('irrigation_schedules', [
            'id' => $schedule->id,
            'name' => 'Siram Pagi Updated',
            'duration_seconds' => 45,
        ]);
    }

    public function test_cross_school_user_cannot_control_status_or_modify_schedules(): void
    {
        $this->actingAs($this->teacherB)
            ->post('/irrigation/manual', [
                'device_id' => $this->deviceA->id,
                'media_slots' => [1],
                'action' => 'start',
            ])
            ->assertSessionHasErrors('device_id');

        $this->actingAs($this->teacherB)
            ->getJson("/irrigation/status?device_id={$this->deviceA->id}")
            ->assertNotFound();

        $schedule = IrrigationSchedule::create([
            'school_id' => $this->schoolA->id,
            'device_id' => $this->deviceA->id,
            'media_slot' => 1,
            'name' => 'Jadwal Pagi',
            'schedule_type' => 'daily_fixed',
            'duration_seconds' => 20,
            'daily_times' => ['07:00', '17:00'],
            'is_active' => true,
        ]);

        $this->actingAs($this->teacherB)
            ->putJson("/irrigation/schedules/{$schedule->id}", [
                'media_slot' => 1,
                'name' => 'Hijack',
                'schedule_type' => 'daily_fixed',
                'duration_seconds' => 20,
                'daily_times' => ['08:00'],
            ])
            ->assertForbidden();

        $this->actingAs($this->teacherB)
            ->delete("/irrigation/schedules/{$schedule->id}")
            ->assertForbidden();
    }

    public function test_due_schedules_process_one_time_interval_and_respect_switch_guard(): void
    {
        $oneTime = IrrigationSchedule::create([
            'school_id' => $this->schoolA->id,
            'device_id' => $this->deviceA->id,
            'media_slot' => 1,
            'name' => 'Sekali Pagi',
            'schedule_type' => 'one_time',
            'duration_seconds' => 15,
            'run_at' => now()->subMinute(),
            'next_run_at' => now()->subMinute(),
            'is_active' => true,
        ]);

        $blockedInterval = IrrigationSchedule::create([
            'school_id' => $this->schoolA->id,
            'device_id' => $this->deviceA->id,
            'media_slot' => 2, // manual on physical table
            'name' => 'Tiap 10 Jam',
            'schedule_type' => 'interval',
            'duration_seconds' => 25,
            'interval_hours' => 10,
            'anchor_time' => '07:00',
            'next_run_at' => now()->subMinute(),
            'is_active' => true,
        ]);

        $this->artisan('irrigation:process-due')->assertExitCode(0);

        $this->assertFalse($oneTime->fresh()->is_active);
        $this->assertNull($oneTime->fresh()->next_run_at);

        $this->assertTrue($blockedInterval->fresh()->is_active);
        $this->assertNotNull($blockedInterval->fresh()->next_run_at);

        $this->assertDatabaseHas('irrigation_logs', [
            'irrigation_schedule_id' => $oneTime->id,
            'status' => 'simulated',
        ]);

        $this->assertDatabaseHas('irrigation_logs', [
            'irrigation_schedule_id' => $blockedInterval->id,
            'status' => 'blocked_manual',
        ]);

        $this->assertSame(2, IrrigationLog::count());
    }

    public function test_irrigation_index_page_renders_new_workstation_ui(): void
    {
        $this->actingAs($this->teacherA)
            ->get("/irrigation?device_id={$this->deviceA->id}")
            ->assertOk()
            ->assertSee('Kontrol &amp; Jadwal Penyiraman', false)
            ->assertSee('Debit Aliran Irigasi &amp; Fertigasi', false)
            ->assertSee('TK-IRRIG-A')
            ->assertSee('Workspace Kendali')
            ->assertSee('Audit Trail');
    }

    public function test_flow_rate_state_adapts_contextually_to_watering_activity(): void
    {
        TelemetryReading::create([
            'device_id' => $this->deviceA->id,
            'provenance' => 'hardware',
            'flow_rate' => 0.0,
            'recorded_at' => now()->subSeconds(15),
        ]);

        // 1. Standby with 0.0 L/min should be neutral (not a false warning)
        $this->actingAs($this->teacherA)
            ->getJson("/irrigation/status?device_id={$this->deviceA->id}")
            ->assertOk()
            ->assertJsonPath('state.flow.status', 'neutral')
            ->assertJsonPath('state.flow.label', 'Standby / Katup Tertutup')
            ->assertJsonPath('state.flow.is_watering_active', false);

        // 2. Active manual watering with 0.0 L/min should warn
        $log = IrrigationLog::create([
            'school_id' => $this->schoolA->id,
            'device_id' => $this->deviceA->id,
            'media_slot' => 1,
            'trigger_source' => 'manual_web',
            'action' => 'start',
            'duration_seconds' => 30,
            'status' => 'simulated',
            'started_at' => now()->subSeconds(5),
            'planned_end_at' => now()->addSeconds(25),
        ]);

        $this->actingAs($this->teacherA)
            ->getJson("/irrigation/status?device_id={$this->deviceA->id}")
            ->assertOk()
            ->assertJsonPath('state.flow.status', 'warning')
            ->assertJsonPath('state.flow.label', 'Aliran Nol Saat Aktif')
            ->assertJsonPath('state.flow.is_watering_active', true);

        // 3. Active watering with normal flow (4.5 L/min) should be optimal
        TelemetryReading::create([
            'device_id' => $this->deviceA->id,
            'provenance' => 'hardware',
            'flow_rate' => 4.5,
            'recorded_at' => now(),
        ]);

        $this->actingAs($this->teacherA)
            ->getJson("/irrigation/status?device_id={$this->deviceA->id}")
            ->assertOk()
            ->assertJsonPath('state.flow.status', 'optimal')
            ->assertJsonPath('state.flow.label', 'Mengalir Normal')
            ->assertJsonPath('state.flow.value', 4.5);

        $log->delete();
    }
}
