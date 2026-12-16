<?php
namespace company;

/**
 * Le parcours de démarrage de la comptabilité : la création d'exercice par les deux tenues,
 * l'exclusion GAEC en onboarding (origin 'onboarding' de FinancialYearLib::getPropertiesCreate()),
 * la duplication d'un exercice onboardé par createUntilDate(), le cahier créé par défauts et le
 * rangement des codes INSEE.
 *
 * Tenue : le décor F1, une EARL tenue à l'engagement. Les exercices créés ici portent la forme
 * GAEC dans leurs propres valeurs (LEGAL_CATEGORY_GAEC), que lisent les checks gaecFormat et
 * associates : la forme juridique de la structure n'y entre pas.
 *
 * Les écritures de l'écran 1 (structure, configuration) vivent dans la base commune, que la
 * transaction du harnais ne couvre pas : elles ne sont pas jouées ici, seule leur logique pure
 * (matchLegalCategory) l'est.
 *
 * Lancement : dev/test package=company file=Onboarding
 */
class OnboardingTest extends \account\AccountingTest {

	const LEGAL_CATEGORY_GAEC = \structure\StructureSetting::CATEGORIE_GAEC;

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		\user\ConnectionLib::setOnline(new \user\User(['id' => 1]));

	}

	/**
	 * Libère les années à partir de cette date, dans la transaction du test : createUntilDate() ne
	 * travaille que sur le dernier exercice, et le décor occupe les années courantes. Suppression
	 * au model : c'est un arrangement d'état de test, rollbacké par le harnais, pas une écriture
	 * du produit.
	 */
	private function removeFinancialYearsFrom(string $date): void {

		\financialYear\FinancialYear::model()->whereStartDate('>=', $date)->delete();
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Les deux tenues sous les deux assujettissements. La création d'exercice ne lit pas hasVat :
	 * parcourir la matrice vérifie qu'aucune branche du régime ne se met à le supposer.
	 */
	public function testCreatesUnderEachRegime(): void {

		$year = 1920;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {

				$eFinancialYear = \financialYear\FinancialYearLib::createCashReceiptsYear($this->eStructure, self::LEGAL_CATEGORY_GAEC, $year.'-06-15');

				$this->assertEquals($year.'-01-01', $eFinancialYear['startDate'], 'livre : exercice calendaire');
				$this->assertEquals(\financialYear\FinancialYear::MICRO_BA, $eFinancialYear['taxSystem'], 'livre : micro-BA silencieux');
				$this->assertEquals(\financialYear\FinancialYear::CASH, $eFinancialYear['accountingType'], 'livre : trésorerie');

			} else {

				$eFinancialYear = \financialYear\FinancialYearLib::initializeFirst($this->eStructure, [
					'startDate' => $year.'-01-01',
					'endDate' => $year.'-12-31',
					'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
					'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
					'accountingType' => \financialYear\FinancialYear::CASH,
					'plan' => \financialYear\FinancialYear::AGRICULTURAL,
					'legalCategory' => self::LEGAL_CATEGORY_GAEC,
				], origin: 'onboarding');

				$this->assertEquals(\financialYear\FinancialYear::ACCOUNTING, $eFinancialYear['accountingMode'], 'réel : comptabilité complète forcée');
				$this->assertEquals(\financialYear\FinancialYear::CASH, $eFinancialYear['accountingType'], 'réel simplifié : la trésorerie choisie est gardée');

			}

			$eSaved = \financialYear\FinancialYearLib::getByDate($year.'-06-15');
			$this->assertEquals(NULL, $eSaved['gaecFormat'], 'GAEC onboardé : gaecFormat différé');
			$this->assertEquals(NULL, $eSaved['associates'], 'GAEC onboardé : associates différé');

			$year += 2;

		});

	}

	/**
	 * Le mécanisme de l'exclusion : build() construit toute la liste, postée ou non, donc la liste
	 * complète refuse un GAEC sans ses champs, et la liste d'onboarding l'accepte. Les deux sens
	 * sont testés, sinon un origin ignoré rendrait le premier assert vert pour la mauvaise raison.
	 */
	public function testGaecChecksFollowOrigin(): void {

		$input = [
			'startDate' => '1950-01-01',
			'endDate' => '1950-12-31',
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'accountingType' => \financialYear\FinancialYear::CASH,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'legalCategory' => self::LEGAL_CATEGORY_GAEC,
			'eStructure' => $this->eStructure,
		];

		$fw = new \FailWatch();
		new \financialYear\FinancialYear()->build(\financialYear\FinancialYearLib::getPropertiesCreate(), $input);
		$this->assertTrue($fw->ko(), 'liste complète : GAEC sans gaecFormat/associates refusé');

		$fw = new \FailWatch();
		new \financialYear\FinancialYear()->build(\financialYear\FinancialYearLib::getPropertiesCreate('onboarding'), $input);
		$this->assertTrue($fw->ok(), 'liste onboarding : GAEC accepté sans gaecFormat/associates');

	}

	/**
	 * La création automatique de l'exercice suivant (une recette datée d'une autre année) ne casse
	 * pas pour un GAEC sorti de l'onboarding : createUntilDate() recopie ses NULL par la même liste
	 * réduite. C'était le point 1 de la 2e passe de l'architecte sur le plan.
	 */
	public function testCreateUntilDateAfterOnboardedGaec(): void {

		$this->removeFinancialYearsFrom(date('Y', strtotime('-1 year')).'-01-01');

		$previousYear = (int)date('Y') - 1;

		\financialYear\FinancialYearLib::createCashReceiptsYear($this->eStructure, self::LEGAL_CATEGORY_GAEC, $previousYear.'-06-01');

		$eFinancialYear = \financialYear\FinancialYearLib::createUntilDate(date('Y').'-06-01');

		$this->assertTrue($eFinancialYear->notEmpty(), 'l\'exercice suivant est créé');
		$this->assertEquals(date('Y').'-01-01', $eFinancialYear['startDate'], 'exercice calendaire suivant');
		$this->assertEquals(NULL, $eFinancialYear['gaecFormat'], 'gaecFormat reste différé');
		$this->assertEquals(NULL, $eFinancialYear['associates'], 'associates reste différé');

	}

	/**
	 * Le pendant : un GAEC classique, dont l'exercice porte ses valeurs, les garde à la
	 * duplication. Sans ce test, une exclusion inconditionnelle dans createUntilDate() serait
	 * passée inaperçue.
	 */
	public function testCreateUntilDateKeepsClassicGaecValues(): void {

		$this->removeFinancialYearsFrom(date('Y', strtotime('-1 year')).'-01-01');

		$previousYear = (int)date('Y') - 1;

		\financialYear\FinancialYearLib::initializeFirst($this->eStructure, [
			'startDate' => $previousYear.'-01-01',
			'endDate' => $previousYear.'-12-31',
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS,
			'accountingType' => \financialYear\FinancialYear::CASH,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'legalCategory' => self::LEGAL_CATEGORY_GAEC,
			'gaecFormat' => \financialYear\FinancialYear::TOTAL,
			'associates' => 3,
		]);

		$eFinancialYear = \financialYear\FinancialYearLib::createUntilDate(date('Y').'-06-01');

		$this->assertTrue($eFinancialYear->notEmpty(), 'l\'exercice suivant est créé');
		$this->assertEquals(\financialYear\FinancialYear::TOTAL, $eFinancialYear['gaecFormat'], 'gaecFormat recopié');
		$this->assertEquals(3, $eFinancialYear['associates'], 'associates recopié');

	}

	/**
	 * Le geste caisse de l'écran 3 : un cahier créé sans formulaire, espèces, comptabilisation
	 * selon la tenue, compte de caisse du plan. createRegister() rend le cahier existant s'il y en
	 * a un : la création ne s'observe que sur un décor qui n'en porte aucun, puis l'idempotence est
	 * vérifiée sur un second appel. Le jour est figé dans l'exercice 2026, que createRegister() lit
	 * à la date du jour.
	 */
	public function testCreatesRegisterWithDefaults(): void {

		$this->setClock('2026-06-15 10:00:00');

		$this->assertEquals(0, \cash\Register::model()->count(), 'le décor ne porte aucun cahier');

		$eRegister = OnboardingLib::createRegister($this->eStructure);

		$this->assertTrue($eRegister->notEmpty(), 'un cahier est créé');
		$this->assertTrue($eRegister['hasAccounts'], 'comptabilisation active : l\'exercice courant est en comptabilité complète');
		$this->assertTrue(str_starts_with($eRegister['accountNumber'], \account\AccountSetting::CASH_ACCOUNT_CLASS), 'compte de la classe caisse');

		$eRegisterSecond = OnboardingLib::createRegister($this->eStructure);

		$this->assertEquals($eRegister['id'], $eRegisterSecond['id'], 'un second geste rend le même cahier');
		$this->assertEquals(1, \cash\Register::model()->count(), 'aucun doublon');

	}

	/**
	 * Au livre des recettes aussi, le cahier prend un compte à lui plutôt que la caisse du plan.
	 */
	public function testCreatesRegisterWithItsAccountAtCashReceipts(): void {

		$this->setClock('2026-06-15 10:00:00');

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2026'), ['accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eRegister = OnboardingLib::createRegister($this->eStructure);

		$this->assertTrue($eRegister['hasAccounts'], 'le cahier tient son compte');
		$this->assertTrue(str_starts_with($eRegister['accountNumber'], \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS), 'un sous-compte de caisse');
		$this->assertTrue($eRegister['accountNumber'] !== \account\AccountLabelLib::pad(\account\AccountSetting::CASH_SUB_ACCOUNT_CLASS), 'et non la caisse du plan');

	}

	/**
	 * L'étape 1 date la réponse sur la TVA du 1er janvier. Un premier exercice qui commence avant
	 * reçoit la même réponse à son début, sinon ses premiers mois se liraient « non renseigné ».
	 * L'historique vit dans la base commune, que la transaction du harnais couvre aussi (même
	 * connexion).
	 */
	public function testFirstFinancialYearGetsTheVatAnswer(): void {

		\structure\Configuration::model()->whereStructure($this->eStructure)->update(['hasVat' => TRUE]);
		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->whereField('hasVat')->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', TRUE, '2026-01-01');

		OnboardingLib::createHasVatHistoryForFirstFinancialYear($this->eStructure, new \financialYear\FinancialYear(['startDate' => '2025-07-01']));

		$this->assertEquals(TRUE, \structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', '2025-08-01'), 'la réponse vaut dès le début de l\'exercice');
		$this->assertEquals(NULL, \structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', '2025-06-30'), 'et rien avant');

		OnboardingLib::createHasVatHistoryForFirstFinancialYear($this->eStructure, new \financialYear\FinancialYear(['startDate' => '2026-03-01']));

		$this->assertEquals(2, \structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->whereField('hasVat')->count(), 'un exercice déjà couvert n\'écrit rien');

		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->whereField('hasVat')->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', FALSE, '2019-01-01');
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', TRUE, '2026-01-01');

		OnboardingLib::createHasVatHistoryForFirstFinancialYear($this->eStructure, new \financialYear\FinancialYear(['startDate' => '2025-01-01']));

		$this->assertEquals(TRUE, \structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', '2025-03-01'), 'la réponse prime sur une ligne plus ancienne de valeur contraire');
		$this->assertEquals(FALSE, \structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', '2024-12-31'), 'qui garde les dates d\'avant l\'exercice');

		\structure\Configuration::model()->whereStructure($this->eStructure)->update(['hasVat' => NULL]);
		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->whereField('hasVat')->delete();

		OnboardingLib::createHasVatHistoryForFirstFinancialYear($this->eStructure, new \financialYear\FinancialYear(['startDate' => '2025-07-01']));

		$this->assertFalse(\structure\ConfigurationHistoryLib::hasHistory($this->eStructure, 'hasVat'), 'une structure sans réponse n\'écrit rien');

	}

	/**
	 * Une réponse corrigée à l'étape 1 remplace la précédente, datée du même 1er janvier, et ce qui la suit : l'écran
	 * n'a pas la case qui confirme un changement antidaté dans les réglages de TVA, et la refuser laisserait la
	 * structure sans issue.
	 */
	public function testACorrectedVatAnswerReplacesThePreviousOne(): void {

		$this->setClock('2026-10-18 10:00:00');

		// Hors Lib : le décor veut le réglage et l'historique d'une réponse déjà donnée, sans passer par l'écriture
		// qu'il éprouve. La transaction de la méthode l'emporte.
		\structure\Configuration::model()->whereStructure($this->eStructure)->update(['hasVat' => TRUE]);
		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->whereField('hasVat')->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', TRUE, '2026-01-01');
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', TRUE, '2026-06-01');

		$eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId($this->eStructure['id'])->get();

		$_POST = [
			'siret' => $eStructure['siret'],
			'legalName' => $eStructure['legalName'],
			'legalCity' => $eStructure['legalCity'],
			'legalCategory' => $eStructure['legalCategory'],
			'hasVat' => '0',
			'hasVatEffectiveAt' => '2026-01-01',
		];

		$fw = new \FailWatch();

		OnboardingLib::updateStructure($eStructure, $_POST);

		$_POST = [];

		$this->assertTrue($fw->ok(), 'la réponse corrigée passe, lu : '.json_encode($fw->get()));
		$this->assertEquals(FALSE, \structure\ConfigurationLib::readByStructure($eStructure)['hasVat'], 'le réglage change');
		$this->assertEquals(
			[['2026-01-01', FALSE]],
			\structure\ConfigurationHistory::model()
				->select('effectiveAt', 'value')
				->whereStructure($this->eStructure)
				->whereField('hasVat')
				->whereOverwrittenBy(NULL)
				->getCollection()
				->makeArray(fn($eConfigurationHistory) => [$eConfigurationHistory['effectiveAt'], $eConfigurationHistory['value']['hasVat']]),
			'la réponse de l\'année remplace la précédente et ce qui la suit'
		);
		$this->assertEquals(
			['2026-01-01', '2026-06-01'],
			\structure\ConfigurationHistory::model()
				->whereStructure($this->eStructure)
				->whereField('hasVat')
				->whereOverwrittenBy('2026-01-01')
				->sort(['effectiveAt' => SORT_ASC])
				->getColumn('effectiveAt'),
			'les réponses remplacées restent dans l\'historique, écrasées'
		);

	}

	/**
	 * L'écran 2 revisité sur un exercice sans écriture : la tenue se change dans les deux sens, et
	 * les journaux que le livre des recettes masque reviennent avec la comptabilité complète. Le
	 * régime suit la tenue : un livre des recettes repart au micro-BA, que l'écran ne poste pas.
	 * L'exercice sans écriture tient seul : la règle des écritures est celle de
	 * `FinancialYearLib::getPropertiesUpdate()`, déjà éprouvée par le panneau de l'exercice.
	 */
	public function testUpdateFinancialYearWhileEmpty(): void {

		$year = 1900;

		// Sans build() : le décor veut un journal de la structure affiché, que le livre des recettes masquera,
		// et rien de ce qu'un formulaire vérifierait n'est éprouvé ici
		\journal\JournalCodeLib::create(new \journal\JournalCode([
			'name' => 'Journal de la structure',
			'code' => 'TST',
			'isCustom' => TRUE,
			'isDisplayed' => TRUE,
		]));

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			$year++;

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {

				$eFinancialYear = \financialYear\FinancialYearLib::createCashReceiptsYear($this->eStructure, self::LEGAL_CATEGORY_GAEC, $year.'-06-15');
				$inputs = [
					['accountingMode' => \financialYear\FinancialYear::ACCOUNTING, 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'accountingType' => \financialYear\FinancialYear::ACCRUAL],
					['accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS],
				];

			} else {

				$eFinancialYear = \financialYear\FinancialYearLib::initializeFirst($this->eStructure, [
					'startDate' => $year.'-01-01',
					'endDate' => $year.'-12-31',
					'taxSystem' => \financialYear\FinancialYear::BA_REEL_NORMAL,
					'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
					'accountingType' => \financialYear\FinancialYear::ACCRUAL,
					'plan' => \financialYear\FinancialYear::AGRICULTURAL,
					'legalCategory' => self::LEGAL_CATEGORY_GAEC,
				], origin: 'onboarding');
				$inputs = [
					['accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS],
					['accountingMode' => \financialYear\FinancialYear::ACCOUNTING, 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'accountingType' => \financialYear\FinancialYear::CASH],
				];

			}

			foreach($inputs as $input) {

				OnboardingLib::updateFinancialYear(\financialYear\FinancialYearLib::getById($eFinancialYear['id']), $input);

				$eFinancialYearUpdated = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);
				$isCashReceipts = ($input['accountingMode'] === \financialYear\FinancialYear::CASH_RECEIPTS);

				$this->assertEquals($input['accountingMode'], $eFinancialYearUpdated['accountingMode'], $year.' : la tenue est changée');
				$this->assertEquals($input['taxSystem'] ?? \financialYear\FinancialYear::MICRO_BA, $eFinancialYearUpdated['taxSystem'], $year.' : le régime suit la tenue');
				$this->assertEquals($input['accountingType'] ?? \financialYear\FinancialYear::CASH, $eFinancialYearUpdated['accountingType'], $year.' : le type suit la tenue');
				$this->assertEquals($year.'-01-01', $eFinancialYearUpdated['startDate'], $year.' : les dates restent');

				$cJournalCode = \journal\JournalCode::model()
					->select(['code', 'isDisplayed'])
					->getCollection(index: 'code');

				$this->assertEquals($isCashReceipts === FALSE, $cJournalCode['TST']['isDisplayed'], $year.' : le journal de la structure suit la tenue');
				$this->assertTrue($cJournalCode[\journal\JournalSetting::JOURNAL_CODE_SELL]['isDisplayed'], $year.' : le journal de vente reste affiché');
				$this->assertFalse($cJournalCode[\journal\JournalSetting::JOURNAL_CODE_CASH]['isDisplayed'], $year.' : le journal de caisse, livré masqué, le reste');

			}

		});

	}

	/**
	 * Un réel dont l'impôt a été choisi au panneau de l'exercice, ramené au livre des recettes par
	 * l'écran 2 : le micro-BA que l'écran impose ne porte pas d'impôt (`incomeTax.micro`), et l'écran ne
	 * le montre pas. L'impôt part avec le réel au lieu de bloquer l'écran sur un champ qu'il n'a pas.
	 */
	public function testUpdateFinancialYearToCashReceiptsDropsIncomeTax(): void {

		$year = 1960;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			$year++;

			$eFinancialYear = \financialYear\FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
				'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
				'accountingType' => \financialYear\FinancialYear::ACCRUAL,
				'plan' => \financialYear\FinancialYear::AGRICULTURAL,
				'legalCategory' => self::LEGAL_CATEGORY_GAEC,
			], origin: 'onboarding');

			// Le geste du panneau de l'exercice (`doUpdateIncomeTax`)
			$eFinancialYear = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);
			$eFinancialYear['eOld'] = clone $eFinancialYear;
			$eFinancialYear['nOperation'] = 0;

			$fw = new \FailWatch();
			$eFinancialYear->build(['incomeTax'], ['incomeTax' => \financialYear\FinancialYear::IR]);
			$fw->validate();

			\financialYear\FinancialYearLib::update($eFinancialYear, ['incomeTax']);

			OnboardingLib::updateFinancialYear(\financialYear\FinancialYearLib::getById($eFinancialYear['id']), ['accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS]);

			$eFinancialYearUpdated = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

			$this->assertEquals(\financialYear\FinancialYear::CASH_RECEIPTS, $eFinancialYearUpdated['accountingMode'], $year.' : la tenue est changée');
			$this->assertEquals(\financialYear\FinancialYear::MICRO_BA, $eFinancialYearUpdated['taxSystem'], $year.' : le régime passe au micro-BA');
			$this->assertEquals(NULL, $eFinancialYearUpdated['incomeTax'], $year.' : le micro ne garde pas l\'impôt du réel');

		});

	}

	/**
	 * L'étape où reprendre le parcours. Le cas « étape 2 » (structure prête sans exercice) n'est
	 * pas joué : il demanderait de fabriquer les fonctionnalités d'une structure, et leur lecture par
	 * `conf()` est déjà celle du produit.
	 */
	public function testStep(): void {

		$eStructureBare = new \structure\Structure(['legalCategory' => NULL]);
		$this->assertEquals(OnboardingLib::STEP_STRUCTURE, OnboardingLib::getStep($eStructureBare), 'sans forme juridique : étape 1');

		$eStructureFull = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get();

		$this->assertEquals(OnboardingLib::STEP_MONEY, OnboardingLib::getStep($eStructureFull), 'structure complète : étape 3');

		$this->assertFalse(OnboardingLib::isMoneyStepDone($eStructureFull), 'ni écriture, ni banque, ni caisse : étape 3 à faire');
		OnboardingLib::createRegister($this->eStructure);
		$this->assertTrue(OnboardingLib::isMoneyStepDone($eStructureFull), 'un cahier de caisse : étape 3 faite');

		// Mutation en mémoire seulement : le parcours exige le SIRET d'une structure française,
		// quel que soit son statut légal (« on a forcément un SIREN », 2026-09-01).
		$eStructureFull['siret'] = NULL;
		$this->assertEquals(OnboardingLib::STEP_STRUCTURE, OnboardingLib::getStep($eStructureFull), 'française sans SIRET : retenue à l\'étape 1');

	}

	/** CL-105 : désactiver son seul compte bancaire ne ramène pas au parcours de démarrage. */
	public function testMoneyStepKeepsDeactivatedAccount(): void {

		$eStructureFull = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get();

		if($this->assertDecorPresent(OnboardingLib::isMoneyStepDone($eStructureFull) === FALSE, 'une structure sans écriture, ni banque, ni caisse') === FALSE) {
			return;
		}

		$eBankAccount = \bank\BankFixtureTest::createBankAccount();
		$eBankAccount = \bank\BankAccountLib::getById($eBankAccount['id']);

		// Sans `build()` : la désactivation d'un compte dont aucune opération n'est liée serait refusée,
		// ce cas ne porte que sur ce que le parcours lit
		$eBankAccount['status'] = \bank\BankAccount::INACTIVE;
		\bank\BankAccountLib::update($eBankAccount, ['status']);

		$this->assertTrue(OnboardingLib::isMoneyStepDone($eStructureFull), 'un compte désactivé : étape 3 faite');

		$eBankAccount['status'] = \bank\BankAccount::INITIALIZING;
		\bank\BankAccountLib::update($eBankAccount, ['status']);

		$this->assertFalse(OnboardingLib::isMoneyStepDone($eStructureFull), 'une connexion jamais aboutie : étape 3 à faire');

	}

	/**
	 * La demande d'aide comptable est une route de structure (`/@/company/accountingHelp`) : elle ne
	 * répond que sous le préfixe de la structure, et l'adresse en `?structure=` rend une 404.
	 */
	public function testMoneyHistoryLinksToTheStructureRoute(): void {

		$eStructureFull = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get();

		if($this->assertDecorPresent($eStructureFull->acceptRealService(), 'une structure qui accepte un service réel') === FALSE) {
			return;
		}

		$eFinancialYear = new \financialYear\FinancialYear(['accountingMode' => \financialYear\FinancialYear::ACCOUNTING]);

		// Posé par la page, `accounting/company/page/public.p.php`, que le test ne traverse pas.
		$eStructureFull['hasAccountingHelp'] = FALSE;

		$h = new \ReflectionMethod(OnboardingUi::class, 'getStepMoneyHistory')->invoke(new OnboardingUi(), $eStructureFull, $eFinancialYear, new AccountingHelp());

		$url = \structure\StructureUi::urlBase($eStructureFull).'/company/accountingHelp?origin='.OnboardingLib::ORIGIN;

		$this->assertTrue(str_contains($h, 'href="'.$url.'"'), 'le dépôt des documents mène à la route de la structure');
		$this->assertFalse(str_contains($h, '/company/accountingHelp?structure='), 'aucune adresse en ?structure= vers la demande');

	}

	/**
	 * Une structure hors France pour les tests du parcours (lot hors-france, direction B) : id
	 * volontairement inexistant en base — les chemins qui échouent n'écrivent rien, et le chemin
	 * accepté d'updateStructure() met à jour zéro ligne. legalCountry est un élément délégué :
	 * un id hors de la liste France suffit, le pays réel n'importe pas.
	 */
	private function getStructureAbroad(): \structure\Structure {

		$eStructure = new \structure\Structure([
			'id' => 999999999,
			'name' => 'Ferme du Bocage',
			'isLegal' => TRUE,
			'legalCountry' => new \user\Country(['id' => 21]),
			'legalName' => NULL,
			'legalCity' => NULL,
			'siret' => NULL,
			'legalCategory' => NULL,
			'legalStreet1' => NULL,
			'legalStreet2' => NULL,
			'legalPostcode' => NULL,
		]);

		// getStep() lit les fonctionnalités, que l'id inexistant rend à leurs défauts
		$eStructure->conf(\structure\Feature::class)['hasFinancialYears'] = FALSE;

		return $eStructure;

	}

	/**
	 * Hors France, getStep() n'exige pas le SIRET : les informations légales (nom, commune), la
	 * forme juridique et la réponse sur la TVA suffisent à passer l'étape 1. Le pendant français est
	 * testé dans testStep().
	 *
	 * La configuration de la structure fictive s'insère dans la transaction du test, que tearDown()
	 * annule. conf() la mémoïse à la première lecture : la réponse se pose ensuite sur l'élément
	 * mémoïsé, sans relire la base.
	 */
	public function testStepAbroad(): void {

		$eStructureAbroad = $this->getStructureAbroad();

		$this->assertEquals(OnboardingLib::STEP_STRUCTURE, OnboardingLib::getStep($eStructureAbroad), 'hors France sans rien : étape 1');

		$eStructureAbroad['legalName'] = 'Ferme du Bocage SRL';
		$eStructureAbroad['legalCity'] = 'Bastogne';
		$eStructureAbroad['legalCategory'] = 9999;

		// Une structure de production naît sans réponse sur la TVA
		$eStructureAbroad['type'] = \structure\Structure::PRODUCER;
		\structure\ConfigurationLib::createForStructure($eStructureAbroad);

		$this->assertEquals(OnboardingLib::STEP_STRUCTURE, OnboardingLib::getStep($eStructureAbroad), 'hors France complète sans réponse sur la TVA : retenue à l\'étape 1');

		$eStructureAbroad->conf()['hasVat'] = FALSE;

		$this->assertEquals(OnboardingLib::STEP_FINANCIAL_YEAR, OnboardingLib::getStep($eStructureAbroad), 'hors France complète sans SIRET : étape 2');

	}

	/**
	 * L'étape 1 hors France exige l'adresse complète : le callback legalCity.empty du module lève
	 * legalStreet1.empty et legalPostcode.empty quand l'élément ne les porte pas, et
	 * updateStructure() s'arrête avant toute écriture.
	 */
	public function testUpdateStructureAbroadRequiresAddress(): void {

		$eStructureAbroad = $this->getStructureAbroad();

		$fw = new \FailWatch();

		OnboardingLib::updateStructure($eStructureAbroad, [
			'legalName' => 'Ferme du Bocage SRL',
			'legalCity' => 'Bastogne',
			'legalCategory' => 9999,
		]);

		$this->assertTrue($fw->ko(), 'hors France sans adresse : refusé');
		$this->assertEquals(FALSE, \structure\Configuration::model()->whereStructure($eStructureAbroad)->exists(), 'aucune configuration écrite');

	}

	/**
	 * Le check du build de Structure borne la forme juridique aux 12 valeurs du produit : un POST
	 * forgé dans les bornes du schéma (1000-9999) mais hors liste cassait l'affichage du parcours
	 * (défaut 4 du relecteur). Les deux sens sont testés.
	 */
	public function testLegalCategoryBoundedToProductValues(): void {

		$fw = new \FailWatch();
		new \structure\Structure(['isLegal' => FALSE])->build(['legalCategory'], ['legalCategory' => 1234]);
		$this->assertTrue($fw->ko(), 'code dans les bornes du schéma mais hors liste : refusé');

		$fw = new \FailWatch();
		new \structure\Structure(['isLegal' => FALSE])->build(['legalCategory'], ['legalCategory' => self::LEGAL_CATEGORY_GAEC]);
		$this->assertTrue($fw->ok(), 'code de la liste : accepté');

	}

	/**
	 * Le rangement d'un code INSEE sur les valeurs du produit : exact, par famille fermée
	 * (54xx, 55xx, 57xx), 9999 sinon. Les familles à plusieurs représentants (65xx) ne se
	 * devinent pas : une SCI 6540 rangée « par famille » deviendrait GAEC.
	 */
	public function testMatchLegalCategory(): void {

		$this->assertEquals(6533, \structure\StructureLib::matchLegalCategory('6533'), 'code exact');
		$this->assertEquals(5710, \structure\StructureLib::matchLegalCategory('5720'), 'SASU rangée SAS');
		$this->assertEquals(5410, \structure\StructureLib::matchLegalCategory('5499'), 'SARL variante rangée SARL');
		$this->assertEquals(9999, \structure\StructureLib::matchLegalCategory('5699'), 'famille 56 hors liste blanche');
		$this->assertEquals(9999, \structure\StructureLib::matchLegalCategory('6540'), 'SCI : jamais rangée dans la famille 65');
		$this->assertEquals(NULL, \structure\StructureLib::matchLegalCategory(NULL), 'nature absente');
		$this->assertEquals(NULL, \structure\StructureLib::matchLegalCategory('12'), 'nature mal formée');

	}

}
?>
