class Forecast {

	// L'unité cochée dans l'ajout d'une ligne : chaque unité écrite dans ses blocs, puis la ligne qui dit ce qui sera
	// enregistré, qui la reprend (`ForecastUi::getPlantCard()`)
	static changeUnit(target, change) {

		const form = target.firstParent('form');

		form.ref(change, (node) => node.innerHTML = form.dataset[target.value]);

		form.qs('.forecast-channels', (channels) => {
			channels.dataset.unit = form.dataset[target.value];
			PlantForecastPanel.refresh(channels);
		});

	}

}

/*
 * Le panneau d'une ligne et l'ajout d'une ligne (`ForecastUi::getPlantCard()`) : le total, la barre et les volumes de
 * chaque canal se tiennent. Seuls le total et la barre sont postés, en pour cent entier ; un volume saisi les recalcule,
 * et la ligne sous la barre dit ce qui sera enregistré quand les volumes ne tombent pas sur un pour cent entier.
 */
class PlantForecastPanel {

	static change(channels, target) {

		const total = channels.qs('[data-total]');
		const range = channels.qs('.util-share-range-track > input[type="range"]');
		const volumes = {
			private: channels.qs('[data-channel="private"]'),
			pro: channels.qs('[data-channel="pro"]')
		};

		if(target === total || target === range) {

			const quantity = this.read(total);

			if(quantity === null) {
				volumes.private.value = '';
				volumes.pro.value = '';
			} else {
				const privateVolume = Math.round(quantity * parseInt(range.value) / 100);
				volumes.private.value = privateVolume;
				volumes.pro.value = quantity - privateVolume;
			}

		} else if(target.dataset.channel !== undefined) {

			const privateVolume = this.read(volumes.private);
			const proVolume = this.read(volumes.pro);

			if(privateVolume === null && proVolume === null) {
				total.value = '';
			} else {

				const quantity = (privateVolume ?? 0) + (proVolume ?? 0);

				total.value = quantity;

				if(quantity > 0) {
					MainShareRange.set(range, Math.round((privateVolume ?? 0) / quantity * 100));
				}

			}

		}

		this.refresh(channels);

	}

	static refresh(channels) {

		// Sous Firefox, sans field-sizing, un champ sans cadre prend la largeur de sa valeur par size (component.css)
		channels.qsa('input.util-inplace-field-fit').forEach(input => input.size = Math.max(1, input.value.length));

		const unit = channels.dataset.unit;
		const quantity = this.read(channels.qs('[data-total]')) ?? 0;
		const read = {
			private: this.read(channels.qs('[data-price="private"]')),
			pro: this.read(channels.qs('[data-price="pro"]'))
		};
		const prices = {
			private: read.private ?? 0,
			pro: read.pro ?? 0
		};

		// Un seul canal a un prix : il prend tout le volume, la répartition enregistrée reste telle quelle mais ne
		// compte pas, et sa barre se retire (`Forecast::getSalesPart()`)
		const single = (read.private === null) !== (read.pro === null);

		channels.qs('.forecast-volume-sides').classList.toggle('hide', single);
		channels.qs('.forecast-volume-range').classList.toggle('hide', single);

		const part = single ?
			(read.private === null ? 0 : 100) :
			parseInt(channels.qs('.util-share-range-track > input[type="range"]').value);
		const volumes = {
			private: this.read(channels.qs('[data-channel="private"]')) ?? 0,
			pro: this.read(channels.qs('[data-channel="pro"]')) ?? 0
		};

		// Les ventes de chaque canal sur la part en pour cent, comme le serveur les calcule (`Forecast::getSales()`) :
		// la somme des deux est celle que le tableau affichera, hors taxes chez une structure redevable de la TVA, où le
		// prix aux particuliers est saisi toutes taxes comprises
		const taxes = channels.dataset.taxes;
		const sales = {
			private: quantity * part / 100 * prices.private / (1 + parseFloat(channels.dataset.vatRate) / 100),
			pro: quantity * (100 - part) / 100 * prices.pro
		};

		for(const channel of ['private', 'pro']) {
			this.setSales(channels.qs('[data-sales="'+ channel +'"]'), sales[channel], taxes);
		}

		// Ce qui sera enregistré : le total et la part entière, d'où les volumes relus comme le serveur les relira
		const savedPrivate = Math.round(quantity * part / 100);
		const savedPro = quantity - savedPrivate;
		const sum = sales.private + sales.pro;

		this.setSales(channels.qs('[data-sum]'), sum, taxes);

		const round = channels.qs('.forecast-channels-round');

		round.textContent = (single === false && quantity > 0 && savedPrivate !== volumes.private) ?
			channels.dataset.round
				.replace('{private}', this.number(savedPrivate) +'\u00a0'+ unit)
				.replace('{pro}', this.number(savedPro) +'\u00a0'+ unit)
				.replace('{sales}', this.money(sum) + ((taxes === '') ? '' : ' '+ taxes)) :
			'';

	}

