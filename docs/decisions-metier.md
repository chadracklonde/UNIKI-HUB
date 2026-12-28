# Décisions métier de Chadrack

Tableau de référence : chaque décision, sa date d'enregistrement dans le projet et l'endroit où elle est appliquée. Les décisions marquées « autre branche » ou « déjà en place » sont recopiées telles quelles ; leur code n'est pas modifié par la branche qui a créé ce document.

Date : décisions communiquées à Claude le 28/12/2026 (la date exacte de chaque échange n'est pas conservée).

| # | Décision de Chadrack | Date | Où c'est appliqué |
| --- | --- | --- | --- |
| A | **Paiements partiels d'une tranche acceptés.** Les paiements s'imputent dans l'ordre des numéros de tranche ; une tranche peut être partiellement payée (payé / dû par tranche affiché) ; plus de rejet pour « montant inattendu ». | 28/12/2026 | `SituationFinanciere::calculer`, écran Situation financière (`resources/views/filament/situation-detail.blade.php`) ; `docs/frais-academiques.md` |
| B | **Un paiement identifié à un étudiant et convertible compte, quel que soit son montant.** L'écart « montant inattendu » est supprimé ; un paiement supérieur au dû est signalé comme excédent (information, jamais exclu). Écarts restants : paiement sans étudiant, sans inscription, taux de change manquant, reçu sans paiement. | 28/12/2026 | `Rapprochement::traiter`, `Paiement::TYPES_ECART`, migration `2027_01_12_000001_supprimer_ecart_montant_inattendu` (anciens écarts remis en « rapprochés », journalisés) |
| C | **Taux de change : le taux de l'époque s'applique, les anciens montants ne bougent pas.** Frais en CDF convertis au taux en vigueur le premier jour de l'année académique ; paiements en CDF convertis au taux de leur date de paiement. Un nouveau taux ne change jamais l'attendu passé ni le perçu déjà converti. Sans taux à la date voulue : alerte « taux manquant », montant non compté. *(Correction de la première formulation « selon le taux du jour ».)* | 28/12/2026 | `SituationFinanciere::calculerEcheances` et `enReference` ; test `test_un_nouveau_taux_ne_change_ni_l_attendu_ni_le_percu_deja_converti` |
| D | **Frais connexes rattachés à la faculté et au département.** Un frais connexe s'applique si chaque critère renseigné correspond (faculté vide = toutes, département vide = tous ; département de l'auditoire de l'étudiant). L'auditoire reste un critère facultatif. Années clôturées verrouillées. | 28/12/2026 | colonne `frais_connexes.departement_id` (migration `2027_01_12_000002`), `FraisConnexe::scopeApplicablesA`, écran Finances → Frais connexes (liste en cascade faculté → département) |
| E | **Saisie manuelle d'un paiement par le service de contrôle des reçus, avec preuve jointe** (photo ou scan : JPEG, PNG, WebP, PDF, 5 Mo, type vérifié sur le contenu, disque privé, nom aléatoire, images réduites à 1 600 px, doublon refusé par empreinte SHA-256). La preuve crée un reçu validé lié au paiement, journalisé. | 28/12/2026 | `App\Services\PreuvePaiement`, `PaiementResource` (champ de fichier), `CreatePaiement` ; `docs/frais-academiques.md` |
| F | **Tableau de bord : l'effectif étudiant ne compte que les inscrits** (inscription au statut `inscrit`). La répartition par statut est retirée. | 28/12/2026 | `TableauDeBord::effectifsEtudiants` et `evolution`, widgets et exports ; `docs/tableau-de-bord.md` |
| G | **Étudiants archivés : leurs paiements comptent** (« s'ils avaient payé, cela compte »). Leurs inscriptions restent dans l'attendu et le perçu du recouvrement ; l'effectif les exclut toujours. Taux de recouvrement = (attendu − reste) ÷ attendu. | 28/12/2026 | `SituationFinanciere::pourAnnee` (archivés compris), `TableauDeBord::recouvrement` |
| H | **Une seule source de vérité** : `SituationFinanciere::pourInscription` et `pourAnnee` (calcul en lot) donnent les mêmes résultats, et le tableau de bord additionne ce calcul. | 28/12/2026 | `tests/Feature/M5TableauDeBordTest.php` (test de cohérence couvrant partiels, excédent, CDF, frais connexes par département, archivés) |
| — | Matricule étudiant et matricule du personnel **saisis à la main**, aucun format imposé. | 28/12/2026 | déjà en place (M1, M2) |
| — | Préfixe des reçus officiels **« UNIKI- »** (décision déléguée à Claude). | 28/12/2026 | autre branche (reçu officiel, espace étudiant) |
| — | Le **chef de service** reste en **lecture seule**. | 28/12/2026 | déjà en place / autre branche (rôles) |
| — | Un membre du personnel peut être rattaché à un **service et/ou une faculté** (les deux acceptés). | 28/12/2026 | déjà en place (M2) |
| — | Import du personnel : plafonds **2 Mo et 2 000 lignes** confirmés, **date de naissance exigée**. | 28/12/2026 | autre branche (import du personnel) |
| — | **Ordre d'imputation par numéro de tranche** confirmé. | 28/12/2026 | `SituationFinanciere::calculer` |
| — | **Taux de recouvrement (attendu − reste) ÷ attendu** confirmé. | 28/12/2026 | `TableauDeBord::taux` |
| — | **Comptes étudiants** créables par la scolarité ; **contrôle total du Service Numérique**. | 28/12/2026 | autre branche (comptes, rôles) |
| — | **Mot de passe oublié par e-mail** accepté. | 28/12/2026 | autre branche |
| — | **Diplômés et abandons gardent l'accès** ; paiements en écart ou annulés invisibles pour l'étudiant. | 28/12/2026 | espace étudiant (M4) |
| — | Limites d'envoi **5 Mo / 1 600 px** et réglages PHP **6 Mo** confirmés. | 28/12/2026 | `DepotRecu`, `ImageRecu`, `docs/deploiement-lws.md` |
| — | **Format du fichier de la banque** : modèle fourni plus tard par Chadrack. | 28/12/2026 | `docs/import-paiements.md` (format provisoire) |
| — | **Statuts du personnel** : à définir par Chadrack. | 28/12/2026 | `statuts_personnel` (aucune valeur par défaut) |
