<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Target;
use Illuminate\Http\Request;

class AuditLogger
{
    public function __construct(private Request $request) {}

    /**
     * Record an operator action together with who performed it and from where.
     *
     * @param  array<string, mixed>  $details
     */
    public function record(string $action, ?Target $target = null, array $details = [], ?string $userEmail = null): AuditLog
    {
        return AuditLog::create([
            'user_email' => $userEmail ?? $this->request->user()?->email,
            'action' => $action,
            'target_id' => $target?->id,
            'details' => $target ? ['target' => $target->name, ...$details] : $details,
            'ip_address' => $this->request->ip(),
        ]);
    }
}
