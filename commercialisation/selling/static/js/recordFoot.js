/*
 * Le pied de la fiche d'un produit ou d'un client dit les ventes de l'année que le pointeur survole, ou dont la
 * barre a le focus du clavier, et revient à l'année en avant, la barre pleine, quand il la quitte.
 *
 * Comme les infobulles des relevés de prix (quotation.js), tout passe par la délégation sur
 * `document`, la fiche arrivant en navigation ajax, et le survol ne calcule rien : chaque barre
 * porte dans un <template> l'en-tête de son année, rendu par le serveur, que le survol recopie.
 *
 * Au toucher, il n'y a pas de survol : la barre touchée ouvre l'analyse de son année, et le pied
 * ne change pas.
 */
class SellingRecordFoot {

	static show(bar) {

		const foot = bar.closest('.selling-record-foot');
		const template = bar.qs(':scope > template');

		if(foot === null || template === null) {
			return;
		}

		foot.qsa(':scope > :is(.util-record-label, .util-annotation)', node => node.remove());
		foot.prepend(template.content.cloneNode(true));

	}

	static reset(bar) {

		const selected = bar.parentElement.qs(':scope > .util-bars-selected');

		if(selected !== null) {
			SellingRecordFoot.show(selected);
		}

	}

}

document.delegateEventListener('pointerover', '.selling-record-foot .util-bars > a', function(e) {

	if(e.pointerType !== 'touch') {
		SellingRecordFoot.show(this);
	}

});

document.delegateEventListener('pointerout', '.selling-record-foot .util-bars > a', function(e) {

	if(e.pointerType !== 'touch') {
		SellingRecordFoot.reset(this);
	}

});

document.delegateEventListener('focusin', '.selling-record-foot .util-bars > a', function() {
	SellingRecordFoot.show(this);
});

document.delegateEventListener('focusout', '.selling-record-foot .util-bars > a', function() {
	SellingRecordFoot.reset(this);
});
