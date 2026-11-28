# Bilan d'avancement (fin de S8) · Ticket'Tournelle

> Document de travail, **pas un rendu** du tableau de suivi. Le rendu R3 est le journal de décisions cyber,
> `docs/R3-journal-decisions-cyber.md`, remis clos en fin de S9. Ce bilan fait le point sur les objectifs du CdC
> à la fin du développement (S8) ; la recette S9, la livraison S10 et l'oral S11 restent à faire (§3).

| Champ | Valeur |
| --- | --- |
| Binôme | William Matondo Ngongo · Woodkens Guervil |
| Date | 27/11/2026 (fin de la S8), mis à jour le 28/11/2026 |
| Version décrite | `main` au 28/11/2026, jusqu'à la décision D-51 |
| Référentiel | Cahier des charges V1.2 : user stories §1.1, contraintes du MOA §11 |

**Sources**

- Dans le dépôt :
  - `docs/R3-journal-decisions-cyber.md` (décisions D-01 à D-51) ;
  - l'historique de `main` ;
  - `docs/recette/` : test IDOR, mise à jour de sécurité de novembre, test de restauration ;
  - les tests automatiques de `tests/` ;
  - `docs/rendus/` : les rendus en PDF (liste dans `docs/rendus/README.md`).
- En ligne (documents d'origine), avec une copie PDF dans `docs/rendus/` :
  - « R4 — Rapport de recette sécurité · Ticket'Tournelle » : mesures M01 à M42, 8 défauts, 35 captures en annexe ;
    section 7 « Preuves sur le serveur interne » (P01 à P11) et annexe VM, blocs A à D ;
  - « Plan de recette » : cas F01 à F24 et S01 à S23, et le procès-verbal ;
  - « Documentation utilisateur » : une présentation commune et trois versions (professeur, personnel et direction,
    référents numériques et administrateurs).

**En chiffres**

- Objectifs : 21 user stories et 9 contraintes du MOA.
- Atteints : 20 user stories sur 21 et 9 contraintes sur 9.
- Historique : 51 décisions consignées.
- Contrôles : 288 tests automatiques au vert, `composer audit` sans avis, gitleaks sans fuite.

Légende des statuts :

- **Atteint** : le critère d'acceptation du CdC est rempli et prouvé.
- **Partiel** : une partie du critère reste à faire, et elle est précisée.

Les tests cités se lancent avec `php bin/phpunit <fichier>`.

## 1. Objectifs du cahier des charges V1.2

### 1.1 User stories (CdC §1.1)

| US | Objectif | Statut | Preuve : test | Preuve : commit, décision |
| --- | --- | --- | --- | --- |
| US01 | Déclarer un incident en quelques champs | Atteint | `TicketsParLInterfaceTest::testDeclarerUnTicket`, `testLaSaisieEstValideeParLeServeur` | `fcec832`, `c948ec9` · D-28 |
| US02 | Suivre l'état de ses demandes | Atteint | `TicketsParLInterfaceTest::testMesTickets` | `c948ec9` |
| US03 | Consulter l'interface en anglais, langue mémorisée dans le profil | Atteint | `LangueProfilTest::testLaLangueChoisieEstEnregistreeEtRetrouveeApresReconnexion`, `testUneLangueHorsListeEstRefusee`, `testUneRequeteSansJetonCsrfValideEstRefusee` ; `CheminLocaliseTest`, `TraductionsTest` (18 pages en anglais) | `fe32e52`, `69c4356`, `62815ed` · D-24, D-40, D-45 |
| US04 | Voir les tickets non assignés triés par priorité | Atteint | `TicketsParLInterfaceTest::testTableauDeBordTechnicien` | `c948ec9` · D-33 |
| US05 | Changer le statut, commenter, prévenir le demandeur | Atteint | `TicketsParLInterfaceTest::testCycleDeVieCompletParLInterface`, `NotificationsTicketTest::testEmailMinimalAuDeclarantAChaqueChangementDeStatut` | `fcec832`, `e527dbe` · D-28, D-30 |
| US06 | Créer et désactiver des comptes | Atteint | `ComptesAdminTest`, `ImportAdminTest`, `ActivationTest` | `bf4d4e6`, `9b75dc1`, `2ad52f0` · D-20, D-25 |
| US07 | Indicateurs de pilotage en lecture seule | Atteint | `IndicateursTest`, `CalculIndicateursTest` | `34c1be7` · D-38 |
| US08 | Alerte immédiate sur un ticket « Critique » | Atteint | `NotificationsTicketTest::testAlerteCritiqueAuxTechniciens` | `e527dbe` · D-30 |
| US09 | Connexion nominative, blocage après 5 échecs, message générique | Atteint | `ConnexionTest::testBlocageApresCinqEchecs`, `testEmailInconnuDonneExactementLeMemeMessage` | `bf55080`, `ce77cfe` · D-11, D-18 |
| US10 | Réinitialiser un mot de passe oublié | Atteint | `MotDePasseOublieTest::testReinitialisationComplete`, `testTroisDemandesAuMaximumParQuartDHeure` | `2ad52f0` · D-20, D-36 |
| US11 | Joindre une photo (JPG/PNG, taille limitée) | Atteint | `PiecesJointesTest`, `IdorTest` (route de la photo) | `823f160` · D-37 |
| US12 | Commenter son ticket | Atteint | `TicketsParLInterfaceTest::testCommentairesPublicsEtInternes` | `c948ec9` |
| US13 | Confirmer ou rouvrir, clôture automatique après 5 jours ouvrés | Atteint | `TicketsParLInterfaceTest::testLeDeclarantRouvreUnTicketResolu`, `CloturerTicketsResolusCommandTest`, `JoursOuvresTest` | `eb14ebc` · D-33 |
| US14 | Annuler un ticket encore « Nouveau » | Atteint | `TicketsParLInterfaceTest::testRejetAvecMotifEtAnnulationParLeDeclarant`, `TransitionsTest` | `fcec832` · D-28 |
| US15 | S'affecter un ticket, un seul responsable | Atteint | `TicketsParLInterfaceTest::testUnAutreTechnicienDoitDAbordReprendreLeTicket` | `fcec832` · D-29 |
| US16 | Rejeter un ticket avec un motif | Atteint | `TicketsParLInterfaceTest::testRejetAvecMotifEtAnnulationParLeDeclarant` | `fcec832`, `c948ec9` · D-28 |
| US17 | Commentaire interne invisible du déclarant | Atteint | `TicketsParLInterfaceTest::testCommentairesPublicsEtInternes` | `c948ec9` |
| US18 | Gérer salles, catégories et équipements, sans suppression | Atteint | `ReferentielsAdminTest`, `ImportSallesCommandTest`, `AucuneSuppressionTest` | `9710122`, `7f84182` · D-31, D-39 |
| US19 | Consulter le journal d'audit | Atteint | `JournalAdminTest` | `82da15d`, `7f84182` · D-39, D-42 |
| US20 | Code TOTP après le mot de passe administrateur | Atteint | `DoubleAuthentificationTest`, `ChiffreurTotpTest` | `50ed5cc` · D-07, D-21 |
| US21 | Exporter les indicateurs en CSV ou PDF | **Partiel** | `IndicateursTest`, `CsvSecuriseTest` | `34c1be7` · D-38 |

Ce qui manque pour la user story partielle :

- **US21** : l'export CSV est fait, et les formules sont neutralisées. Le PDF passe par « Imprimer → Enregistrer
  en PDF » du navigateur, avec une feuille de style prévue pour l'impression : l'application ne génère pas
  elle-même de PDF.

**US03**, d'abord classée partielle, a été corrigée avant la clôture (D-45). Un compte connecté qui choisit FR ou
EN enregistre ce choix dans son profil (POST avec jeton CSRF, liste fermée `fr` | `en`). Il le retrouve à sa
prochaine connexion, y compris sur une page demandée avant de se connecter. Pour un visiteur, le sélecteur change
seulement la page.

### 1.2 Contraintes du MOA (CdC §11)

| N° | Contrainte | Statut | Preuve |
| --- | --- | --- | --- |
| C1 | Comptes nominatifs | Atteint | `ComptesAdminTest`, `ImportAdminTest`, `ActivationTest`, `AucuneSuppressionTest` · `bf4d4e6`, `9b75dc1` · D-20, D-25 |
| C2 | Interface bilingue | Atteint | `TraductionsTest` (mêmes clés en fr et en en, 18 pages affichées en anglais), e-mails dans la langue du profil (`NotificationsTicketTest::testEmailDansLaLangueDuDeclarant`) · `69c4356`, `62815ed` · D-24, D-40, D-45 |
| C3 | Hébergement interne | Atteint | Serveur interne installé : machine virtuelle Debian 13 sur le poste du binôme (`tickettournelle.lan`, `docs/installation-vm.md`, D-51), avec les modèles Nginx et PHP-FPM de production, le pool dédié, les journaux et la sauvegarde (`deploy/`). Il n'y a pas de serveur au lycée. Preuves P01 à P11 faites le 28/11/2026 sur la VM : R4 en ligne, section 7 « Preuves sur le serveur interne », annexe VM, blocs A à D (§3) |
| C4 | Sécurité selon les bonnes pratiques, avec preuves | Atteint | R4 : mesures M01 à M42 sur le poste de développement (captures 1 à 35 en annexe), puis P01 à P11 sur le serveur interne le 28/11/2026 (section 7, annexe VM, blocs A à D) ; `docs/recette/test-idor.md`, `mise-a-jour-securite-2026-11.md`, `rapport-test-restauration.md` |
| C5 | Comptes administrateurs nominatifs, distincts, TOTP, journalisés | Atteint | `DoubleAuthentificationTest`, `ConventionEmailAdminTest`, `JournalAdminTest` · `50ed5cc`, `82da15d` · D-15, D-19, D-21 |
| C6 | Pilotage Trello | Atteint | Tableau Trello partagé avec le MOA, une carte par sprint de S1 à S10 |
| C7 | Espace collaboratif et versioning | Atteint | L'espace collaboratif est le dépôt GitHub privé, partagé dans le binôme : historique de `main`, relecture croisée avant chaque push (README A.2, D-44), et rendus en PDF dans `docs/rendus/` (`docs/rendus/README.md`) |
| C8 | Documentation utilisateur en trois versions | Atteint | « Documentation utilisateur » : une présentation commune et trois versions (professeur, personnel et direction, référents numériques et administrateurs), en PDF dans `docs/rendus/`. L'adresse du serveur interne, `https://tickettournelle.lan`, a été ajoutée le 28/11/2026, dans la présentation commune |
| C9 | Cadre AP : binôme, jalons, questions au MOA, hypothèses | Atteint | Hypothèses H1 à H16 (CdC §10), dont les questions au MOA H8, H14, H15, H16 ; 51 décisions signées dans le journal ; une fusion par séance (`6e65302` S5, `54a9f38` S6, `991c6ff` S7, `79fdcd8` S8) |

## 2. Décisions clés

Les dix décisions du journal qui ont le plus changé le projet, dans l'ordre chronologique :

| N° | Décision | Pourquoi elle compte |
| --- | --- | --- |
| D-01 | Debian 13 plutôt que Debian 12 | Elle a fixé toute la pile (PHP 8.4, MariaDB 11.8) sur des versions maintenues jusqu'en 2030, sans aucun dépôt tiers. |
| D-06 | Le MPD SQL reste la source de vérité du schéma | Les contraintes de sécurité du schéma (CHECK, RESTRICT, droits SQL de `tt_app`) ne peuvent pas disparaître par une génération automatique de Doctrine. |
| D-08 | Hasher Argon2id déclaré explicitement | On a découvert que le mode « auto » de Symfony choisit bcrypt : sans cette ligne et son test, l'exigence ENF-01 n'était pas tenue. |
| D-26 | Dates enregistrées en UTC, affichées à l'heure de Paris | Elle a corrigé une heure d'écart entre PHP et MariaDB qui faussait l'expiration des liens et l'ordre du journal d'audit. |
| D-27 | Un TicketVoter appelé sur chaque route | C'est la protection contre l'IDOR : un compte ne voit que ses tickets, et un test échoue si une nouvelle route à numéro de ticket est oubliée. |
| D-28 | Cycle de vie écrit comme une table de transitions | Les 8 statuts et leurs règles sont à un seul endroit, qui se lit en face du CdC §3 et que l'on teste rôle par rôle. |
| D-36 | Seuls les noms de serveur connus sont acceptés dans l'en-tête Host | Elle a fermé un défaut réel, des liens de réinitialisation empoisonnés, par deux barrières : `trusted_hosts` dans Symfony, et un serveur Nginx par défaut qui répond 421. |
| D-37 | Pièces jointes contrôlées puis ré-encodées | Une image ré-encodée perd ses métadonnées (dont la position GPS) et tout code caché, ce qu'un simple contrôle du type ne garantit pas. |
| D-43 | Sauvegarde chiffrée par clé publique, restauration testée | Un serveur ou un disque de sauvegarde volé ne livre rien, et la restauration a été prouvée sur une base vide. |
| D-44 | Relecture croisée au moment du push | La relecture du binôme a lieu là où le code devient public, et chacun peut défendre à l'oral la partie de l'autre. |

## 3. Serveur interne et reste à faire

### 3.1 Mesures prouvées sur le serveur interne (R4)

| N° | Mesure | Exigence |
| --- | --- | --- |
| P01 | HTTPS obligatoire, HTTP redirigé, HSTS | ENF-29 |
| P02 | Mode debug désactivé, versions masquées | ENF-29, R1 §2 |
| P03 | Seuls les ports 80 et 443 ouverts aux utilisateurs | C3, R1 §4 |
| P04 | SSH par clé, root interdit, réseau d'administration seulement | R1 §2 |
| P05 | MariaDB en écoute locale uniquement | R1 §2 |
| P06 | Secrets dans .env.local, droits restreints | ENF-10 |
| P07 | Mises à jour de sécurité automatiques | ENF-23 |
| P08 | Barrière « poste autorisé » sur /admin | R1 §4 |
| P09 | Sauvegarde quotidienne vers un support séparé, rétention 14 jours | ENF-18 à ENF-20 |
| P10 | Restauration depuis le support séparé | ENF-21 |
| P11 | Scénarios M03, M16, M17 et M26 rejoués en production | R1 §3 |

Les onze mesures ont été **prouvées le 28/11/2026 sur la VM**. Les preuves sont dans le R4 en ligne : section 7
« Preuves sur le serveur interne », et annexe VM, blocs A à D. La procédure d'installation du serveur interne et la
façon de refaire chaque preuve se trouvent dans `docs/installation-vm.md` (étape 10). Le poste autorisé de P08 y est
le PC du binôme, `192.168.221.1`. `docs/exploitation.md` reste la procédure pour un futur serveur du lycée.

### 3.2 Recette S9 et procès-verbal

Cas F01 à F24 (fonctionnels) et S01 à S23 (sécurité), voir le Plan de recette ; PV signé par le MOA avant la mise en
service (S10).

Le PV a été rempli le 28/11/2026 : 47 cas conformes sur 47, aucune anomalie ouverte (`docs/rendus/plan-de-recette-et-PV.pdf`).
La décision et la signature du MOA restent à recueillir.

### 3.3 Autres points ouverts

- **H8** : le MOA doit fixer la durée de conservation de la table `journal_audit`, que l'application ne purge pas.
  C'est un risque résiduel noté pour le R5 (`docs/exploitation.md` §15).
- **ENF-25 (H2)** : faire le test de charge simple prévu en S9 (pages en moins de 2 s avec 50 utilisateurs connectés).
- **Serveur interne sur le poste du binôme (D-51)** : trois risques résiduels, à noter pour le R5.
  - Le service ne fonctionne que lorsque ce poste est allumé (ENF-24).
  - Le disque des sauvegardes est un second disque de la même machine physique (ENF-19).
  - La clé privée de sauvegarde reste sur le PC du binôme (WSL), jamais sur la VM. Un vol du poste livrerait donc à la
    fois les sauvegardes et la clé qui les déchiffre. C'est un risque accepté pour la démonstration (RR-01 du R5) ;
    en production, la clé est gardée sur une clé USB et sur papier uniquement (D-43).
- **US21** : la limite décrite au §1.1 (PDF par l'impression du navigateur) est à présenter au MOA, qui dira s'il faut
  la traiter avant la mise en service.
