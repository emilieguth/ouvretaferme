<?php
namespace journal;

/**
 * La facture saisie à la main (bout 24 de l'étude de la comptabilité à l'engagement).
 *
 * À l'engagement, une facture qui n'arrive pas par la facturation électronique se saisit dans
 * « Enregistrer une écriture » : la charge au débit, le 401 du tiers au crédit. Rien n'y est encore
 * payé, et le formulaire ne propose donc « Date de paiement » et « Mode de paiement » que si une
 * écriture de la pièce porte un compte financier de classe 5 (planche L1StsPZYmn8MXTFvc1PABR,
 * forme B arbitrée le 20/09/2026). Le formulaire masque les deux lignes, et ce fichier éprouve la
 * moitié que le formulaire ne peut pas tenir seul, un POST étant contournable :
 *  - à la création, une pièce sans compte financier n'enregistre ni date ni mode de paiement, même
 *    postés ; avec un compte financier, elle les garde ;
 *  - la règle suit la tenue de l'exercice et rien d'autre : en trésorerie, tout est gardé ;
 *  - une écriture ancienne que l'on modifie garde ce qu'elle portait ;
 *  - la facture ainsi saisie se lit dans la vue du tiers, où le bout 22 la lettrera ;
 *  - le FEC d'un exercice à l'engagement n'a pas de colonne DateRglt à remplir.
 *
 * La règle ne lit ni l'assujettissement à la TVA ni le régime : ce qui est parcouru ici, c'est la
 * tenue (engagement, trésorerie), seule lue par la porte.
 *
 * Lancement : dev/test package=journal file=PaymentFieldsAccrual
 */
class PaymentFieldsAccrualTest extends \bank\BankFixtureTest {

	const ACCOUNT_SUPPLIER = '401';
	const LABEL_SUPPLIER = '40100000';

	const ACCOUNT_CHARGE = '607';
	const LABEL_CHARGE = '60700000';

	const ACCOUNT_BANK = '512';
	const LABEL_BANK = '51200000';

	public function testInvoiceKeepsNoPaymentFieldsInAccrual(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach([
			\financialYear\FinancialYear::ACCRUAL => [NULL, NULL],
			\financialYear\FinancialYear::CASH => [$this->getDate(5), $this->getMethod()['id']],
		] as $accountingType => $expected) {

			$this->setAccountingType($accountingType);

			$cOperation = $this->postPiece(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER);

			$this->assertEquals(2, $cOperation->count(), 'tenue '.$accountingType.' : la facture est enregistrée, charge et fournisseur');

			foreach($cOperation as $eOperation) {

				$this->assertEquals(
					$expected,
					[$eOperation['paymentDate'], $eOperation['paymentMethod']['id'] ?? NULL],
					'tenue '.$accountingType.', compte '.$eOperation['accountLabel'].' : date et mode de paiement postés sur une pièce sans compte financier'
				);

			}

		}

	}

	public function testSettlementKeepsItsPaymentFieldsInAccrual(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$cOperation = $this->postPiece(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, self::ACCOUNT_BANK, self::LABEL_BANK);

		$this->assertEquals(2, $cOperation->count(), 'le chèque saisi à la main est enregistré, fournisseur et banque');

		foreach($cOperation as $eOperation) {

			$this->assertEquals(
				[$this->getDate(5), $this->getMethod()['id']],
				[$eOperation['paymentDate'], $eOperation['paymentMethod']['id'] ?? NULL],
				'compte '.$eOperation['accountLabel'].' : une pièce qui porte un compte financier garde sa date et son mode de paiement'
			);

		}

	}

