<?php
namespace vat;

/**
 * Les comptes d'attente de TVA de l'engagement sur les encaissements (décision D2 de l'étude).
 *
 * Une structure à l'engagement dont l'exigibilité est sur les encaissements facture avant d'encaisser :
 * la TVA de la facture n'est pas encore exigible, elle attend sur un sous-compte du 4458 (44588 pour la
 * collectée, 44589 pour la déductible) et rejoint le 44571 ou le 44566 au règlement. La déclaration ne
 * doit voir que ce qui a basculé, et la clôture ne doit pas solder ce qui attend.
 *
 * Ce que le test garantit :
 *  - les deux comptes sont sous le 4458 et hors de tous les préfixes que la déclaration lit ;
 *  - le plan générique agricole et le plan général les portent, pour tout exercice neuf ;
 *  - ClosingLib::getVatAmounts() ne les vire pas au dernier jour ;
 *  - OperationLib::getForOpening() les reporte en à-nouveaux, avec leur solde et leur sens ;
 *  - VatLib::getForCheck() ne compte pas une ligne au 44588, et compte la même ligne dès qu'elle est
 *    passée au 44571.
 *
 * Décor en base dans une année lointaine, comme OpeningReversalSwitch : la structure de référence
 * occupe les années courantes, et la transaction du harnais est annulée après chaque test.
 *
 * Lancement : dev/test package=vat file=VatPendingAccount
 */
class VatPendingAccountTest extends \account\AccountingTest {

	const YEAR = 1942;
	const HT = 1137.44;
	const VAT = 62.56;
	const TTC = 1200.00;
	const RATE = 5.5;

	/** Les préfixes que la déclaration et la clôture lisent : aucun ne doit attraper un compte d'attente. */
	private function readPrefixes(): array {

		return [
			\account\AccountSetting::VAT_BUY_CLASS_PREFIX,
			\account\AccountSetting::VAT_SELL_CLASS_PREFIX,
			\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS,
			\account\AccountSetting::VAT_ASSET_CLASS,
			\account\AccountSetting::VAT_DEBIT_CLASS,
			\account\AccountSetting::VAT_DEPOSIT_CLASS,
			\account\AccountSetting::VAT_REIMBURSE_CLASS,
			\account\AccountSetting::VAT_CREDIT_CLASS,
		];

	}

	private function pendingClasses(): array {

		return [
			\account\AccountSetting::VAT_SELL_PENDING_CLASS,
			\account\AccountSetting::VAT_BUY_PENDING_CLASS,
		];

	}

	public function testPendingClassesAreUnderToRegulateOnly(): void {

		$taken = [
			\account\AccountSetting::VAT_DEPOSIT_CLASS,
			\account\AccountSetting::VAT_REIMBURSE_CLASS,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS,
			\account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS,
			\account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS,
		];

		foreach($this->pendingClasses() as $class) {

			$this->assertTrue(str_starts_with($class, \account\AccountSetting::VAT_TO_REGULATE_CLASS), $class.' est un sous-compte du 4458');
			$this->assertFalse(in_array($class, $taken, TRUE), $class.' ne reprend pas un sous-compte déjà affecté');

			foreach($this->readPrefixes() as $prefix) {
				$this->assertFalse(str_starts_with($class, $prefix), $class.' est hors du préfixe '.$prefix.' que la déclaration lit');
			}

		}

		$this->assertFalse(\account\AccountSetting::VAT_SELL_PENDING_CLASS === \account\AccountSetting::VAT_BUY_PENDING_CLASS, 'collectée et déductible attendent sur deux comptes');

	}

	/** Le plan générique alimente tout exercice neuf : les deux plans qui portent des sous-comptes du 4458 ont les deux comptes d'attente. */
	public function testGenericPlansCarryPendingAccounts(): void {

		foreach([\company\Plan::AGRICULTURAL, \company\Plan::GENERAL] as $type) {

			$cGenericAccount = \company\GenericAccountLib::deferred($type);

			foreach($this->pendingClasses() as $class) {
				$this->assertTrue($cGenericAccount->offsetExists($class), 'plan '.$type.' : le compte '.$class.' existe (company/configure/vatPendingAccount le crée)');
			}

		}

	}

