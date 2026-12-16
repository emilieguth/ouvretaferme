<?php
namespace quotation;

/**
 * Les règles d'admission d'une graphie dans le référentiel
 * (`QuotationAliasLib::getExclusion()`).
 *
 * Ce sont les règles 3 à 7 du docblock de `QuotationAliasLib`, les seules
 * qui soient mécaniques. Elles décident de ce que la revue propose à l'arbitrage
 * et de ce qu'elle écarte sans rien demander : se tromper ici fait entrer un
 * hydrolat dans le prix d'une aromatique, ou fait disparaître une graphie
 * légitime des propositions sans que personne ne s'en aperçoive.
 *
 * L'exception est la même partout et c'est elle qui porte tout le poids : **si le
 * mot proscrit appartient au nom de la cotation visée, au singulier ou au
 * pluriel, il est chez lui.**
 *
 * Test purement unitaire : aucune base.
 *
 * Lancement : dev/test package=quotation file=AliasRules
 */
class AliasRulesTest extends \Test {

	/**
	 * Le verdict pour une graphie face à une cotation, comme la revue l'appelle.
	 */
	private function verdict(string $graphie, string $cotation, bool $nursery = FALSE): ?string {

		return QuotationAliasLib::getExclusion(
			QuotationLib::getWords($graphie),
			QuotationLib::getWords($cotation),
			$nursery
		);

	}

	private function accepte(string $graphie, string $cotation, bool $nursery = FALSE): void {

		$motif = $this->verdict($graphie, $cotation, $nursery);

		// Le motif est passé au message plutôt que le seul booléen : un échec dit
		// alors quelle règle a mordu, sans avoir à relire la table des mots.
		$this->assertTrue($motif === NULL, '« '.$graphie.' » devrait entrer sur « '.$cotation.' » ('.($motif ?? '').')');

	}

	private function ecarte(string $graphie, string $cotation, bool $nursery = FALSE): void {
		$this->assertTrue($this->verdict($graphie, $cotation, $nursery) !== NULL, '« '.$graphie.' » ne devrait pas entrer sur « '.$cotation.' »');
	}

	/**
	 * Règle 7 : un lot vendu au rabais ne dit pas le prix du marché.
	 *
	 * Sans exception, celle-là : aucune cotation ne s'appelle « déclassé ».
	 */
	public function testSecondChoiceNeverEnters(): void {

		$this->ecarte('aubergine declassee', 'Aubergine');
		$this->ecarte('courge declasse', 'Courge de diversification');
		$this->ecarte('betterave abimee', 'Betterave rouge');

		$this->assertEquals('déclassé (règle 7)', $this->verdict('oignon declasse', 'Oignon jaune'), 'et le motif nomme la règle');

		$this->accepte('aubergine violette', 'Aubergine');

	}

	/**
	 * Règle 5 : un produit transformé porte le nom de sa matière première sans en
	 * avoir le prix. L'exception rattrape les cotations qui **sont** ce produit.
	 */
	public function testTransformedProductsAreExcludedUnlessTheyAreTheQuotation(): void {

		$this->ecarte('confiture de fraise', 'Fraise');
		$this->ecarte('sirop de menthe', 'Menthe');
		$this->ecarte('hydrolat de lavande', 'Lavande');
		$this->ecarte('tomates sechees', 'Tomate ronde');

		// Les deux cotations qui portent le mot proscrit dans leur propre nom.
		$this->accepte('coulis de tomates', 'Tomate à coulis');
		$this->accepte('jus de pomme bio', 'Jus de pomme');

		// Et la même graphie redevient un transformé face à une autre cotation.
		$this->ecarte('coulis de tomates', 'Tomate ronde');

	}

	/**
	 * Règle 6 : la fleur comestible n'est pas la plante. Deux cotations portent le
	 * mot, et « chou fleur » est le cas où il appartient au nom du légume.
	 */
	public function testEdibleFlowersAreExcludedUnlessNamedByTheQuotation(): void {

		$this->ecarte('fleurs de coriandre', 'Coriandre');
		$this->ecarte('fleur de sauge', 'Sauge');

		$this->accepte('fleur de courgette', 'Fleur de courgette');
		$this->accepte('chou fleur bio', 'Chou fleur');

	}

