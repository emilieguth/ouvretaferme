<?php
namespace amap;

/**
 * Au-dessus du calendrier du bureau, le compte des dates sans producteur et « Choisir des
 * producteurs » sur la première (`DistributionUi::getHolderToChoose()`, `getHolderToChooseTodo()`).
 *
 * Le bloc se lit sur les dates que la page prépare (`cDistributionShown`), passées aux deux méthodes
 * par réflexion : que `getDecks()` le pose au-dessus du calendrier ne se prouve pas ici.
 *
 * Ce qui s'y prouve :
 * 1. sur les dates que la page prépare, le bloc compte toutes les dates à venir sans producteur, au-delà des
 *    onglets comme du mois en cours, et ouvre le panneau de la première ;
 * 2. l'enregistrement d'une date par ce panneau la retire du compte, et le bloc passe à la suivante ;
 * 3. sans date à pourvoir, le bloc ne s'affiche pas ;
 * 4. qui gère une structure productrice de l'AMAP, sans en tenir le bureau, n'ouvre pas l'écran qui
 *    le porte.
 *
 * Décor : `DistributionFixtureTest`, l'AMAP semée avec une saison posée dans la transaction de la
 * méthode, et deux structures productrices rattachées.
 *
 * Lancement : dev/test package=amap file=DistributionHolderToChoose
 */
class DistributionHolderToChooseTest extends DistributionFixtureTest {

	public function testCountsEveryDateWithoutProducerAndOpensTheFirst(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();

		if($this->assertDecorPresent($cDistribution->count() > DistributionLib::COMING + 2, 'des dates au-delà des onglets') === FALSE) {
			return;
		}

		$cDistributionToChoose = $this->toChoose();

		$this->assertEquals($cDistribution->getIds(), $cDistributionToChoose->getIds(), 'le bloc ne compte pas toutes les dates à venir sans producteur');

		$eDistributionFirst = $cDistribution->first();

		$this->assertTrue(
			str_contains($this->todo($cDistributionToChoose), 'href="'.DistributionUi::urlUpdateHolders($eDistributionFirst).'"'),
			'le bouton du bloc n\'ouvre pas le panneau de la première date sans producteur'
		);

		[$eProducerFirst] = $this->links();

		$this->assertEquals([\ReloadAction::class, NULL], $this->save($eDistributionFirst, [$eProducerFirst]), 'le bureau n\'enregistre pas les producteurs de la date');

		$cDistributionToChoose = $this->toChoose();
		$eDistributionSecond = $cDistribution->slice(1, 1)->first();

		$this->assertEquals(
			[$cDistribution->count() - 1, $eDistributionSecond['id']],
			[$cDistributionToChoose->count(), $cDistributionToChoose->first()['id']],
			'la date pourvue reste au compte, ou le bloc ne passe pas à la suivante'
		);

	}

	public function testNothingToChooseShowsNoBlock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();
		[$eProducerFirst] = $this->links();

		foreach($cDistribution as $eDistribution) {
			$this->save($eDistribution, [$eProducerFirst]);
		}

		$cDistributionToChoose = $this->toChoose();

		$this->assertEquals([0, ''], [$cDistributionToChoose->count(), $this->todo($cDistributionToChoose)], 'le bloc paraît sans date à pourvoir');

	}

	public function testWithoutBureauSeesNoScreen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->scene();
		$this->links();

		// Il gère une structure qui livre l'AMAP : les dates, et le geste de les pourvoir, sont au bureau.
		$this->connect($this->userProducer);

		$this->assertFalse(
			$this->executePageAction('ferme/'.$this->amap.'/distributions', [], 'GET') instanceof \ViewAction,
			'le producteur ouvre l\'écran des distributions de l\'AMAP'
		);

	}

	/** L'AMAP du décor, son calendrier réglé et une saison, rendue par ses dates à venir. */
	private function scene(): \Collection {

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);
		$this->season($eStructure);

		return DistributionLib::getUpcomingByAmap($eStructure);

	}

	/**
	 * Les deux structures productrices du décor rattachées à l'AMAP.
	 *
	 * @return Producer[]
	 */
	private function links(): array {

		$producers = [];

		foreach([$this->structureFirst, $this->structureSecond] as $structure) {

			$eProducer = new Producer([
				'amap' => $this->getStructure($this->amap),
				'producer' => $this->getStructure($structure),
				'user' => $this->getUser($this->userProducer)
			]);

			ProducerLib::create($eProducer);

			$producers[] = $eProducer;

		}

		return $producers;

	}

	/** Les dates que le bloc compte, sur ce que la page prépare. */
	private function toChoose(): \Collection {

		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.$this->amap.'/distributions', [], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return new \ReflectionMethod(DistributionUi::class, 'getHolderToChoose')->invoke(NULL, $data->cDistributionShown);

	}

	private function todo(\Collection $cDistributionToChoose): string {

		return new \ReflectionMethod(DistributionUi::class, 'getHolderToChooseTodo')->invoke(NULL, $cDistributionToChoose);

	}

	/** Le geste du panneau par l'adresse du produit, sous la forme que postent ses cases. */
	private function save(Distribution $eDistribution, array $producers): array {

		$posted = [];

		foreach($producers as $eProducer) {
			$posted[$eProducer['id']] = $eProducer['id'];
		}

		return $this->executePage('amap/distribution:doUpdateHolders', [
			'id' => $eDistribution['id'],
			'producers' => $posted
		]);

	}

}
?>
