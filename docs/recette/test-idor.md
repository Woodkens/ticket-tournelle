# Recette sécurité — Test IDOR croisé A/B sur les tickets

Preuve pour le rapport de recette **R4**. Références : R1 §3.2 (scénario de risque), CdC §2.1 (matrice des droits),
ENF-14 (journalisation des refus), décision D-27.

| Champ | Valeur |
| --- | --- |
| Binôme | William Matondo Ngongo · Woodkens Guervil |
| Séance | S7 |
| Date du test manuel | 27/11/2026 |
| Testeur | Woodkens Guervil |
| Version testée (commit) | `c65f46e` (branche `feature/tickets`), fusionnée dans `main` par `991c6ff` |
| Résultat | **Conforme** : voir §4 |

## 1. Ce qu'on vérifie

**IDOR** (*Insecure Direct Object Reference*) : accéder à l'objet d'un autre en changeant simplement son numéro
dans l'adresse. Ici, les numéros de ticket se suivent (`/fr/tickets/1`, `/fr/tickets/2`…) : ils se devinent.

La protection ne repose donc pas sur le secret du numéro, mais sur une vérification **côté serveur, à chaque
requête** : le `TicketVoter` demande si CE compte a le droit de faire CETTE action sur CE ticket
(`src/Security/Voter/TicketVoter.php`, règles dans `src/Ticket/ReglesTickets.php`).

**Résultat attendu** quand B vise le ticket de A :

1. le serveur répond **403 Accès refusé** ;
2. **rien n'est modifié** en base (ticket, commentaires, historique) ;
3. une ligne **`ACCESS_DENIED`** est écrite dans `journal_audit`, avec le compte de B et le ticket visé.

## 2. Test automatique