	/**
	 * Le plan d'une structure ne repart du générique qu'à son premier exercice : le script pose aussi
	 * les deux comptes dans chaque exercice existant, et la structure de référence en témoigne.
	 */
	public function testExistingFinancialYearsCarryPendingAccounts(): void {

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		$this->assertTrue($cFinancialYear->count() > 0, 'la structure de référence a des exercices');

		foreach($cFinancialYear as $eFinancialYear) {

			$cGenericAccount = \company\GenericAccountLib::deferred($eFinancialYear['plan']);

			foreach($this->pendingClasses() as $class) {

				if($cGenericAccount->offsetExists($class) === FALSE) {
					continue;
				}

				$exists = \account\Account::model()
					->whereFinancialYear($eFinancialYear)
					->whereClass($class)
					->exists();

				$this->assertTrue($exists, 'exercice '.$eFinancialYear['id'].' : le compte '.$class.' est dans son plan (company/configure/vatPendingAccount le pose)');

			}

		}

	}

	/** Au dernier jour, ce qui attend le règlement ne se solde pas avec la déclaration. */
	public function testClosingDoesNotClearPending(): void {

		$balances = [
			'44571000' => ['debit' => 0.0, 'credit' => 3000.00, 'accountLabel' => 'TVA collectée'],
			'44566000' => ['debit' => 500.00, 'credit' => 0.0, 'accountLabel' => 'TVA déductible'],
			'44588000' => ['debit' => 0.0, 'credit' => self::VAT, 'accountLabel' => 'TVA collectée en attente d\'encaissement'],
			'44589000' => ['debit' => 40.00, 'credit' => 0.0, 'accountLabel' => 'TVA déductible en attente de paiement'],
		];

		$amounts = \financialYear\ClosingLib::getVatAmounts($balances);

		$this->assertEquals(-2500.00, $amounts['net'], '3 000 collectés moins 500 de déductible : les comptes d\'attente ne pèsent rien');
		$this->assertEquals(['44571000', '44566000'], array_map(strval(...), array_keys($amounts['toClear'])), 'seuls la collectée et la déductible se virent');

		// Le contrôle sait trouver : la même somme au 44571 entre dans le net.
		$balances['44571000']['credit'] += self::VAT;
		$this->assertEquals(-2562.56, \financialYear\ClosingLib::getVatAmounts($balances)['net'], 'une fois basculée, la TVA compte');

	}

	/** Un exercice à l'engagement dans une année lointaine, au réel simplifié, en tenue complète. */
	private function stage(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::initializeFirst($this->eStructure, [
			'startDate' => self::YEAR.'-01-01',
			'endDate' => self::YEAR.'-12-31',
			'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'accountingType' => \financialYear\FinancialYear::ACCRUAL,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC,
		], origin: 'onboarding');

	}

