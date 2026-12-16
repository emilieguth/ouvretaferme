<?php
namespace asset;

/**
 * La plus-value ou la moins-value fiscale d'une fiche sortie, en parts à court et à long terme
 * (chantier cession-immo, lot L8, plan v2 du 14/10/2026).
 *
 * La règle est celle du cadre E de la liasse (`\taxReturn\FixedAssetLib::getAssetDisposal()`), que la
 * fiche et le panneau Céder lisent par `AssetLib::getFiscalDisposal()` sans rien recalculer. Ce fichier
 * fige l'égalité des trois lectures (le panneau qui simule la sortie, la fiche une fois la sortie
 * enregistrée, la liasse de l'exercice de sortie), puis ce que la fiche en montre selon le motif et le
 * régime.
 *
 * Montants posés à la main : la fiche du décor vaut 1 200 € au 01/01/2026, en linéaire sur 60 mois. Au
 * 30/06/2026, le registre lui compte 179 jours sur une année de 360, soit 119,33 €, et elle vaut 1 080,67 €.
 *
 * Décor : F1, une EARL à l'impôt sur le revenu, exercice 2026 ouvert (`SaleFixtureTest`). Le bien venu
 * du micro-BA demande des exercices au micro, que le cas pose dans sa transaction.
 *
 * Lancement : dev/test package=asset file=FiscalDisposal
 */
class FiscalDisposalTest extends SaleFixtureTest {

	private const NET_VALUE = 1080.67;

	/** La date de sortie des cas relevés sur la planche, le 14/10/2026. */
	private const PLANCHE_DATE = '2026-10-14';

	/** Les exercices qu'un cas pose ou change sont mémoïsés par structure, au-delà de la transaction qui les défait. */
	public function tearDown(): void {

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		parent::tearDown();

	}

	// ----- Une seule règle -----

	/** Une vente au bout de six mois : toute la plus-value est à court terme, et le panneau, la fiche et la liasse la classent pareil. */
	public function testSaleIsTheSameOnThePanelTheSheetAndTheTaxReturn(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$eAssetSold = $this->assertPanelEqualsSheet($eAsset, $this->input());

		$this->assertEquals($this->amounts(shortGain: 919.33), $eAssetSold['disposalFiscal']['amounts'], 'le prix moins la valeur nette, à court terme : le bien n\'a pas deux ans');
		$this->assertEquals([$eAssetSold['disposalFiscal']], $this->getTaxReturnDisposals($eAssetSold), 'la liasse de l\'exercice de sortie rend la même cession');

		$this->assertEquals(self::NET_VALUE, $eAssetSold['netValue'], 'la valeur nette comptable de fin');
		$this->assertEquals(919.33, $eAssetSold['disposalResult'], 'le résultat de cession part du même prix');
		$this->assertEquals(NULL, $eAssetSold['fiscalNetValue'], 'la valeur nette fiscale égale la comptable, la fiche ne la répète pas');

		$h = new AssetUi()->getFiscalDisposal($this->getStructure(), $eAssetSold, []);

		$this->assertTrue(str_contains($h, '<h3 class="mt-2">'.s("Plus-value fiscale").'</h3>'), 'sous son titre');
		$this->assertTrue(str_contains($h, s("Plus-value à court terme").'</div><div class="util-figure-value">'.\util\TextUi::money(919.33).'</div>'), 'une tuile par part');
		$this->assertFalse(str_contains($h, s("Plus-value à long terme")), 'et aucune pour une part nulle');
		$this->assertFalse(str_contains($h, s("Valeur nette fiscale")), 'ni valeur nette fiscale');

		$h = AssetUi::getSummary($this->getStructure(), $eAssetSold);

		$this->assertTrue(
			strpos($h, s("Valeur nette comptable au {value} (fin)", \util\DateUi::numeric(self::ENDED_DATE))) < strpos($h, s("Plus-value de cession")),
			'la valeur nette précède le résultat qu\'elle fonde'
		);

	}