`tests/Controller/Ticket/IdorTest.php` joue ce scénario sur **toutes** les routes qui reçoivent un numéro de
ticket, avec des requêtes bien formées et un jeton CSRF valide (le refus vient donc bien du contrôle d'accès).
Un test échoue si une nouvelle route à numéro de ticket n'est pas ajoutée à la liste.

```bash
php bin/phpunit tests/Controller/Ticket/IdorTest.php --testdox
```

| Route | Méthode | B sur le ticket de A |
| --- | --- | --- |
| `/fr/tickets/{id}` | GET | 403 |
| `/fr/tickets/{id}/commenter` | POST | 403 |
| `/fr/tickets/{id}/prendre` | POST | 403 |
| `/fr/tickets/{id}/reprendre` | POST | 403 |
| `/fr/tickets/{id}/affecter` | POST | 403 |
| `/fr/tickets/{id}/statut` | POST | 403 |
| `/fr/tickets/{id}/priorite` | POST | 403 |
| `/fr/tickets/{id}/annuler` | POST | 403 |
| `/fr/tickets/{id}/confirmer` | POST | 403 |
| `/fr/tickets/{id}/rouvrir` | POST | 403 |

Le test est rejoué avec le ticket de A dans trois états (Nouveau, En cours, Résolu), puis avec la Direction,
un technicien (qui ne peut pas annuler ni confirmer à la place du déclarant) et le compte administrateur
(qui ne déclare pas de ticket). La même règle protège les notifications
(`tests/Controller/Ticket/NotificationsTicketTest.php`).

> **Capture 1** — sortie de la commande ci-dessus, tous les tests au vert.
>
> *[insérer la capture ici]*

## 3. Scénario manuel pas à pas

### 3.1 Préparation

Deux comptes utilisateurs ordinaires (rôle `ROLE_USER`), créés par l'administrateur ou par la console :

Comptes de test fictifs de la base de développement. Leurs adresses e-mail ne sont pas recopiées ici
(données de compte, dépôt Git partagé) : on les désigne par leur numéro `id_utilisateur`.

| Compte | `id_utilisateur` | Rôle |
| --- | --- | --- |
| A | 10 | Utilisateur |
| B | 11 | Utilisateur |
| Technicien (pour les tickets de B) | 12 | Technicien |

Ticket visé : **N = 1**, déclaré par A.

Deux navigateurs différents (ou une fenêtre normale et une fenêtre privée), pour rester connecté aux deux comptes
en même temps. Au moins une salle en base (`php bin/console app:import-salles docs/exemples/import-salles-exemple.csv`).

### 3.2 Étapes

| N° | Qui | Action | Résultat attendu | Obtenu |
| --- | --- | --- | --- | --- |
| 1 | A | Se connecter, « Déclarer un incident », envoyer. Noter le numéro **N** affiché (« Ticket #N enregistré »). | Le détail du ticket #N s'affiche. | ☑ ticket #1 |
| 2 | B | Se connecter, ouvrir « Mes tickets ». | Le ticket #N **n'apparaît pas** dans la liste de B. | ☑ |
| 3 | B | Taper dans la barre d'adresse : `https://localhost/fr/tickets/N`. | Page **« Accès refusé »** (403). Aucune information du ticket n'est visible. | ☑ 403 sur `/fr/tickets/1` |
| 4 | B | Déclarer son propre ticket (numéro **M**), l'ouvrir, puis remplacer **M** par **N** dans l'adresse. | Même page 403. | — non rejoué à la main (même route que l'étape 3) ; couvert par `IdorTest` |
| 5 | B | Sur son ticket #M, ouvrir les outils du navigateur (F12), onglet Réseau. Écrire un commentaire, puis rejouer la requête en remplaçant `/tickets/M/commenter` par `/tickets/N/commenter` (clic droit → « Modifier et renvoyer »). | Réponse **403**. | ☑ 403 sur le POST `/fr/tickets/1/commenter` rejoué |
| 6 | B | Même manipulation avec `/tickets/N/annuler`. | Réponse **403**. | — non rejoué à la main ; couvert par `IdorTest` (10 routes, 3 états du ticket) |
| 7 | B | Taper `https://localhost/fr/tickets/file`. | Page 403 : la file de tous les tickets est réservée aux techniciens et aux administrateurs. | ☑ |
| 8 | A | Recharger le détail du ticket #N. | Statut toujours « Nouveau », aucun commentaire de B, historique inchangé. | ☑ |
| 9 | A | Ajouter un commentaire sur son ticket #N. | Le commentaire est publié : la même action, permise à son propriétaire. | ☑ |

> **Capture 2** — étape 3 : la page 403 dans le navigateur de B, avec l'adresse `/fr/tickets/N` visible.
>
> *[insérer la capture ici]*

> **Capture 3** — étape 5 ou 6 : la requête rejouée dans l'onglet Réseau et sa réponse 403.
>
> *[insérer la capture ici]*

> **Capture 4** — étape 8 : le ticket #N intact, vu par A.
>
> *[insérer la capture ici]*

### 3.3 Vérification dans la base

Les refus sont journalisés avec le compte de B (`id_acteur`) et le ticket visé (`cible_id`). Les dates sont en UTC.

```bash
sudo mariadb tickettournelle -e "SELECT date_action, action, id_acteur, cible_type, cible_id, detail FROM journal_audit WHERE action = 'ACCESS_DENIED' ORDER BY id_log DESC LIMIT 10"
```

Le ticket de A n'a pas bougé (remplacer `N`) :

```bash
sudo mariadb tickettournelle -e "SELECT id_ticket, statut, id_declarant, id_assigne FROM ticket WHERE id_ticket = N; SELECT COUNT(*) AS commentaires FROM commentaire WHERE id_ticket = N; SELECT ancien_statut, nouveau_statut, id_auteur FROM historique_statut WHERE id_ticket = N"
```

> **Capture 5** — les lignes `ACCESS_DENIED` de B, avec `cible_type = ticket` et `cible_id = N`.
>
> *[insérer la capture ici]*

## 4. Résultat

| Critère | Attendu | Obtenu |
| --- | --- | --- |
| B ne voit pas le ticket de A (liste et détail) | 403, aucune donnée affichée | ☑ conforme · ☐ non conforme |
| B ne commente pas, n'annule pas, ne modifie pas le ticket de A | 403, base inchangée | ☑ conforme · ☐ non conforme |
| Chaque tentative est journalisée | `ACCESS_DENIED` avec B et le ticket visé | ☑ conforme · ☐ non conforme |
| A garde tous ses droits sur son ticket | actions acceptées | ☑ conforme · ☐ non conforme |

**Journal relevé après le test** (base de développement, dates en UTC, soit une heure de plus à Paris) :

| `date_action` (UTC) | `id_acteur` | `cible_type` | `cible_id` | `detail` | Étape |
| --- | --- | --- | --- | --- | --- |
| 27/11/2026 08:38:55 | 11 (B) | ticket | 1 | `app_ticket_voir` | 3 |
| 27/11/2026 09:11:50 | 11 (B) | ticket | 1 | `app_ticket_commenter` | 5 |
| 27/11/2026 09:21:03 | 11 (B) | — | — | `app_tickets_file` | 7 |

Trois lignes `ACCESS_DENIED`, une par tentative de B, toutes au nom de B ; les deux premières désignent le
ticket #1. La file (étape 7) n'est pas un ticket précis : `cible_type` est vide, c'est le comportement attendu.

**État du ticket #1 après le test** : statut « Nouveau », 1 ligne d'historique (la création), 1 commentaire,
écrit par A (étape 9) ; aucun commentaire de B.

**Test automatique** : `IdorTest` 9/9 au vert (225 assertions), relancé sur `main` après la fusion
(`991c6ff`) ; suite complète 197/197.

**Conclusion** : **conforme**. B a été refusé en 403 sur `/fr/tickets/1` et sur un POST
`/fr/tickets/1/commenter` rejoué à la main, chaque refus est journalisé, et le ticket de A n'a pas été modifié.
Les étapes 4 et 6 n'ont pas été rejouées à la main ; elles sont couvertes par le test automatique, qui vise les
10 routes à numéro de ticket. Les captures 1 à 5 sont à insérer aux emplacements prévus.

## 5. Pour l'oral

- **Pourquoi 403 et pas 404 ?** Les numéros se suivent : cacher l'existence d'un ticket ne protège rien. Le 403
  est journalisé, ce qui permet de repérer quelqu'un qui essaie des numéros.
- **Pourquoi ne pas se contenter de cacher les boutons ?** Un bouton caché n'empêche pas d'écrire la requête à la
  main (étapes 5 et 6). La seule barrière fiable est celle du serveur.
- **Où est la règle ?** À un seul endroit : `ReglesTickets`. Le Voter l'applique sur chaque route, et le service
  la revérifie juste avant d'écrire.
