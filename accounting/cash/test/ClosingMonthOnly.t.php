<?php
namespace cash;

/**
 * Tous les cahiers valident par mois (décidé le 2026-12-08) : une validation va jusqu'au dernier jour d'un mois fini, que la
 * fin de l'exercice où commence la période ouverte arrête plus tôt. Une seule règle le dit, `CashLib::getMonthCloseDate()`,
 * que lisent la frise (`isMonthClosable()`), le titre du mois et son panneau (`getClosingDate()`), la fiche d'une opération
 * (`fillOperation()`) et le refus de `register:doClose` (`acceptCloseDate()`).
 *
 * Les cas de la règle se jugent sur un cahier écrit à la main, qui ne porte que sa date validée. La route se joue comme le
 * navigateur l'appelle, dans les quatre régimes : la clé du message de succès change au livre des recettes.
 *
 * Lancement : dev/test package=cash file=ClosingMonthOnly
 */
class ClosingMonthOnlyTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {

		return $this->once('method', fn() => $this->createMethod());

	}

	/** Le mois en cours ne se valide jamais, ni jusqu'à son dernier brouillon, ni quand une partie en est déjà validée. */
	public function testTheCurrentMonthIsNotValidated(): void {

		$this->setClock('2026-12-08 10:00:00');

		$eRegister = new Register(['closedAt' => '2026-11-30']);

		$this->assertFalse(CashLib::isMonthClosable($eRegister, '2026-12'), 'décembre n\'est pas fini');
		$this->assertEquals(NULL, CashLib::getMonthCloseDate($eRegister, '2026-12'), 'décembre n\'a pas de date de validation');
		$this->assertFalse(CashLib::acceptCloseDate($eRegister, '2026-12-07'), 'la veille n\'est pas une date de validation');

		$eRegister = new Register(['closedAt' => '2026-12-05']);

		$this->assertEquals(NULL, CashLib::getMonthCloseDate($eRegister, '2026-12'), 'un cahier validé au 5 décembre ne valide plus rien de décembre');
		$this->assertFalse(CashLib::acceptCloseDate($eRegister, '2026-12-07'), 'ni jusqu\'à la veille');
		$this->assertFalse(CashLib::acceptCloseDate($eRegister, '2026-12-31'), 'ni jusqu\'à la fin du mois, à venir');

	}

	/**
	 * Un mois pas encore fini dit à partir de quand il se validera (`getMonthClosableFrom()`), le titre du mois et son
	 * panneau à la place de la date validée : le lendemain de son dernier jour, et rien pour un mois fini ou validé.
	 */
	public function testTheUnfinishedMonthSaysWhenItValidates(): void {

		$eRegister = new Register(['closedAt' => '2026-11-30']);

		$this->setClock('2026-12-12 10:00:00');
		$this->assertEquals('2027-01-01', CashLib::getMonthClosableFrom($eRegister, '2026-12'), 'décembre se validera le 1er janvier');
		$this->assertEquals(NULL, CashLib::getMonthClosableFrom($eRegister, '2026-11'), 'novembre est validé');

		$this->setClock('2026-12-31 18:00:00');
		$this->assertEquals('2027-01-01', CashLib::getMonthClosableFrom($eRegister, '2026-12'), 'le 31 décembre, décembre n\'est pas encore fini');

		$this->setClock('2027-01-01 08:00:00');
		$this->assertEquals(NULL, CashLib::getMonthClosableFrom($eRegister, '2026-12'), 'le 1er janvier, décembre se valide déjà');
		$this->assertTrue(CashLib::isMonthClosable($eRegister, '2026-12'), 'par la même règle que la frise');

		$eRegister = new Register(['closedAt' => NULL]);

		$this->setClock('2026-12-12 10:00:00');
		$this->assertEquals('2027-01-01', CashLib::getMonthClosableFrom($eRegister, '2026-12'), 'un cahier jamais validé, de même');
		$this->assertEquals(NULL, CashLib::getMonthClosableFrom($eRegister, '2026-10'), 'octobre est fini');

	}

	/** Le dernier jour d'un mois n'est fini que le lendemain, y compris au passage de l'année. */
	public function testTheLastDayIsValidatedTheNextDay(): void {

		$eRegister = new Register(['closedAt' => '2026-10-31']);

		$this->setClock('2026-11-30 23:00:00');
		$this->assertEquals(NULL, CashLib::getMonthCloseDate($eRegister, '2026-11'), 'le 30 novembre, novembre ne se valide pas encore');

		$this->setClock('2026-12-01 00:10:00');
		$this->assertEquals('2026-11-30', CashLib::getMonthCloseDate($eRegister, '2026-11'), 'le 1er décembre, novembre se valide jusqu\'au 30');
		$this->assertTrue(CashLib::acceptCloseDate($eRegister, '2026-11-30'), 'et sa route l\'accepte');

		$eRegister = new Register(['closedAt' => '2026-11-30']);

		$this->setClock('2026-12-31 18:00:00');
		$this->assertEquals(NULL, CashLib::getMonthCloseDate($eRegister, '2026-12'), 'le 31 décembre, décembre ne se valide pas encore');

		$this->setClock('2027-01-01 08:00:00');
		$this->assertEquals('2026-12-31', CashLib::getMonthCloseDate($eRegister, '2026-12'), 'le 1er janvier, décembre se valide jusqu\'au 31');

	}

	/** Un cahier validé au milieu d'un mois fini, comme un ancien cahier libre, valide la suite jusqu'au dernier jour de ce mois. */
	public function testAValidationInsideAMonthGoesToItsEnd(): void {

		$this->setClock('2026-12-08 10:00:00');

		$eRegister = new Register(['closedAt' => '2026-11-14']);

		$this->assertTrue(CashLib::isMonthClosable($eRegister, '2026-11'), 'novembre reste à valider dans la frise');
		$this->assertEquals('2026-11-30', CashLib::getMonthCloseDate($eRegister, '2026-11'), 'jusqu\'au 30 novembre');
		$this->assertEquals('2026-11-30', CashLib::getClosingDate($eRegister, ['month' => '2026-11']), 'le titre du mois dit la même date');
		$this->assertTrue(CashLib::acceptCloseDate($eRegister, '2026-11-30'), 'la route l\'accepte');
		$this->assertFalse(CashLib::acceptCloseDate($eRegister, '2026-11-20'), 'un autre jour du mois est refusé');
		$this->assertFalse(CashLib::acceptCloseDate($eRegister, '2026-10-31'), 'une fin de mois déjà validée aussi');
		$this->assertEquals(NULL, CashLib::getClosingDate($eRegister, NULL), 'une recherche ne propose pas de validation');

	}

	/**
	 * La fin de l'exercice où commence la période ouverte arrête la validation d'un mois plus lointain, et la frise, le titre
	 * et le refus rendent la même réponse.
	 */
	public function testTheFinancialYearEndStopsTheValidation(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getByDate('2026-12-01');

		if($this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear['endDate'] === '2026-12-31', 'un exercice de la structure qui finit le 31 décembre 2026') === FALSE) {
			return;
		}

		$this->setClock('2027-03-05 10:00:00');

		$eRegister = new Register(['closedAt' => '2026-11-30']);

		$this->assertTrue(CashLib::isMonthClosable($eRegister, '2027-02'), 'février se propose dans la frise');
		$this->assertEquals('2026-12-31', CashLib::getMonthCloseDate($eRegister, '2027-02'), 'sa validation s\'arrête à la fin de l\'exercice');
		$this->assertEquals('2026-12-31', CashLib::getClosingDate($eRegister, ['month' => '2027-02']), 'le titre du mois dit la même date');
		$this->assertTrue(CashLib::acceptCloseDate($eRegister, '2026-12-31'), 'la route accepte la fin de l\'exercice');
		$this->assertFalse(CashLib::acceptCloseDate($eRegister, '2027-02-28'), 'et refuse la fin de février, au-delà');

		$scope = CashLib::getClosingScope($eRegister, ['2027-02' => [], '2027-01' => [], '2026-12' => []], '2027-02', '2026-12-31');

		$this->assertTrue($scope['financialYear'], 'le titre dit que la fin de l\'exercice arrête la validation');

	}

	/**
	 * `register:doClose` refuse une date que l'écran ne propose pas, sans rien écrire ni journaliser, et valide la fin d'un
	 * mois fini.
	 */
	public function testTheRouteRefusesAnotherDate(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setRegime($accountingMode, $hasVat);
			$this->setClock('2026-12-08 10:00:00');
			$this->setAdminOnline();

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			$eRegister = $this->createRegisterOpen(50.0);

			RegisterLib::close($eRegister, '2026-10-31');

			// Sans build() : le décor pose une entrée entière, sans formulaire
			CashLib::create(new Cash([
				'register' => $eRegister,
				'date' => '2026-11-10',
				'type' => Cash::CREDIT,
				'source' => Cash::BALANCE,
				'amountIncludingVat' => 10.0,
				'description' => 'closing-month-only-ai',
			]));

			$logs = $this->countCloseLogs();

			foreach(['2026-11-20' => 'un jour du mois', '2026-12-31' => 'la fin du mois en cours', '2026-12-07' => 'la veille'] as $date => $what) {
				$this->assertEquals(\NotExpectedAction::class, $this->executeClose($eRegister, $date), $label.$what.' est refusé');
			}

			$eRegisterRead = RegisterLib::getById($eRegister['id']);

			$this->assertEquals('2026-10-31', $eRegisterRead['closedAt'], $label.'la date validée ne bouge pas');
			$this->assertEquals(1, Cash::model()->whereRegister($eRegister)->whereStatus(Cash::DRAFT)->count(), $label.'le brouillon reste au brouillard');
			$this->assertEquals($logs, $this->countCloseLogs(), $label.'rien n\'est journalisé');

			$this->assertEquals(\ReloadAction::class, $this->executeClose($eRegister, '2026-11-30'), $label.'la fin de novembre passe');
			$this->assertEquals('2026-11-30', RegisterLib::getById($eRegister['id'])['closedAt'], $label.'le cahier est validé au 30 novembre');
			$this->assertEquals(\ReloadAction::class, $this->executeClose($eRegister, '2026-11-30'), $label.'le second envoi passe sans rien faire');
			$this->assertEquals($logs + 1, $this->countCloseLogs(), $label.'et ne journalise pas');

		});

	}

	/** Une adresse de l'ancienne validation jusqu'à une opération ne mène plus à rien, sans erreur interne. */
	public function testTheValidationOfALineIsGone(): void {

		$this->setAdminOnline();

		$eRegister = $this->createRegisterOpen(50.0);

		// Sans build() : le décor pose une entrée entière, sans formulaire
		$eCash = new Cash([
			'register' => $eRegister,
			'date' => CashUi::getFirstDate(),
			'type' => Cash::CREDIT,
			'source' => Cash::BALANCE,
			'amountIncludingVat' => 10.0,
			'description' => 'closing-month-only-ai',
		]);

		CashLib::create($eCash);

		// La réponse d'une adresse que le paquet n'a jamais eue : la page introuvable
		$notFound = $this->executePage('cash/cash:closingMonthOnlyNeverExisted', ['id' => $eCash['id']], 'GET');

		$this->assertEquals(\DataAction::class, $notFound, 'une adresse inconnue rend la page introuvable');
		$this->assertEquals($notFound, $this->executePage('cash/cash:validate', ['id' => $eCash['id']], 'GET'), 'le panneau de la validation d\'une ligne n\'existe plus');
		$this->assertEquals($notFound, $this->executePage('cash/cash:doValidate', ['id' => $eCash['id']], 'POST'), 'ni sa route');
		$this->assertEquals(Cash::DRAFT, CashLib::getById($eCash['id'])['status'], 'la ligne reste au brouillard');

	}

	private function countCloseLogs(): int {

		return \securing\Log::model()
			->whereEvent(\securing\LogSetting::EVENT_CASH_REGISTER_CLOSE)
			->count();

	}

	/**
	 * Le même régime sur tous les exercices de la structure. Sans `build()` : le formulaire de l'exercice refuse de
	 * changer la tenue d'un exercice qui porte des écritures, et c'est l'état que le cas éprouve. L'écriture porte sur tous
	 * les exercices à la fois, d'où sa forme en masse.
	 */
	private function setRegime(string $accountingMode, bool $hasVat): void {

		\financialYear\FinancialYear::model()->where('id > 0')->update([
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Poste `register:doClose` comme le navigateur, et rend la classe de ce que la route lève. */
	private function executeClose(Register $eRegister, string $date): string {

		return $this->executePage('cash/register:doClose', ['id' => $eRegister['id'], 'date' => $date], 'POST');

	}

	/** Exécute la route comme le navigateur l'appelle, et rend la classe de ce qu'elle lève. */
	private function executePage(string $path, array $input, string $method): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		$request = array_map(strval(...), $input) + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = ($method === 'POST') ? [[], $request, $request] : [$request, [], $request];

		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			ob_end_clean();
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
