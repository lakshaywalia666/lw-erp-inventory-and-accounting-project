<?php

namespace App\Http\Controllers;

use App\Models\FinancialYear;
use App\Services\Audit\AuditLogger;
use App\Services\Reports\FinancialReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(): View
    {
        return view('reports.index', ['reports' => FinancialReportService::allowed()]);
    }

    public function show(Request $request, string $report, FinancialReportService $reports, AuditLogger $audit): View|Response|StreamedResponse|BinaryFileResponse
    {
        abort_unless(array_key_exists($report, FinancialReportService::allowed()), 404);
        [$from, $to] = $this->dates($request);
        $data = $reports->build($report, $from, $to);
        $format = $request->string('export')->toString();
        if ($format === '') {
            return view('reports.show', compact('report', 'from', 'to') + $data);
        }
        abort_unless($request->user()->can('reports.export'), 403);
        abort_unless(in_array($format, ['csv', 'xlsx', 'pdf'], true), 404);
        $audit->log('report.exported', metadata: ['report' => $report, 'format' => $format, 'from' => $from, 'to' => $to, 'row_count' => $data['rows']->count()]);

        return match ($format) {
            'csv' => $this->csv($report, $data),
            'xlsx' => $this->xlsx($report, $data, $from, $to),
            'pdf' => Pdf::loadView('pdf.report', compact('from', 'to') + $data)->setPaper('a4', $data['rows']->count() > 8 ? 'landscape' : 'portrait')->download($report.'-'.$to.'.pdf'),
        };
    }

    private function csv(string $report, array $data): StreamedResponse
    {
        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'wb');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_values($data['columns']));
            foreach ($data['rows'] as $row) {
                fputcsv($handle, array_map(fn ($key) => $this->scalar(data_get($row, $key)), array_keys($data['columns'])));
            }
            if ($data['totals'] !== []) {
                fputcsv($handle, []);
                fputcsv($handle, ['Totals']);
                foreach ($data['totals'] as $key => $value) {
                    fputcsv($handle, [str($key)->replace('_', ' ')->headline(), $this->scalar($value)]);
                }
            }
            fclose($handle);
        }, $report.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function xlsx(string $report, array $data, string $from, string $to): BinaryFileResponse
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(Str::limit($data['title'], 31, ''));
        $sheet->setCellValue('A1', $data['title']);
        $sheet->setCellValue('A2', "Period: {$from} to {$to}");
        $column = 1;
        foreach ($data['columns'] as $label) {
            $sheet->setCellValue([$column++, 4], $label);
        }
        $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A4:'.$sheet->getHighestColumn().'4')->getFont()->setBold(true);
        $rowNumber = 5;
        foreach ($data['rows'] as $row) {
            $column = 1;
            foreach (array_keys($data['columns']) as $key) {
                $value = $this->scalar(data_get($row, $key));
                if (is_numeric($value) && ! preg_match('/^0\d+/', (string) $value)) {
                    $sheet->setCellValueExplicit([$column, $rowNumber], (float) $value, DataType::TYPE_NUMERIC);
                    $sheet->getStyle([$column, $rowNumber])->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                } else {
                    $sheet->setCellValueExplicit([$column, $rowNumber], (string) $value, DataType::TYPE_STRING);
                }
                $column++;
            }
            $rowNumber++;
        }
        foreach (range(1, count($data['columns'])) as $index) {
            $sheet->getColumnDimensionByColumn($index)->setAutoSize(true);
        }
        $base = tempnam(sys_get_temp_dir(), 'erp-report-');
        if ($base === false) {
            throw new \RuntimeException('Unable to create report export file.');
        }
        unlink($base);
        $path = $base.'.xlsx';
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return response()->download($path, $report.'-'.now()->format('Ymd-His').'.xlsx')->deleteFileAfterSend(true);
    }

    private function scalar(mixed $value): string|int|float
    {
        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        return is_scalar($value) || $value === null ? ($value ?? '') : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array{string,string} */
    private function dates(Request $request): array
    {
        $year = FinancialYear::query()->where('is_current', true)->first();
        $from = $request->date('from')?->toDateString() ?? $year?->starts_on->toDateString() ?? now()->startOfYear()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        if ($from > $to) {
            throw ValidationException::withMessages(['from' => 'From date must not be after to date.']);
        }

        return [$from, $to];
    }
}
