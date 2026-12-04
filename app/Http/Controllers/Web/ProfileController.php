<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(
        protected ProfileService $profileService
    ) {}

    public function show(Request $request): View
    {
        return view('profile.index', $this->profileService->getProfile($request->user()));
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        $this->profileService->updateProfile($request->user(), $validated, $request->ip());

        return redirect()->route('profile.show')->with('success', 'Profile updated successfully.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        try {
            $this->profileService->updatePassword(
                $request->user(),
                (string) $validated['current_password'],
                (string) $validated['password'],
                $request->ip()
            );
        } catch (ValidationException $e) {
            return redirect()->route('profile.show')->withErrors($e->errors());
        }

        return redirect()->route('profile.show')->with('success', 'Password changed successfully.');
    }
}
