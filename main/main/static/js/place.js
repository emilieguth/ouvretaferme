document.delegateEventListener('autocompleteUpdate', 'input[data-autocomplete-map]', function(e) {

	const lngLat = qs('#'+ this.getAttribute('data-autocomplete-lnglat'));
	lngLat.value = '';

	const container = this.getAttribute('data-autocomplete-map');

	MainPlace.updateMap(container, null);


});

document.delegateEventListener('autocompleteSelect', 'input[data-autocomplete-map]', function(e) {

	const lngLat = qs('#'+ this.getAttribute('data-autocomplete-lnglat'));
	const container = this.getAttribute('data-autocomplete-map');

	if(e.detail.lngLat !== undefined) {
		lngLat.value = JSON.stringify(e.detail.lngLat);
		MainPlace.updateMap(container, e.detail.lngLat);
		MainPlace.updateAltitude(this, e.detail.lngLat);
	} else {
		lngLat.value = null;
		MainPlace.updateMap(container, null);
	}


});


document.delegateEventListener('autocompleteSelect', 'input[data-place-address]', function(e) {
	MainPlace.fillAddress(this, e.detail);
});

document.delegateEventListener('autocompleteSelect', 'input[data-place-city]', function(e) {
	MainPlace.fillCity(this, e.detail);
});

// Un numéro de TVA récrit à la main n'est plus celui que le SIRET a fait calculer
document.delegateEventListener('input', 'input[data-siret-vat-number]', function() {
	MainPlace.showVatNumberProposed(this);
});


class MainPlace {

	static FR = 75;

	static querySiret(target) {

		// Dans une rangée, les blocs de la recherche se posent sous la rangée entière (PlaceUi::querySiret())
		const wrapper = target.dataset.siretScope === 'row' ?
			target.firstParent('.form-group-row') :
			this.getWrapper(target);

		const siret = target.value.replace(/\s/g, '');

		// Le numéro proposé ne vaut que pour le SIRET qui l'a fait calculer
		if(siret.match(/^[0-9]{14}$/) === null) {
			this.proposeVatNumber(target.firstParent('form'), null);
			return false;
		}

		new Ajax.Query()
			.url('/main/place:siret?siret='+ siret)
			.method('get')
			.fetch()
			.then((json) => {

				// Une réponse arrivée après une nouvelle frappe parle d'un SIRET qui n'est plus dans le champ
				if(target.value.replace(/\s/g, '') !== siret) {
					return;
				}

				const result = json.result;

				if(result === null) {
					this.queryNotFound('siret', wrapper);
				} else {
					this.queryFound('siret', wrapper, result);
				}

				this.proposeVatNumber(target.firstParent('form'), result === null ? null : result.vatNumber);

			});

	}

	static querySiren(target) {

		const wrapper = this.getWrapper(target);

		const siren = target.value.replace(/\s/g, '');

		if(siren.match(/^[0-9]{9}$/) === null) {
			return false;
		}


		new Ajax.Query()
			.url('/main/place:siren?siren='+ siren)
			.method('get')
			.fetch()
			.then((json) => {

				const result = json.result;

				if(result === null) {
					this.queryNotFound('siren', wrapper);
				} else {
					this.queryFound('siren', wrapper, result);
				}

			});

	}

	// La modification rapide d'une propriété rend le champ sans son groupe (FormUi::quick()) : les blocs de la recherche
	// y suivent le champ dans le formulaire
	static getWrapper(target) {
		return target.firstParent('[data-wrapper]') ?? target.firstParent('form');
	}

	static field(prefix, name) {
		return prefix === '' ? name : prefix + name.charAt(0).toUpperCase() + name.slice(1);
	}

	// Une saisie libre ou la croix du champ passent aussi par ici, sans code postal ni pays
	static fillAddress(input, detail) {

		const form = input.firstParent('form');
		const prefix = input.dataset.placeAddress;

		if(detail.postcode === undefined) {
			return;
		}

		// Une adresse sans code postal ou sans commune dans la réponse de Mapbox laisse la saisie en place
		if(detail.postcode !== null) {
			form.qs('[name="'+ this.field(prefix, 'postcode') +'"]', node => node.value = detail.postcode);
		}

		if(detail.city !== null) {
			form.qs('[name="'+ this.field(prefix, 'city') +'"]', node => node.value = detail.city);
		}

		if(detail.country !== null) {
			this.selectCountry(form.qs('select[name="'+ this.field(prefix, 'country') +'"]'), detail.country);
		}

	}

