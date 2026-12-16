<?php
namespace vat;

/**
 * L'onglet « Contrôle » de la déclaration de TVA à l'engagement (bout 31 de l'étude, lot 4, décision D17).
 *
 * Deux lectures que l'écran montre et que la déclaration ne calcule pas :
 * - la TVA en attente (`PendingLib::getBalances()`), soldes du 44588 et du 44589 à la fin de la
 *   période, derrière la porte de l'engagement ;
 * - la TVA saisie sans écriture liée (`VatLib::getUnlinkedOperations()`), lignes de 4456 ou de 4457
 *   avec un taux, sans lien, dont la pièce ne porte pas de compte d'attente, et lignes sans taux hors
 *   d'une pièce de liquidation, de 4456 au débit et de 4457 au crédit. Celle-ci se lit dans toutes les
 *   tenues.
 *
 * Les écritures sont posées à la main : l'import ne produit ni sous-compte d'attente, ni solde
 * inversé, ni ligne de TVA orpheline. Elles sont datées des bornes de l'exercice du jour et non du
 * jour, pour que les bornes de date se lisent le 1er janvier comme un autre jour.
 *
 * Lancement : dev/test package=vat file=VatCheckAccrual
 */
class VatCheckAccrualTest extends \preaccounting\FecFixtureTest {

	private const DOCUMENT = 'DECOR-TVA-31';

