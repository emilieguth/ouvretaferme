<?php
namespace taxReturn;

/**
 * La liasse et l'activité annexe (chantier multi-activités, bout 8) : ce que la liasse fait de l'annexe selon la
 * forme, la réponse et les seuils, les soldes qu'elle retire, et la part des dotations des fiches affectées.
 *
 * Le décor est celui du résultat de l'annexe (`journal\MicroBookFixtureTest`), monté sur F1 dans la transaction
 * de la méthode. Les comptes rangés sont des sous-comptes que le plan de F1 n'a pas : les soldes de l'annexe ne
 * lisent que ce que le cas a posé. La carte de l'article 75 est passée en argument à `getAncillary()` : les cas
 * de forme la posent à la main, et seul le cas des seuils dépassés la fait mesurer, par les recettes saisies.
 *
 * Lancement : dev/test package=taxReturn file=Ancillary
 */
class AncillaryTest extends \journal\MicroBookFixtureTest {

	const DESCRIPTION = 'Écriture du décor de la liasse et de l\'activité annexe';

	const YEAR_OPEN = 2026;

	const CLASS_SALES = '70795';
	const CLASS_PURCHASE = '60795';
	const CLASS_AMORTIZATION = '68112';
	const CLASS_INSURANCE = '61695';

	/** Sans activité annexe déclarée, ni compte rangé écrit ni fiche affectée, rien à décider. */
	public function testNothingToDecide(): void {

		$eFinancialYear = $this->setOpen(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

		$this->assertEquals(TaxReturnLib::ANCILLARY_NONE, TaxReturnLib::getAncillary($eFinancialYear, [])['state'], 'aucun compte rangé');

		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);

		$this->assertEquals(TaxReturnLib::ANCILLARY_NONE, TaxReturnLib::getAncillary($eFinancialYear, [])['state'], 'un compte rangé sans écriture');

		$this->createOperation($eFinancialYear, self::CLASS_SALES, \journal\Operation::CREDIT, 500.0, '2026-06-01');

		$this->assertEquals(TaxReturnLib::ANCILLARY_MISSING, TaxReturnLib::getAncillary($eFinancialYear, [])['state'], 'une écriture sur un compte rangé, l\'entreprise individuelle doit répondre');

		$this->setAncillaryActivity(FALSE);

		$this->assertEquals(TaxReturnLib::ANCILLARY_NONE, TaxReturnLib::getAncillary($this->getFinancialYear(), [])['state'], 'activité annexe non déclarée');

	}

	/** L'entreprise individuelle répond, et seule sa réponse « déclarée à part » retire des soldes. */
	public function testTheIndividualAnswers(): void {

		$eFinancialYear = $this->setOpen(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);
		$this->writeAncillary($eFinancialYear);

		$ancillary = TaxReturnLib::getAncillary($eFinancialYear, []);
		$this->assertEquals([TaxReturnLib::ANCILLARY_MISSING, TRUE, []], [$ancillary['state'], $ancillary['isChosen'], $ancillary['balances']], 'sans réponse, la porte la demande');

		$this->setAttached($eFinancialYear, TRUE);

		$ancillary = TaxReturnLib::getAncillary($this->getFinancialYear(), $this->getCard(\overview\ThresholdLib::UNDER));
		$this->assertEquals([TaxReturnLib::ANCILLARY_ATTACHED, []], [$ancillary['state'], $ancillary['balances']], 'rattachée, la liasse porte tout');

		$this->setAttached($eFinancialYear, FALSE);

		$ancillary = TaxReturnLib::getAncillary($this->getFinancialYear(), $this->getCard(\overview\ThresholdLib::UNDER));
		$this->assertEquals(TaxReturnLib::ANCILLARY_DETACHED, $ancillary['state'], 'déclarée à part');
		$this->assertEquals(['60795000' => 120.0, '70795000' => -500.0], $ancillary['balances'], 'les soldes de l\'annexe, débit moins crédit, par numéro écrit');

		$ancillary = TaxReturnLib::getAncillary($this->getFinancialYear(), $this->getCard(\overview\ThresholdLib::INCOMPLETE));
		$this->assertEquals(TaxReturnLib::ANCILLARY_DETACHED, $ancillary['state'], 'des seuils incomplets laissent répondre l\'entreprise individuelle');

	}

