/**
 * L2 arbitrage D, reprise du 05/09 (le bandeau du 04/09 a été refusé : « il faut bien voir le
 * lien avec la mère et pas avoir de trous » — un maquetteur a produit quatre pistes, piste D
 * retenue, « le déroulé dans la ligne ») : la tuile famille reste, ses variantes s'insèrent juste
 * après elle comme des tuiles de grille ordinaires, jamais exclusif (plusieurs familles peuvent
 * rester ouvertes en même temps, aucune n'en referme une autre).
 *
 * L'état ouvert vit ici, en mémoire JS, jamais dans le DOM ni côté serveur : `doUpdateSale`
 * réécrit tout le bloc `.market-main` à chaque +/- (Market.u.php displaySale(), appelée aussi
 * bien au premier rendu qu'à chaque mise à jour ajax), et ce n'est pas une navigation ajax — donc
 * `navigation.wakeup` ne s'y déclenche jamais, le serveur rendant alors la famille fermée par
 * défaut. `restore()` est le rendez-vous qui réapplique l'état mémorisé : posé en `onrender` sur
 * la tuile de famille elle-même, il est rejoué par `Element.prototype.parseRender`
 * (framework/util/static/js/lime.js) à chaque insertion de ce nœud, qu'elle vienne du premier
 * chargement de la page ou d'un `doUpdateSale`.
 *
 * Décidé le 06/09 : une famille dont une variante est déjà dans la vente s'ouvre d'emblée
 * (`data-family-open-by-default`, posé par Market.u.php::getFamilyTile() quand un des membres a
 * une ligne dans la vente). Ce signal ne doit compter qu'**une fois** par famille : `seeded` le
 * mémorise pour que ni un `doUpdateSale` suivant, ni une fermeture manuelle, ne soient jamais
 * réécrasés par la même donnée serveur revenant à l'identique.
 *
 * ⚠️ Défaut du 06/09 (« il faut deux clics pour fermer ») : au chargement complet,
 * `open`/`seeded` restent vides alors que la classe est déjà posée dans le DOM. Mécanisme
 * identifié, pas une hypothèse : `DOMContentLoaded` porte deux écouteurs qui s'exécutent dans
 * l'ordre où les scripts les posent, celui de `lime.js:39` (lance `document.body.parseRender()`,
 * qui sème `open`/`seeded` via `restore()`) avant celui d'`ajax.js:1647` (déclenche toujours
 * `navigation.wakeup`, y compris hors navigation ajax) — puisque `lime.js` est chargé avant
 * `ajax.js`. Le second efface donc systématiquement ce que le premier vient de semer, à chaque
 * chargement complet, pas de façon intermittente. Vérifié en direct : rejouer
 * `document.body.parseRender()` sème bien `open`/`seeded`, et rejouer juste après
 * `document.dispatchEvent(new CustomEvent('navigation.wakeup'))` les revide à l'identique. La
 * parade ne consiste pas à réordonner ces scripts (hors de portée d'un fichier du package) :
 * `toggle()` lit l'état **du DOM** (la classe réellement posée sur la tuile au moment du clic),
 * jamais `open` seul — un seul clic suffit désormais quel que soit ce que `restore()` a ou n'a
 * pas semé avant.
 */
class SellingMarketFamily {

	static open = new Set();
	static seeded = new Set();

	static toggle(node) {

		const familyId = node.dataset.family;
		const isCurrentlyOpen = node.classList.contains('market-item-family-open');

		this.seeded.add(familyId);

		if(isCurrentlyOpen) {
			this.open.delete(familyId);
		} else {
			this.open.add(familyId);
		}

		this.apply(familyId);

	}

	static restore(node) {

		const familyId = node.dataset.family;

		if(this.seeded.has(familyId) === false) {

			this.seeded.add(familyId);

			if(node.dataset.familyOpenByDefault === '1') {
				this.open.add(familyId);
			}

		}

		this.apply(familyId);

	}

	static apply(familyId) {

		const isOpen = this.open.has(familyId);

		qs('[data-family="'+ familyId +'"]', node => node.classList.toggle('market-item-family-open', isOpen));

		// Décidé le 06/09 : le fond partagé (mère + filles) est le lien visuel, il remplace le
		// badge/l'encoche — mêmes filles que celles qu'on montre ou cache.
		qsa('[data-family-child="'+ familyId +'"]', node => {
			node.hidden = !isOpen;
			node.classList.toggle('market-item-family-open', isOpen);
		});

	}

}

document.addEventListener('navigation.wakeup', function() {

	if(qs('#market-item-sale') === null) {
		return;
	}

	SellingMarketFamily.open.clear();
	SellingMarketFamily.seeded.clear();

});
