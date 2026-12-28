# Situation du personnel (module M2)

Écran **Personnel → Personnel** (fiches, recherche, filtres, archivage, export Excel). Réglages dans le même groupe : **Services**, **Catégories de personnel**, **Statuts du personnel**.

## Qui peut faire quoi

| Rôle | Accès |
| --- | --- |
| `super_admin`, `service_numerique` | tout : créer, modifier, archiver, restaurer, importer, exporter, paramétrer |
| `comite` | liste générale en **lecture seule** + export Excel ; aucun paramétrage, aucun écran étudiant |
| `chef_de_service` | **uniquement le personnel de son service**, en lecture seule + export de son service. Son compte est relié à sa propre fiche (champ « Compte utilisateur lié ») et c'est le service de cette fiche qui fait foi. Sans fiche ou sans service, il ne voit rien. |
| `scolarite`, `etudiant`, `personnel`, `controle_recus` | aucun accès au personnel |

## Fiche

Identité (matricule, nom, postnom, prénom, sexe, date de naissance, téléphone, e-mail), catégorie, grade, fonction, statut, date d'entrée, rattachement (service et/ou faculté : au moins l'un des deux), compte utilisateur lié (facultatif). L'archivage conserve la fiche (restauration possible) ; un matricule archivé n'est jamais réattribué.

Le **groupe** (scientifique / administratif) vient de la catégorie : filtres et statistiques suivent toute catégorie ajoutée par le super administrateur, sans toucher au code (`Personnel::effectifsParGroupe()` et `effectifsParCategorie()` pour le tableau de bord M5).

Les **statuts** n'ont aucune valeur par défaut : le super administrateur les crée (Personnel → Statuts du personnel).

## Matricule

Le préfixe vient de la catégorie (`prefixe_matricule`). Le reste est défini par le réglage `matricule_personnel_format` (écran Réglages), vide tant que le format n'est pas décidé : le matricule se saisit alors à la main.

Éléments reconnus : `{PREFIXE}` (préfixe de la catégorie), `{ANNEE}` (année de la date d'entrée, sinon année en cours), `{SEQ:n}` (compteur sur n chiffres, qui repart de 1 pour chaque début identique). Le format doit contenir `{SEQ:n}`, sinon il est ignoré. Exemples : `{PREFIXE}-{SEQ:4}` → `ENS-0001` ; `UK/{ANNEE}/{PREFIXE}/{SEQ:3}` → `UK/2026/ENS/001`. À la création, laisser le matricule vide pour le générer. **Décision de Chadrack : les matricules sont saisis à la main, aucun format n'est imposé.** Le réglage reste vide (saisie obligatoire) ; le générateur est facultatif et ne sert que si le super administrateur renseigne un format.

## Export Excel

Bouton **Exporter (Excel)** sur la liste : colonnes matricule, nom, postnom, prénom, sexe, catégorie, groupe, grade, fonction, statut, date d'entrée, service, faculté. Le comité choisit un service ou prend la liste générale ; le chef de service obtient toujours son service. Les fiches archivées ne sont pas exportées.

## Import Excel / CSV

Bouton **Importer (Excel)** (super administrateur seulement) : voir `docs/import-personnel.md` (colonnes, doublons, limites de 2 Mo et 2 000 lignes).

## Pas encore construit (à confirmer dans le cahier)

Affectation des enseignants aux cours (`affectations_cours`), consultation par un membre du personnel de sa propre fiche (le lien `user_id` est prêt).
