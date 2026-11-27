<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_qr_login_tokens', function (Blueprint $table): void {
            $table->char('token_hash', 64)->primary();
            $table->unsignedBigInteger('tenant_id');
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('tenant_id', 'tenant_qr_login_tokens_tenant_fk')
                ->references('id')
                ->on('tenants')
                ->cascadeOnDelete();
            $table->index(['tenant_id', 'expires_at'], 'tenant_qr_login_tokens_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_qr_login_tokens');
    }
};
