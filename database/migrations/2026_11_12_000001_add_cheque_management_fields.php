<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_with_cheque', function (Blueprint $table) {
            $table->date('due_date')->nullable()->after('cheque_no');
            $table->string('status', 32)->default('pending')->after('due_date');
            $table->unsignedInteger('assigned_to')->nullable()->after('status');
            $table->dateTime('cleared_at')->nullable()->after('assigned_to');
            $table->text('bounce_reason')->nullable()->after('cleared_at');
            $table->decimal('original_amount', 20, 4)->nullable()->after('bounce_reason');
            $table->index(['status', 'due_date']);
            $table->index('assigned_to');
        });

        Schema::create('cheque_status_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('payment_with_cheque_id');
            $table->string('from_status', 32);
            $table->string('to_status', 32);
            $table->text('note')->nullable();
            $table->text('bounce_reason')->nullable();
            $table->unsignedInteger('user_id');
            $table->timestamps();
            $table->index(['payment_with_cheque_id', 'created_at']);
            $table->foreign('payment_with_cheque_id')->references('id')->on('payment_with_cheque')->cascadeOnDelete();
        });

        Schema::table('pending_collections', function (Blueprint $table) {
            $table->date('cheque_due_date')->nullable()->after('tender_reference');
        });

        DB::table('payments')->leftJoin('payment_with_cheque', 'payment_with_cheque.payment_id', '=', 'payments.id')
            ->where('payments.paying_method', 'Cheque')->whereNull('payment_with_cheque.id')
            ->whereNull('payments.return_id')->whereNull('payments.purchase_return_id')
            ->where(function ($query) {
                $query->whereNotNull('payments.sale_id')->orWhereNotNull('payments.purchase_id');
            })->select('payments.id')->orderBy('payments.id')->chunkById(500, function ($payments) {
                $now = now();
                DB::table('payment_with_cheque')->insert($payments->map(fn ($payment) => [
                    'payment_id' => $payment->id, 'cheque_no' => '', 'status' => 'pending',
                    'created_at' => $now, 'updated_at' => $now,
                ])->all());
            }, 'payments.id', 'id');
    }

    public function down(): void
    {
        Schema::table('pending_collections', function (Blueprint $table) {
            $table->dropColumn('cheque_due_date');
        });
        Schema::dropIfExists('cheque_status_histories');
        Schema::table('payment_with_cheque', function (Blueprint $table) {
            $table->dropIndex(['status', 'due_date']);
            $table->dropIndex(['assigned_to']);
            $table->dropColumn(['due_date', 'status', 'assigned_to', 'cleared_at', 'bounce_reason', 'original_amount']);
        });
    }
};
