<?php
namespace quotation;

require_once __DIR__.'/QuotationBaseFixture.php';

/**
 * Le référentiel contre lequel le journal se juge (`QuotationJournalLib::getMap()`) est la base :
 * les cotations actives sans communauté, avec leur rayon écrit comme au journal.
 *
 * Se tromper ici fait passer une décision pour portée alors que la base ne la porte pas, et
 * journalPurge la retire du journal : elle ne se rejoue plus jamais en production. Une cotation
 * de groupe ou désactivée qui entrerait au référentiel porterait les alias d'un autre.
 *
 * Chaque méthode pose ses cotations dans sa transaction, et la filière de Ouvretaferme qui les range quand la
 * base ne la porte pas (`QuotationBaseFixture`).
 *
 * Lancement : dev/test package=quotation file=JournalMap
 */
class JournalMapTest extends \dev\TransactionTest {

	use QuotationBaseFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new QuotationModel();
	}

	/**
	 * Le rayon du journal est le nom de la constante, la base porte sa valeur : chaque valeur de
	 * l'enum a son nom, et ce nom est celui de sa constante, sans quoi une cotation serait jugée
	 * dans le rayon d'une autre.
	 */
	public function testEverySectorHasItsJournalName(): void {

		$values = Sector::model()->getPropertyEnum('sector');

		$constants = array_filter(
			new \ReflectionClass(Sector::class)->getConstants(),
			fn($value) => in_array($value, $values, TRUE)
		);

		$sectors = QuotationJournalLib::SECTORS;

		ksort($constants);
		ksort($sectors);

		$this->assertEquals($constants, $sectors, 'chaque rayon de l\'enum porte au journal le nom de sa constante');

	}

	public function testMapReadsTheBase(): void {

		$name = 'Cotation du journal '.uniqid();

		$this->createQuotation($name, Sector::NURSERY, Quotation::ACTIVE, ['plant essai journal']);
		$this->createQuotation($name.' désactivée', Sector::NURSERY, Quotation::INACTIVE, ['plant essai desactive']);

		$map = array_column(QuotationJournalLib::getMap(), NULL, 'name');

		$this->assertEquals([
			'name' => $name,
			'sector' => 'NURSERY',
			'months' => [4, 5],
			'aliases' => ['plant essai journal'],
		], $map[$name] ?? NULL, 'une cotation active sans communauté est au référentiel, son rayon écrit comme au journal');

		$this->assertFalse(isset($map[$name.' désactivée']), 'une cotation désactivée n\'est pas au référentiel');

		$journal = [
			[QuotationJournalLib::COTATION, 'tomate', $name, 'one'],
			[QuotationJournalLib::RAYON, 'tomate', $name, 'NURSERY'],
			[QuotationJournalLib::SAISON, 'tomate', $name, '4,5'],
			[QuotationJournalLib::ALIAS, 'tomate', $name, 'plant essai journal'],
			[QuotationJournalLib::ALIAS, 'tomate', $name.' désactivée', 'plant essai desactive'],
		];

		$this->assertEquals([$journal[4]], QuotationJournalLib::getUnapplied($journal, QuotationJournalLib::getMap()), 'ce que la base porte est appliqué, l\'alias d\'une cotation désactivée ne l\'est pas');

	}

	public function testCommunityQuotationsStayOut(): void {

		$name = 'Cotation de groupe du journal '.uniqid();

		$eStructureCommunity = \structure\StructureLib::getById(\structure\FixtureLib::G3);

		if($this->assertDecorPresent($eStructureCommunity->notEmpty(), 'le groupe G3 du décor') === FALSE) {
			return;
		}

		$this->createQuotation($name, Sector::VEGETABLE, Quotation::ACTIVE, ['essai groupe journal'], $eStructureCommunity);

		$map = array_column(QuotationJournalLib::getMap(), NULL, 'name');

		$this->assertFalse(isset($map[$name]), 'une cotation de groupe n\'est pas au référentiel de base');

	}

	/**
	 * Une saison écrite au journal se lit comme le champ de la saison : un mois hors de 1 à 12 la
	 * refuse. journalApply et cotation la lisent par getSeasonMonths(), et s'arrêtent sur NULL.
	 */
	public function testSeasonMonthsStayWithinTheYear(): void {

		$this->assertEquals([6, 7, 8], QuotationJournalLib::getSeasonMonths('8,6,7,6'), 'une saison se lit en mois rangés sans doublon');

		foreach(['0', '13', '6,13', '0,6', '-1', 'juin', '', ','] as $season) {
			$this->assertEquals(NULL, QuotationJournalLib::getSeasonMonths($season), 'la saison « '.$season.' » est refusée');
		}

	}

	/**
	 * Une ligne de saison refusée n'est jamais portée, même pour une cotation que la base ignore : sans
	 * quoi journalPurge la retirerait du journal comme appliquée.
	 */
	public function testRefusedSeasonStaysPending(): void {

		$name = 'Cotation de saison du journal '.uniqid();

		$this->createQuotation($name, Sector::VEGETABLE, Quotation::ACTIVE, []);

		$journal = [
			[QuotationJournalLib::SAISON, 'tomate', $name, '5,4'],
			[QuotationJournalLib::SAISON, 'tomate', $name, '4,5,13'],
			[QuotationJournalLib::SAISON, 'tomate', $name.' absente', '13'],
		];

		$this->assertEquals([$journal[1], $journal[2]], QuotationJournalLib::getPending($journal, QuotationJournalLib::getMap()), 'la saison portée est appliquée, une saison refusée ne l\'est jamais');

	}

	private function createQuotation(string $name, string $sector, string $status, array $aliases, \structure\Structure $eStructureCommunity = new \structure\Structure()): Quotation {

		$eSector = $this->getSectorBase($sector);

		$ePlant = \reference\Plant::model()
			->select(['id'])
			->whereFqn('tomate')
			->get();

		$eUnit = \product\Unit::model()
			->select(['id'])
			->whereStructure(NULL)
			->whereFqn('one')
			->get();

		$eQuotation = new Quotation([
			'community' => $eStructureCommunity,
			'sector' => $eSector,
			'plant' => $ePlant,
			'name' => $name,
			'unit' => $eUnit,
			'aliases' => $aliases,
			'seasonMonths' => [4, 5],
			'status' => $status,
		]);

		// Sans build() : il jugerait le nom, l'espèce et l'unité saisis, que le test fixe à des valeurs valides
		QuotationLib::create($eQuotation);

		return $eQuotation;

	}

}
?>
