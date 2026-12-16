<?php
namespace taxReturn;

/**
 * Le 2152 de la 2143 (FixedAsset2143Lib::computeDisposals()), depuis des cessions classées comme au cadre E de la 2139 :
 * aucune requête.
 *
 * Lancement : dev/test package=taxReturn file=Form2143Disposal
 */
class Form2143DisposalTest extends \Test {

	/**
	 * Un tracteur gardé plus de deux ans, avec un amortissement dérogatoire et des amortissements différés : la
	 * plus-value se partage entre court et long terme, et les différés quittent la ligne pour la ligne 15.
	 */
	public function testAsset(): void {

		$disposals = FixedAsset2143Lib::computeDisposals([
			$this->getAsset(1, '21540000', 1000.0, 500.0, 100.0, 100.0, 1500.0),
		]);

		$this->assertEquals([
			'gross' => 1000,
			'amortization' => 600,
			'residual' => 400,
			'price' => 1500,
			'result' => 1100,
			'short' => 600,
			'long' => 500,
		], $disposals['disposals'][0]['cases'], 'la 2139 classe 700 à court terme et 500 à long terme, différés compris');

		$this->assertEquals(100, $disposals['lines'][15]['short']);
		$this->assertEquals(['short' => 700, 'long' => 500], $disposals['net'], 'les nettes du cadre E');

	}

	/**
	 * Une vente à perte, un terrain, une cession sans prix et une écriture sans fiche, puis les provisions d'un titre :
	 * les totaux additionnent ce que chaque ligne porte, et les nettes égalent celles de la 2139.
	 */
	public function testTotals(): void {

		// Une ligne de provision comme FixedAssetLib::getProvisions() la rend
		$provision = fn(string $way, float $amount) => [
			'type' => 'provision',
			'way' => $way,
			'price' => NULL,
			'isClassified' => TRUE,
			'result' => ($way === FixedAssetLib::PROVISION_DOTATION) ? -$amount : $amount,
			'cases' => array_replace(array_fill_keys(array_keys(FixedAssetLib::COLUMNS), 0), [
				(($way === FixedAssetLib::PROVISION_DOTATION) ? FixedAssetLib::LONG_LOSS : FixedAssetLib::LONG_GAIN) => (int)$amount,
			]),
		];

		$disposals = [
			$this->getAsset(1, '21540000', 1000.0, 600.0, 0.0, 0.0, 200.0),
			$this->getAsset(2, '21100000', 3000.0, 0.0, 0.0, 0.0, 5000.0),
			$this->getAsset(3, '21540000', 800.0, 200.0, 0.0, 0.0, NULL),
			[
				'type' => 'operation',
				'operation' => 4,
				'accountLabel' => '77500000',
				'description' => 'Vente sans fiche',
				'date' => '2026-06-01',
				'price' => 300.0,
				'netValue' => NULL,
				'isClassified' => FALSE,
			],
			$provision(FixedAssetLib::PROVISION_RECOVERY, 40.0),
			$provision(FixedAssetLib::PROVISION_DISPOSAL, 25.0),
			$provision(FixedAssetLib::PROVISION_DOTATION, 90.0),
		];

		$computed = FixedAsset2143Lib::computeDisposals($disposals);

		$this->assertEquals(4, count($computed['disposals']), 'une ligne par cession, les provisions à part');
		$this->assertEquals(['short' => -200, 'long' => 0], array_intersect_key($computed['disposals'][0]['cases'], ['short' => TRUE, 'long' => TRUE]), 'une moins-value sur un bien amortissable est à court terme');
		$this->assertEquals(['short' => 0, 'long' => 2000], array_intersect_key($computed['disposals'][1]['cases'], ['short' => TRUE, 'long' => TRUE]), 'un terrain ne s\'amortit pas');
		$this->assertEquals([800, 200, 600, NULL, NULL, NULL, NULL], array_values($computed['disposals'][2]['cases']), 'sans prix, la cession ne se qualifie pas');
		$this->assertEquals([NULL, NULL, NULL, 300, NULL, NULL, NULL], array_values($computed['disposals'][3]['cases']));

		$this->assertEquals([
			'gross' => 4800,
			'amortization' => 800,
			'residual' => 4000,
			'price' => 5500,
			'result' => 1800,
			'short' => -200,
			'long' => 2000,
		], $computed['totals']);

		$this->assertEquals(['short' => NULL, 'long' => 65], $computed['lines'][19], 'la reprise de l\'exercice et celle de la cession');
		$this->assertEquals(['short' => NULL, 'long' => 90], $computed['lines'][20]);
		$this->assertEquals(['short' => 0, 'long' => 0], $computed['lines'][21]);

		$totals = FixedAssetLib::getDisposalTotals($disposals);

		$this->assertEquals(['short' => $totals['short'], 'long' => $totals['long']], $computed['net'], 'les nettes du cadre E de la 2139');
		$this->assertEquals(['short' => -200, 'long' => 1975], $computed['net']);

	}

