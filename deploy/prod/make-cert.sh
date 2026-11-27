#!/bin/bash
# Crée le certificat HTTPS auto-signé du serveur (H7 : auto-signé accepté), pour UN seul nom.
# Usage : sudo deploy/prod/make-cert.sh <nom-du-serveur>      exemple : sudo deploy/prod/make-cert.sh tickettournelle.lan
#
#  - basicConstraints CA:FALSE : ce certificat ne peut signer aucun autre certificat, même s'il est importé
#    comme « autorité racine » sur un poste Windows pour éviter l'avertissement du navigateur ;
#  - subjectAltName : ce nom uniquement (pas d'adresse IP, pas de joker) ;
#  - valable 1 an ; clé privée créée sur le serveur, en root 600, et qui n'en sort jamais.
#    Seul le certificat (public) est copié sur le poste qui doit lui faire confiance.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "À lancer avec sudo." >&2
    exit 1
fi
NOM=${1:?"Usage : sudo $0 <nom-du-serveur>"}
[[ "$NOM" =~ ^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$ ]] || { echo "Nom de serveur invalide : $NOM" >&2; exit 1; }

# Mêmes chemins que deploy/prod/nginx-tickettournelle.conf
CRT=/etc/ssl/certs/tickettournelle.crt
KEY=/etc/ssl/private/tickettournelle.key

if [ -e "$CRT" ] || [ -e "$KEY" ]; then
    echo "Un certificat existe déjà ($CRT) : rien n'est remplacé." >&2
    exit 1
fi

umask 077   # la clé privée n'est lisible que par root dès sa création
openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:prime256v1 -noenc -days 365 \
    -keyout "$KEY" -out "$CRT" \
    -subj "/CN=${NOM}/O=Ticket Tournelle" \
    -addext "subjectAltName=DNS:${NOM}" \
    -addext "basicConstraints=critical,CA:FALSE" \
    -addext "keyUsage=critical,digitalSignature" \
    -addext "extendedKeyUsage=serverAuth"
chown root:root "$KEY" "$CRT"
chmod 600 "$KEY"
chmod 644 "$CRT"   # le certificat est public par nature, seule la clé est secrète

echo "Certificat créé : $CRT (valable 365 jours). Clé privée : $KEY (root, 600)."
openssl x509 -in "$CRT" -noout -subject -enddate -ext subjectAltName,basicConstraints
echo "Empreintes à comparer sur Windows avant l'import :"
openssl x509 -in "$CRT" -noout -fingerprint -sha1
openssl x509 -in "$CRT" -noout -fingerprint -sha256