	/**
	 * Un bien acquis au micro-BA en 2021, repris au réel en 2024 et vendu 60 000 € le 02/01/2026 : ses
	 * amortissements du micro sont les linéaires réputés, 15 000 € (article 64 bis du CGI, I), qui comptent
	 * avec ceux du réel dans les 25 013,89 € déduits. La plus-value de 35 013,89 € est à court terme à hauteur
	 * de ce qui a été déduit, le reste à long terme (article 39 duodecies du CGI, 2 b).
	 *
	 * L'exercice de sortie est clos : la fiche se lit sur lui, des années après la cession comme le jour même.
	 */
	public function testHeldTwoYearsFromMicroOnAClosedFinancialYear(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->insertMicroFinancialYears(['2021', '2022', '2023']);

		$eAssetInserted = $this->insertAsset([
			'value' => 50000.0,
			'acquisitionDate' => '2021-01-01',
			'startDate' => '2021-01-01',
			'resumeDate' => '2024-01-01',
			'economicDuration' => 120,
			'fiscalDuration' => 120,
			'endedDate' => '2026-01-02',
			'amountSold' => 60000.0,
		]);

		$eFinancialYearDisposal = \financialYear\FinancialYearLib::getByDate('2026-01-02');

		// Sans build() : la clôture d'un exercice joue tout son inventaire, dont la fiche n'a besoin que du statut.
		\financialYear\FinancialYear::model()->update($eFinancialYearDisposal, ['status' => \financialYear\FinancialYear::CLOSE]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eAsset = AssetLib::getById($eAssetInserted['id']);
		AssetLib::prepareSummary($eAsset, AssetLib::getDisposalFinancialYear($eAsset));

		$this->assertEquals(15000.0, $eAsset['disposalFiscal']['reputed'], 'les linéaires réputés du micro');
		$this->assertEquals($this->amounts(shortGain: 25013.89, longGain: 10000.0), $eAsset['disposalFiscal']['amounts'], 'à court terme pour ce qui a été déduit, à long terme pour le reste');
		$this->assertEquals([$eAsset['disposalFiscal']], $this->getTaxReturnDisposals($eAsset), 'comme la liasse de l\'exercice de sortie, clos');
		$this->assertEquals(24986.11, $eAsset['fiscalNetValue'], 'la valeur nette fiscale retranche les linéaires réputés, que la fiche ne dote pas : elle diffère de la comptable et se montre');

		$h = new AssetUi()->getFiscalDisposal($this->getStructure(), $eAsset, []);

		$this->assertTrue(str_contains($h, s("Plus-value à long terme").'</div><div class="util-figure-value">'.\util\TextUi::money(10000.0).'</div>'), 'la tuile du long terme');
		$this->assertTrue(str_contains($h, '<dt>'.s("Valeur nette fiscale").'</dt><dd>'.\util\TextUi::money(24986.11).'</dd>'), 'au-dessus des tuiles');

	}

	// ----- Les cas de la planche et la valeur nette fiscale -----

	/**
	 * Le Conteneur d'une structure (fiche 31) : 5 300 € acquis le 02/02/2023, linéaire sur 10 ans, repris au
	 * 01/01/2026 avec 1 544,36 € d'amortissements, vendu 6 000 € le 14/10/2026. Détenu plus de deux ans,
	 * sa plus-value de 2 661 € est à court terme pour les 1 961 € déduits, à long terme pour le reste.
	 */
	public function testContainerOfThePlancheIsSplit(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setClock(self::PLANCHE_DATE.' 12:00:00');

		$eAssetSold = $this->assertPanelEqualsSheet($this->createContainer(), $this->input(['endedDate' => self::PLANCHE_DATE, 'amountSold' => '6000']));

		$this->assertEquals(3339.0, $eAssetSold['netValue'], 'la valeur nette comptable du panneau relevé sur la structure du Conteneur');
		$this->assertEquals($this->amounts(shortGain: 1961.0, longGain: 700.0), $eAssetSold['disposalFiscal']['amounts'], 'à court terme pour ce qui a été déduit, à long terme pour le reste');
		$this->assertEquals([$eAssetSold['disposalFiscal']], $this->getTaxReturnDisposals($eAssetSold), 'comme la liasse de l\'exercice de sortie');
		$this->assertEquals(NULL, $eAssetSold['fiscalNetValue'], 'la valeur nette fiscale égale la comptable');

	}

	/**
	 * Le même Conteneur, avec 500 € d'amortissements différés en contravention à l'article 39 B saisis à la
	 * liasse de l'exercice de sortie : ils se retirent de la valeur nette fiscale comme s'ils avaient été
	 * déduits (article 39 duodecies du CGI, 2 b), et passent du long terme au court terme.
	 */
	public function testDeferredLowersTheFiscalNetValue(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setClock(self::PLANCHE_DATE.' 12:00:00');

		$eAsset = $this->createContainer();

		$eEntry = new \taxReturn\Entry(['financialYear' => $this->eFinancialYear()]);

		$fw = new \FailWatch();
		$eEntry->build(['code', 'key', 'value'], ['code' => \taxReturn\FixedAssetLib::DEFERRED, 'key' => (string)$eAsset['id'], 'value' => '500']);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('différé refusé : '.json_encode($fw->get())));

		\taxReturn\EntryLib::saveLine($eEntry, NULL);

		$eAssetSold = $this->assertPanelEqualsSheet($eAsset, $this->input(['endedDate' => self::PLANCHE_DATE, 'amountSold' => '6000']));

		$this->assertEquals(500.0, $eAssetSold['disposalFiscal']['deferred'], 'les différés de la liasse');
		$this->assertEquals(3339.0, $eAssetSold['netValue'], 'la valeur nette comptable ne les connaît pas');
		$this->assertEquals(2839.0, $eAssetSold['fiscalNetValue'], 'la valeur nette fiscale les retranche, et se montre');
		$this->assertEquals($this->amounts(shortGain: 2461.0, longGain: 700.0), $eAssetSold['disposalFiscal']['amounts'], 'le court terme grossit des différés');
		$this->assertEquals([$eAssetSold['disposalFiscal']], $this->getTaxReturnDisposals($eAssetSold), 'comme la liasse de l\'exercice de sortie');

		$this->assertTrue(str_contains(new AssetUi()->getFiscalDisposal($this->getStructure(), $eAssetSold, []), '<dt>'.s("Valeur nette fiscale").'</dt><dd>'.\util\TextUi::money(2839.0).'</dd>'), 'au-dessus des tuiles');

	}

