<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\ServiceInvoice;
use Illuminate\Foundation\Http\FormRequest;

final class ServiceInvoiceUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('serviceInvoice');

        return $invoice instanceof ServiceInvoice && ($this->user()?->can('update', $invoice) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{1,3})?$/'],
            'lines.*.unit_price_cents' => ['required', 'integer', 'min:0', 'max:100000000'],
        ];
    }
}
