<?php
namespace asset;

/**
 * La période de sortie d'un bien dégressif (`AmortizationLib::computeDegressiveAmortizationUntil()`) : les mois
 * d'utilisation dans l'exercice, rapportés à l'annuité de douze mois. Rapportés au montant de l'exercice, ils
 * comptaient une seconde fois la durée de l'exercice : sur un exercice de dix-huit mois, ce montant vaut une
 * annuité et demie, et la sortie dotait une fois et demie trop ; sur le premier exercice, déjà proratisé depuis
 * l'acquisition, elle dotait trop peu. La part conservée d'une cession partielle reçoit alors une première période
 * négative, et la clôture de son exercice est refusée.
 *
 * Bien de référence : 1 200, sans valeur résiduelle, dégressif sur 36 mois au comptable comme au fiscal, au taux
 * de 41,67 %, soit une annuité de 500,04. Sur F5, dans un exercice ouvert posé par le test. Tout vit dans la
 * transaction du test.
 *
 * Lancement : dev/test package=asset file=DegressiveDisposalPeriod
 */
class DegressiveDisposalPeriodTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/**
	 * Exercice de dix-huit mois, du 01/01/2028 au 30/06/2029, acquisition à son ouverture. Une vente au 31/03/2029
	 * dote quatorze mois d'annuité (583,38), et non treize douzièmes du montant de l'exercice (812,56). La part
	 * conservée d'une coupe de moitié au 29/06/2029 finit l'exercice à la moitié du bien entier (375,03), sa
	 * première période est positive.
	 */
	public function testLongYear(): void {

		$eFinancialYear = $this->prepare('2028-01-01', '2029-06-30');

		if($eFinancialYear->empty()) {
			return;
		}

		$eAsset = $this->create($eFinancialYear, '2028-01-01');

		$this->assertEquals(
			[583.38, 583.38],
			[
				AmortizationLib::computeAmortizationUntil($eAsset, '2029-03-31', 'economic'),
				AmortizationLib::computeAmortizationUntil($eAsset, '2029-03-31', 'fiscal'),
			]
		);

		$this->assertEquals([354.2, 20.83, 375.03], $this->disposeHalf($eAsset, '2029-06-29'));

	}

	/**
	 * Exercice civil de 2028, acquisition au 15/04 : le prorata part du 01/04. Une vente au 30/06 dote avril et mai
	 * (83,34), et non un mois du montant de l'exercice, déjà proratisé (31,25). La part conservée d'une coupe de
	 * moitié à la même date finit l'exercice à la moitié du bien entier (187,52).
	 */
	public function testFirstYear(): void {

		$eFinancialYear = $this->prepare('2028-01-01', '2028-12-31');

		if($eFinancialYear->empty()) {
			return;
		}

		$eAsset = $this->create($eFinancialYear, '2028-04-15');

		$this->assertEquals(83.34, AmortizationLib::computeAmortizationUntil($eAsset, '2028-06-30', 'economic'));

		$this->assertEquals([41.67, 145.85, 187.52], $this->disposeHalf($eAsset, '2028-06-30'));

	}

	/**
	 * Exercice civil de 2028, acquisition à son ouverture. Une vente au 30/06 dote cinq mois d'annuité (208,35), ce
	 * que la formule d'avant rendait déjà. Une vente au 31/05 en dote quatre (166,68) : la formule d'avant comptait
	 * les mois pleins jusqu'au 30/04 seulement, soit trois mois et vingt-neuf jours, et en dotait trois (125,01). Le
	 * mois qui précède la sortie est perdu dès qu'il compte moins de trente et un jours.
	 */
	public function testCalendarYear(): void {

		$eFinancialYear = $this->prepare('2028-01-01', '2028-12-31');

		if($eFinancialYear->empty()) {
			return;
		}

		$eAsset = $this->create($eFinancialYear, '2028-01-01');

		$this->assertEquals(
			[208.35, 166.68, 83.34],
			[
				AmortizationLib::computeAmortizationUntil($eAsset, '2028-06-30', 'economic'),
				AmortizationLib::computeAmortizationUntil($eAsset, '2028-05-31', 'economic'),
				AmortizationLib::computeAmortizationUntil($eAsset, '2028-03-15', 'economic'),
			]
		);

	}

	/**
	 * Exercices civils de 2028 et 2029, acquisition au 01/01/2028. La période s'arrête au premier jour du mois de la
	 * cession (BOI-BIC-AMT-20-20-30 § 270) : une vente en janvier 2029 ne dote rien, et non l'annuité de 2028 une
	 * seconde fois (500,04). En 2029, le taux linéaire du reste, 1 / 2 ans, passe le dégressif : l'annuité vaut
	 * (1 200 − 500,04) × 50 % = 349,98, et février en dote un mois (29,17), mars deux (58,33). Une vente au mois
	 * d'acquisition ne dote rien non plus.
	 */
	public function testFirstMonth(): void {

		$eFinancialYear = $this->prepare('2028-01-01', '2028-12-31');

		if($eFinancialYear->empty()) {
			return;
		}

		$this->prepare('2029-01-01', '2029-12-31');

		$eAsset = $this->create($eFinancialYear, '2028-01-01');

		$this->assertEquals(
			[0.0, 0.0, 29.17, 58.33, 0.0],
			[
				AmortizationLib::computeAmortizationUntil($eAsset, '2029-01-15', 'economic'),
				AmortizationLib::computeAmortizationUntil($eAsset, '2029-01-31', 'fiscal'),
				AmortizationLib::computeAmortizationUntil($eAsset, '2029-02-10', 'economic'),
				AmortizationLib::computeAmortizationUntil($eAsset, '2029-03-15', 'economic'),
				AmortizationLib::computeAmortizationUntil($eAsset, '2028-01-20', 'economic'),
			]
		);

	}

	/**
	 * Une sortie écrite avant le calcul d'aujourd'hui fait foi. Acquisition au 15/04/2028, vente entière au 30/06/2028
	 * par le chemin du produit, qui dote 83,34 ; sa ligne de dotation est ensuite ramenée à 31,25, ce qu'écrivait
	 * le calcul d'avant (un mois du montant de l'exercice). Le registre et le cadre E disent 31,25, ce que la ligne
	 * porte, et non 83,34.
	 */
	public function testAlreadyWritten(): void {

		$eFinancialYear = $this->prepare('2028-01-01', '2028-12-31');

		if($eFinancialYear->empty()) {
			return;
		}

		$eAsset = $this->create($eFinancialYear, '2028-04-15');

		AssetLib::dispose($eAsset, ['disposalReason' => Asset::SALE, 'endedDate' => '2028-06-30', 'amountSold' => 300.0], FALSE);

		$cAmortization = Amortization::model()
			->select(['id', 'amount'])
			->whereAsset($eAsset)
			->whereType(Amortization::ECONOMIC)
			->whereDate('2028-06-30')
			->getCollection();

		$this->assertEquals([83.34], $cAmortization->getColumn('amount'), 'la sortie écrit la période du calcul d\'aujourd\'hui');

		// Sans build() ni Lib : une dotation écrite ne se modifie par aucun chemin du produit, et le décor veut celle
		// qu'une sortie a écrite avec le calcul d'avant, sur la ligne même que la sortie a posée.
		Amortization::model()->update($cAmortization->first(), ['amount' => 31.25]);

		$eAsset = AssetLib::getById($eAsset['id']);

		$this->assertEquals(31.25, AmortizationLib::getRegisterRow($eAsset, $eFinancialYear)['economic']['currentFinancialYearAmortization'], 'le registre lit la dotation écrite');
		$this->assertEquals(31.25, \taxReturn\FixedAssetLib::getAssetDisposal($eAsset, $eFinancialYear)['economic'], 'le cadre E aussi');

	}

	private function prepare(string $startDate, string $endDate): \financialYear\FinancialYear {

		if($this->requireUser() === FALSE) {
			return new \financialYear\FinancialYear();
		}

		\user\ConnectionLib::setOnline($this->getUser());
		$this->setClock('2030-06-15 12:00:00');

		$eFinancialYearModel = $this->findFinancialYearByYear('2027');

		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => $startDate,
			'endDate' => $endDate,
			'status' => \financialYear\FinancialYear::OPEN,
			'taxSystem' => $eFinancialYearModel['taxSystem'],
			'incomeTax' => $eFinancialYearModel['incomeTax'],
			'createdBy' => $this->getUser(),
		] + $eFinancialYearModel->extracts(['plan', 'legalCategory', 'accountingMode', 'accountingType']));

		// Décor posé sans build() : build() refuse un exercice qui chevauche ceux du décor, et le test a besoin
		// d'un exercice de dix-huit mois dont les dates sont les siennes, dans sa transaction.
		\financialYear\FinancialYear::model()->insert($eFinancialYear);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);
		\account\AccountLib::duplicateForFinancialYear($eFinancialYear);

		return \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

	}

	private function create(\financialYear\FinancialYear $eFinancialYear, string $acquisitionDate): Asset {

		$eAsset = self::asset($eFinancialYear, [
			'value' => 1200.0,
			'residualValue' => 0.0,
			'economicMode' => Asset::DEGRESSIVE,
			'fiscalMode' => Asset::DEGRESSIVE,
			'economicDuration' => 36,
			'fiscalDuration' => 36,
			'acquisitionDate' => $acquisitionDate,
			'startDate' => $acquisitionDate,
		]);

		return AssetLib::getById($eAsset['id']);

	}

	/**
	 * Le cumul repris de la part conservée, sa première période et la fin de son exercice.
	 */
	private function disposeHalf(Asset $eAsset, string $endedDate): array {

		AssetLib::disposePartially($eAsset, 600.0, ['disposalReason' => Asset::SALE, 'endedDate' => $endedDate, 'amountSold' => 300.0], simulate: FALSE);

		$eAssetKept = AssetLib::getById(Asset::model()->select('id')->whereSplitFrom($eAsset)->get()['id']);

		$first = AmortizationLib::computeTable($eAssetKept)[0]['amortizationValue'];

		return [(float)$eAssetKept['economicAmortization'], $first, round((float)$eAssetKept['economicAmortization'] + $first, 2)];

	}

}
?>
