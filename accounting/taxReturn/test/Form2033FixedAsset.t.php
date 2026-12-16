<?php
namespace taxReturn;

/**
 * Le 2033-C (FixedAsset2033Lib) depuis des mouvements et des cessions posés à la main : les cadres I et II par
 * catégorie, le cadre III ligne par ligne, les renvois 182 et 184, et ce que le cadre III ne sait pas classer seul.
 * Fonctions pures, aucune requête.
 *
 * Lancement : dev/test package=taxReturn file=Form2033FixedAsset
 */
class Form2033FixedAssetTest extends \Test {

	/** Chaque compte va dans sa catégorie, la classe la plus précise l'emportant, et les 28 et 29 restent hors du cadre I. */
	public function testAssets(): void {

		$assets = FixedAsset2033Lib::computeAssets([
			'207' => $this->movement(5000.0),
			'2154' => $this->movement(20000.0, debit: 8000.0, credit: 3000.0),
			'2135' => $this->movement(1000.0),
			'21823' => $this->movement(0.0, debit: 15000.0),
			'231' => $this->movement(0.0, debit: 4000.0, credit: 4000.0),
			'2611' => $this->movement(2500.0),
			'28154' => $this->movement(-12000.0, credit: 2000.0),
			'2961' => $this->movement(-500.0),
			'401' => $this->movement(-700.0),
		]);

		$this->assertEquals(['opening' => 5000, 'increase' => 0, 'decrease' => 0, 'closing' => 5000], $assets['categories'][Form2033_2026Lib::FUND], '207 est le fonds commercial');
		$this->assertEquals(['opening' => 20000, 'increase' => 8000, 'decrease' => 3000, 'closing' => 25000], $assets['categories'][ProvisionLib::TECHNICAL], '2154 va avec les installations techniques');
		$this->assertEquals(1000, $assets['categories'][ProvisionLib::GENERAL]['opening'], '2135 va avec les installations générales et non avec les constructions');
		$this->assertEquals(15000, $assets['categories'][ProvisionLib::TRANSPORT]['increase'], '21823 va avec le matériel de transport');
		$this->assertEquals([4000, 4000], [$assets['categories'][ProvisionLib::OTHER_TANGIBLE]['increase'], $assets['categories'][ProvisionLib::OTHER_TANGIBLE]['decrease']], 'une immobilisation en cours va avec les autres immobilisations corporelles');
		$this->assertEquals(2500, $assets['categories'][Form2033_2026Lib::FINANCIAL]['closing'], '2611 va avec les immobilisations financières, sans la dépréciation de 2961');

		$this->assertEquals(['opening' => 28500, 'increase' => 27000, 'decrease' => 7000, 'closing' => 48500], $assets['total'], 'le total additionne les catégories, sans 28154, 2961 ni 401');
		$this->assertEquals([20000, 8000, 3000, 25000], [$assets['cases']['440'], $assets['cases']['442'], $assets['cases']['444'], $assets['cases']['446']], 'les cases de la ligne des installations techniques');
		$this->assertEquals([28500, 27000, 7000, 48500], [$assets['cases']['490'], $assets['cases']['492'], $assets['cases']['494'], $assets['cases']['496']], 'les cases du total');

	}

	/** Un amortissement va dans la catégorie de la classe qu'il amortit, et un compte qui ne la dit pas va avec les autres immobilisations corporelles. */
	public function testAmortizations(): void {

		$amortizations = FixedAsset2033Lib::computeAmortizations([
			'28154' => $this->movement(-12000.0, debit: 1500.0, credit: 2000.0),
			'28182' => $this->movement(-3000.0, credit: 1000.0),
			'2813' => $this->movement(-400.0),
			'281' => $this->movement(-100.0, credit: 50.0),
			'2154' => $this->movement(20000.0),
		], [
			'dotations' => ['28154' => 2000.0, '28182' => 1000.0, '281' => 50.0],
			'transfers' => [],
		]);

		$this->assertEquals(['opening' => 12000, 'increase' => 2000, 'decrease' => 1500, 'closing' => 12500], $amortizations['categories'][ProvisionLib::TECHNICAL], '28154 amortit 2154, ses dotations en augmentation et ses reprises en diminution');
		$this->assertEquals(4000, $amortizations['categories'][ProvisionLib::TRANSPORT]['closing'], '28182 amortit 2182');
		$this->assertEquals(400, $amortizations['categories'][ProvisionLib::BUILDINGS]['opening'], '2813 amortit 213');
		$this->assertEquals(['opening' => 100, 'increase' => 50, 'decrease' => 0, 'closing' => 150], $amortizations['categories'][ProvisionLib::OTHER_TANGIBLE], '281 nu va avec les autres immobilisations corporelles');
		$this->assertEquals(FALSE, array_key_exists(Form2033_2026Lib::FINANCIAL, $amortizations['categories']), 'les immobilisations financières n\'ont pas de ligne au cadre II');

		$this->assertEquals([15500, 3050, 1500, 17050], [$amortizations['cases']['570'], $amortizations['cases']['572'], $amortizations['cases']['574'], $amortizations['cases']['576']], 'les cases du total, sans 2154');
		$this->assertEquals([], FixedAsset2033Lib::getAmortizationGaps($amortizations), 'chaque ligne boucle quand tout crédit est une dotation');

	}

