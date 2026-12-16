<?php
namespace quotation;

require_once __DIR__.'/QuotationBaseFixture.php';

/**
 * Une cotation en pause ne compte plus comme un prix propre de la structure, à partir du jour
 * où la pause vaut (`ResultLib::getOwnQuotations()`, `ResultLib::addOwnPrices()`).
 *
 * Signalé le 21/11/2026 : un produit qu'une structure ne transmettait plus restait dans ses
 * podiums, parce que la pause laisse le prix en base.
 *
 * Les deux cotations sont des cotations de base, posées dans la transaction quand la base n'en porte
 * pas (`QuotationBaseFixture`).
 *
 * Lancement : dev/test package=quotation file=OwnPaused
 */
class OwnPausedTest extends \dev\TransactionTest {

	use QuotationBaseFixture;

	private const STRUCTURE = 999631;
	private const STRUCTURE_OTHER = 999632;

	// Une pause posée ce jour-là vaut à partir du 13 (`PauseLib::getStartsAt()`).
	private const NOW = '2026-06-15 12:00:00';
	private const BEFORE = '2026-06-12';
	private const STARTS = '2026-06-13';
	private const AFTER = '2026-06-15';

	protected function getTransactionModel(): \ModuleModel {
		return Quotation::model();
	}

	private function seedPrice(\structure\Structure $eStructure, Quotation $eQuotation, string $type, float $price): void {

		// Sans `build()`, qui vérifierait un prix posté : le décor pose un prix que la saisie
		// accepterait, et rien n'est posté ici.
		SuggestionLib::create(new Suggestion([
			'structure' => $eStructure,
			'quotation' => $eQuotation,
			'type' => $type,
			'startsAt' => '2026-06-01',
			'endsAt' => '2026-06-30',
			'price' => $price,
		]));

	}

	/**
	 * Les prix propres lus à une date, sur une collection neuve : `addOwnPrices()` écrit sur
	 * les éléments qu'il reçoit.
	 */
	private function readOwn(\structure\Structure $eStructure, \Collection $cQuotation, string $date): array {

		$cQuotationRead = new \Collection();

		foreach($cQuotation as $eQuotation) {
			$cQuotationRead[$eQuotation['id']] = new Quotation(['id' => $eQuotation['id']]);
		}

		ResultLib::addOwnPrices($cQuotationRead, $eStructure, $date);

		$prices = [];

		foreach($cQuotationRead as $eQuotation) {
			$prices[$eQuotation['id']] = [$eQuotation['ownPrivate'], $eQuotation['ownPro']];
		}

		return $prices;

	}

	private function readOwnQuotations(\structure\Structure $eStructure, string $date): array {

		// Une cotation y revient une fois par circuit où elle a un prix.
		$quotations = array_values(array_unique(ResultLib::getOwnQuotations($eStructure, $date)));

		sort($quotations);

		return $quotations;

	}

	private function getDecor(): array {

		$cQuotation = $this->getQuotationsBaseActive(2);

		$this->setClock(self::NOW);

		$eStructure = new \structure\Structure(['id' => self::STRUCTURE]);

		$eQuotationPaused = $cQuotation->first();
		$eQuotationKept = $cQuotation->find(fn(Quotation $eQuotation) => $eQuotation->is($eQuotationPaused) === FALSE)->first();

		$this->seedPrice($eStructure, $eQuotationPaused, Suggestion::PRIVATE, 6.0);
		$this->seedPrice($eStructure, $eQuotationPaused, Suggestion::PRO, 4.0);
		$this->seedPrice($eStructure, $eQuotationKept, Suggestion::PRIVATE, 3.0);

		return [$eStructure, $cQuotation, $eQuotationPaused, $eQuotationKept];

	}

	public function testWithoutPauseThePriceCounts(): void {

		[$eStructure, $cQuotation, $eQuotationPaused, $eQuotationKept] = $this->getDecor();

		$this->assertEquals($cQuotation->getIds(), $this->readOwnQuotations($eStructure, self::AFTER), 'sans pause, les deux cotations sont les siennes');
		$this->assertEquals([6.0, 4.0], $this->readOwn($eStructure, $cQuotation, self::AFTER)[$eQuotationPaused['id']], 'et ses deux prix se lisent');

	}

