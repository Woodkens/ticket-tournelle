#!/bin/bash
# Installe la sauvegarde quotidienne sur le SERVEUR de production (ENF-18 à ENF-20, D-43).
# Usage (depuis /var/www/ticket-tournelle) : sudo deploy/prod/install-sauvegarde.sh <fichier-clé-publique> <destination>
#   exemple : sudo deploy/prod/install-sauvegarde.sh ~/sauvegarde-vm.pub /srv/sauvegarde/tickettournelle
#
# Le script commun (deploy/commun/install-sauvegarde.sh) suppose le poste de dev pour le dossier des pièces
# jointes (<projet>/uploads). Celui-ci écrit d'abord les réglages du serveur, puis appelle le script commun,
# qui garde un fichier de réglages déjà présent. La clé PUBLIQUE seule est copiée : la clé privée reste sur le PC.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "À lancer avec sudo." >&2
    exit 1
fi
CLE=${1:?"Usage : sudo $0 <fichier-clé-publique> <destination>"}
DESTINATION=${2:?"Usage : sudo $0 <fichier-clé-publique> <destination>"}
PROJECT=$(cd "$(dirname "$0")/../.." && pwd)
PIECES=/var/lib/tickettournelle/uploads

[ "$PROJECT" = /var/www/ticket-tournelle ] || { echo "Le code doit être dans /var/www/ticket-tournelle (trouvé : $PROJECT)." >&2; exit 1; }
[[ "$DESTINATION" == /* ]] || { echo "La destination doit être un chemin absolu." >&2; exit 1; }
[ -d "$(dirname "$DESTINATION")" ] || { echo "Support de sauvegarde absent ou non monté : $(dirname "$DESTINATION")" >&2; exit 1; }
# Support séparé obligatoire (ENF-19) : refusé tout de suite s'il est sur le même disque que la base
if [ "$(stat -c %d "$(dirname "$DESTINATION")")" = "$(stat -c %d /var/lib/mysql)" ]; then
    echo "La destination est sur le même disque que la base : un support séparé est obligatoire (ENF-19)." >&2
    exit 1
fi

install -d -o root -g root -m 0700 /etc/tickettournelle
if [ ! -f /etc/tickettournelle/sauvegarde.conf ]; then
    umask 077
    sed -e "s#^DESTINATION=.*#DESTINATION=${DESTINATION}#" \
        -e "s#^DOSSIER_PIECES=.*#DOSSIER_PIECES=${PIECES}#" \
        -e "s#^MEME_DISQUE_ACCEPTE=.*#MEME_DISQUE_ACCEPTE=non#" \
        "$PROJECT/deploy/commun/sauvegarde.conf.exemple" > /etc/tickettournelle/sauvegarde.conf
    chmod 600 /etc/tickettournelle/sauvegarde.conf
fi

# Clôture automatique des tickets lancée par le compte de PHP-FPM, tickettournelle
APP_USER=tickettournelle "$PROJECT/deploy/commun/install-sauvegarde.sh" "$CLE" "$DESTINATION"

echo "Réglages en place :"
grep -E '^(DESTINATION|DOSSIER_PIECES|RETENTION_JOURS|MEME_DISQUE_ACCEPTE)=' /etc/tickettournelle/sauvegarde.conf
