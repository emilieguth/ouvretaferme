<?php
namespace series;

/**
 * Le plan de culture, vue Séries, se lit dans trois ordres : par espèce, par date d'implantation, ou par
 * date de début de récolte.
 *
 * `CultivationLib::getForArea()` rend toujours deux niveaux. Par espèce, un groupe par espèce, et dans
 * chacun les cultures par semaine d'implantation (`Cultivation.startWeek`). Par date d'implantation, un
 * groupe par semaine, d'une espèce à l'autre : une semaine de l'année d'avant (comptée moins cent) passe
 * en tête, les cultures sans semaine forment le dernier groupe, deux cultures de la même semaine gardent
 * l'ordre de leur création, et une série à deux cultures donne deux lignes, chacune à sa semaine.
 *
 * Par date de début de récolte, même forme : la semaine est la première récoltée (`harvestWeeks`), sinon
 * la première prévue (`harvestWeeksExpected`), et les cultures sans l'une ni l'autre ferment la liste.
 *
 * Le choix est une préférence du membre (`Member.viewSeriesSort`), écrite par `MemberLib::setView()` sur
 * la seule adhésion du lecteur connecté.
 *
 * Lancement : dev/test package=series file=CultivationSort
 */
class CultivationSortTest extends SeriesFixtureTest {

	public function testStartOrderGroupsByWeekAcrossPlants(): void {

		[$ePlantFirst, $ePlantSecond, $cultivations] = $this->createPlan();

		$ccCultivation = CultivationLib::getForArea($this->eStructure, $this->getSeason(), \structure\Member::START);

		$this->assertEquals(
			[
				[$cultivations['first-before']],
				[$cultivations['second-10']],
				[$cultivations['shared-12']],
				[$cultivations['first-20'], $cultivations['second-20']],
				[$cultivations['first-30']],
				[$cultivations['second-none']],
			],
			$this->readGroups($ccCultivation, $cultivations),
			'les cultures ne sont pas groupées par semaine d\'implantation, l\'année d\'avant en tête et les cultures sans semaine en dernier'
		);

		$weeks = array_keys($ccCultivation->getArrayCopy());

		$this->assertEquals('', end($weeks), 'le dernier groupe n\'est pas celui des cultures sans semaine');

		$this->assertEquals(
			[
				$cultivations['first-before'],
				$cultivations['second-10'],
				$cultivations['shared-12'],
				$cultivations['first-20'],
				$cultivations['second-20'],
				$cultivations['first-30'],
				$cultivations['second-none'],
			],
			$this->readOrder($ccCultivation, $cultivations),
			'les cultures ne se suivent pas par semaine d\'implantation, la culture sans semaine en dernier'
		);

	}

	public function testStartOrderDoesNotReadAWeekAsAPlant(): void {

		// PlantLib::create() numérote l'espèce au-dessus du plancher de la base : le décor veut deux espèces dont
		// l'identifiant vaut une semaine du plan, ce qu'aucun formulaire ne produit, et build() n'a rien à y valider.
		// Leurs noms se rangent à l'inverse de leurs semaines : un rangement par espèce appliqué aux groupes
		// lirait la clé 20 comme l'espèce 20, et ferait passer la semaine 30 devant.
		$ePlantWeek20 = new \plant\Plant(['id' => 20, 'name' => 'Zzz décor tri', 'structure' => $this->eStructure, 'cycle' => \plant\Plant::ANNUAL]);
		$ePlantWeek30 = new \plant\Plant(['id' => 30, 'name' => 'Aaa décor tri', 'structure' => $this->eStructure, 'cycle' => \plant\Plant::ANNUAL]);

		if(\plant\Plant::model()->whereId('IN', [20, 30])->exists()) {
			$this->assertFail('le décor porte déjà une espèce d\'identifiant 20 ou 30, que ce test doit poser lui-même');
			return;
		}

		\plant\Plant::model()->insert($ePlantWeek20);
		\plant\Plant::model()->insert($ePlantWeek30);

		$eCultivationWeek20 = $this->createCultivation($this->createSeries('Tri espèce 20'), $ePlantWeek20);
		$eCultivationWeek30 = $this->createCultivation($this->createSeries('Tri espèce 30'), $ePlantWeek30);

		// build() ne valide rien ici : la semaine d'implantation n'est jamais postée, le produit la calcule.
		Cultivation::model()->update($eCultivationWeek20, ['startWeek' => 20]);
		Cultivation::model()->update($eCultivationWeek30, ['startWeek' => 30]);

		$cultivations = [$eCultivationWeek20['id'], $eCultivationWeek30['id']];

		$this->assertEquals(
			[[$eCultivationWeek20['id']], [$eCultivationWeek30['id']]],
			$this->readGroups(CultivationLib::getForArea($this->eStructure, $this->getSeason(), \structure\Member::START), $cultivations),
			'trié par date d\'implantation, les semaines sont rangées d\'après le nom d\'une espèce'
		);

	}

