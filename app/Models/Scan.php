<?php

namespace App\Models;

use App\Enums\ScanMode;
use App\Enums\ScanPhase;
use App\Enums\ScanStatus;
use Database\Factories\ScanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'mode', 'status', 'phase', 'phase_cursor', 'progress', 'security_score', 'run_token', 'tls_trusted',
    'consecutive_failures', 'notice', 'consent_by', 'consent_ip', 'consent_at', 'scheduled_at', 'started_at', 'finished_at',
])]
#[Hidden(['run_token'])]
class Scan extends Model
{
    /** @use HasFactory<ScanFactory> */
    use HasFactory;

    /**
     * Mirrors the column defaults, which freshly created models would otherwise lack.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'phase_cursor' => 0,
        'progress' => 0,
        'requests_count' => 0,
        'consecutive_failures' => 0,
        'tls_trusted' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => ScanMode::class,
            'status' => ScanStatus::class,
            'phase' => ScanPhase::class,
            'tls_trusted' => 'boolean',
            'consent_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Target, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    /**
     * @return HasMany<Endpoint, $this>
     */
    public function endpoints(): HasMany
    {
        return $this->hasMany(Endpoint::class);
    }

    /**
     * @return HasMany<Finding, $this>
     */
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }
}
