<?php

namespace App\Http\Requests;

use App\Exceptions\Scanner\BlockedAddressException;
use App\Services\Scanner\Crawler;
use App\Services\Scanner\Http\ScanHttpClient;
use App\Services\Scanner\Http\SsrfGuard;
use App\Services\Scanner\Http\TargetScope;
use App\Services\Scanner\LabMode;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class TargetRequest extends FormRequest
{
    private const int MAX_START_URLS = 50;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $singleLine = 'not_regex:/[\r\n\0]/';

        return [
            'name' => ['required', 'string', 'max:255'],
            'base_url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'scope_regex' => ['nullable', 'string', 'max:500', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && TargetScope::compile($value) === null) {
                    $fail('Pola scope bukan ekspresi reguler yang valid.');
                }
            }],
            'start_urls' => ['nullable', 'string', 'max:20000'],
            'lab_mode' => ['boolean', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->boolean('lab_mode') && ! app(LabMode::class)->isEnabled()) {
                    $fail('Aktifkan mode lab di halaman Pengaturan lebih dulu.');
                }
            }],
            'auth_cookie' => ['nullable', 'string', 'max:4000', $singleLine],
            'auth_bearer' => ['nullable', 'string', 'max:4000', $singleLine],
            'auth_headers' => ['nullable', 'string', 'max:4000', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->parsedHeaders() === null) {
                    $fail('Tulis satu header per baris dengan format "Nama: nilai". Header Host dan Content-Length tidak diizinkan.');
                }
            }],
            'clear_auth' => ['boolean'],
        ];
    }

    /**
     * Reject addresses the scanner may never contact as early as possible. The guard runs again on every request.
     *
     * @return array<int, Closure>
     */
    public function after(SsrfGuard $guard): array
    {
        return [
            function (Validator $validator) use ($guard): void {
                if ($validator->errors()->hasAny(['base_url', 'lab_mode'])) {
                    return;
                }

                try {
                    $guard->authorize($this->string('base_url')->toString(), $this->boolean('lab_mode'));
                } catch (BlockedAddressException $exception) {
                    $validator->errors()->add('base_url', $exception->getMessage());
                }
            },
            function (Validator $validator): void {
                if (! $validator->errors()->hasAny(['base_url', 'scope_regex', 'start_urls'])) {
                    $this->validateStartUrls($validator);
                }
            },
        ];
    }

    /**
     * Model attributes. Stored credentials are kept when no new ones are given.
     *
     * @return array<string, mixed>
     */
    public function targetAttributes(): array
    {
        $attributes = [
            'name' => $this->validated('name'),
            'base_url' => $this->validated('base_url'),
            'scope_regex' => $this->validated('scope_regex'),
            'start_urls' => $this->startUrls() ?: null,
            'lab_mode' => $this->boolean('lab_mode'),
        ];

        $credentials = array_filter([
            'cookie' => $this->validated('auth_cookie'),
            'bearer' => $this->validated('auth_bearer'),
            'headers' => $this->parsedHeaders(),
        ]);

        if ($credentials !== [] || $this->boolean('clear_auth')) {
            $attributes['auth_encrypted'] = $credentials ?: null;
        }

        return $attributes;
    }

    protected function prepareForValidation(): void
    {
        $url = Str::before($this->string('base_url')->trim()->toString(), '#');

        if ($url !== '' && blank(parse_url($url, PHP_URL_PATH)) && ! Str::contains($url, '?')) {
            $url .= '/';
        }

        $this->merge(['base_url' => $url]);
    }

    private function validateStartUrls(Validator $validator): void
    {
        $startUrls = $this->startUrls();
        $scope = new TargetScope($this->string('base_url')->toString(), $this->input('scope_regex'));

        if (count($startUrls) > self::MAX_START_URLS) {
            $validator->errors()->add('start_urls', 'Maksimal '.self::MAX_START_URLS.' URL awal.');
        }

        foreach ($startUrls as $startUrl) {
            $url = ScanHttpClient::resolve($this->string('base_url')->toString(), $startUrl);

            if ($url === null || ! Crawler::isCrawlable($scope, $url)) {
                $validator->errors()->add('start_urls', 'Tidak dapat dipindai: '.Str::limit($startUrl, 100).'. URL harus berada dalam scope target, bukan berkas statis, dan bukan tautan berisiko seperti logout atau hapus.');

                return;
            }
        }
    }

    /**
     * @return list<string>
     */
    private function startUrls(): array
    {
        return $this->string('start_urls')->split('/\R/')->map(fn (string $line): string => trim($line))->filter()->unique()->values()->all();
    }

    /**
     * @return array<string, string>|null Null when a line is malformed
     */
    private function parsedHeaders(): ?array
    {
        $headers = [];

        foreach (preg_split('/\r\n|\r|\n/', trim((string) $this->input('auth_headers'))) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }

            $isValid = preg_match('/^([!#$%&\'*+.^_`|~0-9A-Za-z-]+):\s*([^\x00-\x1F\x7F]+)$/', trim($line), $match) === 1;

            if (! $isValid || in_array(Str::lower($match[1]), ['host', 'content-length', 'transfer-encoding', 'connection'], true)) {
                return null;
            }

            $headers[Str::title($match[1])] = $match[2];
        }

        return $headers;
    }
}
