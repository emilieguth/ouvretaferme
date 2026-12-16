class VarietyRating {

	/**
	 * La note globale donnée depuis une ligne repliée : elle s'écrit sans bouton
	 * d'enregistrement. Au pointeur, elle ouvre le tiroir, où elle est déjà posée ;
	 * au clavier, elle s'écrit seule et le focus reste sur les étoiles. Le radio
	 * coché suffit à l'afficher, la réponse ne rend que le tiroir.
	 *
	 * Une ligne n'a qu'une requête en vol, note ou tiroir : deux tiroirs lus de part
	 * et d'autre d'une écriture arriveraient dans n'importe quel ordre, et le dernier
	 * arrivé pourrait porter la note remplacée, qu'un enregistrement réécrirait. Une
	 * flèche suit l'autre plus vite que le serveur ne répond : la note donnée pendant
	 * une requête attend sa fin, et seule la dernière part.
	 */
	static rateOverall(line, value, withDrawer) {

		if(this.isBusy(line)) {

			// L'envoi en cours porte déjà cette note : un double clic ne la renvoie pas.
			if(value === line.dataset.ratingSending) {
				delete line.dataset.ratingNext;
			} else {
				line.dataset.ratingNext = value;
			}

			if(withDrawer && this.isDrawerComing(line) === false) {
				line.dataset.drawerNext = '1';
			}

			return;

		}

		const body = new FormData();

		body.set('structure', line.dataset.structure);
		body.set('id', line.dataset.variety);
		body.set('ratingOverall', value);

		if(withDrawer) {
			body.set('withDrawer', '1');
			this.closeDrawers();
		}

		line.dataset.ratingSending = value;
		line.dataset.ratingSendingDrawer = withDrawer ? '1' : '';

		new Ajax.Query(line)
			.url('/plant/varietyRating:doRateOverall')
			.body(body)
			.fetch()
			.finally(() => {

				delete line.dataset.ratingSending;
				delete line.dataset.ratingSendingDrawer;

				this.sendNext(line);

			});

	}

	/**
	 * Le détail d'une variété. Un seul tiroir ouvert à la fois : deux formulaires
	 * ouverts sur la même liste laisseraient croire qu'on peut les enregistrer
	 * ensemble, alors que chacun écrit sa variété.
	 */
	static toggle(line) {

		if(this.getDrawer(line) !== null) {
			this.closeDrawers();
			return;
		}

		if(this.isBusy(line)) {

			if(this.isDrawerComing(line) === false) {
				line.dataset.drawerNext = '1';
			}

			return;

		}

		this.closeDrawers();

		line.dataset.drawerLoading = '1';

		// Lecture, donc GET : Ajax.Query poste par défaut, et l'action est déclarée
		// en lecture. Les paramètres passent alors par l'URL, jamais par un body.
		new Ajax.Query(line)
			.method('GET')
			.url('/plant/varietyRating:drawer?structure=' + line.dataset.structure + '&id=' + line.dataset.variety)
			.fetch()
			.finally(() => {

				delete line.dataset.drawerLoading;

				this.sendNext(line);

			});

	}

	/**
	 * Ce qui a attendu la fin de la requête de la ligne. La note qui part redemande
	 * le tiroir dès qu'il est à l'écran, pour qu'il ne garde pas la note remplacée.
	 */
	static sendNext(line) {

		const drawerNext = (line.dataset.drawerNext === '1');

		delete line.dataset.drawerNext;

		if(line.dataset.ratingNext !== undefined) {

			const value = line.dataset.ratingNext;

			delete line.dataset.ratingNext;

			this.rateOverall(line, value, drawerNext || this.getDrawer(line) !== null);

		} else if(drawerNext) {
			this.toggle(line);
		}

	}

	static isBusy(line) {
		return (line.dataset.ratingSending !== undefined || line.dataset.drawerLoading !== undefined);
	}

	static isDrawerComing(line) {
		return (line.dataset.ratingSendingDrawer === '1' || line.dataset.drawerLoading !== undefined);
	}

	static getDrawer(line) {
		return document.qs('#variety-drawer-' + line.dataset.variety);
	}

	static closeDrawers() {

		document.qsa('.variety-drawer', node => node.remove());

	}

	/**
	 * Les variétés au-delà des premières sont déjà dans la page : les montrer ne
	 * demande rien au serveur.
	 */
	static more(link) {

		link.firstParent('.variety-plant').classList.add('is-expanded');

	}

	/**
	 * Après la clôture d'une série, sans accord au partage : la liste et son bouton ne s'ouvrent qu'avec
	 * l'interrupteur, que l'enregistrement poste avec les notes.
	 */
	static consent(input) {

		const enabled = (input.value === '1');

		qs('#variety-rate').disabled = (enabled === false);
		qs('#variety-rate-submit').disabled = (enabled === false);

	}

	/**
	 * Après la clôture d'une série, les étoiles posées sur une variété ouvrent ses critères sous sa ligne, qui partent
	 * alors avec les notes. Les autres variétés restent fermées.
	 */
	static openCriteria(line) {

		const fieldset = qs('#variety-rate-criteria-' + line.dataset.variety);

		if(fieldset !== null) {
			fieldset.disabled = false;
		}

	}

	/**
	 * Changer d'espèce, c'est repartir sur une autre liste : l'URL ne garde que
	 * l'espèce, et le tiroir ouvert n'a plus de ligne où revenir.
	 */
	static changePlant(select) {

		new Ajax.Navigation()
			.url(select.dataset.url + (select.value ? '?plant=' + select.value : ''))
			.fetch();

	}

}

/**
 * Le radio de la ligne s'écrit nommé par sa variété, une ligne n'en portant qu'un
 * groupe : la valeur seule part, sous le nom de la propriété.
 *
 * Sur click et non change, qu'un radio déjà coché ne déclenche pas : l'étoile de
 * la note en place ouvre alors le tiroir comme les autres. Le libellé cliqué et la
 * flèche du clavier passent aussi par le click du radio, celui de la flèche avec
 * un detail à 0 : on y passe d'une note à l'autre, et un tiroir ouvert à chaque pas
 * prendrait la place des étoiles, le focus avec.
 *
 * Bornée à la liste de Variétés préférées, comme l'ouverture du tiroir : le panneau
 * qui suit la clôture d'une série reprend ses lignes, et n'écrit qu'à son envoi.
 */
document.delegateEventListener('click', '#variety-rating .variety-line-stars input', function(e) {

	VarietyRating.rateOverall(this.firstParent('.variety-line'), this.value, e.detail > 0);

});

document.delegateEventListener('click', '#variety-rate .variety-line-stars input', function() {

	VarietyRating.openCriteria(this.firstParent('.variety-line'));

});

/**
 * La ligne entière ouvre son tiroir : viser un chevron de dix-sept pixels n'est
 * pas un geste, surtout au doigt.
 *
 * Sauf sur ce qui agit déjà : les étoiles notent, la croix ferme. closest() et non
 * firstParent(), qui part du parent et laisserait passer un clic tombé pile sur le
 * contrôle lui-même.
 */
document.delegateEventListener('click', '#variety-rating .variety-line', function(e) {

	if(e.target.closest('[data-action], .variety-line-stars') !== null) {
		return;
	}

	VarietyRating.toggle(this);

});

document.delegateEventListener('click', '[data-action="variety-rating-close"]', function(e) {

	e.preventDefault();

	VarietyRating.closeDrawers();

});

document.delegateEventListener('click', '[data-action="variety-rating-more"]', function(e) {

	e.preventDefault();

	VarietyRating.more(this);

});
