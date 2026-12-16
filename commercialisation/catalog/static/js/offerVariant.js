class CatalogOfferVariant {

	static toggleFamily(node) {

		const family = node.firstParent('tbody');

		if(family === null) {
			return;
		}

		family.classList.toggle('product-family-open');

	}

	static selectFamily(node) {

		const wrapper = node.firstParent('.date-products-wrapper');

		if(wrapper === null) {
			return;
		}

		wrapper.qsa('.item-create-product[data-family="' + node.dataset.family + '"] input[name^="products["]', input => {

			input.checked = node.checked;
			DateManage.selectProduct(input);

		});

	}

}
