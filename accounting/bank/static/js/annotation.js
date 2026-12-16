/**
 * Les annotations de la liste des opérations bancaires et de la page d'une opération : dans la liste,
 * l'entrée de la roue qui les affiche ou les masque, retenue par le navigateur (décision du 2026-09-26) ;
 * partout, « Lire la suite » sous un texte coupé à trois lignes, et un seul champ d'écriture ouvert à la fois.
 *
 * L'entrée donne aussi sa valeur de départ à la bascule « Inclure les annotations » du relevé bancaire.
 *
 * L'état se pose par `onrender`. En navigation ajax, il s'exécute à l'insertion du nœud, avant la
 * première peinture, là où `navigation.wakeup` passerait après et ferait clignoter les annotations
 * chez qui les a masquées. Au chargement complet, il ne tourne qu'à la fin de l'analyse du document
 * (`lime.js`), et rien ne garantit qu'aucune peinture ne l'a précédé.
 */
class BankAnnotation {

	// Nommée comme celle des onglets (`lime.js`, `Lime.Tab`).
	static storageKey = 'bank-annotations-hidden';

	static clampScheduled = false;

	static isHidden() {

		// Une navigation privée ou des données de site bloquées font lever l'accès : les annotations
		// restent alors affichées, ce qui est l'état par défaut.
		try {
			return localStorage.getItem(this.storageKey) === '1';
		} catch(e) {
			return false;
		}

	}

	static store(hidden) {

		try {
			if(hidden) {
				localStorage.setItem(this.storageKey, '1');
			} else {
				localStorage.removeItem(this.storageKey);
			}
		} catch(e) {
		}

	}

	static restoreList(list) {
		list.classList.toggle('bank-annotations-hidden', this.isHidden());
	}

	static restoreToggle(target) {
		this.setToggle(target, this.isHidden());
	}

	static setToggle(link, hidden) {
		link.textContent = hidden ? link.dataset.textShow : link.dataset.textHide;
	}

	/**
	 * Le relevé imprime par défaut ce que l'écran montre (planche 5) : la bascule « Inclure les
	 * annotations » du panneau s'ouvre sur Non quand la liste les masque.
	 */
	static restoreSwitch(group) {

		const field = group.qs('.field-switch');

		if(this.isHidden() && field.classList.contains('field-switch-on')) {
			SwitchField.change(field);
		}

	}

	/**
	 * L'état courant se lit dans la liste et non dans le stockage : un stockage bloqué rend toujours
	 * « affichées », et l'entrée ne saurait plus les réafficher.
	 */
	static toggle() {

		const hidden = (document.querySelector('.bank-cashflow-list').classList.contains('bank-annotations-hidden') === false);

		this.store(hidden);

		qs('.bank-cashflow-list', list => list.classList.toggle('bank-annotations-hidden', hidden));
		qs('.bank-annotations-toggle', link => this.setToggle(link, hidden));

		// Un bloc masqué mesure zéro : la coupe n'a pas pu être jugée tant qu'il l'était.
		if(hidden === false) {
			this.clamp();
		}

	}

	/**
	 * Chaque bloc inséré le demande par son `onrender`, mais une seule passe tourne pour tous : elle
	 * lit toutes les hauteurs, puis écrit tous les liens. Mesurer et écrire dans la même boucle
	 * forcerait un recalcul de la page à chaque ligne.
	 *
	 * Un texte que la coupe ne retient pas repasse en ligne, pour que « modifiée le … » le suive. La
	 * coupe ne se mesure que dans sa boîte : la passe la rend d'abord à tous les blocs, ce qui coûte un
	 * seul recalcul, puis mesure. Un bloc masqué mesure zéro et passe donc en ligne, jusqu'à la passe
	 * que relance l'entrée qui les affiche de nouveau.
	 */
	static clamp() {

		if(this.clampScheduled) {
			return;
		}

		this.clampScheduled = true;

		queueMicrotask(() => {

			this.clampScheduled = false;

			const blocks = Array.from(document.querySelectorAll(':is(.bank-cashflow-list, .bank-cashflow-annotations) .bank-annotation-row .util-text-clamp'));

			blocks.forEach(block => block.classList.remove('bank-annotation-uncut'));

			const cut = blocks.map(block => block.scrollHeight > block.clientHeight);

			blocks.forEach((block, index) => {
				block.classList.toggle('bank-annotation-uncut', cut[index] === false);
				block.parentElement.querySelector('.bank-annotation-more').classList.toggle('hide', cut[index] === false);
			});

		});

	}

	/**
	 * Le champ que le crayon ou « Annoter » viennent d'ouvrir referme celui d'une autre ligne, comme son
	 * « Annuler », sans rien enregistrer (planche 4, « Ce qui suit, sans écran »). L'appel vient de leur
	 * réponse (`annotation.v.php`) et non d'un `onclick` sur le lien : le délégué `[data-ajax]` arrête
	 * la propagation en capture (`ajax.js`), un gestionnaire posé sur le lien ne s'exécute jamais. Sur
	 * la ligne même, rien à fermer : la réponse a remplacé le bloc entier, champ compris.
	 */
	static closeOthers(cashflowId) {

		qsa(':is(.bank-cashflow-list, .bank-cashflow-annotations) .bank-annotation-row:not(#bank-annotation-cashflow-' + cashflowId + ') .bank-annotation-cancel', link => link.click());

	}

	/**
	 * « Lire la suite » rend le texte entier sur place. Le bloc quitte la coupe pour de bon : sans
	 * `util-text-clamp`, la passe suivante ne le mesure plus et ne peut donc pas le recouper.
	 */
	static expand(link) {

		const block = link.previousElementSibling;

		block.classList.remove('util-text-clamp');
		block.classList.add('bank-annotation-uncut');
		link.classList.add('hide');

	}

}

/**
 * Le panneau du relevé bancaire (planche 5) : un raccourci remplit les deux dates, et le formulaire,
 * qui télécharge par cette classe (`data-ajax-class`), ferme le panneau une fois le fichier reçu. Le
 * téléchargement du cadriciel ne ferme rien seul ; un refus répond par ses instructions, qu'`Ajax.Query.fetch()`
 * résout en JSON et non en `Blob`, et le panneau reste ouvert pour les montrer.
 */
class BankStatement extends Ajax.Query {

	static fill(button) {

		const form = button.firstParent('form');

		form.qs('[name="periodStart"]').value = button.dataset.periodStart;
		form.qs('[name="periodEnd"]').value = button.dataset.periodEnd;

	}

	fetch() {

		return super.fetch().then(result => {

			if(result instanceof Blob) {
				Lime.Panel.close(this.context.firstParent('.panel'));
			}

			return result;

		});

	}

}
