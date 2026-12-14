<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->command->info('Seeding Bitanic reference master data...');

        // 1. Authoritative Reference Data: Always safe for production and staging
        $this->call([
            IndonesianRegionsSeeder::class,
            SubscriptionPlanSeeder::class,
            ModulePracticumSeeder::class,
            SoilAndCropMasterSeeder::class,
        ]);

        // 2. Production & Staging Safety Gate: NEVER seed demo accounts, shared passwords, or simulated hardware
        if (app()->environment('production')) {
            $this->command->info('Environment produksi/staging terdeteksi. Hanya data master referensi yang disemai. Akun demo dan data tiruan dilewati.');

            if (User::exists()) {
                $this->command->warn('Production environment dengan data pengguna aktif terdeteksi. Seeder legacy dilewati demi melindungi integritas produksi.');
            }

            return;
        }

        if (app()->environment('staging')) {
            $this->command->info('Environment staging terdeteksi. Hanya data master referensi yang disemai. Akun demo dan data tiruan dilewati.');

            return;
        }

        // 3. Local Development & Testing Fixtures Only
        $this->command->info('Seeding development demo vocational fixtures...');
        $this->call([
            VocationalLmsSeeder::class,
        ]);

        $params = [];
        $legacyDump = dirname(base_path()).DIRECTORY_SEPARATOR.'dump_upiedge.sql';
        if (file_exists($legacyDump)) {
            $this->command->call('bitanic:import-legacy', $params);
        }

        $this->syncPostgresSequences();
    }

    /**
     * Synchronize all PostgreSQL sequences with current MAX(id) to prevent primary key collision.
     */
    protected function syncPostgresSequences(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $tables = $connection->select("
            SELECT table_name
            FROM information_schema.columns
            WHERE table_schema = 'public' AND column_name = 'id'
        ");

        foreach ($tables as $table) {
            $tableName = $table->table_name;
            try {
                $connection->statement("
                    SELECT setval(
                        pg_get_serial_sequence('\"{$tableName}\"', 'id'),
                        COALESCE((SELECT MAX(id) FROM \"{$tableName}\"), 1)
                    )
                ");
            } catch (\Throwable $e) {
                // Ignore tables without an associated sequence or sequence permissions
            }
        }
    }
}