	/** La société ne répond pas : ses seuils décident, et la colonne reste vide. */
	public function testTheCompanyFollowsItsThresholds(): void {

		$eFinancialYear = $this->setOpen(6598);
		$this->writeAncillary($eFinancialYear);

		foreach([
			['sous les seuils', \overview\ThresholdLib::UNDER, NULL, TaxReturnLib::ANCILLARY_ATTACHED],
			['seuils incomplets', \overview\ThresholdLib::INCOMPLETE, NULL, TaxReturnLib::ANCILLARY_INCOMPLETE],
			['au-delà, en non commercial seul', \overview\ThresholdLib::OVER, \overview\ThresholdLib::CONSEQUENCE_SEPARATE, TaxReturnLib::ANCILLARY_DETACHED],
			['au-delà, avec du commercial', \overview\ThresholdLib::OVER, \overview\ThresholdLib::CONSEQUENCE_CORPORATE_TAX, TaxReturnLib::ANCILLARY_CORPORATE_TAX],
		] as [$case, $state, $consequence, $expected]) {

			$ancillary = TaxReturnLib::getAncillary($eFinancialYear, $this->getCard($state, $consequence));

			$this->assertEquals([$expected, FALSE], [$ancillary['state'], $ancillary['isChosen']], $case);

		}

		$this->assertFalse($eFinancialYear->acceptUpdateAncillaryAttached(), 'la société n\'a pas de réponse à écrire');

	}

	/**
	 * Les seuils mettent la société à l'impôt sur les sociétés sans écrire son impôt, qui reste celui qu'elle a
	 * saisi (R1 du lot régime) : la synthèse lit donc l'état de l'annexe, isCorporateTax() ne voit pas ce cas.
	 * Au réel normal comme au réel simplifié, puisque la synthèse y montre une carte dans les deux cas.
	 */
	public function testTheThresholdsLeaveTheIncomeTaxUnwritten(): void {

		$eFinancialYear = $this->setOpen(6598);
		$this->writeAncillary($eFinancialYear);

		foreach([\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL] as $taxSystem) {

			$this->updateFinancialYear($eFinancialYear, ['taxSystem' => $taxSystem]);
			$eFinancialYear = $this->getFinancialYear();

			$ancillary = TaxReturnLib::getAncillary($eFinancialYear, $this->getCard(\overview\ThresholdLib::OVER, \overview\ThresholdLib::CONSEQUENCE_CORPORATE_TAX));

			$this->assertEquals(
				[TaxReturnLib::ANCILLARY_CORPORATE_TAX, \financialYear\FinancialYear::IR, FALSE],
				[$ancillary['state'], $this->getFinancialYear()['incomeTax'], $eFinancialYear->isCorporateTax()],
				$taxSystem
			);

		}

	}

