<?php
namespace amap;

/**
 * Les distributions d'une AMAP : poser la saison, décaler une date, régler un créneau, retirer et
 * rétablir, et les deux suppressions que la saison interdit.
 *
 * Ce qui s'y prouve :
 * 1. `prepareCollection()` traduit les réglages du calendrier en ce que `DateLib::prepareCollection()`
 *    attend, et `createCollection()` pose autant de distributions que de dates ; rejouer le même geste
 *    n'en crée aucune de plus, le socle écartant les jours déjà occupés ; la fenêtre de commande
 *    n'y est pas un manque, à sa valeur par défaut comme sans l'une de ses bornes ;
 * 2. `updateDay()` déplace le jour **et** recalcule la fenêtre de commande depuis les quatre bornes
 *    réglées : une fenêtre absolue laissée en place fermerait les commandes avant la date ;
 * 3. un jour déjà occupé par une autre distribution est refusé, et la date ne bouge pas ; un jour
 *    illisible est refusé par le schéma avant d'atteindre le calcul de la fenêtre ;
 * 4. le créneau propre se pose des deux heures ou d'aucune, et la fin tombe après le début ;
 * 5. une AMAP n'ouvre qu'une boutique (`Shop::acceptCreateShared()`), et en rouvre une après
 *    suppression ;
 * 6. une date de boutique qui porte une distribution ne se supprime pas (`DateLib::delete()`), et
 *    l'écran le sait avant le geste (`applyHasDistribution()` + `acceptDeleteNoDistribution()`) ;
 * 7. un point de retrait où des distributions à venir se retirent ne se supprime pas
 *    (`Point::acceptDelete()`), et se supprime de nouveau quand elles sont toutes passées ;
 * 8. retirer et rétablir n'écrivent que `status`, et ne touchent pas la date de boutique.
 *
 * Décor : `DistributionFixtureTest`, partagé avec `DistributionPageTest`. La boutique de l'AMAP naît
 * avec elle depuis ce lot ; les AMAP semées avant n'en ont pas, et le décor la leur donne par le même
 * chemin que la création.
 *
 * Lancement : dev/test package=amap file=Distribution
 */
class DistributionTest extends DistributionFixtureTest {

