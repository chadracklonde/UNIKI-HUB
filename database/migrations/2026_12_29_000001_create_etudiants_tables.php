<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('etudiants', function (Blueprint $table) {
            $table->id();
            $table->string('matricule')->unique();
            $table->string('nom');
            $table->string('postnom')->nullable();
            $table->string('prenom')->nullable();
            $table->string('sexe', 1); // M | F
            $table->date('date_naissance')->nullable();
            $table->string('lieu_naissance')->nullable();
            $table->string('province_origine')->nullable();
            $table->string('telephone')->nullable();
            $table->string('email')->nullable();
            $table->string('photo')->nullable();
            $table->string('statut')->default('inscrit'); // inscrit | non_reinscrit | abandon | diplome
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // compte de l'espace étudiant (M4)
            $table->softDeletes(); // archivage
            $table->timestamps();
            $table->index(['nom', 'postnom', 'prenom']);
        });

        // Une inscription par étudiant et par année : c'est l'historique du parcours.
        Schema::create('inscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etudiant_id')->constrained('etudiants')->cascadeOnDelete();
            $table->foreignId('annee_academique_id')->constrained('annees_academiques')->restrictOnDelete();
            $table->foreignId('auditoire_id')->constrained('auditoires')->restrictOnDelete();
            $table->string('statut')->default('inscrit');
            $table->date('date_inscription')->nullable();
            $table->timestamps();
            $table->unique(['etudiant_id', 'annee_academique_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inscriptions');
        Schema::dropIfExists('etudiants');
    }
};