	// Le montant suivi de sa base (ForecastUi::getPanelSales()), ou le tiret grisé que ForecastUi::getNone() écrit quand
	// rien ne se calcule encore
	static setSales(target, value, taxes) {

		if(value > 0) {
			target.textContent = this.money(value);
			if(taxes !== '') {
				const annotation = document.createElement('span');
				annotation.className = 'util-annotation';
				annotation.textContent = taxes;
				target.append(' ', annotation);
			}
		} else {
			target.innerHTML = '<span class="util-none">—</span>';
		}

	}

	// Avec le séparateur des milliers, comme \util\TextUi::number() et money() écrivent les mêmes chiffres dans le tableau
	static number(value) {
		return visibleThousands(new Intl.NumberFormat(document.documentElement.lang || 'fr', {maximumFractionDigits: 0}).format(value));
	}

	static money(value) {
		return visibleThousands(new Intl.NumberFormat(document.documentElement.lang || 'fr', {style: 'currency', currency: 'EUR', maximumFractionDigits: 0}).format(value));
	}

	static read(input) {

		if(input.value === '') {
			return null;
		}

		// Comme \Filter::normalize() côté serveur : l'espace des milliers retiré, la virgule des décimales en point
		const value = parseFloat(input.value.replace(/[\s\u00A0\u202F]/g, '').replace(',', '.'));

		return isNaN(value) ? null : value;

	}

}

/*
 * La barre du volume dans le tableau (`ForecastUi::getVolume()`) : tirée à la souris ou réglée au clavier, elle
 * enregistre sa part au lâcher, une seule écriture par geste, et la réponse rend les lignes de l'espèce et la tête de
 * la page. Au survol et au focus, une bulle donne le volume de chaque canal.
 *
 * Une espèce n'a qu'un envoi en vol, comme une note de `VarietyRating` : deux réponses croisées pourraient rendre
 * l'avant-dernière part. Une part réglée pendant un envoi attend sa fin, et seule la dernière part de chaque prévision. Au clavier, chaque
 * flèche lève un change : l'envoi attend que les flèches s'arrêtent.
 */
class PlantForecastSplit {

	// Par espèce (l'id de ses lignes) : la part en vol, et celles qui attendent, par prévision
	static sending = new Map();
	static next = new Map();
	static timers = new Map();
	static tip = null;

	static get(target) {
		return target.closest?.('.forecast-split[data-id] .util-share-range-compact > input[type="range"]') ?? null;
	}

	static volumes(split, part) {
		const quantity = parseFloat(split.dataset.quantity);
		const privateVolume = Math.round(quantity * part / 100);
		return [quantity, privateVolume, quantity - privateVolume];
	}

