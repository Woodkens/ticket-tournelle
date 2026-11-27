#!/bin/bash
# Ticket'Tournelle — TEST de restauration d'une sauvegarde sur une base VIDE (ENF-21, D-43).
# Usage : sudo deploy/commun/restauration.sh <archive.tar.age> <clé-privée-age> [base-cible]
#   base cible par défaut : tickettournelle_restauration (son nom doit finir par « _restauration »)
#
# Le script ne touche JAMAIS la vraie base ni les vraies pièces jointes : il restaure dans une base à part et
# dans /var/tmp/tickettournelle-restauration/, puis vérifie tout et affiche le rapport à recopier dans
# docs/recette/test-restauration.md. Une vraie restauration après sinistre suit docs/exploitation.md.
set -euo pipefail
umask 077

ARCHIVE=${1:?"Usage : $0 <archive.tar.age> <clé-privée-age> [base-cible]"}
CLE_PRIVEE=${2:?"Usage : $0 <archive.tar.age> <clé-privée-age> [base-cible]"}
CIBLE=${3:-tickettournelle_restauration}

[ "$(id -u)" -eq 0 ] || { echo "À lancer avec sudo." >&2; exit 1; }
[[ "$CIBLE" =~ ^[a-z_]+_restauration$ ]] || { echo "La base cible doit finir par « _restauration » : la vraie base n'est jamais écrasée." >&2; exit 1; }
[ -r "$ARCHIVE" ] && [ -r "$CLE_PRIVEE" ] || { echo "Archive ou clé introuvable." >&2; exit 1; }

DEBUT=$(date +%s)
ok() { echo "  [OK]     $*"; }
ko() { echo "  [ÉCHEC]  $*"; ECHECS=$((ECHECS + 1)); }
ECHECS=0
DOSSIER=/var/tmp/tickettournelle-restauration
rm -rf "$DOSSIER" && mkdir -p "$DOSSIER"

echo "== 1. Intégrité du fichier chiffré"
if [ -r "$ARCHIVE.sha256" ]; then
    ( cd "$(dirname "$ARCHIVE")" && sha256sum -c --status "$(basename "$ARCHIVE").sha256" ) && ok "empreinte SHA-256 de l'archive" || ko "empreinte SHA-256 de l'archive"
else
    ko "fichier d'empreinte absent : $ARCHIVE.sha256"
fi

echo "== 2. Déchiffrement (clé privée) et extraction"
age -d -i "$CLE_PRIVEE" "$ARCHIVE" | tar -C "$DOSSIER" -xf - || { echo "Déchiffrement impossible : mauvaise clé ou archive abîmée." >&2; exit 1; }
CONTENU=$(find "$DOSSIER" -mindepth 1 -maxdepth 1 -type d | head -1)
ok "archive déchiffrée dans $CONTENU"
( cd "$CONTENU" && sha256sum -c --quiet empreintes.sha256 ) && ok "empreintes de tous les fichiers (base.sql et pièces jointes)" || ko "empreintes des fichiers"
# Le manifeste est LU ligne par ligne, jamais exécuté (D-49) : une archive fabriquée avec la clé publique, qui n'est
# pas secrète, ne peut pas y glisser une commande lancée en root. Seules six clés connues sont acceptées.
while IFS= read -r ligne; do
    [[ "$ligne" =~ ^(date|base|tickets|utilisateurs|pieces_jointes|journal_audit)=([A-Za-z0-9_-]+)$ ]] \
        || { echo "Ligne inattendue dans le manifeste : restauration arrêtée, rien n'a été importé." >&2; exit 1; }
    printf -v "${BASH_REMATCH[1]}" '%s' "${BASH_REMATCH[2]}"
done < "$CONTENU/manifeste.txt"
for cle in tickets utilisateurs pieces_jointes journal_audit; do
    [[ "${!cle:-}" =~ ^[0-9]+$ ]] || { echo "Manifeste incomplet ($cle) : restauration arrêtée, rien n'a été importé." >&2; exit 1; }
done
ok "manifeste lu : ${tickets} tickets, ${utilisateurs} comptes, ${pieces_jointes} pièces jointes, ${journal_audit} lignes du journal"

echo "== 3. Restauration dans la base vide « $CIBLE »"
mariadb -e "DROP DATABASE IF EXISTS \`$CIBLE\`; CREATE DATABASE \`$CIBLE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mariadb "$CIBLE" < "$CONTENU/base.sql" && ok "base importée" || ko "import de la base"

compter() { mariadb -N -B -e "SELECT COUNT(*) FROM \`$CIBLE\`.$1"; }
for table in ticket:tickets utilisateur:utilisateurs piece_jointe:pieces_jointes journal_audit:journal_audit; do
    nom=${table%%:*}; cle=${table##*:}; attendu=${!cle}; obtenu=$(compter "$nom")
    [ "$attendu" = "$obtenu" ] && ok "$nom : $obtenu lignes (attendu $attendu)" || ko "$nom : $obtenu lignes, $attendu attendues"
done

echo "== 4. Pièces jointes : chaque fichier existe et correspond à l'empreinte enregistrée en base"
TROUVEES=0
while IFS=$'\t' read -r chemin empreinte; do
    if [ -f "$CONTENU/pieces/$chemin" ] && [ "$(sha256sum "$CONTENU/pieces/$chemin" | cut -d' ' -f1)" = "$empreinte" ]; then
        TROUVEES=$((TROUVEES + 1))
    else
        ko "pièce jointe manquante ou modifiée : $chemin"
    fi
done < <(mariadb -N -B -e "SELECT chemin, empreinte FROM \`$CIBLE\`.piece_jointe")
[ "$TROUVEES" = "$pieces_jointes" ] && ok "$TROUVEES pièces jointes retrouvées, empreintes identiques" || ko "$TROUVEES pièces jointes sur $pieces_jointes"

DUREE=$(( $(date +%s) - DEBUT ))
echo
echo "== Rapport (à recopier dans docs/recette/test-restauration.md)"
echo "  Sauvegarde         : $(basename "$ARCHIVE") (faite le $date)"
echo "  Durée totale       : ${DUREE} s"
echo "  Tickets            : $(compter ticket) / ${tickets}"
echo "  Comptes            : $(compter utilisateur) / ${utilisateurs}"
echo "  Pièces jointes     : ${TROUVEES} / ${pieces_jointes}"
echo "  Lignes du journal  : $(compter journal_audit) / ${journal_audit}"
echo "  Contrôles en échec : ${ECHECS}"
echo
echo "La base « $CIBLE » et le dossier $DOSSIER peuvent être examinés, puis supprimés :"
echo "  sudo mariadb -e 'DROP DATABASE \`$CIBLE\`' && sudo rm -rf $DOSSIER"
[ "$ECHECS" -eq 0 ]
