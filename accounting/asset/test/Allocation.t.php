<?php
namespace asset;

/**
 * L'affectation d'une part de subvention à un bien.
 *
 * Ce qui se vérifie ici, ce sont les deux plafonds — une subvention n'affecte pas plus qu'elle ne
 * vaut, et ne finance pas un bien au-delà de son coût — et le taux de subventionnement qui en
 * découle, puisque c'est lui qui transformera la dotation du bien en quote-part virée au résultat.
 *
 * Lancement : dev/test package=asset file=Allocation
 */
class AllocationTest extends AssetFixtureTest {

	private function eFinancialYear(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

	}

	/** Une fiche, subvention ou bien selon son compte. */
	private function createAsset(string $accountClass, float $value, array $values = []): Asset {

		$eFinancialYear = $this->eFinancialYear();

		$e = new Asset($values + [
			'accountNumber' => $accountClass,
			'accountLabel' => \account\AccountLabelLib::pad($accountClass),
			'value' => $value,
			'residualValue' => 0.0,
			'description' => 'TEST affectation',
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => AssetLib::isGrant(\account\AccountLabelLib::pad($accountClass)),
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $eFinancialYear['startDate'],
			'startDate' => $eFinancialYear['startDate'],
			'status' => Asset::ONGOING,
			'createdBy' => $this->getUser(),
		]);

		AssetLib::create($e);

		// La création recalcule le cumul repris depuis le plan théorique, et une fiche qui démarre le
		// jour de sa reprise n'a rien amorti avant : le cumul que le cas pose se réécrit comme le fait
		// le formulaire de la fiche, par la mise à jour, qui le garde tel quel.
		if($e['resumeDate'] !== NULL) {

			$e['economicAmortization'] = $values['economicAmortization'];
			AssetLib::update($e, ['economicAmortization']);

		}

		return AssetLib::getById($e['id']);

	}

	/** Un bien commencé avant l'exercice, ses dotations passées enregistrées comme les clôtures les écrivent. */
	private function createAssetAmortized(float $value, string $startDate, array $values = []): Asset {

		$eAsset = $this->createAsset('215', $value, ['startDate' => $startDate, 'acquisitionDate' => $startDate] + $values);

		foreach(AmortizationLib::computeTable($eAsset) as $period) {

			if($period['financialYear']['endDate'] < $this->eFinancialYear()['startDate']) {

				$eAmortization = new Amortization([
					'asset' => $eAsset,
					'amount' => $period['amortizationValue'],
					'type' => Amortization::ECONOMIC,
					'date' => $period['financialYear']['endDate'],
					'financialYear' => new \financialYear\FinancialYear(),
				]);

				Amortization::model()->insert($eAmortization);

			}

		}

		return AssetLib::getById($eAsset['id']);

	}

	private function createAllocation(Asset $eGrant, Asset $eAsset, float $amount): Allocation {

		$e = new Allocation([
			'grant' => $eGrant,
			'asset' => $eAsset,
			'amount' => $amount,
			'createdBy' => $this->getUser(),
		]);

		// Par le Lib et non par un insert direct : c'est lui qui initialise la part déjà reprise.
		AllocationLib::create($e);

		return $e;

	}

	/** Le build complet, tel que le formulaire l'emprunte. */
	private function isRejected(Asset $eGrant, Asset $eAsset, float $amount, Allocation $eAllocation = new Allocation()): bool {

		\user\ConnectionLib::setOnline($this->getUser());
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eFinancialYear();

		$fw = new \FailWatch();

		$eAllocation->build(AllocationLib::getPropertiesCreate(), [
			'grant' => $eGrant['id'],
			'asset' => $eAsset['id'],
			'amount' => (string)$amount,
		]);

		return $fw->ko();

	}

	public function testAllocatedAndRemainingAmounts(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eGrant = $this->createAsset('131', 10000.0);
		$eAssetOne = $this->createAsset('215', 6000.0);
		$eAssetTwo = $this->createAsset('215', 9000.0);

		$this->assertEquals(0.0, AllocationLib::getAllocatedAmount($eGrant), 'une subvention neuve n\'a rien affecté');
		$this->assertEquals(10000.0, AllocationLib::getRemainingAmount($eGrant), 'et tout reste à affecter');

		$eAllocation = $this->createAllocation($eGrant, $eAssetOne, 4000.0);
		$this->createAllocation($eGrant, $eAssetTwo, 2500.0);

		$this->assertEquals(6500.0, AllocationLib::getAllocatedAmount($eGrant), 'les affectations se somment');
		$this->assertEquals(3500.0, AllocationLib::getRemainingAmount($eGrant), 'le reste suit');

		// Modifier une affectation ne la compte pas contre elle-même, sinon toute hausse serait
		// refusée par le plafond qu'elle occupe déjà.
		$this->assertEquals(
			2500.0,
			AllocationLib::getAllocatedAmount($eGrant, $eAllocation),
			'l\'affectation en cours de modification est exclue du total'
		);

	}

	/** Le taux de subventionnement : la fraction du bien que la subvention finance. */
	public function testRateIsTheShareOfTheAssetFinanced(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eGrant = $this->createAsset('131', 10000.0);
		$eAsset = $this->createAsset('215', 8000.0);

		$eAllocation = $this->createAllocation($eGrant, $eAsset, 2000.0);
		$eAllocation['asset'] = $eAsset;

		$this->assertEquals(0.25, round(AllocationLib::getRate($eAllocation), 4), '2 000 € sur un bien de 8 000 € font 25 %');

		// La valeur résiduelle sort de la base : c'est elle qui sert de dénominateur au taux, comme
		// elle sert de base à l'amortissement.
		$eAssetResidual = $this->createAsset('215', 8000.0, ['residualValue' => 4000.0]);
		$eAllocationResidual = $this->createAllocation($eGrant, $eAssetResidual, 2000.0);
		$eAllocationResidual['asset'] = $eAssetResidual;

		$this->assertEquals(0.5, round(AllocationLib::getRate($eAllocationResidual), 4), 'la base amortissable fait le dénominateur');

	}

	/** Les deux côtés du lien : une subvention à gauche, un bien amortissable à droite. */
	public function testBothSidesOfTheLinkAreChecked(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eGrant = $this->createAsset('131', 10000.0);
		$eGrantOther = $this->createAsset('131', 5000.0);
		$eAsset = $this->createAsset('215', 6000.0);

		$eAssetOther = $this->createAsset('215', 6000.0);

		$this->assertEquals(FALSE, $this->isRejected($eGrant, $eAsset, 1000.0), 'une subvention vers un bien passe');
		$this->assertEquals(TRUE, $this->isRejected($eGrant, $eGrantOther, 1000.0), 'une subvention vers une subvention est refusée');

		// Un bien dans le rôle de la subvention : le côté droit est valide, seul le contrôle du côté
		// gauche peut refuser. Sans ce cas, neutraliser grant.check ne fait rien tomber.
		$this->assertEquals(TRUE, $this->isRejected($eAsset, $eAssetOther, 1000.0), 'un bien ne peut pas jouer le rôle de la subvention');

		// Un bien sans amortissement n'a pas de dotation, donc aucune quote-part à en tirer.
		$eAssetWithout = $this->createAsset('215', 6000.0, [
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
		]);

		$this->assertEquals(TRUE, $this->isRejected($eGrant, $eAssetWithout, 1000.0), 'un bien non amortissable est refusé');

	}

	/** Le plafond du bien : on ne finance pas au-delà du coût d'acquisition. */
	public function testAllocationCannotExceedTheAssetValue(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eGrant = $this->createAsset('131', 10000.0);
		$eAsset = $this->createAsset('215', 6000.0);

		$this->assertEquals(FALSE, $this->isRejected($eGrant, $eAsset, 6000.0), 'financer le bien en entier passe');
		$this->assertEquals(TRUE, $this->isRejected($eGrant, $eAsset, 6000.01), 'un centime de plus est refusé');
		$this->assertEquals(TRUE, $this->isRejected($eGrant, $eAsset, 0.0), 'et une affectation nulle aussi');

	}

	/** Le plafond de la subvention : la somme des affectations ne dépasse pas sa valeur. */
	public function testAllocationsCannotExceedTheGrantValue(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eGrant = $this->createAsset('131', 5000.0);
		$eAssetOne = $this->createAsset('215', 9000.0);
		$eAssetTwo = $this->createAsset('215', 9000.0);

		$this->createAllocation($eGrant, $eAssetOne, 4000.0);

		$this->assertEquals(FALSE, $this->isRejected($eGrant, $eAssetTwo, 1000.0), 'affecter le solde exact passe');
		$this->assertEquals(TRUE, $this->isRejected($eGrant, $eAssetTwo, 1000.01), 'un centime au-delà est refusé');

	}

	/**
	 * La sortie d'un bien subventionné rapporte au résultat le solde des subventions qui le
	 * financent. Ce solde est tenu sur l'affectation, il ne se déduit pas de la valeur nette du bien.
	 */
	public function testDisposalRecoversTheAllocationBalance(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$eGrant = $this->createAsset('131', 10000.0);
		$eAsset = $this->createAsset('215', 8000.0);

		$eAllocation = $this->createAllocation($eGrant, $eAsset, 2000.0);

		// La subvention n'a rien repris : l'affectation naît avec un solde entier.
		$this->assertEquals(0.0, round((float)$eAllocation['amountRecovered'], 2), 'rien de repris sur une subvention neuve');
		$this->assertEquals(2000.0, AllocationLib::getBalance($eAllocation), 'le solde vaut le montant affecté');

		$cOperation = AllocationLib::writeRecoveryOnDisposal(
			AssetLib::getById($eAsset['id']), $eFinancialYear, $eFinancialYear['endDate'], 1.0, simulate: TRUE
		);

		$this->assertEquals(2, $cOperation->count(), 'la reprise fait deux écritures');

		$debit = $cOperation->find(fn($e) => $e['type'] === \journal\Operation::DEBIT, limit: 1, default: new \journal\Operation());
		$credit = $cOperation->find(fn($e) => $e['type'] === \journal\Operation::CREDIT, limit: 1, default: new \journal\Operation());

		$this->assertEquals(2000.0, round((float)$debit['amount'], 2), 'la cession reprend le solde entier');
		$this->assertEquals(round((float)$debit['amount'], 2), round((float)$credit['amount'], 2), 'et l\'écriture est équilibrée');

		$this->assertTrue(\account\AccountLabelLib::isFromClass($debit['accountLabel'], \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS), 'le 139 au débit');
		$this->assertTrue(\account\AccountLabelLib::isFromClass($credit['accountLabel'], \account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS), 'le 747 au crédit');

		// Une cession partielle n'en reprend que la quote-part.
		$cOperationPartial = AllocationLib::writeRecoveryOnDisposal(
			AssetLib::getById($eAsset['id']), $eFinancialYear, $eFinancialYear['endDate'], 0.25, simulate: TRUE
		);

		$debitPartial = $cOperationPartial->find(fn($e) => $e['type'] === \journal\Operation::DEBIT, limit: 1, default: new \journal\Operation());

		$this->assertEquals(500.0, round((float)$debitPartial['amount'], 2), 'une cession du quart ne reprend que le quart du solde');

	}

	/**
	 * Une affectation posée sur une subvention déjà entamée hérite de sa part du passé, au prorata
	 * des montants. Sans cela, la somme des soldes dépasserait ce qui reste à reprendre.
	 */
	public function testAllocationInheritsItsShareOfThePast(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		// 10 000 € de subvention dont 9 000 € déjà repris.
		$eGrant = $this->createAsset('131', 10000.0, [
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 9000.0,
		]);

		$eAsset = $this->createAsset('215', 8000.0);

		// 2 000 € affectés, soit 20 % de la subvention : 20 % des 9 000 € déjà repris lui reviennent.
		$eAllocation = $this->createAllocation($eGrant, $eAsset, 2000.0);

		$this->assertEquals(1800.0, round((float)$eAllocation['amountRecovered'], 2), 'l\'affectation hérite de sa part du passé');
		$this->assertEquals(200.0, AllocationLib::getBalance($eAllocation), 'son solde en découle');

		// Le solde de l'affectation et celui de la part non affectée se partagent exactement ce qui
		// reste sur la subvention.
		$this->assertEquals(
			1000.0,
			round((float)$eGrant['value'] - $eGrant->sumAmortizations(), 2),
			'la subvention a bien 1 000 € à reprendre'
		);

		$cOperation = AllocationLib::writeRecoveryOnDisposal(
			AssetLib::getById($eAsset['id']), $eFinancialYear, $eFinancialYear['endDate'], 1.0, simulate: TRUE
		);

		$debit = $cOperation->find(fn($e) => $e['type'] === \journal\Operation::DEBIT, limit: 1, default: new \journal\Operation());

		$this->assertEquals(200.0, round((float)$debit['amount'], 2), 'la cession ne reprend que le solde de l\'affectation');

	}

	/**
	 * Une subvention reprise d'un cabinet a pu l'être plus vite que ses biens : la reprise à la cession s'arrête à ce
	 * qui reste sur la subvention, sinon le 139 dépasse le 131. Le solde de l'affectation, 200, se fixe à sa création
	 * sur le cumul repris de 9 000 ; le cumul corrigé ensuite à 9 900 ne laisse que 100 sur la subvention.
	 */
	public function testRecoveryNeverExceedsWhatIsLeftOnTheGrant(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		// 10 000 € de subvention dont 9 000 € déjà repris.
		$eGrant = $this->createAsset('131', 10000.0, [
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 9000.0,
		]);

		$eAsset = $this->createAsset('215', 8000.0, [
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 2000.0,
		]);

		// 2 000 € affectés, soit 20 % de la subvention : 20 % des 9 000 € déjà repris lui reviennent, son solde est de 200 €.
		$eAllocation = $this->createAllocation($eGrant, $eAsset, 2000.0);

		$this->assertEquals(200.0, AllocationLib::getBalance($eAllocation), 'le solde de l\'affectation');

		// Le cumul repris se corrige comme le formulaire de la fiche le permet, tant qu'aucune dotation n'est écrite.
		$eGrant['economicAmortization'] = 9900.0;
		AssetLib::update($eGrant, ['economicAmortization']);

		// Cession totale : la fraction cédée vaut 1.
		$cOperation = AllocationLib::writeRecoveryOnDisposal(
			AssetLib::getById($eAsset['id']), $eFinancialYear, $eFinancialYear['endDate'], 1.0, simulate: TRUE
		);

		$debit = $cOperation->find(fn($e) => $e['type'] === \journal\Operation::DEBIT, limit: 1, default: new \journal\Operation());

		$this->assertEquals(100.0, round((float)$debit['amount'], 2), 'la reprise s\'arrête aux 100 € qui restent sur la subvention, sous les 200 € du solde de l\'affectation');

	}

	/** Un bien sans subvention ne produit aucune écriture de reprise. */
	public function testDisposalWithoutGrantWritesNothing(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset('215', 8000.0);

		$this->assertEquals(
			0,
			AllocationLib::writeRecoveryOnDisposal($eAsset, $this->eFinancialYear(), $this->eFinancialYear()['endDate'], 1.0, simulate: TRUE)->count(),
			'aucune écriture sans affectation'
		);

	}

