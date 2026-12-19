@php
    use App\Support\Age;
    use App\Support\CbcHistograms;
    use App\Support\NotesFormatter;

    $ageYears = Age::inYears($report->patient_age_value, $report->patient_age_unit);
    $sex = $report->patient_sex;
    $fmt = fn ($date) => $date ? $date->format('d M Y, h:i A') : '—';
    // Small round green icons for the letterhead (SVG data URIs render in both browsers and DomPDF).
    $icon = function (string $glyph) {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><circle cx="12" cy="12" r="12" fill="#1f4d27"/>'.$glyph.'</svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    };
    $icons = [
        'phone' => $icon('<path transform="translate(4.5 4.5) scale(.62)" fill="#fff" d="M6.6 10.8c1.4 2.8 3.8 5.1 6.6 6.6l2.2-2.2c.3-.3.7-.4 1-.2 1.1.4 2.3.6 3.6.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1C10.6 21 3 13.4 3 4c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.5.6 3.6.1.3 0 .7-.2 1l-2.3 2.2z"/>'),
        'clock' => $icon('<circle cx="12" cy="12" r="6.2" fill="none" stroke="#fff" stroke-width="1.6"/><path d="M12 8.6V12l2.4 1.6" fill="none" stroke="#fff" stroke-width="1.6" stroke-linecap="round"/>'),
        'home' => $icon('<circle cx="8.2" cy="15.6" r="1.9" fill="none" stroke="#fff" stroke-width="1.4"/><circle cx="16.6" cy="15.6" r="1.9" fill="none" stroke="#fff" stroke-width="1.4"/><path d="M10 15.6h3.4l1.5-5.4h-2.2M14.9 10.2h1.8l1.3 3.4M6 9h3.4" fill="none" stroke="#fff" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>'),
        'pin' => $icon('<path transform="translate(5.6 4.8) scale(.54)" fill="#fff" d="M12 2C8.1 2 5 5.1 5 9c0 5.2 7 13 7 13s7-7.8 7-13c0-3.9-3.1-7-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/>'),
    ];
    $isBlank = fn ($v) => $v === null || $v === '' || $v === [];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $report->report_number }} · {{ $lab['name'] }}</title>
    <style>
        /*
         * A4 portrait = 297mm. Page margins reserve the header (top) and footer (bottom) on every
         * page so that content flows in 231mm:
         *   46mm header + 231mm content + 20mm footer = 297mm
         */
        @page { size: 210mm 297mm; margin: 46mm 6mm 20mm 6mm; }
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Sans", Helvetica, Arial, sans-serif; font-size: 12px; color: #000; margin: 0; line-height: 1.45; }
        body.screen { background: #fff; padding: 28px 14px; min-height: 297mm; display: flex; flex-direction: column; }
        .screen main { flex: 1 0 auto; }

        .header { width: 100%; height: 44mm; overflow: hidden; }
        .footer { width: 100%; height: 18mm; overflow: hidden; font-size: 10.2px; color: #000; border-top: 1px solid #000; padding-top: 6px; }
        .pdf .header { position: fixed; top: -46mm; left: -6mm; width: 210mm; }
        .pdf .footer { position: fixed; bottom: -20mm; left: -6mm; width: 210mm; }
        .screen .header { margin: 0 -14px 8px; }
        .screen .footer { height: auto; margin: 24px -14px 0; }
        @media print {
            body.screen { padding: 0; }
            .screen .header { position: fixed; top: -46mm; left: -6mm; width: 210mm; margin: 0; }
            .screen .footer { position: fixed; bottom: -20mm; left: -6mm; width: 210mm; height: 18mm; margin: 0; }
        }

        .bleed { padding: 0 6mm; }
        .footer-points { margin: 0 6mm 4px; padding-left: 14px; font-size: 10.8px; font-weight: bold; color: #000; list-style: disc; }
        .footer-points li { margin: 0 0 1px; }

        table { border-collapse: collapse; width: 100%; }

        /* Letterhead (header + footer artwork). Hidden — but its space stays reserved — when pre-printed stationery is used. */
        .letterhead-off .lh { visibility: hidden; }
        .letterhead-off .footer { border-top-color: transparent; }
        .lh-top { height: 3mm; background: #1f4d27; border-bottom: 1px solid #13a397; margin-bottom: 2mm; }
        .lh-brand td { vertical-align: middle; }
        .lh-name { font-size: 40px; font-weight: bold; color: #2b5d2f; letter-spacing: -1.5px; line-height: 1; }
        .lh-name span { color: #1f4d27; }
        .lh-sub { margin: 3px 0 0 6px; }
        .lh-sub td { vertical-align: middle; padding: 0; }
        .lh-sub .ln div { height: 2px; background: #1f4d27; }
        .lh-sub .ln { width: 16px; }
        .lh-sub .tx { text-align: center; font-size: 11px; font-weight: bold; color: #1f4d27; letter-spacing: 3.2px; padding: 0 5px; white-space: nowrap; }
        .lh-tag { font-family: "DejaVu Serif", serif; font-size: 12.5px; font-style: italic; font-weight: bold; color: #1f4d27; margin: 7px 0 0 8px; }
        .lh-contact { border-left: 2px solid #1f4d27; padding-left: 10px; }
        .lh-contact table td { padding: 2.5px 0; vertical-align: middle; font-size: 10px; font-weight: bold; color: #1f4d27; line-height: 1.25; }
        .lh-contact .ic { width: 24px; }
        .lh-contact .ic img { width: 17px; height: 17px; }
        .lh-contact small { display: block; font-size: 7.5px; color: #000; font-weight: bold; text-transform: uppercase; letter-spacing: .6px; }
        .lh-rule { height: 3px; background: #1f4d27; margin-top: 5px; }

        .wm { position: fixed; top: 62mm; left: 44mm; width: 110mm; height: 88mm; }
        .wm img { width: 110mm; height: 88mm; }
        .screen .wm { position: absolute; top: 330px; left: 50%; margin-left: -55mm; }
        body.screen { position: relative; }
        .lh-quote { background: #1f4d27; border-top: 2px solid #13a397; margin-top: 4px; }
        .lh-quote td { padding: 7px 6px; vertical-align: middle; color: #fff; }
        .lh-quote .qm { width: 5%; text-align: center; font-size: 15px; font-weight: bold; color: #7fd1c7; font-family: "DejaVu Serif", serif; line-height: 1; }
        .lh-quote .qt { text-align: center; font-size: 10px; font-style: italic; letter-spacing: .4px; }

        .title { text-align: center; margin: 4px 0 10px; }
        .title h1 { font-size: 14.4px; letter-spacing: 3px; color: #0b2a4a; margin: 0; }

        .patient { border: 1px solid #c3d9c8; margin-bottom: 14px; }
        .patient td { padding: 4px 8px; font-size: 11.4px; vertical-align: top; }
        .patient .k { font-weight: bold; color: #000; width: 17%; white-space: nowrap; }
        .patient .v { font-weight: normal; color: #000; width: 33%; }
        .patient tr + tr td { border-top: 1px solid #eef6ef; }

        .test { margin-bottom: 14px; }
        .test-head { background: #eef6ef; border-left: 3px solid #2e8b3e; padding: 5px 8px; }
        .test-head .name { font-size: 13.2px; font-weight: bold; color: #1f4d27; }
        .test-head .meta { font-size: 10.2px; color: #000; }

        .results thead th { font-size: 10.2px; text-transform: uppercase; letter-spacing: .6px; color: #000; text-align: left; padding: 5px 8px; border-bottom: 1px solid #9cc3a4; }
        .results td { padding: 4px 8px; border-bottom: 1px solid #e3eee5; vertical-align: top; }
        .results .section td { padding-top: 8px; font-size: 10.2px; font-weight: bold; color: #2b6b34; text-transform: uppercase; letter-spacing: .8px; border-bottom: none; }
        .results .param { width: 40%; font-weight: bold; }
        .results .result { width: 18%; color: #000; }
        .results .unit { width: 14%; color: #000; }
        .results .ref { width: 28%; color: #000; }
        .method { display: block; font-size: 9px; color: #000; font-weight: normal; }
        .results .result.flagged, .results .result.flagged .flag-arrow { font-weight: bold; color: #000; }
        .flag-arrow { padding-left: 3px; }
        .longtext { font-weight: normal; white-space: pre-line; }

        .subtable { margin: 2px 0 4px; }
        .subtable th, .subtable td { border: 1px solid #d3e5d7; padding: 3px 6px; text-align: left; font-size: 10.8px; }
        .subtable th { background: #f3f9f4; color: #000; font-size: 9.6px; text-transform: uppercase; letter-spacing: .5px; }

        .histograms { margin-top: 8px; }
        .histograms td { width: 33.33%; text-align: center; vertical-align: top; padding: 0 2px; }
        .histograms img { width: 64mm; height: 36.9mm; }

        /* CBC reports are laid out compactly so the table and the three histograms fit on one page. */
        .compact { margin-bottom: 6px; }
        .compact .test-head { padding: 3px 8px; }
        .compact .test-head .name { font-size: 13px; }
        .compact .results thead th { padding: 2px 8px; font-size: 9px; letter-spacing: .3px; white-space: nowrap; }
        .compact .results td { padding: 1px 8px; font-size: 11px; line-height: 1.25; }
        .compact .results .section td { padding-top: 5px; padding-bottom: 1px; font-size: 9.5px; }
        .compact .method { font-size: 8px; }
        .tight .patient { margin-bottom: 8px; }
        .tight .patient td { padding-top: 2px; padding-bottom: 2px; }
        .tight .clinical { margin: 3px 0; font-size: 10px; }
        .tight .end { margin: 4px 0 6px; }
        .tight .signature-line { margin-top: 10px; }
        .cbc-layout { width: 100%; }
        .cbc-layout td { padding: 0; vertical-align: top; }
        .cbc-main { width: 74%; }
        .cbc-charts { width: 26%; padding-left: 3mm; text-align: right; }
        .cbc-charts img { display: block; width: 48mm; height: 28mm; margin: 0 0 2mm auto; }
        .compact .results { table-layout: fixed; }
        .compact .results .param { width: 41%; font-size: 10.5px; }
        .compact .results .result { width: 16%; white-space: nowrap; }
        .compact .results .unit { width: 16%; }
        .compact .results .ref { width: 27%; }
        .cbc-charts .notes { margin-top: 3mm; text-align: left; font-size: 8.5px; }
        .compact .notes { margin-top: 4px; padding: 4px 8px; font-size: 9.5px; }

        .notes { margin-top: 6px; padding: 6px 8px; background: #f3f9f4; border: 1px solid #d3e5d7; font-size: 10.2px; color: #000; }
        .notes p { margin: 0 0 4px; }
        .notes p:last-child { margin-bottom: 0; }
        .notes-table { margin: 4px 0; width: auto; min-width: 60%; }
        .notes-table th, .notes-table td { border: 1px solid #c3d9c8; padding: 2px 8px; text-align: left; font-size: 10.2px; }
        .notes-table th { background: #e3eee5; }

        .clinical { margin: 8px 0; font-size: 10.8px; }
        .end { text-align: center; font-size: 10.8px; font-weight: bold; letter-spacing: 2px; color: #000; margin: 14px 0 26px; }
        .signatures td { text-align: center; vertical-align: bottom; padding: 0 10px; }
        .signature-line { border-top: 1px solid #000; margin: 34px auto 3px; width: 70%; }
        .signature-name { font-weight: bold; font-size: 11.4px; }
        .signature-title { font-size: 10.2px; color: #000; }

        .watermark { position: fixed; top: 38%; left: 8%; width: 84%; text-align: center; font-size: 115.2px; font-weight: bold; color: #ef4444; opacity: 0.08; transform: rotate(-30deg); letter-spacing: 12px; }
        .draft-banner { border: 1px solid #fdba74; background: #fff7ed; color: #9a3412; padding: 6px 8px; margin-bottom: 10px; font-size: 10.8px; font-weight: bold; text-align: center; }
        .avoid-break { page-break-inside: avoid; }
        tr, .notes, .clinical, .subtable, .patient { page-break-inside: avoid; }
        thead { display: table-header-group; }
        .test-head { page-break-after: avoid; }
    </style>
</head>
<body class="{{ $forPdf ? 'pdf' : 'screen' }} {{ $letterhead ? '' : 'letterhead-off' }}">
<div class="wm lh"><img src="{{ $watermark }}" alt=""></div>

<div class="header lh">
    <div class="lh-top"></div>
    <div class="bleed"><table class="lh-brand" style="height: 33mm;">
        <tr>
            <td style="width: 150px;"><img src="{{ $logo }}" alt="" style="width: 142px; height: 113px;"></td>
            <td style="width: 44%;">
                <img src="{{ $wordmark }}" alt="Accucare" style="width: 232px; height: 62px;">
                <table class="lh-sub" style="width: 224px;">
                    <tr><td class="ln"><div></div></td><td class="tx">PATHOLOGY LAB</td><td class="ln"><div></div></td></tr>
                </table>
                <div class="lh-tag">Accurate Reports &nbsp;&bull;&nbsp; Better Health</div>
            </td>
            <td>
                <div class="lh-contact">
                    <table>
                        @if ($lab['phone'])<tr><td class="ic"><img src="{{ $icons['phone'] }}" alt=""></td><td style="font-size: 13px;">{{ $lab['phone'] }}</td></tr>@endif
                        @if ($lab['timings'])<tr><td class="ic"><img src="{{ $icons['clock'] }}" alt=""></td><td><small>Lab timing</small>{{ $lab['timings'] }}</td></tr>@endif
                        @if ($lab['home_collection'])<tr><td class="ic"><img src="{{ $icons['home'] }}" alt=""></td><td><small>Home collection</small>{{ $lab['home_collection'] }}</td></tr>@endif
                        @if ($lab['address'])<tr><td class="ic"><img src="{{ $icons['pin'] }}" alt=""></td><td>{{ $lab['address'] }}</td></tr>@endif
                    </table>
                </div>
            </td>
        </tr>
    </table></div>
    <div class="lh-rule"></div>
</div>

<main @class(['tight' => $items->contains(fn ($i) => CbcHistograms::appliesTo($i->test_code))])>
    <table class="patient">
        <tr>
            <td class="k">Patient name</td><td class="v">{{ $report->patient_name }}</td>
            <td class="k">Report no.</td><td class="v">{{ $report->report_number }}</td>
        </tr>
        <tr>
            <td class="k">Age / Sex</td><td class="v">{{ $report->patient_age_label }} / {{ $report->patient_sex_label }}</td>
            <td class="k">Registered on</td><td class="v">{{ $fmt($report->registered_at) }}</td>
        </tr>
        <tr>
            <td class="k">Referred by</td><td class="v">{{ $report->referring_doctor ?: '—' }}</td>
            <td class="k">Collected on</td><td class="v">{{ $fmt($report->collected_at) }}</td>
        </tr>
        <tr>
            <td class="k">Sample collected by</td><td class="v">{{ $report->collected_by ?: '—' }}</td>
            <td class="k">Patient ID</td><td class="v">{{ $report->relationLoaded('patient') && $report->patient ? $report->patient->patient_code : '—' }}</td>
        </tr>
        @if ($report->sample_id)
            <tr>
                <td class="k">Sample ID</td><td class="v">{{ $report->sample_id }}</td>
                <td class="k"></td><td class="v"></td>
            </tr>
        @endif
    </table>

    @foreach ($items as $item)
        @php
            // CBC items are laid out compactly, with the histograms beside the table, so the report fits one page.
            $compact = CbcHistograms::appliesTo($item->test_code);
            $charts = $compact ? CbcHistograms::fromResults($item->results ?? []) : [];
            $sideCharts = $compact && CbcHistograms::hasAny($charts);
        @endphp
        <div @class(['test', 'compact' => $compact])>
            <div class="test-head avoid-break">
                <span class="name">{{ $item->test_name }}</span>
                <div class="meta">
                    {{ $item->category }}@if ($item->sample_type) &nbsp;·&nbsp; Specimen: {{ $item->sample_type }}@endif @if ($item->method) &nbsp;·&nbsp; Method: {{ $item->method }}@endif
                </div>
            </div>

            @if ($sideCharts)<table class="cbc-layout"><tr><td class="cbc-main">@endif
            <table class="results">
                <thead>
                    <tr>
                        <th class="param">Test</th>
                        <th class="result">Result</th>
                        <th class="unit">Unit</th>
                        <th class="ref">Biological Ref. Interval</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($item->sections() as $section)
                        @php
                            $visible = collect($section['parameters'])->filter(function ($p) use ($item, $isBlank) {
                                if (! ($p['show_in_pdf'] ?? true)) return false;
                                $v = $item->results[$p['key']] ?? null;
                                return ! $isBlank($v);
                            });
                        @endphp
                        @continue($visible->isEmpty())

                        @if ($section['title'] !== '' && (count($item->sections()) > 1 || strcasecmp($section['title'], $item->test_name) !== 0))
                            <tr class="section"><td colspan="4">{{ $section['title'] }}</td></tr>
                        @endif

                        @foreach ($visible as $parameter)
                            @php
                                $value = $item->results[$parameter['key']] ?? null;
                                $flag = $item->flags[$parameter['key']] ?? null;
                                $flagged = in_array($flag, ['high', 'low'], true) || $evaluator->isAbnormalQualitative($parameter, $value);
                            @endphp

                            @if ($parameter['type'] === 'table')
                                <tr>
                                    <td colspan="4">
                                        <strong>{{ $parameter['label'] }}</strong>
                                        @if ($parameter['reference_text'])<span class="method" style="display:inline; padding-left:6px;">Reference: {{ $parameter['reference_text'] }}</span>@endif
                                        @if (! $isBlank($value))
                                            <table class="subtable">
                                                <tr>
                                                    <th>{{ $parameter['row_header'] ?? 'Item' }}</th>
                                                    @foreach ($parameter['columns'] as $column)<th>{{ $column['label'] }}</th>@endforeach
                                                </tr>
                                                @foreach ($value as $row)
                                                    @php
                                                        $rowPositive = collect($row['values'] ?? [])->contains(fn ($v, $k) => $k === 'result' && $evaluator->isAbnormalQualitative(['type' => 'select'], $v));
                                                    @endphp
                                                    <tr>
                                                        <td>{{ $row['label'] }}</td>
                                                        @foreach ($parameter['columns'] as $column)<td @style(['font-weight: bold' => $rowPositive])>{{ $row['values'][$column['key']] ?? '' }}</td>@endforeach
                                                    </tr>
                                                @endforeach
                                            </table>
                                        @else
                                            <span class="method">Not entered</span>
                                        @endif
                                    </td>
                                </tr>
                                @continue
                            @endif

                            <tr>
                                <td class="param">{{ $parameter['label'] }}@if ($parameter['method'])<span class="method">{{ $parameter['method'] }}</span>@endif</td>
                                @if ($parameter['type'] === 'textarea')
                                    <td class="result longtext" colspan="3">{{ $evaluator->formatValue($parameter, $value) ?: '—' }}</td>
                                @else
                                    <td @class(['result', 'flagged' => $flagged])>
                                        {{ $evaluator->formatValue($parameter, $value) ?: '—' }}@if (in_array($flag, ['high', 'low'], true))<span class="flag-arrow">{{ $flag === 'high' ? '↑' : '↓' }}</span>@endif
                                    </td>
                                    <td class="unit">{{ $parameter['unit'] }}</td>
                                    <td class="ref">{{ $evaluator->referenceLabel($parameter, $sex, $ageYears) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>

            @if ($sideCharts)
                </td>
                <td class="cbc-charts">
                    @foreach (['wbc' => 'WBC histogram', 'rbc' => 'RBC histogram', 'plt' => 'Platelet histogram'] as $chart => $alt)
                        @if ($charts[$chart])<img src="{{ $charts[$chart] }}" alt="{{ $alt }}">@endif
                    @endforeach
                    @if ($item->reporting_notes)
                        <div class="notes">{!! NotesFormatter::toHtml($item->reporting_notes) !!}</div>
                    @endif
                </td></tr></table>
            @endif

            @if ($item->reporting_notes && ! $sideCharts)
                <div class="notes">{!! NotesFormatter::toHtml($item->reporting_notes) !!}</div>
            @endif
        </div>
    @endforeach

    @if ($report->clinical_notes)
        <div class="clinical"><strong>Clinical notes:</strong> {{ $report->clinical_notes }}</div>
    @endif

    <div class="end">*** End of Report ***</div>

    <table class="signatures avoid-break">
        <tr>
            @forelse ($lab['signatories'] as $signatory)
                <td>
                    <div class="signature-line"></div>
                    <div class="signature-name">{{ $signatory['name'] }}</div>
                    <div class="signature-title">{{ $signatory['title'] }}</div>
                </td>
            @empty
                <td style="width: 60%;"></td>
                <td>
                    <div class="signature-line"></div>
                    <div class="signature-title">Authorised Signatory</div>
                </td>
            @endforelse
        </tr>
    </table>
</main>

<div class="footer">
    @if (! empty($lab['report_footer_points']))
        <ul class="footer-points lh">
            @foreach ($lab['report_footer_points'] as $point)
                <li>{{ $point }}</li>
            @endforeach
        </ul>
    @endif
    @unless ($forPdf){{-- PDF page numbers are stamped by ReportPdfService --}}
        <div class="bleed" style="text-align: right;">Printed {{ $generatedAt->format('d M Y H:i') }}</div>
    @endunless
</div>

</body>
</html>
