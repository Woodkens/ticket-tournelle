# Ticket'Tournelle — Installation du serveur interne sur la machine virtuelle

Installation pas à pas du serveur de production sur une machine virtuelle VMware. Cette VM est le serveur interne
du projet (C3, D-51) : il n'y a pas de serveur au lycée. Elle sert aussi de serveur de démonstration pour l'oral.
Chaque commande est tapée par Woodkens, dans l'ordre. Les résultats de l'étape 10 sont les preuves P01 à P11 du R4.

Références : `docs/exploitation.md` (même procédure, pour un futur serveur du lycée), R1 §2 et §4,
R2 (ENF-10 à ENF-32), décisions D-36, D-37, D-41 à D-43, D-46 à D-48, D-50 et D-51.

| Réglage | Valeur |
| --- | --- |
| Système | Debian 13 « Trixie », VM VMware |
| Adresse de la VM | `192.168.221.10` (fixe) |
| Nom du serveur | `tickettournelle.lan` (entrée dans le fichier hosts de Windows, étape 6) |
| Poste d'administration | le PC Windows, `192.168.221.1` : seul autorisé en SSH et sur les pages `/admin` |
| Compte d'administration de la VM | `woodkens` (sudo) ; root verrouillé |
| Support de sauvegarde séparé | `/srv/sauvegarde` (`LABEL=sauvegarde`, root, 700), autre disque que la base |
| Code de l'application | `/var/www/ticket-tournelle`, propriété de root |
| Compte qui exécute PHP | `tickettournelle` (compte système, sans shell ni mot de passe) |

**Déjà fait à la main, à ne pas refaire** :

- compte `woodkens` avec sudo, root verrouillé ;
- SSH par clé seulement (`/etc/ssh/sshd_config.d/10-tickettournelle.conf`) ;
- ufw : 22 depuis `192.168.221.1`, 80 et 443 ;
- unattended-upgrades ;
- adresse IP fixe ;
- disque de sauvegarde monté sur `/srv/sauvegarde`.

> **Règles** :
> - **Aucune valeur secrète dans ce document**, dans Git ou dans Trello (ENF-12). Les secrets sont générés sur
>   la VM par Woodkens, de deux façons :
>   - soit écrits directement dans le fichier qui les utilise, sans être affichés ;
>   - soit tapés en saisie cachée.
>
>   Seule `TOTP_ENCRYPTION_KEY` est affichée, une seule fois, pour être sauvegardée (étape 4).
> - **Coller les commandes une par une**, surtout celles qui attendent une saisie cachée : le mot de passe de `sudo`,
>   `create-db.sh` et `app:create-user`. Une ligne collée en même temps qu'elles serait lue comme mot de passe.
> - **Où taper chaque commande** :
>   - **[VM]** : terminal SSH sur la VM ;
>   - **[Windows]** : PowerShell sur le PC ;
>   - **[WSL]** : Debian du poste de développement.
> - La **clé privée de sauvegarde ne va jamais sur la VM** (D-43, D-47). La clé privée de la clé de déploiement
>   GitHub, elle, ne quitte jamais la VM.

---

## 1. Paquets

**[VM]** Mettre à jour la liste des paquets disponibles :

```bash
sudo apt-get update
```

**[VM]** Installer la pile depuis les dépôts officiels Debian (ENF-22). `php8.4-gd` ré-encode les photos (D-37),
`age` chiffre les sauvegardes (D-43) et `rsyslog` écrit le journal de sécurité (D-42) :

```bash
sudo apt-get install -y nginx mariadb-server composer git age rsyslog logrotate openssl ca-certificates unzip curl php8.4-fpm php8.4-cli php8.4-mysql php8.4-xml php8.4-mbstring php8.4-intl php8.4-zip php8.4-curl php8.4-gd php8.4-opcache
```

**[VM]** Noter les versions installées, pour le rapport (ENF-22) :

```bash
apt policy nginx php8.4-fpm mariadb-server age composer
```

**[VM]** Vérifier que les extensions PHP dont l'application a besoin sont chargées. Attendu : les 7 noms (`Zend OPcache`
peut apparaître deux fois) :

```bash
php -m | grep -E -i -x 'gd|intl|mbstring|pdo_mysql|sodium|zip|zend opcache'
```

## 2. Compte système et code

**[VM]** Créer le compte qui exécutera PHP. Il n'a ni shell ni mot de passe, donc personne ne peut s'y connecter :

```bash
sudo adduser --system --group --home /var/www/ticket-tournelle --no-create-home --shell /usr/sbin/nologin tickettournelle
```

### 2.1 Clé de déploiement GitHub (lecture seule, propre à la VM)

On ne copie **jamais** sa clé SSH personnelle sur la VM. Une clé de déploiement ne donne accès qu'à ce dépôt, et
en lecture seule : si la VM est compromise, l'attaquant ne peut ni modifier le code sur GitHub ni atteindre vos
autres dépôts.

**[VM]** Créer le dossier SSH de root, lisible par root seulement :

```bash
sudo install -d -o root -g root -m 0700 /root/.ssh
```

**[VM]** Créer la paire de clés de la VM. Elle n'a pas de phrase de passe, pour que les mises à jour se fassent
sans saisie ; c'est acceptable parce qu'elle ne fait que lire ce dépôt et qu'elle n'est lisible que par root :

```bash
sudo ssh-keygen -t ed25519 -N '' -C 'deploiement-vm-tickettournelle' -f /root/.ssh/tickettournelle_deploy
```

**[VM]** Afficher la clé **publique** (une ligne `ssh-ed25519 …`), la seule partie à copier sur GitHub :

```bash
sudo cat /root/.ssh/tickettournelle_deploy.pub
```

**[navigateur]** Sur GitHub, ouvrir le dépôt `Woodkens/ticket-tournelle` → *Settings* → *Deploy keys* → *Add deploy
key*. Titre : « VM tickettournelle (lecture seule) ». Coller la ligne, **laisser décochée** la case *Allow write
access*, puis valider.

**[VM]** Indiquer à SSH d'utiliser cette clé, et elle seule, pour GitHub :

```bash
printf 'Host github.com\n    IdentityFile /root/.ssh/tickettournelle_deploy\n    IdentitiesOnly yes\n' | sudo tee /root/.ssh/config >/dev/null && sudo chmod 600 /root/.ssh/config
```

