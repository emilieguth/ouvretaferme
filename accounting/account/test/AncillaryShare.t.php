<?php
namespace account;

/**
 * La part d'une charge partagée avec l'activité annexe (bout 10 du chantier multi-activités) : quels comptes la
 * prennent, ce que le formulaire en accepte, et comment elle passe d'un exercice à l'autre.
 *
 * Ce que le fichier tient, règle par règle :
 * - CL-04 : seuls les comptes de `AccountSetting::ANCILLARY_SHARED_CLASSES` et leurs sous-comptes prennent une
 *   part, sauf le 6168 ;
 * - CL-05 : un compte rangé en entier dans une catégorie perd sa part, par le formulaire et sur les autres
 *   exercices ouverts ;
 * - CL-06 : un exercice clos, une porte fermée ou une activité non déclarée ne construisent pas la part ;
 * - la catégorie doit être déclarée sur l'exercice, sauf celle que le compte porte déjà ; la part est requise
 *   avec une catégorie, bornée par le schéma, et tombe sans elle ;
 * - CL-07 : la part passe à l'exercice ouvert après coup, et à ceux déjà ouverts qui suivent (arbitrage du
 *   28/10/2026), jamais à un exercice qui précède ni à un compte rangé en entier.
 *
 * Le décor est la structure F1, dans la bêta de la porte en dev, avec sa case « activité annexe » posée en
 * mémoire par `setUp()` et rendue par `tearDown()`, comme `AncillaryCategoryTest`. Chaque cas range un sous-compte
 * de vente en `COMMERCIAL_SALES`, ce qui déclare la catégorie sur l'exercice et les suivants.
 *
 * Lancement : dev/test package=account file=AncillaryShare
 */
class AncillaryShareTest extends AccountingTest {

	const CLASS_SALES = '70795';
	const CLASS_REPAIR = '61591';

	private array $accountingSaved = [];

	public function setUp(): void {

		parent::setUp();

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);

		$this->accountingSaved = $eConfiguration->extracts(['hasAncillaryActivity']);