	static fillCity(input, detail) {

		const form = input.firstParent('form');
		const prefix = input.dataset.placeCity;

		// La croix vide la commune, et le département qui n'appartenait qu'à elle
		if(detail.value === '') {
			form.qs('[name="'+ this.field(prefix, 'department') +'"]', node => node.value = '');
			return;
		}

		if(detail.country === undefined) {
			return;
		}

		// citiesByName propose l'adresse complète de la commune, le champ ne garde que son nom
		input.value = detail.value;

		form.qs('[name="'+ this.field(prefix, 'department') +'"]', node => node.value = detail.department ?? '');

		if(detail.country !== null) {
			this.selectCountry(form.qs('select[name="'+ this.field(prefix, 'country') +'"]'), detail.country);
		}

	}

	// Une valeur posée par script ne déclenche pas le onchange que le formulaire accroche au pays
	static selectCountry(select, country) {

		if(select === null) {
			return;
		}

		select.value = country;
		select.dispatchEvent(new Event('change'));

	}

	// Les champs du formulaire que « Utiliser ces informations » remplit, chacun avec ce qu'il reçoit du bloc trouvé. Le
	// pays se cherche sous le préfixe, puis sans lui : un tiers pose son adresse sous le préfixe et son pays à part
	static getCompanyFields(type, form, prefix) {

		const querySelector = '.'+ type +'-found .'+ type;
		const fields = [];

		const add = (input, value) => {
			if(input !== null) {
				fields.push([input, value]);
			}
		};

		add(form.qs('input[name="legalName"]'), () => form.qs(querySelector +'-name').innerHTML);

		const name = form.qs('input[name="name"]');

		if(name !== null && name.value.length === 0) {
			add(name, () => form.qs(querySelector +'-name').innerHTML);
		}

		['street1', 'street2', 'postcode', 'city'].forEach(property => {
			add(form.qs('input[name="'+ this.field(prefix, property) +'"]'), () => form.qs(querySelector +'-'+ property).innerHTML);
		});

		// Le code INSEE de l'ancienne commune ne vaut plus pour la nouvelle : il se vide, et la déclaration des
		// honoraires le recomplète par l'annuaire
		if(form.qs('input[name="'+ this.field(prefix, 'city') +'"]') !== null) {
			add(form.qs('input[name="'+ this.field(prefix, 'cityCode') +'"]'), () => '');
		}

		add(form.qs('select[name="'+ this.field(prefix, 'country') +'"]') ?? form.qs('select[name="country"]'), () => MainPlace.FR);

		// Le bloc du SIRET porte le SIREN, celui du SIREN porte le SIRET
		['siren', 'siret'].forEach(property => {
			if(form.qs(querySelector +'-'+ property) !== null) {
				add(form.qs('input[name="'+ property +'"]'), () => form.qs(querySelector +'-'+ property).innerHTML);
			}
		});

		return fields;

	}

	static fillCompany(type, target) {

		const form = target.firstParent('form');

		this.getCompanyFields(type, form, target.dataset.placeCompany).forEach(([input, value]) => input.value = value());

		form.qs('.'+ type +'-found').hide();

	}

	static queryFound(type, wrapper, result) {

		wrapper.qs('.'+ type +'-name').innerHTML = result.legalName;
		wrapper.qs('.'+ type +'-street1').innerHTML = result.legalStreet1;
		wrapper.qs('.'+ type +'-street2').innerHTML = result.legalStreet2;
		wrapper.qs('.'+ type +'-postcode').innerHTML = result.legalPostcode;
		wrapper.qs('.'+ type +'-city').innerHTML = result.legalCity;

		if(wrapper.qs('.'+ type +'-siren')) {
			wrapper.qs('.'+ type +'-siren').innerHTML = result.siren;
		}
		if(wrapper.qs('.'+ type +'-siret')) {
			wrapper.qs('.'+ type +'-siret').innerHTML = result.siret;
		}

		// Un formulaire qui n'a aucun champ à remplir, comme la modification rapide du seul numéro, garde le bloc pour
		// vérifier le numéro, sans le bouton
		const button = wrapper.qs('.'+ type +'-found [data-place-company]');

		if(this.getCompanyFields(type, button.firstParent('form'), button.dataset.placeCompany).length > 0) {
			button.removeHide();
		} else {
			button.hide();
		}

		wrapper.qs('.'+ type +'-found').removeHide();
		wrapper.qs('.'+ type +'-unknown').hide();

		return false;

	}

