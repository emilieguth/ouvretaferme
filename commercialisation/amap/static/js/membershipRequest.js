class AmapMembershipRequest {

	static toggleSelection(target) {

		CheckboxField.all(target.firstParent('.util-table'), target.checked, '[name="batch[]"]');

		this.changeSelection();

	}

	static changeSelection() {
		return Batch.changeSelection('#batch-amap-membership-request');
	}

	static hideSelection() {

		Batch.hideSelection('#batch-amap-membership-request');

		this.changeSelection();

	}

	// Le serveur refuse un renvoi plus proche que ce délai : le bouton reste grisé tant qu'il le
	// refuserait, et retrouve son geste ensuite.
	static wait(button) {

		button.classList.add('disabled');

		setTimeout(() => button.classList.remove('disabled'), parseInt(button.dataset.delay, 10) * 1000);

	}

}
