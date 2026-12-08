<?php

namespace App\Http\Controllers;

use App\Models\GudangProduct;
use App\Models\Rak;
use App\Models\StockMutation;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Services\StockMutationService;
use App\Services\StockSyncService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockAdjustmentController extends Controller
{
    private function ensureSuperAdmin(): void
    {
        if (auth()->user()?->role !== User::ROLE_SUPER_ADMIN) {
            abort(403, 'Hanya Super Admin yang berhak mengakses menu Adjust Stok.');
        }
    }

    public function index(Request $request)
    {
        $this->ensureSuperAdmin();

        $search = trim((string) $request->get('search', ''));
        $rackId = trim((string) $request->get('rack_id', ''));
        $startDate = $request->filled('start_date') ? Carbon::parse($request->start_date)->startOfDay() : null;
        $endDate = $request->filled('end_date') ? Carbon::parse($request->end_date)->endOfDay() : null;

        $query = StockMutation::with(['supplierProduct', 'rack', 'user'])
            ->where('mutation_type', 'adjustment')
            ->orderByDesc('transaction_date')
            ->orderByDesc('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('reference_number', 'like', "%{$search}%")
                    ->orWhere('mutation_code', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('supplierProduct', function ($spQ) use ($search) {
                        $spQ->where('item_name', 'like', "%{$search}%")
                            ->orWhere('sku', 'like', "%{$search}%");
                    });
            });
        }

        if ($rackId !== '') {
            $query->where('rack_id', $rackId);
        }

        if ($startDate && $endDate) {
            $query->whereBetween('transaction_date', [$startDate, $endDate]);
        } elseif ($startDate) {
            $query->where('transaction_date', '>=', $startDate);
        } elseif ($endDate) {
            $query->where('transaction_date', '<=', $endDate);
        }

        $adjustments = $query->paginate(20)->withQueryString();

        $products = SupplierProduct::select('id', 'item_name', 'sku', 'last_purchase_price')
            ->orderBy('item_name')
            ->get();

        $racks = Rak::orderBy('rak_kode')->get();

        return view('stock_adjustments.index', compact(
            'adjustments',
            'products',
            'racks',
            'search',
            'rackId'
        ));
    }

    public function racksByProduct(Request $request): JsonResponse
    {
        $this->ensureSuperAdmin();

        $productId = trim((string) $request->get('supplier_product_id', ''));
        if ($productId === '') {
            return response()->json(['allocations' => []]);
        }

        $allocations = GudangProduct::where('supplier_product_id', $productId)
            ->orderBy('rack_id')
            ->get(['id', 'rack_id', 'gudang_type', 'qty']);

        return response()->json([
            'allocations' => $allocations,
            'total_qty' => (int) $allocations->sum('qty'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin();

        $validated = $request->validate([
            'supplier_product_id' => 'required|exists:supplier_products,id',
            'rack_id' => 'required|exists:raks,rak_kode',
            'adjustment_mode' => 'required|in:add,subtract,set',
            'qty' => 'required|integer|min:0',
            'transaction_date' => 'nullable|date',
            'notes' => 'required|string|max:500',
        ]);

        try {
            $summary = DB::transaction(function () use ($validated) {
                $product = SupplierProduct::findOrFail($validated['supplier_product_id']);
                $rack = Rak::where('rak_kode', $validated['rack_id'])->firstOrFail();
                $gudangType = strtoupper($rack->gudang ?? 'JS');
                $mode = $validated['adjustment_mode'];
                $inputQty = (int) $validated['qty'];

                $gp = GudangProduct::where('supplier_product_id', $product->id)
                    ->where('rack_id', $rack->rak_kode)
                    ->lockForUpdate()
                    ->first();

                $oldQty = $gp ? (int) $gp->qty : 0;

                if ($mode === 'add') {
                    if ($inputQty <= 0) {
                        throw ValidationException::withMessages([
                            'qty' => 'Jumlah penambahan stok harus lebih dari 0.',
                        ]);
                    }
                    $newQty = $oldQty + $inputQty;
                } elseif ($mode === 'subtract') {
                    if ($inputQty <= 0) {
                        throw ValidationException::withMessages([
                            'qty' => 'Jumlah pengurangan stok harus lebih dari 0.',
                        ]);
                    }
                    if ($inputQty > $oldQty) {
                        throw ValidationException::withMessages([
                            'qty' => "Pengurangan ({$inputQty}) melebihi stok tersedia di rak {$rack->rak_kode} ({$oldQty}).",
                        ]);
                    }
                    $newQty = $oldQty - $inputQty;
                } else {
                    $newQty = $inputQty;
                    if ($newQty === $oldQty) {
                        throw ValidationException::withMessages([
                            'qty' => "Stok di rak {$rack->rak_kode} sudah bernilai {$oldQty}, tidak ada perubahan.",
                        ]);
                    }
                }

                $diff = $newQty - $oldQty;

                if ($gp) {
                    $gp->update([
                        'gudang_type' => $gudangType,
                        'qty' => $newQty,
                    ]);
                } else {
                    $gp = GudangProduct::create([
                        'id' => GudangProduct::generateId($product->sku ?: $product->id),
                        'supplier_product_id' => $product->id,
                        'rack_id' => $rack->rak_kode,
                        'gudang_type' => $gudangType,
                        'qty' => $newQty,
                        'price' => $product->last_purchase_price ?: 0,
                        'discount' => 0,
                        'status' => 'stored',
                    ]);
                }

                $refNumber = 'ADJ-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4));
                $txDate = !empty($validated['transaction_date'])
                    ? Carbon::parse($validated['transaction_date'])->format('Y-m-d') . ' ' . now()->format('H:i:s')
                    : now();

                $unitCost = (float) $product->last_purchase_price > 0
                    ? (float) $product->last_purchase_price
                    : (float) ($gp->price ?? 0);

                StockMutationService::recordMutation([
                    'supplier_product_id' => $product->id,
                    'gudang_product_id'   => $gp->id,
                    'rack_id'             => $rack->rak_kode,
                    'gudang_type'         => $gudangType,
                    'transaction_date'    => $txDate,
                    'mutation_type'       => 'adjustment',
                    'reference_type'      => 'stock_adjustment',
                    'reference_id'        => $gp->id,
                    'reference_number'    => $refNumber,
                    'qty_in'              => $diff > 0 ? $diff : 0,
                    'qty_out'             => $diff < 0 ? abs($diff) : 0,
                    'unit_cost'           => $unitCost,
                    'notes'               => trim($validated['notes']) . " (Rak {$rack->rak_kode}: {$oldQty} → {$newQty})",
                ]);

                StockSyncService::syncProductCatalog($product);

                return "{$product->item_name} di Rak {$rack->rak_kode} berhasil di-adjust ({$oldQty} → {$newQty}, Ref: {$refNumber}).";
            });

            return redirect()
                ->route('stock-adjustments.index')
                ->with('success', $summary);
        } catch (ValidationException $ve) {
            throw $ve;
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', \App\Support\FriendlyError::message($e, 'Gagal menyimpan Adjust Stok'));
        }
    }
}
