# Frais académiques (module M3)

Écrans du groupe **Finances** : **Paiements** (liste, filtres, saisie manuelle, annulation), **Import bancaire** (historique et import, voir `docs/import-paiements.md`), **Reçus** (validation, rejet), **Écarts** (paiements à traiter). Sur la fiche d'un étudiant (**Scolarité → Étudiants**), onglets **Situation financière** (par année : attendu, payé, reste à payer en USD, tranches payées, détail par tranche) et **Paiements**.

## Qui peut faire quoi

| Rôle | Accès |
| --- | --- |
| `super_admin` | tout |
| `controle_recus` | écrans Finances (import, paiements, reçus, écarts) ; **rien d'autre** : ni paramétrage, ni fiches étudiants, ni personnel |
| `scolarite` | lecture de la situation financière et des paiements sur la fiche étudiant ; pas d'import, pas de validation, pas d'écrans Finances |
| `comite`, `chef_de_service` | rien de plus que M2 (le tableau de bord vient avec M5) |
| `etudiant`, `personnel`, `service_numerique` | pas d'accès au panneau d'administration |

Aucun paiement ni reçu n'est supprimé : un paiement s'**annule** (motif obligatoire), un reçu se **valide** ou se **rejette** (motif obligatoire) et ne peut plus être modifié ensuite. Toute modification est journalisée. Les fichiers de reçus sont sur le disque privé (`storage/app/private/recus`), jamais dans `public/` ; ils ne sont servis (`/recus/{id}/fichier`) qu'au service de contrôle, au super administrateur et, plus tard (M4), à l'étudiant propriétaire.

## Calcul du reste à payer (`App\Services\SituationFinanciere`)

Pour une inscription (étudiant, année, auditoire), tout en USD (devise de référence), en centimes entiers :

- **Attendu** = frais de l'année pour l'auditoire (leurs tranches ; un frais sans tranche compte comme une tranche unique) + **frais connexes applicables** (ceux de l'année dont la faculté et l'auditoire sont vides ou correspondent ; payés une seule fois).
- **Payé** = paiements *rapprochés* et non annulés de cette année, convertis en USD. Un paiement en CDF est converti au taux de la période de **sa date de paiement** ; arrondi au demi-centime vers le haut, paiement par paiement.
- **Reste** = attendu − payé (jamais négatif ; le surplus est affiché à part comme excédent).
- Les années clôturées gardent leurs montants d'origine (verrou M0). Les frais exprimés en CDF sont convertis au taux en vigueur le premier jour de l'année académique.
- **Imputation sur les tranches** (règle proposée, à confirmer) : un paiement qui désigne un frais connexe s'impute d'abord sur ce frais ; tous les autres paiements s'imputent dans l'ordre des tranches (par frais, puis numéro de tranche), puis sur les frais connexes encore dus. Une tranche est « payée » quand elle est couverte en totalité, « partielle » sinon.
- **Aucun taux inventé** : sans taux pour la date, le paiement est exclu du total et signalé (écart « taux de change manquant »). De même, un frais ou frais connexe en CDF sans taux au début de l'année n'est pas compté et un avertissement est affiché. Seul le sens `CDF → USD` est lu (pas d'inversion automatique de `USD → CDF`).

## Rapprochement et écarts (`App\Services\Rapprochement`)

Chaque paiement (importé ou saisi) est rattaché à un étudiant par son **matricule**, sinon par la **référence d'un reçu**. L'année est celle de l'inscription de l'étudiant qui contient la date du paiement (sinon la dernière année commencée avant, sinon la première à venir). Ensuite, dans cet ordre :

| Écart | Cas |
| --- | --- |
| Paiement sans étudiant | ni matricule ni référence de reçu ne correspond à un étudiant (le paiement existe quand même) |
| Étudiant sans inscription | étudiant trouvé mais aucune inscription : année et frais indéterminés |
| Taux de change manquant | devise autre que USD sans taux à la date du paiement |
| Montant inattendu | le montant converti en USD ne correspond à **aucune tranche**, aucune **somme de tranches consécutives**, aucun **frais connexe** applicable, ni à la somme des frais connexes (seule ou avec les premières tranches) ; ou aucun frais n'est défini pour l'auditoire. Pour un paiement converti, tolérance de 1 % (arrondis de taux) ; en USD, montant exact |
| Reçu sans paiement | reçu non rejeté auquel aucun paiement n'est rattaché (écran Reçus, filtre « sans paiement », lien depuis Écarts) |

Un paiement en écart reste **exclu du reste à payer** tant qu'il n'est pas rapproché. Dans **Écarts** : *Rapprocher* (choisir l'étudiant ; impossible sans taux de change à la date), *Réévaluer* (après saisie d'un taux ou d'un étudiant), *Annuler* (motif obligatoire). Un reçu dont la référence correspond à celle d'un paiement rapproché lui est rattaché automatiquement.

## Pas encore construit

- Dépôt des reçus par l'étudiant et sa propre situation financière (M4) : le modèle `Recu`, le stockage privé, `SituationFinanciere::pourEtudiant()` et le contrôle d'accès au fichier sont prêts.
- Mappage de colonnes configurable pour le vrai fichier de la banque.
- Tableau de bord du recouvrement (M5) : réutilise `SituationFinanciere`.
