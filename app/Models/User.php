<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\Journalise;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'actif', 'doit_changer_mot_de_passe'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Journalise, Notifiable;

    public const ROLES = ['super_admin', 'comite', 'service_numerique', 'scolarite', 'controle_recus', 'chef_de_service', 'etudiant', 'personnel'];

    /** Rôles qui ouvrent le panneau d'administration (chaque écran filtre ensuite par rôle). */
    public const ROLES_PANNEAU = ['super_admin', 'service_numerique', 'scolarite', 'comite', 'chef_de_service', 'controle_recus'];

    /** Rôles « administrateur » : accès identique, sur tout le panneau (décision de Chadrack : le Service Numérique a le contrôle sur tout). */
    public const ROLES_ADMINISTRATEUR = ['super_admin', 'service_numerique'];

    /**
     * Super administrateur OU Service Numérique. Point UNIQUE de décision pour « droits d'administrateur » :
     * ne jamais tester hasRole('super_admin') directement dans l'application.
     */
    public function estAdministrateur(): bool
    {
        return $this->hasAnyRole(self::ROLES_ADMINISTRATEUR);
    }

    /** Administrateur, ou l'un des rôles donnés (ex. le service de contrôle des reçus). */
    public function aUnRoleOuAdmin(string ...$roles): bool
    {
        return $this->estAdministrateur() || $this->hasAnyRole($roles);
    }

    /** Journal des modifications, sans jamais écrire les empreintes de mot de passe ni le jeton de session. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logExcept(['password', 'remember_token'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /** Tableau de bord du Comité (M5) et ses exports : comité et administrateurs (super administrateur, Service Numérique). */
    public function peutVoirLeTableauDeBord(): bool
    {
        return $this->actif && $this->aUnRoleOuAdmin('comite');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->actif && $this->hasAnyRole(self::ROLES_PANNEAU);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'actif' => 'boolean',
            'doit_changer_mot_de_passe' => 'boolean',
        ];
    }
}
