<?php

namespace App\Http\Requests;

use App\Enums\ScanMode;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreScanRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(ScanMode::class)],
            'authorization_confirmed' => ['accepted'],
            'scheduled_at' => ['nullable', 'date', 'after:now', 'before:+30 days'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'authorization_confirmed.accepted' => 'Anda harus menyatakan memiliki izin tertulis untuk memindai target ini.',
        ];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->route('target')->isAuthorizedForScanning()) {
                    $validator->errors()->add('target', 'Kepemilikan target belum diverifikasi. Scan tidak dapat dimulai.');
                }
            },
        ];
    }
}
