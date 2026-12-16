<?php
namespace vat;

/**
 * L'autoconsommation sur les déclarations de TVA (chantier tva-autoconsommation, lot 2), sur F2 (décor de
 * `\financialYear\SelfConsumptionFixtureTest`).
 *
 * La valeur taxée d'une société, livraison à soi-même, sort de la ligne de son taux pour la ligne 0980 du
 * 3517-AGR et du 3517-S ; à la CA3, sa base va en A2 et sa taxe reste sur la ligne de son taux. La TVA
 * déduite rendue par l'exploitant individuel va en 0600, depuis son groupe au journal en comptabilité et
 * depuis la ligne au livre des recettes. Les écritures se reconnaissent au hash de leur ligne, jamais à leur
 * lettre ni à leur compte. Les valeurs attendues sont calculées à la main dans chaque cas.
 *
 * F2 n'a aucune écriture au second semestre 2026 : chaque cas recherche sur sa propre date.
 *
 * Lancement : dev/test package=vat file=SelfConsumptionDeclaration
 */
class SelfConsumptionDeclarationTest extends \financialYear\SelfConsumptionFixtureTest {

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
	 * Société assujettie, 1 000 à 20 % (455 D 1 200, 73 C 1 000, 44571 C 200), et une vente 701 de 500 HT,
	 * 44571 C 100. 3517-AGR et 3517-S : 0207 500 et 100, 0980 1 000 et 200, TVA brute 300. CA3 : 0207 1 500
	 * et 300, A2 1 000, A1 500, TVA brute 300. Contrôle à 20 % : base 1 500, calculé 300, collecté 300.
	 */
	public function testCompanyTaxedValue(): void {

		$this->openAssociateAccount('45511');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);
			$date = self::date($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, self::LEGAL_CATEGORY_COMPANY);

			$hash = $this->writeSelfConsumption($this->createCustomer('Associé', '45511'), 1000.0, 20.0, $date);

			$this->assertEquals($hasVat ? [
				['45511', \journal\Operation::DEBIT, 1200.0],
				['73', \journal\Operation::CREDIT, 1000.0],
				['44571', \journal\Operation::CREDIT, 200.0],
			] : [
				['45511', \journal\Operation::DEBIT, 1000.0],
				['73', \journal\Operation::CREDIT, 1000.0],
			], $this->readGroup($hash), $label.', le groupe du lot 1');

			$this->writeSale($date, 500.0, 20.0);

			$context = $this->context($date);

			if($hasVat === FALSE) {

				$this->assertEquals(['base' => [], 'tax' => []], $context['selfConsumption'], $label.', rien à déclarer sans TVA collectée');

				$data = $this->declare('3517-AGR', $date);
				$this->assertEquals(0.0, round($data['0980-base'], 2), $label.', 0980-base');
				$this->assertEquals(0.0, round($data['0980'], 2), $label.', 0980');

				return;

			}

			// Le 73 reste hors chiffre d'affaires : la déclaration le reconnaît à son hash, pas à sa règle
			$this->assertEquals(
				\journal\Operation::VAT_HCA,
				\journal\Operation::model()->select(['vatRule'])->whereHash($hash)->whereAccountNumber('73')->get()['vatRule'],
				$label.', le 73 garde sa règle'
			);

			$this->assertEquals(['base' => ['20' => 1000.0], 'tax' => ['20' => 200.0]], $context['selfConsumption'], $label.', la clé de contexte');

			foreach(['3517-AGR' => '15-number', '3517-S' => '16-number'] as $form => $grossField) {

				$data = $this->declare($form, $date);

				$this->assertEquals(500.0, round($data['0207-base'], 2), $label.', '.$form.', 0207-base : la vente seule');
				$this->assertEquals(100.0, round($data['0207'], 2), $label.', '.$form.', 0207 : la taxe de la vente seule');
				$this->assertEquals(1000.0, round($data['0980-base'], 2), $label.', '.$form.', 0980-base');
				$this->assertEquals(200.0, round($data['0980'], 2), $label.', '.$form.', 0980');
				$this->assertEquals(300.0, round($data[$grossField], 2), $label.', '.$form.', TVA brute comptée une fois');

			}

			$data = $this->declare('CA3', $date);

			$this->assertEquals(1500.0, round($data['0207-base'], 2), $label.', CA3, 0207-base : la base reste sur son taux');
			$this->assertEquals(300.0, round($data['0207'], 2), $label.', CA3, 0207');
			$this->assertEquals(1000.0, round($data['0981'], 2), $label.', CA3, A2');
			$this->assertEquals(500.0, round($data['0979'], 2), $label.', CA3, A1 : la vente seule');
			$this->assertEquals(300.0, round($data['16-number'], 2), $label.', CA3, TVA brute');

