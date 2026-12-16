<?php
namespace asset;

/**
 * Le plan d'amortissement dégressif.
 *
 * Le taux dégressif est le taux linéaire multiplié par un coefficient — 1,25 de trois à quatre ans,
 * 1,75 de cinq à six, 2,25 au-delà — et l'annuité se calcule sur la valeur nette restante, non sur
 * la base d'origine. Dès que le taux linéaire sur la durée résiduelle dépasse le taux dégressif, on
 * bascule en linéaire pour solder : c'est le max() du moteur.
 *
 * Ces cas ont été calculés à la main puis confrontés au moteur avant toute modification : ils fixent
 * le comportement de référence, pour que l'alignement du dégressif sur le linéaire — avance par les
 * exercices réels, proratisation, priorité aux dotations enregistrées, révisions — ne déplace aucun
 * chiffre au passage.
 *
 * Lancement : dev/test package=asset file=DegressivePlan
 */
class DegressivePlanTest extends \account\AccountingTest {

	/**
	 * La liste des exercices est mémoïsée. Un test qui en insère un doit donc vider le cache avant de
	 * lire — et après, sinon l'exercice qu'il vient d'annuler par le rollback reste visible des tests
	 * suivants, qui échouent alors sans rapport avec leur objet.
	 *
	 * Passe par `deleteCache()` et non par la réflexion sur `FinancialYearCrud::$cache` : les
	 * mémoïsations ont rejoint le Lib, où elles peuvent être invalidées, et le vidage par réflexion
	 * était devenu inerte sans que rien ne le signale.
	 */
	private function clearFinancialYearCache(): void {

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->clearFinancialYearCache();

	}

	private function eAsset(float $value, int $duration, string $startDate, \Collection $cAmortization = new \Collection(), \Collection $cRevision = new \Collection()): Asset {

		return new Asset([
			'accountLabel' => '21540000', 'accountNumber' => '215',
			'value' => $value, 'residualValue' => 0.0,
			'economicMode' => Asset::DEGRESSIVE, 'economicDuration' => $duration, 'economicDurationScale' => 'month',
			'fiscalMode' => Asset::DEGRESSIVE, 'fiscalDuration' => $duration, 'fiscalDurationScale' => 'month',
			'acquisitionDate' => $startDate, 'startDate' => $startDate,
			'resumeDate' => NULL, 'endedDate' => NULL, 'isExcess' => FALSE, 'reintegratedAmortization' => 0.0,
			'cAmortization' => $cAmortization, 'cRevision' => $cRevision,
		]);

	}

	/** Les dotations du plan, dans l'ordre des exercices. */
	private function dotations(Asset $eAsset): array {

		return array_map(
			fn($period) => $period['amortizationValue'],
			AmortizationLib::computeTable($eAsset)
		);

	}

