<?php

namespace Tests\Feature\Security;

use App\Actions\Payment\ProcessMidtransWebhookAction;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\DeviceApiKey;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\TrainerKitInventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PhaseThreeSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_present_on_responses(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $superuser = User::factory()->create(['role' => User::ROLE_SUPERUSER, 'school_id' => null]);
        $scannerResponse = $this->actingAs($superuser)->get('/master/trainer-kits/scanner');
        $scannerResponse->assertOk();
        $scannerResponse->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');
    }

    public function test_midtrans_webhook_fails_closed_when_server_key_is_empty_and_does_not_log_signature(): void
    {
        Config::set('midtrans.server_key', '');

        $action = app(ProcessMidtransWebhookAction::class);
        $result = $action->execute([
            'order_id' => 'ORD-EMPTY-KEY',
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'signature_key' => hash('sha512', 'ORD-EMPTY-KEY20050000.00'),
            'transaction_status' => 'settlement',
        ]);

        $this->assertFalse($result['success']);
        $this->assertSame(503, $result['code']);
        $this->assertSame('not_configured', $result['status']);

        Config::set('midtrans.server_key', 'SB-Mid-server-secret-test');
        $expectedDigest = hash('sha512', 'ORD-BAD-SIG20050000.00SB-Mid-server-secret-test');

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context = []) use ($expectedDigest) {
                $serialized = $message.json_encode($context);

                return ! str_contains($serialized, $expectedDigest)
                    && ! str_contains($serialized, 'wrong-signature');
            });

        $invalid = $action->execute([
            'order_id' => 'ORD-BAD-SIG',
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'signature_key' => 'wrong-signature',
            'transaction_status' => 'settlement',
        ]);

        $this->assertFalse($invalid['success']);
        $this->assertSame(403, $invalid['code']);
    }

    public function test_device_ingest_rate_limiter_blocks_excessive_requests(): void
    {
        $school = School::create(['name' => 'SMK Rate', 'slug' => 'smk-rate-30000001', 'npsn' => '30000001', 'status' => 'active']);
        $device = Device::create(['school_id' => $school->id, 'code' => 'TK-RATE-01', 'name' => 'Kit 1', 'is_active' => true]);
        $issued = DeviceApiKey::generateForDevice($device);

        for ($i = 0; $i < 60; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.99.99.99'])
                ->postJson('/api/v1/telemetry/ingest', [
                    'soilrs485' => ['Ph' => 6.5],
                ], ['X-Device-Key' => $issued['plain_key']])->assertCreated();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.99.99.99'])
            ->postJson('/api/v1/telemetry/ingest', [
                'soilrs485' => ['Ph' => 6.5],
            ], ['X-Device-Key' => $issued['plain_key']])->assertStatus(429);
    }

    public function test_multiple_valid_devices_behind_same_nat_ip_are_not_throttled_by_auth_fail_limiter(): void
    {
        $school = School::create(['name' => 'SMK NAT Lab', 'slug' => 'smk-nat-30000003', 'npsn' => '30000003', 'status' => 'active']);
        $deviceOne = Device::create(['school_id' => $school->id, 'code' => 'TK-NAT-01', 'name' => 'Kit NAT 1', 'is_active' => true]);
        $deviceTwo = Device::create(['school_id' => $school->id, 'code' => 'TK-NAT-02', 'name' => 'Kit NAT 2', 'is_active' => true]);
        $keyOne = DeviceApiKey::generateForDevice($deviceOne);
        $keyTwo = DeviceApiKey::generateForDevice($deviceTwo);

        for ($i = 0; $i < 25; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.88.88.10'])
                ->postJson('/api/v1/telemetry/ingest', [
                    'soilrs485' => ['Ph' => 6.5],
                ], ['X-Device-Key' => $keyOne['plain_key']])->assertCreated();

            $this->withServerVariables(['REMOTE_ADDR' => '10.88.88.10'])
                ->postJson('/api/v1/telemetry/ingest', [
                    'soilrs485' => ['Ph' => 6.6],
                ], ['X-Device-Key' => $keyTwo['plain_key']])->assertCreated();
        }
    }

    public function test_invalid_device_key_attempts_are_rate_limited_without_counting_valid_requests(): void
    {
        $school = School::create(['name' => 'SMK Fail Auth', 'slug' => 'smk-fail-30000004', 'npsn' => '30000004', 'status' => 'active']);
        $device = Device::create(['school_id' => $school->id, 'code' => 'TK-FAIL-01', 'name' => 'Kit Fail 1', 'is_active' => true]);
        $issued = DeviceApiKey::generateForDevice($device);

        // Valid requests must not burn the failure-only quota
        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.88.88.20'])
                ->postJson('/api/v1/telemetry/ingest', [
                    'soilrs485' => ['Ph' => 6.5],
                ], ['X-Device-Key' => $issued['plain_key']])->assertCreated();
        }

        // First 30 invalid attempts return 401
        for ($i = 0; $i < 30; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.88.88.20'])
                ->postJson('/api/v1/telemetry/ingest', [
                    'soilrs485' => ['Ph' => 6.5],
                ], ['X-Device-Key' => 'invalid-device-key'])->assertUnauthorized();
        }

        // 31st invalid attempt triggers 429 with Retry-After header
        $blocked = $this->withServerVariables(['REMOTE_ADDR' => '10.88.88.20'])
            ->postJson('/api/v1/telemetry/ingest', [
                'soilrs485' => ['Ph' => 6.5],
            ], ['X-Device-Key' => 'invalid-device-key']);

        $blocked->assertStatus(429);
        $blocked->assertHeader('Retry-After');
    }

    public function test_kiosk_rate_limiter_is_scoped_per_device_and_separated_from_kit_spec(): void
    {
        $school = School::create(['name' => 'SMK Kiosk Lab', 'slug' => 'smk-kiosk-30000005', 'npsn' => '30000005', 'status' => 'active']);
        $device1 = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-KIOSK-01',
            'name' => 'Kiosk 1',
            'is_active' => true,
        ]);
        $device1->forceFill(['kiosk_token' => 'kiosk-secret-one'])->save();

        $device2 = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-KIOSK-02',
            'name' => 'Kiosk 2',
            'is_active' => true,
        ]);
        $device2->forceFill(['kiosk_token' => 'kiosk-secret-two'])->save();

        SchoolSetting::updateOrCreate(
            ['school_id' => $school->id],
            ['kiosk_pin_hash' => Hash::make('123456')]
        );
        TrainerKitInventory::create([
            'serial_number' => 'BTK-SPEC-RATE-01',
            'model_name' => 'Bitanic Trainer Kit v2.0',
            'status' => TrainerKitInventory::STATUS_ACTIVATED,
            'school_id' => $school->id,
        ]);

        $unlockedSession = [
            "kiosk_unlocked_until.{$device1->id}" => now()->addHour()->timestamp,
            "kiosk_unlocked_until.{$device2->id}" => now()->addHour()->timestamp,
        ];

        // 65 requests for device 1 from shared NAT IP must pass (limit 120/min per IP+device)
        for ($i = 0; $i < 65; $i++) {
            $this->withSession($unlockedSession)
                ->withServerVariables(['REMOTE_ADDR' => '10.88.88.30'])
                ->getJson('/display/TK-KIOSK-01/telemetry?token=kiosk-secret-one')
                ->assertOk();
        }

        // Device 2 from the same NAT IP still has its own quota
        $this->withSession($unlockedSession)
            ->withServerVariables(['REMOTE_ADDR' => '10.88.88.30'])
            ->getJson('/display/TK-KIOSK-02/telemetry?token=kiosk-secret-two')
            ->assertOk();

        // /unit/{serial} uses separate kit-spec limiter (30/min per IP)
        for ($i = 0; $i < 30; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.88.88.30'])
                ->get('/unit/BTK-SPEC-RATE-01')
                ->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.88.88.30'])
            ->get('/unit/BTK-SPEC-RATE-01')
            ->assertStatus(429);
    }

    public function test_email_change_requires_current_password_while_name_change_does_not(): void
    {
        $school = School::create(['name' => 'SMK Profile', 'slug' => 'smk-profile-30000002', 'npsn' => '30000002', 'status' => 'active']);
        $user = User::factory()->create([
            'school_id' => $school->id,
            'email' => 'old@profile.test',
            'password' => bcrypt('Secret123!'),
            'must_change_password' => false,
            'is_active' => true,
        ]);

        // Name-only update succeeds without current_password
        $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'Nama Baru',
            'email' => 'old@profile.test',
        ])->assertRedirect(route('profile.edit'));

        // Email update without current_password fails
        $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'Nama Baru',
            'email' => 'new@profile.test',
        ])->assertSessionHasErrors('current_password');

        // Email update with valid current_password succeeds
        $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'Nama Baru',
            'email' => 'new@profile.test',
            'current_password' => 'Secret123!',
        ])->assertRedirect(route('profile.edit'));

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'new@profile.test']);
    }

    public function test_audit_export_sanitizes_csv_formula_injection(): void
    {
        $superuser = User::factory()->create([
            'role' => 'superuser',
            'school_id' => null,
            'must_change_password' => false,
            'is_active' => true,
        ]);

        AuditLog::create([
            'user_id' => $superuser->id,
            'actor_name' => '=CMD|"/C calc"!A0',
            'actor_role' => 'superuser',
            'action' => '+SUM(1,2)',
            'details' => '@HYPERLINK("http://evil.test")',
            'ip_address' => '127.0.0.1',
        ]);

        $response = $this->actingAs($superuser)->get(route('settings.audit.export'));
        $response->assertOk();

        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=CMD", $csv);
        $this->assertStringContainsString("'+SUM", $csv);
        $this->assertStringContainsString("'@HYPERLINK", $csv);
    }

    public function test_session_secure_cookie_defaults_to_true_in_production_even_when_env_is_empty_string(): void
    {
        $prevAppEnv = $_ENV['APP_ENV'] ?? null;
        $prevServerAppEnv = $_SERVER['APP_ENV'] ?? null;
        $prevSecure = $_ENV['SESSION_SECURE_COOKIE'] ?? null;
        $prevServerSecure = $_SERVER['SESSION_SECURE_COOKIE'] ?? null;
        $prevGetenvAppEnv = getenv('APP_ENV');
        $prevGetenvSecure = getenv('SESSION_SECURE_COOKIE');

        try {
            // Production with empty string SESSION_SECURE_COOKIE="" must evaluate to true
            putenv('APP_ENV=production');
            putenv('SESSION_SECURE_COOKIE=');
            $_ENV['APP_ENV'] = 'production';
            $_SERVER['APP_ENV'] = 'production';
            $_ENV['SESSION_SECURE_COOKIE'] = '';
            $_SERVER['SESSION_SECURE_COOKIE'] = '';

            $prodEmptyConfig = require config_path('session.php');
            $this->assertTrue($prodEmptyConfig['secure']);

            // Production with unset SESSION_SECURE_COOKIE must evaluate to true
            putenv('SESSION_SECURE_COOKIE');
            unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE']);

            $prodUnsetConfig = require config_path('session.php');
            $this->assertTrue($prodUnsetConfig['secure']);

            // Production with explicit false still respects explicit false
            putenv('SESSION_SECURE_COOKIE=false');
            $_ENV['SESSION_SECURE_COOKIE'] = 'false';
            $_SERVER['SESSION_SECURE_COOKIE'] = 'false';

            $prodExplicitFalseConfig = require config_path('session.php');
            $this->assertFalse($prodExplicitFalseConfig['secure']);

            // Local with empty string defaults to false
            putenv('APP_ENV=local');
            putenv('SESSION_SECURE_COOKIE=');
            $_ENV['APP_ENV'] = 'local';
            $_SERVER['APP_ENV'] = 'local';
            $_ENV['SESSION_SECURE_COOKIE'] = '';
            $_SERVER['SESSION_SECURE_COOKIE'] = '';

            $localEmptyConfig = require config_path('session.php');
            $this->assertFalse($localEmptyConfig['secure']);
        } finally {
            $restoreVar = static function (string $key, ?string $envVal, ?string $serverVal, string|false $getenvVal): void {
                if ($envVal === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $envVal;
                }
                if ($serverVal === null) {
                    unset($_SERVER[$key]);
                } else {
                    $_SERVER[$key] = $serverVal;
                }
                if ($getenvVal === false) {
                    putenv($key);
                } else {
                    putenv("{$key}={$getenvVal}");
                }
            };

            $restoreVar('APP_ENV', $prevAppEnv, $prevServerAppEnv, $prevGetenvAppEnv);
            $restoreVar('SESSION_SECURE_COOKIE', $prevSecure, $prevServerSecure, $prevGetenvSecure);
        }
    }

    public function test_security_headers_include_hsts_on_https_requests_and_omit_on_plain_http(): void
    {
        $httpResponse = $this->get('http://localhost/login');
        $httpResponse->assertHeaderMissing('Strict-Transport-Security');

        $httpsResponse = $this->get('https://localhost/login');
        $httpsResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_trusted_proxies_config_recognizes_https_forwarded_headers_for_hsts(): void
    {
        $prevEnv = $_ENV['TRUSTED_PROXIES'] ?? null;
        $prevServer = $_SERVER['TRUSTED_PROXIES'] ?? null;
        $prevGetenv = getenv('TRUSTED_PROXIES');

        try {
            putenv('TRUSTED_PROXIES=127.0.0.1, 10.0.0.5');
            $_ENV['TRUSTED_PROXIES'] = '127.0.0.1, 10.0.0.5';
            $_SERVER['TRUSTED_PROXIES'] = '127.0.0.1, 10.0.0.5';
            $listConfig = require config_path('trustedproxy.php');
            $this->assertSame(['127.0.0.1', '10.0.0.5'], $listConfig['proxies']);

            putenv('TRUSTED_PROXIES=*');
            $_ENV['TRUSTED_PROXIES'] = '*';
            $_SERVER['TRUSTED_PROXIES'] = '*';
            $wildcardConfig = require config_path('trustedproxy.php');
            $this->assertSame('*', $wildcardConfig['proxies']);
        } finally {
            if ($prevEnv === null) {
                unset($_ENV['TRUSTED_PROXIES']);
            } else {
                $_ENV['TRUSTED_PROXIES'] = $prevEnv;
            }
            if ($prevServer === null) {
                unset($_SERVER['TRUSTED_PROXIES']);
            } else {
                $_SERVER['TRUSTED_PROXIES'] = $prevServer;
            }
            if ($prevGetenv === false) {
                putenv('TRUSTED_PROXIES');
            } else {
                putenv("TRUSTED_PROXIES={$prevGetenv}");
            }
        }

        Config::set('trustedproxy.proxies', ['10.10.10.1']);

        $proxiedHttpsResponse = $this->withServerVariables([
            'REMOTE_ADDR' => '10.10.10.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_PORT' => '443',
        ])->get('http://localhost/login');

        $proxiedHttpsResponse->assertOk();
        $proxiedHttpsResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_non_production_fixture_command_and_seeder_refuse_production_environment(): void
    {
        $previousEnv = $this->app['env'];

        try {
            $this->app['env'] = 'production';

            $this->artisan('bitanic:setup-browser-e2e')
                ->expectsOutputToContain('production')
                ->assertExitCode(1);

            $this->artisan('db:seed', ['--class' => 'Smkn4AbdyaAcademicSeeder', '--force' => true])
                ->assertExitCode(0);

            $this->assertSame(0, User::count());
        } finally {
            $this->app['env'] = $previousEnv;
        }
    }
}