			$rows = VatLib::getCheckRows(VatLib::getForCheck($this->eStructure, $this->search($date)))['rates'];

			$this->assertEquals(1500.0, round($rows['20']['amount'], 2), $label.', contrôle, base à 20 %');
			$this->assertEquals(300.0, round($rows['20']['calculated'], 2), $label.', contrôle, TVA calculée');
			$this->assertEquals(300.0, round($rows['20']['collected'], 2), $label.', contrôle, TVA collectée');
			$this->assertEquals(VatSetting::GAP_NONE, $rows['20']['gap'], $label.', contrôle sans écart');

		});

	}

	/**
	 * Deux taux (CL-11), sans autre vente : 333,33 à 5,5 % (taxe 18,33315, soit 18,33) et 1 000 à 20 % (200).
	 * 3517-AGR : 0980 1 333,33 et 218,33, lignes de taux à 0. CA3 : chaque base et chaque taxe sur son taux,
	 * A2 1 333,33, A1 0.
	 */
	public function testTwoRates(): void {

		$this->openAssociateAccount('45511');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);
			$date = self::date($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, self::LEGAL_CATEGORY_COMPANY);

			$eCustomer = $this->createCustomer('Associé', '45511');

			$this->writeSelfConsumption($eCustomer, 333.33, 5.5, $date);
			$this->writeSelfConsumption($eCustomer, 1000.0, 20.0, $date);

			$context = $this->context($date);

			if($hasVat === FALSE) {
				$this->assertEquals(['base' => [], 'tax' => []], $context['selfConsumption'], $label.', rien à déclarer sans TVA collectée');
				return;
			}

			$this->assertEquals(['base' => ['5.5' => 333.33, '20' => 1000.0], 'tax' => ['5.5' => 18.33, '20' => 200.0]], $context['selfConsumption'], $label.', la clé de contexte');

			$data = $this->declare('3517-AGR', $date);

			$this->assertEquals(1333.33, round($data['0980-base'], 2), $label.', 3517-AGR, 0980-base');
			$this->assertEquals(218.33, round($data['0980'], 2), $label.', 3517-AGR, 0980');

			foreach(['0105', '0207'] as $field) {
				$this->assertEquals(0.0, round($data[$field.'-base'], 2), $label.', 3517-AGR, '.$field.'-base');
				$this->assertEquals(0.0, round($data[$field], 2), $label.', 3517-AGR, '.$field);
			}

			$this->assertEquals(218.33, round($data['15-number'], 2), $label.', 3517-AGR, TVA brute');

			$data = $this->declare('CA3', $date);

			$this->assertEquals(333.33, round($data['0105-base'], 2), $label.', CA3, 0105-base');
			$this->assertEquals(18.33, round($data['0105'], 2), $label.', CA3, 0105');
			$this->assertEquals(1000.0, round($data['0207-base'], 2), $label.', CA3, 0207-base');
			$this->assertEquals(200.0, round($data['0207'], 2), $label.', CA3, 0207');
			$this->assertEquals(1333.33, round($data['0981'], 2), $label.', CA3, A2');
			$this->assertEquals(0.0, round($data['0979'], 2), $label.', CA3, A1');
			$this->assertEquals(218.33, round($data['16-number'], 2), $label.', CA3, TVA brute');

		});

	}

	/**
	 * Un groupe saisi à la main avec la lettre de l'autoconsommation (455 D 120, 73 C 100 à 20 %, 44571 C 20)
	 * n'est pas une ligne du lot 1 : rien en 0980. Sur le 3517-AGR, la ligne du taux se déclare en base × taux et
	 * le 73 n'entre pas dans sa base : la taxe reste lisible comme TVA collectée de la comptabilité, que l'écran
	 * demande de déclarer (CerfaLib::getRateTaxUndeclared()).
	 */
	public function testManualGroupIsNotRead(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);
			$date = self::date($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, self::LEGAL_CATEGORY_COMPANY);

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_SELF_CONSUMPTION);

			$this->writeLine($date, $hash, '4551', \journal\Operation::DEBIT, 120.0);
			$eOperationProduct = $this->writeLine($date, $hash, '73', \journal\Operation::CREDIT, 100.0, ['vatRate' => 20.0, 'vatAccountNumber' => \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT]);
			$this->writeLine($date, $hash, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, \journal\Operation::CREDIT, 20.0, ['operation' => $eOperationProduct['id']]);

			$this->assertEquals(['base' => [], 'tax' => []], $this->context($date)['selfConsumption'], $label.', la lettre ne suffit pas');

			if($hasVat === FALSE) {
				return;
			}

			$data = $this->declare('3517-AGR', $date);

			$this->assertEquals(0.0, round($data['0980'], 2), $label.', 0980');
			$this->assertEquals(0.0, round($data['0207'], 2), $label.', 0207 en base × taux, sans le 73');
			$this->assertEquals(20.0, round($data['0207-accounted'], 2), $label.', la taxe reste lisible sur le 4457 du taux');

		});

	}

	/**
	 * Exploitant individuel, 37,50 à rendre au 2026-12-31 : en comptabilité, le groupe 108 D / 44552 C, que
	 * `vatReversal()` lit ; au livre des recettes, aucune écriture, et la ligne que
	 * `vatReversalFromSelfConsumption()` lit. 0600 à 37,50 sur les trois formulaires.
	 */
	public function testIndividualReversal(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);
			$date = self::date($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			// Sans assujettissement, rien n'a été déduit, donc rien n'est à rendre : l'écriture est refusée
			if($hasVat === FALSE) {

				$fw = new \FailWatch();
				$e = $this->writeReversal(37.5, $date);

				$this->assertTrue($fw->has('SelfConsumptionReversal::notDue'), $label.', refusé sans assujettissement');
				$this->assertEquals(0.0, RawLib::vatReversal($this->search($date), 2), $label.', aucun groupe au journal');

				\financialYear\SelfConsumptionReversalLib::delete($e);

				return;

			}

			$e = $this->writeReversal(37.5, $date);

			$this->assertEquals($isAccounting ? [
				['108', \journal\Operation::DEBIT, 37.5],
				['44552', \journal\Operation::CREDIT, 37.5],
			] : [], $this->readGroup($e['hash']), $label.', le groupe du lot 1');

			$this->assertEquals($isAccounting ? 37.5 : 0.0, RawLib::vatReversal($this->search($date), 2), $label.', le journal');
			$this->assertEquals($isAccounting ? 0.0 : 37.5, RawLib::vatReversalFromSelfConsumption($this->search($date), 2), $label.', la ligne au livre des recettes');
			$this->assertEquals(37.5, $this->context($date)['vatReversal'], $label.', compté une fois');

			foreach(['3517-AGR', '3517-S', 'CA3'] as $form) {
				$this->assertEquals(37.5, round($this->declare($form, $date)['0600'], 2), $label.', '.$form.', 0600');
			}

			// La liquidation n'existe qu'en comptabilité (`Declaration::acceptAccount()`)
			if($isAccounting) {

				$cOperation = $this->liquidate($date);

				$this->assertEquals(37.5, self::signed($cOperation, \account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS), $label.', liquidation, 44552 soldé au débit');
				$this->assertEquals(0.0, self::signed($cOperation, \account\AccountSetting::CHARGES_OTHER_CLASS), $label.', liquidation, 658');
				$this->assertEquals(0.0, self::signed($cOperation, \account\AccountSetting::PRODUCT_OTHER_CLASS), $label.', liquidation, 758');
				$this->assertEquals(0.0, VatLib::getOperationsBalance($cOperation), $label.', liquidation équilibrée');

			}

			// Une ligne par exercice : le cas suivant repart d'un exercice sans montant
			\financialYear\SelfConsumptionReversalLib::delete($e);

		});

	}

	/**
	 * « J'ai déjà rendu cette TVA » est sans effet sur 0600. Un 44552 C 50 saisi à la main avec la lettre de
	 * l'autoconsommation y entre, comme tout crédit du compte (`RawLib::vatReversal()`). Une ligne saisie et pas
	 * encore écrite ne compte qu'au livre des recettes : en comptabilité, le journal fait foi.
	 */
	public function testNothingToDeclare(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);
			$date = self::date($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			$e = $this->createReversal(NULL, NULL, \financialYear\SelfConsumptionReversal::ALREADY_RETURNED);
			\financialYear\SelfConsumptionReversalLib::write($e);

			$this->assertEquals(0.0, $this->context($date)['vatReversal'], $label.', TVA déjà rendue');

			\financialYear\SelfConsumptionReversalLib::delete($e);

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_SELF_CONSUMPTION);
			$this->writeLine($date, $hash, '108', \journal\Operation::DEBIT, 50.0);
			$this->writeLine($date, $hash, \account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS, \journal\Operation::CREDIT, 50.0);

			$this->assertEquals(50.0, $this->context($date)['vatReversal'], $label.', 44552 saisi à la main');

			$e = $this->createReversal(12.0, $date);

			$this->assertEquals($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS ? 62.0 : 50.0, $this->context($date)['vatReversal'], $label.', ligne saisie sans écriture');

			\financialYear\SelfConsumptionReversalLib::delete($e);

		});

	}

	/** CA3 trimestriel (CL-45) : 37,50 au 2026-09-30 tombe au troisième trimestre, pas au quatrième. */
	public function testQuarterOfTheDate(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			// Une structure non assujettie n'a rien à rendre, l'écriture est refusée (testIndividualReversal())
			if($hasVat === FALSE) {
				return;
			}

			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			$e = $this->writeReversal(37.5, '2026-09-30');

			$this->assertEquals(37.5, $this->context('2026-07-01', '2026-09-30')['vatReversal'], $label.', troisième trimestre');
			$this->assertEquals(0.0, $this->context('2026-10-01', '2026-12-31')['vatReversal'], $label.', quatrième trimestre');

			\financialYear\SelfConsumptionReversalLib::delete($e);

		});

	}

	/** Une date par régime : le cas suivant de la boucle ne relit pas les écritures du précédent. */
	private static function date(string $accountingMode, bool $hasVat): string {

		return match($accountingMode) {
			\financialYear\FinancialYear::ACCOUNTING => $hasVat ? '2026-08-24' : '2026-08-25',
			\financialYear\FinancialYear::CASH_RECEIPTS => $hasVat ? '2026-08-26' : '2026-08-27',
		};

	}

	private function search(string $minDate, ?string $maxDate = NULL): \Search {

		return new \Search(['minDate' => $minDate, 'maxDate' => $maxDate ?? $minDate, 'financialYear' => new \financialYear\FinancialYear()]);

	}

	private function context(string $minDate, ?string $maxDate = NULL): array {

		return VatLib::getContext($this->eStructure, $this->eFinancialYear, $this->search($minDate, $maxDate), 2);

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

	private function declare(string $form, string $date): array {

		$eFinancialYear = $this->setVatSettings($form);

		return VatLib::getVatDataDeclaration($this->eStructure, $eFinancialYear, $this->search($date), precision: 2);

	}

	/** Les lignes de la liquidation d'une CA3 sur la date. */
	private function liquidate(string $date): \Collection {

		$eFinancialYear = $this->setVatSettings('CA3');

		$eDeclaration = new Declaration([
			'from' => $date,
			'to' => $date,
			'cerfa' => Declaration::CA3,
			'refundEvent' => NULL,
			'cerfaYear' => 2026,
			'data' => [],
			'financialYear' => $eFinancialYear,
		]);

		$eDeclaration['data'] = VatLib::getVatDataDeclaration($this->eStructure, $eFinancialYear, $this->search($date), precision: 2, eDeclaration: $eDeclaration);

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

	/** Enregistre la valeur par build(), comme le fera l'écran, passe son groupe et rend son hash. */
	private function writeSelfConsumption(\selling\Customer $eCustomer, float $value, float $vatRate, string $date): ?string {

		[$e, $fw] = $this->createSelfConsumption($eCustomer, $value, $vatRate, $date);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('valeur du décor refusée : '.json_encode($fw->get())));

		\financialYear\SelfConsumptionLib::write($e);

		return $e['hash'];

	}

	/** Enregistre la TVA à rendre par build(), comme le fera l'écran, sans écrire son groupe. */
	private function createReversal(?float $amount, ?string $date, string $status = \financialYear\SelfConsumptionReversal::ENTERED): \financialYear\SelfConsumptionReversal {

		$e = new \financialYear\SelfConsumptionReversal([
			'financialYear' => $this->eFinancialYear,
		]);

		$fw = new \FailWatch();

		$e->build(\financialYear\SelfConsumptionReversalLib::getPropertiesCreate(), [
			'status' => $status,
			'amount' => $amount,
			'date' => $date,
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('TVA à rendre du décor refusée : '.json_encode($fw->get())));

		\financialYear\SelfConsumptionReversalLib::create($e);

		return $e;

	}

	private function writeReversal(float $amount, string $date): \financialYear\SelfConsumptionReversal {

		$e = $this->createReversal($amount, $date);

		\financialYear\SelfConsumptionReversalLib::write($e);

		return $e;

	}

	/** Une vente de `$base` hors taxe au taux donné : 411 au débit, 701 et 44571 rattaché au crédit. */
	private function writeSale(string $date, float $base, float $vatRate): void {

		$hash = \journal\OperationLib::generateHash();
		$tax = round($base * $vatRate / 100, 2);

		$this->writeLine($date, $hash, '411', \journal\Operation::DEBIT, round($base + $tax, 2));
		$eOperationProduct = $this->writeLine($date, $hash, '701', \journal\Operation::CREDIT, $base, ['vatRate' => $vatRate, 'vatAccountNumber' => \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, 'vatRule' => \journal\Operation::VAT_STD]);
		$this->writeLine($date, $hash, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, \journal\Operation::CREDIT, $tax, ['operation' => $eOperationProduct['id']]);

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
