<?php

namespace App\Livewire\Storefront;

use App\Services\WishlistService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

class WishlistIndicator extends Component
{
    public int $count = 0;

    /** @var list<string> */
    public array $slugs = [];

    public function mount(WishlistService $wishlists): void
    {
        $this->refreshFromDatabase($wishlists);
    }

    #[On('wishlist-updated')]
    public function onWishlistUpdated(int $count = 0, array $slugs = []): void
    {
        $this->count = max(0, $count);
        $this->slugs = array_values(array_map(static fn ($slug): string => (string) $slug, $slugs));
    }

    public function refreshFromDatabase(?WishlistService $wishlists = null): void
    {
        $user = Auth::user();
        if ($user === null) {
            $this->count = 0;
            $this->slugs = [];

            return;
        }

        $wishlists ??= app(WishlistService::class);
        $this->slugs = $wishlists->savedSlugsForUser($user);
        $this->count = count($this->slugs);
    }

    public function render(): View
    {
        return view('livewire.storefront.wishlist-indicator');
    }
}
