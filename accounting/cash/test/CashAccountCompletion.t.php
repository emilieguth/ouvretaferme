<?php
namespace cash;

/**
 * Une ligne de caisse validée sans numéro de compte reçoit le sien depuis sa fiche, que sa saisie l'ait exigé ou
 * non : l'export de la précomptabilité l'écarte faute de compte (`\preaccounting\FecCashLib::generate()`), et la
 * ligne n'avait plus aucun moyen d'en recevoir un quand ni l'exercice, ni le cahier, ni le régime ne l'exigeaient
 * à la saisie. Seul le compte s'ouvre, une seule fois. L'onglet d'export nomme chaque ligne écartée, avec le lien
 * de l'onglet d'import (`\preaccounting\PreaccountingUi::getCashMissingAccount()`).
 *
 * Trois décors : les quatre régimes sur un cahier qui ne tient pas ses numéros, daté dans l'exercice ouvert ; une
 * structure qui ne tient pas d'exercice, la ligne datée hors de tout exercice et lue sur le plan générique, comme
 * l'export la lit alors ; les lignes qui restent fermées.
 *
 * Lancement : dev/test package=cash file=CashAccountCompletion
 */
class CashAccountCompletionTest extends RegisterFixtureTest {

	// Le décor tient l'exercice 2026 ouvert : la date du jour doit y tomber, quelle que soit l'année où le test tourne
	const NOW = '2026-11-10 10:00:00';

	// Une société de la liste du dépôt : sans exercice, seule une société reçoit le compte d'un associé
	// (`CashSetting::SOCIETY_LEGAL_CATEGORIES`)
	const LEGAL_CATEGORY_COMPANY = \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL;

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	/** Au livre des recettes, le cahier sans numéros reçoit quand même le compte du plan, créé au nom de qui le crée (`RegisterLib::create()`). */
	public function setUp(): void {

		parent::setUp();

		$this->setAdminOnline();

	}

