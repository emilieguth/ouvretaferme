<?php
namespace cash;

/**
 * Une dépense privée d'une société se passe au compte courant d'un associé, et ce compte se crée avec
 * la ligne quand l'associé n'en a pas encore (G3-16) : le formulaire poste `associate`, l'id du tiers,
 * à la place d'un numéro, et `CashLib::create()` crée le 4551x avant d'écrire la ligne.
 *
 * Décor : F1, rendue société le temps de la méthode (la structure du décor est une entreprise
 * individuelle, qui n'a pas d'associé), cahier à comptes ouvert.
 *
 * Lancement : dev/test package=cash file=CashAssociate
 */
class CashAssociateTest extends RegisterFixtureTest {

	// Un compte de la classe 455 hors du 4551, que l'exercice du décor ne porte pas
	const CLASS_OUTSIDE = '4553901';

	private \structure\Structure $eStructureInitial;

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function setUp(): void {

		parent::setUp();

		$this->setAdminOnline();

		// La catégorie se pose sur une copie, et tearDown() rend la structure connectée telle qu'il l'a reçue
		$this->eStructureInitial = \structure\Structure::getConnected();

		$eStructure = clone $this->eStructureInitial;
		$eStructure['legalCategory'] = 5499;

		\structure\Structure::setConnected($eStructure);

	}

	public function tearDown(): void {

		\structure\Structure::setConnected($this->eStructureInitial);

		parent::tearDown();

	}

	public function testAssociateAccountIsCreatedWithTheLine(): void {

		$eThirdParty = $this->createThirdParty('Associé de caisse du décor '.uniqid());

		$eCash = $this->newCash();

		$fw = new \FailWatch();

		$eCash->build(CashLib::getPropertiesCreate()($eCash), $this->getInput(['associate' => $eThirdParty['id']]));

		$this->assertTrue($fw->ok(), 'l\'associé tient lieu de compte : '.$fw);

		CashLib::create($eCash);

		$this->assertTrue(str_starts_with($eCash['accountNumber'], \account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS), 'la ligne passe au compte courant créé, lu : '.$eCash['accountNumber']);

		$eAccount = \account\Account::model()
			->select(['class'])
			->whereThirdParty($eThirdParty)
			->get();

		$this->assertEquals($eAccount['class'], $eCash['accountNumber'], 'le compte créé est celui de l\'associé');
		$this->assertEquals($eCash['accountNumber'], Cash::model()->select('accountNumber')->whereId($eCash['id'])->getValue('accountNumber'), 'et il est écrit en base');

	}

	/**
	 * Un associé dont la structure a ouvert le compte courant hors du 4551 le garde : la ligne y passe sans
	 * créer de 4551x, et rouverte, elle le retrouve parmi les choix.
	 */
	public function testAnAccountOutsideThePrincipalIsTheAssociates(): void {

		$eThirdParty = $this->createThirdParty('Associé de caisse du décor '.uniqid());
		$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());

		if($this->assertDecorPresent(
			$eFinancialYear->notEmpty() and \account\Account::model()->whereFinancialYear($eFinancialYear)->whereClass(self::CLASS_OUTSIDE)->exists() === FALSE,
			'un exercice ouvert à la date du jour, sans compte '.self::CLASS_OUTSIDE
		) === FALSE) {
			return;
		}

		$eAccount = new \account\Account();

		$fw = new \FailWatch();

		$eAccount->build(['financialYear', 'class', 'thirdParty', 'description'], [
			'financialYear' => $eFinancialYear['id'],
			'class' => self::CLASS_OUTSIDE,
			'thirdParty' => $eThirdParty['id'],
			'description' => 'Compte courant hors du 4551 du décor',
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('compte du décor refusé : '.json_encode($fw->get())));

		\account\AccountLib::create($eAccount);

		$eCash = $this->newCash();

		$fw = new \FailWatch();

		$eCash->build(CashLib::getPropertiesCreate()($eCash), $this->getInput(['associate' => $eThirdParty['id']]));

		$this->assertTrue($fw->ok(), 'l\'associé tient lieu de compte : '.$fw);

		CashLib::create($eCash);

		$this->assertEquals(self::CLASS_OUTSIDE, $eCash['accountNumber'], 'la ligne passe au compte de l\'associé');
		$this->assertEquals(0, \account\Account::model()->whereThirdParty($eThirdParty)->whereClass('LIKE', \account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS.'%')->count(), 'sans 4551x créé à côté');

		$eCash = CashLib::getById($eCash['id']);

		CashLib::fill($eCash);

		$this->assertTrue($eCash['cAccount']->offsetExists(self::CLASS_OUTSIDE), 'rouverte, la ligne retrouve son compte parmi les choix');

	}

