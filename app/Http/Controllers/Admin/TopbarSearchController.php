<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminRole;
use App\Http\Controllers\Controller;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\Product;
use App\Services\Auth\MobileNumberNormalizer;
use App\Services\StorefrontCatalogueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TopbarSearchController extends Controller
{
    public function __invoke(
        Request $request,
        MobileNumberNormalizer $normalizer,
        StorefrontCatalogueService $catalogue,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $raw = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        if (mb_strlen($raw) < 2) {
            return response()->json([
                'ok' => true,
                'query' => $raw,
                'groups' => [],
            ]);
        }

        $escaped = addcslashes($raw, '\\%_');
        $like = '%'.mb_strtolower($escaped).'%';
        $phoneVariants = $this->mobileVariants($raw, $normalizer);
        $groups = [];

        $canViewOrders = Gate::forUser($user)->allows('orders.view');
        $isPartnerOnly = ! $canViewOrders
            && $user->deliveryPartnerProfile !== null
            && ($user->hasRole(AdminRole::DeliveryPartner->value) || Gate::forUser($user)->allows('delivery-partners.workspace'));

        // Delivery partner scoped search: ONLY their own assigned orders
        if ($isPartnerOnly) {
            $partner = $user->deliveryPartnerProfile;
            $orders = Order::query()
                ->where('assigned_delivery_partner_id', $partner->id)
                ->with(['customerProfile.user'])
                ->where(function ($q) use ($like, $phoneVariants): void {
                    $q->whereRaw('LOWER(order_code) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(delivery_address_snapshot, '$.recipient_name')), '')) LIKE ?", [$like])
                        ->orWhereHas('customerProfile.user', function ($uq) use ($like, $phoneVariants): void {
                            $uq->whereRaw('LOWER(name) LIKE ?', [$like]);
                            foreach ($phoneVariants as $variant) {
                                $uq->orWhere('mobile_number', 'like', '%'.addcslashes($variant, '\\%_').'%');
                            }
                        });
                    foreach ($phoneVariants as $variant) {
                        $q->orWhereRaw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(delivery_address_snapshot, '$.phone')), '') LIKE ?", ['%'.addcslashes($variant, '\\%_').'%']);
                    }
                })
                ->latest('id')
                ->limit(5)
                ->get();

            if ($orders->isNotEmpty()) {
                $groups[] = [
                    'key' => 'deliveries',
                    'label' => 'My Deliveries',
                    'items' => $orders->map(fn (Order $order): array => [
                        'id' => 'delivery-'.$order->id,
                        'title' => (string) $order->order_code,
                        'subtitle' => trim(implode(' · ', array_filter([
                            (string) ($order->delivery_address_snapshot['recipient_name'] ?? $order->customerProfile?->user?->name ?? 'Customer'),
                            $order->delivery_status?->label(),
                            $order->scheduled_delivery_date?->format('d M'),
                        ]))),
                        'badge' => $order->delivery_status?->label(),
                        'icon' => 'local_shipping',
                        'thumb' => null,
                        'url' => route('admin.partner.deliveries.show', $order),
                    ])->values()->all(),
                ];
            }

            return response()->json([
                'ok' => true,
                'query' => $raw,
                'groups' => $groups,
            ]);
        }

        // Orders (orders.view)
        if ($canViewOrders) {
            $orders = Order::query()
                ->with(['customerProfile.user'])
                ->where(function ($q) use ($like, $phoneVariants): void {
                    $q->whereRaw('LOWER(order_code) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(delivery_address_snapshot, '$.recipient_name')), '')) LIKE ?", [$like])
                        ->orWhereHas('customerProfile.user', function ($uq) use ($like, $phoneVariants): void {
                            $uq->whereRaw('LOWER(name) LIKE ?', [$like]);
                            foreach ($phoneVariants as $variant) {
                                $uq->orWhere('mobile_number', 'like', '%'.addcslashes($variant, '\\%_').'%');
                            }
                        });
                    foreach ($phoneVariants as $variant) {
                        $q->orWhereRaw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(delivery_address_snapshot, '$.phone')), '') LIKE ?", ['%'.addcslashes($variant, '\\%_').'%']);
                    }
                })
                ->latest('id')
                ->limit(5)
                ->get();

            if ($orders->isNotEmpty()) {
                $groups[] = [
                    'key' => 'orders',
                    'label' => 'Orders',
                    'items' => $orders->map(fn (Order $order): array => [
                        'id' => 'order-'.$order->id,
                        'title' => (string) $order->order_code,
                        'subtitle' => trim(implode(' · ', array_filter([
                            (string) ($order->customerProfile?->user?->name ?? $order->delivery_address_snapshot['recipient_name'] ?? 'Customer'),
                            $order->created_at?->timezone('Asia/Kolkata')->format('d M Y'),
                        ]))),
                        'badge' => $order->order_status?->label(),
                        'icon' => 'receipt_long',
                        'thumb' => null,
                        'url' => route('admin.orders.show', $order),
                    ])->values()->all(),
                ];
            }
        }

        // Customers (customers.view)
        if (Gate::forUser($user)->allows('customers.view')) {
            $customers = CustomerProfile::query()
                ->with('user')
                ->whereHas('user', function ($uq) use ($like, $phoneVariants): void {
                    $uq->where(function ($inner) use ($like, $phoneVariants): void {
                        $inner->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$like]);
                        foreach ($phoneVariants as $variant) {
                            $inner->orWhere('mobile_number', 'like', '%'.addcslashes($variant, '\\%_').'%');
                        }
                    });
                })
                ->latest('id')
                ->limit(5)
                ->get();

            if ($customers->isNotEmpty()) {
                $groups[] = [
                    'key' => 'customers',
                    'label' => 'Customers',
                    'items' => $customers->map(fn (CustomerProfile $profile): array => [
                        'id' => 'customer-'.$profile->id,
                        'title' => (string) ($profile->user?->name ?? 'Customer'),
                        'subtitle' => trim(implode(' · ', array_filter([
                            $profile->user?->mobile_number,
                            $profile->user?->email,
                        ]))),
                        'badge' => null,
                        'icon' => 'person',
                        'thumb' => null,
                        'url' => route('admin.customers.show', $profile),
                    ])->values()->all(),
                ];
            }
        }

        // Products (products.view)
        if (Gate::forUser($user)->allows('products.view')) {
            $products = Product::query()
                ->with(['category', 'primaryImage'])
                ->where(function ($q) use ($like): void {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(sku, \'\')) LIKE ?', [$like])
                        ->orWhereHas('category', fn ($cq) => $cq->whereRaw('LOWER(name) LIKE ?', [$like]));
                })
                ->orderBy('name')
                ->limit(5)
                ->get();

            if ($products->isNotEmpty()) {
                $groups[] = [
                    'key' => 'products',
                    'label' => 'Products',
                    'items' => $products->map(fn (Product $product): array => [
                        'id' => 'product-'.$product->id,
                        'title' => (string) $product->name,
                        'subtitle' => trim(implode(' · ', array_filter([
                            $product->sku,
                            $product->category?->name,
                        ]))),
                        'badge' => null,
                        'icon' => 'eco',
                        'thumb' => $catalogue->publicImageUrl($product->primaryImage?->path),
                        'url' => route('admin.products.edit', $product),
                    ])->values()->all(),
                ];
            }
        }

        return response()->json([
            'ok' => true,
            'query' => $raw,
            'groups' => $groups,
        ]);
    }

    /**
     * @return list<string>
     */
    private function mobileVariants(string $raw, MobileNumberNormalizer $normalizer): array
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (strlen($digits) < 6) {
            return [];
        }

        $variants = [$digits];
        $canonical = $normalizer->canonical($raw);
        if ($canonical !== null) {
            $variants[] = $canonical;
            $local10 = ltrim(substr($canonical, -10), '+');
            if ($local10 !== '') {
                $variants[] = $local10;
            }
        } elseif (strlen($digits) >= 10) {
            $local10 = substr($digits, -10);
            $variants[] = $local10;
            $variants[] = '+91'.$local10;
        }

        return array_values(array_unique(array_filter($variants)));
    }
}
