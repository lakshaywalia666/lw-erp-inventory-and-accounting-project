<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BackupRecord;
use App\Services\Audit\AuditLogger;
use App\Services\Backup\BackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isOwner(), 403);

        return view('admin.backups.index', ['backups' => BackupRecord::query()->with('creator')->latest()->paginate(25)]);
    }

    public function store(Request $request, BackupService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $validated = $request->validate(['type' => ['required', 'in:database,configuration'], 'password' => ['required', 'current_password']]);
        $backup = $validated['type'] === 'database' ? $service->createDatabase($request->user()->id) : $service->createConfiguration($request->user()->id);
        $audit->log('backup.created', $backup, new: ['type' => $backup->type, 'size' => $backup->size, 'sha256' => $backup->sha256]);

        return back()->with('status', 'Private backup created and checksum verified.');
    }

    public function download(Request $request, BackupRecord $backup, AuditLogger $audit): StreamedResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $request->validate(['password' => ['required', 'current_password']]);
        abort_unless(Storage::disk($backup->disk)->exists($backup->path), 404);
        $audit->log('backup.downloaded', $backup, metadata: ['sha256' => $backup->sha256]);

        return Storage::disk($backup->disk)->download($backup->path, $backup->filename, ['Content-Type' => 'application/octet-stream']);
    }

    public function restore(Request $request, BackupRecord $backup, BackupService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $validated = $request->validate(['password' => ['required', 'current_password'], 'confirmation' => ['required', 'in:RESTORE']]);
        $audit->log('backup.restore_started', $backup, metadata: ['sha256' => $backup->sha256]);
        $service->restore($backup);
        $audit->log('backup.restored', $backup, metadata: ['sha256' => $backup->sha256]);

        return back()->with('status', 'Database restore completed. Run the integrity check before resuming normal work.');
    }

    public function destroy(Request $request, BackupRecord $backup, BackupService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $request->validate(['password' => ['required', 'current_password']]);
        $audit->log('backup.deleted', $backup, old: ['filename' => $backup->filename, 'sha256' => $backup->sha256]);
        $service->delete($backup);

        return back()->with('status', 'Backup permanently deleted from private storage.');
    }
}
