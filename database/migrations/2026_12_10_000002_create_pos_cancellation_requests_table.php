<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_cancellation_requests', function (Blueprint $table) {
            $table->id();
            // Unique: one request per transaction, also when two are sent at the same moment.
            $table->foreignId('transaction_id')->unique()->constrained('transactions')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users');
            $table->string('reason', 255);
            $table->string('refund_method', 20);
            $table->string('status', 20)->default('pending')->index(); // pending, approved, rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            // The shift whose cash drawer paid the refund. The shift of the sale is already counted.
            $table->foreignId('refund_shift_id')->nullable()->index()->constrained('shifts')->nullOnDelete();
            $table->auditColumns();

            $table->index(['requested_by', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_cancellation_requests');
    }
};
