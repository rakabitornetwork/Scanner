<?php

namespace App\Http\Requests;

use App\Exceptions\Scanner\BlockedAddressException;
use App\Services\Scanner\Http\SsrfGuard;
use App\Services\Scanner\QuickChecker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreQuickCheckRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'url' => ['bail', 'required', 'string', 'max:2048'],
        ];
    }

    /**
     * The reason an address is refused stays hidden, so visitors cannot map the internal network.
     *
     * @return list<callable>
     */
    public function after(SsrfGuard $guard): array
    {
        return [
            function (Validator $validator) use ($guard): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $url = $this->normalizedUrl();

                if ($url === null) {
                    $validator->errors()->add('url', 'Isi nama domain atau alamat http/https tanpa port khusus, misalnya contoh.com.');

                    return;
                }

                try {
                    $guard->authorize($url);
                } catch (BlockedAddressException) {
                    $validator->errors()->add('url', 'Situs tidak ditemukan atau tidak dapat diperiksa dari internet.');
                }
            },
        ];
    }

    public function normalizedUrl(): ?string
    {
        return QuickChecker::normalize($this->string('url')->toString());
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['url' => 'alamat situs'];
    }
}
