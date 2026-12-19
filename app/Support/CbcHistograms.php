<?php

namespace App\Support;

/**
 * Draws the WBC, RBC and platelet size-distribution histograms shown on a CBC
 * report, the way a 3-part haematology analyzer prints them.
 *
 * The analyzer's raw pulse data is not available, so each curve is modelled
 * from the values entered on the report:
 *
 *  - WBC: three overlapping populations (lymphocytes, mid cells, granulocytes)
 *    whose areas are proportional to the entered percentages.
 *  - RBC: one peak centred on the MCV whose width follows RDW-SD (or RDW-CV).
 *  - PLT: one right-skewed peak centred on the MPV whose width follows PDW.
 *
 * The curve height follows the cell count (WBC, RBC, platelets) and its shape the
 * values above, so entering different values changes the drawn curve. A histogram is
 * omitted when the values it needs have not been entered.
 */
final class CbcHistograms
{
    /** Test codes whose reports carry the histograms. */
    public const TEST_CODES = ['CBC', 'CBC-3P'];

    private const W = 250;
    private const H = 144;
    private const X0 = 16;
    private const X1 = 222;
    private const Y_TOP = 24;
    private const Y_BASE = 112;

    public static function appliesTo(?string $testCode): bool
    {
        return in_array($testCode, self::TEST_CODES, true);
    }

    /**
     * @param  array<string, mixed>  $results  entered values keyed by parameter key
     * @return array{wbc: ?string, rbc: ?string, plt: ?string} SVG data URIs (null = not enough data)
     */
    public static function fromResults(array $results): array
    {
        return [
            'wbc' => self::wbc($results),
            'rbc' => self::rbc($results),
            'plt' => self::plt($results),
        ];
    }

    public static function hasAny(array $charts): bool
    {
        return (bool) array_filter($charts);
    }

    // ---------------------------------------------------------------- WBC --

    private static function wbc(array $r): ?string
    {
        // Manual-differential CBC keys first, then the analyzer layout (Gran% / Lymph% / Mid%).
        $gran = self::num($r, 'neutrophils') ?? self::num($r, 'gran_pct');
        $lymph = self::num($r, 'lymphocytes') ?? self::num($r, 'lymph_pct');
        $midParts = array_filter([self::num($r, 'monocytes'), self::num($r, 'eosinophils'), self::num($r, 'basophils'), self::num($r, 'mid_pct')], fn ($v) => $v !== null);
        $mid = $midParts ? array_sum($midParts) : null;

        $weights = ['lymph' => $lymph ?? 0.0, 'mid' => $mid ?? 0.0, 'gran' => $gran ?? 0.0];
        $total = array_sum($weights);
        if ($total <= 0 || count(array_filter([$gran, $lymph, $mid], fn ($v) => $v !== null)) < 2) {
            return null;
        }

        // [mean fL, standard deviation fL] of each population on the analyzer's 0-300 fL axis.
        $populations = [
            'lymph' => [42.0, 10.0],
            'mid' => [92.0, 15.0],
            'gran' => [152.0, 32.0],
        ];

        $xMax = 300.0;
        $values = self::sample($xMax, function (float $x) use ($weights, $populations, $total) {
            $y = 0.0;
            foreach ($populations as $name => [$mu, $sigma]) {
                $y += ($weights[$name] / $total) * self::gauss($x, $mu, $sigma);
            }

            return $y;
        });

        $tlc = self::num($r, 'tlc');
        $count = $tlc !== null ? $tlc / 1000 : self::num($r, 'wbc'); // 10^9/L

        return self::chart('WBC', $xMax, [100, 200, 300], $values, [30.0, 66.0, 118.0], self::heightFor($count, 500.0), self::caption($count, '10^9/L'));
    }

    // ---------------------------------------------------------------- RBC --

