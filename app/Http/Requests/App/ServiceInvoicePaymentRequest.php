<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\ServiceInvoice;
use Illuminate\Foundation\Http\FormRequest;

final class ServiceInvoicePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('serviceInvoice');

        return $invoice instanceof ServiceInvoice && ($this->user()?->can('pay', $invoice) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'method' => ['required', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:80'],
        ];
    }
}
