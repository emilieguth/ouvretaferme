<?php
namespace proof;

/**
 * Un compte courant d'associé se reconnaît à toute la classe 455 (décidé le 2026-12-10, PCG art. 1214-45) :
 * « Payé par » propose un 4553 ouvert à un associé, et un 4552 hors du plan agricole, où il est le compte
 * bloqué (règlement ANC 2020-04, art. 131-1). Ni un 4558, intérêts courus (PCG art. 1131-3 II), ni un 4559,
 * opérations de sens contraire (art. 1131-4 II), ne le sont, quel que soit le plan. Le champ « Associé »
 * met en tête les tiers à qui un compte courant est ouvert, puis les autres, chaque groupe dans l'ordre des noms
 * que rend la base, qui range un nom accentué (« É intérêts courus ») avec les « E », avant les « F ».
 *
 * Le plan se lit sur l'exercice (`FinancialYear::plan`), parcouru sur ses trois valeurs dans les quatre régimes.
 *
 * Lancement : dev/test package=proof file=AssociateRoot
 */
class AssociateRootTest extends ProofFixtureTest {

	const PLANS = [\financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::GENERAL, \financialYear\FinancialYear::ASSOCIATION];

	const CLASS_BLOCKED = \account\AccountSetting::ASSOCIATE_ACCOUNT_BLOCKED_CLASS.'901';
	const CLASS_OTHER = \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'3901';
	const CLASS_INTEREST = \account\AccountSetting::ASSOCIATE_ACCOUNT_INTEREST_CLASS.'901';
	const CLASS_OPPOSITE = \account\AccountSetting::ASSOCIATE_ACCOUNT_OPPOSITE_CLASS.'901';

	public function testEachRegimeAndPlan(): void {

		$eFinancialYear = $this->getFinancialYear();

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice ouvert sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		foreach([self::CLASS_BLOCKED, self::CLASS_OTHER, self::CLASS_INTEREST, self::CLASS_OPPOSITE] as $class) {
			if($this->assertDecorPresent(\account\Account::model()->whereFinancialYear($eFinancialYear)->whereClass($class)->exists() === FALSE, 'un exercice sans compte '.$class) === FALSE) {
				return;
			}
		}

		$this->connectAuthor();

		// Sans build() : les comptes courants que le décor porte déjà sortent du cas, pour que « Un autre
		// associé » ne doive rien aux 4551x et tout aux comptes que le cas ouvre
		\account\Account::model()
			->whereFinancialYear($eFinancialYear)
			->whereClass('LIKE', \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'%')
			->update(['status' => \account\Account::INACTIVE]);

		$prefix = 'Racine 455 '.uniqid().' ';

		$eThirdPartyNone = $this->createThirdPartyByName($prefix.'A sans compte');
		$eThirdPartyInterest = $this->createThirdPartyByName($prefix.'É intérêts courus');
		$eThirdPartyOpposite = $this->createThirdPartyByName($prefix.'F sens contraire');
		$eThirdPartyBlocked = $this->createThirdPartyByName($prefix.'D compte bloqué');
		$eThirdPartyOther = $this->createThirdPartyByName($prefix.'E compte courant');

		\journal\HistoryFixtureTest::account($eFinancialYear, self::CLASS_BLOCKED, 'Compte bloqué du décor', $eThirdPartyBlocked);
		\journal\HistoryFixtureTest::account($eFinancialYear, self::CLASS_OTHER, 'Compte courant du décor', $eThirdPartyOther);
		\journal\HistoryFixtureTest::account($eFinancialYear, self::CLASS_INTEREST, 'Intérêts courus du décor', $eThirdPartyInterest);
		\journal\HistoryFixtureTest::account($eFinancialYear, self::CLASS_OPPOSITE, 'Sens contraire du décor', $eThirdPartyOpposite);

		$eProof = $this->createReadProof();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eProof, $prefix, $eThirdPartyNone, $eThirdPartyInterest, $eThirdPartyOpposite, $eThirdPartyBlocked, $eThirdPartyOther) {

			// À l'engagement, le 401 vient en tête de « Payé par » : les associés suivent dans les deux tenues
			$accountingTypes = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS)
				? [\financialYear\FinancialYear::CASH]
				: [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH];

