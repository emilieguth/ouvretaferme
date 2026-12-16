/**
 * La souscription en ligne sur la boutique (`SubscribeUi::getCreate()`) : sur une liste de dates, la première
 * livraison choisie porte ses livraisons et son prix au prorata, que le résumé de la page et le titre du bouton reprennent.
 */
class PassSubscribe {

	static changeStart(input) {

		qsa('.pass-subscribe-price', node => node.innerHTML = input.dataset.price);

		if(input.dataset.deliveries !== undefined) {
			qs('#pass-subscribe-deliveries').innerHTML = input.dataset.deliveries;
		}

	}

}
