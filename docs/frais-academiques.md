# Frais académiques (module M3)

Écrans du groupe **Finances** : **Paiements** (liste, filtres, saisie manuelle, annulation), **Import bancaire** (historique et import, voir `docs/import-paiements.md`), **Reçus** (validation, rejet), **Écarts** (paiements à traiter). Sur la fiche d'un étudiant (**Scolarité → Étudiants**), onglets **Situation financière** (par année : attendu, payé, reste à payer en USD, tranches payées, détail par tranche) et **Paiements**.

## Qui peut faire quoi

| Rôle | Accès |
| --- | --- |
| `super_admin`, `service_numerique` | tout (les deux rôles ont exactement les mêmes droits ; décision de Chadrack) |
| `controle_recus` | écrans Finances (import, paiements, reçus, écarts) ; **rien d'autre** : ni paramétrage, ni fiches étudiants, ni personnel |
| `scolarite` | lecture de la situation financière et des paiements sur la fiche étudiant ; pas d'import, pas de validation, pas d'écrans Finances |
| `comite` | aucun écran Finances ; le tableau de bord du recouvrement (agrégé, voir `docs/tableau-de-bord.md`) |
| `chef_de_service` | rien de plus que M2 |
| `etudiant`, `personnel` | pas d'accès au panneau d'administration |

Aucun paiement ni reçu n'est supprimé : un paiement s'**annule** (motif obligatoire), un reçu se **valide** ou se **rejette** (motif obligatoire) et ne peut plus être modifié ensuite. Toute modification est journalisée. Les fichiers de reçus sont sur le disque privé (`storage/app/private/recus`), jamais dans `public/` ; ils ne sont servis (`/recus/{id}/fichier`) qu'au service de contrôle, au super administrateur et à l'étudiant propriétaire (M4, voir `docs/espace-etudiant.md`).

## Calcul du reste à payer (`App\Services\SituationFinanciere`)

Pour une inscription (étudiant, année, auditoire), tout en USD (devise de référence), en centimes entiers :

