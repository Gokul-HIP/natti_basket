<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Services\CartService;
use App\Services\WeeklyBasketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function status(Request $request, CartService $carts): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $summary = $carts->summarizeForUser($user);

        return response()->json([
            'count' => $summary['total_quantity'],
            'distinct_count' => $summary['distinct_count'],
            'qty_map' => $carts->quantityMapForUser($user),
            'summary' => $this->publicSummary($summary),
        ]);
    }

    public function store(Request $request, CartService $carts): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'product_package_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);

        $requestedQty = (int) ($data['quantity'] ?? 1);
        $previousQty = (int) (CartItem::query()
            ->whereHas('cart', fn ($q) => $q->where('user_id', $user->id))
            ->where('product_id', (int) $data['product_id'])
            ->where('product_package_id', (int) $data['product_package_id'])
            ->whereNull('committed_order_id')
            ->value('quantity') ?? 0);

        $item = $carts->add(
            $user,
            (int) $data['product_id'],
            (int) $data['product_package_id'],
            $requestedQty,
        );

        $limitMessage = (int) $item->quantity < ($previousQty + $requestedQty)
            ? 'Only '.(int) $item->quantity.' available.'
            : null;

        return response()->json(
            $carts->fastItemPayload($user, $item, $limitMessage),
            201,
        );
    }

    public function update(Request $request, int $cartItem, CartService $carts): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
        ]);

        $item = $carts->updateQuantity($user, $cartItem, (int) $data['quantity']);
        abort_if($item === null, 404);

        return response()->json($carts->fastItemPayload($user, $item));
    }

    public function destroy(Request $request, int $cartItem, CartService $carts): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        if (! $carts->remove($user, $cartItem)) {
            abort(404);
        }

        return response()->json([
            'removed' => true,
            'count' => $carts->totalQuantityForUser($user),
        ]);
    }

    public function storeBasket(Request $request, WeeklyBasketService $weeklyBaskets, CartService $carts): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $data = $request->validate([
            'weekly_basket_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ]);

        $line = $weeklyBaskets->addToCart(
            $user,
            (int) $data['weekly_basket_id'],
            (int) ($data['quantity'] ?? 1),
        );

        return response()->json([
            'basket' => [
                'id' => (int) $line->id,
                'weekly_basket_id' => (int) $line->weekly_basket_id,
                'quantity' => (int) $line->quantity,
            ],
            'count' => $carts->totalQuantityForUser($user),
        ], 201);
    }

    public function updateBasket(Request $request, int $cartWeeklyBasketLine, WeeklyBasketService $weeklyBaskets, CartService $carts): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $line = $weeklyBaskets->updateCartBasketQuantity($user, $cartWeeklyBasketLine, (int) $data['quantity']);
        abort_if($line === null, 404);

        return response()->json([
            'basket' => [
                'id' => (int) $line->id,
                'weekly_basket_id' => (int) $line->weekly_basket_id,
                'quantity' => (int) $line->quantity,
            ],
            'count' => $carts->totalQuantityForUser($user),
        ]);
    }

    public function destroyBasket(Request $request, int $cartWeeklyBasketLine, WeeklyBasketService $weeklyBaskets, CartService $carts): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        if (! $weeklyBaskets->removeCartBasket($user, $cartWeeklyBasketLine)) {
            abort(404);
        }

        return response()->json([
            'removed' => true,
            'count' => $carts->totalQuantityForUser($user),
        ]);
    }

    public function merge(Request $request, CartService $carts): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $data = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.product_package_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['nullable', 'integer'],
            'lines.*.key' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $carts->mergeGuestLines($user, $data['lines']);

        return response()->json([
            'merged' => $result['merged'],
            'skipped' => $result['skipped'],
            'count' => $result['summary']['total_quantity'],
            'qty_map' => $carts->quantityMapForUser($user),
            'summary' => $this->publicSummary($result['summary']),
            'message' => $this->mergeMessage($result['merged'], $result['skipped']),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $merged
     * @param  list<array<string, mixed>>  $skipped
     */
    private function mergeMessage(array $merged, array $skipped): string
    {
        if ($merged === [] && $skipped === []) {
            return 'Your basket is already up to date.';
        }

        if ($skipped === []) {
            return 'Guest basket items were added to your account cart.';
        }

        if ($merged === []) {
            return 'Some guest basket items could not be saved. They remain in this browser until resolved.';
        }

        return 'Some guest basket items were saved. Others could not be merged and remain in this browser.';
    }

    private function itemResponse(CartService $carts, $user, int $itemId, int $status = 200): JsonResponse
    {
        $summary = $carts->summarizeForUser($user);
        $line = collect($summary['lines'])->firstWhere('id', $itemId);

        return response()->json([
            'item' => $line,
            'count' => $summary['total_quantity'],
            'qty_map' => $carts->quantityMapForUser($user),
            'summary' => $this->publicSummary($summary),
        ], $status);
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function publicSummary(array $summary): array
    {
        $lines = [];
        foreach ($summary['lines'] as $line) {
            $row = $line;
            unset($row['availability']);
            $lines[] = $row;
        }

        return [
            'lines' => $lines,
            'distinct_count' => $summary['distinct_count'],
            'total_quantity' => $summary['total_quantity'],
            'purchasable_subtotal_paise' => $summary['purchasable_subtotal_paise'],
            'unavailable_count' => $summary['unavailable_count'],
            'has_unavailable' => $summary['has_unavailable'],
            'minimum_order_value_paise' => $summary['minimum_order_value_paise'],
            'below_minimum' => $summary['below_minimum'],
            'remaining_to_minimum_paise' => $summary['remaining_to_minimum_paise'],
        ];
    }
}
