<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrder;

use App\Enums\PaymentMethod;
use App\Helpers\Money;
use App\Models\SalesOrder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Payment capture on the sales order's "Confirm Payment & Generate Invoice"
 * step. The business never sells on credit: the amount received must equal
 * the order total exactly — partial (and over-) payments are rejected.
 */
class ConfirmSalesOrderPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('salesOrder');

        return $order instanceof SalesOrder
            && ($this->user()?->can('update', $order) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'payment_method' => ['required', 'string', Rule::enum(PaymentMethod::class)],
            'amount_received' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'previous_due_paid' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ];
    }

    /**
     * Full payment is required: the received amount has to equal the order total.
     *
     * @return array<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('amount_received')) {
                    return;
                }

                /** @var SalesOrder $order */
                $order = $this->route('salesOrder');
                $received = round((float) $this->input('amount_received'), 2);
                $grandTotal = round((float) $order->grand_total, 2);
                $previousDuePaid = max(0.0, round((float) ($this->input('previous_due_paid') ?? 0), 2));
                $totalPayable = round($grandTotal + $previousDuePaid, 2);
                $isDue = $this->input('payment_method') === PaymentMethod::Due->value;

                if ($isDue) {
                    if ($received < 0 || $received > $totalPayable + 0.01) {
                        $validator->errors()->add(
                            'amount_received',
                            'For a Due sale, the received amount must be between '.Money::format(0).' and '.Money::format($totalPayable).'.'
                        );
                    }
                } elseif (abs($received - $totalPayable) > 0.01) {
                    $validator->errors()->add(
                        'amount_received',
                        'The received amount must equal '.Money::format($totalPayable).($previousDuePaid > 0 ? ' (order total + previous due settled).' : '. Full payment is required — partial payments are not accepted.')
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'payment_method' => 'Payment Method',
            'amount_received' => 'Amount Received',
        ];
    }
}
