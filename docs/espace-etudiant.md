# Espace étudiant (module M4)

Pages légères (Blade, une seule feuille de style de 6 Ko, **aucun JavaScript**, aucune police ni image externe) sous `/etudiant`, pensées pour un téléphone et une connexion limitée. Hors de Filament : l'étudiant n'a **pas** accès au panneau `/admin`.

| Page | Adresse | Contenu |
| --- | --- | --- |
| Connexion | `/etudiant/connexion` | matricule + mot de passe |
| Ma fiche | `/etudiant` | identité (lecture seule), inscription actuelle, parcours |
| Situation financière | `/etudiant/situation` | par année : frais, déjà payé, reste à payer (USD), tranches payées, frais connexes, messages en langage clair |
| Paiements et reçus | `/etudiant/paiements` | paiements rapprochés (+ reçu officiel PDF), reçus déposés avec leur statut (en attente, validé, rejeté + motif) |
| Déposer un reçu | `/etudiant/recus/deposer` | formulaire de dépôt |
| Mot de passe | `/etudiant/mot-de-passe` | changement (obligatoire à la première connexion) |
| Mot de passe oublié | `/etudiant/mot-de-passe-oublie` | demande d'un lien par e-mail (matricule) |
| Nouveau mot de passe | `/etudiant/mot-de-passe/reinitialiser/{jeton}` | page ouverte par le lien reçu par e-mail |

## Connexion (F4.1) : choix et sécurité

- **Identifiant : le matricule** (insensible à la casse), avec le mot de passe. Pas l'e-mail : tous les étudiants n'en ont pas, et l'adresse e-mail technique du compte (`etudiant-<id>@etudiants.uniki-hub.invalid`) n'a aucun usage. Le matricule est l'identifiant que l'étudiant connaît déjà.
- **Aucune fuite sur l'existence d'un compte** : matricule inconnu, fiche sans compte, mauvais mot de passe, compte étranger à l'espace étudiant donnent le même message (« Matricule ou mot de passe incorrect. ») et le même temps de réponse (vérification de hachage factice). Seul un étudiant qui donne le **bon** mot de passe d'un compte désactivé est informé que le compte est désactivé.
- **Limitation des tentatives** : 5 échecs en 15 minutes par couple (matricule saisi, adresse IP), et 20 par adresse IP ; le blocage s'applique aussi aux matricules inexistants. Le changement de mot de passe est limité à 5 essais.
- **CSRF** sur tous les formulaires (419 sans jeton), session régénérée à la connexion, pas de « se souvenir de moi » (téléphones partagés), pages jamais mises en cache (`no-store`), `X-Frame-Options: DENY`, `script-src 'none'` (aucun script autorisé).
- **Mots de passe** hachés (bcrypt) ; jamais écrits dans le journal. *(Correction au passage : le journal des modifications de `users` enregistrait jusqu'ici l'empreinte du mot de passe ; elle est maintenant exclue.)*
- **Journal** (`activity_log`, journal « espace_etudiant ») : connexion, mot de passe oublié (demande, réinitialisation), échec de connexion sur un compte existant, blocage, déconnexion, changement de mot de passe, dépôt de reçu, téléchargement d'un reçu officiel, création et réinitialisation de compte (avec l'adresse IP quand elle est connue).
- Comptes désactivés (`users.actif = false`) : connexion refusée, session coupée à la requête suivante. Fiche archivée : plus d'accès.

## Comptes : création et réinitialisation par l'administration

La **première connexion** passe toujours par la scolarité ; le **mot de passe oublié** peut se faire par e-mail (section suivante) ou, à défaut d'adresse e-mail sur la fiche, par la scolarité :

- **Scolarité, super administrateur et Service Numérique** : *Scolarité → Étudiants → Ouvrir la fiche → « Créer le compte de l'étudiant »* (ou « Réinitialiser le mot de passe »). Un mot de passe temporaire **aléatoire** (10 caractères, sans caractères ambigus) s'affiche **une seule fois** en haut de la page ; il n'est ni en base, ni en cache, ni en session, ni dans le journal. À remettre à l'étudiant en main propre. « Masquer » ou un rechargement l'efface.
- **Service Numérique** (accès SSH) : `php artisan etudiants:compte MATRICULE` (même effet, mot de passe affiché une fois dans le terminal). Le Service Numérique a aussi les mêmes droits que le super administrateur dans le panneau (voir « Rôles et droits » ci-dessous).
- Un compte à la fois : **aucune création en masse**, aucun mot de passe par défaut. À sa première connexion, l'étudiant doit choisir un mot de passe (10 caractères au moins, lettres et chiffres, différent du temporaire et du matricule) ; les autres appareils connectés sont déconnectés.
- Un compte lié à une fiche mais portant d'autres rôles (ex. administrateur) n'est jamais réinitialisé par cette action.

