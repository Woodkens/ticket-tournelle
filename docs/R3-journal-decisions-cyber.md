# R3 — Journal de décisions cyber · Ticket'Tournelle

Binôme : William Matondo Ngongo · Woodkens Guervil. Une entrée par choix notable, technique ou cyber, ajoutée avec la skill `/decision`. Les entrées ne sont jamais modifiées : une décision qui change donne une nouvelle entrée. Rendu R3 du tableau de suivi : journal remis **clos** en fin de S9.

> **Fichiers renommés le 28/11/2026**, pour reprendre les intitulés du tableau de suivi du prof. Les entrées écrites avant cette date citent les anciens noms ; elles ne sont pas modifiées.
>
> | Ancien nom | Nouveau nom |
> | --- | --- |
> | `docs/journal-decisions.md` | `docs/R3-journal-decisions-cyber.md` |
> | `docs/R2-exigences-non-fonctionnelles.md` | `docs/R2-fiche-exigences-non-fonctionnelles.md` |
> | `docs/recette/test-restauration.md` | `docs/recette/rapport-test-restauration.md` |
> | `docs/R3-bilan.md` (« bilan R3 ») | `docs/bilan-avancement-S8.md` : un document de travail, pas un rendu |

### D-01 — Debian 13 plutôt que Debian 12
- **Date** : 14/11/2026
- **Contexte** : la V1.1 du cahier des charges prévoyait Debian 12 avec PHP 8.3 et MariaDB 10.11.
- **Options étudiées** : Debian 12 (support LTS seulement depuis juillet 2026) ; Debian 13 (version stable).
- **Choix** : Debian 13 avec ses paquets par défaut (PHP 8.4, MariaDB 11.8).
- **Justification** : Debian 12 ne reçoit plus le support régulier et fournit PHP 8.2 ; PHP 8.3 y aurait exigé un dépôt tiers. Debian 13 est maintenue jusqu'en 2030.
- **Lien** : ENF-22, CdC V1.2 §7.
- **Auteur** : binôme

### D-02 — Argon2id pour le hachage des mots de passe
- **Date** : 14/11/2026
- **Contexte** : choix de l'algorithme de stockage des mots de passe.
- **Options étudiées** : MD5/SHA1 ; bcrypt ; Argon2id.
- **Choix** : Argon2id (hasher « auto » de Symfony).
- **Justification** : MD5 et SHA1 sont trop rapides et cassables par force brute. Argon2id est volontairement lent et gourmand en mémoire ; bcrypt aurait été acceptable mais tronque les mots de passe au-delà de 72 octets.
- **Lien** : ENF-01, R1 §6.2.
- **Auteur** : binôme

### D-03 — Auteur facultatif dans HISTORIQUE_STATUT
- **Date** : 14/11/2026
- **Contexte** : la clôture automatique après 5 jours ouvrés n'a pas d'auteur humain.
- **Options étudiées** : compte « système » fictif ; auteur facultatif (NULL).
- **Choix** : `id_auteur` NULL = action du système ; cardinalité 0,1 dans le MCD.
- **Justification** : un faux compte système brouillerait l'imputabilité et pourrait être utilisé à mauvais escient ; NULL dit clairement « aucun humain ».
- **Lien** : CdC V1.2 §3 et §6.
- **Auteur** : binôme

### D-04 — Environnement de développement WSL2 + Debian 13
- **Date** : 14/11/2026
- **Contexte** : le poste de développement (Windows 11) n'a que PHP 8.3 via MAMP, sans MariaDB, alors que la stack figée est PHP 8.4 / MariaDB 11.8 sur Debian 13.
- **Options étudiées** : MAMP (PHP 8.3) ; Docker Compose ; WSL2 avec Debian 13.
- **Choix** : WSL2 + Debian 13, pile installée avec apt (php8.4-fpm, nginx, mariadb-server), projet dans `~/ticket-tournelle` côté Linux.
- **Justification** : on développe sur exactement la même pile que le futur serveur du lycée, et chaque commande d'installation est réutilisée telle quelle en S5. MAMP donnerait une autre version de PHP, Docker ajouterait un outil de plus à justifier.
- **Lien** : ENF-22, ENF-32, CdC V1.2 §7, R1 §6.1.
- **Auteur** : Woodkens

### D-05 — Liste minimale de paquets Symfony
- **Date** : 14/11/2026
- **Contexte** : le projet Symfony peut être créé avec le pack complet `webapp` ou à partir du squelette minimal.
- **Options étudiées** : pack `webapp` complet ; squelette + paquets choisis ; squelette seul.
- **Choix** : `symfony/skeleton` 7.4 + twig, security, orm-pack, migrations, form, validator, translation, security-csrf, monolog, asset-mapper ; en développement seulement : maker, phpunit, profiler.
- **Justification** : chaque dépendance est une surface d'attaque (CVE possibles) et doit pouvoir être justifiée à l'oral ; mailer, messenger et 2FA seront ajoutés dans la séance qui en a besoin. Les versions sont figées dans `composer.lock` et vérifiées par `composer audit`.
- **Lien** : ENF-23, R1 §2 (dépendances tierces), CLAUDE.md (stack figée).
- **Auteur** : Woodkens

### D-06 — Le MPD SQL reste la source de vérité du schéma
- **Date** : 14/11/2026
- **Contexte** : le schéma existe déjà dans `docs/ticket_tournelle_mpd.sql`, et Doctrine peut aussi générer le schéma à partir des entités.
- **Options étudiées** : laisser Doctrine générer un schéma à sa façon ; garder le MPD comme référence et y aligner les entités.
- **Choix** : le MPD est la référence ; les entités Doctrine (à partir de S5) reprennent ses noms de tables et de colonnes (`id_ticket`…), la migration le reproduit et `doctrine:schema:validate` vérifie l'accord.
- **Justification** : le MPD a été conçu et validé avec ses contraintes de sécurité (CHECK, RESTRICT, droits SQL) ; un schéma généré automatiquement les perdrait sans qu'on s'en aperçoive.
- **Lien** : CdC V1.2 §6, R1 §4 (moindre privilège), ENF-16.
- **Auteur** : Woodkens

### D-07 — Contrainte TOTP : cohérence en base, obligation dans l'application
- **Date** : 14/11/2026
- **Contexte** : l'ancienne contrainte `ck_admin_totp` laissait croire que la base imposait la 2FA aux administrateurs, ce qu'elle ne faisait pas.
- **Options étudiées** : garder l'ancienne contrainte ; imposer en base un secret TOTP pour tout admin ; ne contrôler en base que la cohérence et imposer l'obligation dans l'application.
- **Choix** : `CONSTRAINT ck_totp_secret CHECK (totp_actif = FALSE OR totp_secret IS NOT NULL)` ; la 2FA obligatoire des admins est imposée par scheb/2fa-bundle en S6.
- **Justification** : un admin doit pouvoir exister avant d'avoir scanné son QR code, donc la base ne peut pas exiger la 2FA ; elle garantit seulement qu'une 2FA active a toujours un secret. Le vrai contrôle se fait au login, côté application.
- **Lien** : ENF-05, CdC V1.2 §7.1, MPD (table utilisateur).
- **Auteur** : Woodkens

### D-08 — Hasher Argon2id déclaré explicitement (complète D-02)
- **Date** : 14/11/2026
- **Contexte** : en testant le projet Symfony 7.4, le hasher « auto » prévu par D-02 a produit des empreintes bcrypt (`$2y$`) et non Argon2id.
- **Options étudiées** : garder « auto » (bcrypt) et corriger les documents ; déclarer `algorithm: argon2id` dans `config/packages/security.yaml`.
- **Choix** : `algorithm: argon2id` explicite, vérifié par un test automatique (`tests/Security/PasswordHasherTest.php`) qui exige le préfixe `$argon2id$`.
- **Justification** : « auto » laisse Symfony choisir et ce choix peut changer d'une version à l'autre ; écrire l'algorithme rend l'exigence ENF-01 explicite et le test la prouve à chaque exécution.
- **Lien** : ENF-01, R1 §6.2, D-02. Documents mis à jour : CLAUDE.md, R1 §6.2, R2 ENF-01.
- **Auteur** : Woodkens

### D-09 — Aucune hiérarchie entre les rôles
- **Date** : 15/11/2026
- **Contexte** : Symfony permet de faire hériter un rôle d'un autre (`role_hierarchy`) ; il fallait décider si ROLE_ADMIN ou ROLE_TECHNICIEN contiennent ROLE_USER.
- **Options étudiées** : hiérarchie complète (admin > technicien > utilisateur) ; technicien hérite seulement d'utilisateur ; aucun héritage.
- **Choix** : aucun héritage ; un compte a un seul rôle, « être connecté » se vérifie avec `IS_AUTHENTICATED_FULLY`, et les Voters appliqueront la matrice en S6/S7.
- **Justification** : dans la matrice §2.1, aucun rôle ne contient tous les droits d'un autre (l'admin ne crée pas de ticket, le technicien n'annule pas, la direction ne voit pas les tickets). Un héritage donnerait donc des droits en trop sans qu'on le voie.
- **Lien** : CdC V1.2 §2.1, C5, R1 §4 (moindre privilège).
- **Auteur** : Woodkens

