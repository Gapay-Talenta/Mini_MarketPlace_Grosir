<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitStoreApplicationRequest;
use App\Modules\Admin\Services\SubmitStoreApplication;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

final class StoreApplicationController extends Controller
{
    public function __construct(private SubmitStoreApplication $submitApplication) {}

    public function create(): View
    {
        return view('store-applications.create');
    }

    public function store(SubmitStoreApplicationRequest $request): RedirectResponse
    {
        /** @var array{store_name: string, store_slug: string, description?: string|null, pic_name: string, pic_email: string, pic_phone: string, bank_name: string, account_holder_name: string, account_number: string} $data */
        $data = $request->validated();
        $application = $this->submitApplication->handle($data);

        return redirect()
            ->route('store-applications.create')
            ->with('application_submitted', [
                'store_name' => $application->store_name,
                'pic_email' => $application->pic_email,
            ]);
    }
}
