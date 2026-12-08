<?php

namespace App\Http\Controllers;

use App\Models\Payroll;
use App\Services\PayslipDocumentService;
use App\Services\PayslipPdfLogoHandler;
use Dskripchenko\PhpPdf\Document;
use Dskripchenko\PhpPdf\Font\DirectoryFontProvider;
use Dskripchenko\PhpPdf\Font\Ttf\TtfFile;
use Dskripchenko\PhpPdf\Layout\Engine;
use Dskripchenko\PhpPdf\Pdf\PdfFont;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class PayslipController extends Controller
{
    public function __construct(private readonly PayslipDocumentService $documents)
    {
    }

    public function show(Request $request, int $payroll)
    {
        $documents = $this->documents->documents(collect([$this->findAuthorized($request, $payroll)]));

        return view('backend.hrm.payroll.payslip', [
            'documents' => $documents,
            'autoPrint' => $request->boolean('print'),
            'pdfMode' => false,
        ]);
    }

    public function download(Request $request, int $payroll)
    {
        $record = $this->findAuthorized($request, $payroll);
        return $this->pdf(
            $this->documents->documents(collect([$record])),
            $this->safeFilename($record->reference_no).'.pdf'
        );
    }

    public function printSelected(Request $request)
    {
        return view('backend.hrm.payroll.payslip', [
            'documents' => $this->documents->documents($this->selected($request)),
            'autoPrint' => true,
            'pdfMode' => false,
        ]);
    }

    public function downloadSelected(Request $request)
    {
        $records = $this->selected($request);
        return $this->pdf(
            $this->documents->documents($records),
            'payslips-'.now()->format('Ymd-His').'.pdf'
        );
    }

    private function findAuthorized(Request $request, int $id): Payroll
    {
        $this->authorizePayroll($request);
        return $this->queryFor($request)->findOrFail($id);
    }

    private function selected(Request $request): Collection
    {
        $this->authorizePayroll($request);
        $validated = $request->validate([
            'payroll_ids' => ['required', 'array', 'min:1', 'max:50'],
            'payroll_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $ids = array_map('intval', $validated['payroll_ids']);
        $records = $this->queryFor($request)->whereIn('id', $ids)->get()->keyBy('id');
        abort_unless($records->count() === count($ids), 403, __('One or more payslips are outside your access scope.'));

        return collect($ids)->map(fn (int $id): Payroll => $records->get($id));
    }

    private function queryFor(Request $request): Builder
    {
        $query = Payroll::query()->with(['employee.department', 'employee.designation', 'employee.warehouse']);
        $setting = gen_setting();
        if (app(\App\Services\WarehouseAccessService::class)->isRestricted($request->user())
            && ($setting->staff_access ?? 'own') === 'own') {
            $query->where('user_id', $request->user()->id);
        }

        return $query;
    }

    private function authorizePayroll(Request $request): void
    {
        abort_unless($request->user()?->can('payroll'), 403);
    }

    private function pdf(array $documents, string $filename)
    {
        [$documents, $logoHandler] = PayslipPdfLogoHandler::prepare($documents);
        $fontDirectory = base_path('vendor/dompdf/dompdf/lib/fonts');
        $fontFiles = [
            'regular' => $fontDirectory.'/DejaVuSans.ttf',
            'bold' => $fontDirectory.'/DejaVuSans-Bold.ttf',
            'italic' => $fontDirectory.'/DejaVuSans-Oblique.ttf',
            'bold_italic' => $fontDirectory.'/DejaVuSans-BoldOblique.ttf',
        ];
        foreach ($fontFiles as $fontFile) {
            if (!is_file($fontFile) || !is_readable($fontFile)) {
                throw new \RuntimeException('Unable to load the payslip PDF fonts.');
            }
        }

        $fontProvider = new DirectoryFontProvider($fontDirectory);
        $renderer = new Engine(
            defaultFont: new PdfFont(TtfFile::fromFile($fontFiles['regular'])),
            boldFont: new PdfFont(TtfFile::fromFile($fontFiles['bold'])),
            italicFont: new PdfFont(TtfFile::fromFile($fontFiles['italic'])),
            boldItalicFont: new PdfFont(TtfFile::fromFile($fontFiles['bold_italic'])),
            fontProvider: $fontProvider,
        );
        $html = view('backend.hrm.payroll.payslip', [
            'documents' => $documents,
            'autoPrint' => false,
            'pdfMode' => true,
        ])->render();
        $pdf = Document::fromHtml(
            $html,
            metadata: ['Title' => (string) __('Payslip')],
            elementHandlers: $logoHandler ? [$logoHandler] : [],
            localFiles: false,
        )->toBytes($renderer);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function safeFilename(string $reference): string
    {
        return preg_replace('/[^A-Za-z0-9._-]+/', '-', $reference) ?: 'payslip';
    }
}
