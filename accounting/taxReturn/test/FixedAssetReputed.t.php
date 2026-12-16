<?php
namespace taxReturn;

/**
 * Les amortissements linéaires réputés des exercices au micro-BA ou au livre des recettes
 * (FixedAssetLib::getReputed()), et la cession qu'ils rangent (FixedAssetLib::classifyAsset()).
 *
 * Le réputé se calcule par le plan du registre, qui lit les exercices de la structure : le test pose
 * donc ses exercices au micro dans la transaction, sur F1 dont 2024 à 2027 sont au réel simplifié.
 * Les fiches restent en mémoire, aucune ne s'écrit, et la ligne du registre que reçoit
 * classifyAsset() est écrite en toutes lettres, telle que AmortizationLib::getByFinancialYear()
 * la rend pour la fiche.
 *
 * Lancement : dev/test package=taxReturn file=FixedAssetReputed
 */
class FixedAssetReputedTest extends \account\AccountingTest {

	public function setUp(): void {

		parent::setUp();

		$this->insertFinancialYears(['2010', '2011', '2012'], \financialYear\FinancialYear::CASH_RECEIPTS);
		$this->insertFinancialYears(['2015', '2016', '2017', '2018', '2021', '2022', '2023'], \financialYear\FinancialYear::ACCOUNTING);

	}

	/**
	 * BOI-BA-BASE-15-20 § 60 : machine de 12 000 € acquise le 1er juillet, durée d'usage de dix ans,
	 * cédée 9 500 € le 1er janvier de la troisième année suivante.
	 *
	 * L'exemple du BOFIP compte au demi-exercice (« 12 000 x 10 % x (0,5 +2) »), là où le linéaire se
	 * compte au jour (BOI-BIC-AMT-20-10-20120912 § 240). Le registre compte en année commerciale de
	 * 360 jours, où du 1er juillet au 31 décembre font 180 jours, exactement un demi-exercice : les
	 * deux comptes donnent 3 000 €. Un départ au 20 juillet montre le compte au jour.
	 */
	public function testBofipExample(): void {

		if($this->assertFinancialYears() === FALSE) {
			return;
		}

		// La fiche s'amortit sur cinq ans : ses 6 000 € de dotations ne comptent pas, le réputé les remplace
		$eAsset = $this->getAsset([
			'value' => 12000.0,
			'acquisitionDate' => '2015-07-01',
			'startDate' => '2015-07-01',
			'economicDuration' => 60,
			'fiscalDuration' => 120,
			'endedDate' => '2018-01-01',
			'amountSold' => 9500.0,
		]);

		$reputed = FixedAssetLib::getReputed($eAsset, '2018-01-01', FixedAssetLib::getFinancialYears());

		$this->assertEquals(3000.0, $reputed['reputed'], '600 € sur 2015, 1 200 € sur 2016 et sur 2017, rien le 1er janvier 2018');
		$this->assertEquals(['economic' => 6000.0, 'excess' => 0.0, 'reintegrated' => 0.0], $reputed['replaced'], 'les dotations de la fiche sur ces exercices');

		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 6000.0), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertEquals(9000.0, $disposal['netValue'], 'la valeur nette fiscale du BOFIP');
		$this->assertEquals(500.0, $disposal['result']);
		$this->assertEquals(['shortGain' => 500, 'longGain' => 0, 'shortLoss' => 0, 'longLoss' => 0], $disposal['cases'], 'à court terme, sous les 3 000 € réputés');

		$eAsset['startDate'] = '2015-07-20';

		$reputed = FixedAssetLib::getReputed($eAsset, '2018-01-01', FixedAssetLib::getFinancialYears());

