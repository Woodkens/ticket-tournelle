/*
 * Formulaire « Déclarer un incident » (maquette W2). Ce script est un CONFORT d'affichage :
 *  - il montre la priorité suggérée pendant la saisie, à partir de la matrice fournie par le serveur ;
 *  - il ne propose que les équipements de la salle choisie.
 * Il ne décide de rien : la priorité enregistrée est recalculée par le serveur, qui vérifie aussi
 * que l'équipement appartient bien à la salle. Sans JavaScript, le formulaire fonctionne quand même.
 */
const bloc = document.getElementById('bloc-priorite');

if (bloc) {
    const formulaire = document.getElementById('formulaire-ticket');
    const badge = document.getElementById('priorite-suggeree');
    const matrice = JSON.parse(bloc.dataset.matrice);
    const libelles = JSON.parse(badge.dataset.libelles);
    const classes = JSON.parse(badge.dataset.classes);
    const texteVide = badge.textContent;

    const valeurCochee = (nom) => formulaire.querySelector(`input[name="ticket[${nom}]"]:checked`)?.value;

    const afficherPriorite = () => {
        const priorite = matrice[valeurCochee('impact')]?.[valeurCochee('urgence')];

        badge.className = 'badge ' + (priorite ? classes[priorite] : 'text-bg-light border');
        // textContent écrit du texte, jamais du HTML
        badge.textContent = priorite ? libelles[priorite] : texteVide;
    };

    formulaire.querySelectorAll('input[type="radio"]').forEach((bouton) => bouton.addEventListener('change', afficherPriorite));
    afficherPriorite();

    const salle = formulaire.querySelector('select[name="ticket[salle]"]');
    const equipement = formulaire.querySelector('select[name="ticket[equipement]"]');

    const filtrerEquipements = () => {
        equipement.querySelectorAll('option[data-salle]').forEach((option) => {
            const visible = option.dataset.salle === salle.value;
            option.hidden = !visible;
            option.disabled = !visible;
            if (!visible && option.selected) {
                equipement.value = '';
            }
        });
        // Un groupe (une salle) sans option visible est caché lui aussi
        equipement.querySelectorAll('optgroup').forEach((groupe) => {
            groupe.hidden = !groupe.querySelector('option:not([hidden])');
        });
    };

    if (salle && equipement) {
        salle.addEventListener('change', filtrerEquipements);
        filtrerEquipements();
    }
}
