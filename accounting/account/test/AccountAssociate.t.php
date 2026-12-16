<?php
namespace account;

/**
 * Le compte courant d'un associé se crée avec l'écriture qui le mouvemente (G3-16) : `getOrCreateAssociate()`
 * prend le 4551x libre suivant, au nom du tiers, ou reprend celui que le tiers a déjà dans l'exercice.
 *
 * Le parc écrit ces comptes sur 5, 6 ou 8 chiffres, et le libellé de l'écriture les complète tous à
 * 8 : 45511 et 45511000 désignent donc le même compte. Le numéro proposé est libre une fois complété,
 * pas seulement tel qu'il s'écrit.
 *
 * Décor : F1, exercice 2026 ouvert, tiers créés dans la transaction.
 *
 * Lancement : dev/test package=account file=AccountAssociate
 */
class AccountAssociateTest extends AccountingTest {

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// createdBy est un SPECIAL(user), lu sur l'utilisateur connecté
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	public function testTheNextFreeClassIsTakenUnderTheThirdPartyName(): void {

		$eThirdParty = $this->createThirdParty('Associé du décor '.uniqid());
		$eFinancialYear = $this->financialYearByYear('2026');

		$candidate = AccountLib::getNextAssociateClass();

		$eAccount = AccountLib::getOrCreateAssociate($eThirdParty, $eFinancialYear);

		$this->assertEquals($candidate, $eAccount['class'], 'le premier numéro libre');
		$this->assertTrue(str_starts_with($eAccount['class'], AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS), 'un compte courant d\'associé');
		$this->assertEquals('Compte courant '.$eThirdParty['name'], $eAccount['description'], 'au nom du tiers');

		$eAccountRead = Account::model()
			->select(['class', 'thirdParty', 'financialYear'])
			->whereId($eAccount['id'])
			->get();

		$this->assertEquals([$eThirdParty['id'], $eFinancialYear['id']], [$eAccountRead['thirdParty']['id'], $eAccountRead['financialYear']['id']], 'rattaché au tiers, sur l\'exercice');

		$this->assertTrue($candidate !== AccountLib::getNextAssociateClass(), 'le numéro pris n\'est plus proposé');

	}

	public function testAClassTakenOnceCompletedIsSkipped(): void {

		$candidate = AccountLib::getNextAssociateClass();

		// build() est écarté : le décor pose le même compte sur 8 chiffres, que le contrôle de doublon sur le numéro tel qu'il s'écrit laisse passer, et c'est ce cas qu'éprouve ce test
		AccountLib::create(new Account([
			'financialYear' => $this->financialYearByYear('2026'),
			'class' => AccountLabelLib::pad($candidate),
			'description' => 'Compte courant sur 8 chiffres du décor',
			'visible' => TRUE,
			'status' => Account::ACTIVE,
		]));

		$eAccount = AccountLib::getOrCreateAssociate($this->createThirdParty('Associé du décor '.uniqid()), $this->financialYearByYear('2026'));

		$this->assertTrue(AccountLabelLib::pad($candidate) !== AccountLabelLib::pad($eAccount['class']), $candidate.' est pris sous sa forme complétée, il est sauté');

	}

	public function testAnAssociateWithAnAccountKeepsIt(): void {

		$eThirdParty = $this->createThirdParty('Associé du décor '.uniqid());
		$eFinancialYear = $this->financialYearByYear('2026');

		$eAccount = AccountLib::getOrCreateAssociate($eThirdParty, $eFinancialYear);
		$eAccountAgain = AccountLib::getOrCreateAssociate($eThirdParty, $eFinancialYear);

		$this->assertEquals($eAccount['id'], $eAccountAgain['id'], 'le tiers reprend son compte courant');
		$this->assertEquals(1, Account::model()
			->whereFinancialYear($eFinancialYear)
			->whereThirdParty($eThirdParty)
			->whereClass('LIKE', AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS.'%')
			->count(), 'sans second compte courant dans l\'exercice');

	}

