<?php
namespace vat;

/**
 * La TVA déductible que l'exercice reprend à ses à-nouveaux et qu'aucune déclaration n'a déduite
 * (VatLib::getOpeningDeductibleTax()), et sa liquidation.
 *
 * Ce que la règle doit rendre :
 * - le solde débiteur du 4456 aux à-nouveaux, tant qu'aucune écriture ne l'a soldé ;
 * - rien tant qu'une déclaration de l'exercice précédent attend sa liquidation, qui le soldera ;
 * - le reste seulement, une fois une écriture sans charge liée passée au crédit du 4456 (la charge 678 d'une TVA non
 *   déductible, PCG, art. 122-6 et 1141-2) ;
 * - rien au livre des recettes, où la TVA des achats reste sur le compte de la charge.
 *
 * Déduite en ligne 0059, elle solde le 4456 à la liquidation, sans produit au 758 : c'est une omission de déduction
 * (article 208 de l'annexe II au CGI), pas un écart entre le déclaré et la comptabilité.
 *
 * Chaque cas se joue en comptabilité de trésorerie et d'engagement, où les 4456 sont les mêmes.
 *
 * Décor : structure F5, dans la transaction du test, rien ne persiste.
 */
class OpeningDeductibleTaxTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	public function testOpeningDeductibleTax(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAdminOnline();

		// Les 4456 existent en trésorerie comme à l'engagement : les deux comptabilités se parcourent
		foreach([\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL] as $accountingType) {
			$this->eachRegime(fn(string $accountingMode, bool $hasVat) => $this->assertOpening($accountingType, $accountingMode, $hasVat));
		}

	}

	private function assertOpening(string $accountingType, string $accountingMode, bool $hasVat): void {

		$label = $accountingType.' '.$accountingMode.($hasVat ? ' assujettie' : ' non assujettie');

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

		$eFinancialYear = $this->getFinancialYear();

		// Écrit sans FinancialYearLib::update() : le test veut exactement ce régime, que l'écran de l'exercice
		// demanderait par étapes, et la transaction de setUp() l'efface
		\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingMode' => $accountingMode, 'accountingType' => $accountingType, 'vatSystem' => 'reel-normal', 'vatFrequency' => 'monthly']);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);
		$eFinancialYear = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

		$from = substr($eFinancialYear['endDate'], 0, 8).'01';
		$before = VatLib::getOpeningDeductibleTax($eFinancialYear, $from);

		$hash = $this->insertPiece([['44566', 100.0, 'debit'], ['890', 100.0, 'credit']], $eFinancialYear, $eFinancialYear['startDate'], isOpening: TRUE);

		$opening = VatLib::getOpeningDeductibleTax($eFinancialYear, $from);

		if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
			$this->assertEquals(0.0, $opening['amount'], $label.' : rien au livre des recettes');
			$this->deletePiece($hash);
			return;
		}

		// La règle ne lit que la comptabilité : l'assujettissement décide seulement si l'écran de la déclaration s'ouvre
		$this->assertEquals(round($before['amount'] + 100.0, 2), $opening['amount'], $label.' : le 4456 des à-nouveaux est signalé');
		$this->assertEquals(round(($before['byClass']['44566'] ?? 0.0) + 100.0, 2), $opening['byClass']['44566'], $label.' : sur le 44566 qui le porte');

		// Une déclaration de l'exercice précédent pas encore liquidée le soldera
		$eDeclarationPrevious = $this->insertDeclaration(date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 month')), date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day')), Declaration::DECLARED);
		$this->assertEquals(0.0, VatLib::getOpeningDeductibleTax($eFinancialYear, $from)['amount'], $label.' : rien tant que la déclaration précédente attend sa liquidation');
		Declaration::model()->delete($eDeclarationPrevious);

		// La TVA non déductible passée en charge
		$hashCharge = $this->insertPiece([['678', 40.0, 'debit'], ['44566', 40.0, 'credit']], $eFinancialYear, $from);
		$this->assertEquals(round($opening['amount'] - 40.0, 2), VatLib::getOpeningDeductibleTax($eFinancialYear, $from)['amount'], $label.' : la charge 678 retire sa part');

		$this->deletePiece($hashCharge);
		$this->deletePiece($hash);

	}

	/**
	 * Une déduction omise se reporte jusqu'au 31 décembre de la deuxième année qui suit l'omission (article 208, I de
	 * l'annexe II au CGI). Un exercice précédent qui reprend lui-même de la TVA déductible à ses à-nouveaux ne date pas
	 * le reste : la carte dit la condition au lieu de remplir la case.
	 */
	public function testDeadlineUndatedWhenPreviousYearCarriesOpeningTax(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAdminOnline();

		$eFinancialYear = $this->getFinancialYear();
		$from = substr($eFinancialYear['endDate'], 0, 8).'01';

		$hash = $this->insertPiece([['44566', 100.0, 'debit'], ['890', 100.0, 'credit']], $eFinancialYear, $eFinancialYear['startDate'], isOpening: TRUE);

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($eFinancialYearPrevious->empty()) {
			$report = VatLib::getOpeningDeductibleTaxReport($eFinancialYear, VatLib::getOpeningDeductibleTax($eFinancialYear, $from), ['0059' => 0.0], ['0059' => 0.0], 2);
			$this->assertEquals(NULL, $report['deadline'], 'sans exercice précédent, le reste ne se date pas');
		} else {
			$hashPrevious = $this->insertPiece([['44566', 50.0, 'debit'], ['890', 50.0, 'credit']], $eFinancialYearPrevious, $eFinancialYearPrevious['startDate'], isOpening: TRUE);
			$report = VatLib::getOpeningDeductibleTaxReport($eFinancialYear, VatLib::getOpeningDeductibleTax($eFinancialYear, $from), ['0059' => 0.0], ['0059' => 0.0], 2);
			$this->assertEquals(NULL, $report['deadline'], 'l\'exercice précédent reprend de la TVA à ses à-nouveaux : le reste ne se date pas');
			$this->deletePiece($hashPrevious);
		}

		$this->assertEquals(VatLib::getDeductionDeadlineFrom(new \Search()), $report['deadlineFrom'], 'la carte cite le premier jour du délai');

		$this->deletePiece($hash);

	}

	/**
	 * Le délai se compte en déclarations déposées, depuis l'omission la plus ancienne que l'exercice précédent puisse
	 * porter (article 208, I de l'annexe II au CGI), jamais depuis le jour où l'on remplit. Sur un exercice décalé du
	 * 01/12/2024 au 30/11/2025, une omission de décembre 2024 se déduit sur une déclaration déposée au plus tard le
	 * 31/12/2026 : la CA12 de l'exercice suivant, remplie en décembre 2026, la prend encore, déposée en 2027, non.
	 */
	public function testDeadlineCountsFromThePreviousYearStart(): void {

		$eFinancialYearShifted = new \financialYear\FinancialYear(['startDate' => '2024-12-01', 'endDate' => '2025-11-30']);
		$this->assertEquals('2026-12-31', VatLib::getOpeningDeductionDeadline($eFinancialYearShifted), 'exercice décalé : dépôt au plus tard le 31/12/2026');

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAdminOnline();

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($this->assertDecorPresent($eFinancialYearPrevious->notEmpty(), 'un exercice précédent à l\'exercice ouvert de F5') === FALSE) {
			return;
		}

		$from = substr($eFinancialYear['endDate'], 0, 8).'01';
		$hash = $this->insertPiece([['44566', 100.0, 'debit'], ['890', 100.0, 'credit']], $eFinancialYear, $eFinancialYear['startDate'], isOpening: TRUE);

		$deadline = VatLib::getOpeningDeductionDeadline($eFinancialYearPrevious);

		$this->setClock($deadline.' 12:00:00');
		$report = VatLib::getOpeningDeductibleTaxReport($eFinancialYear, VatLib::getOpeningDeductibleTax($eFinancialYear, $from), ['0059' => 0.0], ['0059' => 0.0], 2);

		// Le décor ne choisit pas les à-nouveaux de l'exercice précédent : un reste qui ne se date pas n'a pas de délai
		if($report['deadline'] !== NULL) {

			$this->assertEquals($deadline, $report['deadline'], 'le délai part du premier jour de l\'exercice précédent');
			$this->assertEquals(TRUE, $report['isWithinDeadline'], 'déposée le dernier jour, la déclaration déduit encore');

			$this->setClock(date('Y-m-d', strtotime($deadline.' + 1 day')).' 12:00:00');
			$report = VatLib::getOpeningDeductibleTaxReport($eFinancialYear, VatLib::getOpeningDeductibleTax($eFinancialYear, $from), ['0059' => 0.0], ['0059' => 0.0], 2);
			$this->assertEquals(FALSE, $report['isWithinDeadline'], 'le lendemain, plus de bouton');

		}

		$this->deletePiece($hash);

	}

	/**
	 * Déclarée en ligne 0059, la TVA des à-nouveaux solde le 44566 à la liquidation. Avant la correction, la case
	 * dépassait les omissions de la comptabilité et l'écart partait au 758.
	 */
	public function testLiquidationSettlesOpeningWithout758(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach([\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL] as $accountingType) {
			$this->assertLiquidation($accountingType);
		}

	}

	private function assertLiquidation(string $accountingType): void {

		\structure\Structure::getConnected()->conf()['hasVat'] = TRUE;
		$this->setAdminOnline();

		$eFinancialYear = $this->getFinancialYear();

		// Même raison que plus haut : le régime exact, effacé avec la transaction
		\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingMode' => \financialYear\FinancialYear::ACCOUNTING, 'accountingType' => $accountingType, 'vatSystem' => 'reel-normal', 'vatFrequency' => 'monthly']);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);
		$eFinancialYear = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

		$from = substr($eFinancialYear['endDate'], 0, 8).'01';
		$to = $eFinancialYear['endDate'];

		$hash = $this->insertPiece([['44566', 100.0, 'debit'], ['890', 100.0, 'credit']], $eFinancialYear, $eFinancialYear['startDate'], isOpening: TRUE);

		$opening = VatLib::getOpeningDeductibleTax($eFinancialYear, $from)['amount'];
		$this->assertTrue($opening >= 100.0, $accountingType.' : le reste couvre les 100 € des à-nouveaux');

		$eDeclarationWithout = $this->saveDeclaration($from, $to, $eFinancialYear, []);
		$without = $this->signedByAccount(VatLib::generateOperationsFromDeclaration($this->getStructureAccounting(), $eDeclarationWithout)['cOperation']);
		Declaration::model()->delete($eDeclarationWithout);

		$eDeclaration = $this->saveDeclaration($from, $to, $eFinancialYear, ['0059' => 100.0]);
		$cOperation = VatLib::generateOperationsFromDeclaration($this->getStructureAccounting(), $eDeclaration)['cOperation'];
		$with = $this->signedByAccount($cOperation);

		$this->assertEquals(round(($without['44566'] ?? 0.0) - 100.0, 2), $with['44566'] ?? 0.0, $accountingType.' : le 44566 est crédité des 100 € déduits');
		$this->assertEquals($without['758'] ?? 0.0, $with['758'] ?? 0.0, $accountingType.' : rien de plus au 758');
		$this->assertEquals($without['658'] ?? 0.0, $with['658'] ?? 0.0, $accountingType.' : rien de plus au 658');
		$this->assertEquals(0.0, VatLib::getOperationsBalance($cOperation), $accountingType.' : écriture équilibrée');

		Declaration::model()->delete($eDeclaration);
		$this->deletePiece($hash);

	}

	private function signedByAccount(\Collection $cOperation): array {

		$signed = [];

		foreach($cOperation as $eOperation) {
			$account = $eOperation['accountNumber'];
			$signed[$account] = round(($signed[$account] ?? 0.0) + ($eOperation['type'] === \journal\Operation::DEBIT ? $eOperation['amount'] : -$eOperation['amount']), 2);
		}

		return $signed;

	}

	private function insertDeclaration(string $from, string $to, string $status): Declaration {

		// Écrit sans DeclarationLib::create() : une déclaration d'une période passée, au statut voulu, que l'écran ferait
		// remplir puis déposer ; la transaction l'efface
		$eDeclaration = new Declaration([
			'from' => $from, 'to' => $to, 'limit' => $to, 'status' => $status, 'cerfa' => Declaration::CA3, 'cerfaYear' => (int)substr($from, 0, 4),
			'data' => [], 'collectedData' => [], 'financialYear' => $this->getFinancialYear(), 'refundEvent' => NULL, 'expertMode' => FALSE,
			'createdBy' => $this->getUser(), 'updatedBy' => $this->getUser(),
		]);
		Declaration::model()->insert($eDeclaration);

		return $eDeclaration;

	}

	private function saveDeclaration(string $from, string $to, \financialYear\FinancialYear $eFinancialYear, array $input): Declaration {

		$class = CerfaLib::resolve(Declaration::CA3, (int)substr($from, 0, 4));
		$context = VatLib::getContext($this->getStructureAccounting(), $eFinancialYear, VatLib::getSearchForPeriod($from, $to), 2);
		$context['refundMinimum'] = 0;
		$data = $class::compute($context, $input, 2);
		$collectedData = $class::compute($context, [], 2);

		// Même raison que insertDeclaration() : la déclaration déposée que l'écran ferait remplir
		$eDeclaration = new Declaration([
			'from' => $from, 'to' => $to, 'limit' => $to, 'status' => Declaration::DECLARED, 'cerfa' => Declaration::CA3, 'cerfaYear' => (int)substr($from, 0, 4),
			'data' => $data, 'collectedData' => $collectedData, 'financialYear' => $eFinancialYear, 'refundEvent' => NULL, 'expertMode' => FALSE,
			'declaredAt' => $to.' 12:00:00', 'accountedWithOperations' => FALSE, 'liquidatedByClosing' => FALSE,
			'createdBy' => $this->getUser(), 'updatedBy' => $this->getUser(),
		]);
		Declaration::model()->insert($eDeclaration);

		return $eDeclaration;

	}

	private function getUser(): \user\User {
		return \user\User::model()->select(['id'])->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))->get();
	}

	private function insertPiece(array $lines, \financialYear\FinancialYear $eFinancialYear, string $date, bool $isOpening = FALSE): string {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as [$class, $amount, $type]) {
			// Écrit sans OperationLib::create() : des lignes d'à-nouveaux et de correction telles qu'un import les pose, sans
			// charge liée, ce que la saisie refuserait sur une ligne de TVA ; la transaction les efface
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear, 'accountNumber' => $class, 'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => $date, 'occurredAt' => $date, 'description' => 'TVA des à-nouveaux', 'document' => 'AN', 'documentDate' => $date,
				'amount' => $amount, 'type' => $type, 'vatRate' => 0.0, 'vatRule' => NULL, 'isOpening' => $isOpening,
				'vatAccountNumber' => NULL, 'operation' => new \journal\Operation(),
				'hash' => $hash, 'createdBy' => $this->getUser(),
			]);
			\journal\Operation::model()->insert($eOperation);
		}

		return $hash;

	}

	private function deletePiece(string $hash): void {
		\journal\Operation::model()->whereHash($hash)->delete();
	}

}
?>
