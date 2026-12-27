<?php

namespace App\Models;

use App\Enums\Confidence;
use App\Enums\FindingStatus;
use App\Enums\RetestStatus;
use App\Enums\Severity;
use Database\Factories\FindingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'endpoint_id', 'rule_code', 'title', 'severity', 'confidence', 'risk_score', 'cwe', 'owasp', 'parameter',
    'evidence_sanitized', 'remediation_md', 'status', 'status_note', 'fingerprint_hash', 'occurrences',
    'retest_status', 'retest_message', 'retested_at', 'verified_fixed_at',
])]
class Finding extends Model
{
    /** @use HasFactory<FindingFactory> */
    use HasFactory;

    /**
     * Mirrors the column defaults, which freshly created models would otherwise lack.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'occurrences' => 1,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'severity' => Severity::class,
            'confidence' => Confidence::class,
            'risk_score' => 'float',
            'evidence_sanitized' => 'array',
            'status' => FindingStatus::class,
            'retest_status' => RetestStatus::class,
            'retested_at' => 'datetime',
            'verified_fixed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Scan, $this>
     */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }

    /**
     * @return BelongsTo<Endpoint, $this>
     */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(Endpoint::class);
    }

    /**
     * Only the most recent record of every distinct issue across all scans.
     *
     * @param  Builder<Finding>  $query
     */
    #[Scope]
    protected function latestKnown(Builder $query): void
    {
        $query->whereIn('findings.id', fn ($latest) => $latest
            ->selectRaw('max(id)')
            ->from('findings')
            ->groupBy('fingerprint_hash'));
    }

    /**
     * Issues that still need attention.
     *
     * @param  Builder<Finding>  $query
     */
    #[Scope]
    protected function unresolved(Builder $query): void
    {
        $query->whereIn('status', [FindingStatus::Open, FindingStatus::InProgress]);
    }

    /**
     * @param  Builder<Finding>  $query
     */
    #[Scope]
    protected function mostSevereFirst(Builder $query): void
    {
        $query->orderByRaw("case severity when 'critical' then 0 when 'high' then 1 when 'medium' then 2 when 'low' then 3 else 4 end")
            ->orderByDesc('risk_score')
            ->orderBy('id');
    }
}