	/**
	 * Un exercice plus court que douze mois ne porte qu'une fraction d'annuité — six mois, la moitié.
	 * Le dégressif avançait d'un an sur les dates de l'exercice précédent et ne proratisait rien : sur
	 * une structure dont un exercice n'est pas calendaire, la dotation partait sur un exercice qui
	 * n'existe pas, et le plan perdait ses annuités suivantes sans le moindre message.
	 *
	 * L'exercice est créé ici plutôt que cherché : aucune structure du parc n'a d'exercice court
	 * ailleurs qu'en première année, où le prorata d'entrée masque le défaut.
	 */
	public function testShortFinancialYearIsProrated(): void {

		// Le dernier exercice de la structure sert de gabarit : ses réglages fiscaux et son plan
		// comptable sont ceux de la structure, qu'un exercice écrit de toutes pièces devrait deviner.
		// L'exercice court le suit, lu et non daté en dur : posé sur une année que la structure porte
		// déjà, il doublerait un exercice de douze mois et le plan prendrait celui-là.
		$eFinancialYearTemplate = \financialYear\FinancialYearLib::getLastFinancialYear();

		$startDate = date('Y-m-d', strtotime($eFinancialYearTemplate['endDate'].' + 1 DAY'));
		$endDate = date('Y-m-d', strtotime($startDate.' + 6 MONTH - 1 DAY'));

		$eFinancialYearShort = new \financialYear\FinancialYear(
			['startDate' => $startDate, 'endDate' => $endDate]
			+ $eFinancialYearTemplate->extracts(['status', 'accountingType', 'accountingMode', 'taxSystem', 'plan', 'legalCategory'])
			+ ['createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()]
		);

		// Hors Lib et hors build() : FinancialYearLib::create() dupliquerait le plan comptable et écrirait au journal de sécurité, que le calcul d'un plan d'amortissement ne lit pas. build() refuserait un chevauchement, un début hors du 1er du mois, une fin hors d'une fin de mois et une durée hors de 1 à 24 mois : l'exercice commence le lendemain du dernier et dure six mois pleins, et son régime est recopié d'un exercice qui a déjà passé build().
		\financialYear\FinancialYear::model()->insert($eFinancialYearShort);

		// FinancialYearLib::getAll() mémoïse sa liste dans util\Cache, une statique sans purge : sans
		// la vider, l'exercice qu'on vient d'insérer reste invisible et le plan synthétise à sa place
		// un exercice calendaire de douze mois — le test passerait sans rien tester.
		$this->clearFinancialYearCache();

		// Mis en service trois ans avant l'exercice court, le bien traverse trois exercices pleins
		// avant de l'atteindre.
		$dotations = $this->dotations($this->eAsset(10000.0, 60, date('Y-m-d', strtotime($startDate.' - 3 YEAR'))));

		// Les trois premiers exercices sont calendaires et ne bougent pas.
		$this->assertEquals([3500.0, 2275.0, 1478.75], array_slice($dotations, 0, 3), 'les exercices pleins sont inchangés');

		// Le quatrième ne fait que six mois : la moitié de ce qu'il porterait sur douze.
		$this->assertEquals(686.56, $dotations[3] ?? NULL, 'l\'exercice de six mois ne porte qu\'une demi-annuité');

		$this->assertEquals(10000.0, round(array_sum($dotations), 2), 'et le plan solde toujours la base');

	}

	/** Cinq ans, coefficient 1,75 : taux dégressif 35 %, bascule en linéaire au quatrième exercice. */
	public function testFiveYearsFromJanuary(): void {

		$dotations = $this->dotations($this->eAsset(10000.0, 60, '2024-01-01'));

		$this->assertEquals([3500.0, 2275.0, 1478.75, 1373.13, 1373.12], $dotations, 'le plan à cinq ans');
		$this->assertEquals(10000.0, round(array_sum($dotations), 2), 'et il solde la base');

	}

	/** Le même, acquis au 1er juillet : six mois de prorata sur la première annuité. */
	public function testFiveYearsFromJuly(): void {

		$dotations = $this->dotations($this->eAsset(10000.0, 60, '2024-07-01'));

		$this->assertEquals(1750.0, $dotations[0], 'la première annuité est proratisée de moitié');
		$this->assertEquals(2887.5, $dotations[1], 'la deuxième porte sur la valeur nette restante');
		$this->assertEquals(10000.0, round(array_sum($dotations), 2), 'et le plan solde la base');

	}

	/** Huit ans, coefficient 2,25 : la bascule tombe au sixième exercice. */
	public function testEightYears(): void {

		$dotations = $this->dotations($this->eAsset(10000.0, 96, '2024-01-01'));

		$this->assertEquals([2813.0, 2021.7, 1453.0, 1044.27, 750.52, 639.11, 639.2, 639.2], $dotations, 'le plan à huit ans');
		$this->assertEquals(10000.0, round(array_sum($dotations), 2), 'et il solde la base');

	}

	/** Trois ans, coefficient 1,25 : la bascule tombe dès le deuxième exercice. */
	public function testThreeYears(): void {

		$dotations = $this->dotations($this->eAsset(10000.0, 36, '2024-01-01'));

		$this->assertEquals([4167.0, 2916.5, 2916.5], $dotations, 'le plan à trois ans');
		$this->assertEquals(10000.0, round(array_sum($dotations), 2), 'et il solde la base');

	}

	/** Les trois coefficients du barème fiscal, lus sur le premier exercice d'un plan. */
	public function testCoefficients(): void {

		foreach([36 => 41.67, 48 => 31.25, 60 => 35.0, 72 => 29.17, 96 => 28.13] as $duration => $rate) {

			$table = AmortizationLib::computeTable($this->eAsset(10000.0, $duration, '2024-01-01'));

			$this->assertEquals($rate, $table[0]['degressiveRate'], $duration.' mois donne un taux dégressif de '.$rate.' %');

		}

	}

	/**
	 * Une dotation déjà enregistrée fait foi : le plan montre ce qui est en comptabilité, pas ce que
	 * la théorie prévoyait. Le linéaire le fait depuis toujours, le dégressif recalculait tout depuis
	 * la valeur d'origine — si bien que modifier une fiche déjà dotée réécrivait ses exercices clos
	 * avec des montants que le journal contredit.
	 *
	 * Le cas se construit ici parce qu'aucune des dix-neuf fiches dégressives du parc ne porte de
	 * dotation : la mesure sur les données réelles ne peut rien démontrer.
	 */
	public function testRecordedDotationPrevails(): void {

		$eFinancialYear = $this->financialYearByYear('2024');

		// La comptabilité porte 3 000,00 pour 2024, là où la théorie calculerait 3 500,00.
		$cAmortization = new \Collection([
			new Amortization([
				'date' => $eFinancialYear['endDate'],
				'type' => Amortization::ECONOMIC,
				'amount' => 3000.0,
			]),
		]);

		$table = AmortizationLib::computeTable($this->eAsset(10000.0, 60, '2024-01-01', $cAmortization));

		$this->assertEquals(3000.0, $table[0]['amortizationValue'], 'la dotation enregistrée fait foi');

		// La suite repart de ce qui reste réellement : 7 000,00 au taux dégressif de 35 %.
		$this->assertEquals(7000.0, $table[1]['base'], 'la base suivante tient compte du montant réel');
		$this->assertEquals(2450.0, $table[1]['amortizationValue'], 'et l\'annuité suivante en découle');

		$total = array_sum(array_map(fn($period) => $period['amortizationValue'], $table));
		$this->assertEquals(10000.0, round($total, 2), 'le plan solde toujours la base');

	}

	/** Les dotations 2024 et 2025 d'un dégressif 5 ans de 10 000 €, telles qu'en comptabilité. */
	private function cAmortizationDegressiveBooked(): \Collection {

		$cAmortization = new \Collection();

		foreach(['2024-12-31' => 3500.0, '2025-12-31' => 2275.0] as $date => $amount) {
			$cAmortization->append(new Amortization(['date' => $date, 'type' => Amortization::ECONOMIC, 'amount' => $amount]));
		}

		return $cAmortization;

	}

	private function cRevision(int $durationNew): \Collection {

		return new \Collection([
			new Revision([
				'type' => Revision::DURATION,
				'depreciation' => new Depreciation(),
				'date' => '2026-01-01',
				'amortizableBase' => 4225.0,
				'durationOld' => 60,
				'durationNew' => $durationNew,
			]),
		]);

	}

	/**
	 * Une révision de durée en dégressif recalcule le taux sur la durée révisée — coefficient
	 * compris, le barème en dépend — et repart de la valeur nette restante, qui est déjà la nature
	 * du dégressif. Passer de 5 à 8 ans au 1er janvier 2026 : le taux passe de 35 % (20 × 1,75) à
	 * 28,13 % (12,5 × 2,25), appliqué à la VNC de 4 225 €, et la bascule vers le linéaire se compte
	 * sur les 72 mois restants.
	 */
	public function testDurationExtendedOnDegressive(): void {

		$eAsset = $this->eAsset(10000.0, 96, '2024-01-01', $this->cAmortizationDegressiveBooked(), $this->cRevision(96));

		$table = AmortizationLib::computeTable($eAsset);

		// Les exercices dotés et clos gardent leur dotation ET leur taux d'origine.
		$this->assertEquals(3500.0, $table[0]['amortizationValue'], '2024 ne bouge pas');
		$this->assertEquals(2275.0, $table[1]['amortizationValue'], '2025 non plus');
		$this->assertEquals(35.0, $table[1]['degressiveRate'], 'au taux dégressif qui a réellement servi');

		// Le segment révisé : 28,13 % sur la valeur nette restante.
		$this->assertEquals(28.13, $table[2]['degressiveRate'], 'le taux se recalcule sur la durée révisée');
		$this->assertEquals(1188.49, $table[2]['amortizationValue'], '2026 dote 4 225 × 28,13 %');
		$this->assertEquals(854.17, $table[3]['amortizationValue'], '2027 sur la VNC restante');

		// La bascule vers le linéaire tombe quand 1/(années restantes) dépasse 28,13 % : en 2029.
		$this->assertEquals(33.33, $table[5]['rate'], 'la bascule se compte sur la durée révisée');

		$total = array_sum(array_map(fn($period) => $period['amortizationValue'], $table));
		$this->assertEquals(10000.0, round($total, 2), 'et le plan solde la base');

	}

	/** Une durée ramenée au temps déjà couru solde la valeur nette sur l'exercice de la révision. */
	public function testDurationShortenedOnDegressive(): void {

		$eAsset = $this->eAsset(10000.0, 60, '2024-01-01', $this->cAmortizationDegressiveBooked(), $this->cRevision(24));

		$table = AmortizationLib::computeTable($eAsset);

		$this->assertEquals(4225.0, $table[2]['amortizationValue'], 'la VNC entière tombe sur 2026');
		$this->assertEquals(3, count($table), 'et rien après');

	}

	/**
	 * Le dégressif part du 1er jour du mois d'acquisition, pas de la mise en service. Quand les deux
	 * tombent sur des exercices différents — acquis fin décembre, mis en service en février — le
	 * premier exercice porte son mois de dotation : sans ça il restait vide, et le suivant recevait
	 * treize mois d'annuité. Le total était juste, la répartition par exercice non.
	 */
	public function testAcquisitionBeforeCommissioningStartsAtAcquisition(): void {

		$eAsset = new Asset([
			'accountLabel' => '21540000', 'accountNumber' => '215',
			'value' => 10000.0, 'residualValue' => 0.0,
			'economicMode' => Asset::DEGRESSIVE, 'economicDuration' => 60, 'economicDurationScale' => 'month',
			'fiscalMode' => Asset::DEGRESSIVE, 'fiscalDuration' => 60, 'fiscalDurationScale' => 'month',
			'acquisitionDate' => '2024-12-20', 'startDate' => '2025-02-15',
			'resumeDate' => NULL, 'endedDate' => NULL, 'isExcess' => FALSE,
			'cAmortization' => new \Collection(), 'cRevision' => new \Collection(),
		]);

		$table = AmortizationLib::computeTable($eAsset);

		$this->assertEquals('2024-01-01', $table[0]['financialYear']['startDate'], 'le plan s\'ouvre sur l\'exercice de l\'acquisition');
		$this->assertEquals(291.67, $table[0]['amortizationValue'], 'qui porte son mois de dotation : 35 % × 1/12');
		$this->assertEquals(3397.92, $table[1]['amortizationValue'], 'et 2025 dote douze mois sur la valeur nette restante');

		$total = array_sum(array_map(fn($period) => $period['amortizationValue'], $table));
		$this->assertEquals(10000.0, round($total, 2), 'le plan solde la base');

	}

	/**
	 * Le dérogatoire fusionne les tables économique et fiscale par EXERCICE, pas par position. Un
	 * linéaire économique part de la mise en service, un dégressif fiscal du mois d'acquisition :
	 * quand ils s'ouvrent sur deux exercices différents, la fusion par indice mettait la première
	 * annuité fiscale en face du mauvais exercice économique — et tout le dérogatoire glissait d'un
	 * cran.
	 */
	public function testDerogatoireMergesByExercise(): void {

		$eAsset = new Asset([
			'accountLabel' => '21540000', 'accountNumber' => '215',
			'value' => 10000.0, 'residualValue' => 0.0,
			'economicMode' => Asset::LINEAR, 'economicDuration' => 96, 'economicDurationScale' => 'month',
			'fiscalMode' => Asset::DEGRESSIVE, 'fiscalDuration' => 60, 'fiscalDurationScale' => 'month',
			'acquisitionDate' => '2024-12-20', 'startDate' => '2025-02-15',
			'resumeDate' => NULL, 'endedDate' => NULL, 'isExcess' => TRUE, 'isGrant' => FALSE,
			'excessAmortization' => 0.0, 'excessRecovery' => 0.0,
			'cAmortization' => new \Collection(), 'cRevision' => new \Collection(),
		]);

		$table = AmortizationLib::computeTable($eAsset);

		// 2024 n'existe que fiscalement : rien ne s'amortit économiquement, tout part en dérogatoire.
		$this->assertEquals('2024-01-01', $table[0]['financialYear']['startDate'], 'l\'exercice de l\'acquisition ouvre la table');
		$this->assertEquals(0.0, round($table[0]['amortizationValue'], 2), 'sans dotation économique');
		$this->assertEquals(291.67, $table[0]['fiscalAmortizationValue'], 'avec le mois de dotation fiscale');
		$this->assertEquals(291.67, $table[0]['excessDotation'], 'intégralement en dotation dérogatoire');

		// 2025 porte les deux : l'économique proratisé depuis la mise en service, le fiscal plein.
		$this->assertEquals('2025-01-01', $table[1]['financialYear']['startDate'], 'les exercices restent alignés');
		$this->assertEquals(TRUE, $table[1]['amortizationValue'] > 0, 'l\'économique dote depuis la mise en service');
		$this->assertEquals(3397.92, $table[1]['fiscalAmortizationValue'], 'le fiscal sa deuxième annuité');

		// La table fiscale solde ses 10 000 € sur ses cinq exercices, l'économique continue seul après.
		$this->assertEquals(10000.0, $table[4]['fiscalAmortizationValueCumulated'], 'le fiscal est soldé au cinquième exercice');

	}

	/**
	 * Un plan fiscal plus court que l'économique : 1 200 en dégressif sur 120 mois, en linéaire sur 36 au fiscal, mis en
	 * service le 01/01/2026. Le fiscal est soldé fin 2028, et les exercices 2029 à 2035, que seule la table économique
	 * couvre, gardent le cumul fiscal à 1 200 : la colonne « Cumul d'amortissement fiscal » de la fiche le lit.
	 */
	public function testFiscalCumulatedStaysAfterFiscalPlanEnds(): void {

		$eAsset = new Asset([
			'accountLabel' => '21540000', 'accountNumber' => '215',
			'value' => 1200.0, 'residualValue' => 0.0,
			'economicMode' => Asset::DEGRESSIVE, 'economicDuration' => 120, 'economicDurationScale' => 'month',
			'fiscalMode' => Asset::LINEAR, 'fiscalDuration' => 36, 'fiscalDurationScale' => 'month',
			'acquisitionDate' => '2026-01-01', 'startDate' => '2026-01-01',
			'resumeDate' => NULL, 'endedDate' => NULL, 'isExcess' => TRUE, 'isGrant' => FALSE,
			'excessAmortization' => 0.0, 'excessRecovery' => 0.0, 'reintegratedAmortization' => 0.0,
			'cAmortization' => new \Collection(), 'cRevision' => new \Collection(),
		]);

		$cumulated = [];

		foreach(AmortizationLib::computeTable($eAsset) as $period) {
			$cumulated[substr($period['financialYear']['startDate'], 0, 4)] = [round($period['fiscalAmortizationValue'], 2), round($period['fiscalAmortizationValueCumulated'], 2)];
		}

		$this->assertEquals(
			['2026' => [400.0, 400.0], '2027' => [400.0, 800.0], '2028' => [400.0, 1200.0], '2029' => [0.0, 1200.0], '2035' => [0.0, 1200.0]],
			array_intersect_key($cumulated, array_flip(['2026', '2027', '2028', '2029', '2035'])),
			'le cumul fiscal reste au total amorti une fois le plan fiscal soldé'
		);

	}

	/**
	 * Le miroir du chevauchement : un plan fiscal PLUS LONG que l'économique. Une fois l'économique
	 * soldé, les exercices restants n'appartiennent qu'à la table fiscale — et ils ne doivent porter
	 * aucune dotation dérogatoire : la provision suppose une avance fiscale, or ici le fiscal est en
	 * retard, et cet écart se traite en réintégration extra-comptable. Cas réel : « Frais création
	 * GAEC » (structure 7), 12 mois économiques contre 60 fiscaux, où une version intermédiaire du
	 * moteur inventait 0,45 € de dotation dérogatoire par exercice.
	 */
	public function testNoDerogatoireWhenFiscalLagsBehind(): void {

		$eAsset = new Asset([
			'accountLabel' => '21540000', 'accountNumber' => '215',
			'value' => 1200.0, 'residualValue' => 0.0,
			'economicMode' => Asset::LINEAR, 'economicDuration' => 12, 'economicDurationScale' => 'month',
			'fiscalMode' => Asset::LINEAR, 'fiscalDuration' => 60, 'fiscalDurationScale' => 'month',
			'acquisitionDate' => '2024-01-01', 'startDate' => '2024-01-01',
			'resumeDate' => NULL, 'endedDate' => NULL, 'isExcess' => TRUE, 'isGrant' => FALSE,
			'excessAmortization' => 0.0, 'excessRecovery' => 0.0,
			'cAmortization' => new \Collection(), 'cRevision' => new \Collection(),
		]);

		$table = AmortizationLib::computeTable($eAsset);

		$this->assertEquals(5, count($table), 'la table couvre les cinq exercices fiscaux');

		foreach(array_slice($table, 1) as $period) {

			$this->assertEquals(0.0, round($period['amortizationValue'], 2), 'plus rien ne s\'amortit économiquement après le solde');
			$this->assertEquals(0.0, round($period['excessDotation'] ?? 0, 2), 'et aucune dotation dérogatoire n\'est inventée');

		}

	}

	/** Une fiche réellement enregistrée : `isExcess` n'est recalculé que par le Lib, à la création et à la mise à jour. */
	private function eAssetPersisted(array $values): Asset {

		$e = new Asset($values + [
			'accountNumber' => '215',
			'accountLabel' => '21540000',
			'value' => 6100.0,
			'residualValue' => 0.0,
			'description' => 'TEST derogatoire',
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 180,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => '2026-01-01',
			'startDate' => '2026-01-01',
			'status' => Asset::ONGOING,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		Asset::model()->insert($e);

		return $e;

	}

	/**
	 * Un bien sans amortissement fiscal n'ouvre aucun dérogatoire.
	 *
	 * `isExcess()` compare deux durées, et `fiscalDuration` vaut NULL dès que le mode fiscal est
	 * « sans ». PHP caste le NULL vers 0 avant de comparer : `180 > NULL` est vrai, donc toute fiche
	 * sans amortissement fiscal basculait en dérogatoire au premier enregistrement. La clôture y
	 * lisait ensuite une table fiscale vide, en concluait que l'économique la dépassait, et écrivait
	 * chaque année une reprise égale à la dotation entière — un 145 débité qui n'avait jamais été
	 * crédité, et autant de produit inventé au 787.
	 */
	public function testWithoutFiscalAmortizationOpensNoExcess(): void {

		$eAsset = $this->eAssetPersisted([]);

		AssetLib::update($eAsset, ['description', 'isExcess']);

		$this->assertEquals(FALSE, $eAsset['isExcess'], 'la fiche ne bascule pas en dérogatoire');
		$this->assertEquals(FALSE, AssetLib::getById($eAsset['id'])['isExcess'], 'et rien de tel n\'est enregistré');

	}

	/**
	 * Le témoin de la correction précédente : une durée fiscale réellement plus courte ouvre bien le
	 * dérogatoire. Sans lui, écarter le mode « sans » pourrait tout écarter sans que rien ne le dise.
	 */
	public function testShorterFiscalDurationOpensExcess(): void {

		$eAsset = $this->eAssetPersisted([
			'economicDuration' => 96,
			'fiscalMode' => Asset::DEGRESSIVE,
			'fiscalDuration' => 60,
		]);

		AssetLib::update($eAsset, ['description', 'isExcess']);

		$this->assertEquals(TRUE, $eAsset['isExcess'], 'le fiscal plus rapide ouvre le dérogatoire');
		$this->assertEquals(TRUE, AssetLib::getById($eAsset['id'])['isExcess'], 'et il est enregistré');

	}

	/** Une subvention ne déroge jamais, quelles que soient ses durées. */
	public function testGrantNeverOpensExcess(): void {

		$eAsset = $this->eAssetPersisted([
			'accountNumber' => '131',
			'accountLabel' => \account\AccountLabelLib::pad('131'),
			'isGrant' => TRUE,
			'economicDuration' => 96,
			'fiscalMode' => Asset::DEGRESSIVE,
			'fiscalDuration' => 60,
		]);

		AssetLib::update($eAsset, ['description', 'isExcess']);

		$this->assertEquals(FALSE, $eAsset['isExcess'], 'une subvention reste hors du dérogatoire');

	}

	/**
	 * Le dégressif fiscal face à un linéaire économique ouvre le dérogatoire même à durées égales :
	 * les premières annuités dégressives dépassent mécaniquement l'annuité linéaire, et l'écart doit
	 * se doter au 145. Cas réel : quatorze fiches d'une structure du parc, saisies ainsi et restées
	 * hors du dérogatoire tant que la règle ne comparait que les durées.
	 */
	public function testDegressiveFiscalModeOpensExcess(): void {

		$eAsset = $this->eAssetPersisted([
			'fiscalMode' => Asset::DEGRESSIVE,
			'fiscalDuration' => 180,
		]);

		AssetLib::update($eAsset, ['description', 'isExcess']);

		$this->assertEquals(TRUE, $eAsset['isExcess'], 'le dégressif fiscal ouvre le dérogatoire à durées égales');

	}

	/** Deux plans identiques ne dérogent pas : le témoin de l'extension aux modes. */
	public function testIdenticalDegressivePlansOpenNoExcess(): void {

		$eAsset = $this->eAssetPersisted([
			'economicMode' => Asset::DEGRESSIVE,
			'economicDuration' => 60,
			'fiscalMode' => Asset::DEGRESSIVE,
			'fiscalDuration' => 60,
		]);

		AssetLib::update($eAsset, ['description', 'isExcess']);

		$this->assertEquals(FALSE, $eAsset['isExcess'], 'deux plans dégressifs identiques ne dérogent pas');

	}

	/**
	 * Le solde saisi dans le formulaire est un solde net : la décomposition dotations/reprises de
	 * l'ancien outil n'est pas connue. L'update doit donc remettre excessRecovery à zéro, sans quoi
	 * une reprise théorique calculée à la création fausserait le net déclaré.
	 */
	public function testDeclaredExcessBalanceResetsRecovery(): void {

		$eAsset = $this->eAssetPersisted([
			'fiscalMode' => Asset::DEGRESSIVE,
			'fiscalDuration' => 180,
			'excessAmortization' => 100.0,
			'excessRecovery' => 40.0,
		]);

		$eAsset['excessAmortization'] = 250.0;
		AssetLib::update($eAsset, ['excessAmortization']);

		$eAssetStored = AssetLib::getById($eAsset['id']);
		$this->assertEquals(250.0, round((float)$eAssetStored['excessAmortization'], 2), 'le solde déclaré est enregistré');
		$this->assertEquals(0.0, round((float)$eAssetStored['excessRecovery'], 2), 'et les reprises antérieures sont remises à zéro');

	}

	/**
	 * Modifier la durée écrit la nouvelle date de fin, même quand l'appelant ne la nomme pas.
	 *
	 * `getPropertiesUpdate()` ne contient pas `endDate` : le CRUD de la page ne la passe donc jamais,
	 * et la date restait en base sur l'ancienne durée. Mesuré sur la copie de production : quatre
	 * structures sans le moindre import de masse portaient 26 dates de fin périmées, dont une qui en
	 * comptait 18 sur 22 fiches.
	 */
	public function testEndDateFollowsDurationWithoutBeingNamed(): void {

		$eAsset = $this->eAssetPersisted(['economicDuration' => 60]);

		$eAsset['economicDuration'] = 120;

		// La liste volontairement réduite : celle du CRUD ne porte pas davantage la date de fin.
		AssetLib::update($eAsset, ['economicDuration']);

		$eAssetStored = AssetLib::getById($eAsset['id']);

		$this->assertEquals(
			AssetLib::updateEndDate($eAssetStored),
			$eAssetStored['endDate'],
			'la date de fin enregistrée suit la nouvelle durée'
		);

	}

	/**
	 * Une fiche reprise avec le cumul que son propre plan aurait atteint doit continuer ce plan à
	 * l'identique. Le dégressif partait du cumul repris PUIS y ajoutait les annuités théoriques d'avant
	 * la reprise : le cumul dépassait vite la base, et le plan se soldait en quelques centimes. Mesuré
	 * sur 10 000 € en 60 mois, reprise au 01/01/2025 avec 6 377,78 de cumul : 77,26 € de dotation au
	 * lieu de 1 267,78 €.
	 */
	public function testResumedDegressivePlanContinuesItsOwnPlan(): void {

		$eAssetTheoretical = $this->eAsset(10000.0, 60, '2022-10-01');
		$eAssetTheoretical['economicAmortization'] = 0.0;

		$theoretical = AmortizationLib::computeTable($eAssetTheoretical);

		// Reprise au premier jour du deuxième exercice, avec le cumul que le plan lui-même a atteint.
		$eAssetResumed = clone $eAssetTheoretical;
		$eAssetResumed['resumeDate'] = $theoretical[1]['financialYear']['startDate'];
		$eAssetResumed['economicAmortization'] = $theoretical[0]['amortizationValueCumulated'];

		$this->assertEquals(
			array_map(fn($period) => $period['amortizationValue'], array_slice($theoretical, 1)),
			$this->dotations($eAssetResumed),
			'le plan repris est la suite exacte du plan théorique'
		);

	}

	/**
	 * Le plan fiscal d'une fiche reprise part de ce que l'ancien outil avait fiscalement déduit :
	 * l'économique repris plus le solde du dérogatoire. Il partait du seul économique, rejouait donc
	 * des déductions déjà faites, et la clôture reprenait au 145 plus qu'il ne portait. Cas réel,
	 * sur une structure : un poêle repris avec 13,25 € de dérogatoire, pour lequel la clôture 2025
	 * proposait 130,90 € de reprise.
	 *
	 * Le solde déclaré n'a pas à coïncider avec le plan théorique de OTF (le cabinet a pu scinder un
	 * bien, changer de méthode) : ce qui doit tenir, c'est que dotations moins reprises le soldent
	 * exactement sur la durée restante.
	 */
	public function testResumedFiscalPlanStartsFromDeclaredExcess(): void {

		foreach([74.55, 13.25] as $excess) {

			$eAsset = new Asset([
				'accountLabel' => '21540000', 'accountNumber' => '215',
				'value' => 999.17, 'residualValue' => 0.0,
				'economicMode' => Asset::LINEAR, 'economicDuration' => 72, 'economicDurationScale' => 'month',
				'fiscalMode' => Asset::DEGRESSIVE, 'fiscalDuration' => 72, 'fiscalDurationScale' => 'month',
				'acquisitionDate' => '2019-10-14', 'startDate' => '2019-10-14',
				'resumeDate' => '2025-01-01', 'endedDate' => NULL, 'isExcess' => TRUE, 'isGrant' => FALSE,
				'economicAmortization' => 868.27, 'excessAmortization' => $excess, 'excessRecovery' => 0.0, 'reintegratedAmortization' => 0.0,
				'cAmortization' => new \Collection(), 'cRevision' => new \Collection(),
			]);

			$balance = $excess;

			foreach(AmortizationLib::computeTable($eAsset) as $period) {

				$balance = round($balance + ($period['excessDotation'] ?? 0) - ($period['excessRecovery'] ?? 0), 2);

				$this->assertEquals(TRUE, $balance >= 0.0, 'le 145 ne devient jamais négatif (solde repris '.$excess.')');

			}

			$this->assertEquals(0.0, $balance, 'le dérogatoire repris se solde sur la durée restante (solde repris '.$excess.')');

		}

	}

}
?>
