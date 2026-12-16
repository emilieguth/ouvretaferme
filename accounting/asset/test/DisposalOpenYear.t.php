<?php
namespace asset;

/**
 * Une sortie se date dans n'importe quel exercice ouvert (chantier cession-immo, lot L21, arbitrage du
 * 20/10/2026) : l'exercice N se clôt souvent pendant que N + 1 est déjà ouvert, et la cession de N y reste
 * à enregistrer. Ses écritures vont dans l'exercice de sa date, pas dans celui du jour. Un exercice déjà
 * clôturé une fois n'en reçoit plus, même rouvert (lot L22, `Asset::endedDate.closed`), et le panneau Céder
 * prend ses bornes et sa date par défaut sur l'exercice consulté, à défaut sur l'exercice ouvert du jour,
 * à défaut sur le dernier ouvert, chacun s'il n'a jamais été clôturé. Sans aucun, il le dit et n'a pas de
 * formulaire.
 *
 * La fiche est un titre, sans plan d'amortissement : sa sortie n'écrit pas de dotation, et le cas ne lit
 * que la date et l'exercice de ses écritures.
 *
 * Décor : F1, celui de `SaleFixtureTest`, exercices 2025, 2026 et 2027. Le jour est figé au 01/07/2026,
 * dans l'exercice 2026, et le cas ouvre, clôt ou rouvre ces exercices dans sa transaction.
 *
 * Lancement : dev/test package=asset file=DisposalOpenYear
 */
class DisposalOpenYearTest extends SaleFixtureTest {

	private const TODAY = '2026-07-01';

	/** Dans l'exercice 2025 du décor. */
	private const ENDED_DATE_PREVIOUS = '2025-12-15';

	/** La date d'une clôture déjà jouée, que la réouverture laisse sur l'exercice. */
	private const CLOSE_DATE = '2026-03-31';

	/** Les exercices que le cas ouvre ou clôt sont mémoïsés par structure, au-delà de la transaction qui les défait. */
	public function tearDown(): void {

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		parent::tearDown();

	}

	public function testDisposalInAnOpenPreviousYearIsWrittenInIt(): void {

		$eFinancialYearPrevious = $this->getFinancialYearPrevious(\financialYear\FinancialYear::OPEN);

		if($eFinancialYearPrevious->empty()) {
			return;
		}

		$eAsset = $this->createTitle($eFinancialYearPrevious);

		$this->assertEquals(NULL, $this->getRefusal(fn() => AssetLib::disposeFromInput($eAsset, $this->titleInput(), sale: FALSE)), 'une sortie datée dans 2025, encore ouvert, passe alors que le jour est en 2026');

		$cOperation = \journal\Operation::model()
			->select(['date', 'financialYear'])
			->join(\journal\OperationAsset::model(), 'm1.id = m2.operation')
			->where('m2.asset', $eAsset)
			->getCollection();

		$this->assertTrue($cOperation->notEmpty(), 'la sortie écrit ses écritures');
		$this->assertEquals([$eFinancialYearPrevious['id']], array_values(array_unique($cOperation->getColumnCollection('financialYear')->getIds())), 'toutes dans l\'exercice de sa date, et non dans celui du jour');
		$this->assertEquals([self::ENDED_DATE_PREVIOUS], array_values(array_unique($cOperation->getColumn('date'))), 'et à sa date');

	}