			foreach($accountingTypes as $accountingType) {

				foreach(self::PLANS as $plan) {

					$eFinancialYear = $this->setRegime($accountingMode, $accountingType, $hasVat, $plan);
					$isAgricultural = ($plan === \financialYear\FinancialYear::AGRICULTURAL);

					$regime = $accountingMode.', '.$accountingType.($hasVat ? ', assujettie' : ', non assujettie').', plan '.$plan;

					// « Payé par »
					$payers = array_map(strval(...), WritingLib::getPayers(WithoutProofLib::COMPANY, $eFinancialYear)->getKeys());

					$this->assertTrue(in_array(self::CLASS_OTHER, $payers, TRUE), $regime.' : « Payé par » propose le 4553 de l\'associé, lu : '.implode(', ', $payers));
					$this->assertEquals($isAgricultural === FALSE, in_array(self::CLASS_BLOCKED, $payers, TRUE), $regime.' : le 4552 n\'est proposé que hors du plan agricole');
					$this->assertFalse(in_array(self::CLASS_INTEREST, $payers, TRUE), $regime.' : ni les intérêts courus');
					$this->assertFalse(in_array(self::CLASS_OPPOSITE, $payers, TRUE), $regime.' : ni les opérations de sens contraire');

					// La forme qui propose « Un associé » est celle de l'exercice où la pièce s'écrit
					$eFinancialYearCompany = clone $eFinancialYear;
					$eFinancialYearCompany['legalCategory'] = \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL;

					$proofWriting = WritingLib::prepareJournal(WritingLib::getProof($eProof['id']), $eFinancialYearCompany);

					$this->assertTrue($proofWriting['hasAssociate'], $regime.' : un associé est proposé, le choix suivant dit « Un autre associé »');
					$this->assertTrue(in_array(self::CLASS_OTHER, $proofWriting['associatePayers'], TRUE), $regime.' : payé par le 4553, « Payé le » s\'affiche');

					// Le compte courant de chaque tiers
					$eAccountOther = \account\AccountLib::getAssociate($eThirdPartyOther, $eFinancialYear);
					$this->assertTrue($eAccountOther->notEmpty() and $eAccountOther['class'] === self::CLASS_OTHER, $regime.' : le 4553 est le compte courant de son tiers');
					$this->assertEquals($isAgricultural === FALSE, \account\AccountLib::getAssociate($eThirdPartyBlocked, $eFinancialYear)->notEmpty(), $regime.' : le 4552 l\'est hors du plan agricole');
					$this->assertTrue(\account\AccountLib::getAssociate($eThirdPartyInterest, $eFinancialYear)->empty(), $regime.' : le 4558 ne l\'est jamais');
					$this->assertTrue(\account\AccountLib::getAssociate($eThirdPartyOpposite, $eFinancialYear)->empty(), $regime.' : le 4559 non plus');

					// Le champ « Associé » : les associés en tête, puis les autres tiers
					$action = $this->runPage('query', 'POST', ['query' => $prefix, 'associate' => '1'], 'thirdParty/index');
					$names = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cThirdParty->getColumn('name');

					$expected = $isAgricultural
						? [$eThirdPartyOther, $eThirdPartyNone, $eThirdPartyBlocked, $eThirdPartyInterest, $eThirdPartyOpposite]
						: [$eThirdPartyBlocked, $eThirdPartyOther, $eThirdPartyNone, $eThirdPartyInterest, $eThirdPartyOpposite];

					$this->assertEquals(array_map(fn($eThirdParty) => $eThirdParty['name'], $expected), array_values($names), $regime.' : le champ « Associé » liste d\'abord les associés');

					$action = $this->runPage('query', 'POST', ['query' => $prefix], 'thirdParty/index');
					$names = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cThirdParty->getColumn('name');

					$this->assertEquals(array_map(fn($eThirdParty) => $eThirdParty['name'], [$eThirdPartyNone, $eThirdPartyBlocked, $eThirdPartyOther, $eThirdPartyInterest, $eThirdPartyOpposite]), array_values($names), $regime.' : les autres champs de tiers gardent l\'ordre des noms');

				}

			}

		});

	}

	/** Le régime et le plan de l'exercice du décor, dans la transaction du test. */
	private function setRegime(string $accountingMode, string $accountingType, bool $hasVat, string $plan): \financialYear\FinancialYear {

		$eFinancialYear = $this->getFinancialYear();

		$values = [
			'accountingMode' => $accountingMode,
			'accountingType' => $accountingType,
			'plan' => $plan,
		];

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue ou le plan d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear, $values);
		$eFinancialYear->merge($values);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);
		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

		$this->setStructureHasVat($hasVat);

		return $eFinancialYear;

	}

	private function createReadProof(): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['date'] = $this->getFinancialYear()['startDate'];
		$eProof['amount'] = 48.00;
		$eProof['vatByRate'] = [['rate' => 20, 'base' => 40.00, 'amount' => 8.00]];
		$eProof['currency'] = 'EUR';

		ProofLib::update($eProof, ['reading', 'date', 'amount', 'vatByRate', 'currency']);

		return $eProof;

	}

}
?>