	/**
	 * Un 28 nu se lit comme au 2033-A, en autres immobilisations corporelles : écrit sur huit chiffres, il ne devient
	 * pas un 20 incorporel (audit du 03/11/2026, n° 3 de la 2033).
	 */
	public function testAmortizationsBare(): void {

		$amortizations = FixedAsset2033Lib::computeAmortizations([
			'28000000' => $this->movement(-700.0),
			'28050000' => $this->movement(-300.0),
		], [
			'dotations' => [],
			'transfers' => [],
		]);

		$this->assertEquals(700, $amortizations['categories'][ProvisionLib::OTHER_TANGIBLE]['opening'], '28 nu, avec les autres corporelles');
		$this->assertEquals(300, $amortizations['categories'][ProvisionLib::INTANGIBLE]['opening'], 'un 2805 reste incorporel');

	}

	/** Un crédit 28 sans dotation en face et un virement d'un compte 28 à un autre restent hors des colonnes, et la fin d'exercice garde le solde. */
	public function testAmortizationsUnmatched(): void {

		$amortizations = FixedAsset2033Lib::computeAmortizations([
			'28154' => $this->movement(-12000.0, debit: 300.0, credit: 2156.83),
			'28182' => $this->movement(-3000.0, credit: 300.0),
			'2813' => $this->movement(-400.0, debit: 100.0, credit: 100.0),
		], [
			'dotations' => ['28154' => 2000.0],
			'transfers' => ['28154' => 300.0, '2813' => 100.0],
		]);

		$this->assertEquals(['opening' => 12000, 'increase' => 2000, 'decrease' => 0, 'closing' => 13857], $amortizations['categories'][ProvisionLib::TECHNICAL], 'la correction de 156,83 € n\'est pas une dotation, le virement sortant n\'est pas une sortie');
		$this->assertEquals(['opening' => 3000, 'increase' => 0, 'decrease' => 0, 'closing' => 3300], $amortizations['categories'][ProvisionLib::TRANSPORT], 'le virement entrant n\'est pas une dotation');
		$this->assertEquals(['opening' => 400, 'increase' => 0, 'decrease' => 0, 'closing' => 400], $amortizations['categories'][ProvisionLib::BUILDINGS], 'un virement dans la même catégorie la laisse boucler');

		$this->assertEquals([
			Form2033_2026Lib::AMORTIZATIONS[ProvisionLib::TECHNICAL][3] => -143,
			Form2033_2026Lib::AMORTIZATIONS[ProvisionLib::TRANSPORT][3] => 300,
		], FixedAsset2033Lib::getAmortizationGaps($amortizations), 'une ligne par catégorie qui ne boucle pas, sous sa case de fin, avec son écart');

	}

