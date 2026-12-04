<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Services\DatabaseSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(
        private readonly DatabaseSettingsService $settings
    ) {}

    public function index(): View
    {
        return view('settings.index', [
            'settings' => $this->settings->allWithValues()->groupBy('setting_group'),
        ]);
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $this->settings->updateBatch($request->validated('settings'));

        return redirect()->route('settings.index')->with('status', 'Settings saved and audited.');
    }
}
