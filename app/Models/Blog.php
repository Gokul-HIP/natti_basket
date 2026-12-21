<?php

namespace App\Models;

use App\Enums\BlogImageKind;
use App\Services\SystemSettingService;
use App\Support\BlogContentImages;
use App\Support\BlogHtmlSanitizer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable([
    'title',
    'slug',
    'content',
    'is_enabled',
    'published_at',
    'created_by',
    'updated_by',
])]
class Blog extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'published_at' => 'datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * Global "Blog feature" switch (system setting). Independent of each blog's own status.
     */
    public static function featureEnabled(): bool
    {
        return app(SystemSettingService::class)->isBlogFeatureEnabled();
    }

    /**
     * Blogs a shopper may see: global switch on, blog enabled, and already published.
     *
     * @param  Builder<Blog>  $query
     * @return Builder<Blog>
     */
    public function scopeVisibleToShoppers(Builder $query): Builder
    {
        if (! self::featureEnabled()) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('is_enabled', true)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function isVisibleToShoppers(): bool
    {
        return self::featureEnabled()
            && $this->is_enabled
            && $this->published_at !== null
            && $this->published_at->lte(now());
    }

    /**
     * @return HasMany<BlogImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(BlogImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<BlogImage, $this>
     */
    public function featuredImages(): HasMany
    {
        return $this->images()->where('kind', BlogImageKind::Featured->value);
    }

    /**
     * @return HasMany<BlogImage, $this>
     */
    public function contentImages(): HasMany
    {
        return $this->images()->where('kind', BlogImageKind::Content->value);
    }

    /**
     * @return HasOne<BlogImage, $this>
     */
    public function primaryImage(): HasOne
    {
        return $this->hasOne(BlogImage::class)
            ->where('kind', BlogImageKind::Featured->value)
            ->where('is_primary', true);
    }

    /**
     * Stored HTML with image IDs swapped for secure image-route URLs.
     * Only this blog's own content images are resolved; anything else is skipped.
     */
    public function renderedContent(bool $forAdmin = false): string
    {
        $html = app(BlogHtmlSanitizer::class)->sanitize((string) $this->content);

        $urls = [];
        foreach ($this->contentImages()->get() as $image) {
            $urls[$image->id] = $forAdmin ? $image->adminUrl() : $image->storefrontUrl();
        }

        return app(BlogContentImages::class)->withUrls($html, $urls);
    }

    /**
     * Image IDs mapped to admin URLs, for the editor to display inline images.
     *
     * @return array<int, string>
     */
    public function contentImageAdminUrls(): array
    {
        return $this->contentImages()->get()
            ->mapWithKeys(fn (BlogImage $image): array => [$image->id => $image->adminUrl()])
            ->all();
    }

    public function excerpt(int $limit = 160): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $this->content), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return Str::limit($text, $limit);
    }
}