	public function testDisposalInAClosedYearIsRefused(): void {

		$eFinancialYearPrevious = $this->getFinancialYearPrevious(\financialYear\FinancialYear::OPEN);

		if($eFinancialYearPrevious->empty()) {
			return;
		}

		$eAsset = $this->createTitle($eFinancialYearPrevious);

		$this->setFinancialYearStatus($eFinancialYearPrevious, \financialYear\FinancialYear::CLOSE, self::CLOSE_DATE);

		$this->assertEquals('asset\\Asset::endedDate.financialYear', $this->getRefusal(fn() => AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->titleInput(), simulate: FALSE)), 'une sortie datée dans un exercice clos est refusée, par un message rattaché au champ');

	}

	public function testDisposalInAPreviousYearClosedOnceIsRefused(): void {

		$eFinancialYearPrevious = $this->getFinancialYearPrevious(\financialYear\FinancialYear::OPEN);

		if($eFinancialYearPrevious->empty()) {
			return;
		}

		$eAsset = $this->createTitle($eFinancialYearPrevious);

		$this->setFinancialYearStatus($eFinancialYearPrevious, \financialYear\FinancialYear::OPEN, self::CLOSE_DATE);

		$this->assertEquals('asset\\Asset::endedDate.closed', $this->getRefusal(fn() => AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->titleInput(), simulate: FALSE)), 'une sortie datée dans 2025, clôturé puis rouvert, est refusée, par un message rattaché au champ');

	}

	public function testPanelOfAnOpenPreviousYearStaysOnIt(): void {

		$eFinancialYearPrevious = $this->getFinancialYearPrevious(\financialYear\FinancialYear::OPEN);

		if($eFinancialYearPrevious->empty()) {
			return;
		}

		[$data] = $this->runDisposePage($this->createTitle($eFinancialYearPrevious), ['financialYear' => (string)$eFinancialYearPrevious['id']]);

		$this->assertEquals($eFinancialYearPrevious['id'], $data->eAsset['eFinancialYearDisposal']['id'], 'le panneau se règle sur l\'exercice consulté, ouvert');
		$this->assertEquals($eFinancialYearPrevious['endDate'], $data->endedDateDefault, 'et s\'ouvre sur sa dernière date, le jour tombant après lui');

	}

	public function testPanelOfAClosedYearFollowsTheOpenYearOfToday(): void {

		$eFinancialYearPrevious = $this->getFinancialYearPrevious(\financialYear\FinancialYear::OPEN);

		if($eFinancialYearPrevious->empty()) {
			return;
		}

		$eAsset = $this->createTitle($eFinancialYearPrevious);

		$this->setFinancialYearStatus($eFinancialYearPrevious, \financialYear\FinancialYear::CLOSE, self::CLOSE_DATE);

		[$data] = $this->runDisposePage($eAsset, ['financialYear' => (string)$eFinancialYearPrevious['id']]);

		$this->assertEquals($this->eFinancialYear()['id'], $data->eAsset['eFinancialYearDisposal']['id'], 'consulté clos, l\'exercice cède la place à l\'exercice ouvert du jour');
		$this->assertEquals(self::TODAY, $data->endedDateDefault, 'et le panneau s\'ouvre sur le jour');

	}

	public function testPanelOfAPreviousYearClosedOnceFollowsTheOpenYearOfToday(): void {

		$eFinancialYearPrevious = $this->getFinancialYearPrevious(\financialYear\FinancialYear::OPEN);

		if($eFinancialYearPrevious->empty()) {
			return;
		}

		$eAsset = $this->createTitle($eFinancialYearPrevious);

		$this->setFinancialYearStatus($eFinancialYearPrevious, \financialYear\FinancialYear::OPEN, self::CLOSE_DATE);

		[$data] = $this->runDisposePage($eAsset, ['financialYear' => (string)$eFinancialYearPrevious['id']]);

		$this->assertEquals($this->eFinancialYear()['id'], $data->eAsset['eFinancialYearDisposal']['id'], 'consulté rouvert après une clôture, l\'exercice cède la place à l\'exercice ouvert du jour');
		$this->assertEquals(self::TODAY, $data->endedDateDefault, 'et le panneau s\'ouvre sur le jour');

	}

	public function testPanelFollowsTheLastOpenYearNeverClosed(): void {

		$eFinancialYearPrevious = $this->getFinancialYearPrevious(\financialYear\FinancialYear::OPEN);
		$eFinancialYearNext = $this->getFinancialYearNext();

		if($eFinancialYearPrevious->empty() or $eFinancialYearNext->empty()) {
			return;
		}

		$eAsset = $this->createTitle($eFinancialYearPrevious);

		$this->setFinancialYearStatus($eFinancialYearPrevious, \financialYear\FinancialYear::OPEN, self::CLOSE_DATE);
		$this->setFinancialYearStatus($this->eFinancialYear(), \financialYear\FinancialYear::OPEN, self::CLOSE_DATE);

		[$data] = $this->runDisposePage($eAsset, ['financialYear' => (string)$eFinancialYearPrevious['id']]);

		$this->assertEquals($eFinancialYearNext['id'], $data->eAsset['eFinancialYearDisposal']['id'], 'le consulté et celui du jour déjà clôturés, le panneau se règle sur le dernier ouvert');
		$this->assertEquals($eFinancialYearNext['startDate'], $data->endedDateDefault, 'et s\'ouvre sur sa première date, le jour tombant avant lui');

	}

	public function testPanelWithoutAYearToReceiveTheDisposalSaysSo(): void {

		$eFinancialYearPrevious = $this->getFinancialYearPrevious(\financialYear\FinancialYear::OPEN);
		$eFinancialYearNext = $this->getFinancialYearNext();

		if($eFinancialYearPrevious->empty() or $eFinancialYearNext->empty()) {
			return;
		}

		$eAsset = $this->createTitle($eFinancialYearPrevious);

		$this->setFinancialYearStatus($eFinancialYearPrevious, \financialYear\FinancialYear::OPEN, self::CLOSE_DATE);
		$this->setFinancialYearStatus($this->eFinancialYear(), \financialYear\FinancialYear::OPEN, self::CLOSE_DATE);
		$this->setFinancialYearStatus($eFinancialYearNext, \financialYear\FinancialYear::OPEN, self::CLOSE_DATE);

		[$data, , $view] = $this->runDisposePage($eAsset, ['financialYear' => (string)$eFinancialYearPrevious['id']]);

		$this->assertTrue($data->eAsset['eFinancialYearDisposal']->empty(), 'tous les exercices ouverts déjà clôturés une fois, aucun ne reçoit la sortie');
		$this->assertEquals(':disposeClosed', $view, 'et le panneau le dit, sans formulaire');

	}

	// ----- Le décor -----

	/**
	 * L'exercice 2025 du décor, posé au statut demandé, le jour figé dans 2026. Vide quand le décor manque,
	 * le manque étant déjà compté.
	 */
	private function getFinancialYearPrevious(string $status): \financialYear\FinancialYear {

		if($this->requireDecor() === FALSE) {
			return new \financialYear\FinancialYear();
		}

		$this->setClock(self::TODAY.' 12:00:00');

		$eFinancialYearPrevious = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent($eFinancialYearPrevious->notEmpty(), 'l\'exercice 2025 sur la structure '.static::STRUCTURE) === FALSE) {
			return new \financialYear\FinancialYear();
		}

		$this->setFinancialYearStatus($eFinancialYearPrevious, $status, NULL);

		return $eFinancialYearPrevious;

	}

	/** L'exercice 2027 du décor, jamais clôturé. Vide quand le décor manque, le manque étant déjà compté. */
	private function getFinancialYearNext(): \financialYear\FinancialYear {

		$eFinancialYearNext = $this->findFinancialYearByYear('2027');

		if($this->assertDecorPresent($eFinancialYearNext->notEmpty(), 'l\'exercice 2027 sur la structure '.static::STRUCTURE) === FALSE) {
			return new \financialYear\FinancialYear();
		}

		$this->setFinancialYearStatus($eFinancialYearNext, \financialYear\FinancialYear::OPEN, NULL);

		return $eFinancialYearNext;

	}

	/**
	 * Le statut et la date de la dernière clôture, que la réouverture laisse en place : un exercice ouvert
	 * qui porte une `closeDate` a été clôturé une fois.
	 */
	private function setFinancialYearStatus(\financialYear\FinancialYear $eFinancialYear, string $status, ?string $closeDate): void {

		// Sans build() : la clôture et la réouverture d'un exercice passent par leurs écrans, qui écrivent
		// les à-nouveaux et les contrôles de fin d'exercice dont le cas n'a pas besoin. Seuls le statut et
		// la date de clôture sont lus.
		\financialYear\FinancialYear::model()->update($eFinancialYear, ['status' => $status, 'closeDate' => $closeDate]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eFinancialYear['status'] = $status;
		$eFinancialYear['closeDate'] = $closeDate;

	}

	private function createTitle(\financialYear\FinancialYear $eFinancialYear): Asset {

		$eAsset = self::asset($eFinancialYear, [
			'accountNumber' => '271',
			'accountLabel' => \account\AccountLabelLib::pad('271'),
			'acquisitionVat' => NULL,
			'description' => 'Titres 271',
			'value' => 1000.0,
			'acquisitionDate' => '2023-03-01',
			'startDate' => '2023-03-01',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
			'resumeDate' => $eFinancialYear['startDate'],
		]);

		return AssetLib::getById($eAsset['id']);

	}

	private function titleInput(): array {

		return $this->input([
			'endedDate' => self::ENDED_DATE_PREVIOUS,
			'amountSold' => '1200',
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]);

	}

}
?>
