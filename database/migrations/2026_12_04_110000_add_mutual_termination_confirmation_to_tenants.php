<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->timestamp('tenant_termination_confirmed_at')->nullable();
            $table->timestamp('landlord_termination_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'tenant_termination_confirmed_at',
                'landlord_termination_confirmed_at',
            ]);
        });
    }
};
