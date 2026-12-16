<?php
namespace taxReturn;

/**
 * Le 2139-E de la liasse fiscale (ProvisionLib), depuis des mouvements et un registre
 * posés à la main : aucune requête.
 *
 * Le cadre A reprend le compte 491 d'une structure en 2023, relevé pour la planche de l'incrément 2 :
 * 173,46 au début, 72,99 de dotations, aucune reprise, 246,45 à la fin.
 *
 * Lancement : dev/test package=taxReturn file=Provision
 */
class ProvisionTest extends \Test {

	/** Le préfixe le plus long l'emporte : 145 avant 14, 491 avant 49, 2182 avant 21. */
	public function testLines(): void {

		$this->assertEquals(ProvisionLib::EXCESS, ProvisionLib::getLine('14500000'));
		$this->assertEquals(ProvisionLib::REGULATED, ProvisionLib::getLine('14300000'));
		$this->assertEquals(ProvisionLib::CUSTOMERS, ProvisionLib::getLine('49100000'));
		$this->assertEquals(ProvisionLib::OTHERS, ProvisionLib::getLine('49600000'));
		$this->assertEquals(ProvisionLib::OTHERS, ProvisionLib::getLine('59000000'));
		$this->assertEquals(NULL, ProvisionLib::getLine('13100000'), 'une subvention n\'est pas une provision');

		$this->assertEquals(ProvisionLib::TRANSPORT, ProvisionLib::getCategory('21820000'));
		$this->assertEquals(ProvisionLib::GENERAL, ProvisionLib::getCategory('21810000'));
		$this->assertEquals(ProvisionLib::OTHER_TANGIBLE, ProvisionLib::getCategory('21830000'));
		$this->assertEquals(ProvisionLib::OTHER_TANGIBLE, ProvisionLib::getCategory('24600000'));
		$this->assertEquals(ProvisionLib::LAND, ProvisionLib::getCategory('21210000'));

	}

	/** Le cadre A de la structure de l'en-tête en 2023 (R44) : le début plus les dotations moins les reprises égale la fin. */
	public function testProvisions(): void {

		$provisions = ProvisionLib::computeProvisions([
			'41100000' => ['opening' => 500.0, 'debit' => 100.0, 'credit' => 50.0],
			'49100000' => ['opening' => -173.46, 'debit' => 0.0, 'credit' => 72.99],
		]);

		$this->assertFalse($provisions['isEmpty']);
		$this->assertEquals(['start' => 173.46, 'dotation' => 72.99, 'recovery' => 0.0, 'end' => 246.45], $provisions['lines'][ProvisionLib::CUSTOMERS]['accounts']['49100000']);
		$this->assertEquals(['start' => 173, 'dotation' => 73, 'recovery' => 0, 'end' => 246], $provisions['lines'][ProvisionLib::CUSTOMERS]['cases']);
		$this->assertEquals(['start' => 173, 'dotation' => 73, 'recovery' => 0, 'end' => 246], $provisions['total']);

		$this->assertTrue(ProvisionLib::computeProvisions([
			'41100000' => ['opening' => 500.0, 'debit' => 100.0, 'credit' => 50.0],
			'49100000' => ['opening' => 0.0, 'debit' => 0.0, 'credit' => 0.0],
		])['isEmpty'], 'néant (R49)');

	}

