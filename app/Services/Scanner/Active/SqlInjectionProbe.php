<?php

namespace App\Services\Scanner\Active;

use App\Enums\Confidence;
use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Support\Issue;
use App\Services\Scanner\Support\SqlErrorSignatures;

/**
 * Looks for early signs of SQL injection with a stray quote and AND conditions. Never uses OR,
 * stacked queries, UNION or time delays, so matched rows can only shrink.
 */
class SqlInjectionProbe implements Probe
{
    private const float SAME = 0.95;

    private const float DIFFERENT = 0.85;

    public function ruleCodes(): array
    {
        return ['SQLI_ERROR', 'SQLI_BOOLEAN'];
    }

    public function appliesTo(ProbeTarget $target): bool
    {
        return true;
    }

    public function run(ProbeTarget $target): ?Issue
    {
        $baseline = $target->baseline();

        if ($baseline->isBlocked() || $baseline->status >= 500 || SqlErrorSignatures::find($baseline->body) !== null) {
            return null;
        }

        return $this->errorBased($target) ?? $this->booleanBased($target, $baseline);
    }

    private function errorBased(ProbeTarget $target): ?Issue
    {
        $value = $target->originalValue();
        $broken = $target->request($value."'");
        $error = SqlErrorSignatures::find($broken->body);

        if ($error === null || $broken->isBlocked()) {
            return null;
        }

        $balanced = $target->request($value."''");
        $errorDisappears = SqlErrorSignatures::find($balanced->body) === null && ! $balanced->isBlocked();

        return new Issue(
            'SQLI_ERROR', $broken,
            'Satu tanda kutip memicu galat basis data'.($errorDisappears ? ', dan galat hilang saat kutip diseimbangkan.' : '.'),
            $target->parameter, $error, $errorDisappears ? Confidence::High : Confidence::Medium,
        );
    }

    private function booleanBased(ProbeTarget $target, HttpExchange $baseline): ?Issue
    {
        $value = $target->originalValue();
        $pairs = [["{$value}' AND '1'='1", "{$value}' AND '1'='2"]];

        if (is_numeric($value)) {
            array_unshift($pairs, ["{$value} AND 1=1", "{$value} AND 1=2"]);
        }

        foreach ($pairs as [$true, $false]) {
            if ($this->isConditional($target, $baseline, $true, $false) && $this->isConditional($target, $baseline, $true, $false)) {
                return new Issue(
                    'SQLI_BOOLEAN', $target->request($false),
                    "Kondisi benar ({$true}) menghasilkan halaman yang sama dengan aslinya, sedangkan kondisi salah ({$false}) konsisten berbeda.",
                    $target->parameter,
                );
            }
        }

        return null;
    }

    private function isConditional(ProbeTarget $target, HttpExchange $baseline, string $true, string $false): bool
    {
        $whenFalse = $target->request($false);

        if ($whenFalse->isBlocked() || $this->similarity($baseline, $whenFalse, [$target->originalValue(), $false]) > self::DIFFERENT) {
            return false;
        }

        $whenTrue = $target->request($true);

        return ! $whenTrue->isBlocked()
            && $whenTrue->status === $baseline->status
            && $this->similarity($baseline, $whenTrue, [$target->originalValue(), $true]) >= self::SAME;
    }

    /**
     * Share of common words, ignoring echoed payloads and changing numbers or tokens.
     *
     * @param  list<string>  $payloads
     */
    private function similarity(HttpExchange $left, HttpExchange $right, array $payloads): float
    {
        $leftWords = $this->words($left->body, $payloads);
        $rightWords = $this->words($right->body, $payloads);
        $all = count($leftWords + $rightWords);

        return $all === 0 ? 1.0 : count(array_intersect_key($leftWords, $rightWords)) / $all;
    }

    /**
     * @param  list<string>  $payloads
     * @return array<string, int>
     */
    private function words(string $body, array $payloads): array
    {
        usort($payloads, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($payloads as $payload) {
            if (strlen($payload) > 3) {
                $body = str_replace([$payload, htmlspecialchars($payload, ENT_QUOTES), rawurlencode($payload), urlencode($payload)], '', $body);
            }
        }

        $body = (string) preg_replace(['~<script\b.*?</script>~is', '~[\w+/=-]{24,}~', '~\d+~'], ' ', $body);
        $words = preg_split('~[^\p{L}]+~u', mb_scrub(strip_tags($body)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_count_values($words);
    }
}
