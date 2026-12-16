class MapScenePublic {

	/**
	 * La carte de la page publique, posée sur la scène à la place de celle des calques : les deux couvrent le même coin.
	 */
	static toggle(button) {

		const container = button.firstParent('#map-scene');
		const card = container.qs('[data-scene-share-card]');
		const open = card.classList.toggle('hide') === false;

		button.classList.toggle('btn-selected', open);

		if(open === false) {
			return;
		}

		const layers = container.qs('[data-scene-layers]');

		if(container.qs('[data-scene-layers-card]').classList.contains('hide') === false) {
			layers.click();
		}

		// La carte se relit au clic : l'interrupteur la remplace (`configuration.v.php`) pendant qu'elle est ouverte
		layers.addEventListener('click', () => MapScenePublic.close(container), { once: true });

	}

	static close(container) {

		container.qs('[data-scene-share-card]').classList.add('hide');
		container.qs('[data-scene-share]').classList.remove('btn-selected');

	}

	/**
	 * Au téléphone, le partage du système ; ailleurs, le lien copié. Un partage refermé sans choix rejette sa promesse, ce qui
	 * n'est pas une erreur.
	 */
	static share(button) {

		if(matchMedia('(pointer: coarse)').matches && navigator.share !== undefined) {
			navigator.share({ title: button.dataset.title, url: button.dataset.url }).catch(() => {});
			return;
		}

		MapScenePublic.copy(button);

	}

	/**
	 * Le lien copié, et la pastille du design system qui le dit, depuis la page publique comme depuis la carte Partager du plan.
	 */
	static copy(button) {

		navigator.clipboard.writeText(button.dataset.url).then(() => Lime.Alert.showToast({ message: button.dataset.copied }));

	}

}
