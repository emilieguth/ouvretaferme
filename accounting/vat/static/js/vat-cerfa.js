/**
 * Formulaire CERFA de déclaration de TVA.
 *
 * Aucune formule ici : le calcul est entièrement côté serveur (vat\CerfaLib). Ce fichier ne fait que
 * verrouiller les cases dérivées, envoyer les saisies au serveur et appliquer ce qu'il renvoie.
 *
 * Le verrouillage est cosmétique : même si ce script ne se charge pas, le serveur ignore les cases
 * dérivées reçues et les recalcule.
 */
class VatCerfa {

	static timer = null;
	static delay = 300;

	static init() {

		qsa('.vat-cerfa-form', form => {

			if(form.dataset.cerfaReady === '1') {
				return;
			}

			form.dataset.cerfaReady = '1';

			VatCerfa.lockComputedFields(form);
			VatCerfa.markOverrides(form);

		});

	}

	static getComputedFields(form) {
		return (form.dataset.computed || '').split(',').filter(name => name !== '');
	}

	static isExpert(form) {
		return form.dataset.expert === '1';
	}

	/**
	 * En mode expert, l'utilisateur écrase les cases dérivées : on ne les verrouille pas et on ne
	 * recalcule plus, sans quoi ses valeurs seraient réécrites à chaque frappe.
	 */
	static lockComputedFields(form) {

		const expert = VatCerfa.isExpert(form);

		VatCerfa.getComputedFields(form).forEach(name => {

			const field = form.qs('[name="' + name + '"]');

			if(field === null) {
				return;
			}

			if(expert) {
				field.removeAttribute('readonly');
				field.classList.remove('vat-cerfa-computed');
			} else {
				field.setAttribute('readonly', 'readonly');
				field.classList.add('vat-cerfa-computed');
			}

		});

	}

	/**
	 * Propose la taxe à partir de la base saisie, pour les lignes à taux fixe.
	 *
	 * La CA3 et le 3517-S demandent la taxe réellement due, pas le produit de la base par le taux ; le
	 * 3517-AGR déclare la ligne en base × taux (Ca12a_2025Lib::RATE_TAX_FIELDS), et une taxe facturée
	 * au-delà s'y ajoute à la main. La proposition reste donc une aide à la saisie, et la case
	 * modifiable : arrondis, taux mixte sur une même ligne, régularisation, taxe facturée.
	 *
	 * Une case verrouillée est calculée par le serveur (taxes assimilées) : on n'y touche pas.
	 */
	static suggestTax(input) {

		const form = input.closest('.vat-cerfa-form');
		const rate = parseFloat(input.dataset.rate);

		if(form === null || isNaN(rate)) {
			return;
		}

		const target = form.qs('[name="' + input.name.replace(/-base$/, '') + '"]');

		if(target === null || target.readOnly) {
			return;
		}

		target.value = Math.round(input.value * rate / 100);

	}

	static getCollected(form) {

		if(form.collectedValues === undefined) {
			try {
				form.collectedValues = JSON.parse(form.dataset.collected || '{}');
			} catch(e) {
				form.collectedValues = {};
			}
		}

		return form.collectedValues;

	}

	/**
	 * Signale les cases dont la valeur déclarée s'écarte de la comptabilité.
	 *
	 * Corriger une case pré-remplie est légitime (ventes réalisées hors de l'application,
	 * régularisation), mais l'écart doit rester visible, à l'écran comme à la relecture : la valeur
	 * comptable s'écrit sous la case.
	 */
	static markOverrides(form) {

		const collected = VatCerfa.getCollected(form);
		const precision = parseInt(form.dataset.precision || 0, 10);
		let count = 0;

		Object.keys(collected).forEach(name => {

			const field = form.qs('[name="' + name + '"]');

			if(field === null) {
				return;
			}

			const reference = Math.round(parseFloat(collected[name]) * 100) / 100;
			const declared = Math.round(parseFloat(field.value || 0) * 100) / 100;
			const overridden = (declared !== reference);

			field.classList.toggle('vat-cerfa-overridden', overridden);

			let note = field.nextElementSibling;

			if(note === null || note.classList.contains('vat-cerfa-collected') === false) {
				note = null;
			}

			if(overridden) {

				if(note === null) {
					note = document.createElement('div');
					note.className = 'util-annotation vat-cerfa-collected';
					field.insertAdjacentElement('afterend', note);
				}

				note.textContent = "En comptabilité " + money(reference, precision);
				count++;

			} else if(note !== null) {
				note.remove();
			}

		});

		VatCerfa.showOverrides(form, count);

	}

