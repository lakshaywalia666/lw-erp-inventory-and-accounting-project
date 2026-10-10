<?php

namespace App\Services\Exports;

use App\Models\Customer;
use App\Services\Settings\BusinessSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class CustomerLedgerExportService
{
    public function __construct(private readonly BusinessSettings $settings) {}

    /** @param array{rows:Collection<int,array<string,mixed>>,opening:float,balance:float} $statement */
    public function xlsx(Customer $customer, array $statement, string $from, string $to): string
    {
        $business = $this->settings->all();
        $currency = (string) ($business['currency_symbol'] ?? '₹');
        $accent = (string) ($business['theme_accent'] ?? '#4f46e5');
        $moneyFormat = '"'.str_replace('"', '""', $currency).'"#,##0.00;[Red]-"'.str_replace('"', '""', $currency).'"#,##0.00';
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Customer Ledger');
        $sheet->setShowGridlines(false);

        $sheet->mergeCells('A1:H1');
        $sheet->setCellValue('A1', (string) ($business['business_name'] ?? config('app.name')).' - Customer Ledger');
        $sheet->mergeCells('A2:H2');
        $sheet->setCellValue('A2', $customer->name.' ('.$customer->customer_code.')');
        $sheet->mergeCells('A3:H3');
        $sheet->setCellValue('A3', 'Period: '.$from.' to '.$to);

        $sheet->setCellValue('A4', 'Opening balance');
        $sheet->setCellValue('B4', $statement['opening']);
        $sheet->setCellValue('D4', 'Closing outstanding');
        $sheet->setCellValue('F4', 'Closing advance payment');
        $sheet->setCellValue('A5', 'Bill amount in period');
        $sheet->setCellValue('D5', 'Payments / returns in period');
        $sheet->setCellValue('F5', 'Extra paid = advance');

        $headers = ['Date', 'SKU / Type', 'Quantity x Rate = Amount', 'Bill / Receipt', 'Bill Amount (+)', 'Payment / Return (-)', 'Outstanding', 'Advance Payment'];
        $sheet->fromArray($headers, null, 'A7');
        $rowNumber = 8;
        foreach ($statement['rows'] as $row) {
            $products = collect($row['products']);
            $sku = $products->isNotEmpty()
                ? $products->pluck('sku')->unique()->join("\n")
                : (string) $row['sku'];
            $particulars = $products->isNotEmpty()
                ? $products->map(fn (array $product): string => $product['quantity'].' x '.$currency.number_format($product['rate'], 2).' = '.$currency.number_format($product['amount'], 2))->join("\n")
                : (string) $row['particulars'];

            $sheet->setCellValue('A'.$rowNumber, Date::PHPToExcel($row['date']));
            $sheet->setCellValueExplicit('B'.$rowNumber, $sku, DataType::TYPE_STRING);
            $sheet->setCellValue('C'.$rowNumber, $particulars);
            $sheet->setCellValueExplicit('D'.$rowNumber, (string) $row['reference'], DataType::TYPE_STRING);
            $sheet->setCellValue('E'.$rowNumber, (float) $row['debit']);
            $sheet->setCellValue('F'.$rowNumber, (float) $row['credit']);
            $runningBalance = '$B$4+SUM($E$8:E'.$rowNumber.')-SUM($F$8:F'.$rowNumber.')';
            $sheet->setCellValue('G'.$rowNumber, '=MAX(0,'.$runningBalance.')');
            $sheet->setCellValue('H'.$rowNumber, '=MAX(0,-('.$runningBalance.'))');
            $lineCount = max(substr_count($sku, "\n") + 1, substr_count($particulars, "\n") + 1);
            $sheet->getRowDimension($rowNumber)->setRowHeight(max(18, $lineCount * 15));
            $rowNumber++;
        }

        $lastRow = $rowNumber - 1;
        $sheet->setCellValue('B5', $lastRow >= 8 ? '=SUM(E8:E'.$lastRow.')' : 0);
        $sheet->setCellValue('E5', $lastRow >= 8 ? '=SUM(F8:F'.$lastRow.')' : 0);
        $sheet->setCellValue('E4', $lastRow >= 8 ? '=G'.$lastRow : '=MAX(0,B4)');
        $sheet->setCellValue('H4', $lastRow >= 8 ? '=H'.$lastRow : '=MAX(0,-B4)');

        $sheet->getStyle('A1:H1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 18, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => ltrim($accent, '#')]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(32);
        $sheet->getStyle('A2:H2')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A3:H3')->getFont()->getColor()->setRGB('64748B');
        $sheet->getStyle('A4:H5')->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
        $sheet->getStyle('A4:A5')->getFont()->setBold(true);
        $sheet->getStyle('D4:D5')->getFont()->setBold(true);
        $sheet->getStyle('F4:F5')->getFont()->setBold(true);
        $sheet->getStyle('A7:H7')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(7)->setRowHeight(26);
        if ($lastRow >= 8) {
            $sheet->getStyle('A8:H'.$lastRow)->applyFromArray([
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP],
                'borders' => ['bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => 'CBD5E1']]],
            ]);
            $sheet->getStyle('B8:C'.$lastRow)->getAlignment()->setWrapText(true);
            $sheet->getStyle('A8:A'.$lastRow)->getNumberFormat()->setFormatCode('dd-mm-yyyy');
            $sheet->getStyle('E8:H'.$lastRow)->getNumberFormat()->setFormatCode($moneyFormat);
        }
        $sheet->getStyle('B4:B5')->getNumberFormat()->setFormatCode($moneyFormat);
        $sheet->getStyle('E4:E5')->getNumberFormat()->setFormatCode($moneyFormat);
        $sheet->getStyle('H4')->getNumberFormat()->setFormatCode($moneyFormat);
        $sheet->getStyle('E4')->getFont()->setBold(true);
        $sheet->getStyle('H4')->getFont()->setBold(true);
        $sheet->getStyle('E7:H7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        if ($lastRow >= 8) {
            $sheet->getStyle('E8:H'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        foreach (['A' => 14, 'B' => 23, 'C' => 48, 'D' => 18, 'E' => 17, 'F' => 20, 'G' => 18, 'H' => 19] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->freezePane('A8');
        $sheet->setAutoFilter('A7:H'.max(7, $lastRow));
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageMargins()->setTop(0.4)->setRight(0.35)->setBottom(0.5)->setLeft(0.35);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 7);
        $sheet->getHeaderFooter()->setOddFooter('&L'.$customer->customer_code.'&RPage &P of &N');

        $path = $this->temporaryPath('xlsx');
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return $path;
    }

    /** @param array{rows:Collection<int,array<string,mixed>>,opening:float,balance:float} $statement */
    public function pdf(Customer $customer, array $statement, string $from, string $to): string
    {
        $path = $this->temporaryPath('pdf');
        Pdf::loadView('pdf.customer-ledger', [
            'customer' => $customer,
            'rows' => $statement['rows'],
            'opening' => $statement['opening'],
            'balance' => $statement['balance'],
            'from' => $from,
            'to' => $to,
            'business' => $this->settings->all(),
        ])->setPaper('a4', 'landscape')->save($path);

        return $path;
    }

    private function temporaryPath(string $extension): string
    {
        $base = tempnam(sys_get_temp_dir(), 'customer-ledger-');
        if ($base === false) {
            throw new \RuntimeException('Unable to create the customer ledger download.');
        }
        unlink($base);

        return $base.'.'.$extension;
    }
}
