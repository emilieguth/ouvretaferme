<?php
namespace taxReturn;

/**
 * Les amortissements réputés d'un bien mis en service avant le premier exercice de Ouvretaferme
 * (FixedAssetLib::getReputed(), lot L30 de cession-immo) : ils courent depuis la mise en service quand le
 * premier exercice est réputé, sauf pour une fiche reprise, qui garde son cumul repris, et pour les années
 * qu'une fiche déclare hors micro (`fiscalAmortizationBefore` jusqu'à `reputedFrom`).
 *
 * Le test pose 2021, 2022 et 2023 au micro dans la transaction, sur F1 dont 2024 à 2027 sont au réel
 * simplifié : la structure arrive dans Ouvretaferme en 2021. Les fiches restent en mémoire, comme dans
 * FixedAssetReputed.t.php.
 *
 * Lancement : dev/test package=taxReturn file=FixedAssetReputedBeforeOtf
 */
class FixedAssetReputedBeforeOtfTest extends \account\AccountingTest {

	const YEARS = ['2021', '2022', '2023'];

	public function setUp(): void {

		parent::setUp();

		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();
		$eUser = \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get();

		foreach(self::YEARS as $year) {

			$eFinancialYear = new \financialYear\FinancialYear([
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'status' => \financialYear\FinancialYear::CLOSE,
				'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
				'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
				'accountingType' => \financialYear\FinancialYear::CASH,
				'createdBy' => $eUser,
			] + $eFinancialYearLast->extracts(['plan', 'legalCategory']));

			// Hors Lib et hors build() : FinancialYearLib::create() dupliquerait le plan comptable et écrirait au journal de sécurité, dont le réputé ne lit rien. build() refuserait un exercice clos à sa création et un exercice antérieur au premier de la structure : les exercices posés ici sont l'historique au micro qu'une structure apporte à son arrivée.
			\financialYear\FinancialYear::model()->insert($eFinancialYear);

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Un bien de 10 000 € mis en service le 01/01/2018, durée d'usage de dix ans, cédé le 02/01/2026 : 2018, 2019
	 * et 2020 prennent le régime du premier exercice, au micro, et s'ajoutent aux trois exercices au micro.
	 */
	public function testFromStartDate(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($this->setRegime($accountingMode, \financialYear\FinancialYear::MICRO_BA) === FALSE) {
				return;
			}

			$eAsset = $this->getAsset($accountingMode, []);

			$reputed = FixedAssetLib::getReputed($eAsset, '2026-01-02', FixedAssetLib::getFinancialYears());

			$this->assertEquals(6000.0, $reputed['reputed'], $accountingMode.' : 1 000 € sur chacune des années 2018 à 2023, et non 3 000 € sur les seuls exercices au micro');
			$this->assertEquals(0.0, $reputed['fiscalBefore'], $accountingMode);
			$this->assertEquals(['economic' => ($accountingMode === \financialYear\FinancialYear::ACCOUNTING) ? 6000.0 : 0.0, 'excess' => 0.0, 'reintegrated' => 0.0], $reputed['replaced'], $accountingMode.' : les dotations de la fiche sur ces six années');

		});

	}

	/**
	 * La même machine au réel jusqu'au 31/12/2020 : 4 500 € déduits en dégressif, puis le micro au 01/01/2021. Le
	 * cumul déclaré remplace 2018 à 2020, et le réputé reprend l'annuité d'origine de 1 000 € (arbitrage A).
	 */
	public function testDeclaredBefore(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($this->setRegime($accountingMode, \financialYear\FinancialYear::MICRO_BA) === FALSE) {
				return;
			}

			$eAsset = $this->getAsset($accountingMode, ['fiscalAmortizationBefore' => 4500.0, 'reputedFrom' => '2021-01-01']);

			$reputed = FixedAssetLib::getReputed($eAsset, '2026-01-02', FixedAssetLib::getFinancialYears());

			$this->assertEquals([3000.0, 4500.0], [$reputed['reputed'], $reputed['fiscalBefore']], $accountingMode.' : 2021 à 2023 en réputé, 2018 à 2020 au cumul déclaré');
			$this->assertEquals(($accountingMode === \financialYear\FinancialYear::ACCOUNTING) ? 6000.0 : 0.0, $reputed['replaced']['economic'], $accountingMode.' : les dotations de la fiche d\'avant 2021 sont remplacées comme les autres');

			$economic = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING) ? 8002.78 : 0.0;
			$disposal = FixedAssetLib::classifyAsset($eAsset, $this->getAmortization($eAsset, $economic), FixedAssetLib::getFinancialYears(), 0.0);

