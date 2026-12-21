<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\HotelOnboarding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Public "Register your hotel" form. Creates a pending organization that a
 * platform super admin approves or rejects.
 */
class HotelRegistrationController extends Controller
{
    public function create(Request $request): View
    {
        $plans = config('saas.plans', []);

        return view('website.platform.register', [
            'plans' => $plans,
            'regions' => config('saas.regions', []),
            'selectedPlan' => array_key_exists((string) $request->query('plan'), $plans) ? $request->query('plan') : 'professional',
            'trialDays' => config('saas.trial_days'),
        ]);
    }

    public function store(Request $request, HotelOnboarding $onboarding): RedirectResponse
    {
        // Bots fill the hidden field; pretend success without storing anything.
        if (filled($request->input('website'))) {
            return redirect()->route('platform.register.thanks');
        }

        $data = $request->validate([
            'hotel_name' => ['required', 'string', 'min:3', 'max:120'],
            'region' => ['required', Rule::in(config('saas.regions', []))],
            'city' => ['required', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:160'],
            'plan' => ['required', Rule::in(array_keys(config('saas.plans', [])))],
            'owner_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\s()-]{9,30}$/'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'accept' => ['accepted'],
        ], [
            'phone.regex' => 'Enter a valid phone number.',
            'accept.accepted' => 'Please confirm the details are correct.',
        ]);

        // Logins are global: an e-mail or phone can belong to one account only.
        $taken = [];
        if (User::acrossTenants()->where('email', Str::lower($data['email']))->exists()) {
            $taken['email'] = 'An account with this e-mail already exists. Sign in instead, or use another e-mail.';
        }
        if (User::acrossTenants()->where('phone', $data['phone'])->exists()) {
            $taken['phone'] = 'An account with this phone number already exists.';
        }
        if ($taken) {
            throw ValidationException::withMessages($taken);
        }

        $tenant = $onboarding->register($data);

        return redirect()->route('platform.register.thanks')->with('registered_hotel', $tenant->name);
    }

    public function thanks(): View
    {
        return view('website.platform.register-thanks', [
            'hotel' => session('registered_hotel'),
        ]);
    }
}