	static paint(range) {

		const split = range.closest('.forecast-split');
		const [, privateVolume, proVolume] = this.volumes(split, parseInt(range.value));
		const unit = split.dataset.unit;
		const volumes = split.nextElementSibling;

		if(volumes !== null && volumes.classList.contains('forecast-split-volumes')) {
			volumes.children[0].textContent = PlantForecastPanel.number(privateVolume) +'\u00a0'+ unit;
			volumes.children[1].textContent = PlantForecastPanel.number(proVolume) +'\u00a0'+ unit;
		}

	}

	static showTip(range) {

		if(this.tip === null) {
			document.body.insertAdjacentHTML('beforeend', '<div class="util-tip util-tip-above"></div>');
			this.tip = document.body.lastElementChild;
		}

		const split = range.closest('.forecast-split');
		const part = parseInt(range.value);
		const [quantity, privateVolume, proVolume] = this.volumes(split, part);
		const unit = split.dataset.unit;
		const head = document.querySelector('.forecast-list thead');
		const label = (channel) => head?.qs('.forecast-parts-head > .color-'+ channel)?.textContent ?? '';

		this.tip.innerHTML =
			'<div class="util-tip-head"><b></b><span>'+ PlantForecastPanel.number(quantity) +'\u00a0'+ unit +'</span></div>'+
			'<div class="util-tip-figures">'+
				'<div><div class="util-tip-label"></div><div class="util-tip-value">'+ PlantForecastPanel.number(privateVolume) +'\u00a0'+ unit +'</div></div>'+
				'<div><div class="util-tip-label"></div><div class="util-tip-value">'+ PlantForecastPanel.number(proVolume) +'\u00a0'+ unit +'</div></div>'+
			'</div>';

		// Le nom de l'espèce et des canaux en texte, jamais en HTML
		this.tip.qs('.util-tip-head > b').textContent = split.dataset.plant;
		this.tip.qsa('.util-tip-label')[0].textContent = label('private');
		this.tip.qsa('.util-tip-label')[1].textContent = label('pro');

		this.tip.classList.add('util-tip-open');

		// Au-dessus de la cellule : la bulle ne cache ni le volume ni les ventes qui changent, ni les lignes suivantes
		const box = range.getBoundingClientRect();
		const x = box.left + box.width * part / 100;
		const left = Math.max(8, Math.min(x - 24, document.documentElement.clientWidth - this.tip.offsetWidth - 8));

		this.tip.style.left = left +'px';
		this.tip.style.top = (range.closest('td').getBoundingClientRect().top - this.tip.offsetHeight - 8) +'px';
		this.tip.style.setProperty('--tip-arrow', (x - left - 5) +'px');

	}

	static hideTip() {
		this.tip?.classList.remove('util-tip-open');
	}

	static change(range) {

		const id = range.closest('.forecast-split').dataset.id;

		clearTimeout(this.timers.get(id));
		this.timers.set(id, setTimeout(() => this.send(id, range.value), 300));

	}

