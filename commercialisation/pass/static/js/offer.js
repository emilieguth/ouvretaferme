/**
 * Les champs d'une offre, dans « Nouvel abonnement » (`PassOfferTunnel`) et dans le panneau « Modifier l'abonnement »
 * (`OfferUi::update()`). La forme choisie montre ses champs, « Personnaliser » dessine la grille des dates de la période,
 * et le prix suit la valeur du contenu à la création seulement, tant qu'on n'en a pas écrit un autre.
 */
class PassOfferForm {

	static render(form, priceFollows) {

		const type = form.qs('input[name="type"]:checked');

		// Livraisons figées du panneau : seul le contenu se calcule
		if(form.qs('select[name="frequency"]') !== null) {

			const count = (type?.value === 'count');
			const custom = (form.qs('select[name="frequency"]').value === '');

			form.qs('.pass-tunnel-dates').classList.toggle('hide', count);
			form.qs('.pass-tunnel-weekday').classList.toggle('hide', custom);
			form.qs('.pass-tunnel-starts').classList.toggle('hide', custom);
			form.qs('.pass-tunnel-custom').classList.toggle('hide', count || custom === false);

			if(count === false && custom) {
				this.renderDates(form);
			}

		}

		// La recharge de la cagnotte ne vaut que pour une offre réglée par elle, et n'existe pas quand le mode est figé
		const wallet = form.qs('[data-wrapper="walletOnline"]');

		if(wallet !== null) {
			wallet.classList.toggle('hide', form.qs('input[name="paymentMode"]:checked')?.value !== 'wallet');
		}

		this.renderProducts(form, priceFollows);

	}

	// Le nombre de livraisons saisi, ou celui de l'offre quand il est figé
	static getDeliveries(form) {

		const input = form.qs('input[name="deliveries"]');

		return parseInt(input === null ? form.dataset.deliveries : input.value) || 0;

	}

	static renderDates(form) {

		const grid = form.qs('.pass-tunnel-dates-grid');

		const start = form.qs('input[name="periodStart"]').value;
		const end = form.qs('input[name="periodEnd"]').value;
		const weekdays = Array.from(form.qsa('input[name="periodWeekdays[]"]:checked')).map(node => parseInt(node.value));

		// La grille ne se redessine que sur un changement de période ou de jours : une date cochée émet aussi `input`,
		// que le délégué de `MainOnboarding` rend, et la redessiner ferait perdre le focus de la case
		const period = start +'|'+ end +'|'+ weekdays.join(',');

		if(grid.dataset.period === period) {
			this.renderDatesCount(form);
			return;
		}

		// La première fois, les dates de l'offre que le panneau « Modifier » ouvre
		const checked = (grid.dataset.period === undefined) ?
			JSON.parse(grid.dataset.checked || '[]') :
			Array.from(grid.qsa('input:checked')).map(node => node.value);

		grid.dataset.period = period;

		const months = {};

		if(start && end && start <= end) {

			for(let day = new Date(start + 'T12:00:00Z'), limit = 0; day.toISOString().slice(0, 10) <= end && limit < 366; day.setUTCDate(day.getUTCDate() + 1), limit++) {

				const weekday = (day.getUTCDay() + 6) % 7 + 1;

				if(weekdays.includes(weekday)) {
					const date = day.toISOString().slice(0, 10);
					(months[date.slice(0, 7)] ??= []).push(date);
				}

			}

		}

		const formatMonth = new Intl.DateTimeFormat(document.documentElement.lang || 'fr', {month: 'long', year: 'numeric', timeZone: 'UTC'});
		const formatDay = new Intl.DateTimeFormat(document.documentElement.lang || 'fr', {weekday: 'short', day: 'numeric', timeZone: 'UTC'});

		let html = '';

		Object.keys(months).forEach(month => {

			html += '<div class="util-dates-month"><div class="util-label mb-1">'+ formatMonth.format(new Date(month + '-01T12:00:00Z')) +'</div><div class="util-dates-grid">';

			months[month].forEach(date => {
				html += '<label class="util-date field-checkbox"><input name="dates[]" value="'+ date +'" type="checkbox"'+ (checked.includes(date) ? ' checked="checked"' : '') +'><b>'+ formatDay.format(new Date(date + 'T12:00:00Z')) +'</b></label>';
			});

			html += '</div></div>';

		});

		grid.innerHTML = html;

		this.renderDatesCount(form);

	}

