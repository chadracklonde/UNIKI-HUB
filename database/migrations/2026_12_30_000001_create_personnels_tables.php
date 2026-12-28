<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Statuts du personnel : valeurs définies par le super administrateur (aucune valeur en dur).
        Schema::create('statuts_personnel', function (Blueprint $table) {
            $table->id();
            $table->string('libelle')->unique();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('personnels', function (Blueprint $table) {
            $table->id();
            $table->string('matricule')->unique();
            $table->string('nom');
            $table->string('postnom')->nullable();
            $table->string('prenom')->nullable();
            $table->string('sexe', 1); // M | F
            $table->date('date_naissance')->nullable();
            $table->string('telephone')->nullable();
            $table->string('email')->nullable();
            $table->foreignId('categorie_personnel_id')->constrained('categories_personnel')->restrictOnDelete();
            $table->string('grade')->nullable();
            $table->string('fonction')->nullable();
            $table->foreignId('statut_personnel_id')->nullable()->constrained('statuts_personnel')->restrictOnDelete();
            $table->date('date_entree')->nullable();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->foreignId('faculte_id')->nullable()->constrained('facultes')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete(); // compte lié (chef de service, espace personnel)
            $table->softDeletes(); // archivage
            $table->timestamps();
            $table->index(['nom', 'postnom', 'prenom']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personnels');
        Schema::dropIfExists('statuts_personnel');
    }
};
