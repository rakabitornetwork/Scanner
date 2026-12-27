<?php

namespace App\Services\Scanner\Active;

use App\Services\Scanner\Support\Issue;

/**
 * A non-destructive check of a single parameter. Probes only read; they never try to change data.
 */
interface Probe
{
    /**
     * @return list<string>
     */
    public function ruleCodes(): array;

    public function appliesTo(ProbeTarget $target): bool;

    public function run(ProbeTarget $target): ?Issue;
}
