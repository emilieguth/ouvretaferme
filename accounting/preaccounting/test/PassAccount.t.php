<?php
namespace preaccounting;

/**
 * Le compte de produit d'une souscription d'abonnement à l'export, tiré du profil `Product::PASS` de la structure, ou
 * du plan de l'exercice de la livraison (`AccountSetting::PRODUCT_PASS_CLASSES`).
 *
 * Le produit d'une offre naît sans compte et ne se modifie pas depuis le catalogue (`\pass\OfferLib::create()`). Tant
 * que la structure n'a pas choisi de compte dans le formulaire de précomptabilité, sa ligne prend 701 au plan général
 * et associatif, et reste sans compte au plan agricole et hors de tout exercice (décidé le 2026-12-10), en engagement
 * comme en trésorerie. Au livre des recettes, toute vente va au 70, que la structure ait choisi un compte ou non. Un
 * produit ordinaire sans compte garde sa ligne vide, quels que soient le plan et le compte des abonnements.
 *
 * Lancement : dev/test package=preaccounting file=PassAccount
 */
class PassAccountTest extends FecFixtureTest {

	/** Le compte d'office par plan, écrit ici et non lu dans `AccountSetting`, qui est ce que le test éprouve. */
	const DEFAULTS = [
		\financialYear\FinancialYear::AGRICULTURAL => NULL,
		\financialYear\FinancialYear::GENERAL => '701',
		\financialYear\FinancialYear::ASSOCIATION => '701',
	];

	/** L'assujettissement de la structure avant le cas, que la transaction ne rend pas à sa mémoire. */
	private bool $hasVat;

	public function setUp(): void {

		parent::setUp();

		$this->hasVat = \structure\Structure::getConnected()->conf()['hasVat'];

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVat;
		\account\ConfigurationLib::forgetAll();

	}

