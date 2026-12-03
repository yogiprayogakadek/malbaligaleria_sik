<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deposit_invoice_settings', function (Blueprint $table): void {
            $table->string('numbering_mode', 12)->default('default');
            $table->string('number_pattern', 100)->nullable();
            $table->unsignedTinyInteger('sequence_padding')->default(4);
        });
    }

    public function down(): void
    {
        Schema::table('deposit_invoice_settings', function (Blueprint $table): void {
            $table->dropColumn(['numbering_mode', 'number_pattern', 'sequence_padding']);
        });
    }
};
