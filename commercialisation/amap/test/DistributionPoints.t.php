<?php
namespace amap;

/**
 * Une date à deux points de retrait, qui ne se tiennent pas aux mêmes heures (G10-05) : la cour de
 * l'école de 10:00 à 12:00, la halle de 09:30 à 11:30. Le créneau se lit sur chaque point, celui de
 * la distribution les remplace tous, la feuille se range par point et l'adhérent lit le sien.
 */
class DistributionPointsTest extends SubscriptionFixtureTest {

	public function testEachPointKeepsItsSlotUntilTheDistributionSetsOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , , $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$eDistribution = $this->nth($cDistribution, 0);
		DistributionLib::fillPoints(new \Collection([$eDistribution]));

		$this->assertEquals($this->sorted([$ePoint['id'], $ePointHall['id']]), $this->sorted($eDistribution['cPoint']->getIds()), 'la date ne porte pas ses deux points');
		$this->assertEquals(['09:30:00', '11:30:00'], $eDistribution->getPointSlot($eDistribution['cPoint'][$ePointHall['id']]), 'la halle ne garde pas son créneau');
		$this->assertEquals(['10:00:00', '12:00:00'], $eDistribution->getPointSlot($eDistribution['cPoint'][$ePoint['id']]), 'la cour ne garde pas le sien');
		$this->assertEquals(['09:30:00', '12:00:00'], $eDistribution->getSlot(), 'la date ne va pas de la première ouverture à la dernière fermeture');
		$this->assertFalse($eDistribution->hasSlotShared(), 'deux points à des heures différentes passent pour un créneau commun');

		$eDistribution['slotStart'] = '18:00:00';
		$eDistribution['slotEnd'] = '19:00:00';

