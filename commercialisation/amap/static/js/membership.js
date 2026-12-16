document.delegateEventListener('change', '#amap-membership-create [name="price"]', e => {

	const amount = e.delegateTarget.firstParent('form').qs('[name="amount"]');

	if(amount === null) {
		return;
	}

	amount.value = e.delegateTarget.dataset.amount;

});
