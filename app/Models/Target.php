<?php

namespace App\Models;

use App\Services\Scanner\LabMode;
use Database\Factories\TargetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable(['name', 'base_url', 'scope_regex', 'start_urls', 'auth_encrypted', 'lab_mode'])]
#[Hidden(['auth_encrypted', 'verification_token'])]
class Target extends Model
{
    /** @use HasFactory<TargetFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Target $target): void {
            $target->verification_token ??= Str::lower(Str::random(40));
        });

        static::updating(function (Target $target): void {
            if ($target->isDirty('base_url') && self::originOf($target->base_url) !== self::originOf($target->getOriginal('base_url'))) {
                $target->verified_at = null;
                $target->verification_method = null;
                $target->verification_token = Str::lower(Str::random(40));

                if (! $target->isDirty('auth_encrypted')) {
                    $target->auth_encrypted = null;
                }
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'auth_encrypted' => 'encrypted:array',
            'lab_mode' => 'boolean',
            'start_urls' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Scan, $this>
     */
    public function scans(): HasMany
    {
        return $this->hasMany(Scan::class);
    }

    /**
     * @return HasOne<Scan, $this>
     */
    public function latestScan(): HasOne
    {
        return $this->hasOne(Scan::class)->latestOfMany();
    }

    public function host(): string
    {
        return Str::lower((string) parse_url($this->base_url, PHP_URL_HOST));
    }

    /**
     * Whether private addresses are allowed: needs both the target flag and the global switch.
     */
    public function isLab(): bool
    {
        return $this->lab_mode && app(LabMode::class)->isEnabled();
    }

    public function isOwnershipVerified(): bool
    {
        return $this->verified_at !== null
            && $this->verified_at->isAfter(now()->subDays(config('scanner.verification.valid_days')));
    }

    /**
     * Whether scans may be started. Lab targets are additionally limited to private addresses by the SSRF guard.
     */
    public function isAuthorizedForScanning(): bool
    {
        return $this->isLab() || (! $this->lab_mode && $this->isOwnershipVerified());
    }

    private static function originOf(string $url): string
    {
        return Str::lower(parse_url($url, PHP_URL_HOST).':'.parse_url($url, PHP_URL_PORT));
    }
}