	public function testHarvestOrderGroupsByFirstHarvestedWeekThenExpected(): void {

		$ePlant = $this->createPlant();
		$season = $this->getSeason();

		$cCultivation = new \Collection([
			'done-10-expected-30' => $this->createCultivation($this->createSeries('Récolte faite'), $ePlant),
			'expected-20' => $this->createCultivation($this->createSeries('Récolte prévue'), $ePlant),
			'none' => $this->createCultivation($this->createSeries('Récolte sans date'), $ePlant),
			'done-empty-expected-15' => $this->createCultivation($this->createSeries('Récolte liste vide'), $ePlant),
			'expected-20-bis' => $this->createCultivation($this->createSeries('Récolte prévue bis'), $ePlant),
			'expected-before' => $this->createCultivation($this->createSeries('Récolte année d\'avant'), $ePlant),
		]);

		$harvests = [
			'done-10-expected-30' => [[$season.'-W10', $season.'-W11'], [$season.'-W30']],
			'expected-20' => [NULL, [$season.'-W20', $season.'-W21']],
			'none' => [NULL, NULL],
			'done-empty-expected-15' => [[], [$season.'-W15']],
			'expected-20-bis' => [NULL, [$season.'-W20']],
			'expected-before' => [NULL, [($season - 1).'-W50']],
		];

		foreach($harvests as $key => [$harvestWeeks, $harvestWeeksExpected]) {
			// build() ne valide rien ici : les semaines récoltées viennent des interventions de récolte, jamais d'un formulaire de la culture, et le décor veut aussi la liste vide qu'aucun geste ne laisse.
			Cultivation::model()->update($cCultivation[$key], ['harvestWeeks' => $harvestWeeks, 'harvestWeeksExpected' => $harvestWeeksExpected]);
		}

		$cultivations = [];

		foreach($cCultivation as $key => $eCultivation) {
			$cultivations[$key] = $eCultivation['id'];
		}

		$ccCultivation = CultivationLib::getForArea($this->eStructure, $season, \structure\Member::HARVEST);

		$this->assertEquals(
			[
				[$cultivations['expected-before']],
				[$cultivations['done-10-expected-30']],
				[$cultivations['done-empty-expected-15']],
				[$cultivations['expected-20'], $cultivations['expected-20-bis']],
				[$cultivations['none']],
			],
			$this->readGroups($ccCultivation, $cultivations),
			'les cultures ne sont pas groupées par semaine de début de récolte, la réalisée avant la prévue, une liste réalisée vide retombant sur la prévue, les cultures sans récolte en dernier'
		);

		$weeks = array_keys($ccCultivation->getArrayCopy());

		$this->assertEquals('', end($weeks), 'le dernier groupe n\'est pas celui des cultures sans date de récolte');
		$this->assertTrue($ccCultivation->offsetExists($season.'-W10'), 'la clé d\'un groupe n\'est pas sa semaine de début de récolte');

	}

	public function testPlantOrderKeepsOneGroupByPlant(): void {

		[$ePlantFirst, $ePlantSecond, $cultivations] = $this->createPlan();

		// Sans troisième argument : c'est l'appel de l'impression et des autres lecteurs, qui doit rester l'ordre par espèce.
		$ccCultivation = CultivationLib::getForArea($this->eStructure, $this->getSeason());

		if($this->assertTrue($ccCultivation->offsetExists($ePlantFirst['id']) and $ccCultivation->offsetExists($ePlantSecond['id']), 'trié par espèce, le plan n\'a pas un groupe par espèce du décor') === FALSE) {
			return;
		}

		$this->assertEquals(
			[$cultivations['first-before'], $cultivations['first-20'], $cultivations['first-30']],
			$this->readOrder(new \Collection([$ccCultivation[$ePlantFirst['id']]]), $cultivations),
			'la première espèce ne porte pas ses trois cultures par semaine d\'implantation'
		);

		$this->assertEquals(
			[$cultivations['second-none'], $cultivations['second-10'], $cultivations['shared-12'], $cultivations['second-20']],
			$this->readOrder(new \Collection([$ccCultivation[$ePlantSecond['id']]]), $cultivations),
			'la seconde espèce ne porte pas ses quatre cultures dans l\'ordre d\'avant le lot, la culture sans semaine en tête'
		);

	}

