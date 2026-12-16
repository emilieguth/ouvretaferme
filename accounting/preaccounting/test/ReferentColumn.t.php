<?php
namespace preaccounting;

/**
 * La colonne « Vu dans » : ce qu'un rang porte, dans quel ordre, et ce que le décompte annonce.
 *
 * Trois règles y sont contrôlées, chacune avec sa preuve d'échec :
 *
 * 1. **L'espèce vit dans la clé.** `selling\Invoice`, `selling\Sale` et `invoicing\Invoicing` sont
 *    trois séquences d'auto-incrément indépendantes — deux tables de la base commune et une de la
 *    base par structure —, donc l'identifiant 42 peut désigner les trois. Indexés nus, deux objets
 *    se confondent et le rang affiche « + 3 autres » là où il en faut 4.
 * 2. **L'ordre est déterministe et sans intention.** Il n'y a pas de tri : `getCollection()` n'en
 *    pose aucun (`Resume.l.php:1422`) et MySQL ne garantit aucun ordre sans `ORDER BY`. Deux rendus
 *    successifs doivent nommer les mêmes trois, sinon personne ne retrouve la facture qu'il vient
 *    de repérer.
 * 3. **L'espèce la moins nombreuse vient en tête**, pour qu'elle soit nommée plutôt que noyée dans
 *    le reste. C'est ce qui rétrécit le cas mixte de « ≥ 4 d'une espèce » à « ≥ 4 de chaque ».
 *
 * ⚠️ Les identifiants sont **fabriqués égaux** d'une espèce à l'autre : le parc ne produit pas ce
 * chevauchement, et un contrôle sur ses données passerait au vert sans rien prouver.
 *
 * Aucune écriture : `applyReferents()` est pure.
 *
 * Lancement : dev/test package=preaccounting file=ReferentColumn
 */
class ReferentColumnTest extends \Test {

	/** Le même identifiant pour les trois espèces : le cas que les plages réelles ne produisent pas. */
	private const ID = 42;

	public function testTheSpeciesSurvivesInTheKey(): void {

		$eRow = new \selling\Item();

		ResumeLib::applyReferents($eRow, [
			new \selling\Invoice(['id' => self::ID]),
			new \selling\Sale(['id' => self::ID]),
			new \invoicing\Invoicing(['id' => self::ID]),
		]);

		$this->assertEquals(3, $eRow['cReferent']->count(), 'trois espèces du même id comptent trois');

	}

	/**
	 * La preuve d'échec, sur le code de production : les mêmes objets indexés par identifiant nu
	 * n'en font qu'un, et c'est un objet perdu sans le moindre signal.
	 */
	public function testWithoutTheSpeciesTwoReferentsCollapse(): void {

		$bare = [];

		foreach([new \selling\Invoice(['id' => self::ID]), new \selling\Sale(['id' => self::ID]), new \invoicing\Invoicing(['id' => self::ID])] as $eElement) {
			$bare[$eElement['id']] = $eElement;
		}

		$this->assertEquals(1, count($bare), 'sans l\'espèce, les trois se confondent');

		$eRow = new \selling\Item();
		ResumeLib::applyReferents($eRow, [new \selling\Invoice(['id' => self::ID]), new \selling\Sale(['id' => self::ID])]);

		$this->assertEquals(2, $eRow['cReferent']->count(), 'celle de production les distingue');

	}

	/** Deux poses successives des mêmes objets rendent le même ordre : « au pif » n'est pas « variable ». */
	public function testTheOrderIsStableAcrossTwoRenders(): void {

		$build = function() {

			$eRow = new \selling\Item();

			ResumeLib::applyReferents($eRow, [
				new \selling\Sale(['id' => 9]),
				new \selling\Sale(['id' => 3]),
				new \selling\Invoice(['id' => 7]),
			]);

			return implode(',', array_keys($eRow['cReferent']->getArrayCopy()));

		};

		$this->assertEquals($build(), $build(), 'deux poses, le même ordre');

	}