	/**
	 * Le pluriel en s d'un mot du nom est chez lui aussi : « fleurs de courgette »
	 * désigne Fleur de courgette, et « choux fleurs » Chou fleur.
	 *
	 * Le pluriel n'ouvre que le mot du nom : un transformé ou une fleur que le nom
	 * ne porte pas restent dehors, au singulier comme au pluriel.
	 */
	public function testPluralOfANameWordIsAtHome(): void {

		$this->accepte('fleurs de courgette', 'Fleur de courgette');
		$this->accepte('courgettes fleurs', 'Fleur de courgette');
		$this->accepte('fleurs de courgette male', 'Fleur de courgette');
		$this->accepte('choux fleurs', 'Chou fleur');

		$this->ecarte('sauce tomate', 'Tomate à coulis');
		$this->ecarte('tomates sauce', 'Tomate à coulis');
		$this->ecarte('confiture de fraises', 'Fraise');
		$this->ecarte('fleurs de coriandre', 'Coriandre');
		$this->ecarte('fleurs de courgette', 'Courgette verte');

	}

	/**
	 * Règle 3 : un plant, un arbre ou une graine désigne du végétal, pas la denrée.
	 */
	public function testLivingPlantsDoNotEnterHarvestQuotations(): void {

		$this->ecarte('plant de tomate', 'Tomate ronde');
		$this->ecarte('graines de courge', 'Courge de diversification');
		$this->ecarte('basilic en pot', 'Basilic');
		$this->ecarte('arbuste de cassis', 'Cassis');

		$this->accepte('tomate ronde rouge', 'Tomate ronde');

	}

	/**
	 * Les **noms d'arbres** ne sont pas mécanisables, et la règle ne les attrape pas.
	 *
	 * La règle 3 cite « abricotier » et « framboisier » : c'est une
	 * consigne pour la personne qui arbitre, pas une règle que le code applique. Il
	 * faudrait pour cela une liste de noms d'arbres, ou le suffixe `-ier` — et le
	 * suffixe est réfuté par les données : sur les graphies en `-ier` du catalogue,
	 * les trois plus répandues sont **Pourpier** (30 structures), **Muflier** (21)
	 * et **laurier** (13), qui sont des denrées, plus « panier » qui est un
	 * conditionnement. Un tel suffixe écarterait donc plus de vrai que de faux.
	 *
	 * Ces graphies ressortent en revue et se refusent à la main, une fois, par
	 * `review refuse=`. Ce test existe pour qu'on ne « répare » pas ce trou avec
	 * une heuristique qui coûterait plus qu'elle ne rapporte.
	 */
	public function testTreeNamesAreLeftToHumanArbitration(): void {

		$this->accepte('framboisier', 'Framboise');
		$this->accepte('pommier', 'Pomme');

		// Les denrées que le suffixe emporterait, si on l'écrivait.
		$this->accepte('pourpier', 'Pourpier');
		$this->accepte('laurier', 'Laurier');

	}

	/**
	 * Règle 4 : une cotation de pépinière ne reconnaît que `plant` ou `pot`.
	 *
	 * Le nom nu de l'espèce n'y a pas sa place : chaque espèce n'a qu'une cotation
	 * de plants, donc le repli par espèce retrouve seul un « Tomate » vendu en
	 * godet. Un alias nu y serait mort et masquerait le vrai chemin.
	 */
	public function testNurseryQuotationsRequireAMarker(): void {

		$this->accepte('plant de tomate', 'Plant de tomate', TRUE);
		$this->accepte('tomate en godet', 'Plant de tomate', TRUE);
		$this->accepte('basilic pot', 'Plant de basilic', TRUE);

		$this->ecarte('tomate', 'Plant de tomate', TRUE);
		$this->ecarte('tomate cerise', 'Plant de tomate', TRUE);

	}

	/**
	 * Le sens des deux portées est bien inversé : ce qui est refusé d'un côté est
	 * exigé de l'autre. C'est le test qui empêche d'inverser le drapeau `nursery`
	 * sans que rien ne le dise.
	 */
	public function testTheTwoScopesAreMirrored(): void {

		$this->ecarte('plant de courgette', 'Courgette verte', FALSE);
		$this->accepte('plant de courgette', 'Plant de courgette', TRUE);

		$this->accepte('courgette verte', 'Courgette verte', FALSE);
		$this->ecarte('courgette verte', 'Plant de courgette', TRUE);

	}

	/**
	 * Une graphie ordinaire traverse toutes les règles sans être touchée : sans ce
	 * contrôle, une liste de mots trop large écarterait tout et le silence de la
	 * revue passerait pour « rien à faire ».
	 */
	public function testOrdinaryNamesPassThrough(): void {

		$this->accepte('carotte botte', 'Carotte botte');
		$this->accepte('courge potimarron kg', 'Courge potimarron');
		$this->accepte('mesclun vrac', 'Mesclun');
		$this->accepte('oignon jaune paille des vertus', 'Oignon jaune');
		$this->accepte('pomme de terre chair ferme', 'Pomme de terre chair ferme');

	}

}
?>
