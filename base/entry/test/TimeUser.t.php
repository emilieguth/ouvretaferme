<?php
namespace entry;

/**
 * Le temps d'une autre personne (HN-B117) : sur un temps ou une coche, qui gère la structure choisit en puce
 * « Par » la personne dont le temps s'écrit, parmi l'équipe du temps de la semaine. L'écriture pose le temps
 * de cette personne, le bouton la nomme, et l'annulation, réservée à qui a saisi, retire ce temps-là.
 *
 * Aucun refus éprouvé ici ne passe par un `rollBack()`, que la transaction du test emporterait
 * (`EntryAtomicity.t.php`).
 */
class TimeUserTest extends EntryFixtureTest {

	/**
	 * La personne du décor qui a le planning sans gérer la structure, présente depuis le début de la saison :
	 * l'équipe du temps ne propose que les personnes présentes dans la semaine (`TimeTeamLib::getUsersForWeek()`).
	 */
	private function getColleague(): \user\User {

		return $this->once('colleague', function() {

			$eUser = \user\User::model()
				->select(\user\User::getSelection())
				->whereEmail('decor.f1.planning@example.org')
				->get();

			if($eUser->empty()) {
				return $eUser;
			}

			// Sans `build()` : la personne du décor est déjà rattachée à la structure, seul contrôle de l'étape `member`
			// d'une équipe et d'une présence, et le décor veut une présence ouverte quelle que soit la semaine du test.
			if(\hr\TeammateLib::isTeammate($this->eStructure, $eUser) === FALSE) {
				\hr\TeammateLib::create(new \hr\Teammate([
					'structure' => $this->eStructure,
					'user' => $eUser,
				]));
			}

			\hr\PresenceLib::create(new \hr\Presence([
				'structure' => $this->eStructure,
				'user' => $eUser,
				'from' => $this->getSeason().'-01-01',
				'to' => NULL,
			]));

			return $eUser;

		});

	}

	private function requireColleague(): bool {

		return (
			$this->requireAction(ACTION_FERTILISATION) and
			$this->assertDecorPresent($this->getColleague()->notEmpty(), 'decor.f1.planning@example.org, dans la structure '.static::STRUCTURE) and
			$this->assertDecorPresent($this->eStructure->canManage() and $this->eStructure->hasTime(), 'la structure '.static::STRUCTURE.' suit le temps, et la personne connectée la gère')
		);

	}

	private function createTaskFertilisation(\series\Cultivation $eCultivation): \series\Task {
		return $this->createTask($eCultivation, ACTION_FERTILISATION, \series\Task::TODO, \Clock::week(), \Clock::date());
	}

	private function getTimeText(string $rest = ''): string {
		return $this->getAction(ACTION_FERTILISATION)['name'].' '.$this->getPlant()['name'].' '.$rest;
	}

	/**
	 * `$callback` sous `$eUser` connectée avec le rôle de salarié, qui a le planning entier sans gérer la structure.
	 */
	private function withRoleEmployee(\user\User $eUser, \Closure $callback): void {

		$eRole = \structure\Role::model()
			->select('id')
			->whereStructure($this->eStructure)
			->whereAdmin(FALSE)
			->wherePlanning(\structure\Role::FULL)
			->whereFqn(NULL)
			->get();

		$eMember = \structure\Member::model()
			->select(['id', 'role'])
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->get();

		if(
			$this->assertDecorPresent($eRole->notEmpty(), 'un rôle de salarié sur la structure '.static::STRUCTURE) === FALSE or
			$this->assertDecorPresent($eMember->notEmpty(), 'l\'adhésion de '.$eUser['email'].' à la structure '.static::STRUCTURE) === FALSE
		) {
			return;
		}

		$eUserBefore = \user\ConnectionLib::getOnline();
		$eRoleBefore = $eMember['role'];

		$eMember['role'] = $eRole;
		\structure\MemberLib::update($eMember, ['role']);

		$this->connect($eUser);

		try {
			$callback();
		} finally {

			$eMember['role'] = $eRoleBefore;
			\structure\MemberLib::update($eMember, ['role']);

			$this->connect($eUserBefore);

		}

	}

	/** La personne en ligne, comme la pose une connexion : le membre en cache est celui de la précédente. */
	private function connect(\user\User $eUser): void {

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

	}

	private function getTimeOf(\series\Task $eTask, \user\User $eUser): float {
		return \series\TimesheetLib::getTimeByDate($eTask, $eUser, \Clock::date());
	}

