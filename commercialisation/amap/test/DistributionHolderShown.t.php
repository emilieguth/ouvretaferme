<?php
namespace amap;

/**
 * Qui livre chaque date, sur les deux écrans qui le disent au bureau : l'accueil de l'AMAP, une date
 * par diapositive avec tous ses producteurs (amap-oeil-neuf, retours du 29/10, direction A), et
 * l'écran des distributions, qui les nomme sur la fiche de la distribution du moment.
 *
 * Ce qui s'y prouve :
 *
 * 1. l'accueil reçoit chaque date montrée avec tous ses producteurs, dans l'ordre de l'écran des
 *    distributions (par nom), en scalaires, et une date que personne ne tient n'en reçoit aucun ;
 * 2. une fin de saison montre les dates qui lui restent, sans en chercher quatre ;
 * 3. l'écran des distributions porte tous les producteurs de la date du moment sur sa fiche, puis
 *    les deux dates qui la suivent, quelles qu'elles soient, chacune avec ses porteurs et ce que ses
 *    producteurs n'y livrent pas ; en sélection, rien n'est déplié, aucune date ne suit la fiche et
 *    toutes les dates à venir reviennent en liste.
 *
 * Décor : `DutyFixtureTest`, dans la transaction de chaque méthode.
 *
 * Lancement : dev/test package=amap file=DistributionHolderShown
 */
class DistributionHolderShownTest extends DutyFixtureTest {

	public function testDashboardNamesEveryHolderOfEachDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->solePoint($eStructure);

		$cDistribution = $this->seasonNear($eStructure, [7, 14, 21, 28]);
		[$eDistribution1, $eDistribution2, $eDistribution3, $eDistribution4] = $this->ranked($cDistribution);

		// Le GAEC est rattaché avant le Fournil : l'ordre reçu est celui des noms, pas des rattachements.
		$eProducerSome = $this->link($this->structureSecond);
		$eProducerAll = $this->link($this->structureFirst);

		$this->hold($eProducerAll, $cDistribution, $eDistribution1, $eDistribution2, $eDistribution4);
		$this->hold($eProducerSome, $cDistribution, $eDistribution1, $eDistribution2);

		$values = DashboardLib::load('amap-distributions', $eStructure);

		$this->assertEquals(
			array_map(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'], [$eDistribution1, $eDistribution2, $eDistribution3, $eDistribution4]),
			array_column($values['distributions'], 'date'),
			'l\'accueil ne montre pas les quatre prochaines dates dans l\'ordre'
		);
		$this->assertEquals(
			[
				[self::NAME_STRUCTURE_FIRST, self::NAME_STRUCTURE_SECOND],
				[self::NAME_STRUCTURE_FIRST, self::NAME_STRUCTURE_SECOND],
				[],
				[self::NAME_STRUCTURE_FIRST]
			],
			array_map(fn(array $distribution) => array_column($distribution['producers'], 'name'), $values['distributions']),
			'une date ne nomme pas tous ses producteurs, par nom, ou une date que personne ne tient en nomme un'
		);
		$this->assertEquals(['id', 'name', 'logo', 'defaultLogo'], array_keys($values['distributions'][0]['producers'][0]), 'un producteur n\'arrive pas en scalaires');

	}

	public function testTheScreenShowsTheTwoDatesAfterTheRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->solePoint($eStructure);

		$cDistribution = $this->season($eStructure, 48);
		$distributions = $this->ranked($cDistribution);
		array_pop($distributions);

		$eProducer = $this->link($this->structureFirst);

		$this->hold($eProducer, $cDistribution, ...$distributions);

		$values = DashboardLib::load('amap-distributions', $eStructure);

		$this->assertEquals([self::NAME_STRUCTURE_FIRST], array_column($values['distributions'][0]['producers'], 'name'), 'l\'accueil ne nomme pas le producteur de la prochaine date');

		$data = $this->screenData($eStructure);

