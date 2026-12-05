<?php

namespace App\Http\Requests\ProjectProgress;

use Illuminate\Foundation\Http\FormRequest;

class StoreProjectProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.work_order_id' => ['required', 'integer', 'exists:work_orders,id'],
            'lines.*.bom_item_id' => ['required', 'integer', 'exists:bom_items,id'],
            'lines.*.progress_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'lines.*.qty_done' => ['nullable', 'numeric', 'min:0'],
            'lines.*.notes' => ['nullable', 'string', 'max:500'],
            // Photos only: the check sheet accepts image attachments, nothing else.
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => 'Isi minimal satu baris progress.',
            'photos.*.image' => 'Lampiran hanya boleh berupa foto.',
            'photos.*.mimes' => 'Foto harus berformat JPG, PNG, atau WEBP.',
            'photos.*.max' => 'Ukuran foto maksimal 5 MB.',
        ];
    }
}