	public function testAnAccountOutsideThePrincipalIsTheAssociates(): void {

		$eThirdParty = $this->createThirdParty('Associé du décor '.uniqid());
		$eFinancialYear = $this->financialYearByYear('2026');

		$eAccount = $this->createAccount('4553901', $eThirdParty, $eFinancialYear);

		if($this->assertDecorPresent($eAccount->notEmpty(), 'un exercice 2026 sans compte 4553901') === FALSE) {
			return;
		}

		$this->assertEquals($eAccount['id'], AccountLib::getAssociate($eThirdParty, $eFinancialYear)['id'], 'le 4553 rattaché au tiers est son compte courant');
		$this->assertEquals($eAccount['id'], AccountLib::getOrCreateAssociate($eThirdParty, $eFinancialYear)['id'], 'et il le reprend, sans 4551x créé');

		$this->assertEquals(1, AccountLib::countAssociateClasses($eThirdParty), 'un compte courant, tous exercices confondus');
		$this->assertEquals([$eThirdParty['id']], AccountLib::filterAssociateThirdParties([$eThirdParty['id']]), 'le tiers est un associé');

		$cThirdParty = AccountLib::getAssociateThirdParties();

		$this->assertTrue($cThirdParty->offsetExists($eThirdParty['id']), 'parmi les tiers des associés');
		$this->assertEquals($eThirdParty['name'], $cThirdParty[$eThirdParty['id']]['name'], 'avec son nom');

		$this->createAccount('4553902', $eThirdParty, $eFinancialYear);

		$this->assertEquals(1, AccountLib::getAssociateThirdParties()->find(fn($e) => $e->is($eThirdParty))->count(), 'un tiers à deux comptes est rendu une fois');

	}

	public function testTheFirstNumberIsKept(): void {

		$eThirdParty = $this->createThirdParty('Associé du décor '.uniqid());
		$eFinancialYear = $this->financialYearByYear('2026');

		$eAccountOutside = $this->createAccount('4553901', $eThirdParty, $eFinancialYear);
		$eAccountPrincipal = $this->createAccount(AccountLib::getNextAssociateClass(), $eThirdParty, $eFinancialYear);

		if($this->assertDecorPresent($eAccountOutside->notEmpty() and $eAccountPrincipal->notEmpty(), 'un exercice 2026 sans compte 4553901') === FALSE) {
			return;
		}

		$this->assertEquals($eAccountPrincipal['id'], AccountLib::getAssociate($eThirdParty, $eFinancialYear)['id'], 'le premier numéro écrit, 4551x avant 4553901');

	}

	public function testInterestAndCollectiveAccountsAreNotTheAssociates(): void {

		$eThirdParty = $this->createThirdParty('Associé du décor '.uniqid());
		$eFinancialYear = $this->financialYearByYear('2026');

		$eAccountInterest = $this->createAccount('4558901', $eThirdParty, $eFinancialYear);
		$eAccountCollective = $this->createAccount('45500000', $eThirdParty, $eFinancialYear);

		if($this->assertDecorPresent($eAccountInterest->notEmpty() and $eAccountCollective->notEmpty(), 'un exercice 2026 sans compte 4558901 ni 45500000') === FALSE) {
			return;
		}

		$this->assertTrue(AccountLib::getAssociate($eThirdParty, $eFinancialYear)->empty(), 'ni les intérêts courus ni le 455 collectif');
		$this->assertEquals(0, AccountLib::countAssociateClasses($eThirdParty), 'aucun compte courant');
		$this->assertEquals([], AccountLib::filterAssociateThirdParties([$eThirdParty['id']]), 'le tiers n\'est pas un associé');
		$this->assertFalse(AccountLib::getAssociateThirdParties()->offsetExists($eThirdParty['id']), 'ni parmi les tiers des associés');

		$eAccount = AccountLib::getOrCreateAssociate($eThirdParty, $eFinancialYear);

		$this->assertTrue(str_starts_with($eAccount['class'], AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS), 'son compte courant se crée en 4551x, lu : '.$eAccount['class']);

	}

