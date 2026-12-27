<?php

namespace App\Http\Controllers;

use App\Models\Target;
use App\Services\AuditLogger;
use App\Services\Scanner\TargetVerifier;
use Illuminate\Http\RedirectResponse;

class TargetVerificationController extends Controller
{
    public function store(Target $target, TargetVerifier $verifier, AuditLogger $auditLogger): RedirectResponse
    {
        $isVerified = $verifier->verify($target);
        $auditLogger->record($isVerified ? 'target.verified' : 'target.verification_failed', $target, ['method' => $target->verification_method]);

        return $isVerified
            ? back()->with('success', 'Kepemilikan target terverifikasi.')
            : back()->with('error', 'Record DNS TXT maupun berkas verifikasi belum ditemukan. Perubahan DNS dapat memerlukan beberapa menit.');
    }
}
