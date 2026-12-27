# Cahier des charges – Uniki Hub, plateforme numérique de l'Université de Kindu

*Projet de version 1, établi par le Service Numérique (Chadrack Tambwe Londe) – 6 décembre 2026. Les éléments marqués « à confirmer » attendent une décision.*

## 1. Contexte et objectifs

Le Comité de gestion ne dispose pas aujourd'hui d'une vue fiable et immédiate des effectifs réels (étudiants et personnel) ni de l'état du paiement des frais académiques. Les informations sont dispersées, mises à jour à la main et difficiles à recouper.

Cette plateforme unique portera le nom d'Uniki Hub et regroupera les modules décrits plus bas. Objectifs du projet :

- Disposer d'une **base de données unique** des étudiants et de tout le personnel de l'Université (scientifique et administratif).
- Donner au Comité les **effectifs en temps réel** et un suivi des **frais académiques** (tranches payées, reste à payer).
- Offrir à chaque étudiant un **espace personnel** pour consulter son statut et déposer les scans de ses reçus.
- Faciliter le travail de l'institution financière partenaire et du service de validation des reçus, déjà en place.

## 2. Périmètre

| Module | Contenu | Priorité |
| --- | --- | --- |
| M1. Situation des étudiants | Fiches, inscriptions, facultés et promotions, statut | Haute |
| M2. Situation du personnel | Personnel scientifique et administratif : fiches, matricule, statut, service | Haute |
| M3. Frais académiques | Tranches, paiements, reste à payer, reçus | Haute |
| M4. Espace personnel de l'étudiant | Connexion, consultation du statut, dépôt des reçus | Moyenne |
| M5. Tableau de bord du Comité | Effectifs et recouvrement en temps réel, exports | Haute |

Hors périmètre de la version 1 (à confirmer) : notes et résultats, horaires de cours, bibliothèque, paie des agents.

Le module M0 (paramétrage par le super administrateur) est transversal : tout ce qui y est défini se répercute dans les modules M1 à M5. Le module M6 (assistant et connexion MCP) est optionnel et prévu après la version 1.

## 3. Utilisateurs et rôles

- **Super administrateur** : paramètre toute la plateforme (facultés, auditoires, frais, tranches, frais connexes, comptes et rôles) ; ses réglages se répercutent partout.
- **Comité de gestion** : consultation du tableau de bord, exports.
- **Service Numérique** : administration technique, comptes, sauvegardes.
- **Secrétariats et scolarité** : saisie et mise à jour des fiches.
- **Service de contrôle et de validation des reçus** : import des données financières, validation des reçus.
- **Étudiant** : consultation de sa propre fiche, dépôt de ses reçus.
- **Chef de service** : liste du personnel de son service (matricule, statut, fonction).
- **Membre du personnel** (scientifique ou administratif) : consultation de sa propre fiche (à confirmer).

Chaque rôle ne voit que ce dont il a besoin. Toute modification est journalisée (qui, quand, quoi).

## 4. Exigences fonctionnelles

### M0. Paramétrage par le super administrateur