	/**
	 * Une écriture saisie en trésorerie porte sa date de paiement. L'exercice passé à l'engagement, la
	 * corriger ne l'efface pas : le formulaire reposte ce qu'elle portait, en champs masqués.
	 */
	public function testUpdatingAnOldEntryKeepsWhatItCarried(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$cOperation = $this->postPiece(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER);

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		$input = $this->getInput(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER);
		$input['hash'] = $cOperation->first()['hash'];
		$input['id'] = array_values($cOperation->getIds());
		$input['description'] = [0 => 'TEST facture corrigée', 1 => 'TEST facture corrigée'];
		$input['document'] = [0 => $cOperation->first()['document'], 1 => $cOperation->first()['document']];

		$cOperationUpdated = OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update');

		$this->assertEquals(2, $cOperationUpdated->count(), 'la correction est acceptée');

		foreach($this->getByHash($cOperationUpdated->first()['hash']) as $eOperation) {

			$this->assertEquals('TEST facture corrigée', $eOperation['description'], 'compte '.$eOperation['accountLabel'].' : le libellé est corrigé');
			$this->assertEquals(
				[$this->getDate(5), $this->getMethod()['id']],
				[$eOperation['paymentDate'], $eOperation['paymentMethod']['id'] ?? NULL],
				'compte '.$eOperation['accountLabel'].' : la date et le mode de paiement d\'avant sont gardés'
			);

		}

	}

	/** La règle, seule : la porte, l'opération bancaire, puis les comptes de la pièce. */
	public function testRuleReadsTheGateThenTheAccounts(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$eCashflowEmpty = new \bank\Cashflow();

		foreach([
			'facture' => [[self::LABEL_CHARGE, self::LABEL_SUPPLIER], FALSE],
			'banque' => [[self::LABEL_SUPPLIER, self::LABEL_BANK], TRUE],
			'caisse' => [['53000000'], TRUE],
			'compte abrégé' => [['512'], TRUE],
			'ligne vierge' => [['', self::LABEL_CHARGE], FALSE],
			'aucune ligne' => [[], FALSE],
			'classe 4 qui contient un 5' => [['44566000', '45500000'], FALSE],
		] as $label => [$accountLabels, $expected]) {
			$this->assertEquals($expected, OperationLib::acceptPaymentFields($eFinancialYear, $eCashflowEmpty, $accountLabels), 'à l\'engagement, '.$label);
		}

		$this->assertTrue(OperationLib::acceptPaymentFields($eFinancialYear, new \bank\Cashflow(['id' => 1]), [self::LABEL_CHARGE]), 'depuis une opération bancaire, la date et le mode viennent de la banque : rien ne change');

		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$this->assertTrue(OperationLib::acceptPaymentFields($this->getFinancialYear(), $eCashflowEmpty, [self::LABEL_CHARGE, self::LABEL_SUPPLIER]), 'en trésorerie, rien ne change');

		$this->assertEquals(
			[TRUE, FALSE, FALSE, FALSE],
			[
				new Operation(['accountLabel' => self::LABEL_BANK])->isFinancialAccount(),
				new Operation(['accountLabel' => self::LABEL_SUPPLIER])->isFinancialAccount(),
				new Operation(['accountLabel' => NULL])->isFinancialAccount(),
				new Operation()->isFinancialAccount(),
			],
			'l\'écran ouvre les deux lignes sur la même lecture du compte : banque, fournisseur, compte vide, ligne vierge'
		);

	}

	/** La facture saisie à la main se lit chez son tiers, sans lettre, là où le bout 22 la lettrera. */
	public function testInvoiceIsReadInTheThirdPartyBook(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$cOperation = $this->postPiece(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER);

		$eOperationSupplier = $cOperation->find(fn(Operation $eOperation) => $eOperation['accountLabel'] === self::LABEL_SUPPLIER)->first();

		$date = ThirdPartyBalanceLib::getSituationDate($this->getFinancialYear(), NULL);
		$rows = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::SUPPLIER, $date, FALSE);

		$this->assertTrue(array_key_exists('thirdParty-'.$eThirdParty['id'], $rows), 'le tiers a sa ligne dans les comptes fournisseurs');

		$book = ThirdPartyBalanceLib::getOperations($this->getFinancialYear(), ThirdPartyBalanceLib::SUPPLIER, $rows['thirdParty-'.$eThirdParty['id']], $date, FALSE);

		$ids = [];
		foreach($book['accounts'] as $account) {
			foreach($account['lines'] as $line) {
				$ids[] = $line['eOperation']['id'];
			}
		}

