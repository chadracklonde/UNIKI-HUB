<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imports_banque', function (Blueprint $table) {
            $table->id();
            $table->string('fichier'); // nom d'origine seulement : le fichier lui-même est supprimé après traitement
            $table->foreignId('importe_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('importe_le')->nullable();
            $table->unsignedInteger('lignes_total')->default(0);
            $table->unsignedInteger('lignes_rapprochees')->default(0);
            $table->unsignedInteger('lignes_en_ecart')->default(0);
            $table->unsignedInteger('lignes_doublons')->default(0);
            $table->unsignedInteger('lignes_erreurs')->default(0);
            $table->text('rapport')->nullable(); // une ligne par doublon ou erreur
            $table->timestamps();
        });

        // Un paiement peut exister sans étudiant identifié (écart « paiement sans étudiant »).
        Schema::create('paiements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etudiant_id')->nullable()->constrained('etudiants')->restrictOnDelete();
            $table->foreignId('annee_academique_id')->nullable()->constrained('annees_academiques')->restrictOnDelete();
            $table->foreignId('frais_id')->nullable()->constrained('frais')->restrictOnDelete();
            $table->foreignId('tranche_id')->nullable()->constrained('tranches')->restrictOnDelete();
            $table->foreignId('frais_connexe_id')->nullable()->constrained('frais_connexes')->restrictOnDelete();
            $table->decimal('montant', 12, 2);
            $table->string('devise', 3);
            $table->date('date_paiement');
            $table->string('reference_banque')->nullable()->unique(); // jamais écrasée : sert à détecter les doublons
            $table->string('reference_origine')->nullable(); // matricule ou référence de reçu tels que reçus de la banque
            $table->string('source', 20)->default('saisie'); // import_banque | saisie
            $table->string('statut_rapprochement', 20)->default('non_rapproche'); // rapproche | non_rapproche | ecart
            $table->string('type_ecart', 30)->nullable(); // sans_etudiant | sans_inscription | taux_manquant | montant_inattendu
            $table->text('motif_ecart')->nullable();
            $table->foreignId('imports_banque_id')->nullable()->constrained('imports_banque')->restrictOnDelete();
            $table->foreignId('rapproche_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('rapproche_le')->nullable();
            $table->timestamp('annule_le')->nullable(); // annulation : jamais de suppression
            $table->text('motif_annulation')->nullable();
            $table->timestamps();
            $table->index(['etudiant_id', 'annee_academique_id']);
            $table->index('statut_rapprochement');
        });

        Schema::create('recus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paiement_id')->nullable()->constrained('paiements')->restrictOnDelete();
            $table->foreignId('etudiant_id')->constrained('etudiants')->restrictOnDelete();
            $table->string('reference')->nullable(); // numéro inscrit sur le reçu
            $table->string('fichier')->nullable(); // chemin sur le disque privé (jamais public)
            $table->string('statut', 20)->default('en_attente'); // en_attente | valide | rejete
            $table->text('motif_rejet')->nullable();
            $table->foreignId('valide_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('valide_le')->nullable();
            $table->timestamps();
            $table->index('reference');
        });
    }

    public function down(): void
    {
        foreach (['recus', 'paiements', 'imports_banque'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