### D-10 — Jeton CSRF classique (lié à la session) pour la connexion et la déconnexion
- **Date** : 15/11/2026
- **Contexte** : la recette Symfony 7.4 configure par défaut des jetons CSRF « sans état » (`stateless_token_ids`) pour `authenticate` et `logout`.
- **Options étudiées** : garder les jetons sans état (contrôle des en-têtes Origin/Referer et cookie posé en JavaScript) ; jeton classique tiré au hasard et gardé dans la session.
- **Choix** : jeton classique lié à la session pour la connexion et la déconnexion ; la déconnexion se fait uniquement en POST.
- **Justification** : le principe s'explique en une phrase (le serveur compare le jeton du formulaire à celui de la session) et se teste simplement avec un jeton absent ou faux. Le mode sans état dépend d'un script JavaScript que le projet n'a pas.
- **Lien** : R1 §6.1 (protection CSRF), CLAUDE.md (jeton CSRF sur tous les formulaires), `config/packages/csrf.yaml`.
- **Auteur** : Woodkens

### D-11 — Limitation des essais de connexion : comportement standard de Symfony
- **Date** : 15/11/2026
- **Contexte** : ENF-03 demandait de bloquer « le compte et l'adresse IP » après 5 échecs en 15 minutes ; le `login_throttling` de Symfony compte par couple e-mail + IP (5 essais) et par IP seule (25 essais).
- **Options étudiées** : comportement standard de Symfony ; limiteur maison qui verrouille le compte quelle que soit l'adresse IP.
- **Choix** : comportement standard (`max_attempts: 5`, `interval: 15 minutes`), avec le composant officiel `symfony/rate-limiter` ajouté avec l'accord du binôme ; le blocage dure jusqu'à la fin de la fenêtre de 15 minutes.
- **Justification** : verrouiller un compte quelle que soit l'IP permettrait à n'importe qui de bloquer un collègue en tapant 5 fois un faux mot de passe. Le couple e-mail + IP arrête la force brute sans offrir ce moyen de nuire.
- **Lien** : ENF-03, R1 §6.2, US09, R-03. Écart signalé : ENF-03 (R2) et R1 §6.2 mis à jour.
- **Auteur** : Woodkens

### D-12 — Base de test dédiée et compte SQL `tt_test`
- **Date** : 15/11/2026
- **Contexte** : les tests automatiques doivent repartir d'une base vide, mais le compte `tt_app` n'a pas le droit DELETE et ne doit pas l'avoir.
- **Options étudiées** : donner DELETE à `tt_app` ; tests sur SQLite ; base `tickettournelle_test` avec un compte `tt_test` séparé.
- **Choix** : base `tickettournelle_test` créée à partir du MPD et compte `tt_test` (SELECT, INSERT, UPDATE, DELETE sur cette base uniquement), mot de passe dans `.env.test.local` hors Git, le tout créé par `deploy/dev/create-test-db.sh`.
- **Justification** : les tests tournent sur le vrai schéma MariaDB sans affaiblir le compte de l'application ni toucher aux vraies données. Limite connue : le moindre privilège de `tt_app` se vérifie à la main, pas par les tests.
- **Lien** : ENF-16, R1 §4 (moindre privilège), ENF-11, D-06.
- **Auteur** : Woodkens

### D-13 — Certificat auto-signé (openssl) pour le HTTPS du poste de développement
- **Date** : 15/11/2026
- **Contexte** : le login doit être démontré en HTTPS en local, et le cookie de session est marqué Secure.
- **Options étudiées** : mkcert (autorité locale reconnue par le navigateur) ; certificat auto-signé créé avec openssl.
- **Choix** : certificat auto-signé openssl, rangé dans `/etc/ssl` hors du dépôt ; Nginx redirige le port 80 vers le 443 ; HSTS seulement dans le modèle de production.
- **Justification** : aucun outil en plus, et c'est le cas prévu pour le serveur du lycée (H7) : le chiffrement est le même, seul l'avertissement du navigateur diffère. HSTS en développement forcerait HTTPS sur « localhost » pour tous les autres projets du poste.
- **Lien** : ENF-29, ENF-06, ENF-11, CdC V1.2 H7 et C3, R1 annexe.
- **Auteur** : Woodkens

### D-14 — Expiration des sessions par un écouteur de l'application
- **Date** : 15/11/2026
- **Contexte** : ENF-08 impose 30 minutes d'inactivité (15 pour un administrateur) et 8 heures au maximum ; le réglage PHP `gc_maxlifetime` seul ne garantit pas ces délais et ne distingue pas les rôles.
- **Options étudiées** : s'appuyer seulement sur `gc_maxlifetime` ; durée du cookie ; écouteur qui compare l'heure à chaque requête.
- **Choix** : `SessionExpirationSubscriber` note l'heure de connexion et de dernière activité dans la session, puis détruit la session et renvoie vers la connexion si un délai est dépassé (tracé `SESSION_EXPIRED`).
- **Justification** : le nettoyage des sessions par PHP est aléatoire et un cookie peut être rejoué ; seul un contrôle côté serveur à chaque requête est fiable. Le délai par rôle prépare déjà les 15 minutes des administrateurs.
- **Lien** : ENF-08, ENF-09, R1 §6.3, CdC V1.2 §7.2.
- **Auteur** : Woodkens

### D-15 — Pas de compte administrateur avant la TOTP (S6)
- **Date** : 15/11/2026
- **Contexte** : la commande `app:create-user` crée le premier compte en S5, alors que la double authentification des administrateurs n'arrive qu'en S6 (D-07).
- **Options étudiées** : autoriser la création d'un admin dès la S5 ; refuser ROLE_ADMIN jusqu'à la S6.
- **Choix** : la commande refuse ROLE_ADMIN ; le mot de passe est saisi en caché, jamais en argument, avec 12 caractères minimum, différent de l'identifiant, et une solidité estimée sur le serveur (`PasswordStrength`).
- **Justification** : ainsi il n'existe à aucun moment un administrateur protégé par un simple mot de passe. La solidité est calculée localement pour ne dépendre d'aucun service extérieur ; la liste des mots de passe déjà fuités (ENF-02) reste à traiter en S6.
- **Lien** : ENF-02, ENF-05, C5, D-07, CdC V1.2 §7.2.
- **Auteur** : Woodkens

### D-16 — Validation du schéma limitée aux tables déjà mappées
- **Date** : 15/11/2026
- **Contexte** : `doctrine:schema:validate` proposait de supprimer les 8 tables du MPD qui n'ont pas encore d'entité, et signalait un écart permanent sur `journal_audit.date_action` (DATETIME(3)).
- **Options étudiées** : mapper les 10 tables dès la S5 ; ignorer le résultat de la validation ; filtrer les tables comparées (`schema_filter`) et recopier la valeur par défaut telle que Doctrine la lit.
- **Choix** : `schema_filter` limité à `utilisateur` et `journal_audit`, à élargir à chaque séance ; pour `date_action`, la colonne est remplie par MariaDB et le mapping recopie la valeur par défaut lue par Doctrine.
- **Justification** : la validation reste au vert et garde donc son rôle d'alarme si une entité s'écarte du MPD. Doctrine ne connaît pas la précision à la milliseconde : le MPD reste la seule définition exacte.
- **Lien** : D-06, ENF-15, ENF-16, MPD (table journal_audit).
- **Auteur** : Woodkens

### D-17 — Aucun script chargé depuis un CDN (polyfill importmap retiré)
- **Date** : 15/11/2026
- **Contexte** : AssetMapper ajoutait par défaut à chaque page un script de secours (`es-module-shims`) chargé depuis `ga.jspm.io`, pour les navigateurs qui ne connaissent pas les « importmap ».
- **Options étudiées** : garder le script du CDN ; héberger une copie locale du script ; le retirer (`importmap_polyfill: false`).
- **Choix** : script retiré ; un test vérifie que l'écran de connexion, l'accueil et la page 404 ne chargent aucune adresse externe.
- **Justification** : un script venu d'un serveur tiers pourrait être modifié pour voler des sessions, et il révèle à ce tiers qui utilise le site. Les navigateurs visés (versions récentes de Firefox, Chrome, Edge) gèrent les importmap sans aide.
- **Lien** : C3 (pas de service tiers), ENF-26, ENF-29 (CSP en S8), ENF-31, R1 §2 (dépendances tierces).
- **Auteur** : Woodkens

