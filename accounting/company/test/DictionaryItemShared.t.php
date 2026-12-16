<?php
namespace company;

/**
 * La nature du parc, recomptée à chaque geste d'une structure sur un article : au moins cinq structures,
 * seule en tête (CL-25, CL-26), sans les structures écartées ni la nature retirée par l'équipe (CL-38).
 *
 * Les voix sont celles de fermes installées que le test sème, consentantes sauf pour éprouver le
 * consentement, et une structure du décor est lue par son id pour en être écartée. Tout s'écrit en base
 * commune, dans la transaction de la méthode.
 *
 * Lancement : dev/test package=company file=DictionaryItemShared
 */
class DictionaryItemSharedTest extends \account\AccountingTest {

	/** Les fermes semées par la méthode en cours, consentantes ou non, dans l'ordre de leur semis. */
	private array $structures = [];

	public function setUp(): void {

		parent::setUp();

		$this->structures = [TRUE => [], FALSE => []];

	}

	public function testFiveStructuresShareTheNature(): void {

		$eDictionaryItem = $this->createItem();
		$cStructure = $this->getStructures(5);

		foreach($cStructure->slice(0, 4) as $eStructure) {
			$this->vote($eDictionaryItem, $eStructure, NatureLib::MOBILIER);
		}

		$this->assertEquals(NULL, $this->getShared($eDictionaryItem), 'sous cinq structures, aucune nature du parc (CL-26)');

		$this->vote($eDictionaryItem, $cStructure->last(), NatureLib::MOBILIER);

		$this->assertEquals(NatureLib::MOBILIER, $this->getShared($eDictionaryItem), 'la cinquième structure fait la nature du parc');

		DictionaryItemStructureLib::deleteByItem($cStructure->last(), $eDictionaryItem);
		DictionaryItemLib::synchronizeShared($eDictionaryItem);

		$this->assertEquals(NULL, $this->getShared($eDictionaryItem), 'une structure qui se retire la fait retomber sous cinq');

	}

	public function testTieSharesNothing(): void {

		$eDictionaryItem = $this->createItem();
		$cStructure = $this->getStructures(10);

		foreach($cStructure->slice(0, 5) as $eStructure) {
			$this->vote($eDictionaryItem, $eStructure, NatureLib::MOBILIER);
		}

		$this->assertEquals(NatureLib::MOBILIER, $this->getShared($eDictionaryItem));

		foreach($cStructure->slice(5, 5) as $eStructure) {
			$this->vote($eDictionaryItem, $eStructure, NatureLib::FOURNITURES_BUREAU);
		}

		$this->assertEquals(NULL, $this->getShared($eDictionaryItem), 'à égalité, aucune nature du parc (CL-25)');

	}

	public function testExcludedVotesDoNotCount(): void {

		$eDictionaryItem = $this->createItem();
		$cStructure = $this->getStructures(4);

		foreach($cStructure as $eStructure) {
			$this->vote($eDictionaryItem, $eStructure, NatureLib::MOBILIER);
		}

		$this->vote($eDictionaryItem, \structure\StructureLib::getById(\structure\FixtureLib::F1), NatureLib::MOBILIER);

		$this->assertEquals(NULL, $this->getShared($eDictionaryItem), 'une structure du décor ne compte pas');

		$eDictionaryItemRemoved = $this->createItem(removed: NatureLib::MOBILIER);

		foreach($this->getStructures(5) as $eStructure) {
			$this->vote($eDictionaryItemRemoved, $eStructure, NatureLib::MOBILIER);
		}

		$this->assertEquals(NULL, $this->getShared($eDictionaryItemRemoved), 'une nature retirée par l\'équipe ne revient jamais (CL-38)');

	}

	public function testVoteWithoutConsentDoesNotCount(): void {

		$eDictionaryItem = $this->createItem();

		foreach($this->getStructures(4) as $eStructure) {
			$this->vote($eDictionaryItem, $eStructure, NatureLib::MOBILIER);
		}

		$eStructure = $this->getStructures(1, consent: FALSE)->first();

		$this->vote($eDictionaryItem, $eStructure, NatureLib::MOBILIER);

		$this->assertEquals(NULL, $this->getShared($eDictionaryItem), 'une structure qui n\'a pas accepté le partage de ses données ne vote pas');

		$eStructure['consentData'] = TRUE;
		\structure\StructureLib::update($eStructure, ['consentData']);

		$this->assertEquals(NatureLib::MOBILIER, $this->getShared($eDictionaryItem), 'son accord recompte les articles qu\'elle a retenus');

		$eStructure['consentData'] = FALSE;
		\structure\StructureLib::update($eStructure, ['consentData']);

		$this->assertEquals(NULL, $this->getShared($eDictionaryItem), 'son retrait les recompte sans sa voix');

	}

