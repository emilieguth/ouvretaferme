<?php
namespace quotation;

/**
 * Les zones d'une collecte gelée : ses régions, et le nombre de producteurs de chaque zone.
 *
 * Ce qui s'y prouve :
 * 1. une région se fige dès que les réponses couvrent deux régions, jamais sur une seule ;
 * 2. l'effectif d'une zone compte une ferme une fois, par circuit et les deux ensemble ;
 * 3. le gel écrit les effectifs, et une zone neuve n'est pas un niveau d'arrêté ;
 * 4. la reprise ne pose que ce qui manque, sans réécrire de prix, et laisse la variante hors réseau
 *    d'un relevé parti, dont les réponses sont effacées.
 *
 * Décor : `CommunityDecorTest`. L'heure est figée : la cotation doit être en saison au jour d'arrêt.
 *
 * Lancement : dev/test package=quotation file=CollectArea
 */
class CollectAreaTest extends CommunityDecorTest {

	const EMAIL_PREFIX = 'zztest.zone';

	const NOW = '2026-06-15 10:00:00';
	const ENDS_AT = '2026-06-14';

	private function getMinimum(): int {
		return \structure\CommunityLib::getByStructure($this->eStructureNetwork)['quotationMinimum'];
	}

	private function getQuotation(): Quotation {

		return $this->getQuotationBaseInSeason((int)mb_substr(self::ENDS_AT, 5, 2));

	}

