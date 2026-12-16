<?php
namespace fees;

/**
 * Les routes du relevé des honoraires (`fees/fees`), exécutées pour de vrai (\Page::execute) : le relevé se lit par qui
 * observe la comptabilité, ses gestes sont réservés à qui la tient, et une année hors du relevé n'a pas le même sort en
 * lecture et en écriture. En lecture, venue d'un favori ou d'une adresse tapée, elle retombe sur l'année à déclarer ;
 * en écriture, aucun formulaire ne la poste, et le geste est refusé.
 *
 * Le décor : F1, sous son administrateur ou son observateur.
 *
 * Lancement : dev/test package=fees file=Fees
 */
class FeesTest extends \account\AccountingTest {

	const string OBSERVER = 'decor.f1.observateur@example.org';

	/**
	 * Le rôle d'observateur de F1 regarde la production sans la comptabilité. Le cas pose son adhésion dans le cache de
	 * `MemberLib`, avec l'observation de la comptabilité que lit `canObserveAccounting()` et sans le droit de la tenir,
	 * comme `accounting/cash/test/OperationSale.t.php` : le rôle écrit en base passerait par le cache Redis des rôles,
	 * que la transaction du test ne défait pas.
	 */
	public function setUp(): void {

		parent::setUp();

		$eUser = \user\User::model()->select(['id'])->whereEmail(self::OBSERVER)->get();

		$eMember = new \structure\Member([
			'structure' => static::STRUCTURE,
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => \structure\Role::LIMITED,
				'accountingAnalyze' => FALSE,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$cache = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$cache->setValue(NULL, [$eUser['id'] => new \Collection([static::STRUCTURE => $eMember])] + $cache->getValue());

	}

	public function tearDown(): void {

		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	public function testTheObserverReadsEachTab(): void {

		$this->setClock('2026-12-01 10:00:00');

		foreach([NULL, 'check', 'history'] as $tab) {

			$dataView = new \stdClass();

			$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'declaration-des-honoraires', ['year' => 2026] + ($tab === NULL ? [] : ['tab' => $tab]), $dataView, self::OBSERVER), 'l\'onglet '.($tab ?? 'des bénéficiaires').' s\'ouvre à l\'observateur');
			$this->assertEquals(2026, $dataView->year, 'sur l\'année demandée');
			$this->assertEquals($tab, $dataView->tab, 'et l\'onglet demandé');

		}

	}

	public function testAnUnknownYearOrTabFallsBackOnRead(): void {

		$this->setClock('2026-12-01 10:00:00');

		foreach(['1999', '2024', '2027', 'abc', ''] as $year) {

			$dataView = new \stdClass();

			$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'declaration-des-honoraires', ['year' => $year, 'tab' => 'cerfa'], $dataView), 'l\'année « '.$year.' » ouvre la page');
			$this->assertEquals(2025, $dataView->year, 'l\'année « '.$year.' » retombe sur l\'année à déclarer');
			$this->assertEquals(NULL, $dataView->tab, 'un onglet inconnu retombe sur les bénéficiaires');

		}

	}

	public function testAnUnknownYearIsRefusedOnWrite(): void {

		$this->setClock('2026-12-01 10:00:00');

		foreach(['1999', '2024', '2027'] as $year) {
			$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'fees/doDeclare', ['year' => $year]), 'l\'année '.$year.' est refusée au dépôt');
		}

		$this->assertTrue(Declaration::model()->whereYear('IN', [1999, 2024, 2027])->exists() === FALSE, 'aucune déclaration n\'est créée');

	}

	public function testTheObserverCannotWrite(): void {

		$this->setClock('2026-12-01 10:00:00');

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Avocat '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$requests = [
			'fees/doDeclare' => [],
			'fees/doReopen' => [],
			'fees/doCompleteFromDirectory' => [],
			'fees/doUpdateDsn' => ['thirdParty' => $eThirdParty['id'], 'dsn' => 1],
			'fees/doUpdateAmount' => ['thirdParty' => $eThirdParty['id'], 'computedGroup' => Amount::H, 'property' => 'nature', 'nature' => Amount::C],
		];

		foreach($requests as $path => $input) {
			$this->assertEquals(\NotAllowedAction::class, $this->executePage('POST', $path, ['year' => 2025] + $input, email: self::OBSERVER), $path.' est refusé à l\'observateur');
		}

		$this->assertTrue(Declaration::model()->whereYear(2025)->exists() === FALSE, 'aucune déclaration n\'est créée');
		$this->assertTrue(Amount::model()->exists() === FALSE, 'aucun montant n\'est écrit');

	}

	public function testAmountWritesOnlyAKnownProperty(): void {

		$this->setClock('2026-12-01 10:00:00');

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Avocat '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'fees/doUpdateAmount', [
			'year' => 2025,
			'thirdParty' => $eThirdParty['id'],
			'computedGroup' => Amount::H,
			'property' => 'beneficiary',
		]), 'une propriété hors de la nature et du montant est refusée');

		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'fees/doUpdateAmount', [
			'year' => 2025,
			'thirdParty' => $eThirdParty['id'],
			'computedGroup' => Amount::H,
			'property' => 'nature',
			'nature' => Amount::C,
		]), 'la nature s\'écrit');

		$this->assertEquals(
			[[Amount::H, Amount::C, NULL]],
			Amount::model()->select(['computedGroup', 'nature', 'amountDeclared'])->getCollection()->makeArray(fn(Amount $eAmount) => [$eAmount['computedGroup'], $eAmount['nature'], $eAmount['amountDeclared']]),
			'seule la nature est écrite'
		);

	}

	/**
	 * Un geste fait dans la ligne d'un bénéficiaire retenu répond par sa ligne, et pas par un rechargement : la vue
	 * reçoit le bénéficiaire relu après l'écriture. Venu du Contrôle, le même geste recharge la page.
	 */
	public function testARowGestureAnswersTheRow(): void {

		$this->setClock('2026-12-01 10:00:00');

		$eThirdParty = $this->createBeneficiary(3000.00);

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'fees/doUpdateAmount', [
			'year' => 2025,
			'thirdParty' => $eThirdParty['id'],
			'computedGroup' => Amount::H,
			'property' => 'nature',
			'nature' => Amount::C,
			'origin' => 'beneficiaries',
		], $dataView), 'la nature répond par la ligne');
		$this->assertEquals(Amount::C, $dataView->beneficiary['declared'][Amount::H]['nature'], 'relue après l\'écriture');

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'fees/doUpdateDsn', [
			'year' => 2025,
			'thirdParty' => $eThirdParty['id'],
			'dsn' => 1,
		], $dataView), 'la case DSN répond par la ligne');
		$this->assertTrue($dataView->beneficiary['dsn'], 'relue après l\'écriture');

		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'fees/doUpdateAmount', [
			'year' => 2025,
			'thirdParty' => $eThirdParty['id'],
			'computedGroup' => Amount::H,
			'property' => 'nature',
			'nature' => Amount::H,
			'origin' => 'check',
		]), 'venue du Contrôle, la page se recharge');

	}

	/**
	 * Un tiers au-delà du seuil en 2025, recopie réduite de `DeclarationTest::createBeneficiary()` à l'année que la page
	 * relit.
	 */
	private function createBeneficiary(float $amount): \thirdParty\ThirdParty {

		$eFinancialYear = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->where('startDate <= "2025-03-01" AND endDate >= "2025-03-01"')
			->get();

		if($eFinancialYear->empty()) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'startDate' => '2025-01-01',
				'endDate' => '2025-12-31',
				'status' => \financialYear\FinancialYear::OPEN,
				'accountingType' => \financialYear\FinancialYear::CASH,
				'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
				'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			] + \financialYear\FinancialYearLib::getLastFinancialYear()->extracts(['taxSystem', 'legalCategory']));

			\financialYear\FinancialYear::model()->insert($eFinancialYear);

		}

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Avocat '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$eOperation = new \journal\Operation([
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'financialYear' => $eFinancialYear,
			'accountNumber' => '6226',
			'accountLabel' => '62260000',
			'thirdParty' => $eThirdParty,
			'date' => '2025-03-01',
			'description' => 'TEST 62260000',
			'amount' => $amount,
			'type' => \journal\Operation::DEBIT,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eThirdParty;

	}

	/**
	 * Exécute la route comme le ferait le navigateur, et rend la classe de ce qu'elle lève. Le modèle est
	 * `accounting/account/test/AncillaryRoute.t.php`. Sur une `ViewAction`, ce que la page passe à la vue est rendu
	 * dans `$dataView`.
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

		$input = array_map(fn($value) => (string)$value, $input);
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

}
?>