### D-18 — Temps de réponse du login égalisé
- **Date** : 15/11/2026
- **Contexte** : le message d'erreur est générique, mais un e-mail inconnu ou un compte désactivé répondait en 12 ms environ contre 90 ms pour un compte existant, car Argon2id (77 ms mesurés) n'était calculé que dans ce dernier cas.
- **Options étudiées** : ne rien faire ; ajouter une attente fixe ou aléatoire ; calculer une empreinte Argon2id factice quand le mot de passe n'a pas été vérifié.
- **Choix** : `TempsDeReponseConnexionSubscriber` calcule une empreinte Argon2id sur une valeur factice pour un e-mail inconnu ou un compte désactivé, avec les mêmes réglages que les vrais mots de passe.
- **Justification** : sans cela, on devine quels comptes existent avec un simple chronomètre, ce qui annule l'intérêt du message générique. Refaire le vrai calcul suit automatiquement les réglages d'Argon2id, ce qu'une attente fixe ne ferait pas ; le test compte les calculs déclenchés, car mesurer des durées dans un test est instable.
- **Lien** : ENF-03, ENF-01, R1 §2 (page de connexion) et annexe, R-03, D-08.
- **Auteur** : Woodkens

### D-19 — Comptes administrateurs séparés par une adresse e-mail dédiée
- **Date** : 15/11/2026
- **Contexte** : C5 impose un compte administrateur distinct du compte utilisateur de la même personne, alors que l'e-mail est l'identifiant de connexion et qu'il est unique en base.
- **Options étudiées** : ajouter une colonne `identifiant` distincte de l'e-mail ; adresse dédiée par sous-adressage (`prenom.nom+admin@…`) ; alias créé par le lycée (`adm-prenom.nom@…`).
- **Choix** : adresse dédiée, dont la forme est un paramètre de configuration (`app.comptes.motif_email_admin`, sous-adressage par défaut) ; un compte existant ne peut pas être promu administrateur, et l'import CSV n'en crée jamais.
- **Justification** : la contrainte UNIQUE de la base garantit déjà deux comptes séparés, sans toucher au schéma ni à l'écran de connexion, et les e-mails arrivent dans la boîte habituelle. Comme la convention est un réglage, on passe à un alias sans modifier le code si la messagerie du lycée refuse le sous-adressage.
- **Lien** : C5, CdC V1.2 §7.2 et H14 (hypothèse à valider par le MOA), R1 §3.3, `config/services.yaml`.
- **Auteur** : William

### D-20 — Activation par lien, sans mot de passe provisoire
- **Date** : 15/11/2026
- **Contexte** : ENF-04 prévoyait un mot de passe provisoire à changer à la première connexion ; il aurait fallu le transmettre à 200 personnes.
- **Options étudiées** : mot de passe provisoire envoyé par e-mail ; mot de passe provisoire remis par l'administrateur ; lien d'activation à usage unique, le titulaire choisissant son mot de passe.
- **Choix** : lien d'activation (72 h) et lien de réinitialisation (30 min) à usage unique, jeton de 256 bits dont seule l'empreinte SHA-256 est stockée, tout nouveau lien annulant les précédents ; `doit_changer_mdp = vrai` signifie « mot de passe pas encore choisi » et la connexion est alors refusée.
- **Justification** : aucun mot de passe ne circule et personne d'autre que le titulaire ne le connaît. Un hachage rapide suffit pour le jeton, car il est aléatoire et bien trop long pour être deviné, contrairement à un mot de passe choisi par un humain.
- **Lien** : ENF-04, US06, US10, C1, R1 §6.2. Écart signalé : ENF-04 (R2), R1 §4 et §6.2, MPD mis à jour.
- **Auteur** : Woodkens

### D-21 — TOTP : secret chiffré, codes de secours hachés, un code ne sert qu'une fois
- **Date** : 15/11/2026
- **Contexte** : scheb/2fa-bundle vérifie les codes TOTP, mais il range le secret en clair, n'empêche pas de rejouer un code et ne limite pas les essais.
- **Options étudiées** : utiliser le bundle tel quel ; protection contre le rejeu par le cache du bundle ; notre classe de vérification avec secret chiffré et dernier créneau noté en base.
- **Choix** : `AuthentificateurTotp` remplace la vérification du bundle : secret chiffré avec libsodium (clé `TOTP_ENCRYPTION_KEY` dans `.env.local`), colonne `totp_dernier_creneau` mise à jour en une seule requête, 5 codes faux en 15 minutes bloquent la saisie, 8 codes de secours hachés en Argon2id, enrôlement forcé à la première connexion.
- **Justification** : le secret doit être relu pour recalculer le code, donc on le chiffre au lieu de le hacher, et une base volée sans la clé ne donne rien. Noter le créneau en base, et non dans un cache, garantit qu'un code vu par-dessus l'épaule ne peut pas resservir, même si le cache est vidé.
- **Lien** : ENF-05, C5, CdC V1.2 §7.1, R1 §3.3, D-07, MPD (`ck_totp_secret`).
- **Auteur** : William

### D-22 — Première migration du schéma
- **Date** : 15/11/2026
- **Contexte** : le MPD ne prévoyait rien pour les liens d'activation, les codes de secours, l'anti-rejeu TOTP ni le détail d'une action d'audit.
- **Options étudiées** : tout ranger dans des colonnes de `utilisateur` ; deux tables dédiées et deux colonnes ; calculer la « dernière connexion » avec une colonne de plus ou à partir du journal.
- **Choix** : tables `jeton_compte` et `code_secours`, colonnes `utilisateur.totp_dernier_creneau` et `journal_audit.detail` ; le MPD est modifié d'abord, la migration le reproduit et se lance avec `tt_migrate` ; la dernière connexion est lue dans `journal_audit`, sans colonne en plus.
- **Justification** : des tables dédiées gardent l'historique sans jamais supprimer de ligne (un jeton ou un code utilisé est seulement daté). `tt_migrate` n'a pas le droit GRANT : c'est root qui donne à `tt_app` ses droits sur les nouvelles tables, sans DELETE, avec `deploy/dev/grant-app.sh`.
- **Lien** : D-06, D-16, ENF-16, CdC V1.2 §6, R1 §4 (moindre privilège).
- **Auteur** : William

### D-23 — Mots de passe fuités : liste locale plutôt qu'un service en ligne
- **Date** : 15/11/2026
- **Contexte** : ENF-02 demande de refuser les mots de passe courants ou déjà fuités (point laissé ouvert par D-15).
- **Options étudiées** : contrainte `NotCompromisedPassword` de Symfony (appel au service Have I Been Pwned, en k-anonymat) ; liste locale de mots de passe courants.
- **Choix** : liste locale `config/securite/mots-de-passe-courants.txt` (SecLists, licence MIT, 46 000 entrées de 12 caractères ou plus), complétée par le refus du nom, du prénom, de l'identifiant et des mots du lycée, et par `PasswordStrength` au seuil « faible » (60 bits).
- **Justification** : le service en ligne couvre beaucoup plus de mots de passe, mais chaque choix de mot de passe appellerait un serveur tiers, ce que C3 et D-17 interdisent, et une panne obligerait à tout accepter ou tout refuser. Le seuil de solidité supérieur de Symfony refuserait tout mot de passe de 12 caractères, même aléatoire, et contredirait ENF-02.
- **Lien** : ENF-02, C3, D-15, D-17, R1 §6.2. Écart signalé : ENF-02 (R2) et R1 §6.2 mis à jour.
- **Auteur** : Woodkens

### D-24 — E-mails bilingues, sans SMTP en développement, envoyés après la réponse
- **Date** : 15/11/2026
- **Contexte** : les e-mails d'activation et de réinitialisation doivent exister en français et en anglais (C2), et « mot de passe oublié » ne doit pas révéler quels comptes existent.
- **Options étudiées** : e-mail dans la langue de la page ; e-mail dans la langue du profil du destinataire ; envoi pendant la requête ou après la réponse.
- **Choix** : Symfony Mailer avec des gabarits Twig traduits, dans la langue du profil ; `MAILER_DSN=null://null` en développement (e-mails visibles dans le profiler) ; pour « mot de passe oublié », le lien et l'e-mail sont préparés après l'envoi de la réponse hors mode debug, et la page répond la même chose dans tous les cas.
- **Justification** : c'est le destinataire qui lit l'e-mail, pas l'administrateur qui crée le compte. Préparer l'e-mail après la réponse évite qu'un chronomètre distingue un compte existant d'un compte inconnu, comme pour la connexion (D-18).
- **Lien** : C2, ENF-27, ENF-04, R1 §2 (notifications e-mail), H6, R-07, D-18.
- **Auteur** : Woodkens

### D-25 — Import CSV : aperçu avant écriture et « tout ou rien »
- **Date** : 15/11/2026
- **Contexte** : les comptes des 200 personnels sont créés à partir d'un fichier CSV (C1, H3), qui peut contenir des erreurs.
- **Options étudiées** : créer les lignes valides et ignorer les autres ; refuser tout le fichier à la première erreur sans détail ; aperçu avec les erreurs ligne par ligne, puis création de tous les comptes ou d'aucun.
- **Choix** : l'envoi du fichier ne fait que le vérifier et montre un aperçu ; la confirmation revérifie les lignes puis crée tous les comptes dans une seule transaction ; l'import refuse le rôle administrateur et les adresses d'administrateur.
- **Justification** : avec « tout ou rien », l'administrateur sait exactement ce qui est en base : soit le fichier entier, soit rien, jamais un import à moitié fait à rattraper à la main. Refuser les administrateurs à l'import évite qu'un simple fichier donne les pleins pouvoirs.
- **Lien** : C1, C5, CdC V1.2 H3, US06, D-19.
- **Auteur** : Woodkens

