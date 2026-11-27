#!/bin/bash
# Installe Nginx et le pool PHP-FPM du SERVEUR de production (ENF-29, D-36, D-41).
# Usage (depuis /var/www/ticket-tournelle) : sudo deploy/prod/install-web.sh <nom-du-serveur> <réseau-admin>
#   exemple : sudo deploy/prod/install-web.sh tickettournelle.lan 192.168.221.1
#
# Différences avec deploy/dev/install-web.sh, prévu pour WSL : PHP tourne sous le compte dédié tickettournelle
# (et non sous le compte de la personne), le code est dans /var/www/ticket-tournelle, le certificat n'est pas créé
# ici (deploy/prod/make-cert.sh) et la barrière « poste autorisé » de /admin est réglée sur <réseau-admin>.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "À lancer avec sudo." >&2
    exit 1
fi
NOM=${1:?"Usage : sudo $0 <nom-du-serveur> <réseau-admin>"}
RESEAU=${2:?"Usage : sudo $0 <nom-du-serveur> <réseau-admin>"}
PROJECT=$(cd "$(dirname "$0")/../.." && pwd)

[[ "$NOM" =~ ^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$ ]] || { echo "Nom de serveur invalide : $NOM" >&2; exit 1; }
[[ "$RESEAU" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}(/[0-9]{1,2})?$ ]] || { echo "Réseau d'administration invalide : $RESEAU (exemple : 192.168.221.1 ou 192.168.10.0/24)" >&2; exit 1; }
# Le pool PHP-FPM (open_basedir) et les chemins des journaux supposent cet emplacement
[ "$PROJECT" = /var/www/ticket-tournelle ] || { echo "Le code doit être dans /var/www/ticket-tournelle (trouvé : $PROJECT)." >&2; exit 1; }
id tickettournelle >/dev/null 2>&1 || { echo "Compte système tickettournelle absent (docs/installation-vm.md, étape 2)." >&2; exit 1; }
[ -f /etc/ssl/certs/tickettournelle.crt ] && [ -f /etc/ssl/private/tickettournelle.key ] \
    || { echo "Certificat absent : lancer d'abord sudo deploy/prod/make-cert.sh $NOM" >&2; exit 1; }

# Nginx : les trois emplacements du modèle sont remplacés, et aucun ne doit rester
SITE=/etc/nginx/sites-available/tickettournelle
sed -e "s#__SERVER_NAME__#${NOM}#g" -e "s#__PROJECT__#${PROJECT}#g" -e "s#__RESEAU_ADMIN__#${RESEAU}#g" \
    "$PROJECT/deploy/prod/nginx-tickettournelle.conf" > "$SITE"
chmod 644 "$SITE"
if grep -q '__[A-Z_]*__' "$SITE"; then
    echo "Un emplacement du modèle Nginx n'a pas été remplacé." >&2
    exit 1
fi
ln -sf "$SITE" /etc/nginx/sites-enabled/tickettournelle
# Le site d'exemple de Debian se déclare lui aussi « serveur par défaut » : seul le nôtre doit l'être (D-36)
rm -f /etc/nginx/sites-enabled/default

# PHP-FPM : pool dédié ; le pool www de Debian est mis de côté (renommé, pas effacé), car il tourne sous www-data
install -o root -g root -m 0644 "$PROJECT/deploy/prod/php-fpm-tickettournelle.conf" /etc/php/8.4/fpm/pool.d/tickettournelle.conf
if [ -f /etc/php/8.4/fpm/pool.d/www.conf ]; then
    mv /etc/php/8.4/fpm/pool.d/www.conf /etc/php/8.4/fpm/pool.d/www.conf.desactive
fi

php-fpm8.4 -t
nginx -t
systemctl restart php8.4-fpm nginx
echo "OK : https://${NOM}/ (http:// redirige vers HTTPS) ; pages /admin réservées à ${RESEAU}."