	/** Une cession ordinaire va au court terme, un titre de participation détenu deux ans au long terme à 0 %, et les amortissements différés en régularisation. */
	public function testDisposals(): void {

		$disposals = FixedAsset2033Lib::computeDisposals([
			$this->asset('2154', '2026-06-30', price: 6000.0, gross: 20000.0, economic: 15000.0, excess: 1000.0, deferred: 500.0, entryDate: '2020-01-01'),
			$this->asset('2611', '2026-03-01', price: 10000.0, gross: 4000.0, entryDate: '2024-03-01'),
			$this->asset('2612', '2026-03-01', price: 3000.0, gross: 2000.0, entryDate: '2024-03-02'),
			$this->asset('2611', '2026-05-01', price: 1000.0, gross: 1500.0, entryDate: '2020-05-01'),
			['type' => 'provision', 'accountLabel' => '2961', 'description' => 'Reprise', 'date' => '2026-12-31', 'price' => 500.0],
		]);

		$this->assertEquals(4, count($disposals['disposals']), 'le mouvement de provision n\'a pas de ligne');

		[$machine, $participation, $recent, $loss] = $disposals['disposals'];

		$this->assertEquals(['gross' => 20000, 'amortization' => 16000, 'residual' => 4000, 'price' => 6000, 'short' => 2000, 'long19' => NULL, 'long15' => NULL, 'long0' => NULL], $machine['cases'], 'un matériel va au court terme, les amortissements dérogatoires dans la colonne des amortissements');
		$this->assertEquals(['long0', 6000], [$participation['column'], $participation['cases']['long0']], 'un titre de participation détenu deux ans jour pour jour va au long terme à 0 %');
		$this->assertEquals(['short', 1000], [$recent['column'], $recent['cases']['short']], 'un jour de moins le laisse au court terme');
		$this->assertEquals(['long0', -500], [$loss['column'], $loss['cases']['long0']], 'une moins-value de titre de participation va aussi au long terme');

		$this->assertEquals([27500, 16000, 11500, 20000, 3000, 5500], [$disposals['cases']['578'], $disposals['cases']['580'], $disposals['cases']['582'], $disposals['cases']['584'], $disposals['cases']['586'], $disposals['cases']['589']], 'les totaux additionnent les lignes');
		$this->assertEquals([NULL, NULL, NULL, NULL, NULL, NULL], [$disposals['cases']['581'], $disposals['cases']['587'], $disposals['cases']['583'], $disposals['cases']['594'], $disposals['cases']['585'], $disposals['cases']['597']], 'les colonnes à 19 % et à 15 % restent vides');
		$this->assertEquals([500, 0], [$disposals['cases']['590'], $disposals['cases']['595']], 'les amortissements différés du matériel vont en régularisation au court terme');
		$this->assertEquals([3500, 5500], [$disposals['cases']['596'], $disposals['cases']['599']], 'le total général ajoute la régularisation');

		$this->assertEquals(720, $disposals['participationShare'], 'la quote-part de 12 % porte sur la seule plus-value de 6 000 €, sans la moins-value');
		$this->assertEquals(500, $disposals['deferred'], 'les amortissements différés de la régularisation');
		$this->assertEquals(['330' => 1220, '350' => 5500, '318' => NULL], FixedAsset2033Lib::getPrecomputed($disposals, ['reintegrated' => NULL, 'deducted' => NULL, 'assets' => []]), 'la quote-part et les amortissements différés réintégrés, la plus-value nette à 0 % déduite');

	}