	/**
	 * Une recette « Autre » est écartée par l'export dans les quatre régimes (au livre, rien ne la range d'office
	 * entre une vente et une cession), un achat ne l'est qu'au réel : les deux se complètent partout.
	 */
	public function testCompletedInEachRegime(): void {

		$this->setClock(self::NOW);

		// Le rollback annule l'écriture en base, pas la configuration que la structure connectée garde en mémoire
		$hasVatBefore = \structure\Structure::getConnected()->conf()['hasVat'];

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) {

				$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setAccountingMode($accountingMode);
				$this->setHasVat($hasVat);

				$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate(\Clock::date(), \financialYear\FinancialYearLib::getAll());
				$cAccount = \account\AccountLib::askAll($this->eStructure, $eFinancialYear);

				$eRegister = $this->createRegisterOpen(hasAccounts: FALSE);

				$eCashOther = $this->createValidated($eRegister, Cash::OTHER, Cash::CREDIT, 30.0, \Clock::date());
				$eCashBuy = $this->createValidated($eRegister, Cash::BUY_MANUAL, Cash::DEBIT, 20.0, \Clock::date());

				$this->assertEquals([\preaccounting\FecLib::MISSING_CASH_ACCOUNT], $this->getMissing($cAccount, $eRegister, $eCashOther), $label.' : l\'export écarte la recette sans compte');

				foreach([[$eCashOther, CashSetting::CASH_RECEIPTS_ACTIVITY_CLASS], [$eCashBuy, '601']] as [$eCash, $accountNumber]) {

					$labelCash = $label.', '.$eCash['source'];

					$this->assertTrue($eCash->acceptUpdate(), $labelCash.' : la ligne validée sans compte se modifie');
					$this->assertEquals(['accountNumber'], CashLib::getPropertiesUpdate()($eCash), $labelCash.' : par son compte seul');

					$this->update($eCash, ['accountNumber' => $accountNumber]);

					$eCashStored = CashLib::getById($eCash['id']);

					$this->assertEquals($accountNumber, $eCashStored['accountNumber'], $labelCash.' : le compte est posé');
					$this->assertEquals([$eCash['amountIncludingVat'], $eCash['date'], Cash::VALID], [$eCashStored['amountIncludingVat'], $eCashStored['date'], $eCashStored['status']], $labelCash.' : le reste de la ligne ne bouge pas');
					$this->assertFalse($eCashStored->acceptUpdate(), $labelCash.' : et ne se change plus');
					$this->assertLastSignatureMatches($eCashStored);

				}

				$this->assertEquals([], $this->getMissing($cAccount, $eRegister, $eCashOther), $label.' : l\'export prend la recette complétée');

			});

		} finally {
			$this->setHasVat($hasVatBefore);
		}

	}

	/**
	 * Sans exercice, rien n'exige de compte à la saisie (`Cash::requireAccount()`), et l'export écarte une
	 * opération « Autre », un apport ou un versement sans compte, sur un cahier à numéros comme sans.
	 */
	public function testCompletedWithoutFinancialYear(): void {

		$eStructureConnected = \structure\Structure::getConnected();

		try {

			$date = CashUi::getFirstDate();

			if($this->assertDecorPresent(\financialYear\FinancialYearLib::getFinancialYearForDate($date, \financialYear\FinancialYearLib::getAll())->empty(), 'aucun exercice au '.$date) === FALSE) {
				return;
			}

			$cAccount = \company\GenericAccountLib::askAll(\company\CompanySetting::DEFAULT_PLAN);

			// Une société : l'apport d'une entreprise individuelle reçoit le compte de l'exploitant dès sa saisie (`CashLib::createPrivate()`)
			$eStructureWithoutAccounting = clone $eStructureConnected;
			$eStructureWithoutAccounting['legalCategory'] = self::LEGAL_CATEGORY_COMPANY;
			$eStructureWithoutAccounting->conf(\structure\Feature::class)['hasFinancialYears'] = FALSE;

			\structure\Structure::setConnected($eStructureWithoutAccounting);

			foreach([TRUE, FALSE] as $hasAccounts) {

				$eRegister = $this->createRegisterOpen(hasAccounts: $hasAccounts);

				foreach([
					[Cash::OTHER, Cash::DEBIT, '601'],
					[Cash::PRIVATE, Cash::CREDIT, NULL],
					[Cash::BANK_MANUAL, Cash::DEBIT, \account\AccountSetting::BANK_ACCOUNT_CLASS],
				] as [$source, $type, $accountNumber]) {

					$label = ($hasAccounts ? 'cahier à numéros' : 'cahier sans numéros').', '.$source;

					$eCash = $this->createValidated($eRegister, $source, $type, 25.0, $date);

					// Sur un cahier à numéros, l'apport d'une société se passe sur le compte d'un associé (`Cash::accountNumber.account`)
					$accountNumber ??= \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'1';

					$this->assertEquals([\preaccounting\FecLib::MISSING_CASH_ACCOUNT], $this->getMissing($cAccount, $eRegister, $eCash), $label.' : l\'export écarte la ligne sans compte');

					$this->assertTrue($eCash->acceptUpdate(), $label.' : la ligne se modifie');
					$this->assertTrue(in_array('accountNumber', CashLib::getPropertiesUpdate()($eCash), TRUE), $label.' : son compte s\'ouvre');

					// L'apport d'une société ne passe pas en produit : la saisie et l'export le gardent sur un compte d'associé
					if($source === Cash::PRIVATE) {
						$fw = new \FailWatch();
						(clone $eCash)->build(CashLib::getPropertiesUpdate()($eCash), ['accountNumber' => '7011']);
						$this->assertTrue($fw->has('Cash::accountNumber.account'), $label.' : un compte de produit est refusé, lu : '.json_encode($fw->get()));
						unset($fw);
					}

					$this->update($eCash, ['accountNumber' => $accountNumber]);

					$this->assertEquals($accountNumber, CashLib::getById($eCash['id'])['accountNumber'], $label.' : le compte est posé');
					$this->assertEquals([], $this->getMissing($cAccount, $eRegister, $eCash), $label.' : l\'export prend la ligne');

				}

			}

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
			\structure\FeatureLib::forget($eStructureConnected);
		}

	}

	/** L'onglet d'export nomme la ligne écartée, avec la phrase et le lien de l'onglet d'import. */
	public function testExportNamesTheLine(): void {

		$this->setClock(self::NOW);

		$eRegister = $this->createRegisterOpen(hasAccounts: FALSE);
		$eCash = $this->createValidated($eRegister, Cash::OTHER, Cash::CREDIT, 30.0, \Clock::date());

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		$eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getFinancialYearForDate(\Clock::date(), \financialYear\FinancialYearLib::getAll());

		$search = new \Search(['from' => \Clock::date(), 'to' => \Clock::date()]);

		$fec = \preaccounting\FecLib::getExport($eStructure, $search, NULL, $eRegister['id']);

		$this->assertEquals([$eCash['id']], $fec['cCashMissingAccount']->getIds(), 'l\'export rend la ligne écartée');

		$html = new \preaccounting\PreaccountingUi()->getCashMissingAccount($eStructure, $fec['cCashMissingAccount']);

		$this->assertTrue(str_contains($html, CashUi::getUrl($fec['cCashMissingAccount']->first())), 'l\'écran mène à la ligne, lu : '.$html);
		$this->assertTrue(str_contains($html, encode(CashUi::getName($fec['cCashMissingAccount']->first()))), 'et la nomme');
		$this->assertEquals('', new \preaccounting\PreaccountingUi()->getCashMissingAccount($eStructure, new \Collection()), 'rien à dire sans ligne écartée');

	}

	/**
	 * L'apport complété suit la forme juridique de l'exercice de l'opération, comme l'export (`Cash::getPrivateAccount()`),
	 * pas celle que la structure porte aujourd'hui : entreprise individuelle dans l'exercice puis société, et l'inverse.
	 */
	public function testPrivateFollowsFinancialYearForm(): void {

		$this->setClock(self::NOW);

		$eStructureConnected = \structure\Structure::getConnected();
		$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice au '.\Clock::date()) === FALSE) {
			return;
		}

		try {

			foreach([
				[\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, self::LEGAL_CATEGORY_COMPANY, (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'1'],
				[self::LEGAL_CATEGORY_COMPANY, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'1', (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS],
			] as [$legalCategoryFinancialYear, $legalCategoryToday, $accepted, $refused]) {

				$label = 'exercice en '.$legalCategoryFinancialYear.', structure en '.$legalCategoryToday;

				// Une forme d'exercice que la structure a quittée depuis, que seule la transaction du test porte : build() la lirait
				// d'un formulaire d'exercice que le test ne joue pas
				\financialYear\FinancialYear::model()->update($eFinancialYear, ['legalCategory' => $legalCategoryFinancialYear]);

				$eStructureToday = clone $eStructureConnected;
				$eStructureToday['legalCategory'] = $legalCategoryToday;
				\structure\Structure::setConnected($eStructureToday);

				$eRegister = $this->createRegisterOpen(hasAccounts: FALSE);
				$eCash = $this->createValidated($eRegister, Cash::PRIVATE, Cash::CREDIT, 15.0, \Clock::date());

				// L'apport d'un exercice en entreprise individuelle naît avec le compte de l'exploitant (`CashLib::createPrivate()`) :
				// la ligne sans compte est celle que la saisie laissait passer quand elle lisait la forme de la structure
				Cash::model()->update($eCash, ['accountNumber' => NULL]);
				$eCash = CashLib::getById($eCash['id']);

				$fw = new \FailWatch();
				(clone $eCash)->build(CashLib::getPropertiesUpdate()($eCash), ['accountNumber' => $refused]);
				$this->assertTrue($fw->has('Cash::accountNumber.account'), $label.' : '.$refused.' est refusé, lu : '.json_encode($fw->get()));
				unset($fw);

				$this->update($eCash, ['accountNumber' => $accepted]);

				$this->assertEquals($accepted, CashLib::getById($eCash['id'])['accountNumber'], $label.' : '.$accepted.' est posé');

			}

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
		}

	}

	/** Une ligne importée, une ligne d'un exercice clos et une ligne qui porte déjà son compte ne s'ouvrent pas. */
	public function testClosedLinesStayClosed(): void {

		$this->setClock(self::NOW);

		$eRegister = $this->createRegisterOpen(hasAccounts: FALSE);

		$eCash = $this->createValidated($eRegister, Cash::OTHER, Cash::CREDIT, 30.0, \Clock::date());

		// Sans l'import : le cas ne lit que la marque qu'il laisse sur la ligne
		Cash::model()->update($eCash, ['accountingHash' => str_repeat('a', 20)]);
		$eCash = CashLib::getById($eCash['id']);

		$this->assertFalse($eCash->acceptUpdate(), 'une ligne importée ne se modifie pas');
		$this->assertEquals([], CashLib::getPropertiesUpdate()($eCash), 'aucun champ ne s\'ouvre');

		$eFinancialYearClosed = $this->financialYearByYear('2025');
		$this->assertTrue($eFinancialYearClosed->isClosed(), 'le décor tient l\'exercice 2025 clos');

		$eCash = $this->createValidated($eRegister, Cash::OTHER, Cash::CREDIT, 30.0, '2025-06-15');
		$this->assertFalse($eCash->acceptUpdate(), 'une ligne d\'un exercice clos ne se modifie pas');

		$eCash = $this->createValidated($eRegister, Cash::OTHER, Cash::CREDIT, 30.0, \Clock::date(), '7588');
		$this->assertFalse($eCash->acceptUpdate(), 'une ligne qui porte son compte ne le change plus');

		$eCash = $this->createValidated($eRegister, Cash::BALANCE, Cash::CREDIT, 30.0, \Clock::date());
		$this->assertFalse($eCash->acceptUpdate(), 'un écart de caisse ne prend pas de compte');

	}

	/** Les raisons pour lesquelles l'export écarte la ligne, lues comme l'onglet d'export les lit. */
	private function getMissing(\Collection $cAccount, Register $eRegister, Cash $eCash): array {

		$cCash = \preaccounting\CashLib::getForAccountingCheck($this->eStructure, new \Search(['from' => $eCash['date'], 'to' => $eCash['date'], 'register' => $eRegister]), FALSE);

		$fecCashLib = new \preaccounting\FecCashLib(
			$cAccount,
			eStructure: $this->eStructure,
			search: new \Search([
				'cRegister' => RegisterLib::getAll(),
				'cMethod' => \payment\MethodLib::getByStructure($this->eStructure, NULL, FALSE),
			]),
			cCash: $cCash,
			withWaitingAccount: TRUE,
		);

		$fecCashLib->generate();

		return array_values($fecCashLib->getMissingByCash()[$eCash['id']]['reasons'] ?? []);

	}

	/** Le geste de la page : les champs que la ligne ouvre, construits sur les valeurs postées, puis écrits. */
	private function update(Cash $eCash, array $input): void {

		$properties = CashLib::getPropertiesUpdate()($eCash);

		$fw = new \FailWatch();

		$eCash->build($properties, $input);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('modification refusée : '.json_encode($fw->get())));

		CashLib::update($eCash, $properties);

	}

	private function createValidated(Register $eRegister, string $source, string $type, float $amount, string $date, ?string $accountNumber = NULL): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => $type,
			'source' => $source,
			'description' => 'Ligne du décor',
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'accountNumber' => $accountNumber,
		]);

		CashLib::create($eCash); // Sans build() : la ligne sans compte est celle que la saisie a laissé passer

		// Sans la validation du cahier : le cas ne lit que la ligne validée, et une date d'un exercice clos se refuse à la validation
		Cash::model()->update($eCash, ['status' => Cash::VALID]);

		return CashLib::getById($eCash['id']);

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