- F0.1 Ajouter, modifier et désactiver les facultés (nom, sigle) et leurs départements.
- F0.2 Ajouter les auditoires de chaque faculté (intitulé et niveau d'études) et fixer leur ordre.
- F0.3 Définir, pour chaque faculté et chaque année académique, le montant total des frais de l'année, avec la possibilité d'un montant propre à un auditoire.
- F0.4 Ajouter autant de tranches que nécessaire (numéro, montant, date limite) ; le total des tranches doit égaler le montant total.
- F0.5 Ajouter des frais connexes (libellé, montant, devise, faculté ou auditoire concerné) ; ils sont obligatoires pour les étudiants concernés et ponctuels (payés une seule fois).
- F0.6 Gérer les années académiques, les services, les catégories du personnel (ajoutées, renommées ou désactivées librement, sans liste figée dans le code), les comptes et les rôles, ainsi que les devises (USD et CDF) et le taux de change.
- F0.7 Toute modification se répercute dans les autres modules (fiches, reste à payer, tableau de bord) sans toucher au code ; les années passées gardent leurs montants d'origine.
- F0.8 Fonctions réservées au super administrateur, chaque changement étant journalisé.

### M1. Situation des étudiants

- F1.1 Créer, modifier et archiver la fiche d'un étudiant (identité, matricule, faculté, département, promotion, année, statut).
- F1.2 Importer en masse la liste existante (Excel) avec contrôle des doublons.
- F1.3 Gérer les statuts : inscrit, non réinscrit, abandon, diplômé.
- F1.4 Rechercher et filtrer par faculté, promotion, statut, sexe, province d'origine.
- F1.5 Conserver l'historique du parcours année après année.

### M2. Situation du personnel

- F2.1 Fiche de chaque membre du personnel (identité, matricule, catégorie, grade, statut, fonction, faculté ou service, date d'entrée).
- F2.2 Distinguer le personnel scientifique (enseignants permanents, visiteurs, assistants, chercheurs) et le personnel administratif. Les catégories sont paramétrées par le super administrateur (F0.6) : il peut en ajouter à tout moment, et les listes, filtres et statistiques en tiennent compte automatiquement.
- F2.3 Rattacher chaque membre du personnel à son service ou à sa faculté, et affecter les enseignants à des cours et à des promotions (à confirmer).
- F2.4 Liste du personnel de chaque service (matricule, statut, fonction), consultable par son chef de service et exportable ; liste générale pour le Comité.

### M3. Frais académiques

- F3.1 Appliquer à chaque étudiant les frais définis en M0 : montant total de l'année, tranches et frais connexes, selon sa faculté et son auditoire.
- F3.2 Importer les paiements transmis par l'institution financière via le service de contrôle.
- F3.3 Rapprocher chaque paiement de l'étudiant concerné (matricule ou référence du reçu).
- F3.4 Calculer pour chacun les tranches payées et le reste à payer, en USD (devise de référence), chaque paiement en CDF étant converti au taux de la période du paiement.
- F3.5 Signaler les écarts : paiement sans étudiant, reçu sans paiement, montant inattendu.

### M4. Espace personnel de l'étudiant

- F4.1 Identifiant et mot de passe propres à chaque étudiant, avec réinitialisation sécurisée.
- F4.2 Consultation de sa fiche, de son statut et de sa situation financière.
- F4.3 Dépôt du scan ou de la photo de son reçu, avec suivi : en attente, validé, rejeté (motif).
- F4.4 Utilisable sur téléphone, avec des pages légères.

### M5. Tableau de bord du Comité

- F5.1 Effectifs en temps réel : étudiants, personnel scientifique, personnel administratif, par faculté, service et statut.
- F5.2 Recouvrement des frais : montant attendu, perçu, reste, par faculté.
- F5.3 Évolution par année académique.
- F5.4 Export Excel et PDF pour les réunions.

### M6 (optionnel, après la version 1). Assistant et connexion MCP

- F6.1 Serveur MCP en lecture seule exposant des données agrégées : effectifs et recouvrement par faculté.
- F6.2 Un jeton d'accès par outil, chaque appel étant journalisé.
- F6.3 Pas d'accès aux fiches individuelles sans décision du Comité.
- F6.4 Mise en service seulement après la version 1 et la validation du Comité.

## 5. Données principales

- Étudiant, Membre du personnel (scientifique ou administratif), Service, Faculté, Département, Année académique.
- **Promotion = auditoire** : c'est la même notion (L1, L2, L3, M1, M2…). Chaque faculté a ses départements (facultatifs pour certains auditoires) ; à l'inscription, l'étudiant choisit sa faculté, puis son département si applicable, puis son auditoire.
- Auditoire, Frais (par faculté et année), Tranche, Frais connexe, Paiement, Reçu (fichier et statut de validation).
- Utilisateur, Rôle, Journal des actions.

Les données personnelles sont limitées à ce qui est nécessaire et protégées (voir section 6).

## 6. Exigences non fonctionnelles

- **Sécurité** : mots de passe chiffrés, accès par rôle, journal des actions, sauvegardes automatiques régulières, copie hors site.
- **Confidentialité** : un étudiant ne voit que ses données ; les reçus ne sont accessibles qu'aux personnes autorisées.
- **Connexion limitée** : pages légères ; fonctionnement dégradé acceptable en cas de coupure (à confirmer selon le mode d'hébergement).
- **Hébergement** : version 1 sur l'hébergement mutualisé LWS existant (formule Starter, 200 Go, 10 bases MySQL, valable jusqu'au 13-10-2029) ; un VPS sera à prévoir si la charge augmente (à confirmer).
- **Technologie** : application web Laravel (PHP) avec Filament pour l'administration, base MySQL, extensions Spatie pour les rôles et le journal des actions. WordPress reste réservé au site public. À vérifier sur LWS : PHP 8.2 ou plus, accès SSH.
- **Maintenance** : documentation, formation de l'équipe, code et données restant la propriété de l'Université.
- **Langue** : interface en français.

## 7. Intégrations

- Données de l'institution financière partenaire, transmises par le service de contrôle (import de fichier au départ).
- Site web de l'Université et plateforme des alumni : lien avec le statut « diplômé » (à confirmer).

## 8. Calendrier proposé

Mise en œuvre estimée à 10 à 12 mois, en trois phases (à confirmer) :

1. **Phase 1 (mois 1 à 4)** : analyse détaillée, base de données, modules M1 et M2, import des listes existantes.
2. **Phase 2 (mois 5 à 8)** : module M3 frais académiques, tableau de bord M5.
3. **Phase 3 (mois 9 à 12)** : espace étudiant M4, formation, test avec une faculté pilote, déploiement général.

## 9. Points à trancher par le Comité

- Hébergement : valider l'hébergement mutualisé LWS pour la version 1, et le passage à un VPS si besoin.
- Budget et ressources : voir le budget de l'année 2026-2027 en annexe (non encore fourni).
- Rôle de Freddy Moussa et d'Emmanuel Njadi dans le projet.
- Besoin d'un appui externe (développeur) ou réalisation par le service.
- Faculté pilote.
- Accès de chaque membre du personnel à sa propre fiche.
- Matricules du personnel : un préfixe propre à chaque catégorie, défini par le super administrateur (le reste de la numérotation et le format des matricules étudiants restent à préciser). Les catégories du personnel ne sont plus à trancher : il les crée lui-même.
- Taux de change : saisis à la main par le super administrateur, avec une période de validité (ils varient selon les périodes et les années). La devise de référence du reste à payer est le USD ; chaque paiement est converti au taux de la période de sa date.

## 10. Validation

Fait à Kindu, le 6 décembre 2026

**Chadrack Tambwe Londe**, Chef du Service Numérique, Webmaster et assistant numérique du Recteur