**[VM]** Récupérer une seule fois la clé d'hôte de GitHub dans un fichier, pour la contrôler avant de lui faire
confiance :

```bash
ssh-keyscan -t ed25519 github.com > /tmp/github-hostkey
```

**[VM]** Afficher son empreinte. Elle doit être **identique** à l'empreinte ED25519 publiée par GitHub (page
« GitHub's SSH key fingerprints » de docs.github.com, à ouvrir sur le PC). Si elle diffère, s'arrêter : quelqu'un
s'intercale entre la VM et GitHub.

```bash
ssh-keygen -lf /tmp/github-hostkey
```

**[VM]** Une fois l'empreinte vérifiée, l'enregistrer comme clé connue de root :

```bash
sudo install -o root -g root -m 0644 /tmp/github-hostkey /root/.ssh/known_hosts
```

**[VM]** Tester l'accès. Attendu : « Hi Woodkens/ticket-tournelle! You've successfully authenticated, but GitHub
does not provide shell access. » (le code de sortie 1 est normal) :

```bash
sudo ssh -T git@github.com
```

### 2.2 Récupération du code

**[VM]** Cloner le dépôt en root : le code appartient à root, donc l'application ne peut pas se modifier elle-même :

```bash
sudo git clone git@github.com:Woodkens/ticket-tournelle.git /var/www/ticket-tournelle
```

**[VM]** Vérifier que le dernier commit est bien celui de `origin/main` sur le PC (`git log --oneline -1 origin/main`) :

```bash
sudo git -C /var/www/ticket-tournelle log --oneline -1
```

**[VM]** Créer les seuls dossiers où l'application peut écrire : `var/` (cache) et le dossier des pièces jointes,
hors de `public/` (ENF-30) :

```bash
sudo install -d -o tickettournelle -g tickettournelle -m 0750 /var/www/ticket-tournelle/var /var/lib/tickettournelle /var/lib/tickettournelle/uploads
```

**[VM]** Se placer dans le projet : toutes les commandes suivantes de la VM partent de ce dossier :

```bash
cd /var/www/ticket-tournelle
```

## 3. MariaDB et comptes SQL (R1 §4, D-06, D-46)

**[VM]** Installer le réglage qui fait écouter MariaDB sur l'adresse locale seulement (P05), puis redémarrer :

```bash
sudo install -o root -g root -m 0644 deploy/prod/mariadb-tickettournelle.cnf /etc/mysql/mariadb.conf.d/60-tickettournelle.cnf && sudo systemctl restart mariadb
```

**[VM]** Retirer les réglages d'exemple de MariaDB :

```bash
sudo mariadb-secure-installation
```

Réponses :