	static renderDatesCount(form) {

		const title = form.qs('.pass-tunnel-dates-count');

		const chosen = form.qsa('.pass-tunnel-dates-grid input:checked').length;
		const total = this.getDeliveries(form);

		title.textContent = (chosen > 1 ? title.dataset.formatMany : title.dataset.formatOne)
			.replace('{value}', chosen)
			.replace('{total}', total);

	}

	static renderProducts(form, priceFollows) {

		let value = 0;

		form.qsa('.pass-tunnel-products input[name="products[]"]', checkbox => {

			const number = form.qs('input[name="number['+ checkbox.value +']"]');

			number.disabled = (checkbox.checked === false);

			if(checkbox.checked && number.value === '') {
				number.value = 1;
			}

			if(checkbox.checked) {
				value += (parseFloat(number.dataset.price) || 0) * (parseFloat(number.value) || 0);
			}

		});

		const deliveries = this.getDeliveries(form);
		const total = Math.round(value * deliveries * 100) / 100;

		const info = form.qs('.pass-tunnel-value');

		if(info === null) {
			return;
		}

		const money = visibleThousands(new Intl.NumberFormat(document.documentElement.lang || 'fr', {style: 'currency', currency: 'EUR'}).format(total));

		info.textContent = (value > 0) ? info.dataset.format.replace('{value}', money).replace('{deliveries}', deliveries) : '';

		const price = form.qs('input[name="price"]');

		// Le délégué de `MainOnboarding` rend à chaque frappe, y compris dans le prix qu'on écrit.
		if(priceFollows && document.activeElement !== price) {
			price.value = (value > 0) ? total.toFixed(2) : '';
		}

	}

}

/**
 * « Nouvel abonnement » en deux marches (`OfferUi::create()`), sur les champs de `PassOfferForm`.
 */
class PassOfferTunnel extends MainOnboarding {

	static priceTyped = false;

	static init() {

		this.priceTyped = false;

		this.render();

	}

	static renderPreview() {
		this.render();
	}

	static render() {
		PassOfferForm.render(this.form, this.priceTyped === false);
	}

	// « Continuer » s'arrête sur un champ invalide de la marche, qui dit ce qui ne va pas. Un champ que le type
	// d'abonnement cache ne peut rien dire, et ne retient pas la marche.
	static next() {

		const field = Array.from(this.root.qsa('.onboarding-step.is-current :is(input, select, textarea):invalid'))
			.find(field => field.offsetParent !== null);

		if(field) {
			field.reportValidity();
			return;
		}

		super.next();

	}

}

document.delegateEventListener('change', '.pass-tunnel form :is(input, select)', function(e) {

	const onboarding = MainOnboarding.of(this);

	if(onboarding === null) {
		return;
	}

	onboarding.render();

});

document.delegateEventListener('change', 'form.pass-offer-update :is(input, select)', function(e) {
	PassOfferForm.render(this.firstParent('form'), false);
});

document.delegateEventListener('input', 'form.pass-offer-update .pass-tunnel-products input', function(e) {
	PassOfferForm.render(this.firstParent('form'), false);
});

document.delegateEventListener('input', '.pass-tunnel input[name="price"]', function(e) {

	const onboarding = MainOnboarding.of(this);

	if(onboarding !== null) {
		onboarding.priceTyped = (this.value !== '');
	}

});

// Un produit choisi par la recherche du contenu prend un rang coché, que le serveur rend (`offer:addProduct`). Un produit
// déjà ajouté n'en reçoit pas un second : son rang se recoche.
document.delegateEventListener('autocompleteSelect', '#pass-tunnel-product', function(e) {

	e.detail.input.value = '';

	if(e.detail.value === '') {
		return;
	}

	const form = this.firstParent('form');
	const product = parseInt(e.detail.value);
	const row = form.qs('.pass-tunnel-product[data-product="'+ product +'"]');

	if(row !== null) {
		const checkbox = row.qs('input[name="products[]"]');
		checkbox.checked = true;
		checkbox.dispatchEvent(new Event('change', {bubbles: true}));
		return;
	}

	const body = {
		structure: form.qs('[name="structure"]').value,
		product: product
	};

	// Le panneau « Modifier l'abonnement » poste l'offre, qui garde la route comme son enregistrement
	const offer = form.qs('[name="id"]');

	if(offer !== null) {
		body.id = offer.value;
	}

	new Ajax.Query(form)
		.url('/pass/offer:addProduct')
		.body(body)
		.fetch()
		.then(() => {

			const onboarding = MainOnboarding.of(form);

			if(onboarding === null) {
				PassOfferForm.render(form, false);
			} else {
				onboarding.render();
			}

		});

});
