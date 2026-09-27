<?php

namespace App\Http\Requests\WorkOrder;

use App\Models\WorkOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportWorkOrderRequest extends FormRequest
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
            // Which BOM node (material/sub-assembly) this submission is for, so
            // it can be attributed for a per-node Undo. Null = the root/FG node.
            'bom_item_id' => ['nullable', 'integer', 'exists:bom_items,id'],
            'good_quantity' => ['required', 'numeric', 'min:0'],
            'reject_quantity' => ['nullable', 'numeric', 'min:0'],
            'reject_reason' => [
                Rule::requiredIf(fn (): bool => (float) $this->input('reject_quantity', 0) > 0),
                'nullable',
                'string',
                Rule::in(array_keys(WorkOrder::qcRejectReasons())),
            ],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'components' => ['nullable', 'array'],
            'components.*.warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'components.*.quantity' => ['nullable', 'integer', 'min:0'],
            'components.*.good_quantity' => ['nullable', 'integer', 'min:0'],
            'components.*.reject_quantity' => ['nullable', 'integer', 'min:0'],
            'operations' => ['nullable', 'array'],
            'operations.*' => ['integer', 'distinct', 'exists:bom_items,id'],
        ];
    }
}
