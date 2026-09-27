<?php

namespace App\Http\Requests\Bom;

use App\Models\Bom;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBomRequest extends FormRequest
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
            'part_id'           => ['required', 'integer', 'exists:parts,id'],
            'name'              => ['required', 'string', 'max:255'],
            'description'       => ['nullable', 'string', 'max:1000'],
            'is_active'         => ['boolean'],
            'planning_strategy' => ['required', Rule::in([Bom::PLANNING_STRATEGY_ORDER_ORIENTED, Bom::PLANNING_STRATEGY_STOCK_DRIVEN])],
            // Every top-level line is a material (part); operations can't stand
            // alone and are only valid nested under the material they belong to.
            // Conversely, a material can't exist without at least one process of
            // its own - "operations" is required and must have at least one entry.
            'items'                                => ['nullable', 'array'],
            'items.*.component_part_id'             => ['required', 'integer', 'exists:parts,id'],
            'items.*.uom_id'                        => ['nullable', 'integer', 'exists:uoms,id'],
            'items.*.quantity'                       => ['required', 'numeric', 'min:0.0001'],
            'items.*.notes'                          => ['nullable', 'string', 'max:500'],
            'items.*.sort_order'                     => ['nullable', 'integer', 'min:0'],
            'items.*.operations'                     => ['required', 'array', 'min:1'],
            'items.*.operations.*.work_center_id'    => ['required', 'integer', 'exists:work_centers,id'],
            'items.*.operations.*.notes'             => ['nullable', 'string', 'max:500'],
            'items.*.operations.*.sort_order'        => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.operations.required' => 'Setiap material harus punya minimal 1 process/operation.',
            'items.*.operations.min'      => 'Setiap material harus punya minimal 1 process/operation.',
        ];
    }
}