	/**
	 * L'espèce minoritaire en tête : une facture seule face à quatre ventes doit être **nommée**,
	 * pas noyée dans le « + N autres ».
	 */
	public function testTheMinoritySpeciesComesFirst(): void {

		$eRow = new \selling\Item();

		ResumeLib::applyReferents($eRow, [
			new \selling\Sale(['id' => 1]),
			new \selling\Sale(['id' => 2]),
			new \selling\Sale(['id' => 3]),
			new \selling\Sale(['id' => 4]),
			new \selling\Invoice(['id' => 1]),
		]);

		$keys = array_keys($eRow['cReferent']->getArrayCopy());

		$this->assertEquals('invoice-1', $keys[0], 'la facture, seule de son espèce, est nommée la première');

	}

	/**
	 * ⚠️ Le rendu est traversé pour de bon, et non recalculé à côté : une assertion qui referait le
	 * décompte passerait à l'identique si le code écrivait `count` au lieu de `count - 3`. C'est la
	 * moitié du dispositif où vivaient les trois défauts de la première relecture.
	 *
	 * Le seuil, sa borne et son au-delà : zéro reste à trois objets, un seul à quatre, et sept à dix.
	 */
	public function testTheRenderedRemainderCountsWhatIsNotNamed(): void {

		foreach([3 => 0, 4 => 1, 10 => 7] as $total => $expected) {

			$remainder = $this->getRemainder($this->render(array_map(fn($id) => new \selling\Sale(['id' => $id]), range(1, $total))));

			if($expected === 0) {
				$this->assertEquals('', $remainder, 'au seuil, rien n\'est annoncé en reste');
			} else {
				$this->assertTrue(str_contains($remainder, '+ '.$expected.' '), $total.' objets en annoncent '.$expected.' en reste');
			}

		}

	}

	/**
	 * Le mot du reste suit **le reste**, jamais le rang entier : une facture nommée en tête et trois
	 * ventes restantes ne laissent que des ventes à annoncer. Calculé sur le rang, le rendu disait
	 * « ventes et factures » — mot faux — et l'accord du pluriel reposait sur un N ≥ 2 que ce calcul
	 * ne garantissait plus.
	 */
	public function testTheRemainderWordFollowsTheRemainderOnly(): void {

		$remainderMixedRow = $this->getRemainder($this->render([
			new \selling\Invoice(['id' => 1]),
			new \selling\Sale(['id' => 1]),
			new \selling\Sale(['id' => 2]),
			new \selling\Sale(['id' => 3]),
		]));

		$remainderSales = $this->getRemainder($this->render(array_map(fn($id) => new \selling\Sale(['id' => $id]), range(1, 4))));

		$this->assertEquals($remainderSales, $remainderMixedRow, 'la facture est nommée, le reste ne contient que des ventes');

	}

	/** Un reste qui mêle vraiment les deux espèces le dit, et son pluriel est alors toujours juste. */
	public function testAMixedRemainderNamesBothSpecies(): void {

		$elements = array_merge(
			array_map(fn($id) => new \selling\Invoice(['id' => $id]), range(1, 4)),
			array_map(fn($id) => new \selling\Sale(['id' => $id]), range(1, 4))
		);

		$remainderSales = $this->getRemainder($this->render(array_map(fn($id) => new \selling\Sale(['id' => $id]), range(1, 8))));

		$this->assertTrue($this->getRemainder($this->render($elements)) !== $remainderSales, 'quatre de chaque : le reste mêle les deux');

	}

	/** Ce que le rendu annonce après les objets nommés. */
	private function getRemainder(string $rendered): string {

		$position = strrpos($rendered, '</div>');

		return trim(strip_tags(($position === FALSE) ? $rendered : substr($rendered, $position)));

	}

