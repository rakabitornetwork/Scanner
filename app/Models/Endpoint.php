<?php

namespace App\Models;

use App\Services\Scanner\Support\EvidenceSanitizer;
use Database\Factories\EndpointFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'method', 'url', 'params_hash', 'params', 'source', 'depth', 'status_code', 'tech_fingerprint',
    'probe_cursor', 'crawled_at', 'probed_at',
])]
class Endpoint extends Model
{
    /** @use HasFactory<EndpointFactory> */
    use HasFactory;

    /**
     * Mirrors the column defaults, which freshly created models would otherwise lack.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'depth' => 0,
        'probe_cursor' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'params' => 'array',
            'crawled_at' => 'datetime',
            'probed_at' => 'datetime',
        ];
    }

    /**
     * URL with the values of sensitive query parameters masked.
     *
     * @return Attribute<string, never>
     */
    protected function displayUrl(): Attribute
    {
        return Attribute::get(fn (): string => EvidenceSanitizer::maskUrl($this->url));
    }

    /**
     * @return BelongsTo<Scan, $this>
     */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }

    /**
     * @return HasMany<Finding, $this>
     */
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }
}
