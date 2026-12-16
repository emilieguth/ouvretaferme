<?php
namespace account;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Les routes du plan comptable (`account/index`), exécutées pour de vrai (\Page::execute), sur un sous-compte
 * de produit verrouillé par une écriture d'un exercice clos.
 *
 * Pourquoi un test de page : `Account::isUsedOnClosedFinancialYear()` exige `nOperationClosed`, que
 * `AccountLib::fillOperationClosed()` pose. Le panneau de modification a rendu une 500 parce que
 * `ModulePage::update()` (`framework/core/Module.php:5589`) calcule `getPropertiesUpdate()` après `applyElement`
 * mais avant l'action de la page, où le remplissage avait été posé. Un test du Lib ne voit pas cet ordre : seule
 * l'exécution de la route le voit.
 *
 * Chaque cas rend la classe de l'action levée. Une exception qui n'est pas une action (une `ElementException`
 * sur la propriété absente) est rattrapée et rendue par sa classe, pour faire échouer l'assertion au lieu
 * d'interrompre le fichier sans compter d'échec.
 *
 * Le décor : F1, dans la bêta de la porte en dev, avec sa case « activité annexe » posée en mémoire par
 * `setUp()` et rendue par `tearDown()`, comme dans `AncillaryCategory.t.php`. Le 7076 est créé sur 2025, exercice
 * clos, recopié sur 2026, et porte une écriture de 2025.
 *
 * Lancement : dev/test package=account file=AncillaryRoute
 */
class AncillaryRouteTest extends AccountingTest {

	use \structure\StructureConnectionFixture;

	private array $accountingSaved = [];

	public function setUp(): void {

		parent::setUp();

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);

		$this->accountingSaved = $eConfiguration->extracts(['hasAncillaryActivity', 'ancillaryTaxOfficeInformedAt']);

