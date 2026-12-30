<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('note_deposits', function (Blueprint $table): void {
            $table->string('note_id')->primary();
            $table->unsignedBigInteger('amount_rupiah');
        });
        Schema::create('service_cancellations', function (Blueprint $table): void {
            $table->string('work_item_id')->primary();
            $table->string('note_id')->index();
            $table->date('cancelled_on');
            $table->unsignedBigInteger('retained_rupiah');
            $table->unsignedBigInteger('waived_rupiah');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_cancellations');
        Schema::dropIfExists('note_deposits');
    }
};
