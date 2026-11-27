#!/bin/bash
# Ticket'Tournelle — VRAIE restauration après sinistre, à partir d'un flux déchiffré sur le PC (ENF-21, D-43, D-47, D-48).
#
# La clé privée age reste sur le PC : on y déchiffre l'archive, et le résultat part directement dans le tunnel SSH.
# Ce script le lit sur son entrée standard, sur le serveur :
#
#   age -d -i <clé-privée> <archive.tar.age> | ssh woodkens@<serveur> "sudo -k -S -p '' /var/www/ticket-tournelle/deploy/prod/restaurer-depuis-flux.sh"
#   (commande complète, avec le mot de passe sudo envoyé en tête du flux : docs/exploitation.md §14)
#
# Options :
#   --remplacer          obligatoire si la base contient déjà des tickets (sinon : refus, rien n'est touché)
#   --verifier-seulement contrôle l'archive en mémoire vive, sans rien restaurer ; ne demande pas root
#                        (exemple, sur le PC : age -d -i <clé> <archive> | deploy/prod/restaurer-depuis-flux.sh --verifier-seulement)
#
# Aucune copie intermédiaire en clair n'est écrite sur un disque :
#  - base.sql, le manifeste et les empreintes vont en mémoire vive (/dev/shm, tmpfs), effacés à la fin ;
#  - les pièces jointes sont écrites directement à leur place définitive, dans un dossier de travail (root, 700)
#    du même disque que le dossier de l'application, qui ne prend sa place qu'une fois tout vérifié.
# Rien n'est effacé : les anciennes tables sont mises de côté dans une base « tickettournelle_avant_<date> » et
# l'ancien dossier des pièces jointes est renommé « uploads.avant-<date> ». On les supprime à la main, plus tard,
# une fois la restauration validée.
# Limite : si le serveur a un espace d'échange (swap), le système peut y écrire une partie de la mémoire vive.
set -euo pipefail
umask 077

# ---------------------------------------------------------------------------------------------------------------
# Mode interne : tar appelle ce script pour CHAQUE fichier de l'archive (option --to-command), avec son nom dans
# TAR_FILENAME et son contenu sur l'entrée standard. Seuls les noms produits par sauvegarde.sh sont acceptés :
# aucun « .. », aucun chemin absolu, aucun autre fichier ne peut être écrit où que ce soit.
# ---------------------------------------------------------------------------------------------------------------
if [ "${1:-}" = --interne-membre ]; then
    nom=${TAR_FILENAME:-}
    if [[ "$nom" =~ ^(tickettournelle-[0-9]{8}-[0-9]{6})/(base\.sql|manifeste\.txt|empreintes\.sha256)$ ]]; then
        dossier=$TT_RAM
    elif [[ "$nom" =~ ^(tickettournelle-[0-9]{8}-[0-9]{6})/pieces/([0-9a-f]{64}\.(jpg|png))$ ]]; then
        dossier=$TT_PIECES
    else
        echo "  [REFUS]  élément inattendu dans l'archive : ${nom}" >&2
        exit 1
    fi
    racine=${BASH_REMATCH[1]}
    fichier=${BASH_REMATCH[2]}
    # Une archive = une seule sauvegarde
    if [ -f "$TT_RAM/.racine" ]; then
        [ "$(cat "$TT_RAM/.racine")" = "$racine" ] || { echo "  [REFUS]  deux sauvegardes mélangées dans l'archive" >&2; exit 1; }
    else
        printf '%s' "$racine" > "$TT_RAM/.racine"
    fi
    [ ! -e "$dossier/$fichier" ] || { echo "  [REFUS]  fichier en double dans l'archive : ${fichier}" >&2; exit 1; }
    cat > "$dossier/$fichier"
    exit 0
fi