### D-26 — Dates enregistrées en temps universel (UTC), affichées à l'heure de Paris
- **Date** : 15/11/2026
- **Contexte** : un test sur l'expiration des liens a montré une heure d'écart entre PHP (UTC) et MariaDB (heure du serveur, CET) : les dates posées par la base (journal d'audit) et celles écrites par PHP (expiration des jetons) ne parlaient pas de la même heure.
- **Options étudiées** : tout régler à l'heure de Paris ; tout enregistrer en UTC et convertir à l'affichage ; laisser l'écart.
- **Choix** : PHP est fixé en UTC dans `src/Kernel.php`, MariaDB passe en UTC à chaque connexion (`SET time_zone` dans `doctrine.yaml`) et Twig affiche les dates à l'heure de Paris (`twig.date.timezone`).
- **Justification** : l'UTC n'a pas de changement d'heure, donc une durée (72 h, 30 min, 15 min d'inactivité) se calcule toujours juste et le journal d'audit n'a jamais d'heure en double à la fin d'octobre. Seul l'affichage dépend du lieu, et il est réglé à un seul endroit.
- **Lien** : ENF-04, ENF-08, ENF-15, D-20, MPD (`journal_audit.date_action`).
- **Auteur** : binôme

### D-27 — Contrôle d'accès aux tickets : un TicketVoter appelé sur chaque route
- **Date** : 16/11/2026
- **Contexte** : les numéros de ticket sont séquentiels ; si l'application vérifie seulement que la personne est connectée, il suffit de changer le numéro dans l'adresse pour lire ou modifier le ticket d'un collègue (IDOR).
- **Options étudiées** : cacher les liens et les boutons interdits ; filtrer dans chaque contrôleur avec des conditions écrites à la main ; un Voter Symfony appelé au début de chaque route qui reçoit un numéro de ticket.
- **Choix** : `TicketVoter`, qui pose chaque question à la classe `ReglesTickets` (la matrice du CdC §2.1 écrite une seule fois) ; refus = erreur 403 et ligne `ACCESS_DENIED` avec le ticket visé ; un test échoue si une nouvelle route n'est pas couverte par le test IDOR.
- **Justification** : cacher un bouton n'empêche pas d'écrire la requête à la main, donc la vérification doit être côté serveur et au même endroit pour toutes les routes. On répond 403 et non 404 : les numéros se devinent de toute façon, et un refus journalisé permet de repérer celui qui essaie.
- **Lien** : R1 §3.2 (IDOR), CdC V1.2 §2.1, ENF-14, C4, `docs/recette/test-idor.md`.
- **Auteur** : William

### D-28 — Cycle de vie : une table de transitions écrite en PHP
- **Date** : 16/11/2026
- **Contexte** : le CdC §3.1 décrit 8 statuts et qui peut passer de l'un à l'autre ; il faut que l'application refuse toute autre transition.
- **Options étudiées** : composant `symfony/workflow` ; une classe PHP qui recopie la table du CdC ; des conditions dispersées dans les contrôleurs.
- **Choix** : la classe `ReglesTickets` donne, pour un compte et un ticket, la liste des statuts possibles ; seul le technicien assigné ou un administrateur change le statut, un administrateur n'est jamais responsable, et « Prendre » se fait en un clic sans justification alors que tout autre changement en exige une.
- **Justification** : la table tient en une page, se lit en face du CdC et se défend ligne par ligne à l'oral, sans nouvelle dépendance à expliquer. Un test parcourt les 8 statuts et vérifie, rôle par rôle, ce qui est permis et ce qui ne l'est pas.
- **Lien** : CdC V1.2 §3 et §3.1 (table ajoutée), US13 à US16, C5, D-05.
- **Auteur** : William

### D-29 — Un seul responsable : le ticket est verrouillé pendant chaque transition
- **Date** : 16/11/2026
- **Contexte** : deux techniciens peuvent cliquer « Prendre » sur le même ticket au même instant, ou agir sur une page affichée avant qu'un collègue ne change le statut.
- **Options étudiées** : faire confiance à l'état lu à l'affichage ; numéro de version sur le ticket (verrou optimiste, une colonne de plus) ; verrouiller la ligne en base le temps de la transition.
- **Choix** : chaque transition ouvre une transaction, verrouille le ticket (`SELECT … FOR UPDATE`), relit son état, revérifie la règle, puis écrit le ticket et la ligne d'`historique_statut` ensemble ; si la règle n'est plus respectée, rien n'est écrit.
- **Justification** : le second technicien attend la fin du premier, relit le ticket, constate qu'il n'est plus libre et reçoit un refus : il n'y a jamais deux responsables ni d'historique incohérent. Le verrou ne demande aucune colonne supplémentaire et ne dure que quelques millisecondes.
- **Lien** : CdC V1.2 §3.1 (« un seul technicien responsable à la fois »), US15, ENF-16.
- **Auteur** : William

### D-30 — Notifications : colonne `evenement` et e-mails minimaux
- **Date** : 16/11/2026
- **Contexte** : la table `notification` ne disait pas ce qui s'était passé, et un e-mail de suivi sort de l'application.
- **Options étudiées** : cloche affichant seulement « Ticket n° … » ; colonne de texte libre ; colonne `evenement` à valeurs fixes ; e-mail détaillé ou e-mail minimal.
- **Choix** : colonne `notification.evenement` (statut, critique, commentaire, affectation) ; e-mail au déclarant à chaque changement de statut, alerte aux techniciens pour un ticket critique ; les e-mails ne contiennent que le numéro, le statut et un lien ; la cloche ne signale jamais sa propre action.
- **Justification** : un e-mail peut être transféré ou lu sur un poste partagé, donc il ne contient aucun détail du ticket et renvoie vers l'application, où le contrôle d'accès s'applique. La cloche fonctionne même si le relais SMTP est en panne.
- **Lien** : US05, US08, CdC V1.2 §3.1, R1 §2 (notifications e-mail), H6, R-07, MPD (table notification).
- **Auteur** : Woodkens

### D-31 — Référentiels : import des salles en console, clé étrangère d'`equipement` retouchée
- **Date** : 16/11/2026
- **Contexte** : un ticket a besoin d'une salle, la base n'en contenait aucune, et la table `salle` n'a pas de colonne pour désactiver une salle.
- **Options étudiées** : écran d'administration « Catégories et salles » complet (US18) dès la S7 ; commande d'import depuis un fichier CSV.
- **Choix** : commande `app:import-salles` (bâtiment ; salle ; équipement facultatif), relançable sans doublon, avec un fichier d'exemple ; l'écran US18 est reporté en S8. `ON UPDATE CASCADE` est retiré de `fk_equipement_salle` dans le MPD et par migration.
- **Justification** : la S7 porte déjà les tickets et le contrôle d'accès, et l'écran US18 demande sa propre migration et ses tests. Retirer `ON UPDATE CASCADE`, sans effet puisqu'un `id_salle` ne change jamais, permet à `doctrine:schema:validate` de couvrir tout le schéma.
- **Lien** : US18, H10, D-06, D-16, MPD (tables salle et equipement).
- **Auteur** : Woodkens

### D-32 — Les droits « Les siens » appartiennent au déclarant, quel que soit son rôle (H15)
- **Date** : 16/11/2026
- **Contexte** : appliquée à la lettre, la matrice §2.1 laissait la Direction créer un ticket qu'elle ne pouvait ensuite ni relire ni confirmer, et un technicien ne pouvait pas annuler sa propre déclaration.
- **Options étudiées** : appliquer la matrice colonne par colonne ; donner à tout déclarant les droits « Les siens » sur ses propres tickets.
- **Choix** : le déclarant d'un ticket, quel que soit son rôle, le voit, le commente, l'annule tant qu'il est « Nouveau », le confirme ou le rouvre ; la Direction ne voit toujours pas les tickets des autres et le compte administrateur ne déclare toujours pas de ticket.
- **Justification** : celui qui signale un problème doit pouvoir suivre sa demande et dire si elle est réglée, sinon la confirmation de résolution n'a pas de sens. C'est un écart d'interprétation de la matrice : il est noté en hypothèse H15, à faire valider par le MOA.
- **Lien** : CdC V1.2 §2.1 et §10 (H15), US02, US13, US14. Écart signalé : CdC mis à jour.
- **Auteur** : Woodkens

