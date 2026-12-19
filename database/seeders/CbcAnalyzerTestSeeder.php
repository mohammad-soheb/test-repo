<?php

namespace Database\Seeders;

use App\Models\TestDefinition;
use App\Services\TestDefinitionService;
use Illuminate\Database\Seeder;

/**
 * "CBC (3-part analyzer)": a Complete Blood Count laid out exactly like the
 * printout of a 3-part haematology analyzer (WBC / Lymph / Mid / Gran, RBC
 * indices, platelet indices), in the analyzer's units. Its report prints on a
 * single page together with the WBC, RBC and platelet histograms.
 *
 * Intervals for the shared parameters follow the workbook's CBC; the absolute
 * Lymph# / Mid# / Gran# intervals are the usual 3-part analyzer defaults and are
 * flagged for review. Safe to run repeatedly — an existing test is left alone.
 */
class CbcAnalyzerTestSeeder extends Seeder
{
    public const CODE = 'CBC-3P';

    public function run(TestDefinitionService $definitions): void
    {
        if (TestDefinition::withTrashed()->where('code', self::CODE)->exists()) {
            $this->command?->info(self::CODE.' already present — skipping.');

            return;
        }

        $n = fn (string $key, string $label, ?string $unit, $min, $max, int $precision, bool $required = false) => [
            'key' => $key,
            'label' => $label,
            'type' => 'numeric',
            'required' => $required,
            'unit' => $unit,
            'precision' => $precision,
            'reference_ranges' => ($min === null && $max === null) ? [] : [['min' => $min, 'max' => $max, 'sex' => 'any']],
        ];

        $definition = $definitions->create([
            'code' => self::CODE,
            'name' => 'Complete Blood Count (CBC) - 3-part analyzer',
            'category' => 'Haematology',
            'description' => 'CBC as printed by a 3-part haematology analyzer, with WBC / RBC / platelet histograms.',
            'sample_type' => 'Whole blood (EDTA)',
            'method' => 'Fully automated 3-part hematology analyzer, electrical impedance',
            'is_active' => true,
            'needs_review' => true,
            'review_notes' => 'Absolute Lymph# (0.8 - 4.0), Mid# (0.1 - 1.5) and Gran# (2.0 - 7.0) intervals are typical 3-part analyzer defaults, not from the workbook — please confirm. P-LCC and P-LCR have no interval. Other intervals follow the workbook CBC, converted to analyzer units.',
            'source' => 'analyzer',
            'schema' => ['schema_version' => 1, 'sections' => [
                ['key' => 'wbc', 'title' => 'WBC', 'parameters' => [
                    $n('wbc', 'WBC', '10^9/L', 4.0, 10.0, 1, true),
                    $n('lymph_abs', 'Lymph#', '10^9/L', 0.8, 4.0, 1),
                    $n('mid_abs', 'Mid#', '10^9/L', 0.1, 1.5, 1),
                    $n('gran_abs', 'Gran#', '10^9/L', 2.0, 7.0, 1),
                    $n('lymph_pct', 'Lymph%', '%', 20, 40, 1),
                    $n('mid_pct', 'Mid%', '%', 2, 10, 1),
                    $n('gran_pct', 'Gran%', '%', 40, 70, 1),
                ]],
                ['key' => 'rbc', 'title' => 'RBC', 'parameters' => [
                    $n('rbc', 'RBC', '10^12/L', 3.8, 4.8, 2, true),
                    $n('hgb', 'HGB', 'g/dL', 12.0, 15.6, 1, true),
                    $n('hct', 'HCT', '%', 35.0, 47.0, 1),
                    $n('mcv', 'MCV', 'fL', 76.0, 94.0, 1),
                    $n('mch', 'MCH', 'pg', 27.0, 32.0, 1),
                    $n('mchc', 'MCHC', 'g/dL', 30.0, 37.0, 1),
                    $n('rdw_cv', 'RDW-CV', '%', 11.0, 16.0, 1),
                    $n('rdw_sd', 'RDW-SD', 'fL', null, null, 1),
                ]],
                ['key' => 'plt', 'title' => 'Platelets', 'parameters' => [
                    $n('plt', 'PLT', '10^9/L', 150, 500, 0, true),
                    $n('mpv', 'MPV', 'fL', 7.5, 11.5, 1),
                    $n('pdw', 'PDW', 'fL', 9.0, 17.0, 1),
                    $n('pct', 'PCT', '%', 0.100, 0.282, 3),
                    $n('p_lcc', 'P-LCC', '10^9/L', null, null, 0),
                    $n('p_lcr', 'P-LCR', '%', null, null, 1),
                ]],
            ]],
        ]);

        $this->command?->info("{$definition->code}: created (version {$definition->version}).");
    }
}