	static showOverrides(form, count) {

		const notice = form.qs('.vat-cerfa-overrides');

		if(notice === null) {
			return;
		}

		notice.qs('.vat-cerfa-overrides-count').innerHTML = count;
		notice.classList.toggle('hide', count === 0);

	}

	/**
	 * Rétablit toutes les cases sur la valeur issue de la comptabilité.
	 */
	static restoreCollected(node) {

		const form = node.closest('.vat-cerfa-form');

		if(form === null) {
			return;
		}

		const collected = VatCerfa.getCollected(form);

		Object.keys(collected).forEach(name => {

			const field = form.qs('[name="' + name + '"]');

			if(field !== null && field.readOnly === false) {
				field.value = collected[name];
			}

		});

		VatCerfa.markOverrides(form);
		VatCerfa.compute(form);

	}

	/**
	 * Ajoute à une case le montant qu'une carte au-dessus du formulaire propose de déduire (VatUi::getOpeningReport()),
	 * à ce qu'elle déclare déjà, puis la montre. Le montant s'arrondit comme les cases du formulaire.
	 */
	static add(name, amount) {

		const field = qs('.vat-cerfa-form [name="' + name + '"]');

		if(field === null || field.readOnly) {
			return;
		}

		const form = field.closest('.vat-cerfa-form');
		const precision = parseInt(form.dataset.precision || 0, 10);
		const value = parseFloat(field.value.replace(',', '.')) || 0;

		field.value = (value + amount).toFixed(precision);

		VatCerfa.markOverrides(form);
		VatCerfa.compute(form);
		Vat.scrollTo(name);

	}

	static schedule(form) {

		// Période close ou déjà comptabilisée : le formulaire est en consultation
		if(form.dataset.readonly === '1') {
			return;
		}

		if(VatCerfa.isExpert(form)) {
			return;
		}

		if(VatCerfa.timer !== null) {
			clearTimeout(VatCerfa.timer);
		}

		form.classList.add('vat-cerfa-computing');

		VatCerfa.timer = setTimeout(() => VatCerfa.compute(form), VatCerfa.delay);

	}

	static compute(form) {

		VatCerfa.timer = null;

		const url = form.dataset.computeUrl;

		if(!url) {
			return;
		}

		// Sans nœud de contexte, délibérément : le contexte pose un verrou anti-double-envoi, et
		// fetch() le prend de façon synchrone en levant LOCK_FAILED avant même de créer sa promesse
		// — l'exception ne tomberait donc pas dans le catch ci-dessous. Le recalcul part à chaque
		// saisie après 300 ms et recalcule tout le formulaire côté serveur : deux appels se
		// chevauchent vite, et les totaux cesseraient de se mettre à jour. Le contexte désactiverait
		// en outre le bouton d'enregistrement à chaque frappe. Le double envoi du formulaire, lui,
		// est déjà tenu par startWaiter() sur son bouton (framework/util/static/js/form.js).
		new Ajax.Query()
			.method('post')
			.url(url)
			.body(new FormData(form))
			.fetch()
			.then(() => {
				form.classList.remove('vat-cerfa-computing', 'vat-cerfa-stale');
				VatCerfa.markOverrides(form);
			})
			.catch(() => {
				// Les cases dérivées affichées ne reflètent plus les saisies : on le signale plutôt
				// que de laisser croire à un total à jour
				form.classList.remove('vat-cerfa-computing');
				form.classList.add('vat-cerfa-stale');
			});

	}

	static toggleExpert(input) {

		const form = input.closest('.vat-cerfa-form');

		if(form === null) {
			return;
		}

		form.dataset.expert = input.checked ? '1' : '0';

		VatCerfa.lockComputedFields(form);

		if(input.checked === false) {
			VatCerfa.compute(form);
		}

	}

}

document.delegateEventListener('input', '.vat-cerfa-form input[name$="-base"][data-rate]', function() {

	VatCerfa.suggestTax(this);

});

document.delegateEventListener('input', '.vat-cerfa-form input', function() {

	const form = this.closest('.vat-cerfa-form');

	if(form !== null && this.name !== 'expertMode') {
		VatCerfa.markOverrides(form);
		VatCerfa.schedule(form);
	}

});

document.addEventListener('navigation.wakeup', () => VatCerfa.init());
