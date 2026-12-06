# Uniki Hub – consignes pour Claude

Plateforme numérique de l'Université de Kindu (RDC). Porteur : Chadrack Tambwe Londe, Service Numérique. Langue de travail : français (interface, commentaires utiles, messages de commit).

## Documents de référence

- `docs/cahier-des-charges.md` : ce qu'il faut construire (modules M0 à M6).
- `docs/modele-de-donnees.md` : tables proposées.
- `docs/demarrage.md` : installation du projet.

## Technologie

Laravel (PHP 8.2 ou plus) avec Filament pour l'administration, MySQL, Spatie Permission (rôles), Spatie Activitylog (journal des actions), Laravel Excel (imports et exports), DomPDF (PDF). Hébergement visé : mutualisé LWS (vérifier PHP et SSH). WordPress reste réservé au site public.

## Règles de travail

1. Une branche Git par module, un module à la fois, dans cet ordre : M0 paramétrage, M1 étudiants, M2 personnel, M3 frais académiques, M5 tableau de bord, M4 espace étudiant. M6 (MCP) seulement après la version 1 et validation du Comité.
2. Chaque module a ses tests automatiques ; ils doivent passer avant de proposer la fusion. Chadrack relit avant toute fusion dans `main`.
3. Ne jamais inventer une règle métier : les points marqués « à confirmer » dans le cahier des charges (matricules, devise, catégories du personnel, sens d'« auditoire », niveau d'application des frais) sont à demander à Chadrack.
4. Tout ce que le super administrateur paramètre (facultés, auditoires, frais, tranches, frais connexes) vit dans la base, jamais en dur dans le code. Les années passées gardent leurs montants d'origine.
5. Sécurité : accès par rôle, journal de chaque modification, mots de passe chiffrés. Un étudiant ne voit que ses données.
6. Jamais de vraies données d'étudiants ou de personnel dans le développement, les tests ou le dépôt : uniquement des données fictives. Ne jamais committer `.env`, clés, reçus ou exports réels.
7. Interface en français, pages légères (connexion limitée, usage sur téléphone).

## Commits

Les commits et les envois (push) se font au nom de Chadrack Londe. Ne jamais ajouter de ligne « Co-Authored-By » ni de mention de Claude ou de session dans les messages de commit.
