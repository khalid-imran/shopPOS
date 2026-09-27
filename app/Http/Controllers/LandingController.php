<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** The public marketing site: landing page, enquiry / demo-request form and the one-click live demo. */
class LandingController extends Controller
{
    public function index()
    {
        return view('landing', [
            'pricing' => config('shopkeeper.pricing'),
            'demo' => config('shopkeeper.demo'),
            'contact' => config('shopkeeper.contact'),
            'businessTypes' => Lead::BUSINESS_TYPES,
            'signedIn' => Auth::guard('web')->check(),
        ]);
    }

    public function enquiry(Request $request)
    {
        // Honeypot: real people never see or fill this field.
        if (filled($request->input('website'))) {
            return redirect()->to(route('landing').'#contact')->with('lead_sent', true);
        }

        $data = $request->validateWithBag('lead', [
            'type' => ['required', Rule::in(array_keys(Lead::TYPES))],
            'name' => ['required', 'string', 'max:120'],
            'shop_name' => ['nullable', 'string', 'max:120'],
            'mobile' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9\s\-]{10,16}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'business_type' => ['nullable', Rule::in(array_keys(Lead::BUSINESS_TYPES))],
            'city' => ['nullable', 'string', 'max:80'],
            'message' => ['nullable', 'string', 'max:2000'],
        ], [
            'mobile.regex' => 'Please enter a valid mobile number, e.g. 01711-000000.',
        ]);

        Lead::create([
            ...$data,
            'mobile' => preg_replace('/[\s\-]/', '', $data['mobile']),
            'status' => 'new',
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);

        return redirect()->to(route('landing').'#contact')->with('lead_sent', $data['type']);
    }

    /** One click from the landing page straight into the shared demo shop. */
    public function demo(Request $request)
    {
        $login = config('shopkeeper.demo.login');
        $user = User::where('email', $login)->orWhere('mobile', $login)->first();

        if (! $user || ! $user->isActive() || ! $user->shop?->isActive() || ! $user->shop->is_demo) {
            return redirect()->to(route('landing').'#demo')
                ->with('demo_error', 'The demo is being refreshed. Please try again in a minute.');
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect('/shop');
    }
}