	/**
	 * Le Kangoo d'une autre structure (fiche 1) : 11 583,33 €, sur 84 mois en comptabilité et 60 mois au fiscal avec
	 * amortissement dérogatoire, vendu 9 500 € le 14/10/2026 sur un exercice au micro-BA. Les amortissements
	 * de l'exercice y sont remplacés par le linéaire réputé de la durée fiscale (article 64 bis du CGI, I) :
	 * la valeur nette fiscale diffère de la comptable, et la moins-value fiscale, à court terme, est plus
	 * petite que la comptable.
	 *
	 * Cette structure l'a acquis le 31/12/2025, sur un exercice qu'elle n'a pas ; F1 en a un, clos, d'où la mise en
	 * service au premier jour de l'exercice de sortie. La planche, calculée à la main, disait 9 762,16 € et
	 * 262,16 € ; le panneau de cette structure affiche 9 762,17 € et 262,17 €, comme ici.
	 */
	public function testKangooOfThePlancheAtMicro(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setClock(self::PLANCHE_DATE.' 12:00:00');

		$eFinancialYear = $this->eFinancialYear();

		$eAsset = $this->createAsset(NULL, [
			'accountNumber' => '218',
			'accountLabel' => '21820000',
			'description' => 'Kangoo',
			'value' => 11583.33,
			'acquisitionDate' => $eFinancialYear['startDate'],
			'startDate' => $eFinancialYear['startDate'],
			'economicDuration' => 84,
			'fiscalDuration' => 60,
		]);

		// Sans build() ni FinancialYearLib::update(), qui demande l'exercice d'avant la saisie et son nombre
		// d'écritures, comme la page les pose. build() vérifierait qu'un exercice au micro ne porte pas
		// d'impôt choisi (FinancialYear::incomeTax.micro) : le décor vide incomeTax avec le régime.
		\financialYear\FinancialYear::model()->update($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::MICRO_BA, 'incomeTax' => NULL]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eAssetSold = $this->assertPanelEqualsSheet($eAsset, $this->input(['endedDate' => self::PLANCHE_DATE, 'amountSold' => '9500']));

		$this->assertEquals(10282.5, $eAssetSold['netValue'], 'la valeur nette comptable du panneau relevé sur la structure du Kangoo');
		$this->assertEquals(1821.16, $eAssetSold['disposalFiscal']['reputed'], 'le linéaire réputé des 60 mois, sur 9 mois et 13 jours');
		$this->assertEquals(9762.17, $eAssetSold['fiscalNetValue'], 'la valeur nette fiscale, qui se montre');
		$this->assertEquals($this->amounts(shortLoss: 262.17), $eAssetSold['disposalFiscal']['amounts'], 'la moins-value fiscale, à court terme');
		$this->assertEquals([$eAssetSold['disposalFiscal']], $this->getTaxReturnDisposals($eAssetSold), 'comme la liasse de l\'exercice de sortie');

		$h = new AssetUi()->getFiscalDisposal($this->getStructure(), $eAssetSold, []);

		$this->assertTrue(str_contains($h, '<h3 class="mt-2">'.s("Moins-value fiscale").'</h3>'), 'sous le titre de la moins-value');

	}

