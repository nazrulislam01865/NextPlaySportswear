{{-- Shared themed confirmation surface. The enclosing Alpine form supplies confirmation and resolveConfirmation(). --}}
<dialog x-ref="adminConfirmationDialog" data-admin-confirmation
    class="category-delete-dialog m-auto w-full max-w-lg rounded-2xl border-0 bg-white p-0 shadow-2xl"
    aria-labelledby="admin-confirmation-title" aria-describedby="admin-confirmation-message"
    @cancel.prevent="resolveConfirmation(false)" @keydown.escape.stop @click.self="resolveConfirmation(false)">
    <div class="category-delete-panel max-h-[88vh] overflow-y-auto">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 p-5">
            <div class="flex min-w-0 items-center gap-3">
                <svg class="h-6 w-6 shrink-0 text-brand-red" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4m0 4h.01"/></svg>
                <h2 id="admin-confirmation-title" class="text-xl font-bold text-brand-ink" x-text="confirmation.title"></h2>
            </div>
            <button type="button" class="grid h-10 w-10 shrink-0 place-items-center rounded-full border border-slate-200 text-xl text-slate-500" aria-label="Close confirmation" @click="resolveConfirmation(false)">×</button>
        </div>
        <div class="grid gap-4 p-5">
            <template x-for="(detail,index) in confirmation.details" :key="index">
                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 min-w-0">
                    <p class="text-sm text-slate-500" x-text="detail.label"></p>
                    <p class="mt-1 font-bold text-brand-ink break-words" x-text="detail.value"></p>
                </div>
            </template>
            <p id="admin-confirmation-message" class="text-sm text-slate-600" x-text="confirmation.message"></p>
        </div>
        <div class="flex flex-wrap justify-end gap-3 border-t border-slate-200 bg-slate-50 p-4">
            <button type="button" x-ref="adminConfirmationCancel" class="np-secondary-button" @click="resolveConfirmation(false)">Cancel</button>
            <button type="button" class="np-primary-button" @click="resolveConfirmation(true)" x-text="confirmation.confirmLabel"></button>
        </div>
    </div>
</dialog>
