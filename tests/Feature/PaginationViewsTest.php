<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class PaginationViewsTest extends TestCase
{
    public function test_storefront_pagination_hides_when_only_one_page(): void
    {
        $paginator = new LengthAwarePaginator(
            items: collect([1, 2, 3]),
            total: 3,
            perPage: 10,
            currentPage: 1,
            options: ['path' => '/orders']
        );

        $html = view('vendor.pagination.storefront', ['paginator' => $paginator])->render();

        $this->assertSame('', trim($html));
    }

    public function test_storefront_pagination_shows_all_pages_when_seven_or_fewer(): void
    {
        $paginator = new LengthAwarePaginator(
            items: collect(range(1, 10)),
            total: 50,
            perPage: 10,
            currentPage: 3,
            options: ['path' => '/orders']
        );

        $html = view('vendor.pagination.storefront', ['paginator' => $paginator])->render();

        $this->assertStringContainsString('nb-pager--storefront', $html);
        $this->assertStringContainsString('aria-label="Pagination"', $html);
        $this->assertStringContainsString('aria-current="page">3<', $html);
        $this->assertStringContainsString('aria-label="Go to page 1"', $html);
        $this->assertStringContainsString('aria-label="Go to page 5"', $html);
        $this->assertStringNotContainsString('…', $html);
        $this->assertStringContainsString('<a href="/orders?page=2"', $html);
        $this->assertStringContainsString('<span>Previous</span>', $html);
        $this->assertStringContainsString('<span>Next</span>', $html);
    }

    public function test_storefront_pagination_uses_compact_ellipsis_window_above_seven_pages(): void
    {
        $paginator = new LengthAwarePaginator(
            items: collect(range(1, 10)),
            total: 120,
            perPage: 10,
            currentPage: 5,
            options: ['path' => '/orders']
        );

        $html = view('vendor.pagination.storefront', ['paginator' => $paginator])->render();

        $this->assertStringContainsString('aria-label="Go to page 1"', $html);
        $this->assertStringContainsString('aria-label="Go to page 4"', $html);
        $this->assertStringContainsString('aria-current="page">5<', $html);
        $this->assertStringContainsString('aria-label="Go to page 6"', $html);
        $this->assertStringContainsString('aria-label="Go to page 12"', $html);
        $this->assertStringContainsString('…', $html);
        $this->assertStringNotContainsString('aria-label="Go to page 2"', $html);
        $this->assertStringNotContainsString('aria-label="Go to page 11"', $html);
    }

    public function test_admin_pagination_disables_boundary_buttons_and_switches_livewire_skin(): void
    {
        $firstPage = new LengthAwarePaginator(
            items: collect(range(1, 10)),
            total: 30,
            perPage: 10,
            currentPage: 1,
            options: ['path' => '/admin/orders']
        );

        $adminHtml = view('vendor.livewire.tailwind', ['paginator' => $firstPage])->render();

        $this->assertStringContainsString('nb-pager--admin', $adminHtml);
        $this->assertStringContainsString('aria-disabled="true" aria-label="Previous page"', $adminHtml);
        $this->assertStringContainsString('wire:click="nextPage(\'page\')"', $adminHtml);
        $this->assertStringContainsString('wire:click="gotoPage(2, \'page\')"', $adminHtml);
        $this->assertStringContainsString('Page 1 of 3', $adminHtml);

        $storefrontLw = new LengthAwarePaginator(
            items: collect(range(1, 10)),
            total: 30,
            perPage: 10,
            currentPage: 3,
            options: ['path' => '/orders']
        );

        $storefrontHtml = view('vendor.livewire.tailwind', ['paginator' => $storefrontLw])->render();

        $this->assertStringContainsString('nb-pager--storefront', $storefrontHtml);
        $this->assertStringContainsString('aria-disabled="true" aria-label="Next page"', $storefrontHtml);
        $this->assertStringContainsString('wire:click="previousPage(\'page\')"', $storefrontHtml);

        $noLeadingSlashAdmin = new LengthAwarePaginator(
            items: collect(range(1, 10)),
            total: 30,
            perPage: 10,
            currentPage: 2,
            options: ['path' => 'admin/orders']
        );
        $noSlashHtml = view('vendor.livewire.tailwind', ['paginator' => $noLeadingSlashAdmin])->render();
        $this->assertStringContainsString('nb-pager--admin', $noSlashHtml);
    }
}
