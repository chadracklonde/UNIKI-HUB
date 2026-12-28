# Importer les paiements de la banque (module M3)

Écran **Finances → Import bancaire → Importer des paiements**, réservé au service de contrôle des reçus (`controle_recus`) et au super administrateur. Fichier Excel (`.xlsx`) ou CSV, 5 Mo au plus. Une ligne = un paiement.

> **Le format réel du fichier de la banque sera fourni plus tard par Chadrack (modèle à venir).** Le format ci-dessous est provisoire. Dès qu'il aura le modèle, un mappage de colonnes configurable pourra être ajouté pour lire directement le fichier de la banque.

Première ligne = en-têtes, dans cet ordre ou non :

| Colonne | Obligatoire | Remarque |
| --- | --- | --- |
| `matricule` | l'un des deux | matricule de l'étudiant |
| `reference_recu` | l'un des deux | référence inscrite sur le reçu ; utilisée si `matricule` est vide |
| `montant` | oui | nombre positif, 2 décimales au plus (`1250.50` ou `1 250,50`) |
| `devise` | oui | code d'une devise active du paramétrage (`USD`, `CDF`…) |
| `date_paiement` | oui | `JJ/MM/AAAA` (ou `AAAA-MM-JJ`, ou date Excel) |
| `reference_banque` | oui | référence unique de l'opération côté banque : sert à détecter les doublons |

## Ce qui se passe à l'import

- **Doublons** : même `reference_banque` déjà en base ou deux fois dans le fichier → la ligne est ignorée et signalée, jamais écrasée.
- **Erreurs** (montant, date, devise inconnue, référence banque manquante) : la ligne est refusée avec son numéro, les autres lignes sont importées.
- Chaque paiement valide est créé puis **rapproché** (voir `docs/frais-academiques.md`) : identifié à un étudiant et convertible, il compte **quel que soit son montant** (paiement partiel d'une tranche accepté ; plus d'écart « montant inattendu »). Une ligne dont ni le matricule ni la référence de reçu ne correspond à un étudiant est créée quand même, en écart « paiement sans étudiant ».
- Le rapport (créés, rapprochés, en écart, doublons, erreurs, une ligne par doublon ou erreur) est conservé dans l'historique des imports.
- Le fichier envoyé est **supprimé du serveur** après traitement ; seul son nom est gardé dans l'historique.
