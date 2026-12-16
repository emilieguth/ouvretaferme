<?php
namespace cash;

/**
 * L'apport ou le prélèvement saisi au cahier passe au compte de la forme juridique du jour de l'opération : le 108 de
 * l'exploitant individuel (PCG, art. 1211-10), le compte courant d'un associé sous le 455 pour une société (PCG,
 * art. 1214-45). Après un changement de forme, une ligne datée dans un exercice de l'ancienne forme suit cet exercice,
 * comme l'export la lit (`\preaccounting\FecCashLib::generatePrivateLines()`), et non la structure d'aujourd'hui.
 *
 * Les deux sens, dans les quatre régimes : un exercice en entreprise individuelle sous une structure devenue société,
 * puis un exercice en société sous une structure devenue entreprise individuelle.
 *
 * Lancement : dev/test package=cash file=CashPrivateLegalCategory
 */
class CashPrivateLegalCategoryTest extends RegisterFixtureTest {

	// Le décor tient l'exercice 2026 ouvert : la date du jour doit y tomber, quelle que soit l'année où le test tourne
	const NOW = '2026-11-10 10:00:00';

	// Toute catégorie autre que l'entreprise individuelle est une société (`Structure::isCompany()`)
	const LEGAL_CATEGORY_COMPANY = \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL;

	// Le déplacement d'un exercice dans le suivant : le décor tient 2026 et 2027 ouverts
	const NOW_DATE_CHANGE = '2027-01-10 10:00:00';
	const DATE_BEFORE = '2026-12-31';
	const DATE_AFTER = '2027-01-05';

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function setUp(): void {

		parent::setUp();

		$this->setAdminOnline();

	}