usage() { echo "Usage : <flux déchiffré> | $0 [--remplacer] [--verifier-seulement]" >&2; exit 1; }
REMPLACER=non
VERIFIER_SEULEMENT=non
for option in "$@"; do
    case "$option" in
        --remplacer) REMPLACER=oui ;;
        --verifier-seulement) VERIFIER_SEULEMENT=oui ;;
        *) usage ;;
    esac
done

BASE=tickettournelle
PIECES=/var/lib/tickettournelle/uploads
COMPTE_APP=tickettournelle
SCRIPT=$(readlink -f "$0")
PROJECT=$(cd "$(dirname "$SCRIPT")/../.." && pwd)

ok() { echo "  [OK]     $*"; }
ko() { echo "  [ÉCHEC]  $*"; ECHECS=$((ECHECS + 1)); }
arret() { echo "ARRÊT : $*" >&2; exit 1; }
ECHECS=0

[ ! -t 0 ] || arret "aucun flux sur l'entrée standard (voir l'usage en tête du script)."
[[ "$SCRIPT" =~ ^[A-Za-z0-9/._-]+$ ]] || arret "chemin du script inattendu : $SCRIPT"
[ "$(findmnt -n -o FSTYPE --target /dev/shm 2>/dev/null)" = tmpfs ] || arret "/dev/shm n'est pas en mémoire vive : refus d'y écrire la base en clair."

# Contrôles AVANT de lire le flux : en cas de refus, rien n'a été reçu ni modifié
if [ "$VERIFIER_SEULEMENT" = non ]; then
    [ "$(id -u)" -eq 0 ] || arret "la restauration se lance avec sudo (ou --verifier-seulement, sans sudo)."
    id "$COMPTE_APP" >/dev/null 2>&1 || arret "compte $COMPTE_APP absent : installer d'abord le serveur (docs/installation-vm.md, étapes 1 à 6)."
    [ -d "$(dirname "$PIECES")" ] || arret "dossier $(dirname "$PIECES") absent."
    if systemctl is-active --quiet nginx; then
        arret "le site est en service : sudo systemctl stop nginx php8.4-fpm, puis relancer."
    fi
    if [ "$(mariadb -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${BASE}' AND table_name = 'ticket'")" = 1 ]; then
        TICKETS_EN_BASE=$(mariadb -N -B -e "SELECT COUNT(*) FROM \`${BASE}\`.ticket")
        if [ "$TICKETS_EN_BASE" -gt 0 ] && [ "$REMPLACER" = non ]; then
            arret "la base ${BASE} contient déjà ${TICKETS_EN_BASE} tickets : ajouter --remplacer pour la remplacer (elle sera mise de côté, pas effacée)."
        fi
    fi
fi

TT_RAM=$(mktemp -d /dev/shm/tickettournelle-restauration.XXXXXX)
if [ "$VERIFIER_SEULEMENT" = oui ]; then
    TT_PIECES="$TT_RAM/pieces-recues"
    mkdir "$TT_PIECES"
else
    TT_PIECES=$(mktemp -d "$(dirname "$PIECES")/.restauration-XXXXXX")
fi
export TT_RAM TT_PIECES
BASCULE=non
# Toujours : la mémoire vive est vidée. En cas d'échec : le dossier de travail des pièces est retiré, l'application
# garde son ancien dossier.
nettoyer() {
    rm -rf "$TT_RAM"
    if [ "$BASCULE" = non ] && [ -d "$TT_PIECES" ]; then rm -rf "$TT_PIECES"; fi
}
trap nettoyer EXIT
DEBUT=$(date +%s)

echo "== 1. Réception du flux déchiffré"
mkdir "$TT_RAM/vide"
tar -C "$TT_RAM/vide" -xf - --to-command="$SCRIPT --interne-membre" \
    || arret "archive refusée ou incomplète : rien n'a été restauré."
for f in base.sql manifeste.txt empreintes.sha256; do
    [ -f "$TT_RAM/$f" ] || arret "$f absent de l'archive : rien n'a été restauré."