	/**
	 * L'équipe retire la nature du parc et la rétablit (CL-38). Les structures qui l'avaient retenue
	 * elles-mêmes la gardent.
	 */
	public function testTeamRemovesThenRestores(): void {

		$eDictionaryItem = $this->createItem();
		$cStructure = $this->getStructures(5);

		foreach($cStructure as $eStructure) {
			$this->vote($eDictionaryItem, $eStructure, NatureLib::MOBILIER);
		}

		$eDictionaryItem = $this->getItem($eDictionaryItem);

		$this->assertTrue($eDictionaryItem->acceptRemove(), 'une nature du parc se retire');
		$this->assertFalse($eDictionaryItem->acceptRestore(), 'rien n\'est à rétablir');

		$fw = $this->buildRemoved($eDictionaryItem, NatureLib::FOURNITURES_BUREAU);

		$this->assertTrue($fw->has('DictionaryItem::natureRemoved.shared'), 'une fiche périmée ne retire pas une autre nature, lu : '.json_encode($fw->get()));

		$fw = $this->buildRemoved($eDictionaryItem, NatureLib::MOBILIER);

		$this->assertTrue($fw->ok(), 'la nature montrée se retire, lu : '.json_encode($fw->get()));

		DictionaryItemLib::remove($eDictionaryItem);

		$eDictionaryItem = $this->getItem($eDictionaryItem);

		$this->assertEquals(NatureLib::MOBILIER, $eDictionaryItem['natureRemoved']);
		$this->assertEquals(NULL, $eDictionaryItem['natureShared'], 'le parc se recompte sans la nature retirée');
		$this->assertEquals(5, DictionaryItemStructure::model()->whereItem($eDictionaryItem)->whereNature(NatureLib::MOBILIER)->count(), 'les structures qui l\'avaient retenue la gardent');
		$this->assertFalse($eDictionaryItem->acceptRemove(), 'plus rien à retirer');
		$this->assertTrue($eDictionaryItem->acceptRestore());

		$this->vote($eDictionaryItem, $this->getStructures(6)->last(), NatureLib::MOBILIER);

		$this->assertEquals(NULL, $this->getShared($eDictionaryItem), 'une sixième structure ne la fait pas revenir (CL-38)');

		$fw = $this->buildRemoved($eDictionaryItem, NULL);

		$this->assertTrue($fw->has('DictionaryItem::natureRemoved.shared'), 'une nature vide ne rétablit pas, rétablir passe par `restore()`, lu : '.json_encode($fw->get()));

		DictionaryItemLib::restore($eDictionaryItem);

		$eDictionaryItem = $this->getItem($eDictionaryItem);

		$this->assertEquals(NULL, $eDictionaryItem['natureRemoved']);
		$this->assertEquals(NatureLib::MOBILIER, $eDictionaryItem['natureShared'], 'rétablie, la nature revient avec les voix du parc');

	}

	private function buildRemoved(DictionaryItem $eDictionaryItem, ?string $nature): \FailWatch {

		$fw = new \FailWatch();

		$eDictionaryItem->build(['natureRemoved'], ['natureRemoved' => $nature]);

		return $fw;

	}

	private function getItem(DictionaryItem $eDictionaryItem): DictionaryItem {

		return DictionaryItem::model()
			->select(['id', 'natureShared', 'natureDecided', 'natureRemoved'])
			->whereId($eDictionaryItem)
			->get();

	}

	private function createItem(?string $removed = NULL): DictionaryItem {

		$eDictionaryItem = new DictionaryItem([
			'siren' => '9'.str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
			'direction' => DictionaryItem::IN,
			'itemKey' => 'chaise-pliante',
			'itemName' => 'Chaise pliante',
			'sellerName' => 'Vendeur du décor',
			'status' => DictionaryItem::CLASSIFIED,
			'natureRemoved' => $removed,
		]);

		// Sans build() : la nature retirée vient de l'équipe, que le test pose telle quelle
		DictionaryItemLib::createIgnore($eDictionaryItem);

		return $eDictionaryItem;

	}

	/**
	 * Des fermes installées, que le vote compte quand elles consentent : semées par la méthode, et non
	 * lues dans la base, où une installation tirée de la copie publique n'a aucune ferme installée hors
	 * du décor, que le vote écarte. Un second appel rend les mêmes en tête et sème ce qui manque.
	 *
	 * Insertion directe, sans `StructureLib::create()` qui crée une base qu'aucune transaction n'annule :
	 * le vote ne lit de la structure que son type, sa catégorie et son consentement.
	 */
	private function getStructures(int $number, bool $consent = TRUE): \Collection {

		for($position = count($this->structures[$consent]) + 1; $position <= $number; $position++) {

			$eStructure = new \structure\Structure([
				'name' => 'Décor dictionnaire '.($consent ? 'consentante' : 'sans consentement').' '.$position,
				'legalEmail' => 'decor.dictionnaire@example.org',
				'type' => \structure\Structure::PRODUCER,
				'producerType' => \structure\Structure::REAL,
				'consentData' => $consent ? TRUE : NULL,
			]);

			\structure\Structure::model()->insert($eStructure);

			$this->structures[$consent][] = $eStructure;

		}

		return new \Collection(array_slice($this->structures[$consent], 0, $number));

	}

	/** Le geste d'une structure, tel que `DictionaryItemLib::learn()` l'écrit avant de recompter. */
	private function vote(DictionaryItem $eDictionaryItem, \structure\Structure $eStructure, string $nature): void {

		DictionaryItemStructureLib::save(new DictionaryItemStructure([
			'item' => $eDictionaryItem,
			'structure' => $eStructure,
			'nature' => $nature,
		]));

		DictionaryItemLib::synchronizeShared($eDictionaryItem);

	}

	private function getShared(DictionaryItem $eDictionaryItem): ?string {

		return DictionaryItem::model()
			->select(['natureShared'])
			->whereId($eDictionaryItem)
			->get()['natureShared'];

	}

}
?>