	public function testOppositeAccountIsNotTheAssociates(): void {

		$eThirdParty = $this->createThirdParty('Associé du décor '.uniqid());
		$eFinancialYear = $this->financialYearByYear('2026');

		$eAccountOpposite = $this->createAccount('4559901', $eThirdParty, $eFinancialYear);

		if($this->assertDecorPresent($eAccountOpposite->notEmpty(), 'un exercice 2026 sans compte 4559901') === FALSE) {
			return;
		}

		$this->assertTrue(AccountLib::getAssociate($eThirdParty, $eFinancialYear)->empty(), 'le compte des opérations de sens contraire n\'est pas le compte courant');
		$this->assertEquals(0, AccountLib::countAssociateClasses($eThirdParty), 'aucun compte courant');
		$this->assertEquals([], AccountLib::filterAssociateThirdParties([$eThirdParty['id']]), 'le tiers n\'est pas un associé');
		$this->assertFalse(AccountLib::getAssociateThirdParties()->offsetExists($eThirdParty['id']), 'ni parmi les tiers des associés');

		$eAccount = AccountLib::getOrCreateAssociate($eThirdParty, $eFinancialYear);

		$this->assertTrue(str_starts_with($eAccount['class'], AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS), 'son compte courant est créé en 4551x, lu : '.$eAccount['class']);

	}

	public function testBlockedAccountFollowsThePlan(): void {

		$eThirdParty = $this->createThirdParty('Associé du décor '.uniqid());
		$eFinancialYear = $this->financialYearByYear('2026');

		if($this->assertDecorPresent($eFinancialYear->isAgriculturalPlan(), 'l\'exercice 2026 au plan agricole') === FALSE) {
			return;
		}

		$eAccount = $this->createAccount('4552901', $eThirdParty, $eFinancialYear);

		if($this->assertDecorPresent($eAccount->notEmpty(), 'un exercice 2026 sans compte 4552901') === FALSE) {
			return;
		}

		$this->assertTrue(AccountLib::getAssociate($eThirdParty, $eFinancialYear)->empty(), 'au plan agricole, un 4552 est un compte bloqué');
		$this->assertEquals(0, AccountLib::countAssociateClasses($eThirdParty), 'sans exercice, il se juge au plan du sien');
		$this->assertEquals([], AccountLib::filterAssociateThirdParties([$eThirdParty['id']]), 'le tiers n\'est pas un associé');

		// Le plan se lit sur l'élément : la copie en plan général ne change rien en base
		$eFinancialYearGeneral = clone $eFinancialYear;
		$eFinancialYearGeneral['plan'] = \financialYear\FinancialYear::GENERAL;

		$this->assertEquals($eAccount['id'], AccountLib::getAssociate($eThirdParty, $eFinancialYearGeneral)['id'], 'au plan général, le 4552 est un compte courant');

	}

	/**
	 * La démonstration publique ne garde le libellé d'aucun compte courant d'associé, celui que le plan a
	 * fourni compris (`custom` faux) : il porte souvent le nom de l'associé. Le 4558 et le 4559, qui n'en sont
	 * pas, gardent le leur.
	 */
	public function testDemoForgetsEveryAssociateName(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$cAccount = new \Collection();

		foreach(['4553901', AccountSetting::ASSOCIATE_ACCOUNT_INTEREST_CLASS.'901', AccountSetting::ASSOCIATE_ACCOUNT_OPPOSITE_CLASS.'901'] as $class) {

			$eAccount = $this->createAccount($class, $this->createThirdParty('Associé du décor '.uniqid()), $eFinancialYear);

			if($this->assertDecorPresent($eAccount->notEmpty(), 'un exercice 2026 sans compte '.$class) === FALSE) {
				return;
			}

			$cAccount[$class] = $eAccount;

		}

		// Sans build() : le plan de la structure pose ses comptes non personnalisés, ce qu'aucun formulaire
		// ne fait d'un compte créé à la main
		Account::model()->whereId('IN', $cAccount->getIds())->update(['custom' => FALSE]);

		AccountLib::anonymizeDemo();

		$descriptions = Account::model()
			->select('class', 'description')
			->whereId('IN', $cAccount->getIds())
			->getCollection(index: 'class');

		$this->assertEquals('Compte personnalisé '.$cAccount['4553901']['id'], $descriptions['4553901']['description'], 'le 4553 de l\'associé ne part pas sous son nom');
		$this->assertEquals('Compte '.AccountSetting::ASSOCIATE_ACCOUNT_INTEREST_CLASS.'901 du décor', $descriptions[AccountSetting::ASSOCIATE_ACCOUNT_INTEREST_CLASS.'901']['description'], 'le 4558 garde son libellé');
		$this->assertEquals('Compte '.AccountSetting::ASSOCIATE_ACCOUNT_OPPOSITE_CLASS.'901 du décor', $descriptions[AccountSetting::ASSOCIATE_ACCOUNT_OPPOSITE_CLASS.'901']['description'], 'le 4559 garde le sien');

	}