	public function testPassAccountEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$accountingTypes = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH],
				\financialYear\FinancialYear::CASH_RECEIPTS => [\financialYear\FinancialYear::CASH],
			};

			foreach($accountingTypes as $accountingType) {

				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);
				$this->setHasVat($hasVat);

				$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$eSalePrivate = $this->createPassSaleOfType($hasVat, \selling\Item::PRIVATE);
				$eSalePro = $this->createPassSaleOfType($hasVat, \selling\Item::PRO);
				$eSaleOrdinary = $this->createSaleWithoutAccount($hasVat);

				$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

				foreach(self::DEFAULTS as $plan => $default) {

					$this->setPlan($plan);

					$expectedDefault = ($default === NULL) ? '' : '70100000';

					foreach([
						['sans compte choisi', [], $expectedDefault, $expectedDefault],
						['un compte choisi', ['privateAccountNumber' => '7011'], '70110000', '70110000'],
						['un compte choisi pour les seuls professionnels', ['proAccountNumber' => '7012'], $expectedDefault, '70120000'],
						['un compte choisi par clientèle', ['privateAccountNumber' => '7011', 'proAccountNumber' => '7012'], '70110000', '70120000'],
					] as [$choice, $accounts, $expectedPrivate, $expectedPro]) {

						$this->setPassAccounts($accounts);

						$exported = $this->getExportedAccounts();

						$labelChoice = $label.' / '.$plan.', '.$choice;

						$this->assertEquals([$isCashReceipts ? '70000000' : $expectedPrivate], $exported['invoice'][$eSalePrivate['invoice']['id']] ?? NULL, $labelChoice.' : abonnement d\'un particulier');
						$this->assertEquals([$isCashReceipts ? '70000000' : $expectedPro], $exported['invoice'][$eSalePro['invoice']['id']] ?? NULL, $labelChoice.' : abonnement d\'un professionnel');
						$this->assertEquals([$isCashReceipts ? '70000000' : ''], $exported['sale'][$eSaleOrdinary['id']] ?? NULL, $labelChoice.' : un produit ordinaire sans compte n\'en prend pas');

					}

				}

			}

		});

	}

	/** Le compte d'office passe après tout compte posé, sur l'article, sur son produit ou sur le profil. */
	public function testChosenAccountComesFirst(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setPlan(\financialYear\FinancialYear::GENERAL);
		$this->setPassAccounts([]);

		foreach([\selling\Item::PRIVATE, \selling\Item::PRO] as $type) {
			$this->assertEquals('701', $this->getItem(['type' => $type])->getAccountNumber(), $type.' : rien de choisi');
			$this->assertEquals('707', $this->getItem(['type' => $type, 'accountNumber' => '707'])->getAccountNumber(), $type.' : le compte de l\'article');
			$this->assertEquals('7071', $this->getItem(['type' => $type], ['privateAccountNumber' => '7071'])->getAccountNumber(), $type.' : le compte particulier du produit, où le pro se replie');
		}

		$this->setPassAccounts(['privateAccountNumber' => '708']);

		foreach([\selling\Item::PRIVATE, \selling\Item::PRO] as $type) {
			$this->assertEquals('708', $this->getItem(['type' => $type])->getAccountNumber(), $type.' : le compte du profil');
		}

	}

	/** Seul l'abonnement reçoit un compte d'office : chaque autre profil rend ce qu'il rendait, quel que soit le plan. */
	public function testOtherProfilesKeepTheirAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setPassAccounts([]);

		foreach(self::DEFAULTS as $plan => $default) {

			$this->setPlan($plan);

			foreach(\product\Product::model()->getPropertyEnum('profile') as $profile) {

				$expected = match($profile) {
					\product\Product::PASS => $default,
					\product\Product::SHIPPING => '7085',
					default => NULL,
				};

				foreach([\selling\Item::PRIVATE, \selling\Item::PRO] as $type) {
					$this->assertEquals($expected, $this->getItem(['type' => $type], ['profile' => $profile])->getAccountNumber(), $plan.', '.$profile.', '.$type);
				}

			}

			$this->assertEquals(NULL, $this->getItem(['product' => new \product\Product()])->getAccountNumber(), $plan.', article sans produit');

		}

	}

	/** Au réel agricole, la liasse ventile les ventes de 7011 à 7014 et refuse 701 (`\account\SaleBreakdownLib`) : l'export ne l'y écrit jamais. */
	public function testAgriculturalPlanNeverTakes701(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setPassAccounts([]);
		$this->setPlan(\financialYear\FinancialYear::AGRICULTURAL);

		$eSale = $this->createPassSaleOfType(TRUE, \selling\Item::PRIVATE);

		foreach([
			[\financialYear\FinancialYear::MICRO_BA, \financialYear\FinancialYear::CASH, FALSE],
			[\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::CASH, TRUE],
			[\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::ACCRUAL, TRUE],
			[\financialYear\FinancialYear::BA_REEL_NORMAL, \financialYear\FinancialYear::ACCRUAL, TRUE],
		] as [$taxSystem, $accountingType, $isRequired]) {

			// Sans build() : l'écran de l'exercice refuserait de changer le régime d'un exercice qui porte des écritures
			\financialYear\FinancialYear::model()
				->whereStartDate('<=', \Clock::date())
				->whereEndDate('>=', \Clock::date())
				->update(['taxSystem' => $taxSystem]);

			$this->setAccountingType($accountingType);

			$label = $taxSystem.' / '.$accountingType;

			$this->assertEquals($isRequired, \account\SaleBreakdownLib::isRequired($this->getFinancialYear()), $label.' : la ventilation des ventes');
			$this->assertEquals([''], $this->getExportedAccounts()['invoice'][$eSale['invoice']['id']] ?? NULL, $label.' : la ligne attend le choix de la structure');

		}

	}

	/** Au livre des recettes, un abonnement va au 70 comme toute vente, quel que soit le plan de l'exercice. */
	public function testCashReceiptsKeepTheirAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setPassAccounts([]);

		foreach(array_keys(self::DEFAULTS) as $plan) {

			$this->setPlan($plan);

			$this->assertEquals('70', $this->getItem()->getAccountNumber(), $plan);

		}

	}

	/** Sans exercice connu à la date de la livraison, aucun plan ne dit le compte. */
	public function testNoDefaultWithoutFinancialYear(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setPassAccounts([]);

		// Tous les exercices au plan général : le compte d'un autre exercice que celui de la livraison se verrait
		\financialYear\FinancialYear::model()
			->all()
			->update(['plan' => \financialYear\FinancialYear::GENERAL, 'accountingMode' => \financialYear\FinancialYear::ACCOUNTING]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->assertEquals('701', $this->getItem()->getAccountNumber(), 'le décor donne un compte d\'office au jour');
		$this->assertEquals(NULL, $this->getItem(['deliveredAt' => '2010-03-02'])->getAccountNumber(), 'livraison hors de tout exercice');

		$eSale = $this->createPassSaleOfType(TRUE, \selling\Item::PRIVATE);

		// Sans le Lib : `FinancialYear::acceptDelete()` refuse un exercice qui porte des écritures
		\financialYear\FinancialYear::model()
			->whereEndDate('>=', \Clock::date())
			->delete();

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->assertEquals(TRUE, $this->getFinancialYear()->empty(), 'le décor n\'a plus d\'exercice au jour');
		$this->assertEquals([''], $this->getExportedAccounts()['invoice'][$eSale['invoice']['id']] ?? NULL, 'la ligne s\'exporte sans compte');

	}

	/**
	 * Les exercices d'une autre structure se lisent dans une base que la requête n'a pas ouverte. Celle du cas ne tient
	 * pas de comptabilité : la configuration d'une structure qui en tient une ne se lit pas non plus hors de sa base
	 * (`\account\ConfigurationLib::readByStructure()`).
	 */
	public function testNoDefaultForAnotherStructure(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setPlan(\financialYear\FinancialYear::GENERAL);

		$this->setPassAccounts([]);

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F3);

		$this->assertFalse($eStructureOther->hasAccounting(), 'F3 ne tient pas de comptabilité');
		$this->assertEquals('701', $this->getItem()->getAccountNumber(), 'la structure connectée a son compte d\'office');
		$this->assertEquals(NULL, $this->getItem(['structure' => $eStructureOther])->getAccountNumber(), 'l\'autre n\'en a pas');

	}

	/**
	 * Le compte d'office vaut aussi pour la ligne de la facture électronique, qui le lit sur l'article qu'elle recouvre
	 * (`\invoicing\Line::getItem()`).
	 */
	public function testElectronicLineTakesTheDefault(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setPassAccounts([]);

		foreach(self::DEFAULTS as $plan => $default) {

			$this->setPlan($plan);

			$eLine = new \invoicing\Line([
				'accountNumber' => NULL,
				'item' => $this->getItem(),
				'invoicing' => new \invoicing\Invoicing([
					'profile' => \invoicing\Invoicing::FINAL,
					'invoice' => new \selling\Invoice(['id' => 1]),
				]),
			]);

			$this->assertEquals($default, $eLine->getAccountNumber(), $plan);

			$eLine['accountNumber'] = '707';

			$this->assertEquals('707', $eLine->getAccountNumber(), $plan.', le compte de la ligne');

		}

	}

	/** L'import ne réclame un compte, dans sa liste comme dans sa synthèse, que là où aucun ne se donne d'office. */
	public function testImportAsksOnlyWithoutDefault(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);
		$this->setPassAccounts([]);
		$this->setPlan(\financialYear\FinancialYear::GENERAL);

		// La synthèse lit aussi les cagnottes de la structure, que le cas n'éprouve pas
		\payment\Wallet::model()
			->whereStructure($this->eStructure)
			->delete();

		$incompleteBefore = $this->countIncomplete();

		$eSale = $this->createPassSaleOfType(TRUE, \selling\Item::PRIVATE);

		$itemIds = \selling\Item::model()
			->whereSale($eSale)
			->getColumn('id');

		foreach(self::DEFAULTS as $plan => $default) {

			$this->setPlan($plan);

			$this->assertEquals($default === NULL ? $itemIds : [], $this->getMissingItemIds($eSale), $plan.' : la liste des ventes sans compte');
			$this->assertEquals($default === NULL ? 1 : 0, $this->countIncomplete() - $incompleteBefore, $plan.' : la facture à compléter dans la synthèse');

		}

		$this->setPlan(\financialYear\FinancialYear::AGRICULTURAL);
		$this->setPassAccounts(['privateAccountNumber' => '7011']);

		$this->assertEquals([], $this->getMissingItemIds($eSale), 'plan agricole, compte choisi : la liste des ventes sans compte');
		$this->assertEquals($incompleteBefore, $this->countIncomplete(), 'plan agricole, compte choisi : rien à compléter dans la synthèse');

	}

	/** L'exercice se lit une fois pour toute la requête, et non pour chaque article d'un export. */
	public function testFinancialYearIsReadOnce(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setPlan(\financialYear\FinancialYear::GENERAL);
		$this->setPassAccounts([]);

		$read = function(int $items): int {

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			return $this->countQueries(function() use($items) {
				for($i = 0; $i < $items; $i++) {
					$this->getItem()->getAccountNumber();
				}
			});

		};

		// La configuration de la structure se lit au premier article
		$read(1);

		$this->assertEquals($read(1), $read(200), 'deux cents articles ne coûtent pas une requête de plus qu\'un seul');

	}

	private function getItem(array $properties = [], array $propertiesProduct = []): \selling\Item {

		return new \selling\Item($properties + [
			'structure' => $this->eStructure,
			'type' => \selling\Item::PRIVATE,
			'accountNumber' => NULL,
			'deliveredAt' => \Clock::date(),
			'product' => new \product\Product($propertiesProduct + [
				'id' => 1,
				'profile' => \product\Product::PASS,
				'privateAccountNumber' => NULL,
				'proAccountNumber' => NULL,
				'variantOf' => new \product\Product(),
			]),
		]);

	}

	/** Les articles de cette vente que la liste des factures du mois montre sans compte. */
	private function getMissingItemIds(\selling\Sale $eSale): array {

		$ids = [];

		foreach(ResumeLib::getMissingAccounts($this->getStructureAccounting(), 'invoice', date('Y-m-01', strtotime(\Clock::date())), date('Y-m-t', strtotime(\Clock::date())), \invoicing\Invoicing::OUT) as $eItemMissing) {
			foreach($eItemMissing['cLineCouple'] as $eItem) {
				if($eItem instanceof \selling\Item and $eItem['sale']->is($eSale)) {
					$ids[] = $eItem['id'];
				}
			}
		}

		return $ids;

	}

	/** Les opérations de factures du mois que la synthèse de l'import compte à compléter. */
	private function countIncomplete(): int {

		$summary = ResumeLib::getImportSummary($this->getStructureAccounting(), $this->getFinancialYear());

		return array_find($summary['months'][substr(\Clock::date(), 0, 7)]['sources'], fn($source) => $source['type'] === 'invoice')['incomplete']['operations'];

	}

	/** Les comptes de produit que l'export du jour porte pour le client du décor, par origine et par document : ses crédits hors TVA. */
	private function getExportedAccounts(): array {

		$search = new \Search([
			'from' => \Clock::date(),
			'to' => \Clock::date(),
			'customer' => $this->getCustomer(),
		]);

		$accounts = [];

		foreach(FecLib::getExport($this->getStructureAccounting(), $search, NULL, 0)['operations'] as $line) {

			if($line[FecLib::FEC_COLUMN_CREDIT] > 0.0 and str_starts_with($line[FecLib::FEC_COLUMN_ACCOUNT_LABEL], '445') === FALSE) {
				$accounts[$line[FecLib::EXTRA_FEC_COLUMN_ORIGIN]][$line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID]][] = $line[FecLib::FEC_COLUMN_ACCOUNT_LABEL];
			}

		}

		return $accounts;

	}

	/**
	 * Une souscription réglée du jour, donc facturée (`\pass\PassLib::invoiceOnPayment()`), telle que
	 * `\pass\PassLib::subscribe()` l'écrit : sa ligne porte le produit de l'offre, de profil `PASS`, sans compte.
	 */
	private function createPassSaleOfType(bool $hasVat, string $type): \selling\Sale {

		$eSale = $this->createPassSale(6, 0, $hasVat, [[30.00, 5.5]]);

		$eProduct = \pass\Pass::model()
			->select(['offer' => ['product']])
			->whereId($eSale['pass'])
			->get()['offer']['product'];

		// Sans build() : ce que `\pass\OfferLib::create()` pose sur le produit de l'offre, que le formulaire refuse
		\product\Product::model()->update($eProduct, ['profile' => \product\Product::PASS, 'status' => \product\Product::SPECIAL]);

		// Sans build() : le décor pose ses lignes sans produit et avec un compte, la souscription l'inverse
		\selling\Item::model()
			->whereSale($eSale)
			->update(['product' => $eProduct, 'accountNumber' => NULL, 'type' => $type]);

		$this->createPayment($eSale, 30.00);

		return \selling\SaleLib::getById($eSale['id']);

	}

	private function createSaleWithoutAccount(bool $hasVat): \selling\Sale {

		return $this->createSaleWithItems(
			[[20.00, $hasVat ? 5.5 : 0.0, $this->createProduct('Produit sans compte', \product\Product::FOOD, FALSE)]],
			['hasVat' => $hasVat]
		);

	}

	/** Le plan de l'exercice du jour, écrit en base comme `setAccountingType()`. */
	private function setPlan(string $plan): void {

		\financialYear\FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['plan' => $plan]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function setPassAccounts(array $accounts): void {

		$eConfiguration = \structure\Structure::getConnected()->conf(\account\Configuration::class);

		$fw = new \FailWatch();

		$eConfiguration->build(['profileAccountNumber'], ['profileAccountNumber' => [\product\Product::PASS => $accounts]], new \PropertyList('update'));
		\account\ConfigurationLib::update($eConfiguration, ['profileAccountNumber']);

		$fw->validate();

		\account\ConfigurationLib::forgetAll();

	}

	private function setHasVat(bool $hasVat): void {

		// Sans build() : le décor écrit l'assujettissement d'emblée, sans date d'effet ni historique à remplacer
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
