<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessSetting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class HealthController extends Controller
{
    public function __invoke(): View
    {
        $checks = [];
        try {
            DB::select('SELECT 1');
            $checks['Database'] = ['ok' => true, 'detail' => DB::connection()->getDriverName()];
        } catch (\Throwable $e) {
            report($e);
            $checks['Database'] = ['ok' => false, 'detail' => 'Connection failed'];
        }

        $probe = '.health-'.bin2hex(random_bytes(6));
        try {
            Storage::disk('local')->put($probe, 'ok');
            $ok = Storage::disk('local')->get($probe) === 'ok';
            Storage::disk('local')->delete($probe);
            $checks['Private storage'] = ['ok' => $ok, 'detail' => $ok ? 'Writable' : 'Read/write mismatch'];
        } catch (\Throwable $e) {
            report($e);
            $checks['Private storage'] = ['ok' => false, 'detail' => 'Not writable'];
        }

        try {
            Pdf::loadHTML('<p>Health check</p>')->output();
            $checks['PDF generation'] = ['ok' => true, 'detail' => 'Dompdf available'];
        } catch (\Throwable $e) {
            report($e);
            $checks['PDF generation'] = ['ok' => false, 'detail' => 'Generation failed'];
        }

        try {
            new Spreadsheet;
            $checks['XLSX generation'] = ['ok' => true, 'detail' => 'PhpSpreadsheet available'];
        } catch (\Throwable $e) {
            report($e);
            $checks['XLSX generation'] = ['ok' => false, 'detail' => 'Library unavailable'];
        }

        $cronLastRun = BusinessSetting::query()->where('key', 'cron_last_run_at')->value('value');
        $checks['Scheduler'] = ['ok' => $cronLastRun && now()->diffInMinutes($cronLastRun) <= 5, 'detail' => $cronLastRun ?: 'Never recorded'];

        return view('admin.health', [
            'checks' => $checks,
            'system' => [
                'Application version' => config('business.version'),
                'PHP version' => PHP_VERSION,
                'Laravel version' => app()->version(),
                'Database driver' => DB::connection()->getDriverName(),
                'Environment' => app()->environment(),
            ],
        ]);
    }
}
