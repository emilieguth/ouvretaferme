class SellingAnalyzeVariant {

	/**
	 * Replier une famille dans la table des produits. Aucun aller-retour : les sous-lignes
	 * viennent d'être écrites par la réponse de dépliage, les retirer suffit et un nouveau
	 * dépliage les redemandera fraîches.
	 *
	 * Les deux chevrons sont rendus par le serveur, l'un dans l'autre état : c'est la classe
	 * du <tbody> qui décide lequel se voit, jamais du HTML fabriqué ici.
	 */
	static collapseFamily(node) {

		const family = node.firstParent('tbody');

		if(family === null) {
			return;
		}

		const variants = document.getElementById(family.id + '-variants');

		if(variants !== null) {
			variants.innerHTML = '';
		}

		family.classList.remove('analyze-family-open');

	}

}