	/** La réponse passe par `build()`, et ne vaut que si elle est donnée. */
	public function testTheAnswerIsBuilt(): void {

		$eFinancialYear = $this->setOpen(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

		$this->assertTrue($eFinancialYear->acceptUpdateAncillaryAttached(), 'l\'entreprise individuelle répond');

		$fw = new \FailWatch();
		$eFinancialYear->build(['ancillaryAttached'], []);
		$this->assertTrue($fw->has('FinancialYear::ancillaryAttached.required'), 'sans réponse, refusée');

		$fw = new \FailWatch();
		$eFinancialYear->build(['ancillaryAttached'], ['ancillaryAttached' => '0']);
		$this->assertEquals([TRUE, FALSE], [$fw->ok(), $eFinancialYear['ancillaryAttached']], 'déclarée à part');

	}

	/**
	 * Au-delà des seuils, l'entreprise individuelle déclare à part de droit (BOI-BA-CHAMP-10-40 § 450) : sa
	 * réponse ne compte plus et ne se modifie pas. Le décor est celui de l'article 75 : l'exercice 2024, dont les
	 * années de référence n'ont pas d'exercice et se lisent par la saisie.
	 */
	public function testTheIndividualOverTheLimitsIsDetached(): void {

		$this->setAncillaryActivity(TRUE);
		$this->eStructure['startedAt'] = 2010;

		$eFinancialYear = $this->financialYearByYear('2024');

		$this->updateFinancialYear($eFinancialYear, [
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
			'incomeTax' => \financialYear\FinancialYear::IR,
		]);

		$this->setAttached($eFinancialYear, TRUE);

		foreach([2021, 2022, 2023] as $year) {
			$this->createIncomes($year, 100000.0, 200000.0);
		}

		$eFinancialYear = $this->financialYearByYear('2024');

		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear, self::CLASS_SALES, \journal\Operation::CREDIT, 500.0, '2024-06-01');

		$article75 = \overview\ThresholdLib::getArticle75($this->eStructure, $eFinancialYear);
		$this->assertEquals(\overview\ThresholdLib::OVER, $article75[\overview\ThresholdLib::ARTICLE_75]['state'], 'la moyenne annexe dépasse les seuils');

		$ancillary = TaxReturnLib::getAncillary($eFinancialYear, $article75);
		$this->assertEquals([TaxReturnLib::ANCILLARY_DETACHED, FALSE], [$ancillary['state'], $ancillary['isChosen']], 'déclarée à part malgré la réponse, qui ne se modifie plus');

	}

	/**
	 * Sur un exercice ouvert sans dotation écrite, la part des fiches ne retire rien, même si le résultat de
	 * l'annexe en montre une sur le plan : la liasse ne retire que ce que le 681 porte vraiment.
	 */
	public function testAnOpenExerciseRemovesNoProjectedAmortization(): void {

		$eFinancialYear = $this->setDetached();

		$this->affect(\asset\AssetFixtureTest::asset($eFinancialYear, ['value' => 600.0]), $eFinancialYear, '50');

		$this->assertTrue(\overview\AncillaryResultLib::getResult($eFinancialYear)['assetsTotal'] > 0.0, 'le résultat de l\'annexe projette une part sur le plan');
		$this->assertEquals(['70795000' => -500.0], TaxReturnLib::getAncillary($eFinancialYear, [])['balances'], 'la liasse ne retire aucune dotation');

	}

	/** La part de la dotation écrite d'une fiche affectée sort du 681. */
	public function testTheWrittenAmortizationShareIsRemoved(): void {

		$eFinancialYear = $this->setDetached();

		$eAsset = \asset\AssetFixtureTest::asset($eFinancialYear, ['value' => 5000.0]);
		$this->affect($eAsset, $eFinancialYear, '40');
		$this->writeAmortization($eAsset, $eFinancialYear, 1000.0);

		$this->createOperation($eFinancialYear, self::CLASS_AMORTIZATION, \journal\Operation::DEBIT, 1000.0, '2026-12-31');

		$ancillary = TaxReturnLib::getAncillary($eFinancialYear, []);
		$this->assertEquals(400.0, $ancillary['balances']['68112000'], '40 % de la dotation écrite');

		$this->assertEquals(400, $this->getEz($eFinancialYear, []) - $this->getEz($eFinancialYear, $ancillary['balances']), 'EZ baisse de la part de l\'annexe');

	}

	/** La part ne dépasse jamais ce que le 681 porte : EZ ne passe pas sous zéro. */
	public function testTheShareIsBoundedByThe681(): void {

		$eFinancialYear = $this->setDetached();

		$eAsset = \asset\AssetFixtureTest::asset($eFinancialYear, ['value' => 5000.0]);
		$this->affect($eAsset, $eFinancialYear, '100');
		$this->writeAmortization($eAsset, $eFinancialYear, 1000.0);

		$this->createOperation($eFinancialYear, self::CLASS_AMORTIZATION, \journal\Operation::DEBIT, 300.0, '2026-12-31');

		$ancillary = TaxReturnLib::getAncillary($eFinancialYear, []);
		$this->assertEquals(300.0, $ancillary['balances']['68112000'], 'le retrait s\'arrête au solde du 681');

		$this->assertEquals(300, $this->getEz($eFinancialYear, []) - $this->getEz($eFinancialYear, $ancillary['balances']), 'EZ ne perd que ce que le 681 porte');

	}

