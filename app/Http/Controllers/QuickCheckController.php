<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreQuickCheckRequest;
use App\Services\AuditLogger;
use App\Services\Scanner\QuickChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuickCheckController extends Controller
{
    public function __construct(private QuickChecker $quickChecker, private AuditLogger $auditLogger) {}

    /**
     * Show the form and a stored result. Opening this page never contacts a site.
     */
    public function create(Request $request): View
    {
        $site = $request->query('situs');
        $url = is_string($site) ? QuickChecker::normalize($site) : null;

        return view('quick-check.create', [
            'url' => $url,
            'result' => $url === null ? null : $this->quickChecker->cachedResult($url),
        ]);
    }

    public function store(StoreQuickCheckRequest $request): RedirectResponse
    {
        $url = $request->normalizedUrl();

        if ($this->quickChecker->cachedResult($url) === null) {
            if ($this->quickChecker->check($url) === null) {
                return back()->withInput()->with('error', 'Pemeriksaan sedang ramai. Coba lagi sebentar lagi.');
            }

            $this->auditLogger->record('quick_check.run', details: ['url' => $url]);
        }

        return redirect()->route('quick-check.create', ['situs' => $url]);
    }
}
