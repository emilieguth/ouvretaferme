<?php
namespace quotation;

/**
 * Les Résultats d'une collecte terminée, zone par zone, et son tableur.
 *
 * Ce qui s'y prouve :
 * 1. sans zone dans l'adresse, l'écran lit le réseau, avec ses extrêmes sans écrêtage ;
 * 2. le menu propose les zones du gel, chacune avec ses producteurs sur le circuit lu ;
 * 3. une zone lit ses seuls prix, sans extrêmes, et range à part les cotations du réseau qu'elle tait ;
 * 4. une zone muette sur un circuit tait toutes les cotations du réseau sur ce circuit ;
 * 5. une zone que le gel de la collecte ne porte pas rend le réseau ;
 * 6. le tableur met les zones côte à côte, un bloc de colonnes par zone qui publie sur le circuit,
 *    les extrêmes sur le seul bloc du réseau.
 *
 * Décor : `CommunityDecorTest`. Les prix et les effectifs sont écrits par les Lib du gel
 * (`CollectPriceLib::freezeCollect()`, `CollectAreaLib::freezeCollect()`), sur deux cotations de
 * base : la lecture est ce qui s'éprouve ici, le calcul l'est par `CollectArea`.
 *
 * Lancement : dev/test package=quotation file=CollectZone
 */
class CollectZoneTest extends CommunityDecorTest {

	const NOW = '2026-06-15 10:00:00';
	const ENDS_AT = '2026-06-14';

	const DEPARTMENT = '63';

	/** Les deux cotations du gel, les mêmes à chaque lecture de la méthode. */
	private function getQuotations(): \Collection {
		return $this->getQuotationsBaseActive(2);
	}

	private function getNetworkArea(): string {
		return (string)$this->eStructureNetwork['id'];
	}

	private function getRegionArea(): string {
		return QuotationSetting::getCommunityRegionArea($this->eStructureNetwork['id'], QuotationSetting::getRegionByDepartment(self::DEPARTMENT));
	}