		$this->assertEquals(['18:00:00', '19:00:00'], $eDistribution->getPointSlot($eDistribution['cPoint'][$ePointHall['id']]), 'le créneau de la distribution ne remplace pas celui de la halle');
		$this->assertTrue($eDistribution->hasSlotShared(), 'le créneau de la distribution ne vaut pas pour tous ses points');

	}

	/**
	 * Chaque point de la feuille ne liste que les souscriptions qui s'y retirent, à l'écran comme sur
	 * la feuille imprimée ; les postes restent en tête, communs à la date.
	 */
	public function testTheSheetSortsSubscriptionsByPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePointHall, $cDistribution);

		$this->connect(self::USER);

		$eDistribution = $this->nth($cDistribution, 0);
		$path = 'ferme/'.$eStructureAmap['id'].'/distributions/'.$eDistribution['id'].'/feuille';

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$data = $this->viewData($path);
		$cPointSheet = $data->eDistribution['cPointSheet'];

		$this->assertEquals($this->sorted([$ePoint['id'], $ePointHall['id']]), $this->sorted($cPointSheet->getIds()), 'la feuille ne se range pas en une section par point');
		$this->assertEquals([$eSubscriptionBruno['id']], $this->subscriptionsAt($cPointSheet[$ePointHall['id']]), 'la halle ne liste pas Bruno seul');
		$this->assertEquals([$eSubscriptionAgathe['id']], $this->subscriptionsAt($cPointSheet[$ePoint['id']]), 'la cour ne liste pas Agathe seule');

		$dataPdf = $this->pdfData($eStructureAmap, $eDistribution);

		$cPointSheetPdf = $dataPdf->eDistribution['cPointSheet'];

		$this->assertEquals($this->sorted([$ePoint['id'], $ePointHall['id']]), $this->sorted($cPointSheetPdf->getIds()), 'la feuille imprimée ne tient pas une page par point');
		$this->assertEquals([$eSubscriptionBruno['id']], $this->subscriptionsAt($cPointSheetPdf[$ePointHall['id']]), 'la page de la halle ne porte pas ses seuls adhérents');

	}

	/**
	 * Un point supprimé reste dans `shopDate.points` (`PointLib::delete()`) : ni la date, ni la
	 * feuille, ni le menu de la souscription ne le proposent plus.
	 */
	public function testADeletedPointIsNoLongerShown(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		\shop\PointLib::delete($ePointHall);

		$eDistribution = $this->nth($cDistribution, 0);
		$cDistributionShown = new \Collection([$eDistribution['id'] => $eDistribution]);

		DistributionLib::fillPoints($cDistributionShown);

		$this->assertTrue(in_array($ePointHall['id'], $eDistribution['shopDate']['points']), 'la suppression a retiré le point de la date, le cas n\'est plus éprouvé');
		$this->assertEquals([$ePoint['id']], $eDistribution['cPoint']->getIds(), 'la date annonce encore le point supprimé');

		$this->assertFalse(ProducerLib::getPointsByAmap($eStructureAmap)->offsetExists($ePointHall['id']), 'le menu Point de retrait de la souscription propose encore le point supprimé');

		$this->connect(self::USER);

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$cPointSheet = $this->viewData('ferme/'.$eStructureAmap['id'].'/distributions/'.$eDistribution['id'].'/feuille')->eDistribution['cPointSheet'];

		$this->assertFalse($cPointSheet->offsetExists($ePointHall['id']), 'la feuille tient encore une section au point supprimé');

	}

	/**
	 * Une souscription restée sur un point supprimé se sert au point qui reste à la date (décidé le
	 * 2026-11-21) : l'adhérent reste sur l'émargement, son panier étant préparé, et la feuille ne tient
	 * plus de section au point supprimé.
	 */
	public function testADeletedPointServesTheSubscribersLeftOnItAtTheDatePoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePointHall, $cDistribution);

		\shop\PointLib::delete($ePointHall);

		$eDistribution = $this->nth($cDistribution, 0);

		$this->connect(self::USER);

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$data = $this->viewData('ferme/'.$eStructureAmap['id'].'/distributions/'.$eDistribution['id'].'/feuille');
		$cPointSheet = $data->eDistribution['cPointSheet'];

		$this->assertEquals([$ePoint['id']], $cPointSheet->getIds(), 'la feuille tient une section au point supprimé');
		$this->assertEquals([$eSubscriptionBruno['id']], $this->subscriptionsAt($cPointSheet[$ePoint['id']]), 'Bruno, resté sur le point supprimé, n\'est pas servi au point de la date');

		$dataPdf = $this->pdfData($eStructureAmap, $eDistribution);

		$cPointSheetPdf = $dataPdf->eDistribution['cPointSheet'];

		$this->assertEquals([$ePoint['id']], $cPointSheetPdf->getIds(), 'la feuille imprimée tient une page au point supprimé');
		$this->assertEquals([$eSubscriptionBruno['id']], $this->subscriptionsAt($cPointSheetPdf[$ePoint['id']]), 'sur la feuille imprimée, Bruno n\'est pas servi au point de la date');

	}

	/** L'adhérent reçoit le point que sa souscription a choisi, à son créneau, et pas l'autre point. */
	public function testTheMemberReadsThePointOfHisSubscription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, , $cDistribution, $ePointHall] = $this->scenePoints();

		$eCustomer = $this->customer($eStructureAmap, 'Bruno');
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePointHall, $cDistribution);

		$eDistribution = SubscriptionDistributionLib::getHome(SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer), NULL);

		$this->assertEquals([$ePointHall['id']], $eDistribution['cPointHome']->getIds(), 'l\'adhérent ne lit pas le point de sa souscription, ou lit aussi l\'autre');
		$this->assertEquals(['09:30:00', '11:30:00'], $eDistribution->getPointSlot($eDistribution['cPointHome'][$ePointHall['id']]), 'ni son créneau');

	}

	/**
	 * Le site de l'AMAP dit sur chaque point le créneau qui est le sien, et non l'amplitude de la date
	 * en tête ; un créneau posé sur la distribution vaut pour tous et ne se répète plus sur les points.
	 */
	public function testTheWebsiteNamesEachPointWithItsSlot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , , $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$eDistribution = $this->nth($cDistribution, 0);
		$cDistributionShown = new \Collection([$eDistribution['id'] => $eDistribution]);

		DistributionLib::fillPoints($cDistributionShown);
		DistributionLib::fillWithYear($cDistributionShown);

		$html = new WidgetUi()->getDistributions($cDistributionShown, $eDistribution);

		$ePointHall = $eDistribution['cPoint'][$ePointHall['id']];
		$ePoint = $eDistribution['cPoint'][$ePoint['id']];

		$this->assertTrue(str_contains($html, DistributionUi::getPointLine($ePointHall).', '.DistributionUi::getPointSlotValue($eDistribution, $ePointHall)), 'le site ne dit pas la halle à son créneau');
		$this->assertTrue(str_contains($html, DistributionUi::getPointLine($ePoint).', '.DistributionUi::getPointSlotValue($eDistribution, $ePoint)), 'ni la cour au sien');
		$this->assertFalse(str_contains($html, DistributionUi::getSlotLine(...$eDistribution->getSlot())), 'le site écrit l\'amplitude au-dessus de deux points aux heures différentes');

		$eDistribution['slotStart'] = '18:00:00';
		$eDistribution['slotEnd'] = '19:00:00';

		$this->assertEquals($this->sorted([DistributionUi::getPointLine($ePoint), DistributionUi::getPointLine($ePointHall)]), $this->sorted(DistributionUi::getPointsLines($eDistribution)), 'un créneau commun se répète encore sur chaque point');

	}

	/**
	 * La scène de la souscription sur une AMAP de deux points, que chaque date porte tous deux. Les
	 * créneaux s'écrivent après : `point()`, que la scène rappelle, remet le sien à vide.
	 */
	private function scenePoints(): array {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->solePoint($eStructureAmap);
		$ePointHall = $this->hall($eStructureAmap);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->carry($cDistribution, $ePoint, $ePointHall);

		$this->slot($ePoint, '10:00:00', '12:00:00');
		$this->slot($ePointHall, '09:30:00', '11:30:00');

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall];

	}

	/** Le second point, nommé à part à chaque lancement : la transaction défait la ligne, pas l'unique sur le nom. */
	private function hall(\structure\Structure $eStructure): \shop\Point {

		$ePoint = new \shop\Point([
			'structure' => $eStructure,
			'type' => \shop\Point::PLACE,
			'mode' => NULL,
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

		$fw = new \FailWatch();

		$ePoint->build(\shop\PointLib::getPropertiesCreate()($ePoint), [
			'name' => 'zzTest Halle '.uniqid(),
			'address' => 'Place du Marché',
			'place' => '69670 Vaugneray'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('point refusé : '.json_encode($fw->get())));

		\shop\PointLib::create($ePoint);

		return $ePoint;

	}

	private function slot(\shop\Point $ePoint, string $slotStart, string $slotEnd): void {

		$ePoint['slotStart'] = $slotStart;
		$ePoint['slotEnd'] = $slotEnd;

		// Sans `build()`, qui jugerait les heures postées contre le type du point : le décor veut ces
		// deux créneaux exactement, et seul le rendu qui les lit est éprouvé ici.
		\shop\PointLib::update($ePoint, ['slotStart', 'slotEnd']);

	}

	private function sorted(array $ids): array {

		sort($ids);

		return $ids;

	}

	/** Les souscriptions qu'une section de la feuille liste, tous producteurs confondus. */
	private function subscriptionsAt(\shop\Point $ePointSheet): array {

		$subscriptions = [];

		foreach($ePointSheet['ccSubscription'] as $cSubscription) {
			$subscriptions = array_merge($subscriptions, $cSubscription->getIds());
		}

		return $subscriptions;

	}

}
?>
