<?php

namespace App\Services\Scanner\Passive;

use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Support\Issue;

interface PassiveAnalyzer
{
    /**
     * Inspect a response that was fetched anyway, without sending further requests.
     *
     * @return list<Issue>
     */
    public function analyze(HttpExchange $exchange): array;
}
