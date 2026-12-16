class Crop {

	static changeSpacing(target, type) {

		// Le formulaire d'une série porte une bascule par production
		const wrapper = target.firstParent('.cultivation-write') ?? target.firstParent('form');

		const densityGroup = wrapper.qs('.crop-write-density');
		const spacingGroup = wrapper.qs('.crop-write-spacing');

		wrapper.qs('[name^="distance"]').value = type;

		// Les graines posées avec les mesures (CropUi::getDistanceRubrics(), formulaire d'une série) passent dans celles
		// de la rubrique qui se montre, avant que l'espacement caché ne perde ses valeurs
		const seeds = wrapper.qs(':is(.crop-write-spacing, .crop-write-density) [data-wrapper^="seedlingSeeds"]');

		if(seeds !== null) {
			(type === 'density' ? densityGroup : spacingGroup).qs('[data-crop-write-measures]').append(seeds);
		}

		switch(type) {

			case 'density' :
				densityGroup.classList.remove('hide')

				spacingGroup.classList.add('hide');
				spacingGroup.qsa('input', field => field.value = '');
				break;

			case 'spacing' :
				densityGroup.classList.add('hide');
				densityGroup.value = '';

				spacingGroup.classList.remove('hide');
				break;

		}

		if(target.firstParent('.cultivation-write') != null) {
			Cultivation.updateDensity(target);
		}

	}

}