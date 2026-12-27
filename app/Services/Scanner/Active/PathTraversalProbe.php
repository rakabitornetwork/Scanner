<?php

namespace App\Services\Scanner\Active;

use App\Services\Scanner\Support\Issue;

class PathTraversalProbe implements Probe
{
    private const string PARAMETER_NAME = '/(file|path|page|doc|document|folder|root|dir|template|tpl|include|inc|view|lang|locale|download|load|read|image|img|theme|layout)/i';

    /**
     * World-readable files that hold no secrets, with a signature proving they were read.
     */
    private const array PAYLOADS = [
        '../../../../../../../../etc/passwd' => '~root:[^:\n]*:0:0:~',
        '/etc/passwd' => '~root:[^:\n]*:0:0:~',
        '..\..\..\..\..\..\..\..\windows\win.ini' => '~\[fonts\]\s*(\r?\n)~i',
    ];

    public function ruleCodes(): array
    {
        return ['PATH_TRAVERSAL'];
    }

    public function appliesTo(ProbeTarget $target): bool
    {
        return preg_match(self::PARAMETER_NAME, $target->parameter) === 1
            || preg_match('~[/\\\\]|\.\w{2,5}$~', $target->originalValue()) === 1;
    }

    public function run(ProbeTarget $target): ?Issue
    {
        foreach (self::PAYLOADS as $payload => $signature) {
            $exchange = $target->request($payload);

            if (preg_match($signature, $exchange->body) === 1 && preg_match($signature, $target->baseline()->body) !== 1) {
                return new Issue(
                    'PATH_TRAVERSAL', $exchange, "Isi berkas sistem terbaca lewat nilai {$payload}. Isinya tidak disimpan.",
                    $target->parameter, includeBody: false,
                );
            }
        }

        return null;
    }
}
