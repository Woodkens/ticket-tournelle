# Rendus · Ticket'Tournelle

Les rendus du tableau de suivi du prof, en PDF. Ce sont des copies des documents en ligne, faites le 28/11/2026 ; le R4
et le plan de recette et PV ont été remplacés le 29/11/2026, après les correctifs D-52 à D-54.
Vérification sans secret :
- le 28/11/2026, sur tous les fichiers : gitleaks sur les PDF et sur leur texte extrait, recherche des valeurs de
  `.env.local` et des clés, revue des 20 images (le QR code et la clé TOTP sont masqués dans le R4) ;
- le 29/11/2026, sur le R3, le R4 et le plan de recette et PV : gitleaks sur les PDF, sur leur texte extrait et sur
  leurs flux décompressés, recherche des motifs de clés et de mots de passe, revue des 13 nouvelles images du R4 (ses
  16 autres images sont celles du 28/11).

| Rendu | Fichier | Séance |
| --- | --- | --- |
| Cahier des charges V1.2 | [`cahier-des-charges-V1.2.pdf`](cahier-des-charges-V1.2.pdf) | S3 ⚠ |
| R1 — Volet sécurité (trame signée) | [`R1-volet-securite.pdf`](R1-volet-securite.pdf) | S3 ⚠ |
| R2 — Fiche exigences non fonctionnelles | [`R2-fiche-exigences-non-fonctionnelles.pdf`](R2-fiche-exigences-non-fonctionnelles.pdf) | S4 ⚠ |
| R3 — Journal de décisions cyber : PDF du 29/11/2026, généré depuis [`../R3-journal-decisions-cyber.md`](../R3-journal-decisions-cyber.md) (la source, D-01 à D-54) ; à régénérer quand le journal sera clos, en fin de S9 | [`R3-journal-decisions-cyber.pdf`](R3-journal-decisions-cyber.pdf) | S9 ⚠ |
| R4 — Rapport de recette sécurité | [`R4-rapport-recette-securite.pdf`](R4-rapport-recette-securite.pdf) | S9 ⚠ |
| Vidéo de présentation du 29/11/2026, preuve visuelle de P12 dans le R4 : page 403 en français et pluriels ; ses 20 écrans relus sans secret le 29/11/2026 (mot de passe masqué sur l'écran de connexion) | [`Ticket-Tournelle-presentation.mp4`](Ticket-Tournelle-presentation.mp4) | S9 |
| R5 — Note de sécurité résiduelle | [`R5-note-securite-residuelle.pdf`](R5-note-securite-residuelle.pdf) | S10 ⚠ |
| Plan de recette et PV de recette fonctionnelle : PV rempli, décision et signature du MOA à venir | [`plan-de-recette-et-PV.pdf`](plan-de-recette-et-PV.pdf) | S8 et S9 ⚠ |
| Documentation utilisateur (C8) — présentation commune, avec l'adresse du portail | [`doc-utilisateur-1-presentation.pdf`](doc-utilisateur-1-presentation.pdf) | S10 ⚠ |
| Documentation utilisateur (C8) — version professeur | [`doc-utilisateur-2-professeur.pdf`](doc-utilisateur-2-professeur.pdf) | S10 ⚠ |
| Documentation utilisateur (C8) — version personnel et direction | [`doc-utilisateur-3-personnel.pdf`](doc-utilisateur-3-personnel.pdf) | S10 ⚠ |
| Documentation utilisateur (C8) — version référents numériques et administrateurs | [`doc-utilisateur-4-administrateur.pdf`](doc-utilisateur-4-administrateur.pdf) | S10 ⚠ |

Pilotage du projet (C6) : tableau Trello partagé avec le MOA,
<https://trello.com/b/Y3uJLvMz/tickettournelle-ap-bts-sio-2-2026-2027>.

⚠ = livrable bloquant du tableau de suivi. Les autres preuves sont dans `docs/recette/` : test IDOR (S7), rapport de
test de restauration (S8) et défauts trouvés sur la VM.
