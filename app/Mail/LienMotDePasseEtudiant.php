<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * E-mail du « mot de passe oublié » de l'espace étudiant : sobre, en français, en texte brut.
 * Envoyé tout de suite (jamais en file d'attente : aucun travail en arrière-plan sur l'hébergement).
 */
class LienMotDePasseEtudiant extends Mailable
{
    public function __construct(public readonly string $lien, public readonly int $minutes = 60) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Uniki Hub – nouveau mot de passe');
    }

    public function content(): Content
    {
        return new Content(text: 'emails.mot-de-passe-etudiant');
    }
}
