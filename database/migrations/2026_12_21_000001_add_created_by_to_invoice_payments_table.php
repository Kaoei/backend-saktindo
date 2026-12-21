<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('invoice_payments')) {
            return;
        }

        if (!Schema::hasColumn('invoice_payments', 'created_by')) {
            Schema::table('invoice_payments', function (Blueprint $table) {
                $table->string('created_by', 50)->nullable()->index()->after('notes');
            });
        }

        // Backfill historical invoice_payments.created_by from activity_logs when available
        if (Schema::hasTable('activity_logs')) {
            // 1. Direct logs on InvoicePayment subject
            $directLogs = DB::table('activity_logs')
                ->where(function ($q) {
                    $q->where('module', 'invoice_payment')
                      ->orWhere('subject_type', 'App\\Models\\InvoicePayment');
                })
                ->whereNotNull('user_id')
                ->whereNotNull('subject_id')
                ->orderBy('created_at')
                ->get(['subject_id', 'user_id']);

            foreach ($directLogs as $log) {
                DB::table('invoice_payments')
                    ->where('id', $log->subject_id)
                    ->whereNull('created_by')
                    ->update(['created_by' => (string) $log->user_id]);
            }

            // 2. Finance payment / batch payment logs carrying properties->payment_number
            $paymentLogs = DB::table('activity_logs')
                ->whereIn('action', ['payment', 'payment_batch'])
                ->whereNotNull('user_id')
                ->whereNotNull('properties')
                ->orderBy('created_at')
                ->get(['user_id', 'properties']);

            foreach ($paymentLogs as $log) {
                $props = is_string($log->properties) ? json_decode($log->properties, true) : (array) $log->properties;
                $payNum = is_array($props) ? trim((string) ($props['payment_number'] ?? '')) : '';
                if ($payNum !== '') {
                    DB::table('invoice_payments')
                        ->where('payment_number', $payNum)
                        ->whereNull('created_by')
                        ->update(['created_by' => (string) $log->user_id]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('invoice_payments') && Schema::hasColumn('invoice_payments', 'created_by')) {
            Schema::table('invoice_payments', function (Blueprint $table) {
                $table->dropIndex(['created_by']);
                $table->dropColumn('created_by');
            });
        }
    }
};