		$eConfiguration['hasAncillaryActivity'] = TRUE;
		$eConfiguration['ancillaryTaxOfficeInformedAt'] = NULL;

	}

	public function tearDown(): void {

		$this->setAncillaryActivity($this->accountingSaved['hasAncillaryActivity']);
		\structure\Structure::getConnected()->conf(Configuration::class)['ancillaryTaxOfficeInformedAt'] = $this->accountingSaved['ancillaryTaxOfficeInformedAt'];

		parent::tearDown();

	}

	public function testTheFixtureLocksTheCategory(): void {

		$this->assertTrue(Account::isAncillaryWritable(), 'la porte est ouverte en écriture : sans elle, le verrou ne se lit jamais');

		$eAccount = $this->createLockedAccount();

		AccountLib::fillOperationClosed(new \Collection([$eAccount]));

		$this->assertTrue($eAccount->isUsedOnClosedFinancialYear(), 'l\'écriture de 2025 verrouille le 7076 de 2026');
		$this->assertFalse($eAccount->acceptUpdateIncomeCategory(), 'sa catégorie ne se modifie plus');

	}

	public function testTheUpdatePanelOpens(): void {

		$eAccount = $this->createLockedAccount();

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'account/:update', ['id' => $eAccount['id']]), 'le panneau de modification s\'ouvre');

	}

	public function testTheUpdatePanelOpensBehindAClosedGate(): void {

		$eAccount = $this->createLockedAccount();

		$this->setAncillaryActivity(FALSE);

		$this->assertFalse(Account::isAncillaryWritable(), 'la case de la structure est décochée');
		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'account/:update', ['id' => $eAccount['id']]), 'le panneau s\'ouvre aussi porte fermée');

		AccountLib::fillOperationClosed(new \Collection([$eAccount]));

		$this->assertFalse($eAccount->offsetExists('nOperationClosed'), 'porte fermée, le remplissage ne compte rien');

	}

	public function testTheUpdateIsSaved(): void {

		$eAccount = $this->createLockedAccount();

		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'account/:doUpdate', [
			'id' => $eAccount['id'],
			'description' => 'Ventes de test, libellé modifié',
			'status' => Account::ACTIVE,
		]), 'le panneau enregistre');

		$this->assertEquals('Ventes de test, libellé modifié', Account::model()->whereId($eAccount['id'])->getValue('description'), 'le libellé est écrit');

	}

	/** F2 de la recette 2 (06/10/2026) : la catégorie ne se change plus que dans le panneau du compte. */
	public function testTheCategoryHasNoQuickUpdate(): void {

		$eAccount = $this->createLockedAccount();

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('POST', '@module/account/Account/quick', [
			'id' => $eAccount['id'],
			'property' => 'incomeCategory',
		]), 'la modification rapide de la catégorie ne s\'ouvre pas');

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('POST', '@module/account/Account/doQuick', [
			'id' => $eAccount['id'],
			'property' => 'incomeCategory',
			'incomeCategory' => Account::COMMERCIAL_SERVICES,
		]), 'ni ne s\'enregistre par un POST direct');

		$this->assertEquals(Account::COMMERCIAL_SALES, Account::model()->whereId($eAccount['id'])->getValue('incomeCategory'), 'la catégorie reste celle de 2025');

	}

	/**
	 * F3 de la recette 2, puis G2 de la recette 3 (06/10/2026) : un changement de catégorie qui laisse quelque
	 * chose à déplacer repeint le panneau ouvert avec son message, sans recharger le plan, et le message ne
	 * s'affiche qu'à ce moment-là. Les cellules à mettre à jour sont celles des propriétés changées.
	 */
	public function testAChangedCategoryRepaintsThePanelWithItsMessage(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->createAccount('7079', $eFinancialYear);
		$eAccount = $this->createAccount('70791', $eFinancialYear);

		\journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => '2026-08-07',
			'accountNumber' => '7079',
			'accountLabel' => AccountLabelLib::pad('7079'),
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Écriture de test',
			'type' => \journal\Operation::CREDIT,
			'amount' => 10.0,
		]);

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'account/:doUpdate', [
			'id' => $eAccount['id'],
			'description' => 'Ventes de test, en activité annexe',
			'status' => Account::ACTIVE,
			'ancillary' => 1,
			'incomeCategory' => Account::COMMERCIAL_SALES,
		], $dataView), 'le changement de catégorie repeint le panneau au lieu de le refermer');
		$this->assertTrue($dataView->e['incomeCategoryChanged'], 'il porte le message');
		$this->assertEquals(['description'], \account\AccountUi::getPropertiesRepainted($dataView->propertiesChanged), 'seule la cellule du libellé est repeinte, elle porte aussi la catégorie');
		$this->assertEquals(['description'], \account\AccountUi::getPropertiesRepainted(['incomeCategory']), 'la catégorie seule repeint la cellule du libellé (porte de push, P4)');
		$this->assertTrue($dataView->e['movable'] !== NULL, 'le compte a de quoi déplacer');

		// Ce que rend la vue doUpdate, sous un gestionnaire qui change tout avertissement en exception (cf. plus bas)
		set_error_handler(fn(int $level, string $message, string $file, int $line) => throw new \ErrorException($message, 0, $level, $file, $line));

		try {
			$panel = new \account\AccountUi()->update($dataView->eStructure, $dataView->e);
			$cells = array_map(fn(string $property) => new \account\AccountUi()->getCell($dataView->eStructure, $dataView->e, $property), ['description', 'journalCode', 'vatClass', 'vatRate', 'status']);
			$warning = NULL;
		} catch(\ErrorException $e) {
			$warning = $e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().')';
		} finally {
			restore_error_handler();
		}

		$this->assertEquals(NULL, $warning, 'le panneau et les cellules se rendent sans avertissement');
		$this->assertEquals('panel-account-create', $panel->id, 'le panneau repeint est celui qui est ouvert');

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'account/:update', ['id' => $eAccount['id']], $dataView), 'le panneau s\'ouvre comme d\'habitude');
		$this->assertFalse($dataView->e['incomeCategoryChanged'], 'sans le message');
		$this->assertTrue($dataView->e['movable'] !== NULL, 'mais avec le lien du champ');

		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'account/:doUpdate', [
			'id' => $eAccount['id'],
			'description' => 'Ventes de test, libellé modifié',
			'status' => Account::ACTIVE,
			'ancillary' => 1,
			'incomeCategory' => Account::COMMERCIAL_SALES,
		]), 'un enregistrement qui ne change pas la catégorie referme le panneau');

		$eThirdParty = new \thirdParty\ThirdParty();
		$eThirdParty->build(['name'], ['name' => 'Tiers de test']);
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'account/:doUpdate', [
			'id' => $eAccount['id'],
			'description' => 'Ventes de test, libellé modifié',
			'status' => Account::ACTIVE,
			'ancillary' => 1,
			'incomeCategory' => Account::COMMERCIAL_SERVICES,
			'thirdParty' => $eThirdParty['id'],
		]), 'un tiers changé avec la catégorie recharge le plan : sa colonne peut apparaître');

	}

	public function testTheQuickUpdateOfTheDescriptionIsSaved(): void {

		$eAccount = $this->createLockedAccount();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', '@module/account/Account/doQuick', [
			'id' => $eAccount['id'],
			'property' => 'description',
			'description' => 'Ventes de test, modification rapide',
		]), 'une autre propriété du même compte se modifie toujours');

		$this->assertEquals('Ventes de test, modification rapide', Account::model()->whereId($eAccount['id'])->getValue('description'), 'le libellé est écrit');

	}

	public function testTheJournalIsSetOnSeveralAccounts(): void {

		$eAccount = $this->createLockedAccount();
		$eAccountOther = $this->getByClass('706', $this->financialYearByYear('2026'));
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'account/:doUpdateJournalCollection', [
			'ids' => [$eAccount['id'], $eAccountOther['id']],
			'journalCode' => $eJournalCode['id'],
		]), 'l\'affectation en masse du journal enregistre');

		$this->assertEquals($eJournalCode['id'], Account::model()->whereId($eAccount['id'])->getValue('journalCode')['id'], 'le journal est posé sur le 7076');

	}

	/** Un compte qui porte des écritures ne se désactive pas : la route va jusqu'à ce refus, sans s'arrêter avant. */
	public function testTheStatusIsRefusedOnAUsedAccount(): void {

		$eAccount = $this->createLockedAccount();

		$this->assertEquals(\FailAction::class.' account\\Account::status.used', $this->executePage('POST', 'account/:doUpdateStatus', [
			'id' => $eAccount['id'],
			'status' => Account::INACTIVE,
		]), 'le compte employé reste actif');

		$this->assertEquals(Account::ACTIVE, Account::model()->whereId($eAccount['id'])->getValue('status'), 'le statut n\'a pas changé');

	}

	public function testASubAccountOfAnAncillaryAccountStartsWithItsCategory(): void {

		$eAccount = $this->createLockedAccount();

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'account/:create', [
			'class' => '7076',
			'financialYear' => $eAccount['financialYear']['id'],
		], $dataView), 'le panneau de création s\'ouvre');

		$this->assertEquals(Account::COMMERCIAL_SALES, $dataView->e['incomeCategory'], 'un sous-compte du 7076 part sur « oui », avec la catégorie de son parent');

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'account/:create', [
			'class' => '706',
			'financialYear' => $eAccount['financialYear']['id'],
		], $dataView), 'le panneau de création s\'ouvre sous le 706');

		$this->assertEquals(NULL, $dataView->e['incomeCategory'], 'un sous-compte du 706, qui n\'est pas dans l\'activité annexe, part sur « non »');

	}

	public function testTheAncillaryActivityPageOpensWithoutAnOpenFinancialYear(): void {

		// Sans ClosingLib::closeFinancialYear() : le décor veut seulement qu'aucun exercice ne soit ouvert, et la
		// clôture passerait ses refus et écrirait les à-nouveaux, sans rapport avec la page éprouvée
		\financialYear\FinancialYear::model()
			->whereStatus(\financialYear\FinancialYear::OPEN)
			->update(['status' => \financialYear\FinancialYear::CLOSE]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->assertTrue(\financialYear\FinancialYearLib::getLastOpen()->empty(), 'F1 n\'a plus d\'exercice ouvert');

		$dataView = new \stdClass();
		$html = '';

		// La page lisait le plan d'un exercice vide, d'où « Undefined array key "plan" » : un avertissement ne fait
		// échouer aucune assertion, il devient donc une exception, que executePage() rend par sa classe
		set_error_handler(fn(int $level, string $message, string $file, int $line) => throw new \ErrorException($message, 0, $level, $file, $line));

		try {
			$action = $this->executePage('GET', 'company/configuration:updateAncillaryActivity', ['id' => static::STRUCTURE], $dataView);
			if($action === \ViewAction::class) {
				$html = new ConfigurationUi()->updateAncillaryActivity($dataView->eStructure, $dataView->eConfiguration, $dataView->cAccountAncillary);
			}
			$warning = NULL;
		} catch(\ErrorException $e) {
			$warning = $e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().')';
		} finally {
			restore_error_handler();
		}

		$this->assertEquals(\ViewAction::class, $action, 'la page s\'ouvre sans avertissement');
		$this->assertEquals(NULL, $warning, 'le rendu ne lève aucun avertissement');
		$this->assertFalse($dataView->eConfiguration['isAgriculturalPlan'], 'sans exercice ouvert, le plan n\'est pas agricole');
		$this->assertTrue($html !== '', 'la page se rend');

	}

	public function testTheAncillaryActivityPageIsNotFoundOutsideTheBeta(): void {

		$this->assertFalse(in_array(\structure\FixtureLib::F2, AccountSetting::ANCILLARY_STRUCTURE_BETA), 'F2 est hors de la bêta');

		// La page rend la même 404 à une structure sans comptabilité : sans cette garde, le cas passerait pour cette raison
		$eStructureOutside = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F2)
			->get();

		// Lu sous F2, que la page ouvre ensuite par son `id` : ses fonctionnalités vivent dans la base commune
		$this->assertTrue($this->asConnected($eStructureOutside, fn() => $eStructureOutside->usesAccounting()), 'F2 tient une comptabilité, avec ses exercices');

		try {
			$this->assertEquals(\NotExistsAction::class, $this->executePage('GET', 'company/configuration:updateAncillaryActivity', ['id' => \structure\FixtureLib::F2], email: 'decor.f2.admin@example.org'), 'la page est introuvable pour F2, qui tient une comptabilité');
		} finally {
			// La page s'est connectée à F2 : les tests suivants lisent F1
			\structure\StructureLib::connectDatabase($this->eStructure);
		}

	}

	/**
	 * Exécute la route comme le ferait le navigateur, et rend la classe de ce qu'elle lève. Le modèle est
	 * `accounting/financialYear/test/ReopenRoute.t.php`. Sur une `ViewAction`, ce que la page passe à la vue est
	 * rendu dans `$dataView`. La route s'exécute sous l'administrateur de F1, ou sous `$email`. La requête porte
	 * toujours `structure` = F1 : une autre structure ne s'atteint que par une route qui charge la sienne par `id`.
	 */
	private function executePage(string $method, string $path, array $input, \stdClass &$dataView = new \stdClass(), string $email = \structure\FixtureLib::AUTHOR): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail($email)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		// StructureLib::load() lit REQUEST('structure'), et les routes lisent GET('id') ou POST('id')
		$input = array_map(fn($value) => is_array($value) ? array_map(strval(...), $value) : (string)$value, $input);
		$request = $input + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		if($method === 'GET') {
			[$_GET, $_POST] = [$request, []];
		} else {
			[$_GET, $_POST] = [[], $input];
		}
		$_REQUEST = $request;

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return 'aucune action';
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return \FailAction::class.' '.(is_string($fail) ? $fail : $fail->getLast());
		} catch(\ViewAction $action) {
			$dataView = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			return \ViewAction::class;
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	private function createAccount(string $class, \financialYear\FinancialYear $eFinancialYear): Account {

		// Sans build() : le décor veut un compte sans catégorie sur un exercice choisi, et build() n'aurait
		// vérifié que la forme du numéro et du libellé, que le test fixe lui-même
		$eAccount = new Account([
			'financialYear' => $eFinancialYear,
			'class' => $class,
			'description' => 'Ventes de test',
			'visible' => TRUE,
			'status' => Account::ACTIVE,
			'incomeCategory' => NULL,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		AccountLib::create($eAccount);

		return $this->getByClass($class, $eFinancialYear);

	}

	/** Le sous-compte 7076, créé sur 2025 en activité commerciale et recopié sur 2026, avec une écriture de 2025. */
	private function createLockedAccount(): Account {

		$eFinancialYear2025 = $this->financialYearByYear('2025');

		$eAccount = new Account([
			'financialYear' => $eFinancialYear2025,
			'class' => '7076',
			'description' => 'Ventes de test',
			'visible' => TRUE,
			'status' => Account::ACTIVE,
			'incomeCategory' => Account::COMMERCIAL_SALES,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		AccountLib::create($eAccount);

		// Une écriture d'un exercice clos ne passe par aucun formulaire : elle est posée par le modèle, avec ce que
		// `OperationLib` aurait calculé (libellé de compte complété, empreinte d'écriture)
		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear2025,
			'date' => '2025-06-01',
			'accountNumber' => '7076',
			'accountLabel' => AccountLabelLib::pad('7076'),
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Écriture de test',
			'type' => \journal\Operation::CREDIT,
			'amount' => 10.0,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $this->getByClass('7076', $this->financialYearByYear('2026'));

	}

	private function getByClass(string $class, \financialYear\FinancialYear $eFinancialYear): Account {

		return Account::model()
			->select(Account::getSelection())
			->whereClass($class)
			->whereFinancialYear($eFinancialYear)
			->get();

	}

	private function setAncillaryActivity(bool $hasAncillaryActivity): void {
		\structure\Structure::getConnected()->conf(Configuration::class)['hasAncillaryActivity'] = $hasAncillaryActivity;
	}

}
?>