	/** L'exercice fait avancer le solde de chaque affectation, sans jamais le dépasser. */
	public function testClosingAdvancesEachAllocationBalance(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$eGrant = $this->createAsset('131', 10000.0);
		$eAsset = $this->createAsset('215', 8000.0);

		$eAllocation = $this->createAllocation($eGrant, $eAsset, 2000.0);

		$dotation = AmortizationLib::getPeriodAmortization(AssetLib::getById($eAsset['id']), $eFinancialYear);

		$this->assertTrue($dotation > 0, 'le bien dote bien sur cet exercice');

		AllocationLib::advance($eGrant, $eFinancialYear);

		$eAllocationReloaded = Allocation::model()->select(Allocation::getSelection())->whereId($eAllocation['id'])->get();

		// 2 000 € sur une base de 8 000 € : un quart de la dotation du bien.
		$this->assertEquals(
			round($dotation * 0.25, 2),
			round((float)$eAllocationReloaded['amountRecovered'], 2),
			'le solde avance de la quote-part de l\'exercice'
		);

		// Rejouée sur le même exercice, l'avance ne rend rien de plus : le cumul du bien est déjà rendu.
		AllocationLib::advance($eGrant, $eFinancialYear);

		$eAllocationReplayed = Allocation::model()->select(Allocation::getSelection())->whereId($eAllocation['id'])->get();

		$this->assertEquals((float)$eAllocationReloaded['amountRecovered'], (float)$eAllocationReplayed['amountRecovered'], 'un second passage ne reprend rien');

		// Jusqu'à la fin du bien, l'affectation est rendue en entier, jamais au-delà.
		for($i = 0; $i < 7; $i++) {

			$eFinancialYear = AmortizationLib::getNextFinancialYearForPlan($eFinancialYear, \financialYear\FinancialYearLib::getAll());
			AllocationLib::advance($eGrant, $eFinancialYear);

		}

		$eAllocationFinal = Allocation::model()->select(Allocation::getSelection())->whereId($eAllocation['id'])->get();

		$this->assertEquals(2000.0, round((float)$eAllocationFinal['amountRecovered'], 2), 'et s\'arrête au montant affecté');
		$this->assertEquals(0.0, AllocationLib::getBalance($eAllocationFinal), 'le solde tombe à zéro, jamais en dessous');

	}

	/**
	 * La quote-part d'une subvention combine ses affectations et sa part libre : chacune suit son
	 * rythme, et le total ne dépasse pas ce qui reste à reprendre.
	 */
	public function testQuotePartCombinesAllocatedAndFreeShares(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$eGrant = $this->createAsset('131', 10000.0);
		$eAsset = $this->createAsset('215', 8000.0);

		$sansAffectation = AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYear);

		$this->assertTrue($sansAffectation > 0, 'sans affectation, la subvention suit sa propre durée');

		$this->createAllocation($eGrant, $eAsset, 2000.0);

		$eGrantReloaded = AssetLib::getById($eGrant['id']);
		$avecAffectation = AmortizationLib::computeGrantQuotePart($eGrantReloaded, $eFinancialYear);

		$dotation = AmortizationLib::getPeriodAmortization(AssetLib::getById($eAsset['id']), $eFinancialYear);