			$this->assertEquals(round($economic - $reputed['replaced']['economic'] + 3000.0 + 4500.0, 2), $disposal['deducted'], $accountingMode.' : le cumul déclaré entre dans les amortissements déduits');

			// Le réputé reprend en cours d'année : 2020 lui revient, le cumul ne couvre que 2018 et 2019
			$eAsset['fiscalAmortizationBefore'] = 2500.0;
			$eAsset['reputedFrom'] = '2020-01-01';

			$reputed = FixedAssetLib::getReputed($eAsset, '2026-01-02', FixedAssetLib::getFinancialYears());

			$this->assertEquals([4000.0, 2500.0], [$reputed['reputed'], $reputed['fiscalBefore']], $accountingMode);

			// Plafonné au prix de revient : 9 500 € déduits au réel laissent 500 € au réputé
			$eAsset['fiscalAmortizationBefore'] = 9500.0;
			$eAsset['reputedFrom'] = '2021-01-01';

			$reputed = FixedAssetLib::getReputed($eAsset, '2026-01-02', FixedAssetLib::getFinancialYears());

			$this->assertEquals([500.0, 9500.0], [$reputed['reputed'], $reputed['fiscalBefore']], $accountingMode.' : le cumul ne dépasse pas le prix de revient');

		});

	}

	/**
	 * Une fiche reprise garde son cumul repris pour les années d'avant sa reprise (décidé le
	 * 21/10/2026) : 2 500 € repris au 01/01/2021, là où le réputé de 2018 à 2020 vaudrait 3 000 €. Ni le réputé ni
	 * la part remplacée ne changent d'un centime.
	 */
	public function testResumedUnchanged(): void {

		if($this->setRegime(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::MICRO_BA) === FALSE) {
			return;
		}

		$eAsset = $this->getAsset(\financialYear\FinancialYear::ACCOUNTING, ['resumeDate' => '2021-01-01', 'economicAmortization' => 2500.0]);

		$reputed = FixedAssetLib::getReputed($eAsset, '2026-01-02', FixedAssetLib::getFinancialYears());

		$this->assertEquals([3000.0, 0.0], [$reputed['reputed'], $reputed['fiscalBefore']], 'les seuls exercices au micro, comme avant L30');
		$this->assertEquals(\asset\AmortizationLib::getAmortizedOn($eAsset, ['2021-01-01', '2022-01-01', '2023-01-01']), $reputed['replaced'], 'la reprise ne se remplace que sur les exercices au micro');
		$this->assertFalse(FixedAssetLib::isReputedBefore($eAsset));

	}

	/** Un premier exercice au réel laisse la fiche faire foi sur les années d'avant, comme avant L30. */
	public function testFirstAtReal(): void {

		if($this->setRegime(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE) === FALSE) {
			return;
		}

		$eAsset = $this->getAsset(\financialYear\FinancialYear::ACCOUNTING, []);

		$reputed = FixedAssetLib::getReputed($eAsset, '2026-01-02', FixedAssetLib::getFinancialYears());

		$this->assertEquals([0.0, 0.0], [$reputed['reputed'], $reputed['fiscalBefore']]);
		$this->assertEquals(['economic' => 0.0, 'excess' => 0.0, 'reintegrated' => 0.0], $reputed['replaced']);

	}

	/**
	 * Mis en service le 01/03/2014, sous le forfait : une fiche qui naît en déclare le cumul, au plus tôt jusqu'au
	 * 01/01/2016. Une fiche sans cumul, créée avant le champ, garde sa fiche sur les années d'avant.
	 */
	public function testForfait(): void {

		if($this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, \financialYear\FinancialYear::MICRO_BA) === FALSE) {
			return;
		}

		\structure\Structure::getConnected()['eFinancialYear'] = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->whereStartDate('2022-01-01')
			->get();

		$input = [
			'description' => 'Machine',
			'accountNumber' => '2154',
			'value' => '10000',
			'acquisitionDate' => '2014-03-01',
			'acquisitionVat' => '1',
			'startDate' => '2014-03-01',
			'fiscalDuration' => '10',
			'fiscalDurationScale' => 'year',
		];

		$this->assertEquals(['Asset::fiscalAmortizationBefore.before2016'], $this->getFails($input), 'le cumul du forfait est dû');
		$this->assertEquals(['Asset::reputedFrom.outOfRange'], $this->getFails($input + ['fiscalAmortizationBefore' => '1500', 'reputedFrom' => '2015-06-01']), 'jamais sous le forfait');
		$this->assertEquals(['Asset::reputedFrom.missing'], $this->getFails($input + ['fiscalAmortizationBefore' => '1500']), 'le cumul demande sa date');
		$this->assertEquals(['Asset::fiscalAmortizationBefore.inconsistent'], $this->getFails($input + ['fiscalAmortizationBefore' => '12000', 'reputedFrom' => '2016-01-01']), 'au plus le prix de revient');
		$this->assertEquals([], $this->getFails($input + ['fiscalAmortizationBefore' => '1500', 'reputedFrom' => '2016-01-01']));

		// La date préremplie seule ne déclare rien, même hors des bornes
		$fw = new \FailWatch();
		$eAsset = new \asset\Asset();
		$eAsset->build(\asset\AssetLib::getPropertiesCreate(), ['acquisitionDate' => '2019-03-01', 'startDate' => '2019-03-01', 'reputedFrom' => '2016-01-01'] + $input);
		$this->assertEquals([], $fw->get());
		$this->assertEquals(NULL, $eAsset['reputedFrom'], 'effacée sans cumul');

		// Mis en service après le premier exercice, le bien n'a rien à déclarer : la valeur postée s'efface
		$fw = new \FailWatch();
		$eAsset = new \asset\Asset();
		$eAsset->build(\asset\AssetLib::getPropertiesCreate(), ['acquisitionDate' => '2022-03-01', 'startDate' => '2022-03-01', 'fiscalAmortizationBefore' => '1500', 'reputedFrom' => '2016-01-01'] + $input);
		$this->assertEquals([], $fw->get());
		$this->assertEquals([NULL, NULL], [$eAsset['fiscalAmortizationBefore'], $eAsset['reputedFrom']], 'effacés plutôt que refusés');

		$eAssetLegacy = $this->getAsset(\financialYear\FinancialYear::CASH_RECEIPTS, ['acquisitionDate' => '2014-03-01', 'startDate' => '2014-03-01']);

		$this->assertFalse(FixedAssetLib::isReputedBefore($eAssetLegacy));
		$this->assertEquals(3000.0, FixedAssetLib::getReputed($eAssetLegacy, '2026-01-02', FixedAssetLib::getFinancialYears())['reputed'], 'les seuls exercices au micro, comme avant L30');

		$eAssetLegacy['fiscalAmortizationBefore'] = 1500.0;
		$eAssetLegacy['reputedFrom'] = '2016-01-01';

		$reputed = FixedAssetLib::getReputed($eAssetLegacy, '2026-01-02', FixedAssetLib::getFinancialYears());

		$this->assertEquals([8000.0, 1500.0], [$reputed['reputed'], $reputed['fiscalBefore']], '2016 à 2023 en réputé, 2014 et 2015 au cumul déclaré');

	}

	/**
	 * Mis en service sous le forfait et repris : la reprise couvre les années d'avant, la fiche ne doit donc pas le
	 * cumul du forfait. Sans quoi une reprise refuserait tout bien d'avant 2016, la reprise interdisant le cumul
	 * qu'elle exigerait (`resumed`).
	 */
	public function testForfaitResumed(): void {

		// Le premier exercice au micro ou au livre ouvre le cumul du forfait (`isFiscalAmortizationBeforeDeclarable()`) ;
		// la fiche se construit sur l'exercice ouvert de F1, tenu en comptabilité
		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($this->setRegime($accountingMode, \financialYear\FinancialYear::MICRO_BA) === FALSE) {
				return;
			}

			// Une reprise se date au premier jour d'un exercice ouvert (`resumeDate.notOpen`), ceux du test sont clos
			$eFinancialYearOpen = \financialYear\FinancialYear::model()
				->select(\financialYear\FinancialYear::getSelection())
				->whereStatus(\financialYear\FinancialYear::OPEN)
				->sort(['startDate' => SORT_ASC])
				->get();

			\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYearOpen;

			$input = [
				'description' => 'Machine',
				'accountNumber' => '2154',
				'accountLabel' => '21540000',
				'value' => '10000',
				'residualValue' => '0',
				'acquisitionDate' => '2014-03-01',
				'startDate' => '2014-03-01',
				'economicMode' => \asset\Asset::LINEAR,
				'fiscalMode' => \asset\Asset::LINEAR,
				'economicDuration' => '120',
				'fiscalDuration' => '120',
				'economicAmortization' => '7833.33',
				'resumeDate' => $eFinancialYearOpen['startDate'],
			];

			$this->assertEquals([], $this->getFails($input), $accountingMode.' : la reprise tient lieu du cumul du forfait');
			$this->assertEquals(['Asset::fiscalAmortizationBefore.resumed'], $this->getFails($input + ['fiscalAmortizationBefore' => '1500', 'reputedFrom' => '2016-01-01']), $accountingMode.' : et ne le porte pas en plus');
			$this->assertEquals(['Asset::fiscalAmortizationBefore.before2016'], $this->getFails(array_diff_key($input, ['economicAmortization' => TRUE, 'resumeDate' => TRUE])), $accountingMode.' : sans reprise, le cumul reste dû');

		});

	}

	/** Une fiche reprise ne porte pas en plus un cumul d'avant le réputé. */
	public function testResumedRefused(): void {

		if($this->setRegime(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::MICRO_BA) === FALSE) {
			return;
		}

		$eAsset = new \asset\Asset([
			'accountLabel' => '21540000',
			'resumeDate' => '2021-01-01',
			'fiscalAmortizationBefore' => NULL,
			'acquisitionDate' => '2018-01-01',
			'startDate' => '2018-01-01',
		]);

		$this->assertFalse($eAsset->acceptFiscalAmortizationBefore(\financialYear\FinancialYearLib::getFirstFinancialYear()), 'la reprise couvre déjà les années d\'avant');

		$eAsset['fiscalAmortizationBefore'] = 0.0;

		$this->assertTrue($eAsset->acceptFiscalAmortizationBefore(\financialYear\FinancialYearLib::getFirstFinancialYear()), 'sauf la part conservée d\'une cession partielle, qui garde le cumul de son bien d\'origine');

		$eAsset['resumeDate'] = NULL;
		$eAsset['fiscalAmortizationBefore'] = NULL;

		$this->assertTrue($eAsset->acceptFiscalAmortizationBefore(\financialYear\FinancialYearLib::getFirstFinancialYear()));

	}

	/**
	 * Le bloc du formulaire de création, préparé d'après l'écriture d'origine (AssetLib::prepareFiscalAmortizationBefore()) :
	 * ouvert, sans repli et prérempli au 01/01/2016 pour une mise en service sous le forfait, montré fermé et sans date pour 2019,
	 * caché pour un terrain, qui ne s'amortit pas.
	 */
	public function testFormBlock(): void {

		if($this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, \financialYear\FinancialYear::MICRO_BA) === FALSE) {
			return;
		}

		$getAsset = function(string $accountLabel, string $date): \asset\Asset {
			$eAsset = new \asset\Asset();
			\asset\AssetLib::prepareFiscalAmortizationBefore($eAsset, new \journal\Operation(['accountLabel' => $accountLabel, 'date' => $date]));
			return $eAsset;
		};

		$eAsset = $getAsset('21540000', '2014-03-01');

		$this->assertEquals(['isRendered' => TRUE, 'firstStartDate' => '2021-01-01', 'isFirstCashReceipts' => TRUE, 'isShown' => TRUE, 'isOpen' => TRUE, 'isLocked' => TRUE], $eAsset['fiscalAmortizationBeforeBlock'], 'ouvert d\'office avant le micro-BA, et sans repli puisque le cumul est dû');
		$this->assertEquals('2016-01-01', $eAsset['reputedFrom'], 'et prérempli à l\'entrée du micro-BA');

		$eAsset = $getAsset('21540000', '2019-03-01');

		$this->assertEquals(['isRendered' => TRUE, 'firstStartDate' => '2021-01-01', 'isFirstCashReceipts' => TRUE, 'isShown' => TRUE, 'isOpen' => FALSE, 'isLocked' => FALSE], $eAsset['fiscalAmortizationBeforeBlock'], 'montré fermé');
		$this->assertFalse($eAsset->offsetExists('reputedFrom'), 'sans date proposée tant qu\'il est fermé');

		$this->assertFalse($getAsset('21110000', '2014-03-01')['fiscalAmortizationBeforeBlock']['isShown'], 'un terrain ne déclare rien');
		$this->assertFalse($getAsset('21540000', '2022-03-01')['fiscalAmortizationBeforeBlock']['isShown'], 'ni un bien mis en service après le premier exercice');
		$this->assertTrue($getAsset('21540000', '2022-03-01')['fiscalAmortizationBeforeBlock']['isRendered'], 'que la saisie d\'une date peut montrer');

	}

	/** Pose le régime des trois exercices du test, et vérifie qu'ils sont bien les premiers de la structure. */
	private function setRegime(string $accountingMode, string $taxSystem): bool {

		// Hors Lib : une écriture de masse sur les exercices posés par le test, que FinancialYearLib::update() refuserait sur un exercice clos
		\financialYear\FinancialYear::model()
			->whereStartDate('IN', array_map(fn(string $year) => $year.'-01-01', self::YEARS))
			->update(['accountingMode' => $accountingMode, 'taxSystem' => $taxSystem]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		return $this->assertEquals('2021-01-01', \financialYear\FinancialYearLib::getFirstFinancialYear()['startDate'], 'le premier exercice de la structure est celui du test');

	}

	private function getAsset(string $accountingMode, array $values): \asset\Asset {

		$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

		return new \asset\Asset($values + [
			'id' => 1,
			'accountLabel' => '21540000',
			'description' => 'Machine',
			'value' => 10000.0,
			'residualValue' => 0.0,
			'economicMode' => $isAccounting ? \asset\Asset::LINEAR : \asset\Asset::WITHOUT,
			'economicDuration' => $isAccounting ? 120 : NULL,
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
			'acquisitionDate' => '2018-01-01',
			'startDate' => '2018-01-01',
			'endedDate' => '2026-01-02',
			'amountSold' => 4000.0,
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

	private function getFails(array $input): array {

		$fw = new \FailWatch();

		new \asset\Asset()->build(\asset\AssetLib::getPropertiesCreate(), $input);

		return array_column($fw->get(), 1);

	}

}
?>
