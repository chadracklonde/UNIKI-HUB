<?php

namespace App\Filament\Resources\Etudiants\Pages;

use App\Filament\Resources\Etudiants\Actions\CompteEtudiantAction;
use App\Filament\Resources\Etudiants\EtudiantResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class EditEtudiant extends EditRecord
{
    protected static string $resource = EtudiantResource::class;

    /**
     * Mot de passe temporaire d'un compte étudiant qui vient d'être créé ou réinitialisé : il n'existe que dans l'état de
     * cette page, jamais en base, en cache ni dans le journal. Un rechargement de la page, ou « Masquer », l'efface.
     */
    public ?string $motDePasseTemporaire = null;

    protected function getHeaderActions(): array
    {
        return [
            CompteEtudiantAction::make(),
            Action::make('masquerMotDePasse')
                ->label('Masquer le mot de passe')
                ->color('gray')
                ->visible(fn () => $this->motDePasseTemporaire !== null)
                ->action(fn () => $this->motDePasseTemporaire = null),
        ];
    }

    public function getSubheading(): string|Htmlable|null
    {
        if ($this->motDePasseTemporaire === null) {
            return null;
        }

        return new HtmlString(
            'Identifiant : <strong>'.e($this->getRecord()->matricule).'</strong> — mot de passe temporaire : <strong><code>'.e($this->motDePasseTemporaire).'</code></strong>.'
            .' <strong>Notez-le maintenant</strong> : il ne sera plus affiché. Il est à remettre à l\'étudiant en main propre ; il devra le changer à sa première connexion.'
        );
    }
}
