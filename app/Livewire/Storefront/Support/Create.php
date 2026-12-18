<?php

namespace App\Livewire\Storefront\Support;

use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Services\SupportTicketMediaService;
use App\Services\SupportTicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Create extends Component
{
    use WithFileUploads;

    public string $category = '';

    public string $subject = '';

    public string $body = '';

    public string $priority = 'normal';

    public ?int $orderId = null;

    public string $orderCode = '';

    /** @var array<int, TemporaryUploadedFile> */
    public array $attachments = [];

    public function mount(): void
    {
        if (! Auth::check() || Auth::user()?->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.support.create')]), navigate: false);

            return;
        }

        Gate::authorize('create', SupportTicket::class);

        $orderCode = trim((string) request()->query('order', ''));
        if ($orderCode === '') {
            return;
        }

        $profileId = Auth::user()?->customerProfile?->id;
        $linked = Order::query()
            ->where('order_code', $orderCode)
            ->where('customer_profile_id', $profileId)
            ->first();

        if ($linked !== null) {
            $this->orderId = $linked->id;
            $this->orderCode = $linked->order_code;
            $this->category = SupportTicketCategory::OrderIssue->value;
            $this->subject = 'Issue with order '.$linked->order_code;
        }
    }

    public function removeAttachment(int $slot): void
    {
        unset($this->attachments[$slot]);
    }

    public function save(SupportTicketService $tickets): mixed
    {
        $user = Auth::user();
        abort_unless($user !== null && $user->customerProfile !== null, 403);

        $this->validate([
            'category' => ['required', Rule::in(array_keys(SupportTicketCategory::options()))],
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:5000'],
            'priority' => ['required', Rule::in(array_keys(SupportTicketPriority::options()))],
            'orderId' => ['nullable', 'integer'],
            'attachments' => ['array', 'max:'.SupportTicketMediaService::MAX_FILES_PER_MESSAGE],
            'attachments.*' => ['file', 'max:'.SupportTicketMediaService::MAX_FILE_SIZE_KB],
        ]);

        $orderId = $this->orderId !== null && (int) $this->orderId > 0 ? (int) $this->orderId : null;
        $uploads = array_values(array_filter(
            $this->attachments,
            static fn ($file): bool => $file instanceof TemporaryUploadedFile,
        ));

        try {
            $ticket = $tickets->createForCustomer($user, [
                'category' => $this->category,
                'subject' => $this->subject,
                'body' => $this->body,
                'priority' => $this->priority,
                'order_id' => $orderId,
                'attachments' => $uploads,
            ]);
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $this->reset('attachments');
        $this->dispatch('support-uploader-reset');
        session()->flash('status', 'Ticket '.$ticket->ticket_code.' created.');

        return $this->redirect(route('storefront.support.show', $ticket->ticket_code), navigate: false);
    }

    public function render(): View
    {
        $user = Auth::user();
        abort_unless($user !== null && $user->customerProfile !== null, 403);

        $orders = Order::query()
            ->where('customer_profile_id', $user->customerProfile->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'order_code', 'created_at', 'payable_amount_paise']);

        return view('livewire.storefront.support.create', [
            'orders' => $orders,
            'categoryOptions' => SupportTicketCategory::options(),
            'priorityOptions' => SupportTicketPriority::options(),
            'maxFiles' => SupportTicketMediaService::MAX_FILES_PER_MESSAGE,
            'maxKb' => SupportTicketMediaService::MAX_FILE_SIZE_KB,
        ])->layout('storefrontend.layouts.app', [
            'title' => 'Contact Us — '.brand()->name(),
            'description' => 'Open a support ticket with '.brand()->name().'.',
            'bodyClass' => 'page-body page-account page-support',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
                5 => 'account-hub',
                6 => 'support',
            ],
            'robots' => 'noindex',
        ]);
    }
}