	// Le numéro de TVA proposé remplace un champ vide ou le numéro proposé pour un SIRET précédent, jamais une saisie
	static proposeVatNumber(form, vatNumber) {

		const input = form === null ? null : form.qs('input[data-siret-vat-number]');

		if(input === null) {
			return;
		}

		// Sous une saisie gardée, le numéro proposé suit quand même le SIRET : retapé à la main, c'est celui-là qui se reconnaît
		if(input.value === '' || input.value === input.dataset.siretVatNumber) {
			input.value = vatNumber ?? '';
		}

		input.dataset.siretVatNumber = vatNumber ?? '';

		this.showVatNumberProposed(input);

	}

	static showVatNumberProposed(input) {

		const info = input.firstParent('[data-wrapper]').qs('.siret-vat-number');

		if(input.value !== '' && input.value === input.dataset.siretVatNumber) {
			info.removeHide();
		} else {
			info.hide();
		}

	}

	static queryNotFound(type, wrapper) {

		wrapper.qs('.'+ type +'-found').hide();
		wrapper.qs('.'+ type +'-unknown').removeHide();

		return false;

	}

	static updateMap(container, lngLat, options) {

		let wrapper = qs('#'+ container);

		// Champs qui n'ont de sens qu'une fois le lieu positionné
		wrapper.firstParent('form').qsa('.place-located', node => lngLat === null ? node.hide() : node.removeHide());

		if(lngLat !== null) {

			wrapper.style.display = 'block';

			let drawer = new MapboxContainer(container);

			if(drawer.exists()) {

				const mapbox = drawer.get();
				const marker = mapbox.marker.getLngLat();

				// Le repère vient d'être déplacé à la main, inutile de recentrer la carte sous le curseur
				if(marker.lng !== lngLat[0] || marker.lat !== lngLat[1]) {
					mapbox.setCenter(lngLat);
					mapbox.marker.setLngLat(lngLat);
				}

			} else {

				if(options === undefined) {
					options = {};
				}

				options.center = lngLat;

				if(options.zoom === undefined) {
					options.zoom = 11;
				}

				const mapbox = drawer.create(options);
				const draggable = wrapper.hasAttribute('data-place-draggable');

				mapbox.marker = new mapboxgl.Marker({draggable: draggable})
					.setLngLat(lngLat)
					.addTo(mapbox);

				if(draggable) {
					mapbox.marker.on('dragend', () => this.moveMarker(container, mapbox.marker.getLngLat()));
				}

			}

		} else {
			wrapper.style.display = 'none';
		}

	}

	static moveMarker(container, position) {

		const input = qs('input[data-autocomplete-map="'+ container +'"]');
		const lngLat = [position.lng, position.lat];

		new Ajax.Query()
			.url('/main/place:citiesByLngLat')
			.body({
				lng: lngLat[0],
				lat: lngLat[1]
			})
			.fetch()
			.then((json) => {

				const city = json.city ?? input.value;

				// AutocompleteField ne vide le champ caché que lors d'une frappe au clavier
				qs('#'+ input.dataset.autocompleteItems, node => node.innerHTML = '');

				// Déclenche autocompleteSelect, qui repositionne la carte et l'altitude
				AutocompleteField.apply(input, {
					value: city,
					itemText: city,
					lngLat: lngLat
				});

			});

	}

	static updateAltitude(input, lngLat) {

		const altitude = input.firstParent('form').qs('input[name="altitude"]');

		if(altitude === null) {
			return;
		}

		new Ajax.Query()
			.url('/main/place:altitudeByLngLat')
			.body({
				lng: lngLat[0],
				lat: lngLat[1]
			})
			.fetch()
			.then((json) => {

				if(json.altitude !== null) {
					altitude.value = json.altitude;
				}

			});

	}

}
