<?php

namespace App\Services;

use App\Models\Report;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

/**
 * Renders the pathology report document. The same Blade template produces
 * both the on-screen preview (HTML) and the downloadable PDF, and it reads
 * only the report's stored snapshot — never the live test definitions.
 */
class ReportPdfService
{
    public function __construct(private readonly ResultEvaluator $evaluator) {}

    public function html(Report $report, bool $forPdf = false): string
    {
        $report->loadMissing(['items', 'patient']);

        return view('reports.document', [
            'report' => $report,
            'items' => $report->items,
            'evaluator' => $this->evaluator,
            'lab' => config('lab'),
            'logo' => $this->logoDataUri($forPdf),
            'watermark' => $this->svgDataUri('accucare-watermark.svg'),
            'wordmark' => $this->svgDataUri('accucare-wordmark.svg'),
            'forPdf' => $forPdf,
            'letterhead' => $this->letterheadEnabled(),
            'isDraft' => ! $report->isFinal(),
            'generatedAt' => now(),
        ])->render();
    }

    /**
     * @return string raw PDF bytes
     */
    public function pdf(Report $report): string
    {
        $dompdf = Pdf::loadHTML($this->html($report, forPdf: true))
            ->setPaper('a4', 'portrait')
            ->setOption([
                'defaultFont' => 'DejaVu Sans',
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'isHtml5ParserEnabled' => true,
                'dpi' => 96,
            ])
            ->getDomPDF();

        $dompdf->render();

        // "Page X of Y" needs the final page count, so it is stamped after layout.
        // It is part of the footer, so it is omitted when the header/footer is switched off.
        if (! $this->letterheadEnabled()) {
            return $dompdf->output();
        }

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text(
            $canvas->get_width() - 84,
            $canvas->get_height() - 37,
            'Page {PAGE_NUM} of {PAGE_COUNT}',
            $font,
            8,
            [0, 0, 0]
        );

        return $dompdf->output();
    }

    private function letterheadEnabled(): bool
    {
        return request()->cookies->get('report_letterhead') === '1';
    }

    public function filename(Report $report): string
    {
        $base = Str::slug($report->report_number ?: 'report-'.$report->id, '-');
        $suffix = $report->isFinal()
            ? ($report->revision > 0 ? '-rev'.$report->revision : '')
            : '-draft';

        return Str::upper($base).$suffix.'.pdf';
    }

    /**
     * Letterhead logo (vector, used for both the preview and the PDF).
     */
    private function logoDataUri(bool $forPdf): string
    {
        return $this->svgDataUri('accucare-logo.svg');
    }

    private function svgDataUri(string $file): string
    {
        $data = @file_get_contents(public_path('images/'.$file));

        return 'data:image/svg+xml;base64,'.base64_encode((string) $data);
    }
}