		$this->assertTrue(in_array($eOperationSupplier['id'], $ids), 'la ligne 401 de la facture figure parmi les écritures ouvertes du tiers');

	}

	/** À l'engagement, le FEC de l'exercice n'a ni DateRglt ni ModeRglt : une facture sans date de paiement n'y laisse aucun trou. */
	public function testAccrualFecHasNoPaymentColumns(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$cOperation = $this->postPiece(self::ACCOUNT_CHARGE, self::LABEL_CHARGE, self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER);

		$fecData = \financialYear\FecLib::generate($this->getFinancialYear());
		$headers = $fecData[0];

		$this->assertEquals([FALSE, FALSE], [in_array('DateRglt', $headers), in_array('ModeRglt', $headers)], 'ni DateRglt ni ModeRglt dans l\'en-tête');

		$document = $cOperation->first()['document'];
		$lines = array_values(array_filter($fecData, fn($line) => $line[array_search('PieceRef', $headers)] === $document));

		$this->assertEquals(2, count($lines), 'la facture sort au fichier, charge et fournisseur');

		foreach($lines as $line) {
			$this->assertEquals(count($headers), count($line), 'compte '.$line[array_search('CompteNum', $headers)].' : autant de colonnes que l\'en-tête');
		}

	}

	private function requireDecor(): bool {

		if(
			$this->requireAccount(self::ACCOUNT_SUPPLIER) === FALSE or
			$this->requireAccount(self::ACCOUNT_CHARGE) === FALSE or
			$this->requireAccount(self::ACCOUNT_BANK) === FALSE or
			$this->assertTrue(count($this->getThirdParties()) > 0, 'un tiers est posé') === FALSE
		) {
			return FALSE;
		}

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		return $this->assertTrue($this->getFinancialYear()->isAccrualEnabled(), 'la porte de l\'engagement est ouverte sur l\'exercice du décor');

	}

	/**
	 * La tenue de l'exercice du décor, écrite en base pour la durée de la transaction : c'est ce que la
	 * porte lit. En tableau, l'élément portant un id que `getUpdateCondition()` ajouterait à la
	 * condition ; l'élément du décor est mis à jour lui aussi.
	 */
	private function setAccountingType(string $accountingType): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingType' => $accountingType]);

		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** @return \thirdParty\ThirdParty[] */
	private function getThirdParties(): array {

		return $this->once('thirdParties', fn() => [HistoryFixtureTest::thirdParty()]);

	}

	private function getDate(int $day): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['startDate'].' + '.($day - 1).' day'));

	}

	/** Ce que poste « Enregistrer une écriture » pour une pièce de deux lignes de 360,00, date et mode de paiement remplis. */
	private function getInput(string $debitNumber, string $debitLabel, string $creditNumber, string $creditLabel): array {

		[$eThirdParty] = $this->getThirdParties();

		$document = 'TEST-PAY-'.uniqid();

		$input = ['financialYear' => $this->getFinancialYear()['id']];

		foreach([
			0 => [$debitNumber, $debitLabel, Operation::DEBIT],
			1 => [$creditNumber, $creditLabel, Operation::CREDIT],
		] as $index => [$accountNumber, $accountLabel, $type]) {

			foreach([
				'date' => $this->getDate(1), 'accountNumber' => $accountNumber, 'accountLabel' => $accountLabel,
				'description' => 'TEST facture 2290', 'document' => $document, 'thirdParty' => $eThirdParty['id'],
				'type' => $type, 'amount' => 360.00, 'vatRate' => 0.0, 'vatValue' => 0.0,
				'paymentDate' => $this->getDate(5), 'paymentMethod' => $this->getMethod()['id'],
			] as $property => $value) {
				$input[$property][$index] = $value;
			}

		}

		return $input;

	}

	private function postPiece(string $debitNumber, string $debitLabel, string $creditNumber, string $creditLabel): \Collection {

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), $this->getInput($debitNumber, $debitLabel, $creditNumber, $creditLabel));

		if($cOperation->empty()) {
			throw new \Exception('La saisie de la pièce a échoué');
		}

		return $this->getByHash($cOperation->first()['hash']);

	}

	private function getByHash(string $hash): \Collection {

		return Operation::model()
			->select(Operation::getSelection())
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

}
