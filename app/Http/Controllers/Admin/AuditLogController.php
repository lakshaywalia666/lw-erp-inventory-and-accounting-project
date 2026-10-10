<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $logs = AuditLog::query()->with('user')
            ->when($request->filled('action'), fn ($query) => $query->where('action', 'like', '%'.$request->string('action').'%'))
            ->when($request->filled('user'), fn ($query) => $query->whereHas('user', fn ($query) => $query->where('name', 'like', '%'.$request->string('user').'%')))
            ->latest('created_at')->paginate(30)->withQueryString();

        return view('admin.audit.index', compact('logs'));
    }

    public function show(AuditLog $auditLog): View
    {
        return view('admin.audit.show', ['log' => $auditLog->load('user')]);
    }
}
