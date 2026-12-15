<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\ServiceInvoice;
use Illuminate\Foundation\Http\FormRequest;

final class ServiceInvoiceReversalRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
