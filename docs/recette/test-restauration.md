# Recette — Test de restauration d'une sauvegarde

Preuve pour le jalon **S8** (« rapport de test de restauration ») et le rapport **R4**. Exigences : ENF-18 à
ENF-21, ENF-24 (remise en service en moins d'une demi-journée). Décision : D-43.

> Une sauvegarde jamais restaurée ne prouve rien. Ce test restaure une vraie sauvegarde sur une base **vide**,
> à part, et vérifie que tout est revenu : nombre de lignes et empreinte de chaque pièce jointe.

| Champ | Valeur |
| --- | --- |
| Binôme | William Matondo Ngongo · Woodkens Guervil |
| Date du test | *à compléter* |
| Testeur | *à compléter* |
| Machine | *à compléter* (poste de développement WSL2 / serveur du lycée) |
| Version de l'application (commit) | *à compléter : `git log --oneline -1`* |
| Sauvegarde restaurée | *à compléter : nom du fichier `tickettournelle-AAAAMMJJ-HHMMSS.tar.age`* |

## 1. Ce qui est vérifié

| N° | Contrôle | Comment |
| --- | --- | --- |
| 1 | Le fichier chiffré n'a pas été abîmé | empreinte SHA-256 du fichier, comparée à celle écrite à côté |
| 2 | Seule la clé privée déchiffre | déchiffrement avec `age -d -i <clé>` |
| 3 | Chaque fichier de la sauvegarde est intact | empreintes du manifeste (`empreintes.sha256`) |
| 4 | Toutes les données sont revenues | nombre de tickets, de comptes, de pièces jointes et de lignes du journal, comparé au manifeste écrit au moment de la sauvegarde |
| 5 | Chaque pièce jointe est retrouvée, identique | empreinte de chaque fichier comparée à `piece_jointe.empreinte` en base |
| 6 | La remise en service est assez rapide | durée totale mesurée (ENF-24 : moins d'une demi-journée) |

Le script n'écrase **jamais** la vraie base ni les vraies pièces jointes : il restaure dans la base
`tickettournelle_restauration` et dans `/var/tmp/tickettournelle-restauration/`.

## 2. Procédure (à lancer par le testeur)

1. Faire une sauvegarde fraîche, et noter le nom du fichier affiché :

   ```bash
   sudo /usr/local/sbin/tickettournelle-sauvegarde
   ```

2. Vérifier qu'elle est sur la destination séparée, avec son empreinte, en droits 600 :

   ```bash
   sudo ls -l /var/backups/tickettournelle-externe/
   ```

3. Lancer le test de restauration avec la **clé privée**, qui n'est pas sur le serveur : la brancher (clé USB)
   le temps du test, puis la retirer. Remplacer le nom du fichier :

   ```bash
   sudo deploy/commun/restauration.sh /var/backups/tickettournelle-externe/tickettournelle-AAAAMMJJ-HHMMSS.tar.age /chemin/vers/cle-sauvegarde-tickettournelle.txt
   ```

4. Recopier le rapport affiché à la fin dans le tableau du §3, et faire les captures.

5. Examiner si besoin la base restaurée, puis la supprimer (c'est une copie de test) :

   ```bash
   sudo mariadb tickettournelle_restauration -e "SELECT id_ticket, statut, date_creation FROM ticket ORDER BY id_ticket DESC LIMIT 5"
   ```

   ```bash
   sudo mariadb -e 'DROP DATABASE tickettournelle_restauration' && sudo rm -rf /var/tmp/tickettournelle-restauration
   ```

## 3. Résultats

| Mesure | Attendu (manifeste) | Retrouvé | Conforme |
| --- | --- | --- | --- |
| Empreinte du fichier chiffré | identique | *à compléter* | ☐ |
| Empreintes des fichiers de la sauvegarde | toutes identiques | *à compléter* | ☐ |
| Tickets | *à compléter* | *à compléter* | ☐ |
| Comptes | *à compléter* | *à compléter* | ☐ |
| Pièces jointes (avec empreinte identique) | *à compléter* | *à compléter* | ☐ |
| Lignes du journal d'audit | *à compléter* | *à compléter* | ☐ |
| Contrôles en échec | 0 | *à compléter* | ☐ |
| **Durée totale** | moins d'une demi-journée (ENF-24) | *à compléter* s | ☐ |

> **Capture 1** — la sauvegarde (étape 1) et le contenu de la destination (étape 2).
>
> *[insérer la capture ici]*

> **Capture 2** — le rapport affiché à la fin du test de restauration (étape 3).
>
> *[insérer la capture ici]*

**Conclusion** : *à compléter.*

## 4. Pour l'oral

- **Pourquoi chiffrer avec une clé publique ?** Le serveur n'a que la clé publique : il sait chiffrer, pas
  déchiffrer. Si le serveur, ou le disque des sauvegardes, est volé, les sauvegardes restent illisibles.
- **Où est la clé privée ?** Hors du serveur et hors de Git : sur une clé USB rangée au lycée, et en copie papier
  sous enveloppe (voir `docs/exploitation.md`). Sans elle, aucune restauration n'est possible : elle se garde
  aussi précieusement que les données.
- **Pourquoi un compte SQL à part ?** `tt_backup` ne peut que lire : un script de sauvegarde détourné ne peut
  rien modifier dans la base.