	/** Une cession sans fiche ne connaît que sa valeur nette, une cession sans prix ou un titre sans date d'entrée reste sans résultat. */
	public function testDisposalsIncomplete(): void {

		$disposals = FixedAsset2033Lib::computeDisposals([
			['type' => 'operation', 'accountLabel' => '2154', 'description' => 'Rebut', 'date' => '2026-04-01', 'price' => 0.0, 'netValue' => 800.0],
			['type' => 'operation', 'accountLabel' => '2182', 'description' => 'Vente', 'date' => '2026-04-01', 'price' => 3000.0, 'netValue' => NULL],
			$this->asset('2154', '2026-06-30', price: NULL, gross: 1000.0, entryDate: '2020-01-01'),
			$this->asset('2611', '2026-06-30', price: 1000.0, gross: 500.0, entryDate: NULL),
			$this->title(1000.0, NULL),
			$this->title(1000.0, FixedAssetLib::TITLE_ENTRY_MISSING),
			$this->title(NULL, FixedAssetLib::TITLE_NET_VALUE_MISSING),
			$this->title(1000.0, FixedAssetLib::TITLE_PRODUCT_UNREAD),
			$this->asset('2154', '2026-08-01', price: 0.0, gross: 2000.0, economic: 1500.0, entryDate: '2020-01-01', isIndemnityAfter: TRUE),
		]);

		[$scrapped, $sold, $unpriced, $undated, $title, $titleUndated, $titleUnvalued, $titleUnread, $indemnityAfter] = $disposals['disposals'];

		$this->assertEquals([NULL, NULL, 800, 0, -800], [$scrapped['cases']['gross'], $scrapped['cases']['amortization'], $scrapped['cases']['residual'], $scrapped['cases']['price'], $scrapped['cases']['short']], 'une mise au rebut sans fiche fait une moins-value de sa valeur nette');
		$this->assertEquals([3000, NULL, NULL], [$sold['cases']['price'], $sold['column'], $sold['cases']['short']], 'un prix seul ne fait aucune plus-value');
		$this->assertEquals([NULL, NULL], [$unpriced['column'], $unpriced['cases']['short']], 'une cession sans prix reste sans résultat');
		$this->assertEquals([NULL, NULL, TRUE], [$undated['column'], $undated['cases']['long0'], $undated['isUndated']], 'un titre de participation sans date d\'entrée reste sans résultat');
		$this->assertEquals([NULL, 1], [$scrapped['asset'], $unpriced['asset']], 'une cession du registre garde sa fiche, où mène sa nature, une cession sans fiche n\'en a pas');
		$this->assertEquals(FALSE, $unpriced['isUndated'], 'un matériel n\'a pas besoin de sa date d\'entrée au 2033-C');
		$this->assertEquals(['short', 1500, NULL], [$title['column'], $title['cases']['short'], $title['cases']['long0']], 'un titre sans fiche va au court terme, sa valeur nette comptable en valeur d\'actif');
		$this->assertEquals(['short', 1500, NULL], [$titleUndated['column'], $titleUndated['cases']['short'], $titleUndated['reason']], 'un titre sans date d\'acquisition va aussi au court terme, et sa date ne lui manque pas au 2033');
		$this->assertEquals([NULL, NULL, FixedAssetLib::TITLE_NET_VALUE_MISSING], [$titleUnvalued['column'], $titleUnvalued['cases']['gross'], $titleUnvalued['reason']], 'un titre sans valeur comptable reste sans résultat');
		$this->assertEquals([NULL, NULL, 1000], [$titleUnread['column'], $titleUnread['cases']['short'], $titleUnread['cases']['gross']], 'un titre dont le prix n\'est pas lu ne fait aucune moins-value');
		$this->assertEquals([TRUE, NULL, NULL, NULL, NULL, NULL], [$indemnityAfter['isIndemnityAfter'], $indemnityAfter['cases']['gross'], $indemnityAfter['cases']['residual'], $indemnityAfter['cases']['price'], $indemnityAfter['column'], $indemnityAfter['cases']['short']], 'un sinistre indemnisé après la clôture se compte dans l\'exercice de l\'accord, pas dans celui de la sortie');
		$this->assertEquals(2200, $disposals['cases']['586'], 'le court terme ne compte que le rebut et les deux titres dont le résultat se calcule');

		$gaps = FixedAsset2033Lib::getGaps([
			['type' => 'operation', 'accountLabel' => '2154', 'price' => 0.0],
			['type' => 'operation', 'accountLabel' => '2182', 'price' => 3000.0],
			$this->asset('2154', '2026-06-30', price: NULL, gross: 1000.0),
			$this->asset('2611', '2026-06-30', price: 1000.0, gross: 500.0),
			$this->asset('2611', '2026-06-30', price: 1000.0, gross: 500.0, entryDate: '2020-01-01'),
			$this->title(1000.0, NULL),
			$this->title(1000.0, FixedAssetLib::TITLE_ENTRY_MISSING),
			$this->title(NULL, FixedAssetLib::TITLE_NET_VALUE_MISSING),
			$this->title(1000.0, FixedAssetLib::TITLE_PRODUCT_UNREAD),
		]);

		$this->assertEquals(['count' => 2, 'amount' => 3000.0, 'accounts' => ['215', '218']], $gaps['disposals'], 'deux cessions sans fiche');
		$this->assertEquals(1, $gaps['unpriced'], 'une cession du registre sans prix');
		$this->assertEquals(1, $gaps['participationUndated'], 'un titre de participation sans date d\'entrée, pas le matériel sans date');
		$this->assertEquals(['count' => 2, 'amount' => 5000.0], $gaps['disposalTitles'], 'deux titres cédés sans fiche dont le résultat se calcule, sans ceux que leur raison laisse sans résultat');

		$this->assertEquals(2, $gaps['disposalTitlesUnread'], 'deux titres sans fiche que leur raison laisse sans résultat');

		$this->assertEquals(['disposals' => [], 'unpriced' => 0, 'disposalTitles' => [], 'disposalTitlesUnread' => 0, 'participationUndated' => 0], FixedAsset2033Lib::getGaps([]), 'aucune cession, aucun écart');

	}

