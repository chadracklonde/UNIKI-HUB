<?php

namespace App\Filament\Resources\Etudiants\Actions;

use App\Models\Etudiant;
use App\Services\CompteEtudiant;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/** Créer ou réinitialiser le compte de l'espace étudiant (scolarité, super administrateur, Service Numérique). Le mot de passe n'est montré qu'une fois. */
class CompteEtudiantAction
{
    public static function make(): Action
    {
        return Action::make('compteEtudiant')
            ->label(fn (Etudiant $record) => $record->user_id ? "Réinitialiser le mot de passe de l'étudiant" : "Créer le compte de l'étudiant")
            ->icon(Heroicon::OutlinedKey)
            ->color('warning')
            ->visible(fn () => CompteEtudiant::peutGerer(auth()->user()))
            ->requiresConfirmation()
            ->modalHeading(fn (Etudiant $record) => $record->user_id ? 'Réinitialiser le mot de passe ?' : 'Créer le compte ?')
            ->modalDescription("Un mot de passe temporaire aléatoire sera généré et affiché une seule fois : notez-le et transmettez-le à l'étudiant en main propre. Il devra le changer à sa première connexion. L'action est journalisée.")
            ->modalSubmitActionLabel('Générer le mot de passe temporaire')
            ->action(function (Etudiant $record, $livewire) {
                try {
                    $r = app(CompteEtudiant::class)->creerOuReinitialiser($record, auth()->user());
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                // Affiché dans la page seulement (état Livewire) : ni session, ni cache, ni base de données.
                $livewire->motDePasseTemporaire = $r['mot_de_passe'];
                Notification::make()
                    ->title($r['cree'] ? 'Compte créé' : 'Mot de passe réinitialisé')
                    ->body('Le mot de passe temporaire est affiché en haut de la page, une seule fois.')
                    ->success()
                    ->send();
            });
    }
}