	public function testSeasonCreatesDatesAndDistributions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);
		$this->configure($eStructure);
		$this->point($eStructure);
		$this->catalog($eStructure, $eShop);

		[$periodStart, $periodEnd, $thursdays] = $this->period();

		$cDate = $this->prepare($eStructure, $eShop, $periodStart, $periodEnd, $thursdays);

		$this->assertEquals(count($thursdays), $cDate->count(), 'le socle construit une date par jeudi de la période');

		DistributionLib::createCollection($eStructure, $cDate);

		$cDistribution = DistributionLib::getByAmap($eStructure);

		$this->assertEquals(count($thursdays), $cDistribution->count(), 'une distribution par date posée');
		$this->assertEquals($thursdays, array_values($cDistribution->getColumnCollection('shopDate')->getColumn('deliveryDate')), 'les distributions portent les jeudis de la période, dans l\'ordre');

		$eDistributionFirst = $cDistribution->first();

		$this->assertEquals(Distribution::ACTIVE, $eDistributionFirst['status'], 'une distribution naît dans la saison');
		$this->assertEquals(NULL, $eDistributionFirst['slotStart'], 'et sans créneau propre : celui du point de retrait s\'applique');
		$this->assertEquals($this->window($thursdays[0], 3, '08:00'), $eDistributionFirst['shopDate']['orderStartAt'], 'sa fenêtre vient des réglages de l\'AMAP');
		$this->assertEquals($this->window($thursdays[0], 1, '12:00'), $eDistributionFirst['shopDate']['orderEndAt']);

		// Le même geste rejoué : `prepareCollection()` écarte les jours déjà occupés avant d'en
		// construire aucun, et n'a plus rien à rendre.
		$fw = new \FailWatch();
		$cDateAgain = $this->prepare($eStructure, $eShop, $periodStart, $periodEnd, $thursdays);

		$this->assertEquals(0, $cDateAgain->count(), 'rejouer la saison ne construit aucune date');
		$this->assertTrue($fw->ko(), 'et le refus est nommé');
		$this->assertEquals(count($thursdays), DistributionLib::getByAmap($eStructure)->count(), 'aucune distribution en double');

	}

	/**
	 * Le premier des deux termes, et le refus que `prepareCollection()` ne portait pas : sans point de
	 * retrait, elle construisait la saison sans un mot. Comme son voisin il ne vaut que par son
	 * message, un fail sans entrée dans `AlertUi` remontant un `NULL` que rien n'affiche.
	 *
	 * La dernière assertion étalonne celle d'avant : `getError()` sait rendre `NULL`, sans quoi un
	 * « non NULL » serait vrai pour n'importe quel nom.
	 */
	public function testSeasonRefusesWithoutPlaceAndSaysWhy(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);
		$eConfiguration = $this->configure($eStructure);

		[$periodStart, $periodEnd, $thursdays] = $this->period();
		$input = ['periodStart' => $periodStart, 'periodEnd' => $periodEnd, 'dates' => $thursdays];

		$fw = new \FailWatch();

		$this->assertEquals([], DistributionLib::prepareCollection($eConfiguration, $eShop, new \Collection(), $input), 'sans point de retrait, rien à construire');
		$this->assertEquals(['Distribution::seasonPoint'], array_column($fw->get(), 1), 'et le refus nomme le lieu, ni le jour ni la fenêtre');

		$this->assertDiffer(NULL, AlertUi::getError('Distribution::seasonPoint'), 'ce refus porte un message, sans quoi il renvoie le producteur sans un mot');
		$this->assertEquals(NULL, AlertUi::getError('Distribution::seasonPlaceAbsent'), 'et le même appel rend NULL sur un nom qu\'aucune entrée ne couvre');

	}

	/**
	 * Le second des deux refus qui précèdent la saison. Il ne se lit pas dans le calendrier du socle : sans jour
	 * réglé, il n'y a aucun rythme à dérouler. Il porte un nom du package, sinon il remonterait sous une
	 * clé `shop\Date::…` que l'écran d'une AMAP n'explique pas.
	 */
	public function testSeasonRefusesWhatItCannotDerive(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);
		$eConfiguration = $this->configure($eStructure);
		$this->point($eStructure);

		$cPoint = DistributionLib::getCollectionPoints($eStructure);

		[$periodStart, $periodEnd, $thursdays] = $this->period();
		$input = ['periodStart' => $periodStart, 'periodEnd' => $periodEnd, 'dates' => $thursdays];

		$fw = new \FailWatch();

		$this->assertDiffer([], DistributionLib::prepareCollection($eConfiguration, $eShop, $cPoint, $input), 'la saison se construit');
		$this->assertFalse($fw->ko(), 'sans rien lever');

		$eConfiguration['day'] = NULL;

		$fw = new \FailWatch();

		$this->assertEquals([], DistributionLib::prepareCollection($eConfiguration, $eShop, $cPoint, $input), 'sans jour réglé, rien à construire');
		$this->assertEquals(['Distribution::seasonDay'], array_column($fw->get(), 1), 'et le refus porte un nom de l\'AMAP');

	}

	/**
	 * La fenêtre de commande n'est pas un manque : une AMAP la reçoit à sa création et le calendrier refuse
	 * de la vider, donc la pose des dates ne la réclame plus (`getCollectionMissing()`). Une garde qui la
	 * réclamerait de nouveau bloquerait une AMAP à fenêtre par défaut, ou celle dont une borne manque
	 * encore, devant un écran qui n'existe plus. Les bornes se vident en mémoire, une à une, sur une
	 * configuration qui a déjà son point et son jour : c'est le seul fait qu'une garde de fenêtre lirait.
	 */
	public function testSeasonDoesNotAskForTheOrderWindow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);
		$eConfiguration = $this->configure($eStructure);
		$this->point($eStructure);

		$cPoint = DistributionLib::getCollectionPoints($eStructure);

		$eConfiguration->merge(Configuration::ORDER_WINDOW_DEFAULT);

		$this->assertEquals(NULL, DistributionLib::getCollectionMissing($cPoint, $eConfiguration), 'une AMAP à fenêtre par défaut n\'a rien à régler avant ses dates');

		[$periodStart, $periodEnd, $thursdays] = $this->period();
		$input = ['periodStart' => $periodStart, 'periodEnd' => $periodEnd, 'dates' => $thursdays];

		$fw = new \FailWatch();

		$this->assertDiffer([], DistributionLib::prepareCollection($eConfiguration, $eShop, $cPoint, $input), 'et ses dates se construisent');
		$this->assertFalse($fw->ko(), 'sans rien lever');

		foreach(array_keys(Configuration::ORDER_WINDOW_DEFAULT) as $property) {

			$eConfigurationEmpty = clone $eConfiguration;
			$eConfigurationEmpty[$property] = NULL;

			$this->assertEquals(NULL, DistributionLib::getCollectionMissing($cPoint, $eConfigurationEmpty), 'sans '.$property.', la pose des dates ne réclame rien');

		}

	}

	/**
	 * Une AMAP pose son calendrier avant qu'aucun producteur ait ouvert de contrat : les contrats
	 * s'adossent ensuite aux dates. Une date de boutique partagée naît en `date-catalog` et refuse
	 * partout ailleurs de n'en porter aucun (`shop\Date::catalogs.source`) ; elle l'accepte de l'origine
	 * `amap`, que `DistributionLib` est seule à poser.
	 */
	public function testSeasonIsPosedBeforeAnyProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);
		$this->configure($eStructure);
		$this->point($eStructure);

		$this->assertEquals([], DistributionLib::getCollectionCatalogs($eShop), 'aucun producteur n\'a ouvert de contrat');

		[$periodStart, $periodEnd, $thursdays] = $this->period(3);

		$fw = new \FailWatch();

		$cDate = $this->prepare($eStructure, $eShop, $periodStart, $periodEnd, $thursdays);

		$this->assertFalse($fw->ko(), 'les dates se construisent quand même');
		$this->assertEquals(count($thursdays), $cDate->count(), 'une date par jeudi de la période');
		$this->assertEquals([], $cDate->first()['catalogs'], 'et elles naissent sans catalogue');

		DistributionLib::createCollection($eStructure, $cDate);

		$this->assertEquals(count($thursdays), DistributionLib::getByAmap($eStructure)->count(), 'la saison est posée');

	}

	public function testUpdateDayMovesTheOrderWindow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eConfiguration = $this->configure($eStructure);
		$cDistribution = $this->season($eStructure);

		$eDistribution = $cDistribution->first();
		$dateBefore = $eDistribution['shopDate']['deliveryDate'];
		$dateAfter = new \DateTimeImmutable($dateBefore)->modify('+1 day')->format('Y-m-d');

		$fw = new \FailWatch();

		DistributionLib::updateDay($eDistribution, $eConfiguration, $dateAfter);

		$this->assertFalse($fw->ko(), 'décaler d\'un jour libre ne lève rien');

		DistributionLib::updateShopDate($eDistribution);

		$eDate = \shop\DateLib::getById($eDistribution['shopDate']['id']);

		$this->assertEquals($dateAfter, $eDate['deliveryDate'], 'le jour est écrit sur la date de boutique');
		$this->assertEquals($this->window($dateAfter, 3, '08:00'), $eDate['orderStartAt'], 'l\'ouverture des commandes suit le nouveau jour');
		$this->assertEquals($this->window($dateAfter, 1, '12:00'), $eDate['orderEndAt'], 'la fermeture aussi');

	}

	public function testUpdateDayRefusesAnOccupiedDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eConfiguration = $this->configure($eStructure);
		$cDistribution = $this->season($eStructure);

		$cDistribution->rewind();
		$eDistributionFirst = $cDistribution->current();
		$cDistribution->next();
		$eDistributionSecond = $cDistribution->current();

		$dateBefore = $eDistributionFirst['shopDate']['deliveryDate'];
		$windowBefore = $eDistributionFirst['shopDate']['orderStartAt'];

		$fw = new \FailWatch();

		DistributionLib::updateDay($eDistributionFirst, $eConfiguration, $eDistributionSecond['shopDate']['deliveryDate']);

		$this->assertTrue($fw->ko(), 'un jour déjà pris est refusé');
		$this->assertEquals(['Distribution::deliveryDate.free'], array_column($fw->get(), 1), 'et le refus est nommé pour le champ Jour');

		$eDate = \shop\DateLib::getById($eDistributionFirst['shopDate']['id']);

		$this->assertEquals($dateBefore, $eDate['deliveryDate'], 'la date de boutique n\'a pas bougé');
		$this->assertEquals($windowBefore, $eDate['orderStartAt'], 'ni sa fenêtre de commande');

		// Une valeur que `getWindowAt()` ne sait pas lire ne doit pas atteindre le calcul de la fenêtre :
		// elle y construirait un `DateTimeImmutable` et rendrait un 500 au lieu d'un refus nommé.
		foreach(['pouet', '2026-13-45', 'now', ''] as $forged) {

			$fw = new \FailWatch();

			DistributionLib::updateDay(DistributionLib::getById($eDistributionFirst['id']), $eConfiguration, $forged);

			$this->assertTrue($fw->ko(), 'un jour illisible est refusé : '.$forged);
			$this->assertTrue(str_starts_with(array_column($fw->get(), 1)[0], 'Date::deliveryDate.'), 'et le refus est celui du schéma : '.implode(', ', array_column($fw->get(), 1)));

		}

		$eDate = \shop\DateLib::getById($eDistributionFirst['shopDate']['id']);

		$this->assertEquals($dateBefore, $eDate['deliveryDate'], 'aucune valeur forgée n\'a déplacé la date');
		$this->assertEquals($windowBefore, $eDate['orderStartAt'], 'ni recalculé sa fenêtre sur aujourd\'hui');

	}

	public function testSlotIsPairedAndOrdered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cases = [
			[['slotStart' => '17:00', 'slotEnd' => '18:30'], [], 'les deux heures ensemble sont acceptées'],
			[['slotStart' => '', 'slotEnd' => ''], [], 'aucune des deux l\'est aussi : le point de retrait s\'applique'],
			[['slotStart' => '17:00', 'slotEnd' => ''], ['Distribution::slotEnd.incomplete'], 'un début seul est refusé'],
			[['slotStart' => '', 'slotEnd' => '18:30'], ['Distribution::slotEnd.incomplete'], 'une fin seule aussi'],
			[['slotStart' => '18:30', 'slotEnd' => '17:00'], ['Distribution::slotEnd.consistency'], 'une fin avant le début est refusée'],
			[['slotStart' => '17:00', 'slotEnd' => '17:00'], ['Distribution::slotEnd.consistency'], 'une fin égale au début aussi'],
			[['slotStart' => 'midi', 'slotEnd' => '18:30'], ['Distribution::slotStart.check'], 'une heure invalide est refusée par le schéma'],
		];

		foreach($cases as [$input, $expected, $message]) {

			$fw = new \FailWatch();

			// Une date ouverte trois jours avant : le créneau se juge aussi contre l'ouverture des commandes.
			new Distribution([
				'shopDate' => new \shop\Date(['deliveryDate' => '2026-07-23', 'orderStartAt' => '2026-07-20 08:00:00'])
			])->build(DistributionLib::getPropertiesUpdate(), $input);

			$this->assertEquals($expected, array_column($fw->get(), 1), $message);

		}

	}

	public function testShopIsUniquePerAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);

		$eShopSecond = new \shop\Shop(['structure' => $eStructure, 'shared' => TRUE, 'type' => \shop\Shop::PRIVATE]);

		$this->assertFalse($eShopSecond->acceptCreateShared(), 'une AMAP qui a sa boutique n\'en ouvre pas une seconde');

		\shop\Shop::model()->update($eShop, ['status' => \shop\Shop::DELETED]);

		$this->assertTrue($eShopSecond->acceptCreateShared(), 'elle en rouvre une après suppression');

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$this->assertFalse(new \shop\Shop(['structure' => $eStructureProducer, 'shared' => TRUE])->acceptCreateShared(), 'une structure productrice n\'ouvre pas de boutique partagée');

	}

	public function testDateWithDistributionCannotBeDeleted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$cDistribution = $this->season($eStructure);

		$eDistribution = $cDistribution->first();
		$eDate = \shop\DateLib::getById($eDistribution['shopDate']['id']);

		$this->assertEquals(\NotExpectedAction::class, $this->throws(fn() => \shop\DateLib::delete($eDate)), 'la porte boutique refuse de détruire la date d\'une distribution');
		$this->assertTrue(\shop\DateLib::getById($eDate['id'])->notEmpty(), 'et la date est toujours là');

		$cDate = \shop\DateLib::getByIds([$eDate['id']]);
		\shop\DateLib::applyHasDistribution($cDate);

		$this->assertTrue($cDate->first()['hasDistribution'], 'l\'écran le sait avant le geste');
		$this->assertFalse($cDate->first()->acceptDeleteNoDistribution(), 'et ne propose pas la suppression');

		// `NotAction` ne rend pas son motif (`getMessage()` est vide) : la même exception couvre les
		// ventes et la distribution. Retirer la ligne et rejouer le geste distingue les deux gardes.
		DistributionLib::delete($eDistribution);

		$this->assertEquals(NULL, $this->throws(fn() => \shop\DateLib::delete($eDate)), 'la même date sans distribution se supprime');
		$this->assertTrue(\shop\DateLib::getById($eDate['id'])->empty(), 'et elle a bien disparu');

	}

	public function testPointWithUpcomingDistributionsCannotBeDeleted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$ePoint = $this->point($eStructure);
		$cDistribution = $this->season($eStructure);

		$this->assertEquals($cDistribution->count(), DistributionLib::countUpcomingByPoint($ePoint), 'toutes les distributions posées sont à venir');

		$ePoint['structure'] = $eStructure;

		$this->assertFalse($ePoint->acceptDelete(), 'le point où elles se retirent ne se supprime pas');

		DistributionLib::updateStatusCollection($cDistribution, Distribution::CANCELED);

		$this->assertEquals(0, DistributionLib::countUpcomingByPoint($ePoint), 'une distribution annulée ne compte plus');
		$this->assertTrue($ePoint->acceptDelete(), 'et le point se supprime de nouveau');

	}

	public function testStatusCollectionCancelsAndRestores(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$cDistribution = $this->season($eStructure);

		$eDistribution = $cDistribution->first();
		$dateBefore = $eDistribution['shopDate']['deliveryDate'];

		$this->assertTrue($eDistribution->assertCancel(), 'une distribution de la saison s\'annule');
		$this->assertFalse($eDistribution->assertRestore(), 'et ne se rétablit pas');

		DistributionLib::updateStatusCollection($cDistribution, Distribution::CANCELED);

		$eDistributionAfter = DistributionLib::getById($eDistribution['id']);

		$this->assertEquals(Distribution::CANCELED, $eDistributionAfter['status'], "l'annulation écrit le statut");
		$this->assertEquals($dateBefore, $eDistributionAfter['shopDate']['deliveryDate'], 'et ne touche pas la date de boutique');
		$this->assertTrue($eDistributionAfter->assertRestore(), 'une distribution annulée se rétablit');
		$this->assertFalse($eDistributionAfter->assertCancel(), 'et ne s\'annule pas deux fois');

		DistributionLib::updateStatusCollection(new \Collection([$eDistributionAfter]), Distribution::ACTIVE);

		$this->assertEquals(Distribution::ACTIVE, DistributionLib::getById($eDistribution['id'])['status'], 'le rétablissement la remet dans la saison');

	}

	/**
	 * La liste désignable de la fiche producteur (E3) : active et à venir, bornée à l'AMAP qui la
	 * lit. C'est elle qui tient seule la garde du panneau « Les distributions qu'il livre », en l'absence
	 * de toute route sur la date elle-même.
	 */
	public function testUpcomingByAmapExcludesPastAndCanceled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$cDistribution = $this->season($eStructure);

		$this->assertEquals($cDistribution->getIds(), DistributionLib::getUpcomingByAmap($eStructure)->getIds(), 'toute la saison à venir est désignable');

		$this->backdate($cDistribution->first(), 7);
		DistributionLib::updateStatusCollection(new \Collection([$cDistribution->last()]), Distribution::CANCELED);

		$designable = DistributionLib::getUpcomingByAmap($eStructure)->getIds();

		$this->assertFalse(in_array($cDistribution->first()['id'], $designable, TRUE), 'une date passée n\'est plus désignable');
		$this->assertFalse(in_array($cDistribution->last()['id'], $designable, TRUE), 'une date annulée non plus');
		$this->assertEquals($cDistribution->count() - 2, count($designable), 'et le reste de la saison l\'est toujours');

	}

}
?>
