class HrPresence {

	/**
	 * Enregistrer pose sa question quand le jour de départ saisi passe avant la fin d'une absence de la période
	 * (`data-absence-until`), et la retire sinon : `lime.js` lit `data-confirm` au clic. Un départ vidé ne coupe
	 * rien, la période n'ayant plus de fin.
	 */
	static watchDeparture(form) {

		const departure = form.qs('[name="to"]');
		const submit = form.qs('[type="submit"]');

		if(departure === null || submit === null) {
			return;
		}

		const update = () => {

			if(departure.value !== '' && departure.value < form.dataset.absenceUntil) {
				submit.setAttribute('data-confirm', form.dataset.absenceConfirm);
			} else {
				submit.removeAttribute('data-confirm');
			}

		};

		departure.addEventListener('input', update);
		departure.addEventListener('change', update);

		update();

	}

}