done
NB_PIECES=$(find "$TT_PIECES" -type f | wc -l)
ok "sauvegarde $(cat "$TT_RAM/.racine") reçue : base.sql, manifeste, empreintes et ${NB_PIECES} pièces jointes"

echo "== 2. Empreintes et manifeste"
# Le manifeste est LU ligne par ligne, jamais exécuté : une archive piégée ne peut pas y glisser une commande
declare -A MANIFESTE
while IFS= read -r ligne; do
    [[ "$ligne" =~ ^(date|base|tickets|utilisateurs|pieces_jointes|journal_audit)=([A-Za-z0-9_-]+)$ ]] \
        || arret "ligne inattendue dans le manifeste : rien n'a été restauré."
    MANIFESTE[${BASH_REMATCH[1]}]=${BASH_REMATCH[2]}
done < "$TT_RAM/manifeste.txt"
for cle in tickets utilisateurs pieces_jointes journal_audit; do
    [[ "${MANIFESTE[$cle]:-}" =~ ^[0-9]+$ ]] || arret "manifeste incomplet ($cle) : rien n'a été restauré."
done
# Chaque ligne d'empreinte a la forme attendue, et chaque fichier reçu est listé (rien en plus, rien en moins)
if grep -qvE '^[0-9a-f]{64}  \./(base\.sql|pieces/[0-9a-f]{64}\.(jpg|png))$' "$TT_RAM/empreintes.sha256"; then
    arret "liste d'empreintes inattendue : rien n'a été restauré."
fi
[ "$(grep -c . "$TT_RAM/empreintes.sha256")" -eq $((NB_PIECES + 1)) ] \
    || arret "fichiers reçus et liste d'empreintes différents : rien n'a été restauré."
ln -s "$TT_PIECES" "$TT_RAM/pieces"
( cd "$TT_RAM" && sha256sum -c --quiet --strict empreintes.sha256 ) \
    || arret "empreinte différente : archive abîmée ou modifiée, rien n'a été restauré."
ok "empreintes de tous les fichiers (base.sql et ${NB_PIECES} pièces jointes)"
ok "manifeste : ${MANIFESTE[tickets]} tickets, ${MANIFESTE[utilisateurs]} comptes, ${MANIFESTE[pieces_jointes]} pièces jointes, ${MANIFESTE[journal_audit]} lignes du journal"

if [ "$VERIFIER_SEULEMENT" = oui ]; then
    echo
    echo "Archive vérifiée (sauvegarde du ${MANIFESTE[date]:-?}) : rien n'a été restauré (--verifier-seulement)."
    exit 0
fi

echo "== 3. Base « ${BASE} »"
HORODATAGE=$(date +%Y%m%d_%H%M%S)
MISE_DE_COTE=""
TABLES=$(mariadb -N -B -e "SELECT table_name FROM information_schema.tables WHERE table_schema = '${BASE}'")
if [ -n "$TABLES" ]; then
    MISE_DE_COTE="${BASE}_avant_${HORODATAGE}"
    PAIRES=""
    for t in $TABLES; do
        [[ "$t" =~ ^[a-z_]+$ ]] || arret "nom de table inattendu : $t"
        PAIRES+="\`${BASE}\`.\`${t}\` TO \`${MISE_DE_COTE}\`.\`${t}\`, "
    done
    # RENAME TABLE déplace toutes les tables d'un coup, sans copier ni effacer de données
    mariadb -e "CREATE DATABASE \`${MISE_DE_COTE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; RENAME TABLE ${PAIRES%, }"
    ok "anciennes tables mises de côté dans « ${MISE_DE_COTE} » (rien n'est effacé)"
else
    mariadb -e "CREATE DATABASE IF NOT EXISTS \`${BASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