		// 2 000 € suivent le bien au quart de sa dotation, les 8 000 € restants suivent la fiche.
		$this->assertEquals(
			round($dotation * 0.25 + $sansAffectation * 0.8, 2),
			$avecAffectation,
			'la quote-part additionne la part affectée et la part libre'
		);

	}

	/**
	 * Le plan qu'affichent la fiche d'une subvention affectée et l'aperçu de clôture suit le bien
	 * financé, et dit ce que la clôture écrira : le plan propre de la fiche annonçait une autre reprise.
	 */
	public function testAllocatedGrantTableFollowsTheFinancedAsset(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' +2 months'));

		$eGrant = $this->createAsset('131', 8000.0);
		$eAsset = $this->createAsset('215', 8000.0, ['economicDuration' => 120, 'fiscalDuration' => 120, 'startDate' => $startAsset, 'acquisitionDate' => $startAsset]);

		$this->createAllocation($eGrant, $eAsset, 8000.0);

		$eGrant = AssetLib::getById($eGrant['id']);
		$eAsset = AssetLib::getById($eAsset['id']);

		$grantTable = AmortizationLib::computeGrantTable($eGrant);
		$assetTable = AmortizationLib::computeTable($eAsset);

		$this->assertEquals(
			AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYear),
			$grantTable[0]['amortizationValue'],
			'le premier exercice affiche ce que la clôture reprendra'
		);

		$this->assertEquals(
			array_map(fn($period) => $period['amortizationValue'], $assetTable),
			array_map(fn($period) => $period['amortizationValue'], $grantTable),
			'affectée en entier, la subvention reprend au rythme du bien, exercice par exercice'
		);

		$this->assertTrue(
			AmortizationLib::computeTable($eGrant)[0]['amortizationValue'] !== $grantTable[0]['amortizationValue'],
			'le plan propre de la fiche ne vaut plus pour une subvention affectée'
		);

		$this->assertEquals(8000.0, end($grantTable)['amortizationValueCumulated'], 'le plan reprend toute la subvention, sans la dépasser');
		$this->assertEquals(0.0, end($grantTable)['endValue']);

	}

	/**
	 * Un bien amorti avant que la subvention arrive : les exercices qui précèdent la subvention n'ont rien
	 * repris et le plan n'en affiche rien. Le premier exercice reprend d'un coup la part de leurs dotations.
	 */
	public function testGrantTableSkipsTheYearsBeforeTheGrant(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'));

		$eGrant = $this->createAsset('131', 6000.0);
		$eAsset = $this->createAssetAmortized(6000.0, $startAsset);

		$this->createAllocation($eGrant, $eAsset, 6000.0);

		$eGrant = AssetLib::getById($eGrant['id']);

		$grantTable = AmortizationLib::computeGrantTable($eGrant);

		$this->assertEquals($eFinancialYear['startDate'], $grantTable[0]['financialYear']['startDate'], 'aucun exercice antérieur à la subvention n\'est affiché');

		$this->assertEquals(
			AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYear),
			$grantTable[0]['amortizationValue'],
			'le premier exercice affiche ce que la clôture reprendra'
		);

		$this->assertEquals(
			[3600.0, 1200.0, 1200.0],
			array_map(fn($period) => $period['amortizationValue'], $grantTable),
			'le premier exercice rattrape les deux dotations déjà pratiquées'
		);

		$this->assertEquals(2400.0, $this->getCatchUp($eGrant, $eFinancialYear), 'la part des exercices précédents');

	}

	/** Une subvention présente depuis l'origine du bien n'a rien à rattraper, un écart d'arrondi non plus. */
	public function testNoCatchUpFromTheOrigin(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$eGrant = $this->createAsset('131', 6000.0);
		$eAsset = $this->createAsset('215', 6000.0);

		$eAllocation = $this->createAllocation($eGrant, $eAsset, 6000.0);

		$this->assertEquals(NULL, $this->getCatchUp(AssetLib::getById($eGrant['id']), $eFinancialYear), 'aucun rattrapage');

		$eAssetGrantLate = $this->createAsset('131', 6000.0);
		$eAssetLate = $this->createAssetAmortized(6000.0, date('Y-m-d', strtotime($eFinancialYear['startDate'].' -1 year')));

		$eAllocation = $this->createAllocation($eAssetGrantLate, $eAssetLate, 6000.0);
		$eAllocation['amountRecovered'] = 1199.5;
		AllocationLib::update($eAllocation, ['amountRecovered']);

		$this->assertEquals(NULL, $this->getCatchUp(AssetLib::getById($eAssetGrantLate['id']), $eFinancialYear), 'un écart de moins d\'un euro n\'est pas un rattrapage');

	}

	/** Une subvention qui ne finance qu'une part du bien rattrape cette part, et le 139 ne dépasse pas le 131. */
	public function testCatchUpFollowsTheRate(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -3 years'));

		$eGrant = $this->createAsset('131', 1000.0);
		$eAsset = $this->createAssetAmortized(4000.0, $startAsset);

		$this->createAllocation($eGrant, $eAsset, 1000.0);

		$eGrant = AssetLib::getById($eGrant['id']);

		// Quatre dotations sur cinq à la fin de l'exercice, au quart.
		$this->assertEquals(800.0, AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYear), 'le cumul du bien au taux de la subvention');
		$this->assertEquals(600.0, $this->getCatchUp($eGrant, $eFinancialYear));

		$grantTable = AmortizationLib::computeGrantTable($eGrant);

		$this->assertEquals([800.0, 200.0], array_map(fn($period) => $period['amortizationValue'], $grantTable), 'et le bien finit d\'amortir avec elle');

		// La subvention n'a plus que 100 € à reprendre : le rattrapage n'annonce pas davantage
		$eAssetGrantLate = $this->createAsset('131', 1000.0, ['resumeDate' => $eFinancialYear['startDate'], 'economicAmortization' => 900.0]);

		$eAllocation = $this->createAllocation($eAssetGrantLate, $eAsset, 1000.0);
		$eAllocation['amountRecovered'] = 0.0;
		AllocationLib::update($eAllocation, ['amountRecovered']);

		$this->assertEquals(100.0, $this->getCatchUp(AssetLib::getById($eAssetGrantLate['id']), $eFinancialYear));
		$this->assertEquals(100.0, AmortizationLib::computeGrantQuotePart(AssetLib::getById($eAssetGrantLate['id']), $eFinancialYear), 'et la reprise s\'arrête à ce qui reste');

	}

	/** Le cumul d'avant l'entrée dans l'outil compte : un bien repris d'un cabinet est rattrapé comme un autre. */
	public function testCatchUpCountsTheResumedAmortization(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'));

		$eGrant = $this->createAsset('131', 6000.0);
		$eAsset = $this->createAsset('215', 6000.0, [
			'startDate' => $startAsset,
			'acquisitionDate' => $startAsset,
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 2400.0,
		]);

		$this->createAllocation($eGrant, $eAsset, 6000.0);

		$eGrant = AssetLib::getById($eGrant['id']);

		$this->assertEquals(3600.0, AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYear), 'le cumul repris compte');
		$this->assertEquals(2400.0, $this->getCatchUp($eGrant, $eFinancialYear));

	}

	/**
	 * Deux biens, un passé réparti au prorata : l'affectation en avance compense celle en retard, la subvention ne rend
	 * en tout que ce que ses biens ont amorti.
	 */
	public function testEarlyAllocationOffsetsTheLateOne(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -4 years'));

		$eGrant = $this->createAsset('131', 10000.0, [
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 4000.0,
		]);

		$eAssetOld = $this->createAssetAmortized(5000.0, $startAsset);
		$eAssetNew = $this->createAsset('215', 5000.0);

		// Le cabinet avait repris les quatre dotations du bien ancien : 2 000 € reviennent à chaque affectation.
		$this->createAllocation($eGrant, $eAssetOld, 5000.0);
		$this->createAllocation($eGrant, $eAssetNew, 5000.0);

		$eGrant = AssetLib::getById($eGrant['id']);

		$this->assertEquals(2000.0, AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYear), 'une dotation de chaque bien');
		$this->assertEquals(NULL, $this->getCatchUp($eGrant, $eFinancialYear), 'rien n\'est en retard en tout');

		$grantTable = AmortizationLib::computeGrantTable($eGrant);

		$this->assertEquals([2000.0, 1000.0, 1000.0, 1000.0, 1000.0], array_map(fn($period) => $period['amortizationValue'], $grantTable), 'et la subvention suit ses deux biens jusqu\'au bout');

	}

	/** Un exercice clos rend ce que sa clôture a enregistré, le solde d'aujourd'hui n'y change rien. */
	public function testClosedFinancialYearKeepsItsQuotePart(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$eGrant = $this->createAsset('131', 6000.0);
		$eAsset = $this->createAsset('215', 6000.0);

		$this->createAllocation($eGrant, $eAsset, 6000.0);

		AmortizationLib::amortizeGrant($eFinancialYear, AssetLib::getById($eGrant['id']), simulate: FALSE);

		$eGrant = AssetLib::getById($eGrant['id']);
		$eFinancialYearClosed = clone $eFinancialYear;
		$eFinancialYearClosed['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYearClosed['closeDate'] = $eFinancialYear['endDate'];

		$this->assertEquals(1200.0, AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYearClosed), 'ce que la clôture a enregistré');
		$this->assertEquals(NULL, $this->getCatchUp($eGrant, $eFinancialYearClosed));

	}

	/** Le rattrapage que le plan d'une subvention annonce sur un exercice. */
	private function getCatchUp(Asset $eAssetGrant, \financialYear\FinancialYear $eFinancialYear): ?float {

		foreach(AmortizationLib::computeGrantTable($eAssetGrant) as $period) {
			if($period['financialYear']['startDate'] === $eFinancialYear['startDate']) {
				return $period['catchUp'];
			}
		}

		return NULL;

	}

	/** Les clôtures d'une subvention jouées l'une après l'autre, et ce que chacune reprend. */
	private function getClosedQuoteParts(Asset $eGrant, \financialYear\FinancialYear $eFinancialYear, int $number): array {

		$quoteParts = [];

		for($i = 0; $i < $number; $i++) {

			$eGrant = AssetLib::getById($eGrant['id']);
			$quotePart = AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYear);

			AllocationLib::advance($eGrant, $eFinancialYear);

			// Le décor pose la reprise sans écriture, les exercices à venir n'existant pas
			$eAmortization = new Amortization([
				'asset' => $eGrant,
				'amount' => $quotePart,
				'type' => Amortization::ECONOMIC,
				'date' => $eFinancialYear['endDate'],
				'financialYear' => new \financialYear\FinancialYear(),
			]);

			Amortization::model()->insert($eAmortization);

			$quoteParts[] = $quotePart;
			$eFinancialYear = AmortizationLib::getNextFinancialYearForPlan($eFinancialYear, \financialYear\FinancialYearLib::getAll());

		}

		return $quoteParts;

	}

	/** Les clôtures reprennent ce que le plan annonçait, part non affectée comprise et bien démarré en cours d'année. */
	public function testClosingsFollowThePlan(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$startYears = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'));
		$startMonths = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years +3 months'));

		foreach([$startYears, $startMonths] as $startAsset) {

			$eGrant = $this->createAsset('131', 10000.0);
			$eAsset = $this->createAssetAmortized(6000.0, $startAsset);

			$this->createAllocation($eGrant, $eAsset, 6000.0);

			$plan = array_map(fn($period) => $period['amortizationValue'], AmortizationLib::computeGrantTable(AssetLib::getById($eGrant['id'])));

			if($startAsset === $startYears) {
				$this->assertEquals([4400.0, 2000.0, 2000.0, 800.0, 800.0], $plan, 'la part libre garde les annuités de sa fiche');
			}

			$quotePartFirst = $this->getClosedQuoteParts($eGrant, $eFinancialYear, 1);

			$this->assertEquals($plan, array_map(fn($period) => $period['amortizationValue'], AmortizationLib::computeGrantTable(AssetLib::getById($eGrant['id']))), 'une clôture ne change pas le plan');

			$eFinancialYearNext = AmortizationLib::getNextFinancialYearForPlan($eFinancialYear, \financialYear\FinancialYearLib::getAll());

			$this->assertEquals($plan, [...$quotePartFirst, ...$this->getClosedQuoteParts($eGrant, $eFinancialYearNext, count($plan) - 1)], 'les clôtures reprennent le plan');
			$this->assertEquals(10000.0, AssetLib::getById($eGrant['id'])->sumAmortizations(), 'et rien ne reste au 131');

		}

	}

	/** Le plan ne place rien sur un exercice antérieur au premier, qu'aucune clôture ne fera. */
	public function testGrantTableSkipsTheYearsBeforeTheFirstFinancialYear(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startFirst = \financialYear\FinancialYearLib::getAll()->sort(['startDate' => SORT_ASC])->first()['startDate'];
		$start = date('Y-m-d', strtotime($startFirst.' -1 year'));

		$values = ['startDate' => $start, 'acquisitionDate' => $start, 'economicDuration' => 120, 'fiscalDuration' => 120];

		$eGrant = $this->createAsset('131', 6000.0, $values);
		$eAsset = $this->createAsset('215', 6000.0, $values);

		$this->createAllocation($eGrant, $eAsset, 6000.0);

		$eGrant = AssetLib::getById($eGrant['id']);
		$grantTable = AmortizationLib::computeGrantTable($eGrant);

		$this->assertEquals($eFinancialYear['startDate'], $grantTable[0]['financialYear']['startDate'], 'le plan commence à l\'exercice ouvert');
		$this->assertEquals(AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYear), $grantTable[0]['amortizationValue'], 'avec ce que sa clôture reprendra');
		$this->assertEquals(4200.0, round(array_sum(array_column($grantTable, 'amortizationValue')), 2), 'sans la part des trois annuités que les comptes n\'ont pas passées');
		$this->assertEquals(NULL, $this->getCatchUp($eGrant, $eFinancialYear));

		// Une subvention et un bien présents sur un exercice clos, sans reprise à sa clôture : l'exercice ouvert la porte
		$startClosed = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -1 year'));

		$eAssetGrantClosed = $this->createAsset('131', 6000.0, ['startDate' => $startClosed, 'acquisitionDate' => $startClosed]);

		$this->createAllocation($eAssetGrantClosed, $this->createAssetAmortized(6000.0, $startClosed), 6000.0);

		$grantTableClosed = AmortizationLib::computeGrantTable(AssetLib::getById($eAssetGrantClosed['id']));

		$this->assertEquals($eFinancialYear['startDate'], $grantTableClosed[0]['financialYear']['startDate'], 'rien sur l\'exercice clos');
		$this->assertEquals([2400.0, 1200.0, 1200.0, 1200.0], array_column($grantTableClosed, 'amortizationValue'));

	}

	/** Une annuité passée que les comptes n'ont pas enregistrée n'est pas reprise, une annuité enregistrée l'est. */
	public function testMissingAmortizationIsNotCaughtUp(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'));

		$eGrant = $this->createAsset('131', 6000.0);
		$eAsset = $this->createAsset('215', 6000.0, ['startDate' => $startAsset, 'acquisitionDate' => $startAsset]);

		$this->createAllocation($eGrant, $eAsset, 6000.0);

		$eGrant = AssetLib::getById($eGrant['id']);

		$this->assertEquals(1200.0, AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYear), 'la seule dotation de l\'exercice');
		$this->assertTrue(AmortizationLib::hasAmortizationMissing($eGrant));

		$eAmortization = new Amortization([
			'asset' => $eAsset,
			'amount' => 1200.0,
			'type' => Amortization::ECONOMIC,
			'date' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' -1 day')),
			'financialYear' => new \financialYear\FinancialYear(),
		]);

		Amortization::model()->insert($eAmortization);

		$this->assertEquals(2400.0, AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYear), 'plus celle que les comptes portent');
		$this->assertEquals(1200.0, $this->getCatchUp($eGrant, $eFinancialYear));
		$this->assertTrue(AmortizationLib::hasAmortizationMissing($eGrant), 'l\'autre manque encore');

		$eAssetGrantWhole = $this->createAsset('131', 6000.0);

		$this->createAllocation($eAssetGrantWhole, $this->createAssetAmortized(6000.0, $startAsset), 6000.0);

		$this->assertFalse(AmortizationLib::hasAmortizationMissing(AssetLib::getById($eAssetGrantWhole['id'])));

	}

	/** Deux exercices ouverts : l'aperçu du second compte la clôture du premier, qui n'est pas un rattrapage. */
	public function testPreviewCountsThePreviousOpenFinancialYear(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearNext = AmortizationLib::getNextFinancialYearForPlan($eFinancialYear, \financialYear\FinancialYearLib::getAll());

		$eAssetGrant = $this->createAsset('131', 6000.0);

		$this->createAllocation($eAssetGrant, $this->createAssetAmortized(6000.0, date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'))), 6000.0);

		$eAssetGrant = AssetLib::getById($eAssetGrant['id']);

		$this->assertEquals(3600.0, AmortizationLib::computeGrantQuotePart($eAssetGrant, $eFinancialYear), 'le premier rattrape');
		$this->assertEquals(1200.0, AmortizationLib::computeGrantQuotePart($eAssetGrant, $eFinancialYearNext), 'le second n\'en rend que sa dotation');
		$this->assertEquals(NULL, $this->getCatchUp($eAssetGrant, $eFinancialYearNext), 'et n\'annonce aucun rattrapage');

	}

	/**
	 * Une subvention reprise alors que les comptes n'ont pas doté son bien : la reprise passée n'est pas opposée à la
	 * dotation des exercices suivants, et aucune annuité manquante n'est reprise de neuf.
	 */
	public function testRecoveredWithoutAmortizationFollowsTheNextOnes(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'));

		// Sans reprise passée, avec la reprise des deux annuités manquantes, avec une reprise qui les dépasse
		foreach([
			[0.0, [1200.0, 1200.0, 1200.0], 3600.0],
			[2400.0, [1200.0, 1200.0, 1200.0], 6000.0],
			[3000.0, [600.0, 1200.0, 1200.0], 6000.0],
		] as [$recovered, $quoteParts, $total]) {

			$eAssetGrant = $this->createAsset('131', 6000.0, [
				'resumeDate' => $eFinancialYear['startDate'],
				'economicAmortization' => $recovered,
			]);

			$eAsset = $this->createAsset('215', 6000.0, ['startDate' => $startAsset, 'acquisitionDate' => $startAsset]);

			$this->createAllocation($eAssetGrant, $eAsset, 6000.0);

			$this->assertEquals($quoteParts, array_column(AmortizationLib::computeGrantTable(AssetLib::getById($eAssetGrant['id'])), 'amortizationValue'), 'le plan après '.$recovered.' déjà repris');
			// La clôture enregistre la dotation du bien avant la reprise de la subvention
			$eAmortization = new Amortization([
				'asset' => $eAsset,
				'amount' => 1200.0,
				'type' => Amortization::ECONOMIC,
				'date' => $eFinancialYear['endDate'],
				'financialYear' => new \financialYear\FinancialYear(),
			]);

			Amortization::model()->insert($eAmortization);

			$this->assertEquals($quoteParts, $this->getClosedQuoteParts($eAssetGrant, $eFinancialYear, 3), 'et les clôtures après '.$recovered);
			$this->assertEquals($total, AssetLib::getById($eAssetGrant['id'])->sumAmortizations(), 'sans dépasser la subvention');

		}

	}

	/**
	 * Une affectation en avance retient celle dont les comptes n'ont pas enregistré les annuités : ce qui est retenu une
	 * année est rendu ensuite, et les clôtures suivent le plan jusqu'à la fin.
	 */
	public function testEarlyAllocationKeepsTheCreditOfTheOtherOne(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'));

		// L'avance du second retient toute la quote-part du premier, la moitié, ou plus que toute
		foreach([
			[4800.0, [0.0, 2400.0, 2400.0, 1200.0, 1200.0]],
			[3600.0, [1200.0, 2400.0, 2400.0, 1200.0, 1200.0]],
			[5400.0, [0.0, 1800.0, 2400.0, 1200.0, 1200.0]],
		] as [$recovered, $expected]) {

			$eAssetGrant = $this->createAsset('131', 12000.0, [
				'resumeDate' => $eFinancialYear['startDate'],
				'economicAmortization' => $recovered,
			]);

			// Les deux annuités passées du premier ne sont pas enregistrées, le second commence avec l'exercice
			$eAssetMissing = $this->createAsset('215', 6000.0, ['startDate' => $startAsset, 'acquisitionDate' => $startAsset]);
			$eAssetNew = $this->createAsset('215', 6000.0);

			$this->createAllocation($eAssetGrant, $eAssetMissing, 6000.0);
			$this->createAllocation($eAssetGrant, $eAssetNew, 6000.0);

			$this->assertEquals($expected, $this->getPlanFrom($eAssetGrant, $eFinancialYear), 'le plan après '.$recovered.' déjà repris');

			$quoteParts = [];
			$eFinancialYearClosed = $eFinancialYear;

			for($i = 0; $i < 5; $i++) {

				// La clôture enregistre la dotation de chaque bien avant la reprise de la subvention
				foreach([$eAssetMissing, $eAssetNew] as $eAsset) {
					$this->createAmortization($eAsset, AmortizationLib::getPeriodAmortization(AssetLib::getById($eAsset['id']), $eFinancialYearClosed), $eFinancialYearClosed);
				}

				$eAssetGrant = AssetLib::getById($eAssetGrant['id']);
				$quotePart = AmortizationLib::computeGrantQuotePart($eAssetGrant, $eFinancialYearClosed);

				AllocationLib::advance($eAssetGrant, $eFinancialYearClosed);

				// Une quote-part nulle n'enregistre rien
				if($quotePart > 0) {
					$this->createAmortization($eAssetGrant, $quotePart, $eFinancialYearClosed);
				}

				$quoteParts[] = $quotePart;
				$eFinancialYearClosed = AmortizationLib::getNextFinancialYearForPlan($eFinancialYearClosed, \financialYear\FinancialYearLib::getAll());

			}

			$this->assertEquals($expected, $quoteParts, 'et les clôtures après '.$recovered);
			$this->assertEquals(12000.0, AssetLib::getById($eAssetGrant['id'])->sumAmortizations(), 'la subvention est reprise en entier');

		}

	}

	/** Une annuité enregistrée et une autre non : seule la reprise qui dépasse la première est rapportée à la seconde. */
	public function testCreditCountsTheRecordedAmortization(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearBefore = new \financialYear\FinancialYear(['endDate' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' -1 day'))]);
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'));

		foreach([
			[0.0, 2400.0],
			[1200.0, 1200.0],
			[2400.0, 1200.0],
		] as [$recovered, $quotePart]) {

			$eAssetGrant = $this->createAsset('131', 6000.0, [
				'resumeDate' => $eFinancialYear['startDate'],
				'economicAmortization' => $recovered,
			]);

			$eAsset = $this->createAsset('215', 6000.0, ['startDate' => $startAsset, 'acquisitionDate' => $startAsset]);

			$this->createAmortization($eAsset, 1200.0, $eFinancialYearBefore);
			$this->createAllocation($eAssetGrant, $eAsset, 6000.0);

			$this->assertEquals($quotePart, AmortizationLib::computeGrantQuotePart(AssetLib::getById($eAssetGrant['id']), $eFinancialYear), 'après '.$recovered.' déjà repris');

		}

	}

	/** Le plan d'une subvention à partir d'un exercice, année par année, les années vides comprises. */
	private function getPlanFrom(Asset $eAssetGrant, \financialYear\FinancialYear $eFinancialYear): array {

		$table = AmortizationLib::computeGrantTable(AssetLib::getById($eAssetGrant['id']));

		return array_map(
			fn(int $year) => array_sum(array_map(
				fn(array $period) => substr($period['financialYear']['startDate'], 0, 4) === (string)$year ? $period['amortizationValue'] : 0.0,
				$table
			)),
			range((int)substr($eFinancialYear['startDate'], 0, 4), (int)substr($eFinancialYear['startDate'], 0, 4) + 4)
		);

	}

	private function createAmortization(Asset $eAsset, float $amount, \financialYear\FinancialYear $eFinancialYear): void {

		$eAmortization = new Amortization([
			'asset' => $eAsset,
			'amount' => $amount,
			'type' => Amortization::ECONOMIC,
			'date' => $eFinancialYear['endDate'],
			'financialYear' => new \financialYear\FinancialYear(),
		]);

		Amortization::model()->insert($eAmortization);

	}

	/** Une durée révisée recale la part libre sur les annuités qui restent, et tout est repris à la fin. */
	public function testFreeShareFollowsARevisedDuration(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearNext = AmortizationLib::getNextFinancialYearForPlan($eFinancialYear, \financialYear\FinancialYearLib::getAll());

		$eAssetGrant = $this->createAsset('131', 10000.0);

		$this->createAllocation($eAssetGrant, $this->createAsset('215', 6000.0), 6000.0);

		// 1 200 € du bien et 800 € de la part libre
		$this->assertEquals([2000.0], $this->getClosedQuoteParts($eAssetGrant, $eFinancialYear, 1));

		$eAssetGrant = AssetLib::getById($eAssetGrant['id']);
		$eAssetGrant['economicDuration'] = 96;
		AssetLib::update($eAssetGrant, ['economicDuration']);

		$eAssetGrant = AssetLib::getById($eAssetGrant['id']);

		$this->assertEquals(round(1200 + 3200 / 7, 2), AmortizationLib::computeGrantQuotePart($eAssetGrant, $eFinancialYearNext), 'les 3 200 € qui restent sur les sept années à venir');

		$grantTable = AmortizationLib::computeGrantTable($eAssetGrant);

		$this->assertEquals(10000.0, end($grantTable)['amortizationValueCumulated'], 'et la subvention est reprise en entier');

	}

	/** Le nombre d'écritures qui soldent une subvention, son compte au débit. */
	private function countSettlements(Asset $eGrant): int {

		return \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type']])
			->whereAsset($eGrant)
			->getCollection()
			->find(fn($e) => $e['operation']['accountLabel'] === $eGrant['accountLabel'] and $e['operation']['type'] === \journal\Operation::DEBIT)
			->count();

	}

	/** Une fiche finie avant son bien continue d'être reprise, et n'est soldée qu'une fois. */
	public function testGrantIsSettledOnce(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearNext = AmortizationLib::getNextFinancialYearForPlan($eFinancialYear, \financialYear\FinancialYearLib::getAll());

		$this->assertTrue($eFinancialYearNext->exists(), 'le décor a un exercice suivant');

		$eGrant = $this->createAsset('131', 6000.0, ['economicDuration' => 12, 'fiscalDuration' => 12]);
		$eAsset = $this->createAsset('215', 6000.0);

		$this->createAllocation($eGrant, $eAsset, 6000.0);

		AmortizationLib::amortizeGrant($eFinancialYear, AssetLib::getById($eGrant['id']), simulate: FALSE);

		$eGrant = AssetLib::getById($eGrant['id']);

		$this->assertEquals(Asset::ENDED, $eGrant['status']);
		$this->assertEquals(1, $this->countSettlements($eGrant), 'la fin de la fiche solde le 131');

		AmortizationLib::amortizeGrant($eFinancialYearNext, $eGrant, simulate: FALSE);

		$eGrant = AssetLib::getById($eGrant['id']);

		$this->assertEquals(2400.0, $eGrant->sumAmortizations(), 'la reprise continue avec le bien');
		$this->assertEquals(1, $this->countSettlements($eGrant), 'le 131 n\'est pas soldé une seconde fois');

	}

	/** Une fiche importée terminée n'a rien soldé : la reprise qui l'achève solde son compte. */
	public function testImportedEndedGrantIsSettled(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -6 years'));

		$values = ['startDate' => $startAsset, 'acquisitionDate' => $startAsset];

		$eGrant = $this->createAsset('131', 6000.0, $values);
		$eAsset = $this->createAssetAmortized(6000.0, $startAsset);

		$this->createAllocation($eGrant, $eAsset, 6000.0);

		$eGrant['status'] = Asset::ENDED;
		AssetLib::update($eGrant, ['status']);

		AmortizationLib::amortizeGrant($eFinancialYear, AssetLib::getById($eGrant['id']), simulate: FALSE);

		$eGrant = AssetLib::getById($eGrant['id']);

		$this->assertEquals(6000.0, $eGrant->sumAmortizations(), 'le bien déjà amorti fait tout reprendre');
		$this->assertEquals(1, $this->countSettlements($eGrant), 'et le 131 est soldé');

		$balances = [];

		foreach(\journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount']])
			->whereAsset($eGrant)
			->getCollection() as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];
			$class = mb_substr($eOperation['accountLabel'], 0, 3);

			$balances[$class] ??= 0.0;
			$balances[$class] += ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];

		}

		ksort($balances);

		$this->assertEquals(['131' => 6000.0, '139' => 0.0, '747' => -6000.0], $balances, 'contre un 139 du même montant, pour une reprise entière au résultat');

	}

	/** La reprise ne dépend pas de la TVA. Au livre des recettes, rien n'est repris. */
	public function testCatchUpInEachRegime(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'));

		$eAssetGrant = $this->createAsset('131', 6000.0);

		$this->createAllocation($eAssetGrant, $this->createAssetAmortized(6000.0, $startAsset), 6000.0);

		$eStructure = \structure\Structure::getConnected();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eStructure, $eFinancialYear, $eAssetGrant) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingMode' => $accountingMode]);
			\financialYear\FinancialYearLib::deleteCache($eStructure);

			\structure\ConfigurationHistory::model()
				->whereStructure($eStructure)
				->whereField('hasVat')
				->delete();
			\structure\ConfigurationHistoryLib::createForPeriod($eStructure, 'hasVat', $hasVat, $eFinancialYear['startDate']);

			$cAssetGrant = new \Collection([$eAssetGrant['id'] => AssetLib::getById($eAssetGrant['id'])]);

			AmortizationLib::simulateGrants(\financialYear\FinancialYearLib::getById($eFinancialYear['id']), $cAssetGrant);

			$amounts = isset($cAssetGrant->first()['operations']) ? $cAssetGrant->first()['operations']->getColumn('amount') : [];

			$this->assertEquals(
				($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? [] : [3600.0, 3600.0],
				$amounts,
				$regime
			);

		});

		// L'annulation de fin de test rend la base à son régime, pas la mémoire
		\financialYear\FinancialYearLib::deleteCache($eStructure);

	}

	/** Une affectation posée après un rattrapage n'hérite que du passé que les autres n'ont pas rendu. */
	public function testAllocationAfterACatchUpInheritsTheFreeShare(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -3 years'));

		$eGrant = $this->createAsset('131', 10000.0);
		$eAssetOld = $this->createAssetAmortized(5000.0, $startAsset);

		$this->createAllocation($eGrant, $eAssetOld, 5000.0);

		// Quatre dotations du bien, et une annuité de la part libre.
		$this->assertEquals([5000.0], $this->getClosedQuoteParts($eGrant, $eFinancialYear, 1));

		$eAllocationNew = $this->createAllocation($eGrant, $this->createAsset('215', 5000.0), 5000.0);

		$this->assertEquals(1000.0, (float)$eAllocationNew['amountRecovered'], 'elle porte l\'annuité de la part libre');

		$recovered = array_sum(AllocationLib::getRecovered(AllocationLib::getByGrant($eGrant)));

		$this->assertEquals(AssetLib::getById($eGrant['id'])->sumAmortizations(), $recovered, 'les affectations portent ce que la subvention a repris, ni plus ni moins');

	}

	/** Une valeur résiduelle relevée fait passer le cumul du bien au-dessus de sa base : l'affectation ne rend que son solde. */
	public function testQuotePartStopsAtTheAllocationAmount(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -3 years'));

		$eGrant = $this->createAsset('131', 10000.0, ['economicDuration' => 1200]);
		$eAsset = $this->createAsset('215', 6000.0, ['startDate' => $startAsset, 'acquisitionDate' => $startAsset, 'resumeDate' => $eFinancialYear['startDate'], 'economicAmortization' => 4000.0]);

		$eAllocation = $this->createAllocation($eGrant, $eAsset, 3000.0);

		$eAsset['residualValue'] = 3000.0;
		AssetLib::update($eAsset, ['residualValue']);

		$cAllocation = AllocationLib::getByGrant($eGrant);
		$due = AllocationLib::getDue(AllocationLib::getAssets($eGrant, $cAllocation), $eFinancialYear['endDate']);

		$this->assertTrue($due[$eAllocation['id']] > 3000.0, 'le bien a amorti plus que sa nouvelle base');
		$this->assertEquals([$eAllocation['id'] => 3000.0], AllocationLib::computeQuoteParts($cAllocation, $due, AllocationLib::getRecovered($cAllocation)), 'l\'affectation s\'arrête à son montant');

	}

	/** Vendu ou mis au rebut avant la première clôture, le bien rend tout le solde, rattrapage compris. */
	public function testDisposalBeforeTheFirstCatchUp(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'));

		foreach([Asset::SALE, Asset::SCRAPPING] as $reason) {

			$eGrant = $this->createAsset('131', 6000.0);
			$eAsset = $this->createAssetAmortized(6000.0, $startAsset);

			$this->createAllocation($eGrant, $eAsset, 6000.0);

			AssetLib::dispose(AssetLib::getById($eAsset['id']), [
				'disposalReason' => $reason,
				'endedDate' => $eFinancialYear['endDate'],
				'amountSold' => ($reason === Asset::SALE) ? 1500.0 : 0.0,
			], FALSE);

			$eGrant = AssetLib::getById($eGrant['id']);

			$this->assertEquals(6000.0, $eGrant->sumAmortizations(), 'la sortie '.$reason.' reprend tout');
			$this->assertTrue(AllocationLib::getByGrant($eGrant)->first()->isSettled(), 'l\'affectation du bien sorti reste, soldée');
			$this->assertEquals(0.0, (float)array_sum(array_column(AmortizationLib::computeGrantTable($eGrant), 'amortizationValue')), 'et la clôture n\'a plus rien à reprendre, la cession datée de son dernier jour');

		}

	}

	/**
	 * Une cession entre deux clôtures, un bien à annuités passées non enregistrées : la subvention est reprise en entier,
	 * comme quand les dotations de ce bien sont enregistrées. La clôture d'un exercice qui porte une cession saute la
	 * subvention, que la suivante rejoint.
	 */
	public function testDisposalKeepsTheCredit(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$financialYears = $this->createNextFinancialYears(5);

		$startDate = $financialYears[0]['startDate'];
		$startMissing = date('Y-m-d', strtotime($startDate.' -2 years'));

		// Subvention, reprise d'avant l'entrée dans l'outil, début de l'autre bien, exercice et jour de sa sortie, part sortie,
		// et ce qui n'est pas repris
		foreach([
			'deux biens anciens, au rebut le dernier jour' => [12000.0, 4800.0, $startMissing, 0, '12-31', 6000.0, 0.0],
			'deux biens anciens, au rebut en cours d\'exercice' => [12000.0, 4800.0, $startMissing, 0, '06-30', 6000.0, 0.0],
			'le bien en avance, au rebut le dernier jour' => [12000.0, 4800.0, $startDate, 1, '12-31', 6000.0, 0.0],
			'le bien en avance, au rebut en cours d\'exercice' => [12000.0, 4800.0, $startDate, 1, '06-30', 6000.0, 0.0],
			'le bien en avance, au rebut avant toute clôture' => [12000.0, 4800.0, $startDate, 0, '06-30', 6000.0, 0.0],
			'le bien très en avance, au rebut le dernier jour' => [12000.0, 5400.0, $startDate, 1, '12-31', 6000.0, 0.0],
			'le bien qui a compensé l\'autre, au rebut après' => [12000.0, 3600.0, $startDate, 1, '06-30', 6000.0, 0.0],
			'le bien qui a compensé l\'autre, au rebut bien après' => [12000.0, 3600.0, $startDate, 3, '12-31', 6000.0, 0.0],
			'une avance qui couvre les annuités manquantes, au rebut avant toute clôture' => [12000.0, 2400.0, $startDate, 0, '06-30', 6000.0, 0.0],
			'une avance qui couvre les annuités manquantes, au rebut après' => [12000.0, 2400.0, $startDate, 1, '06-30', 6000.0, 0.0],
			'une part libre, le bien en avance au rebut après' => [13000.0, 5200.0, $startDate, 1, '06-30', 6000.0, 0.0],
			'une part libre, le bien très en avance au rebut après' => [13000.0, 5850.0, $startDate, 1, '12-31', 6000.0, 0.0],
			'le bien en avance, vendu pour moitié' => [12000.0, 4800.0, $startDate, 1, '12-31', 3000.0, 0.0],
			'le bien en avance, vendu pour moitié avant toute clôture' => [12000.0, 4800.0, $startDate, 0, '06-30', 3000.0, 0.0],
			'une avance qui couvre les annuités manquantes, vendu pour moitié' => [12000.0, 2400.0, $startDate, 0, '06-30', 3000.0, 0.0],
			'une part libre, une avance qui couvre les annuités manquantes, au rebut avant toute clôture' => [13000.0, 2600.0, $startDate, 0, '06-30', 6000.0, 0.0],
			'une annuité manquante que rien n\'a reprise, au rebut après' => [12000.0, 1200.0, $startDate, 1, '06-30', 6000.0, 1200.0],
			'une annuité manquante que rien n\'a reprise, au rebut bien après' => [12000.0, 1200.0, $startDate, 3, '12-31', 6000.0, 1200.0],
		] as $label => [$value, $recovered, $startOther, $disposalYear, $disposalDay, $disposed, $left]) {

			$eAssetGrant = $this->createAsset('131', $value, ['resumeDate' => $startDate, 'economicAmortization' => $recovered]);
			$eAssetMissing = $this->createAsset('215', 6000.0, ['startDate' => $startMissing, 'acquisitionDate' => $startMissing]);
			$eAssetOther = $this->createAsset('215', 6000.0, ['startDate' => $startOther, 'acquisitionDate' => $startOther]);

			$this->createAllocation($eAssetGrant, $eAssetMissing, 6000.0);
			$this->createAllocation($eAssetGrant, $eAssetOther, 6000.0);

			$quoteParts = [];
			$sum = $recovered;

			foreach($financialYears as $year => $eFinancialYear) {

				if($year === $disposalYear) {

					$input = [
						'disposalReason' => Asset::SALE,
						'endedDate' => substr($eFinancialYear['startDate'], 0, 5).$disposalDay,
						'amountSold' => 500.0,
					];

					if($disposed === 6000.0) {

						$recoveredBefore = AllocationLib::getRecovered(AllocationLib::getByGrant($eAssetGrant));

						$cOperationSimulated = AssetLib::dispose(AssetLib::getById($eAssetOther['id']), $input, TRUE);

						$this->assertEquals($recoveredBefore, AllocationLib::getRecovered(AllocationLib::getByGrant($eAssetGrant)), $label.' : l\'aperçu n\'écrit rien');

						AssetLib::dispose(AssetLib::getById($eAssetOther['id']), $input, FALSE);

						$this->assertEquals(
							round(AssetLib::getById($eAssetGrant['id'])->sumAmortizations() - $sum, 2),
							round($cOperationSimulated->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS) and $e['type'] === \journal\Operation::DEBIT)->sum('amount'), 2),
							$label.' : l\'aperçu'
						);

					} else {
						AssetLib::disposePartially(AssetLib::getById($eAssetOther['id']), $disposed, $input, simulate: FALSE);
					}

				}

				AssetLib::amortizeAll($eFinancialYear);

				\financialYear\FinancialYear::model()->update($eFinancialYear, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => $eFinancialYear['endDate']]);
				\financialYear\FinancialYearLib::deleteCache($this->eStructure);

				$sumNext = AssetLib::getById($eAssetGrant['id'])->sumAmortizations();

				$quoteParts[] = round($sumNext - $sum, 2);
				$sum = $sumNext;

			}

			$this->assertEquals($value - $left, round($sum, 2), $label.' : '.implode(', ', $quoteParts));

			foreach($financialYears as $eFinancialYear) {
				\financialYear\FinancialYear::model()->update($eFinancialYear, ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);
			}

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		}

	}

	/**
	 * La cession rapporte la part du bien sorti (CGI, art. 42 septies, 1) : elle reste affectée, n'est plus à rattacher, et
	 * les autres biens continuent d'être repris à leur rythme.
	 */
	public function testDisposedAllocationStaysSettled(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$financialYears = $this->createNextFinancialYears(6);

		// Part du bien sortie, valeur de la subvention, reste à affecter après la sortie, reprises de chaque exercice. La
		// clôture qui porte la cession reprend aussi le bien conservé, en même temps que la cession rapporte l'autre.
		foreach([
			'cédé en entier' => [6000.0, 12000.0, 0.0, [7200.0, 1200.0, 1200.0, 1200.0, 1200.0, 0.0, 0.0]],
			'cédé pour moitié' => [3000.0, 12000.0, 0.0, NULL],
			'avec une part libre' => [6000.0, 15000.0, 3000.0, NULL],
		] as $label => [$disposed, $value, $remaining, $expected]) {

			$eAssetGrant = $this->createAsset('131', $value);
			$eAssetKept = $this->createAsset('215', 6000.0);
			$eAssetDisposed = $this->createAsset('215', 6000.0);
			$eAssetAdded = $this->createAsset('215', 6000.0);

			$this->createAllocation($eAssetGrant, $eAssetKept, 6000.0);
			$this->createAllocation($eAssetGrant, $eAssetDisposed, 6000.0);

			$input = [
				'disposalReason' => Asset::SALE,
				'endedDate' => substr($financialYears[0]['startDate'], 0, 5).'06-30',
				'amountSold' => 500.0,
			];

			if($disposed === 6000.0) {
				AssetLib::dispose(AssetLib::getById($eAssetDisposed['id']), $input, FALSE);
			} else {
				AssetLib::disposePartially(AssetLib::getById($eAssetDisposed['id']), $disposed, $input, simulate: FALSE);
			}

			$cAllocation = AllocationLib::getByAsset($eAssetDisposed);

			$this->assertEquals([1, $disposed, $disposed], [$cAllocation->count(), (float)$cAllocation->first()['amount'], (float)$cAllocation->first()['amountRecovered']], $label.' : la part sortie reste, soldée');
			$this->assertFalse(AllocationLib::getById($cAllocation->first()['id'])->acceptDelete(), $label.' : et ne se supprime plus');
			$this->assertEquals($remaining, AllocationLib::getRemainingAmount($eAssetGrant), $label.' : elle n\'est plus à affecter');
			$this->assertTrue($this->isRejected($eAssetGrant, $eAssetAdded, $remaining + 0.01), $label.' : un autre bien ne la reçoit pas');

			if($remaining > 0.0) {
				$this->assertFalse($this->isRejected($eAssetGrant, $eAssetAdded, $remaining), $label.' : la part libre reste affectable');
				$this->assertEquals(0.0, (float)$this->createAllocation($eAssetGrant, $eAssetAdded, $remaining)['amountRecovered'], $label.' : sans hériter de la reprise de la cession');
			}

			$quoteParts = [];
			$sum = 0.0;

			foreach($financialYears as $eFinancialYear) {

				AssetLib::amortizeAll($eFinancialYear);

				\financialYear\FinancialYear::model()->update($eFinancialYear, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => $eFinancialYear['endDate']]);
				\financialYear\FinancialYearLib::deleteCache($this->eStructure);

				$sumNext = AssetLib::getById($eAssetGrant['id'])->sumAmortizations();

				$quoteParts[] = round($sumNext - $sum, 2);
				$sum = $sumNext;

			}

			if($expected !== NULL) {
				$this->assertEquals($expected, $quoteParts, $label.' : les autres biens sont repris à leur rythme');
			}

			$this->assertEquals($value, round($sum, 2), $label);

			foreach($financialYears as $eFinancialYear) {
				\financialYear\FinancialYear::model()->update($eFinancialYear, ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);
			}

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		}

	}

	/** Une part reprise avant l'entrée dans l'outil n'a plus rien à reprendre à la cession, qui n'écrit pas de ligne nulle. */
	public function testDisposalWithNothingLeftToRecover(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$eAssetGrant = $this->createAsset('131', 12000.0, ['resumeDate' => $eFinancialYear['startDate'], 'economicAmortization' => 12000.0]);
		$eAsset = $this->createAsset('215', 6000.0);

		$eAllocation = $this->createAllocation($eAssetGrant, $eAsset, 6000.0);

		$this->assertTrue(AllocationLib::getById($eAllocation['id'])->acceptDelete(), 'le bien présent, elle se supprime');

		AssetLib::dispose(AssetLib::getById($eAsset['id']), [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 500.0,
		], FALSE);

		$this->assertEquals(0, Amortization::model()->whereAsset($eAssetGrant)->count(), 'rien n\'est écrit');
		$this->assertFalse(AllocationLib::getById($eAllocation['id'])->acceptDelete(), 'le bien sorti, elle reste');
		$this->assertEquals(6000.0, AllocationLib::getRemainingAmount($eAssetGrant), 'et sa part n\'est plus à affecter');

	}

	/**
	 * Une clôture qui n'a rien à reprendre, l'avance d'un bien couvrant le dû de l'autre, n'écrit pas de ligne : la
	 * cession qui suit tient pourtant cette avance pour rendue.
	 */
	public function testDisposalAfterAClosingWithNothingToRecover(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$financialYears = $this->createNextFinancialYears(3);

		$eAssetGrant = $this->createAsset('131', 12000.0, ['resumeDate' => $financialYears[0]['startDate'], 'economicAmortization' => 4800.0]);
		$eAssetLate = $this->createAssetAmortized(6000.0, date('Y-m-d', strtotime($financialYears[0]['startDate'].' -2 years')));
		$eAssetEarly = $this->createAsset('215', 6000.0);

		$this->createAllocation($eAssetGrant, $eAssetLate, 6000.0);
		$this->createAllocation($eAssetGrant, $eAssetEarly, 6000.0);

		AssetLib::amortizeAll($financialYears[0]);

		\financialYear\FinancialYear::model()->update($financialYears[0], ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => $financialYears[0]['endDate']]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->assertEquals(0, Amortization::model()->whereAsset($eAssetGrant)->count(), 'la clôture n\'a rien à reprendre');

		AssetLib::dispose(AssetLib::getById($eAssetEarly['id']), [
			'disposalReason' => Asset::SALE,
			'endedDate' => substr($financialYears[1]['startDate'], 0, 5).'06-30',
			'amountSold' => 500.0,
		], FALSE);

		// 2 400 d'avance, dont 1 200 ont couvert l'autre bien à la clôture : 4 800 restent à rendre.
		$this->assertEquals(4800.0, AssetLib::getById($eAssetGrant['id'])['cAmortization']->sum('amount'));
		$this->assertEquals(3600.0, (float)AllocationLib::getByAsset($eAssetLate)->first()['amountRecovered']);

		\financialYear\FinancialYear::model()->update($financialYears[0], ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Un exercice au livre des recettes ne reprend rien, sa clôture n'arrête pas les deux cumuls : lue comme les autres,
	 * elle effacerait le crédit des annuités que la subvention a reprises avant ses biens, dès que ceux-ci ont doté dans
	 * cet exercice. Le produit n'y écrit aucune dotation (`AssetLib::amortizeAll()`), le décor les pose à la main.
	 */
	public function testCashReceiptsClosingIsNotARecovery(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$financialYears = $this->createNextFinancialYears(7);
		$startLate = date('Y-m-d', strtotime($financialYears[0]['startDate'].' -2 years'));
		$values = ['economicDuration' => 84, 'fiscalDuration' => 84];

		$eAssetGrant = $this->createAsset('131', 15000.0, $values + ['resumeDate' => $financialYears[0]['startDate'], 'economicAmortization' => 4800.0]);
		$eAssetLate = $this->createAsset('215', 6000.0, $values + ['startDate' => $startLate, 'acquisitionDate' => $startLate]);
		$eAssetEarly = $this->createAsset('215', 6000.0, $values);
		$eAssetOther = $this->createAsset('215', 3000.0, $values);

		$this->createAllocation($eAssetGrant, $eAssetLate, 6000.0);
		$this->createAllocation($eAssetGrant, $eAssetEarly, 6000.0);
		$this->createAllocation($eAssetGrant, $eAssetOther, 3000.0);

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue et de clore sans ses contrôles, que ce test n'éprouve pas
		\financialYear\FinancialYear::model()->update($financialYears[1], ['accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		foreach($financialYears as $position => $eFinancialYear) {

			if($position === 1) {
				foreach([$eAssetLate, $eAssetEarly, $eAssetOther] as $eAsset) {
					$this->createAmortization($eAsset, round((float)$eAsset['value'] / 7, 2), $eFinancialYear);
				}
			}

			AssetLib::amortizeAll(\financialYear\FinancialYearLib::getById($eFinancialYear['id']));

			\financialYear\FinancialYear::model()->update($eFinancialYear, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => $eFinancialYear['endDate']]);
			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		}

		$this->assertEquals(15000.0, round(AssetLib::getById($eAssetGrant['id'])->sumAmortizations(), 2), 'la subvention est reprise en entier');

		foreach($financialYears as $eFinancialYear) {
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);
		}

		// L'annulation de fin de test rend la base à ses exercices, pas la mémoire
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * La clôture de l'exercice d'une cession reprend les biens conservés en même temps que la cession rapporte le bien
	 * sorti (CGI, art. 42 septies, 1), y compris quand il sort le dernier jour, et ne reprend rien deux fois quand
	 * l'exercice est rouvert puis refermé.
	 */
	public function testClosingOfTheDisposalYearRecoversTheKeptAssets(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		foreach([
			'en cours d\'exercice' => substr($eFinancialYear['startDate'], 0, 5).'06-30',
			'le dernier jour' => $eFinancialYear['endDate'],
		] as $label => $endedDate) {

			$eAssetGrant = $this->createAsset('131', 12000.0);
			$eAssetKept = $this->createAsset('215', 6000.0);
			$eAssetDisposed = $this->createAsset('215', 6000.0);

			$this->createAllocation($eAssetGrant, $eAssetKept, 6000.0);
			$this->createAllocation($eAssetGrant, $eAssetDisposed, 6000.0);

			AssetLib::dispose(AssetLib::getById($eAssetDisposed['id']), [
				'disposalReason' => Asset::SALE,
				'endedDate' => $endedDate,
				'amountSold' => 500.0,
			], FALSE);

			$eAssetGrant = AssetLib::getById($eAssetGrant['id']);

			$this->assertEquals(6000.0, $eAssetGrant->sumAmortizations(), $label.' : la cession rapporte la part du bien sorti');
			$this->assertEquals(1200.0, AmortizationLib::computeGrantQuotePart($eAssetGrant, $eFinancialYear), $label.' : l\'aperçu annonce l\'annuité du bien conservé');

			AssetLib::amortizeAll($eFinancialYear);
			AssetLib::amortizeAll($eFinancialYear);

			$eAssetGrant = AssetLib::getById($eAssetGrant['id']);

			$this->assertEquals(7200.0, $eAssetGrant->sumAmortizations(), $label.' : la clôture la reprend, une fois');
			$this->assertEquals(1200.0, (float)array_sum(array_column(array_filter(AmortizationLib::computeGrantTable($eAssetGrant), fn(array $period) => $period['financialYear']['endDate'] === $eFinancialYear['endDate']), 'amortizationValue')), $label.' : et le plan ne compte que sa reprise pour l\'exercice');
			$this->assertEquals(1200.0, (float)AllocationLib::getByAsset($eAssetKept)->first()['amountRecovered'], $label.' : et l\'affectation du bien conservé avance');

		}

	}

	/**
	 * Une subvention dont la dernière reprise est la cession de son bien est reprise en entier : la clôture n'a plus rien à
	 * reprendre, et solde son compte contre le 139 (PCG 1211-13), une fois, aperçu compris.
	 */
	public function testGrantRecoveredByADisposalIsSettled(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		// Le 138 suit le 131 : l'outil le solde contre le même 139. Le plan générique n'a pas de 138, la structure qui
		// y inscrit une subvention l'a créé, comme le décor
		if(\account\AccountLib::askByClass('138', eFinancialYear: $eFinancialYear)->empty()) {
			\account\AccountLib::create(new \account\Account([
				'financialYear' => $eFinancialYear,
				'class' => '138',
				'description' => 'Autres subventions d\'investissement',
				'visible' => TRUE,
				'status' => \account\Account::ACTIVE,
			]));
		}

		foreach(['131', '138'] as $accountClass) {

			$eAssetGrant = $this->createAsset($accountClass, 6000.0);
			$eAsset = $this->createAsset('215', 6000.0);

			$this->createAllocation($eAssetGrant, $eAsset, 6000.0);

			AssetLib::dispose(AssetLib::getById($eAsset['id']), [
				'disposalReason' => Asset::SALE,
				'endedDate' => substr($eFinancialYear['startDate'], 0, 5).'06-30',
				'amountSold' => 500.0,
			], FALSE);

			$cAssetGrant = new \Collection([AssetLib::getById($eAssetGrant['id'])]);
			AmortizationLib::simulateGrants($eFinancialYear, $cAssetGrant);

			$this->assertEquals([6000.0, 6000.0], $cAssetGrant->first()['operations']->getColumn('amount'), $accountClass.' : l\'aperçu annonce le solde');
			$this->assertEquals(0, $this->countSettlements($eAssetGrant), $accountClass.' : sans l\'écrire');

			AssetLib::amortizeAll($eFinancialYear);
			AssetLib::amortizeAll($eFinancialYear);

			$eAssetGrant = AssetLib::getById($eAssetGrant['id']);

			$this->assertEquals(1, $this->countSettlements($eAssetGrant), $accountClass.' : la clôture solde la subvention, une fois');
			$this->assertEquals(6000.0, $eAssetGrant->sumAmortizations(), $accountClass.' : sans rien reprendre de plus');
			$this->assertEquals(Asset::ENDED, $eAssetGrant['status'], $accountClass.' : et la termine');

		}

	}

	/**
	 * Le solde ne vaut que pour une subvention dont une cession a fait la dernière reprise, et qu'elle a reprise en
	 * entier : une subvention reprise à moitié, dont la clôture n'a rien à reprendre cette année, ou une fiche reprise
	 * en entier d'un cabinet, ne sont pas soldées.
	 */
	public function testGrantNotRecoveredByADisposalIsNotSettled(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startNext = date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day'));

		$eAssetGrant = $this->createAsset('131', 12000.0);
		$eAssetLater = $this->createAsset('215', 6000.0, ['startDate' => $startNext, 'acquisitionDate' => $startNext]);
		$eAssetDisposed = $this->createAsset('215', 6000.0);

		$this->createAllocation($eAssetGrant, $eAssetLater, 6000.0);
		$this->createAllocation($eAssetGrant, $eAssetDisposed, 6000.0);

		AssetLib::dispose(AssetLib::getById($eAssetDisposed['id']), [
			'disposalReason' => Asset::SALE,
			'endedDate' => substr($eFinancialYear['startDate'], 0, 5).'06-30',
			'amountSold' => 500.0,
		], FALSE);

		$eAssetResumed = $this->createAsset('131', 6000.0, ['resumeDate' => $eFinancialYear['startDate'], 'economicAmortization' => 6000.0]);

		// Reprise posée par un import sur un exercice d'avant l'outil, sans écriture : son solde n'est pas dans les comptes de l'outil
		$startImported = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -5 years'));
		$eAssetImported = $this->createAsset('131', 6000.0, ['startDate' => $startImported, 'acquisitionDate' => $startImported]);
		$this->createAmortization($eAssetImported, 6000.0, new \financialYear\FinancialYear(['endDate' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' -1 day'))]));

		AssetLib::amortizeAll($eFinancialYear);

		$this->assertEquals(6000.0, AssetLib::getById($eAssetGrant['id'])->sumAmortizations(), 'la subvention reprise à moitié n\'est pas reprise de plus');
		$this->assertEquals(0, $this->countSettlements($eAssetGrant), 'ni soldée');
		$this->assertEquals(0, $this->countSettlements($eAssetResumed), 'la fiche reprise d\'un cabinet n\'est pas soldée');
		$this->assertEquals(0, $this->countSettlements($eAssetImported), 'ni celle dont un import a posé la dernière reprise');

	}

	/** Une cession saisie dans l'exercice suivant avant la clôture du premier n'est soldée qu'à la clôture du sien. */
	public function testDisposalOfTheNextYearIsSettledAtItsOwnClosing(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$financialYears = $this->createNextFinancialYears(1);

		$eAssetGrant = $this->createAsset('131', 6000.0);
		$eAsset = $this->createAsset('215', 6000.0);

		$this->createAllocation($eAssetGrant, $eAsset, 6000.0);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), [
			'disposalReason' => Asset::SALE,
			'endedDate' => substr($financialYears[1]['startDate'], 0, 5).'06-30',
			'amountSold' => 500.0,
		], FALSE);

		AssetLib::amortizeAll(\financialYear\FinancialYearLib::getById($financialYears[0]['id']));

		$this->assertEquals(0, $this->countSettlements($eAssetGrant), 'la clôture du premier exercice ne solde pas');

		AssetLib::amortizeAll(\financialYear\FinancialYearLib::getById($financialYears[1]['id']));

		$this->assertEquals(1, $this->countSettlements($eAssetGrant), 'celle de l\'exercice de la cession solde, une fois');

		// L'annulation de fin de test rend la base à ses exercices, pas la mémoire
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Une cession datée de l'exercice suivant, enregistrée avant la clôture du premier : elle dote d'abord le premier,
	 * dont la clôture doterait sinon le bien après sa sortie et laisserait le 281 au crédit, et reprend dans son
	 * exercice la part de la subvention que la dotation lui rattache (CGI, art. 42 septies, 1, al. 2 et 5). La clôture
	 * du premier ne les refait pas, et l'aperçu donne les mêmes écritures.
	 */
	public function testDisposalBeforeThePreviousClosingAmortizesItFirst(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$financialYears = $this->createNextFinancialYears(1);
		[$year, $nextYear] = [substr($financialYears[0]['startDate'], 0, 4), substr($financialYears[1]['startDate'], 0, 4)];

		$eAssetGrant = $this->createAsset('131', 12000.0);
		$eAsset = $this->createAsset('215', 6000.0);
		$eAssetKept = $this->createAsset('215', 6000.0);

		$this->createAllocation($eAssetGrant, $eAsset, 6000.0);
		$this->createAllocation($eAssetGrant, $eAssetKept, 6000.0);

		// Une dépréciation du premier exercice, que sa clôture dote encore et que la sortie reprend
		DepreciationLib::create(new Depreciation([
			'asset' => AssetLib::getById($eAsset['id']),
			'financialYear' => $financialYears[0],
			'amount' => 500.0,
			'way' => Depreciation::DOTATION,
			'type' => Depreciation::NORMAL,
			'reason' => 'Décor',
		]));

		$lastId = (int)(\journal\Operation::model()->select('id')->sort(['id' => SORT_DESC])->get()['id'] ?? 0);

		// Le solde de chaque compte, par année et par classe de trois chiffres
		$balances = function(\Collection $cOperation): array {
			$balances = [];
			foreach($cOperation as $eOperation) {
				$key = substr($eOperation['date'], 0, 4).' '.substr($eOperation['accountLabel'], 0, 3);
				$balances[$key] = round(($balances[$key] ?? 0.0) + ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * (float)$eOperation['amount'], 2);
			}
			ksort($balances);
			return $balances;
		};

		$input = [
			'disposalReason' => Asset::SALE,
			'endedDate' => $nextYear.'-06-30',
			'amountSold' => 500.0,
		];

		$preview = $balances(AssetLib::dispose(AssetLib::getById($eAsset['id']), $input, TRUE));

		AssetLib::dispose(AssetLib::getById($eAsset['id']), $input, FALSE);

		$written = fn() => $balances(\journal\Operation::model()
			->select(['date', 'accountLabel', 'type', 'amount'])
			->where('id > '.$lastId)
			->getCollection());

		$expected = $written();

		$this->assertEquals(1200.0, $expected[$year.' 681'] ?? NULL, 'la dotation du premier exercice est écrite dans le premier exercice');
		$this->assertEquals(0.0, round(($expected[$year.' 281'] ?? 0.0) + ($expected[$nextYear.' 281'] ?? 0.0), 2), 'la sortie solde le cumul du bien, dotation du premier exercice comprise');
		// La période de sortie transfère au 28 l'écart entre l'annuité d'origine et l'annuité dépréciée, par le 6871 (avis
		// CNC 2006-12) : cette dotation compte dans les amortissements que le bien passe en charge.
		$this->assertEquals(6000.0, round($expected[$year.' 681'] + ($expected[$nextYear.' 681'] ?? 0.0) + ($expected[$nextYear.' 687'] ?? 0.0) + ($expected[$nextYear.' 657'] ?? 0.0), 2), 'le bien ne passe en charge que son coût');
		$this->assertEquals(2400.0, $expected[$year.' 139'] ?? NULL, 'le premier exercice reprend la part de ses deux biens');
		$this->assertEquals(4800.0, $expected[$nextYear.' 139'] ?? NULL, 'la cession ne rapporte que la fraction non encore reprise');
		$this->assertEquals($expected, $preview, 'l\'aperçu donne les écritures de la cession');

		// L'aperçu de la clôture du premier exercice, qui doit annoncer ce qu'elle écrit
		$eFinancialYearFirst = \financialYear\FinancialYearLib::getById($financialYears[0]['id']);
		$cAssetClosing = AssetLib::getAssetsByFinancialYear($eFinancialYearFirst);
		$cAssetGrantClosing = AssetLib::getGrantsByFinancialYear($eFinancialYearFirst);
		AmortizationLib::simulate($eFinancialYearFirst, $cAssetClosing);
		AmortizationLib::simulateGrants($eFinancialYearFirst, $cAssetGrantClosing);

		$cOperationPreview = new \Collection();
		foreach([$cAssetClosing, $cAssetGrantClosing] as $cAssetPreviewed) {
			foreach($cAssetPreviewed as $eAssetPreviewed) {
				if(in_array($eAssetPreviewed['id'], [$eAsset['id'], $eAssetKept['id'], $eAssetGrant['id']])) {
					$cOperationPreview->mergeCollection($eAssetPreviewed['operations']);
				}
			}
		}

		$lastIdClosing = (int)(\journal\Operation::model()->select('id')->sort(['id' => SORT_DESC])->get()['id'] ?? 0);

		AssetLib::amortizeAll($eFinancialYearFirst);

		$closing = $balances(\journal\Operation::model()
			->select(['date', 'accountLabel', 'type', 'amount'])
			->where('id > '.$lastIdClosing)
			->getCollection());

		$this->assertEquals($closing, $balances($cOperationPreview), 'l\'aperçu de clôture du premier exercice annonce ce qu\'elle écrit');

		$this->assertEquals(0.0, round(($closing[$year.' 291'] ?? 0.0) + ($expected[$nextYear.' 291'] ?? 0.0), 2), 'la clôture dote la dépréciation que la sortie reprend');

		// Elle ne dote que le bien conservé, et la dépréciation du bien sorti
		$expected[$year.' 681'] += 1700.0;
		$expected[$year.' 281'] -= 1200.0;
		$expected[$year.' 291'] = -500.0;
		ksort($expected);

		$this->assertEquals($expected, $written(), 'la clôture du premier exercice ne refait ni la dotation du bien sorti ni la reprise');

		$this->assertTrue(AllocationLib::getByAsset($eAsset)->first()['amountRecovered'] == 6000.0, 'l\'affectation du bien sorti est soldée');

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Une fois l'exercice doté, l'aperçu de clôture n'annonce plus rien, alors que le rejeu d'un exercice clos
	 * refait toutes ses dotations pour les comparer à celles qu'il porte.
	 */
	public function testSimulationOfAnAmortizedFinancialYear(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAssetGrant = $this->createAsset('131', 3000.0);
		$eAsset = $this->createAsset('215', 6000.0);

		$this->createAllocation($eAssetGrant, $eAsset, 3000.0);

		$eFinancialYear = $this->eFinancialYear();

		$simulated = function(bool $withWritten) use ($eFinancialYear, $eAsset, $eAssetGrant): array {

			$cAsset = AssetLib::getAssetsByFinancialYear($eFinancialYear);
			$cAssetGrant = AssetLib::getGrantsByFinancialYear($eFinancialYear);
			AmortizationLib::simulate($eFinancialYear, $cAsset, withAmortized: $withWritten);
			AmortizationLib::simulateGrants($eFinancialYear, $cAssetGrant, withRecovered: $withWritten);

			$balances = [];
			foreach([$cAsset, $cAssetGrant] as $cAssetSimulated) {
				foreach($cAssetSimulated as $eAssetSimulated) {
					if(in_array($eAssetSimulated['id'], [$eAsset['id'], $eAssetGrant['id']])) {
						foreach($eAssetSimulated['operations'] as $eOperation) {
							$key = substr($eOperation['accountLabel'], 0, 3);
							$balances[$key] = round(($balances[$key] ?? 0.0) + ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * (float)$eOperation['amount'], 2);
						}
					}
				}
			}
			ksort($balances);
			return $balances;

		};

		$before = $simulated(FALSE);

		$this->assertEquals(['139' => 600.0, '281' => -1200.0, '681' => 1200.0, '747' => -600.0], $before, 'avant la clôture, l\'aperçu annonce la dotation et la reprise');
		$this->assertEquals($before, $simulated(TRUE), 'avant la clôture, le drapeau ne change rien');

		AssetLib::amortizeAll($eFinancialYear);

		$this->assertEquals([], $simulated(FALSE), 'une fois l\'exercice doté, l\'aperçu de clôture n\'annonce plus rien');
		$this->assertEquals($before, $simulated(TRUE), 'le rejeu de l\'exercice doté refait la dotation et la reprise qu\'il porte');

	}

	/**
	 * La cession avant la clôture du premier exercice, sur les trois formes que le cas simple ne couvre pas : un bien en
	 * dégressif, dont la dotation de l'exercice de cession se calcule sur la valeur que laisse celle du premier, une
	 * cession partielle, et deux exercices antérieurs encore ouverts. Chaque fois l'aperçu donne les écritures, le bien ne
	 * passe en charge que son coût, le 281 est soldé pour la part sortie, et les clôtures des exercices antérieurs ne
	 * refont rien pour le bien.
	 */
	public function testDisposalBeforeThePreviousClosingInEveryForm(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$financialYears = $this->createNextFinancialYears(2);
		$years = array_map(fn($e) => substr($e['startDate'], 0, 4), $financialYears);

		$balances = function(\Collection $cOperation): array {
			$balances = [];
			foreach($cOperation as $eOperation) {
				$key = substr($eOperation['date'], 0, 4).' '.substr($eOperation['accountLabel'], 0, 3);
				$balances[$key] = round(($balances[$key] ?? 0.0) + ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * (float)$eOperation['amount'], 2);
			}
			ksort($balances);
			return array_filter($balances, fn($amount) => $amount != 0.0);
		};

		$lastId = fn() => (int)(\journal\Operation::model()->select('id')->sort(['id' => SORT_DESC])->get()['id'] ?? 0);

		$writtenSince = fn(int $id) => $balances(\journal\Operation::model()
			->select(['date', 'accountLabel', 'type', 'amount'])
			->where('id > '.$id)
			->getCollection());

		$sum = fn(array $balances, string $account) => round(array_sum(array_filter($balances, fn($key) => str_ends_with($key, ' '.$account), ARRAY_FILTER_USE_KEY)), 2);

		// Chaque bien se cède seul, ses écritures lues depuis la dernière ligne avant lui
		$dispose = function(Asset $eAsset, array $input, string $label) use ($balances, $lastId, $writtenSince): array {

			$preview = $balances(isset($input['disposedValue'])
				? AssetLib::disposePartially(AssetLib::getById($eAsset['id']), $input['disposedValue'], $input, simulate: TRUE, sale: FALSE)
				: AssetLib::dispose(AssetLib::getById($eAsset['id']), $input, TRUE));

			$id = $lastId();

			AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $input, sale: FALSE);

			$written = $writtenSince($id);

			$this->assertEquals($written, $preview, $label.' : l\'aperçu donne les écritures de la cession');

			return $written;

		};

		// Dégressif, cédé dans le deuxième exercice
		$eAssetDegressive = $this->createAsset('215', 6000.0, ['economicMode' => Asset::DEGRESSIVE, 'fiscalMode' => Asset::DEGRESSIVE]);
		$this->createAllocation($this->createAsset('131', 6000.0), $eAssetDegressive, 6000.0);

		$written = $dispose($eAssetDegressive, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $years[1].'-06-30',
			'amountSold' => 500.0,
		], 'dégressif');

		$this->assertTrue(($written[$years[0].' 681'] ?? 0.0) > 1200.0, 'dégressif : le premier exercice est doté au taux dégressif');
		$this->assertEquals(0.0, $sum($written, '281'), 'dégressif : la sortie solde le cumul, dotation du premier exercice comprise');
		$this->assertEquals(6000.0, round($sum($written, '681') + $sum($written, '657'), 2), 'dégressif : le bien ne passe en charge que son coût');
		$this->assertEquals($written[$years[0].' 681'], $written[$years[0].' 139'] ?? NULL, 'dégressif : le premier exercice reprend la subvention au rythme de la dotation');
		$this->assertEquals(6000.0, $sum($written, '139'), 'dégressif : la subvention est reprise en entier');

		// Cession de la moitié, dans le deuxième exercice
		$eAssetPartial = $this->createAsset('215', 6000.0);
		$this->createAllocation($this->createAsset('131', 6000.0), $eAssetPartial, 6000.0);

		$written = $dispose($eAssetPartial, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $years[1].'-06-30',
			'amountSold' => 500.0,
			'disposedValue' => 3000.0,
		], 'cession partielle');

		$this->assertEquals(1200.0, $written[$years[0].' 681'] ?? NULL, 'cession partielle : le premier exercice dote le bien entier');
		// La sortie reprend au 281 la moitié du cumul à sa date, premier exercice compris, et la valeur nette passe au 657
		$recovered = round(($written[$years[1].' 281'] ?? 0.0) + ($written[$years[1].' 681'] ?? 0.0), 2);
		$this->assertEquals(round((1200.0 + ($written[$years[1].' 681'] ?? 0.0)) / 2, 2), $recovered, 'cession partielle : la sortie reprend la moitié du cumul, dotation du premier exercice comprise');
		$this->assertEquals(3000.0, round($recovered + ($written[$years[1].' 657'] ?? 0.0), 2), 'cession partielle : la part sortie ne passe en charge que son coût');
		$this->assertEquals(1200.0, $written[$years[0].' 139'] ?? NULL, 'cession partielle : le premier exercice reprend la subvention du bien entier');
		// La moitié sortie est reprise en entier, la moitié conservée garde ce que sa clôture reprendra
		$this->assertEquals(round(1200.0 + 3000.0 - 600.0, 2), $sum($written, '139'), 'cession partielle : la cession reprend tout ce qui restait de la subvention de la part sortie');

		// Deux exercices antérieurs ouverts, cession dans le troisième
		$eAssetLate = $this->createAsset('215', 6000.0);
		$this->createAllocation($this->createAsset('131', 6000.0), $eAssetLate, 6000.0);

		$written = $dispose($eAssetLate, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $years[2].'-06-30',
			'amountSold' => 500.0,
		], 'deux exercices ouverts');

		$this->assertEquals(1200.0, $written[$years[0].' 681'] ?? NULL, 'deux exercices ouverts : le premier est doté');
		$this->assertEquals(1200.0, $written[$years[1].' 681'] ?? NULL, 'deux exercices ouverts : le deuxième est doté');
		$this->assertEquals(0.0, $sum($written, '281'), 'deux exercices ouverts : la sortie solde le cumul');
		$this->assertEquals(6000.0, round($sum($written, '681') + $sum($written, '657'), 2), 'deux exercices ouverts : le bien ne passe en charge que son coût');
		$this->assertEquals([1200.0, 1200.0, 3600.0], [$written[$years[0].' 139'] ?? NULL, $written[$years[1].' 139'] ?? NULL, $written[$years[2].' 139'] ?? NULL], 'deux exercices ouverts : chaque exercice reprend sa part de la subvention, la cession le reste');

		// Les clôtures des deux premiers exercices ne refont rien pour les biens que la cession a déjà dotés. La part
		// conservée du bien cédé à moitié reste au deuxième exercice, que sa clôture dote.
		$countAmortizations = fn(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear) => Amortization::model()
			->whereAsset($eAsset)
			->whereType(Amortization::ECONOMIC)
			->whereDate('BETWEEN', new \Sql(Amortization::model()->format($eFinancialYear['startDate']).' AND '.Amortization::model()->format($eFinancialYear['endDate'])))
			->count();

		foreach([0, 1] as $index) {

			$eFinancialYear = \financialYear\FinancialYearLib::getById($financialYears[$index]['id']);

			$cAsset = $index === 0 ? [$eAssetDegressive, $eAssetPartial, $eAssetLate] : [$eAssetDegressive, $eAssetLate];

			$before = array_map(fn($eAsset) => $countAmortizations($eAsset, $financialYears[$index]), $cAsset);

			AssetLib::amortizeAll($eFinancialYear);

			$after = array_map(fn($eAsset) => $countAmortizations($eAsset, $financialYears[$index]), $cAsset);

			$this->assertEquals($before, $after, 'la clôture de l\'exercice '.($index + 1).' ne refait pas une dotation déjà écrite par la cession');

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * La même cession, sur une subvention reprise plus vite que son bien : le plafond du 131 se lit après la reprise du
	 * premier exercice, à l'aperçu comme à la cession enregistrée.
	 */
	public function testDisposalBeforeThePreviousClosingKeepsTheGrantCeiling(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$financialYears = $this->createNextFinancialYears(1);

		$eAssetGrant = $this->createAsset('131', 6000.0);
		$eAsset = $this->createAsset('215', 6000.0);

		$this->createAllocation($eAssetGrant, $eAsset, 6000.0);

		// Une reprise posée hors de l'outil, que l'affectation ne porte pas
		$eAmortization = new Amortization([
			'asset' => $eAssetGrant,
			'amount' => 4000.0,
			'type' => Amortization::ECONOMIC,
			'date' => date('Y-m-d', strtotime($financialYears[0]['startDate'].' -1 day')),
			'financialYear' => new \financialYear\FinancialYear(),
		]);

		Amortization::model()->insert($eAmortization);

		$input = [
			'disposalReason' => Asset::SALE,
			'endedDate' => substr($financialYears[1]['startDate'], 0, 5).'06-30',
			'amountSold' => 500.0,
		];

		$recoveries = fn(\Collection $cOperation) => $cOperation
			->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS))
			->sum('amount');

		$preview = $recoveries(AssetLib::dispose(AssetLib::getById($eAsset['id']), $input, TRUE));

		$lastId = (int)(\journal\Operation::model()->select('id')->sort(['id' => SORT_DESC])->get()['id'] ?? 0);

		AssetLib::dispose(AssetLib::getById($eAsset['id']), $input, FALSE);

		$written = $recoveries(\journal\Operation::model()
			->select(['accountLabel', 'amount'])
			->where('id > '.$lastId)
			->getCollection());

		$this->assertEquals(2000.0, round($written, 2), 'le 139 ne dépasse pas le 131');
		$this->assertEquals($written, $preview, 'l\'aperçu donne la même reprise');

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Les annuités manquantes d'un bien sorti ne se signalent plus : sa part est rapportée. */
	public function testDisposedAssetHasNoAmortizationMissing(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'));

		$eAssetGrant = $this->createAsset('131', 6000.0);
		$eAsset = $this->createAsset('215', 6000.0, ['startDate' => $startAsset, 'acquisitionDate' => $startAsset]);

		$this->createAllocation($eAssetGrant, $eAsset, 6000.0);

		$this->assertTrue(AmortizationLib::hasAmortizationMissing(AssetLib::getById($eAssetGrant['id'])));

		AssetLib::dispose(AssetLib::getById($eAsset['id']), [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 500.0,
		], FALSE);

		$this->assertFalse(AmortizationLib::hasAmortizationMissing(AssetLib::getById($eAssetGrant['id'])));

	}

	/** Au livre des recettes, la cession partielle ne reprend rien : l'affectation suit entière la part conservée. */
	public function testPartialDisposalWithoutRecovery(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear) {

			// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingMode' => $accountingMode]);
			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$eAssetGrant = $this->createAsset('131', 6000.0);
			$eAsset = $this->createAsset('215', 6000.0);

			$this->createAllocation($eAssetGrant, $eAsset, 6000.0);

			AssetLib::disposePartially(AssetLib::getById($eAsset['id']), 3000.0, [
				'disposalReason' => Asset::SCRAPPING,
				'endedDate' => $eFinancialYear['endDate'],
			], simulate: FALSE);

			$cAllocation = AllocationLib::getByGrant($eAssetGrant);

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([1, 6000.0, FALSE], [$cAllocation->count(), (float)$cAllocation->first()['amount'], $cAllocation->first()['asset']->is($eAsset)]);
			} else {
				$this->assertEquals([2, 3000.0, 3000.0], [$cAllocation->count(), (float)$cAllocation->first()['amount'], (float)$cAllocation->last()['amount']]);
			}

			$this->assertEquals(0.0, AllocationLib::getRemainingAmount($eAssetGrant));

		});

		// L'annulation de fin de test rend la base à son régime, pas la mémoire
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Les avances compensent au prorata, et la somme des quotes-parts est nulle au centime quand elles suffisent. */
	public function testEarlyAllocationsShareTheCompensation(): void {

		$cAllocation = new \Collection();

		foreach([1, 2, 3, 4] as $id) {
			$cAllocation->append(new Allocation(['id' => $id, 'amount' => 10000.0]));
		}

		foreach([
			[[1 => 1000.0, 2 => 0.0, 3 => 0.0, 4 => 0.0], [1 => 0.0, 2 => 900.0, 3 => 600.0, 4 => 0.0], [1 => 1000.0, 2 => -600.0, 3 => -400.0, 4 => 0.0]],
			[[1 => 100.0, 2 => 0.0, 3 => 0.0, 4 => 0.0], [1 => 0.0, 2 => 50.0, 3 => 50.0, 4 => 50.0], [1 => 100.0, 2 => -33.33, 3 => -33.34, 4 => -33.33]],
			[[1 => 1000.0, 2 => 500.0, 3 => 0.0, 4 => 0.0], [1 => 0.0, 2 => 0.0, 3 => 600.0, 4 => 0.0], [1 => 1000.0, 2 => 500.0, 3 => -600.0, 4 => 0.0]],
		] as [$due, $recovered, $expected]) {

			$quoteParts = AllocationLib::computeQuoteParts($cAllocation, $due, $recovered);

			ksort($quoteParts);

			$this->assertEquals($expected, array_map(fn(float $quotePart) => $quotePart + 0.0, $quoteParts));

		}

	}

	/** L'exercice du décor et ceux qui le suivent, ouverts, avec leur plan de comptes. */
	private function createNextFinancialYears(int $number): array {

		$financialYears = [$this->eFinancialYear()];

		for($i = 0; $i < $number; $i++) {

			$eFinancialYear = end($financialYears);

			$startDate = date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day'));
			$eFinancialYearNext = \financialYear\FinancialYearLib::getAll()->find(fn($e) => $e['startDate'] === $startDate, limit: 1, default: new \financialYear\FinancialYear());

			if($eFinancialYearNext->empty()) {

				$eFinancialYearNext = new \financialYear\FinancialYear(
					[
						'startDate' => $startDate,
						'endDate' => date('Y-m-d', strtotime($startDate.' +1 year -1 day')),
						'status' => \financialYear\FinancialYear::OPEN,
					]
					+ $eFinancialYear->extracts(['accountingType', 'accountingMode', 'taxSystem', 'plan', 'legalCategory'])
					+ ['createdBy' => $this->getUser()]
				);

				// Hors Lib et hors build() : FinancialYearLib::create() écrirait au journal de sécurité et poserait les trames, que la dotation des immobilisations ne lit pas. L'exercice commence le lendemain du précédent, dure un an, et son régime vient d'un exercice qui a déjà passé build().
				\financialYear\FinancialYear::model()->insert($eFinancialYearNext);

				\account\AccountLib::duplicateForFinancialYear($eFinancialYearNext);

				\financialYear\FinancialYearLib::deleteCache($this->eStructure);

				$eFinancialYearNext = \financialYear\FinancialYearLib::getById($eFinancialYearNext['id']);

			}

			$financialYears[] = $eFinancialYearNext;

		}

		return $financialYears;

	}

	/** Une cession partielle reprend sa part du solde, la part conservée garde son taux et rattrape la sienne. */
	public function testPartialDisposalBeforeTheFirstCatchUp(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$startAsset = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -2 years'));

		$eGrant = $this->createAsset('131', 6000.0);
		$eAsset = $this->createAsset('215', 6000.0, [
			'startDate' => $startAsset,
			'acquisitionDate' => $startAsset,
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 2400.0,
		]);

		$this->createAllocation($eGrant, $eAsset, 6000.0);

		AssetLib::disposePartially(AssetLib::getById($eAsset['id']), 2000.0, [
			'disposalReason' => Asset::SALE,
			'endedDate' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' +6 months')),
			'amountSold' => 1500.0,
		], simulate: FALSE);

		$eGrant = AssetLib::getById($eGrant['id']);

		$this->assertEquals(2000.0, $eGrant->sumAmortizations(), 'le tiers cédé est repris');

		$cAllocation = AllocationLib::getByGrant($eGrant);

		$this->assertEquals(4000.0, (float)$cAllocation->first()['amount'], 'la part conservée garde deux tiers');
		$this->assertTrue(abs(AllocationLib::getRate($cAllocation->first()) - 1.0) < 0.0001, 'au même taux');

		$quotePart = AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYear);

		$this->assertTrue(abs($quotePart - 2400.0) < 5, 'trois dotations sur cinq des 4 000 € conservés ('.$quotePart.')');
		$this->assertEquals(1600.0, $this->getCatchUp($eGrant, $eFinancialYear), 'dont les deux dotations d\'avant l\'exercice');

	}

	/** Une part libre garde la durée de la fiche, et chaque exercice additionne les deux parts. */
	public function testPartlyAllocatedGrantTableAddsBothShares(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$eGrant = $this->createAsset('131', 10000.0);
		$eAsset = $this->createAsset('215', 8000.0, ['economicDuration' => 120, 'fiscalDuration' => 120]);

		$this->createAllocation($eGrant, $eAsset, 2000.0);

		$eGrant = AssetLib::getById($eGrant['id']);

		$grantTable = AmortizationLib::computeGrantTable($eGrant);

		$this->assertEquals(
			AmortizationLib::computeGrantQuotePart($eGrant, $eFinancialYear),
			$grantTable[0]['amortizationValue'],
			'le premier exercice affiche ce que la clôture reprendra'
		);

		$this->assertEquals(10000.0, end($grantTable)['amortizationValueCumulated'], 'le plan reprend toute la subvention, sans la dépasser');

	}

	/** Sans affectation, la subvention garde le plan de sa fiche. */
	public function testGrantTableWithoutAllocationIsTheGrantOwnTable(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eGrant = $this->createAsset('131', 10000.0);

		$values = fn(array $table) => array_map(fn($period) => [$period['financialYear']['startDate'], $period['amortizationValue']], $table);

		$this->assertEquals($values(AmortizationLib::computeTable($eGrant)), $values(AmortizationLib::computeGrantTable($eGrant)));

	}

	/** Le total repris ne dépasse jamais la valeur de la subvention, affectations comprises. */
	public function testTotalRecoveredNeverExceedsTheGrantValue(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$eGrant = $this->createAsset('131', 10000.0, [
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 9000.0,
		]);

		$eAssetOne = $this->createAsset('215', 8000.0);
		$eAssetTwo = $this->createAsset('215', 8000.0);

		$this->createAllocation($eGrant, $eAssetOne, 2000.0);
		$this->createAllocation($eGrant, $eAssetTwo, 3000.0);

		$eGrantReloaded = AssetLib::getById($eGrant['id']);

		$soldes = 0.0;

		foreach(AllocationLib::getByGrant($eGrantReloaded) as $eAllocation) {
			$this->assertTrue(AllocationLib::getBalance($eAllocation) >= 0, 'aucun solde négatif');
			$soldes += AllocationLib::getBalance($eAllocation);
		}

		$reste = round((float)$eGrantReloaded['value'] - $eGrantReloaded->sumAmortizations(), 2);

		$this->assertTrue(round($soldes, 2) <= $reste, 'la somme des soldes tient dans ce qui reste ('.round($soldes, 2).' contre '.$reste.')');

		// Céder les deux biens ne peut pas reprendre plus que ce reste.
		$repris = 0.0;

		foreach([$eAssetOne, $eAssetTwo] as $e) {
			foreach(AllocationLib::writeRecoveryOnDisposal(AssetLib::getById($e['id']), $eFinancialYear, $eFinancialYear['endDate'], 1.0, simulate: FALSE) as $eOperation) {
				if($eOperation['type'] === \journal\Operation::DEBIT) {
					$repris += (float)$eOperation['amount'];
				}
			}
		}

		$this->assertTrue(round($repris, 2) <= $reste, 'les deux cessions ne reprennent pas plus que le reste ('.round($repris, 2).' contre '.$reste.')');

	}

	/**
	 * La quote-part d'un exercice ne dépasse jamais le solde de l'affectation. Le cas se produit la
	 * dernière année : la dotation du bien n'a aucune raison de tomber juste sur ce qui reste.
	 */
	public function testQuotePartIsCappedByTheAllocationBalance(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		// 10 000 € de subvention dont 9 900 € déjà repris : l'affectation de 2 000 € hérite de 1 980 €
		// et ne garde que 20 € de solde.
		$eGrant = $this->createAsset('131', 10000.0, [
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 9900.0,
		]);

		$eAsset = $this->createAsset('215', 8000.0);
		$eAllocation = $this->createAllocation($eGrant, $eAsset, 2000.0);

		$this->assertEquals(20.0, AllocationLib::getBalance($eAllocation), 'le solde de l\'affectation est de 20 €');

		// Le bien n'a encore rien amorti et l'affectation est en avance sur lui : elle attend qu'il l'ait rejointe.
		AllocationLib::advance(AssetLib::getById($eGrant['id']), $eFinancialYear);

		$eAllocationReloaded = Allocation::model()->select(Allocation::getSelection())->whereId($eAllocation['id'])->get();

		$this->assertEquals(1980.0, round((float)$eAllocationReloaded['amountRecovered'], 2), 'l\'avancement ne dépasse pas le rythme du bien');
		$this->assertEquals(20.0, AllocationLib::getBalance($eAllocationReloaded), 'et le solde reste entier');

		// La même borne s'applique au calcul de la quote-part, sur une subvention dont le solde global
		// est large : sans elle, le plafond global masquerait le dépassement de l'affectation.
		$startAssetLarge = date('Y-m-d', strtotime($eFinancialYear['startDate'].' -4 years'));

		$eGrantLarge = $this->createAsset('131', 10000.0);
		$eAssetLarge = $this->createAssetAmortized(8000.0, $startAssetLarge);
		$eAllocationLarge = $this->createAllocation($eGrantLarge, $eAssetLarge, 2000.0);

		$eAllocationLarge['amountRecovered'] = 1980.0;
		AllocationLib::update($eAllocationLarge, ['amountRecovered']);

		$eGrantLargeReloaded = AssetLib::getById($eGrantLarge['id']);

		$dotationLarge = AmortizationLib::getPeriodAmortization(AssetLib::getById($eAssetLarge['id']), $eFinancialYear);
		$anuiteFiche = AmortizationLib::getPeriodAmortization($eGrantLargeReloaded, $eFinancialYear);

		$this->assertTrue(round($dotationLarge * 0.25, 2) > 20.0, 'la part affectée dépasserait son solde sans plafond');

		$this->assertEquals(
			round(20.0 + $anuiteFiche * 0.8, 2),
			AmortizationLib::computeGrantQuotePart($eGrantLargeReloaded, $eFinancialYear),
			'la quote-part retient le solde de l\'affectation, pas la dotation entière'
		);

	}

	/**
	 * Les cas limites du rattachement. Un bien qui ne dote plus, une subvention qui n'a plus rien à
	 * rendre : dans les deux cas le lien serait mort-né, et son solde resterait gelé.
	 */
	public function testEdgeCasesAreRefused(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eGrant = $this->createAsset('131', 10000.0);

		foreach([Asset::SOLD, Asset::SCRAPPED, Asset::ENDED] as $status) {

			$eAsset = $this->createAsset('215', 5000.0, [
				'status' => $status,
				'endedDate' => in_array($status, [Asset::SOLD, Asset::SCRAPPED]) ? $eFinancialYear['startDate'] : NULL,
			]);

			$this->assertEquals(TRUE, $this->isRejected($eGrant, $eAsset, 500.0), 'un bien au statut "'.$status.'" est refusé');

		}

		// Une immobilisation en cours n'a pas encore de plan.
		$this->assertEquals(
			TRUE,
			$this->isRejected($eGrant, $this->createAsset('231', 5000.0, ['status' => Asset::WAITING]), 500.0),
			'une immobilisation en cours est refusée'
		);

		// Une subvention soldée n'a plus rien à rendre.
		$this->assertEquals(
			TRUE,
			$this->isRejected($this->createAsset('131', 4000.0, ['status' => Asset::ENDED]), $this->createAsset('215', 5000.0), 500.0),
			'une subvention soldée est refusée'
		);

		// Le témoin : le cas sain passe, sinon ces refus ne prouveraient rien.
		$this->assertEquals(FALSE, $this->isRejected($eGrant, $this->createAsset('215', 5000.0), 500.0), 'et le cas sain passe');

	}

	/**
	 * Une cession partielle scinde le bien : l'affectation doit suivre la part conservée, seule à
	 * porter encore un plan.
	 */
	public function testPartialDisposalMovesTheAllocationToTheKeptAsset(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$eGrant = $this->createAsset('131', 10000.0);
		$eAsset = $this->createAsset('215', 8000.0);

		$this->createAllocation($eGrant, $eAsset, 4000.0);

		AssetLib::disposePartially(AssetLib::getById($eAsset['id']), 2000.0, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 1500.0,
		], simulate: FALSE);

		$eAssetKept = Asset::model()->select(['id'])->whereSplitFrom($eAsset['id'])->get();

		$this->assertTrue($eAssetKept->notEmpty(), 'la part conservée existe');

		// Un quart du bien est sorti : l'affectation garde les trois quarts sur la part conservée, le quart est soldé.
		$this->assertEquals(2, AllocationLib::getByGrant(AssetLib::getById($eGrant['id']))->count(), 'une affectation par fiche');

		$eAllocationKept = AllocationLib::getByAsset($eAssetKept)->first();
		$eAllocationDisposed = AllocationLib::getByAsset($eAsset)->first();

		$this->assertEquals(3000.0, (float)$eAllocationKept['amount'], 'réduite à la part conservée');
		$this->assertEquals([1000.0, 1000.0], [(float)$eAllocationDisposed['amount'], (float)$eAllocationDisposed['amountRecovered']], 'la part cédée est soldée');

		$eAssetGrantCent = $this->createAsset('131', 10000.0);
		$eAssetCent = $this->createAsset('215', 8000.0);

		$this->createAllocation($eAssetGrantCent, $eAssetCent, 0.01);

		AssetLib::disposePartially(AssetLib::getById($eAssetCent['id']), 2000.0, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 1500.0,
		], simulate: FALSE);

		$this->assertEquals(1, AllocationLib::getByGrant(AssetLib::getById($eAssetGrantCent['id']))->count(), 'une part cédée arrondie à zéro ne laisse pas d\'affectation');

	}

	/** Une affectation ne survit pas à la fiche qu'elle désigne, des deux côtés du lien. */
	public function testDeletingEitherSideRemovesTheAllocation(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		foreach(['asset', 'grant'] as $cote) {

			$eGrant = $this->createAsset('131', 10000.0);
			$eAsset = $this->createAsset('215', 8000.0);

			$eAllocation = $this->createAllocation($eGrant, $eAsset, 2000.0);

			AssetLib::delete($cote === 'asset' ? $eAsset : $eGrant);

			$this->assertEquals(
				0,
				Allocation::model()->whereId($eAllocation['id'])->count(),
				'supprimer le côté "'.$cote.'" emporte l\'affectation'
			);

		}

	}

	/** Les candidats proposés au rattachement, dans les deux sens. */
	public function testAllocatableCandidatesExcludeWhatIsAlreadyLinked(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eGrant = $this->createAsset('131', 10000.0);
		$eAsset = $this->createAsset('215', 8000.0);

		$this->assertTrue(
			AllocationLib::getAllocatableAssets($eGrant)->find(fn($e) => $e->is($eAsset))->notEmpty(),
			'le bien est proposé à la subvention'
		);

		$this->assertTrue(
			AllocationLib::getAllocatableGrants($eAsset)->find(fn($e) => $e->is($eGrant))->notEmpty(),
			'et la subvention est proposée au bien'
		);

		$this->createAllocation($eGrant, $eAsset, 2000.0);

		$this->assertTrue(
			AllocationLib::getAllocatableAssets($eGrant)->find(fn($e) => $e->is($eAsset))->empty(),
			'une fois rattaché, le bien n\'est plus proposé'
		);

		$this->assertTrue(
			AllocationLib::getAllocatableGrants($eAsset)->find(fn($e) => $e->is($eGrant))->empty(),
			'ni la subvention'
		);

		// Une subvention entièrement affectée ne se propose plus nulle part.
		$eAssetOther = $this->createAsset('215', 20000.0);
		$this->createAllocation($eGrant, $eAssetOther, 8000.0);

		$this->assertEquals(
			0,
			AllocationLib::getAllocatableGrants($this->createAsset('215', 5000.0))->find(fn($e) => $e->is($eGrant))->count(),
			'une subvention sans disponible ne se propose plus'
		);

	}

	/** Une subvention se rattache tant qu'elle est en cours et qu'il lui reste à affecter. */
	public function testAcceptAllocateWhileOngoingWithSomethingLeft(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eGrant = $this->createAsset('131', 10000.0);
		$eAsset = $this->createAsset('215', 20000.0);

		$this->assertTrue($eGrant->acceptAllocate(), 'une subvention en cours avec un reste se rattache');

		$this->createAllocation($eGrant, $eAsset, 10000.0);

		$this->assertFalse($eGrant->acceptAllocate(), 'entièrement affectée, elle ne se rattache plus');

		$eAssetGrantEnded = $this->createAsset('131', 5000.0, ['status' => Asset::ENDED]);

		$this->assertEquals(5000.0, AllocationLib::getRemainingAmount($eAssetGrantEnded), 'une subvention terminée garde son reste');
		$this->assertFalse($eAssetGrantEnded->acceptAllocate(), 'mais ne se rattache plus');

		$this->assertFalse($eAsset->acceptAllocate(), 'un bien n\'est pas une subvention');

	}

	/**
	 * La suppression par la route, telle que le menu du tableau la poste : l'identifiant seul. Un
	 * rattachement se supprime jusqu'à la dotation suivante de la subvention, quel que soit son état,
	 * et même s'il hérite à sa création d'une part de ce qu'elle a déjà repris.
	 */
	public function testDetachByTheRoute(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());

		$eFinancialYear = $this->eFinancialYear();

		// 10 000 € de subvention dont 4 000 € déjà repris, entièrement affectés.
		$eGrant = $this->createAsset('131', 10000.0, [
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 4000.0,
		]);
		$eAllocation = $this->createAllocation($eGrant, $this->createAsset('215', 20000.0), 10000.0);

		$this->assertEquals(4000.0, round((float)$eAllocation['amountRecovered'], 2), 'le rattachement hérite à sa création de sa part du passé');
		$this->assertFalse($eGrant->acceptAllocate(), 'sur une subvention entièrement affectée');
		$this->assertTrue($this->runAllocationPage('doDelete', ['id' => $eAllocation['id']]) instanceof \ReloadAction, 'il se supprime pourtant juste après');
		$this->assertEquals(0, Allocation::model()->whereId($eAllocation['id'])->count(), 'l\'affectation est supprimée');

		$eAllocationAmortized = $this->createAllocation($eGrant, $this->createAsset('215', 20000.0), 10000.0);

		// Inscrite par le modèle comme le fait la clôture (`AmortizationLib`), sans build() : la dotation
		// n'a pas de formulaire. Sa date d'inscription est posée après celle du rattachement, la base ne
		// distinguant pas deux écritures de la même seconde.
		$eAmortization = new Amortization([
			'asset' => $eGrant,
			'amount' => 1000.0,
			'type' => Amortization::ECONOMIC,
			'date' => $eFinancialYear['endDate'],
			'financialYear' => $eFinancialYear,
			'createdAt' => new \Sql('NOW() + INTERVAL 1 SECOND'),
		]);
		Amortization::model()->insert($eAmortization);

		$this->assertFalse(AllocationLib::getById($eAllocationAmortized['id'])->acceptDelete(), 'une dotation de la subvention inscrite ensuite le retient');
		$this->assertFalse($this->runAllocationPage('doDelete', ['id' => $eAllocationAmortized['id']]) instanceof \ReloadAction, 'la route le refuse');
		$this->assertEquals(1, Allocation::model()->whereId($eAllocationAmortized['id'])->count(), 'l\'affectation reste');

		// Posée par le Lib sans build() : le contrôle de la subvention refuse aujourd'hui de rattacher
		// une subvention terminée, et le cas éprouve un lien né quand elle était encore en cours.
		$eAssetGrantEnded = $this->createAsset('131', 5000.0, ['status' => Asset::ENDED]);
		$eAllocationEnded = $this->createAllocation($eAssetGrantEnded, $this->createAsset('215', 8000.0), 2000.0);

		$this->assertTrue($this->runAllocationPage('doDelete', ['id' => $eAllocationEnded['id']]) instanceof \ReloadAction, 'une subvention terminée se détache aussi');
		$this->assertEquals(0, Allocation::model()->whereId($eAllocationEnded['id'])->count(), 'son affectation est supprimée');

	}

	/**
	 * Le rattachement de tout le reste par la route mène à la fiche : ouvert en pleine page, le panneau
	 * rechargé se refuserait, plus rien ne restant à affecter.
	 */
	public function testAttachTheWholeRemainderByTheRoute(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser());
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eFinancialYear();

		$eGrant = $this->createAsset('131', 6000.0);
		$eAsset = $this->createAsset('215', 20000.0);

		$result = $this->runAllocationPage('doCreate', ['grant' => $eGrant['id'], 'asset' => $eAsset['id'], 'amount' => 6000]);

		$this->assertTrue($result instanceof \RedirectAction, 'le rattachement mène à la fiche, sans recharger le panneau');
		$this->assertEquals(1, AllocationLib::getByGrant($eGrant)->count(), 'l\'affectation est écrite');
		$this->assertFalse($eGrant->acceptAllocate(), 'et plus rien ne reste à affecter');

	}

	/** La page `asset/allocation` exécutée pour de vrai, avec la requête que le navigateur poste. */
	private function runAllocationPage(string $action, array $post): \Action {

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$postBefore = $_POST;
		$requestBefore = $_REQUEST;

		$_POST = array_map(fn($value) => (string)$value, $post);
		$_REQUEST = $_POST + ['structure' => (string)$this->eStructure['id']];

		try {
			\Page::execute([['asset/allocation', $action, [], NULL]], new \stdClass());
		} catch(\Action $result) {
			return $result;
		} finally {
			$_POST = $postBefore;
			$_REQUEST = $requestBefore;
			$requestMethod->setValue(NULL, $methodBefore);
		}

		throw new \Exception('asset/allocation:'.$action.' n\'a levé aucune action');

	}

	/** Le rattachement saisi dans le panneau de cession, en aperçu puis à la validation. */
	public function testAllocationFromTheDisposalPanel(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eGrant = $this->createAsset('131', 10000.0);
		$eAsset = $this->createAsset('215', 8000.0);

		$input = ['grant' => (string)$eGrant['id'], 'grantAmount' => '2000'];

		$cPending = AllocationLib::getPendingFromInput($eAsset, $input);

		$this->assertEquals(1, $cPending->count(), 'l\'aperçu voit l\'affectation choisie');
		$this->assertEquals(2000.0, round((float)$cPending->first()['amount'], 2), 'avec son montant');
		$this->assertEquals(FALSE, $cPending->first()->exists(), 'sans être enregistrée');

		$this->assertEquals(0, AllocationLib::getPendingFromInput($eAsset, [])->count(), 'rien de choisi, rien en attente');
		$this->assertEquals(0, AllocationLib::getPendingFromInput($eAsset, ['grant' => (string)$eGrant['id'], 'grantAmount' => '0'])->count(), 'ni avec un montant nul');

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		\user\ConnectionLib::setOnline($this->getUser());
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eFinancialYear();

		AllocationLib::createFromInput($eAsset, $input);

		$this->assertEquals(1, AllocationLib::getByAsset($eAsset)->count(), 'la validation l\'enregistre');

	}

	/**
	 * L'aperçu d'une cession avec une subvention choisie dans le panneau, sur une subvention déjà reprise en partie sur sa
	 * propre durée et sans autre affectation : l'affectation en attente porte la part du passé que son enregistrement lui
	 * donnera, et l'aperçu donne la reprise que la cession écrit une fois l'affectation enregistrée.
	 */
	public function testDisposalPreviewWithAllocationFromThePanel(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$startDate = $this->eFinancialYear()['startDate'];

		$eGrant = $this->createAsset('131', 10000.0, ['resumeDate' => $startDate, 'economicAmortization' => 3000.0]);
		$eAsset = $this->createAsset('215', 6000.0);

		$input = [
			'disposalReason' => Asset::SALE,
			'endedDate' => substr($startDate, 0, 5).'06-30',
			'amountSold' => 500.0,
			'grant' => (string)$eGrant['id'],
			'grantAmount' => '2000',
		];

		$eAssetPreview = AssetLib::getById($eAsset['id']);
		$eAssetPreview['cAllocationPending'] = AllocationLib::getPendingFromInput($eAssetPreview, $input);

		$this->assertEquals(600.0, round((float)$eAssetPreview['cAllocationPending']->first()['amountRecovered'], 2), 'l\'affectation en attente porte sa part des 3 000 € déjà repris');

		$cOperationPreview = AssetLib::dispose($eAssetPreview, $input, TRUE);

		$this->assertEquals(0, AllocationLib::getByAsset($eAsset)->count(), 'l\'aperçu n\'enregistre pas l\'affectation');

		$grantRecovery = fn(\Collection $cOperation) => round($cOperation->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS) and $e['type'] === \journal\Operation::DEBIT)->sum('amount'), 2);

		\user\ConnectionLib::setOnline($this->getUser());
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eFinancialYear();

		AllocationLib::createFromInput($eAsset, $input);

		$cOperation = AssetLib::dispose(AssetLib::getById($eAsset['id']), $input, TRUE);

		$this->assertTrue($grantRecovery($cOperation) > 0.0, 'la cession reprend la subvention affectée');
		$this->assertEquals($grantRecovery($cOperation), $grantRecovery($cOperationPreview), 'l\'aperçu donne la même reprise');

	}

	/** Le rattachement saisi à la cession passe par le build : un montant impossible est refusé. */
	public function testAllocationFromTheDisposalPanelIsValidated(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eGrant = $this->createAsset('131', 10000.0);
		$eAsset = $this->createAsset('215', 8000.0);

		\structure\Structure::getConnected()['eFinancialYear'] = $this->eFinancialYear();

		$caught = NULL;

		try {
			AllocationLib::createFromInput($eAsset, ['grant' => (string)$eGrant['id'], 'grantAmount' => '9000']);
		} catch(\Throwable $e) {
			$caught = $e;
		}

		$this->assertTrue($caught instanceof \FailAction, 'affecter plus que la base du bien est refusé');
		$this->assertEquals(0, AllocationLib::getByAsset($eAsset)->count(), 'et rien n\'est enregistré');

	}

}
?>
