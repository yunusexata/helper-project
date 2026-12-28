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
        Schema::create('helper_jobdesk_requests', function (Blueprint $table) {
            $this->scheme($table, false);
        });

        Schema::create('_history_helper_jobdesk_requests', function (Blueprint $table) {
            $this->scheme($table, true);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('helper_jobdesk_requests');
        Schema::dropIfExists('_history_helper_jobdesk_requests');
    }

    private function scheme(Blueprint $table, bool $isHistory = false): void
    {
        $table->id();

        if ($isHistory) {
            $table->bigInteger('obj_id')->unsigned();
        } else {
            $table->index('day', 'helper_jobdesk_requests_day_idx');
            $table->index(['employee_whitelists_id', 'work_date'], 'helper_jobdesk_requests_owner_date_idx');
        }

        $table->string('day');
        $table->date('work_date')->nullable();
        $table->text('activity_name');
        $table->text('note')->nullable();
        $table->unsignedBigInteger('employee_whitelists_id')->nullable();
        $table->string('employee_whitelists_name')->nullable();

        $table->bigInteger('created_by')->unsigned()->nullable();
        $table->bigInteger('updated_by')->unsigned()->nullable();
        $table->bigInteger('deleted_by')->unsigned()->nullable()->default(null);
        $table->softDeletes();
        $table->timestamps();
    }
};