fi
mariadb "$BASE" < "$TT_RAM/base.sql" || arret "import de la base impossible. Anciennes tables : ${MISE_DE_COTE:-aucune} (docs/exploitation.md §14)."
ok "base importée"
# Les droits de tt_app sont donnés table par table : on les réapplique (sans DELETE, DROP, ALTER ni GRANT)
"$PROJECT/deploy/dev/grant-app.sh" >/dev/null
ok "droits de tt_app réappliqués"

compter() { mariadb -N -B -e "SELECT COUNT(*) FROM \`${BASE}\`.$1"; }
for table in ticket:tickets utilisateur:utilisateurs piece_jointe:pieces_jointes journal_audit:journal_audit; do
    nom=${table%%:*}; cle=${table##*:}; attendu=${MANIFESTE[$cle]}; obtenu=$(compter "$nom")
    [ "$attendu" = "$obtenu" ] && ok "$nom : $obtenu lignes (attendu $attendu)" || ko "$nom : $obtenu lignes, $attendu attendues"
done

echo "== 4. Pièces jointes : chaque fichier existe et correspond à l'empreinte enregistrée en base"
TROUVEES=0
while IFS=$'\t' read -r chemin empreinte; do
    if [[ "$chemin" =~ ^[0-9a-f]{64}\.(jpg|png)$ ]] && [ -f "$TT_PIECES/$chemin" ] \
        && [ "$(sha256sum "$TT_PIECES/$chemin" | cut -d' ' -f1)" = "$empreinte" ]; then
        TROUVEES=$((TROUVEES + 1))
    else
        ko "pièce jointe manquante ou modifiée : $chemin"
    fi
done < <(mariadb -N -B -e "SELECT chemin, empreinte FROM \`${BASE}\`.piece_jointe")
[ "$TROUVEES" = "${MANIFESTE[pieces_jointes]}" ] && ok "$TROUVEES pièces jointes retrouvées, empreintes identiques" || ko "$TROUVEES pièces jointes sur ${MANIFESTE[pieces_jointes]}"

if [ "$ECHECS" -gt 0 ]; then
    echo
    echo "ARRÊT : ${ECHECS} contrôle(s) en échec. Le dossier des pièces jointes n'a PAS été remplacé." >&2
    echo "La base restaurée est dans « ${BASE} », les anciennes tables dans « ${MISE_DE_COTE:-aucune} » : voir docs/exploitation.md §14." >&2
    exit 1
fi

echo "== 5. Mise en place des pièces jointes"
if [ -d "$PIECES" ]; then
    mv "$PIECES" "${PIECES}.avant-${HORODATAGE}"
    ok "ancien dossier mis de côté : ${PIECES}.avant-${HORODATAGE} (rien n'est effacé)"
fi
mv "$TT_PIECES" "$PIECES"
BASCULE=oui
chown -R "$COMPTE_APP:$COMPTE_APP" "$PIECES"
chmod 0750 "$PIECES"
find "$PIECES" -type f -exec chmod 0640 {} +
ok "pièces jointes en place dans $PIECES ($COMPTE_APP, 750)"

DUREE=$(( $(date +%s) - DEBUT ))
echo
echo "== Rapport"
echo "  Sauvegarde restaurée : $(cat "$TT_RAM/.racine") (faite le ${MANIFESTE[date]:-?})"
echo "  Durée                : ${DUREE} s"
echo "  Tickets              : $(compter ticket) / ${MANIFESTE[tickets]}"
echo "  Comptes              : $(compter utilisateur) / ${MANIFESTE[utilisateurs]}"
echo "  Pièces jointes       : ${TROUVEES} / ${MANIFESTE[pieces_jointes]}"
echo "  Lignes du journal    : $(compter journal_audit) / ${MANIFESTE[journal_audit]}"
echo "  Contrôles en échec   : ${ECHECS}"
echo
echo "Suite : vider le cache, remettre le site en service et refaire les vérifications (docs/exploitation.md §13, §14)."
