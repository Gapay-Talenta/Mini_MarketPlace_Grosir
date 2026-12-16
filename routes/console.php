<?php

use App\Modules\Ordering\Services\OrderCancellationService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('orders:expire-stale', function (OrderCancellationService $cancellation): void {
    $count = $cancellation->expireAllPastDue();
    $this->info("Berhasil menandai kedaluwarsa & melepaskan stok untuk {$count} pesanan.");
})->purpose('Tandai kedaluwarsa seluruh pesanan pending_payment yang telah melewati batas waktu dan kembalikan stok.');

Schedule::command('orders:expire-stale')->everyFiveMinutes()->withoutOverlapping();
