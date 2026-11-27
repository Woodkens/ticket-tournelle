#!/bin/bash
# Crée la base de PRODUCTION à partir du MPD et les comptes SQL tt_app et tt_migrate (R1 §4, D-06, D-22, D-46).
# Usage (depuis /var/www/ticket-tournelle) : sudo deploy/prod/create-db.sh
#
# Différences avec le script du README B.5, prévu pour le poste de développement :
#  - les mots de passe ne sont PAS tirés par le script : la personne qui installe les génère
#    (openssl rand -hex 24) et les tape en saisie cachée ; ils ne passent jamais en argument ;
#  - l'accès de tt_migrate est rangé chez root (/root/.config/tickettournelle/migrate.env, 600),
#    jamais dans le projet ni dans un dossier personnel ;
#  - .env.local n'est pas écrit : c'est la personne qui installe qui le remplit (docs/installation-vm.md).
# Le script refuse de tourner si la base contient déjà des tables : il ne sert qu'à une installation neuve.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "À lancer avec sudo." >&2
    exit 1
fi
PROJECT=$(cd "$(dirname "$0")/../.." && pwd)
BASE=tickettournelle
MIGRATE_ENV=/root/.config/tickettournelle/migrate.env

TABLES=$(mariadb -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${BASE}'")
if [ "$TABLES" != 0 ]; then
    echo "La base ${BASE} contient déjà ${TABLES} tables : ce script ne sert qu'à une installation neuve." >&2
    exit 1
fi

# Saisie cachée, deux fois. Lettres et chiffres seulement : le mot de passe se place tel quel dans DATABASE_URL.
demander() {
    local libelle=$1 mdp confirmation
    read -rsp "Mot de passe de ${libelle} (saisie cachée) : " mdp; echo >&2
    read -rsp "Confirmation : " confirmation; echo >&2
    if [ "$mdp" != "$confirmation" ]; then
        echo "Les deux saisies sont différentes. Rien n'a été créé." >&2
        exit 1
    fi
    if ! [[ "$mdp" =~ ^[A-Za-z0-9]{24,}$ ]]; then
        echo "Mot de passe refusé : au moins 24 lettres ou chiffres (exemple de génération : openssl rand -hex 24)." >&2
        exit 1
    fi
    printf '%s' "$mdp"
}
PW_APP=$(demander tt_app)
PW_MIG=$(demander tt_migrate)
if [ "$PW_APP" = "$PW_MIG" ]; then
    echo "Les deux comptes doivent avoir des mots de passe différents. Rien n'a été créé." >&2
    exit 1
fi

# 1. Base et tables : le MPD est la source de vérité du schéma (D-06)
mariadb < "$PROJECT/docs/ticket_tournelle_mpd.sql"

# 2. Comptes. Les mots de passe passent par l'entrée standard de mariadb, jamais dans la liste des processus.
for H in localhost 127.0.0.1; do
mariadb <<SQL
CREATE USER IF NOT EXISTS 'tt_app'@'${H}'     IDENTIFIED BY '${PW_APP}';
CREATE USER IF NOT EXISTS 'tt_migrate'@'${H}' IDENTIFIED BY '${PW_MIG}';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, DROP ON ${BASE}.* TO 'tt_migrate'@'${H}';
SQL
done

# 3. Droits de tt_app, table par table, exactement comme le MPD (jamais DELETE, DROP, ALTER ni GRANT)
"$PROJECT/deploy/dev/grant-app.sh"

# 4. Accès de tt_migrate, chez root seulement
VERSION=$(mariadb -N -B -e 'SELECT VERSION()' | grep -oE '^[0-9]+\.[0-9]+\.[0-9]+')
URL="@127.0.0.1:3306/${BASE}?serverVersion=${VERSION}-MariaDB&charset=utf8mb4"
umask 077
install -d -o root -g root -m 0700 /root/.config /root/.config/tickettournelle
printf 'DATABASE_URL="mysql://tt_migrate:%s%s"\n' "$PW_MIG" "$URL" > "$MIGRATE_ENV"
chmod 600 "$MIGRATE_ENV"
unset PW_APP PW_MIG

echo
echo "OK : base ${BASE} créée à partir du MPD, comptes tt_app et tt_migrate créés."
echo "Accès de tt_migrate : ${MIGRATE_ENV} (root, 600)."
echo "Ligne à taper dans .env.local, en remplaçant <mot-de-passe-tt_app> :"
echo "  DATABASE_URL=\"mysql://tt_app:<mot-de-passe-tt_app>${URL}\""
