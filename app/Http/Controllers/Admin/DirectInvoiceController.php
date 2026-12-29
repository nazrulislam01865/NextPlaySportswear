<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DirectInvoiceRequest;
use App\Models\DirectInvoice;
use App\Models\CountryCallingCode;
use App\Models\InvoiceCurrency;
use App\Models\DirectInvoiceItem;
use App\Models\DirectInvoicePayment;
use App\Models\Product;
use App\Models\User;
use App\Services\Invoices\DirectInvoiceService;
use App\Services\Invoices\DirectInvoiceTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class DirectInvoiceController extends Controller
{
    public function __construct(
        private readonly DirectInvoiceService $service,
        private readonly DirectInvoiceTokenService $tokens,
    ) {}

    public function index(Request $request): View
    {
        $this->viewPermission();
        $filters = $request->validate(['q' => ['nullable','string','max:100'], 'status' => ['nullable','string','max:24']]);
        $query = DirectInvoice::query()->with(['items:id,direct_invoice_id,item_type,quantity', 'order:id,direct_invoice_id,order_number,deleted_at'])
            ->withSum(['payments as paid_sum' => fn ($query) => $query->where('status','paid')], 'amount_minor');
        if ($q = trim($filters['q'] ?? '')) {
            $query->where(fn ($sub) => $sub->where('number','like','%'.$q.'%')->orWhere('customer_name','like','%'.$q.'%')->orWhere('customer_email','like','%'.$q.'%')->orWhere('reference','like','%'.$q.'%')->orWhereHas('items', fn ($items) => $items->where('sku','like','%'.$q.'%')->orWhere('name','like','%'.$q.'%')));
        }
        if (isset(DirectInvoice::STATUSES[$filters['status'] ?? ''])) $query->where('status', $filters['status']);
        $base = DirectInvoice::query()->whereNotNull('issued_at')->whereNull('cancelled_at');
        $paid = DB::table('direct_invoice_payments')->where('status','paid')->selectRaw('direct_invoice_id, SUM(amount_minor) AS paid')->groupBy('direct_invoice_id');
        $totals = (clone $base)->leftJoinSub($paid, 'paid_rows', 'paid_rows.direct_invoice_id','=','direct_invoices.id')
            ->selectRaw('direct_invoices.currency, SUM(COALESCE(paid_rows.paid,0)) AS received, SUM(CASE WHEN direct_invoices.total_minor > COALESCE(paid_rows.paid,0) THEN direct_invoices.total_minor-COALESCE(paid_rows.paid,0) ELSE 0 END) AS outstanding')
            ->groupBy('direct_invoices.currency')->get();
        $stats = [
            'issued_count' => (clone $base)->count(),
            'payment_received' => $totals->pluck('received','currency')->map(fn ($a)=>(int)$a)->all(),
            'outstanding' => $totals->pluck('outstanding','currency')->map(fn ($a)=>(int)$a)->all(),
            'orders_count' => (clone $base)->whereHas('order')->count(),
            'fully_paid_count' => (clone $base)->where('status','paid')->count(),
        ];
        return view('admin.direct-invoices.index', ['invoices'=>$query->latest('id')->paginate($this->adminPerPage(25))->withQueryString(), 'stats'=>$stats, ...$this->controls()]);
    }

    public function create(): View
    {
        $this->managePermission();
        return $this->form(null);
    }

    public function edit(DirectInvoice $invoice): View
    {
        $this->managePermission();
        abort_unless($invoice->status === 'draft' && !$invoice->issued_at, 409, 'Issued invoices cannot be edited.');
        return $this->form($invoice);
    }

    public function store(DirectInvoiceRequest $request): RedirectResponse
    {
        try {
            $invoice = $this->service->saveDraft($request->validated(), $request->user('admin'));
        } catch (ValidationException $error) {
            throw $error->redirectTo(route('admin.direct-invoices.create'));
        }
        if ($request->input('intent') === 'save') return redirect()->route('admin.direct-invoices.index')->with('status','Draft saved. No email sent.');
        return redirect()->route('admin.direct-invoices.show', $invoice)->with('status','Draft saved. Review before issuing.');
    }

    public function update(DirectInvoiceRequest $request, DirectInvoice $invoice): RedirectResponse
    {
        try {
            $invoice = $this->service->saveDraft($request->validated(), $request->user('admin'), $invoice);
        } catch (ValidationException $error) {
            // Issued/stale drafts are never reopened by validation recovery.
            if ($invoice->fresh()?->status !== 'draft') {
                return redirect()->route('admin.direct-invoices.show', $invoice)->withErrors($error->errors());
            }
            throw $error->redirectTo(route('admin.direct-invoices.edit', $invoice));
        }
        if ($request->input('intent') === 'save') return redirect()->route('admin.direct-invoices.index')->with('status','Draft updated. No email sent.');
        return redirect()->route('admin.direct-invoices.show', $invoice)->with('status','Draft updated. Review before issuing.');
    }

    public function show(DirectInvoice $invoice): View
    {
        $this->viewPermission();
        $invoice->load(['items','payments','order','emails','creator:id,name','issuer:id,name','canceller:id,name']);
        $issuanceMessage = $invoice->status === 'draft' && $this->canManage() ? $this->service->issuanceMessage($invoice) : null;
        return view('admin.direct-invoices.show', [
            'invoice'=>$invoice, 'paymentUrl'=>$this->canManage() ? $this->tokens->url($invoice) : null,
            'canManage'=>$this->canManage(),
            'canIssue'=>$this->canManage() && $invoice->status === 'draft' && $issuanceMessage === null,
            'issuanceMessage'=>$issuanceMessage,
            'canResend'=>$this->canManage() && $invoice->status !== 'draft' && $this->service->mayResend($invoice),
        ]);
    }

    public function issue(Request $request, DirectInvoice $invoice): RedirectResponse
    {
        $this->managePermission();
        try {
            $data = $request->validate(['revision'=>['required','integer','min:1'], 'confirmed'=>['accepted']]);
            $this->service->issue($invoice, (int) $data['revision'], auth('admin')->user());
        } catch (ValidationException $e) {
            return redirect()->route('admin.direct-invoices.show',$invoice)->withErrors($e->errors());
        }
        return redirect()->route('admin.direct-invoices.show',$invoice)->with('status','Invoice issued. Check email outbox for delivery status.');
    }

    public function resend(DirectInvoice $invoice): RedirectResponse
    {
        $this->managePermission();
        $redirect = redirect()->route('admin.direct-invoices.show',$invoice);
        // Private admin responses omit Referer. Never fall back to a previous
        // JSON lookup route on validation, nor navigate/re-submit a mutation.
        try {
            $email = $this->service->resend($invoice, auth('admin')->user())->fresh();
        } catch (ValidationException $e) {
            return $redirect->withErrors($e->errors());
        }
        if ($email->status === 'failed') {
            return $redirect->withErrors(['invoice'=>'Invoice email delivery failed. Check the configured transactional email service and the outbox before resending.']);
        }
        return $redirect->with('status', $email->status === 'sent'
            ? 'Invoice email accepted for delivery to the saved customer.'
            : 'Invoice email scheduled for delivery to the saved customer. Check Email Outbox for its status.');
    }

    public function cancel(DirectInvoice $invoice): RedirectResponse
    {
        $this->managePermission();
        try {
            $this->service->cancel($invoice, auth('admin')->user());
        } catch (ValidationException $e) {
            return redirect()->route('admin.direct-invoices.show',$invoice)->withErrors($e->errors());
        }
        return redirect()->route('admin.direct-invoices.show',$invoice)->with('status','Invoice cancelled and payment link revoked.');
    }

    public function pdf(DirectInvoice $invoice): Response
    {
        $this->viewPermission();
        return response($this->service->document($invoice), 200, [
            'Content-Type'=>'application/pdf', 'Content-Disposition'=>'attachment; filename="'.$invoice->number.'.pdf"',
            'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff',
        ]);
    }

    public function attachment(DirectInvoice $invoice, DirectInvoiceItem $item): Response
    {
        $this->viewPermission();
        abort_unless($item->direct_invoice_id === $invoice->id && $item->attachment, 404);
        $path = $item->attachment['path'] ?? '';
        abort_unless(str_starts_with($path, 'customer-artwork/direct-invoices/'.$invoice->id.'/') && Storage::disk('local')->exists($path),404);
        // Force attachment rather than interpreting user-provided artwork as a page.
        $filename = preg_replace('/[^A-Za-z0-9 ._-]/','_', basename($item->attachment['original_name'] ?? 'artwork')) ?: 'artwork';
        return Storage::disk('local')->download($path,$filename,['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    public function catalog(Request $request): JsonResponse
    {
        $this->managePermission();
        $data = $request->validate(['q'=>['nullable','string','max:100']]);
        $q = trim($data['q'] ?? '');
        if (mb_strlen($q) < 2) return response()->json(['results'=>[]])->header('Cache-Control','private, no-store');
        $pattern = $this->lookupPattern($q);
        $products = $this->catalogueQuery()
            ->where(fn($sub)=>$sub->whereRaw("sku LIKE ? ESCAPE '!'",[$pattern])->orWhereRaw("name LIKE ? ESCAPE '!'",[$pattern]))
            ->orderBy('name')->limit(20)->get();
        return response()->json(['results'=>$products->map(fn($p)=>$this->catalogueRecord($p))->all()])->header('Cache-Control','private, no-store');
    }

    public function customers(Request $request): JsonResponse
    {
        $this->managePermission();
        $data = $request->validate(['q'=>['nullable','string','max:100']]);
        $q = trim($data['q'] ?? '');
        if (mb_strlen($q) < 2) return response()->json(['results'=>[]])->header('Cache-Control','private, no-store');
        $pattern = $this->lookupPattern($q);
        $users = User::query()->where('role','customer')->where('is_active',true)
            ->where(fn($s)=>$s->whereRaw("name LIKE ? ESCAPE '!'",[$pattern])->orWhereRaw("email LIKE ? ESCAPE '!'",[$pattern]))
            ->with(['invoiceBillingAddress','invoiceShippingAddress'])
            ->orderBy('name')->limit(20)->get(['id','name','email','company_name','phone']);
        // Only pick active Master Data matches for the selected address country.
        // Query bounded by the result addresses, not the full country catalogue.
        $names = $users->map(fn($user) => trim((string) ($user->invoiceShippingAddress?->country ?? $user->invoiceBillingAddress?->country)))
            ->filter()->unique()->values();
        $countryRows = CountryCallingCode::query()->active()
            ->where(fn ($query) => $query->whereIn('iso_code', $names->map(fn ($name) => strtoupper($name))->all())
                ->orWhereIn(DB::raw('LOWER(country_name)'), $names->map(fn ($name)=>mb_strtolower($name))->all()))
            ->get(['iso_code','country_name']);
        $countryCodes = $countryRows->keyBy('iso_code');
        $countryNames = $countryRows->keyBy(fn ($row) => mb_strtolower($row->country_name));
        return response()->json(['results'=>$users->map(function($user) use ($countryCodes,$countryNames) {
            $billing = $user->invoiceBillingAddress;
            $shipping = $user->invoiceShippingAddress;
            $addressText = fn($a) => $a ? implode("\n",array_filter([$a->address_line_1,$a->address_line_2,implode(' ',array_filter([$a->city,$a->state,$a->postal_code],fn($part)=>filled($part))),$a->country])) : '';
            $country = trim((string) ($shipping?->country ?? $billing?->country));
            $match = $countryCodes->get(strtoupper($country)) ?? $countryNames->get(mb_strtolower($country));
            return ['id'=>$user->id,'name'=>$user->name,'label'=>$user->name.' · '.$user->email,'email'=>$user->email,'company'=>$user->company_name,'phone'=>$user->phone,
                'country'=>$match?->iso_code ?? '', 'country_label'=>$match?->country_name ?? '',
                'billing_address'=>$addressText($billing),'shipping_address'=>$addressText($shipping),
                'postal_code'=>$shipping?->postal_code ?? '', 'state'=>$shipping?->state ?? '', 'city'=>$shipping?->city ?? ''];
        })->all()])->header('Cache-Control','private, no-store');
    }

    public function remoteAreaStatus(Request $request): JsonResponse
    {
        $this->managePermission();
        // Explicit JSON avoids the admin form redirect policy on invalid lookup input.
        $validation=\Illuminate\Support\Facades\Validator::make($request->only(['country','postal_code','state','city']),[
            'country'=>['required','string','size:2','regex:/^[A-Z]{2}$/D'],
            'postal_code'=>['required','string','min:3','max:30','regex:/^(?=(?:[^A-Za-z0-9]*[A-Za-z0-9]){3})[A-Za-z0-9\-\s]+$/D'],
            'state'=>['nullable','string','max:120'],
            'city'=>['nullable','string','max:120'],
        ]);
        if ($validation->fails()) return response()->json(['message'=>'Check the delivery address fields.','errors'=>$validation->errors()],422)
            ->header('Cache-Control','private, no-store');
        $data=$validation->validated();
        $country=CountryCallingCode::query()->active()->where('iso_code',$data['country'])->first(['id','iso_code','country_name']);
        if (!$country) return response()->json(['message'=>'Choose an active country from Master Data.','errors'=>['country'=>['Choose an active country from Master Data.']]],422)
            ->header('Cache-Control','private, no-store');
        $remote=app(\App\Services\Invoices\InvoiceDeliveryAreaService::class)->classify($data['postal_code'],$country,$data['state'] ?? null,$data['city'] ?? null);
        return response()->json(['remote'=>$remote===true])->header('Cache-Control','private, no-store');
    }

    public function countries(Request $request): JsonResponse
    {
        $this->managePermission();
        $data = $request->validate(['q'=>['nullable','string','max:100']]);
        $q = trim($data['q'] ?? '');
        // Bound discovery and disallow wildcard enumeration. Initial and
        // one-character input never query the Master Data table.
        if (mb_strlen($q) < 2 || str_contains($q,'%') || str_contains($q,'_')) {
            return response()->json(['results'=>[]])->header('Cache-Control','private, no-store');
        }
        $rows = CountryCallingCode::query()->active()
            ->where(fn ($query) => $query->where('iso_code', strtoupper($q))->orWhere('country_name','like','%'.$q.'%'))
            ->ordered()->limit(20)->get(['iso_code','country_name']);
        return response()->json(['results'=>$rows->map(fn ($row)=>['id'=>$row->iso_code,'label'=>$row->country_name])->all()])
            ->header('Cache-Control','private, no-store');
    }

    public function currencies(Request $request): JsonResponse
    {
        $this->managePermission();
        $data = $request->validate(['q'=>['nullable','string','max:100']]);
        $q = trim($data['q'] ?? '');
        if (mb_strlen($q) < 2 || str_contains($q,'%') || str_contains($q,'_')) {
            return response()->json(['results'=>[]])->header('Cache-Control','private, no-store');
        }
        $rows = InvoiceCurrency::query()->active()
            ->where(fn($query) => $query->where('code','like','%'.strtoupper($q).'%')->orWhere('name','like','%'.$q.'%'))
            ->ordered()->limit(20)->get(['code','name']);
        return response()->json(['results'=>$rows->map(fn($row)=>['id'=>$row->code,'label'=>$row->code.' — '.$row->name])->all()])
            ->header('Cache-Control','private, no-store');
    }

    public function transactions(Request $request): View
    {
        $this->viewPermission();
        $payments = DirectInvoicePayment::query()->with('invoice:id,number,customer_name,customer_email,currency')->latest('id')->paginate($this->adminPerPage(25));
        return view('admin.direct-invoices.transactions',['payments'=>$payments,...$this->controls()]);
    }

    /** Treat user-entered SKU/email wildcard characters as literal text. */
    private function lookupPattern(string $q): string
    {
        return '%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';
    }

    private function safeProductImage(?string $url): ?string
    {
        if (!$url) return null;
        $path = \App\Support\PublicMedia::storedPathFromUrl($url);
        if ($path) return \App\Support\PublicMedia::storedPathUrl($path);
        if (str_starts_with($url, '/images/') && \App\Support\PublicUrl::isAllowed($url)) return $url;
        return null;
    }

    private function catalogueQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return Product::query()->published()->with([
            'category:id,name','subcategory:id,name',
            'images'=>fn ($images) => $images->select('id','product_id','path','url','is_primary','sort_order')->limit(1),
        ])->select(['id','name','sku','currency','base_price','sample_available','sample_charge','minimum_quantity','maximum_quantity','track_inventory','stock_quantity','allow_backorder','category_id','subcategory_id','specifications']);
    }

    private function catalogueRecord(Product $product): array
    {
        return [
            ...$product->only(['id','name','sku','currency','base_price','sample_available','sample_charge','minimum_quantity','maximum_quantity','track_inventory','stock_quantity','allow_backorder']),
            'label'=>$product->name.' · '.$product->sku,
            'category'=>$product->category?->name ?? $product->subcategory?->name,
            'catalogue_specifications'=>$this->catalogueSpecifications($product),
            'image_url'=>$this->safeProductImage($product->primaryImageUrl()),
        ];
    }

    /** Restore only explicitly selected catalogue items after a rejected form.
     *  Normal page loads never fetch an initial catalogue listing. */
    private function oldItemCatalog(): array
    {
        $rows = old('items', []);
        if (!is_array($rows)) return [];
        $ids = [];
        foreach (array_slice($rows, 0, 30) as $row) {
            if (!is_array($row) || ($row['source_type'] ?? null) !== 'catalogue') continue;
            $id = filter_var($row['product_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($id !== false) $ids[$id] = $id;
        }
        if (!$ids) return [];
        return $this->catalogueQuery()->whereIn('id', array_values($ids))->get()
            ->mapWithKeys(fn (Product $product) => [$product->id => $this->catalogueRecord($product)])->all();
    }

    private function catalogueSpecifications(Product $product): array
    {
        $specs = [];
        foreach ($product->specifications ?? [] as $label => $value) {
            if (is_array($value)) {
                $label = $value['name'] ?? $value['label'] ?? '';
                $value = $value['value'] ?? '';
            }
            if (! is_string($label) || ! is_scalar($value)) continue;
            $label = trim(strip_tags($label));
            $value = trim(strip_tags((string) $value));
            if ($label === '' || $value === '' || in_array(strtolower($label), ['sku','moq','minimum order','minimum quantity','price','cost price','tax'], true)) continue;
            $specs[] = ['label'=>mb_substr($label,0,100), 'value'=>mb_substr($value,0,1500)];
            if (count($specs) >= 20) break;
        }
        return $specs;
    }

    private function form(?DirectInvoice $invoice): View
    {
        $decimal=fn($minor)=>number_format((int)$minor/100,2,'.','');
        // Choose a helpful default for a new draft, not a denomination restriction.
        $configured = \App\Payments\StripePresentmentCurrencies::allowed();
        $default = \App\Support\MarketContext::defaultCurrency();
        $preferred = array_values(array_unique(array_merge(in_array($default,$configured,true) ? [$default] : [], $configured)));
        $eligible = InvoiceCurrency::query()->active()->whereIn('code',$preferred)->pluck('code')->all();
        $defaultInvoiceCurrency = collect($preferred)->first(fn ($code) => in_array($code,$eligible,true)) ?? $default;
        $initialCurrency = $invoice?->currency ?? $defaultInvoiceCurrency;
        $chosenCurrency = old('currency', $initialCurrency);
        $currencyRecord = is_string($chosenCurrency) && preg_match('/^[A-Z]{3}$/D',$chosenCurrency)
            ? InvoiceCurrency::query()->active()->whereKey($chosenCurrency)->first(['code','name']) : null;
        $defaultCurrency = $currencyRecord?->code ?? '';
        $initial = $invoice ? [
            ...$invoice->only(['user_id','customer_name','customer_email','company','customer_phone','country','reference','billing_address','shipping_address','postal_code','state','city','is_remote_area','currency','terms','deposit_percent','revision']),
            'issue_date'=>$invoice->issue_date->format('Y-m-d'),'due_date'=>$invoice->due_date?->format('Y-m-d'),
            'shipping'=>$decimal($invoice->shipping_minor),'remote_fee'=>$decimal($invoice->remote_fee_minor),'discount'=>$decimal($invoice->discount_minor),'tax_rate'=>$decimal($invoice->tax_basis_points),
            'items'=>$invoice->items()->get()->map(fn($item)=>[
                ...($item->product_snapshot ?? []),
                ...$item->only(['id','source_type','item_type','product_id','name','sku','category','quantity','specifications']),
                'product_snapshot'=>$item->product_snapshot, 'unit_price'=>$decimal($item->unit_price_minor),
                'artwork_name'=>$item->attachment['original_name'] ?? null,
                'artwork_size'=>$item->attachment['size'] ?? null,
                'image_url'=>$this->safeProductImage(data_get($item->product_snapshot, 'image_url')),
            ])->all(),
        ] : [
            'user_id'=>null,'customer_name'=>'','customer_email'=>'','company'=>'','customer_phone'=>'','country'=>'',
            'reference'=>'','billing_address'=>'','shipping_address'=>'','postal_code'=>'','state'=>'','city'=>'','is_remote_area'=>null,'currency'=>$defaultCurrency,'issue_date'=>now()->format('Y-m-d'),'due_date'=>'',
            'terms'=>'Production begins after the required payment and artwork approval, where applicable.',
            'shipping'=>'0.00','remote_fee'=>'0.00','discount'=>'0.00','tax_rate'=>'0.00','deposit_percent'=>100,'revision'=>1,'items'=>[],
        ];
        $selectedIso = old('country', $initial['country'] ?? '');
        $selected = is_string($selectedIso) && preg_match('/^[A-Z]{2}$/D', $selectedIso)
            ? CountryCallingCode::query()->active()->where('iso_code',$selectedIso)->first(['iso_code','country_name'])
            : null;
        return view('admin.direct-invoices.form', [
            'invoice'=>$invoice,'initial'=>$initial,'oldItemCatalog'=>$this->oldItemCatalog(),
            'selectedCurrency'=>$currencyRecord ? ['id'=>$currencyRecord->code,'label'=>$currencyRecord->code.' — '.$currencyRecord->name] : null,
            'selectedCountry'=>$selected ? ['id'=>$selected->iso_code,'label'=>$selected->country_name] : null,
            ...$this->controls(),
        ]);
    }

    private function canManage(): bool { return (bool) auth('admin')->user()?->canAdmin('direct_invoices.manage'); }
    private function controls(): array { return ['canManage'=>$this->canManage(),'canIssue'=>$this->canManage() && config('direct-invoices.enabled',false)]; }
    private function viewPermission(): void { abort_unless(auth('admin')->user()?->canAdmin('direct_invoices.view'),403); }
    private function managePermission(): void { $this->viewPermission(); abort_unless($this->canManage(),403); }
}
