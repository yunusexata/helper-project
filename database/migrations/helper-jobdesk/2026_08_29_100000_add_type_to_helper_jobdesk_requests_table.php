<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('helper_jobdesk_requests', function (Blueprint $table): void {
            $table->string('type')->nullable()->after('work_date');
            $table->index('type', 'helper_jobdesk_requests_type_idx');
        });

        Schema::table('_history_helper_jobdesk_requests', function (Blueprint $table): void {
            $table->string('type')->nullable()->after('work_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('helper_jobdesk_requests', function (Blueprint $table): void {
            $table->dropIndex('helper_jobdesk_requests_type_idx');
            $table->dropColumn('type');
        });

        Schema::table('_history_helper_jobdesk_requests', function (Blueprint $table): void {
            $table->dropColumn('type');
        });
    }
};