- mot de passe actuel de root : Entrée (root se connecte par le socket local, sans mot de passe) ;
- *Switch to unix_socket authentication* : **n** (c'est déjà le cas) ;
- *Change the root password* : **n** ;
- puis **Y** à toutes les autres questions : retirer les comptes anonymes, interdire root à distance, retirer la
  base `test`, recharger les droits.

**[VM]** Générer **deux** mots de passe différents, un pour `tt_app` et un pour `tt_migrate`. Lancer la commande deux
fois. Celui de `tt_migrate` est rangé par le script chez root, et celui de `tt_app` ne sert que le temps de
l'installation : l'étape 4 le remplace par un nouveau, que personne ne voit. Ne les écrire dans aucun fichier du
dépôt :

```bash
openssl rand -hex 24
```

**[VM]** Créer la base à partir du MPD et les comptes `tt_app` et `tt_migrate`.
- **Coller cette commande seule**, puis attendre ses questions : une ligne collée après elle serait lue comme le
  premier mot de passe.
- Les mots de passe sont demandés en saisie cachée, deux fois chacun : `tt_app` d'abord, puis `tt_migrate`.
- L'accès de `tt_migrate` est rangé chez root (`/root/.config/tickettournelle/migrate.env`, 600).
- Le script affiche, pour information, la ligne `DATABASE_URL` attendue dans `.env.local`. L'étape 4 l'écrit
  elle-même.

```bash
sudo deploy/prod/create-db.sh
```

**[VM]** Créer le compte de sauvegarde `tt_backup`, en lecture seule. Son mot de passe est tiré au hasard et rangé
directement dans `/etc/tickettournelle/sauvegarde.cnf` (root, 600), sans être affiché :

```bash
sudo deploy/commun/create-backup-account.sh
```

**[VM]** Contrôler les droits de `tt_app`. Attendu : SELECT, INSERT, UPDATE sur les tables métier, SELECT, INSERT
seulement sur `historique_statut` et `journal_audit`, et jamais DELETE, DROP, ALTER ni GRANT :

```bash
sudo mariadb -N -e "SHOW GRANTS FOR 'tt_app'@'127.0.0.1'" | grep -v 'GRANT USAGE'
```

## 4. Fichier `.env.local` (ENF-10)

**[VM]** Créer le fichier vide **avec ses droits définitifs**, avant d'y écrire un secret : root et le groupe du
compte de l'application, 640 :

```bash
sudo install -o root -g tickettournelle -m 0640 /dev/null /var/www/ticket-tournelle/.env.local
```

Aucun secret n'est tapé dans un éditeur : chaque valeur secrète est générée directement dans le fichier. Le fichier
contiendra ces dix variables :

| Variable | Valeur | Secret | Écrite par |
| --- | --- | --- | --- |
| `APP_ENV` | `prod` | non | le bloc des réglages ci-dessous |
| `APP_DEBUG` | `0` | non | le bloc des réglages |
| `TRUSTED_HOSTS` | `'^tickettournelle\.lan$'` (avec les apostrophes) | non | le bloc des réglages |
| `DEFAULT_URI` | `https://tickettournelle.lan` | non | le bloc des réglages |
| `UPLOAD_DIR` | `/var/lib/tickettournelle/uploads` | non | le bloc des réglages |
| `MAILER_DSN` | `null://null` : pas de relais SMTP sur la VM (H6), aucun e-mail ne part ; les comptes de démonstration sont donc créés à la console (étape 7) | non | le bloc des réglages |
| `MAILER_FROM` | `ne-pas-repondre@tickettournelle.lan` | non | le bloc des réglages |
| `APP_SECRET` | 64 caractères hexadécimaux, que personne n'a besoin de connaître | **oui** | générée dans le fichier, jamais affichée |
| `DATABASE_URL` | accès de `tt_app`, avec un nouveau mot de passe | **oui** | générée dans le fichier, jamais affichée |
| `TOTP_ENCRYPTION_KEY` | 32 octets en base64 | **oui** | générée dans le fichier, affichée **une fois** pour être sauvegardée |

**[VM]** Faire valider le mot de passe `sudo` **seul**, avant les commandes suivantes : `sudo` ne le redemandera pas
pendant 15 minutes. Sinon, sa question pourrait lire comme mot de passe une ligne collée avec la commande :

```bash
sudo -v
```

**[VM]** Écrire les sept réglages non secrets. Les apostrophes autour de `EOF` empêchent le shell de toucher aux
caractères `$` et `\` de `TRUSTED_HOSTS` :

```bash
sudo tee -a /var/www/ticket-tournelle/.env.local >/dev/null <<'EOF'
APP_ENV=prod
APP_DEBUG=0
TRUSTED_HOSTS='^tickettournelle\.lan$'
DEFAULT_URI=https://tickettournelle.lan
UPLOAD_DIR=/var/lib/tickettournelle/uploads
MAILER_DSN=null://null
MAILER_FROM=ne-pas-repondre@tickettournelle.lan
EOF
```

**[VM]** Générer `APP_SECRET` directement dans le fichier, sans jamais l'afficher. Ce secret n'a besoin d'être connu
de personne : il signe les jetons et les cookies de l'application. `printf` est une commande interne du shell, donc
la valeur n'apparaît pas dans la liste des processus :

```bash
printf 'APP_SECRET=%s\n' "$(openssl rand -hex 32)" | sudo tee -a /var/www/ticket-tournelle/.env.local >/dev/null
```

**[VM]** Écrire la ligne `DATABASE_URL`, pour l'instant avec le repère `<mot-de-passe-tt_app>` à la place du mot de
passe. La version de MariaDB est lue sur la VM. La ligne s'affiche pour contrôle ; elle ne contient encore aucun
secret :

```bash
printf 'DATABASE_URL="mysql://tt_app:<mot-de-passe-tt_app>@127.0.0.1:3306/tickettournelle?serverVersion=%s-MariaDB&charset=utf8mb4"\n' "$(sudo mariadb -N -B -e 'SELECT VERSION()' | grep -oE '^[0-9]+\.[0-9]+\.[0-9]+')" | sudo tee -a /var/www/ticket-tournelle/.env.local
```

**[VM]** Donner à `tt_app` un **nouveau** mot de passe, tiré au hasard, et l'écrire à la place du repère, sans jamais
l'afficher. Celui saisi à l'étape 3 ne sert plus.
- `ALTER USER` change le mot de passe pour les deux adresses du compte (`localhost` et `127.0.0.1`).
- `sed` remplace le repère dans le fichier, et garde ses droits.
- `mariadb` et `sed` lisent leurs instructions sur l'entrée standard, et `printf` est une commande interne du
  shell : le mot de passe n'apparaît ni dans la liste des processus ni dans l'historique.
- Tout tient sur une ligne : si une commande échoue, les suivantes ne sont pas lancées.

```bash
PW=$(openssl rand -hex 24) && printf "ALTER USER 'tt_app'@'localhost' IDENTIFIED BY '%s'; ALTER USER 'tt_app'@'127.0.0.1' IDENTIFIED BY '%s';\n" "$PW" "$PW" | sudo mariadb && printf 's#<mot-de-passe-tt_app>#%s#\n' "$PW" | sudo sed -i -f /dev/stdin /var/www/ticket-tournelle/.env.local; unset PW
```

**[VM]** Vérifier que le repère a bien été remplacé (attendu : `0`) :

```bash
sudo grep -c '<mot-de-passe-tt_app>' /var/www/ticket-tournelle/.env.local
```

**[VM]** Générer `TOTP_ENCRYPTION_KEY` directement dans le fichier. Contrairement à `APP_SECRET`, elle doit être
conservée : sans elle, une restauration ne pourrait pas relire les secrets TOTP des administrateurs.

```bash
printf 'TOTP_ENCRYPTION_KEY=%s\n' "$(openssl rand -base64 32)" | sudo tee -a /var/www/ticket-tournelle/.env.local >/dev/null
```

**[VM]** L'afficher **une seule fois**, pour la sauvegarder :

```bash
sudo grep '^TOTP_ENCRYPTION_KEY=' /var/www/ticket-tournelle/.env.local
```

> **Garder `TOTP_ENCRYPTION_KEY`** sur le PC, avec la clé privée de sauvegarde (étape 9) : sur une clé USB dédiée et
> en copie papier, jamais dans Git, Trello ou un e-mail, et sur la VM nulle part ailleurs que dans `.env.local`. Si
> elle est perdue, la double authentification de tous les administrateurs devra être réinitialisée.

**[VM]** Une fois la valeur recopiée, effacer l'écran du terminal :

```bash
clear
```

**[VM]** Vérifier, sans afficher aucune valeur, que les dix variables sont présentes (attendu : `10`) :

```bash
sudo grep -c -E '^(APP_ENV|APP_DEBUG|APP_SECRET|DATABASE_URL|TRUSTED_HOSTS|DEFAULT_URI|UPLOAD_DIR|MAILER_DSN|MAILER_FROM|TOTP_ENCRYPTION_KEY)=' .env.local
```

**[VM]** Vérifier les droits (attendu : `-rw-r----- root tickettournelle`) :

```bash
sudo ls -l .env.local
```

## 5. Installation de l'application

**[VM]** Installer les bibliothèques PHP figées dans `composer.lock`, sans les outils de développement. `--no-scripts`
empêche Composer de lancer des commandes de l'application en root :

```bash
sudo COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-scripts --no-interaction
```

**[VM]** Contrôler les dépendances installées (attendu : aucune vulnérabilité, ENF-23) :

```bash
composer audit --locked
```

**[VM]** Compiler `.env` et `.env.local` en un fichier PHP lu plus vite, puis lui donner les mêmes droits que
`.env.local`. Après toute modification de `.env.local`, relancer ces deux commandes :

```bash
sudo COMPOSER_ALLOW_SUPERUSER=1 composer dump-env prod && sudo chown root:tickettournelle .env.local.php && sudo chmod 640 .env.local.php
```

**[VM]** Créer le carnet des migrations (la table `doctrine_migration_versions`), avec le compte `tt_migrate`. Sur une
base neuve, il n'existe pas encore, et la commande suivante refuserait de travailler (« metadata storage is not
initialized »). `sudo bash -c` est nécessaire, car `migrate.env` n'est lisible que par root :

```bash
sudo bash -c 'set -a; . /root/.config/tickettournelle/migrate.env; php bin/console doctrine:migrations:sync-metadata-storage --no-interaction'
```

**[VM]** Noter les migrations comme déjà faites. Sur une base neuve, le MPD contient déjà tout ce qu'elles ajoutent :
les rejouer échouerait (D-46) :

```bash
sudo bash -c 'set -a; . /root/.config/tickettournelle/migrate.env; php bin/console doctrine:migrations:version --add --all --no-interaction'
```

**[VM]** Vérifier (attendu : 3 migrations exécutées, aucune « nouvelle ») :

```bash
sudo bash -c 'set -a; . /root/.config/tickettournelle/migrate.env; php bin/console doctrine:migrations:status' | grep -E -i 'executed|new|exécut|nouvelle'
```

**[VM]** Télécharger Bootstrap et Popper dans `assets/vendor/`. Ces fichiers ne sont pas dans Git, et ils seront
ensuite servis par la VM elle-même, jamais par un CDN (D-17) :

```bash
sudo php bin/console importmap:install
```

**[VM]** Compiler les fichiers statiques dans `public/assets/`, que Nginx sert directement :

```bash
sudo php bin/console asset-map:compile
```

**[VM]** Rendre `var/` au compte de l'application (les commandes précédentes, lancées en root, y ont écrit), puis
reconstruire le cache sous ce compte :

```bash
sudo chown -R tickettournelle:tickettournelle var && sudo -u tickettournelle php bin/console cache:clear
```

**[VM]** Vérifier que les entités et la base correspondent (attendu : deux lignes `[OK]`) :

```bash
sudo -u tickettournelle php bin/console doctrine:schema:validate
```

**[VM]** Vérifier l'environnement (attendu : `Environment` = `prod`, `Debug` = `false`) :

```bash
sudo -u tickettournelle php bin/console about | grep -E 'Environment|Debug'
```

## 6. Nom du serveur, certificat HTTPS, Nginx et PHP-FPM (ENF-29, D-36, D-41)

**[VM]** Créer le certificat auto-signé pour `tickettournelle.lan` seulement :
- valable un an ;
- `CA:FALSE` : il ne peut signer aucun autre certificat, même importé comme racine sur Windows ;
- clé privée en root 600, qui ne quitte pas la VM.

Le script affiche les empreintes SHA-1 et SHA-256 : **les noter**.

```bash
sudo deploy/prod/make-cert.sh tickettournelle.lan
```

**[VM]** Installer Nginx et le pool PHP-FPM dédié :
- serveur par défaut qui coupe les noms inconnus (444) ou répond 421 ;
- en-têtes de production et HSTS ;
- barrière « poste autorisé » sur `/admin`, réglée sur le PC Windows ;
- PHP sous le compte `tickettournelle`.

```bash
sudo deploy/prod/install-web.sh tickettournelle.lan 192.168.221.1
```

**[Windows]** Ouvrir le Bloc-notes **en administrateur**, ouvrir `C:\Windows\System32\drivers\etc\hosts`, ajouter
cette ligne à la fin, puis enregistrer :

```text
192.168.221.10    tickettournelle.lan
```

**[Windows]** Oublier les anciennes réponses de nom, puis vérifier que le nom mène à la VM sur le port 443 (attendu :
`RemoteAddress : 192.168.221.10` et `TcpTestSucceeded : True`) :

```powershell
ipconfig /flushdns; Test-NetConnection tickettournelle.lan -Port 443
```

**[Windows]** Copier le certificat **public** de la VM sur le PC. La clé privée n'est pas lisible par `woodkens` et
ne quitte pas la VM :

```powershell
scp woodkens@192.168.221.10:/etc/ssl/certs/tickettournelle.crt $env:USERPROFILE\Downloads\tickettournelle.crt
```

**[Windows]** Afficher l'empreinte SHA-1 du fichier reçu. Elle doit être identique à celle affichée par
`make-cert.sh`, aux deux-points près :

```powershell
(New-Object System.Security.Cryptography.X509Certificates.X509Certificate2 "$env:USERPROFILE\Downloads\tickettournelle.crt").Thumbprint
```

**[Windows]** Importer le certificat dans les autorités de confiance de **votre compte seulement** (pas de droits
administrateur). Windows demande une confirmation, répondre « Oui ». Edge et Chrome l'acceptent alors sans
avertissement. Firefox a son propre magasin : utiliser Edge ou Chrome pour la démonstration.

```powershell
certutil -user -addstore Root "$env:USERPROFILE\Downloads\tickettournelle.crt"
```

**[Windows]** Ouvrir `https://tickettournelle.lan/fr/login` dans Edge ou Chrome. Attendu : l'écran de connexion,
avec le cadenas, sans avertissement.

## 7. Premiers comptes et référentiels

Aucun mot de passe n'est passé en argument : `app:create-user` le demande en saisie cachée, deux fois, et refuse de
fonctionner sans terminal plutôt que d'afficher la saisie. Sans argument, la commande demande aussi l'e-mail, le nom
et le prénom : rien de personnel ne reste dans l'historique du shell. **Coller chaque commande seule**, puis répondre
à ses questions.

**[VM]** Créer les **deux** comptes administrateurs nominatifs (H4), un pour chaque membre du binôme. Lancer la
commande deux fois. L'adresse doit être l'adresse dédiée `prenom.nom+admin@…` (D-19), et le mot de passe compte 15
caractères au minimum :

```bash
sudo -u tickettournelle php bin/console app:create-user --role=ROLE_ADMIN
```

**[VM]** Créer les comptes de démonstration, une commande par compte, avec ces rôles :
- `ROLE_USER` deux fois : l'utilisateur A et l'utilisateur B (utilisés par M16 et M17) ;
- `ROLE_TECHNICIEN` une fois ;
- `ROLE_DIRECTION` une fois.

```bash
sudo -u tickettournelle php bin/console app:create-user --role=ROLE_USER
```

**[VM]** Importer les salles et les équipements d'exemple :

```bash
sudo -u tickettournelle php bin/console app:import-salles docs/exemples/import-salles-exemple.csv
```

**[Windows]** Se connecter avec chaque compte administrateur sur `https://tickettournelle.lan/fr/login`. Attendu :
l'enrôlement TOTP est imposé (QR code), et rien d'autre n'est accessible avant (C5).

## 8. Journal de sécurité (ENF-16, ENF-17, D-42)

**[VM]** Installer la règle rsyslog et la rotation sur 6 mois. Le script écrit une ligne d'essai et l'affiche :

```bash
sudo deploy/commun/install-journaux.sh
```

**[VM]** Vérifier que le fichier appartient à `root:adm` et que le compte de l'application ne peut pas y écrire.
Attendu :
- `-rw-r----- root adm … security.log` ;
- puis `sh: 1: cannot create /var/log/tickettournelle/security.log: Permission denied` et `code=2`. Avec `sh`, une
  redirection refusée donne le code 2 : la commande `echo` n'a même pas été lancée.

```bash
sudo ls -l /var/log/tickettournelle/ && sudo -u tickettournelle sh -c 'echo test >> /var/log/tickettournelle/security.log' ; echo "code=$?"
```

## 9. Sauvegarde (ENF-18 à ENF-20, D-43)

**[WSL]** Générer sur le PC une paire de clés **propre à la VM**, différente de celle du poste de développement. Le
fichier contient la clé privée, qui ne va jamais sur la VM :

```bash
age-keygen -o ~/cle-sauvegarde-vm.txt
```

**[WSL]** Extraire la clé **publique** (une ligne `age1…`), la seule qui va sur la VM :

```bash
age-keygen -y ~/cle-sauvegarde-vm.txt > ~/sauvegarde-vm.pub
```

Ranger la clé privée et `TOTP_ENCRYPTION_KEY` comme le prévoit `docs/exploitation.md` §12.1 : sur une clé USB
dédiée et en copie papier, jamais dans Git, Trello ou un e-mail.

**[WSL]** Afficher la clé **publique** pour la copier (une seule ligne `age1…`). Elle n'est pas secrète : on peut la
copier-coller sans risque, ce qui évite d'avoir la clé SSH dans WSL :

```bash
cat ~/sauvegarde-vm.pub
```

**[VM]** Créer le fichier de la clé publique : lancer la commande, coller la ligne `age1…`, appuyer sur Entrée, puis
sur Ctrl+D pour terminer :

```bash
cat > ~/sauvegarde-vm.pub
```

**[VM]** Vérifier que la ligne est identique à celle affichée dans WSL. `install-sauvegarde.sh` refusera de toute façon
un fichier qui n'est pas une clé publique age, ou qui contient une clé privée :

```bash
cat ~/sauvegarde-vm.pub
```

**[VM]** Installer la sauvegarde. Le script :
- refuse une destination qui serait sur le même disque que la base (ENF-19) ;
- écrit les réglages du serveur (pièces jointes dans `/var/lib/tickettournelle/uploads`) ;
- installe le script de sauvegarde et les tâches planifiées (sauvegarde à 2 h 30, clôture automatique des
  tickets à 7 h, du lundi au vendredi).

```bash
sudo deploy/prod/install-sauvegarde.sh ~/sauvegarde-vm.pub /srv/sauvegarde/tickettournelle
```

**[VM]** Lancer une première sauvegarde à la main. Attendu : une ligne `OK tickettournelle-AAAAMMJJ-HHMMSS.tar.age` :

```bash
sudo /usr/local/sbin/tickettournelle-sauvegarde
```

Le test de restauration est la preuve P10 (étape 10). Il se fait sur le PC, jamais sur la VM.

## 10. Vérifications finales : preuves P01 à P11 (R4)

Pour chaque mesure : faire une capture de la commande et de son résultat, et la ranger avec le numéro P du R4.

`curl.exe` de Windows utilise le magasin de certificats de Windows, donc il fait confiance au certificat importé à
l'étape 6. S'il affiche une erreur de révocation (`0x80092012`), ajouter `--ssl-no-revoke` : un certificat
auto-signé n'a pas de liste de révocation à consulter.

### P01 — HTTPS obligatoire, HTTP redirigé, HSTS (ENF-29)

**[Windows]** HTTP doit rediriger vers HTTPS. Attendu : `301` et `Location: https://tickettournelle.lan/fr/login` :

```powershell
curl.exe -sI http://tickettournelle.lan/fr/login
```

**[Windows]** HTTPS doit répondre avec les en-têtes de sécurité. Attendu :
- `HTTP/1.1 200` (ou `HTTP/2 200`) ;
- `strict-transport-security: max-age=31536000` ;
- `content-security-policy` qui contient `nonce-` ;
- `x-frame-options: DENY`.

```powershell
curl.exe -sI https://tickettournelle.lan/fr/login
```

**[Windows]** Un nom inconnu ne doit jamais atteindre l'application (D-36). Attendu : la connexion est fermée sans
aucune réponse. `curl.exe` affiche une erreur (« server closed abruptly ») et le code `000`.

Le certificat est bien celui de `tickettournelle.lan`, mais l'en-tête `Host` demande `evil.example`. Nginx envoie
alors la requête au serveur par défaut, qui coupe la connexion (444). Le `curl.exe` de Windows parle HTTP/1.1 ; en
HTTP/2 (par exemple `curl` sous Linux), Nginx répond `421` à la place. Dans les deux cas, l'application ne voit jamais
la requête. Les deux réponses ont été vérifiées sur une copie de la configuration de production.

```powershell
curl.exe -sS -o NUL -w "%{http_code}" -H "Host: evil.example" https://tickettournelle.lan/fr/login
```

**[Windows]** Une connexion par l'adresse IP (aucun nom envoyé) doit être refusée dès la négociation TLS. Attendu :
une erreur de connexion, sans aucune page :

```powershell
curl.exe -sk https://192.168.221.10/
```

### P02 — Mode debug désactivé, versions masquées (ENF-29, R1 §2)

**[Windows]** Les en-têtes ne doivent annoncer aucune version. Attendu : `server: nginx` sans numéro de version, et
aucune ligne `x-powered-by` :

```powershell
curl.exe -sI https://tickettournelle.lan/fr/login | Select-String -Pattern '^server|^x-powered-by'
```

**[Windows]** Ouvrir `https://tickettournelle.lan/fr/nexiste-pas` dans le navigateur. Attendu : la page « Page
introuvable » de l'application, sans trace d'erreur, sans nom de fichier et sans barre de débogage Symfony.

**[VM]** Lire la configuration de l'application. Attendu : `prod` et `false` :

```bash
sudo -u tickettournelle php bin/console about | grep -E 'Environment|Debug'
```

### P03 — Seuls les ports 80 et 443 ouverts aux utilisateurs (C3, R1 §4)

**[VM]** Afficher les règles du pare-feu. Attendu :
- entrées refusées par défaut (`deny (incoming)`) ;
- `22` autorisé depuis `192.168.221.1` seulement ;
- `80` et `443` autorisés pour tout le monde.

```bash
sudo ufw status verbose
```

**[VM]** Afficher les ports qui écoutent. Attendu :
- `22`, `80` et `443` sur toutes les adresses ;
- `3306` sur `127.0.0.1` seulement ;
- toute autre ligne seulement sur `127.0.0.1` ou `[::1]` (un service local, comme le courrier de Debian sur le
  port 25), donc invisible depuis le réseau.

```bash
sudo ss -tlnp
```

**[Windows]** Depuis le PC, le port de la base doit rester fermé. Attendu : `TcpTestSucceeded : False` :

```powershell
Test-NetConnection 192.168.221.10 -Port 3306
```

### P04 — SSH par clé, root interdit, réseau d'administration seulement (R1 §2)

**[VM]** Lire la configuration SSH réellement appliquée. Attendu : `permitrootlogin no`, `passwordauthentication no`,
`kbdinteractiveauthentication no`, `pubkeyauthentication yes` :

```bash
sudo sshd -T | grep -E -i '^(permitrootlogin|passwordauthentication|kbdinteractiveauthentication|pubkeyauthentication) '
```

**[Windows]** Une connexion par mot de passe doit être refusée. Attendu : `Permission denied (publickey)` :

```powershell
ssh -o PubkeyAuthentication=no -o PreferredAuthentications=password woodkens@192.168.221.10
```

**[Windows]** La connexion en root doit être refusée. Attendu : `Permission denied` :

```powershell
ssh root@192.168.221.10
```

Le « réseau d'administration seulement » est prouvé par la règle `22 ALLOW 192.168.221.1` de P03.

### P05 — MariaDB en écoute locale uniquement (R1 §2)

**[VM]** Afficher les réglages réseau actifs de MariaDB. Attendu : `127.0.0.1`, `1` (noms non résolus), `0`
(lecture de fichiers interdite) :

```bash
sudo mariadb -N -e 'SELECT @@bind_address, @@skip_name_resolve, @@local_infile'
```

**[VM]** Seul le port local doit écouter. Attendu : une seule ligne, `127.0.0.1:3306` :

```bash
sudo ss -tlnp | grep 3306
```

### P06 — Secrets dans .env.local, droits restreints (ENF-10)

**[VM]** Vérifier les droits des fichiers qui contiennent un secret. Attendu :
- `-rw-r----- root tickettournelle` pour `.env.local` et `.env.local.php` ;
- `-rw------- root root` pour `migrate.env` et `sauvegarde.cnf`.

```bash
sudo ls -l /var/www/ticket-tournelle/.env.local /var/www/ticket-tournelle/.env.local.php /root/.config/tickettournelle/migrate.env /etc/tickettournelle/sauvegarde.cnf
```

**[VM]** Nginx (`www-data`) ne doit pas pouvoir lire les secrets. Attendu : « Permission non accordée » :

```bash
sudo -u www-data cat /var/www/ticket-tournelle/.env.local
```

**[VM]** Le fichier doit être ignoré par Git (ENF-11). Attendu : `.gitignore:… .env.local` :

```bash
sudo git -C /var/www/ticket-tournelle check-ignore -v .env.local
```

**[Windows]** Le fichier ne doit pas être téléchargeable. Attendu : `403` (Nginx refuse tout fichier dont le nom
commence par un point ; de toute façon, `.env.local` est hors de `public/`) :

```powershell
curl.exe -s -o NUL -w "%{http_code}" https://tickettournelle.lan/.env.local
```

### P07 — Mises à jour de sécurité automatiques (ENF-23)

**[VM]** Le service doit être actif. Attendu : `enabled` :

```bash
systemctl is-enabled unattended-upgrades
```

**[VM]** Les deux réglages doivent valoir 1. `apt-config dump` affiche la configuration réellement appliquée par apt,
quel que soit le fichier qui la contient (plus sûr que lire un seul fichier). Attendu :
`APT::Periodic::Update-Package-Lists "1";` et `APT::Periodic::Unattended-Upgrade "1";` :

```bash
apt-config dump | grep -E '^APT::Periodic::(Update-Package-Lists|Unattended-Upgrade) '
```

**[VM]** Faire un essai sans rien installer. Attendu : l'origine `Debian-Security` dans les sources autorisées, et
aucune erreur :

```bash
sudo unattended-upgrade --dry-run --debug 2>&1 | grep -E -i 'allowed origins|error' | head -5
```

**[VM]** Contrôler les dépendances de l'application. Attendu : aucune vulnérabilité :

```bash
composer audit --locked
```

### P08 — Barrière « poste autorisé » sur /admin (R1 §4)

La barrière couvre `/fr/admin…` et `/en/admin…`, c'est-à-dire là où sont les pages d'administration. `/admin`
sans langue n'est pas une page de l'application (réponse 404).

**[VM]** Depuis la VM elle-même (adresse `127.0.0.1`, qui n'est pas le poste autorisé), l'administration doit être
refusée par Nginx, avant même PHP. Attendu : `403`.

`--cacert` fait vérifier le certificat par curl, ce qui est plus strict que `-k`, qui le désactive :

```bash
curl -s -o /dev/null -w '%{http_code}\n' --cacert /etc/ssl/certs/tickettournelle.crt --resolve tickettournelle.lan:443:127.0.0.1 https://tickettournelle.lan/fr/admin/comptes
```

**[VM]** Même essai en anglais. Attendu : `403` :

```bash
curl -s -o /dev/null -w '%{http_code}\n' --cacert /etc/ssl/certs/tickettournelle.crt --resolve tickettournelle.lan:443:127.0.0.1 https://tickettournelle.lan/en/admin/journal
```

**[Windows]** Depuis le poste autorisé (`192.168.221.1`), ouvrir `https://tickettournelle.lan/fr/admin/comptes`.
Attendu : l'écran de connexion, puis, une fois connecté en administrateur avec le code TOTP, la liste des comptes.

### P09 — Sauvegarde quotidienne vers un support séparé, rétention 14 jours (ENF-18 à ENF-20)

**[VM]** Le support de sauvegarde doit être un autre disque que celui de la base. Attendu : deux numéros de
périphérique **différents** :

```bash
sudo stat -c '%d %n' /srv/sauvegarde /var/lib/mysql
```

**[VM]** Afficher le montage du support. Attendu : `/srv/sauvegarde`, un autre périphérique que `/` :

```bash
findmnt /srv/sauvegarde
```

**[VM]** Afficher les sauvegardes. Attendu : un `.tar.age` et son `.sha256`, en `-rw------- root root` :

```bash
sudo ls -l /srv/sauvegarde/tickettournelle/
```

**[VM]** Afficher les réglages. Attendu : `DESTINATION=/srv/sauvegarde/tickettournelle`, `RETENTION_JOURS=14`,
`MEME_DISQUE_ACCEPTE=non` :

```bash
sudo grep -E '^(DESTINATION|DOSSIER_PIECES|RETENTION_JOURS|MEME_DISQUE_ACCEPTE)=' /etc/tickettournelle/sauvegarde.conf
```

**[VM]** Afficher la tâche planifiée. Attendu : `30 2 * * *   root   /usr/local/sbin/tickettournelle-sauvegarde` :

```bash
grep -v '^#' /etc/cron.d/tickettournelle
```

**[VM]** Le lendemain, vérifier que la sauvegarde de la nuit a eu lieu. Attendu : une ligne `OK …` datée de 2 h 30 :

```bash
sudo journalctl -t tickettournelle-sauvegarde --since yesterday
```

### P10 — Restauration depuis le support séparé (ENF-21, D-47)

La clé privée ne va **jamais** sur la VM, même en mémoire vive (D-43, D-47). On copie l'archive chiffrée sur le PC,
et on restaure sur le poste de développement, avec la clé qui reste sur le PC. C'est le scénario réel d'un
sinistre : le serveur est perdu, et la restauration se fait sur une autre machine. Pour remettre ensuite la VM
elle-même en service à partir d'une sauvegarde, sans que la clé y passe : `docs/exploitation.md` §14 (D-48).

**[VM]** Faire une sauvegarde fraîche, et noter le nom du fichier affiché :

```bash
sudo /usr/local/sbin/tickettournelle-sauvegarde
```

**[VM]** Mettre une copie de l'archive **chiffrée** et de son empreinte dans le dossier de `woodkens`, seul lisible
par `scp` (remplacer le nom). L'archive reste illisible sans la clé privée :

```bash
sudo install -o woodkens -g woodkens -m 0600 /srv/sauvegarde/tickettournelle/tickettournelle-AAAAMMJJ-HHMMSS.tar.age /srv/sauvegarde/tickettournelle/tickettournelle-AAAAMMJJ-HHMMSS.tar.age.sha256 /home/woodkens/
```

**[WSL]** Créer le dossier de réception sur le PC :

```bash
mkdir -p ~/restauration-vm
```

**[Windows]** Copier l'archive et son empreinte depuis la VM, dans le dossier Téléchargements. `scp` est lancé depuis
PowerShell, là où se trouve votre clé SSH. Les apostrophes laissent la VM interpréter l'étoile :

```powershell
scp 'woodkens@192.168.221.10:tickettournelle-*.tar.age*' $env:USERPROFILE\Downloads\
```

**[WSL]** Copier les deux fichiers dans `~/restauration-vm`. Le disque C: de Windows est visible dans WSL sous
`/mnt/c` ; remplacer `<nom-Windows>` par votre nom d'utilisateur Windows :

```bash
cp /mnt/c/Users/<nom-Windows>/Downloads/tickettournelle-*.tar.age* ~/restauration-vm/
```

**[Windows]** Retirer la copie des Téléchargements (l'archive reste chiffrée, mais elle n'a rien à faire là) :

```powershell
Remove-Item $env:USERPROFILE\Downloads\tickettournelle-*.tar.age*
```

**[VM]** Retirer la copie du dossier de `woodkens`. L'original reste sur le support de sauvegarde :

```bash
rm /home/woodkens/tickettournelle-*.tar.age /home/woodkens/tickettournelle-*.tar.age.sha256
```

**[WSL]** Dans le projet du poste de développement, lancer le test vers la base `tickettournelle_restauration`, avec
la clé privée de la VM, qui reste sur le PC (remplacer le nom) :

```bash
cd ~/ticket-tournelle && sudo deploy/commun/restauration.sh ~/restauration-vm/tickettournelle-AAAAMMJJ-HHMMSS.tar.age ~/cle-sauvegarde-vm.txt
```

Attendu : `[OK]` à chaque contrôle, puis le rapport. Le nombre de tickets, de comptes, de pièces jointes et de
lignes du journal doit être égal à celui du manifeste, et la ligne « Contrôles en échec : 0 » doit apparaître.
Recopier le rapport dans `docs/recette/rapport-test-restauration.md`, en indiquant « sauvegarde de la VM, restaurée sur le
poste de développement ».

**[WSL]** Une fois le rapport recopié, supprimer la base de test (copie de test, pas des données de production),
avec la commande que le script affiche à la fin. La copie en clair de l'archive a déjà été effacée par le script :

```bash
sudo mariadb -e 'DROP DATABASE IF EXISTS tickettournelle_restauration'
```

### P11 — Scénarios M03, M16, M17 et M26 rejoués en production (R1 §3)

Pour chaque scénario, la vérification dans le journal se fait sur la VM (dates en UTC, une heure de moins qu'à
Paris) avec :

```bash
sudo mariadb tickettournelle -e "SELECT date_action, action, id_acteur, cible_type, cible_id, detail FROM journal_audit ORDER BY id_log DESC LIMIT 10"
```

Et dans le fichier du journal de sécurité :

```bash
sudo tail -n 10 /var/log/tickettournelle/security.log
```

#### M03 — Blocage après 5 échecs de connexion (US09, ENF-03)

| N° | Action | Résultat attendu |
| --- | --- | --- |
| 1 | Sur `https://tickettournelle.lan/fr/login`, saisir l'adresse de l'utilisateur A avec un **mauvais** mot de passe, 5 fois. | À chaque fois, le même message générique : « Identifiant ou mot de passe incorrect. » |
| 2 | 6ᵉ essai, avec le **bon** mot de passe. | Refusé quand même : message « Trop de tentatives… », pas de connexion. |
| 3 | Lire le journal (requête ci-dessus). | Cinq lignes `LOGIN_FAILED`, puis une ligne `LOGIN_BLOCKED`. |
| 4 | Lire `security.log`. | Les mêmes événements, avec l'adresse `192.168.221.1`. |

Le blocage dure 15 minutes. Pour la suite de la démonstration, utiliser un autre compte ou attendre.

#### M16 — B ouvre le ticket de A (IDOR en lecture)

| N° | Action | Résultat attendu |
| --- | --- | --- |
| 1 | Navigateur 1 : A se connecte, déclare un incident et note son numéro **N** (« Ticket #N enregistré »). | Le détail du ticket #N s'affiche. |
| 2 | Navigateur 2 (ou fenêtre privée) : B se connecte et ouvre « Mes tickets ». | Le ticket #N n'apparaît pas. |
| 3 | B tape `https://tickettournelle.lan/fr/tickets/N` dans la barre d'adresse. | Page **403** « Accès refusé », aucune information du ticket. |
| 4 | Lire le journal. | `ACCESS_DENIED`, `id_acteur` = B, `cible_type` = `ticket`, `cible_id` = N, `detail` = `app_ticket_voir`. |

#### M17 — B rejoue une requête POST sur le ticket de A (IDOR en écriture)

| N° | Action | Résultat attendu |
| --- | --- | --- |
| 1 | B déclare son propre ticket (numéro **M**) et l'ouvre. | Le détail du ticket #M s'affiche. |
| 2 | B ouvre les outils du navigateur (F12), onglet Réseau, et publie un commentaire sur #M. | La requête POST `/fr/tickets/M/commenter` apparaît. |
| 3 | Clic droit sur cette requête → « Modifier et renvoyer » (Firefox) ou « Copier en tant que fetch » puis Console (Edge, Chrome). Remplacer `/tickets/M/` par `/tickets/N/` et envoyer. | Réponse **403**. |
| 4 | A recharge son ticket #N. | Aucun commentaire de B, statut et historique inchangés. |
| 5 | Lire le journal. | `ACCESS_DENIED`, `id_acteur` = B, `cible_id` = N, `detail` = `app_ticket_commenter`. |

#### M26 — Envoi d'un fichier PHP comme pièce jointe (ENF-30, D-37)

**[Windows]** Préparer deux fichiers d'essai inoffensifs dans le dossier Téléchargements, l'un en `.php`, l'autre
renommé en `.jpg` :

```powershell
Set-Content -Path "$env:USERPROFILE\Downloads\test.php" -Value '<?php echo "essai"; ?>'; Copy-Item "$env:USERPROFILE\Downloads\test.php" "$env:USERPROFILE\Downloads\test.jpg"
```

| N° | Action | Résultat attendu |
| --- | --- | --- |
| 1 | A ouvre son ticket #N, « Joindre une photo », choisit `test.jpg` (le PHP renommé) et envoie. | Refusé, avec un message d'erreur ; aucune photo ajoutée au ticket. |
| 2 | Même chose avec `test.php`. | Refusé ; aucune photo ajoutée. |
| 3 | Lire le journal. | Deux lignes `UPLOAD_REJECTED` au nom de A : `detail` commence par `type` pour `test.jpg` (le contenu n'est pas une image), et par `extension` pour `test.php`. Le contenu du fichier n'est jamais recopié dans le journal. |
| 4 | **[VM]** Lister le dossier des pièces jointes : `sudo ls -la /var/lib/tickettournelle/uploads/` | Aucun fichier `test.*` : rien n'a été enregistré. |

---

## 11. Après l'oral

**[Windows]** Retirer le certificat du magasin de confiance de votre compte. Remplacer `<empreinte>` par l'empreinte
SHA-1 notée à l'étape 6, sans les deux-points. On peut aussi passer par `certmgr.msc` → « Autorités de
certification racines de confiance » → « Certificats » → `tickettournelle.lan` → Supprimer :

```powershell
certutil -user -delstore Root <empreinte>
```

**[Windows]** Vérifier qu'il n'y est plus. Attendu : aucun certificat `tickettournelle.lan` :

```powershell
certutil -user -store Root tickettournelle.lan
```

**[Windows]** Retirer la ligne `192.168.221.10    tickettournelle.lan` du fichier `hosts` (Bloc-notes en
administrateur), puis vider le cache des noms :

```powershell
ipconfig /flushdns
```

**[navigateur]** Sur GitHub, *Settings* → *Deploy keys* : supprimer la clé « VM tickettournelle (lecture seule) » si
la VM n'est plus utilisée.

## 12. Mettre à jour le code de la VM

Après un push validé par le binôme (D-44) :

**[VM]** Récupérer le code de `main` :

```bash
cd /var/www/ticket-tournelle && sudo git pull --ff-only
```

**[VM]** Réinstaller les dépendances et recompiler la configuration :

```bash
sudo COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-scripts --no-interaction && sudo COMPOSER_ALLOW_SUPERUSER=1 composer dump-env prod && sudo chown root:tickettournelle .env.local.php && sudo chmod 640 .env.local.php
```

**[VM]** Appliquer les nouvelles migrations, s'il y en a. Sur une base déjà en service, on lance `migrate`, et non
`version --add --all` :

```bash
sudo bash -c 'set -a; . /root/.config/tickettournelle/migrate.env; php bin/console doctrine:migrations:migrate --no-interaction'
```

**[VM]** Redonner ses droits à `tt_app`, si une migration a créé une table (D-22) :

```bash
sudo deploy/dev/grant-app.sh
```

**[VM]** Recompiler les fichiers statiques, rendre `var/` à l'application et reconstruire le cache :

```bash
sudo php bin/console importmap:install && sudo php bin/console asset-map:compile && sudo chown -R tickettournelle:tickettournelle var && sudo -u tickettournelle php bin/console cache:clear
```

**[VM]** Redémarrer PHP-FPM, pour vider le cache OPcache :

```bash
sudo systemctl restart php8.4-fpm
```
