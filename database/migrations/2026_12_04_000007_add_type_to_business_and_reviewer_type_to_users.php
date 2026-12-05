<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tipo do empreendimento e tipo do avaliador (ticket #7).
     * Colunas string curtas, compatíveis com MySQL 5.6.
     */
    public function up(): void
    {
        Schema::table('business', function (Blueprint $table) {
            $table->string('type', 50)->nullable();
            $table->index('type', 'business_type_index');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('reviewer_type', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('business', function (Blueprint $table) {
            $table->dropIndex('business_type_index');
            $table->dropColumn('type');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('reviewer_type');
        });
    }
};
