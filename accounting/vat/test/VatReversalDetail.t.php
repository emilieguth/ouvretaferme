<?php
namespace vat;

/**
 * La TVA des avoirs de fournisseurs sur le 3517-AGR, et le détail de la ligne 14 (chantier tva-case-0033, lot
 * ligne-14-preremplie), sur F2, dont `\financialYear\SelfConsumptionFixtureTest` pose le régime de chaque cas.
 *
 * La notice range « les factures d’avoirs fournisseurs » en ligne 14, et « la TVA déductible figurant sur les
 * factures » en ligne 18 (notice 3517-AGR-SD 2025, lignes 14 et 18) : la TVA d'un avoir est déclarée en ligne 14,
 * et les lignes 17 et 18 restent au montant des factures. La TVA nette ne change pas. Le 3517-S et la CA3 gardent
 * l'avoir en moins de leur ligne de TVA déductible. Les valeurs attendues sont calculées à la main dans chaque cas.
 *
 * F2 n'a aucune écriture du 20 au 31 août 2026 : chaque cas recherche sur sa propre date.
 *
 * Lancement : dev/test package=vat file=VatReversalDetail
 */
class VatReversalDetailTest extends \financialYear\SelfConsumptionFixtureTest {

	const FORMS = [
		'3517-AGR' => [\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY, Declaration::CA12A],
		'3517-S' => [\financialYear\FinancialYear::REEL_SIMPLIFIE, \financialYear\FinancialYear::ANNUALLY, Declaration::CA12],
		'CA3' => [\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY, Declaration::CA3],
	];

	public function setUp(): void {

		parent::setUp();

		// Les déclarations lisent le pays, le régime et l'assujettissement : la structure entière
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

	}

	/**
	 * Un achat 6011 de 1 000 HT et 200 de TVA au 44566, son avoir de 100 HT et 20 de TVA ; une immobilisation 2154
	 * de 5 000 HT et 1 000 au 44562, son avoir de 500 HT et 100 de TVA.
	 *
	 * 3517-AGR : 0600 = 20 + 100 = 120, 0703 = 1 000, 0702 = 200, au lieu de 0, 900 et 180 avant ; TVA brute 120,
	 * déductible 1 200, crédit 1 080, comme avant (0 brute, 1 080 déductible). Le détail de la ligne 14 porte les
	 * deux avoirs dans leur groupe, et sa somme est la case. 3517-S et CA3 : 0600 reste à 0.
	 *
	 * Sans assujettissement, l'achat est passé TTC, sans ligne de TVA : aucun avoir n'est lu, 0600 reste à 0.
	 */
	public function testSupplierCreditNote(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);
			$date = self::date($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, self::LEGAL_CATEGORY_COMPANY);

			if($hasVat === FALSE) {

				$this->writePurchase($date, '6011', \journal\Operation::DEBIT, 1200.0, NULL);
				$this->writePurchase($date, '6011', \journal\Operation::CREDIT, 120.0, NULL);

				$detail = RawLib::getVatReversalDetail($this->search($date));

				$this->assertEquals([], $detail['credit'], $label.', aucun avoir lu');
				$this->assertEquals(0.0, round($this->declare('3517-AGR', $date)['0600'], 2), $label.', 0600');

				return;

			}

			$this->writePurchase($date, '6011', \journal\Operation::DEBIT, 1000.0, 200.0);
			$this->writePurchase($date, '6011', \journal\Operation::CREDIT, 100.0, 20.0);
			$this->writePurchase($date, '2154', \journal\Operation::DEBIT, 5000.0, 1000.0);
			$this->writePurchase($date, '2154', \journal\Operation::CREDIT, 500.0, 100.0);

			$data = $this->declare('3517-AGR', $date);

			$this->assertEquals(120.0, round($data['0600'], 2), $label.', 3517-AGR, ligne 14 : la TVA des deux avoirs');
			$this->assertEquals(1000.0, round($data['0703'], 2), $label.', 3517-AGR, ligne 17 : la facture de l\'immobilisation, avoir non retranché');
			$this->assertEquals(200.0, round($data['0702'], 2), $label.', 3517-AGR, ligne 18 : la facture d\'achat, avoir non retranché');
			$this->assertEquals(120.0, round($data['15-number'], 2), $label.', 3517-AGR, TVA brute');
			$this->assertEquals(1080.0, round($data['0705'], 2), $label.', 3517-AGR, crédit : la TVA nette ne change pas');

			$detail = RawLib::getVatReversalDetail($this->search($date));

			$this->assertEquals([
				['date' => $date, 'description' => 'Décor de la déclaration', 'accountNumber' => \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 'amount' => 20.0],
				['date' => $date, 'description' => 'Décor de la déclaration', 'accountNumber' => \account\AccountSetting::VAT_ASSET_CLASS, 'amount' => 100.0],
			], $detail['credit'], $label.', le détail, groupe des avoirs');
			$this->assertEquals([], $detail['disposal'], $label.', le détail, aucune sortie');
			$this->assertEquals([], $detail['selfConsumption'], $label.', le détail, aucune autoconsommation');
			$this->assertEquals([], $detail['entered'], $label.', le détail, aucune saisie au 44552');

