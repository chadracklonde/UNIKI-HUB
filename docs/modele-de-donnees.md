# Uniki Hub – Modèle de données (proposition v1)

Base MySQL. Les noms de tables sont au pluriel, en français sans accents. Toutes les tables ont `id`, `created_at`, `updated_at`. Les changements sont tracés par le journal des actions (Spatie Activitylog).

## Structure de l'Université

| Table | Champs principaux |
| --- | --- |
| `facultes` | nom, sigle, actif |
| `departements` | faculte_id, nom |
| `auditoires` | faculte_id, departement_id (facultatif), intitule, niveau, ordre, actif (un auditoire est un niveau d'études d'une faculté ; « promotion » désigne la même notion ; le département est facultatif) |
| `services` | nom, sigle, parent_id (service ou faculté de rattachement) |
| `annees_academiques` | libelle (2026-2027), debut, fin, en_cours |

## Étudiants (M1)

| Table | Champs principaux |
| --- | --- |
| `etudiants` | matricule (unique), nom, postnom, prenom, sexe, date_naissance, lieu_naissance, province_origine, telephone, email, photo, statut (inscrit, non_reinscrit, abandon, diplome), user_id (compte de l'espace étudiant) |
| `inscriptions` | etudiant_id, annee_academique_id, auditoire_id, statut, date_inscription |

Un étudiant a une inscription par année : cela donne l'historique du parcours.

## Personnel (M2)

| Table | Champs principaux |
| --- | --- |
| `personnels` | matricule (unique), nom, postnom, prenom, sexe, date_naissance, telephone, email, categorie_personnel_id, grade, fonction, statut, date_entree, service_id, faculte_id, user_id |
| `statuts_personnel` | libelle (unique), ordre, actif ; valeurs créées par le super administrateur, aucune par défaut ; `personnels.statut_personnel_id` y renvoie |
| `categories_personnel` | libelle, prefixe_matricule, groupe (scientifique ou administratif, pour les statistiques), ordre, actif ; créées par le super administrateur |
| `affectations_cours` | personnel_id, annee_academique_id, auditoire_id, intitule_cours (à confirmer) |

Chaque service (et son chef) voit la liste de `personnels` où `service_id` correspond.

## Frais académiques (M3)

| Table | Champs principaux |
| --- | --- |
| `frais` | annee_academique_id, faculte_id, auditoire_id (facultatif : vide = tous les auditoires de la faculté), libelle, montant_total, devise |
| `tranches` | frais_id, numero, libelle, montant, date_limite (la somme des tranches doit égaler `frais.montant_total`) |
| `frais_connexes` | annee_academique_id, faculte_id (facultatif), departement_id (facultatif), auditoire_id (facultatif, conservé), libelle, montant, devise (obligatoires pour les étudiants concernés, payés une seule fois) |
| `taux_change` | devise_source, devise_cible, taux, date_debut, date_fin (saisi à la main par le super administrateur ; un taux par période) |
| `paiements` | etudiant_id (facultatif : un paiement sans étudiant identifié existe en écart), annee_academique_id, frais_id (facultatif), tranche_id (facultatif), frais_connexe_id (facultatif), montant, devise, date_paiement, reference_banque (unique), reference_origine (matricule ou référence de reçu reçus de la banque), source (import_banque ou saisie), statut_rapprochement (rapproche, non_rapproche, ecart), type_ecart (sans_etudiant, sans_inscription, taux_manquant), motif_ecart, imports_banque_id, rapproche_par, rapproche_le, annule_le, motif_annulation (jamais de suppression) |
| `recus` | paiement_id (facultatif), etudiant_id, reference, montant_declare, devise_declaree, date_recu, tranche_id, frais_connexe_id, fichier (disque privé), empreinte (SHA-256), statut (en_attente, valide, rejete), motif_rejet, valide_par, valide_le |
| `imports_banque` | fichier (nom d'origine), importe_par, importe_le, lignes_total, lignes_rapprochees, lignes_en_ecart, lignes_doublons, lignes_erreurs, rapport |

Le reste à payer d'un étudiant se calcule : frais de l'année applicables à sa faculté et son auditoire, plus les frais connexes (faculté, département et auditoire vides ou égaux), moins le total des paiements rapprochés (quel que soit leur montant), le tout exprimé en USD (devise de référence), chaque paiement en CDF étant converti au taux de la période de sa date de paiement et les frais en CDF au taux du premier jour de l'année (le taux de l'époque s'applique, les anciens montants ne bougent pas).

## Paramétrage (M0)

Tout ce qui précède (facultés, auditoires, frais, tranches, frais connexes, années, services, catégories) est créé et modifié par le super administrateur depuis l'interface, sans toucher au code. Les années passées gardent leurs montants d'origine : on ne modifie pas un frais d'une année clôturée, on en crée un nouveau pour l'année suivante.

## Accès et sécurité

| Table | Rôle |
| --- | --- |
| `users` | comptes (étudiants, personnel, administration) |
| `roles`, `permissions`, `model_has_roles` (Spatie Permission) | super_admin, comite, service_numerique, scolarite, controle_recus, chef_de_service, etudiant, personnel |
| `activity_log` (Spatie Activitylog) | qui, quand, quoi (avant et après) |

## Règles à confirmer

Voir `docs/decisions-metier.md` pour toutes les décisions de Chadrack.

- Matricules du personnel : préfixe par catégorie (décidé) ; matricules étudiants et personnel saisis à la main (décision de Chadrack), générateurs facultatifs via les réglages.
- Frais : par auditoire (décidé). Frais connexes : par faculté et département, auditoire facultatif conservé.
- Statuts du personnel : à définir par Chadrack.