		$this->assertEquals(48, $cDistribution->count(), 'la saison a ses 48 dates');
		$this->assertEquals([$distributions[1]['id'], $distributions[2]['id']], $data->cDistributionComing->getIds(), 'l\'écran ne montre pas sous la fiche les deux dates qui la suivent');

	}

	/** La forme vue chez une structure : une saison que personne ne tient, porteur à aucune date. */
	public function testAnUnheldSeasonSaysItOncePerDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->season($eStructure);

		$data = $this->screenData($eStructure);

		$this->assertEquals($cDistribution->count(), $data->cDistributionUpcoming->count(), 'l\'écran ne reçoit pas toutes les dates de la saison');
		$this->assertTrue($data->eDistributionUnfolded['cDistributionHolder']->empty(), 'la fiche reçoit un porteur');
		$this->assertEquals(array_slice($data->cDistributionFollowing->getIds(), 0, DistributionLib::COMING), $data->cDistributionComing->getIds(), 'les dates sous la fiche ne sont pas les premières qui la suivent');
		$this->assertTrue($data->cDistributionComing->contains(fn(Distribution $eDistribution) => $eDistribution['cDistributionHolder']->notEmpty()) === FALSE, 'une date que personne ne tient reçoit un porteur sous la fiche');

		$values = DashboardLib::load('amap-distributions', $eStructure);

		$this->assertEquals(array_fill(0, count($values['distributions']), []), array_column($values['distributions'], 'producers'), 'l\'accueil reçoit un porteur sur une date que personne ne tient');

	}

	public function testDashboardOnAShortSeason(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->solePoint($eStructure);

		$cDistribution = $this->season($eStructure, 2);
		[$eDistribution1, $eDistribution2] = $this->ranked($cDistribution);

		$this->hold($this->link($this->structureFirst), $cDistribution, $eDistribution1, $eDistribution2);

		$values = DashboardLib::load('amap-distributions', $eStructure);

		$this->assertEquals([2, 2], [$cDistribution->count(), count($values['distributions'])], 'une fin de saison montre les dates qui lui restent, sans en chercher quatre');

	}

	/**
	 * L'écran des distributions nomme tous les producteurs de la date du moment sur sa fiche, puis
	 * montre les deux dates qui la suivent, tenues comme d'habitude ou non : celle qu'un producteur ne
	 * livre pas y porte sa livraison annulée, que sa ligne dit.
	 */
	public function testScreenNamesHoldersOnTheRecordAndShowsTheGap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->season($eStructure);
		$distributions = $this->ranked($cDistribution);

		$eProducerAll = $this->link($this->structureFirst);
		$eProducerSome = $this->link($this->structureSecond);

		$this->hold($eProducerAll, $cDistribution, ...$distributions);
		$this->hold($eProducerSome, $cDistribution, $distributions[0], $distributions[2]);

		$data = $this->screenData($eStructure);

		$holdersExpected = [$eProducerAll['id'], $eProducerSome['id']];
		sort($holdersExpected);

		$this->assertEquals($distributions[0]['id'], $data->eDistributionUnfolded['id'], 'la fiche n\'est pas la première date');
		$this->assertEquals($holdersExpected, $this->holders($data->eDistributionUnfolded), 'la fiche ne porte pas tous les producteurs de la date');
		$this->assertEquals([$distributions[1]['id'], $distributions[2]['id']], $data->cDistributionComing->getIds(), 'une date tenue comme d\'habitude, ou avec un producteur en plus, manque sous la fiche');
		$this->assertTrue($data->cDistributionComing[$distributions[1]['id']]['cDistributionHolderOff']->empty(), 'témoin : la date suivante a une livraison annulée avant le geste');

		// Une livraison que le producteur a annulée. Écrite sans `cancelDelivery()` (dispense des tests,
		// CLAUDE.md) : seul son état compte ici, le geste est éprouvé par `DistributionHolderCancelTest`.
		$eDistributionHolder = DistributionHolder::model()
			->select('id')
			->whereProducer($eProducerAll)
			->whereDistribution($distributions[1])
			->get();
		$eDistributionHolder['status'] = DistributionHolder::CANCELED;
		DistributionHolderLib::update($eDistributionHolder, ['status']);

		$cDistributionComing = $this->screenData($eStructure)->cDistributionComing;

		$this->assertEquals([$distributions[1]['id'], $distributions[2]['id']], $cDistributionComing->getIds(), 'la date qu\'un producteur ne livre pas quitte les dates sous la fiche');
		$this->assertEquals([$eDistributionHolder['id']], $cDistributionComing[$distributions[1]['id']]['cDistributionHolderOff']->getIds(), 'la date sous la fiche ne porte pas la livraison que le producteur a annulée');

		$dataSelect = $this->screenData($eStructure, TRUE);

		$this->assertTrue($dataSelect->eDistributionUnfolded->empty(), 'en sélection, une distribution est dépliée');
		$this->assertTrue($dataSelect->cDistributionComing->empty(), 'en sélection, des dates suivent une fiche qui n\'est pas là');
		$this->assertEquals($dataSelect->cDistributionUpcoming->getIds(), $dataSelect->cDistributionFollowing->getIds(), 'en sélection, une date à venir manque à la liste');

	}

	/** @return array<int> Les producteurs qui livrent la date, triés. */
	private function holders(Distribution $eDistribution): array {

		$producers = [];

		foreach($eDistribution['cDistributionHolder'] as $eDistributionHolder) {
			$producers[] = $eDistributionHolder['producer']['id'];
		}

		sort($producers);

		return $producers;

	}

	/** Ce que la page de l'écran des distributions prépare, en sélection ou non. */
	private function screenData(\structure\Structure $eStructure, bool $select = FALSE): \stdClass {

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/distributions', $select ? ['select' => 1] : [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function hold(Producer $eProducer, \Collection $cDistributionDesignable, Distribution ...$distributionsHeld): void {

		$cDistribution = new \Collection();

		foreach($distributionsHeld as $eDistribution) {
			$cDistribution[$eDistribution['id']] = $eDistribution;
		}

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistributionDesignable, $cDistribution);

	}

	/** Un producteur rattaché à l'AMAP du semis, comme le fait `DistributionHolderTest`. */
	private function link(int $structure): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		ProducerLib::create($eProducer);

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

}
?>
