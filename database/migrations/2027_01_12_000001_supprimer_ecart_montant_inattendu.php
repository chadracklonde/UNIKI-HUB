<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Décision de Chadrack : le montant n'est plus une cause d'écart. Les paiements déjà marqués « montant inattendu »
 * redeviennent « rapprochés » quand l'étudiant est identifié (le taux de change et l'inscription avaient déjà été
 * vérifiés avant ce contrôle). Sans étudiant (cas qui ne devrait pas exister), ils restent en écart « paiement sans étudiant ».
 * Chaque paiement modifié reçoit une ligne dans le journal des actions.
 */
return new class extends Migration
{
    public function up(): void
    {
        $maintenant = now();

        DB::table('paiements')->where('type_ecart', 'montant_inattendu')->chunkById(200, fn ($lot) => $lot->each(function ($p) use ($maintenant) {
            $identifie = $p->etudiant_id !== null && $p->annee_academique_id !== null;
            $apres = $identifie
                ? ['statut_rapprochement' => 'rapproche', 'type_ecart' => null, 'motif_ecart' => null]
                : ['statut_rapprochement' => 'ecart', 'type_ecart' => 'sans_etudiant', 'motif_ecart' => 'Étudiant ou année non identifié (ancien écart « montant inattendu » supprimé).'];

            DB::table('paiements')->where('id', $p->id)->update($apres + ['updated_at' => $maintenant]);

            if (DB::getSchemaBuilder()->hasTable('activity_log')) {
                DB::table('activity_log')->insert([
                    'log_name' => 'default',
                    'description' => 'updated',
                    'subject_type' => 'App\\Models\\Paiement',
                    'subject_id' => $p->id,
                    'event' => 'updated',
                    'properties' => json_encode([
                        'attributes' => $apres,
                        'old' => ['statut_rapprochement' => $p->statut_rapprochement, 'type_ecart' => $p->type_ecart, 'motif_ecart' => $p->motif_ecart],
                        'raison' => 'Suppression de l\'écart « montant inattendu » (décision de Chadrack).',
                    ], JSON_UNESCAPED_UNICODE),
                    'created_at' => $maintenant,
                    'updated_at' => $maintenant,
                ]);
            }
        }));
    }

    public function down(): void
    {
        // Irréversible : on ne sait plus quels paiements étaient marqués « montant inattendu » (et ce type n'existe plus).
    }
};
