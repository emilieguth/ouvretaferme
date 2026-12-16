/*
 * Le geste de `util-fold-links` : un clic sur un lien déplie le groupe du formulaire qui porte son nom
 * (`util-fold` de même `data-fold`), y place le curseur et retire le lien, le groupe ne se repliant plus.
 * La ligne part avec son dernier lien visible, par la feuille.
 *
 * Le délégué est posé sur `document` : il vaut pour tout formulaire présent ou à venir, y compris dans un
 * panneau ouvert en ajax, et il n'y a rien à initialiser au réveil.
 */
class MainFold {

	static open(link) {

		link.closest('form').qs('.util-fold[data-fold="'+ link.dataset.fold +'"]', fold => {
			fold.classList.add('util-fold-open');
			fold.qs('textarea, select', field => field.focus());
		});

		link.remove();

	}

}

document.delegateEventListener('click', '.util-fold-links .util-fold-head[data-fold]', function(e) {

	e.preventDefault();

	MainFold.open(this);

});

/*
 * Le geste de `util-fold-row`, un rang de grille de saisie replié sur sa tête sous 768 px
 * (`\main\DesignUi::getFoldRow()`). Un toucher sur la tête ouvre ou ferme le rang, et l'ouvrir referme les rangs
 * restés vides plus bas, puis place le curseur dans son premier champ. Un champ atteint par Tab ou par « Suivant »
 * ouvre son rang, et un rang resté vide que ces touches quittent pour un autre rang se referme. Au toucher, un rang
 * vide au-dessus de celui qu'on touche reste ouvert : le refermer ferait remonter la page sous le doigt.
 *
 * Un rang qui montre un message ne se replie pas : une erreur posée par la chaîne d'erreur du cadriciel
 * (`form-error-wrapper`), ou un élément `data-fold-hold` qui porte un texte. Un envoi refusé rouvre les rangs
 * qui portent une erreur, et la section repliée par son titre (`util-fold`) qui les enveloppe, puis place le curseur
 * dans le premier champ refusé.
 *
 * Le rang ne se replie que si son chevron s'affiche, ce que décide la feuille : au bureau, le script ne fait
 * que placer le curseur dans le premier champ d'un envoi refusé.
 * Les délégués et la lecture d'un envoi refusé sont tous bornés à `.util-fold-row`, pour ne rien coûter aux autres
 * pages qui chargent ce fichier.
 */
class MainFoldEntry {

	// Vrai entre le toucher d'un rang et le champ qui reçoit le curseur : un champ quitté parce qu'on touche un autre
	// rang ne referme pas le sien.
	static pointer = false;

	static isFolding(row) {
		return window.getComputedStyle(row.qs(':scope > .util-fold-head > .util-fold-chevron')).display !== 'none';
	}

	static isEmpty(row) {
		return Array.from(row.querySelectorAll(':scope > .util-fold-content input')).every(field => field.value === '');
	}

	static isHeld(row) {
		return row.querySelector(':scope > .util-fold-content :is(.form-error-wrapper, [data-fold-hold]:not(:empty))') !== null;
	}

	// La section fermée (`util-fold`) qui enveloppe la grille du champ, sous son titre : elle retire ses rangs de
	// l'affichage, et un champ refusé ne s'y montre pas.
	static getSectionClosed(field) {
		return field.closest('.util-fold-row')?.parentElement.closest('.util-fold:not(.util-fold-open, .util-fold-row)') ?? null;
	}

	static toggle(row) {

		if(row.classList.contains('util-fold-open')) {

			if(MainFoldEntry.isHeld(row) === false) {
				row.classList.remove('util-fold-open');
			}

			return;

		}

		const rowsClosing = Array.from(row.parentElement.querySelectorAll(':scope > .util-fold-row.util-fold-open'))
			.filter(rowOpen => (
				(row.compareDocumentPosition(rowOpen) & Node.DOCUMENT_POSITION_FOLLOWING) &&
				MainFoldEntry.isEmpty(rowOpen) &&
				MainFoldEntry.isHeld(rowOpen) === false
			));

		rowsClosing.forEach(rowOpen => rowOpen.classList.remove('util-fold-open'));

		row.classList.add('util-fold-open');
		row.qs(':scope > .util-fold-content input', field => field.focus());

	}

	static leave(row, fieldNext) {

		if(
			fieldNext === null ||
			row.contains(fieldNext) ||
			fieldNext.closest('.util-fold-row') === null
		) {
			return;
		}

		if(MainFoldEntry.isEmpty(row) && MainFoldEntry.isHeld(row) === false) {
			row.classList.remove('util-fold-open');
		}

	}

}

document.delegateEventListener('pointerdown', '.util-fold-row', function() {
	MainFoldEntry.pointer = true;
});

document.delegateEventListener('click', '.util-fold-row > .util-fold-head', function() {

	const row = this.parentElement;

	if(MainFoldEntry.isFolding(row)) {
		MainFoldEntry.toggle(row);
	}

	// Un toucher qui ne donne le curseur à aucun champ, celui qui referme un rang, ne doit pas laisser croire au
	// prochain focusout qu'un autre rang vient d'être touché.
	MainFoldEntry.pointer = false;

});

document.delegateEventListener('focusin', '.util-fold-row > .util-fold-content input', function() {

	const row = this.closest('.util-fold-row');

	MainFoldEntry.pointer = false;

	if(row.classList.contains('util-fold-open') === false && MainFoldEntry.isFolding(row)) {
		row.classList.add('util-fold-open');
	}

});

document.delegateEventListener('focusout', '.util-fold-row.util-fold-open > .util-fold-content input', function(e) {

	const row = this.closest('.util-fold-row');

	if(MainFoldEntry.pointer === false && MainFoldEntry.isFolding(row)) {
		MainFoldEntry.leave(row, e.relatedTarget);
	}

});

// La réponse a posé ses erreurs avant d'émettre : on lit d'abord quels rangs se replient, puis on les ouvre. Seul le
// formulaire envoyé est lu, un autre envoi refusé de la page ne ramène pas le curseur dans ses champs.
document.addEventListener('ajaxAfterFetch', e => {

	if(e.detail.failed === false) {
		return;
	}

	const form = e.detail.trigger?.closest('form') ?? null;

	if(form === null) {
		return;
	}

	const fields = Array.from(form.querySelectorAll('.util-fold-row > .util-fold-content .form-error-wrapper input'));

	if(fields.length === 0) {
		return;
	}

	const rows = [...new Set(fields.map(field => field.closest('.util-fold-row')))]
		.filter(row => row.classList.contains('util-fold-open') === false && MainFoldEntry.isFolding(row));

	const sections = [...new Set(fields.map(field => MainFoldEntry.getSectionClosed(field)))]
		.filter(section => section !== null);

	rows.forEach(row => row.classList.add('util-fold-open'));
	sections.forEach(section => section.classList.add('util-fold-open'));

	fields[0].focus();

});

// Un champ que le navigateur refuse à l'envoi (un prix sous le minimum, au-delà du pas) reçoit son message et le
// curseur, mais pas dans une section fermée, où il n'est plus affiché : l'envoi s'arrêterait sans rien dire. Sa section
// s'ouvre avant que le navigateur le cherche. L'événement ne remonte pas, d'où l'écoute en capture.
document.addEventListener('invalid', e => {

	if(e.target.closest?.('.util-fold-row') === null) {
		return;
	}

	MainFoldEntry.getSectionClosed(e.target)?.classList.add('util-fold-open');

}, true);
