<?php

namespace App\Services;

use App\Models\Etudiant;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Création et réinitialisation du compte de l'espace étudiant (F4.1), par l'administration.
 *
 * Jamais de création en masse ni de mot de passe prévisible : chaque appel traite UN étudiant et génère un mot de
 * passe temporaire aléatoire, rendu à l'appelant une seule fois (rien n'est conservé en clair, ni en base ni dans
 * le journal). L'étudiant doit le remplacer à sa première connexion (users.doit_changer_mot_de_passe).
 */
class CompteEtudiant
{
    /** Sans caractères ambigus (0/O, 1/l/I) : le mot de passe est souvent lu à voix haute ou recopié sur téléphone. */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const LONGUEUR = 10;

    /** Qui peut créer ou réinitialiser un compte étudiant : scolarité, super administrateur, Service Numérique. */
    public static function peutGerer(?User $user): bool
    {
        return $user !== null && $user->actif && $user->aUnRoleOuAdmin('scolarite');
    }

    /**
     * Crée le compte (s'il n'existe pas) ou remplace son mot de passe.
     *
     * @return array{mot_de_passe: string, cree: bool} le mot de passe temporaire, à afficher une seule fois
     */
    public function creerOuReinitialiser(Etudiant $etudiant, ?User $par = null, string $canal = 'administration'): array
    {
        if ($par !== null && ! self::peutGerer($par)) {
            throw new DomainException('Action réservée à la scolarité et aux administrateurs.');
        }
        if ($etudiant->trashed()) {
            throw new DomainException('Cette fiche est archivée : restaurez-la avant de créer un compte.');
        }

        $motDePasse = self::genererMotDePasse();

        $cree = DB::transaction(function () use ($etudiant, $motDePasse) {
            $user = $etudiant->user_id ? User::find($etudiant->user_id) : null;
            if ($user && $user->getRoleNames()->diff(['etudiant'])->isNotEmpty()) {
                throw new DomainException("Le compte lié à cette fiche porte d'autres rôles : il ne se réinitialise pas ici (Administration → Comptes et rôles).");
            }
            $cree = $user === null;
            $user ??= new User([
                'name' => $etudiant->nom_complet,
                // Adresse technique et unique : la connexion se fait par matricule, jamais par cette adresse.
                'email' => "etudiant-{$etudiant->id}@etudiants.uniki-hub.invalid",
                'actif' => true,
            ]);
            $user->password = $motDePasse; // haché par le cast « hashed »
            $user->doit_changer_mot_de_passe = true;
            $user->setRememberToken(Str::random(60));
            $user->save();
            $user->syncRoles(['etudiant']);
            if ($cree) {
                $etudiant->forceFill(['user_id' => $user->id])->save();
            }

            return $cree;
        });

        activity('espace_etudiant')
            ->performedOn($etudiant)
            ->causedBy($par)
            ->withProperties(['canal' => $canal, 'matricule' => $etudiant->matricule])
            ->log($cree ? 'Compte étudiant créé (mot de passe temporaire)' : 'Mot de passe étudiant réinitialisé (mot de passe temporaire)');

        return ['mot_de_passe' => $motDePasse, 'cree' => $cree];
    }

    public static function genererMotDePasse(): string
    {
        $mot = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < self::LONGUEUR; $i++) {
            $mot .= self::ALPHABET[random_int(0, $max)];
        }

        return $mot;
    }
}
