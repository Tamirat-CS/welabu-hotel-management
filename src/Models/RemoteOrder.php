<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Remote Service Order domain model (Tulu Bolo & Asgori-Waliso corridor).
 */
final class RemoteOrder extends BaseModel
{
    public function orderNo(): string
    {
        return $this->strVal('order_no');
    }

    public function status(): string
    {
        return $this->strVal('status', 'pending_verification');
    }

    public function progressPercent(): int
    {
        return match ($this->status()) {
            'pending_verification' => 20,
            'verified'             => 45,
            'preparing'            => 65,
            'out_for_delivery'     => 85,
            'delivered',
            'rejected',
            'cancelled'            => 100,
            default                => 20,
        };
    }

    public function isPdfReceipt(): bool
    {
        return str_ends_with(strtolower($this->strVal('screenshot_path')), '.pdf');
    }

    public function isPdfNationalId(): bool
    {
        return str_ends_with(strtolower($this->strVal('national_id_path')), '.pdf');
    }

    /**
     * @return array<string,mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id'                     => $this->id(),
            'customer_id'            => $this->get('customer_id') !== null ? $this->intVal('customer_id') : null,
            'order_no'               => $this->orderNo(),
            'customer_name'          => $this->strVal('customer_name'),
            'customer_phone'         => $this->strVal('customer_phone'),
            'customer_email'         => $this->strVal('customer_email'),
            'service_mode'           => $this->strVal('service_mode'),
            'corridor_point'         => $this->strVal('corridor_point'),
            'delivery_zone'          => $this->strVal('delivery_zone'),
            'delivery_address'       => $this->strVal('delivery_address'),
            'distance_km'            => $this->get('distance_km') !== null ? $this->floatVal('distance_km') : null,
            'payment_method'         => $this->strVal('payment_method'),
            'payment_account'        => $this->strVal('payment_account'),
            'payment_reference'      => $this->strVal('payment_reference'),
            'receipt_type'           => $this->isPdfReceipt() ? 'pdf' : 'image',
            'has_national_id'        => $this->strVal('national_id_path') !== '',
            'national_id_type'       => $this->isPdfNationalId() ? 'pdf' : 'image',
            'subtotal'               => $this->floatVal('subtotal'),
            'delivery_fee'           => $this->floatVal('delivery_fee'),
            'total_amount'           => $this->floatVal('total_amount'),
            'status'                 => $this->status(),
            'progress_percent'       => $this->progressPercent(),
            'rejection_reason'       => $this->get('rejection_reason'),
            'customer_ack_recipient' => $this->get('customer_ack_recipient'),
            'customer_ack_message'   => $this->get('customer_ack_message'),
            'customer_ack_at'        => $this->get('customer_ack_at'),
            'items'                  => is_array($this->get('items')) ? $this->get('items') : [],
            'created_at'             => $this->strVal('created_at'),
        ];
    }
}
