<?php
namespace account;

/**
 * La catégorie de revenu d'un compte de l'activité annexe, et la déclaration de cette activité par la
 * structure (bout 1 du chantier multi-activités).
 *
 * Ce que le fichier tient, règle par règle :
 * - B1-R3 : seul un sous-compte créé par la structure, en classe 6 ou 7, porte une catégorie ;
 * - B1-R6 : un compte qui a des écritures sur un exercice clos garde son activité ;
 * - CL04 : un sous-compte de 744, 745 ou 757 ne passe en activité annexe que sous ce compte, faute de quoi la
 *   ligne des cessions de TVA ou l'assiette de l'ADAR perdrait des montants ;
 * - « oui » sans catégorie est refusé, « non » efface une catégorie que le navigateur poste encore ;
 * - la catégorie se recopie sur les lignes du même numéro des autres exercices ouverts, jamais des exercices clos ;
 * - B1-CL-08 : la case de la structure ne se décoche plus tant qu'un compte est rangé en activité annexe ;
 * - la date de la lettre aux impôts : porte ouverte, activité cochée, date encore vide ;
 * - remarque 6 de l'architecte : une modification rapide de la catégorie ne change aucune autre colonne.
 *
 * Le décor est la structure F1, qui est dans la bêta de la porte en dev (`AccountSetting::ANCILLARY_STRUCTURE_BETA`).
 * Sa case « activité annexe » est posée en mémoire par `setUp()`, et rendue par `tearDown()` : le rollback défait la
 * base, pas l'élément `Accounting` que `ConfigurationLib::getByStructure()` mémoïse par structure.
 *
 * Lancement : dev/test package=account file=AncillaryCategory
 */
class AncillaryCategoryTest extends AccountingTest {

	private array $accountingSaved = [];

	public function setUp(): void {

		parent::setUp();

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);

		$this->accountingSaved = $eConfiguration->extracts(['hasAncillaryActivity', 'ancillaryTaxOfficeInformedAt']);