	/** La saisie d'un apport sur un cahier à numéros : le 108 posé d'office, ou l'associé demandé. */
	public function testCreateFollowsTheFinancialYearForm(): void {

		$this->setClock(self::NOW);

		$eStructureConnected = \structure\Structure::getConnected();
		$hasVatBefore = $eStructureConnected->conf()['hasVat'];

		if($this->assertDecorPresent(\financialYear\FinancialYearLib::getByDate(\Clock::date())->notEmpty(), 'un exercice au '.\Clock::date()) === FALSE) {
			return;
		}

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eStructureConnected) {

				// L'assujettissement se pose sur la structure connectée que chaque forme copie ensuite
				\structure\Structure::setConnected($eStructureConnected);

				$this->setAccountingMode($accountingMode);
				$this->setHasVat($hasVat);

				foreach($this->getForms() as [$legalCategoryFinancialYear, $legalCategoryToday]) {

					$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').', exercice en '.$legalCategoryFinancialYear.', structure en '.$legalCategoryToday;
					$isIndividual = ($legalCategoryFinancialYear === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

					$this->setForms($eStructureConnected, $legalCategoryFinancialYear, $legalCategoryToday);

					$eRegister = $this->createRegisterOpen(hasAccounts: TRUE);
					$eCash = $this->newPrivate($eRegister);

					$this->assertEquals($isIndividual === FALSE, $eCash->acceptAssociateAccount(), $label.' : un associé se demande pour une société seulement');

					$fw = new \FailWatch();

					$eCash->build(CashLib::getPropertiesCreate()($eCash), $this->getInput());

					if($isIndividual) {

						$this->assertTrue($fw->ok(), $label.' : l\'apport se saisit sans compte, lu : '.json_encode($fw->get()));

						CashLib::create($eCash);

					} else {

						$this->assertTrue($fw->has('Cash::accountNumber.empty'), $label.' : l\'apport sans associé est refusé, lu : '.json_encode($fw->get()));

						$eCash = $this->newPrivate($eRegister);

						$fw = new \FailWatch();

						$eCash->build(CashLib::getPropertiesCreate()($eCash), $this->getInput(['associate' => $this->createThirdParty()['id']]));

						$this->assertTrue($fw->ok(), $label.' : l\'associé tient lieu de compte, lu : '.json_encode($fw->get()));

						CashLib::create($eCash);

					}

					unset($fw);

					$eCashStored = CashLib::getById($eCash['id']);
					$accountClass = $isIndividual ? (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS : \account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS;

					$this->assertTrue(str_starts_with((string)$eCashStored['accountNumber'], $accountClass), $label.' : la ligne passe sous le '.$accountClass.', lu : '.$eCashStored['accountNumber']);
					$this->assertTrue(str_starts_with((string)$eCashStored['accountNumber'], $eCashStored->getPrivateAccount(\financialYear\FinancialYearLib::getByDate($eCashStored['date']))), $label.' : sous le compte que l\'export lit pour son exercice');

				}

			});

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
			$this->setHasVat($hasVatBefore);
		}

	}

	/**
	 * Une ligne validée sans compte, sur un cahier sans numéros, ne reçoit que le compte de la forme de son exercice. La
	 * ligne d'un exercice en entreprise individuelle naît avec le 108 (cas précédent) : celle-ci est une ligne saisie
	 * avant que la saisie ne lise l'exercice, quand elle lisait la structure.
	 */
	public function testCompletionFollowsTheFinancialYearForm(): void {

		$this->setClock(self::NOW);

		$eStructureConnected = \structure\Structure::getConnected();
		$hasVatBefore = $eStructureConnected->conf()['hasVat'];

		if($this->assertDecorPresent(\financialYear\FinancialYearLib::getByDate(\Clock::date())->notEmpty(), 'un exercice au '.\Clock::date()) === FALSE) {
			return;
		}

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eStructureConnected) {

				// L'assujettissement se pose sur la structure connectée que chaque forme copie ensuite
				\structure\Structure::setConnected($eStructureConnected);

				$this->setAccountingMode($accountingMode);
				$this->setHasVat($hasVat);

				foreach($this->getForms() as [$legalCategoryFinancialYear, $legalCategoryToday]) {

					$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').', exercice en '.$legalCategoryFinancialYear.', structure en '.$legalCategoryToday;

					[$accepted, $refused] = ($legalCategoryFinancialYear === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL)
						? [(string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'1']
						: [\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'1', (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS];

					$this->setForms($eStructureConnected, $legalCategoryFinancialYear, $legalCategoryToday);

					$eCash = $this->newPrivate($this->createRegisterOpen(hasAccounts: FALSE));

					foreach($this->getInput() as $property => $value) {
						$eCash[$property] = $value;
					}

					CashLib::create($eCash); // Sans build() : la ligne sans compte est celle que la saisie a laissé passer

					// La ligne telle que la saisie la laissait, et validée sans passer par la validation du cahier, que le cas ne lit pas
					Cash::model()->update($eCash, ['accountNumber' => NULL, 'status' => Cash::VALID]);

					$eCash = CashLib::getById($eCash['id']);

					// Au livre des recettes, le cahier reçoit le compte du plan (`RegisterLib::create()`), et l'associé s'ouvre avec le compte
					$this->assertTrue(in_array('accountNumber', CashLib::getPropertiesUpdate()($eCash), TRUE), $label.' : la ligne ouvre son compte');

					$fw = new \FailWatch();
					(clone $eCash)->build(CashLib::getPropertiesUpdate()($eCash), ['accountNumber' => $refused]);
					$this->assertTrue($fw->has('Cash::accountNumber.account'), $label.' : '.$refused.' est refusé, lu : '.json_encode($fw->get()));
					unset($fw);

					$fw = new \FailWatch();
					(clone $eCash)->build(CashLib::getPropertiesUpdate()($eCash), ['accountNumber' => $accepted]);
					$this->assertTrue($fw->ok(), $label.' : '.$accepted.' est reçu, lu : '.json_encode($fw->get()));
					unset($fw);

				}

			});

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
			$this->setHasVat($hasVatBefore);
		}

	}

	/**
	 * Un apport en brouillon déplacé d'un exercice dans le suivant, de l'autre forme, prend le compte de son nouvel
	 * exercice : le 108 en entreprise individuelle, l'associé demandé en société sur un cahier à numéros, aucun compte
	 * sur un cahier sans numéros. Par l'API, qui ne choisit pas l'associé, le déplacement vers une société est refusé.
	 */
	public function testDateChangeFollowsTheFinancialYearForm(): void {

		$this->setClock(self::NOW_DATE_CHANGE);

		$eStructureConnected = \structure\Structure::getConnected();
		$hasVatBefore = $eStructureConnected->conf()['hasVat'];

		$eFinancialYearBefore = \financialYear\FinancialYearLib::getByDate(self::DATE_BEFORE);
		$eFinancialYearAfter = \financialYear\FinancialYearLib::getByDate(self::DATE_AFTER);

		if($this->assertDecorPresent(($eFinancialYearBefore->notEmpty() and $eFinancialYearAfter->notEmpty() and $eFinancialYearBefore->is($eFinancialYearAfter) === FALSE), 'deux exercices au '.self::DATE_BEFORE.' et au '.self::DATE_AFTER) === FALSE) {
			return;
		}

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eStructureConnected, $eFinancialYearBefore, $eFinancialYearAfter) {

				\structure\Structure::setConnected($eStructureConnected);

				foreach([$eFinancialYearBefore, $eFinancialYearAfter] as $eFinancialYear) {
					$this->setAccountingModeFor($eFinancialYear, $accountingMode);
				}

				$this->setHasVat($hasVat);

				foreach($this->getForms() as [$legalCategoryBefore, $legalCategoryAfter]) {

					\financialYear\FinancialYear::model()->update($eFinancialYearBefore, ['legalCategory' => $legalCategoryBefore]);
					\financialYear\FinancialYear::model()->update($eFinancialYearAfter, ['legalCategory' => $legalCategoryAfter]);
					\financialYear\FinancialYearLib::deleteCache($this->eStructure);

					$isIndividualAfter = ($legalCategoryAfter === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

					foreach([TRUE, FALSE] as $hasAccounts) {

						$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').', cahier '.($hasAccounts ? 'à numéros' : 'sans numéros').', du '.$legalCategoryBefore.' au '.$legalCategoryAfter;

						$eRegister = $this->createRegisterOpen(hasAccounts: $hasAccounts);
						$eCash = $this->createPrivateAt($eRegister, self::DATE_BEFORE);

						$input = ['date' => self::DATE_AFTER] + $this->getInput();

						if($isIndividualAfter === FALSE and $eRegister['hasAccounts']) {

							$fw = new \FailWatch();
							(clone $eCash)->build(CashLib::getPropertiesUpdate()($eCash), $input);
							$this->assertTrue($fw->has('Cash::accountNumber.empty'), $label.' : sans associé, le déplacement est refusé, lu : '.json_encode($fw->get()));
							unset($fw);

							$input['associate'] = $this->createThirdParty()['id'];

						}

						// Un associé posté sur un apport qui passe chez l'exploitant ne lui ouvre aucun compte courant
						$eThirdPartyPosted = new \thirdParty\ThirdParty();

						if($isIndividualAfter and $eRegister['hasAccounts']) {
							$eThirdPartyPosted = $this->createThirdParty();
							$input['associate'] = $eThirdPartyPosted['id'];
						}

						$properties = CashLib::getPropertiesUpdate()($eCash);

						$fw = new \FailWatch();
						$eCash->build($properties, $input);
						$this->assertTrue($fw->ok(), $label.' : le déplacement est reçu, lu : '.json_encode($fw->get()));
						unset($fw);

						CashLib::update($eCash, $properties);

						$eCashStored = CashLib::getById($eCash['id']);

						if($isIndividualAfter) {
							$expected = (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS;
						} else if($eRegister['hasAccounts']) {
							$expected = \account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS;
						} else {
							$expected = NULL;
						}

						if($eThirdPartyPosted->notEmpty()) {
							$this->assertEquals(0, \account\Account::model()->whereThirdParty($eThirdPartyPosted)->count(), $label.' : l\'associé posté n\'a pas de compte courant');
						}

						if($expected === NULL) {
							$this->assertEquals(NULL, $eCashStored['accountNumber'], $label.' : la ligne n\'a plus de compte, l\'export le déduit de son exercice');
						} else {
							$this->assertTrue(str_starts_with((string)$eCashStored['accountNumber'], $expected), $label.' : la ligne passe sous le '.$expected.', lu : '.$eCashStored['accountNumber']);
						}

					}

					// Par l'API, la liste ne construit pas le compte : l'apport ne peut pas passer chez un associé
					if($isIndividualAfter === FALSE) {

						$eRegister = $this->createRegisterOpen(hasAccounts: TRUE);
						$eCash = $this->createPrivateAt($eRegister, self::DATE_BEFORE);

						$properties = CashLib::getPropertiesUpdate('api')($eCash);

						$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').', API, du '.$legalCategoryBefore.' au '.$legalCategoryAfter;

						$this->assertFalse(in_array('accountNumber', $properties, TRUE), $label.' : la liste ne construit pas le compte');

						$fw = new \FailWatch();
						$eCash->build($properties, ['date' => self::DATE_AFTER] + $this->getInput());
						$this->assertTrue($fw->has('Cash::date.privateAccount'), $label.' : le déplacement est refusé, lu : '.json_encode($fw->get()));
						unset($fw);

					}

				}

			});

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
			$this->setHasVat($hasVatBefore);
		}

	}

	/** Un apport en brouillon, saisi comme le formulaire le saisit, l'associé choisi quand l'exercice le demande. */
	private function createPrivateAt(Register $eRegister, string $date): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'source' => Cash::PRIVATE,
			'type' => Cash::CREDIT,
			'date' => $date,
			'accountNumber' => NULL,
		]);

		CashLib::fill($eCash);

		$input = $this->getInput();

		if($eCash->requireAssociateAccount()) {
			$input['associate'] = $this->createThirdParty()['id'];
		}

		$fw = new \FailWatch();
		$eCash->build(CashLib::getPropertiesCreate()($eCash), $input);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('apport du décor refusé : '.json_encode($fw->get())));

		CashLib::create($eCash);

		return CashLib::getById($eCash['id']);

	}

	private function setAccountingModeFor(\financialYear\FinancialYear $eFinancialYear, string $accountingMode): void {

		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Les deux sens d'un changement de forme : celle de l'exercice, puis celle de la structure aujourd'hui. */
	private function getForms(): array {

		return [
			[\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, self::LEGAL_CATEGORY_COMPANY],
			[self::LEGAL_CATEGORY_COMPANY, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL],
		];

	}

	/**
	 * La forme de l'exercice s'écrit en base, dans la transaction : build() la lirait d'un formulaire d'exercice que le
	 * test ne joue pas. Celle d'aujourd'hui se pose sur une copie de la structure connectée, que le `finally` rend.
	 */
	private function setForms(\structure\Structure $eStructureConnected, int $legalCategoryFinancialYear, int $legalCategoryToday): void {

		\financialYear\FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['legalCategory' => $legalCategoryFinancialYear]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eStructureToday = clone $eStructureConnected;
		$eStructureToday['legalCategory'] = $legalCategoryToday;

		\structure\Structure::setConnected($eStructureToday);

	}

	/** Un apport plutôt qu'un prélèvement : le cahier du décor s'ouvre à zéro, qu'une sortie rendrait négatif. */
	private function newPrivate(Register $eRegister): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'source' => Cash::PRIVATE,
			'type' => Cash::CREDIT,
			'date' => \Clock::date(),
			'accountNumber' => NULL,
		]);

		CashLib::fill($eCash);

		// La date se construit seule, avant le reste, comme le formulaire de saisie la construit (`cash.p.php`)
		$fw = new \FailWatch();
		$eCash->build(['date'], ['date' => $eCash['date']]);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('date du décor refusée : '.json_encode($fw->get())));

		return $eCash;

	}

	private function getInput(array $input = []): array {

		return $input + [
			'type' => Cash::CREDIT,
			'amountIncludingVat' => 42.00,
			'description' => 'Apport en espèces du décor',
		];

	}

	private function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();

		$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => 'Associé de caisse du décor '.uniqid()]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	/** Le régime de l'exercice du jour, écrit en base comme le lit `RegisterLib::isCashReceiptsByDate()`. */
	private function setAccountingMode(string $accountingMode): void {

		\financialYear\FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
			]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