		$this->assertEquals(2936.67, $reputed['reputed'], 'du 20 juillet au 31 décembre, 161 jours sur 360 de la première annuité');

	}

	/**
	 * La cession au livre détaille sa valeur nette fiscale (`AssetLib::getFiscalNetValueCalculation()`) : la machine
	 * du § 60, cédée une année au livre, se lit 12 000 € moins 3 000 € réputés. Un bien qui porte un cumul saisi
	 * d'avant le réputé, ou une cession lue une année tenue selon le plan comptable, garde la ligne seule.
	 */
	public function testFiscalNetValueCalculation(): void {

		$this->setClock('2026-06-15 12:00:00');

		if($this->assertFinancialYears() === FALSE) {
			return;
		}

		$values = [
			'value' => 12000.0,
			'acquisitionDate' => '2015-07-01',
			'startDate' => '2015-07-01',
			'economicDuration' => 60,
			'fiscalDuration' => 120,
			'endedDate' => '2018-01-01',
			'amountSold' => 9500.0,
		];

		$eAsset = $this->getAsset($values);
		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 6000.0), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertEquals(
			['value' => 12000.0, 'reputed' => 3000.0, 'netValue' => 9000.0],
			\asset\AssetLib::getFiscalNetValueCalculation($disposal, $this->getFinancialYear('2010')),
			'au livre, la valeur d\'acquisition moins les amortissements réputés'
		);

		$this->assertEquals(
			NULL,
			\asset\AssetLib::getFiscalNetValueCalculation($disposal, $this->getFinancialYear('2015')),
			'une année tenue selon le plan comptable'
		);

		$eAsset = $this->getAsset(['fiscalAmortizationBefore' => 1000.0, 'reputedFrom' => '2016-01-01'] + $values);
		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 6000.0), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertEquals(
			NULL,
			\asset\AssetLib::getFiscalNetValueCalculation($disposal, $this->getFinancialYear('2010')),
			'un cumul saisi d\'avant le réputé ne se décompose pas'
		);

	}

	/**
	 * Le tracteur de l'audit : 50 000 € acquis le 01/01/2021 au micro, durée d'usage de dix ans, réel au
	 * 01/01/2024 sans amortissement repris, 5 000 € de dotation en 2024 et en 2025, cédé 35 000 € le
	 * 02/01/2026. Le jour couru de 2026 ajoute 13,89 € (5 000 € sur 360) aux dotations et à la plus-value.
	 */
	public function testFromMicro(): void {

		if($this->assertFinancialYears() === FALSE) {
			return;
		}

		$eAsset = $this->getTractor(0.0);

		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 10013.89), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertEquals(15000.0, $disposal['reputed'], 'trois années au micro de 5 000 €');
		$this->assertEquals(25013.89, $disposal['deducted']);
		$this->assertEquals(10013.89, $disposal['result'], 'une plus-value, et non une moins-value de 4 986,11 €');
		$this->assertEquals(['shortGain' => 10014, 'longGain' => 0, 'shortLoss' => 0, 'longLoss' => 0], $disposal['cases'], 'à court terme, sous les amortissements déduits');

		// Repris au passage au réel avec ses 15 000 € du micro : le réputé les remplace, il ne s'y ajoute pas
		$eAsset = $this->getTractor(15000.0);

		$reputed = FixedAssetLib::getReputed($eAsset, '2026-01-02', FixedAssetLib::getFinancialYears());

		$this->assertEquals(['economic' => 15000.0, 'excess' => 0.0, 'reintegrated' => 0.0], $reputed['replaced'], 'la reprise couvre les trois exercices au micro');

		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 25013.89), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertEquals(25013.89, $disposal['deducted'], 'aucun double compte');
		$this->assertEquals(['shortGain' => 10014, 'longGain' => 0, 'shortLoss' => 0, 'longLoss' => 0], $disposal['cases']);

	}

	/**
	 * La fiche lit sa cession par getAssetDisposal(), la liasse par getDisposals() : sur le tracteur de
	 * l'audit écrit dans la transaction et lu par le registre de 2026, les deux rendent la même ligne.
	 */
	public function testAssetDisposalMatchesTaxReturn(): void {

		if($this->assertFinancialYears() === FALSE) {
			return;
		}

		$eAsset = $this->insertTractor([]);
		$eFinancialYear = $this->getFinancialYear('2026');

		$disposal = FixedAssetLib::getAssetDisposal(\asset\AssetLib::getById($eAsset['id']), $eFinancialYear);

		$disposalsTaxReturn = array_values(array_filter(
			FixedAssetLib::getDisposals($eFinancialYear, \asset\AmortizationLib::getByFinancialYear($eFinancialYear, 'asset')),
			fn(array $disposalTaxReturn) => $disposalTaxReturn['asset'] === $eAsset['id']
		));

		$this->assertEquals(15000.0, $disposal['reputed']);
		$this->assertEquals(25013.89, $disposal['deducted']);
		$this->assertEquals(['shortGain' => 10014, 'longGain' => 0, 'shortLoss' => 0, 'longLoss' => 0], $disposal['cases']);
		$this->assertEquals([$disposal], $disposalsTaxReturn, 'la fiche et la liasse rendent la même cession');

		$this->assertEquals([], FixedAssetLib::getAssetDisposal(\asset\AssetLib::getById($eAsset['id']), $this->getFinancialYear('2025')), 'la fiche ne sort pas en 2025');

	}

	/**
	 * Le tracteur de l'audit cédé pour 20 000 € de ses 50 000 € (disposedValue), avec ses dotations de 2024 et
	 * 2025 enregistrées : la fiche et la liasse rendent la même cession, ramenée à la part sortie, et la fiche
	 * passée à getAssetDisposal() garde sa valeur entière et ses dotations, que la projection ne touche que sur
	 * une copie.
	 */
	public function testPartialDisposalMatchesTaxReturn(): void {

		if($this->assertFinancialYears() === FALSE) {
			return;
		}

		$eAssetInserted = $this->insertTractor(['disposedValue' => 20000.0, 'status' => \asset\Asset::SOLD]);

		foreach(['2024', '2025'] as $year) {

			$eAmortization = new \asset\Amortization([
				'asset' => $eAssetInserted,
				'amount' => 5000.0,
				'type' => \asset\Amortization::ECONOMIC,
				'date' => $year.'-12-31',
				'financialYear' => $this->getFinancialYear($year),
			]);

			// Hors Lib et hors build() : une dotation s'écrit à la clôture de l'exercice, que le test ne joue pas.
			\asset\Amortization::model()->insert($eAmortization);

		}

		$eFinancialYear = $this->getFinancialYear('2026');
		$eAsset = \asset\AssetLib::getById($eAssetInserted['id']);

		$disposal = FixedAssetLib::getAssetDisposal($eAsset, $eFinancialYear);

		$disposalsTaxReturn = array_values(array_filter(
			FixedAssetLib::getDisposals($eFinancialYear, \asset\AmortizationLib::getByFinancialYear($eFinancialYear, 'asset')),
			fn(array $disposalTaxReturn) => $disposalTaxReturn['asset'] === $eAsset['id']
		));

		$this->assertEquals(20000.0, $disposal['gross'], 'la part sortie');
		$this->assertEquals([$disposal], $disposalsTaxReturn, 'la fiche et la liasse rendent la même cession');

		$this->assertEquals(50000.0, (float)$eAsset['value'], 'la fiche garde sa valeur entière');
		$this->assertEquals([5000.0, 5000.0], array_values($eAsset['cAmortization']->getColumn('amount')), 'la fiche garde ses dotations');

	}

	/**
	 * Le panneau de cession passe une fiche sortie en mémoire seulement, par une simulation : en base, elle est
	 * encore en service. getAssetDisposal() la classe sur ce qu'elle reçoit, comme le tracteur cédé.
	 */
	public function testDisposalInMemory(): void {

		if($this->assertFinancialYears() === FALSE) {
			return;
		}

		$eAssetInserted = $this->insertTractor(['status' => \asset\Asset::ONGOING, 'endedDate' => NULL, 'amountSold' => NULL, 'disposalReason' => NULL]);

		$eAsset = \asset\AssetLib::getById($eAssetInserted['id']);
		$eAsset['status'] = \asset\Asset::SOLD;
		$eAsset['disposalReason'] = \asset\Asset::SALE;
		$eAsset['endedDate'] = '2026-01-02';
		$eAsset['amountSold'] = 35000.0;

		$disposal = FixedAssetLib::getAssetDisposal($eAsset, $this->getFinancialYear('2026'));

		$this->assertEquals(25013.89, $disposal['deducted']);
		$this->assertEquals(['shortGain' => 10014, 'longGain' => 0, 'shortLoss' => 0, 'longLoss' => 0], $disposal['cases']);

	}

	/** Un terrain n'a aucun amortissement réputé. */
	public function testLand(): void {

		if($this->assertFinancialYears() === FALSE) {
			return;
		}

		$eAsset = $this->getAsset([
			'accountLabel' => '21110000',
			'description' => 'Parcelle',
			'value' => 20000.0,
			'economicMode' => \asset\Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'acquisitionDate' => '2021-01-01',
			'startDate' => '2021-01-01',
			'endedDate' => '2026-01-02',
			'amountSold' => 30000.0,
		]);

		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 0.0), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertEquals(0.0, $disposal['reputed']);
		$this->assertTrue($disposal['isClassified'], 'sans durée d\'usage, un terrain se classe');
		$this->assertEquals(['shortGain' => 0, 'longGain' => 10000, 'shortLoss' => 0, 'longLoss' => 0], $disposal['cases']);

	}

	/**
	 * Une cession pendant un exercice au livre des recettes : 10 000 € mis en service le 01/03/2010,
	 * durée d'usage de cinq ans, cédés 7 000 € le 01/09/2012. La fiche s'amortit sur dix ans.
	 */
	public function testCashReceipts(): void {

		if($this->assertFinancialYears() === FALSE) {
			return;
		}

		$eAsset = $this->getAsset([
			'value' => 10000.0,
			'acquisitionDate' => '2010-03-01',
			'startDate' => '2010-03-01',
			'economicDuration' => 120,
			'fiscalDuration' => 60,
			'endedDate' => '2012-09-01',
			'amountSold' => 7000.0,
		]);

		$reputed = FixedAssetLib::getReputed($eAsset, '2012-09-01', FixedAssetLib::getFinancialYears());

		$this->assertEquals(5000.0, $reputed['reputed'], '1 666,67 € sur 300 jours de 2010, 2 000 € sur 2011, 1 333,33 € sur 240 jours de 2012');
		$this->assertEquals(['economic' => 2500.0, 'excess' => 0.0, 'reintegrated' => 0.0], $reputed['replaced']);

		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 2500.0), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertEquals(5000.0, $disposal['netValue']);
		$this->assertEquals(['shortGain' => 2000, 'longGain' => 0, 'shortLoss' => 0, 'longLoss' => 0], $disposal['cases'], 'une plus-value de 2 000 €, et non une moins-value de 500 €');

	}

	/**
	 * Le § 60 de BOI-BA-BASE-15-20 sur une fiche saisie au livre des recettes, comme son formulaire la poste : la
	 * durée d'usage seule, le mode linéaire se posant d'office (`Asset::fiscalMode.forced`). Le livre n'a pas
	 * d'amortissement économique, et seul le réputé se retranche du prix de revient.
	 *
	 * Le registre compte au jour (BOI-BIC-AMT-20-10 § 240, qui ne fixe pas de base) sur l'année de 360 jours des
	 * exemples d'amortissement linéaire du BOFIP : du 1er juillet au 31 décembre font 180 jours, le demi-exercice
	 * de l'exemple, d'où ses 3 000 €.
	 */
	public function testCashReceiptsEntry(): void {

		if($this->assertFinancialYears() === FALSE) {
			return;
		}

		\structure\Structure::getConnected()['eFinancialYear'] = $this->getFinancialYear('2012');

		$fw = new \FailWatch();

		$eAssetEntered = new \asset\Asset();
		$eAssetEntered->build(\asset\AssetLib::getPropertiesCreate(), [
			'description' => 'Machine',
			'accountNumber' => '2154',
			'value' => '12000',
			'acquisitionDate' => '2010-07-01',
			'acquisitionVat' => '1',
			'startDate' => '2010-07-01',
			'fiscalDuration' => '10',
			'fiscalDurationScale' => 'year',
		]);

		$this->assertEquals([], $fw->get(), 'la saisie du livre est acceptée');
		$this->assertEquals([\asset\Asset::WITHOUT, \asset\Asset::LINEAR, 120], [$eAssetEntered['economicMode'], $eAssetEntered['fiscalMode'], $eAssetEntered['fiscalDuration']], 'sans plan économique, linéaire réputé sur dix ans');

		$eAsset = $this->getAsset($eAssetEntered->extracts(['accountLabel', 'value', 'acquisitionDate', 'startDate', 'economicMode', 'fiscalMode', 'fiscalDuration']) + [
			'economicDuration' => NULL,
			'endedDate' => '2013-01-01',
			'amountSold' => 9500.0,
		]);

		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 0.0), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertEquals(3000.0, $disposal['reputed'], '600 € sur 2010, 1 200 € sur 2011 et sur 2012');
		$this->assertEquals(9000.0, $disposal['netValue'], 'la valeur nette fiscale du BOFIP');
		$this->assertEquals(['shortGain' => 500, 'longGain' => 0, 'shortLoss' => 0, 'longLoss' => 0], $disposal['cases'], 'une plus-value de 500 €, à court terme sous les 3 000 € réputés');

		// Vendu après sa durée d'usage, le bien a une valeur nette fiscale nulle, jamais négative (BOI-BIC-AMT-20-10 § 210)
		$eAsset['fiscalDuration'] = 24;

		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 0.0), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertEquals([12000.0, 0.0], [$disposal['reputed'], $disposal['netValue']], 'le réputé s\'arrête au prix de revient');

	}

	/** Sans durée d'usage, un bien détenu au micro reste à classer plutôt que calculé sur une durée devinée. */
	public function testDurationMissing(): void {

		if($this->assertFinancialYears() === FALSE) {
			return;
		}

		$eAsset = $this->getAsset([
			'value' => 8000.0,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'acquisitionDate' => '2021-01-01',
			'startDate' => '2021-01-01',
			'endedDate' => '2026-01-02',
			'amountSold' => 3000.0,
		]);

		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 8000.0), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertTrue($disposal['isReputedDurationMissing']);
		$this->assertFalse($disposal['isClassified']);
		$this->assertEquals(NULL, $disposal['result']);

		// Une durée d'usage saisie à zéro n'en est pas une
		$eAsset['fiscalDuration'] = 0;

		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 8000.0), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertTrue($disposal['isReputedDurationMissing'], 'durée d\'usage à zéro');
		$this->assertFalse($disposal['isClassified']);

		$eAsset['fiscalDuration'] = NULL;

		// Une plantation non amortissable (2125) n'a pas de réputé, donc pas besoin de durée fiscale
		$eAssetPlantation = $this->getAsset([
			'accountLabel' => '21250000',
			'description' => 'Plantation',
			'value' => 8000.0,
			'economicMode' => \asset\Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'acquisitionDate' => '2021-01-01',
			'startDate' => '2021-01-01',
			'endedDate' => '2026-01-02',
			'amountSold' => 3000.0,
		]);

		$disposal = FixedAssetLib::classifyAsset($eAssetPlantation, $this->getAmortization($eAssetPlantation, 0.0), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertFalse($disposal['isReputedDurationMissing'], 'un 2125 sans durée fiscale');
		$this->assertTrue($disposal['isClassified']);
		$this->assertEquals(0.0, $disposal['reputed']);

		// Acquis au réel, le même bien se classe sur ses dotations, comme avant
		$eAsset['acquisitionDate'] = '2024-01-01';
		$eAsset['startDate'] = '2024-01-01';

		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 1602.22), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertFalse($disposal['isReputedDurationMissing']);
		$this->assertEquals(0.0, $disposal['reputed']);
		$this->assertEquals(['shortGain' => 0, 'longGain' => 0, 'shortLoss' => 3398, 'longLoss' => 0], $disposal['cases']);

	}

	/**
	 * Un bien mis en service en 2019, une année qu'aucun exercice de Ouvretaferme ne couvre : 2019 et 2020 prennent le
	 * régime de 2021, au micro, et le réputé court depuis la mise en service. 2024 et 2025, au réel, gardent la fiche.
	 */
	public function testUnknownFinancialYear(): void {

		if($this->assertFinancialYears() === FALSE) {
			return;
		}

		$eAsset = $this->getAsset([
			'value' => 10000.0,
			'acquisitionDate' => '2019-01-01',
			'startDate' => '2019-01-01',
			'endedDate' => '2026-01-02',
			'amountSold' => 4000.0,
		]);

		$reputed = FixedAssetLib::getReputed($eAsset, '2026-01-02', FixedAssetLib::getFinancialYears());

		$this->assertEquals(5000.0, $reputed['reputed'], '1 000 € sur 2019 et 2020, comptés au micro de 2021, puis sur 2021, 2022 et 2023');
		$this->assertEquals(['economic' => 5000.0, 'excess' => 0.0, 'reintegrated' => 0.0], $reputed['replaced'], 'les dotations de la fiche sur ces cinq années, et non celles de 2024 et 2025');

	}

	/**
	 * Acheté au micro le 01/06/2023 et mis en service au réel le 01/03/2024 : aucun réputé n'est compté entre
	 * les deux dates, et la cession le signale. Un bien mis en service au micro, ou à une date qu'aucun exercice
	 * ne couvre, ne le signale pas.
	 */
	public function testStartedAtReal(): void {

		if($this->assertFinancialYears() === FALSE) {
			return;
		}

		$eAsset = $this->getAsset([
			'value' => 50000.0,
			'acquisitionDate' => '2023-06-01',
			'startDate' => '2024-03-01',
			'endedDate' => '2026-01-02',
			'amountSold' => 35000.0,
		]);

		$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 9180.56), FixedAssetLib::getFinancialYears(), 0.0);

		$this->assertEquals([TRUE, 0.0], [$disposal['isStartedAtReal'], $disposal['reputed']], 'mis en service au réel, sans réputé');
		$this->assertEquals(40819.44, $disposal['netValue'], 'sa valeur d\'entrée au réel est son coût, sans réputé à retrancher');

		$eAsset['startDate'] = '2023-07-01';
		$this->assertFalse(FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 9180.56), FixedAssetLib::getFinancialYears(), 0.0)['isStartedAtReal'], 'mis en service au micro');

		$eAsset['acquisitionDate'] = '2019-06-01';
		$eAsset['startDate'] = '2024-03-01';
		$this->assertFalse(FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, 9180.56), FixedAssetLib::getFinancialYears(), 0.0)['isStartedAtReal'], 'acheté pendant une année sans exercice');

	}

	private function getTractor(float $economicAmortization): \asset\Asset {

		return $this->getAsset([
			'value' => 50000.0,
			'acquisitionDate' => '2021-01-01',
			'startDate' => '2021-01-01',
			'resumeDate' => '2024-01-01',
			'economicAmortization' => $economicAmortization,
			'endedDate' => '2026-01-02',
			'amountSold' => 35000.0,
		]);

	}

	/** Le tracteur de getTractor(), écrit en base pour être lu par le registre, en service ou sorti selon `$values`. */
	private function insertTractor(array $values): \asset\Asset {

		$eAssetTractor = $this->getTractor(0.0);

		$eAsset = new \asset\Asset($values + $eAssetTractor->extracts(['description', 'value', 'residualValue', 'economicMode', 'economicDuration', 'economicAmortization', 'fiscalMode', 'fiscalDuration', 'isExcess', 'excessAmortization', 'excessRecovery', 'acquisitionDate', 'startDate', 'resumeDate', 'endedDate', 'amountSold', 'status', 'disposalReason']) + [
			'accountNumber' => '2154',
			'accountLabel' => \account\AccountLabelLib::pad('2154'),
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		// Hors Lib et hors build() : build() vérifierait que le compte, son libellé, son numéro et le type de la fiche concordent, et le test les pose d'une seule valeur, 2154. Une fiche sortie ne se crée pas non plus par AssetLib::create() : elle y entrerait en service puis se céderait par AssetLib::dispose(), qui écrirait les écritures de cession, alors que le registre ne lit que la fiche.
		\asset\Asset::model()->insert($eAsset);

		return $eAsset;

	}

	private function getFinancialYear(string $year): \financialYear\FinancialYear {

		return \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->whereStartDate($year.'-01-01')
			->get();

	}

	private function getAsset(array $values): \asset\Asset {

		return new \asset\Asset($values + [
			'id' => 1,
			'accountLabel' => '21540000',
			'description' => 'Tracteur',
			'residualValue' => 0.0,
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 120,
			'economicAmortization' => 0.0,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 120,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'reintegratedAmortization' => 0.0,
			'resumeDate' => NULL,
			'fiscalAmortizationBefore' => NULL,
			'reputedFrom' => NULL,
			'status' => \asset\Asset::SOLD,
			'disposalReason' => \asset\Asset::SALE,
			'splitFrom' => new \asset\Asset(),
			'cRevision' => new \Collection(),
			'cAmortization' => new \Collection(),
		]);

	}

	/** La ligne du registre de l'exercice de cession, réduite à ce que la cession en lit. */
	private function getAmortization(\asset\Asset $eAsset, float $economic): array {

		return [
			'asset' => $eAsset,
			'economic' => ['endFinancialYearValue' => $economic],
			'excess' => ['endFinancialYearValue' => 0.0],
			'reintegrated' => 0.0,
			'reintegratedOnDisposal' => 0.0,
		];

	}

	private function insertFinancialYears(array $years, string $accountingMode): void {

		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();
		$eUser = \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get();

		foreach($years as $year) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'status' => \financialYear\FinancialYear::CLOSE,
				'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
				'accountingMode' => $accountingMode,
				'accountingType' => \financialYear\FinancialYear::CASH,
				'createdBy' => $eUser,
			] + $eFinancialYearLast->extracts(['plan', 'legalCategory']));

			// Hors Lib et hors build() : FinancialYearLib::create() dupliquerait le plan comptable et écrirait au journal de sécurité, dont le réputé ne lit rien. build() refuserait un exercice clos à sa création et un exercice antérieur au premier de la structure : les exercices posés ici sont l'historique au micro qu'une structure apporte à son arrivée.
			\financialYear\FinancialYear::model()->insert($eFinancialYear);

		}

		// La liste des exercices est mémoïsée par structure : sans la vider, ceux qu'on vient d'insérer
		// resteraient invisibles au plan du registre.
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function assertFinancialYears(): bool {

		$financialYears = [];

		foreach(FixedAssetLib::getFinancialYears() as $financialYear) {
			$financialYears[mb_substr($financialYear['startDate'], 0, 4)] = $financialYear['isReputed'];
		}

		ksort($financialYears);

		return $this->assertEquals(
			['2010' => TRUE, '2011' => TRUE, '2012' => TRUE, '2015' => TRUE, '2016' => TRUE, '2017' => TRUE, '2018' => TRUE, '2021' => TRUE, '2022' => TRUE, '2023' => TRUE, '2024' => FALSE, '2025' => FALSE, '2026' => FALSE],
			array_intersect_key($financialYears, array_flip(['2010', '2011', '2012', '2015', '2016', '2017', '2018', '2021', '2022', '2023', '2024', '2025', '2026'])),
			'les exercices au micro posés par le test, et ceux de F1 au réel'
		);

	}

}
?>