			$this->assertEquals(round($data['0600'], 2), RawLib::getVatReversalTotal($detail), $label.', la somme du détail est la case');
			$this->assertEquals(round(RawLib::getVatReversalTotal($detail)), $this->declare('3517-AGR', $date, precision: 0)['0600'], $label.', à l\'euro, le montant pré-rempli que le panneau affiche');

			foreach(['3517-S', 'CA3'] as $form) {
				$this->assertEquals(0.0, round($this->declare($form, $date)['0600'], 2), $label.', '.$form.', 0600 : l\'avoir reste en moins de la TVA déductible');
			}

			// La liquidation n'existe qu'en comptabilité (`Declaration::acceptAccount()`)
			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$cOperation = $this->liquidate($date);

				$this->assertEquals(-180.0, self::signed($cOperation, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), $label.', liquidation, 44566 soldé de la facture moins l\'avoir');
				$this->assertEquals(-900.0, self::signed($cOperation, \account\AccountSetting::VAT_ASSET_CLASS), $label.', liquidation, 44562 soldé de la facture moins l\'avoir');
				$this->assertEquals(0.0, self::signed($cOperation, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.', liquidation, rien au 44571');
				$this->assertEquals(0.0, self::signed($cOperation, \account\AccountSetting::CHARGES_OTHER_CLASS), $label.', liquidation, 658');
				$this->assertEquals(0.0, self::signed($cOperation, \account\AccountSetting::PRODUCT_OTHER_CLASS), $label.', liquidation, 758');
				$this->assertEquals(0.0, VatLib::getOperationsBalance($cOperation), $label.', liquidation équilibrée');

			}

		});

	}

	/**
	 * Un avoir daté avant la période est une écriture rattrapée : il reste net de sa facture dans la ligne des
	 * omissions de déduction, et ne vient pas en ligne 14. Rattrapés le 28 août : une facture 6011 de 1 000 HT et
	 * 200 de TVA, son avoir de 100 HT et 20 de TVA. Dans la période du 30 août : une facture de 500 HT et 100 de TVA.
	 * 0059 = 200 − 20 = 180, 0600 = 0, 0702 = 100.
	 */
	public function testCaughtUpCreditNote(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE, self::LEGAL_CATEGORY_COMPANY);

		$this->writePurchase('2026-08-28', '6011', \journal\Operation::DEBIT, 1000.0, 200.0);
		$this->writePurchase('2026-08-28', '6011', \journal\Operation::CREDIT, 100.0, 20.0);
		$this->writePurchase('2026-08-30', '6011', \journal\Operation::DEBIT, 500.0, 100.0);

		// Une période du 30 août dont les écritures non déclarées depuis le 28 sont rattrapées (VatLib::getSearchForPeriod())
		$search = $this->search('2026-08-30');
		$search->set('vatPendingFrom', '2026-08-28');

		$eFinancialYear = $this->setVatSettings('3517-AGR');
		$data = VatLib::getVatDataDeclaration($this->eStructure, $eFinancialYear, $search, precision: 2);

		$this->assertEquals([], RawLib::getVatReversalDetail($search)['credit'], 'l\'avoir rattrapé n\'est pas au détail de la ligne 14');
		$this->assertEquals(0.0, round($data['0600'], 2), 'ligne 14 : l\'avoir rattrapé n\'y est pas');
		$this->assertEquals(180.0, round($data['0059'], 2), 'ligne 20 : la facture rattrapée, nette de son avoir');
		$this->assertEquals(100.0, round($data['0702'], 2), 'ligne 18 : la facture de la période seule');

	}

	/**
	 * Une déclaration enregistrée avant le lot porte l'avoir en moins des lignes 17 et 18 : 0600 = 0, 0703 = 900,
	 * 0702 = 180, TVA brute 0, même crédit de 1 080. Sa liquidation compare le déclaré au calculé :
	 * (0 − 120) − (900 − 1 000) − (180 − 200) = 0, donc ni 658 ni 758, et les 4456 sont soldés comme au calcul.
	 */
	public function testDeclarationSavedBeforeTheLot(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE, self::LEGAL_CATEGORY_COMPANY);

		$date = '2026-08-31';

		$this->writePurchase($date, '6011', \journal\Operation::DEBIT, 1000.0, 200.0);
		$this->writePurchase($date, '6011', \journal\Operation::CREDIT, 100.0, 20.0);
		$this->writePurchase($date, '2154', \journal\Operation::DEBIT, 5000.0, 1000.0);
		$this->writePurchase($date, '2154', \journal\Operation::CREDIT, 500.0, 100.0);

		$cOperation = $this->liquidate($date, ['0600' => 0.0, '15-number' => 0.0, '0703' => 900.0, '0702' => 180.0]);

		$this->assertEquals(0.0, self::signed($cOperation, \account\AccountSetting::CHARGES_OTHER_CLASS), '658');
		$this->assertEquals(0.0, self::signed($cOperation, \account\AccountSetting::PRODUCT_OTHER_CLASS), '758');
		$this->assertEquals(-180.0, self::signed($cOperation, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), '44566 soldé de la facture moins l\'avoir');
		$this->assertEquals(-900.0, self::signed($cOperation, \account\AccountSetting::VAT_ASSET_CLASS), '44562 soldé de la facture moins l\'avoir');
		$this->assertEquals(0.0, VatLib::getOperationsBalance($cOperation), 'liquidation équilibrée');

	}

	/** Une date par régime : le cas suivant de la boucle ne relit pas les écritures du précédent. */
	private static function date(string $accountingMode, bool $hasVat): string {

		return match($accountingMode) {
			\financialYear\FinancialYear::ACCOUNTING => $hasVat ? '2026-08-20' : '2026-08-21',
			\financialYear\FinancialYear::CASH_RECEIPTS => $hasVat ? '2026-08-22' : '2026-08-23',
		};

	}

	private function search(string $date): \Search {

		return new \Search(['minDate' => $date, 'maxDate' => $date, 'financialYear' => new \financialYear\FinancialYear()]);

	}

	/**
	 * Le formulaire se lit sur l'exercice : le régime et la fréquence se posent sur une copie, que les appels
	 * reçoivent en deuxième argument.
	 */
	private function setVatSettings(string $form): \financialYear\FinancialYear {

		[$vatSystem, $vatFrequency, $cerfa] = self::FORMS[$form];

		$eFinancialYear = clone $this->eFinancialYear;
		$eFinancialYear['vatSystem'] = $vatSystem;
		$eFinancialYear['vatFrequency'] = $vatFrequency;

		$this->eStructure['eFinancialYear'] = $eFinancialYear;

		if(DeclarationLib::getCerfa($eFinancialYear) !== $cerfa) {
			throw new \Exception('le régime '.$vatSystem.' ne donne pas le formulaire '.$form);
		}

		return $eFinancialYear;

	}

	private function declare(string $form, string $date, int $precision = 2): array {

		$eFinancialYear = $this->setVatSettings($form);

		return VatLib::getVatDataDeclaration($this->eStructure, $eFinancialYear, $this->search($date), precision: $precision);

	}

	/** Les lignes de la liquidation d'un 3517-AGR sur la date, les cases de `$declared` remplaçant les cases calculées. */
	private function liquidate(string $date, array $declared = []): \Collection {

		$eFinancialYear = $this->setVatSettings('3517-AGR');

		$eDeclaration = new Declaration([
			'from' => $date,
			'to' => $date,
			'cerfa' => Declaration::CA12A,
			'refundEvent' => NULL,
			'cerfaYear' => 2025,
			'data' => [],
			'financialYear' => $eFinancialYear,
		]);

		$eDeclaration['data'] = $declared + VatLib::getVatDataDeclaration($this->eStructure, $eFinancialYear, $this->search($date), precision: 2, eDeclaration: $eDeclaration);

		return VatLib::generateOperationsFromDeclaration($this->eStructure, $eDeclaration)['cOperation'];

	}

	private static function signed(\Collection $cOperation, string $account): float {

		$total = 0.0;

		foreach($cOperation as $eOperation) {
			if((string)$eOperation['accountNumber'] === $account) {
				$total += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];
			}
		}

		return round($total, 2);

	}

	/**
	 * Une facture (`$type` au débit) ou un avoir (au crédit) de `$base` hors taxe sur `$class`, et sa TVA rattachée
	 * sur le compte de TVA du compte de charge ou d'immobilisation ; sans TVA, `$base` est TTC. Le fournisseur 401
	 * prend la contrepartie.
	 */
	private function writePurchase(string $date, string $class, string $type, float $base, ?float $tax): void {

		$hash = \journal\OperationLib::generateHash();
		$typeOther = match($type) {
			\journal\Operation::DEBIT => \journal\Operation::CREDIT,
			\journal\Operation::CREDIT => \journal\Operation::DEBIT,
		};

		$vatAccount = match($class) {
			'6011' => \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT,
			'2154' => \account\AccountSetting::VAT_ASSET_CLASS,
		};

		$this->writeLine($date, $hash, '401', $typeOther, round($base + ($tax ?? 0.0), 2));

		if($tax === NULL) {
			$this->writeLine($date, $hash, $class, $type, $base);
			return;
		}

		$eOperationCharge = $this->writeLine($date, $hash, $class, $type, $base, ['vatRate' => round($tax / $base * 100, 2), 'vatAccountNumber' => $vatAccount]);
		$this->writeLine($date, $hash, $vatAccount, $type, $tax, ['operation' => $eOperationCharge['id']]);

	}

	/** Une ligne saisie : la règle de TVA, posée vide, se déduit du compte comme dans le formulaire. */
	private function writeLine(string $date, string $hash, string $class, string $type, float $amount, array $values = []): \journal\Operation {

		return \journal\OperationLib::createFromValues($values + [
			'vatRule' => NULL,
			'financialYear' => $this->eFinancialYear['id'],
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'date' => $date,
			'description' => 'Décor de la déclaration',
			'amount' => $amount,
			'type' => $type,
			'hash' => $hash,
		]);

	}

}
?>
