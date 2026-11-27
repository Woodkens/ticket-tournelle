#!/bin/bash
# Ticket'Tournelle — sauvegarde quotidienne de la base et des pièces jointes (ENF-18 à ENF-20, D-43).
# Lancée par cron chaque nuit (voir deploy/commun/cron-tickettournelle) ; peut aussi être lancée à la main :
#   sudo /usr/local/sbin/tickettournelle-sauvegarde
#
# Ce que fait le script :
#  1. copie de la base avec mariadb-dump (compte tt_backup, lecture seule), sans bloquer l'application ;
#  2. archive des pièces jointes ;
#  3. MANIFESTE : empreinte SHA-256 de chaque fichier, et nombre de tickets, de comptes et de pièces jointes,
#     pour vérifier une restauration ;
#  4. chiffrement avec la clé PUBLIQUE age : le serveur sait chiffrer, mais pas déchiffrer ;
#  5. dépôt sur la destination séparée, avec l'empreinte du fichier chiffré ;
#  6. suppression des sauvegardes de plus de 14 jours (ce sont des copies, pas des données de l'application).
set -euo pipefail
umask 077

CONFIGURATION=${TICKETTOURNELLE_SAUVEGARDE_CONF:-/etc/tickettournelle/sauvegarde.conf}
# shellcheck source=/dev/null
. "$CONFIGURATION"

journal() { logger -t tickettournelle-sauvegarde -p local3.info "$*" 2>/dev/null || true; echo "$*"; }
echec() { logger -t tickettournelle-sauvegarde -p local3.err "ECHEC : $*" 2>/dev/null || true; echo "ECHEC : $*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || echec "à lancer en root (cron ou sudo)."
[ -r "$CLE_PUBLIQUE" ] || echec "clé publique absente : $CLE_PUBLIQUE"
[ -r "$ACCES_SQL" ] || echec "accès SQL absent : $ACCES_SQL"
[ -d "$DESTINATION" ] || echec "destination absente ou non montée : $DESTINATION"
# La destination doit être sur un autre support que la base (ENF-19)
if [ "$(stat -c %d "$DESTINATION")" = "$(stat -c %d /var/lib/mysql)" ] && [ "${MEME_DISQUE_ACCEPTE:-non}" != "oui" ]; then
    echec "la destination est sur le même disque que la base : un support séparé est obligatoire (ENF-19)."
fi

DEBUT=$(date +%s)
HORODATAGE=$(date +%Y%m%d-%H%M%S)
NOM="tickettournelle-${HORODATAGE}"
TRAVAIL=$(mktemp -d /var/tmp/tickettournelle-sauvegarde.XXXXXX)
trap 'rm -rf "$TRAVAIL"' EXIT
mkdir "$TRAVAIL/$NOM"

# 1. Base : une seule transaction, l'application continue de fonctionner pendant la copie
mariadb-dump --defaults-extra-file="$ACCES_SQL" --single-transaction --no-tablespaces \
    --default-character-set=utf8mb4 --hex-blob "$BASE" > "$TRAVAIL/$NOM/base.sql" \
    || echec "mariadb-dump a échoué."

# 2. Pièces jointes
mkdir -p "$TRAVAIL/$NOM/pieces"
if [ -d "$DOSSIER_PIECES" ]; then
    cp -a "$DOSSIER_PIECES/." "$TRAVAIL/$NOM/pieces/"
fi

# 3. Manifeste : nombres attendus et empreintes
compter() { mariadb --defaults-extra-file="$ACCES_SQL" -N -B -e "SELECT COUNT(*) FROM \`$BASE\`.$1"; }
{
    echo "date=${HORODATAGE}"
    echo "base=${BASE}"
    echo "tickets=$(compter ticket)"
    echo "utilisateurs=$(compter utilisateur)"
    echo "pieces_jointes=$(compter piece_jointe)"
    echo "journal_audit=$(compter journal_audit)"
} > "$TRAVAIL/$NOM/manifeste.txt"
( cd "$TRAVAIL/$NOM" && find . -type f ! -name empreintes.sha256 ! -name manifeste.txt -print0 | sort -z | xargs -0 -r sha256sum ) > "$TRAVAIL/$NOM/empreintes.sha256"

# 4. Archive chiffrée (clé publique) et 5. dépôt sur la destination séparée
ARCHIVE="$DESTINATION/${NOM}.tar.age"
tar -C "$TRAVAIL" -cf - "$NOM" | age -R "$CLE_PUBLIQUE" -o "$ARCHIVE.partiel" || echec "chiffrement impossible."
mv "$ARCHIVE.partiel" "$ARCHIVE"
( cd "$DESTINATION" && sha256sum "${NOM}.tar.age" > "${NOM}.tar.age.sha256" )
chmod 600 "$ARCHIVE" "$ARCHIVE.sha256"

# 6. Rétention : on ne garde que les 14 derniers jours (ENF-20)
find "$DESTINATION" -maxdepth 1 -type f \( -name 'tickettournelle-*.tar.age' -o -name 'tickettournelle-*.tar.age.sha256' \) \
    -mtime +"$((RETENTION_JOURS - 1))" -print -delete | sed 's/^/supprimée (plus de 14 jours) : /'

TAILLE=$(du -h "$ARCHIVE" | cut -f1)
journal "OK ${NOM}.tar.age (${TAILLE}, $(( $(date +%s) - DEBUT )) s) : $(tr '\n' ' ' < "$TRAVAIL/$NOM/manifeste.txt")"
