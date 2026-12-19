<?php

namespace Database\Seeders;

use App\Models\Patient;
use App\Models\Report;
use App\Models\TestDefinition;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Three CBC reports used to try out the WBC / RBC / platelet histograms:
 * two synthetic ones ("CBC test 1" normal, "CBC test 2" abnormal) and one that
 * reproduces the values of a printed analyzer slip (sample 2, 19/12/2026 10:55).
 * Skips any report whose patient name already exists.
 */
class CbcSampleReportsSeeder extends Seeder
{
    public function run(ReportService $reports): void
    {
        $tests = TestDefinition::query()->whereIn('code', ['CBC', 'CBC-3P'])->get()->keyBy('code');
        if (! $tests->has('CBC')) {
            $this->command?->warn('CBC test definition not found — run the TestCatalogSeeder first.');

            return;
        }

        $admin = User::query()->where('is_lab_admin', true)->first();
        $slipTime = Carbon::create(2026, 12, 19, 10, 55, 0);

        $samples = [
            [
                'patient' => ['patient_name' => 'CBC test 1', 'age_value' => 30, 'age_unit' => 'years', 'sex' => 'female'],
                'demo' => true,
                'when' => Carbon::now()->subMinutes(30),
                'results' => [
                    'hb' => '13.4', 'rbc' => '4.62', 'pcv' => '41.2', 'mcv' => '89.2', 'mch' => '29.0', 'mchc' => '32.5',
                    'rdw_cv' => '13.1', 'rdw_sd' => '43.5',
                    'tlc' => '7200', 'neutrophils' => '58.0', 'lymphocytes' => '33.0', 'monocytes' => '6.0', 'eosinophils' => '2.5', 'basophils' => '0.5',
                    'platelets' => '2.65', 'mpv' => '9.1', 'pdw' => '12.8', 'pct' => '0.241', 'p_lcc' => '68', 'p_lcr' => '25.4',
                ],
            ],
            [
                'patient' => ['patient_name' => 'CBC test 2', 'age_value' => 45, 'age_unit' => 'years', 'sex' => 'male'],
                'demo' => true,
                'when' => Carbon::now()->subMinutes(20),
                'results' => [
                    'hb' => '9.2', 'rbc' => '3.85', 'pcv' => '28.4', 'mcv' => '66.5', 'mch' => '21.2', 'mchc' => '30.1',
                    'rdw_cv' => '18.8', 'rdw_sd' => '49.3',
                    'tlc' => '12400', 'neutrophils' => '68.0', 'lymphocytes' => '24.0', 'monocytes' => '5.0', 'eosinophils' => '3.0', 'basophils' => '0.0',
                    'platelets' => '4.38', 'mpv' => '8.2', 'pdw' => '16.4', 'pct' => '0.358', 'p_lcc' => '92', 'p_lcr' => '21.0',
                ],
            ],
            [
                // Values copied from the analyzer printout (3-part differential, so no eosinophils / basophils).
                'patient' => ['patient_name' => 'Alisha', 'age_value' => null, 'age_unit' => 'years', 'sex' => 'unspecified'],
                'demo' => false,
                'when' => $slipTime,
                'sample_id' => '2',
                'results' => [
                    'hb' => '10.8', 'rbc' => '4.53', 'pcv' => '33.2', 'mcv' => '73.4', 'mch' => '23.9', 'mchc' => '32.6',
                    'rdw_cv' => '16.9', 'rdw_sd' => '42.1',
                    'tlc' => '15100', 'neutrophils' => '72.3', 'lymphocytes' => '22.1', 'monocytes' => '5.6',
                    'platelets' => '6.40', 'mpv' => '7.5', 'pdw' => '15.8', 'pct' => '0.478', 'p_lcc' => '86', 'p_lcr' => '13.4',
                ],
            ],
        ];

        // The same analyzer slip entered on the dedicated 3-part analyzer CBC test.
        $samples[] = [
            'patient' => ['patient_name' => 'Alisha', 'age_value' => null, 'age_unit' => 'years', 'sex' => 'unspecified'],
            'demo' => false,
            'when' => $slipTime,
            'sample_id' => '2',
            'test' => 'CBC-3P',
            'results' => [
                'wbc' => '15.1', 'lymph_abs' => '3.3', 'mid_abs' => '0.8', 'gran_abs' => '11.0',
                'lymph_pct' => '22.1', 'mid_pct' => '5.6', 'gran_pct' => '72.3',
                'rbc' => '4.53', 'hgb' => '10.8', 'hct' => '33.2', 'mcv' => '73.4', 'mch' => '23.9', 'mchc' => '32.6',
                'rdw_cv' => '16.9', 'rdw_sd' => '42.1',
                'plt' => '640', 'mpv' => '7.5', 'pdw' => '15.8', 'pct' => '0.478', 'p_lcc' => '86', 'p_lcr' => '13.4',
            ],
        ];

        foreach ($samples as $sample) {
            $name = $sample['patient']['patient_name'];
            $code = $sample['test'] ?? 'CBC';
            $test = $tests->get($code);
            if (! $test) {
                $this->command?->warn("{$name}: test {$code} not found — skipping.");

                continue;
            }
            if (Report::query()->where('patient_name', $name)->whereHas('items', fn ($q) => $q->where('test_code', $code))->exists()) {
                $this->command?->info("{$name}: {$code} report already exists — skipping.");

                continue;
            }

            $when = $sample['when'];
            $existingPatient = Patient::query()->where('name', $name)->where('is_demo', $sample['demo'])->first();
            $report = $reports->createDraft($sample['patient'] + [
                'patient_id' => $existingPatient?->id,
                'referring_doctor' => null,
                'collected_by' => 'Front desk',
                'sample_id' => $sample['sample_id'] ?? null,
                'registered_at' => $when,
                'collected_at' => $when,
                'test_ids' => [$test->id],
            ], $admin, isDemo: $sample['demo']);

            $results = [];
            foreach ($report->items as $item) {
                $results[$item->id] = $sample['results'];
            }

            $report = $reports->updateDraft($report, $sample['patient'] + ['lock_version' => $report->lock_version], $results, $admin);
            $report = $reports->finalize($report, $admin, $report->lock_version);
            $report->forceFill(['reported_at' => $when->copy()->addMinutes(15), 'finalized_at' => $when->copy()->addMinutes(15)])->save();

            $this->command?->info("{$name}: {$report->report_number} created.");
        }
    }
}