### D-33 — Priorité calculée par le serveur, jours ouvrés du lundi au vendredi (H16)
- **Date** : 16/11/2026
- **Contexte** : la maquette montre la priorité suggérée pendant la saisie, et le CdC compte la clôture automatique et les délais en jours ouvrés.
- **Options étudiées** : priorité calculée dans le navigateur et envoyée avec le formulaire ; priorité calculée par le serveur ; calendrier avec jours fériés et vacances scolaires, ou simple semaine de cinq jours.
- **Choix** : le formulaire n'a pas de champ « priorité » : le serveur la calcule avec la matrice §4.2, et un petit script local affiche la même matrice pendant la saisie ; les jours ouvrés vont du lundi au vendredi, sans jours fériés.
- **Justification** : une valeur venue du navigateur peut être modifiée, donc on ne la lit pas ; le script n'est qu'un confort d'affichage. Un calendrier des jours fériés et des vacances serait à tenir à jour chaque année : l'hypothèse H16 est à faire valider par le MOA.
- **Lien** : CdC V1.2 §4.2, §3.1 et §10 (H5, H16), US01, US13, D-03, D-17.
- **Auteur** : Woodkens

### D-34 — La table des migrations doit rester visible dans le filtre de schéma
- **Date** : 16/11/2026
- **Contexte** : la migration S7 a échoué avec « Table 'doctrine_migration_versions' already exists ». Le filtre `schema_filter` (D-16) ne listait que les tables du MPD : Doctrine ne voyait plus son propre carnet des migrations, croyait qu'aucune n'avait été jouée et tentait de le recréer. La migration S6 était passée parce que la table n'existait pas encore.
- **Options étudiées** : retirer le filtre ; lancer les migrations avec une configuration différente de celle de l'application ; ajouter la table des migrations au filtre.
- **Choix** : `doctrine_migration_versions` est ajoutée à `schema_filter`, et le test `FiltreDeSchemaTest` vérifie que cette table et celle de chaque entité restent visibles ; avant de migrer, `doctrine:migrations:status` doit afficher les migrations déjà exécutées.
- **Justification** : le filtre reste utile pour que la validation ne propose pas de supprimer une table sans entité, et le bundle de migrations cache lui-même son carnet pendant `doctrine:schema:validate`. L'échec s'est produit avant toute modification : aucune migration n'a été rejouée ni appliquée à moitié.
- **Lien** : D-16, D-22, D-06, `config/packages/doctrine.yaml`.
- **Auteur** : binôme

### D-35 — Mise à jour de sécurité : Symfony 7.4.24 et Twig 3.31.1
- **Date** : 27/11/2026
- **Contexte** : `composer audit` signalait 24 avis publiés le 25/11/2026 sur 9 paquets, dont CVE-2026-133753 (stratégie de décision « unanime »), CVE-2026-133745 et CVE-2026-134790 (redirections vers un autre serveur), CVE-2026-133746 et CVE-2026-133754 (génération d'URL), CVE-2026-133751 et CVE-2026-133755 (`require_tls` du mailer) et CVE-2026-133771 (échappement Twig).
- **Options étudiées** : attendre la fin du projet ; mettre à jour toutes les dépendances ; ne mettre à jour que Symfony et Twig, en versions corrigées.
- **Choix** : 35 paquets Symfony en 7.4.24 et Twig en 3.31.1, sans paquet ajouté ni retiré et `composer.json` inchangé ; exposition vérifiée avis par avis (configuration, comparaison du code, essais réels) : aucun avis n'était exploitable chez nous, et un défaut indépendant a été trouvé (l'en-tête `Host` n'est pas contrôlé, ce qui permet d'empoisonner le lien de réinitialisation), à corriger séparément.
- **Justification** : une version de correctif ne change pas le comportement de l'application, et les 197 tests le confirment ; Twig passe d'une version mineure parce qu'aucune 3.30.x corrigée n'existe. Ne pas être exposé aujourd'hui ne suffit pas : la configuration évoluera (relais SMTP, proxy), et ENF-23 exige 0 vulnérabilité connue à la livraison.
- **Lien** : ENF-23, ENF-22, R1 §2 (dépendances tierces), D-05, H6. Détail et preuves : `docs/recette/mise-a-jour-securite-2026-11.md`.
- **Auteur** : William

### D-36 — Seuls les noms de serveur connus sont acceptés dans l'en-tête Host
- **Date** : 27/11/2026
- **Contexte** : en analysant les avis de D-35, on a constaté que Symfony construisait les adresses absolues avec l'en-tête `Host` de la requête, que n'importe qui peut écrire : une demande « mot de passe oublié » envoyée avec `Host: evil.example` produisait un vrai e-mail du lycée dont le lien, jeton compris, pointait vers evil.example (empoisonnement du lien de réinitialisation, défaut présent depuis la S6).
- **Options étudiées** : construire les liens des e-mails à partir d'une adresse fixe seulement ; contrôler le nom dans Symfony (`framework.trusted_hosts`) ; le contrôler dans Nginx (serveur par défaut qui rejette les noms inconnus).
- **Choix** : les deux contrôles. `trusted_hosts` lit la variable `TRUSTED_HOSTS` (`^localhost$` en dev et en test, le nom du serveur du lycée dans `.env.local` en production) et répond 400 à un nom inconnu ; Nginx a un serveur par défaut qui coupe la connexion (444) ou refuse la négociation TLS, et redirige HTTP vers `$server_name` au lieu de l'en-tête reçu.
- **Justification** : une adresse fixe pour les e-mails n'aurait protégé que les e-mails, alors que toutes les redirections utilisaient aussi l'en-tête ; contrôler le nom à l'entrée protège tout le site d'un coup. Deux barrières indépendantes valent mieux qu'une : si la configuration de Nginx change, Symfony refuse encore, et sans réglage la production n'accepte que localhost.
- **Lien** : US10, ENF-04, ENF-29, R1 §2 (page de connexion, notifications e-mail) et §4 (défense en profondeur), D-20, D-35. Preuve : `docs/recette/mise-a-jour-securite-2026-11.md`.
- **Auteur** : William

### D-37 — Pièces jointes : contrôles côté serveur et ré-encodage de l'image
- **Date** : 27/11/2026
- **Contexte** : une photo envoyée par un personnel peut être un script déguisé (`.php` renommé en `.jpg`), un fichier « polyglotte » (à la fois image valide et script), ou porter la position GPS de la personne dans ses métadonnées EXIF.
- **Options étudiées** : contrôler seulement l'extension ; contrôler extension, type MIME lu dans le contenu et signature (magic number) ; en plus, décoder puis réécrire l'image avec GD (paquet Debian `php8.4-gd`).
- **Choix** : les six contrôles (taille 5 Mo, extension, type MIME par `fileinfo`, signature, cohérence extension/contenu, 25 millions de pixels au plus) puis ré-encodage par GD (orientation appliquée, grand côté réduit à 2 560 px) ; nom aléatoire, stockage hors de `public/`, affichage seulement par un contrôleur qui vérifie le droit de voir le ticket ; chaque refus journalisé (`UPLOAD_REJECTED`). Le champ fichier de Symfony est remplacé par un champ HTML simple : il refusait seul les fichiers trop gros, sans journaliser.
- **Justification** : réécrire l'image ne garde que les pixels, ce qui supprime l'EXIF et tout code caché, même dans un fichier qui a passé les contrôles. Les limites sont étagées (Nginx 7 Mo, PHP 6 Mo, application 5 Mo) pour qu'un fichier de 6 Mo soit refusé, et noté, par l'application elle-même.
- **Lien** : US11, ENF-30, ENF-14, R1 §3.4, D-27 (IDOR), MPD (`piece_jointe.empreinte`).
- **Auteur** : William

### D-38 — Indicateurs de pilotage : définitions, calcul pur et export CSV
- **Date** : 27/11/2026
- **Contexte** : la Direction a besoin d'indicateurs (US07, H1) dont chacun doit se définir en une phrase et se vérifier.
- **Options étudiées** : calculer en SQL directement dans le contrôleur ; une fonction PHP pure, testée sur un jeu de tickets inventé ; pour la récurrence, la part des tickets rouverts ou la part des tickets précédés d'une panne au même endroit.
- **Choix** : `CalculIndicateurs`, fonction pure : délai de résolution sans le temps « En attente », prise en charge comparée à l'échéance de la priorité (CdC §4.2), récurrence = autre ticket même salle et même catégorie dans les 30 jours précédents ; barres en CSS sans bibliothèque ; lecture pour technicien, administrateur et Direction, export CSV pour la Direction seulement (CdC §2.1), protégé contre l'injection de formules ; PDF par l'impression du navigateur, PDF serveur reporté.
- **Justification** : une fonction qui ne lit pas la base se teste sur des données dont on connaît d'avance chaque résultat, ce qui rend les chiffres défendables devant le MOA. La récurrence par lieu repère les pannes qui reviennent, ce qui aide à décider d'un remplacement de matériel.
- **Lien** : US07, US21, H1, CdC §2.1, §3.1 et §4.2, H16.
- **Auteur** : Woodkens