	/**
	 * Le compteur du cadre C ne compte que les lignes renseignées : les deux lignes fixes vides n'en font
	 * aucune, et il ne s'affiche pas ; une ligne qui porte un montant le fait revenir (forme du 05/10/2026).
	 */
	public function testNotDeductibleCounter(): void {

		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F1]);
		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1, 'eDepositShown' => new Deposit()]);

		$provisions = ProvisionLib::computeProvisions([
			'49100000' => ['opening' => -173.46, 'debit' => 0.0, 'credit' => 72.99],
		]);

		$line = fn(string $key, ?int $value) => [
			'id' => NULL,
			'key' => $key,
			'label' => NULL,
			'isIncomplete' => FALSE,
			'nature' => ResultLib::ENTRY,
			'computed' => NULL,
			'value' => $value,
			'isManual' => FALSE,
			'isToFill' => ($value === NULL),
			'changed' => NULL,
			'entry' => NULL,
		];

		$lines = fn(?int $socialContributions) => [$line(ResultLib::SOCIAL_CONTRIBUTIONS, $socialContributions), $line(ResultLib::PAID_LEAVE, NULL)];

		$this->assertEquals(0, count(LineUi::getShownLines($lines(NULL))), 'deux lignes fixes vides : pas de compteur');
		$this->assertEquals(1, count(LineUi::getShownLines($lines(1240))), 'une ligne renseignée : le compteur revient');

		$result = ['lines' => [ResultLib::PROVISIONS => $lines(1240)]];
		$this->assertDiffer('', new ProvisionUi()->getProvisions($eStructure, $eFinancialYear, $provisions, ['isEmpty' => TRUE], $result, TRUE), 'le 2139-E se rend');

	}

	/**
	 * La provision de l'article 73 A se saisit et se retire des autres provisions réglementées, où les
	 * comptes la portent : le total ne bouge pas.
	 */
	public function testCows(): void {

		$provisions = ProvisionLib::computeProvisions([
			'14800000' => ['opening' => -4000.0, 'debit' => 1000.0, 'credit' => 9000.0],
		]);

		$this->assertEquals(['start' => 0, 'dotation' => 0, 'recovery' => 0, 'end' => 0], $provisions['lines'][ProvisionLib::COWS]['cases'], 'vide sans saisie');
		$this->assertEquals(['start' => 4000, 'dotation' => 9000, 'recovery' => 1000, 'end' => 12000], $provisions['lines'][ProvisionLib::REGULATED]['cases']);

		$entered = ProvisionLib::withCows($provisions, ['start' => 3000, 'dotation' => 8000]);

		$this->assertEquals(['start' => 3000, 'dotation' => 8000, 'recovery' => 0, 'end' => 11000], $entered['lines'][ProvisionLib::COWS]['cases'], 'la fin se déduit');
		$this->assertEquals(['start' => 1000, 'dotation' => 1000, 'recovery' => 1000, 'end' => 1000], $entered['lines'][ProvisionLib::REGULATED]['cases'], 'ce qui reste aux autres provisions réglementées');
		$this->assertEquals($provisions['total'], $entered['total'], 'le total ne change pas');
		$this->assertEquals($entered, ProvisionLib::withCows($entered, ['start' => 3000, 'dotation' => 8000]), 'appliquée deux fois, elle ne retire qu\'une fois');
		$this->assertEquals(['cows' => [], 'cowsReduction' => [], 'cowsCeiling' => [], 'cowsClosed' => [], 'cowsDeduction' => ['dotation' => 8000, 'year' => 2024]], ProvisionLib::getCowsGaps($entered, 15000, '2024-12-31'), 'un exercice clos en 2024 ne connaît aucune minoration, et sa dotation croise la déduction de l\'article 70');

		$over = ProvisionLib::withCows($provisions, ['start' => 3000, 'dotation' => 16000]);

		$this->assertEquals(['cows' => ['dotation', 'end'], 'cowsReduction' => [], 'cowsCeiling' => ['dotation' => 16000, 'ceiling' => 15000, 'reducedCeiling' => 15000, 'reduction' => 0, 'year' => 2024], 'cowsClosed' => [], 'cowsDeduction' => ['dotation' => 16000, 'year' => 2024]], ProvisionLib::getCowsGaps($over, 15000, '2024-12-31'), 'au-delà des comptes et du plafond');
		$this->assertEquals([], ProvisionLib::getCowsGaps($over, 30000, '2024-12-31')['cowsCeiling']);

	}

	/**
	 * CGI 73 A, I, quatrième alinéa : sans engagement contractuel pluriannuel de vente, la provision et son plafond
	 * sont minorés de 10 % pour l'exercice clos en 2025, de 20 % pour celui clos en 2026 et de 25 % à compter de 2027.
	 * L'alerte dit la minoration dès qu'une dotation est saisie, et le plafond minoré entre dans le contrôle du plafond.
	 */
	public function testCowsReduction(): void {

		$this->assertEquals(0, ProvisionLib::getCowsReduction('2024-12-31'));
		$this->assertEquals(10, ProvisionLib::getCowsReduction('2025-01-31'));
		$this->assertEquals(10, ProvisionLib::getCowsReduction('2025-12-31'));
		$this->assertEquals(20, ProvisionLib::getCowsReduction('2026-03-31'));
		$this->assertEquals(20, ProvisionLib::getCowsReduction('2026-12-31'));
		$this->assertEquals(25, ProvisionLib::getCowsReduction('2027-01-01'));
		$this->assertEquals(25, ProvisionLib::getCowsReduction('2028-06-30'), 'à compter de 2027');

		$provisions = ProvisionLib::computeProvisions([
			'14800000' => ['opening' => 0.0, 'debit' => 0.0, 'credit' => 30000.0],
		]);

		$five = ProvisionLib::withCows($provisions, ['dotation' => 5000]);

		$this->assertEquals(['dotation' => 5000, 'reduction' => 20, 'year' => 2026, 'reducedCeiling' => 12000, 'reduced' => 4000], ProvisionLib::getCowsGaps($five, 15000, '2026-12-31')['cowsReduction'], 'en 2026, sans engagement, 5 000 € saisis comme hausse de valeur avant minoration donnent une dotation de 4 000 €, la case portant la provision déjà minorée');
		$this->assertEquals([], ProvisionLib::getCowsGaps($five, 15000, '2026-12-31')['cowsCeiling'], 'sous le plafond minoré');
		$this->assertEquals(4500, ProvisionLib::getCowsGaps($five, 15000, '2025-12-31')['cowsReduction']['reduced']);
		$this->assertEquals(3750, ProvisionLib::getCowsGaps($five, 15000, '2027-12-31')['cowsReduction']['reduced']);

		$this->assertEquals([], ProvisionLib::getCowsGaps(ProvisionLib::withCows($provisions, ['start' => 5000, 'recovery' => 1000]), 15000, '2026-12-31')['cowsReduction'], 'aucune dotation, aucune alerte');

		$sixteen = ProvisionLib::getCowsGaps(ProvisionLib::withCows($provisions, ['dotation' => 16000]), 15000, '2026-12-31');

		$this->assertEquals(12000, $sixteen['cowsReduction']['reduced'], 'une hausse au-delà du plafond ne donne que le plafond minoré, jamais plus');
		$this->assertEquals(12000, $sixteen['cowsCeiling']['reducedCeiling'], 'les deux alertes disent le même plafond minoré');

		$thirteen = ProvisionLib::withCows($provisions, ['dotation' => 13000]);

		$this->assertEquals(
			['dotation' => 13000, 'ceiling' => 15000, 'reducedCeiling' => 12000, 'reduction' => 20, 'year' => 2026],
			ProvisionLib::getCowsGaps($thirteen, 15000, '2026-12-31')['cowsCeiling'],
			'au-delà du plafond minoré de 2026, sous le plafond'
		);
		$this->assertEquals([], ProvisionLib::getCowsGaps($thirteen, 15000, '2025-12-31')['cowsCeiling'], 'sous le plafond minoré de 2025, 13 500 €');
		$this->assertEquals(11250, ProvisionLib::getCowsGaps($thirteen, 15000, '2027-12-31')['cowsCeiling']['reducedCeiling']);
		$this->assertEquals([], ProvisionLib::getCowsGaps($thirteen, 45000, '2026-12-31')['cowsCeiling'], 'sous le plafond minoré de trois associés, 36 000 €');
		$this->assertEquals(36000, ProvisionLib::getCowsGaps(ProvisionLib::withCows($provisions, ['dotation' => 40000]), 45000, '2026-12-31')['cowsCeiling']['reducedCeiling'], 'le plafond multiplié se minore aussi');

		$this->assertEquals(15000, ProvisionLib::getCowsCeiling(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, 0));
		$this->assertEquals(15000, ProvisionLib::getCowsCeiling(6597, 3), 'une SCEA ne multiplie pas le plafond');
		$this->assertEquals(45000, ProvisionLib::getCowsCeiling(\structure\StructureSetting::CATEGORIE_GAEC, 3));
		$this->assertEquals(60000, ProvisionLib::getCowsCeiling(6598, 6), 'quatre associés au plus');
		$this->assertEquals(15000, ProvisionLib::getCowsCeiling(6598, 0), 'une EARL sans fiche d\'associé garde le plafond d\'un exploitant');

	}

	private function getAmortization(string $accountLabel, ?string $endedDate, float $dotation, float $recovery, float $end): array {

		return [
			'asset' => new \asset\Asset(['accountLabel' => $accountLabel, 'endedDate' => $endedDate]),
			'excess' => [
				'currentFinancialYearAmortization' => $dotation,
				'currentFinancialYearRecovery' => $recovery,
				'endFinancialYearValue' => $end,
			],
		];

	}

	/**
	 * CGI 73 A, III : la provision ne se pratique qu'au titre des exercices clos du 1er janvier 2024 au 31 décembre
	 * 2028, et elle exclut la déduction de 150 € par vache du I de l'article 70 de la loi de finances pour 2024, ouverte
	 * jusqu'aux exercices clos le 31 décembre 2024 (son II). Une dotation hors de cette période lève `cowsClosed` seul,
	 * une dotation d'un exercice clos en 2024 lève `cowsDeduction`.
	 */
	public function testCowsPeriod(): void {

		$provisions = ProvisionLib::computeProvisions([
			'14800000' => ['opening' => 0.0, 'debit' => 0.0, 'credit' => 30000.0],
		]);

		$sixteen = ProvisionLib::withCows($provisions, ['dotation' => 16000]);

		$this->assertEquals(
			['cows' => [], 'cowsReduction' => [], 'cowsCeiling' => [], 'cowsClosed' => ['dotation' => 16000, 'year' => 2029], 'cowsDeduction' => []],
			ProvisionLib::getCowsGaps($sixteen, 15000, '2029-03-31'),
			'un exercice clos en 2029 : la provision n\'est plus ouverte, ni minoration ni plafond ne se disent'
		);
		$this->assertEquals(['dotation' => 16000, 'year' => 2023], ProvisionLib::getCowsGaps($sixteen, 15000, '2023-12-31')['cowsClosed'], 'un exercice clos en 2023 : la provision n\'est pas encore ouverte');
		$this->assertEquals([], ProvisionLib::getCowsGaps($sixteen, 15000, '2028-12-31')['cowsClosed'], 'un exercice clos le 31 décembre 2028 reste ouvert');
		$this->assertEquals(25, ProvisionLib::getCowsGaps($sixteen, 15000, '2028-12-31')['cowsReduction']['reduction'], 'et se minore encore');
		$this->assertEquals([], ProvisionLib::getCowsGaps($sixteen, 15000, '2024-01-31')['cowsClosed'], 'un exercice clos en janvier 2024 est ouvert');

		$this->assertEquals(['dotation' => 16000, 'year' => 2024], ProvisionLib::getCowsGaps($sixteen, 15000, '2024-06-30')['cowsDeduction'], 'en 2024, la déduction de l\'article 70 croise la provision');
		$this->assertEquals([], ProvisionLib::getCowsGaps($sixteen, 15000, '2025-01-31')['cowsDeduction'], 'après 2024, la déduction n\'est plus ouverte');

		$none = ProvisionLib::withCows($provisions, ['start' => 5000, 'recovery' => 1000]);

		$this->assertEquals([], ProvisionLib::getCowsGaps($none, 15000, '2029-12-31')['cowsClosed'], 'sans dotation, aucune alerte de période');
		$this->assertEquals([], ProvisionLib::getCowsGaps($none, 15000, '2024-12-31')['cowsDeduction'], 'sans dotation, aucune alerte d\'exclusivité');

	}

	/**
	 * Le 2033-D ne range pas les immobilisations comme la 2139-E : les installations générales sur sol d'autrui ou
	 * sur construction vont aux installations générales, les terrains aménagés aux terrains, et le fonds commercial
	 * a sa ligne.
	 */
	public function testExcess2033(): void {

		$eFinancialYear = new \financialYear\FinancialYear(['startDate' => '2025-01-01', 'endDate' => '2025-12-31']);

		$this->assertEquals(ProvisionLib::BUILDINGS, ProvisionLib::getCategory('21350000'), 'la 2139 range 2135 aux constructions');
		$this->assertEquals(ProvisionLib::OTHER_TANGIBLE, ProvisionLib::getCategory('21700000'), 'et 217 aux autres immobilisations corporelles');

		$this->assertEquals(ProvisionLib::GENERAL, ProvisionLib::getCategory('21350000', Form2033_2026Lib::CATEGORIES));
		$this->assertEquals(ProvisionLib::LAND, ProvisionLib::getCategory('21700000', Form2033_2026Lib::CATEGORIES));
		$this->assertEquals(Form2033_2026Lib::FUND, ProvisionLib::getCategory('20700000', Form2033_2026Lib::CATEGORIES));
		$this->assertEquals(ProvisionLib::INTANGIBLE, ProvisionLib::getCategory('20500000', Form2033_2026Lib::CATEGORIES));

		$excess = ProvisionLib::computeExcess($eFinancialYear, [
			$this->getAmortization('21350000', NULL, 300.0, 0.0, 900.0),
			$this->getAmortization('20700000', NULL, 0.0, 100.0, 400.0),
		], Form2033_2026Lib::CATEGORIES);

		$this->assertEquals(array_keys(Form2033_2026Lib::CATEGORIES), array_keys($excess['categories']), 'une ligne par catégorie du 2033-D');
		$this->assertEquals(['dotation' => 300, 'recovery' => 0], $excess['categories'][ProvisionLib::GENERAL]['cases']);
		$this->assertEquals(['dotation' => 0, 'recovery' => 100], $excess['categories'][Form2033_2026Lib::FUND]['cases']);

	}

	/**
	 * Le cadre B par catégorie (R47), la cession reprenant les dérogatoires qu'elle portait encore,
	 * et son écart avec le compte 145 à la règle habituelle.
	 */
	public function testExcess(): void {

		$eFinancialYear = new \financialYear\FinancialYear(['startDate' => '2025-01-01', 'endDate' => '2025-12-31']);

		$excess = ProvisionLib::computeExcess($eFinancialYear, [
			$this->getAmortization('21540000', NULL, 1000.40, 0.0, 3000.0),
			$this->getAmortization('21820000', NULL, 0.0, 200.0, 800.0),
			$this->getAmortization('21820010', '2025-06-30', 100.0, 0.0, 500.0),
			$this->getAmortization('21820020', '2024-06-30', 0.0, 0.0, 0.0),
		]);

		$this->assertFalse($excess['isEmpty']);
		$this->assertEquals(['dotation' => 1000, 'recovery' => 0], $excess['categories'][ProvisionLib::TECHNICAL]['cases']);
		$this->assertEquals(['dotation' => 100, 'recovery' => 700], $excess['categories'][ProvisionLib::TRANSPORT]['cases'], 'la cession reprend les 500 qu\'elle portait');
		$this->assertEquals(['dotation' => 1100, 'recovery' => 700], $excess['total']);

		$provisions = ProvisionLib::computeProvisions([
			'14500000' => ['opening' => -3000.0, 'debit' => 700.0, 'credit' => 1100.40],
			'14300000' => ['opening' => -100.0, 'debit' => 0.0, 'credit' => 0.0],
		]);

		$gaps = ProvisionLib::getGaps($provisions, $excess);

		$this->assertEquals(['14300000'], $gaps['priceIncrease'], 'la provision pour hausse des prix (R45)');
		$this->assertEquals([], $gaps['excess'], 'le registre et le 145 s\'accordent');

		$provisions = ProvisionLib::computeProvisions([
			'14500000' => ['opening' => -3000.0, 'debit' => 500.0, 'credit' => 1100.40],
		]);

		$this->assertEquals(['recovery' => ['register' => 700, 'account' => 500, 'difference' => 200, 'isRounding' => FALSE]], ProvisionLib::getGaps($provisions, $excess)['excess']);

	}

}
