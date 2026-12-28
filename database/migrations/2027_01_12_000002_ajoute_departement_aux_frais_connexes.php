<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Frais connexes rattachés à la faculté ET au département (vide = tous les départements).
        Schema::table('frais_connexes', function (Blueprint $table) {
            $table->foreignId('departement_id')->nullable()->after('faculte_id')->constrained('departements')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('frais_connexes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('departement_id');
        });
    }
};