	/**
	 * Un bien de 11 583,33 € mis en service le 01/01/2024, sur 84 mois en comptabilité et 60 mois au fiscal,
	 * repris au 01/01/2026 avec deux ans d'amortissements, dont 1 323,81 € de dérogatoire, et vendu 12 000 €
	 * le 14/10/2026. Le dérogatoire est déduit : il se retire de la valeur nette fiscale et grossit le court
	 * terme, qui couvre tout ce qui a été déduit ; le long terme reste le prix moins la valeur d'origine.
	 *
	 * La période de sortie compte 283 jours sur 360 : 1 654,76 × 283 / 360 = 1 300,83 en comptabilité,
	 * 2 316,67 × 283 / 360 = 1 821,16 au fiscal, soit 520,33 de dérogatoire, qui s'ajoutent aux 1 323,81 repris.
	 */
	public function testExcessLowersTheFiscalNetValue(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setClock(self::PLANCHE_DATE.' 12:00:00');

		$eAsset = $this->createAsset(NULL, [
			'accountNumber' => '218',
			'accountLabel' => '21820000',
			'description' => 'Fourgon',
			'value' => 11583.33,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'resumeDate' => $this->eFinancialYear()['startDate'],
			'economicDuration' => 84,
			'fiscalDuration' => 60,
			'economicAmortization' => 3309.52,
		]);

		$fw = new \FailWatch();
		$eAsset->build(['excessAmortization'], ['excessAmortization' => '1323.81']);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dérogatoire refusé : '.json_encode($fw->get())));

		AssetLib::update($eAsset, ['excessAmortization']);

		$eAssetSold = $this->assertPanelEqualsSheet($eAsset, $this->input(['endedDate' => self::PLANCHE_DATE, 'amountSold' => '12000']));

		$this->assertTrue($eAssetSold['isExcess'], 'en dérogatoire');
		// 1 323,81 + 520,33
		$this->assertEquals(1844.14, $eAssetSold['disposalFiscal']['excess'], 'le dérogatoire déduit, repris et doté à la sortie');
		$this->assertEquals(6972.98, $eAssetSold['netValue'], 'la valeur nette comptable ne le connaît pas');
		// 6 972,98 − 1 844,14
		$this->assertEquals(5128.84, $eAssetSold['fiscalNetValue'], 'la valeur nette fiscale le retranche, et se montre');
		// 3 309,52 + 1 300,83 + 1 844,14 déduits, sur 12 000 − 5 128,84 = 6 871,16 de plus-value
		$this->assertEquals($this->amounts(shortGain: 6454.49, longGain: 416.67), $eAssetSold['disposalFiscal']['amounts'], 'à court terme pour ce qui a été déduit, dérogatoire compris');
		$this->assertEquals([$eAssetSold['disposalFiscal']], $this->getTaxReturnDisposals($eAssetSold), 'comme la liasse de l\'exercice de sortie');

	}

	// ----- Les motifs -----

	/** Un rebut sort à prix nul : sa moins-value est toute la valeur nette, à court terme pour un bien amortissable. */
	public function testScrappingIsAShortTermLoss(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetScrapped = $this->assertPanelEqualsSheet($this->createAsset(), [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => self::ENDED_DATE,
		]);

		$this->assertEquals($this->amounts(shortLoss: self::NET_VALUE), $eAssetScrapped['disposalFiscal']['amounts'], 'la valeur nette, à court terme');
		$this->assertEquals(-self::NET_VALUE, $eAssetScrapped['disposalResult'], 'la fiche dit aussi sa moins-value comptable, qu\'elle ne montrait que pour une vente');

		$this->assertTrue(str_contains(new AssetUi()->getFiscalDisposal($this->getStructure(), $eAssetScrapped, []), '<h3 class="mt-2">'.s("Moins-value fiscale").'</h3>'), 'sous le titre de la moins-value');
		$h = AssetUi::getSummary($this->getStructure(), $eAssetScrapped);

		$this->assertTrue(str_contains($h, '<dt>'.s("Moins-value de cession").'</dt><dd>'.\util\TextUi::money(self::NET_VALUE).'</dd>'), 'et au résumé');
		$this->assertFalse(str_contains($h, '<dt>'.AssetUi::p('amountSold')->label.'</dt>'), 'sans ligne de prix, un rebut n\'en a pas');

	}

	/**
	 * Un sinistre se ventile à l'indemnité d'assurance (BOI-BIC-PVMV-10-10-20 § 570). L'accord de l'assureur
	 * tombe ici dans l'exercice de sortie : la date à laquelle la plus-value se réalise reste au lot L6.
	 */
	public function testLossIsPricedAtTheIndemnity(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetLost = $this->assertPanelEqualsSheet($this->createAsset(), [
			'disposalReason' => Asset::LOSS,
			'endedDate' => self::ENDED_DATE,
			'amountSold' => '1500',
			// À l'engagement, l'indemnité s'écrit à la date d'accord de l'assureur, que la sortie exige
			'indemnityDate' => self::ENDED_DATE,
		]);

		$this->assertEquals($this->amounts(shortGain: 419.33), $eAssetLost['disposalFiscal']['amounts'], 'l\'indemnité moins la valeur nette');
		$this->assertEquals(419.33, $eAssetLost['disposalResult'], 'le résultat de cession compte la même indemnité');

		$h = AssetUi::getSummary($this->getStructure(), $eAssetLost);

		$this->assertTrue(str_contains($h, '<dt>'.AssetUi::p('amountSold')->label.'</dt><dd>'.\util\TextUi::money(1500.0).'</dd>'), 'le résumé montre l\'indemnité dont part le résultat');
		$this->assertTrue(str_contains($h, '<dt>'.s("Plus-value de cession").'</dt><dd>'.\util\TextUi::money(419.33).'</dd>'), 'puis le résultat');

	}

