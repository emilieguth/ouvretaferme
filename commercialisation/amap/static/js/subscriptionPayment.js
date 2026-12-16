class AmapSubscriptionPayment {

	// Le lien et les rangs repliés de son groupe portent la même marque (`data-fold`).
	static toggleFold(node) {

		const more = node.firstParent('.amap-payment-remise-more');
		const open = more.classList.toggle('amap-payment-remise-open');

		more.firstParent('.amap-payment-remise').qsa('.amap-payment-remise-fold[data-fold="'+ more.dataset.fold +'"]', row => row.classList.toggle('amap-payment-remise-open', open));

	}

	static toggleSelection(target) {

		CheckboxField.all(target.firstParent('.util-table'), target.checked, '[name="batch[]"]');

		this.changeSelection();

	}

	static changeSelection() {

		return Batch.changeSelection('#batch-amap-payment', undefined, selection => {
			qsa('#batch-amap-payment [data-confirm-one]', node => {
				node.dataset.confirm = (selection.length === 1) ? node.dataset.confirmOne : node.dataset.confirmMany.replace('{count}', selection.length);
			});
		});

	}

	static hideSelection() {
		Batch.hideSelection('#batch-amap-payment');
		this.changeSelection();
	}

}
