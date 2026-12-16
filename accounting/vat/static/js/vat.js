
class Vat {

	static toggleJournalFilter(checked) {
		if(checked) {
			qs('#vat-journal').classList.add('vat-journal-filter');
		} else {
			qs('#vat-journal').classList.remove('vat-journal-filter');
		}
	}

	/**
	 * Amène l'utilisateur sur une case du formulaire et la met en évidence.
	 *
	 * La case est désignée par son code de télédéclaration (4220, 4253…), c'est-à-dire le `name` de
	 * son champ : c'est le seul repère que tous les formulaires partagent, quel que soit le CERFA
	 * rendu. Une case absente du formulaire courant ne fait rien plutôt que de lever une exception —
	 * qui avorterait toute la boucle d'événements de la page.
	 */
	static scrollTo(field) {

		const input = qs('.vat-cerfa-form [name="'+ field +'"]');

		if(input === null) {
			return;
		}

		const { top: mainTop } = qs('main').getBoundingClientRect();
		const { top: inputTop } = input.getBoundingClientRect();

		window.scrollTo({top: inputTop - mainTop - 200, behavior: 'smooth'});

		const row = input.closest('tr');

		if(row === null) {
			return;
		}

		qsa('tr', node => node.classList.remove('row-highlight'));
		row.classList.add('row-highlight');

		setTimeout(() => row.classList.remove('row-highlight'), 2500);

	}
}