	/**
	 * L'équipe du temps coûte des requêtes à chaque lecture d'un temps : elle ne se lit pas pour qui ne peut écrire
	 * que son propre temps (`TimeIntentionLib::getTeam()`), la même lecture lui coûte moins qu'à qui gère.
	 */
	public function testTeamCost(): void {

		if($this->requireColleague() === FALSE) {
			return;
		}

		$eUserColleague = $this->getColleague();

		$this->createTaskFertilisation($this->createCultivationInPhase(TRUE));

		$text = 'temps '.$this->getTimeText('1 h');

		$this->read($text);

		$queriesManage = $this->countQueries(fn() => $this->read($text));
		$queriesEmployee = NULL;

		$this->withRoleEmployee($eUserColleague, function() use($text, &$queriesEmployee) {
			$this->read($text);
			$queriesEmployee = $this->countQueries(fn() => $this->read($text));
		});

		$this->assertTrue($queriesEmployee < $queriesManage, 'la lecture d\'un salarié ('.$queriesEmployee.' requêtes) ne lit pas l\'équipe, que lit celle de qui gère ('.$queriesManage.')');

	}

	/**
	 * Les puces se proposent dès l'intervention retenue, avant la durée comme après elle : qui saisit en tête sous
	 * « Vous », sans id, puis l'équipe. Sans choix, le temps est celui de qui saisit ; la puce choisie est retenue.
	 */
	public function testChips(): void {

		if($this->requireColleague() === FALSE) {
			return;
		}

		$eUserColleague = $this->getColleague();
		$eUserOnline = \user\ConnectionLib::getOnline();

		$this->createTaskFertilisation($this->createCultivationInPhase(TRUE));

		foreach(['avant la durée' => 'temps '.$this->getTimeText(), 'après la durée' => 'temps '.$this->getTimeText('1 h')] as $case => $text) {

			$reading = $this->read($text);

			$this->assertEquals([$eUserOnline['id'], $eUserColleague['id']], $reading['cUser']->getIds(), $case.' : l\'équipe en puces, qui saisit en tête');
			$this->assertEquals($eUserOnline['id'], $reading['eUser']['id'], $case.' : sans choix, le temps de qui saisit');

			$results = array_values(array_filter(TimeIntentionUi::getResults($this->eStructure, $reading, new \Collection(), new \Collection()), fn(array $result) => str_starts_with($result['value'], 'user:')));

			$this->assertEquals(['user:', 'user:'.$eUserColleague['id']], array_column($results, 'value'), $case.' : « Vous » ne porte pas d\'id');
			$this->assertEquals([TRUE, FALSE], array_column($results, 'selected'), $case.' : qui saisit est retenu');

			$readingChosen = $this->read($text, ['user' => $eUserColleague['id']]);

			$this->assertEquals($eUserColleague['id'], $readingChosen['eUser']['id'], $case.' : la puce choisie est retenue');

		}

	}

	/**
	 * Le temps choisi s'écrit à la personne, pas à qui saisit, et le bouton comme la pastille la nomment. Seule
	 * qui a saisi peut annuler, et l'annulation retire le temps de la personne.
	 */
	public function testWrite(): void {

		if($this->requireColleague() === FALSE) {
			return;
		}

		$eUserColleague = $this->getColleague();
		$eUserOnline = \user\ConnectionLib::getOnline();

		$eTask = $this->createTaskFertilisation($this->createCultivationInPhase(TRUE));

		$reading = $this->read('temps '.$this->getTimeText('1 h 30'), ['user' => $eUserColleague['id']]);

		$this->assertEquals(EntryLib::WRITE, $reading['outcome']);
		$this->assertEquals($eUserColleague['firstName'], TimeIntentionUi::getWorker($reading['eUser']), 'le bouton nomme la personne');
		$this->assertEquals(NULL, TimeIntentionUi::getWorker($this->read('temps '.$this->getTimeText('1 h 30'))['eUser']), 'et personne sans choix');
		$this->assertEquals($eUserColleague['firstName'], TimeIntentionUi::getWriteToast($reading)['options']['user'], 'la pastille nomme la personne');
		$this->assertEquals(['value' => $eUserColleague['id'], 'label' => $eUserColleague['firstName'].' '.$eUserColleague['lastName']], TimeIntentionUi::getUserToken($reading['eUser']), 'la personne reste en jeton pour la saisie suivante');

		EntryLib::write($this->eStructure, $reading);

		$this->assertEquals(1.5, $this->getTimeOf($eTask, $eUserColleague), 'le temps est celui de la personne choisie');
		$this->assertEquals(0.0, $this->getTimeOf($eTask, $eUserOnline), 'rien n\'est écrit à qui saisit');

		try {
			$this->connect($eUserColleague);
			$this->assertTrue(TimeIntentionLib::getCancellable($this->eStructure, $reading['undo']['ticket'])->empty(), 'la personne choisie n\'annule pas ce qu\'une autre a saisi');
		} finally {
			$this->connect($eUserOnline);
		}

		$cancellation = $this->cancelUndo($reading['undo']);

		$this->assertEquals($eUserColleague['id'], $cancellation['eUser']['id'], 'l\'annulation vise le temps de la personne');
		$this->assertEquals(0.0, $this->getTimeOf($eTask, $eUserColleague), 'le temps de la personne est retiré');

	}