	/** Un retrait se ventile à la valeur vénale, comme une vente au même prix. */
	public function testWithdrawalIsPricedAtTheMarketValue(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setIndividual($this->eFinancialYear());

		$eAssetWithdrawn = $this->assertPanelEqualsSheet($this->createAsset(), [
			'disposalReason' => Asset::WITHDRAWAL,
			'endedDate' => self::ENDED_DATE,
			'amountSold' => (string)self::AMOUNT,
			'vatRate' => (string)self::VAT_RATE,
		]);

		$this->assertEquals($this->amounts(shortGain: 919.33), $eAssetWithdrawn['disposalFiscal']['amounts'], 'la valeur vénale moins la valeur nette');

	}

	/** Une cession partielle se classe sur la part sortie, la fiche gardant la valeur du bien entier. */
	public function testPartialDisposalIsClassifiedOnThePartSold(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetSold = $this->assertPanelEqualsSheet($this->createAsset(), $this->input(['disposedValue' => '600', 'amountSold' => '1500']));

		$this->assertEquals(1200.0, (float)$eAssetSold['value'], 'la fiche garde la valeur du bien entier');
		$this->assertEquals(600.0, $eAssetSold['disposalFiscal']['gross'], 'la ventilation porte sur la part sortie');
		$this->assertEquals(540.33, $eAssetSold['netValue'], 'comme la valeur nette du résumé');
		$this->assertEquals($this->amounts(shortGain: 959.67), $eAssetSold['disposalFiscal']['amounts'], 'le prix de la part moins sa valeur nette');
		$this->assertEquals(959.67, $eAssetSold['disposalResult'], 'et le résultat comptable le même');

	}

	/** Vendu à sa valeur nette, le bien n'a ni plus-value ni moins-value : la fiche et le panneau n'en disent rien. */
	public function testNullResultShowsNothing(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetSold = $this->assertPanelEqualsSheet($this->createAsset(), $this->input(['amountSold' => (string)self::NET_VALUE]));

		$this->assertEquals($this->amounts(), $eAssetSold['disposalFiscal']['amounts'], 'aucune part');
		$this->assertEquals('', new AssetUi()->getFiscalDisposal($this->getStructure(), $eAssetSold, []), 'la fiche ne montre rien');
		$this->assertTrue(str_contains(new RegisterUi()->getDisposeFiscalGroup($this->getStructure(), $eAssetSold, $eAssetSold['disposalFiscal'], $eAssetSold['fiscalNetValue']), 'class="form-group  hide"'), 'le groupe du panneau reste caché');

	}

	/** Le groupe du panneau, caché tant qu'aucun motif n'est saisi, puis rempli des tuiles de la fiche. */
	public function testDisposeGroupFollowsTheSheet(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$this->assertTrue(str_contains(new RegisterUi()->getDisposeFiscalGroup($this->getStructure(), $eAsset, [], NULL), 'class="form-group  hide"'), 'caché à l\'ouverture du panneau');

		$eAssetSold = $this->assertPanelEqualsSheet($eAsset, $this->input());

		$h = new RegisterUi()->getDisposeFiscalGroup($this->getStructure(), $eAssetSold, $eAssetSold['disposalFiscal'], $eAssetSold['fiscalNetValue']);

		$this->assertFalse(str_contains($h, 'hide'), 'visible une fois la cession classée');
		$this->assertTrue(str_contains($h, s("Plus-value fiscale")), 'sous le titre de la fiche');
		$this->assertTrue(str_contains($h, s("Plus-value à court terme").'</div><div class="util-figure-value">'.\util\TextUi::money(919.33).'</div>'), 'avec sa tuile');

	}

	// ----- À classer -----

	/** Un bien détenu au micro sans durée fiscale n'a pas de linéaire réputé : la liasse le laisse à classer, la fiche aussi. */
	public function testWithoutFiscalDurationIsToClassify(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->insertMicroFinancialYears(['2023']);

		$eAssetInserted = $this->insertAsset([
			'acquisitionDate' => '2023-03-01',
			'startDate' => '2023-03-01',
			'resumeDate' => '2024-01-01',
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'endedDate' => self::ENDED_DATE,
			'amountSold' => 500.0,
		]);

		$eAsset = AssetLib::getById($eAssetInserted['id']);
		AssetLib::prepareSummary($eAsset, AssetLib::getDisposalFinancialYear($eAsset));

		$this->assertFalse($eAsset['disposalFiscal']['isClassified'], 'à classer');
		$this->assertTrue($eAsset['disposalFiscal']['isReputedDurationMissing'], 'faute de durée fiscale');
		$this->assertEquals(NULL, $eAsset['fiscalNetValue'], 'sans valeur nette fiscale, qui manquerait des linéaires réputés');

		$h = new AssetUi()->getFiscalDisposal($this->getStructure(), $eAsset, []);

		$this->assertTrue(str_contains($h, '<h3 class="mt-2">'.s("Plus-value ou moins-value fiscale").'</h3>'), 'sous un titre qui ne présume pas du sens');
		$this->assertTrue(str_contains($h, '<span class="util-not-auto">'.s("À classer").'</span> <span class="color-muted">'.s("durée fiscale absente").'</span>'), 'avec le motif de la liasse');
		$this->assertTrue($eAsset->assertUpdateFiscal(), 'et la durée se saisit encore sur la fiche sortie');

	}

