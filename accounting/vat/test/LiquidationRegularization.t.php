<?php
namespace vat;

/**
 * La liquidation d'une déclaration qui régularise une période déjà déposée : une taxe omise en ligne 5B de la CA3 ou 4B
 * du 3517-AGR, une taxe déclarée en trop en ligne 2C ou 2B (BOI-TVA-DECLA-20-20-20-10, § 240 à 250). La structure passe
 * la pièce dans la période ouverte : 44571 au crédit contre le produit pour une omission, au débit pour un excédent.
 *
 * Ce que la liquidation doit écrire (règle relue le 2026-12-15) :
 * - une omission avec sa pièce solde le 44571 de la pièce contre le 44551, sans 658 ;
 * - un excédent avec sa pièce crédite le 44571 de la pièce, en contrepartie du crédit de TVA au 44567 ;
 * - sans pièce, la case n'a rien à solder : l'omission passe en charge (658), comme avant, et l'excédent en produit
 *   (758), au lieu d'une écriture refusée comme déséquilibrée.
 *
 * Chaque cas se joue en TVA sur les encaissements et en TVA sur les débits, où le 44571 d'une vente naît à la facture :
 * la pièce est la même dans les deux. Le livre des recettes ne liquide pas (Declaration::acceptAccount()).
 *
 * Décor : structure F5, rendue assujettie dans la transaction du test, rien ne persiste.
 */
class LiquidationRegularizationTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	private const INSUFFICIENT = [['707', 2.61, 'debit', 0.0], ['44571', 2.61, 'credit', 5.5]];
	private const EXCESS = [['44571', 2.61, 'debit', 5.5], ['707', 2.61, 'credit', 0.0]];

	public function testCa3InsufficientWithEntry(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::CASH, Declaration::CA3, '0602', self::INSUFFICIENT, ['44551' => -2.61, '44571' => 2.61]);
	}

	public function testCa3InsufficientWithEntryAccrual(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::ACCRUAL, Declaration::CA3, '0602', self::INSUFFICIENT, ['44551' => -2.61, '44571' => 2.61]);
	}

	public function testCa3InsufficientWithoutEntry(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::CASH, Declaration::CA3, '0602', [], ['44551' => -2.61, '658' => 2.61]);
	}

	public function testCa3InsufficientWithoutEntryAccrual(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::ACCRUAL, Declaration::CA3, '0602', [], ['44551' => -2.61, '658' => 2.61]);
	}

	public function testCa3ExcessWithEntry(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::CASH, Declaration::CA3, '0603', self::EXCESS, ['44567' => 2.61, '44571' => -2.61]);
	}

	public function testCa3ExcessWithEntryAccrual(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::ACCRUAL, Declaration::CA3, '0603', self::EXCESS, ['44567' => 2.61, '44571' => -2.61]);
	}

	public function testCa3ExcessWithoutEntry(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::CASH, Declaration::CA3, '0603', [], ['44567' => 2.61, '758' => -2.61]);
	}

	public function testCa3ExcessWithoutEntryAccrual(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::ACCRUAL, Declaration::CA3, '0603', [], ['44567' => 2.61, '758' => -2.61]);
	}

	public function testCa12aInsufficientWithEntry(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::CASH, Declaration::CA12A, '0602', self::INSUFFICIENT, ['44551' => -2.61, '44571' => 2.61]);
	}

	public function testCa12aInsufficientWithEntryAccrual(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::ACCRUAL, Declaration::CA12A, '0602', self::INSUFFICIENT, ['44551' => -2.61, '44571' => 2.61]);
	}

	public function testCa12aExcessWithEntry(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::CASH, Declaration::CA12A, '0603', self::EXCESS, ['44567' => 2.61, '44571' => -2.61]);
	}

	public function testCa12aExcessWithEntryAccrual(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::ACCRUAL, Declaration::CA12A, '0603', self::EXCESS, ['44567' => 2.61, '44571' => -2.61]);
	}

	public function testCa12aExcessWithoutEntry(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::CASH, Declaration::CA12A, '0603', [], ['44567' => 2.61, '758' => -2.61]);
	}

	public function testCa12aExcessWithoutEntryAccrual(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::ACCRUAL, Declaration::CA12A, '0603', [], ['44567' => 2.61, '758' => -2.61]);
	}

	/**
	 * Un 4457 sans vente liée qui ne porte pas de produit n'est pas une pièce de régularisation : un report à nouveau ou une
	 * liquidation repris d'un FEC ont cette forme. La case passe alors en charge, comme sans pièce.
	 */
	public function testCa3InsufficientIgnoresEntryWithoutProduct(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::CASH, Declaration::CA3, '0602', [['471', 2.61, 'debit', 0.0, NULL], ['44571', 2.61, 'credit', 5.5]], ['44551' => -2.61, '658' => 2.61], isSettled: FALSE);
	}

	public function testCa3InsufficientIgnoresEntryWithoutProductAccrual(): void {
		$this->assertLiquidation(\financialYear\FinancialYear::ACCRUAL, Declaration::CA3, '0602', [['471', 2.61, 'debit', 0.0, NULL], ['44571', 2.61, 'credit', 5.5]], ['44551' => -2.61, '658' => 2.61], isSettled: FALSE);
	}

	/**
	 * @param array<string, float> $expected Les lignes attendues, compte => montant signé (débit +, crédit -).
	 */
	private function assertLiquidation(string $accountingType, string $cerfa, string $field, array $piece, array $expected, bool $isSettled = TRUE): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}


		\structure\Structure::getConnected()->conf()['hasVat'] = TRUE;
		$this->setAdminOnline();

		$eFinancialYear = $this->getFinancialYear();
		$label = $cerfa.' '.$field.' '.$accountingType.($piece === [] ? ' sans pièce' : ' avec sa pièce');

		// Écrit sans FinancialYearLib::update() : le test veut exactement ce régime, que l'écran de l'exercice demanderait
		// par étapes, et la transaction de setUp() l'efface
		\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingMode' => \financialYear\FinancialYear::ACCOUNTING, 'accountingType' => $accountingType, 'vatSystem' => 'reel-normal', 'vatFrequency' => 'monthly']);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		[$from, $to] = ($cerfa === Declaration::CA12A)
			? [$eFinancialYear['startDate'], $eFinancialYear['endDate']]
			: [substr($eFinancialYear['endDate'], 0, 8).'01', $eFinancialYear['endDate']];

		$nonTaxableBefore = $this->getNonTaxable($cerfa, $from, $to, $eFinancialYear);

		if($piece !== []) {
			$this->insertPiece($piece, $eFinancialYear, $to);
		}

		// Le produit de la pièce corrige une vente déjà déclarée : il n'entre ni en E2 ni en F8 (ligne 02 du 3517-AGR)
		$this->assertEquals($nonTaxableBefore, $this->getNonTaxable($cerfa, $from, $to, $eFinancialYear), $label.' : opérations non imposables inchangées');

		$eDeclaration = $this->saveDeclaration($cerfa, $from, $to, $eFinancialYear, [$field => 2.61]);

		$generated = VatLib::generateOperationsFromDeclaration($this->getStructureAccounting(), $eDeclaration);

		$signed = $this->signedByAccount($generated['cOperation']);
		ksort($signed);
		ksort($expected);

		$this->assertEquals($expected, $signed, $label.' : lignes de la liquidation');
		$this->assertEquals(0.0, VatLib::getOperationsBalance($generated['cOperation']), $label.' : écriture équilibrée');

		// L'écriture passe réellement, là où l'excédent était refusé (Vat::createOperations.unbalanced)
		VatLib::createOperations($this->getStructureAccounting(), $eDeclaration, $eFinancialYear);

		if($isSettled) {
			$this->assertEquals(0.0, $this->balance($eFinancialYear, $from, '44571'), $label.' : le 44571 de la période est soldé');
		}

	}

	/**
	 * Une vente exonérée reste du chiffre d'affaires : la forme de la pièce (70 contre 4457, et rien d'autre) ne prend
	 * pas une vente, qui passe toujours contre un client, une banque ou une caisse.
	 */
	public function testExemptSaleStaysNonTaxable(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		\structure\Structure::getConnected()->conf()['hasVat'] = TRUE;
		$this->setAdminOnline();

		$eFinancialYear = $this->getFinancialYear();
		$from = substr($eFinancialYear['endDate'], 0, 8).'01';
		$to = $eFinancialYear['endDate'];

		$before = $this->getNonTaxable(Declaration::CA3, $from, $to, $eFinancialYear);
		$this->insertPiece([['411', 10.0, 'debit', 0.0, NULL], ['707', 10.0, 'credit', 0.0, \journal\Operation::VAT_0]], $eFinancialYear, $to);

		$this->assertEquals(round($before['0033'] - $before['0039'] + 10.0, 2), round(($after = $this->getNonTaxable(Declaration::CA3, $from, $to, $eFinancialYear))['0033'] - $after['0039'], 2), 'la vente exonérée entre en E2');

	}

	/** @return array{0033: float, 0039: float} */
	private function getNonTaxable(string $cerfa, string $from, string $to, \financialYear\FinancialYear $eFinancialYear): array {

		$class = CerfaLib::resolve($cerfa, (int)substr($from, 0, 4));
		$context = VatLib::getContext($this->getStructureAccounting(), $eFinancialYear, VatLib::getSearchForPeriod($from, $to), 2);
		$context['refundMinimum'] = 0;
		$data = $class::compute($context, [], 2);

		return ['0033' => (float)($data['0033'] ?? 0.0), '0039' => (float)($data['0039'] ?? 0.0)];

	}

	private function signedByAccount(\Collection $cOperation): array {

		$signed = [];

		foreach($cOperation as $eOperation) {
			$account = $eOperation['accountNumber'];
			$signed[$account] = round(($signed[$account] ?? 0.0) + ($eOperation['type'] === \journal\Operation::DEBIT ? $eOperation['amount'] : -$eOperation['amount']), 2);
		}

		return $signed;

	}

	private function saveDeclaration(string $cerfa, string $from, string $to, \financialYear\FinancialYear $eFinancialYear, array $input): Declaration {

		$class = CerfaLib::resolve($cerfa, (int)substr($from, 0, 4));
		$search = VatLib::getSearchForPeriod($from, $to);
		$context = VatLib::getContext($this->getStructureAccounting(), $eFinancialYear, $search, 2);
		$context['refundMinimum'] = 0;
		$data = $class::compute($context, $input, 2);

		$eDeclaration = new Declaration([
			'from' => $from, 'to' => $to, 'limit' => $to, 'status' => Declaration::DRAFT, 'cerfa' => $cerfa, 'cerfaYear' => (int)substr($from, 0, 4),
			'data' => $data, 'collectedData' => $data, 'financialYear' => $eFinancialYear, 'refundEvent' => NULL, 'expertMode' => FALSE,
			'createdBy' => $this->getUser(), 'updatedBy' => $this->getUser(),
		]);
		Declaration::model()->insert($eDeclaration);

		DeclarationLib::attachOperations($eDeclaration);
		$eDeclaration['status'] = Declaration::DECLARED;
		$eDeclaration['declaredAt'] = $to.' 12:00:00';
		$eDeclaration['accountedWithOperations'] = FALSE;
		$eDeclaration['liquidatedByClosing'] = FALSE;
		$eDeclaration['accountedAt'] = NULL;
		Declaration::model()->update($eDeclaration, ['status' => Declaration::DECLARED, 'declaredAt' => $eDeclaration['declaredAt']]);

		return $eDeclaration;

	}

	private function getUser(): \user\User {
		return \user\User::model()->select(['id'])->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))->get();
	}

	private function balance(\financialYear\FinancialYear $eFinancialYear, string $from, string $class): float {

		return round((float)\journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereDate('>=', $from)
			->whereAccountLabel('LIKE', $class.'%')
			->getValue(new \Sql('SUM(IF(type = "credit", amount, -amount))', 'float')), 2);

	}

	private function insertPiece(array $lines, \financialYear\FinancialYear $eFinancialYear, string $date): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as $line) {
			[$class, $amount, $type, $vatRate] = $line;
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear, 'accountNumber' => $class, 'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => $date, 'occurredAt' => $date, 'description' => 'Régularisation', 'document' => 'REGUL', 'documentDate' => $date,
				'amount' => $amount, 'type' => $type, 'vatRate' => $vatRate,
				// La ligne du 4457 sans règle, comme un import peut la laisser : la lecture de la pièce ne dépend pas de la règle
				'vatRule' => array_key_exists(4, $line) ? $line[4] : (str_starts_with($class, '4457') ? NULL : \journal\Operation::VAT_STD_COLLECTED),
				'vatAccountNumber' => NULL, 'operation' => new \journal\Operation(),
				'hash' => $hash, 'createdBy' => $this->getUser(),
			]);
			\journal\Operation::model()->insert($eOperation);
		}

	}

}
?>
