<?php

namespace App\Services\Scanner\Active;

use App\Enums\Confidence;
use App\Services\Scanner\Support\Issue;
use Illuminate\Support\Str;

class ReflectedXssProbe implements Probe
{
    public function ruleCodes(): array
    {
        return ['XSS_REFLECTED'];
    }

    public function appliesTo(ProbeTarget $target): bool
    {
        return true;
    }

    public function run(ProbeTarget $target): ?Issue
    {
        $canary = 'wvs'.Str::lower(Str::random(8));
        $plain = $target->request($canary);

        if (! $plain->isHtml() || ! Str::contains($plain->body, $canary)) {
            return null;
        }

        $exchange = $target->request("{$canary}\"'><{$canary}>");

        if (! $exchange->isHtml() || $exchange->isBlocked()) {
            return null;
        }

        if (Str::contains($exchange->body, "<{$canary}>")) {
            $isInert = preg_match("~<(textarea|title|noscript|style)\b[^>]*>(?:(?!</\\1).)*<{$canary}>~is", $exchange->body) === 1
                || preg_match("~<!--(?:(?!-->).)*<{$canary}>~s", $exchange->body) === 1;

            return new Issue(
                'XSS_REFLECTED', $exchange, "Tag canary <{$canary}> muncul di HTML tanpa encoding.", $target->parameter,
                "<{$canary}>", $isInert ? Confidence::Medium : Confidence::High,
            );
        }

        if (preg_match("~=\s*\"[^\"<>]*{$canary}\"~", $exchange->body) === 1 || preg_match("~=\s*'[^'<>]*{$canary}\"'~", $exchange->body) === 1) {
            return new Issue(
                'XSS_REFLECTED', $exchange, 'Tanda kutip canary keluar dari nilai atribut HTML tanpa encoding.', $target->parameter,
                $canary, Confidence::Medium,
            );
        }

        return null;
    }
}