	private function seedResponses(Quotation $eQuotation, int $count, string $postcode, array $types = [Reference::PRIVATE]): void {

		$eCountry = \user\Country::model()->select(['id', 'code'])->whereCode('FR')->get();
		$department = QuotationSetting::getDepartment($postcode);

		for($rank = 1; $rank <= $count; $rank++) {

			// `build()` aurait exigé un nom, une adresse et un code postal valides, ce que ces valeurs
			// sont ; le décor les pose en direct parce qu'il n'a aucun `$_POST` à valider.
			$eResponse = new Response([
				'community' => $this->eStructureNetwork,
				'name' => 'zzTest zone '.$rank,
				'email' => self::EMAIL_PREFIX.'.'.$postcode.'.'.$rank.'@example.org',
				'legalPostcode' => $postcode,
				'legalCountry' => $eCountry,
				'organic' => Response::YES,
			]);

			ResponseLib::create($eResponse);

			foreach($types as $type) {

				foreach([
					Reference::COMMUNITY => (string)$this->eStructureNetwork['id'],
					Reference::COMMUNITY_DEPARTMENT => QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], $department),
				] as $level => $area) {

					// Cette table s'écrit par insertion de collection dans le produit aussi : `build()` ne
					// vaut que pour un formulaire.
					ReferenceDailyLib::create(new ReferenceDaily([
						'date' => self::ENDS_AT,
						'structure' => new \structure\Structure(),
						'response' => $eResponse,
						'quotation' => $eQuotation,
						'type' => $type,
						'level' => $level,
						'area' => $area,
						'organic' => ReferenceDaily::YES,
						'membership' => FALSE,
						'active' => FALSE,
						'productPrice' => 3.0,
					]));

				}

			}

		}

	}

	private function start(): Quotation {

		if($this->assertSeed() === FALSE) {
			return new Quotation();
		}

		$this->setClock(self::NOW);

		ReferenceLib::forgetCommunities();

		return $this->getQuotation();

	}

	private function getFreeze(Collect $eCollect): array {

		CollectDailyLib::deleteByCollect($eCollect);
		CollectDailyLib::freezeCollect($eCollect, ReferenceLib::getCollectRows($eCollect));

		CollectLib::applyCommunitySettings($eCollect, \structure\CommunityLib::getByStructure($this->eStructureNetwork));

		return ReferenceLib::getFreezeByCollect($eCollect, CommunityLib::getExclusions($this->eStructureNetwork), FALSE);

	}

	private function getRegionArea(string $department): string {
		return QuotationSetting::getCommunityRegionArea($this->eStructureNetwork['id'], QuotationSetting::getRegionByDepartment($department));
	}

	public function testRegionsFromTwo(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$minimum = $this->getMinimum();

		$this->seedResponses($eQuotation, $minimum, '69003', [Reference::PRIVATE, Reference::PRO]);
		$this->seedResponses($eQuotation, $minimum, '24000');

		[$grid, , $respondents] = $this->getFreeze($this->seedCollect(self::ENDS_AT, TRUE, 'zzTest zones'));

		$network = (string)$this->eStructureNetwork['id'];
		$rhone = $this->getRegionArea('69');
		$dordogne = $this->getRegionArea('24');

		$this->assertTrue($rhone !== $dordogne, 'les deux départements sont dans deux régions');
		$this->assertTrue(isset($grid[$rhone], $grid[$dordogne]), 'chacune des deux régions a sa zone');
		$this->assertEquals($minimum, $grid[$rhone][Reference::ALL][$eQuotation['id']]['resultPrivate']['n'], 'calculée sur ses seules réponses');

		$this->assertEquals(
			['respondents' => $minimum * 2, 'respondentsPrivate' => $minimum * 2, 'respondentsPro' => $minimum],
			$respondents[$network],
			'le réseau compte chaque ferme une fois, même sur les deux circuits'
		);

		$this->assertEquals(
			['respondents' => $minimum, 'respondentsPrivate' => $minimum, 'respondentsPro' => 0],
			$respondents[$dordogne],
			'et chaque région les siennes'
		);

	}

	public function testNoRegionOnOne(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$this->seedResponses($eQuotation, $this->getMinimum(), '69003');

		[$grid, , $respondents] = $this->getFreeze($this->seedCollect(self::ENDS_AT, TRUE, 'zzTest zones'));

		$this->assertFalse(isset($grid[$this->getRegionArea('69')]), 'une région seule redirait le réseau, elle ne se fige pas');
		$this->assertFalse(isset($respondents[$this->getRegionArea('69')]), 'et n\'a pas d\'effectif');

	}

	public function testRegionAreaIsNotALevel(): void {

		$area = '6659-AUV';

		$this->assertEquals([6659, 'AUV'], QuotationSetting::splitCommunityRegionArea($area), 'une zone de région se reconnaît');

		$refused = FALSE;

		try {
			QuotationSetting::getLevel($area);
		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'et n\'a pas de niveau d\'arrêté');

		$this->assertEquals(NULL, QuotationSetting::splitCommunityRegionArea('6659-63'), 'un département n\'est pas une région');
		$this->assertEquals(NULL, QuotationSetting::splitCommunityRegionArea('6659-OM'), 'ni une région fermée à la lecture');
		$this->assertEquals(NULL, QuotationSetting::splitCommunityRegionArea('6659-XYZ'), 'ni un code inconnu');

		// `getLevel()` lit la forme d'une zone et non la liste des départements : une zone de
		// département déjà écrite dans un arrêté se lit encore, même hors de `getDepartments()`.
		$this->assertEquals(Reference::COMMUNITY_DEPARTMENT, QuotationSetting::getLevel('6659-975'), 'une zone de département hors de la liste garde son niveau');

	}

	/**
	 * Un gel complet, sur la collecte terminée : rend la collecte telle que la relit la page.
	 */
	private function freeze(): Collect {

		$eCollect = $this->seedCollect(self::ENDS_AT, TRUE, 'zzTest zones');

		// `freeze()` et non `freezeCollect()`, privée. Il gèle au passage les collectes terminées de la
		// dev, dans la transaction de la méthode, que `tearDown()` annule.
		CollectLib::freeze();

		return CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

	}

	private function countAreas(Collect $eCollect, bool $outside): int {
		return CollectArea::model()->whereCollect($eCollect)->whereOutside($outside)->count();
	}

	public function testFreezeThenCatchUp(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$minimum = $this->getMinimum();

		$this->seedResponses($eQuotation, $minimum, '69003');
		$this->seedResponses($eQuotation, $minimum, '24000');

		$eCollect = $this->freeze();

		$eCollect['outside'] = FALSE;

		$network = (string)$this->eStructureNetwork['id'];
		$dordogne = $this->getRegionArea('24');

		$cCollectArea = CollectAreaLib::getByCollect($eCollect);

		$this->assertEquals($minimum * 2, $cCollectArea[$network]['respondents'], 'le gel écrit l\'effectif du réseau');
		$this->assertEquals($minimum, $cCollectArea[$dordogne]['respondents'], 'et celui de chaque région');

		$cCollectPrice = CollectPrice::model()
			->select(['id', 'area', 'productPrice'])
			->whereCollect($eCollect)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$readKept = fn(\Collection $cCollectPriceRead) => $cCollectPriceRead->find(fn(CollectPrice $eCollectPrice) => QuotationSetting::splitCommunityRegionArea($eCollectPrice['area']) === NULL)->getColumn('productPrice');

		$pricesBefore = $readKept($cCollectPrice);
		$linesBefore = $cCollectPrice->count();

		// La reprise parcourt toutes les collectes gelées de la dev, dont la date de fin dépasse l'heure
		// figée du décor : elles passeraient pour ouvertes.
		$this->setClock('2030-01-01 10:00:00');

		// Une collecte gelée avant le lot : ni effectif ni prix de région.
		CollectAreaLib::deleteByCollect($eCollect);

		foreach($cCollectPrice as $eCollectPrice) {

			if(QuotationSetting::splitCommunityRegionArea($eCollectPrice['area']) !== NULL) {
				CollectPriceLib::delete($eCollectPrice);
			}

		}

		CollectLib::rebuildAreas();

		$this->assertEquals($minimum, CollectAreaLib::getByCollect($eCollect)[$dordogne]['respondents'], 'la reprise repose les effectifs');
		$this->assertEquals($linesBefore, CollectPrice::model()->whereCollect($eCollect)->count(), 'et les prix de région, sans ligne de trop');

		$cCollectPriceKept = CollectPrice::model()
			->select(['id', 'area', 'productPrice'])
			->whereCollect($eCollect)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$this->assertEquals($pricesBefore, $readKept($cCollectPriceKept), 'aucun prix déjà figé n\'est réécrit');

		$areasOutside = $this->countAreas($eCollect, TRUE);

		$this->assertEquals(0, CollectLib::rebuildAreas(), 'rejouée, elle n\'écrit plus rien');

		// Un relevé parti : la variante hors réseau ne se recalcule plus.
		CollectLib::markReported($eCollect);

		foreach(CollectArea::model()->select(['id'])->whereCollect($eCollect)->whereOutside(TRUE)->getCollection() as $eCollectArea) {
			CollectAreaLib::delete($eCollectArea);
		}

		CollectLib::rebuildAreas();

		$this->assertTrue($areasOutside > 0, 'la variante hors réseau avait ses effectifs');
		$this->assertEquals(0, $this->countAreas($eCollect, TRUE), 'la reprise laisse vide la variante hors réseau d\'un relevé parti');

	}

}
?>