### D-39 — Écrans « Catégories et salles » et « Journal d'audit »
- **Date** : 27/11/2026
- **Contexte** : l'administrateur doit adapter les référentiels sans modifier le code (US18) et lire le journal en cas d'incident (US19).
- **Options étudiées** : suppression des éléments inutiles ; désactivation (colonne `actif`) ; journal consultable seulement en SQL, ou écran en lecture seule.
- **Choix** : ajout, modification, désactivation et réactivation des catégories (libellés FR et EN), salles et équipements, sans suppression ; au moins une catégorie et une salle restent actives ; écran du journal en lecture seule avec filtres, pagination et export CSV ; consulter et exporter le journal sont eux-mêmes journalisés.
- **Justification** : supprimer une salle casserait l'historique des tickets et fausserait les indicateurs, alors que la désactiver la retire seulement des formulaires. Le journal contient des adresses IP et des actions : savoir qui l'a lu fait partie de sa protection.
- **Lien** : US18, US19, H10, ENF-16, ENF-17, CdC §2.1, MPD (`salle.actif`, `equipement.actif`).
- **Auteur** : Woodkens

### D-40 — Test automatique du bilinguisme
- **Date** : 27/11/2026
- **Contexte** : C2 et ENF-27 exigent 100 % des textes en français et en anglais ; une clé oubliée s'affiche telle quelle (« ticket.flash.created ») sans que personne ne le voie.
- **Options étudiées** : relecture à la main en S9 seulement ; commande `debug:translation` ; test qui compare les catalogues, cherche les clés dans le code et affiche les pages en anglais.
- **Choix** : `TraductionsTest` : mêmes clés en fr et en en, chaque clé écrite dans le code ou les gabarits présente dans les deux langues, clés construites à partir des énumérations vérifiées, et aucun texte français de plusieurs mots sur 18 pages affichées en anglais.
- **Justification** : le test échoue dès qu'une traduction manque, à chaque modification, alors qu'une relecture ne se fait qu'une fois. Limite connue : un mot isolé laissé en français n'est pas détecté, la relecture de S9 reste nécessaire.
- **Lien** : C2, ENF-27, CdC §7.
- **Auteur** : Woodkens

### D-41 — En-têtes de sécurité : CSP stricte avec jeton, posés par Symfony et Nginx
- **Date** : 27/11/2026
- **Contexte** : ENF-29 demande une Content-Security-Policy, X-Frame-Options et HSTS ; les deux scripts écrits dans la page par `importmap()` empêchaient une CSP sans `'unsafe-inline'`.
- **Options étudiées** : CSP avec `'unsafe-inline'` ; paquet `nelmio/security-bundle` ; un écouteur Symfony qui tire un jeton (nonce) à chaque requête ; en-têtes dans Nginx ou dans Symfony.
- **Choix** : écouteur `EnTetesSecuriteSubscriber` sans nouvelle dépendance : CSP stricte avec nonce posé sur les scripts d'`importmap()`, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy sur toutes les réponses de l'application ; Nginx pose HSTS en production, les mêmes en-têtes sur les fichiers statiques, masque les versions, et réserve `/admin` aux postes autorisés (`__RESEAU_ADMIN__`) ; `expose_php = off`.
- **Justification** : un script injecté n'a pas le jeton, le navigateur le bloque même si l'échappement de Twig était contourné ; poser ces en-têtes dans Symfony permet de les vérifier par des tests automatiques. HSTS reste dans Nginx et en production seulement, sinon il bloquerait « localhost » pour les autres projets du poste.
- **Lien** : ENF-29, R1 §2 et §4 (principe 2, poste autorisé), D-13, D-17, D-36.
- **Auteur** : William

### D-42 — Journal de sécurité écrit par rsyslog, et non par l'application
- **Date** : 27/11/2026
- **Contexte** : en production, Monolog écrivait lui-même `/var/log/tickettournelle/security.log` : le compte de l'application devait pouvoir écrire ce fichier, donc aussi le modifier ou l'effacer (ENF-16).
- **Options étudiées** : fichier écrit par l'application ; journald seul ; syslog vers rsyslog qui écrit le fichier sous root.
- **Choix** : Monolog envoie le canal d'audit à syslog (`tickettournelle`, `local3`) ; rsyslog écrit le fichier en `root:adm`, `640` ; logrotate mensuel, 6 mois gardés ; journaux de Nginx gardés 26 semaines ; les erreurs de PHP vont dans le journal de PHP-FPM.
- **Justification** : l'application peut ajouter une ligne mais ne peut plus toucher aux anciennes, si bien qu'un attaquant qui prend la main sur elle ne peut pas effacer ses traces. Le fichier reste lisible par le groupe `adm`, celui des administrateurs du serveur.
- **Lien** : ENF-14, ENF-16, ENF-17, R1 §4 (cloisonnement) et §6.5, H8.
- **Auteur** : William

### D-43 — Sauvegarde chiffrée par clé publique et test de restauration sur base vide
- **Date** : 27/11/2026
- **Contexte** : une sauvegarde est une copie complète des données : volée, c'est une fuite totale (R1 §2), et une sauvegarde jamais restaurée ne prouve rien (ENF-21).
- **Options étudiées** : copie non chiffrée ; chiffrement avec un mot de passe gardé sur le serveur ; chiffrement avec la clé publique `age`, la clé privée restant hors du serveur.
- **Choix** : compte SQL `tt_backup` en lecture seule ; base, pièces jointes et manifeste (nombres de lignes, empreinte SHA-256 de chaque fichier) chiffrés avec la clé publique `age` ; destination sur un support séparé (refusée si elle est sur le même disque que la base, sauf en dev) ; rétention 14 jours, cron à 2 h 30 ; script de restauration de test sur une base `*_restauration`, jamais sur la vraie, avec contrôle de chaque pièce jointe.
- **Justification** : le serveur sait chiffrer mais pas déchiffrer, donc un serveur ou un disque de sauvegarde volé ne livre rien. La clé privée, générée par le binôme, est gardée sur une clé USB et en copie papier au lycée, jamais dans Git.
- **Lien** : ENF-18, ENF-19, ENF-20, ENF-21, ENF-24, R1 §2 (sauvegardes) et §4, C3.
- **Auteur** : William

### D-44 — Relecture croisée au moment du push, et non plus à la fusion
- **Date** : 27/11/2026
- **Contexte** : ENF-32 et le README A.2 imposaient une Pull Request relue avant chaque fusion dans `main`. Or les fusions se font maintenant en local dès que les contrôles sont au vert, et c'est le push qui reste le geste du binôme.
- **Options étudiées** : garder une Pull Request relue avant chaque fusion ; fusionner sans aucune relecture ; fusionner en local quand tout est au vert, et relire en binôme tout ce qui part sur `origin/main`, avant chaque push.
- **Choix** : fusion locale dans `main` (`--no-ff`) permise quand les tests, `composer audit` et gitleaks sont au vert. Le binôme relit ensemble tout ce qui part sur `origin/main` avant chaque push (`git log` et `git diff origin/main..main`). Chaque relecture laisse une ligne datée dans ce journal.
- **Justification** : c'est le push qui publie le code sur le dépôt partagé, c'est donc là que la relecture protège vraiment, et un même lot peut regrouper plusieurs fusions. Les deux membres continuent de relire tout le code, ce qui permet à chacun de défendre à l'oral la partie de l'autre.
- **Lien** : ENF-32, README A.2, CdC §8 (travail transverse : revue croisée).
- **Auteur** : binôme

> **Relecture avant push — 27/11/2026** : S8 relue par William Matondo Ngongo et Woodkens Guervil avant le push (13 commits, `git log origin/main..df959a1`).

### D-45 — Langue du profil enregistrée par le sélecteur FR/EN, en POST avec jeton CSRF
- **Date** : 27/11/2026
- **Contexte** : le bilan R3 a classé US03 en partielle, car la langue du profil était fixée à la création du compte et le sélecteur FR/EN changeait seulement l'adresse de la page, sans rien enregistrer.
- **Options étudiées** : garder la limite et l'expliquer au MOA ; un lien GET `?langue=en` qui enregistre le choix ; un petit formulaire POST avec jeton CSRF pour un compte connecté, et de simples liens pour un visiteur.
- **Choix** :
  - Compte connecté : chaque langue est un bouton qui envoie un POST vers `/{_locale}/compte/langue`, avec un jeton CSRF.
  - Langue : la valeur doit faire partie de la liste fermée de l'énumération `Langue` (`fr`, `en`). Toute autre valeur répond 400 et rien n'est enregistré.
  - Retour sur la page de départ : `CheminLocalise` n'accepte qu'une adresse du site qui commence par `/fr` ou `/en`. Sinon, on revient à l'accueil.
  - Journal : le changement est journalisé (`LANGUAGE_CHANGED`, « fr > en »).
  - À la connexion : la page gardée par Symfony est réécrite dans la langue du profil, pour tout compte, administrateurs compris (code TOTP).
  - Visiteur : il garde de simples liens, rien n'est enregistré.
