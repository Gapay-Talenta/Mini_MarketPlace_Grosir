<?php

namespace App\Modules\Ordering\Data;

use App\Models\SubOrder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Ringkasan KPI penjualan langsung dari snapshot `sub_orders` berbayar (Opsi 1A + 3B).
 */
final readonly class SalesSummary
{
    /**
     * @param  Collection<int, SubOrder>  $recentSubOrders
     */
    public function __construct(
        public int $totalSubOrders,
        public int $readyToShipCount,
        public int $productSubtotal,
        public int $shippingTotal,
        public int $grossRevenue,
        public int $commissionTotal,
        public int $netRevenue,
        public Collection $recentSubOrders,
    ) {}
}
