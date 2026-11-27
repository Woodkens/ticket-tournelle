#!/bin/bash
# Installe la sauvegarde quotidienne et les tâches planifiées (ENF-18 à ENF-20, D-43).
# Usage (depuis la racine du projet) : sudo deploy/commun/install-sauvegarde.sh <fichier-clé-publique> [destination]
#   <fichier-clé-publique> : la ligne « age1… » produite par age-keygen sur TON poste (jamais la clé privée)
#   [destination]          : dossier sur un support séparé ; par défaut /var/backups/tickettournelle-externe (dev)
set -euo pipefail

# Compte qui lance la clôture automatique : celui de PHP-FPM. Sur le poste de dev, son propre compte ;
# sur le serveur : APP_USER=tickettournelle sudo -E deploy/commun/install-sauvegarde.sh …
DEV_USER=${APP_USER:-${SUDO_USER:?"Lancer avec sudo depuis son compte (pas en root direct)"}}
PROJECT=$(cd "$(dirname "$0")/../.." && pwd)
CLE=${1:?"Usage : sudo $0 <fichier-clé-publique> [destination]"}
DESTINATION=${2:-/var/backups/tickettournelle-externe}

grep -qE '^age1[0-9a-z]{58}$' "$CLE" || { echo "Ce fichier ne contient pas une clé PUBLIQUE age (une ligne « age1… »)." >&2; exit 1; }
if grep -q 'AGE-SECRET-KEY' "$CLE"; then
    echo "C'est une clé PRIVÉE : elle ne doit jamais être copiée sur le serveur." >&2
    exit 1
fi

# Dossier par défaut = poste de développement : le même disque est accepté. Ailleurs : support séparé obligatoire.
if [ "$DESTINATION" = /var/backups/tickettournelle-externe ]; then MEME_DISQUE=oui; else MEME_DISQUE=non; fi

install -d -o root -g root -m 0700 /etc/tickettournelle "$DESTINATION"
install -o root -g root -m 0644 "$CLE" /etc/tickettournelle/sauvegarde.pub
if [ ! -f /etc/tickettournelle/sauvegarde.conf ]; then
    sed -e "s#^DESTINATION=.*#DESTINATION=${DESTINATION}#" \
        -e "s#^DOSSIER_PIECES=.*#DOSSIER_PIECES=${PROJECT}/uploads#" \
        -e "s#^MEME_DISQUE_ACCEPTE=.*#MEME_DISQUE_ACCEPTE=${MEME_DISQUE}#" \
        "$PROJECT/deploy/commun/sauvegarde.conf.exemple" > /etc/tickettournelle/sauvegarde.conf
    chmod 600 /etc/tickettournelle/sauvegarde.conf
    echo "Réglages écrits dans /etc/tickettournelle/sauvegarde.conf : vérifiez DOSSIER_PIECES et DESTINATION."
fi
install -o root -g root -m 0750 "$PROJECT/deploy/commun/sauvegarde.sh" /usr/local/sbin/tickettournelle-sauvegarde
sed -e "s#__USER__#${DEV_USER}#g" -e "s#__PROJECT__#${PROJECT}#g" "$PROJECT/deploy/commun/cron-tickettournelle" > /etc/cron.d/tickettournelle
chmod 644 /etc/cron.d/tickettournelle

echo "OK : sauvegarde installée. Lancer une première sauvegarde à la main :"
echo "  sudo /usr/local/sbin/tickettournelle-sauvegarde"
