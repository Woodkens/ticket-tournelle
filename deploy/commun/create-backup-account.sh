#!/bin/bash
# Crée le compte SQL de sauvegarde tt_backup, en LECTURE SEULE (R1 §4, ENF-18, D-43).
# Usage : sudo deploy/commun/create-backup-account.sh [base]   (base par défaut : tickettournelle)
#
#  - droits : SELECT et SHOW VIEW sur la base, rien d'autre (ni INSERT, ni UPDATE, ni DELETE) ;
#  - mot de passe tiré au hasard, jamais affiché, écrit dans /etc/tickettournelle/sauvegarde.cnf (root, 600).
# Le script peut être relancé : il change le mot de passe.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "À lancer avec sudo." >&2
    exit 1
fi
BASE=${1:-tickettournelle}
[[ "$BASE" =~ ^[a-z_]+$ ]] || { echo "Nom de base invalide." >&2; exit 1; }

PW=$(openssl rand -hex 24)
mariadb <<SQL
CREATE USER IF NOT EXISTS 'tt_backup'@'localhost' IDENTIFIED BY '${PW}';
ALTER USER 'tt_backup'@'localhost' IDENTIFIED BY '${PW}';
GRANT SELECT, SHOW VIEW ON ${BASE}.* TO 'tt_backup'@'localhost';
SQL

install -d -o root -g root -m 0700 /etc/tickettournelle
umask 077
printf '[client]\nuser=tt_backup\npassword=%s\nsocket=/run/mysqld/mysqld.sock\n' "$PW" > /etc/tickettournelle/sauvegarde.cnf
unset PW
chmod 600 /etc/tickettournelle/sauvegarde.cnf

echo "Droits de tt_backup (la ligne USAGE, qui contient l'empreinte du mot de passe, est masquée) :"
mariadb -N -e "SHOW GRANTS FOR 'tt_backup'@'localhost'" | grep -v 'GRANT USAGE'
echo "OK : compte tt_backup en lecture seule, accès rangé dans /etc/tickettournelle/sauvegarde.cnf (root, 600)."
