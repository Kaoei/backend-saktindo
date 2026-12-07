<?php

namespace App\Http\Controllers;

use App\Models\WebSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class WebCustomizationController extends Controller
{
    public function edit()
    {
        return view('web-customization.edit');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'primary_color' => ['required', 'regex:/^#[A-Fa-f0-9]{6}$/'],
            'sidebar_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'login_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'remove_sidebar_logo' => ['nullable', 'boolean'],
            'remove_login_logo' => ['nullable', 'boolean'],
        ]);

        WebSetting::setValue('primary_color', strtoupper($data['primary_color']));

        $currentSidebarLogo = WebSetting::getValue('sidebar_logo_path');
        $currentLoginLogo = WebSetting::getValue('login_logo_path');

        if ($request->boolean('remove_sidebar_logo') && ! empty($currentSidebarLogo)) {
            Storage::disk('public')->delete($currentSidebarLogo);
            WebSetting::setValue('sidebar_logo_path', null);
            $currentSidebarLogo = null;
        }

        if ($request->boolean('remove_login_logo') && ! empty($currentLoginLogo)) {
            Storage::disk('public')->delete($currentLoginLogo);
            WebSetting::setValue('login_logo_path', null);
            $currentLoginLogo = null;
        }

        if ($request->hasFile('sidebar_logo')) {
            if (! empty($currentSidebarLogo)) {
                Storage::disk('public')->delete($currentSidebarLogo);
            }

            $newSidebarLogo = $request->file('sidebar_logo')->store('branding', 'public');
            WebSetting::setValue('sidebar_logo_path', $newSidebarLogo);
        }

        if ($request->hasFile('login_logo')) {
            if (! empty($currentLoginLogo)) {
                Storage::disk('public')->delete($currentLoginLogo);
            }

            $newLoginLogo = $request->file('login_logo')->store('branding', 'public');
            WebSetting::setValue('login_logo_path', $newLoginLogo);
        }

        return redirect()->route('web-customization.edit')->with('status', 'Web customization berhasil disimpan.');
    }

    public function saveOptionType(Request $request)
    {
        $data = $request->validate([
            'group' => ['required', 'in:customer_types,sales_types,gudang_locations'],
            'action' => ['required', 'in:add,edit,delete'],
            'key' => ['nullable', 'string', 'max:100'],
            'label' => ['nullable', 'string', 'max:150'],
        ]);

        $defaults = match ($data['group']) {
            'customer_types' => ['perorangan' => 'Perorangan', 'perusahaan' => 'Perusahaan'],
            'gudang_locations' => [
                'js' => 'Gudang JS',
                'sjb' => 'Gudang SJB',
                'rk' => 'Gudang RK',
                'nearby' => 'Gudang Nearby',
            ],
            default => ['js' => 'JS', 'sjb' => 'SJB', 'nearby_store' => 'Nearby Store (Cabang/Toko Terdekat)'],
        };

        $options = WebSetting::getOptionList($data['group'], $defaults);

        if ($data['action'] === 'delete') {
            $key = trim((string) ($data['key'] ?? ''));
            if ($key !== '' && isset($options[$key]) && count($options) > 1) {
                unset($options[$key]);
            }
        } else {
            $label = trim((string) ($data['label'] ?? ''));
            if ($label === '') {
                return response()->json(['success' => false, 'message' => 'Nama tipe wajib diisi.'], 422);
            }
            $key = trim((string) ($data['key'] ?? ''));
            if ($data['action'] === 'add' || $key === '') {
                $key = \Illuminate\Support\Str::slug($label, '_');
                if ($key === '') {
                    $key = 'tipe_' . time();
                }
            }
            $options[$key] = $label;
        }

        WebSetting::saveOptionList($data['group'], $options);

        return response()->json([
            'success' => true,
            'options' => $options,
            'selected_key' => $data['action'] === 'delete' ? array_key_first($options) : ($key ?? array_key_first($options)),
        ]);
    }
}