- **Attendu** = frais de l'année pour l'auditoire (leurs tranches ; un frais sans tranche compte comme une tranche unique) + **frais connexes applicables** (ceux de l'année dont chaque critère renseigné correspond : **faculté** et **département** de l'auditoire de l'étudiant ; un critère vide = tous ; payés une seule fois). L'auditoire n'est plus un critère de paramétrage ; un ancien frais qui en avait un continue d'être limité à cet auditoire (décision I de `docs/decisions-metier.md`).
- **Payé** = paiements *rapprochés* et non annulés de cette année, convertis en USD. Un paiement en CDF est converti au taux de la période de **sa date de paiement** ; arrondi au demi-centime vers le haut, paiement par paiement.
- **Reste** = attendu − payé (jamais négatif ; le surplus est affiché à part comme excédent).
- Les années clôturées gardent leurs montants d'origine (verrou M0). **Chadrack : le taux de l'époque s'applique, les anciens montants ne bougent pas.** Les frais exprimés en CDF sont convertis au taux en vigueur le premier jour de l'année académique ; les paiements en CDF, au taux de leur date de paiement. Saisir un nouveau taux (ou en changer la période future) ne modifie ni l'attendu des années passées ni le perçu déjà converti (un test le verrouille).
- **Paiements partiels acceptés** (décision de Chadrack) : une tranche peut n'être payée qu'en partie ; l'affichage donne le payé et le dû par tranche (« partielle » tant que la tranche n'est pas couverte). Un paiement supérieur au dû est compté en entier et l'excédent est signalé à titre d'information (jamais exclu).
- **Imputation sur les tranches** (ordre des numéros de tranche, confirmé par Chadrack) : un paiement qui désigne un frais connexe s'impute d'abord sur ce frais ; tous les autres paiements s'imputent dans l'ordre des tranches (par frais, puis numéro de tranche), puis sur les frais connexes encore dus. Une tranche est « payée » quand elle est couverte en totalité, « partielle » sinon.
- **Aucun taux inventé** : sans taux pour la date, le paiement est exclu du total et signalé (écart « taux de change manquant »). De même, un frais ou frais connexe en CDF sans taux au début de l'année n'est pas compté et un avertissement est affiché. Seul le sens `CDF → USD` est lu (pas d'inversion automatique de `USD → CDF`).

## Rapprochement et écarts (`App\Services\Rapprochement`)

**Le montant n'est jamais une cause d'écart** (décision de Chadrack) : un paiement identifié à un étudiant (matricule ou référence de reçu), avec une inscription et un taux de change disponible, est rapproché et compte dans le total, quel que soit son montant. L'ancien écart « montant inattendu » est supprimé ; la migration `2027_01_12_000001` a remis en « rapprochés » les paiements déjà marqués ainsi (journalisé).

Chaque paiement (importé ou saisi) est rattaché à un étudiant par son **matricule**, sinon par la **référence d'un reçu**. L'année est celle de l'inscription de l'étudiant qui contient la date du paiement (sinon la dernière année commencée avant, sinon la première à venir). Ensuite, dans cet ordre :

| Écart | Cas |
| --- | --- |
| Paiement sans étudiant | ni matricule ni référence de reçu ne correspond à un étudiant (le paiement existe quand même) |
| Étudiant sans inscription | étudiant trouvé mais aucune inscription : année et frais indéterminés |
| Taux de change manquant | devise autre que USD sans taux à la date du paiement |
| Reçu sans paiement | reçu non rejeté auquel aucun paiement n'est rattaché (écran Reçus, filtre « sans paiement », lien depuis Écarts) |

Un paiement en écart reste **exclu du reste à payer** tant qu'il n'est pas rapproché. Dans **Écarts** : *Rapprocher* (choisir l'étudiant ; impossible sans taux de change à la date), *Réévaluer* (après saisie d'un taux ou d'un étudiant), *Annuler* (motif obligatoire). Un reçu dont la référence correspond à celle d'un paiement rapproché lui est rattaché automatiquement.

## Saisie manuelle avec preuve jointe

Finances → Paiements → Saisir : le service de contrôle des reçus et le super administrateur peuvent **joindre la preuve** (photo ou scan) : JPEG, PNG, WebP ou PDF, 5 Mo au plus, type vérifié sur le contenu, stocké sur le disque privé sous un nom aléatoire (jamais dans `public/`). Les photos sont réduites automatiquement (1 600 px, métadonnées retirées) avec le même service que l'espace étudiant. Le champ accepte photo **et** PDF dans un même sélecteur (Filament `FileUpload`), **sans** attribut `capture` (il peut empêcher de choisir un PDF sur certains téléphones) ; sur téléphone, le sélecteur du système propose en général l'appareil photo ou les fichiers. La preuve crée un **reçu validé**, lié au paiement, au nom de l'utilisateur qui saisit ; l'action est journalisée. Un fichier déjà enregistré (empreinte SHA-256) est refusé, et le paiement n'est alors pas créé.

## Joindre une preuve après coup

Finances → Paiements → action **« Joindre une preuve »** sur une ligne : pour un paiement **existant** (saisi ou importé de la banque) qui n'a **pas de preuve** ou dont le **reçu a été rejeté**. Elle n'apparaît pas si le paiement est annulé ou s'il a déjà un reçu non rejeté. Réservée à `controle_recus` et aux administrateurs (`super_admin`, `service_numerique`, via `User::aUnRoleOuAdmin('controle_recus')`). Le paiement doit avoir un **étudiant identifié** : sinon message « rapprochez-le d'abord (écran Écarts) » et rien n'est créé. Les contrôles (type lu sur le contenu, 5 Mo, réduction 1 600 px, doublon SHA-256, disque privé, nom aléatoire, reçu validé lié au paiement, journal « Preuve de paiement jointe ») sont ceux de `App\Services\PreuvePaiement`, sans duplication.

## Pas encore construit

- Mappage de colonnes configurable pour le vrai fichier de la banque.
