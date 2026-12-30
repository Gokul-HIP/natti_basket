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
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class PacksIndex extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    // Create pack drawer state
    public string $packDate = '';

    public string $packName = '';

    public string $packNote = '';

    public string $productSearch = '';

    /** @var list<array{product_id: int, product_package_id: ?int, name: string, variant_label: string, unit: string, quantity_per_person: string, unit_price_paise: int, mrp_paise: int}> */
    public array $packItems = [];

    public function mount(): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay();
        $this->packDate = $tomorrow->toDateString();
        $this->packName = 'Daily pack '.$tomorrow->format('D j M');
    }

    public function updatedPackDate(string $value): void
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $d = CarbonImmutable::parse($value, 'Asia/Kolkata');
            $this->packName = 'Daily pack '.$d->format('D j M');
        }
    }

    public function addProduct(int $productId, ?int $packageId = null): void
    {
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

        // Prevent duplicate product+variant rows: increment quantity instead.
        foreach ($this->packItems as $idx => $existing) {
            if ((int) $existing['product_id'] === (int) $product->id && ($existing['product_package_id'] ?? null) === ($pkg?->id ?? null)) {
                $this->packItems[$idx]['quantity_per_person'] = (string) round((float) $existing['quantity_per_person'] + $stepIncrement, 3);
                $this->productSearch = '';

                return;
            }
        }

        $variants = $product->packages->map(fn (ProductPackage $p): array => [
            'id' => (int) $p->id,
            'label' => $p->label() !== '' ? $p->label() : 'Standard',
            'price_paise' => (int) $p->selling_price_paise,
            'mrp_paise' => (int) $p->actual_price_paise,
        ])->values()->all();

        $this->packItems[] = [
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
        $this->productSearch = '';
    }

    public function updatedPackItems(mixed $value, ?string $key = null): void
    {
        if ($key === null || preg_match('/^(\d+)\.product_package_id$/', $key, $matches) !== 1) {
            return;
        }

        $idx = (int) $matches[1];
        if (! isset($this->packItems[$idx])) {
            return;
        }

        $selectedId = (int) $value;
        foreach ($this->packItems[$idx]['variants'] ?? [] as $variant) {
            if ((int) $variant['id'] === $selectedId) {
                $this->packItems[$idx]['product_package_id'] = (int) $variant['id'];
                $this->packItems[$idx]['variant_label'] = (string) $variant['label'];
                $this->packItems[$idx]['unit_price_paise'] = (int) $variant['price_paise'];
                $this->packItems[$idx]['mrp_paise'] = (int) $variant['mrp_paise'];

                return;
            }
        }
    }

    public function removeItem(int $index): void
    {
        unset($this->packItems[$index]);
        $this->packItems = array_values($this->packItems);
    }

    public function saveDraft(): void
    {
        $this->persistPack(publish: false);
    }

    public function publishPack(): void
    {
        $this->persistPack(publish: true);
    }

    private function persistPack(bool $publish): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $todayStr = CarbonImmutable::now('Asia/Kolkata')->toDateString();

        $rules = [
            'packDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$todayStr],
            'packName' => ['required', 'string', 'max:120'],
            'packNote' => ['nullable', 'string', 'max:500'],
            'packItems' => $publish ? ['required', 'array', 'min:1'] : ['array'],
            'packItems.*.quantity_per_person' => ['required', 'numeric', 'gt:0'],
        ];

        $this->validate($rules, [
            'packDate.after_or_equal' => 'Delivery date cannot be in the past.',
            'packItems.required' => 'Add at least one product before publishing.',
            'packItems.min' => 'Add at least one product before publishing.',
        ]);

        foreach ($this->packItems as $idx => $item) {
            $qty = (float) ($item['quantity_per_person'] ?? 0);
            if (SubscriptionPackOrderService::isPieceUnit($item['unit'] ?? null) && ($qty < 1 || abs($qty - round($qty)) > 0.0001)) {
                $this->addError("packItems.{$idx}.quantity_per_person", 'Piece items need whole numbers');
                $this->addError('packItems', 'Piece items need whole numbers');

                return;
            }
            if (! SubscriptionPackOrderService::isPieceUnit($item['unit'] ?? null) && $qty < 0.25) {
                $this->addError("packItems.{$idx}.quantity_per_person", 'Minimum quantity is 0.25');

                return;
            }
        }

        $exists = SubscriptionPack::query()
            ->whereDate('active_delivery_date', $this->packDate)
            ->exists();

        if ($exists) {
            $this->addError('packDate', 'An active Daily Pack already exists for this date.');

            return;
        }

        $pack = DB::transaction(function () use ($publish): SubscriptionPack {
            $created = SubscriptionPack::query()->create([
                'delivery_date' => $this->packDate,
                'active_delivery_date' => $this->packDate,
                'name' => trim($this->packName),
                'status' => $publish ? SubscriptionPackStatus::Published : SubscriptionPackStatus::Draft,
                'note' => trim($this->packNote) !== '' ? trim($this->packNote) : null,
                'created_by' => auth()->id(),
                'published_at' => $publish ? CarbonImmutable::now('Asia/Kolkata') : null,
            ]);

            foreach ($this->packItems as $idx => $item) {
                SubscriptionPackItem::query()->create([
                    'pack_id' => $created->id,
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

            return $created;
        }, 5);

        app(AuditLogger::class)->log(
            action: $publish ? 'subscription.pack_published' : 'subscription.pack_draft_created',
            targetLabel: "subscription_pack:{$pack->id}",
            newState: [
                'delivery_date' => $pack->delivery_date->toDateString(),
                'name' => $pack->name,
                'items_count' => count($this->packItems),
            ],
        );

        $this->redirect(route('admin.subscriptions.packs.show', $pack->id), navigate: false);
    }

    public function resetFilters(): void
    {
        $this->status = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetPage();
    }

    public function render(SubscriptionPackOrderService $packService): View
    {
        $packs = SubscriptionPack::query()
            ->with(['creator:id,name'])
            ->withCount([
                'items',
                'results as created_count' => fn (Builder $q) => $q->whereIn('status', [SubscriptionPackResultStatus::Created->value, SubscriptionPackResultStatus::CreatedPartial->value]),
                'results as cancelled_results_count' => fn (Builder $q) => $q->where('status', SubscriptionPackResultStatus::Cancelled->value),
                'results as needs_attention_count' => fn (Builder $q) => $q->where('status', SubscriptionPackResultStatus::NeedsAttention->value),
                'results as skipped_count' => fn (Builder $q) => $q->where('status', SubscriptionPackResultStatus::Skipped->value),
            ])
            ->when($this->status !== '', fn (Builder $q) => $q->where('status', $this->status))
            ->when($this->dateFrom !== '', fn (Builder $q) => $q->whereDate('delivery_date', '>=', $this->dateFrom))
            ->when($this->dateTo !== '', fn (Builder $q) => $q->whereDate('delivery_date', '<=', $this->dateTo))
            ->orderByDesc('delivery_date')
            ->orderByDesc('id')
            ->paginate(20);

        $searchProductsQuery = Product::query()
            ->with(['packages', 'category:id,name', 'primaryImage'])
            ->withSum(['storeInventories as stock_on_hand_sum' => fn (Builder $q) => $q->where('is_active', true)], 'quantity_on_hand')
            ->withSum(['storeInventories as stock_reserved_sum' => fn (Builder $q) => $q->where('is_active', true)], 'reserved_quantity')
            ->where('is_active', true)
            ->when(trim($this->productSearch) !== '', function (Builder $q): void {
                $term = '%'.trim($this->productSearch).'%';
                $q->where(function (Builder $sub) use ($term): void {
                    $sub->where('name', 'like', $term)
                        ->orWhere('sku', 'like', $term);
                });
            })
            ->orderBy('name')
            ->limit(trim($this->productSearch) !== '' ? 15 : 8);

        $searchProducts = $searchProductsQuery->get();

        $preview = null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->packDate) === 1) {
            $preview = $packService->previewForDate(CarbonImmutable::parse($this->packDate, 'Asia/Kolkata'));
        }

        return view('livewire.admin.subscriptions.packs-index', [
            'packs' => $packs,
            'statusOptions' => SubscriptionPackStatus::options(),
            'searchProducts' => $searchProducts,
            'preview' => $preview,
        ])->layout('layouts.admin', [
            'title' => 'Daily Packs',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Subscriptions', 'url' => route('admin.subscriptions.index')],
                ['label' => 'Daily Packs'],
            ],
        ]);
    }
}
