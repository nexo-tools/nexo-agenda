<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * @property Carbon|null $published_at
 */
#[Fillable(['name', 'slug', 'category', 'city', 'timezone', 'whatsapp_phone', 'address', 'description', 'in_directory', 'brand_color', 'logo_path'])]
class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'in_directory' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Draft or published (H-nexoagenda-04). A draft page answers 404 to
     * everybody but its owner, stays out of the directory and the sitemap, and
     * takes no bookings. published_at is deliberately not fillable: only
     * publish()/unpublish() move it, never a settings form post.
     */
    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function publish(): void
    {
        if (! $this->isPublished()) {
            $this->forceFill(['published_at' => now()])->save();
        }
    }

    public function unpublish(): void
    {
        $this->forceFill(['published_at' => null])->save();
    }

    /**
     * @param  Builder<Business>  $query
     * @return Builder<Business>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at');
    }

    /**
     * The cities the directory lists, in its own spelling: the suggestions for
     * the city field (H-nexoagenda-14), and the directory's city filter.
     *
     * @return Collection<int, string>
     */
    public static function directoryCities(): Collection
    {
        /** @var Collection<int, string> $cities */
        $cities = static::query()
            ->where('in_directory', true)
            ->published()
            ->distinct()
            ->orderBy('city')
            ->pluck('city');

        return $cities;
    }

    /** Whether the public directory lists anybody at all. */
    public static function directoryHasListings(): bool
    {
        return static::query()->where('in_directory', true)->published()->exists();
    }

    /**
     * Confirmed appointments still ahead. A business with any of these cannot
     * be deleted: the clients would lose their appointment without a word.
     */
    public function upcomingBookingsCount(): int
    {
        return $this->bookings()
            ->where('status', BookingStatus::Confirmed)
            ->where('starts_at', '>=', now())
            ->count();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Service, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /** @return HasMany<Professional, $this> */
    public function professionals(): HasMany
    {
        return $this->hasMany(Professional::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** @return HasMany<WaitlistEntry, $this> */
    public function waitlistEntries(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class);
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** @return HasMany<Review, $this> */
    public function visibleReviews(): HasMany
    {
        return $this->reviews()->where('is_hidden', false);
    }

    /**
     * Black or white, whichever contrasts best with the accent color (WCAG-oriented).
     */
    public function accentTextColor(): string
    {
        $hex = ltrim($this->brand_color ?? '#0f766e', '#');

        [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];

        // Relative luminance, sRGB.
        $luminance = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;

        return $luminance > 0.55 ? '#0f172a' : '#ffffff';
    }

    public static function uniqueSlugFor(string $name): string
    {
        $base = Str::slug($name) ?: 'negocio';
        $slug = $base;
        $suffix = 1;

        while (in_array($slug, config('nexo.reserved_slugs'), true) || static::where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$suffix);
        }

        return $slug;
    }
}
