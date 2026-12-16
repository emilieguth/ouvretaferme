<?php
namespace preaccounting;

/**
 * Un achat personnel passe au 108 de l'exploitant individuel (PCG, art. 1211-10) et ne propose rien à une société :
 * la forme qui en décide est celle de l'exercice où l'achat s'écrit, et non celle de la structure aujourd'hui. Elle
 * décide de la proposition de l'écran des achats, de la nature qu'un compte retient quand les modèles ne s'accordent
 * pas, et de ce que le choix du 108 apprend à la structure.
 *
 * Les deux sens, dans les quatre régimes, la comptabilité complète à l'engagement comme en trésorerie : un exercice en
 * entreprise individuelle sous une structure devenue société, puis un exercice en société sous une structure devenue
 * entreprise individuelle.
 *
 * Lancement : dev/test package=preaccounting file=NatureLegalCategory
 */
class NatureLegalCategoryTest extends NatureFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F8;

	// Une société de la liste des formes juridiques (`\cash\CashSetting::SOCIETY_LEGAL_CATEGORIES`)
	const LEGAL_CATEGORY_COMPANY = \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL;

	const OWNER = '108';

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// createdBy de l'historique est un SPECIAL(user), lu sur l'utilisateur connecté
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	/** La proposition de l'écran des achats, et la nature que retient le 108 entre deux natures des modèles. */
	public function testProposalFollowsTheFinancialYearForm(): void {

		$this->eachForm(function(string $label, bool $isIndividual, \structure\Structure $eStructureToday) {

			if($this->assertDecorPresent(\account\AccountLib::askByClass(self::OWNER, $eStructureToday['eFinancialYear'])->notEmpty(), $label.' : le plan de l\'exercice porte le 108') === FALSE) {
				return;
			}

			$siren = $this->getSiren();

			$this->createItem($siren, 'Courses perso', NULL, NULL, decided: \company\NatureLib::ACHAT_PERSONNEL);

			$eInvoicing = $this->createInvoicingReceived($siren, [['Courses perso', 45.0]]);

			// La ligne telle que l'écran la remet après un geste : la proposition s'y lit dans les quatre régimes, quand la
			// liste ne porte, en trésorerie, que les factures réglées
			$eLine = ResumeLib::reloadMissingAccount($eStructureToday, $eInvoicing['cLine']->first());

			if($this->assertDecorPresent(($eLine['proposal'] ?? NULL) !== NULL, $label.' : la ligne du décor a sa proposition') === FALSE) {
				return;
			}

			$this->assertEquals($isIndividual ? [self::OWNER] : [], $eLine['proposal']['accountNumbers'], $label.' : le 108 proposé à une entreprise individuelle seulement');

			$eItemMissing = new \invoicing\Line([
				'proposal' => ['nature' => NULL, 'natures' => [\company\NatureLib::ACHAT_PERSONNEL, \company\NatureLib::TELECOM_INTERNET]],
			]);

			$this->assertEquals($isIndividual ? \company\NatureLib::ACHAT_PERSONNEL : NULL, PurchaseLib::getNatureByAccount($eStructureToday, $eItemMissing, self::OWNER), $label.' : le 108 retient l\'achat personnel pour une entreprise individuelle seulement');

		});

	}

	/**
	 * Le 108 choisi pour un achat personnel est un compte de la nature dans un exercice en entreprise individuelle, et
	 * ne s'apprend pas ; dans un exercice en société, la nature n'en propose aucun, et le 108 devient le compte que la
	 * structure retient pour elle (R18).
	 */
	public function testLearningFollowsTheFinancialYearForm(): void {

		$this->eachForm(function(string $label, bool $isIndividual, \structure\Structure $eStructureToday) {

			// Sans Lib : le compte retenu par le cas précédent, que la transaction défera avec lui
			\company\NatureAccount::model()
				->whereStructure($this->eStructure)
				->whereNature(\company\NatureLib::ACHAT_PERSONNEL)
				->delete();

			$siren = $this->getSiren();

			$this->createItem($siren, 'Courses perso', NULL, NULL, decided: \company\NatureLib::ACHAT_PERSONNEL);

			$eInvoicing = $this->createInvoicingReceived($siren, [['Courses perso', 45.0]]);

			$cLine = \invoicing\Line::model()
				->select(\invoicing\Line::getSelection())
				->whereId($eInvoicing['cLine']->first()['id'])
				->getCollection(index: 'id');

			$eLine = $cLine->first();

			// Sans build() ni geste : la nature qu'un geste plus ancien a écrite sur la ligne
			$eLine['dictionaryNature'] = \company\NatureLib::ACHAT_PERSONNEL;
			\invoicing\Line::model()->select(['dictionaryNature'])->update($eLine);

			$eLine['accountNumber'] = self::OWNER;

			// Le geste du panneau de compte (`invoicing/line:doUpdateAccountNumberCollection`) : le compte seul
			\invoicing\LineLib::updateCollection($cLine, $eLine, ['accountNumber']);

			$eNatureAccount = \company\NatureAccount::model()
				->select(['accountNumber'])
				->whereStructure($this->eStructure)
				->whereNature(\company\NatureLib::ACHAT_PERSONNEL)
				->get();

			if($isIndividual) {
				$this->assertTrue($eNatureAccount->empty(), $label.' : le 108 est un compte de la nature, rien ne s\'apprend');
			} else {
				$this->assertEquals(self::OWNER, $eNatureAccount->empty() ? NULL : $eNatureAccount['accountNumber'], $label.' : le 108 s\'apprend hors de la nature');
			}

		});

	}

	/**
	 * Chaque régime, puis chaque sens d'un changement de forme : la forme de l'exercice s'écrit en base, dans la
	 * transaction, celle d'aujourd'hui se pose sur une copie de la structure connectée, que le `finally` rend.
	 */
	private function eachForm(\Closure $scenario): void {

		$eStructureConnected = \structure\Structure::getConnected();
		$eFinancialYear = \financialYear\FinancialYearLib::getByDate(\Clock::date());

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice au '.\Clock::date()) === FALSE) {
			return;
		}

		$hasVatBefore = $eStructureConnected->conf()['hasVat'];

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eStructureConnected, $eFinancialYear, $scenario) {

				// La comptabilité complète se tient à l'engagement ou en trésorerie, le livre des recettes en trésorerie seulement
				$accountingTypes = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS)
					? [\financialYear\FinancialYear::CASH]
					: [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH];

				foreach($accountingTypes as $accountingType) {

					\structure\Structure::setConnected($eStructureConnected);

					\financialYear\FinancialYear::model()->update($eFinancialYear, [
						'accountingMode' => $accountingMode,
						'accountingType' => $accountingType,
					]);

					\structure\Configuration::model()
						->whereStructure($this->eStructure)
						->update(['hasVat' => $hasVat]);

					\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

					foreach([
						[\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, self::LEGAL_CATEGORY_COMPANY],
						[self::LEGAL_CATEGORY_COMPANY, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL],
					] as [$legalCategoryFinancialYear, $legalCategoryToday]) {

						\financialYear\FinancialYear::model()->update($eFinancialYear, ['legalCategory' => $legalCategoryFinancialYear]);
						\financialYear\FinancialYearLib::deleteCache($this->eStructure);

						$eStructureToday = $this->getStructureLoaded();
						$eStructureToday['legalCategory'] = $legalCategoryToday;

						$eStructureConnectedToday = clone $eStructureConnected;
						$eStructureConnectedToday['legalCategory'] = $legalCategoryToday;

						\structure\Structure::setConnected($eStructureConnectedToday);

						$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA').', exercice en '.$legalCategoryFinancialYear.', structure en '.$legalCategoryToday;

						$scenario($label, $legalCategoryFinancialYear === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, $eStructureToday);

					}

				}

			});

		} finally {

			\structure\Structure::setConnected($eStructureConnected);

			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVatBefore]);

			$eStructureConnected->conf()['hasVat'] = $hasVatBefore;

		}

	}

}
?>