	/**
	 * ⚠️ La sélection de production, éprouvée par le rendu.
	 *
	 * `getReferents()` appelle `assertRead()` sur chaque objet nommé, donc `canRead()`, `acceptRead()`
	 * et `assertAll()` y déréférencent des propriétés — jusqu'au second niveau, `Shop::canRead()`
	 * étant appelé depuis `Sale::canRead()`. Une propriété absente de la sélection lève une
	 * `ElementException` et met l'écran en 500.
	 *
	 * Ce contrôle a existé sous une forme qui ne pouvait pas l'attraper : la fixture posait `shop`,
	 * `structure` et `shopShared` à la main, donc elle éprouvait le rendu et jamais la sélection. Le
	 * 2026-09-08, `shop` a disparu de `ResumeLib::selectReferentSale()` et trois écrans sont repassés
	 * en 500 pendant que la suite restait verte. La fixture est désormais **dérivée** de la
	 * sélection : elle ne pose que ce que la production charge, et ne peut plus être plus riche que
	 * la requête qu'elle prétend garder.
	 *
	 * Preuve d'échec : retirer une propriété d'un `selectReferent*()` rend ce fichier rouge sur
	 * l'`ElementException` qui la nomme.
	 */
	private function render(array $elements): string {

		$eStructure = \structure\Structure::model()->select(['id'])->whereId(\account\AccountingTest::STRUCTURE)->get();

		$selections = [
			\selling\Invoice::class => ResumeLib::selectReferentInvoice(),
			\selling\Sale::class => ResumeLib::selectReferentSale(),
			\invoicing\Invoicing::class => ResumeLib::selectReferentInvoicing(),
		];

		foreach($elements as $eElement) {
			$this->fill($eElement, $selections[$eElement::class], $eStructure);
		}

		$eRow = new \selling\Item();
		ResumeLib::applyReferents($eRow, $elements);

		return new \preaccounting\PreaccountingUi()->getReferents($eRow['cReferent']);

	}

	/**
	 * Pose sur l'élément ce que la sélection nomme, et rien d'autre.
	 *
	 * Une sous-sélection devient un élément délégué construit de la même façon, une délégation de
	 * collection une collection vide : le rendu ne descend dans aucune des deux, seul le
	 * déréférencement des propriétés scalaires et des éléments l'intéresse.
	 */
	private function fill(\Element $eElement, array $properties, \structure\Structure $eStructure): \Element {

		$model = $eElement::model();

		foreach($properties as $key => $value) {

			if(is_int($key)) {
				$property = $value;
			} else {
				$property = $key;
			}

			if(is_array($value)) {
				$class = $model->getPropertyToModule($property);
				$eElement[$property] = $this->fill(new $class(), $value, $eStructure);
				continue;
			}

			if(is_object($value)) {
				$eElement[$property] = new \Collection();
				continue;
			}

			if($property === 'id') {
				continue;
			}

			$eElement[$property] = $this->value($model, $property, $eStructure);

		}

		return $eElement;

	}

	/**
	 * Une valeur crédible par propriété.
	 *
	 * `visible` et `shopShared` sont les deux seules qui ne peuvent pas être quelconques : la
	 * première porte `Invoicing::acceptRead()`, la seconde ouvre dans `Sale::canRead()` la branche
	 * qui descend dans la boutique — c'est-à-dire le second niveau d'`expects()` que ce fichier
	 * garde. Le parc ne produit pas ce cas : 0 vente `shopShared` sur 269.
	 */
	private function value(\ModuleModel $model, string $property, \structure\Structure $eStructure) {

		if($property === 'structure') {
			return $eStructure;
		}

		if($property === 'visible' or $property === 'shopShared') {
			return TRUE;
		}

		if($property === 'status') {
			return \selling\Invoice::CONFIRMED;
		}

		$class = $model->getPropertyToModule($property);

		if($class !== NULL) {
			return new $class();
		}

		if($model->getPropertyType($property) === 'bool') {
			return FALSE;
		}

		return 'x';

	}

}
?>
