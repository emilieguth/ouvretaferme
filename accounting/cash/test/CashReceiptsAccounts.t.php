<?php
namespace cash;

/**
 * Au livre des recettes, le cahier de caisse ne demande aucun numéro de compte, ni sur lui-même ni
 * sur ses lignes, et l'import prend ceux du plan (brief de l'onboarding au livre, RO2 et RO3) :
 * vente manuelle en 70, achat manuel en 60, « Autre » au débit en 60 quand rien ne l'a classée en
 * investissement (arbitrage du 2026-11-09). Une recette « Autre » n'a pas de compte d'office, rien ne la rangeant entre une vente
 * et une cession. L'apport, le retrait et l'écart prennent ceux que FecCashLib écrit déjà (108 ou 455,
 * 658 ou 758 ; arbitrage du 21/10/2026).
 *
 * Un cahier qui porte ses numéros (`hasAccounts`) les garde en base au livre, et les retrouve quand
 * l'exercice passe au réel.
 *
 * Sur F1, exercice 2026 passé au régime du cas.
 *
 * Lancement : dev/test package=cash file=CashReceiptsAccounts
 */
class CashReceiptsAccountsTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testRegisterAccountsFollowRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			$eRegister = $this->createRegister(hasAccounts: TRUE);

			$this->assertEquals($isCashReceipts === FALSE, $eRegister->usesAccounts(\Clock::date()), $label.', le cahier tient ses numéros');
			$this->assertEquals($isCashReceipts === FALSE, RegisterLib::acceptAccounts($eRegister), $label.', le formulaire du cahier montre ses numéros');
			$this->assertEquals($isCashReceipts === FALSE, RegisterLib::acceptAccounts(new Register(), 'preaccounting'), $label.', y compris depuis la précomptabilité');
			$this->assertEquals($isCashReceipts === FALSE, in_array('hasAccounts', RegisterLib::getPropertiesUpdate()($eRegister)), $label.', hasAccounts construit à la modification');

			foreach([Cash::SELL_MANUAL, Cash::BUY_MANUAL] as $source) {
				$this->assertEquals($isCashReceipts === FALSE, $this->getCash($eRegister, $source, Cash::DEBIT)->requireAccount(), $label.', compte exigé sur '.$source.' au débit');
			}

			// « Autre » demande sa nature au livre, dans les deux sens (CashReceiptsOtherDebit pour la sortie)
			$this->assertTrue($this->getCash($eRegister, Cash::OTHER, Cash::DEBIT)->requireAccount(), $label.', une sortie « Autre » garde son compte exigé');
			$this->assertTrue($this->getCash($eRegister, Cash::OTHER, Cash::CREDIT)->requireAccount(), $label.', une recette « Autre » garde son compte exigé');

		});

	}

	/**
	 * Le cas arbitré : le livre suspend les numéros sans les effacer.
	 */
	public function testRegisterGetsAccountsBackWhenLeavingCashReceipts(): void {

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		$eRegister = $this->createRegister(hasAccounts: TRUE);

		$this->assertFalse($this->getCash($eRegister, Cash::SELL_MANUAL, Cash::CREDIT)->requireAccount(), 'au livre, aucun compte exigé');

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE);

		$eRegister = RegisterLib::getById($eRegister['id']);

		$this->assertTrue($eRegister['hasAccounts'], 'hasAccounts reste en base');
		$this->assertEquals(self::ACCOUNT_REGISTER, $eRegister['accountNumber'], 'le numéro de caisse reste en base');
		$this->assertEquals(self::ACCOUNT_REGISTER_BANK, $eRegister['bankAccountNumber'], 'le numéro de banque reste en base');
		$this->assertTrue($this->getCash($eRegister, Cash::SELL_MANUAL, Cash::CREDIT)->requireAccount(), 'au réel, le compte est de nouveau exigé');

	}

	/**
	 * Une structure qui ouvre sa comptabilité choisit les numéros de son cahier avant sa première écriture
	 * (défaut signalé le 09/12 : le panneau du cahier ne montrait que sa couleur). Le livre des recettes reste
	 * sans numéro, et une structure sans exercice ne tient pas de comptabilité, donc pas de numéros non plus.
	 */
	public function testAccountsWithoutOperations(): void {

		// Sans le Lib : le journal se vide le temps de la transaction du test, que tearDown() annule
		\journal\Operation::model()->whereId('>', 0)->delete();

		if($this->assertDecorPresent(\journal\OperationLib::hasOperations() === FALSE, 'une structure en comptabilité sans aucune écriture') === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			$eRegister = $this->createRegister();

			$this->assertEquals($isCashReceipts === FALSE, RegisterLib::acceptAccounts(new Register()), $label.', la création d\'un cahier montre ses numéros');
			$this->assertEquals($isCashReceipts === FALSE, in_array('accountNumber', RegisterLib::getPropertiesCreate()(new Register())), $label.', et les poste');
			$this->assertEquals($isCashReceipts === FALSE, RegisterLib::acceptAccounts($eRegister), $label.', le paramétrage d\'un cahier sans numéros les montre');
			$this->assertEquals($isCashReceipts === FALSE, in_array('accountNumber', RegisterLib::getPropertiesUpdate()($eRegister)), $label.', et les poste');
			$this->assertEquals($isCashReceipts === FALSE, in_array('hasAccounts', RegisterLib::getPropertiesUpdate()($eRegister)), $label.', le choix de tenir ses numéros compris');

		});

		$eStructureConnected = \structure\Structure::getConnected();

		$eStructureWithoutAccounting = clone $eStructureConnected;
		$eStructureWithoutAccounting->conf(\structure\Feature::class)['hasFinancialYears'] = FALSE;

		\structure\Structure::setConnected($eStructureWithoutAccounting);

		try {
			$this->assertFalse(RegisterLib::acceptAccounts(new Register()), 'sans exercice, la création d\'un cahier ne montre aucun numéro');
		} finally {
			\structure\Structure::setConnected($eStructureConnected);
			\structure\FeatureLib::forget($eStructureConnected);
		}

	}

	/**
	 * Une ligne saisie après le dernier exercice suit le dernier exercice.
	 */
	public function testDateAfterLastFinancialYearFollowsIt(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getLastFinancialYear();

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$date = date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 DAY'));

		$this->assertTrue(\financialYear\FinancialYearLib::getFinancialYearForDate($date, new \Collection())->empty(), 'aucun exercice ne couvre le '.$date);

		$eRegister = $this->createRegister(hasAccounts: TRUE);

		$this->assertFalse($eRegister->usesAccounts($date), 'le cahier ne tient pas ses numéros après le dernier exercice au livre');
		$this->assertFalse($this->getCash($eRegister, Cash::SELL_MANUAL, Cash::CREDIT, $date)->requireAccount(), 'aucun compte exigé après le dernier exercice au livre');

	}

	/**
	 * Ce qui change au livre est ce qui est exigé, pas ce que la ligne porte : un brouillon d'un cahier
	 * à numéros se supprime comme avant.
	 */
	public function testDraftStaysDeletableAtCashReceipts(): void {

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		$eRegister = $this->createRegisterOpen(hasAccounts: TRUE);

		$eCash = new Cash([
			'register' => $eRegister,
			'source' => Cash::SELL_MANUAL,
			'type' => Cash::CREDIT,
			'date' => \Clock::date(),
			'amountIncludingVat' => 12.0,
			'amountExcludingVat' => 12.0,
			'vat' => 0.0,
			'vatRate' => 0.0,
			'description' => 'Vente',
		]);

		CashLib::create($eCash);

		$eCash = CashLib::getById($eCash['id']);

		$this->assertEquals(Cash::DRAFT, $eCash['status'], 'la ligne est un brouillon');
		$this->assertTrue($eCash->acceptDelete(), 'le brouillon se supprime au livre');

	}

	public function testImportAccountFollowsRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			$eFinancialYear = $this->financialYearByYear('2026');

			// Un cahier sans numéro, comme celui que crée l'onboarding au livre
			$eRegister = $this->createRegister();

			$expected = [
				[Cash::SELL_MANUAL, Cash::CREDIT, (string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS],
				[Cash::BUY_MANUAL, Cash::DEBIT, (string)\account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS],
				[Cash::OTHER, Cash::DEBIT, CashSetting::CASH_RECEIPTS_EXPENSE_CLASS],
				[Cash::OTHER, Cash::CREDIT, NULL],
				[Cash::PRIVATE, Cash::CREDIT, ($eFinancialYear['legalCategory'] === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL) ? (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS : \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS],
				[Cash::BALANCE, Cash::DEBIT, \account\AccountSetting::CHARGES_OTHER_CLASS],
				[Cash::BALANCE, Cash::CREDIT, \account\AccountSetting::PRODUCT_OTHER_CLASS],
			];

			foreach($expected as [$source, $type, $accountNumber]) {

				$eCash = $this->getCash($eRegister, $source, $type);

				$accountNumber = $isCashReceipts ? $accountNumber : NULL;

				$this->assertEquals($accountNumber, $eCash->getAccountingImportAccount($eFinancialYear), $label.', compte d\'import de '.$source.' au '.$type);
				$this->assertEquals($accountNumber !== NULL, $eCash->acceptAccountingImport(), $label.', '.$source.' au '.$type.' importable');

			}

			$eCash = $this->getCash($eRegister, Cash::SELL_MANUAL, Cash::CREDIT);
			$eCash['accountNumber'] = '7011';

			$this->assertEquals('7011', $eCash->getAccountingImportAccount($eFinancialYear), $label.', le compte de la ligne prime');

		});

	}

	/**
	 * L'apport et le retrait vont au compte de l'exploitant pour une entreprise individuelle, au compte
	 * courant d'associé pour une société, les deux formes posées ici quelle que soit celle de F1.
	 */
	public function testPrivateAccountFollowsLegalCategory(): void {

		$eCash = new Cash(['source' => Cash::PRIVATE, 'type' => Cash::CREDIT]);

		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1, 'plan' => \financialYear\FinancialYear::AGRICULTURAL, 'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL]);
		$this->assertEquals((string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, $eCash->getPrivateAccount($eFinancialYear), 'entreprise individuelle, compte de l\'exploitant');

		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1, 'plan' => \financialYear\FinancialYear::AGRICULTURAL, 'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL]);
		$this->assertEquals(\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS, $eCash->getPrivateAccount($eFinancialYear), 'société, compte courant d\'associé');

		// Une forme hors de l'entreprise individuelle et des sociétés (`CashSetting::SOCIETY_LEGAL_CATEGORIES`)
		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1, 'plan' => \financialYear\FinancialYear::AGRICULTURAL, 'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE]);
		$this->assertEquals(NULL, $eCash->getPrivateAccount($eFinancialYear), 'autre forme, aucun compte');

		$this->assertEquals(NULL, $eCash->getPrivateAccount(new \financialYear\FinancialYear()), 'sans exercice, aucun compte');

	}

	/**
	 * Ce que l'import écrit, et non seulement ce qu'il accepte : une vente manuelle d'un cahier sans
	 * numéro sort au livre en 70 contre la caisse du plan, et reste en attente de compte au réel.
	 */
	public function testImportWritesPlanAccounts(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			[$accounts, $reasons] = $this->importSale($this->createRegisterOpen());

			$hasProduct = (array_find($accounts, fn(string $account) => str_starts_with($account, (string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS)) !== NULL);
			$hasCash = (array_find($accounts, fn(string $account) => str_starts_with($account, \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS)) !== NULL);

			$this->assertEquals($isCashReceipts, $hasProduct, $label.', la vente sort en 70');
			$this->assertEquals($isCashReceipts, $hasCash, $label.', contre la caisse du plan');
			$this->assertEquals($isCashReceipts === FALSE, isset($reasons[\preaccounting\FecLib::MISSING_CASH_ACCOUNT]), $label.', compte manquant signalé hors du livre seulement');

		});

	}

	/**
	 * Au livre des recettes aussi, un cahier qui a son compte écrit sa caisse dessus, et non sur celle du
	 * plan : deux cahiers ne mêlent plus leurs soldes au grand livre.
	 */
	public function testImportWritesTheRegisterAccountAtCashReceipts(): void {

		foreach([TRUE, FALSE] as $hasVat) {

			$label = $hasVat ? 'assujettie' : 'non assujettie';

			$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, $hasVat);

			[$accounts, ] = $this->importSale($this->createRegisterOpen(hasAccounts: TRUE));

			$this->assertTrue(array_find($accounts, fn(string $account) => str_starts_with($account, self::ACCOUNT_REGISTER)) !== NULL, $label.', la caisse sort sur le compte du cahier');
			$this->assertTrue(array_find($accounts, fn(string $account) => str_starts_with($account, \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS)) === NULL, $label.', et non sur celle du plan');
			$this->assertTrue(array_find($accounts, fn(string $account) => str_starts_with($account, (string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS)) !== NULL, $label.', la vente garde le 70 du plan');

		}

	}

	/**
	 * Le repli d'un cahier sans compte, créé avant le livre des recettes, sur la caisse du plan ne s'écrit pas
	 * sur le cahier que l'import a reçu : il le partage avec ses autres lignes, dont celles d'un exercice au
	 * réel qui n'ont pas ce repli.
	 */
	public function testImportLeavesTheRegisterWithoutAccount(): void {

		// Créé avant le passage au livre des recettes, qui lui aurait donné son compte (`RegisterLib::create()`)
		$eRegister = $this->createRegisterOpen();

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, FALSE);

		$cRegister = RegisterLib::getAll();

		[$accounts, ] = $this->importSale($eRegister, $cRegister);

		$this->assertTrue(array_find($accounts, fn(string $account) => str_starts_with($account, \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS)) !== NULL, 'la caisse sort sur celle du plan');
		$this->assertTrue($cRegister[$eRegister['id']]['accountNumber'] === NULL, 'le cahier reçu reste sans compte');

	}

	/**
	 * Une vente manuelle de 12 € passée par l'import : les comptes de ses lignes, et ce qui lui manque.
	 */
	private function importSale(Register $eRegister, \Collection $cRegister = new \Collection()): array {

		$eCash = new Cash([
			'register' => $eRegister,
			'source' => Cash::SELL_MANUAL,
			'type' => Cash::CREDIT,
			'date' => \Clock::date(),
			'amountIncludingVat' => 12.0,
			'amountExcludingVat' => 12.0,
			'vat' => 0.0,
			'vatRate' => 0.0,
			'description' => 'Vente',
		]);

		CashLib::create($eCash);

		// Sans passer par la clôture du cahier : l'import ne lit que les lignes validées, et c'est l'import qu'on éprouve
		Cash::model()->update($eCash, ['status' => Cash::VALID]);

		$cCash = \preaccounting\CashLib::getForAccountingCheck($this->eStructure, new \Search(['from' => \Clock::date(), 'to' => \Clock::date(), 'register' => $eRegister]), TRUE);

		$fecCashLib = new \preaccounting\FecCashLib(
			\account\AccountLib::askAll($this->eStructure, $this->financialYearByYear('2026')),
			eStructure: $this->eStructure,
			search: new \Search([
				'cRegister' => $cRegister->notEmpty() ? $cRegister : RegisterLib::getAll(),
				'cMethod' => \payment\MethodLib::getByStructure($this->eStructure, NULL, FALSE),
			]),
			cCash: $cCash,
			forImport: TRUE,
		);

		[$fec, ] = $fecCashLib->generate();

		return [
			array_map(fn(array $line) => (string)$line[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL], $fec),
			$fecCashLib->getMissingByCash()[$eCash['id']]['reasons'] ?? [],
		];

	}

	/**
	 * Au livre, une recette « Autre » demande sa nature sur tout cahier, par deux choix : une recette de
	 * l'activité (70) ou la vente d'une immobilisation (757), planche validée le 21/10/2026.
	 * Hors du livre, rien ne change.
	 */
	public function testCashReceiptsNatureFollowsRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			foreach([TRUE, FALSE] as $hasAccounts) {

				$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie').', cahier '.($hasAccounts ? 'à' : 'sans').' numéros';

				$eRegister = $this->createRegister(hasAccounts: $hasAccounts);

				$eCash = $this->getNewCash($eRegister, Cash::OTHER, Cash::CREDIT);

				$this->assertEquals($isCashReceipts, $eCash->acceptCashReceiptsNature(), $label.', la nature se demande au livre seulement');
				$this->assertEquals($isCashReceipts or $hasAccounts, in_array('accountNumber', CashLib::getPropertiesCreate()($eCash)), $label.', accountNumber construit à la création');

				if($isCashReceipts) {
					$this->assertTrue($eCash->requireAccount(), $label.', la nature est exigée');
				}

				$this->assertEquals($isCashReceipts, $this->getNewCash($eRegister, Cash::OTHER, Cash::DEBIT)->acceptCashReceiptsNature(), $label.', la sortie « Autre » se range aussi par nature au livre');

				foreach([[Cash::SELL_MANUAL, Cash::CREDIT], [Cash::BUY_MANUAL, Cash::DEBIT]] as [$source, $type]) {
					$this->assertFalse($this->getNewCash($eRegister, $source, $type)->acceptCashReceiptsNature(), $label.', aucune nature sur '.$source.' '.$type);
				}

				foreach([[NULL, FALSE], ['7011', FALSE], ['70', TRUE], ['757', TRUE]] as [$accountNumber, $accepted]) {

					$fw = $this->buildNewOtherCredit($eRegister, $accountNumber);
					$case = $label.', '.($accountNumber ?? 'nature absente');

					if($isCashReceipts === FALSE) {
						$this->assertFalse($fw->has('Cash::accountNumber.cashReceiptsNature'), $case.', aucun refus de nature hors du livre');
					} else if($accepted) {
						$this->assertFalse($fw->ko(), $case.' accepté, lu : '.json_encode($fw->get()));
					} else {
						$this->assertEquals(['Cash::accountNumber.cashReceiptsNature'], array_map(fn(array $fail) => $fail[1], $fw->get()), $case.', refusé par la nature seule');
					}

				}

			}

		});

	}

	/**
	 * Une recette « Autre » enregistrée sur un autre numéro le garde au livre : ni question, ni
	 * effacement (mesure du 21/10/2026, 9 lignes en 512 et 4 en 758 sur la dev).
	 */
	public function testCashReceiptsOtherCreditKeepsItsNumber(): void {

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		$eRegister = $this->createRegisterOpen(hasAccounts: TRUE);

		// En paires et non en clés, qu'un tableau PHP rendrait entières
		foreach([['512', FALSE], ['70', TRUE], ['757', TRUE]] as [$accountNumber, $asksNature]) {

			$eCash = $this->createOtherCredit($eRegister, $accountNumber);

			$this->assertEquals($asksNature, $eCash->acceptCashReceiptsNature(), $accountNumber.', nature demandée');

			$fw = new \FailWatch();
			$eCash->build(['accountNumber'], ['accountNumber' => $accountNumber]);

			$this->assertFalse($fw->ko(), $accountNumber.', le numéro se garde, lu : '.json_encode($fw->get()));
			$this->assertEquals($accountNumber, $eCash['accountNumber'], $accountNumber.', le numéro reste sur la ligne');

		}

		$eCash = $this->createOtherCredit($eRegister, NULL);

		$this->assertTrue($eCash->acceptCashReceiptsNature(), 'une recette sans numéro demande sa nature');

	}

	/**
	 * Le champ d'un cahier à numéros ne dépend pas du régime : une vente qui passe au livre garde son
	 * numéro, et une recette « Autre » sans compte qui repasse au réel reste signalée.
	 */
	public function testNumberSurvivesRegimeChange(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE);

		$eRegister = $this->createRegisterOpen(hasAccounts: TRUE);

		$eCash = $this->createLine($eRegister, Cash::SELL_MANUAL, '7011');

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		$eCash = CashLib::getById($eCash['id']);

		$this->assertTrue(in_array('accountNumber', CashLib::getPropertiesUpdate()($eCash)), 'le cahier à numéros garde le champ au livre');

		$fw = new \FailWatch();
		$eCash->build(['accountNumber'], ['accountNumber' => '7011']);

		$this->assertFalse($fw->ko(), 'la vente garde son numéro au livre, lu : '.json_encode($fw->get()));
		$this->assertEquals('7011', $eCash['accountNumber'], 'aucun effacement au livre');

		$eCash = $this->createOtherCredit($eRegister, NULL);

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE);

		$eCash = CashLib::getById($eCash['id']);

		$this->assertFalse($eCash->acceptCashReceiptsNature(), 'au réel, plus de nature');
		$this->assertEquals(NULL, $eCash->getAccountingImportAccount($this->financialYearByYear('2026')), 'au réel, la recette sans compte n\'a pas de compte d\'import, l\'export l\'écarte');

	}

	/**
	 * Une recette « Autre » validée sans numéro, sur un cahier sans numéros au livre, manque de sa nature : elle
	 * est signalée et son seul champ de nature se rouvre, ce qui rattrape les lignes saisies avant le lot.
	 */
	public function testValidOtherCreditWithoutNatureReopensIt(): void {

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		$eRegister = $this->createRegisterOpen(hasAccounts: FALSE);

		$eCash = $this->createOtherCredit($eRegister, NULL);

		// Sans build() : le statut se pose comme la validation du cahier l'aurait laissé
		Cash::model()->update($eCash, ['status' => Cash::VALID]);

		$eCash = CashLib::getById($eCash['id']);

		$this->assertTrue($eCash->acceptAccountCompletion(), 'la recette validée sans nature la reçoit encore');
		$this->assertEquals(['accountNumber'], array_values(array_intersect(CashLib::getPropertiesUpdate()($eCash), ['accountNumber', 'associate', 'description'])), 'seul le champ de nature se rouvre');

		$fw = new \FailWatch();
		$eCash->build(['accountNumber'], ['accountNumber' => CashSetting::CASH_RECEIPTS_ACTIVITY_CLASS]);

		$this->assertFalse($fw->ko(), 'la nature se choisit sur la ligne validée, lu : '.json_encode($fw->get()));
		$this->assertEquals(CashSetting::CASH_RECEIPTS_ACTIVITY_CLASS, $eCash['accountNumber'], 'la recette prend le 70');

	}

	private function getNewCash(Register $eRegister, string $source, string $type): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'transaction' => new Transaction(),
			'source' => $source,
			'type' => $type,
			'date' => \Clock::date(),
		]);

		CashLib::fill($eCash);

		return $eCash;

	}

	/**
	 * Rejoue le POST du panneau de création d'une recette « Autre », date déjà choisie. Sans `fill()`, que
	 * le POST n'appelle pas : l'élément n'a pas de clé `accountNumber` avant le build.
	 */
	private function buildNewOtherCredit(Register $eRegister, ?string $accountNumber): \FailWatch {

		$eCash = new Cash([
			'register' => $eRegister,
			'transaction' => new Transaction(),
			'source' => Cash::OTHER,
			'type' => Cash::CREDIT,
			'date' => \Clock::date(),
		]);

		$input = [
			'type' => Cash::CREDIT,
			'amountIncludingVat' => 12.34,
			'amountExcludingVat' => 12.34,
			'vatRate' => 0.0,
			'vat' => 0.0,
			'description' => 'Test',
		];

		if($accountNumber !== NULL) {
			$input['accountNumber'] = $accountNumber;
		}

		$fw = new \FailWatch();

		$eCash->build(array_values(array_intersect(CashLib::getPropertiesCreate()($eCash), ['accountNumber', 'description'])), $input);

		return $fw;

	}

	private function createOtherCredit(Register $eRegister, ?string $accountNumber): Cash {

		return $this->createLine($eRegister, Cash::OTHER, $accountNumber);

	}

	private function createLine(Register $eRegister, string $source, ?string $accountNumber): Cash {

		// Sans build() : le décor veut la ligne telle qu'une saisie passée l'a laissée, numéro compris,
		// ce que la saisie d'aujourd'hui refuserait pour un 512 sur une recette « Autre » au livre
		$eCash = new Cash([
			'register' => $eRegister,
			'source' => $source,
			'type' => Cash::CREDIT,
			'date' => \Clock::date(),
			'accountNumber' => $accountNumber,
			'amountIncludingVat' => 12.0,
			'amountExcludingVat' => 12.0,
			'vat' => 0.0,
			'vatRate' => 0.0,
			'description' => 'Recette',
		]);

		CashLib::create($eCash);

		return CashLib::getById($eCash['id']);

	}

	/**
	 * Le repli n'a de sens que si le plan porte ces comptes tels quels.
	 */
	public function testPlansCarryImportAccounts(): void {

		foreach([\financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::GENERAL] as $plan) {

			$cGenericAccount = \company\GenericAccountLib::askAll($plan);

			foreach([\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS, \account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS, \account\AccountSetting::CHARGES_OTHER_CLASS] as $class) {
				$this->assertTrue($cGenericAccount->offsetExists((string)$class), 'le plan '.$plan.' porte le compte '.$class);
			}

		}

	}

	private function getCash(Register $eRegister, string $source, string $type, ?string $date = NULL): Cash {

		return new Cash([
			'register' => $eRegister,
			'source' => $source,
			'type' => $type,
			'date' => $date ?? \Clock::date(),
			'accountNumber' => NULL,
			'accountingHash' => NULL,
		]);

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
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

}
?>
