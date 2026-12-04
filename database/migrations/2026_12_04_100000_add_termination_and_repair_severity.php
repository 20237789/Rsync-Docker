<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('terminated_by', 20)->nullable();
            $table->text('termination_reason')->nullable();
            $table->timestamp('terminated_at')->nullable();
        });
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->string('severity', 20)->default('Medium')->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->dropColumn('severity');
        });
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['terminated_by', 'termination_reason', 'terminated_at']);
        });
    }
};
