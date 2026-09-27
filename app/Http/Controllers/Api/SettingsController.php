<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    public function __construct(private Tenant $tenant) {}

    public function updateShop(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $data['tax_rate'] = $data['tax_rate'] ?? 0;

        $shop = $this->tenant->shop();
        $shop->update($data);

        return response()->json($shop->only(['id', 'name', 'address', 'phone', 'email', 'logo_url', 'currency', 'tax_rate', 'timezone']));
    }

    public function uploadLogo(Request $request)
    {
        $request->validate(['logo' => ['required', 'image', 'max:4096']]);
        $shop = $this->tenant->shop();

        if ($shop->logo_path) {
            Storage::disk('public')->delete($shop->logo_path);
        }
        $shop->update(['logo_path' => $request->file('logo')->store("shops/{$shop->id}", 'public')]);

        return response()->json(['logo_url' => $shop->logo_url]);
    }

    public function deleteLogo()
    {
        $shop = $this->tenant->shop();
        if ($shop->logo_path) {
            Storage::disk('public')->delete($shop->logo_path);
            $shop->update(['logo_path' => null]);
        }

        return response()->json(['logo_url' => null]);
    }

    public function updateInvoice(Request $request)
    {
        $data = $request->validate([
            'paper_size' => ['required', Rule::in(['58mm', '80mm', 'A4'])],
            'prefix' => ['nullable', 'string', 'max:16', 'regex:/^[A-Za-z0-9\-\/_]*$/'],
            'next_number' => ['required', 'integer', 'min:1', 'max:999999999'],
            'show_logo' => ['boolean'],
            'show_address' => ['boolean'],
            'show_phone' => ['boolean'],
            'show_tax' => ['boolean'],
            'show_qr' => ['boolean'],
            'header_text' => ['nullable', 'string', 'max:500'],
            'footer_text' => ['nullable', 'string', 'max:500'],
        ]);
        $data['prefix'] = $data['prefix'] ?? '';

        $settings = $this->tenant->shop()->invoiceSetting;
        $settings->update($data);

        return response()->json($settings->fresh());
    }

    public function updateAccount(Request $request)
    {
        $this->blockOnDemo();
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'mobile' => ['nullable', 'string', 'max:20', Rule::unique(User::class)->ignore($user->id), 'required_without:email'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id), 'required_without:mobile'],
            'locale' => ['nullable', Rule::in(['en', 'bn'])],
        ]);
        if (! empty($data['email'])) {
            $data['email'] = strtolower($data['email']);
        }
        if (empty($data['locale'])) {
            unset($data['locale']); // keep the current language
        }

        $user->update($data);

        return response()->json($user->only(['id', 'name', 'mobile', 'email', 'locale']));
    }

    public function updatePassword(Request $request)
    {
        $this->blockOnDemo();
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('The current password is incorrect.')]);
        }

        $user->update(['password' => $data['password']]);

        return response()->noContent();
    }

    /** The public demo shop is shared by everyone: nobody may change its login or lock others out. */
    private function blockOnDemo(): void
    {
        abort_if($this->tenant->shop()?->is_demo, 403, __('This is the shared demo shop — account and password changes are turned off.'));
    }
}