		$eConfiguration['hasAncillaryActivity'] = TRUE;

	}

	public function tearDown(): void {

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);

		foreach($this->accountingSaved as $property => $value) {
			$eConfiguration[$property] = $value;
		}

		parent::tearDown();

	}

	/** CL-04 : la liste des charges partagées, sous-comptes compris, sans le 6168. */
	public function testOnlyTheSharedClassesTakeAShare(): void {

		foreach(['60614', '612', '613', '614', '615', '616', '6161', self::CLASS_REPAIR] as $class) {
			$this->assertTrue(new Account(['class' => $class])->isSharedClass(), 'le '.$class.' prend une part');
		}

		foreach(['6168', '61681', '6061', '626', '6064', '7079'] as $class) {
			$this->assertFalse(new Account(['class' => $class])->isSharedClass(), 'le '.$class.' n\'en prend pas');
		}

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->assertTrue($this->getByClass('616', $eFinancialYear)->acceptUpdateSharedIncomeCategory(), 'le 616 du plan livré prend une part, sans sous-compte');
		$this->assertFalse($this->getByClass('626', $eFinancialYear)->acceptUpdateSharedIncomeCategory(), 'le 626 non');

	}

	/** CL-06 : ni sur un exercice clos, ni porte fermée, ni sans activité déclarée, ni par l'API. */
	public function testThePropertyIsBuiltOnlyBehindTheGate(): void {

		$eAccount = $this->getByClass('616', $this->financialYearByYear('2026'));

		$this->assertTrue(in_array('sharedIncomeCategory', AccountLib::getPropertiesUpdate()($eAccount)), 'exercice ouvert, case cochée');
		$this->assertTrue(in_array('sharedPartPercent', AccountLib::getPropertiesUpdate()($eAccount)), 'avec sa part');
		$this->assertFalse(in_array('sharedIncomeCategory', AccountLib::getPropertiesUpdate('api')($eAccount)), 'l\'API ne l\'écrit pas');

		$this->assertFalse($this->getByClass('616', $this->financialYearByYear('2024'))->acceptUpdateSharedIncomeCategory(), 'exercice clos');
		$this->assertFalse(in_array('sharedIncomeCategory', AccountLib::getPropertiesUpdate()($this->getByClass('616', $this->financialYearByYear('2024')))), 'ni dans la liste construite');

		\structure\Structure::getConnected()->conf(Configuration::class)['hasAncillaryActivity'] = FALSE;

		$this->assertFalse($eAccount->acceptUpdateSharedIncomeCategory(), 'activité annexe non déclarée');

		\structure\Structure::getConnected()->conf(Configuration::class)['hasAncillaryActivity'] = TRUE;

		$eStructure = \structure\Structure::getConnected();
		\structure\Structure::setConnected(new \structure\Structure(['id' => PHP_INT_MAX]));

		try {
			$this->assertFalse($eAccount->acceptUpdateSharedIncomeCategory(), 'porte fermée');
		} finally {
			\structure\Structure::setConnected($eStructure);
		}

	}

	/**
	 * Une catégorie déclarée sur l'exercice passe ; une autre est refusée, sauf celle que le compte porte déjà.
	 * La part est requise, bornée, et tombe avec « Non, activité agricole ».
	 */
	public function testTheFormChecksCategoryAndPart(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$this->createAccount(self::CLASS_SALES, $eFinancialYear, Account::COMMERCIAL_SALES);

		$eAccount = $this->getByClass('616', $eFinancialYear);

		$fw = $this->buildShared($eAccount, Account::COMMERCIAL_SERVICES, '30');
		$this->assertTrue($fw->has('Account::sharedIncomeCategory.declared'), 'une catégorie sans compte rangé est refusée, lu : '.json_encode($fw->get()));

		$fw = $this->buildShared($eAccount, 'autre-chose', '30');
		$this->assertTrue($fw->has('Account::sharedIncomeCategory.check'), 'une valeur hors énumération est refusée par le schéma');

		$fw = $this->buildShared($eAccount, Account::COMMERCIAL_SALES, '');
		$this->assertTrue($fw->has('Account::sharedPartPercent.required'), 'une catégorie sans part, lu : '.json_encode($fw->get()));

		foreach(['0', '100.01', '-5'] as $part) {
			$fw = $this->buildShared($eAccount, Account::COMMERCIAL_SALES, $part);
			$this->assertTrue($fw->has('Account::sharedPartPercent.check'), 'une part de '.$part.' est refusée par le schéma, lu : '.json_encode($fw->get()));
		}

		$fw = $this->buildShared($eAccount, Account::COMMERCIAL_SALES, '100');
		$this->assertTrue($fw->ok(), '100 % passe, lu : '.json_encode($fw->get()));

		$fw = $this->buildShared($eAccount, Account::COMMERCIAL_SALES, '33.33');
		$this->assertTrue($fw->ok(), 'une part au centième passe, lu : '.json_encode($fw->get()));
		$this->assertEquals([Account::COMMERCIAL_SALES, 33.33], [$eAccount['sharedIncomeCategory'], $eAccount['sharedPartPercent']], 'et se pose sur le compte');

		AccountLib::update($eAccount, ['sharedIncomeCategory', 'sharedPartPercent']);

		$this->assertEquals([(string)$eAccount['class'] => ['category' => Account::COMMERCIAL_SALES, 'partPercent' => 33.33]], AccountLib::getShared($eFinancialYear), 'la part se lit sur l\'exercice');

		$eAccount = $this->getByClass('616', $eFinancialYear);

		$fw = $this->buildShared($eAccount, '', '45');
		$this->assertTrue($fw->ok(), '« Non » avec une part encore postée passe, lu : '.json_encode($fw->get()));
		$this->assertEquals([NULL, NULL], [$eAccount['sharedIncomeCategory'], $eAccount['sharedPartPercent']], 'et efface les deux');

		// Décor : le compte rangé quitte sa catégorie hors du formulaire, pour laisser la part sans catégorie déclarée
		Account::model()
			->whereClass(self::CLASS_SALES)
			->whereFinancialYear($eFinancialYear)
			->update(['incomeCategory' => NULL]);
		AccountLib::emptyCache($this->eStructure, $eFinancialYear);

		$eAccount = $this->getByClass('616', $eFinancialYear);

		$fw = $this->buildShared($eAccount, Account::COMMERCIAL_SALES, '20');
		$this->assertTrue($fw->ok(), 'la catégorie déjà en place reste acceptée, lu : '.json_encode($fw->get()));

	}

	/**
	 * CL-05 : un sous-compte rangé en entier perd sa part, à la saisie comme en base, même quand le panneau
	 * poste encore la part que le champ masqué garde.
	 */
	public function testARangedAccountKeepsNoShare(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$this->createAccount(self::CLASS_SALES, $eFinancialYear, Account::COMMERCIAL_SALES);

		$eAccount = $this->createAccount(self::CLASS_REPAIR, $eFinancialYear);

		$fw = new \FailWatch();
		$eAccount->build(['incomeCategory', 'sharedIncomeCategory', 'sharedPartPercent'], [
			'ancillary' => '1',
			'incomeCategory' => Account::COMMERCIAL_SALES,
			'sharedIncomeCategory' => Account::COMMERCIAL_SALES,
			'sharedPartPercent' => '30',
		], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), 'le panneau passe, lu : '.json_encode($fw->get()));
		$this->assertEquals([Account::COMMERCIAL_SALES, NULL, NULL], [$eAccount['incomeCategory'], $eAccount['sharedIncomeCategory'], $eAccount['sharedPartPercent']], 'rangé en entier, sans part');

		$eAccount = $this->createAccount(self::CLASS_REPAIR.'1', $eFinancialYear);
		$this->writeShared($eAccount, Account::COMMERCIAL_SALES, '30');

		$this->writeCategory($this->getById($eAccount['id']), Account::COMMERCIAL_SALES, sharedPosted: TRUE);

		$eAccount = $this->getById($eAccount['id']);
		$this->assertEquals([Account::COMMERCIAL_SALES, NULL, NULL], [$eAccount['incomeCategory'], $eAccount['sharedIncomeCategory'], $eAccount['sharedPartPercent']], 'le panneau enregistré efface en base la part du même exercice');
		$this->assertEquals([], AccountLib::getShared($eFinancialYear), 'qui ne se lit plus');

	}

	/**
	 * CL-05 sur deux exercices ouverts : une catégorie recopiée efface la part de l'autre exercice, et son retour
	 * à NULL ne touche pas à une part que l'autre exercice porte. 2025 est rouvert dans la transaction.
	 */
	public function testThePropagatedCategoryClearsTheShareBothWays(): void {

		$this->reopen2025();

		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$this->createAccount(self::CLASS_SALES, $eFinancialYear2025, Account::COMMERCIAL_SALES);
		$eAccount2025 = $this->createAccount(self::CLASS_REPAIR, $eFinancialYear2025);
		$eAccount2026 = $this->getByClass(self::CLASS_REPAIR, $eFinancialYear2026);

		$this->writeShared($eAccount2025, Account::COMMERCIAL_SALES, '40');

		$this->assertEquals(['category' => Account::COMMERCIAL_SALES, 'partPercent' => 40.0], AccountLib::getShared($eFinancialYear2026)[self::CLASS_REPAIR], 'la part de 2025 passe à 2026, ouvert après');

		$this->writeCategory($this->getById($eAccount2026['id']), Account::COMMERCIAL_SALES);

		$eAccount2025 = $this->getById($eAccount2025['id']);
		$this->assertEquals([Account::COMMERCIAL_SALES, NULL, NULL], [$eAccount2025['incomeCategory'], $eAccount2025['sharedIncomeCategory'], $eAccount2025['sharedPartPercent']], 'la catégorie posée sur 2026 range 2025 en entier et efface sa part');

		// Décor : 2025 en désaccord avec 2026, sans catégorie et avec une part, que build() ne laisserait pas naître ;
		// c'est ce désaccord qui montre si le retour à NULL sur 2026 touche à la part de 2025
		Account::model()->update($eAccount2025, ['incomeCategory' => NULL, 'sharedIncomeCategory' => Account::COMMERCIAL_SALES, 'sharedPartPercent' => 25.0]);

		$this->writeCategory($this->getById($eAccount2026['id']), NULL);

		$eAccount2025 = $this->getById($eAccount2025['id']);
		$this->assertEquals([NULL, Account::COMMERCIAL_SALES, 25.0], [$eAccount2025['incomeCategory'], $eAccount2025['sharedIncomeCategory'], $eAccount2025['sharedPartPercent']], 'le retour à NULL laisse la part de 2025');

	}

	/**
	 * CL-07 et arbitrage du 28/10/2026 : une part posée sur 2025 gagne 2026, déjà ouvert, sauf si 2026 range le
	 * compte en entier ; une part posée sur 2026 ne remonte pas à 2025 ; un exercice clos n'est jamais touché.
	 */
	public function testTheShareFollowsOnTheNextOpenYearsOnly(): void {

		$eFinancialYear2024 = $this->financialYearByYear('2024');

		$this->createAccount(self::CLASS_SALES, $eFinancialYear2024, Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_REPAIR, $eFinancialYear2024);
		$this->createAccount(self::CLASS_REPAIR.'1', $eFinancialYear2024);

		$this->reopen2025();

		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$this->writeShared($this->getByClass(self::CLASS_REPAIR, $eFinancialYear2026), Account::COMMERCIAL_SALES, '10');

		$this->assertEquals([], AccountLib::getShared($eFinancialYear2025), 'une part de 2026 ne remonte pas à 2025');

		$this->writeShared($this->getByClass(self::CLASS_REPAIR, $eFinancialYear2025), Account::COMMERCIAL_SALES, '35');

		$this->assertEquals(35.0, AccountLib::getShared($eFinancialYear2026)[self::CLASS_REPAIR]['partPercent'], 'une part de 2025 remplace celle de 2026');
		$this->assertEquals([], AccountLib::getShared($eFinancialYear2024), 'et 2024, clos, ne bouge pas');

		// Décor : le sous-compte rangé en entier sur 2026 seulement, que la propagation de la catégorie ne laisserait
		// pas naître ; c'est cet écart qui montre que la part de 2025 ne gagne pas un compte rangé
		Account::model()
			->whereClass(self::CLASS_REPAIR.'1')
			->whereFinancialYear($eFinancialYear2026)
			->update(['incomeCategory' => Account::COMMERCIAL_SALES]);

		$this->writeShared($this->getByClass(self::CLASS_REPAIR.'1', $eFinancialYear2025), Account::COMMERCIAL_SALES, '50');

		$this->assertTrue(array_key_exists(self::CLASS_REPAIR.'1', AccountLib::getShared($eFinancialYear2025)), 'la part se pose sur 2025');
		$this->assertFalse(array_key_exists(self::CLASS_REPAIR.'1', AccountLib::getShared($eFinancialYear2026)), 'pas sur 2026, où le compte est rangé en entier');

	}

	/**
	 * Arbitrage du 28/10/2026 : la part gagne l'exercice ouvert suivant même quand aucun compte n'y est rangé dans
	 * sa catégorie, comme la catégorie que `propagateIncomeCategory()` recopie : le local ou le matériel y porte les
	 * mêmes charges. 2025 est rouvert dans la transaction.
	 */
	public function testTheShareFollowsWithoutTheCategoryDeclared(): void {

		$this->reopen2025();

		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$this->createAccount(self::CLASS_SALES, $eFinancialYear2025, Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_REPAIR, $eFinancialYear2025);

		// Décor : la catégorie rangée sur 2025 seulement, que la recopie à la création ne laisserait pas naître ;
		// c'est cet écart qui montre que la propagation de la part ne lit pas les catégories de 2026
		Account::model()
			->whereClass(self::CLASS_SALES)
			->whereFinancialYear($eFinancialYear2026)
			->update(['incomeCategory' => NULL]);

		AccountLib::emptyCache($this->eStructure, $eFinancialYear2026);

		$this->assertFalse(array_key_exists(Account::COMMERCIAL_SALES, AccountLib::getAncillaryCategories($eFinancialYear2026, NULL)), 'aucun compte de 2026 n\'est rangé dans la catégorie');

		$this->writeShared($this->getByClass(self::CLASS_REPAIR, $eFinancialYear2025), Account::COMMERCIAL_SALES, '20');

		$this->assertEquals(['category' => Account::COMMERCIAL_SALES, 'partPercent' => 20.0], AccountLib::getShared($eFinancialYear2026)[self::CLASS_REPAIR], 'la part de 2025 gagne quand même 2026');

	}

	/** CL-07 : l'exercice ouvert après coup reprend la part, par `duplicateForFinancialYear()`. */
	public function testTheShareFollowsOnTheNextFinancialYear(): void {

		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();

		$this->createAccount(self::CLASS_SALES, $eFinancialYearLast, Account::COMMERCIAL_SALES);
		$this->writeShared($this->getByClass('616', $eFinancialYearLast), Account::COMMERCIAL_SALES, '12.5');

		$startDate = date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' + 1 DAY'));

		$eFinancialYearNext = new \financialYear\FinancialYear(
			[
				'startDate' => $startDate,
				'endDate' => date('Y-m-d', strtotime($startDate.' + 1 YEAR - 1 DAY')),
				'status' => \financialYear\FinancialYear::OPEN,
			]
			+ $eFinancialYearLast->extracts(['accountingType', 'accountingMode', 'taxSystem', 'plan', 'legalCategory'])
			+ ['createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()]
		);

		// Hors Lib et hors build() : FinancialYearLib::create() écrirait au journal de sécurité et sèmerait les trames, que le plan comptable ne lit pas. build() refuserait un chevauchement, un début hors du 1er du mois, une fin hors d'une fin de mois et une durée hors de 1 à 24 mois : l'exercice commence le lendemain du dernier et dure un an, et son régime est recopié d'un exercice qui a déjà passé build(). La recopie du plan, elle, passe par le Lib.
		\financialYear\FinancialYear::model()->insert($eFinancialYearNext);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		AccountLib::duplicateForFinancialYear($eFinancialYearNext);

		$this->assertEquals(['616' => ['category' => Account::COMMERCIAL_SALES, 'partPercent' => 12.5]], AccountLib::getShared($eFinancialYearNext), 'la part passe à l\'exercice suivant');

	}

	/** Rouvre 2025 dans la transaction : un exercice clos se rouvre par un geste que le test n'éprouve pas. */
	private function reopen2025(): void {

		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2025'), ['status' => \financialYear\FinancialYear::OPEN]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Un sous-compte créé par la structure, recopié par `AccountLib::create()` sur les exercices qui suivent. Sans
	 * build() : la catégorie d'un compte se pose au formulaire du plan, que `AncillaryCategoryTest` éprouve.
	 */
	private function createAccount(string $class, \financialYear\FinancialYear $eFinancialYear, ?string $incomeCategory = NULL): Account {

		$eAccount = new Account([
			'financialYear' => $eFinancialYear,
			'class' => $class,
			'description' => 'Compte de test '.$class,
			'visible' => TRUE,
			'status' => Account::ACTIVE,
			'incomeCategory' => $incomeCategory,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		AccountLib::create($eAccount);

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYearCached) {
			AccountLib::emptyCache($this->eStructure, $eFinancialYearCached);
		}

		return $this->getById($eAccount['id']);

	}

	/** Le compte tel que les routes le chargent : avec le compte de ses écritures sur un exercice clos. */
	private function getByClass(string $class, \financialYear\FinancialYear $eFinancialYear): Account {

		$eAccount = Account::model()
			->select(Account::getSelection())
			->whereClass($class)
			->whereFinancialYear($eFinancialYear)
			->get();

		AccountLib::fillOperationClosed(new \Collection([$eAccount]));

		return $eAccount;

	}

	private function getById(int $id): Account {

		$eAccount = AccountLib::getById($id);
		AccountLib::fillOperationClosed(new \Collection([$eAccount]));

		return $eAccount;

	}

	/** Le POST du panneau de modification, pour les deux champs de la part. */
	private function buildShared(Account $eAccount, string $sharedIncomeCategory, string $sharedPartPercent): \FailWatch {

		$fw = new \FailWatch();

		$eAccount->build(['sharedIncomeCategory', 'sharedPartPercent'], [
			'sharedIncomeCategory' => $sharedIncomeCategory,
			'sharedPartPercent' => $sharedPartPercent,
		], new \PropertyList('update'));

		return $fw;

	}

	/** Le panneau enregistré : build() des deux champs, puis `AccountLib::update()`. */
	private function writeShared(Account $eAccount, string $sharedIncomeCategory, string $sharedPartPercent): void {

		$fw = $this->buildShared($eAccount, $sharedIncomeCategory, $sharedPartPercent);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('part du décor refusée : '.json_encode($fw->get())));

		AccountLib::update($eAccount, ['sharedIncomeCategory', 'sharedPartPercent']);

	}

	/**
	 * Le panneau enregistré sur la question « activité annexe » : build() de la catégorie et de la part, puis
	 * `AccountLib::update()`. Avec $sharedPosted, le panneau poste aussi la part que le champ masqué garde.
	 */
	private function writeCategory(Account $eAccount, ?string $incomeCategory, bool $sharedPosted = FALSE): void {

		$fw = new \FailWatch();

		$properties = new \PropertyList('update');
		$eAccount->build(['incomeCategory', 'sharedIncomeCategory', 'sharedPartPercent'], [
			'ancillary' => ($incomeCategory === NULL) ? '0' : '1',
			'incomeCategory' => $incomeCategory ?? '',
			'sharedIncomeCategory' => $sharedPosted ? $incomeCategory : '',
			'sharedPartPercent' => $sharedPosted ? '30' : '',
		], $properties);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('catégorie du décor refusée : '.json_encode($fw->get())));

		AccountLib::update($eAccount, $properties->getBuilt());

	}

}
?>