## Mot de passe oublié par e-mail

Page **« Mot de passe oublié ? »** sur la connexion : l'étudiant saisit son **matricule**. L'e-mail utilisé est celui de la **fiche** de l'étudiant (colonne *E-mail* de *Scolarité → Étudiants*), jamais l'adresse technique du compte (`etudiant-<id>@etudiants.uniki-hub.invalid`). Tous les étudiants n'ont pas d'e-mail : sans adresse valide sur la fiche, rien n'est envoyé et l'étudiant passe par la scolarité ou le Service Numérique (décision confirmée par Chadrack : seuls les étudiants ayant un e-mail sur leur fiche utilisent ce parcours).

- **Réponse toujours identique** : le même message (« Si ce matricule correspond à un compte actif avec une adresse e-mail enregistrée, un lien vient de lui être envoyé… Sans nouvelle dans quelques minutes, contactez la scolarité ») s'affiche, que le matricule existe ou non, que la fiche ait un e-mail ou non, que le compte soit actif ou désactivé. La recherche et l'envoi se font **après** l'envoi de la réponse (`defer`) : la durée visible ne dépend pas de l'existence du compte ni de la lenteur du serveur de courrier. *Limite : si l'hébergement n'envoie pas la réponse avant la fin du script (pas de FastCGI / LiteSpeed), la latence du serveur de courrier peut rester mesurable ; un hachage factice égalise au moins le reste.*
- **Lien à usage unique, valable 60 minutes**, de la forme `/etudiant/mot-de-passe/reinitialiser/<jeton>` : il ne contient **que** le jeton (ni matricule, ni identifiant). Pour s'en servir, l'étudiant saisit aussi son matricule, puis un nouveau mot de passe (mêmes règles que le reste de l'espace : 10 caractères au moins, lettres et chiffres, différent du matricule). Le jeton est **stocké haché** (courtier de mots de passe de Laravel, fournisseur `etudiants`, table `password_reset_tokens`) et supprimé dès l'utilisation. Jeton faux, expiré, déjà utilisé, matricule qui ne correspond pas : **une seule et même erreur**.
- **Limitation des tentatives** (comptée que le matricule existe ou non) : 10 demandes par 15 minutes et par adresse IP ; 3 demandes par heure et par matricule (au-delà, la demande est ignorée sans changer la réponse) ; une demande par minute au plus qui génère un lien ; 5 échecs de réinitialisation par 15 minutes et par adresse IP.
- **Après la réinitialisation** : le mot de passe temporaire éventuel est remplacé (plus d'obligation de le changer), les sessions ouvertes ailleurs sont coupées ; l'étudiant se connecte ensuite normalement.
- **Journal** (`espace_etudiant`) : « Demande de réinitialisation du mot de passe par e-mail », « … sans suite » (fiche sans e-mail valide), « Mot de passe réinitialisé par e-mail », « … refusée (lien invalide ou expiré) », avec l'adresse IP. **Jamais** le jeton, le lien, l'adresse e-mail ni un mot de passe.
- **E-mail** : texte brut, en français, sobre (sujet « Uniki Hub – nouveau mot de passe »), envoyé immédiatement (aucune file d'attente). Avec `MAIL_MAILER=log` (développement), le message complet, **lien compris**, est écrit dans `storage/logs/laravel.log` : ne jamais utiliser ce pilote en production. Réglage SMTP à faire sur LWS : voir `docs/deploiement-lws.md`.

## Rôles et droits

| Rôle | Dans l'administration | Comptes étudiants |
| --- | --- | --- |
| `super_admin`, `service_numerique` | **mêmes droits, tout le panneau** (paramétrage, comptes et rôles, étudiants, personnel, finances, tableau de bord et exports) | créer / réinitialiser ; `php artisan etudiants:compte` |
| `scolarite` | étudiants (fiche, situation et paiements en lecture) | **créer / réinitialiser** depuis la fiche |
| autres rôles | inchangés | aucun droit |

Le test unique est `User::estAdministrateur()` (super_admin **ou** service_numerique) ; aucun contrôle ne teste `super_admin` directement (`tests/Feature/AccesParRoleTest.php` le vérifie et décrit la matrice complète par rôle).

## Isolation : « un étudiant ne voit que ses données »

- Aucune route de l'espace ne prend d'identifiant d'étudiant, d'inscription ou de reçu ; l'étudiant est **déduit de la session** (`users.id → etudiants.user_id`) par le middleware `EspaceEtudiant`. Un paramètre d'URL ou de formulaire n'y change rien.
- Le rôle `etudiant` + compte actif + fiche non archivée sont exigés ; sinon : message clair (« compte non rattaché à une fiche, contactez la scolarité »). Tous les autres rôles reçoivent 403 sur `/etudiant/*`, et l'étudiant 403 sur `/admin`.
- **Reçu officiel PDF** (`/etudiant/paiements/{n}/recu-officiel`) : le paiement est cherché parmi les seuls paiements rapprochés et non annulés de l'étudiant connecté. Paiement d'un autre, inexistant, en écart, annulé ou sans étudiant : **la même réponse 404**.
- **Fichier d'un reçu** (`/recus/{n}/fichier`, M3) : connexion obligatoire (un visiteur est renvoyé à la connexion étudiante, qu'il y ait un reçu ou non) ; pour un étudiant, reçu d'un autre et reçu inexistant donnent la même réponse 404 (pas d'énumération des identifiants) ; le personnel sans droit reçoit 403. Le fichier est servi avec `nosniff` et une politique qui interdit tout script.

## Dépôt d'un reçu (F4.3)

Champs : fichier, référence du reçu, montant, devise (devises actives), date du reçu (pas dans le futur), frais concerné (facultatif : une tranche ou un frais connexe de **sa dernière inscription**, vérifié côté serveur). Le reçu est créé **en attente**, toujours au nom de l'étudiant connecté (aucun champ « étudiant » dans le formulaire ; `statut`, `paiement_id`, etc. envoyés par un formulaire truqué sont ignorés). Il n'est **pas** rapproché ici : le service de contrôle le traite dans *Finances → Reçus*, et M3 le rattache automatiquement au paiement dont la référence correspond.

- **Deux moyens d'envoi, une seule pièce** (décision de Chadrack : photo OU PDF/scan, partout) : un champ **« Prendre une photo »** (`<input type="file" name="photo" accept="image/*" capture="environment">`, ouvre l'appareil photo arrière sur téléphone) et un champ **« Choisir un fichier (photo ou PDF) »** (`name="fichier" accept="image/*,application/pdf"`, **sans** `capture`, car cet attribut peut empêcher de choisir un PDF sur certains téléphones). Aucun des deux n'est obligatoire à lui seul : le serveur exige **exactement une pièce** (aucune → « Joignez la photo ou le PDF de votre reçu » ; les deux → « Envoyez une seule pièce »). Sans JavaScript ; les deux champs sont dans un groupe (`fieldset`/`legend`), chacun a son `label` et son aide reliée (`aria-describedby`). Les attributs `accept` et `capture` ne sont que des **aides côté navigateur** : le serveur vérifie toujours le contenu réel du fichier, quel que soit le champ utilisé (mêmes contrôles : voir ci-dessous). *Le comportement exact de `capture` varie selon le navigateur : à vérifier sur de vrais téléphones.*
- **Types acceptés** : JPEG, PNG, WebP et PDF, vérifiés sur le **contenu** du fichier (pas sur l'extension ni sur le type annoncé par le navigateur). Un nom en `.php` est refusé d'emblée. **Taille maximale : 5 Mo** (`DepotRecu::TAILLE_MAX_KO`) ; sur l'hébergement, `upload_max_filesize` et `post_max_size` doivent être au moins à 6 Mo.
- **Stockage** : disque privé (`storage/app/private/recus/<étudiant>/<40 caractères aléatoires>.<jpg|png|webp|pdf>`), l'extension venant du type réel ; jamais dans `public/`.
- **Images réduites avec GD** : côté le plus long ramené à 1 600 px, ré-encodées en JPEG (qualité 80, fond blanc, orientation des photos de téléphone appliquée). Cela supprime aussi les métadonnées (position GPS). Les photos de plus de 16 millions de pixels ne sont pas décodées (mémoire de l'hébergement mutualisé) : elles sont conservées telles quelles. Les PDF sont conservés tels quels.
- **Double envoi** : refus du même fichier (empreinte SHA-256) ou de la même référence (sans tenir compte de la casse) parmi les reçus **non rejetés** ; un reçu rejeté peut être redéposé corrigé. Si la référence appartient à un autre étudiant, le message ne dit pas à qui. Verrou sur la fiche contre le double clic. Limite : 12 dépôts par heure et par étudiant.

## Reçu officiel PDF (F4.4)

Pour tout paiement **rapproché et non annulé** : PDF (DomPDF, format A5) aux couleurs de l'Université (bleu `#0D1C9E`, jaune `#FFE600`, logo) avec numéro de reçu, matricule, nom, année, auditoire, date, référence du paiement, montant dans la devise d'origine et, si converti, l'équivalent USD (même conversion que le reste à payer, `SituationFinanciere::enReference`).

**Numéro du reçu** : `<préfixe><identifiant du paiement sur 6 chiffres>`, stable, par exemple `UNIKI-000123`. Le préfixe est le réglage `recu_officiel_prefixe` (*Administration → Réglages*). `php artisan db:seed --force` le crée avec la valeur `UNIKI-` **seulement s'il n'existe pas** : une valeur existante, même vide ou modifiée, n'est jamais remplacée. *Sur une installation où le réglage existait déjà vide, le renseigner à la main dans Réglages.* « UNIKI- » est une valeur par défaut **à confirmer par Chadrack** ; aucune migration ne l'impose.

## Situation financière affichée

Tous les montants viennent de `App\Services\SituationFinanciere` (aucun recalcul dans l'espace étudiant). Les alertes du service sont traduites : un frais en devise non convertible → « le total attendu peut être incomplet » ; un paiement exclu faute de taux → « n'est pas encore compté dans le total payé ». Les paiements **en écart ou annulés** ne sont pas montrés (motifs internes) ; ils n'entrent pas non plus dans le calcul.

## Accessibilité : ce qui est vérifié, ce qui ne l'est pas

**Vérifié automatiquement à chaque `php artisan test`** (`tests/Feature/M4AccessibiliteTest.php`) : langue de la page (`lang="fr"`), un titre `<title>` propre à chaque page (aucun doublon), un seul `h1` et un seul `main` par page, lien d'évitement « Aller au contenu », pied de page déclaré comme repère (`footer`), menu nommé avec la page courante marquée (`aria-current`), chaque champ de formulaire relié à son `label` (id unique), champs en erreur marqués `aria-invalid` et reliés à leur message (`aria-describedby`), résumé d'erreurs du dépôt de reçu (`role="alert"`) avec un lien vers chaque champ fautif.

**Audité une fois avec axe-core 4.x** (règles WCAG 2.0/2.1/2.2 A et AA + bonnes pratiques ; Chromium via Playwright ; base SQLite fictive ; largeurs 390 px et 1280 px) sur la connexion, la fiche, la situation financière, les paiements et reçus, le dépôt de reçu et le changement de mot de passe, **y compris les états d'erreur** de ces formulaires : 18 pages/états sur 2 largeurs. Avant correction : 1 règle violée (`region` : le pied de page était hors de tout repère) sur chacune des 18 pages/états ; après : **0 violation**. Le contraste des couleurs (texte, badges, messages) est contrôlé par axe et ne signale rien. L'audit n'est pas rejoué automatiquement dans la CI : à refaire après un changement de présentation.

**Non vérifié, à tester par une personne** : lecture au lecteur d'écran (NVDA, TalkBack, VoiceOver) ; un audit automatisé ne détecte qu'une partie des problèmes et ne dit rien de la clarté des libellés, de l'ordre de lecture réel ni de l'utilisabilité ; navigation complète au clavier seul et ordre de focus (l'ordre suit l'ordre du document, sans `tabindex` positif, mais il n'a pas été parcouru à la main) ; zoom à 200 % et texte agrandi sur un vrai téléphone ; mode contraste élevé ; formulaire de dépôt avec les deux champs « Prendre une photo » et « Choisir un fichier » (attributs `capture` et `accept` présents et testés côté serveur, mais jamais essayés sur un vrai téléphone) ; pages d'erreur (403, 404, 419) et le reçu officiel PDF (non balisé pour l'accessibilité). Le panneau d'administration Filament n'a pas été audité.

## Police et langue

- **Espace étudiant** : police système uniquement (aucun fichier de police, rien à télécharger), choix conservé pour la légèreté.
- **Panneau d'administration** : Plus Jakarta Sans est **hébergée dans l'application** (`public/fonts/plus-jakarta-sans/`, licence SIL OFL 1.1 jointe dans `OFL.txt`), chargée par le fournisseur local de Filament (`AdminPanelProvider`). Formats woff2 seulement, sous-ensembles latin et latin étendu, graisses 400, 500, 600 et 700 : 86 316 octets au total (48 496 pour le latin seul) ; le navigateur ne télécharge que les fichiers dont il a besoin et les met en cache. Si les fichiers ne se chargent pas, le texte reste lisible dans la police système (`font-display: swap`, repli `system-ui`). Les avatars par défaut sont aussi générés localement (initiales en SVG) : le service externe ui-avatars.com de Filament n'est plus appelé. **Au déploiement, `public/fonts/plus-jakarta-sans/` doit être envoyé avec le reste de `public/`.**
- Les PDF (reçu officiel, tableau de bord) gardent DejaVu Sans, fournie avec DomPDF (DomPDF ne lit pas le woff2).
- **Messages en français** : `lang/fr/` (validation, auth, mots de passe, pagination) avec les noms de champs lisibles (`attributes`). `tests/Feature/MessagesFrancaisTest.php` vérifie qu'aucune clé n'est oubliée et que les cas typiques (champ obligatoire, e-mail invalide, taille de fichier, doublon…) donnent un message français.

## Hors périmètre

Paiement en ligne, notifications SMS ou autres e-mails que le lien de mot de passe oublié, notes et horaires, application mobile native.
