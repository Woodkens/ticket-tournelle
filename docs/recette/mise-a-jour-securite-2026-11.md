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
| Défaut trouvé par l'analyse | en-tête `Host` non contrôlé, **corrigé** le 27/11/2026 (D-36, branche `fix/trusted-hosts`) : voir la dernière section |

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

## Défaut trouvé par l'analyse : l'en-tête `Host` n'était pas contrôlé — corrigé (D-36)

### Ce qui a été trouvé

En vérifiant les avis sur les redirections, l'essai a mis en évidence un défaut **qui ne vient d'aucun de ces
avis**, et que la mise à jour ne corrigeait pas. Il existait depuis la S6.

Symfony construit les adresses absolues (redirections, liens des e-mails) avec l'en-tête `Host` de la requête,
et `framework.trusted_hosts` n'était pas réglé. Mesures faites le 27/11/2026, avant la correction :

| Essai | Résultat avant la correction |
| --- | --- |
| `curl -sk -H 'Host: evil.example' https://localhost/fr/tickets` | `302`, `Location: https://evil.example/fr/login` |
| « Mot de passe oublié » demandé avec `Host: evil.example` (test jetable) | l'e-mail contient un lien `https://evil.example/fr/compte/mot-de-passe/<jeton>` |

**Risque** : un attaquant demande la réinitialisation du compte d'un collègue en envoyant un faux en-tête `Host`.
Le collègue reçoit un vrai e-mail du lycée ; s'il clique, le jeton part chez l'attaquant, qui choisit un nouveau
mot de passe (*password reset poisoning*). Pour un compte administrateur, la double authentification limite le
risque, sans le supprimer pour les autres comptes.

### Correction (branche `fix/trusted-hosts`)

1. **Symfony** : `framework.trusted_hosts` lit la variable `TRUSTED_HOSTS` (`config/packages/framework.yaml`).
   Valeur `^localhost$` dans `.env` (dev et test) ; en production, le nom du serveur interne
   (`^tickettournelle\.lan$`, D-51) dans `.env.local`.
   Un nom inconnu donne une erreur 400 avant tout traitement. Sans réglage, la production n'accepte que
   `localhost` : le site refuse tout au lieu de tout laisser passer.
2. **Nginx** (`deploy/dev/` et modèle `deploy/prod/`) : un serveur par défaut reçoit toute requête dont l'en-tête
   `Host` est inconnu. La redirection HTTP → HTTPS vise `$server_name`, plus l'en-tête reçu.

### Preuve après la correction

**Tests automatiques** (`tests/Controller/HoteDeConfianceTest.php`, 3 tests, 37 assertions). Les trois échouent si
l'on retire `trusted_hosts`, ce qui prouve qu'ils détectent bien le défaut.

- Un nom inconnu (`evil.example`) ou ressemblant (`localhost.evil.example`, `evil-localhost`,
  `localhost-evil.example`, `xlocalhost`) est refusé en 400. La page d'erreur ne reprend pas le faux nom.
- Le vrai nom, en majuscules ou avec `:443`, est accepté.
- Une demande « mot de passe oublié » adressée à `evil.example` est refusée et aucun e-mail ne part.
- Avec un vrai `Host` mais des en-têtes de proxy falsifiés (`X-Forwarded-Host`, `Forwarded`), le lien de l'e-mail
  reste `https://localhost/fr/compte/mot-de-passe/…`.

**Nginx**, mesuré sur une copie d'essai de la configuration (ports 18080 et 18443, certificat jetable) :

| Requête | Développement | Modèle de production |
| --- | --- | --- |
| HTTPS, bon nom | servie (502 dans l'essai, sans PHP) | servie, avec HSTS |
| HTTPS, bon nom TLS mais `Host: evil.example` | `421 Misdirected Request` | `421 Misdirected Request` |
| HTTPS, nom TLS `evil.example` | négociation TLS refusée | négociation TLS refusée |
| HTTP, `Host: evil.example` | connexion coupée sans réponse (444) | connexion coupée sans réponse (444) |
| HTTP, bon nom | `301` vers `https://<nom du serveur>/…` | `301` vers `https://<nom du serveur>/…` |

**Sur le site de développement**, après `sudo deploy/dev/install-web.sh` :

```bash
curl -sk -o /dev/null -w '%{http_code}\n' -H 'Host: evil.example' https://localhost/fr/tickets
```

Résultat attendu : `421` (avant la correction : `302` vers `https://evil.example/fr/login`).

> **Capture** — la commande ci-dessus et sa réponse, sur le site de développement.
>
> *[insérer la capture ici]*
