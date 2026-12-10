<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sales_orders', 'created_by')) {
            Schema::table('sales_orders', function (Blueprint $table) {
                $table->string('created_by')->nullable()->index()->after('customer_id');
            });
        }

        // Backfill existing sales_orders.created_by from activity_logs (if available)
        if (Schema::hasTable('activity_logs')) {
            $logs = DB::table('activity_logs')
                ->where('action', 'create')
                ->where(function ($q) {
                    $q->where('module', 'sales_order')
                        ->orWhere('subject_type', 'App\\Models\\SalesOrder');
                })
                ->whereNotNull('user_id')
                ->whereNotNull('subject_id')
                ->orderBy('created_at')
                ->get(['subject_id', 'user_id']);

            $creatorBySoId = [];
            foreach ($logs as $log) {
                if (!isset($creatorBySoId[$log->subject_id])) {
                    $creatorBySoId[$log->subject_id] = $log->user_id;
                }
            }

            foreach ($creatorBySoId as $soId => $userId) {
                DB::table('sales_orders')
                    ->where('id', $soId)
                    ->whereNull('created_by')
                    ->update(['created_by' => $userId]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sales_orders', 'created_by')) {
            Schema::table('sales_orders', function (Blueprint $table) {
                $table->dropIndex(['created_by']);
                $table->dropColumn('created_by');
            });
        }
    }
};