	/**
	 * La part d'une charge partagée sort de son compte (bout 10), libellé par libellé : chaque numéro écrit perd
	 * la même fraction de son propre solde. Rattachée, la liasse porte tout et ne retire rien.
	 */
	public function testTheSharedChargeIsRemovedByLabel(): void {

		$eFinancialYear = $this->setDetached();

		// Sans build() : la part se pose au panneau du compte, que account\AncillaryShareTest éprouve ; le décor
		// la fixe sur un numéro que le plan de F1 n'a pas
		\account\AccountLib::create(new \account\Account([
			'financialYear' => $eFinancialYear,
			'class' => self::CLASS_INSURANCE,
			'description' => 'Charge partagée du décor',
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
			'sharedIncomeCategory' => \account\Account::COMMERCIAL_SALES,
			'sharedPartPercent' => 30.0,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]));

		$this->forget();

		$this->createOperation($eFinancialYear, self::CLASS_INSURANCE, \journal\Operation::DEBIT, 200.0, '2026-06-01');
		$this->createOperation($eFinancialYear, self::CLASS_INSURANCE, \journal\Operation::CREDIT, 20.0, '2026-07-01');
		$this->createOperation($eFinancialYear, self::CLASS_INSURANCE, \journal\Operation::DEBIT, 100.0, '2026-08-01');

		// Décor : un second libellé sous le même numéro, comme un sous-compte écrit ; OperationLib le calculerait
		// depuis le numéro, que le cas veut garder
		\journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereAccountNumber(self::CLASS_INSURANCE)
			->whereDate('IN', ['2026-07-01', '2026-08-01'])
			->update(['accountLabel' => '61695100']);

		$ancillary = TaxReturnLib::getAncillary($this->getFinancialYear(), $this->getCard(\overview\ThresholdLib::UNDER));

		$this->assertEquals(TaxReturnLib::ANCILLARY_DETACHED, $ancillary['state'], 'déclarée à part');
		$this->assertEquals(['61695000' => 60.0, '61695100' => 24.0, '70795000' => -500.0], $ancillary['balances'], '30 % du solde de chaque libellé : 200 € puis 100 € moins 20 €');

		$this->setAttached($eFinancialYear, TRUE);

		$ancillary = TaxReturnLib::getAncillary($this->getFinancialYear(), $this->getCard(\overview\ThresholdLib::UNDER));
		$this->assertEquals([TaxReturnLib::ANCILLARY_ATTACHED, []], [$ancillary['state'], $ancillary['balances']], 'rattachée, rien ne sort');

	}

	/** L'exercice 2026 de F1, ouvert, au réel tenu en comptabilité et à l'impôt sur le revenu, dans la forme donnée, qui déclare une annexe. */
	private function setOpen(int $legalCategory): \financialYear\FinancialYear {

		$this->setAncillaryActivity(TRUE);

		$this->updateFinancialYear($this->financialYearByYear((string)self::YEAR_OPEN), [
			'legalCategory' => $legalCategory,
			'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'incomeTax' => \financialYear\FinancialYear::IR,
		]);

		return $this->getFinancialYear();

	}

	/** Une entreprise individuelle qui déclare à part, avec une vente de l'annexe. */
	private function setDetached(): \financialYear\FinancialYear {

		$eFinancialYear = $this->setOpen(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear, self::CLASS_SALES, \journal\Operation::CREDIT, 500.0, '2026-06-01');

		$this->setAttached($eFinancialYear, FALSE);

		return $this->getFinancialYear();

	}

