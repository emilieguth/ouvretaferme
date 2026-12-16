class Cultivation {

	static changeUnit(target, change) {

		ref('cultivation-unit-'+ change, (node) => node.innerHTML = target.options[target.selectedIndex].text);
		ref('cultivation-weight-'+ change, (node) => target.value !== 'kg' ? node.hide() : node.removeHide());

	}

	static changeSeedling(target) {

		const wrapper = target.firstParent('.series-write-plant');

		const seeds = wrapper.qs('[data-wrapper^="seedlingSeeds"]');
		seeds.dataset.action = target.value;

		if(target.value !== 'young-plant-bought') {
			seeds.qs('input').value = '1';
		} else {
			seeds.qs('input').value = '';
		}

		const actionSemisPepiniere = wrapper.qs('[data-wrapper*="semis-pepiniere"]');
		const actionSemisDirect = wrapper.qs('[data-wrapper*="semis-direct"]');
		const actionPlantation = wrapper.qs('[data-wrapper*="plantation"]');

		if(
			actionSemisPepiniere === null ||
			actionSemisDirect === null ||
			actionPlantation === null
		) {
			return;
		}

		switch(target.value) {

			case 'young-plant' :
				actionSemisPepiniere.removeHide();
				actionSemisDirect.hide();
				actionPlantation.removeHide();
				break;

			case 'young-plant-bought' :
				actionSemisPepiniere.hide();
				actionSemisDirect.hide();
				actionPlantation.removeHide();
				break;

			case 'sowing' :
				actionSemisPepiniere.hide();
				actionSemisDirect.removeHide();
				actionPlantation.hide();
				break;

			default :
				actionSemisPepiniere.hide();
				actionSemisDirect.hide();
				actionPlantation.hide();
				break;

		}

	}

	// Un choix explicite entre des densités : il remplace ce qui est saisi.
	// La liste ouverte vit sous <body>, hors du formulaire, d'où les champs désignés par leur suffixe.
	static applyDensity(target) {

		const fieldRows = qs('#series-create-plant input[name="rows'+ target.dataset.suffix +'"]');

		qs('#series-create-plant input[name="plantSpacing'+ target.dataset.suffix +'"]').value = target.dataset.plantSpacing;
		fieldRows.value = target.dataset.rows;

		this.updateDensity(fieldRows);

	}

	static updateDensity(target) {

		const wrapper = target.matches('.cultivation-write') ? target : target.firstParent('.cultivation-write');
		const form = wrapper.firstParent('form');

		const use = wrapper.dataset.use || form.qs('input[name="use"]:checked')?.value;
		const distance = wrapper.qs('input[name^="distance"]').value;

		let density;

		if(distance === 'spacing') {

			const rowSpacing = parseFloat(wrapper.qs('input[name^="rowSpacing"]').value) || null;
			const plantSpacing = parseFloat(wrapper.qs('input[name^="plantSpacing"]').value) || null;
			const rows = parseInt(wrapper.qs('input[name^="rows"]').value) || null;

			switch(use) {

				case 'block' :
					density = (rowSpacing !== null && plantSpacing !== null) ? (100 / rowSpacing * 100 / plantSpacing) : null;
					break;

				case 'bed' :
					const bedWidth = parseInt(wrapper.dataset.bedWidth) || parseInt(form.qs('input[name="bedWidth"]')?.value) || null;
					const alleyWidth = parseInt(wrapper.dataset.alleyWidth) || parseInt(form.qs('input[name="alleyWidth"]')?.value) || 0;
					density = (rows !== null && plantSpacing !== null && bedWidth !== null) ? (rows / ((bedWidth + alleyWidth) / 100) * 100 / plantSpacing) : null;
					break;

			}

			// Deux décimales, comme la colonne qui recevra la valeur : au-delà, le champ annoncerait un nombre que l'écriture ne garde pas.
			wrapper.qs('input[name^="density"]').value = density ? Math.round(density * 100) / 100 : '';

		} else {
			density = parseFloat(wrapper.qs('input[name^="density"]').value) || null;
		}

		Slice.updateCultivation(wrapper, use, density);

	}

}