	public function testNeitherAccountNorAssociateIsRefused(): void {

		$eCash = $this->newCash();

		$fw = new \FailWatch();

		$eCash->build(CashLib::getPropertiesCreate()($eCash), $this->getInput([]));

		$this->assertTrue($fw->has('Cash::accountNumber.empty'), 'sans compte ni associé, la ligne est refusée');

	}

	public function testAssociateChoiceIsCheckedOnlyWithoutAccount(): void {

		$eCash = $this->newCash();

		$eCash['cAccount'] = new \Collection();
		$this->assertTrue($this->isAssociateChecked($eCash), 'sans compte d\'associé, « Un associé » est coché');

		$eCash['cAccount'] = new \Collection([
			new \account\Account(['class' => '45511', 'name' => '45511 Associé A']),
			new \account\Account(['class' => '45512', 'name' => '45512 Associé B']),
		]);
		$this->assertFalse($this->isAssociateChecked($eCash), 'avec plusieurs comptes et aucun choisi, rien n\'est coché');

	}

	/**
	 * Une ligne validée sans associé se complète une fois (CGI, art. 286, I, 3° bis ; BOI-TVA-DECLA-30-10-30, § 90) :
	 * l'associé, qui n'entre pas dans sa signature, lui donne son compte, puis plus rien ne se rouvre.
	 */
	public function testAValidatedLineWithoutAssociateIsCompletedOnce(): void {

		$eCash = $this->newCash();

		// Un apport : le cahier du décor s'ouvre à zéro, qu'une sortie rendrait négatif
		foreach($this->getInput(['type' => Cash::CREDIT, 'description' => 'Apport en espèces de l\'associé']) as $property => $value) {
			$eCash[$property] = $value;
		}

		CashLib::create($eCash); // Sans build() : il refuserait la ligne sans compte ni associé, l'état que le cas valide puis complète.
		CashLib::validateUntilDate($eCash['register'], $eCash['date']);

		$eCash = CashLib::getById($eCash['id']);

		$this->assertEquals(Cash::VALID, $eCash['status'], 'la ligne est validée sans associé');
		$this->assertTrue($eCash->acceptUpdate(), 'elle se complète');
		$this->assertEquals(['associate', 'accountNumber'], CashLib::getPropertiesUpdate()($eCash), 'par l\'associé, qui donne le compte');

		$properties = CashLib::getPropertiesUpdate()($eCash);

		$fw = new \FailWatch();

		$eCash->build($properties, ['associate' => $this->createThirdParty('Associé de caisse du décor '.uniqid())['id'], 'accountNumber' => NULL]);

		$this->assertTrue($fw->ok(), 'l\'associé tient lieu de compte : '.$fw);

		CashLib::update($eCash, $properties);

		$eCash = CashLib::getById($eCash['id']);

		$this->assertTrue(str_starts_with($eCash['accountNumber'], \account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS), 'la ligne passe au compte courant de l\'associé');
		$this->assertFalse($eCash->acceptUpdate(), 'et ne se change plus');

	}

	private function isAssociateChecked(Cash $eCash): bool {

		$h = new CashUi()->getAccountsFields(new \util\FormUi(), $eCash);

		preg_match('/<input[^>]*type="radio"[^>]*value=""[^>]*>/', $h, $match);

		return str_contains($match[0], 'checked');

	}

	private function newCash(): Cash {

		$eCash = new Cash([
			'register' => $this->once('register', fn() => $this->createRegisterOpen(hasAccounts: TRUE)),
			'source' => Cash::PRIVATE,
			'type' => Cash::DEBIT,
			'date' => \Clock::date(),
			'accountNumber' => NULL,
		]);

		CashLib::fill($eCash);

		$this->assertTrue($eCash->requireAssociateAccount(), 'une dépense privée de société demande un compte d\'associé');

		return $eCash;

	}

	private function getInput(array $input): array {

		return $input + [
			'type' => Cash::DEBIT,
			'amountIncludingVat' => 42.00,
			'description' => 'Plein d\'essence payé par l\'associé',
		];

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
