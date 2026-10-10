<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\BankAccount;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\Audit\AuditLogger;
use App\Services\Expenses\ExpenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $expenses = Expense::query()->with(['category', 'bankAccount'])
            ->when($search, fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('expense_number', 'like', "%{$search}%")->orWhere('vendor', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%");
            }))->latest('expense_date')->latest('id')->paginate(25)->withQueryString();

        return view('expenses.index', compact('expenses', 'search'));
    }

    public function create(): View
    {
        return view('expenses.form', [
            'categories' => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->get(),
            'bankAccounts' => BankAccount::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, ExpenseService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('expenses.create'), 403);
        $validated = $request->validate([
            'expense_date' => ['required', 'date'], 'expense_category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'amount' => ['required', 'numeric', 'gt:0'], 'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id'], 'reference' => ['nullable', 'string', 'max:150'],
            'vendor' => ['nullable', 'string', 'max:190'], 'description' => ['required', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);
        unset($validated['attachments']);
        $expense = $service->create($validated, $request->user()->id);
        foreach ($request->file('attachments', []) as $uploaded) {
            $stored = $uploaded->store("attachments/expenses/{$expense->ulid}", 'local');
            Attachment::query()->create([
                'attachable_type' => $expense->getMorphClass(), 'attachable_id' => $expense->id,
                'disk' => 'local', 'path' => $stored, 'original_name' => $uploaded->getClientOriginalName(),
                'mime_type' => $uploaded->getMimeType() ?: 'application/octet-stream', 'size' => $uploaded->getSize(),
                'sha256' => hash_file('sha256', Storage::disk('local')->path($stored)), 'created_by' => $request->user()->id,
            ]);
        }
        $audit->log('expense.created', $expense, new: $expense->toArray(), metadata: ['attachments' => count($request->file('attachments', []))]);

        return redirect()->route('expenses.show', $expense)->with('status', 'Expense posted and journal created.');
    }

    public function show(Expense $expense): View
    {
        $expense->load(['category.account', 'bankAccount', 'attachments']);

        return view('expenses.show', compact('expense'));
    }

    public function cancel(Request $request, Expense $expense, ExpenseService $service, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('expenses.cancel'), 403);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:2000'], 'password' => ['required', 'current_password']]);
        $expense = $service->cancel($expense, $request->user()->id, $validated['reason']);
        $audit->log('expense.cancelled', $expense, metadata: ['reason' => $validated['reason']]);

        return back()->with('status', 'Expense cancelled and journal reversed.');
    }

    public function attachment(Attachment $attachment): StreamedResponse
    {
        abort_unless($attachment->attachable instanceof Expense, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, ['Content-Type' => $attachment->mime_type]);
    }
}
