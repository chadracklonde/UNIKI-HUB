# Cahier des charges – Uniki Hub, plateforme numérique de l'Université de Kindu

*Projet de version 1, établi par le Service Numérique (Chadrack Tambwe Londe) – 6 décembre 2026. Les éléments marqués « à confirmer » attendent une décision.*

## 1. Contexte et objectifs

Le Comité de gestion ne dispose pas aujourd'hui d'une vue fiable et immédiate des effectifs réels (étudiants et personnel) ni de l'état du paiement des frais académiques. Les informations sont dispersées, mises à jour à la main et difficiles à recouper.

Cette plateforme unique portera le nom d'Uniki Hub et regroupera les cinq modules décrits plus bas. Objectifs du projet :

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

## 3. Utilisateurs et rôles

- **Comité de gestion** : consultation du tableau de bord, exports.
- **Service Numérique** : administration technique, comptes, sauvegardes.
- **Secrétariats et scolarité** : saisie et mise à jour des fiches.
- **Service de contrôle et de validation des reçus** : import des données financières, validation des reçus.
- **Étudiant** : consultation de sa propre fiche, dépôt de ses reçus.
- **Chef de service** : liste du personnel de son service (matricule, statut, fonction).
- **Membre du personnel** (scientifique ou administratif) : consultation de sa propre fiche (à confirmer).

Chaque rôle ne voit que ce dont il a besoin. Toute modification est journalisée (qui, quand, quoi).

## 4. Exigences fonctionnelles

### M1. Situation des étudiants

- F1.1 Créer, modifier et archiver la fiche d'un étudiant (identité, matricule, faculté, département, promotion, année, statut).
- F1.2 Importer en masse la liste existante (Excel) avec contrôle des doublons.
- F1.3 Gérer les statuts : inscrit, non réinscrit, abandon, diplômé.
- F1.4 Rechercher et filtrer par faculté, promotion, statut, sexe, province d'origine.
- F1.5 Conserver l'historique du parcours année après année.

### M2. Situation du personnel

- F2.1 Fiche de chaque membre du personnel (identité, matricule, catégorie, grade, statut, fonction, faculté ou service, date d'entrée).
- F2.2 Distinguer le personnel scientifique (enseignants permanents, visiteurs, assistants, chercheurs) et le personnel administratif (autres catégories à confirmer).
- F2.3 Rattacher chaque membre du personnel à son service ou à sa faculté, et affecter les enseignants à des cours et à des promotions (à confirmer).
- F2.4 Liste du personnel de chaque service (matricule, statut, fonction), consultable par son chef de service et exportable ; liste générale pour le Comité.

### M3. Frais académiques

- F3.1 Définir par faculté et par année les frais et leurs tranches.
- F3.2 Importer les paiements transmis par l'institution financière via le service de contrôle.
- F3.3 Rapprocher chaque paiement de l'étudiant concerné (matricule ou référence du reçu).
- F3.4 Calculer pour chacun les tranches payées et le reste à payer.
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

## 5. Données principales

- Étudiant, Membre du personnel (scientifique ou administratif), Service, Faculté, Département, Promotion, Année académique.
- Frais (par faculté et année), Tranche, Paiement, Reçu (fichier et statut de validation).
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
- Catégories exactes du personnel (scientifique, administratif, technique, autres) et règle de numérotation des matricules.

## 10. Validation

Fait à Kindu, le 6 décembre 2026

**Chadrack Tambwe Londe**, Chef du Service Numérique, Webmaster et assistant numérique du Recteur
