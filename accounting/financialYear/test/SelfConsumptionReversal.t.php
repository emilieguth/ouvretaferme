<?php
namespace financialYear;

/**
 * La TVA déduite rendue sur l'autoconsommation (`SelfConsumptionReversalLib`), sur F2 (décor de
 * `SelfConsumptionFixtureTest`).
 *
 * En comptabilité, un groupe crédit 44552 contre le 108 de l'exploitant individuel, ou contre les comptes
 * courants des associés au prorata de leurs valeurs. Au livre des recettes, aucun groupe : le montant et sa
 * date restent sur la ligne (R37). Les parts attendues sont calculées à la main dans chaque cas.
 *
 * Lancement : dev/test package=financialYear file=SelfConsumptionReversal
 */
class SelfConsumptionReversalTest extends SelfConsumptionFixtureTest {

	/** 37,50 au 108 en comptabilité, aucune écriture au livre des recettes. */
	public function testIndividualDebitsOwner(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			[$e, $fw] = $this->createReversal(37.5, '2026-12-31');

			$this->assertTrue($fw->ok(), $label.', le montant s\'enregistre, lu : '.json_encode($fw->get()));

			$fw = new \FailWatch();
			SelfConsumptionReversalLib::write($e);

			$this->assertEquals($hasVat === FALSE, $fw->has('SelfConsumptionReversal::notDue'), $label.', refusé sans assujettissement seulement');

			$eSelfConsumptionReversalSaved = SelfConsumptionReversalLib::getById($e['id'], ['amount', 'date', 'hash']);

			$this->assertEquals(37.5, $eSelfConsumptionReversalSaved['amount'], $label.', le montant reste sur la ligne');
			$this->assertEquals('2026-12-31', $eSelfConsumptionReversalSaved['date'], $label.', la date reste sur la ligne');

			if($accountingMode === FinancialYear::ACCOUNTING) {
				$this->assertEquals($hasVat ? [
					['108', \journal\Operation::DEBIT, 37.5],
					['44552', \journal\Operation::CREDIT, 37.5],
				] : [], $this->readGroup($eSelfConsumptionReversalSaved['hash']), $label);
			} else {
				$this->assertEquals(NULL, $eSelfConsumptionReversalSaved['hash'], $label.', aucune écriture au livre des recettes (R37)');
			}

			// Une ligne par exercice : le cas suivant repart d'un exercice sans montant
			SelfConsumptionReversalLib::delete($e);

		});

	}

	/** Le compte retenu à la place du 108 reçoit le débit (R20). */
	public function testIndividualChosenAccount(): void {

		$this->setRegime(FinancialYear::ACCOUNTING, TRUE, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

		[$e, ] = $this->createReversal(37.5, '2026-12-31');

		// Le 4551 est au plan du décor
		SelfConsumptionReversalLib::write($e, \account\AccountLib::deferred($this->eStructure, $this->eFinancialYear)['4551']);

		$this->assertEquals([
			['4551', \journal\Operation::DEBIT, 37.5],
			['44552', \journal\Operation::CREDIT, 37.5],
		], $this->readGroup($e['hash']), 'le compte retenu est débité');

	}

	/**
	 * GAEC sous dispense, 600 et 400, 10,01 à rendre : 10,01 × 600 / 1 000 = 6,006 → 6,01 et 10,01 × 400 / 1 000
	 * = 4,004 → 4,00, somme 10,01, aucun 108 (CL-60).
	 */
	public function testGaecSharesByValue(): void {

		$this->openAssociateAccount('45511');
		$this->openAssociateAccount('45512');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_GAEC, FinancialYear::EXEMPTION);

			[$eSelfConsumptionFirst, ] = $this->createSelfConsumption($this->createCustomer('Premier', '45511'), 600.0);
			[$eSelfConsumptionSecond, ] = $this->createSelfConsumption($this->createCustomer('Second', '45512'), 400.0);

			[$e, ] = $this->createReversal(10.01, '2026-12-31');

			SelfConsumptionReversalLib::write($e);

			// Non assujetti, le GAEC n'a rien déduit et rien n'est à rendre (R18)
			$this->assertEquals(($accountingMode === FinancialYear::ACCOUNTING and $hasVat) ? [
				['45511', \journal\Operation::DEBIT, 6.01],
				['45512', \journal\Operation::DEBIT, 4.0],
				['44552', \journal\Operation::CREDIT, 10.01],
			] : [], $this->readGroup($e['hash']), $label);

			SelfConsumptionLib::delete($eSelfConsumptionFirst);
			SelfConsumptionLib::delete($eSelfConsumptionSecond);
			SelfConsumptionReversalLib::delete($e);

		});

	}

	/** Une fiche sans compte courant ouvert garde sa part en attente, jamais reversée sur l'autre (CL-63). */
	public function testShareWithoutAccountWaits(): void {

		$this->openAssociateAccount('45511');

		$this->setRegime(FinancialYear::ACCOUNTING, TRUE, \structure\StructureSetting::CATEGORIE_GAEC, FinancialYear::EXEMPTION);

		$this->createSelfConsumption($this->createCustomer('Avec compte', '45511'), 600.0);
		$this->createSelfConsumption($this->createCustomer('Sans compte', '45519'), 400.0);

		[$e, ] = $this->createReversal(10.01, '2026-12-31');

		SelfConsumptionReversalLib::write($e);

		$this->assertEquals([
			['45511', \journal\Operation::DEBIT, 6.01],
			['44552', \journal\Operation::CREDIT, 6.01],
		], $this->readGroup($e['hash']), 'seule la part de la fiche qui a son compte est écrite');

	}

	/** « J'ai déjà rendu cette TVA » n'écrit rien, une seconde écriture est refusée, un 44552 inactif aussi. */
	public function testNothingOrOnceOrRefused(): void {

		$this->setRegime(FinancialYear::ACCOUNTING, TRUE, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

		[$e, $fw] = $this->createReversal(NULL, NULL, SelfConsumptionReversal::ALREADY_RETURNED);

		$this->assertTrue($fw->ok(), 'sans montant ni date quand la TVA est déjà rendue');

		SelfConsumptionReversalLib::write($e);

		$this->assertEquals(NULL, SelfConsumptionReversalLib::getById($e['id'], ['hash'])['hash'], 'aucune écriture');

		SelfConsumptionReversalLib::delete($e);

		[, $fw] = $this->createReversal(NULL, '2026-12-31');
		$this->assertTrue($fw->has('SelfConsumptionReversal::amount.empty'), 'un montant saisi est obligatoire');

		[, $fw] = $this->createReversal(37.5, '2027-01-31');
		$this->assertTrue($fw->has('SelfConsumptionReversal::date.financialYear'), 'la date est dans l\'exercice');

		[$e, ] = $this->createReversal(37.5, '2026-12-31');

		[, $fw] = $this->createReversal(40.0, '2026-12-31');
		$this->assertTrue($fw->has('SelfConsumptionReversal::duplicate'), 'un second montant sur l\'exercice est refusé');

		SelfConsumptionReversalLib::write($e);

		$fw = new \FailWatch();
		SelfConsumptionReversalLib::write($e);

		$this->assertTrue($fw->has('SelfConsumptionReversal::written'), 'la seconde écriture est refusée');
		$this->assertEquals(2, \journal\Operation::model()->whereHash($e['hash'])->count(), 'un seul groupe');

		SelfConsumptionReversalLib::delete($e);

		// Sans le Lib : désactiver un compte par l'écran demande qu'aucune écriture ne le porte, ce que le décor ne garantit pas
		\account\Account::model()
			->whereFinancialYear($this->eFinancialYear)
			->whereClass(\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS)
			->update(['status' => \account\Account::INACTIVE]);

		\account\AccountLib::emptyCache($this->eStructure, $this->eFinancialYear);

		[$e, ] = $this->createReversal(37.5, '2026-12-31');

		$fw = new \FailWatch();
		SelfConsumptionReversalLib::write($e);

		$this->assertTrue($fw->has('SelfConsumptionReversal::vatAccount'), 'un 44552 inactif refuse');
		$this->assertEquals(NULL, SelfConsumptionReversalLib::getById($e['id'], ['hash'])['hash'], 'rien d\'écrit');

	}

	/** Un exercice clôturé ne reçoit plus de groupe, et son montant ne change plus. */
	public function testClosedFinancialYearIsRefused(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::label($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			[$e, ] = $this->createReversal(37.5, '2026-12-31');

			$this->closeFinancialYear();

			$fw = new \FailWatch();
			SelfConsumptionReversalLib::write($e);

			$this->assertTrue($fw->has('SelfConsumptionReversal::closed'), $label.', l\'écriture est refusée');

			$e['amount'] = 40.0;

			$fw = new \FailWatch();
			SelfConsumptionReversalLib::update($e, ['amount']);

			$this->assertTrue($fw->has('SelfConsumptionReversal::closed'), $label.', le montant ne change plus');
			$this->assertEquals(37.5, SelfConsumptionReversalLib::getById($e['id'], ['amount'])['amount'], $label.', le montant reste');

			$fw = new \FailWatch();
			SelfConsumptionReversalLib::delete($e);

			$this->assertTrue($fw->has('SelfConsumptionReversal::closed'), $label.', le montant ne s\'efface plus');

			[, $fw] = $this->createReversal(37.5, '2026-12-31');

			$this->assertTrue($fw->has('SelfConsumptionReversal::closed'), $label.', aucun montant ne se saisit');

			// L'exercice rouvert rend sa ligne au cas suivant de la boucle
			$this->setRegime($accountingMode, $hasVat, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);
			SelfConsumptionReversalLib::delete($e);

		});

	}

	/** Les parts se calculent sans base, sur un plan et des valeurs posés en mémoire. */
	public function testSharesWithoutDatabase(): void {

		$cAccount = new \Collection();

		foreach(['108', '45511', '45512', '45513', '45514', '45515'] as $class) {
			$cAccount[$class] = new \account\Account(['class' => $class, 'status' => \account\Account::ACTIVE]);
		}

		$eFinancialYearGaec = new FinancialYear(['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC, 'plan' => FinancialYear::AGRICULTURAL]);

		// 10,00 / 3 = 3,333… → 3,33 × 3 = 9,99 ; l'écart de 0,01 va au plus petit numéro à parts égales
		$this->assertEquals([
			['45511', 3.34],
			['45512', 3.33],
			['45513', 3.33],
		], self::summarize(SelfConsumptionReversalLib::getShares($eFinancialYearGaec, self::values([
			[2, '45513', 100.0],
			[1, '45512', 100.0],
			[3, '45511', 100.0],
		]), 10.0, $cAccount)), 'trois parts égales');

		// 10,01 × 400 / 1 000 = 4,004 → 4,00 ; 10,01 × 600 / 1 000 = 6,006 → 6,01 ; la somme tombe juste
		$this->assertEquals([
			['45511', 4.0],
			['45512', 6.01],
		], self::summarize(SelfConsumptionReversalLib::getShares($eFinancialYearGaec, self::values([
			[1, '45511', 400.0],
			[2, '45512', 250.0],
			[3, '45512', 350.0],
		]), 10.01, $cAccount)), 'deux valeurs du même associé se cumulent');

		// 1,00 × 2/3 = 0,666… → 0,67 et 1,00 × 1/3 → 0,33 : somme 1,00, sans écart
		$this->assertEquals([
			['45511', 0.67],
			[NULL, 0.33],
		], self::summarize(SelfConsumptionReversalLib::getShares($eFinancialYearGaec, self::values([
			[1, '45511', 200.0],
			[2, '45519', 100.0],
		]), 1.0, $cAccount)), 'la part sans compte reste à son montant, sans compte');

		// 0,03 / 5 = 0,006 → 0,01 × 5 = 0,05 ; deux centimes de trop se reprennent un par un aux deux premiers
		// comptes, aucune part ne passe sous zéro
		$this->assertEquals([
			['45511', 0.0],
			['45512', 0.0],
			['45513', 0.01],
			['45514', 0.01],
			['45515', 0.01],
		], self::summarize(SelfConsumptionReversalLib::getShares($eFinancialYearGaec, self::values([
			[1, '45511', 100.0],
			[2, '45512', 100.0],
			[3, '45513', 100.0],
			[4, '45514', 100.0],
			[5, '45515', 100.0],
		]), 0.03, $cAccount)), 'cinq parts égales de 0,03');

		$eFinancialYearIndividual = new FinancialYear(['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL]);

		$this->assertEquals([
			['108', 37.5],
		], self::summarize(SelfConsumptionReversalLib::getShares($eFinancialYearIndividual, new \Collection(), 37.5, $cAccount)), 'l\'exploitant individuel, tout au 108 même sans valeur saisie');

		$cAccount['108']['status'] = \account\Account::INACTIVE;

		$this->assertEquals([
			[NULL, 37.5],
		], self::summarize(SelfConsumptionReversalLib::getShares($eFinancialYearIndividual, new \Collection(), 37.5, $cAccount)), 'un 108 désactivé ne reçoit rien, la part attend');

		$this->assertEquals([], SelfConsumptionReversalLib::getShares($eFinancialYearGaec, new \Collection(), 37.5, $cAccount), 'une société sans valeur saisie n\'a aucune part');

	}

	/** Enregistre un montant par build(), comme le fera l'écran, et rend la ligne et les refus levés. */
	private function createReversal(?float $amount, ?string $date, string $status = SelfConsumptionReversal::ENTERED): array {

		$e = new SelfConsumptionReversal([
			'financialYear' => $this->eFinancialYear,
		]);

		$fw = new \FailWatch();

		$e->build(SelfConsumptionReversalLib::getPropertiesCreate(), [
			'status' => $status,
			'amount' => $amount,
			'date' => $date,
		]);

		if($fw->ok()) {
			SelfConsumptionReversalLib::create($e);
		}

		return [$e, $fw];

	}

	/** Des valeurs en mémoire, [id du client, compte de sa fiche, valeur]. */
	private static function values(array $values): \Collection {

		$cSelfConsumption = new \Collection();

		foreach($values as [$customer, $accountNumber, $value]) {
			$cSelfConsumption[] = new SelfConsumption([
				'customer' => new \selling\Customer(['id' => $customer, 'accountingAccountNumber' => $accountNumber]),
				'value' => $value,
			]);
		}

		return $cSelfConsumption;

	}

	private static function summarize(array $shares): array {
		return array_map(fn(array $share) => [$share['eAccount']->empty() ? NULL : $share['eAccount']['class'], $share['amount']], $shares);
	}

}
?>
