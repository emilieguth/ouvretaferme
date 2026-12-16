<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Une composition est une vente, que `Sale::acceptCreate()` refuse à une structure qui n'a pas répondu
 * à la question de la TVA. La fiche d'un produit composé ne propose donc pas de la créer à cette
 * structure : elle lui pose la question à la place. Avant, « Nouvelle composition » et « Ajouter la
 * composition du moment » menaient au formulaire de création, qui levait « can not validate
 * acceptCreate » (structure de dev 13139, 25/11 et 27/11).
 *
 * Lit deux structures du décor des tests (`FixtureLib::DECOR`), dont la réponse est posée dans une
 * transaction annulée : F3 sans réponse, F2 non redevable.
 *
 * Lancement : dev/test package=selling file=CompositionVat
 */
class CompositionVatTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const STRUCTURE_UNANSWERED = \structure\FixtureLib::F3;
	const STRUCTURE_ANSWERED = \structure\FixtureLib::F2;

	protected function getTransactionModel(): \ModuleModel {
		return \structure\Configuration::model();
	}

	public function setUp(): void {

		parent::setUp();

		foreach([
			self::STRUCTURE_UNANSWERED => NULL,
			self::STRUCTURE_ANSWERED => FALSE,
		] as $structureId => $hasVat) {

			\structure\Configuration::model()
				->whereStructure($structureId)
				->update(['hasVat' => $hasVat]);

		}

	}

	private function composition(int $structureId): \product\Product {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($structureId)
			->get();

		// Le produit, sa vente et son menu se lisent sous leur structure, comme la page du produit
		$this->openStructure($eStructure);

		return new \product\Product([
			'id' => 1,
			'structure' => $eStructure,
			'profile' => \product\Product::COMPOSITION,
			'name' => 'Panier',
			'cSaleComposition' => new \Collection()
		]);

	}

	private function panel(\product\Product $eProduct): string {
		return ProductUi::getTabsBefore($eProduct)[0]['panel'];
	}

	public function testUnansweredVatOffersNoComposition(): void {

		$eProduct = $this->composition(self::STRUCTURE_UNANSWERED);

		$this->assertTrue($eProduct['structure']['isLegal'], 'prémisse : la structure est juridique');
		$this->assertFalse(new Sale(['structure' => $eProduct['structure']])->acceptCreate(), 'prémisse : la vente est refusée sans réponse sur la TVA');

		$panel = $this->panel($eProduct);
		$this->assertFalse(str_contains($panel, 'compositionOf='), 'aucun lien vers le formulaire de composition');
		$this->assertTrue(str_contains($panel, 'Informations requises par rapport à la TVA pour votre structure'), 'la question de la TVA à la place');

	}

	public function testAnsweredVatOffersComposition(): void {

		$eProduct = $this->composition(self::STRUCTURE_ANSWERED);

		$this->assertTrue(new Sale(['structure' => $eProduct['structure']])->acceptCreate(), 'prémisse : la vente est acceptée');

		$panel = $this->panel($eProduct);
		$this->assertTrue(str_contains($panel, 'compositionOf=1'), 'le bouton mène à la composition');
		$this->assertFalse(str_contains($panel, 'Informations requises par rapport à la TVA'), 'aucune question de TVA');

	}

}