	/**
	 * Une personne postée hors de l'équipe, ou par qui ne gère pas la structure, ne se retient pas : le temps reste
	 * celui de qui saisit, que `buildTime()` accepte.
	 */
	public function testRefused(): void {

		if($this->requireColleague() === FALSE) {
			return;
		}

		$eUserColleague = $this->getColleague();
		$eUserOnline = \user\ConnectionLib::getOnline();

		$eTask = $this->createTaskFertilisation($this->createCultivationInPhase(TRUE));

		$text = 'temps '.$this->getTimeText('1 h');

		$this->assertEquals($eUserOnline['id'], $this->read($text, ['user' => $eUserColleague['id'] + 1000000])['eUser']['id'], 'hors de l\'équipe, le temps de qui saisit');

		// Une heure de qui saisit sur l'intervention le place dans l'équipe du collègue, que seul le droit d'écrire
		// le temps d'un autre lui retire (`TimeTeamLib::getUsersForWeek()`).
		$readingOnline = $this->read($text);
		EntryLib::write($this->eStructure, $readingOnline);

		$this->withRoleEmployee($eUserColleague, function() use($eUserColleague, $eUserOnline, $text) {

			$reading = $this->read($text, ['user' => $eUserOnline['id']]);

			$this->assertEquals(EntryLib::WRITE, $reading['outcome'], 'un salarié saisit son temps');
			$this->assertTrue($reading['cUser']->empty(), 'qui ne gère pas la structure n\'a pas de puces');
			$this->assertEquals($eUserColleague['id'], $reading['eUser']['id'], 'et n\'écrit que son temps');
			$this->assertEquals(NULL, TimeIntentionUi::getUserToken($reading['eUser']), 'son temps n\'a pas de jeton');

		});

		$this->assertEquals(1.0, $this->getTimeOf($eTask, $eUserOnline), 'le temps de qui saisit d\'habitude est intact');

	}

	/**
	 * La coche propose les puces sous son temps, écrit le temps dit à la personne choisie, et l'annulation le
	 * retire. Sans durée, elle ne nomme personne : elle n'écrit rien à personne.
	 */
	public function testDone(): void {

		if($this->requireColleague() === FALSE) {
			return;
		}

		$eUserColleague = $this->getColleague();
		$eUserOnline = \user\ConnectionLib::getOnline();

		$eTask = $this->createTaskFertilisation($this->createCultivationInPhase(TRUE));

		$readingAlone = $this->read('fait '.$this->getTimeText(), ['user' => $eUserColleague['id']]);

		$this->assertEquals([$eUserOnline['id'], $eUserColleague['id']], $readingAlone['cUser']->getIds(), 'les puces sous les durées à ajouter');
		$this->assertEquals(NULL, DoneIntentionUi::getWriteToast($readingAlone)['options']['user'], 'sans durée, la coche ne nomme personne');

		$reading = $this->read('fait '.$this->getTimeText('2 h'), ['user' => $eUserColleague['id']]);

		$this->assertEquals(EntryLib::WRITE, $reading['outcome']);
		$this->assertEquals($eUserColleague['firstName'], DoneIntentionUi::getWriteToast($reading)['options']['user'], 'avec une durée, elle nomme la personne');

		EntryLib::write($this->eStructure, $reading);

		$this->assertEquals(2.0, $this->getTimeOf($eTask, $eUserColleague), 'le temps de la coche est celui de la personne choisie');
		$this->assertEquals(0.0, $this->getTimeOf($eTask, $eUserOnline), 'rien n\'est écrit à qui saisit');

		$cancellation = $this->cancelUndo($reading['undo']);

		$this->assertEquals($eUserColleague['id'], $cancellation['eUser']['id'], 'l\'annulation vise le temps de la personne');
		$this->assertEquals(0.0, $this->getTimeOf($eTask, $eUserColleague), 'le temps de la personne est retiré');

	}

	/**
	 * Une intention qui n'écrit que le temps de qui saisit le dit au champ, qui retire le jeton « Par » ; le temps
	 * avant son intervention ne le sait pas encore, et le jeton attend.
	 */
	public function testOtherIntention(): void {

		if($this->requireColleague() === FALSE) {
			return;
		}

		$eUserColleague = $this->getColleague();

		$this->createCultivationInPhase(TRUE);

		$this->assertEquals(\user\ConnectionLib::getOnline()['id'], EntryUi::getEntry($this->read($this->getText('2 kg'), ['user' => $eUserColleague['id']]))['user'], 'une récolte écrit le temps de qui saisit');
		$this->assertEquals(NULL, EntryUi::getEntry($this->read('temps ', ['user' => $eUserColleague['id']]))['user'], 'un temps sans intervention ne le sait pas encore');
		$this->assertEquals(NULL, EntryUi::getEntry($this->read('', ['user' => $eUserColleague['id']]))['user'], 'un champ sans verbe non plus');

	}

}
?>
