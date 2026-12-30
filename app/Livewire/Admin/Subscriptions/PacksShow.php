<?php

namespace App\Livewire\Admin\Subscriptions;

use App\Enums\SubscriptionPackResultStatus;
use App\Enums\SubscriptionPackStatus;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\SubscriptionPack;
use App\Models\SubscriptionPackItem;
use App\Services\AuditLogger;
use App\Services\SubscriptionPackOrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

class PacksShow extends Component
{
    public SubscriptionPack $pack;

    #[Url(except: 'all')]
    public string $filter = 'all';

    // Edit mode state (only when Draft/Published and zero orders exist).
    public bool $editing = false;

    public string $editName = '';

    public string $editNote = '';

    public string $editSearch = '';

    // Cancel confirmation modal state.
    public bool $cancelModalOpen = false;

    public string $cancelReason = '';

    /** @var list<array{product_id: int, product_package_id: ?int, name: string, variant_label: string, unit: string, quantity_per_person: string, unit_price_paise: int, mrp_paise: int, variants: list<array{id: int, label: string, price_paise: int, mrp_paise: int}>}> */
    public array $editItems = [];

    public function mount(SubscriptionPack $pack): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);
        $this->pack = $pack->load(['items', 'creator:id,name']);
    }

    public function canEdit(): bool
    {
        return ! $this->pack->isLocked()
            && in_array($this->pack->status, [SubscriptionPackStatus::Draft, SubscriptionPackStatus::Published], true);
    }

    public function startEdit(): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);
        if (! $this->canEdit()) {
            $this->addError('pack', 'Items are locked because orders exist.');

            return;
        }

        $this->pack->load(['items.product.packages']);
        $this->editName = (string) $this->pack->name;
        $this->editNote = (string) ($this->pack->note ?? '');
        $this->editSearch = '';
        $this->editItems = [];

        foreach ($this->pack->items as $item) {
            $variants = [];
            if ($item->product !== null) {
                $variants = $item->product->packages->map(fn (ProductPackage $p): array => [
                    'id' => (int) $p->id,
                    'label' => $p->label() !== '' ? $p->label() : 'Standard',
                    'price_paise' => (int) $p->selling_price_paise,
                    'mrp_paise' => (int) $p->actual_price_paise,
                ])->values()->all();
            }

            $qty = rtrim(rtrim(number_format((float) $item->quantity_per_person, 3, '.', ''), '0'), '.');

            $this->editItems[] = [
                'product_id' => (int) $item->product_id,
                'product_package_id' => $item->product_package_id !== null ? (int) $item->product_package_id : null,
                'name' => (string) $item->name_snapshot,
                'variant_label' => (string) ($item->variant_label_snapshot ?? ''),
                'unit' => (string) ($item->unit_snapshot ?? 'unit'),
                'quantity_per_person' => $qty !== '' ? $qty : '1',
                'unit_price_paise' => (int) $item->unit_price_paise_snapshot,
                'mrp_paise' => (int) $item->mrp_paise_snapshot,
                'variants' => $variants,
            ];
        }

        $this->resetValidation();
        $this->editing = true;
    }

    public function cancelEdit(): void
    {
        $this->editing = false;
        $this->editSearch = '';
        $this->editItems = [];
        $this->resetValidation();
    }

    public function addEditProduct(int $productId, ?int $packageId = null): void
    {
        if (! $this->editing || ! $this->canEdit()) {
            return;
        }

        $product = Product::query()->with('packages')->find($productId);
        if ($product === null) {
            return;
        }

        /** @var ProductPackage|null $pkg */
        $pkg = $packageId !== null
            ? $product->packages->firstWhere('id', $packageId)
            : $product->packages->first();

        $unit = (string) ($product->unit_of_measure?->value ?? 'unit');
        $isPiece = SubscriptionPackOrderService::isPieceUnit($unit);
        $stepIncrement = $isPiece ? 1.0 : 0.25;

        foreach ($this->editItems as $idx => $existing) {
            if ((int) $existing['product_id'] === (int) $product->id && ($existing['product_package_id'] ?? null) === ($pkg?->id ?? null)) {
                $this->editItems[$idx]['quantity_per_person'] = (string) round((float) $existing['quantity_per_person'] + $stepIncrement, 3);
                $this->editSearch = '';

                return;
            }
        }

        $variants = $product->packages->map(fn (ProductPackage $p): array => [
            'id' => (int) $p->id,
            'label' => $p->label() !== '' ? $p->label() : 'Standard',
            'price_paise' => (int) $p->selling_price_paise,
            'mrp_paise' => (int) $p->actual_price_paise,
        ])->values()->all();

        $this->editItems[] = [
            'product_id' => (int) $product->id,
            'product_package_id' => $pkg?->id,
            'name' => (string) $product->name,
            'variant_label' => $pkg !== null ? $pkg->label() : '',
            'unit' => $unit,
            'quantity_per_person' => $isPiece ? '1' : '0.5',
            'unit_price_paise' => (int) ($pkg?->selling_price_paise ?? 0),
            'mrp_paise' => (int) ($pkg?->actual_price_paise ?? 0),
            'variants' => $variants,
        ];
        $this->editSearch = '';
    }

    public function updatedEditItems(mixed $value, ?string $key = null): void
    {
        if ($key === null || preg_match('/^(\d+)\.product_package_id$/', $key, $matches) !== 1) {
            return;
        }

        $idx = (int) $matches[1];
        if (! isset($this->editItems[$idx])) {
            return;
        }

        $selectedId = (int) $value;
        foreach ($this->editItems[$idx]['variants'] ?? [] as $variant) {
            if ((int) $variant['id'] === $selectedId) {
                $this->editItems[$idx]['product_package_id'] = (int) $variant['id'];
                $this->editItems[$idx]['variant_label'] = (string) $variant['label'];
                $this->editItems[$idx]['unit_price_paise'] = (int) $variant['price_paise'];
                $this->editItems[$idx]['mrp_paise'] = (int) $variant['mrp_paise'];

                return;
            }
        }
    }

    public function removeEditItem(int $index): void
    {
        unset($this->editItems[$index]);
        $this->editItems = array_values($this->editItems);
    }

    public function saveEdit(): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);
        if (! $this->canEdit()) {
            $this->addError('pack', 'Items are locked because orders exist.');
            $this->editing = false;

            return;
        }

        $this->validate([
            'editName' => ['required', 'string', 'max:120'],
            'editNote' => ['nullable', 'string', 'max:500'],
            'editItems' => ['required', 'array', 'min:1'],
            'editItems.*.quantity_per_person' => ['required', 'numeric', 'gt:0'],
        ], [
            'editItems.required' => 'Add at least one product before saving.',
            'editItems.min' => 'Add at least one product before saving.',
        ]);

        foreach ($this->editItems as $idx => $item) {
            $qty = (float) ($item['quantity_per_person'] ?? 0);
            if (SubscriptionPackOrderService::isPieceUnit($item['unit'] ?? null) && ($qty < 1 || abs($qty - round($qty)) > 0.0001)) {
                $this->addError("editItems.{$idx}.quantity_per_person", 'Piece items need whole numbers');
                $this->addError('editItems', 'Piece items need whole numbers');

                return;
            }
            if (! SubscriptionPackOrderService::isPieceUnit($item['unit'] ?? null) && $qty < 0.25) {
                $this->addError("editItems.{$idx}.quantity_per_person", 'Minimum quantity is 0.25');

                return;
            }
        }

        $resetCount = DB::transaction(function (): int {
            $this->pack->update([
                'name' => trim($this->editName),
                'note' => trim($this->editNote) !== '' ? trim($this->editNote) : null,
            ]);

            $this->pack->items()->delete();
            foreach ($this->editItems as $idx => $item) {
                SubscriptionPackItem::query()->create([
                    'pack_id' => $this->pack->id,
                    'product_id' => $item['product_id'],
                    'product_package_id' => $item['product_package_id'],
                    'name_snapshot' => $item['name'],
                    'variant_label_snapshot' => $item['variant_label'] ?: null,
                    'unit_snapshot' => $item['unit'] ?: null,
                    'quantity_per_person' => $item['quantity_per_person'],
                    'unit_price_paise_snapshot' => $item['unit_price_paise'],
                    'mrp_paise_snapshot' => $item['mrp_paise'],
                    'sort_order' => $idx,
                ]);
            }

            // Reset stale Needs attention / Waiting for stock rows since no orders exist.
            return $this->pack->results()
                ->whereNull('order_id')
                ->whereIn('status', [
                    SubscriptionPackResultStatus::NeedsAttention->value,
                    SubscriptionPackResultStatus::WaitingForStock->value,
                ])
                ->delete();
        }, 5);

        app(AuditLogger::class)->log(
            action: 'subscription.pack_updated',
            targetLabel: "subscription_pack:{$this->pack->id}",
            newState: [
                'name' => trim($this->editName),
                'items_count' => count($this->editItems),
                'reset_results' => $resetCount,
            ],
        );

        $this->editing = false;
        $this->editSearch = '';
        $this->editItems = [];
        $this->pack = $this->pack->fresh(['items', 'creator:id,name']);
        session()->flash('pack_status', 'Pack items saved.'.($resetCount > 0 ? " {$resetCount} previous failed/waiting rows were reset." : ''));
    }

    public function createOrders(SubscriptionPackOrderService $service): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);
        try {
            $res = $service->generateOrders($this->pack, auth()->user(), false);
            session()->flash('pack_status', "Orders run complete: {$res['created']} created, {$res['skipped']} skipped, {$res['needs_attention']} need attention.");
        } catch (ValidationException $e) {
            $this->addError('pack', collect($e->errors())->flatten()->first() ?? 'Could not create orders.');
        }
        $this->pack = $this->pack->fresh(['items', 'creator:id,name']);
    }

    public function retryFailed(SubscriptionPackOrderService $service): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);
        try {
            $res = $service->generateOrders($this->pack, auth()->user(), true);
            session()->flash('pack_status', "Retry complete: {$res['created']} created, {$res['waiting_for_stock']} waiting for stock, {$res['needs_attention']} still need attention.");
        } catch (ValidationException $e) {
            $this->addError('pack', collect($e->errors())->flatten()->first() ?? 'Retry failed.');
        }
        $this->pack = $this->pack->fresh(['items', 'creator:id,name']);
    }

    public function retrySingle(int $subscriptionId, SubscriptionPackOrderService $service): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);
        try {
            $res = $service->generateOrders($this->pack, auth()->user(), true, false, $subscriptionId);
            session()->flash('pack_status', "Retry complete: {$res['created']} created, {$res['waiting_for_stock']} waiting for stock, {$res['needs_attention']} still need attention.");
        } catch (ValidationException $e) {
            $this->addError('pack', collect($e->errors())->flatten()->first() ?? 'Retry failed.');
        }
        $this->pack = $this->pack->fresh(['items', 'creator:id,name']);
    }

    public function openCancelModal(): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);
        $this->cancelReason = '';
        $this->cancelModalOpen = true;
    }

    public function closeCancelModal(): void
    {
        $this->cancelModalOpen = false;
        $this->cancelReason = '';
    }

    public function cancelPack(SubscriptionPackOrderService $service): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);
        try {
            $res = $service->cancelPack($this->pack, auth()->user(), $this->cancelReason !== '' ? $this->cancelReason : null);
            $cnt = (int) ($res['cancelled_orders'] ?? 0);
            session()->flash('pack_status', "Pack cancelled. {$cnt} ".($cnt === 1 ? 'order' : 'orders').' cancelled and stock released.');
            $this->cancelModalOpen = false;
            $this->cancelReason = '';
        } catch (ValidationException $e) {
            $this->cancelModalOpen = false;
            $this->addError('pack', collect($e->errors())->flatten()->first() ?? 'Cannot cancel pack.');
        }
        $this->pack = $this->pack->fresh(['items', 'creator:id,name']);
    }

    public function render(SubscriptionPackOrderService $packService): View
    {
        $allResults = $this->pack->results()
            ->with([
                'subscription.slot',
                'subscription.localStore',
                'order:id,order_code,assigned_delivery_partner_id',
                'order.assignedDeliveryPartner:id,user_id,partner_code',
                'order.assignedDeliveryPartner.user:id,name',
            ])
            ->orderBy('id')
            ->get();

        $createdCount = $allResults->whereIn('status', [SubscriptionPackResultStatus::Created, SubscriptionPackResultStatus::CreatedPartial])->count();
        $waitingCount = $allResults->where('status', SubscriptionPackResultStatus::WaitingForStock)->count();
        $needsCount = $allResults->where('status', SubscriptionPackResultStatus::NeedsAttention)->count();
        $skippedCount = $allResults->where('status', SubscriptionPackResultStatus::Skipped)->count();
        $dueCount = $createdCount + $waitingCount + $needsCount;

        $filteredResults = match ($this->filter) {
            'created' => $allResults->whereIn('status', [SubscriptionPackResultStatus::Created, SubscriptionPackResultStatus::CreatedPartial]),
            'waiting_for_stock' => $allResults->where('status', SubscriptionPackResultStatus::WaitingForStock),
            'skipped' => $allResults->where('status', SubscriptionPackResultStatus::Skipped),
            'needs_attention' => $allResults->where('status', SubscriptionPackResultStatus::NeedsAttention),
            default => $allResults,
        };

        $stockSummary = $packService->stockSummaryForPack($this->pack);
        $shortages = array_values(array_filter($stockSummary, fn (array $r): bool => $r['short']));

        $editSearchProducts = collect();
        if ($this->editing) {
            $editSearchProducts = Product::query()
                ->with(['packages', 'category:id,name', 'primaryImage'])
                ->withSum(['storeInventories as stock_on_hand_sum' => fn (Builder $q) => $q->where('is_active', true)], 'quantity_on_hand')
                ->withSum(['storeInventories as stock_reserved_sum' => fn (Builder $q) => $q->where('is_active', true)], 'reserved_quantity')
                ->where('is_active', true)
                ->when(trim($this->editSearch) !== '', function (Builder $q): void {
                    $term = '%'.trim($this->editSearch).'%';
                    $q->where(function (Builder $sub) use ($term): void {
                        $sub->where('name', 'like', $term)
                            ->orWhere('sku', 'like', $term);
                    });
                })
                ->orderBy('name')
                ->limit(trim($this->editSearch) !== '' ? 15 : 8)
                ->get();
        }

        $packOrders = $this->pack->orders()->get(['id', 'order_code', 'order_status', 'delivery_status']);
        $blockingOrdersCount = $packOrders->filter(fn ($o): bool => in_array($o->delivery_status, [
            \App\Enums\OrderDeliveryStatus::OutForDelivery,
            \App\Enums\OrderDeliveryStatus::Delivered,
        ], true) || $o->order_status === \App\Enums\OrderStatus::Completed)->count();
        $cancellableOrdersCount = $packOrders->filter(fn ($o): bool => $o->order_status !== \App\Enums\OrderStatus::Cancelled && ! in_array($o->delivery_status, [
            \App\Enums\OrderDeliveryStatus::OutForDelivery,
            \App\Enums\OrderDeliveryStatus::Delivered,
        ], true) && $o->order_status !== \App\Enums\OrderStatus::Completed)->count();

        return view('livewire.admin.subscriptions.packs-show', [
            'pack' => $this->pack,
            'isLocked' => $this->pack->isLocked(),
            'canEdit' => $this->canEdit(),
            'hasFractionalPiece' => SubscriptionPackOrderService::hasFractionalPieceItem($this->pack),
            'editSearchProducts' => $editSearchProducts,
            'cancellableOrdersCount' => $cancellableOrdersCount,
            'blockingOrdersCount' => $blockingOrdersCount,
            'createdCount' => $createdCount,
            'waitingCount' => $waitingCount,
            'needsCount' => $needsCount,
            'skippedCount' => $skippedCount,
            'dueCount' => $dueCount,
            'stockSummary' => $stockSummary,
            'shortages' => $shortages,
            'results' => $filteredResults->values(),
        ])->layout('layouts.admin', [
            'title' => $this->pack->name,
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Subscriptions', 'url' => route('admin.subscriptions.index')],
                ['label' => 'Daily Packs', 'url' => route('admin.subscriptions.packs.index')],
                ['label' => $this->pack->name],
            ],
        ]);
    }
}
