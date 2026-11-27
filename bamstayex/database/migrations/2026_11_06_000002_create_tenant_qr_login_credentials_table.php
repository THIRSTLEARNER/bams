<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_qr_login_credentials', function (Blueprint $table): void {
            $table->char('token_hash', 64)->primary();
            $table->unsignedBigInteger('tenant_id')->unique('tenant_qr_login_credentials_tenant_unique');
            $table->text('token_encrypted');
            $table->timestamps();

            $table->foreign('tenant_id', 'tenant_qr_login_credentials_tenant_fk')
                ->references('id')
                ->on('tenants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_qr_login_credentials');
    }
};
