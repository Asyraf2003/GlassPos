<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Requests\Note;

final class StoreTransactionWorkspaceRules
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function build(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:120'],
            'note' => ['required', 'array'],
            'note.customer_name' => ['required', 'string', 'max:150'],
            'note.customer_phone' => ['nullable', 'string', 'max:40'],
            'note.transaction_date' => ['required', 'date_format:Y-m-d'],
            'note.operational_note' => ['nullable', 'string', 'max:2000'],

            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.entry_mode' => ['required', 'string', 'in:product,service'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
            'items.*.part_source' => ['nullable', 'string', 'in:none,store_stock,customer_owned,external_purchase'],
            'items.*.pricing_mode' => ['nullable', 'string', 'in:manual_split,package_auto_split'],
            'items.*.requires_service_product_template' => ['nullable', 'boolean'],
            'items.*.package_total_rupiah' => ['nullable', 'integer', 'min:1', 'max:1000000000'],

            'items.*.service' => ['nullable', 'array'],
            'items.*.service.name' => ['nullable', 'string', 'max:150'],
            'items.*.service.price_rupiah' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'items.*.service.notes' => ['nullable', 'string', 'max:1000'],

            'items.*.product_lines' => ['nullable', 'array', 'max:50'],
            'items.*.product_lines.*.product_id' => ['nullable', 'string', 'max:100'],
            'items.*.product_lines.*.qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'items.*.product_lines.*.unit_price_rupiah' => ['nullable', 'integer', 'min:1', 'max:1000000000'],

            'items.*.external_purchase_lines' => ['nullable', 'array', 'max:20'],
            'items.*.external_purchase_lines.0.label' => ['nullable', 'string', 'max:255'],
            'items.*.external_purchase_lines.0.qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'items.*.external_purchase_lines.0.unit_cost_rupiah' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
            'items.*.external_purchase_lines.*.total_rupiah' => ['nullable', 'integer', 'min:1', 'max:1000000000'],

            'inline_payment' => ['required', 'array'],
            'inline_payment.decision' => ['required', 'string', 'in:skip,pay_full,pay_partial'],
            'inline_payment.payment_method' => ['nullable', 'string', 'in:cash,transfer'],
            'inline_payment.paid_at' => ['nullable', 'date_format:Y-m-d'],
            'inline_payment.amount_paid_rupiah' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
            'inline_payment.amount_received_rupiah' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
            'inline_payment.notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
