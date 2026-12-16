<?php
namespace vat;

/**
 * Déclaration de TVA avec autoliquidation (acquisitions intracommunautaires).
 *
 * Une acquisition autoliquidée génère, sur la même pièce : la charge HT (classe 6), la TVA
 * déductible intracom (445662, débit) et la TVA due intracom (4452, crédit), de montants égaux
 * (solde de trésorerie nul). On vérifie que getVatDataDeclaration la fait remonter dans le cerfa :
 *   - 0031 : base HT des acquisitions intracommunautaires ;
 *   - 0207 : la TVA due (4452) entre dans la TVA brute à 20 % ;
 *   - 0702 : la TVA déductible intracom (445662) entre dans la TVA déductible ;
 *   - 0035 (CA3 uniquement) : « dont TVA sur acquisitions intracommunautaires ».
 *
 * Test auto-contenu : insère ses propres écritures sur une date isolée (le décor ne pose aucune écriture
 * sur F1, `FixtureLib`), dans une transaction annulée en tearDown.
 *
 * Lancement : dev/test package=vat file=AutoLiquidation
 */
class AutoLiquidationTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;
	const DATE = '2026-08-15'; // fenêtre isolée : aucune autre écriture ce jour-là
	const HT = 100.00;
	const VAT = 20.00; // 20 % de 100

	private \structure\Structure $eStructure;
	private bool $ready = FALSE;

	public function init(): void {
		$this->eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(self::STRUCTURE)->get();
		if($this->eStructure->notEmpty()) {
			\structure\StructureLib::connectDatabase($this->eStructure, migrate: TRUE);
			$this->ready = $this->financialYear()->notEmpty();
		}
	}

	public function setUp(): void {
		if($this->ready) {
			\journal\Operation::model()->beginTransaction();
		}
	}

	public function tearDown(): void {
		if($this->ready) {
			\journal\Operation::model()->rollBack();
		}
	}

	private function financialYear(): \financialYear\FinancialYear {
		foreach(\financialYear\FinancialYearLib::getAll() as $e) {
			if(str_starts_with($e['startDate'], '2026')) {
				return $e;
			}
		}
		return new \financialYear\FinancialYear();
	}

	private function insertOperation(\financialYear\FinancialYear $eFy, string $class, float $amount, string $type, float $vatRate, string $hash, \journal\Operation $eLinked = new \journal\Operation()): \journal\Operation {

		$eOperation = new \journal\Operation([
			'financialYear' => $eFy,
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'date' => self::DATE,
			'description' => 'Test autoliquidation',
			'amount' => $amount,
			'type' => $type,
			'vatRate' => $vatRate,
			'vatRule' => \journal\Operation::VAT_AUTO_LIQUIDATION,
			'hash' => $hash,
		]);

		if($eLinked->notEmpty()) {
			$eOperation['operation'] = $eLinked;
		}

		// Hors build() : seule la saisie (`OperationLib::prepareOperations()`, formulaire indexé et structure connectée) construit `vatRule`,
		// que `createFromValues()` ne construit pas, quand le cas pose la règle qu'il mesure. La transaction de la méthode emporte la ligne.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eOperation;
	}

	/**
	 * Le formulaire applicable se lit sur l'exercice, jamais sur la configuration de la structure :
	 * les deux valeurs se posent donc sur $eStructure['eFinancialYear'], que les appels passent
	 * ensuite en deuxième argument aux méthodes de calcul.
	 */
	private function setVatSettings(string $vatSystem, string $vatFrequency): void {

		$eFinancialYear = clone $this->financialYear();
		$eFinancialYear['vatSystem'] = $vatSystem;
		$eFinancialYear['vatFrequency'] = $vatFrequency;

		$this->eStructure['eFinancialYear'] = $eFinancialYear;

	}

	public function testDeclarationIncludesAutoLiquidation(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$eFy = $this->financialYear();
		$hash = \journal\OperationLib::generateHash();

		// Charge HT (base de l'acquisition intracom)
		$eBase = $this->insertOperation($eFy, '604', self::HT, \journal\Operation::DEBIT, 20.00, $hash);
		// TVA déductible intracom (445662, débit) — liée à la charge
		$this->insertOperation($eFy, \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS, self::VAT, \journal\Operation::DEBIT, 0.00, $hash, $eBase);
		// TVA due intracom (4452, crédit) — liée à la charge
		$this->insertOperation($eFy, \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS, self::VAT, \journal\Operation::CREDIT, 0.00, $hash, $eBase);

		$search = new \Search(['minDate' => self::DATE, 'maxDate' => self::DATE, 'financialYear' => new \financialYear\FinancialYear()]);

		// CA3 (trimestriel)
		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);
		$this->assertEquals(Declaration::CA3, DeclarationLib::getCerfa($this->eStructure['eFinancialYear']), 'cerfa forcé en CA3');

		$ca3 = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $search, precision: 2);
		$this->assertEquals(self::HT, round($ca3['0031'] ?? 0, 2), 'CA3 0031 : base HT des acquisitions intracom');
		$this->assertEquals(self::VAT, round($ca3['0207'] ?? 0, 2), 'CA3 0207 : TVA brute 20 % inclut l\'autoliquidée');
		$this->assertEquals(self::HT, round($ca3['0207-base'] ?? 0, 2), 'CA3 0207 : la base suit sa taxe dans la ligne du taux');
		$this->assertEquals(0.0, round($ca3['0979'] ?? 0, 2), 'CA3 0979 : un achat autoliquidé n\'est pas du chiffre d\'affaires');
		$this->assertEquals(self::VAT, round($ca3['0702'] ?? 0, 2), 'CA3 0702 : TVA déductible inclut l\'intracom (445662)');
		$this->assertEquals(self::VAT, round($ca3['0035'] ?? 0, 2), 'CA3 0035 : dont TVA sur acquisitions intracom');

		// CA12A (annuel, plan agricole) : le 3517-AGR a une ligne 13 dédiée aux acquisitions
		// intracommunautaires, avec sa base et sa taxe. La TVA autoliquidée n'est donc pas reportée
		// dans la ligne du taux, contrairement à la CA3 et au 3517-S.
		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY);
		$this->assertEquals(Declaration::CA12A, DeclarationLib::getCerfa($this->eStructure['eFinancialYear']), 'cerfa forcé en CA12A');

		$ca12a = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $search, precision: 2);
		$this->assertEquals(self::HT, round($ca12a['0031-base'] ?? 0, 2), 'CA12A ligne 13 : base HT des acquisitions intracom');
		$this->assertEquals(self::VAT, round($ca12a['0031'] ?? 0, 2), 'CA12A ligne 13 : taxe due sur les acquisitions intracom');
		$this->assertEquals(0.0, round($ca12a['0207'] ?? 0, 2), 'CA12A ligne 04 : la taxe autoliquidée ne s\'y reporte pas');
		$this->assertEquals(self::VAT, round($ca12a['0702'] ?? 0, 2), 'CA12A ligne 18 : TVA déductible inclut l\'intracom (445662)');
		$this->assertEquals(0.0, round($ca12a['8900'] ?? 0, 2), 'CA12A : autoliquidation neutre sur la TVA due');

		// La ligne 15 reprend bien la taxe, via la ligne 13 cette fois
		$this->assertEquals(self::VAT, round($ca12a['15-number'] ?? 0, 2), 'CA12A ligne 15 : total de TVA brute');

		// CA12 (annuel, plan général) : le 3517-S n'a aucune ligne pour ces acquisitions — sa
		// ligne 13 a une liste fermée qui ne les couvre pas. Elles rejoignent la ligne du taux,
		// base ET taxe, la notice y demandant d'appliquer à chaque base le taux correspondant.
		// La déclaration reste irrégulière, ce que l'écran signale par ailleurs.
		$eDeclarationCa12 = new Declaration([
			'from' => self::DATE,
			'to' => self::DATE,
			'cerfa' => Declaration::CA12,
			'refundEvent' => NULL,
			'cerfaYear' => 2025,
			'data' => ['0010' => 0], // non vide, pour que la déclaration impose son propre formulaire
			'financialYear' => $this->eStructure['eFinancialYear'],
		]);

		$ca12 = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $search, precision: 2, eDeclaration: $eDeclarationCa12);

		$this->assertEquals(self::VAT, round($ca12['0207'] ?? 0, 2), 'CA12 ligne 5A : la taxe autoliquidée s\'y reporte');
		$this->assertEquals(self::HT, round($ca12['0207-base'] ?? 0, 2), 'CA12 ligne 5A : sa base l\'accompagne');
		$this->assertEquals(self::VAT, round($ca12['0702'] ?? 0, 2), 'CA12 ligne 20 : TVA déductible inclut l\'intracom (445662)');
		$this->assertEquals(0.0, round($ca12['8900'] ?? 0, 2), 'CA12 : autoliquidation neutre sur la TVA due');
	}

	/**
	 * Les écritures de liquidation soldent chaque compte de TVA une fois et une seule.
	 *
	 * La ligne 20 (0702) est la seule du CERFA à agréger deux comptes, le 44566 et le 445662. Elle
	 * servait telle quelle de montant à l'écriture du 44566, alors qu'une seconde écriture soldait
	 * déjà le 445662 : la TVA déductible intracommunautaire était donc créditée deux fois, et
	 * l'écriture partait déséquilibrée du montant de l'autoliquidation. Rien ne l'attrapait —
	 * l'ajustement 658/758 compare le déclaré au calculé, il n'équilibre pas l'écriture, et
	 * prepareOperations() ne contrôle l'équilibre que sur la branche cashflow.
	 */
	public function testLiquidationDoesNotCountIntracomTwice(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$eFy = $this->financialYear();
		$hash = \journal\OperationLib::generateHash();

		$eBase = $this->insertOperation($eFy, '604', self::HT, \journal\Operation::DEBIT, 20.00, $hash);
		$this->insertOperation($eFy, \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS, self::VAT, \journal\Operation::DEBIT, 0.00, $hash, $eBase);
		$this->insertOperation($eFy, \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS, self::VAT, \journal\Operation::CREDIT, 0.00, $hash, $eBase);

		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		$search = new \Search(['minDate' => self::DATE, 'maxDate' => self::DATE, 'financialYear' => new \financialYear\FinancialYear()]);
		$data = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $search, precision: 2);

		$eDeclaration = new Declaration([
			'from' => self::DATE,
			'to' => self::DATE,
			'cerfa' => Declaration::CA3,
			'refundEvent' => NULL,
			'cerfaYear' => 2026,
			'data' => $data,
			'financialYear' => $this->eStructure['eFinancialYear'],
		]);

		$generated = VatLib::generateOperationsFromDeclaration($this->eStructure, $eDeclaration);
		$cOperation = $generated['cOperation'];

		$amount = function(string $account) use ($cOperation): float {
			$total = 0.0;
			foreach($cOperation as $eOperation) {
				if($eOperation['accountNumber'] === $account) {
					$total += $eOperation['amount'];
				}
			}
			return round($total, 2);
		};

		// La ligne 20 vaut ici la seule TVA intracom : le 44566 n'a donc rien à solder
		$this->assertEquals(self::VAT, round($data['0702'] ?? 0, 2), 'ligne 20 : TVA déductible intracom seule');
		$this->assertEquals(self::VAT, $amount(\account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS), '445662 soldé une fois');
		$this->assertEquals(0.0, $amount(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), '44566 : rien à solder, la ligne 20 est intégralement intracom');

		// Et l'écriture est équilibrée : c'est ce que le double comptage cassait
		$balance = 0.0;
		foreach($cOperation as $eOperation) {
			$balance += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];
		}

		$this->assertEquals(0.0, round($balance, 2), 'écriture de liquidation équilibrée');

	}

	/**
	 * Une prestation autoliquidée ne laisse rien au 44571, sur la CA3 comme ailleurs.
	 *
	 * Le montant porté au 44571 se déduisait de la ligne 17, qui ne porte que les acquisitions de
	 * biens — « la taxe brute correspondant aux acquisitions taxables déclarées ligne B2 », dit la
	 * notice. La TVA autoliquidée sur les prestations de la ligne A3, elle, restait dans le débit du
	 * 44571 alors que le 4452 était par ailleurs soldé en entier : le compte devenait débiteur d'un
	 * montant qu'aucune écriture ne lui avait versé, et l'ajustement 658/758 absorbait l'écart en
	 * constatant un produit exceptionnel sans cause. L'écriture restait équilibrée, donc le garde-fou
	 * ne voyait rien.
	 */
	public function testCa3ServicesLeaveNothingOnCollectedVat(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$eFy = $this->financialYear();
		$hash = \journal\OperationLib::generateHash();

		// 613 - charges externes : une prestation, donc la ligne A3 et non la ligne B2
		$eBase = $this->insertOperation($eFy, '613', self::HT, \journal\Operation::DEBIT, 20.00, $hash);
		$this->insertOperation($eFy, \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS, self::VAT, \journal\Operation::DEBIT, 0.00, $hash, $eBase);
		$this->insertOperation($eFy, \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS, self::VAT, \journal\Operation::CREDIT, 0.00, $hash, $eBase);

		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		$search = new \Search(['minDate' => self::DATE, 'maxDate' => self::DATE, 'financialYear' => new \financialYear\FinancialYear()]);
		$data = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $search, precision: 2);

		$this->assertEquals(self::HT, round($data['0044'] ?? 0, 2), 'ligne A3 : base des prestations');
		$this->assertEquals(0.0, round($data['0035'] ?? 0, 2), 'ligne 17 : rien, ce ne sont pas des biens');
		$this->assertEquals(self::VAT, round($data['0207'] ?? 0, 2), 'ligne 08 : la taxe autoliquidée s\'y reporte');

		$eDeclaration = new Declaration([
			'from' => self::DATE,
			'to' => self::DATE,
			'cerfa' => Declaration::CA3,
			'refundEvent' => NULL,
			'cerfaYear' => 2026,
			'data' => $data,
			'financialYear' => $this->eStructure['eFinancialYear'],
		]);

		$cOperation = VatLib::generateOperationsFromDeclaration($this->eStructure, $eDeclaration)['cOperation'];

		$signed = function(string $account) use ($cOperation): float {
			$total = 0.0;
			foreach($cOperation as $eOperation) {
				if($eOperation['accountNumber'] === $account) {
					$total += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];
				}
			}
			return round($total, 2);
		};

		$this->assertEquals(0.0, $signed(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), '44571 : rien à solder');
		$this->assertEquals(self::VAT, $signed(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS), '4452 soldé au débit');
		$this->assertEquals(-self::VAT, $signed(\account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS), '445662 soldé au crédit');
		$this->assertEquals(0.0, $signed(\account\AccountSetting::PRODUCT_OTHER_CLASS), '758 : aucun produit exceptionnel');
		$this->assertEquals(0.0, VatLib::getOperationsBalance($cOperation), 'écriture de liquidation équilibrée');

	}

	/**
	 * Le 4452 se solde sur toutes les déclarations, pas seulement sur la CA3.
	 *
	 * Le montant porté au 44571 est amputé de la TVA d'autoliquidation sur les trois formulaires,
	 * puisqu'elle a son propre compte. N'écrire le 4452 que sur la CA3 le laissait crédité
	 * indéfiniment sur un 3517-AGR — celui-là même qui a une ligne dédiée aux acquisitions
	 * intracommunautaires — et faisait partir l'écriture déséquilibrée d'autant.
	 */
	public function testCa12aLiquidationSolvesIntracom(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$eFy = $this->financialYear();
		$hash = \journal\OperationLib::generateHash();

		$eBase = $this->insertOperation($eFy, '604', self::HT, \journal\Operation::DEBIT, 20.00, $hash);
		$this->insertOperation($eFy, \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS, self::VAT, \journal\Operation::DEBIT, 0.00, $hash, $eBase);
		$this->insertOperation($eFy, \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS, self::VAT, \journal\Operation::CREDIT, 0.00, $hash, $eBase);

		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY);

		$search = new \Search(['minDate' => self::DATE, 'maxDate' => self::DATE, 'financialYear' => new \financialYear\FinancialYear()]);

		$eDeclaration = new Declaration([
			'from' => self::DATE,
			'to' => self::DATE,
			'cerfa' => Declaration::CA12A,
			'refundEvent' => NULL,
			'cerfaYear' => 2025,
			'data' => [],
			'financialYear' => $this->eStructure['eFinancialYear'],
		]);

		$eDeclaration['data'] = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $search, precision: 2, eDeclaration: $eDeclaration);

		$cOperation = VatLib::generateOperationsFromDeclaration($this->eStructure, $eDeclaration)['cOperation'];

		$amount = function(string $account) use ($cOperation): float {
			$total = 0.0;
			foreach($cOperation as $eOperation) {
				if($eOperation['accountNumber'] === $account) {
					$total += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];
				}
			}
			return round($total, 2);
		};

		$this->assertEquals(self::VAT, $amount(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS), '4452 soldé au débit');
		$this->assertEquals(-self::VAT, $amount(\account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS), '445662 soldé au crédit');

		$balance = 0.0;
		foreach($cOperation as $eOperation) {
			$balance += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];
		}

		$this->assertEquals(0.0, round($balance, 2), 'CA12A : écriture de liquidation équilibrée');
		$this->assertEquals(0.0, VatLib::getOperationsBalance($cOperation), 'le solde mesuré par le garde-fou');

		// L'ajustement 658/758 n'a rien à absorber ici : le déclaré sort du calcul. Sans garde, une
		// ligne de produit exceptionnel de 0 € partait quand même au livre-journal.
		$this->assertEquals(0.0, $amount(\account\AccountSetting::PRODUCT_OTHER_CLASS), '758 : pas de ligne');
		$this->assertEquals(0.0, $amount(\account\AccountSetting::CHARGES_OTHER_CLASS), '658 : pas de ligne');

		foreach($cOperation as $eOperation) {
			$this->assertTrue($eOperation['amount'] > 0, $eOperation['accountNumber'].' : aucune écriture à 0 €');
		}

	}

	/**
	 * Les taxes assimilées autres que l'ADAR sont déclarées mais pas comptabilisées : l'écart est
	 * mesuré pour être signalé avant la comptabilisation.
	 */
	public function testUnbookedAssimilatedTaxesAreMeasured(): void {

		$eDeclaration = new Declaration([
			'from' => self::DATE,
			'to' => self::DATE,
			'cerfa' => Declaration::CA3,
			'refundEvent' => NULL,
			'cerfaYear' => 2026,
			'data' => ['9979' => 500, '4220' => 120],
		]);

		$this->assertEquals(380.0, VatLib::getUnbookedAssimilatedTaxes($eDeclaration), 'CA3 : ligne 29 moins la taxe ADAR');

		$eDeclaration['data'] = ['9979' => 120, '4220' => 120];
		$this->assertEquals(0.0, VatLib::getUnbookedAssimilatedTaxes($eDeclaration), 'CA3 : l\'ADAR seule ne laisse rien');

		$eDeclarationCa12a = new Declaration([
			'from' => self::DATE,
			'to' => self::DATE,
			'cerfa' => Declaration::CA12A,
			'refundEvent' => NULL,
			'cerfaYear' => 2025,
			'data' => ['40-number' => 300, '4220' => 90],
		]);

		$this->assertEquals(210.0, VatLib::getUnbookedAssimilatedTaxes($eDeclarationCa12a), 'CA12A : le total est ligne 40');

	}

	/**
	 * Le garde-fou : une écriture de liquidation déséquilibrée n'est pas écrite.
	 *
	 * prepareOperations() ne contrôle l'équilibre que sur la branche cashflow, et l'ajustement
	 * 658/758 compare le déclaré au calculé sans équilibrer quoi que ce soit : rien n'arrêtait une
	 * écriture fausse avant qu'elle n'entre au livre-journal.
	 */
	public function testUnbalancedOperationsAreRefused(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$eFy = $this->financialYear();
		$hash = \journal\OperationLib::generateHash();

		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		$eOperation = new \journal\Operation([
			'financialYear' => $eFy,
			'accountNumber' => '604',
			'accountLabel' => \account\AccountLabelLib::pad('604'),
			'date' => self::DATE,
			'description' => 'Écriture orpheline',
			'amount' => 42.00,
			'type' => \journal\Operation::DEBIT,
			'vatRate' => 0.00,
			'vatRule' => \journal\Operation::VAT_HC,
			'hash' => $hash,
		]);

		$this->assertEquals(42.0, VatLib::getOperationsBalance(new \Collection([$eOperation])), 'un débit seul ne s\'équilibre pas');
		$this->assertEquals(0.0, VatLib::getOperationsBalance(new \Collection()), 'aucune écriture, aucun déséquilibre');

		// Le cas que le garde-fou existe pour attraper : une déclaration incohérente avec elle-même,
		// que le mode expert rend atteignable puisqu'il laisse écraser les cases calculées. Ici une
		// TVA brute déclarée sans la TVA nette due correspondante : l'ajustement 658/758 compare le
		// déclaré au calculé, il n'équilibre pas l'écriture, et c'est lui qui porte tout l'écart.
		$eDeclaration = new Declaration([
			'from' => self::DATE,
			'to' => self::DATE,
			'cerfa' => Declaration::CA3,
			'refundEvent' => NULL,
			'cerfaYear' => 2026,
			'data' => ['16-number' => 5000, '0035' => 0, '8003' => 0, '8901' => 0, '0703' => 0, '0702' => 0],
			'financialYear' => $this->eStructure['eFinancialYear'],
		]);

		$cOperationUnbalanced = VatLib::generateOperationsFromDeclaration($this->eStructure, $eDeclaration)['cOperation'];

		$this->assertEquals(5000.0, VatLib::getOperationsBalance($cOperationUnbalanced), 'écriture déséquilibrée, que createOperations() refusera');

	}

	/**
	 * Seul le 3517-S n'a pas de ligne pour une acquisition intracommunautaire de biens.
	 *
	 * Le contrôle sert deux appelants : l'onglet de contrôle, qui le signale, et la création des
	 * écritures, qui la refuse — comptabiliser une déclaration dont une opération n'a atterri sur
	 * aucune de ses lignes n'aurait pas de sens.
	 */
	public function testIntracomGoodsIncompatibility(): void {

		if($this->ready === FALSE) { $this->assertFail('F1 ne porte pas d\'exercice 2026, que le décor (FixtureLib) pose : le cas ne peut pas être joué'); return; }

		$this->setVatSettings(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY);

		$eFy = $this->financialYear();
		$hash = \journal\OperationLib::generateHash();
		$search = new \Search(['minDate' => self::DATE, 'maxDate' => self::DATE, 'financialYear' => new \financialYear\FinancialYear()]);

		// Sans écriture, aucun formulaire n'est en défaut
		foreach([Declaration::CA3, Declaration::CA12, Declaration::CA12A] as $cerfa) {
			$this->assertEquals(FALSE, VatLib::hasIntracomGoodsIncompatibility($this->eStructure, $this->eStructure['eFinancialYear'], $cerfa, $search), $cerfa.' - rien à signaler');
		}

		$eBase = $this->insertOperation($eFy, '604', self::HT, \journal\Operation::DEBIT, 20.00, $hash);
		$this->insertOperation($eFy, \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS, self::VAT, \journal\Operation::DEBIT, 0.00, $hash, $eBase);
		$this->insertOperation($eFy, \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS, self::VAT, \journal\Operation::CREDIT, 0.00, $hash, $eBase);

		$this->assertEquals(TRUE, VatLib::hasIntracomGoodsIncompatibility($this->eStructure, $this->eStructure['eFinancialYear'], Declaration::CA12, $search), 'CA12 : le 3517-S n\'a pas de ligne pour l\'accueillir');
		$this->assertEquals(FALSE, VatLib::hasIntracomGoodsIncompatibility($this->eStructure, $this->eStructure['eFinancialYear'], Declaration::CA3, $search), 'CA3 : lignes B2 et 17');
		$this->assertEquals(FALSE, VatLib::hasIntracomGoodsIncompatibility($this->eStructure, $this->eStructure['eFinancialYear'], Declaration::CA12A, $search), 'CA12A : ligne 13');

	}

}
?>
