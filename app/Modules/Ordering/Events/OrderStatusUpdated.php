<?php

namespace App\Modules\Ordering\Events;

use App\Models\SubOrder;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Event realtime tunggal (Reverb Tipis — Opsi 2B) yang dipancarkan SETELAH transaksi DB commit.
 *
 * - Channel privat tenant: `tenant.{storeId}.orders` (validasi membership `store_admins`).
 * - Channel privat pembeli: `user.{userId}` (validasi kepemilikan akun `$user->id === $userId`).
 * - Payload dijaga minimal (`order_id`, `sub_order_id`, `status`, `updated_at`) tanpa PII.
 */
final class OrderStatusUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $orderId,
        public readonly int $subOrderId,
        public readonly int $storeId,
        public readonly int $userId,
        public readonly string $status,
        public readonly string $updatedAt,
    ) {}

    public static function fromSubOrder(SubOrder $subOrder, int $userId): self
    {
        return new self(
            orderId: (int) $subOrder->order_id,
            subOrderId: (int) $subOrder->id,
            storeId: (int) $subOrder->store_id,
            userId: $userId,
            status: (string) $subOrder->status,
            updatedAt: ($subOrder->updated_at ?? now())->toIso8601String(),
        );
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("tenant.{$this->storeId}.orders"),
            new PrivateChannel("user.{$this->userId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'OrderStatusUpdated';
    }

    /**
     * @return array{order_id: int, sub_order_id: int, status: string, updated_at: string}
     */
    public function broadcastWith(): array
    {
        return [
            'order_id' => $this->orderId,
            'sub_order_id' => $this->subOrderId,
            'status' => $this->status,
            'updated_at' => $this->updatedAt,
        ];
    }
}
