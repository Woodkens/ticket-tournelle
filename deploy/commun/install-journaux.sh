#!/bin/bash
# Installe le journal de sécurité (ENF-16, ENF-17, D-42), sur le poste de développement comme sur le serveur.
# Usage (depuis la racine du projet) : sudo deploy/commun/install-journaux.sh
#
#  - règle rsyslog : les lignes « tickettournelle » (local3) vont dans /var/log/tickettournelle/security.log ;
#  - logrotate : rotation mensuelle, 6 mois gardés ;
#  - Nginx : ses journaux (adresses IP des visiteurs) sont gardés 6 mois eux aussi, au lieu de 14 jours.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "À lancer avec sudo." >&2
    exit 1
fi
PROJECT=$(cd "$(dirname "$0")/../.." && pwd)

command -v rsyslogd >/dev/null || { echo "rsyslog n'est pas installé : sudo apt-get install -y rsyslog" >&2; exit 1; }

install -d -o root -g adm -m 0750 /var/log/tickettournelle
install -o root -g root -m 0644 "$PROJECT/deploy/commun/rsyslog-tickettournelle.conf" /etc/rsyslog.d/30-tickettournelle.conf
install -o root -g root -m 0644 "$PROJECT/deploy/commun/logrotate-tickettournelle" /etc/logrotate.d/tickettournelle

# Journaux de Nginx : 26 semaines (6 mois) au lieu de 14 jours (ENF-17). Le fichier du paquet nginx est
# modifié sur place ; une mise à jour du paquet demandera s'il faut garder cette version (répondre « garder »).
if [ -f /etc/logrotate.d/nginx ]; then
    sed -i -e 's/^\tdaily$/\tweekly/' -e 's/^\trotate 14$/\trotate 26/' /etc/logrotate.d/nginx
fi

rsyslogd -N1 >/dev/null
systemctl restart rsyslog
logrotate --debug /etc/logrotate.d/tickettournelle >/dev/null 2>&1 || { echo "Configuration logrotate invalide." >&2; exit 1; }

# Ligne d'essai : elle doit apparaître dans le fichier, qui doit appartenir à root:adm
logger -t tickettournelle -p local3.info "INSTALLATION_JOURNAL essai de la règle rsyslog"
sleep 1
ls -l /var/log/tickettournelle/security.log
tail -n 1 /var/log/tickettournelle/security.log
echo "OK : journal de sécurité en place (root:adm, 640), rotation mensuelle sur 6 mois."