- **Justification** : un lien cliqué ou une redirection depuis un autre site est une navigation de premier niveau : le cookie SameSite=Lax y est quand même envoyé (il n'est bloqué que pour une requête secondaire, comme une image chargée depuis un autre site), si bien qu'une requête GET qui modifie une donnée pourrait être déclenchée à l'insu de la personne, ce que le POST avec jeton empêche. La liste fermée et le retour limité aux pages du site évitent d'écrire une valeur inattendue en base et de renvoyer quelqu'un vers un autre site (redirection ouverte).
- **Lien** : US03, C2, ENF-27, R1 §2 (formulaires : jeton CSRF sur chaque formulaire) et §6 (cookie SameSite=Lax), D-24, D-40.
- **Auteur** : Woodkens

> **Relecture avant push — 27/11/2026** : bilan R3, langue du profil (US03) et D-45 relus par William Matondo Ngongo et Woodkens Guervil avant le push (6 commits, `git log 7680573..ea96b00`).

### D-46 — Installation neuve : le MPD crée tout, les migrations sont seulement notées comme faites
- **Date** : 27/11/2026
- **Contexte** : en préparant l'installation de la VM, on a constaté que `docs/exploitation.md` §9 lançait `doctrine:migrations:migrate` juste après le MPD. Or le MPD contient déjà tout ce qu'ajoutent les trois migrations (`jeton_compte`, `totp_dernier_creneau`, `salle.actif`, `empreinte`…), donc la première aurait échoué sur une colonne déjà présente.
- **Options étudiées** : créer une base vide puis rejouer les migrations ; retirer du MPD ce qu'ajoutent les migrations ; charger le MPD complet puis noter les migrations comme faites (`doctrine:migrations:version --add --all`).
- **Choix** :
  - Base neuve : le MPD complet est chargé, puis les migrations sont notées comme faites avec `tt_migrate`, sans être rejouées.
  - Base déjà en service : `migrate`, comme avant.
  - Le script `deploy/prod/create-db.sh` crée la base et les comptes. Il refuse une base qui contient déjà des tables. Les mots de passe sont générés par la personne qui installe et tapés en saisie cachée, jamais passés en argument. L'accès de `tt_migrate` est rangé chez root (`/root/.config/tickettournelle/migrate.env`, 600).
- **Justification** : le MPD reste la source de vérité (D-06), et une base neuve n'a pas d'historique à rattraper : noter les migrations évite de les rejouer, et prépare les suivantes. Le script du README B.5 écrivait `.env.local` dans le dossier courant et `migrate.env` dans un dossier personnel ; ces deux emplacements sont adaptés au poste de développement, pas au serveur.
- **Lien** : D-06, D-22, D-34, R1 §4 (moindre privilège), `docs/exploitation.md` §7 et §9, `docs/installation-vm.md`.
- **Auteur** : Woodkens

### D-47 — Test de restauration hors du serveur : la clé privée n'y va jamais
- **Date** : 27/11/2026
- **Contexte** : `restauration.sh` a besoin de la clé privée `age`, alors que D-43 la garde hors du serveur. La fiche de recette proposait de la brancher sur le serveur le temps du test, et une copie en mémoire vive (`/dev/shm`) avait été envisagée pour la VM.
- **Options étudiées** : brancher la clé sur le serveur le temps du test ; la copier en mémoire vive (`/dev/shm`) puis l'effacer ; copier l'archive chiffrée sur le poste de l'administrateur et restaurer là-bas.
- **Choix** : la clé privée ne va jamais sur le serveur, même en mémoire vive. L'archive `.tar.age` et son `.sha256` sont copiées du support de sauvegarde vers le PC (`scp`), et `restauration.sh` est lancé sur le poste de développement, vers `tickettournelle_restauration`, avec la clé qui reste sur ce poste.
- **Justification** : c'est le scénario réel d'un sinistre (serveur perdu, restauration sur une autre machine), donc le test prouve ce qui servira vraiment. Un serveur compromis ne voit jamais la clé, si bien que ses sauvegardes restent illisibles pour l'attaquant, même pendant un test.
- **Lien** : D-43, ENF-19, ENF-21, RR-01, `docs/exploitation.md` §12.4, `docs/recette/test-restauration.md`, `docs/installation-vm.md` (P10).
- **Auteur** : Woodkens

### D-48 — Restauration après sinistre par un flux déchiffré sur le PC et envoyé dans le tunnel SSH
- **Date** : 27/11/2026
- **Contexte** : le §14 d'`exploitation.md` restaurait la production à partir d'une archive déchiffrée sur le serveur, ce qui demandait d'y apporter la clé privée (contraire à D-43 et D-47) et laissait `base.sql` en clair dans `/var/tmp`.
- **Options étudiées** : apporter la clé privée sur le serveur le temps de la restauration ; déchiffrer sur le PC puis copier les fichiers en clair sur le serveur ; déchiffrer sur le PC et envoyer le flux directement dans le tunnel SSH vers un script qui restaure en le lisant.
- **Choix** :
  - Sur le PC : `age -d … | ssh woodkens@serveur "sudo -k -S -p '' …/restaurer-depuis-flux.sh"`. Le mot de passe sudo, saisi en caché, part en première ligne du flux.
  - Sur le serveur, le script :
    - n'accepte que les noms produits par `sauvegarde.sh` (liste fermée, ni `..` ni autre fichier) ;
    - lit le manifeste sans jamais l'exécuter, et vérifie toutes les empreintes avant de toucher à la base ;
    - garde `base.sql` en mémoire vive et écrit les pièces jointes directement à leur place définitive ;
    - refuse une base qui contient des tickets sans `--remplacer` ;
    - met de côté les anciennes tables (`RENAME TABLE`) et l'ancien dossier des pièces jointes au lieu de les effacer.
  - L'option `--verifier-seulement` contrôle une archive sans rien restaurer.
- **Justification** : la clé ne touche jamais le serveur, et les données en clair ne transitent que dans le tunnel SSH chiffré, sans copie intermédiaire sur un disque : un serveur compromis ne voit ni la clé ni les anciennes sauvegardes. Rien n'étant effacé, une restauration ratée se défait, et une archive piégée (fabriquée avec la clé publique, qui n'est pas secrète) ne peut ni écrire hors de ses dossiers ni faire exécuter une commande.
- **Lien** : D-43, D-47, ENF-19, ENF-21, R1 §4, `docs/exploitation.md` §14, `deploy/prod/restaurer-depuis-flux.sh`.
- **Auteur** : Woodkens

### D-49 — Le manifeste d'une sauvegarde est lu, jamais exécuté
- **Date** : 27/11/2026
- **Contexte** : faille trouvée en relecture : `restauration.sh` chargeait le manifeste avec `. manifeste.txt`, donc une archive fabriquée avec la clé publique, qui n'est pas secrète, pouvait faire exécuter une commande en root (`tickets=$(…)`).
- **Options étudiées** : garder `.` en faisant confiance aux archives ; lire le manifeste ligne par ligne, avec une liste fermée de clés.
- **Choix** : le manifeste est lu ligne par ligne, et seules six clés connues avec des valeurs simples sont acceptées, comme dans `restaurer-depuis-flux.sh`. Le test `ManifesteJamaisExecuteTest` interdit qu'un script de `deploy/` exécute le manifeste, et vérifie qu'un manifeste piégé ne crée aucun fichier.
- **Justification** : une donnée venue d'une archive doit être lue comme une donnée, jamais exécutée comme du code. Faille corrigée avant toute restauration sur le serveur.
- **Lien** : D-43, D-48, ENF-21, R1 §4.
- **Auteur** : Woodkens

> **Relecture avant push — 28/11/2026** : serveur de démonstration sur VM, scripts de production, restauration par flux et manifeste lu (D-46 à D-49) relus par William Matondo Ngongo et Woodkens Guervil avant le push (15 commits, `git log a67d345^..2e8f07d`).
>
> **Correction — 28/11/2026** : la ligne ci-dessus est inexacte, elle est gardée telle quelle pour la trace. Les 15 commits (`git log a67d345^..2e8f07d`) ont été poussés à 00 h 07, **avant** la relecture, avec `69560a0` qui contient cette ligne. Woodkens Guervil les a relus **après** le push, de 00 h 09 à 00 h 14 :
> - absence d'`eval` ;
> - nettoyage de la copie en clair ;
> - ciblage des `rm -rf` ;
> - tests `ManifesteJamaisExecuteTest` et `RestaurationSansCopieEnClairTest` passés.
>
> Il n'a trouvé aucun problème. **La relecture de William Matondo Ngongo reste à faire** : elle sera notée ici, datée, quand elle aura eu lieu.

### D-50 — Feuilles de style chargées par des balises link, jamais importées par le JavaScript
- **Date** : 28/11/2026
- **Contexte** : défaut VM-01 (`docs/recette/defauts-vm.md`). `app.js` importait les deux feuilles de style. AssetMapper remplaçait chaque import par un module `data:application/javascript,`, que notre CSP bloquait, et le JavaScript de la page ne tournait plus.
- **Options étudiées** : autoriser `data:` dans `script-src` ; ajouter le paquet `symfony/asset` pour la fonction Twig `asset()` ; retirer les imports CSS et écrire les balises `<link>` avec une petite fonction Twig qui interroge AssetMapper, déjà installé.
- **Choix** :
  - `app.js` n'importe plus de CSS.
  - `base.html.twig` charge Bootstrap puis nos styles par deux balises `<link>`. Leur adresse versionnée vient de la fonction `ressource()` (`src/Twig/RessourcesExtension.php`), sans nouvelle dépendance.
  - La CSP est inchangée.
  - `ImportCssTest` échoue si un module de `assets/` importe un CSS, si la table d'import contient le module vide, ou si `script-src` autorise `data:`.
