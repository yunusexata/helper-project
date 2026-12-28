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
        Schema::create('helper_jobdesk_routines', function (Blueprint $table) {
            $this->scheme($table, false);
        });

        Schema::create('_history_helper_jobdesk_routines', function (Blueprint $table) {
            $this->scheme($table, true);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('helper_jobdesk_routines');
        Schema::dropIfExists('_history_helper_jobdesk_routines');
    }

    private function scheme(Blueprint $table, bool $isHistory = false): void
    {
        $table->id();

        if ($isHistory) {
            $table->bigInteger('obj_id')->unsigned();
        } else {
            $table->index(['helper_jobdesk_routine_group_id', 'sort_order'], 'helper_jdr_group_sort_order_idx');
            $table->index(['employee_whitelists_id', 'day'], 'helper_jdr_owner_day_idx');
        }

        $table->unsignedBigInteger('helper_jobdesk_routine_group_id');
        $table->unsignedBigInteger('employee_whitelists_id');
        $table->string('day');
        $table->string('activity_name');
        $table->text('note')->nullable();
        $table->integer('sort_order')->default(1);

        $table->bigInteger('created_by')->unsigned()->nullable();
        $table->bigInteger('updated_by')->unsigned()->nullable();
        $table->bigInteger('deleted_by')->unsigned()->nullable()->default(null);
        $table->softDeletes();
        $table->timestamps();
    }
};
