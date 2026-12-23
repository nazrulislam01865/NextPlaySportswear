<?php

namespace App\Http\Controllers\Storefront\Account;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\BulkQuoteRequest;
use App\Services\Storefront\ContactMessageWriter;
use App\Services\Email\TransactionalEmailManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;
use App\Services\Storefront\CustomerAccountService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupportCenterController extends Controller
{
    public function __construct(private readonly CustomerAccountService $accounts) {}

    private function page(string $name, Request $request, array $data): View
    {
        return view('storefront.account.support.'.$name, $data + [
            'account' => $this->accounts->sidebarData($request->user('web')),
            'navigation' => $this->accounts->accountNavigation(),
            'seo' => ['title' => 'Help & Support | NextPlay Sportswear', 'robots' => 'noindex, nofollow'],
        ]);
    }

    public function index(Request $request): View
    {
        // Email and order references from the public contact form are not proof of ownership.
        $owned = ContactMessage::query()->where('customer_user_id', $request->user('web')->id);
        $open = (clone $owned)->whereIn('status', [ContactMessage::STATUS_NEW, ContactMessage::STATUS_IN_REVIEW])->count();
        $tickets = $owned->latest('id')->paginate(12, ['id', 'topic', 'subject', 'order_number', 'quote_reference', 'status']);

        $ownerId = $request->user('web')->getKey();
        $orders = Order::query()->where('user_id', $ownerId)->latest('id')->pluck('order_number', 'id');
        $quotes = BulkQuoteRequest::query()->where('user_id', $ownerId)->latest('id')->pluck('reference', 'id');

        return $this->page('index', $request, compact('tickets', 'open', 'orders', 'quotes'));
    }

    public function store(Request $request, ContactMessageWriter $writer, TransactionalEmailManager $emails): RedirectResponse
    {
        $customer = $request->user('web');
        abort_unless($customer && $customer->isCustomer() && $customer->hasVerifiedEmail(), 403);
        $data = $request->validateWithBag('supportTicket', [
            'topic' => ['required', Rule::in(array_keys(ContactMessage::topics()))],
            'related' => ['nullable', 'string', 'max:32', 'regex:/^(order|quote):[1-9][0-9]{0,17}$/D'],
            'subject' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,pdf'],
        ]);

        $details = [
            'name' => $customer->name, 'email' => $customer->email,
            'topic' => $data['topic'], 'subject' => $data['subject'], 'message' => $data['message'],
        ];
        if (!empty($data['related'])) {
            [$kind, $id] = explode(':', $data['related'], 2);
            $isOrder = $kind === 'order';
            $reference = ($isOrder ? Order::query() : BulkQuoteRequest::query())
                ->where('user_id', $customer->getKey())->whereKey($id)
                ->value($isOrder ? 'order_number' : 'reference');
            if (!$reference) {
                throw ValidationException::withMessages(['related' => 'Choose an order or quote from your account.'])
                    ->errorBag('supportTicket');
            }
            $details[$isOrder ? 'order_number' : 'quote_reference'] = $reference;
        }

        try {
            $contact = $writer->save($request, $details);
        } catch (Throwable $exception) {
            report($exception);
            return redirect()->route('account.support.index')->withInput($request->only('topic', 'related', 'subject', 'message'))
                ->withErrors(['attachment' => 'Your request could not be saved. Please try again.'], 'supportTicket');
        }
        $emails->contactReceived($contact);

        return redirect()->route('account.support.index')
            ->with('status', 'Support ticket '.$contact->ticketReference().' submitted.');
    }

    public function show(Request $request, int $ticket): View
    {
        $ticket = ContactMessage::query()->where('customer_user_id', $request->user('web')->id)
            ->findOrFail($ticket, ['id', 'topic', 'subject', 'order_number', 'quote_reference', 'status', 'message', 'created_at']);

        return $this->page('show', $request, compact('ticket'));
    }
}
