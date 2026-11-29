<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreApplication;
use App\Models\User;
use App\Modules\Admin\Http\Requests\ApproveStoreApplicationRequest;
use App\Modules\Admin\Http\Requests\RejectStoreApplicationRequest;
use App\Modules\Admin\Services\ReviewStoreApplication;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class AdminStoreApplicationController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private ReviewStoreApplication $reviewService) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Store::class);

        $statusFilter = (string) $request->query('status', 'pending');
        if (! in_array($statusFilter, ['pending', 'approved', 'rejected', 'all'], true)) {
            $statusFilter = 'pending';
        }

        $query = StoreApplication::query()
            ->with(['reviewer', 'approvedStore'])
            ->latest();

        if ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        $applications = $query->get();

        $counts = [
            'pending' => StoreApplication::query()->where('status', 'pending')->count(),
            'approved' => StoreApplication::query()->where('status', 'approved')->count(),
            'rejected' => StoreApplication::query()->where('status', 'rejected')->count(),
        ];

        return view('admin::store-applications.index', compact('applications', 'statusFilter', 'counts'));
    }

    public function approve(ApproveStoreApplicationRequest $request, StoreApplication $application): RedirectResponse
    {
        /** @var User $reviewer */
        $reviewer = $request->user();
        /** @var array{commission_rate: numeric-string|float|int, rate_per_kg: int} $validated */
        $validated = $request->validated();

        $store = $this->reviewService->approve($application, $validated, $reviewer);

        return redirect()
            ->route('admin.stores.edit', $store)
            ->with('status', "Pengajuan '{$store->name}' disetujui. Akun owner aktif dan tautan atur kata sandi dikirim ke {$application->pic_email}.");
    }

    public function reject(RejectStoreApplicationRequest $request, StoreApplication $application): RedirectResponse
    {
        /** @var User $reviewer */
        $reviewer = $request->user();
        /** @var string $reason */
        $reason = $request->validated('rejection_reason');

        $this->reviewService->reject($application, $reason, $reviewer);

        return redirect()
            ->route('admin.store-applications.index')
            ->with('status', "Pengajuan '{$application->store_name}' telah ditolak.");
    }
}
