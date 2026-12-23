<?php

namespace App\Http\Controllers;

use App\Models\Rak;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RakController extends Controller
{
    public function index()
    {
        $raks = Rak::withCount('gudangProducts')
            ->with(['gudangProducts.supplierProduct'])
            ->orderBy('rak_kode')
            ->get();

        return view('rak.index', compact('raks'));
    }

    public function create()
    {
        return view('rak.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'rak_kode' => 'required|string|max:255|unique:raks,rak_kode',
            'location' => 'required|string|max:255',
            'gudang' => 'nullable|string|max:100',
            'is_temporary' => 'nullable|boolean',
        ]);

        Rak::create([
            'rak_kode' => $request->rak_kode,
            'location' => $request->location,
            'gudang' => strtolower($request->gudang ?? 'js'),
            'is_temporary' => $request->boolean('is_temporary'),
        ]);

        return redirect()
            ->route('rak.index')
            ->with('status', 'Rak berhasil ditambahkan');
    }

    public function show(Rak $rak)
    {
        //
    }

    public function edit($rak_kode)
    {
        $rak = Rak::findOrFail($rak_kode);

        return view('rak.edit', compact('rak'));
    }

    public function update(Request $request, $rak_kode)
    {
        $request->validate([
            'rak_kode' => [
                'required',
                'string',
                'max:255',
                Rule::unique('raks', 'rak_kode')->ignore($rak_kode, 'rak_kode')
            ],
            'location' => 'required|string|max:255',
            'gudang' => 'nullable|string|max:100',
            'is_temporary' => 'nullable|boolean',
        ]);

        $rak = Rak::findOrFail($rak_kode);
        $oldKode = (string) $rak->rak_kode;
        $newKode = trim((string) $request->rak_kode);
        $newLocation = $request->location;
        $newGudang = strtolower($request->gudang ?? ($rak->gudang ?? 'js'));
        $newIsTemporary = $request->has('is_temporary')
            ? $request->boolean('is_temporary')
            : (bool) ($rak->is_temporary ?? false);

        if ($newKode === $oldKode) {
            $rak->update([
                'location' => $newLocation,
                'gudang' => $newGudang,
                'is_temporary' => $newIsTemporary,
            ]);
        } else {
            \Illuminate\Support\Facades\DB::transaction(function () use ($rak, $oldKode, $newKode, $newLocation, $newGudang, $newIsTemporary) {
                $now = now();
                \Illuminate\Support\Facades\DB::table('raks')->insert([
                    'rak_kode' => $newKode,
                    'location' => $newLocation,
                    'gudang' => $newGudang,
                    'is_temporary' => $newIsTemporary,
                    'created_at' => $rak->created_at ?? $now,
                    'updated_at' => $now,
                ]);

                \Illuminate\Support\Facades\DB::table('gudang_products')
                    ->where('rack_id', $oldKode)
                    ->update(['rack_id' => $newKode]);

                if (\Illuminate\Support\Facades\Schema::hasTable('stock_mutations')) {
                    \Illuminate\Support\Facades\DB::table('stock_mutations')
                        ->where('rack_id', $oldKode)
                        ->update(['rack_id' => $newKode]);
                }

                if (\Illuminate\Support\Facades\Schema::hasTable('sales_order_items')
                    && \Illuminate\Support\Facades\Schema::hasColumn('sales_order_items', 'rack_id')) {
                    \Illuminate\Support\Facades\DB::table('sales_order_items')
                        ->where('rack_id', $oldKode)
                        ->update(['rack_id' => $newKode]);
                }

                \Illuminate\Support\Facades\DB::table('raks')
                    ->where('rak_kode', $oldKode)
                    ->delete();
            });
        }

        return redirect()
            ->route('rak.index')
            ->with('status', 'Rak berhasil diperbarui');
    }
    public function destroy($rak_kode)
    {
        $user = auth()->user();
        if ($user && $user->hasRole(\App\Models\User::ROLE_GUDANG) && ! $user->hasAnyRole([\App\Models\User::ROLE_SUPER_ADMIN, \App\Models\User::ROLE_ADMIN])) {
            abort(403, 'Role Gudang tidak diperbolehkan menghapus Rak. Anda hanya dapat menambah atau mengedit Rak.');
        }

        $rak = Rak::findOrFail($rak_kode);

        $rak->delete();

        return redirect()
            ->route('rak.index')
            ->with('status', 'Rak berhasil dihapus');
    }

}