	/** Une vente enregistrée sans prix, avant que le panneau ne l'exige : aucun geste de la fiche ne le saisit après coup, le message n'y mène donc pas. */
	public function testWithoutPriceIsToClassify(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetInserted = $this->insertAsset([
			'acquisitionDate' => '2026-01-01',
			'startDate' => '2026-01-01',
			'endedDate' => self::ENDED_DATE,
			'amountSold' => NULL,
		]);

		$eAsset = AssetLib::getById($eAssetInserted['id']);
		AssetLib::prepareSummary($eAsset, AssetLib::getDisposalFinancialYear($eAsset));

		$this->assertFalse($eAsset['disposalFiscal']['isClassified'], 'à classer');
		$this->assertTrue($eAsset['isPriceMissing'], 'le prix non saisi');
		$this->assertEquals(round(-$eAsset['netValue'], 2), $eAsset['disposalResult'], 'le résultat de l\'écran de clôture, sortie comptée à zéro');

		$h = new AssetUi()->getFiscalDisposal($this->getStructure(), $eAsset, []);

		$this->assertTrue(str_contains($h, '<span class="color-muted">'.s("prix de cession absent").'</span>'), 'au motif du prix');
		$this->assertFalse(str_contains($h, s("Modifier l'immobilisation")), 'sans lien vers la modification de la fiche');

	}

	/**
	 * Une vente au prix saisi d'un terrain sans date d'acquisition ni de mise en service : sa durée de
	 * détention ne se calcule pas, et les deux dates se corrigent par la modification de la fiche. Le bien
	 * ne s'amortit pas, faute de quoi son plan demanderait une date de départ.
	 */
	public function testWithoutEntryDateIsToClassify(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetInserted = $this->insertAsset([
			'accountNumber' => '211',
			'accountLabel' => \account\AccountLabelLib::pad('211'),
			'description' => 'Terrain',
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'acquisitionDate' => NULL,
			'startDate' => NULL,
			'endedDate' => self::ENDED_DATE,
			'amountSold' => 500.0,
		]);

		$eAsset = AssetLib::getById($eAssetInserted['id']);
		AssetLib::prepareSummary($eAsset, AssetLib::getDisposalFinancialYear($eAsset));

		$this->assertFalse($eAsset['disposalFiscal']['isClassified'], 'à classer');
		$this->assertEquals(NULL, $eAsset['disposalFiscal']['entryDate'], 'faute de date d\'entrée');
		$this->assertEquals(500.0, $eAsset['disposalFiscal']['price'], 'le prix est là');
		$this->assertFalse($eAsset['disposalFiscal']['isReputedDurationMissing'], 'la durée fiscale aussi');

		$this->assertTrue($eAsset->assertUpdateFiscal(), 'et les deux dates se saisissent encore sur la fiche sortie');

	}

	// ----- Les régimes -----

	/** À l'impôt sur les sociétés, le long terme ne s'applique plus qu'aux titres (article 219 du CGI, I, a quater) : la fiche ne ventile rien. */
	public function testCorporateTaxShowsNoVentilation(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		// Sans build() : le choix de l'impôt se fait à l'ouverture de l'exercice, que le décor ne rejoue pas.
		\financialYear\FinancialYear::model()->update($this->eFinancialYear(), ['incomeTax' => \financialYear\FinancialYear::IS]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eAssetSold = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetSold, AssetLib::getDisposalFinancialYear($eAssetSold));

		$this->assertEquals([], $eAssetSold['disposalFiscal'], 'aucune ventilation');
		$this->assertEquals(919.33, $eAssetSold['disposalResult'], 'le résultat de cession reste');
		$this->assertEquals('', new AssetUi()->getFiscalDisposal($this->getStructure(), $eAssetSold, []), 'et rien ne s\'affiche sous le résumé');

	}

	/**
	 * Au livre des recettes, la fiche ne montre ni valeur nette comptable ni résultat de cession, que le livre
	 * ne tient pas. La plus-value se déclare pourtant (article 64 bis du CGI, I), sur le linéaire réputé, et la
	 * valeur nette fiscale est alors la seule valeur nette à l'écran.
	 */
	public function testCashReceiptsShowsTheTilesWithoutNetValue(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		// La fiche se saisit à l'engagement, avec le plan du décor, puis l'exercice passe au livre : la plus-value se compare à celle de la comptabilité
		$eAsset = $this->createAsset();

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, FALSE);

