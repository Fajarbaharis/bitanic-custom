<?php

namespace App\Console\Commands;

use App\Models\SchoolReference;
use App\Services\Geo\SmartQueryNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ImportSchoolDirectoryCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bitanic:import-school-directory
                            {--file= : Custom JSON dataset file path}
                            {--force : Force overwrite existing records}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import authoritative national SMK & SMA reference directory into local database';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $filePath = $this->option('file') ?: database_path('data/schools/smk_sma_directory.json');

        $this->info('--- BITANIC NATIONAL SCHOOL DIRECTORY IMPORTER ---');
        $this->line("Reading dataset from: {$filePath}");

        if (! File::exists($filePath)) {
            $this->error("Dataset file not found at: {$filePath}");

            return Command::FAILURE;
        }

        $content = File::get($filePath);
        $records = json_decode($content, true);

        if (! is_array($records) || empty($records)) {
            $this->error("Invalid or empty JSON dataset in: {$filePath}");

            return Command::FAILURE;
        }

        $this->line('Found '.count($records).' school records. Starting bulk upsert...');

        $upsertData = [];
        $now = now();

        foreach ($records as $item) {
            $name = trim($item['name'] ?? '');
            $npsn = trim((string) ($item['npsn'] ?? ''));

            if (empty($name) || empty($npsn)) {
                continue;
            }

            $upsertData[] = [
                'npsn' => $npsn,
                'name' => $name,
                'normalized_name' => SmartQueryNormalizer::normalize($name),
                'level' => $item['level'] ?? 'SMK',
                'status' => $item['status'] ?? 'Negeri',
                'province_name' => $item['province_name'] ?? '',
                'regency_name' => $item['regency_name'] ?? '',
                'district_name' => $item['district_name'] ?? null,
                'address' => $item['address'] ?? null,
                'latitude' => isset($item['latitude']) ? (float) $item['latitude'] : null,
                'longitude' => isset($item['longitude']) ? (float) $item['longitude'] : null,
                'source' => $item['source'] ?? 'kemendikbud_dapodik',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // Chunk into batches of 100 for fast upsert
        $chunks = array_chunk($upsertData, 100);
        $bar = $this->output->createProgressBar(count($chunks));
        $bar->start();

        foreach ($chunks as $chunk) {
            SchoolReference::upsert(
                $chunk,
                ['npsn'],
                [
                    'name',
                    'normalized_name',
                    'level',
                    'status',
                    'province_name',
                    'regency_name',
                    'district_name',
                    'address',
                    'latitude',
                    'longitude',
                    'source',
                    'updated_at',
                ]
            );
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Successfully imported '.count($upsertData).' school records into local database.');

        return Command::SUCCESS;
    }
}