	/** La valeur nette d'un sinistre indemnisé après la clôture se réintègre l'année de la sortie et se déduit l'année de l'accord. */
	public function testDisposalsLoss(): void {

		$disposals = FixedAsset2033Lib::computeDisposals([
			$this->asset('2154', '2026-08-01', price: 0.0, gross: 2000.0, economic: 1500.0, entryDate: '2020-01-01', isIndemnityAfter: TRUE, lossReintegrated: 499.6),
			$this->asset('2182', '2026-03-01', price: 4000.0, gross: 3000.0, economic: 2000.0, entryDate: '2020-01-01', lossDeducted: 1000.0),
		]);

		$this->assertEquals([500, 1000], [$disposals['lossReintegrated'], $disposals['lossDeducted']], 'les montants arrondis de chaque cession');
		$this->assertEquals(['short', 3000], [$disposals['disposals'][1]['column'], $disposals['disposals'][1]['cases']['short']], 'l\'année de l\'accord, la plus-value entière va au court terme');

	}

	/**
	 * 330 réintègre la quote-part, la valeur nette des sinistres sortis, les amortissements différés et une moins-value
	 * nette à 0 % ; 350 déduit la valeur nette des sinistres indemnisés dans l'exercice et une plus-value nette à 0 %.
	 */
	public function testPrecomputed(): void {

		$precomputed = fn(int $long, int $deferred = 0) => FixedAsset2033Lib::getPrecomputed(['cases' => ['599' => $long], 'participationShare' => 720, 'deferred' => $deferred, 'lossReintegrated' => 500, 'lossDeducted' => 1000], ['reintegrated' => NULL, 'deducted' => NULL, 'assets' => []]);

		$this->assertEquals(['330' => 1220, '350' => 1000, '318' => NULL], $precomputed(0), 'la quote-part et le sinistre ensemble en 330');
		$this->assertEquals(['330' => 1220, '350' => 6500, '318' => NULL], $precomputed(5500), 'la plus-value nette à 0 % se déduit en 350, sa quote-part restant en 330');
		$this->assertEquals(['330' => 1720, '350' => 1000, '318' => NULL], $precomputed(-500), 'la moins-value nette à 0 % se réintègre en 330');
		$this->assertEquals(['330' => 1520, '350' => 1000, '318' => NULL], $precomputed(0, deferred: 300), 'les amortissements différés se réintègrent en 330');
		$this->assertEquals(['330' => 0, '350' => 0, '318' => NULL], FixedAsset2033Lib::getPrecomputed(['cases' => ['599' => 0], 'participationShare' => 0, 'deferred' => 0, 'lossReintegrated' => 0, 'lossDeducted' => 0], ['reintegrated' => NULL, 'deducted' => NULL, 'assets' => []]), 'aucune cession, un calcul nul');

		// L'excédent d'amortissement des fiches : réintégré en 318, sa déduction ajoutée aux divers à déduire de 350
		$this->assertEquals(['330' => 1220, '350' => 1073, '318' => 47], FixedAsset2033Lib::getPrecomputed(['cases' => ['599' => 0], 'participationShare' => 720, 'deferred' => 0, 'lossReintegrated' => 500, 'lossDeducted' => 1000], ['reintegrated' => 47, 'deducted' => 73, 'assets' => []]), 'l\'excédent réintégré en 318, sa déduction en 350');

	}

	private function movement(float $opening, float $debit = 0.0, float $credit = 0.0): array {
		return ['opening' => $opening, 'debit' => $debit, 'credit' => $credit];
	}

	private function asset(string $accountLabel, string $date, ?float $price, ?float $gross, float $economic = 0.0, float $excess = 0.0, float $deferred = 0.0, ?string $entryDate = NULL, bool $isIndemnityAfter = FALSE, float $lossReintegrated = 0.0, float $lossDeducted = 0.0): array {

		return [
			'type' => 'asset',
			'asset' => 1,
			'accountLabel' => $accountLabel,
			'description' => 'Fiche '.$accountLabel,
			'date' => $date,
			'price' => $price,
			'gross' => $gross,
			'economic' => $economic,
			'excess' => $excess,
			'deferred' => $deferred,
			'entryDate' => $entryDate,
			'isIndemnityAfter' => $isIndemnityAfter,
			'lossDate' => NULL,
			'lossReintegrated' => $lossReintegrated,
			'lossDeducted' => $lossDeducted,
		];

	}

	private function title(?float $gross, ?string $reason): array {

		return [
			'type' => 'title',
			'accountLabel' => '7671',
			'description' => 'Titres',
			'date' => '2026-07-01',
			'price' => 2500.0,
			'gross' => $gross,
			'economic' => 0.0,
			'excess' => 0.0,
			'deferred' => 0.0,
			'entryDate' => NULL,
			'reason' => $reason,
		];

	}

}
?>