		$eConfiguration['hasAncillaryActivity'] = TRUE;
		$eConfiguration['ancillaryTaxOfficeInformedAt'] = NULL;

	}

	public function tearDown(): void {

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);

		foreach($this->accountingSaved as $property => $value) {
			$eConfiguration[$property] = $value;
		}

		parent::tearDown();

	}

	public function testThePortIsOpenForTheFixture(): void {

		$this->assertTrue(Account::isAncillaryOpen(), 'F1 est dans la bêta de la porte en dev : sans elle, le reste du fichier ne mesure rien');
		$this->assertTrue(Account::isAncillaryWritable(), 'et sa case est cochée par setUp()');

	}

	/** B1-R3 : un compte du plan livré reste dans l'activité agricole, même en classe 7. */
	public function testAPlanAccountStaysAgricultural(): void {

		$eAccount = $this->getByClass('707', $this->financialYearByYear('2026'));

		$this->assertFalse($eAccount['custom'], 'le 707 est un compte du plan livré');
		$this->assertFalse($eAccount->acceptUpdateIncomeCategory(), 'il ne prend pas de catégorie');

		$eAccountCustom = $this->createAccount('7079');

		$this->assertTrue($eAccountCustom->acceptUpdateIncomeCategory(), 'alors qu\'un sous-compte créé par la structure la prend');

	}

	/** B1-R3 : une catégorie hors des classes 6 et 7 est refusée à l'écran comme au POST. */
	public function testOnlyIncomeClassesTakeACategory(): void {

		$eAccount = $this->createAccount('4019');

		$this->assertFalse($eAccount->acceptUpdateIncomeCategory(), 'un compte de tiers n\'a pas de catégorie à l\'écran');

		$fw = $this->buildCreate('4018', ['ancillary' => '1', 'incomeCategory' => Account::COMMERCIAL_SALES]);

		$this->assertTrue($fw->has('Account::incomeCategory.incomeClass'), 'et le POST qui en poste une est refusé, lu : '.json_encode($fw->get()));

		$fw = $this->buildCreate('6069', ['ancillary' => '1', 'incomeCategory' => Account::COMMERCIAL_SERVICES]);

		$this->assertTrue($fw->ok(), 'une charge de l\'activité annexe passe, lu : '.json_encode($fw->get()));

	}

	/** « Oui » sans catégorie est refusé ; « non » efface la catégorie que le navigateur poste encore. */
	public function testYesRequiresACategoryAndNoClearsIt(): void {

		$fw = $this->buildCreate('7078', ['ancillary' => '1']);

		$this->assertTrue($fw->has('Account::incomeCategory.required'), '« oui » sans catégorie, lu : '.json_encode($fw->get()));

		$eAccount = new Account();
		$fw = $this->buildCreate('7078', ['ancillary' => '0', 'incomeCategory' => Account::COMMERCIAL_SALES], $eAccount);

		$this->assertTrue($fw->ok(), '« non » avec un radio encore coché passe, lu : '.json_encode($fw->get()));
		$this->assertEquals(NULL, $eAccount['incomeCategory'], 'et ne garde pas la catégorie');

		$fw = $this->buildCreate('7078', ['ancillary' => '1', 'incomeCategory' => 'autre-chose']);

		$this->assertTrue($fw->has('Account::incomeCategory.check'), 'une valeur hors énumération est refusée par le schéma');

	}

	/**
	 * CL04 : un sous-compte de 744 sous le 744 passe, un 7441 dont le parent n'est plus que le 74 ne passe pas.
	 *
	 * Le 744 est retiré du plan de l'exercice dans la transaction : c'est le seul moyen de faire du 74 le parent
	 * le plus long, et c'est le cas d'un plan général qui ne porte pas le 744.
	 */
	public function testForbiddenPrefixesStayUnderTheirAccount(): void {

		$fw = $this->buildCreate('7441', ['ancillary' => '1', 'incomeCategory' => Account::NON_COMMERCIAL]);
		$this->assertTrue($fw->ok(), 'un 7441 sous le 744 passe, lu : '.json_encode($fw->get()));

		$fw = $this->buildCreate('7571', ['ancillary' => '1', 'incomeCategory' => Account::COMMERCIAL_SALES]);
		$this->assertTrue($fw->ok(), 'un 7571 sous le 757 passe, lu : '.json_encode($fw->get()));

		// Décor : on retire une ligne du plan livré, ce qu'aucun écran ne permet et que build() n'a donc pas à voir
		Account::model()
			->whereClass('744')
			->whereFinancialYear($this->financialYearByYear('2026'))
			->delete();

		$fw = $this->buildCreate('7441', ['ancillary' => '1', 'incomeCategory' => Account::NON_COMMERCIAL]);
		$this->assertTrue($fw->has('Account::incomeCategory.prefixCrossing'), 'un 7441 sous le 74 est refusé, lu : '.json_encode($fw->get()));

		$fw = $this->buildCreate('7441', ['ancillary' => '0']);
		$this->assertTrue($fw->ok(), 'mais reste créable dans l\'activité agricole, lu : '.json_encode($fw->get()));

	}

	/** B1-R6 : une écriture sur un exercice clos ferme la catégorie, à l'écran. */
	public function testAnAccountUsedOnAClosedYearKeepsItsActivity(): void {

		$eAccount = $this->createAccount('7077', $this->financialYearByYear('2025'));
		$eAccount2026 = $this->getByClass('7077', $this->financialYearByYear('2026'));

		$this->assertTrue($eAccount2026->acceptUpdateIncomeCategory(), 'rien n\'emploie encore le 7077');

		$this->createOperationClosed('7077', $this->financialYearByYear('2025'), '2025-06-01');

		$eAccount2026 = $this->getByClass('7077', $this->financialYearByYear('2026'));

		$this->assertFalse($eAccount2026->acceptUpdateIncomeCategory(), 'une écriture de 2025, exercice clos, ferme la catégorie en 2026');
		$this->assertFalse($this->getByClass('7077', $this->financialYearByYear('2025'))->acceptUpdateIncomeCategory(), 'et sur 2025 lui-même, clos');

	}

	/**
	 * La catégorie se recopie sur les lignes du même numéro des autres exercices ouverts, et pas au-delà : ni sur un
	 * exercice clos, ni sur un autre numéro. 2025 est rouvert dans la transaction pour avoir un second exercice ouvert
	 * que le test a posé lui-même.
	 */
	public function testTheCategoryFollowsOnOpenYearsOnly(): void {

		$this->createAccount('7076', $this->financialYearByYear('2024'));
		$this->createAccount('7075', $this->financialYearByYear('2024'));

		// Décor : un exercice clos se rouvre par un geste que le test n'éprouve pas
		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2025'), ['status' => \financialYear\FinancialYear::OPEN]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eAccount = $this->getByClass('7076', $this->financialYearByYear('2026'));

		$this->updateQuick($eAccount, Account::COMMERCIAL_FURNISHED);

		$cAccount = Account::model()
			->select(['financialYear', 'class', 'incomeCategory'])
			->whereClass('IN', ['7075', '7076'])
			->getCollection();

		$categories = [];

		foreach($cAccount as $eAccountRead) {
			$categories[$eAccountRead['class'].'-'.$eAccountRead['financialYear']['id']] = $eAccountRead['incomeCategory'];
		}

		$fy2024 = $this->financialYearByYear('2024')['id'];
		$fy2025 = $this->financialYearByYear('2025')['id'];
		$fy2026 = $this->financialYearByYear('2026')['id'];

		$this->assertEquals(Account::COMMERCIAL_FURNISHED, $categories['7076-'.$fy2026], 'la ligne modifiée');
		$this->assertEquals(Account::COMMERCIAL_FURNISHED, $categories['7076-'.$fy2025], 'recopiée sur 2025, ouvert');
		$this->assertEquals(NULL, $categories['7076-'.$fy2024], 'jamais sur 2024, clos');

		foreach($categories as $key => $category) {
			if(str_starts_with($key, '7075-')) {
				$this->assertEquals(NULL, $category, 'un autre numéro ne bouge pas ('.$key.')');
			}
		}

	}

	/**
	 * Le journal affecté à plusieurs comptes (`doUpdateJournalCollection`) charge les comptes sans préchargement :
	 * `AccountLib::update()` pose lui-même le compte des écritures sur un exercice clos, le verrou de la catégorie
	 * joue, et une catégorie qui ne change pas ne se recopie pas sur les autres exercices ouverts.
	 */
	public function testAJournalOnSeveralAccountsKeepsTheirActivity(): void {

		$this->createAccount('7073', $this->financialYearByYear('2024'));
		$this->createOperationClosed('7073', $this->financialYearByYear('2024'), '2024-06-01');

		$this->createAccount('7072', $this->financialYearByYear('2025'));

		// Décor : un exercice clos se rouvre par un geste que le test n'éprouve pas
		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2025'), ['status' => \financialYear\FinancialYear::OPEN]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eAccount2025 = $this->getByClass('7072', $this->financialYearByYear('2025'));

		// Décor : deux exercices ouverts en désaccord, que `build()` ne laisserait pas naître ; c'est ce désaccord qui
		// montre si la catégorie, inchangée sur 2026, s'est recopiée sur 2025
		Account::model()->update($eAccount2025, ['incomeCategory' => Account::COMMERCIAL_SERVICES]);

		$accountIds = [
			$this->getByClass('7073', $this->financialYearByYear('2026'))['id'],
			$this->getByClass('7072', $this->financialYearByYear('2026'))['id'],
		];

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		$cAccount = AccountLib::getByIds($accountIds);

		$fw = new \FailWatch();

		foreach($cAccount as $eAccount) {
			$eAccount->build(['journalCode'], ['journalCode' => $eJournalCode['id']], new \PropertyList('update'));
		}

		$fw->validate();

		foreach($cAccount as $eAccount) {
			AccountLib::update($eAccount, ['journalCode']);
		}

		foreach($accountIds as $accountId) {
			$this->assertEquals($eJournalCode['id'], AccountLib::getById($accountId)['journalCode']['id'], 'le journal est affecté ('.$accountId.')');
		}

		$this->assertFalse($this->getByClass('7073', $this->financialYearByYear('2026'))->acceptUpdateIncomeCategory(), 'le 7073 reste verrouillé par son écriture de 2024');
		$this->assertEquals(Account::COMMERCIAL_SERVICES, AccountLib::getById($eAccount2025['id'])['incomeCategory'], 'la catégorie inchangée ne se recopie pas sur 2025');

	}

	/** Remarque 6 : la modification rapide ne réécrit que la catégorie. */
	/**
	 * La préparation de la page du plan comptable (`page/index.p.php`) : le compte d'écritures sur un exercice clos
	 * se pose sur les éléments de la collection que l'interface parcourt, et non sur des copies. La page a rendu une
	 * erreur 500 le jour où ce compte a été posé sur le résultat d'un `find()`, qui clone par défaut.
	 */
	public function testThePlanListCarriesTheClosedCountOnItsOwnAccounts(): void {

		$this->createAccount('7077', $this->financialYearByYear('2025'));
		$this->createOperationClosed('7077', $this->financialYearByYear('2025'), '2025-06-01');
		$this->createAccount('7078');

		$cAccount = AccountLib::getForList(search: new \Search(['financialYear' => $this->financialYearByYear('2026')]));

		AccountLib::fillOperationClosed($cAccount);

		$cAccountIncome = $cAccount->find(fn($eAccount) => $eAccount['custom'] and $eAccount->isIncomeClass());

		$this->assertTrue($cAccountIncome->count() >= 2, 'le 7077 et le 7078 de 2026 sont dans la liste');

		foreach($cAccountIncome as $eAccount) {
			$this->assertTrue($cAccount[$eAccount['id']]->offsetExists('nOperationClosed'), 'le compte '.$eAccount['class'].' de la liste porte son compte d\'écritures closes');
		}

		$eAccount7077 = $cAccount->find(fn($eAccount) => $eAccount['class'] === '7077')->first();
		$eAccount7078 = $cAccount->find(fn($eAccount) => $eAccount['class'] === '7078')->first();

		$this->assertFalse($eAccount7077->acceptUpdateIncomeCategory(), 'l\'écriture de 2025 ferme la catégorie du 7077 sur la liste de 2026');
		$this->assertTrue($eAccount7078->acceptUpdateIncomeCategory(), 'le 7078 reste ouvert');

	}

	public function testAQuickUpdateChangesNothingElse(): void {

		$eAccount = $this->createAccount('7074');

		$before = Account::model()
			->select(Account::model()->getProperties())
			->whereId($eAccount['id'])
			->get()
			->getArrayCopy();

		$this->updateQuick(AccountLib::getById($eAccount['id']), Account::COMMERCIAL_SALES);

		$after = Account::model()
			->select(Account::model()->getProperties())
			->whereId($eAccount['id'])
			->get()
			->getArrayCopy();

		$this->assertEquals(Account::COMMERCIAL_SALES, $after['incomeCategory'], 'la catégorie est posée');

		unset($before['incomeCategory'], $after['incomeCategory']);

		$this->assertEquals(json_encode($before), json_encode($after), 'et aucune autre colonne ne change');

		$this->updateQuick(AccountLib::getById($eAccount['id']), NULL);

		$this->assertEquals(NULL, AccountLib::getById($eAccount['id'])['incomeCategory'], 'le placeholder « Non » remet le compte dans l\'activité agricole');

	}

	/** B1-CL-08 : la case ne se décoche plus tant qu'un compte est rangé en activité annexe. */
	public function testTheStructureCannotUncheckWhileAnAccountIsAncillary(): void {

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);

		$this->assertTrue($eConfiguration->acceptUpdateAncillaryActivity(), 'aucun compte rangé : la case se décoche');

		$this->updateQuick($this->createAccount('7073'), Account::COMMERCIAL_SALES);

		$this->assertFalse($eConfiguration->acceptUpdateAncillaryActivity(), 'un compte rangé : elle ne se décoche plus');

		$eConfiguration['hasAncillaryActivity'] = FALSE;

		$this->assertTrue($eConfiguration->acceptUpdateAncillaryActivity(), 'décochée, elle se recoche toujours');

	}

	/** La date de la lettre aux impôts : porte ouverte, activité cochée, date encore vide, et la date du jour. */
	public function testTheTaxOfficeDate(): void {

		$this->setClock('2026-10-05 10:00:00');

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);

		$this->assertTrue($eConfiguration->acceptInformTaxOffice(), 'activité cochée, date vide');

		ConfigurationLib::informTaxOffice($eConfiguration);

		$this->assertEquals('2026-10-05', $eConfiguration['ancillaryTaxOfficeInformedAt'], 'la date du jour est posée');
		$this->assertFalse($eConfiguration->acceptInformTaxOffice(), 'et ne se pose pas deux fois');

		$eConfiguration['ancillaryTaxOfficeInformedAt'] = NULL;
		$eConfiguration['hasAncillaryActivity'] = FALSE;

		$this->assertFalse($eConfiguration->acceptInformTaxOffice(), 'sans activité annexe, pas de lettre');

		$eConfiguration['hasAncillaryActivity'] = TRUE;

		$this->withPortClosed(function() use($eConfiguration) {
			$this->assertFalse($eConfiguration->acceptInformTaxOffice(), 'porte fermée, pas de lettre');
			$this->assertFalse($eConfiguration->acceptUpdateAncillaryActivity(), 'ni de case');
		});

	}

	/**
	 * Porte de push, P9 (bascule arbitrée le 06/10/2026) : « Je ne l'ai pas encore fait » remet la date
	 * à NULL, et ne s'offre que quand une date est posée.
	 */
	public function testTheTaxOfficeDateCanBeReset(): void {

		$this->setClock('2026-10-05 10:00:00');

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);

		$this->assertFalse($eConfiguration->acceptResetTaxOffice(), 'date vide, rien à remettre');

		ConfigurationLib::informTaxOffice($eConfiguration);

		$this->assertTrue($eConfiguration->acceptResetTaxOffice(), 'date posée, la bascule s\'offre');

		ConfigurationLib::resetTaxOffice($eConfiguration);

		$this->assertEquals(NULL, $eConfiguration['ancillaryTaxOfficeInformedAt'], 'la date est remise à NULL sur l\'élément');
		$this->assertEquals(NULL, Configuration::model()->whereId($eConfiguration['id'])->getValue('ancillaryTaxOfficeInformedAt'), 'et en base');
		$this->assertTrue($eConfiguration->acceptInformTaxOffice(), 'la lettre se déclare de nouveau');
		$this->assertFalse($eConfiguration->acceptResetTaxOffice(), 'et la bascule ne s\'offre plus');

		$eConfiguration['ancillaryTaxOfficeInformedAt'] = '2026-10-05';
		$eConfiguration['hasAncillaryActivity'] = FALSE;

		$this->assertFalse($eConfiguration->acceptResetTaxOffice(), 'sans activité annexe, pas de bascule');

		$eConfiguration['hasAncillaryActivity'] = TRUE;

		$this->withPortClosed(function() use($eConfiguration) {
			$this->assertFalse($eConfiguration->acceptResetTaxOffice(), 'porte fermée, pas de bascule');
		});

	}

	/**
	 * Porte de push, P2 (arbitré le 06/10/2026) : la section du service des impôts ne paraît que sur un
	 * exercice au plan agricole, soumis à la TVA, au régime simplifié agricole ou dont le régime n'est pas confirmé
	 * (CGI, art. 298 bis, III bis). Le régime et la TVA sont posés en mémoire sur l'exercice mémoïsé par
	 * `getOpenFinancialYears()`, que `fillTaxOffice()` relit.
	 */
	public function testTheTaxOfficeSectionFollowsTheVatSystem(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		if($this->assertTrue($eFinancialYear->notEmpty() and $eFinancialYear->isAgriculturalPlan(), 'F1 a un exercice ouvert au plan agricole') === FALSE) {
			return;
		}

		$vatSystemSaved = $eFinancialYear['vatSystem'];
		$hasVatSaved = \structure\Structure::getConnected()->conf()['hasVat'];

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);

		try {

			\structure\Structure::getConnected()->conf()['hasVat'] = TRUE;

			foreach([
				[\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, TRUE],
				[NULL, TRUE],
				[\financialYear\FinancialYear::REEL_NORMAL, FALSE],
				[\financialYear\FinancialYear::REEL_SIMPLIFIE, FALSE],
			] as [$vatSystem, $expected]) {

				$eFinancialYear['vatSystem'] = $vatSystem;
				ConfigurationLib::fillTaxOffice($eConfiguration, \structure\Structure::getConnected());

				$this->assertEquals($expected, $eConfiguration['isTaxOfficeConcerned'], 'régime '.($vatSystem ?? 'NULL'));

			}

			$eFinancialYear['vatSystem'] = \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE;
			\structure\Structure::getConnected()->conf()['hasVat'] = FALSE;

			ConfigurationLib::fillTaxOffice($eConfiguration, \structure\Structure::getConnected());

			$this->assertFalse($eConfiguration['isTaxOfficeConcerned'], 'sans TVA, pas de lettre');

		} finally {
			$eFinancialYear['vatSystem'] = $vatSystemSaved;
			\structure\Structure::getConnected()->conf()['hasVat'] = $hasVatSaved;
		}

	}

	/**
	 * Porte de push, P10 (verif-concurrents R-3) : un exercice ouvert après celui où un sous-compte est dans
	 * l'activité annexe reprend sa catégorie, par `AccountLib::duplicateForFinancialYear()` qui recopie
	 * `Account::getSelection()`. Les bouts 2, 4 et 6 lisent la catégorie sur l'exercice courant.
	 */
	public function testTheCategoryFollowsOnTheNextFinancialYear(): void {

		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();

		$eAccount = $this->createAccount('7074', $eFinancialYearLast);
		$this->updateQuick($eAccount, Account::COMMERCIAL_SERVICES);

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

		$incomeCategory = Account::model()
			->whereClass('7074')
			->whereFinancialYear($eFinancialYearNext)
			->getValue('incomeCategory');

		$this->assertEquals(Account::COMMERCIAL_SERVICES, $incomeCategory, 'la catégorie passe à l\'exercice suivant');

	}

	/** Uncheck : la date s'efface avec l'activité. */
	public function testUncheckingClearsTheDate(): void {

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);
		$eConfiguration['ancillaryTaxOfficeInformedAt'] = '2026-09-01';
		$eConfiguration['hasAncillaryActivity'] = FALSE;

		ConfigurationLib::update($eConfiguration, ['hasAncillaryActivity']);

		$this->assertEquals(NULL, $eConfiguration['ancillaryTaxOfficeInformedAt'], 'la date suit la case');

	}

	/**
	 * B1-CL-07 : la catégorie n'entre dans les propriétés construites, donc dans l'API, que porte ouverte et case
	 * cochée.
	 */
	public function testThePropertyIsBuiltOnlyBehindTheGate(): void {

		$eAccount = $this->createAccount('7072');

		$this->assertTrue(in_array('incomeCategory', AccountLib::getPropertiesCreate()(new Account())), 'création, case cochée');
		$this->assertTrue(in_array('incomeCategory', AccountLib::getPropertiesUpdate()($eAccount)), 'modification, case cochée');
		$this->assertFalse(in_array('incomeCategory', AccountLib::getPropertiesCreate('api')(new Account())), 'création par l\'API, case cochée : un client qui ignore la catégorie n\'est pas refusé');

		\structure\Structure::getConnected()->conf(Configuration::class)['hasAncillaryActivity'] = FALSE;

		$this->assertFalse(in_array('incomeCategory', AccountLib::getPropertiesCreate()(new Account())), 'création, case décochée');
		$this->assertFalse(in_array('incomeCategory', AccountLib::getPropertiesUpdate()($eAccount)), 'modification, case décochée');

		\structure\Structure::getConnected()->conf(Configuration::class)['hasAncillaryActivity'] = TRUE;

		$this->withPortClosed(function() use($eAccount) {
			$this->assertFalse(in_array('incomeCategory', AccountLib::getPropertiesCreate()(new Account())), 'création, porte fermée');
			$this->assertFalse(in_array('incomeCategory', AccountLib::getPropertiesUpdate()($eAccount)), 'modification, porte fermée');
		});

	}

	/**
	 * La porte ne lit que l'id de la structure connectée : un id hors de la bêta la ferme le temps du scénario, sans
	 * toucher aux constantes. La base reste celle de F1, déjà connectée.
	 */
	private function withPortClosed(\Closure $scenario): void {

		$eStructure = \structure\Structure::getConnected();

		\structure\Structure::setConnected(new \structure\Structure(['id' => PHP_INT_MAX]));

		try {
			$scenario();
		} finally {
			\structure\Structure::setConnected($eStructure);
		}

	}

	/** Un sous-compte créé par la structure, recopié par `AccountLib::create()` sur les exercices qui suivent. */
	private function createAccount(string $class, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): Account {

		$eFinancialYear = $eFinancialYear->notEmpty() ? $eFinancialYear : $this->financialYearByYear('2026');

		$eAccount = new Account([
			'financialYear' => $eFinancialYear,
			'class' => $class,
			'description' => 'Compte de test '.$class,
			'visible' => TRUE,
			'status' => Account::ACTIVE,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		AccountLib::create($eAccount);

		$eAccount = AccountLib::getById($eAccount['id']);
		AccountLib::fillOperationClosed(new \Collection([$eAccount]));

		return $eAccount;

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

	/** Le POST du panneau de création, sur l'exercice 2026. */
	private function buildCreate(string $class, array $input, Account $eAccount = new Account()): \FailWatch {

		$fw = new \FailWatch();

		$eAccount->build(AccountLib::getPropertiesCreate()($eAccount), $input + [
			'financialYear' => $this->financialYearByYear('2026')['id'],
			'class' => $class,
			'description' => 'Compte de test '.$class,
		], new \PropertyList('create'));

		return $fw;

	}

	/**
	 * Rejoue `doQuick` sur la catégorie : le compte des écritures sur un exercice clos que pose son `applyElement()`,
	 * build() de la seule propriété postée, puis `AccountLib::update()`.
	 */
	private function updateQuick(Account $eAccount, ?string $incomeCategory): void {

		AccountLib::fillOperationClosed(new \Collection([$eAccount]));

		$fw = new \FailWatch();

		$properties = new \PropertyList('update');
		$eAccount->build(['incomeCategory'], ['incomeCategory' => $incomeCategory ?? ''], $properties);

		$fw->validate();

		AccountLib::update($eAccount, $properties->getBuilt());

	}

	/**
	 * Une écriture sur un exercice clos. Insérée sans `build()`, qui refuse un exercice clos : c'est précisément
	 * l'état d'un compte employé avant la clôture, que le test veut retrouver.
	 */
	private function createOperationClosed(string $accountNumber, \financialYear\FinancialYear $eFinancialYear, string $date): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'date' => $date,
			'accountNumber' => $accountNumber,
			'accountLabel' => AccountLabelLib::pad($accountNumber),
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Écriture de test',
			'type' => \journal\Operation::CREDIT,
			'amount' => 10.0,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

}
?>
