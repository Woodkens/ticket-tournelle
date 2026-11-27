# Mise à jour de sécurité des dépendances — novembre 2026

Preuve pour les rapports **R3** (journal de décisions, D-35) et **R5**. Exigence : ENF-23 (0 vulnérabilité connue
à la livraison, `composer audit` à chaque mise à jour).

| Champ | Valeur |
| --- | --- |
| Date | 27/11/2026 |
| Branche | `chore/deps-securite` |
| Avant | `composer audit` : 24 avis sur 9 paquets, publiés le 25/11/2026 |
| Correction | Symfony 7.4.22–7.4.23 → **7.4.24** (35 paquets), Twig 3.30.0 → **3.31.1** |
| Après | `composer audit` : 0 avis ; 197 tests au vert ; `doctrine:schema:validate` OK ; gitleaks sans fuite |
| Périmètre | aucun paquet ajouté ni retiré, `composer.json` inchangé |

Twig change de version mineure : aucune version 3.30.x corrigée n'existe, et deux avis ne sont corrigés qu'à
partir de 3.31.1.

## Méthode

Pour chaque avis, on a regardé si l'application utilise la fonction visée, en lisant notre configuration
(`debug:config`, `debug:container`) et en comparant le code de Symfony et de Twig avant et après la mise à jour.
Pour les redirections, un essai réel a été fait avant la mise à jour : par un test jetable hors dépôt, et à travers
Nginx sur le site de développement.

« Exposé » signifie : un attaquant pouvait réellement déclencher le défaut avec notre configuration de l'époque.

## Avis qui touchent une fonction que nous utilisons

| Avis | Ce qu'il permet | Notre situation avant la mise à jour | Exposé ? |
| --- | --- | --- | --- |
| CVE-2026-133753 (`symfony/security-core`) | La stratégie de décision « unanime » accorde une règle `access_control` quand un seul de ses rôles correspond | Stratégie par défaut « affirmative », aucune clé `strategy` dans `security.yaml` ; et chaque règle `access_control` ne porte qu'un seul rôle | **Non** |
| CVE-2026-133745 (`symfony/framework-bundle`) | La redirection automatique « avec ou sans / final » envoie un chemin commençant par `//` vers un autre serveur | Nos routes commencent par un segment fixe ou par `fr`/`en` : `//evil.example/` ne correspond à aucune route (404 mesuré à travers Nginx), donc aucune redirection n'est produite | **Non** |
| CVE-2026-134790 (`symfony/security-http`) | Après la connexion, une redirection peut viser un autre serveur quand le domaine du cookie de session est réglé | `cookie_domain` n'est pas réglé. Essai : `_target_path=https://evil.example/` (et 4 variantes) → redirection vers `https://localhost/` | **Non** |
| CVE-2026-133746, CVE-2026-133754 (`symfony/routing`) | La génération d'URL peut viser un autre serveur (paramètre d'hôte, segments `.` et `..`) | Aucune route avec un hôte variable ; nos paramètres (`_locale` = fr\|en, `id` = chiffres, `jeton` = 43 caractères `[A-Za-z0-9_-]`) ne peuvent contenir ni `.` ni `/` | **Non** |
| CVE-2026-133751, CVE-2026-133755 (`symfony/mailer`) | `require_tls` contournable, et réponses injectées après STARTTLS par un attaquant placé sur le réseau | `MAILER_DSN=null://null` : aucun e-mail ne part ; le relais SMTP du lycée n'est pas encore réglé (H6), et `require_tls` n'est pas utilisé | **Non** (à vérifier au réglage du SMTP) |
| CVE-2026-133771 (`twig/twig`) | Une variable qui porte le nom d'un alias de macro importé ailleurs n'est pas échappée | Un seul alias, `badges` ; aucune variable de ce nom n'est définie ni affichée dans nos gabarits | **Non** |

## Autres avis (fonctions que nous n'utilisons pas)

| Paquet | Avis | Pourquoi nous n'étions pas exposés |
| --- | --- | --- |
| `twig/twig` | 8 avis sur le bac à sable (*sandbox*) | Le bac à sable de Twig n'est pas activé : nos gabarits sont écrits par le binôme |
| `symfony/doctrine-bridge` | CVE-2026-133759 (« se souvenir de moi ») | Aucun « se souvenir de moi » (ENF-08, D-21) |
| `symfony/framework-bundle` | CVE-2026-133762 (workers HTTP en CLI), CVE-2026-133747 (clients HTTP avec cache) | PHP-FPM, pas de worker en ligne de commande ; aucun client HTTP configuré |
| `symfony/http-client` | 4 avis | Paquet installé comme dépendance, jamais utilisé par l'application |
| `symfony/http-kernel` | CVE-2026-133743 (fragments et en-têtes de proxy) | Fragments et ESI désactivés, aucun proxy de confiance |

## Constat séparé : l'en-tête `Host` n'est pas contrôlé

L'essai a mis en évidence un défaut **qui ne vient d'aucun de ces avis** et que la mise à jour ne corrige pas.
Symfony construit les adresses absolues à partir de l'en-tête `Host` de la requête, et `framework.trusted_hosts`
n'est pas réglé :

- `curl -H 'Host: evil.example' https://localhost/fr/tickets` → `Location: https://evil.example/fr/login` ;
- « Mot de passe oublié » demandé avec `Host: evil.example` → l'e-mail de réinitialisation contient un lien vers
  `https://evil.example/…`, avec le jeton.

Un attaquant peut donc demander la réinitialisation du compte d'un collègue : celui-ci reçoit un vrai e-mail du
lycée, et s'il clique, le jeton part chez l'attaquant (*password reset poisoning*). Pour un administrateur, la
double authentification limite le risque. Correction proposée, à faire valider : `trusted_hosts` et une adresse fixe
pour les liens des e-mails, plus un serveur Nginx par défaut qui refuse les noms inconnus.
