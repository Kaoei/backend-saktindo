<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\GudangProduct;
use App\Models\InBound;
use App\Models\Product;
use App\Models\Rak;
use App\Models\Retur;
use App\Models\ReturItem;
use App\Models\SalesOrder;
use App\Models\StockMutation;
use App\Models\SubCategory;
use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierProduct;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class StockSyncService
{
    /**
     * Synchronize a SupplierProduct with the TikTok Product catalog model.
     * Ensures quantity, name, price, brand, and category are identical.
     */
    public static function syncProductCatalog(
        SupplierProduct $supplierProduct,
        ?string $previousSku = null,
        ?string $previousItemName = null,
        array $catalogAttributes = []
    ): ?Product {
        try {
            $totalQty = (int) $supplierProduct->gudangProducts()->sum('qty');
            $price = (float) $supplierProduct->last_purchase_price;
            if ($price <= 0) {
                $price = (float) ($supplierProduct->gudangProducts()->max('price') ?? 0);
            }

            // Find matching TikTok Product without clobbering sibling products that share a duplicate SKU
            $product = null;
            if (!empty($supplierProduct->sku) && !empty($supplierProduct->item_name)) {
                $product = Product::where('seller_sku', $supplierProduct->sku)
                    ->where('product_name', $supplierProduct->item_name)
                    ->first();
            }

            if (!$product) {
                foreach (array_filter([$supplierProduct->item_name, $previousItemName]) as $nameLookup) {
                    $product = Product::where('product_name', $nameLookup)->first();
                    if ($product) {
                        break;
                    }
                }
            }

            if (!$product) {
                foreach (array_filter([$supplierProduct->sku, $previousSku]) as $skuLookup) {
                    if (SupplierProduct::where('sku', $skuLookup)->count() <= 1) {
                        $product = Product::where('seller_sku', $skuLookup)->first();
                        if ($product) {
                            break;
                        }
                    }
                }
            }

            $productData = array_merge([
                'seller_sku' => $supplierProduct->sku ?: ('SKU-' . strtoupper(substr(md5($supplierProduct->item_name), 0, 8))),
                'product_name' => $supplierProduct->item_name,
                'brand' => $supplierProduct->brand,
                'category' => $supplierProduct->category,
                'sub_category' => $supplierProduct->sub_category,
                'price' => $price,
                'quantity' => $totalQty,
            ], $catalogAttributes);

            if ($product) {
                $product->update($productData);
            } else {
                $product = Product::create($productData);
            }

            return $product;
        } catch (\Exception $e) {
            Log::error('StockSyncService::syncProductCatalog error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * When stock is added or updated directly in Gudang (manual / import),
     * this method ensures:
     * 1. SupplierProduct exists and has updated metadata.
     * 2. An InBound audit log record exists (marked as 'stored') if requested.
     * 3. Catalog (Product model) total quantity matches GudangProduct total.
     */
    public static function syncGudangStock(
        GudangProduct $gudangProduct,
        bool $createInboundRecord = false,
        ?string $supplierId = null,
        ?string $notes = 'Pencatatan Stok Gudang',
        ?int $qtyDelta = null
    ): void {
        $supplierProduct = $gudangProduct->supplierProduct;
        if (!$supplierProduct && $gudangProduct->supplier_product_id) {
            $supplierProduct = SupplierProduct::find($gudangProduct->supplier_product_id);
        }

        if ($supplierProduct) {
            // Synchronize price if supplierProduct has 0
            if ((float) $supplierProduct->last_purchase_price <= 0 && (float) $gudangProduct->price > 0) {
                $supplierProduct->update(['last_purchase_price' => $gudangProduct->price]);
            }

            // Create inbound receipt log if requested (always use delta qty if provided)
            $recordQty = $qtyDelta !== null ? $qtyDelta : (int) $gudangProduct->qty;
            if ($createInboundRecord && $recordQty > 0) {
                $supplier = null;
                if ($supplierId) {
                    $supplier = Supplier::find($supplierId);
                }
                if (!$supplier) {
                    $supplier = $supplierProduct->supplier ?: Supplier::first();
                }

                if (!$supplier) {
                    $supplier = Supplier::create([
                        'name' => 'Supplier General',
                        'status' => 'active',
                    ]);
                }

                $createdInbound = InBound::create([
                    'id' => InBound::generateId(),
                    'supplier_id' => $supplier->id,
                    'supplier_product_id' => $supplierProduct->id,
                    'qty_received' => $recordQty,
                    'qty_damaged' => 0,
                    'qty_missing' => 0,
                    'hpp' => $gudangProduct->price ?: 0,
                    'received_date' => now()->toDateString(),
                    'status' => 'stored',
                    'notes' => $notes ?: 'Pencatatan Stok Gudang (Auto Sync)',
                ]);

                try {
                    StockMutationService::recordMutation([
                        'supplier_product_id' => $supplierProduct->id,
                        'gudang_product_id'   => $gudangProduct->id,
                        'rack_id'             => $gudangProduct->rack_id,
                        'gudang_type'         => $gudangProduct->gudang_type,
                        'transaction_date'    => now(),
                        'mutation_type'       => str_contains(strtolower($notes ?? ''), 'saldo awal') ? 'initial_stock' : 'inbound',
                        'reference_type'      => 'inbound',
                        'reference_id'        => $createdInbound->id,
                        'reference_number'    => StockMutationService::resolveInboundReference($createdInbound),
                        'qty_in'              => $recordQty,
                        'qty_out'             => 0,
                        'unit_cost'           => (float) $gudangProduct->price,
                        'notes'               => $notes ?: 'Pencatatan Stok Gudang (Auto Sync)',
                    ]);
                } catch (\Throwable $e) {
                    Log::error('StockSyncService: Failed to record stock mutation in syncGudangStock: ' . $e->getMessage());
                }
            }

            // Sync with Product catalog
            self::syncProductCatalog($supplierProduct);
        }
    }

    /**
     * Store an InBound record directly to a warehouse rack.
     * Creates or updates GudangProduct, marks InBound as stored, and syncs Product catalog.
     */
    public static function storeInboundToRack(
        InBound $inbound,
        string $rackId,
        ?string $gudangType = null,
        ?int $qtyToStore = null
    ): GudangProduct {
        $inbound->loadMissing('supplierProduct');
        $supplierProduct = $inbound->supplierProduct;

        $qty = $qtyToStore !== null ? $qtyToStore : (int) $inbound->qty_received;
        if ($qty <= 0) {
            $qty = 0;
        }

        // Determine gudang type
        if (!$gudangType) {
            $rack = Rak::where('rak_kode', $rackId)->first();
            $gudangType = strtoupper($rack->gudang ?? 'JS');
        }

        $existingProduct = GudangProduct::where('supplier_product_id', $inbound->supplier_product_id)
            ->where('rack_id', $rackId)
            ->first();

        if ($existingProduct) {
            $existingProduct->update([
                'qty' => $existingProduct->qty + $qty,
                'gudang_type' => $gudangType,
                'price' => (float) $inbound->hpp > 0 ? (float) $inbound->hpp : $existingProduct->price,
                'status' => 'stored',
            ]);
            $gudangProduct = $existingProduct;
        } else {
            $sku = $supplierProduct->sku ?? null;
            $gudangProduct = GudangProduct::create([
                'id' => GudangProduct::generateId($sku),
                'supplier_product_id' => $inbound->supplier_product_id,
                'rack_id' => $rackId,
                'gudang_type' => $gudangType,
                'qty' => $qty,
                'price' => $inbound->hpp ?: 0,
                'discount' => 0,
                'status' => 'stored',
            ]);
        }

        $inbound->update([
            'status' => 'stored',
        ]);

        if ($qty > 0) {
            try {
                StockMutationService::recordMutation([
                    'supplier_product_id' => $inbound->supplier_product_id,
                    'gudang_product_id'   => $gudangProduct->id,
                    'rack_id'             => $rackId,
                    'gudang_type'         => $gudangType,
                    'transaction_date'    => $inbound->received_date ? date('Y-m-d H:i:s', strtotime($inbound->received_date)) : now(),
                    'mutation_type'       => 'inbound',
                    'reference_type'      => 'inbound',
                    'reference_id'        => $inbound->id,
                    'reference_number'    => StockMutationService::resolveInboundReference($inbound),
                    'qty_in'              => $qty,
                    'qty_out'             => 0,
                    'unit_cost'           => (float) $inbound->hpp > 0 ? (float) $inbound->hpp : (float) $gudangProduct->price,
                    'notes'               => 'Penerimaan Barang Masuk ke Rak ' . $rackId,
                ]);
            } catch (\Throwable $e) {
                Log::error('StockSyncService: Failed to record stock mutation in storeInboundToRack: ' . $e->getMessage());
            }
        }

        if ($supplierProduct) {
            self::syncProductCatalog($supplierProduct);
        }

        return $gudangProduct;
    }

    /**
     * Resolve the latest StockMutation representing where an InBound is currently stored.
     */
    public static function resolveInboundPrimaryMutation(InBound $inbound): ?StockMutation
    {
        $rackChangeMut = StockMutation::where('reference_type', 'inbound_rack_change')
            ->where('reference_id', $inbound->id)
            ->where('supplier_product_id', $inbound->supplier_product_id)
            ->where('qty_in', '>', 0)
            ->orderByDesc('id')
            ->first();

        if ($rackChangeMut) {
            return $rackChangeMut;
        }

        return StockMutation::where('reference_type', 'inbound')
            ->where('reference_id', $inbound->id)
            ->where('supplier_product_id', $inbound->supplier_product_id)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Resolve the current rack code where a stored/partial InBound is placed.
     */
    public static function resolveInboundCurrentRack(InBound $inbound): ?string
    {
        if (!in_array($inbound->status, ['stored', 'partial'], true)) {
            return null;
        }

        $mut = self::resolveInboundPrimaryMutation($inbound);
        if (!empty($mut?->rack_id)) {
            return (string) $mut->rack_id;
        }

        if (!empty($mut?->gudang_product_id)) {
            $gp = GudangProduct::find($mut->gudang_product_id);
            if (!empty($gp?->rack_id)) {
                return (string) $gp->rack_id;
            }
        }

        $fallbackGp = GudangProduct::where('supplier_product_id', $inbound->supplier_product_id)
            ->whereNotNull('rack_id')
            ->orderByDesc('qty')
            ->first();

        return $fallbackGp?->rack_id ? (string) $fallbackGp->rack_id : null;
    }

    /**
     * Move a stored/partial InBound's stock from its current rack to a new target rack
     * while preserving 3-way parity between GudangProduct, StockMutation, and Product catalog.
     */
    public static function handleInboundRackChange(InBound $inbound, string $targetRackId, int $qty): bool
    {
        $targetRackId = trim($targetRackId);
        if ($targetRackId === '' || !in_array($inbound->status, ['stored', 'partial'], true)) {
            return false;
        }

        $inbound->loadMissing(['supplierProduct', 'supplierPo']);
        $origMut = self::resolveInboundPrimaryMutation($inbound);

        $oldGp = null;
        if ($origMut?->gudang_product_id) {
            $oldGp = GudangProduct::where('id', $origMut->gudang_product_id)->lockForUpdate()->first();
        }
        if (!$oldGp && $origMut?->rack_id) {
            $oldGp = GudangProduct::where('supplier_product_id', $inbound->supplier_product_id)
                ->where('rack_id', $origMut->rack_id)
                ->lockForUpdate()
                ->first();
        }
        if (!$oldGp) {
            $oldGp = GudangProduct::where('supplier_product_id', $inbound->supplier_product_id)
                ->orderByDesc('qty')
                ->lockForUpdate()
                ->first();
        }

        $currentRackId = $oldGp?->rack_id ?? $origMut?->rack_id;
        if ($currentRackId === $targetRackId) {
            return false;
        }

        $moveQty = ($inbound->status === 'partial' && (int) $inbound->qty_allocated > 0)
            ? (int) $inbound->qty_allocated
            : max(0, $qty);

        if ($moveQty <= 0) {
            return false;
        }

        $targetRack = Rak::where('rak_kode', $targetRackId)->first();
        $targetGudangType = strtoupper($targetRack->gudang ?? ($oldGp?->gudang_type ?? 'JS'));
        $resolvedUnitCost = (float) $inbound->hpp > 0
            ? (float) $inbound->hpp
            : (float) ($oldGp?->price ?? $inbound->supplierProduct?->last_purchase_price ?? 0);

        $newGp = GudangProduct::where('supplier_product_id', $inbound->supplier_product_id)
            ->where('rack_id', $targetRackId)
            ->lockForUpdate()
            ->first();

        if ($oldGp) {
            $oldGp->update([
                'qty' => (int) $oldGp->qty - $moveQty,
            ]);
        }

        if ($newGp) {
            $newGp->update([
                'qty' => (int) $newGp->qty + $moveQty,
                'gudang_type' => $targetGudangType,
                'price' => $resolvedUnitCost > 0 ? $resolvedUnitCost : (float) $newGp->price,
                'status' => 'stored',
            ]);
        } else {
            $sku = $inbound->supplierProduct?->sku ?? null;
            $newGp = GudangProduct::create([
                'id' => GudangProduct::generateId($sku),
                'supplier_product_id' => $inbound->supplier_product_id,
                'rack_id' => $targetRackId,
                'gudang_type' => $targetGudangType,
                'qty' => $moveQty,
                'price' => $resolvedUnitCost,
                'discount' => 0,
                'status' => 'stored',
            ]);
        }

        $resolvedRef = StockMutationService::resolveInboundReference($inbound);
        $inboundMutsOnOldRack = $currentRackId
            ? StockMutation::where('reference_id', $inbound->id)
                ->where('supplier_product_id', $inbound->supplier_product_id)
                ->whereIn('reference_type', ['inbound', 'inbound_adjustment'])
                ->where('rack_id', $currentRackId)
                ->get()
            : collect();

        $netOnOldRack = (int) $inboundMutsOnOldRack->sum(fn ($m) => (int) $m->qty_in - (int) $m->qty_out);

        if ($origMut && $origMut->reference_type === 'inbound' && $inboundMutsOnOldRack->isNotEmpty() && $netOnOldRack === $moveQty) {
            foreach ($inboundMutsOnOldRack as $mut) {
                $mutUpdate = [
                    'gudang_product_id' => $newGp->id,
                    'rack_id' => $targetRackId,
                    'gudang_type' => $targetGudangType,
                ];
                if ($mut->reference_type === 'inbound') {
                    $mutUpdate['notes'] = 'Penerimaan Barang Masuk ke Rak ' . $targetRackId;
                }
                $mut->update($mutUpdate);
            }
            StockMutationService::recalculateBalances($inbound->supplier_product_id);
        } else {
            try {
                if ($oldGp) {
                    StockMutationService::recordMutation([
                        'supplier_product_id' => $inbound->supplier_product_id,
                        'gudang_product_id'   => $oldGp->id,
                        'rack_id'             => $currentRackId,
                        'gudang_type'         => $oldGp->gudang_type,
                        'transaction_date'    => now(),
                        'mutation_type'       => 'transfer',
                        'reference_type'      => 'inbound_rack_change',
                        'reference_id'        => $inbound->id,
                        'reference_number'    => $resolvedRef,
                        'qty_in'              => 0,
                        'qty_out'             => $moveQty,
                        'unit_cost'           => $resolvedUnitCost,
                        'notes'               => "Pindah Rak Barang Masuk {$resolvedRef}: {$currentRackId} → {$targetRackId}",
                    ]);
                }

                StockMutationService::recordMutation([
                    'supplier_product_id' => $inbound->supplier_product_id,
                    'gudang_product_id'   => $newGp->id,
                    'rack_id'             => $targetRackId,
                    'gudang_type'         => $targetGudangType,
                    'transaction_date'    => now(),
                    'mutation_type'       => 'transfer',
                    'reference_type'      => 'inbound_rack_change',
                    'reference_id'        => $inbound->id,
                    'reference_number'    => $resolvedRef,
                    'qty_in'              => $moveQty,
                    'qty_out'             => 0,
                    'unit_cost'           => $resolvedUnitCost,
                    'notes'               => "Pindah Rak Barang Masuk {$resolvedRef}: {$currentRackId} → {$targetRackId}",
                ]);
            } catch (\Throwable $e) {
                Log::error('StockSyncService: Failed to record stock mutation in handleInboundRackChange: ' . $e->getMessage());
            }
        }

        if ($inbound->supplierProduct) {
            self::syncProductCatalog($inbound->supplierProduct);
        }

        return true;
    }

    /**
     * Adjust GudangProduct stock and Kartu Stok when an InBound record's quantity is changed.
     */
    public static function handleInboundQtyUpdate(InBound $inbound, int $oldQty, int $newQty): void
    {
        if ($inbound->status !== 'stored') {
            return;
        }

        $diff = $newQty - $oldQty;
        if ($diff === 0) {
            return;
        }

        $inbound->loadMissing(['supplierProduct', 'supplierPo']);

        // Prefer the rack where this inbound is currently stored
        $origMut = self::resolveInboundPrimaryMutation($inbound);

        $gudangProduct = null;
        if ($origMut?->gudang_product_id) {
            $gudangProduct = GudangProduct::where('id', $origMut->gudang_product_id)->lockForUpdate()->first();
        }
        if (!$gudangProduct) {
            $gudangProduct = GudangProduct::where('supplier_product_id', $inbound->supplier_product_id)
                ->orderByDesc('qty')
                ->lockForUpdate()
                ->first();
        }

        $actualDelta = $diff;
        if ($gudangProduct) {
            $beforeQty = (int) $gudangProduct->qty;
            $updatedQty = $beforeQty + $diff;
            $actualDelta = $updatedQty - $beforeQty;
            $gudangProduct->update(['qty' => $updatedQty]);
        }

        if ($actualDelta !== 0) {
            try {
                $unitCost = (float) $inbound->hpp > 0
                    ? (float) $inbound->hpp
                    : (float) ($inbound->supplierProduct?->last_purchase_price ?? $gudangProduct?->price ?? 0);
                $resolvedRef = StockMutationService::resolveInboundReference($inbound);

                StockMutationService::recordMutation([
                    'supplier_product_id' => $inbound->supplier_product_id,
                    'gudang_product_id'   => $gudangProduct?->id,
                    'rack_id'             => $gudangProduct?->rack_id ?? $origMut?->rack_id,
                    'gudang_type'         => $gudangProduct?->gudang_type ?? $origMut?->gudang_type,
                    'transaction_date'    => now(),
                    'mutation_type'       => 'adjustment',
                    'reference_type'      => 'inbound_adjustment',
                    'reference_id'        => $inbound->id,
                    'reference_number'    => $resolvedRef,
                    'qty_in'              => $actualDelta > 0 ? $actualDelta : 0,
                    'qty_out'             => $actualDelta < 0 ? abs($actualDelta) : 0,
                    'unit_cost'           => $unitCost,
                    'notes'               => 'Koreksi Qty Barang Masuk ' . $resolvedRef . " ({$oldQty} → {$newQty})",
                ]);
            } catch (\Throwable $e) {
                Log::error('StockSyncService: Failed to record stock mutation in handleInboundQtyUpdate: ' . $e->getMessage());
            }
        }

        if ($inbound->supplierProduct) {
            self::syncProductCatalog($inbound->supplierProduct);
        }
    }

    /**
     * Reconcile GudangProduct stock and Kartu Stok when a stored/partial InBound
     * changes its supplier_product_id (e.g. edited from Product A to Product B).
     */
    public static function handleInboundProductChange(
        InBound $inbound,
        string $oldProductId,
        int $oldQty,
        string $newProductId,
        int $newQty,
        ?string $preferredRackId = null
    ): void {
        if (!in_array($inbound->status, ['stored', 'partial'], true) || $oldProductId === $newProductId) {
            return;
        }

        $inbound->loadMissing('supplierPo');
        $resolvedRef = StockMutationService::resolveInboundReference($inbound);

        $origMut = StockMutation::where('reference_type', 'inbound')
            ->where('reference_id', $inbound->id)
            ->where('supplier_product_id', $oldProductId)
            ->orderByDesc('id')
            ->first();

        $origRackId = $origMut?->rack_id;
        $origGudangType = $origMut?->gudang_type;

        $qtyToRemove = $inbound->status === 'partial'
            ? (int) $inbound->qty_allocated
            : (int) ($inbound->qty_allocated > 0 ? $inbound->qty_allocated : $oldQty);

        $oldSupplierProduct = SupplierProduct::find($oldProductId);
        $unitCostOld = (float) $inbound->hpp > 0
            ? (float) $inbound->hpp
            : (float) ($oldSupplierProduct?->last_purchase_price ?? 0);

        if ($qtyToRemove > 0) {
            $oldGudangProducts = collect();
            if ($origMut?->gudang_product_id) {
                $primaryGp = GudangProduct::where('id', $origMut->gudang_product_id)->lockForUpdate()->first();
                if ($primaryGp) {
                    $oldGudangProducts->push($primaryGp);
                }
            }
            $otherGps = GudangProduct::where('supplier_product_id', $oldProductId)
                ->when($oldGudangProducts->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $oldGudangProducts->pluck('id')))
                ->orderByDesc('qty')
                ->lockForUpdate()
                ->get();
            $oldGudangProducts = $oldGudangProducts->concat($otherGps);

            $remaining = $qtyToRemove;
            foreach ($oldGudangProducts as $gp) {
                if ($remaining <= 0) {
                    break;
                }
                if (!$origRackId && $gp->rack_id) {
                    $origRackId = $gp->rack_id;
                    $origGudangType = $gp->gudang_type;
                }
                $available = (int) $gp->qty;
                if ($available <= 0) {
                    continue;
                }
                $deduct = min($available, $remaining);
                $gp->update(['qty' => $available - $deduct]);
                $remaining -= $deduct;

                try {
                    StockMutationService::recordMutation([
                        'supplier_product_id' => $oldProductId,
                        'gudang_product_id'   => $gp->id,
                        'rack_id'             => $gp->rack_id,
                        'gudang_type'         => $gp->gudang_type,
                        'transaction_date'    => now(),
                        'mutation_type'       => 'adjustment',
                        'reference_type'      => 'inbound_adjustment',
                        'reference_id'        => $inbound->id,
                        'reference_number'    => $resolvedRef,
                        'qty_in'              => 0,
                        'qty_out'             => $deduct,
                        'unit_cost'           => $unitCostOld,
                        'notes'               => 'Koreksi Ganti Produk Barang Masuk ' . $resolvedRef . ' (Produk Lama)',
                    ]);
                } catch (\Throwable $e) {
                    Log::error('StockSyncService: Failed to record old-product reversal in handleInboundProductChange: ' . $e->getMessage());
                }
            }

            if ($oldSupplierProduct) {
                self::syncProductCatalog($oldSupplierProduct);
            }
        }

        $inbound->unsetRelation('supplierProduct');
        $targetRackId = $preferredRackId ?: $origRackId;

        if (!empty($targetRackId)) {
            $inbound->update(['qty_allocated' => 0]);
            self::storeInboundToRack($inbound, $targetRackId, $origGudangType, max(0, $newQty));
        } else {
            $inbound->update([
                'status' => 'pending',
                'qty_allocated' => 0,
            ]);
            if ($newProduct = SupplierProduct::find($newProductId)) {
                self::syncProductCatalog($newProduct);
            }
        }
    }

    /**
     * Refresh Kartu Stok (StockMutation) reference_number and optional unit_cost for an InBound
     * without creating new mutations or altering stock quantities.
     */
    public static function refreshInboundMutationReference(InBound $inbound, ?float $unitCost = null): void
    {
        $inbound->unsetRelation('supplierPo');
        $resolvedRef = StockMutationService::resolveInboundReference($inbound);

        $mutations = StockMutation::where('reference_type', 'inbound')
            ->where('reference_id', $inbound->id)
            ->get();

        foreach ($mutations as $mut) {
            $update = ['reference_number' => $resolvedRef];
            if ($unitCost !== null && $unitCost > 0) {
                $mutQty = max((int) $mut->qty_in, (int) $mut->qty_out);
                $update['unit_cost'] = $unitCost;
                $update['total_cost'] = $mutQty * $unitCost;
                $update['balance_value'] = (int) $mut->balance * $unitCost;
            }
            $mut->update($update);
        }
    }

    /**
     * Synchronize active InBound records when a received SupplierPO is edited.
     *
     * @param  array<int, array{supplier_product_id: string, qty: int, hpp: float, inbound_id?: string|null}>  $poItems
     */
    public static function syncSupplierPoInbounds(SupplierPO $po, array $poItems): void
    {
        if ($po->status !== 'received') {
            return;
        }

        $activeInbounds = InBound::where('supplier_po_id', $po->id)
            ->where('status', '!=', 'cancelled')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($activeInbounds->isEmpty()) {
            return;
        }

        $defaultReceivedDate = $activeInbounds->first()?->received_date ?: ($po->order_date?->toDateString() ?? now()->toDateString());
        $defaultInvoiceNumber = $activeInbounds->first()?->invoice_number;
        $defaultPicName = $activeInbounds->first()?->pic_name ?: (auth()->user()?->name ?? null);

        $unmatchedInbounds = $activeInbounds->values()->all();
        $unmatchedItems = [];

        // Pass 1a: Match explicitly linked inbound_id first
        $remainingPass1Items = [];
        foreach ($poItems as $item) {
            $explicitInboundId = !empty($item['inbound_id']) ? (string) $item['inbound_id'] : null;
            $matchedIdx = null;
            if ($explicitInboundId !== null) {
                foreach ($unmatchedInbounds as $idx => $inb) {
                    if ((string) $inb->id === $explicitInboundId) {
                        $matchedIdx = $idx;
                        break;
                    }
                }
            }

            if ($matchedIdx !== null) {
                /** @var InBound $inbound */
                $inbound = $unmatchedInbounds[$matchedIdx];
                unset($unmatchedInbounds[$matchedIdx]);

                $oldQty = (int) $inbound->qty_received;
                $newQty = (int) $item['qty'];

                $inbound->update([
                    'supplier_id' => $po->supplier_id,
                    'qty_received' => $newQty,
                    'hpp' => (float) $item['hpp'],
                ]);

                if ($oldQty !== $newQty) {
                    self::handleInboundQtyUpdate($inbound, $oldQty, $newQty);
                }
            } else {
                $remainingPass1Items[] = $item;
            }
        }

        // Pass 1b: Match by exact supplier_product_id
        foreach ($remainingPass1Items as $item) {
            $matchedIdx = null;
            foreach ($unmatchedInbounds as $idx => $inb) {
                if ((string) $inb->supplier_product_id === (string) $item['supplier_product_id']) {
                    $matchedIdx = $idx;
                    break;
                }
            }

            if ($matchedIdx !== null) {
                /** @var InBound $inbound */
                $inbound = $unmatchedInbounds[$matchedIdx];
                unset($unmatchedInbounds[$matchedIdx]);

                $oldQty = (int) $inbound->qty_received;
                $newQty = (int) $item['qty'];

                $inbound->update([
                    'supplier_id' => $po->supplier_id,
                    'qty_received' => $newQty,
                    'hpp' => (float) $item['hpp'],
                ]);

                if ($oldQty !== $newQty) {
                    self::handleInboundQtyUpdate($inbound, $oldQty, $newQty);
                }
            } else {
                $unmatchedItems[] = $item;
            }
        }

        $remainingInbounds = array_values($unmatchedInbounds);

        // Pass 2: Pair remaining items with remaining inbounds (product replacement)
        $pairCount = min(count($unmatchedItems), count($remainingInbounds));
        for ($i = 0; $i < $pairCount; $i++) {
            /** @var InBound $inbound */
            $inbound = $remainingInbounds[$i];
            $item = $unmatchedItems[$i];

            $oldProductId = (string) $inbound->supplier_product_id;
            $oldQty = (int) $inbound->qty_received;
            $newProductId = (string) $item['supplier_product_id'];
            $newQty = (int) $item['qty'];

            $inbound->update([
                'supplier_id' => $po->supplier_id,
                'supplier_product_id' => $newProductId,
                'qty_received' => $newQty,
                'hpp' => (float) $item['hpp'],
            ]);

            if (in_array($inbound->status, ['stored', 'partial'], true)) {
                self::handleInboundProductChange($inbound, $oldProductId, $oldQty, $newProductId, $newQty);
            }
        }

        // Pass 3: Remove extra old inbounds whose items were deleted from PO
        for ($i = $pairCount; $i < count($remainingInbounds); $i++) {
            /** @var InBound $orphanInbound */
            $orphanInbound = $remainingInbounds[$i];
            self::handleInboundCancelOrDelete($orphanInbound);
            $orphanInbound->delete();
        }

        // Pass 4: Create pending inbounds for newly added PO items
        for ($i = $pairCount; $i < count($unmatchedItems); $i++) {
            $item = $unmatchedItems[$i];
            InBound::create([
                'id' => InBound::generateId(),
                'supplier_id' => $po->supplier_id,
                'supplier_product_id' => $item['supplier_product_id'],
                'qty_received' => (int) $item['qty'],
                'qty_damaged' => 0,
                'qty_missing' => 0,
                'hpp' => (float) $item['hpp'],
                'supplier_po_id' => $po->id,
                'invoice_number' => $defaultInvoiceNumber,
                'received_date' => $defaultReceivedDate,
                'status' => 'pending',
                'created_by' => auth()->id(),
                'pic_name' => $defaultPicName,
                'notes' => 'Ditambahkan otomatis dari Edit PO ' . $po->po_number,
            ]);
        }
    }

    /**
     * Adjust GudangProduct stock and Kartu Stok when an InBound is cancelled or deleted.
     */
    public static function handleInboundCancelOrDelete(InBound $inbound): void
    {
        if (!in_array($inbound->status, ['stored', 'partial'], true)) {
            return;
        }

        $qtyToRemove = $inbound->status === 'partial'
            ? (int) $inbound->qty_allocated
            : (int) ($inbound->qty_allocated > 0 ? $inbound->qty_allocated : $inbound->qty_received);

        if ($qtyToRemove <= 0) {
            return;
        }

        $inbound->loadMissing(['supplierProduct', 'supplierPo']);
        $resolvedRef = StockMutationService::resolveInboundReference($inbound);
        $unitCost = (float) $inbound->hpp > 0
            ? (float) $inbound->hpp
            : (float) ($inbound->supplierProduct?->last_purchase_price ?? 0);

        // Deduct from GudangProduct(s) and record reversal per deducted rack
        $gudangProducts = GudangProduct::where('supplier_product_id', $inbound->supplier_product_id)
            ->orderBy('qty', 'desc')
            ->lockForUpdate()
            ->get();

        $remainingToRemove = $qtyToRemove;
        foreach ($gudangProducts as $gp) {
            if ($remainingToRemove <= 0) {
                break;
            }
            $available = max(0, (int) $gp->qty);
            if ($available <= 0) {
                continue;
            }
            $deduct = min($available, $remainingToRemove);
            $gp->update(['qty' => $available - $deduct]);
            $remainingToRemove -= $deduct;

            try {
                StockMutationService::recordMutation([
                    'supplier_product_id' => $inbound->supplier_product_id,
                    'gudang_product_id'   => $gp->id,
                    'rack_id'             => $gp->rack_id,
                    'gudang_type'         => $gp->gudang_type,
                    'transaction_date'    => now(),
                    'mutation_type'       => 'adjustment',
                    'reference_type'      => 'inbound_reversal',
                    'reference_id'        => $inbound->id,
                    'reference_number'    => 'REV-' . $resolvedRef,
                    'qty_in'              => 0,
                    'qty_out'             => $deduct,
                    'unit_cost'           => $unitCost > 0 ? $unitCost : (float) $gp->price,
                    'notes'               => 'Pembatalan/Penghapusan Barang Masuk ' . $resolvedRef,
                ]);
            } catch (\Throwable $e) {
                Log::error('StockSyncService: Failed to record stock mutation in handleInboundCancelOrDelete: ' . $e->getMessage());
            }
        }

        if ($inbound->supplierProduct) {
            self::syncProductCatalog($inbound->supplierProduct);
        }
    }

    /**
     * Reconcile all stock across:
     * - SupplierProduct (Master Produk)
     * - GudangProduct (Stok Gudang)
     * - InBound (Barang Masuk)
     * - Product (TikTok Catalog)
     * 
     * Returns a summary report array.
     */
    public static function reconcileAllStock(): array
    {
        $report = [
            'total_supplier_products' => 0,
            'gudang_products_created' => 0,
            'catalog_products_synced' => 0,
            'inbound_records_backfilled' => 0,
            'synced_count' => 0,
        ];

        DB::transaction(function () use (&$report) {
            // Default rack & supplier for orphans
            $defaultRack = Rak::first();
            if (!$defaultRack) {
                $defaultRack = Rak::create([
                    'rak_kode' => 'RAK-01',
                    'location' => 'Gudang Utama',
                    'gudang' => 'js',
                ]);
            }

            $defaultSupplier = Supplier::first();
            if (!$defaultSupplier) {
                $defaultSupplier = Supplier::create([
                    'name' => 'Supplier General',
                    'status' => 'active',
                ]);
            }

            // 1. Sync all Product (TikTok table) records into SupplierProduct if missing
            $catalogProducts = Product::all();
            foreach ($catalogProducts as $cp) {
                $sku = $cp->seller_sku ?: ($cp->sku_id ?: 'SKU-' . strtoupper(substr(md5($cp->product_name), 0, 8)));
                $sp = SupplierProduct::where('sku', $sku)
                    ->orWhere('item_name', $cp->product_name)
                    ->first();

                if (!$sp) {
                    $sp = SupplierProduct::create([
                        'supplier_id' => $defaultSupplier->id,
                        'sku' => $sku,
                        'item_name' => $cp->product_name,
                        'brand' => $cp->brand,
                        'category' => $cp->category,
                        'sub_category' => $cp->sub_category,
                        'last_purchase_price' => $cp->price ?: 0,
                        'unit' => 'pcs',
                        'status' => 'active',
                    ]);

                    // If catalog product had quantity > 0, create GudangProduct
                    if ($cp->quantity > 0) {
                        GudangProduct::create([
                            'id' => GudangProduct::generateId($sku),
                            'supplier_product_id' => $sp->id,
                            'rack_id' => $defaultRack->rak_kode,
                            'gudang_type' => strtoupper($defaultRack->gudang ?? 'JS'),
                            'qty' => (int) $cp->quantity,
                            'price' => $cp->price ?: 0,
                            'discount' => 0,
                            'status' => 'stored',
                        ]);
                        $report['gudang_products_created']++;
                    }
                }
            }

            // 2. Iterate through all SupplierProducts and ensure GudangProduct & Catalog sync
            $allSupplierProducts = SupplierProduct::with('gudangProducts')->get();
            $report['total_supplier_products'] = $allSupplierProducts->count();

            foreach ($allSupplierProducts as $sp) {
                // Ensure at least one GudangProduct entry exists (or create one with 0 qty if empty)
                if ($sp->gudangProducts->isEmpty()) {
                    GudangProduct::create([
                        'id' => GudangProduct::generateId($sp->sku),
                        'supplier_product_id' => $sp->id,
                        'rack_id' => $defaultRack->rak_kode,
                        'gudang_type' => strtoupper($defaultRack->gudang ?? 'JS'),
                        'qty' => 0,
                        'price' => $sp->last_purchase_price ?: 0,
                        'discount' => 0,
                        'status' => 'stored',
                    ]);
                    $report['gudang_products_created']++;
                }

                // Check if InBound or StockMutation history already exists for products with physical stock
                $currentStock = (int) $sp->gudangProducts->sum('qty');
                $hasInbound = InBound::where('supplier_product_id', $sp->id)->exists();
                $hasMutation = StockMutation::where('supplier_product_id', $sp->id)->exists();

                if ($currentStock > 0 && !$hasInbound && !$hasMutation) {
                    InBound::create([
                        'id' => InBound::generateId(),
                        'supplier_id' => $sp->supplier_id ?: $defaultSupplier->id,
                        'supplier_product_id' => $sp->id,
                        'qty_received' => $currentStock,
                        'qty_damaged' => 0,
                        'qty_missing' => 0,
                        'hpp' => $sp->last_purchase_price ?: 0,
                        'received_date' => now()->toDateString(),
                        'status' => 'stored',
                        'notes' => 'Saldo Awal Stok (Auto Reconcile)',
                    ]);
                    $report['inbound_records_backfilled']++;
                }

                // Sync catalog
                self::syncProductCatalog($sp);
                $report['catalog_products_synced']++;
                $report['synced_count']++;
            }

            // Ensure Kartu Stok is synchronized with any new records & deduplicated
            StockMutationService::backfillHistoricalMovements();
            self::syncAllGudangQtyFromMutations();
        });

        return $report;
    }

    /**
     * Synchronize physical rack stock (gudang_products.qty) and Master Produk (products.quantity)
     * to match the authoritative chronological Kartu Stok (stock_mutations) net balance for a product.
     * Products with zero mutations are left untouched.
     */
    public static function syncGudangQtyFromMutations(string $supplierProductId): array
    {
        return DB::transaction(function () use ($supplierProductId) {
            $mutations = StockMutation::where('supplier_product_id', $supplierProductId)
                ->orderBy('transaction_date', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'rack_id', 'gudang_product_id', 'qty_in', 'qty_out']);

            if ($mutations->isEmpty()) {
                $sp = SupplierProduct::find($supplierProductId);
                if ($sp) {
                    self::syncProductCatalog($sp);
                }
                return ['adjusted' => false, 'before' => 0, 'after' => 0];
            }

            $totalNet = 0;
            $rackNets = [];
            foreach ($mutations as $m) {
                $delta = (int) $m->qty_in - (int) $m->qty_out;
                $totalNet += $delta;
                $rk = ($m->rack_id !== null && $m->rack_id !== '' && $m->rack_id !== '-') ? (string) $m->rack_id : '__UNALLOCATED__';
                $rackNets[$rk] = ($rackNets[$rk] ?? 0) + $delta;
            }

            $gps = GudangProduct::where('supplier_product_id', $supplierProductId)
                ->orderByDesc('qty')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();

            $beforeTotal = (int) $gps->sum('qty');
            $adjusted = false;

            if ($gps->isEmpty()) {
                $sp = SupplierProduct::find($supplierProductId);
                if ($sp) {
                    $preferredRack = null;
                    foreach ($rackNets as $rk => $net) {
                        if ($rk !== '__UNALLOCATED__' && Rak::where('rak_kode', $rk)->exists()) {
                            $preferredRack = Rak::where('rak_kode', $rk)->first();
                            break;
                        }
                    }
                    $targetRack = $preferredRack ?: Rak::first();
                    if ($targetRack) {
                        GudangProduct::create([
                            'id' => GudangProduct::generateId($sp->sku ?: $sp->id),
                            'supplier_product_id' => $sp->id,
                            'rack_id' => $targetRack->rak_kode,
                            'gudang_type' => strtoupper($targetRack->gudang ?? 'JS'),
                            'qty' => $totalNet,
                            'price' => $sp->last_purchase_price ?: 0,
                            'discount' => 0,
                            'status' => 'stored',
                        ]);
                        $adjusted = true;
                    }
                }
            } elseif ($beforeTotal !== $totalNet) {
                if ($gps->count() === 1) {
                    $gp = $gps->first();
                    $gp->qty = $totalNet;
                    $gp->save();
                    $adjusted = true;
                } else {
                    // Preserve per-rack net balances for existing racks (consuming each rack net once), then absorb any unallocated/deleted-rack remainder onto primary rack
                    $assignedSum = 0;
                    $assignedById = [];
                    $remainingRackNets = $rackNets;
                    foreach ($gps as $gp) {
                        $rk = (string) ($gp->rack_id ?? '');
                        $netForRack = isset($remainingRackNets[$rk]) ? (int) $remainingRackNets[$rk] : 0;
                        unset($remainingRackNets[$rk]);
                        $assignedById[$gp->id] = $netForRack;
                        $assignedSum += $netForRack;
                    }

                    $remainder = $totalNet - $assignedSum;
                    $primaryGp = $gps->first();
                    $assignedById[$primaryGp->id] += $remainder;

                    foreach ($gps as $gp) {
                        $targetQty = (int) $assignedById[$gp->id];
                        if ((int) $gp->qty !== $targetQty) {
                            $gp->qty = $targetQty;
                            $gp->save();
                            $adjusted = true;
                        }
                    }
                }
            }

            StockMutationService::recalculateBalances($supplierProductId);
            $sp = SupplierProduct::find($supplierProductId);
            if ($sp) {
                self::syncProductCatalog($sp);
            }

            return [
                'adjusted' => $adjusted,
                'before' => $beforeTotal,
                'after' => $totalNet,
            ];
        });
    }

    /**
     * Synchronize physical rack stock (gudang_products.qty) and Master Produk from Kartu Stok
     * for all products that have stock mutations and currently show a discrepancy.
     */
    public static function syncAllGudangQtyFromMutations(): array
    {
        $mutSums = DB::table('stock_mutations')
            ->selectRaw('supplier_product_id, SUM(qty_in - qty_out) as net_mut')
            ->groupBy('supplier_product_id')
            ->pluck('net_mut', 'supplier_product_id');

        $gpSums = DB::table('gudang_products')
            ->whereNull('deleted_at')
            ->selectRaw('supplier_product_id, SUM(qty) as tot_gp')
            ->groupBy('supplier_product_id')
            ->pluck('tot_gp', 'supplier_product_id');

        $adjustedProducts = 0;
        $details = [];

        foreach ($mutSums as $spId => $netMut) {
            $gpQty = (int) ($gpSums[$spId] ?? 0);
            if ($gpQty !== (int) $netMut) {
                $res = self::syncGudangQtyFromMutations((string) $spId);
                if ($res['adjusted']) {
                    $adjustedProducts++;
                    $details[] = [
                        'supplier_product_id' => (string) $spId,
                        'before' => $res['before'],
                        'after' => $res['after'],
                    ];
                }
            }
        }

        return [
            'checked_products' => $mutSums->count(),
            'adjusted_products' => $adjustedProducts,
            'details' => $details,
        ];
    }

    /**
     * Resolve SupplierProduct for a SalesOrderItem by product_code (id/sku/part_number) or product_name.
     */
    private static function resolveSupplierProductForSalesItem($item): ?SupplierProduct
    {
        $code = trim((string) ($item->product_code ?? ''));
        $name = trim((string) ($item->product_name ?? ''));

        if ($code !== '') {
            $sp = SupplierProduct::where('id', $code)
                ->orWhere('sku', $code)
                ->orWhere('part_number', $code)
                ->first();
            if ($sp) {
                return $sp;
            }
        }

        if ($name !== '') {
            return SupplierProduct::where('item_name', $name)->first();
        }

        return null;
    }

    /**
     * Synchronize physical rack stock & Kartu Stok (StockMutation) when a Sales Order is invoiced or edited.
     * Idempotent: computes the delta between net previously-deducted qty and current SO item qty.
     */
    public static function syncSalesOrderStock(SalesOrder $salesOrder): void
    {
        DB::transaction(function () use ($salesOrder) {
            // Always reload fresh items from DB (prevents stale relation cache after update/syncItems)
            $salesOrder->load('items');

            // 1. Build target qty map keyed by "supplier_product_id|rack_id"
            $targetMap = [];
            $spCache = [];

            foreach ($salesOrder->items as $item) {
                $qty = (int) round((float) ($item->quantity ?? 0));
                if ($qty <= 0) {
                    continue;
                }

                $sp = self::resolveSupplierProductForSalesItem($item);
                if (!$sp) {
                    continue;
                }
                $spCache[$sp->id] = $sp;

                $rackId = trim((string) ($item->rack_id ?? ''));
                $key = $sp->id . '|' . $rackId;
                if (!isset($targetMap[$key])) {
                    $targetMap[$key] = [
                        'supplier_product_id' => $sp->id,
                        'rack_id' => $rackId !== '' ? $rackId : null,
                        'qty' => 0,
                    ];
                }
                $targetMap[$key]['qty'] += $qty;
            }

            // 2. Compute net already-deducted qty for this SO from StockMutation (immutability-safe)
            $existingMutations = StockMutation::where('reference_id', $salesOrder->id)
                ->whereIn('reference_type', ['sales_order', 'sales_order_reversal'])
                ->get();

            $deductedBySp = [];
            $deductedByKey = [];
            foreach ($existingMutations as $mut) {
                $spId = (string) $mut->supplier_product_id;
                $rId = trim((string) ($mut->rack_id ?? ''));
                $net = (int) $mut->qty_out - (int) $mut->qty_in;
                $deductedBySp[$spId] = ($deductedBySp[$spId] ?? 0) + $net;

                $key = $spId . '|' . $rId;
                if (!isset($deductedByKey[$key])) {
                    $deductedByKey[$key] = [
                        'supplier_product_id' => $spId,
                        'rack_id' => $rId !== '' ? $rId : null,
                        'gudang_product_id' => $mut->gudang_product_id,
                        'net' => 0,
                    ];
                }
                $deductedByKey[$key]['net'] += $net;
                if ($mut->gudang_product_id) {
                    $deductedByKey[$key]['gudang_product_id'] = $mut->gudang_product_id;
                }
            }

            // Aggregate target by supplier_product_id to check if anything changed
            $targetBySp = [];
            foreach ($targetMap as $entry) {
                $spId = $entry['supplier_product_id'];
                $targetBySp[$spId] = ($targetBySp[$spId] ?? 0) + $entry['qty'];
            }

            $allSpIds = array_values(array_unique(array_merge(array_keys($targetBySp), array_keys($deductedBySp))));
            $txDate = $salesOrder->order_date
                ? date('Y-m-d', strtotime((string) $salesOrder->order_date)) . ' ' . now()->format('H:i:s')
                : now();
            $targetDateOnly = $salesOrder->order_date
                ? date('Y-m-d', strtotime((string) $salesOrder->order_date))
                : null;
            $customerLabel = trim((string) ($salesOrder->customer_name ?? ''));
            $isInitialDeduction = $existingMutations->isEmpty();

            foreach ($allSpIds as $spId) {
                $targetQty = (int) ($targetBySp[$spId] ?? 0);
                $prevNet = (int) ($deductedBySp[$spId] ?? 0);
                $delta = $targetQty - $prevNet;

                $sp = $spCache[$spId] ?? SupplierProduct::find($spId);
                if (!$sp) {
                    continue;
                }

                $needsRecalc = false;

                // Sync rack_id, gudang_type, and order_date changes on existing sales_order mutations
                if ($targetQty > 0 && $prevNet > 0) {
                    $targetRacksForSp = [];
                    foreach ($targetMap as $entry) {
                        if ($entry['supplier_product_id'] === $spId && !empty($entry['rack_id'])) {
                            $targetRacksForSp[$entry['rack_id']] = ($targetRacksForSp[$entry['rack_id']] ?? 0) + (int) $entry['qty'];
                        }
                    }

                    $soOutboundMuts = StockMutation::where('reference_id', $salesOrder->id)
                        ->where('reference_type', 'sales_order')
                        ->where('supplier_product_id', $spId)
                        ->orderBy('id', 'asc')
                        ->get();

                    // If SO specifies a single explicit rack for this product, align existing SO mutations & rack qty
                    if (count($targetRacksForSp) === 1 && $soOutboundMuts->isNotEmpty()) {
                        $newRackId = (string) array_key_first($targetRacksForSp);
                        $newRackObj = Rak::where('rak_kode', $newRackId)->first();
                        $newGp = GudangProduct::where('supplier_product_id', $spId)
                            ->where('rack_id', $newRackId)
                            ->lockForUpdate()
                            ->first();
                        $newGudangType = $newGp?->gudang_type
                            ?: ($newRackObj?->gudang ? strtoupper((string) $newRackObj->gudang) : null);

                        foreach ($soOutboundMuts as $mut) {
                            $oldRackId = trim((string) ($mut->rack_id ?? ''));
                            if ($oldRackId !== $newRackId || ($newGp && $mut->gudang_product_id !== $newGp->id)) {
                                $moveQty = (int) $mut->qty_out;
                                $oldGp = $mut->gudang_product_id
                                    ? GudangProduct::where('id', $mut->gudang_product_id)->lockForUpdate()->first()
                                    : ($oldRackId !== ''
                                        ? GudangProduct::where('supplier_product_id', $spId)->where('rack_id', $oldRackId)->lockForUpdate()->first()
                                        : null);

                                // Move physical stock deduction between racks only when old & new are distinct GudangProduct rows
                                if ($moveQty > 0 && $newGp) {
                                    if ($oldGp && $oldGp->id !== $newGp->id) {
                                        $oldGp->update(['qty' => (int) $oldGp->qty + $moveQty]);
                                        $newGp->update(['qty' => (int) $newGp->qty - $moveQty]);
                                    } elseif (!$oldGp) {
                                        $newGp->update(['qty' => (int) $newGp->qty - $moveQty]);
                                    }
                                }

                                $mut->update([
                                    'rack_id'           => $newRackId,
                                    'gudang_type'       => $newGudangType ?: $mut->gudang_type,
                                    'gudang_product_id' => $newGp?->id ?? $mut->gudang_product_id,
                                ]);
                                $needsRecalc = true;
                            }
                        }
                    }

                    // Sync order_date changes on existing sales_order mutations
                    if ($targetDateOnly !== null && $soOutboundMuts->isNotEmpty()) {
                        foreach ($soOutboundMuts as $mut) {
                            $mutDateOnly = $mut->transaction_date ? $mut->transaction_date->format('Y-m-d') : null;
                            if ($mutDateOnly !== $targetDateOnly) {
                                $timePart = $mut->transaction_date ? $mut->transaction_date->format('H:i:s') : now()->format('H:i:s');
                                $mut->update([
                                    'transaction_date' => $targetDateOnly . ' ' . $timePart,
                                ]);
                                $needsRecalc = true;
                            }
                        }
                    }
                }

                if ($delta === 0) {
                    if ($needsRecalc) {
                        StockMutationService::recalculateBalances($spId);
                        self::syncProductCatalog($sp);
                    }
                    continue;
                }

                if ($delta > 0) {
                    // Need to deduct additional $delta pcs
                    $preferredRack = null;
                    foreach ($targetMap as $entry) {
                        if ($entry['supplier_product_id'] === $spId && !empty($entry['rack_id'])) {
                            $preferredRack = $entry['rack_id'];
                            break;
                        }
                    }

                    $remaining = $delta;
                    $candidates = GudangProduct::where('supplier_product_id', $spId)
                        ->lockForUpdate()
                        ->get()
                        ->sortByDesc(function ($gp) use ($preferredRack) {
                            $rackBoost = ($preferredRack && $gp->rack_id === $preferredRack) ? 1000000000 : 0;
                            return $rackBoost + (int) $gp->qty;
                        })
                        ->values();

                    $primaryGp = $candidates->first();
                    $totalPositiveAvailable = $candidates->sum(fn ($gp) => max(0, (int) $gp->qty));

                    if ($totalPositiveAvailable >= $remaining) {
                        foreach ($candidates as $gp) {
                            if ($remaining <= 0) {
                                break;
                            }
                            $available = max(0, (int) $gp->qty);
                            if ($available <= 0) {
                                continue;
                            }

                            $take = min($available, $remaining);
                            $gp->update(['qty' => (int) $gp->qty - $take]);
                            $remaining -= $take;

                            $unitCost = (float) $sp->last_purchase_price > 0
                                ? (float) $sp->last_purchase_price
                                : (float) ($gp->price ?? 0);

                            StockMutationService::recordMutation([
                                'supplier_product_id' => $sp->id,
                                'gudang_product_id'   => $gp->id,
                                'rack_id'             => $gp->rack_id,
                                'gudang_type'         => $gp->gudang_type,
                                'transaction_date'    => $txDate,
                                'mutation_type'       => 'outbound',
                                'reference_type'      => 'sales_order',
                                'reference_id'        => $salesOrder->id,
                                'reference_number'    => $salesOrder->id,
                                'qty_in'              => 0,
                                'qty_out'             => $take,
                                'unit_cost'           => $unitCost,
                                'notes'               => ($isInitialDeduction ? 'Penjualan ' : 'Penyesuaian Tambah Penjualan ')
                                    . $salesOrder->id . ($customerLabel !== '' ? ' - ' . $customerLabel : ''),
                            ]);
                        }
                    } else {
                        // Drain positive stock from non-primary racks first, then deduct the entire remaining
                        // amount (allowing negative oversold balance) from the primary rack in a single mutation.
                        foreach ($candidates as $gp) {
                            if ($remaining <= 0) {
                                break;
                            }
                            if ($primaryGp && $gp->id === $primaryGp->id) {
                                continue;
                            }
                            $available = max(0, (int) $gp->qty);
                            if ($available <= 0) {
                                continue;
                            }

                            $take = min($available, $remaining);
                            $gp->update(['qty' => (int) $gp->qty - $take]);
                            $remaining -= $take;

                            $unitCost = (float) $sp->last_purchase_price > 0
                                ? (float) $sp->last_purchase_price
                                : (float) ($gp->price ?? 0);

                            StockMutationService::recordMutation([
                                'supplier_product_id' => $sp->id,
                                'gudang_product_id'   => $gp->id,
                                'rack_id'             => $gp->rack_id,
                                'gudang_type'         => $gp->gudang_type,
                                'transaction_date'    => $txDate,
                                'mutation_type'       => 'outbound',
                                'reference_type'      => 'sales_order',
                                'reference_id'        => $salesOrder->id,
                                'reference_number'    => $salesOrder->id,
                                'qty_in'              => 0,
                                'qty_out'             => $take,
                                'unit_cost'           => $unitCost,
                                'notes'               => ($isInitialDeduction ? 'Penjualan ' : 'Penyesuaian Tambah Penjualan ')
                                    . $salesOrder->id . ($customerLabel !== '' ? ' - ' . $customerLabel : ''),
                            ]);
                        }

                        if ($remaining > 0) {
                            if ($primaryGp) {
                                $primaryGp->update(['qty' => (int) $primaryGp->qty - $remaining]);
                            }

                            $unitCost = (float) $sp->last_purchase_price > 0
                                ? (float) $sp->last_purchase_price
                                : (float) ($primaryGp?->price ?? 0);

                            $resolvedRackId = $primaryGp?->rack_id ?: $preferredRack;
                            if ($resolvedRackId && !Rak::where('rak_kode', $resolvedRackId)->exists()) {
                                $resolvedRackId = $primaryGp?->rack_id && Rak::where('rak_kode', $primaryGp->rack_id)->exists()
                                    ? $primaryGp->rack_id
                                    : null;
                            }

                            StockMutationService::recordMutation([
                                'supplier_product_id' => $sp->id,
                                'gudang_product_id'   => $primaryGp?->id,
                                'rack_id'             => $resolvedRackId,
                                'gudang_type'         => $primaryGp?->gudang_type,
                                'transaction_date'    => $txDate,
                                'mutation_type'       => 'outbound',
                                'reference_type'      => 'sales_order',
                                'reference_id'        => $salesOrder->id,
                                'reference_number'    => $salesOrder->id,
                                'qty_in'              => 0,
                                'qty_out'             => $remaining,
                                'unit_cost'           => $unitCost,
                                'notes'               => ($isInitialDeduction ? 'Penjualan ' : 'Penyesuaian Tambah Penjualan ')
                                    . $salesOrder->id . ($customerLabel !== '' ? ' - ' . $customerLabel : ''),
                            ]);
                        }
                    }
                } else {
                    // $delta < 0 -> restore abs($delta) pcs back to stock
                    $restoreQty = abs($delta);
                    $targetGp = null;

                    foreach ($deductedByKey as $entry) {
                        if ($entry['supplier_product_id'] === $spId && $entry['net'] > 0 && !empty($entry['gudang_product_id'])) {
                            $targetGp = GudangProduct::where('id', $entry['gudang_product_id'])
                                ->lockForUpdate()
                                ->first();
                            if ($targetGp) {
                                break;
                            }
                        }
                    }

                    if (!$targetGp) {
                        $targetGp = GudangProduct::where('supplier_product_id', $spId)
                            ->lockForUpdate()
                            ->first();
                    }

                    if ($targetGp) {
                        $targetGp->update(['qty' => (int) $targetGp->qty + $restoreQty]);
                    }

                    $unitCost = (float) $sp->last_purchase_price > 0
                        ? (float) $sp->last_purchase_price
                        : (float) ($targetGp?->price ?? 0);

                    StockMutationService::recordMutation([
                        'supplier_product_id' => $sp->id,
                        'gudang_product_id'   => $targetGp?->id,
                        'rack_id'             => $targetGp?->rack_id,
                        'gudang_type'         => $targetGp?->gudang_type,
                        'transaction_date'    => now(),
                        'mutation_type'       => 'adjustment',
                        'reference_type'      => 'sales_order_reversal',
                        'reference_id'        => $salesOrder->id,
                        'reference_number'    => $salesOrder->id,
                        'qty_in'              => $restoreQty,
                        'qty_out'             => 0,
                        'unit_cost'           => $unitCost,
                        'notes'               => 'Koreksi Pengurangan Penjualan ' . $salesOrder->id,
                    ]);
                }

                if ($needsRecalc) {
                    StockMutationService::recalculateBalances($spId);
                }

                self::syncProductCatalog($sp);
            }
        });
    }

    /**
     * Reverse all net stock deductions made for a cancelled or deleted Sales Order.
     */
    public static function reverseSalesOrderStock(SalesOrder $salesOrder, ?string $reason = null): void
    {
        DB::transaction(function () use ($salesOrder, $reason) {
            $existingMutations = StockMutation::where('reference_id', $salesOrder->id)
                ->whereIn('reference_type', ['sales_order', 'sales_order_reversal'])
                ->get();

            if ($existingMutations->isEmpty()) {
                return;
            }

            $grouped = [];
            foreach ($existingMutations as $mut) {
                $key = $mut->supplier_product_id . '|' . ($mut->gudang_product_id ?? '');
                if (!isset($grouped[$key])) {
                    $grouped[$key] = [
                        'supplier_product_id' => $mut->supplier_product_id,
                        'gudang_product_id'   => $mut->gudang_product_id,
                        'rack_id'             => $mut->rack_id,
                        'gudang_type'         => $mut->gudang_type,
                        'unit_cost'           => (float) $mut->unit_cost,
                        'net'                 => 0,
                    ];
                }
                $grouped[$key]['net'] += ((int) $mut->qty_out - (int) $mut->qty_in);
            }

            foreach ($grouped as $entry) {
                $restoreQty = (int) $entry['net'];
                if ($restoreQty <= 0) {
                    continue;
                }

                $gp = !empty($entry['gudang_product_id'])
                    ? GudangProduct::where('id', $entry['gudang_product_id'])->lockForUpdate()->first()
                    : GudangProduct::where('supplier_product_id', $entry['supplier_product_id'])->lockForUpdate()->first();

                if ($gp) {
                    $gp->update(['qty' => (int) $gp->qty + $restoreQty]);
                }

                $sp = SupplierProduct::find($entry['supplier_product_id']);
                $unitCost = $entry['unit_cost'] > 0
                    ? $entry['unit_cost']
                    : (float) ($sp?->last_purchase_price ?? $gp?->price ?? 0);

                StockMutationService::recordMutation([
                    'supplier_product_id' => $entry['supplier_product_id'],
                    'gudang_product_id'   => $gp?->id ?? $entry['gudang_product_id'],
                    'rack_id'             => $gp?->rack_id ?? $entry['rack_id'],
                    'gudang_type'         => $gp?->gudang_type ?? $entry['gudang_type'],
                    'transaction_date'    => now(),
                    'mutation_type'       => 'adjustment',
                    'reference_type'      => 'sales_order_reversal',
                    'reference_id'        => $salesOrder->id,
                    'reference_number'    => 'REV-' . $salesOrder->id,
                    'qty_in'              => $restoreQty,
                    'qty_out'             => 0,
                    'unit_cost'           => $unitCost,
                    'notes'               => $reason ?: ('Pembatalan/Penghapusan Penjualan ' . $salesOrder->id),
                ]);

                if ($sp) {
                    self::syncProductCatalog($sp);
                }
            }
        });
    }

    /**
     * Synchronize physical rack stock & Kartu Stok (StockMutation) when a Retur Barang
     * reaches status 'received'. Idempotent via returs.stock_synced flag.
     *
     * Rules:
     * - Retur Penjualan (sales): only items with condition = 'good' add stock to target rack.
     *   Items with condition = 'damaged' are recorded for audit only and do NOT add sellable stock.
     * - Retur Pembelian (purchase): items with a rack_id deduct stock from that rack (validating availability).
     */
    public static function syncReturStock(Retur $retur): void
    {
        DB::transaction(function () use ($retur) {
            $lockedRetur = Retur::with(['items', 'supplier', 'supplierPo.supplier', 'salesOrder', 'customer'])
                ->where('id', $retur->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRetur->stock_synced || $lockedRetur->status !== 'received') {
                return;
            }

            if ($lockedRetur->items->isEmpty()) {
                return;
            }

            $isPurchase = $lockedRetur->is_purchase;
            $partyName = $lockedRetur->party_display_name;
            $txDate = $lockedRetur->received_date
                ? $lockedRetur->received_date->format('Y-m-d') . ' ' . now()->format('H:i:s')
                : now();

            foreach ($lockedRetur->items as $item) {
                $qty = (int) $item->qty;
                if ($qty <= 0) {
                    continue;
                }

                $sp = $item->supplier_product_id ? SupplierProduct::find($item->supplier_product_id) : null;
                if (!$sp) {
                    $sp = self::resolveSupplierProductForSalesItem($item);
                }
                if (!$sp) {
                    continue;
                }

                $rackId = trim((string) ($item->rack_id ?? ''));

                if ($isPurchase) {
                    // Retur Pembelian (ke Supplier): potong stok dari rak asal
                    if ($rackId === '') {
                        if ($item->condition === ReturItem::CONDITION_DAMAGED) {
                            // Barang reject yang belum pernah masuk rak: tidak potong stok rak
                            continue;
                        }
                        throw ValidationException::withMessages([
                            'items' => "Rak asal wajib dipilih untuk barang retur ke supplier ({$item->product_name}).",
                        ]);
                    }

                    $gp = GudangProduct::where('supplier_product_id', $sp->id)
                        ->where('rack_id', $rackId)
                        ->lockForUpdate()
                        ->first();

                    $available = (int) ($gp?->qty ?? 0);
                    if (!$gp || $available < $qty) {
                        throw ValidationException::withMessages([
                            'items' => "Stok {$item->product_name} di rak {$rackId} tidak mencukupi untuk retur ke supplier (tersedia: {$available}, diretur: {$qty}).",
                        ]);
                    }

                    $gp->update(['qty' => $available - $qty]);

                    $unitCost = (float) $item->unit_price > 0
                        ? (float) $item->unit_price
                        : (float) ($sp->last_purchase_price ?: $gp->price ?: 0);

                    StockMutationService::recordMutation([
                        'supplier_product_id' => $sp->id,
                        'gudang_product_id'   => $gp->id,
                        'rack_id'             => $gp->rack_id,
                        'gudang_type'         => $gp->gudang_type,
                        'transaction_date'    => $txDate,
                        'mutation_type'       => 'return',
                        'reference_type'      => 'retur',
                        'reference_id'        => $lockedRetur->id,
                        'reference_number'    => $lockedRetur->id,
                        'qty_in'              => 0,
                        'qty_out'             => $qty,
                        'unit_cost'           => $unitCost,
                        'notes'               => "Retur Pembelian ke Supplier ({$partyName})" . ($item->reason ? " - {$item->reason}" : ''),
                    ]);

                    self::syncProductCatalog($sp);
                } else {
                    // Retur Penjualan (dari Customer): hanya kondisi Baik yang menambah stok rak
                    if ($item->condition === ReturItem::CONDITION_DAMAGED) {
                        continue;
                    }

                    if ($rackId === '') {
                        throw ValidationException::withMessages([
                            'items' => "Rak tujuan wajib dipilih untuk retur penjualan kondisi baik ({$item->product_name}).",
                        ]);
                    }

                    $rack = Rak::where('rak_kode', $rackId)->first();
                    $gudangType = strtoupper($rack->gudang ?? 'JS');

                    $gp = GudangProduct::where('supplier_product_id', $sp->id)
                        ->where('rack_id', $rackId)
                        ->lockForUpdate()
                        ->first();

                    if ($gp) {
                        $gp->update([
                            'qty' => (int) $gp->qty + $qty,
                            'status' => 'stored',
                        ]);
                    } else {
                        $gp = GudangProduct::create([
                            'id' => GudangProduct::generateId($sp->sku ?? null),
                            'supplier_product_id' => $sp->id,
                            'rack_id' => $rackId,
                            'gudang_type' => $gudangType,
                            'qty' => $qty,
                            'price' => (float) ($sp->last_purchase_price ?: $item->unit_price ?: 0),
                            'discount' => 0,
                            'status' => 'stored',
                        ]);
                    }

                    $unitCost = (float) ($sp->last_purchase_price > 0 ? $sp->last_purchase_price : ($item->unit_price ?: $gp->price ?: 0));

                    StockMutationService::recordMutation([
                        'supplier_product_id' => $sp->id,
                        'gudang_product_id'   => $gp->id,
                        'rack_id'             => $rackId,
                        'gudang_type'         => $gp->gudang_type ?? $gudangType,
                        'transaction_date'    => $txDate,
                        'mutation_type'       => 'return',
                        'reference_type'      => 'retur',
                        'reference_id'        => $lockedRetur->id,
                        'reference_number'    => $lockedRetur->id,
                        'qty_in'              => $qty,
                        'qty_out'             => 0,
                        'unit_cost'           => $unitCost,
                        'notes'               => "Retur Penjualan Kondisi Baik ({$partyName})" . ($item->reason ? " - {$item->reason}" : ''),
                    ]);

                    self::syncProductCatalog($sp);
                }
            }

            $lockedRetur->update([
                'stock_synced' => true,
                'received_date' => $lockedRetur->received_date ?: now()->toDateString(),
            ]);
        });
    }

    /**
     * Reverse any previously synced stock mutations when a received Retur is cancelled,
     * reverted to pending, or deleted.
     */
    public static function reverseReturStock(Retur $retur, ?string $reason = null): void
    {
        DB::transaction(function () use ($retur, $reason) {
            $lockedRetur = Retur::where('id', $retur->id)->lockForUpdate()->firstOrFail();

            if (!$lockedRetur->stock_synced) {
                return;
            }

            $mutations = StockMutation::whereIn('reference_type', ['retur', 'retur_reversal'])
                ->where('reference_id', $lockedRetur->id)
                ->orderBy('id')
                ->get();

            $grouped = [];
            foreach ($mutations as $mut) {
                $key = $mut->supplier_product_id . '|' . ($mut->gudang_product_id ?: '') . '|' . ($mut->rack_id ?: '');
                if (!isset($grouped[$key])) {
                    $grouped[$key] = [
                        'supplier_product_id' => $mut->supplier_product_id,
                        'gudang_product_id'   => $mut->gudang_product_id,
                        'rack_id'             => $mut->rack_id,
                        'gudang_type'         => $mut->gudang_type,
                        'unit_cost'           => (float) $mut->unit_cost,
                        'net_in'              => 0, // positive = stock was added, negative = stock was deducted
                    ];
                }
                $grouped[$key]['net_in'] += ((int) $mut->qty_in - (int) $mut->qty_out);
            }

            foreach ($grouped as $entry) {
                $netIn = (int) $entry['net_in'];
                if ($netIn === 0) {
                    continue;
                }

                $gp = !empty($entry['gudang_product_id'])
                    ? GudangProduct::where('id', $entry['gudang_product_id'])->lockForUpdate()->first()
                    : GudangProduct::where('supplier_product_id', $entry['supplier_product_id'])
                        ->when(!empty($entry['rack_id']), fn ($q) => $q->where('rack_id', $entry['rack_id']))
                        ->lockForUpdate()
                        ->first();

                if ($gp) {
                    // Reverse: if netIn > 0 (was added), subtract; if netIn < 0 (was deducted), add back
                    $gp->update(['qty' => (int) $gp->qty - $netIn]);
                }

                $sp = SupplierProduct::find($entry['supplier_product_id']);
                $unitCost = $entry['unit_cost'] > 0
                    ? $entry['unit_cost']
                    : (float) ($sp?->last_purchase_price ?? $gp?->price ?? 0);

                StockMutationService::recordMutation([
                    'supplier_product_id' => $entry['supplier_product_id'],
                    'gudang_product_id'   => $gp?->id ?? $entry['gudang_product_id'],
                    'rack_id'             => $gp?->rack_id ?? $entry['rack_id'],
                    'gudang_type'         => $gp?->gudang_type ?? $entry['gudang_type'],
                    'transaction_date'    => now(),
                    'mutation_type'       => 'adjustment',
                    'reference_type'      => 'retur_reversal',
                    'reference_id'        => $lockedRetur->id,
                    'reference_number'    => 'REV-' . $lockedRetur->id,
                    'qty_in'              => $netIn < 0 ? abs($netIn) : 0,
                    'qty_out'             => $netIn > 0 ? $netIn : 0,
                    'unit_cost'           => $unitCost,
                    'notes'               => $reason ?: ('Pembatalan/Penghapusan Retur ' . $lockedRetur->id),
                ]);

                if ($sp) {
                    self::syncProductCatalog($sp);
                }
            }

            $lockedRetur->update(['stock_synced' => false]);
        });
    }
}
