<?php

namespace App\Http\Requests;

use App\Services\DepotRecu;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Formulaire de dépôt d'un reçu. Aucun champ « étudiant » : le reçu est toujours celui de l'étudiant connecté.
 * Le type est contrôlé sur le contenu du fichier (règle mimetypes), pas sur son extension.
 */
class DepotRecuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // l'accès est réglé par le middleware de l'espace étudiant
    }

    protected function prepareForValidation(): void
    {
        // « 1 250,50 » → « 1250.50 »
        if (is_string($this->input('montant'))) {
            $this->merge(['montant' => str_replace([' ', "\u{00A0}", ','], ['', '', '.'], $this->input('montant'))]);
        }
    }

    public function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'max:80'],
            'montant' => ['required', 'numeric', 'min:0.01', 'max:999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'devise' => ['required', 'string', 'size:3', 'exists:devises,code'],
            'date_recu' => ['required', 'date', 'before_or_equal:today', 'after:2000-01-01'],
            'frais' => ['nullable', 'string', 'max:40'],
            // Deux moyens d'envoi, une seule pièce : « photo » (appareil photo) ou « fichier » (photo ou PDF). Voir withValidator.
            'photo' => ['nullable', 'file', 'max:'.DepotRecu::TAILLE_MAX_KO, 'mimetypes:'.implode(',', array_keys(DepotRecu::TYPES))],
            'fichier' => ['nullable', 'file', 'max:'.DepotRecu::TAILLE_MAX_KO, 'mimetypes:'.implode(',', array_keys(DepotRecu::TYPES))],
        ];
    }

    /** Exactement une pièce : ni zéro ni deux. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $photo = $this->file('photo') !== null;
            $fichier = $this->file('fichier') !== null;
            if (! $photo && ! $fichier) {
                $v->errors()->add('fichier', 'Joignez la photo ou le PDF de votre reçu.');
            } elseif ($photo && $fichier) {
                $v->errors()->add('fichier', 'Envoyez une seule pièce : la photo prise OU le fichier choisi, pas les deux.');
            }
        });
    }

    /** La pièce envoyée, quel que soit le champ utilisé. */
    public function piece(): ?\Illuminate\Http\UploadedFile
    {
        return $this->file('photo') ?? $this->file('fichier');
    }

    public function messages(): array
    {
        return [
            'reference.required' => 'Indiquez la référence inscrite sur le reçu.',
            'reference.max' => 'La référence est trop longue (80 caractères au plus).',
            'montant.required' => 'Indiquez le montant du reçu.',
            'montant.numeric' => 'Le montant doit être un nombre.',
            'montant.min' => 'Le montant doit être supérieur à zéro.',
            'montant.max' => 'Le montant est trop grand.',
            'montant.regex' => 'Le montant doit être un nombre avec deux décimales au plus (ex. 250 ou 250,50).',
            'devise.required' => 'Choisissez la devise.',
            'devise.size' => 'Devise inconnue.',
            'devise.exists' => 'Devise inconnue.',
            'date_recu.required' => 'Indiquez la date du reçu.',
            'date_recu.date' => 'La date du reçu n\'est pas valide.',
            'date_recu.before_or_equal' => 'La date du reçu ne peut pas être dans le futur.',
            'date_recu.after' => 'La date du reçu n\'est pas valide.',
            'photo.file' => 'Le fichier joint n\'est pas valide.',
            'photo.uploaded' => 'Le fichier n\'a pas pu être envoyé : il est probablement trop lourd (5 Mo au plus).',
            'photo.max' => 'Le fichier est trop lourd (5 Mo au plus). Réduisez la taille de la photo et recommencez.',
            'photo.mimetypes' => 'Type de fichier non accepté : déposez une photo (JPEG, PNG, WebP) ou un PDF.',
            'fichier.file' => 'Le fichier joint n\'est pas valide.',
            'fichier.uploaded' => 'Le fichier n\'a pas pu être envoyé : il est probablement trop lourd (5 Mo au plus).',
            'fichier.max' => 'Le fichier est trop lourd (5 Mo au plus). Réduisez la taille de la photo et recommencez.',
            'fichier.mimetypes' => 'Type de fichier non accepté : déposez une photo (JPEG, PNG, WebP) ou un PDF.',
        ];
    }
}
