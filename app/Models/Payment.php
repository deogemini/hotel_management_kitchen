<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TracksPerformer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Payment extends Model
{
    use BelongsToTenant;
    use TracksPerformer;

    protected $fillable = [
        'payment_number',
        'lodge_id',
        'payable_type',
        'payable_id',
        'guest_id',
        'booking_id',
        'restaurant_order_id',
        'invoice_id',
        'amount',
        'payment_method',
        'status',
        'reference_number',
        'notes',
        'received_by',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function scopeForRoomCollection(Builder $query): Builder
    {
        return $query->where(function (Builder $query) {
            $query->where(function (Builder $query) {
                $query->where('payable_type', Booking::class)
                    ->whereNotNull('booking_id');
            })->orWhere(function (Builder $query) {
                $query->where('payable_type', Invoice::class)
                    ->whereNotNull('invoice_id')
                    ->whereHas('invoice', fn ($invoice) => $invoice->where('is_room_payment', true));
            });
        });
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function restaurantOrder(): BelongsTo
    {
        return $this->belongsTo(RestaurantOrder::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customerName(): string
    {
        if ($this->invoice) {
            return $this->invoice->bill_to['name'] ?? $this->invoice->guest?->full_name ?? '-';
        }

        if ($this->restaurantOrder) {
            return $this->restaurantOrder->guest?->full_name
                ?? $this->restaurantOrder->walk_in_customer_name
                ?? 'Walk-in customer';
        }

        return $this->guest?->full_name ?? '-';
    }

    public function purposeLabel(): string
    {
        if ($this->payable instanceof OtherCharge) {
            return $this->payable->service_type.' - '.$this->payable->description;
        }

        if ($this->restaurantOrder) {
            $details = $this->restaurantOrder->customer_type;

            if ($this->restaurantOrder->room?->room_number) {
                $details .= ' - Room '.$this->restaurantOrder->room->room_number;
            }

            return 'Food - '.$details;
        }

        if ($this->invoice) {
            if ($this->invoice->is_room_payment) {
                return 'Room payment invoice';
            }

            return 'Invoice';
        }

        if ($this->booking) {
            return 'Room booking';
        }

        return '-';
    }
}
