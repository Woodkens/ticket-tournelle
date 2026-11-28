# Recette — Défauts trouvés sur la VM de démonstration

Registre des défauts constatés sur le serveur de production installé sur la VM (`docs/installation-vm.md`), à
reporter dans la liste des défauts du R4. Chaque défaut a sa correction, sa preuve automatique et la vérification à
refaire sur la VM.

## VM-01 — Module JavaScript bloqué par la CSP : un fichier CSS importé par `app.js`

| Champ | Valeur |
| --- | --- |
| Date | 28/11/2026 |
| Trouvé par | Woodkens Guervil, console du navigateur sur `https://tickettournelle.lan` (VM, `APP_ENV=prod`) |
| Symptôme | « Loading the script 'data:application/javascript,' violates the following Content Security Policy directive: script-src 'self' 'nonce-…' », initiateur `app-*.js:5` |
| Gravité | **Moyenne**, fonctionnelle : la CSP a joué son rôle, aucune faille de sécurité |
| Statut | **Corrigé** dans `main` (D-50) ; **à vérifier sur la VM** après la mise à jour (étape 12 de `docs/installation-vm.md`) |

**Cause.**
1. `assets/app.js` importait les deux feuilles de style (`import 'bootstrap/dist/css/bootstrap.min.css'` et
   `import './styles/app.css'`).
2. Pour un CSS importé par le JavaScript, la fonction `importmap()` d'AssetMapper écrit une balise
   `<link rel="stylesheet">`. Dans la table d'import, elle associe aussi l'import à un module vide
   `data:application/javascript,`, que le navigateur doit charger.
3. Notre CSP (`script-src 'self'` + jeton, D-41) n'autorise pas `data:` pour les scripts. Elle bloque donc ce
   module, et c'est ce qu'il faut.

Le même module figurait dans la table d'import du poste de développement (le test ci-dessous échouait sur l'ancien
code), mais personne ne l'avait remarqué.

**Conséquence.** D'après le fonctionnement des modules JavaScript, un import qui échoue empêche tout le module de
s'exécuter. Les feuilles de style restaient chargées par la balise `<link>`. En revanche, le JavaScript de
`app.js` ne tournait pas :
- les composants Bootstrap (menu replié sur téléphone, listes déroulantes) ;
- la priorité suggérée et le tri des équipements du formulaire de déclaration (`tickets.js`).

Le formulaire fonctionne sans JavaScript, donc aucune déclaration n'était empêchée.

**Correction (D-50).**
- `app.js` n'importe plus aucune feuille de style.
- Les deux feuilles sont chargées par des balises `<link>` dans `templates/base.html.twig`, avec leur adresse
  versionnée. Celle-ci est donnée par la fonction Twig `ressource()` (`src/Twig/RessourcesExtension.php`), qui
  interroge AssetMapper ; le paquet `symfony/asset` n'est pas installé, et aucune dépendance n'a été ajoutée.
- La CSP n'a pas été élargie : `data:` reste interdit pour les scripts.

**Preuve automatique.** `tests/Securite/ImportCssTest.php` vérifie trois choses :
- aucun module de `assets/` (hors `vendor/`) n'importe de CSS ;
- la page de connexion et le formulaire de déclaration chargent Bootstrap puis nos styles par deux balises `<link>` ;
- la table d'import ne contient pas le module vide, et `script-src` n'autorise jamais `data:`.

Sur l'ancien code, deux de ces trois tests échouent.

```bash
php bin/phpunit tests/Securite/ImportCssTest.php --testdox
```

**Vérification sur la VM**, après la mise à jour (étape 12 de `docs/installation-vm.md`, avec `importmap:install`
puis `asset-map:compile`) :

| N° | Action | Résultat attendu | Obtenu |
| --- | --- | --- | --- |
| 1 | Ouvrir `https://tickettournelle.lan/fr/login`, outils du navigateur (F12), onglet Console, recharger. | Aucune violation de CSP. | ☐ |
| 2 | Onglet Réseau, filtre CSS. | `bootstrap.min-….css` et `app-….css` chargés depuis `/assets/`, réponse 200. | ☐ |
| 3 | Se connecter, ouvrir « Déclarer un incident », choisir une catégorie et l'impact. | La priorité suggérée s'affiche pendant la saisie. | ☐ |
| 4 | Réduire la fenêtre à la largeur d'un téléphone. | Le bouton du menu ouvre et ferme le menu. | ☐ |

> **Capture** — la console sans violation, après la mise à jour.
>
> *[insérer la capture ici]*
