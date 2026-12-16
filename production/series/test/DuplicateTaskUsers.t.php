<?php
namespace series;

/**
 * Les personnes affectées aux interventions d'une série dupliquée vers une autre semaine.
 *
 * La copie reprenait les personnes de l'origine telles quelles : une série de l'an passé dupliquée sur la
 * saison suivante affectait ses interventions aux saisonniers partis depuis, ce que l'affectation refuse
 * (signalé le 08/11/2026, 19 interventions de 2027 dans 6 structures sur la copie de production). Une
 * intervention qui change de semaine ne garde que les personnes dans l'équipe la semaine où elle arrive.
 *
 * Lancement : dev/test package=series file=DuplicateTaskUsers
 */
class DuplicateTaskUsersTest extends SeriesFixtureTest {

	/**
	 * Une série de la saison dont l'intervention, en semaine 20, est affectée à la personne du décor,
	 * dans l'équipe jusqu'à `$to`, puis sa copie sur la saison suivante.
	 */
	private function duplicate(?string $to): Task {

		$eUser = $this->getMember();
		$cPresence = \hr\PresenceLib::getByUser($this->eStructure, $eUser);

		if($cPresence->empty()) {

			\hr\TeammateLib::create(new \hr\Teammate([
				'structure' => $this->eStructure,
				'user' => $eUser
			]));

			// Sans `build()`, qui vérifierait les dates d'un formulaire : le cas veut exactement cette période.
			\hr\PresenceLib::create(new \hr\Presence([
				'structure' => $this->eStructure,
				'user' => $eUser,
				'from' => $this->getSeason().'-01-01',
				'to' => $to,
			]));

		} else {

			// Le décor a déjà mis la personne dans l'équipe : le cas ne fait que dater son départ.
			foreach($cPresence as $ePresence) {
				$ePresence['to'] = $to;
				\hr\PresenceLib::update($ePresence, ['to']);
			}

		}

		$eSeries = $this->createSeries('Série à dupliquer');
		$eCultivation = $this->createCultivation($eSeries);
		$eTask = $this->createTask($eCultivation, week: $this->getSeason().'-W20');

		// Le décor veut la personne affectée sans passer par le formulaire de l'intervention, que le cas n'éprouve pas.
		$eTask['plannedUsers'] = [$eUser['id']];
		Task::model()->select('plannedUsers')->update($eTask);

		$cSeries = Series::model()
			->select(Series::getSelection())
			->whereId($eSeries)
			->getCollection();

		$cSeriesNew = SeriesLib::duplicateCollection(
			$cSeries,
			$this->getSeason() + 1,
			new \Collection([$eTask['action']]),
			1,
			[
				'name' => [$eSeries['id'] => ['Copie']],
				'taskInterval' => [$eSeries['id'] => [0]],
			],
			FALSE
		);

		$this->assertEquals(1, $cSeriesNew->count(), 'la duplication n\'a pas rendu sa copie');

		return Task::model()
			->select('plannedWeek', 'plannedUsers')
			->whereSeries($cSeriesNew->first())
			->get();

	}

	/**
	 * Partie à la fin de la saison, la personne n'est plus affectée à la copie de l'année suivante.
	 */
	public function testUserGoneIsDropped(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eTask = $this->duplicate($this->getSeason().'-12-31');

		$this->assertEquals(toWeek(strtotime($this->getSeason().'-W20 +1 YEAR')), $eTask['plannedWeek'], 'la copie n\'est pas sur la saison suivante');
		$this->assertEquals([], $eTask['plannedUsers'], 'la copie reste affectée à une personne partie de l\'équipe');

	}

	/**
	 * Toujours dans l'équipe, la personne reste affectée à la copie.
	 */
	public function testUserStillPresentIsKept(): void {

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_PLANTATION) === FALSE) {
			return;
		}

		$eTask = $this->duplicate(NULL);

		$this->assertEquals([$this->getMember()['id']], $eTask['plannedUsers'], 'la copie a perdu une personne toujours dans l\'équipe');

	}

}
?>