- **Justification** : autoriser `data:` dans `script-src` rouvrirait la porte qu'ouvre une injection de script, alors que la CSP faisait exactement son travail. Une balise `<link>` met la page en forme même sans JavaScript, et une fonction de quelques lignes évite d'ajouter un paquet pour une seule fonction.
- **Lien** : D-17, D-41, ENF-29, R1 §4, `docs/recette/defauts-vm.md` (VM-01).
- **Auteur** : Woodkens

### D-51 — Le serveur interne est la machine virtuelle sur le poste du binôme
- **Date** : 28/11/2026
- **Contexte** : le CdC (§7, H7, C3) et le R1 (C3) prévoyaient une machine du lycée. Il n'y aura pas de serveur au lycée, et la machine virtuelle Debian 13 installée sur le poste du binôme (`192.168.221.10`, `tickettournelle.lan`) devient le serveur interne définitif.
- **Options étudiées** : attendre un serveur fourni par le lycée ; un hébergement chez un tiers (exclu par C3) ; la machine virtuelle Debian 13 sur le poste du binôme.
- **Choix** :
  - La machine virtuelle est le serveur interne (C3), installée par `docs/installation-vm.md`.
  - Documents mis à jour :
    - le CdC (§7, H7, C3) ;
    - le R1 (C3, et le scénario de l'upload piégé, qui prévoyait un rebond vers le réseau du lycée) ;
    - le bilan R3, le README, `test-restauration.md` et `mise-a-jour-securite-2026-11.md`.
  - `docs/exploitation.md` reste la procédure pour un futur serveur du lycée.
  - La clé privée de sauvegarde reste sur le PC du binôme (WSL), **jamais sur la VM**. Qu'elle soit sur la même machine physique que les sauvegardes est un **risque accepté pour la démonstration** (RR-01 du R5). En production, elle est gardée sur une clé USB et sur papier uniquement (D-43).
- **Justification** : la machine virtuelle respecte C3 (hébergement interne, sans cloud tiers, administré par le binôme), avec la même pile et les mêmes preuves P01 à P11 que celles prévues pour le lycée. Ses limites sont assumées et notées pour le R5 : le service ne fonctionne que lorsque le poste est allumé (ENF-24), et les sauvegardes comme la clé privée qui les déchiffre sont sur la même machine physique (ENF-19, RR-01).
- **Lien** : C3, H7, ENF-19, ENF-24, R1 §3 et §5, D-43, D-47, RR-01 (R5), `docs/installation-vm.md`.
- **Auteur** : binôme

### D-52 — Pages d'erreur et déconnexion dans la langue de l'adresse
- **Date** : 29/11/2026
- **Contexte** : défaut trouvé en tournant la vidéo de démonstration. Avec un navigateur en anglais, `/fr/tickets/3` affichait « Access denied » et la déconnexion depuis `/fr/…` menait à `/en/login`. Cause : pour afficher une erreur, Symfony relance une sous-requête dont il remplace les attributs (`ErrorListener::duplicateRequest`), si bien que `_locale` est perdu ; quant à `/logout`, l'adresse n'a pas de langue. Dans les deux cas, `set_locale_from_accept_language` prend la langue du navigateur.
- **Options étudiées** : couper `set_locale_from_accept_language` (les pages d'erreur de `/en` seraient alors en français) ; lire le Referer au moment de la déconnexion (en-tête facultatif, peu fiable) ; redonner `_locale` à la sous-requête d'erreur, et mettre la langue dans l'adresse de déconnexion.
- **Choix** :
  - Écouteur `LangueDesPagesDErreurSubscriber`, qui n'agit que sur la sous-requête d'erreur (attribut `exception`). Il prend la langue de la route demandée, sinon le préfixe `/fr` ou `/en` du chemin, et seulement `fr` ou `en`. Il passe à la priorité 20, avant le `LocaleListener` de Symfony (16) : le traducteur et la génération d'URL prennent donc tous deux la bonne langue.
  - Route `/{_locale}/logout`, avec la règle d'accès public adaptée dans `security.yaml`.
  - Lien « Retour à l'accueil » des pages d'erreur vers `app_home` (`/fr` ou `/en`) au lieu de `/`.
- **Justification** : la langue est déjà dans chaque adresse de l'application (C2), et une page d'erreur ou une déconnexion doit la garder plutôt que de dépendre du réglage du navigateur. Les tests jouent chaque cas avec un navigateur réglé dans l'autre langue, la situation exacte de la démonstration, que les anciens tests (navigateur en français) ne voyaient pas.
- **Lien** : C2, ENF-27, CdC §7, `tests/Controller/LangueDesErreursEtDeconnexionTest.php`.
- **Auteur** : Woodkens

### D-53 — Pluriels des libellés avec un nombre, au format ICU
- **Date** : 29/11/2026
- **Contexte** : défaut trouvé en tournant la vidéo de démonstration. Le libellé « Délai moyen de résolution (1 tickets résolus) » n'accordait pas le nom avec le nombre ; il en allait de même pour « (1 lignes) » dans le journal, la cloche, la liste des comptes, l'import des comptes et trois détails du journal d'audit.
- **Options étudiées** : la syntaxe à barre verticale « singulier|pluriel » (ancienne syntaxe de Symfony, moins lisible) ; une condition dans chaque gabarit (texte en dur, contraire à C2) ; le format ICU de Symfony Translation.
- **Choix** :
  - Huit libellés de l'interface et trois détails du journal d'audit (comptes importés, salles importées, lignes exportées) passent dans `messages+intl-icu.fr.yaml` et `messages+intl-icu.en.yaml`, au format `{n, plural, =0 {…} one {…} other {…}}`.
  - Le cas `=0` (« aucun », « aucune », « no ») n'est écrit que là où 0 peut vraiment s'afficher : la cloche, la liste des comptes, les indicateurs, le journal et l'import des salles.
  - Les appels `trans()` ne changent pas : Symfony retire lui-même les `%` des paramètres. Les détails du journal restent en français, comme les autres.
  - `TraductionsTest` lit aussi les fichiers ICU, et échoue si une clé est dans les deux formats. Le test `PlurielsTest` vérifie chaque libellé avec 0, 1 et 2, en français et en anglais.
  - Laissés tels quels : les unités (« h », « j », « octets ») et les minimums fixes (« %min% caractères »), qui ne posent pas de problème d'accord.
- **Justification** : ICU applique la règle de chaque langue (en français, 0 et 1 sont au singulier, selon CLDR), et tout le texte reste dans `translations/`, en français et en anglais. Les tests figent chaque forme, si bien qu'un pluriel oublié se voit dès la prochaine modification.
- **Lien** : C2, ENF-27, D-40, `translations/messages+intl-icu.*.yaml`, `tests/I18n/PlurielsTest.php`.
- **Auteur** : Woodkens

### D-54 — Une notification garde le statut qu'elle annonce
- **Date** : 29/11/2026
- **Contexte** : défaut trouvé en tournant la vidéo de démonstration. Karim passe le ticket #3 de Claire en Assigné, En cours puis Résolu, et les trois notifications de Claire affichent toutes « Ticket #3 : statut « Résolu » ». Cause : la cloche affichait `notification.ticket.statut`, le statut ACTUEL du ticket. L'e-mail, envoyé après la réponse, lisait lui aussi le statut au moment de l'envoi.
- **Options étudiées** : retrouver le statut dans `historique_statut` au moment de l'affichage (jointure fragile, avec plusieurs transitions possibles dans la même seconde) ; enregistrer le texte de la notification (il serait figé dans une seule langue, contraire à C2) ; enregistrer le statut annoncé dans la notification.
- **Choix** :
  - Nouvelle colonne `notification.statut_notifie`, ENUM des 8 statuts, `NULL` autorisé. Le MPD a été modifié d'abord (D-06), puis la migration `Version20261129120000`, dont le retour arrière est refusé parce qu'il supprimerait des données. Le MLD du CdC (§6.1) est mis à jour.
  - Le statut est enregistré à la création de chaque notification, quel que soit son type, et l'e-mail reçoit ce même statut.
  - Les notifications plus anciennes (`NULL`) affichent « Ticket #N : statut modifié ».
  - Droits SQL vérifiés : `tt_app` a `SELECT, INSERT, UPDATE` sur toute la table `notification`, ce qui couvre la nouvelle colonne. Aucun GRANT n'est à refaire, puisque aucune table n'est créée.
- **Justification** : une notification raconte un événement passé : elle doit dire ce qui a été annoncé à ce moment-là, pas l'état présent du ticket, que l'on voit en l'ouvrant. Garder un code de statut plutôt qu'un texte permet de l'afficher dans la langue de chaque personne.
- **Lien** : US05, US08, C2, D-06, D-30, CdC §3.1 et §6.1, `tests/Controller/Ticket/StatutNotifieTest.php`.
- **Auteur** : Woodkens
