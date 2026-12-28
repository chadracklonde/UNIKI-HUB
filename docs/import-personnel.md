# Importer la liste du personnel (module M2)

Écran **Personnel → Personnel → Importer (Excel)**, réservé au **super administrateur et au Service Numérique** (comme la saisie du personnel : le comité et les chefs de service ne voient pas le bouton). Le bouton **Modèle de fichier** télécharge un classeur avec les en-têtes et deux lignes d'exemple **fictives**.

Une ligne = une fiche. Fichier Excel (`.xlsx`) ou CSV (virgule). Les valeurs sont lues comme du **texte brut** : aucune formule n'est jamais évaluée.

## Limites

- **2 Mo** au plus, **2 000 lignes de données** au plus (`ImportPersonnel::MAX_LIGNES`). Au-delà, le fichier est refusé en entier (aucune ligne importée) : le découper en plusieurs fichiers.
- Types acceptés : `.xlsx` et `.csv` uniquement.
- Le fichier envoyé est **supprimé du serveur** après traitement, même si le traitement échoue.

## Colonnes

Première ligne = en-têtes, dans cet ordre ou non. Casse, accents, espaces et tirets sont indifférents (`Date de naissance`, `date_naissance`, `E-mail`, `Prénom`… sont reconnus).

| Colonne | Obligatoire | Remarque |
| --- | --- | --- |
| `matricule` | si aucun format n'est défini | sinon, laissé vide, il est généré par `MatriculePersonnel` d'après le réglage `matricule_personnel_format` (préfixe de la catégorie, année d'entrée) |
| `nom` | oui | |
| `postnom`, `prenom` | non | |
| `sexe` | oui | `M` ou `F` (ou `Masculin` / `Féminin`) |
| `date_naissance` | **oui** | `JJ/MM/AAAA` (ou `AAAA-MM-JJ`, ou date Excel). Absente ou invalide : la ligne est refusée (« Date de naissance manquante. » / « Date de naissance « … » invalide »). La saisie manuelle d'une fiche, elle, ne l'exige pas |
| `telephone`, `email` | non | l'e-mail, s'il est rempli, doit être valide |
| `categorie` | oui | libellé ou préfixe de matricule d'une catégorie **active** du paramétrage |
| `grade`, `fonction` | non | texte libre |
| `statut` | non | libellé d'un statut **actif** (Personnel → Statuts du personnel) |
| `date_entree` | non | même formats que la date de naissance |
| `service`, `faculte` | **au moins l'un des deux** | nom ou sigle d'un service / d'une faculté **actifs** |

Catégorie, statut, service et faculté doivent exister : **l'import n'en crée jamais**. Une valeur inconnue, désactivée ou ambiguë (deux correspondances) est une erreur de ligne. Le rattachement (au moins un service ou une faculté) applique la même règle que la saisie manuelle (`Personnel::aUnRattachement`).

## Résultat

- **Doublons** (ignorés, jamais écrasés) : même matricule (archivés compris), ou même nom + postnom + prénom + date de naissance (casse et accents indifférents), y compris deux fois dans le même fichier.
- **Erreurs** : la ligne est refusée avec son numéro (la ligne 1 est celle des en-têtes), les autres lignes sont importées. Colonne obligatoire absente (y compris `date_naissance`), fichier trop long : message « Fichier : … ».
- Chaque fiche est créée dans sa propre transaction et journalisée (journal des actions) comme une saisie manuelle.
- Le rapport (créés, doublons ignorés, erreurs ; 15 lignes de détail au plus) s'affiche à l'écran à la fin de l'import.

## Exemple (données fictives)

```
matricule,nom,postnom,prenom,sexe,date_naissance,telephone,email,categorie,grade,fonction,statut,date_entree,service,faculte
,Exemple,Fictif,Premier,M,01/01/1980,,exemple1@exemple.invalid,Enseignant,,Fonction fictive,Titulaire,01/10/2015,Service fictif,
,Exemple,Fictive,Seconde,F,02/02/1985,,,Agent administratif,,,,01/10/2018,,Faculté fictive
```

(`Enseignant`, `Titulaire`… sont à remplacer par les valeurs réellement paramétrées.)
