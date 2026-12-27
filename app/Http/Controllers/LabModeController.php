<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\Scanner\LabMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LabModeController extends Controller
{
    public function edit(LabMode $labMode): View
    {
        return view('settings.lab-mode', ['isEnabled' => $labMode->isEnabled()]);
    }

    /**
     * The switch loosens the SSRF guard, so a hijacked session alone must not be able to turn it on.
     */
    public function update(Request $request, LabMode $labMode, AuditLogger $auditLogger): RedirectResponse
    {
        $request->validate([
            'enabled' => ['required', 'boolean'],
            'current_password' => ['exclude_if:enabled,0', 'required', 'string', 'current_password'],
        ]);

        $isEnabled = $request->boolean('enabled');
        $labMode->set($isEnabled);
        $auditLogger->record($isEnabled ? 'lab_mode.enabled' : 'lab_mode.disabled');

        return redirect()->route('lab-mode.edit')->with('success', $isEnabled ? 'Mode lab diaktifkan.' : 'Mode lab dinonaktifkan.');
    }
}