	/** Une vente et un achat de l'annexe, et un achat non rangé qui ne doit pas sortir. */
	private function writeAncillary(\financialYear\FinancialYear $eFinancialYear): void {

		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_PURCHASE, $eFinancialYear, \account\Account::COMMERCIAL_SALES);

		$this->createOperation($eFinancialYear, self::CLASS_SALES, \journal\Operation::CREDIT, 500.0, '2026-06-01');
		$this->createOperation($eFinancialYear, self::CLASS_PURCHASE, \journal\Operation::DEBIT, 150.0, '2026-06-01');
		$this->createOperation($eFinancialYear, self::CLASS_PURCHASE, \journal\Operation::CREDIT, 30.0, '2026-06-01');
		$this->createOperation($eFinancialYear, '60796', \journal\Operation::DEBIT, 80.0, '2026-06-01');

	}

	/**
	 * Sans build() : la réponse se donne dans la liasse, que testTheAnswerIsBuilt() éprouve par build() ; le
	 * décor ne veut que l'état qu'elle laisse.
	 */
	private function setAttached(\financialYear\FinancialYear $eFinancialYear, bool $ancillaryAttached): void {
		$this->updateFinancialYear($eFinancialYear, ['ancillaryAttached' => $ancillaryAttached]);
	}

	private function getCard(string $state, ?string $consequence = NULL): array {
		return [\overview\ThresholdLib::ARTICLE_75 => ['state' => $state, 'consequence' => $consequence]];
	}

	/** La saisie du panneau, par `build()`. */
	private function affect(\asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, string $partPercent): void {

		$eAncillary = new \asset\Ancillary([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
		]);

		$fw = new \FailWatch();

		$eAncillary->build(\asset\AncillaryLib::getPropertiesCreate(), ['incomeCategory' => \account\Account::COMMERCIAL_SALES, 'partPercent' => $partPercent]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('affectation du décor refusée : '.json_encode($fw->get())));

		$eAncillary['createdBy'] = \asset\AssetFixtureTest::getUserByStructure($this->eStructure);

		\asset\AncillaryLib::create($eAncillary);

	}

	/**
	 * Sans build() : une dotation ne s'enregistre qu'à la clôture ou à la cession, que le décor ne joue pas ; il
	 * ne veut que la ligne qu'elles laissent.
	 */
	private function writeAmortization(\asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, float $amount): void {

		$eAmortization = new \asset\Amortization([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
			'type' => \asset\Amortization::ECONOMIC,
			'amount' => $amount,
			'date' => $eFinancialYear['endDate'],
		]);

		\asset\Amortization::model()->insert($eAmortization);

	}

	/**
	 * Sans build() : les recettes d'une année se saisissent au panneau, que l'article 75 éprouve ; le décor pose
	 * des montants qu'il accepterait (HT égal au TTC, aucune aide, rien de taxé) et `createdBy`, que
	 * `SPECIAL(user)` ne peuple pas hors session web.
	 */
	private function createIncomes(int $year, float $agricultural, float $commercial): void {

		$eUser = \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get();

		foreach([\financialYear\Income::AGRICULTURAL => $agricultural, \financialYear\Income::COMMERCIAL_SALES => $commercial] as $category => $amount) {

			\financialYear\IncomeLib::create(new \financialYear\Income([
				'year' => $year,
				'incomeCategory' => $category,
				'amountExcludingVat' => $amount,
				'amountIncludingVat' => $amount,
				'amountTaxableIncludingVat' => ($category === \financialYear\Income::AGRICULTURAL) ? NULL : 0.0,
				'amountSubsidy' => ($category === \financialYear\Income::AGRICULTURAL) ? 0.0 : NULL,
				'createdBy' => $eUser,
			]));

		}

	}

	private function getEz(\financialYear\FinancialYear $eFinancialYear, array $ancillaryBalances): int {
		return TaxReturnLib::compute(TaxReturnLib::getBalances($eFinancialYear), FALSE, $ancillaryBalances)['cases']['EZ'];
	}

	private function getFinancialYear(): \financialYear\FinancialYear {
		return $this->financialYearByYear((string)self::YEAR_OPEN);
	}

}
?>
