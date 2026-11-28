/*
 * Point d'entrée JavaScript, chargé par importmap() dans base.html.twig.
 * Bootstrap 5 est servi localement par AssetMapper (aucun CDN, D-17).
 *
 * Aucune feuille de style n'est importée ici (D-50) : AssetMapper remplacerait l'import par un module
 * « data:application/javascript, », que la CSP bloque (script-src 'self' + jeton, D-41). Les deux feuilles de style
 * sont chargées par des balises <link> dans base.html.twig. Le test ImportCssTest le vérifie.
 */
import 'bootstrap';
import './tickets.js';
