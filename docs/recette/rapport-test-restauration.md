# Rapport de test de restauration · Ticket'Tournelle

Livrable du jalon bloquant **S8** (« Rapport de test de restauration »), repris comme preuve dans le rapport **R4**. Exigences : ENF-18 à
ENF-21, ENF-24 (remise en service en moins d'une demi-journée). Décision : D-43.

> Une sauvegarde jamais restaurée ne prouve rien. Ce test restaure une vraie sauvegarde sur une base **vide**,
> à part, et vérifie que tout est revenu : nombre de lignes et empreinte de chaque pièce jointe.

| Champ | Valeur |
| --- | --- |
| Binôme | William Matondo Ngongo · Woodkens Guervil |
| Date du test | 27/11/2026 (sauvegarde faite à 15 h 32, heure de Paris) |
| Testeur | Woodkens Guervil |
| Machine | poste de développement (WSL2, Debian 13) |
| Version de l'application (commit) | `db32253` (branche `feature/s8`), code identique à la fusion `79fdcd8` dans `main` |
| Sauvegarde restaurée | `tickettournelle-20261127-153207.tar.age` |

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
`tickettournelle_restauration`. La copie en clair de l'archive, extraite dans `/var/tmp/tickettournelle-restauration.XXXXXX`,
est **toujours effacée par le script** à la fin, même en cas d'échec ou de Ctrl+C. Les restes d'un test coupé
brutalement sont effacés au lancement suivant : la copie en clair ne peut pas rester sur le disque par oubli.

## 2. Procédure (à lancer par le testeur)

1. Faire une sauvegarde fraîche, et noter le nom du fichier affiché :

   ```bash
   sudo /usr/local/sbin/tickettournelle-sauvegarde
   ```

2. Vérifier qu'elle est sur la destination séparée, avec son empreinte, en droits 600 :

   ```bash
   sudo ls -l /var/backups/tickettournelle-externe/
   ```

3. Lancer le test de restauration avec la **clé privée**, sur le poste qui la garde (poste de développement),
   **jamais sur le serveur**, même le temps du test (D-43, D-47). Pour une sauvegarde du serveur, copier d'abord
   l'archive et son `.sha256` vers ce poste (`docs/installation-vm.md`, P10). Remplacer le nom du fichier :

   ```bash
   sudo deploy/commun/restauration.sh /var/backups/tickettournelle-externe/tickettournelle-AAAAMMJJ-HHMMSS.tar.age /chemin/vers/cle-sauvegarde-tickettournelle.txt
   ```

4. Recopier le rapport affiché à la fin dans le tableau du §3, et faire les captures.

5. Examiner si besoin la base restaurée, puis la supprimer avec la commande affichée à la fin du script (c'est une
   copie de test ; la copie en clair de l'archive a déjà été effacée par le script) :

   ```bash
   sudo mariadb tickettournelle_restauration -e "SELECT id_ticket, statut, date_creation FROM ticket ORDER BY id_ticket DESC LIMIT 5"
   ```

   ```bash
   sudo mariadb -e 'DROP DATABASE IF EXISTS tickettournelle_restauration'
   ```

## 3. Résultats

| Mesure | Attendu (manifeste) | Retrouvé | Conforme |
| --- | --- | --- | --- |
| Empreinte du fichier chiffré | identique | identique | ☑ |
| Empreintes des fichiers de la sauvegarde | toutes identiques | toutes identiques | ☑ |
| Tickets | 5 | 5 | ☑ |
| Comptes | 12 | 12 | ☑ |
| Pièces jointes (avec empreinte identique) | 1 | 1 | ☑ |
| Lignes du journal d'audit | 79 | 79 | ☑ |
| Contrôles en échec | 0 | 0 | ☑ |
| **Durée totale** | moins d'une demi-journée (ENF-24) | 2 s | ☑ |

> **Capture 1** — la sauvegarde (étape 1) et le contenu de la destination (étape 2).
>
> *[insérer la capture ici]*

> **Capture 2** — le rapport affiché à la fin du test de restauration (étape 3).
>
> *[insérer la capture ici]*

**Contrôle complémentaire (ENF-30, D-37)** : `exiftool -r uploads` ne trouve aucune donnée GPS dans les pièces
jointes du poste. La photo envoyée a bien perdu ses métadonnées EXIF au ré-encodage.

**Conclusion** : **conforme**. La sauvegarde `tickettournelle-20261127-153207.tar.age` a été déchiffrée avec la
clé privée, puis restaurée sur une base vide en 2 s. Tout ce qu'annonçait le manifeste a été retrouvé : 5 tickets,
12 comptes, 79 lignes du journal, et 1 pièce jointe dont l'empreinte correspond à celle enregistrée en base. Aucun
contrôle n'a échoué. Le test a été fait sur le poste de développement, où la destination est sur le même disque
que la base (ce n'est autorisé qu'en dev). Sur le serveur interne (machine virtuelle sur le poste du binôme, D-51),
il est rejoué à partir de son disque de sauvegarde séparé, `/srv/sauvegarde` (P10 de `docs/installation-vm.md`).
Les captures 1 et 2 sont à insérer aux emplacements prévus.

## 4. Pour l'oral

- **Pourquoi chiffrer avec une clé publique ?** Le serveur n'a que la clé publique : il sait chiffrer, pas
  déchiffrer. Si le serveur, ou le disque des sauvegardes, est volé, les sauvegardes restent illisibles.
- **Où est la clé privée ?** Hors du serveur et hors de Git, gardée par le binôme à trois endroits :
  - dans WSL, sur le poste du binôme, en dehors de la machine virtuelle ;
  - sur une clé USB dédiée ;
  - en copie papier sous enveloppe.

  Voir `docs/installation-vm.md`, étape 9 ; pour un futur serveur du lycée, `docs/exploitation.md` §12.1. Sans
  elle, aucune restauration n'est possible : elle se garde aussi précieusement que les données. Limite : le poste
  qui garde la clé est aussi celui qui fait tourner la VM et ses sauvegardes. C'est un risque accepté pour la
  démonstration (RR-01 du R5, D-51) ; en production, la clé est gardée sur une clé USB et sur papier uniquement
  (D-43).
- **Pourquoi un compte SQL à part ?** `tt_backup` ne peut que lire : un script de sauvegarde détourné ne peut
  rien modifier dans la base.