	/**
	 * La date d'acquisition saisie pour des titres cédés les classe au 2152 comme au cadre E : sans elle la ligne reste
	 * à classer, détenus moins de deux ans ils vont en colonne 11, deux ans ou plus en colonne 12.
	 */
	public function testTitleEntry(): void {

		$operations = [
			['id' => 1, 'accountLabel' => '76710000', 'description' => 'Cession des parts', 'date' => '2026-10-15', 'amount' => 1200.0, 'type' => \journal\Operation::CREDIT],
			['id' => 2, 'accountLabel' => '66710000', 'description' => 'Valeur des parts', 'date' => '2026-10-15', 'amount' => 1000.0, 'type' => \journal\Operation::DEBIT],
		];

		$compute = fn(array $titleEntries) => FixedAsset2143Lib::computeDisposals(FixedAssetLib::getTitleDisposals($operations, $titleEntries));

		$withoutEntry = $compute([]);
		$this->assertEquals([NULL, NULL, NULL], [$withoutEntry['disposals'][0]['cases']['result'], $withoutEntry['disposals'][0]['cases']['short'], $withoutEntry['disposals'][0]['cases']['long']], 'sans date, la ligne reste à classer');
		$this->assertEquals(['short' => 0, 'long' => 0], $withoutEntry['net']);

		$short = $compute([1 => '2025-03-01']);
		$this->assertEquals(['short' => 200, 'long' => 0], array_intersect_key($short['disposals'][0]['cases'], ['short' => TRUE, 'long' => TRUE]), 'détenus moins de deux ans');
		$this->assertEquals(['short' => 200, 'long' => 0], $short['net']);

		$long = $compute([1 => '2020-03-01']);
		$this->assertEquals(['short' => 0, 'long' => 200], array_intersect_key($long['disposals'][0]['cases'], ['short' => TRUE, 'long' => TRUE]), 'détenus deux ans ou plus');
		$this->assertEquals(['short' => 0, 'long' => 200], $long['net']);
		$this->assertEquals(['short' => 0, 'long' => NULL], $long['lines'][15], 'des titres ne portent aucun amortissement différé');

	}

	/** Un sinistre indemnisé après l'exercice ne sert aucune valeur dans celui de la sortie. */
	public function testIndemnityAfter(): void {

		$disposal = $this->getAsset(1, '21540000', 1000.0, 600.0, 0.0, 0.0, 0.0);
		$disposal['isIndemnityAfter'] = TRUE;
		$disposal['cases'] = array_fill_keys(array_keys(FixedAssetLib::COLUMNS), 0);

		$computed = FixedAsset2143Lib::computeDisposals([$disposal]);

		$this->assertEquals([NULL, NULL, NULL, NULL, 0, 0, 0], array_values($computed['disposals'][0]['cases']));

	}

	public function testEmpty(): void {

		$computed = FixedAsset2143Lib::computeDisposals([]);

		$this->assertEquals([], $computed['disposals']);
		$this->assertEquals(['short' => 0, 'long' => 0], $computed['net']);

	}

	/**
	 * Une cession du registre acquise le 1er janvier 2020 et cédée le 1er juin 2026, classée par FixedAssetLib::classify().
	 */
	private function getAsset(int $id, string $accountLabel, float $gross, float $economic, float $excess, float $deferred, ?float $price): array {

		return FixedAssetLib::classify([
			'type' => 'asset',
			'asset' => $id,
			'accountLabel' => $accountLabel,
			'description' => 'Bien '.$id,
			'date' => '2026-06-01',
			'disposalReason' => \asset\Asset::SALE,
			'price' => $price,
			'gross' => $gross,
			'economic' => $economic,
			'excess' => $excess,
			'deferred' => $deferred,
			'reputed' => 0.0,
			'fiscalBefore' => 0.0,
			'isReputedDurationMissing' => FALSE,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'entryDate' => '2020-01-01',
			'lossDate' => NULL,
			'isIndemnityAfter' => FALSE,
			'lossReintegrated' => 0.0,
			'lossDeducted' => 0.0,
		]);

	}

}
?>
