# Tableau de bord du Comité (module M5)

Page d'accueil du panneau (**Tableau de bord**), avec un sélecteur d'**année académique** (par défaut l'année en cours, sinon la plus récente), des chiffres clés, quatre graphiques légers, des tableaux détaillés et deux exports (**Excel** et **PDF**) pour les réunions.

## Qui peut faire quoi

| Rôle | Accès |
| --- | --- |
| `comite`, `super_admin`, `service_numerique` | tableau de bord et exports (le comité garde aussi la liste générale du personnel en lecture seule, voir `docs/personnel.md`) |
| `scolarite`, `controle_recus`, `chef_de_service` | pas de tableau de bord : leur accueil ne montre que leur compte |
| `etudiant`, `personnel` | pas d'accès au panneau |

Le menu du comité ne contient que **Tableau de bord** et **Personnel** : rien du paramétrage, des fiches étudiants, des paiements ni des reçus. Le tableau de bord et les exports ne contiennent que des **totaux** : aucune fiche individuelle, aucun nom d'étudiant ou de membre du personnel.

## Ce que montrent les chiffres

Tout est calculé **à chaque affichage** (aucun cache) ; pas de rafraîchissement automatique, pour économiser la connexion : un changement d'année ou un rechargement de la page remet les chiffres à jour.

- **Étudiants (F5.1)** : effectif de l'année choisie = les inscriptions de cette année **au statut « inscrit » seulement** (une inscription = un étudiant), faculté déduite de l'auditoire. Les autres statuts (non réinscrit, abandon, diplômé) et les étudiants **archivés ne sont pas dans l'effectif** ; la répartition par statut a été retirée (le plus simple ; à rétablir à part si Chadrack le souhaite).
- **Personnel (F5.1)** : fiches non archivées, par **groupe** (scientifique / administratif, via la catégorie), par **catégorie**, puis par **service**, par **faculté de rattachement** et par **statut**, chaque ligne ventilée par groupe. Toute catégorie ajoutée par le super administrateur est comptée sans toucher au code. Une fiche sans service (ou faculté, ou statut) est comptée dans « Non renseigné ». Le personnel n'a pas d'historique par année : ce sont les effectifs du moment.
- **Recouvrement (F5.2)** : par faculté et pour l'année choisie, en USD : **attendu**, **perçu**, **reste à payer**, **excédent** et **taux**. Les montants viennent de `App\Services\SituationFinanciere` (mêmes règles que la fiche d'un étudiant : frais, tranches, frais connexes, frais en CDF au taux du premier jour de l'année, paiements en CDF au taux de leur date : le taux de l'époque s'applique, paiements partiels acceptés, paiements en écart exclus) ; le tableau de bord additionne la situation de chaque inscription (`pourAnnee`, calcul en lot, mêmes résultats que le calcul individuel : un test le vérifie).
  - **Taux de recouvrement** = (attendu − reste) ÷ attendu : la part de l'attendu effectivement couverte. Les excédents de paiement (un étudiant qui paie plus que prévu) ne comptent pas dans le taux ; ils sont affichés à part. Rien d'attendu → « — ».
  - **Non comptabilisé** (affiché sous les tableaux et dans les exports) : paiements en écart (et leur montant convertible), paiements non rapprochés, paiements rapprochés exclus faute de taux de change, inscriptions dont un frais n'a pas de taux. Les paiements d'étudiants archivés y figurent **à titre d'information : ils sont comptés**.
  - **Étudiants archivés** : leurs paiements comptent (« s'ils avaient payé, cela compte »). Pour garder le taux cohérent, leurs inscriptions restent dans l'attendu et le perçu du recouvrement ; seul l'effectif les exclut. De même, **diplômés, abandons et non réinscrits restent dans l'attendu** du recouvrement (décision déléguée à Claude, à confirmer ; un test le verrouille).
- **Évolution (F5.3)** : pour chaque année académique, étudiants inscrits, attendu, perçu, reste et taux.

Chaque graphique a ses valeurs en texte (lecteurs d'écran) et le détail figure dans les tableaux, lisibles sur téléphone (défilement horizontal).

## Exports (F5.4)

Boutons **Exporter (Excel)** et **Exporter (PDF)** en haut de la page, pour l'année choisie. Excel : une feuille par thème (synthèse, étudiants par faculté, personnel par catégorie / service / faculté / statut, recouvrement, évolution) ; les libellés sont neutralisés contre les formules (`CelluleExcel`). PDF : mise en page sobre aux couleurs de l'Université (bleu #0D1C9E, jaune #FFE600, logo), année et date d'édition en en-tête.

## À confirmer

Voir `docs/decisions-metier.md` pour les décisions de Chadrack ; la colonne « Inscriptions » du recouvrement compte aussi les archivés (elle n'est pas l'effectif).
