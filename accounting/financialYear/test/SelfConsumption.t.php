<?php
namespace financialYear;

/**
 * La valeur d'autoconsommation d'un client et son groupe d'écritures (`SelfConsumptionLib`), sur F2 (décor
 * de `SelfConsumptionFixtureTest`).
 *
 * Le groupe s'écrit dans les quatre régimes, le livre des recettes compris (R17) : seule la TVA collectée
 * dépend de la forme juridique et de l'assujettissement. Les montants attendus sont calculés à la main dans
 * chaque cas, jamais relus du code éprouvé.
 *
 * Lancement : dev/test package=financialYear file=SelfConsumption
 */
class SelfConsumptionTest extends SelfConsumptionFixtureTest {

	public function testIndividualDebitsOwnerWithoutVatInEveryRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			[$e, ] = $this->createSelfConsumption($this->createCustomer('Exploitant', NULL), 1000.0);

			$fw = new \FailWatch();
			SelfConsumptionLib::write($e);

			$this->assertTrue($fw->ok(), $label.', aucun refus, lu : '.json_encode($fw->get()));

			// L'exploitant individuel est dispensé de la livraison à soi-même : aucune TVA collectée (R13)
			$this->assertEquals([
				['108', \journal\Operation::DEBIT, 1000.0],
				['73', \journal\Operation::CREDIT, 1000.0],
			], $this->readGroup($e['hash']), $label.', 108 au débit, 73 au crédit, aucun 4457');

		});

	}

	/**
	 * 333,33 × 5,5 % = 18,333 15, arrondi à 18,33 ; débit 333,33 + 18,33 = 351,66 (CL-11).
	 */
	public function testCompanyCollectsVatAtFivePointFive(): void {

		$this->openAssociateAccount('45511');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, self::LEGAL_CATEGORY_COMPANY);

			[$e, ] = $this->createSelfConsumption($this->createCustomer('Associé', '45511'), 333.33, 5.5);

			SelfConsumptionLib::write($e);

			if($hasVat) {

				$this->assertEquals([
					['45511', \journal\Operation::DEBIT, 351.66],
					['73', \journal\Operation::CREDIT, 333.33],
					['44571', \journal\Operation::CREDIT, 18.33],
				], $this->readGroup($e['hash']), $label.', la TVA à 5,5 % arrondie au centime');

				$cOperation = \journal\Operation::model()
					->select(['id', 'accountNumber', 'vatRate', 'vatAccountNumber', 'operation'])
					->whereHash($e['hash'])
					->getCollection(index: 'accountNumber');

				$this->assertEquals(5.5, $cOperation['73']['vatRate'], $label.', le 73 porte le taux');
				$this->assertEquals('44571', $cOperation['73']['vatAccountNumber'], $label.', le 73 porte le compte de TVA');
				$this->assertTrue($cOperation['44571']['operation']->is($cOperation['73']), $label.', la TVA est rattachée au 73');

			} else {

				// Une structure non assujettie ne collecte aucune TVA (R15, CL-18)
				$this->assertEquals([
					['45511', \journal\Operation::DEBIT, 333.33],
					['73', \journal\Operation::CREDIT, 333.33],
				], $this->readGroup($e['hash']), $label.', aucun 4457');

			}

		});

	}

	/** 1 000,00 × 20 % = 200,00 ; débit 1 200,00. */
	public function testCompanyCollectsVatAtTwenty(): void {

		$this->openAssociateAccount('45511');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, self::LEGAL_CATEGORY_COMPANY);

			[$e, ] = $this->createSelfConsumption($this->createCustomer('Associé', '45511'), 1000.0, 20.0);

			SelfConsumptionLib::write($e);

			$this->assertEquals($hasVat ? [
				['45511', \journal\Operation::DEBIT, 1200.0],
				['73', \journal\Operation::CREDIT, 1000.0],
				['44571', \journal\Operation::CREDIT, 200.0],
			] : [
				['45511', \journal\Operation::DEBIT, 1000.0],
				['73', \journal\Operation::CREDIT, 1000.0],
			], $this->readGroup($e['hash']), $label);

		});

	}

	/**
	 * Un GAEC assujetti qui n'a pas choisi ne passe rien (R26) ; sous dispense il ne collecte rien, en
	 * livraison à soi-même il collecte comme une société (R25). Non assujetti, le choix n'a pas d'objet.
	 */
	public function testGaecFollowsItsChoice(): void {

		$this->openAssociateAccount('45511');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_GAEC);

			[$e, ] = $this->createSelfConsumption($this->createCustomer('Associé sans choix', '45511'), 1000.0, 20.0);

			$fw = new \FailWatch();
			SelfConsumptionLib::write($e);

			if($hasVat) {
				$this->assertTrue($fw->has('SelfConsumption::undecided'), $label.', sans choix, refusé');
				$this->assertEquals(NULL, $e['hash'], $label.', sans choix, rien d\'écrit');
			} else {
				$this->assertTrue($fw->ok(), $label.', non assujetti, le choix n\'a pas d\'objet');
				$this->assertEquals([
					['45511', \journal\Operation::DEBIT, 1000.0],
					['73', \journal\Operation::CREDIT, 1000.0],
				], $this->readGroup($e['hash']), $label.', non assujetti, aucun 4457');
			}

			foreach([
				FinancialYear::EXEMPTION => [
					['45511', \journal\Operation::DEBIT, 1000.0],
					['73', \journal\Operation::CREDIT, 1000.0],
				],
				FinancialYear::SELF_SUPPLY => $hasVat ? [
					['45511', \journal\Operation::DEBIT, 1200.0],
					['73', \journal\Operation::CREDIT, 1000.0],
					['44571', \journal\Operation::CREDIT, 200.0],
				] : [
					['45511', \journal\Operation::DEBIT, 1000.0],
					['73', \journal\Operation::CREDIT, 1000.0],
				],
			] as $choice => $expected) {

				$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_GAEC, $choice);

				[$e, ] = $this->createSelfConsumption($this->createCustomer('Associé '.$choice, '45511'), 1000.0, 20.0);

				SelfConsumptionLib::write($e);

				$this->assertEquals($expected, $this->readGroup($e['hash']), $label.', '.$choice);

			}

		});

	}

	/** Une valeur à 0 est une réponse : la ligne reste, sans groupe (R8). */
	public function testZeroValueIsKeptWithoutEntry(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			[$e, $fw] = $this->createSelfConsumption($this->createCustomer('Rien consommé', NULL), 0.0);

			$this->assertTrue($fw->ok(), $label.', une valeur à 0 s\'enregistre');

			SelfConsumptionLib::write($e);

			$eSelfConsumptionSaved = SelfConsumptionLib::getById($e['id'], ['value', 'hash']);

			$this->assertEquals(0.0, $eSelfConsumptionSaved['value'], $label.', la ligne reste');
			$this->assertEquals(NULL, $eSelfConsumptionSaved['hash'], $label.', aucun groupe');

		});

	}

	/** Une fiche de société sans compte courant ouvert attend : rien ne s'écrit, rien n'est refusé. */
	public function testCompanyCustomerWithoutAccountWaits(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, self::LEGAL_CATEGORY_COMPANY);

			[$e, ] = $this->createSelfConsumption($this->createCustomer('Associé sans compte', '45519'), 1000.0);

			$fw = new \FailWatch();
			SelfConsumptionLib::write($e);

			$this->assertTrue($fw->ok(), $label.', aucun refus');
			$this->assertEquals(NULL, SelfConsumptionLib::getById($e['id'], ['hash'])['hash'], $label.', aucun groupe');

		});

	}

	/** Deux enregistrements de la même valeur ne passent qu'un groupe (CL-28). */
	public function testSecondWriteIsRefused(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			[$e, ] = $this->createSelfConsumption($this->createCustomer('Deux onglets', NULL), 250.0);

			SelfConsumptionLib::write($e);

			$fw = new \FailWatch();
			SelfConsumptionLib::write($e);

			$this->assertTrue($fw->has('SelfConsumption::written'), $label.', la seconde écriture est refusée');
			$this->assertEquals(2, \journal\Operation::model()->whereHash($e['hash'])->count(), $label.', un seul groupe');

			// Une valeur écrite ne se corrige pas sans supprimer son groupe
			$e['value'] = 300.0;

			$fw = new \FailWatch();
			SelfConsumptionLib::update($e, ['value']);

			$this->assertTrue($fw->has('SelfConsumption::written'), $label.', la valeur écrite ne se modifie pas');
			$this->assertEquals(250.0, SelfConsumptionLib::getById($e['id'], ['value'])['value'], $label.', la valeur reste');

		});

	}

	/** Un 73 désactivé refuse, sans rien écrire (CL-30). */
	public function testInactiveProductAccountIsRefused(): void {

		// Sans le Lib : désactiver un compte par l'écran demande qu'aucune écriture ne le porte, ce que le décor ne garantit pas
		\account\Account::model()
			->whereFinancialYear($this->eFinancialYear)
			->whereClass(\account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS)
			->update(['status' => \account\Account::INACTIVE]);

		\account\AccountLib::emptyCache($this->eStructure, $this->eFinancialYear);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			[$e, ] = $this->createSelfConsumption($this->createCustomer('Sans 73', NULL), 1000.0);

			$fw = new \FailWatch();
			SelfConsumptionLib::write($e);

			$this->assertTrue($fw->has('SelfConsumption::productAccount'), $label.', refusé');
			$this->assertEquals(NULL, SelfConsumptionLib::getById($e['id'], ['hash'])['hash'], $label.', rien d\'écrit');

		});

	}

	/** Un exercice clôturé ne reçoit plus de groupe, et sa valeur ne change plus. */
	public function testClosedFinancialYearIsRefused(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			[$e, ] = $this->createSelfConsumption($this->createCustomer('Exercice clos', NULL), 1000.0);

			$this->closeFinancialYear();

			$fw = new \FailWatch();
			SelfConsumptionLib::write($e);

			$this->assertTrue($fw->has('SelfConsumption::closed'), $label.', l\'écriture est refusée');
			$this->assertEquals(NULL, SelfConsumptionLib::getById($e['id'], ['hash'])['hash'], $label.', rien d\'écrit');

			$e['value'] = 500.0;

			$fw = new \FailWatch();
			SelfConsumptionLib::update($e, ['value']);

			$this->assertTrue($fw->has('SelfConsumption::closed'), $label.', la valeur ne change plus');
			$this->assertEquals(1000.0, SelfConsumptionLib::getById($e['id'], ['value'])['value'], $label.', la valeur reste');

			[, $fw] = $this->createSelfConsumption($this->createCustomer('Après clôture', NULL), 1000.0);

			$this->assertTrue($fw->has('SelfConsumption::closed'), $label.', aucune valeur ne se saisit');

		});

	}

	/** Un 44571 désactivé refuse une valeur taxée, sans rien écrire. */
	public function testInactiveVatAccountIsRefused(): void {

		$this->openAssociateAccount('45511');

		// Sans le Lib : désactiver un compte par l'écran demande qu'aucune écriture ne le porte, ce que le décor ne garantit pas
		\account\Account::model()
			->whereFinancialYear($this->eFinancialYear)
			->whereClass(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT)
			->update(['status' => \account\Account::INACTIVE]);

		\account\AccountLib::emptyCache($this->eStructure, $this->eFinancialYear);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, self::LEGAL_CATEGORY_COMPANY);

			[$e, ] = $this->createSelfConsumption($this->createCustomer('Sans 44571', '45511'), 1000.0, 20.0);

			$fw = new \FailWatch();
			SelfConsumptionLib::write($e);

			if($hasVat) {
				$this->assertTrue($fw->has('SelfConsumption::vatAccount'), $label.', refusé');
				$this->assertEquals(NULL, SelfConsumptionLib::getById($e['id'], ['hash'])['hash'], $label.', rien d\'écrit');
			} else {
				$this->assertTrue($fw->ok(), $label.', sans TVA collectée, le 44571 n\'est pas lu');
				$this->assertEquals(2, \journal\Operation::model()->whereHash($e['hash'])->count(), $label.', le groupe est écrit');
			}

		});

	}

	/** Une seconde saisie pour le même client, le même taux et la même période est refusée par son nom. */
	public function testDuplicateIsRefused(): void {

		$this->setRegime(FinancialYear::ACCOUNTING, FALSE, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

		$eCustomer = $this->createCustomer('Deux saisies', NULL);

		$this->createSelfConsumption($eCustomer, 100.0);

		[, $fw] = $this->createSelfConsumption($eCustomer, 200.0);

		$this->assertTrue($fw->has('SelfConsumption::duplicate'), 'la seconde saisie est refusée');
		$this->assertEquals(1, SelfConsumption::model()->whereCustomer($eCustomer)->count(), 'une seule ligne');

	}

	/**
	 * La fusion reporte les valeurs de la fiche absorbée, sauf celle que la fiche conservée porte déjà pour la
	 * même période et le même taux.
	 */
	public function testMergeMovesValuesWithoutCollision(): void {

		$this->setRegime(FinancialYear::ACCOUNTING, FALSE, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

		$eCustomerMerged = $this->createCustomer('Absorbée', NULL);
		$eCustomerKept = $this->createCustomer('Conservée', NULL);

		[$eSelfConsumptionMoved, ] = $this->createSelfConsumption($eCustomerMerged, 100.0, 5.5, '2026-06-30');
		[$eSelfConsumptionKept, ] = $this->createSelfConsumption($eCustomerMerged, 200.0, 5.5, '2026-12-31');
		$this->createSelfConsumption($eCustomerKept, 300.0, 5.5, '2026-12-31');

		SelfConsumptionLib::updateCustomer($eCustomerMerged, $eCustomerKept);

		$this->assertTrue(SelfConsumptionLib::getById($eSelfConsumptionMoved['id'], ['customer'])['customer']->is($eCustomerKept), 'la valeur de juin passe sur la fiche conservée');
		$this->assertTrue(SelfConsumptionLib::getById($eSelfConsumptionKept['id'], ['customer'])['customer']->is($eCustomerMerged), 'la valeur de décembre, déjà portée par la fiche conservée, reste');

	}

	/** Les lignes se calculent sans base, sur un plan posé en mémoire. */
	public function testEntryLinesWithoutDatabase(): void {

		$cAccount = new \Collection();

		foreach(['108', '73', '44571', '45511', '5121'] as $class) {
			$cAccount[$class] = new \account\Account(['class' => $class, 'status' => \account\Account::ACTIVE]);
		}

		$eSelfConsumption = new SelfConsumption([
			'customer' => new \selling\Customer(['id' => 1, 'accountingAccountNumber' => '45511']),
			'vatRate' => 5.5,
			'value' => 333.33,
		]);

		$eFinancialYearCompany = new FinancialYear(['legalCategory' => self::LEGAL_CATEGORY_COMPANY, 'selfConsumptionVat' => NULL, 'plan' => FinancialYear::AGRICULTURAL]);

		$this->assertEquals([
			['45511', \journal\Operation::DEBIT, 351.66],
			['73', \journal\Operation::CREDIT, 333.33],
			['44571', \journal\Operation::CREDIT, 18.33],
		], self::summarize(SelfConsumptionLib::getEntryLines($eFinancialYearCompany, $eSelfConsumption, $cAccount, TRUE)), 'société assujettie à 5,5 %');

		$this->assertEquals([
			['45511', \journal\Operation::DEBIT, 333.33],
			['73', \journal\Operation::CREDIT, 333.33],
		], self::summarize(SelfConsumptionLib::getEntryLines($eFinancialYearCompany, $eSelfConsumption, $cAccount, FALSE)), 'société non assujettie');

		$eFinancialYearIndividual = new FinancialYear(['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, 'selfConsumptionVat' => NULL]);

		$this->assertEquals([
			['108', \journal\Operation::DEBIT, 333.33],
			['73', \journal\Operation::CREDIT, 333.33],
		], self::summarize(SelfConsumptionLib::getEntryLines($eFinancialYearIndividual, $eSelfConsumption, $cAccount, TRUE)), 'exploitant individuel assujetti, le 108 et aucun 4457');

		// Un compte de la fiche qui n'est pas un compte courant d'associé ne se débite pas
		$eSelfConsumption['customer']['accountingAccountNumber'] = '5121';

		$this->assertEquals(NULL, self::summarize(SelfConsumptionLib::getEntryLines($eFinancialYearCompany, $eSelfConsumption, $cAccount, TRUE))[0][0], 'le 5121 n\'est pas une contrepartie');

		$eSelfConsumption['value'] = 0.0;

		$this->assertEquals([], SelfConsumptionLib::getEntryLines($eFinancialYearCompany, $eSelfConsumption, $cAccount, TRUE), 'aucune ligne pour une valeur à 0');

	}

	private static function summarize(array $lines): array {
		return array_map(fn(array $line) => [$line['eAccount']->empty() ? NULL : $line['eAccount']['class'], $line['type'], $line['amount']], $lines);
	}

}
?>
