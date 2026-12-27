<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devises', function (Blueprint $table) {
            $table->id();
            $table->string('code', 3)->unique();
            $table->string('nom');
            $table->string('symbole', 5)->nullable();
            $table->boolean('reference')->default(false);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('taux_change', function (Blueprint $table) {
            $table->id();
            $table->string('devise_source', 3);
            $table->string('devise_cible', 3);
            $table->decimal('taux', 14, 4);
            $table->date('date_debut');
            $table->date('date_fin')->nullable();
            $table->timestamps();
        });

        // Frais d'une année pour un auditoire (le montant se fixe par auditoire).
        Schema::create('frais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_academique_id')->constrained('annees_academiques')->restrictOnDelete();
            $table->foreignId('auditoire_id')->constrained('auditoires')->restrictOnDelete();
            $table->string('libelle');
            $table->decimal('montant_total', 12, 2);
            $table->string('devise', 3)->default('USD');
            $table->timestamps();
            $table->unique(['annee_academique_id', 'auditoire_id', 'libelle']);
        });

        Schema::create('tranches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('frais_id')->constrained('frais')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->string('libelle')->nullable();
            $table->decimal('montant', 12, 2);
            $table->date('date_limite')->nullable();
            $table->timestamps();
            $table->unique(['frais_id', 'numero']);
        });

        Schema::create('frais_connexes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_academique_id')->constrained('annees_academiques')->restrictOnDelete();
            $table->foreignId('faculte_id')->nullable()->constrained('facultes')->restrictOnDelete();
            $table->foreignId('auditoire_id')->nullable()->constrained('auditoires')->restrictOnDelete();
            $table->string('libelle');
            $table->decimal('montant', 12, 2);
            $table->string('devise', 3)->default('USD');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['frais_connexes', 'tranches', 'frais', 'taux_change', 'devises'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