	/**
	 * Une pièce, ligne par ligne : [compte, montant, sens, règle de TVA]. Une ligne de TVA se relie à la
	 * ligne de produit, comme la déclaration l'exige pour la compter : celle de la pièce, ou celle de la
	 * facture réglée quand la pièce est un règlement. Rend la ligne de produit de la pièce.
	 */
	private function insertPiece(\financialYear\FinancialYear $eFinancialYear, string $journalCode, string $date, string $document, array $lines, \journal\Operation $eOperationProduct = new \journal\Operation()): \journal\Operation {

		$eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		$eJournalCode = \journal\JournalCodeLib::getByCode($journalCode);
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as [$class, $amount, $type, $vatRule]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => $eJournalCode,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => $date,
				'description' => 'Légumes '.$document,
				'document' => $document,
				'documentDate' => $date,
				'amount' => $amount,
				'type' => $type,
				'vatRate' => $vatRule === NULL ? 0.00 : self::RATE,
				'vatRule' => $vatRule,
				'operation' => str_starts_with($class, \account\AccountSetting::VAT_CLASS) ? $eOperationProduct : new \journal\Operation(),
				'number' => 4242,
				'validatedAt' => $date.' 10:00:00',
				'hash' => $hash,
				'createdBy' => $eUser,
			]);

			// Hors build() : seule la saisie (`OperationLib::prepareOperations()`, formulaire indexé et structure connectée) construit `vatRule`,
			// que `createFromValues()` ne construit pas, quand le cas pose la règle qu'il mesure. La transaction de la méthode emporte la ligne.
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

			if(str_starts_with($class, \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS)) {

				$eOperationProduct = \journal\Operation::model()
					->select(['id'])
					->whereFinancialYear($eFinancialYear)
					->whereAccountLabel($eOperation['accountLabel'])
					->whereDocument($document)
					->get();

			}

		}

		return $eOperationProduct;

	}

	private function check(\financialYear\FinancialYear $eFinancialYear): array {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		$search = new \Search([
			'minDate' => self::YEAR.'-12-01',
			'maxDate' => self::YEAR.'-12-31',
			'financialYear' => $eFinancialYear,
		]);

		return VatLib::getForCheck($eStructure, $search);

	}

	/**
	 * Au dernier jour, ce qui attend le règlement n'est pas soldé : l'ouverture le reporte, en crédit
	 * pour la collectée en attente, en débit pour la déductible en attente, comme tout compte de bilan.
	 * Le règlement de l'exercice suivant viendra le vider (CrossFinancialYear, engagement puis
	 * engagement).
	 */
	public function testOpeningCarriesPending(): void {

		$eFinancialYear = $this->stage();

		$pending = \account\AccountSetting::VAT_SELL_PENDING_CLASS;
		$pendingBuy = \account\AccountSetting::VAT_BUY_PENDING_CLASS;

		$this->insertPiece($eFinancialYear, 'VEN', self::YEAR.'-12-15', 'F-'.self::YEAR.'-118', [
			['411', self::TTC, \journal\Operation::DEBIT, NULL],
			['701', self::HT, \journal\Operation::CREDIT, \journal\Operation::VAT_STD_COLLECTED],
			[$pending, self::VAT, \journal\Operation::CREDIT, \journal\Operation::VAT_STD_COLLECTED],
		]);

		$this->insertPiece($eFinancialYear, 'ACH', self::YEAR.'-12-16', 'FR-'.self::YEAR.'-7', [
			['601', 400.00, \journal\Operation::DEBIT, NULL],
			[$pendingBuy, 22.00, \journal\Operation::DEBIT, NULL],
			['401', 422.00, \journal\Operation::CREDIT, NULL],
		]);

		$cOperation = \journal\OperationLib::getForOpening($eFinancialYear);
		$totals = [];

		foreach($cOperation as $eOperation) {
			$totals[(string)$eOperation['accountLabel']] = round($eOperation['total'], 2);
		}

		// Le signe de getForOpening() est celui d'un solde créditeur positif : l'à-nouveau en fait un crédit.
		$this->assertEquals(self::VAT, $totals[\account\AccountLabelLib::pad($pending)] ?? NULL, 'la TVA collectée en attente se reporte, au crédit');
		$this->assertEquals(-22.00, $totals[\account\AccountLabelLib::pad($pendingBuy)] ?? NULL, 'la TVA déductible en attente se reporte, au débit');
		$this->assertEquals(NULL, $totals['70100000'] ?? NULL, 'le produit ne se reporte pas');

	}

	/**
	 * La facture met la TVA au 44588 : la déclaration ne la voit pas. Le règlement la bascule au 44571 :
	 * la déclaration la compte, et le 44588 reste invisible.
	 */
	public function testDeclarationReadsOnlyWhatHasSwitched(): void {

		$eFinancialYear = $this->stage();

		$this->assertEquals(\financialYear\FinancialYear::ACCRUAL, $eFinancialYear['accountingType'], 'l\'exercice est à l\'engagement');

		$pending = \account\AccountSetting::VAT_SELL_PENDING_CLASS;
		$collected = \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT;

		$eOperationProduct = $this->insertPiece($eFinancialYear, 'VEN', self::YEAR.'-12-15', 'F-'.self::YEAR.'-118', [
			['411', self::TTC, \journal\Operation::DEBIT, NULL],
			['701', self::HT, \journal\Operation::CREDIT, \journal\Operation::VAT_STD_COLLECTED],
			[$pending, self::VAT, \journal\Operation::CREDIT, \journal\Operation::VAT_STD_COLLECTED],
		]);

		$this->assertEquals(1, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereAccountNumber($pending)->count(), 'la TVA de la facture attend au '.$pending);

		$taxes = $this->check($eFinancialYear)['taxes'];

		$this->assertFalse(array_key_exists($pending, $taxes), 'la déclaration ne lit pas le '.$pending);
		$this->assertFalse(array_key_exists($collected, $taxes), 'et rien n\'est encore au '.$collected);

		$this->insertPiece($eFinancialYear, 'CAI', self::YEAR.'-12-20', 'F-'.self::YEAR.'-118', [
			['512', self::TTC, \journal\Operation::DEBIT, NULL],
			['411', self::TTC, \journal\Operation::CREDIT, NULL],
			[$pending, self::VAT, \journal\Operation::DEBIT, \journal\Operation::VAT_STD_COLLECTED],
			[$collected, self::VAT, \journal\Operation::CREDIT, \journal\Operation::VAT_STD_COLLECTED],
		], $eOperationProduct);

		$taxes = $this->check($eFinancialYear)['taxes'];

		$this->assertFalse(array_key_exists($pending, $taxes), 'après le règlement, le '.$pending.' reste hors de la déclaration');
		$this->assertTrue(array_key_exists($collected, $taxes), 'la TVA basculée au '.$collected.' est lue');
		$this->assertEquals(self::VAT, round($taxes[$collected][(string)self::RATE]['amount'], 2), 'pour le montant basculé, au taux de la vente');

	}

}
?>