	private function getDepartmentArea(): string {
		return QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], self::DEPARTMENT);
	}

	private function getResult(float $price, int $n): array {
		return ['price' => $price, 'median' => $price, 'n' => $n, 'min' => $price - 0.5, 'max' => $price + 0.5, 'lowest' => $price - 1.0, 'highest' => $price + 1.0];
	}

	/**
	 * Une collecte terminée et gelée sur trois zones :
	 * - le réseau publie les deux cotations sur les deux circuits ;
	 * - la région publie les deux en vente directe seulement ;
	 * - le département publie la première en vente directe seulement.
	 */
	private function seedFrozen(\Collection $cQuotation): Collect {

		$this->setClock(self::NOW);

		$eCollect = $this->seedCollect(self::ENDS_AT, TRUE, 'zzTest zones résultats');

		$eQuotationFirst = $cQuotation->first();
		$eQuotationSecond = $cQuotation->last();

		$quotation = fn(Quotation $eQuotation, ?array $private, ?array $pro) => new Quotation([
			'id' => $eQuotation['id'],
			'resultPrivate' => $private,
			'resultPro' => $pro,
		]);

		$grid = [
			$this->getNetworkArea() => [Reference::ALL => new \Collection([
				$eQuotationFirst['id'] => $quotation($eQuotationFirst, $this->getResult(3.0, 12), $this->getResult(2.5, 6)),
				$eQuotationSecond['id'] => $quotation($eQuotationSecond, $this->getResult(4.0, 10), $this->getResult(3.5, 5)),
			])],
			$this->getRegionArea() => [Reference::ALL => new \Collection([
				$eQuotationFirst['id'] => $quotation($eQuotationFirst, $this->getResult(3.2, 8), NULL),
				$eQuotationSecond['id'] => $quotation($eQuotationSecond, $this->getResult(4.2, 6), NULL),
			])],
			$this->getDepartmentArea() => [Reference::ALL => new \Collection([
				$eQuotationFirst['id'] => $quotation($eQuotationFirst, $this->getResult(3.4, 5), NULL),
			])],
		];

		CollectPriceLib::freezeCollect($eCollect, $grid, $eCollect->isOutside());

		CollectAreaLib::freezeCollect($eCollect, [
			$this->getNetworkArea() => ['respondents' => 14, 'respondentsPrivate' => 12, 'respondentsPro' => 6],
			$this->getRegionArea() => ['respondents' => 9, 'respondentsPrivate' => 8, 'respondentsPro' => 2],
			$this->getDepartmentArea() => ['respondents' => 6, 'respondentsPrivate' => 5, 'respondentsPro' => 1],
		], $eCollect->isOutside());

		return $eCollect;

	}

	private function start(): Collect {

		if($this->assertSeed() === FALSE) {
			return new Collect();
		}

		return $this->seedFrozen($this->getQuotations());

	}

	private function getResultsPath(Collect $eCollect): string {
		return $this->getPath().'/collecte/'.$eCollect['id'];
	}

	/** La donnée que l'écran Résultats reçoit, lu par l'administrateur du réseau. */
	private function readResults(Collect $eCollect, array $get = []): Collect {

		$data = $this->callRoute($this->eUserAdmin, $this->getResultsPath($eCollect), $get);

		$this->assertEquals(\CommunityAction::class, $data->action, 'l\'écran Résultats se rend');

		return $data->eCollect;

	}

	/**
	 * 1. 2. Le réseau à l'arrivée, et le menu des zones.
	 */
	public function testNetworkFirstAndTheZonesOfTheFreeze(): void {

		$eCollect = $this->start();

		if($eCollect->empty()) {
			return;
		}

		$eCollectRead = $this->readResults($eCollect);

		$this->assertEquals($this->getNetworkArea(), $eCollectRead['zone']['area'], 'sans zone dans l\'adresse, l\'écran lit le réseau');
		$this->assertEquals(2, $eCollectRead['zone']['cQuotation']->count(), 'avec toutes ses cotations');
		$this->assertTrue($eCollectRead['zone']['cQuotationBelow']->empty(), 'et aucune sous le seuil');
		$this->assertEquals(4.0, $eCollectRead['zone']['cQuotation'][$this->getQuotations()->first()['id']]['resultPrivate']['highest'], 'le réseau porte ses extrêmes sans écrêtage');

		$this->assertEquals([
			['area' => $this->getNetworkArea(), 'respondents' => 12],
			['area' => $this->getRegionArea(), 'respondents' => 8],
			['area' => $this->getDepartmentArea(), 'respondents' => 5],
		], $eCollectRead['zones'], 'le menu suit l\'ordre du panneau, avec les producteurs de la vente directe');

		$eCollectPro = $this->readResults($eCollect, ['type' => Reference::PRO]);

		$this->assertEquals([6, 2, 1], array_column($eCollectPro['zones'], 'respondents'), 'et ceux de la vente en magasin quand elle est lue, même pour une zone qui n\'y publie rien');

	}

	/**
	 * 3. 4. Une zone, sur un circuit où elle publie et sur un circuit où elle ne publie rien.
	 */
	public function testAZoneReadsItsPricesAndSetsAsideTheOthers(): void {

		$eCollect = $this->start();

		if($eCollect->empty()) {
			return;
		}

		$cQuotation = $this->getQuotations();
		[$first, $second] = $cQuotation->getIds();

		$zone = $this->readResults($eCollect, ['area' => $this->getDepartmentArea()])['zone'];

		$this->assertEquals($this->getDepartmentArea(), $zone['area'], 'la zone de l\'adresse est lue');
		$this->assertEquals([$first], $zone['cQuotation']->getIds(), 'avec ses seuls prix');
		$this->assertEquals(3.4, $zone['cQuotation'][$first]['resultPrivate']['price'], 'les siens, et non ceux du réseau');
		$this->assertEquals(5, $zone['cQuotation'][$first]['resultPrivate']['n'], 'avec ses producteurs');
		$this->assertFalse(array_key_exists('lowest', $zone['cQuotation'][$first]['resultPrivate']), 'une zone ne charge pas les extrêmes sans écrêtage');
		$this->assertEquals([$second], $zone['cQuotationBelow']->getIds(), 'la cotation que le réseau publie et qu\'elle tait passe sous le seuil');

		$zonePro = $this->readResults($eCollect, ['area' => $this->getRegionArea(), 'type' => Reference::PRO])['zone'];

		$this->assertTrue($zonePro['cQuotation']->empty(), 'muette en vente en magasin, la région n\'a aucun prix');
		$this->assertEquals($this->sorted([$first, $second]), $this->sorted($zonePro['cQuotationBelow']->getIds()), 'et toutes les cotations du réseau y sont sous le seuil');

	}

	/**
	 * 5. Une zone que le gel de cette collecte ne porte pas.
	 */
	public function testAZoneOutsideTheFreezeReadsTheNetwork(): void {

		$eCollect = $this->start();

		if($eCollect->empty()) {
			return;
		}

		foreach([
			QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], '01') => 'un département sans prix figé',
			QuotationSetting::getCommunityArea($this->eStructureNetwork['id'] + 1, self::DEPARTMENT) => 'le même département d\'un autre réseau',
			'FR' => 'une zone de la mercuriale générale',
		] as $area => $case) {

			$zone = $this->readResults($eCollect, ['area' => $area])['zone'];

			$this->assertEquals($this->getNetworkArea(), $zone['area'], $case.' rend le réseau');
			$this->assertTrue($zone['cQuotationBelow']->empty(), $case.' ne range rien sous le seuil');

		}

	}

	/**
	 * 6. Le tableur, une feuille par circuit, un bloc de colonnes par zone.
	 */
	public function testSpreadsheetPutsTheZonesSideBySide(): void {

		$eCollect = $this->start();

		if($eCollect->empty()) {
			return;
		}

		$data = $this->callRoute($this->eUserAdmin, $this->getResultsPath($eCollect).'/tableur');

		if($this->assertDecorPresent($data->action === \XlsxAction::class, 'le tableur des prix se télécharge ('.$data->action.')') === FALSE) {
			return;
		}

		$sheets = new \ReflectionProperty(\XlsxAction::class, 'sheets')->getValue($data->thrown);

		$this->assertEquals(2, count($sheets), 'une feuille par circuit, comme avant les zones');

		[$private, $pro] = array_values($sheets);

		$region = QuotationSetting::getRegions()[QuotationSetting::getRegionByDepartment(self::DEPARTMENT)];
		$department = \main\FranceUi::getDepartmentNames()[self::DEPARTMENT];

		$this->assertEquals(
			[NULL, NULL, 'Tout le réseau', NULL, NULL, NULL, NULL, NULL, $region, NULL, NULL, NULL, $department, NULL, NULL, NULL],
			$private['rows'][0],
			'la première ligne nomme chaque zone au-dessus de son bloc, six colonnes pour le réseau, quatre pour une zone'
		);

		$this->assertEquals(16, count($private['rows'][1]), 'la deuxième ligne nomme toutes les colonnes');
		$this->assertEquals([0, 1], $private['bold'], 'et les deux lignes de tête sont en gras');

		$cQuotation = $this->getQuotations();
		[$first, $second] = $cQuotation->getIds();

		$rows = [];

		foreach(array_slice($private['rows'], 2) as $row) {
			$rows[] = array_slice($row, 2);
		}

		$this->assertEquals(2, count($rows), 'une ligne par cotation');

		$this->assertTrue(in_array([3.0, 2.5, 3.5, 2.0, 4.0, 12, 3.2, 2.7, 3.7, 8, 3.4, 2.9, 3.9, 5], $rows, TRUE), 'la première cotation porte le prix, la fourchette et les producteurs de chaque zone, les extrêmes au réseau seul');
		$this->assertTrue(in_array([4.0, 3.5, 4.5, 3.0, 5.0, 10, 4.2, 3.7, 4.7, 6, NULL, NULL, NULL, NULL], $rows, TRUE), 'le département qui tait la seconde laisse ses cellules vides');

		$this->assertEquals([NULL, NULL, 'Tout le réseau', NULL, NULL, NULL, NULL, NULL], $pro['rows'][0], 'en vente en magasin, seule la zone qui y publie a son bloc');
		$this->assertEquals(4, count($pro['rows']), 'et ses deux cotations');

	}

}
?>
