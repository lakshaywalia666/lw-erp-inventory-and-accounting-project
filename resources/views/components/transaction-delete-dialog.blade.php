<div
    x-cloak
    x-show="visible"
    x-transition.opacity
    class="fixed inset-0 z-[120] flex items-center justify-center bg-slate-950/70 p-4"
    @click.self="close"
    @keydown.escape.window="close"
>
    <section class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl dark:border-slate-700 dark:bg-slate-900" role="dialog" aria-modal="true" aria-label="Delete transaction">
        <div class="flex items-start justify-between gap-4">
            <div>
            <h2 class="text-lg font-semibold" x-text="deleteKind === 'bill' ? 'Delete bill' : 'Delete payment'"></h2>
                <p class="mt-1 text-sm text-slate-500" x-text="deleteLabel"></p>
            </div>
            <button type="button" class="rounded-lg p-2 text-slate-500" @click="close" aria-label="Close delete dialog">✕</button>
        </div>

        <p class="mt-4 text-sm leading-6 text-slate-600 dark:text-slate-300" x-text="deleteKind === 'bill' ? 'The bill will disappear from sales and the customer ledger. Its stock and accounting entries will be reversed. Any real money already received stays on the customer account as advance payment.' : 'The receipt will disappear from payments and the customer ledger, and the bill balance will be restored. You can recover it from the Payment Recycle Bin.'"></p>

        <form method="POST" :action="deleteUrl" class="mt-5 space-y-4">
            @csrf
            <input type="hidden" name="_delete_url" :value="deleteUrl">
            <input type="hidden" name="_delete_kind" :value="deleteKind">
            <input type="hidden" name="_delete_label" :value="deleteLabel">
            <x-textarea name="reason" label="Reason" rows="3" placeholder="For example: duplicate entry" required/>
            <x-input name="password" label="Your password" type="password" autocomplete="current-password" required/>
            <div class="flex justify-end gap-2">
                <x-button type="button" variant="secondary" @click="close">Keep it</x-button>
                <x-button type="submit" variant="danger">Delete</x-button>
            </div>
        </form>
    </section>
</div>