	public function testPauseCountsFromItsStartDate(): void {

		[$eStructure, $cQuotation, $eQuotationPaused, $eQuotationKept] = $this->getDecor();

		PauseLib::setPaused($eStructure, $eQuotationPaused, TRUE);

		$this->assertEquals(self::STARTS, PauseLib::getByStructure($eStructure)[$eQuotationPaused['id']], 'le décor : la pause vaut à partir du 13');

		foreach([self::STARTS, self::AFTER] as $date) {

			$this->assertEquals([$eQuotationKept['id']], $this->readOwnQuotations($eStructure, $date), 'en pause le '.$date.', la cotation n\'est plus la sienne');

			$prices = $this->readOwn($eStructure, $cQuotation, $date);

			$this->assertEquals([NULL, NULL], $prices[$eQuotationPaused['id']], 'et aucun de ses deux prix ne se lit le '.$date);
			$this->assertEquals([3.0, NULL], $prices[$eQuotationKept['id']], 'l\'autre cotation garde le sien le '.$date);

		}

	}

	public function testPauseDoesNotCountBeforeItsStartDate(): void {

		[$eStructure, $cQuotation, $eQuotationPaused, $eQuotationKept] = $this->getDecor();

		PauseLib::setPaused($eStructure, $eQuotationPaused, TRUE);

		$this->assertEquals($cQuotation->getIds(), $this->readOwnQuotations($eStructure, self::BEFORE), 'la veille de sa prise d\'effet, la cotation est encore la sienne');
		$this->assertEquals([6.0, 4.0], $this->readOwn($eStructure, $cQuotation, self::BEFORE)[$eQuotationPaused['id']], 'et ses prix se lisent');

	}

	public function testPauseOfAnotherStructureChangesNothing(): void {

		[$eStructure, $cQuotation, $eQuotationPaused, $eQuotationKept] = $this->getDecor();

		PauseLib::setPaused(new \structure\Structure(['id' => self::STRUCTURE_OTHER]), $eQuotationPaused, TRUE);

		$this->assertEquals($cQuotation->getIds(), $this->readOwnQuotations($eStructure, self::AFTER), 'la pause d\'une autre structure ne retire rien');
		$this->assertEquals([6.0, 4.0], $this->readOwn($eStructure, $cQuotation, self::AFTER)[$eQuotationPaused['id']], 'ni aucun prix');

	}

	public function testPausedPriceStaysInTheInputScreen(): void {

		[$eStructure, , $eQuotationPaused] = $this->getDecor();

		PauseLib::setPaused($eStructure, $eQuotationPaused, TRUE);

		$cQuotationInput = SuggestionLib::getByStructure($eStructure);

		if($this->assertDecorPresent($cQuotationInput->offsetExists($eQuotationPaused['id']), 'la cotation proposée à la saisie d\'une structure sans filière choisie') === FALSE) {
			return;
		}

		$eQuotationInput = $cQuotationInput[$eQuotationPaused['id']];

		$this->assertTrue($eQuotationInput['paused'], 'la saisie montre la cotation en pause, pour qu\'on puisse la reprendre');
		$this->assertEquals(self::STARTS, $eQuotationInput['pausedSince'], 'avec sa date de prise d\'effet');
		$this->assertEquals(6.0, (float)$eQuotationInput['eQuotationSuggestionPrivate']['price'], 'et son prix particulier');
		$this->assertEquals(4.0, (float)$eQuotationInput['eQuotationSuggestionPro']['price'], 'et son prix professionnel');

	}

	public function testResumeGivesThePriceBack(): void {

		[$eStructure, $cQuotation, $eQuotationPaused, $eQuotationKept] = $this->getDecor();

		PauseLib::setPaused($eStructure, $eQuotationPaused, TRUE);

		$this->assertEquals([$eQuotationKept['id']], $this->readOwnQuotations($eStructure, self::AFTER), 'le témoin : la pause retire la cotation');

		PauseLib::setPaused($eStructure, $eQuotationPaused, FALSE);

		$this->assertEquals($cQuotation->getIds(), $this->readOwnQuotations($eStructure, self::AFTER), 'reprise, la cotation revient');
		$this->assertEquals([6.0, 4.0], $this->readOwn($eStructure, $cQuotation, self::AFTER)[$eQuotationPaused['id']], 'avec ses deux prix, que la pause n\'avait pas effacés');

	}

}
?>
