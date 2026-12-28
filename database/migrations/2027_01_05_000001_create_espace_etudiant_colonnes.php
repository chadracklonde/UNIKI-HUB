<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mot de passe temporaire : l'étudiant doit en choisir un à sa première connexion.
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('doit_changer_mot_de_passe')->default(false)->after('actif');
        });

        // Reçu déposé par l'étudiant (M4) : ce qu'il déclare + empreinte du fichier pour détecter le double envoi.
        Schema::table('recus', function (Blueprint $table) {
            $table->decimal('montant_declare', 12, 2)->nullable()->after('reference');
            $table->string('devise_declaree', 3)->nullable()->after('montant_declare');
            $table->date('date_recu')->nullable()->after('devise_declaree');
            $table->foreignId('tranche_id')->nullable()->after('date_recu')->constrained('tranches')->restrictOnDelete();
            $table->foreignId('frais_connexe_id')->nullable()->after('tranche_id')->constrained('frais_connexes')->restrictOnDelete();
            $table->string('empreinte', 64)->nullable()->after('fichier')->index(); // sha256 du fichier déposé
        });
    }

    public function down(): void
    {
        Schema::table('recus', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tranche_id');
            $table->dropConstrainedForeignId('frais_connexe_id');
            $table->dropColumn(['montant_declare', 'devise_declaree', 'date_recu', 'empreinte']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('doit_changer_mot_de_passe'));
    }
};
