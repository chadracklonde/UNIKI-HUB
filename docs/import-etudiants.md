# Importer la liste des étudiants (module M1)

Écran **Étudiants → Importer (Excel)**, réservé à la scolarité, au super administrateur et au Service Numérique. Fichier Excel (`.xlsx`) ou CSV, 5 Mo au plus. Une ligne = un étudiant et son inscription pour l'année académique choisie.

Première ligne = en-têtes, dans cet ordre ou non :

| Colonne | Obligatoire | Remarque |
| --- | --- | --- |
| `matricule` | si aucun format n'est défini | sinon généré d'après le réglage `matricule_etudiant_format` |
| `nom` | oui | |
| `postnom`, `prenom` | non | |
| `sexe` | oui | `M` ou `F` |
| `date_naissance` | non | `JJ/MM/AAAA` |
| `lieu_naissance`, `province_origine`, `telephone`, `email` | non | |
| `faculte` | oui | sigle ou nom, tel que saisi dans le paramétrage |
| `departement` | non | seulement pour les auditoires rattachés à un département |
| `auditoire` | oui | intitulé ou niveau (ex. `Licence 1` ou `L1`) |

Faculté, département et auditoire doivent exister dans le paramétrage : l'import n'en crée jamais.

**Doublons** (ignorés, jamais écrasés) : même matricule, ou même nom + postnom + prénom + date de naissance, y compris deux fois dans le même fichier. **Erreurs** : la ligne est refusée avec son numéro, les autres lignes sont importées. Le fichier envoyé est supprimé du serveur après l'import.

## Format du matricule (réglage du super administrateur)

Réglage `matricule_etudiant_format` (écran Réglages). Éléments reconnus : `{SIGLE}` (sigle de la faculté), `{ANNEE}` (année de début de l'année académique), `{SEQ:n}` (compteur sur n chiffres, qui repart de 1 pour chaque préfixe identique). Exemple : `{SIGLE}-{ANNEE}-{SEQ:4}` donne `DR-2026-0001`. Le format doit contenir `{SEQ:n}` ; sinon il est ignoré et le matricule se saisit à la main. **Décision de Chadrack : les matricules sont saisis à la main, aucun format n'est imposé.** Le réglage reste vide (saisie obligatoire) ; le générateur est facultatif et ne sert que si le super administrateur renseigne un format.