    private static function rbc(array $r): ?string
    {
        $mcv = self::num($r, 'mcv');
        if ($mcv === null) {
            // MCV (fL) = haematocrit (%) / RBC (million/cumm) x 10
            $pcv = self::num($r, 'pcv') ?? self::num($r, 'hct');
            $rbc = self::num($r, 'rbc');
            $mcv = ($pcv !== null && $rbc !== null && $rbc > 0) ? $pcv / $rbc * 10 : null;
        }
        if ($mcv === null || $mcv < 30 || $mcv > 200) {
            return null;
        }

        $rdwSd = self::num($r, 'rdw_sd');
        $rdwCv = self::num($r, 'rdw_cv');
        if ($rdwSd !== null && $rdwSd > 0) {
            // RDW-SD is the curve width at 20 % of the peak height: 2 * sigma * sqrt(2 ln 5).
            $sigma = $rdwSd / 3.589;
        } elseif ($rdwCv !== null && $rdwCv > 0) {
            $sigma = $mcv * $rdwCv / 100;
        } else {
            $sigma = $mcv * 0.13;
        }
        $sigma = max($mcv * 0.06, min($mcv * 0.35, $sigma));

        $xMax = 300.0;
        $values = self::sample($xMax, fn (float $x) => self::gauss($x, $mcv, $x < $mcv ? $sigma : $sigma * 1.12));

        return self::chart('RBC', $xMax, [100, 200, 300], $values, [36.0, 180.0], self::heightFor(self::num($r, 'rbc'), 10.0), self::caption(self::num($r, 'rbc'), '10^12/L'));
    }

    // ---------------------------------------------------------------- PLT --

    private static function plt(array $r): ?string
    {
        $mpv = self::num($r, 'mpv');
        if ($mpv === null || $mpv < 3 || $mpv > 25) {
            return null;
        }
        $pdw = self::num($r, 'pdw');

        $density = fn (float $x, float $mu, float $s) => $x <= 0 ? 0.0 : exp(-(log($x) - $mu) ** 2 / (2 * $s * $s)) / ($x * $s);
        $width = function (float $s) use ($mpv, $density): float {
            $mu = log($mpv);
            $xs = [];
            $ys = [];
            for ($i = 1; $i <= 600; $i++) {
                $xs[] = $i / 10;
                $ys[] = $density($i / 10, $mu, $s);
            }
            $threshold = 0.2 * max($ys);
            $inside = [];
            foreach ($ys as $i => $y) {
                if ($y >= $threshold) {
                    $inside[] = $xs[$i];
                }
            }

            return $inside ? max($inside) - min($inside) : 0.0;
        };

        // Log-normal with its median at the MPV; find the spread whose 20 %-height width equals the entered PDW.
        $s = 0.45;
        if ($pdw !== null && $pdw > 0) {
            [$lo, $hi] = [0.12, 0.9];
            for ($i = 0; $i < 24; $i++) {
                $mid = ($lo + $hi) / 2;
                $width($mid) < $pdw ? $lo = $mid : $hi = $mid;
            }
            $s = ($lo + $hi) / 2;
        }
        $mu = log($mpv);

        $xMax = 40.0;
        $values = self::sample($xMax, fn (float $x) => $density($x, $mu, $s));

        $platelets = self::num($r, 'platelets');
        $count = $platelets !== null ? $platelets * 100 : self::num($r, 'plt'); // lakhs/cumm -> 10^9/L

        return self::chart('PLT', $xMax, [10, 20, 30, 40], $values, [2.0, 20.0], self::heightFor($count, 2000.0), self::caption($count, '10^9/L'));
    }

    // ------------------------------------------------------------ drawing --