	/**
	 * Le champ de contrepartie de l'autoconsommation cherche les comptes que sa garde accepte
	 * (`CustomerLib::isSelfConsumptionCounterpart()`) : tout compte courant d'associé du plan de l'exercice.
	 */
	public function testTheAssociateSearchFollowsTheRule(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		if($this->assertDecorPresent($eFinancialYear->isAgriculturalPlan(), 'l\'exercice 2026 au plan agricole') === FALSE) {
			return;
		}

		foreach(['4552901', '4553901', AccountSetting::ASSOCIATE_ACCOUNT_INTEREST_CLASS.'901', AccountSetting::ASSOCIATE_ACCOUNT_OPPOSITE_CLASS.'901'] as $class) {
			if($this->assertDecorPresent($this->createAccount($class, $this->createThirdParty('Associé du décor '.uniqid()), $eFinancialYear)->notEmpty(), 'un exercice 2026 sans compte '.$class) === FALSE) {
				return;
			}
		}

		$search = fn(\financialYear\FinancialYear $eFinancialYear) => AccountLib::getAll(new \Search(['associate' => TRUE, 'financialYear' => $eFinancialYear, 'status' => Account::ACTIVE]))->getColumn('class');

		$classes = $search($eFinancialYear);

		$this->assertTrue(in_array('4553901', $classes, TRUE), 'le 4553 est proposé, lu : '.implode(', ', $classes));
		$this->assertFalse(in_array('4552901', $classes, TRUE), 'au plan agricole, pas le 4552');
		$this->assertEquals([], array_values(array_filter($classes, fn(string $class) => AccountLib::isAssociateClass($class, $eFinancialYear) === FALSE)), 'rien que la garde refuserait');

		// Le plan se lit sur l'élément : la copie en plan général ne change rien en base
		$eFinancialYearGeneral = clone $eFinancialYear;
		$eFinancialYearGeneral['plan'] = \financialYear\FinancialYear::GENERAL;

		$classes = $search($eFinancialYearGeneral);

		$this->assertTrue(in_array('4552901', $classes, TRUE), 'au plan général, le 4552 est proposé');
		$this->assertFalse(in_array(AccountSetting::ASSOCIATE_ACCOUNT_INTEREST_CLASS.'901', $classes, TRUE), 'jamais le 4558');
		$this->assertFalse(in_array(AccountSetting::ASSOCIATE_ACCOUNT_OPPOSITE_CLASS.'901', $classes, TRUE), 'ni le 4559');

	}

	/** Le compte posé au tiers, vide si l'exercice porte déjà cette classe. */
	private function createAccount(string $class, \thirdParty\ThirdParty $eThirdParty, \financialYear\FinancialYear $eFinancialYear): Account {

		if(Account::model()->whereFinancialYear($eFinancialYear)->whereClass($class)->exists()) {
			return new Account();
		}

		$eAccount = new Account();

		$fw = new \FailWatch();

		$eAccount->build(['financialYear', 'class', 'thirdParty', 'description'], [
			'financialYear' => $eFinancialYear['id'],
			'class' => $class,
			'thirdParty' => $eThirdParty['id'],
			'description' => 'Compte '.$class.' du décor',
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('compte du décor refusé : '.json_encode($fw->get())));

		AccountLib::create($eAccount);

		return $eAccount;

	}

	private function createThirdParty(string $name): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();

		$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => $name]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

}
?>