	/** Les quatre régimes : la TVA en attente ne se montre qu'à l'engagement, donc jamais au livre des recettes. */
	public function testBalancesAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_SELL_PENDING_CLASS, 20.00, \journal\Operation::CREDIT, \journal\Operation::VAT_HC, 0.0],
			[\account\AccountSetting::VAT_BUY_PENDING_CLASS, 8.13, \journal\Operation::DEBIT, \journal\Operation::VAT_HC, 0.0],
		]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);

			$expected = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => ['collected' => 20.00, 'deductible' => 8.13],
				\financialYear\FinancialYear::CASH_RECEIPTS => [],
			};

			$this->assertEquals($expected, $this->getBalances($this->getEndDate()), $label.' : la TVA en attente suit la tenue');

		});

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$this->assertEquals([], $this->getBalances($this->getEndDate()), 'comptabilité complète en trésorerie : porte close, rien à montrer même avec des écritures');

	}

	/** Chaque compte dans son sens normal, le sous-compte sous son compte, et le sens inverse en négatif. */
	public function testBalancesSides(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->assertEquals([], $this->getBalances($this->getEndDate()), 'la structure de référence ne porte aucune TVA en attente : les soldes lus sont ceux du décor');

		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_SELL_PENDING_CLASS, 20.00, \journal\Operation::CREDIT, \journal\Operation::VAT_HC, 0.0],
			[\account\AccountSetting::VAT_SELL_PENDING_CLASS, 5.00, \journal\Operation::DEBIT, \journal\Operation::VAT_HC, 0.0],
			[\account\AccountSetting::VAT_BUY_PENDING_CLASS, 8.13, \journal\Operation::DEBIT, \journal\Operation::VAT_HC, 0.0],
		]);

		$this->assertEquals(['collected' => 15.00, 'deductible' => 8.13], $this->getBalances($this->getEndDate()), 'collectée : crédit moins débit, déductible : débit moins crédit');

		$this->insertLines($this->getStartDate(), [
			['445881', 1.10, \journal\Operation::CREDIT, \journal\Operation::VAT_HC, 0.0],
			['445891', 2.20, \journal\Operation::DEBIT, \journal\Operation::VAT_HC, 0.0],
		]);

		$this->assertEquals(['collected' => 16.10, 'deductible' => 10.33], $this->getBalances($this->getEndDate()), 'un sous-compte se range sous son compte d\'attente');

		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_SELL_PENDING_CLASS, 50.00, \journal\Operation::DEBIT, \journal\Operation::VAT_HC, 0.0],
			[\account\AccountSetting::VAT_BUY_PENDING_CLASS, 10.33, \journal\Operation::CREDIT, \journal\Operation::VAT_HC, 0.0],
		]);

		$this->assertEquals(['collected' => -33.90, 'deductible' => 0.00], $this->getBalances($this->getEndDate()), 'un solde dans l\'autre sens sort négatif, et un compte soldé reste montré à côté de l\'autre');

		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_SELL_PENDING_CLASS, 33.90, \journal\Operation::CREDIT, \journal\Operation::VAT_HC, 0.0],
		]);

		$this->assertEquals([], $this->getBalances($this->getEndDate()), 'deux soldes nuls : rien à montrer');

	}

	/** Le solde se lit à la date de fin de la période, dans l'exercice, à-nouveaux compris. */
	public function testBalancesBounds(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_SELL_PENDING_CLASS, 20.00, \journal\Operation::CREDIT, \journal\Operation::VAT_HC, 0.0],
		]);
		$this->insertLines($this->getEndDate(), [
			[\account\AccountSetting::VAT_SELL_PENDING_CLASS, 7.00, \journal\Operation::CREDIT, \journal\Operation::VAT_HC, 0.0],
		]);

		$this->assertEquals(['collected' => 20.00, 'deductible' => 0.00], $this->getBalances($this->getStartDate()), 'à la date d\'ouverture : l\'à-nouveau compte, la ligne de clôture pas encore');
		$this->assertEquals(['collected' => 27.00, 'deductible' => 0.00], $this->getBalances($this->getEndDate()), 'la borne est incluse');
		$this->assertEquals([], $this->getBalances(date('Y-m-d', strtotime($this->getStartDate().' - 1 DAY'))), 'avant l\'exercice : rien');

		$eFinancialYearOther = new \financialYear\FinancialYear(['id' => $this->getFinancialYear()['id'] + 1000]);

		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_SELL_PENDING_CLASS, 100.00, \journal\Operation::CREDIT, \journal\Operation::VAT_HC, 0.0],
		], eFinancialYear: $eFinancialYearOther);

		$this->assertEquals(['collected' => 27.00, 'deductible' => 0.00], $this->getBalances($this->getEndDate()), 'une écriture d\'un autre exercice ne compte pas');

	}

	/** La TVA saisie sans écriture liée se trouve dans les quatre régimes et dans les deux tenues : rien n'est derrière la porte. */
	public function testUnlinkedAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 81.26, \journal\Operation::DEBIT, \journal\Operation::VAT_STD_DEDUCTIBLE, 20.0],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, 81.26, \journal\Operation::CREDIT, NULL, 0.0],
		]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setRegime($accountingMode);

			$this->assertEquals([['44566', 81.26, 20.0]], $this->getUnlinked(), $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').' : la ligne seule est listée');

		});

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$this->assertEquals([['44566', 81.26, 20.0]], $this->getUnlinked(), 'comptabilité complète en trésorerie : listée aussi');

	}

	/** Le critère, cas par cas : ce qui est listé, et chacun des voisins qui ne l'est pas. */
	public function testUnlinkedCriteria(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->assertEquals([], $this->getUnlinked(), 'avant le décor : rien sous sa pièce');

		$flipsBefore = VatLib::getPendingFlipOperations($this->getSearchStartDay())->count();

		$eOperationCharge = $this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::CHARGE_ACCOUNT_CLASS.'0', 150.00, \journal\Operation::DEBIT, \journal\Operation::VAT_STD_DEDUCTIBLE, 20.0],
		])[0];

		// Liée à sa charge : le contrôle la lit déjà par sa base
		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 30.00, \journal\Operation::DEBIT, \journal\Operation::VAT_STD_DEDUCTIBLE, 20.0],
		], eOperationLinked: $eOperationCharge);

		// Sans taux : une écriture de liquidation de la TVA
		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 40.00, \journal\Operation::CREDIT, \journal\Operation::VAT_STD_DEDUCTIBLE, 0.0],
		]);

		// Le crédit de TVA à reporter n'est pas une TVA déductible
		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_CREDIT_CLASS, 50.00, \journal\Operation::DEBIT, \journal\Operation::VAT_STD_DEDUCTIBLE, 20.0],
		]);

		// Une bascule : sa pièce porte le compte d'attente, et la déclaration la lit
		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 12.00, \journal\Operation::DEBIT, \journal\Operation::VAT_STD_DEDUCTIBLE, 20.0],
			[\account\AccountSetting::VAT_BUY_PENDING_CLASS, 12.00, \journal\Operation::CREDIT, \journal\Operation::VAT_HC, 0.0],
		]);

		// Hors de la période
		$this->insertLines($this->getEndDate(), [
			[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 60.00, \journal\Operation::DEBIT, \journal\Operation::VAT_STD_DEDUCTIBLE, 20.0],
		]);

		$this->assertEquals([], $this->getUnlinked(), 'ligne liée, ligne sans taux, 44567, bascule, hors période : aucune n\'est listée');
		$this->assertEquals($flipsBefore + 1, VatLib::getPendingFlipOperations($this->getSearchStartDay())->count(), 'la bascule reste lue par la déclaration, et elle seule');

		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, 11.00, \journal\Operation::CREDIT, \journal\Operation::VAT_STD_COLLECTED, 5.5],
		]);
		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 81.26, \journal\Operation::DEBIT, \journal\Operation::VAT_STD_DEDUCTIBLE, 20.0],
		]);

		$this->assertEquals([['44571', 11.00, 5.5], ['44566', 81.26, 20.0]], $this->getUnlinked(), 'collectée et déductible, dans l\'ordre de saisie');

	}

	/** Sans taux, une TVA déductible au débit est listée, sauf dans une pièce qui liquide la TVA et aux à-nouveaux. */
	public function testUnlinkedWithoutRate(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$line = fn(string $class, float $amount, string $type) => [$class, $amount, $type, \journal\Operation::VAT_STD_DEDUCTIBLE, 0.0];
		$other = fn(string $class, float $amount, string $type) => [$class, $amount, $type, NULL, 0.0];

		// Les pièces qui liquident la TVA ou en défont la liquidation : à décaisser, crédit à reporter, à régulariser
		foreach([\account\AccountSetting::VAT_DEBIT_CLASS, \account\AccountSetting::VAT_CREDIT_CLASS, \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS] as $class) {
			$this->insertLines($this->getStartDate(), [
				$line(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 70.00, \journal\Operation::DEBIT),
				$other($class, 70.00, \journal\Operation::CREDIT),
			]);
		}

		// Aux à-nouveaux, la ligne est le solde d'un exercice précédent
		$eOperationOpening = $this->insertLines($this->getStartDate(), [
			$line(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 90.00, \journal\Operation::DEBIT),
		])[0];
		\journal\Operation::model()->update($eOperationOpening, ['isOpening' => TRUE]);

		// Au crédit, c'est ainsi que la liquidation solde le compte
		$this->insertLines($this->getStartDate(), [
			$line(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 40.00, \journal\Operation::CREDIT),
		]);

		// La TVA collectée au débit : une liquidation qui passe par le 445 sans sous-compte de liquidation, dont la
		// pièce ne se reconnaît pas autrement
		$this->insertLines($this->getStartDate(), [
			$other(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, 2954.72, \journal\Operation::DEBIT),
		]);
		$this->insertLines($this->getStartDate(), [
			$other(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, 80.00, \journal\Operation::CREDIT),
			$other(\account\AccountSetting::VAT_DEBIT_CLASS, 80.00, \journal\Operation::DEBIT),
		]);

		// La pièce d'une omission de TVA collectée, produit au débit contre le 44571 : la déclaration la compte en
		// régularisation
		$this->insertLines($this->getStartDate(), [
			$other(\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'1', 2.61, \journal\Operation::DEBIT),
			$other(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, 2.61, \journal\Operation::CREDIT),
		]);

		$this->assertEquals([], $this->getUnlinked(), 'liquidation, régularisation, à-nouveau, crédit, débit de TVA collectée, omission : aucune n\'est listée');

		// La TVA payée seule, puis celle d'un achat dont la charge est dans la pièce sans lui être liée
		$this->insertLines($this->getStartDate(), [
			$line(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 1019.33, \journal\Operation::DEBIT),
			$other(\account\AccountSetting::BANK_ACCOUNT_CLASS, 1019.33, \journal\Operation::CREDIT),
		]);
		$this->insertLines($this->getStartDate(), [
			$line(\account\AccountSetting::VAT_ASSET_CLASS, 22.38, \journal\Operation::DEBIT),
			$other(\account\AccountSetting::CHARGE_ACCOUNT_CLASS.'0', 111.90, \journal\Operation::DEBIT),
			$other(\account\AccountSetting::BANK_ACCOUNT_CLASS, 134.28, \journal\Operation::CREDIT),
		]);

		// Un import sans règle de TVA, et une règle qui n'est pas celle d'un achat
		$this->insertLines($this->getStartDate(), [
			$other(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 5.20, \journal\Operation::DEBIT),
			$other(\account\AccountSetting::BANK_ACCOUNT_CLASS, 5.20, \journal\Operation::CREDIT),
		]);
		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 6.30, \journal\Operation::DEBIT, \journal\Operation::VAT_HC, 0.0],
		]);

		// La TVA collectée d'une vente dont le produit est dans la pièce sans lui être lié, une fois avec la règle de
		// TVA, une fois sans, comme l'importe un FEC
		$this->insertLines($this->getStartDate(), [
			[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, 8.25, \journal\Operation::CREDIT, \journal\Operation::VAT_STD_COLLECTED, 0.0],
			$other(\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'1', 150.00, \journal\Operation::CREDIT),
			$other(\account\AccountSetting::BANK_ACCOUNT_CLASS, 158.25, \journal\Operation::DEBIT),
		]);
		$this->insertLines($this->getStartDate(), [
			$other(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, 3.23, \journal\Operation::CREDIT),
			$other(\account\AccountSetting::BANK_ACCOUNT_CLASS, 3.23, \journal\Operation::DEBIT),
		]);

		$this->assertEquals([['44566', 1019.33, 0.0], ['44562', 22.38, 0.0], ['44566', 5.20, 0.0], ['44571', 8.25, 0.0], ['44571', 3.23, 0.0]], $this->getUnlinked(), 'TVA payée seule, TVA non liée à sa charge ou à son produit, TVA sans règle');

	}

	private function getBalances(string $date): array {

		return PendingLib::getBalances($this->getFinancialYear(), $date);

	}

	/** Les lignes sans lien du premier jour de l'exercice, réduites au décor : [compte, montant, taux]. */
	private function getUnlinked(): array {

		return VatLib::getUnlinkedOperations($this->getSearchStartDay())
			->find(fn(\journal\Operation $eOperation) => $eOperation['document'] === self::DOCUMENT)
			->makeArray(fn(\journal\Operation $eOperation) => [$eOperation['accountNumber'], $eOperation['amount'], $eOperation['vatRate']]);

	}

	private function getSearchStartDay(): \Search {

		return VatLib::getSearchForPeriod($this->getStartDate(), $this->getStartDate());

	}

	private function getStartDate(): string {

		return $this->getFinancialYear()['startDate'];

	}

	private function getEndDate(): string {

		return $this->getFinancialYear()['endDate'];

	}

	/**
	 * Des écritures posées sous une même empreinte : [compte, montant, sens, règle, taux].
	 *
	 * @return \journal\Operation[]
	 */
	private function insertLines(string $date, array $lines, \journal\Operation $eOperationLinked = new \journal\Operation(), \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): array {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		if($eFinancialYear->empty()) {
			$eFinancialYear = $this->getFinancialYear();
		}

		$eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		$operations = [];

		foreach($lines as [$class, $amount, $type, $vatRule, $vatRate]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => $date,
				'description' => 'Écriture du décor de l\'écran de TVA',
				'document' => self::DOCUMENT,
				'documentDate' => $date,
				'amount' => $amount,
				'type' => $type,
				'vatRate' => $vatRate,
				'vatRule' => $vatRule,
				'vatAccountNumber' => NULL,
				'operation' => $eOperationLinked,
				'hash' => $hash,
				'createdBy' => $eUser,
			]);

			// Hors build() : seule la saisie (`OperationLib::prepareOperations()`, formulaire indexé et structure connectée) construit `vatRule`,
			// que `createFromValues()` ne construit pas, quand le cas pose la règle qu'il mesure. La transaction de la méthode emporte la ligne.
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

			$operations[] = $eOperation;

		}

		return $operations;

	}

}
?>