    /**
     * @param  list<float>  $values  curve samples spread evenly over 0..$xMax
     * @param  list<float>  $markers  x positions (fL) of the dashed discriminator lines
     * @param  string|null  $caption  the entered count, printed at the top right of the chart
     * @param  float  $scale  fraction of the plot height the tallest peak reaches (driven by the cell count)
     */
    private static function chart(string $title, float $xMax, array $ticks, array $values, array $markers, float $scale = 1.0, ?string $caption = null): string
    {
        $px = fn (float $x) => self::X0 + ($x / $xMax) * (self::X1 - self::X0);
        $max = max($values) ?: 1.0;
        $height = (self::Y_BASE - self::Y_TOP - 4) * $scale;
        $last = count($values) - 1;

        $path = '';
        foreach ($values as $i => $v) {
            $x = $px($i / $last * $xMax);
            $y = self::Y_BASE - ($v / $max) * $height;
            $path .= ($i === 0 ? 'M' : ' L').round($x, 2).' '.round($y, 2);
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.self::W.'" height="'.self::H.'" viewBox="0 0 '.self::W.' '.self::H.'">';
        $svg .= '<rect width="'.self::W.'" height="'.self::H.'" fill="#ffffff"/>';
        $svg .= '<text x="'.self::X0.'" y="16" font-family="DejaVu Sans, Arial, sans-serif" font-size="13" font-weight="bold" fill="#000000">'.$title.'</text>';

        if ($caption !== null) {
            $svg .= '<text x="'.self::X1.'" y="16" text-anchor="end" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" fill="#000000">'.htmlspecialchars($caption, ENT_XML1).'</text>';
        }

        foreach ($markers as $m) {
            $x = round($px($m), 2);
            $svg .= '<line x1="'.$x.'" y1="'.self::Y_TOP.'" x2="'.$x.'" y2="'.self::Y_BASE.'" stroke="#000000" stroke-width="0.8" stroke-dasharray="3,2"/>';
        }

        $svg .= '<path d="'.$path.'" fill="none" stroke="#000000" stroke-width="1.5" stroke-linejoin="round"/>';
        $svg .= '<line x1="'.self::X0.'" y1="'.self::Y_TOP.'" x2="'.self::X0.'" y2="'.self::Y_BASE.'" stroke="#000000" stroke-width="1"/>';
        $svg .= '<line x1="'.self::X0.'" y1="'.self::Y_BASE.'" x2="'.self::X1.'" y2="'.self::Y_BASE.'" stroke="#000000" stroke-width="1"/>';

        foreach ($ticks as $t) {
            $x = round($px((float) $t), 2);
            $svg .= '<line x1="'.$x.'" y1="'.self::Y_BASE.'" x2="'.$x.'" y2="'.(self::Y_BASE + 4).'" stroke="#000000" stroke-width="1"/>';
            $svg .= '<text x="'.$x.'" y="'.(self::Y_BASE + 19).'" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="11" fill="#000000">'.$t.'</text>';
        }
        $svg .= '<text x="'.(self::W - 4).'" y="'.(self::Y_BASE + 19).'" text-anchor="end" font-family="DejaVu Sans, Arial, sans-serif" font-size="11" fill="#000000">fL</text>';
        $svg .= '</svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    // ------------------------------------------------------------ helpers --

    /**
     * @return list<float>
     */
    /**
     * Peak height as a fraction of the plot. It follows the cell count on a
     * logarithmic scale (so both a slightly raised and a very high count look
     * different), from 20 % for a negligible count up to 100 % at $fullScale.
     */
    private static function heightFor(?float $count, float $fullScale): float
    {
        if ($count === null || $count < 0) {
            return 1.0;
        }

        return 0.2 + 0.8 * min(1.0, log10(1 + $count) / log10(1 + $fullScale));
    }

    private static function caption(?float $count, string $unit): ?string
    {
        if ($count === null) {
            return null;
        }

        return rtrim(rtrim(number_format($count, 2, '.', ''), '0'), '.').' '.$unit;
    }

    private static function sample(float $xMax, callable $f, int $points = 160): array
    {
        $values = [];
        for ($i = 0; $i < $points; $i++) {
            $values[] = (float) $f($i / ($points - 1) * $xMax);
        }

        return $values;
    }

    private static function gauss(float $x, float $mu, float $sigma): float
    {
        return exp(-(($x - $mu) ** 2) / (2 * $sigma * $sigma)) / $sigma;
    }

    private static function num(array $results, string $key): ?float
    {
        $value = $results[$key] ?? null;
        if (is_string($value)) {
            $value = str_replace(',', '', trim($value));
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
