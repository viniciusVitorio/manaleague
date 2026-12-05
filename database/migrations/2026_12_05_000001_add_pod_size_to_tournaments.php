<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pods Commander: quantos jogadores no maximo por mesa (3 a 6; antes era fixo em 4). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournaments', fn (Blueprint $table) => $table->unsignedTinyInteger('pod_size')->default(4)->after('round_limit'));
    }

    public function down(): void
    {
        Schema::table('tournaments', fn (Blueprint $table) => $table->dropColumn('pod_size'));
    }
};