		$eAssetSold = $this->assertPanelEqualsSheet($eAsset, $this->input(['vatRate' => '']));

		$this->assertTrue($eAssetSold['isDisposedAtCashReceipts'], 'sortie au livre des recettes');
		$this->assertEquals(119.33, $eAssetSold['disposalFiscal']['reputed'], 'les 179 jours de linéaire réputé');
		$this->assertEquals($this->amounts(shortGain: 919.33), $eAssetSold['disposalFiscal']['amounts'], 'la même plus-value qu\'en comptabilité');
		$this->assertEquals(self::NET_VALUE, $eAssetSold['fiscalNetValue'], 'la valeur nette fiscale, faute de valeur nette comptable à l\'écran');
		$this->assertEquals(self::NET_VALUE, AssetLib::getFiscalNetValue($eAssetSold['disposalFiscal'], NULL), 'comme dans le panneau, dont la sortie n\'écrit rien');

		// La fiche lit aussi ce que la page pose pour la TVA de l'acquisition (`asset/page/index.p.php`)
		AssetLib::prepareValueVat($this->getStructure(), $eAssetSold);

		$h = AssetUi::getSummary($this->getStructure(), $eAssetSold);

		$this->assertFalse(str_contains($h, s("Valeur nette comptable")), 'sans valeur nette comptable');
		$this->assertFalse(str_contains($h, s("Plus-value de cession")), 'ni résultat de cession');
		$this->assertTrue(str_contains(new AssetUi()->getFiscalDisposal($this->getStructure(), $eAssetSold, []), s("Plus-value à court terme")), 'mais avec ses tuiles');

	}

	// ----- Le panneau Céder -----

	/**
	 * Le panneau d'une fiche reprise, ouvert depuis la fiche, par la page elle-même : son résumé lit ce
	 * que `AssetLib::prepareSummary()` pose, et la page doit l'avoir posé avant de le rendre. Le rendu
	 * reprend l'appel de la vue `dispose` (`asset/view/index.v.php`) sur les données de la page.
	 */
	public function testDisposePanelOfAResumedAssetOpens(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$eAsset = $this->createAsset(NULL, [
			'value' => 60000.0,
			'acquisitionDate' => '2023-01-01',
			'startDate' => '2023-01-01',
			'resumeDate' => $eFinancialYear['startDate'],
			'economicDuration' => 120,
			'fiscalDuration' => 120,
			'economicAmortization' => 18000.0,
		]);

		[$data, $panel] = $this->runDisposePage($eAsset);

		$this->assertEquals(42000.0, $data->eAsset['netValue'], 'la page pose la valeur nette de la reprise, 60 000 € amortis de 18 000 €');
		$this->assertTrue(str_contains($panel->body, '<dd>'.\util\TextUi::money(42000.0).'</dd>'), 'le panneau s\'ouvre sur le résumé de la fiche, avec sa valeur nette');
		$this->assertTrue(str_contains($panel->body, 'data-wrapper="fiscal"'), 'et le groupe fiscal, vide jusqu\'à la saisie d\'un motif');

	}

	// ----- Outils -----

	/**
	 * Le panneau simule la sortie sur la fiche en service et lit l'exercice ouvert de la date saisie,
	 * comme `calculateDispose`, puis la sortie s'enregistre : la ventilation du panneau doit être celle
	 * de la fiche relue. Rend la fiche sortie, préparée comme la page la prépare.
	 */
	private function assertPanelEqualsSheet(Asset $eAsset, array $input): Asset {

		$eAssetSimulated = AssetLib::getById($eAsset['id']);
		$disposedValue = AssetLib::getDisposedValue($eAssetSimulated, $input);

		if($disposedValue === NULL) {
			AssetLib::dispose($eAssetSimulated, $input, simulate: TRUE);
		} else {
			AssetLib::disposePartially($eAssetSimulated, $disposedValue, $input, simulate: TRUE);
		}

		$disposalPanel = AssetLib::getFiscalDisposal($eAssetSimulated, \financialYear\FinancialYearLib::getOpenFinancialYearByDate($input['endedDate']));

		$this->assertEquals(Asset::ONGOING, AssetLib::getById($eAsset['id'])['status'], 'la simulation n\'écrit rien');

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $input, sale: FALSE);

		$eAssetDisposed = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetDisposed, AssetLib::getDisposalFinancialYear($eAssetDisposed));

		$this->assertTrue($eAssetDisposed['disposalFiscal'] !== [], 'la fiche sortie a sa ventilation');
		$this->assertEquals($disposalPanel, $eAssetDisposed['disposalFiscal'], 'le panneau annonce ce que la fiche dira');

		// L'exonération, que la page pose sur l'une et l'autre par le même appel
		$eStructure = $this->getStructure();
		$exemptionSheet = AssetLib::getFiscalExemption($eStructure, AssetLib::getDisposalFinancialYear($eAssetDisposed), $eAssetDisposed['disposalFiscal']);

		$this->assertEquals(AssetLib::getFiscalExemption($eStructure, \financialYear\FinancialYearLib::getOpenFinancialYearByDate($input['endedDate']), $disposalPanel), $exemptionSheet, 'et son exonération');
		$this->assertEquals($eAssetDisposed['disposalFiscal']['isClassified'] and $eAssetDisposed['disposalFiscal']['result'] > 0.0, $exemptionSheet !== [], 'lue sur une plus-value classée seulement');

		// Le livre des recettes n'écrit rien à la sortie, et la fiche n'y montre pas de valeur nette
		if($eAssetDisposed['isDisposedAtCashReceipts'] === FALSE) {
			$this->assertEquals($this->getNetValueWritten($eAssetDisposed), $eAssetDisposed['netValue'], 'la valeur nette du résumé est celle que la sortie a portée au 657');
		}

		return $eAssetDisposed;

	}

	/** Le Conteneur, en service, repris à l'ouverture de l'exercice comme sur sa structure. */
	private function createContainer(): Asset {

		return $this->createAsset(NULL, [
			'accountLabel' => '21510000',
			'description' => 'Conteneur',
			'value' => 5300.0,
			'acquisitionDate' => '2023-02-02',
			'startDate' => '2023-02-02',
			'resumeDate' => $this->eFinancialYear()['startDate'],
			'economicDuration' => 120,
			'fiscalDuration' => 120,
			'economicAmortization' => 1544.36,
		]);

	}

	private function getNetValueWritten(Asset $eAsset): float {

		$cOperation = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'amount']])
			->whereAsset($eAsset)
			->getCollection()
			->getColumnCollection('operation');

		return round($cOperation->find(fn($eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS))->sum('amount'), 2);

	}

	private function amounts(float $shortGain = 0.0, float $longGain = 0.0, float $shortLoss = 0.0, float $longLoss = 0.0): array {

		return [
			\taxReturn\FixedAssetLib::SHORT_GAIN => $shortGain,
			\taxReturn\FixedAssetLib::LONG_GAIN => $longGain,
			\taxReturn\FixedAssetLib::SHORT_LOSS => $shortLoss,
			\taxReturn\FixedAssetLib::LONG_LOSS => $longLoss,
		];

	}

	/** Les cessions de la fiche au cadre E de son exercice de sortie. */
	private function getTaxReturnDisposals(Asset $eAsset): array {

		$eFinancialYear = \financialYear\FinancialYearLib::getByDate($eAsset['endedDate']);

		return array_values(array_filter(
			\taxReturn\FixedAssetLib::getDisposals($eFinancialYear, AmortizationLib::getByFinancialYear($eFinancialYear, 'asset')),
			fn(array $disposal) => $disposal['type'] === 'asset' and $disposal['asset'] === $eAsset['id']
		));

	}

	/** Une fiche vendue, écrite telle quelle, `$values` surchargeant le bien du décor. */
	private function insertAsset(array $values): Asset {

		$eAsset = new Asset($values + [
			'accountNumber' => '2154',
			'accountLabel' => \account\AccountLabelLib::pad('2154'),
			'description' => 'Bien venu du micro',
			'value' => 1200.0,
			'residualValue' => 0.0,
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'economicAmortization' => 0.0,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'resumeDate' => NULL,
			'status' => Asset::SOLD,
			'disposalReason' => Asset::SALE,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'createdBy' => $this->getUser(),
		]);

		// Hors Lib et hors build() : une fiche sortie ne se crée pas par AssetLib::create(), elle y entrerait en service et se céderait par AssetLib::dispose(), dont la dotation et les écritures sur un exercice repris supposent les dotations des exercices antérieurs. Le cadre E ne lit que la fiche. build() refuserait aussi une fiche sans prix, que les fiches vendues avant le champ portent.
		Asset::model()->insert($eAsset);

		return $eAsset;

	}

	/** L'historique au micro qu'une structure apporte à son arrivée, avant les exercices de F1. */
	private function insertMicroFinancialYears(array $years): void {

		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();

		foreach($years as $year) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'status' => \financialYear\FinancialYear::CLOSE,
				'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
				'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
				'accountingType' => \financialYear\FinancialYear::CASH,
				'createdBy' => $this->getUser(),
			] + $eFinancialYearLast->extracts(['plan', 'legalCategory']));

			// Hors Lib et hors build() : FinancialYearLib::create() dupliquerait le plan comptable et écrirait au journal de sécurité, dont le réputé ne lit rien. build() refuserait un exercice clos à sa création et un exercice antérieur au premier de la structure.
			\financialYear\FinancialYear::model()->insert($eFinancialYear);

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
