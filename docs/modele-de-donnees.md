# Uniki Hub – Modèle de données (proposition v1)

Base MySQL. Les noms de tables sont au pluriel, en français sans accents. Toutes les tables ont `id`, `created_at`, `updated_at`. Les changements sont tracés par le journal des actions (Spatie Activitylog).

## Structure de l'Université

| Table | Champs principaux |
| --- | --- |
| `facultes` | nom, sigle |
| `departements` | faculte_id, nom |
| `promotions` | departement_id, intitule (ex. G1, L2), niveau |
| `services` | nom, sigle, parent_id (service ou faculté de rattachement) |
| `annees_academiques` | libelle (2026-2027), debut, fin, en_cours |

## Étudiants (M1)

| Table | Champs principaux |
| --- | --- |
| `etudiants` | matricule (unique), nom, postnom, prenom, sexe, date_naissance, lieu_naissance, province_origine, telephone, email, photo, statut (inscrit, non_reinscrit, abandon, diplome), user_id (compte de l'espace étudiant) |
| `inscriptions` | etudiant_id, annee_academique_id, promotion_id, statut, date_inscription |

Un étudiant a une inscription par année : cela donne l'historique du parcours.

## Personnel (M2)

| Table | Champs principaux |
| --- | --- |
| `personnels` | matricule (unique), nom, postnom, prenom, sexe, date_naissance, telephone, email, categorie (scientifique, administratif, technique, autre), grade, fonction, statut, date_entree, service_id, faculte_id, user_id |
| `affectations_cours` | personnel_id, annee_academique_id, promotion_id, intitule_cours (à confirmer) |

Chaque service (et son chef) voit la liste de `personnels` où `service_id` correspond.

## Frais académiques (M3)

| Table | Champs principaux |
| --- | --- |
| `frais` | annee_academique_id, faculte_id, promotion_id (facultatif), libelle, montant_total, devise |
| `tranches` | frais_id, numero, montant, date_limite |
| `paiements` | etudiant_id, frais_id, tranche_id (facultatif), montant, devise, date_paiement, reference_banque, source (import_banque ou saisie), statut_rapprochement (rapproche, non_rapproche, ecart) |
| `recus` | paiement_id (facultatif), etudiant_id, fichier, statut (en_attente, valide, rejete), motif_rejet, valide_par, valide_le |
| `imports_banque` | fichier, importe_par, importe_le, lignes_total, lignes_rapprochees, lignes_en_ecart |

Le reste à payer d'un étudiant se calcule : total des frais applicables moins total des paiements rapprochés.

## Accès et sécurité

| Table | Rôle |
| --- | --- |
| `users` | comptes (étudiants, personnel, administration) |
| `roles`, `permissions`, `model_has_roles` (Spatie Permission) | comite, service_numerique, scolarite, controle_recus, chef_de_service, etudiant, personnel |
| `activity_log` (Spatie Activitylog) | qui, quand, quoi (avant et après) |

## Règles à confirmer

- Format des matricules des étudiants et du personnel.
- Devise des frais (USD, CDF ou les deux).
- Catégories exactes du personnel.
- Un frais s'applique-t-il par faculté, par promotion ou par étudiant ?