	// La réponse rend toutes les lignes de l'espèce : un seul envoi par espèce, sinon la réponse d'une unité de vente
	// effacerait la part que l'autre vient d'écrire
	static send(id, part) {

		const split = qs('.forecast-split[data-id="'+ id +'"]');
		const plant = split.closest('tbody').dataset.forecastPlant;

		if(this.sending.has(plant)) {

			const waiting = this.next.get(plant) ?? new Map();
			const sending = this.sending.get(plant);

			// L'envoi en cours porte déjà cette part : rien à renvoyer
			if(sending.id === id && sending.part === part) {
				waiting.delete(id);
			} else {
				waiting.set(id, part);
			}

			this.next.set(plant, waiting);

			return;

		}

		const range = split.qs('input[type="range"]');
		const focused = (document.activeElement === range);
		const body = new FormData();

		body.set('structure', split.dataset.structure);
		body.set('id', id);
		body.set('privatePart', part);

		this.sending.set(plant, {id, part});

		new Ajax.Query(split)
			.url('/plant/forecast:doUpdatePart')
			.body(body)
			.fetch()
			.finally(() => {

				this.sending.delete(plant);

				// Une barre que la réponse n'a pas remplacée n'a rien enregistré : elle revient à la part rendue avec
				// la page, la seule que la base porte
				if(range.isConnected) {
					MainShareRange.set(range, range.defaultValue);
					this.paint(range);
				}

				const waiting = this.next.get(plant) ?? new Map();
				this.next.delete(plant);

				// La réponse a rendu de nouvelles barres, sur les parts écrites : celles qui attendent s'y reposent
				// avant de partir, et le focus revient sur la barre tirée pour que les flèches continuent
				waiting.forEach((waitingPart, waitingId) => {

					const rendered = qs('.forecast-split[data-id="'+ waitingId +'"] input[type="range"]');

					if(rendered !== null) {
						MainShareRange.set(rendered, waitingPart);
						this.paint(rendered);
					}

				});

				const rendered = qs('.forecast-split[data-id="'+ id +'"] input[type="range"]');

				if(rendered !== null && focused && document.activeElement === document.body) {
					rendered.focus({preventScroll: true});
				}

				// Les parts qui attendent partent une à une, chacune après la réponse de la précédente
				const [first, ...rest] = waiting;

				if(first !== undefined) {
					this.next.set(plant, new Map(rest));
					this.send(first[0], first[1]);
				}

			});

	}

}

document.addEventListener('input', (e) => {

	const range = PlantForecastSplit.get(e.target);

	if(range !== null) {
		PlantForecastSplit.paint(range);
		PlantForecastSplit.showTip(range);
	}

});

document.addEventListener('change', (e) => {

	const range = PlantForecastSplit.get(e.target);

	if(range !== null) {
		PlantForecastSplit.change(range);
	}

});

document.addEventListener('pointerover', (e) => {

	const range = PlantForecastSplit.get(e.target);

	if(range !== null && e.pointerType !== 'touch') {
		PlantForecastSplit.showTip(range);
	}

});

document.addEventListener('pointerout', (e) => {

	const range = PlantForecastSplit.get(e.target);

	if(range !== null && range !== document.activeElement) {
		PlantForecastSplit.hideTip();
	}

});

document.addEventListener('focusin', (e) => {

	const range = PlantForecastSplit.get(e.target);

	if(range !== null) {
		PlantForecastSplit.showTip(range);
	}

});

document.addEventListener('focusout', (e) => {

	if(PlantForecastSplit.get(e.target) !== null) {
		PlantForecastSplit.hideTip();
	}

});

/*
 * Le panneau de la reprise des prix (`ForecastUi::getPrices()`) : la case de l'en-tête coche ou décoche toutes les
 * lignes, les champs d'une ligne décochée sont grisés, et le bouton compte les prix remplis des lignes cochées, ceux
 * que l'enregistrement écrira.
 */
class PlantForecastPrices {

	static toggleAll(target) {

		const form = target.firstParent('form');

		form.qsa('[name="forecasts[]"]', (node) => node.checked = target.checked);

		this.refresh(form);

	}

	static refresh(form) {

		const submit = form.qs('[type="submit"]');
		let count = 0;
		let checked = 0;
		let lines = 0;

		form.qsa('[name="forecasts[]"]', (node) => {

			lines++;

			if(node.checked) {
				checked++;
			}

			// Les champs d'une ligne décochée ne partent pas : ils se lisent grisés
			node.firstParent('tr').qsa('input[type="text"]', (input) => {

				input.disabled = (node.checked === false);

				if(node.checked && input.value.trim() !== '') {
					count++;
				}

			});

		});

		form.qs('[data-all]').checked = (checked === lines);

		submit.innerHTML = submit.dataset.label.replace('{value}', count);
		submit.disabled = (count === 0);

	}

}
