<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_submissions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->unsignedBigInteger('tenant_id');
            $table->date('billing_month');
            $table->decimal('amount', 10, 2);
            $table->enum('payment_method', ['Cash', 'GCash']);
            $table->string('reference_number', 100)->nullable();
            $table->date('payment_date');
            $table->enum('status', ['pending', 'accepted', 'declined'])->default('pending');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                ['payment_method', 'reference_number'],
                'payment_submissions_reference_unique'
            );
            $table->foreign('tenant_id', 'payment_submissions_tenant_fk')
                ->references('id')
                ->on('tenants');
            $table->foreign('reviewed_by', 'payment_submissions_reviewer_fk')
                ->references('id')
                ->on('admin_users');
            $table->index(
                ['tenant_id', 'status', 'created_at'],
                'payment_submissions_tenant_status_idx'
            );
            $table->index(
                ['status', 'created_at'],
                'payment_submissions_review_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_submissions');
    }
};
