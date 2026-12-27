<?php

namespace App\Services\Scanner\Support;

use App\Models\Finding;
use App\Models\Scan;
use Illuminate\Support\Collection;

final readonly class ScanDiff
{
    /**
     * @param  Collection<int, Finding>  $new
     * @param  Collection<int, Finding>  $persisting
     * @param  Collection<int, Finding>  $resolved
     * @param  Collection<int, Finding>  $untested  Earlier findings this scan had no chance to confirm
     */
    public function __construct(
        public ?Scan $baseline,
        public Collection $new,
        public Collection $persisting,
        public Collection $resolved,
        public Collection $untested,
    ) {}
}