	public function testChoiceIsStoredOnTheReaderMemberOnly(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eMember = $this->eStructure->getMember();

		$eMemberOther = \structure\Member::model()
			->select(['id', 'viewSeriesSort'])
			->whereStructure($this->eStructure)
			->whereId('!=', $eMember['id'])
			->get();

		if($this->assertDecorPresent($eMember->notEmpty() and $eMemberOther->notEmpty(), 'la structure '.static::STRUCTURE.' a deux membres, dont celui qui est en ligne') === FALSE) {
			return;
		}

		$this->assertEquals(\structure\Member::START, \structure\MemberLib::setView('viewSeriesSort', $this->eStructure, \structure\Member::START), 'le choix n\'est pas rendu au lecteur');
		$this->assertEquals(\structure\Member::START, $this->readStored($eMember), 'le choix du lecteur n\'est pas écrit sur son adhésion');
		$this->assertEquals($eMemberOther['viewSeriesSort'], $this->readStored($eMemberOther), 'le choix du lecteur a changé celui d\'un autre membre');

		$this->assertEquals(\structure\Member::START, \structure\MemberLib::setView('viewSeriesSort', $this->eStructure, 'name'), 'un ordre inconnu n\'est pas refusé');
		$this->assertEquals(\structure\Member::START, $this->readStored($eMember), 'un ordre inconnu a été écrit');

		$this->assertEquals(\structure\Member::PLANT, \structure\Member::filter('name', 'viewSeriesSort', \structure\Member::PLANT), 'un ordre inconnu dans l\'adresse ne retombe pas sur l\'ordre par espèce');

		// Le membre en ligne est mémoïsé pour le processus, et porte le choix que la transaction va défaire.
		\structure\MemberLib::clearCache();

	}

	/**
	 * Deux espèces dont les semaines s'entrecroisent, une culture sans semaine, une culture implantée
	 * l'année d'avant, deux cultures de la même semaine, et une série partagée par les deux espèces, à
	 * deux semaines différentes.
	 *
	 * @return array{0: \plant\Plant, 1: \plant\Plant, 2: array<string, int>}
	 */
	private function createPlan(): array {

		$ePlantFirst = $this->createPlant();
		$ePlantSecond = $this->createPlant();

		$eSeriesShared = $this->createSeries('Tri partagé');

		// Toutes les cultures d'abord, les semaines ensuite : ajouter une culture à une série recalcule la semaine de celles qu'elle porte déjà.
		$cCultivation = new \Collection([
			'first-30' => $this->createCultivation($eSeriesShared, $ePlantFirst),
			'second-10' => $this->createCultivation($this->createSeries('Tri 10'), $ePlantSecond),
			'first-20' => $this->createCultivation($this->createSeries('Tri 20'), $ePlantFirst),
			'second-none' => $this->createCultivation($this->createSeries('Tri sans semaine'), $ePlantSecond),
			'shared-12' => $this->createCultivation($eSeriesShared, $ePlantSecond),
			'second-20' => $this->createCultivation($this->createSeries('Tri 20 bis'), $ePlantSecond),
			'first-before' => $this->createCultivation($this->createSeries('Tri année d\'avant'), $ePlantFirst),
		]);

		$weeks = ['first-30' => 30, 'second-10' => 10, 'first-20' => 20, 'shared-12' => 12, 'second-20' => 20, 'first-before' => -52];

		foreach($weeks as $key => $week) {
			// build() ne valide rien ici : la semaine d'implantation n'est jamais postée, le produit la calcule depuis les semis et les plantations, et le décor la pose sans ces interventions.
			Cultivation::model()->update($cCultivation[$key], ['startWeek' => $week]);
		}

		$cultivations = [];

		foreach($cCultivation as $key => $eCultivation) {
			$cultivations[$key] = $eCultivation['id'];
		}

		return [$ePlantFirst, $ePlantSecond, $cultivations];

	}

	/** Les cultures du décor dans l'ordre où le plan les rend : la structure hôte peut en porter d'autres sur la saison. */
	private function readOrder(\Collection $ccCultivation, array $cultivations): array {

		$order = [];

		foreach($ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivation) {
				if(in_array($eCultivation['id'], $cultivations, TRUE)) {
					$order[] = $eCultivation['id'];
				}
			}
		}

		return $order;

	}

	/** Les mêmes, groupe par groupe, sans les groupes où le décor n'a rien. */
	private function readGroups(\Collection $ccCultivation, array $cultivations): array {

		$groups = [];

		foreach($ccCultivation as $cCultivation) {

			$group = $this->readOrder(new \Collection([$cCultivation]), $cultivations);

			if($group !== []) {
				$groups[] = $group;
			}

		}

		return $groups;

	}

	private function readStored(\structure\Member $eMember): string {

		return \structure\Member::model()
			->select('viewSeriesSort')
			->whereId($eMember['id'])
			->get()['viewSeriesSort'];

	}

}
?>
