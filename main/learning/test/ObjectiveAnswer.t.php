<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Le niveau de départ d'un stagiaire, objectif par objectif (G195, lot 2) : la grille du formulaire
 * d'inscription d'un membre et de la page publique, le rattrapage par la fiche pour un membre et par
 * la page de l'inscription pour une ligne à jeton, jusqu'au début de la date, la formation sans
 * objectifs, la liste des inscrits et l'export, le libellé copié, et l'objectif répondu qui ne se
 * retire pas de la liste par l'écran. Le même refus par l'API est éprouvé dans `Api.t.php`
 * (`testObjectiveListAnswered()`).
 *
 * Le réseau est G3, dont le compte `USER_ADMIN` est conseiller le temps du test, et les personnes sont
 * des comptes fictifs en `example.org`. Tout s'écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=ObjectiveAnswer
 */
class ObjectiveAnswerTest extends LearningDateFixtureTest {

	const LABELS = ['zzTest Régler une bineuse', 'zzTest Choisir un outil', 'zzTest Placer les passages'];

	/**
	 * Le membre donne son niveau dans le formulaire d'inscription : un niveau par objectif choisi,
	 * le libellé copié, un objectif laissé vide sans ligne, un index forgé ignoré et un cran hors de
	 * l'échelle refusé sans rien écrire.
	 */
	public function testMemberEnrollment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $objectives] = $this->seedDate();

		$eUser = $this->createMember();

		$result = $this->enroll($eUser, $eDate, [$objectives[0] => '5']);

		$this->assertEquals(\FailAction::class, $result[0], 'un cran hors de l\'échelle est refusé');
		$this->assertTrue(str_contains((string)$result[1], 'ObjectiveAnswer::rating.check'), 'par l\'échelle ('.$result[1].')');
		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)->empty(), 'et rien ne s\'écrit');

		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, [$objectives[0] => '2', $objectives[2] => '4', 999999999 => '1']), 'l\'inscription passe');

		$eDateEnrollment = DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

		$this->assertEquals([$objectives[0] => 2, $objectives[2] => 4], $this->getLevels($eDateEnrollment), 'deux niveaux, l\'objectif laissé vide et l\'index forgé sans ligne');
		$this->assertEquals(self::LABELS[0], ObjectiveAnswerLib::getBeforeByDateEnrollment($eDateEnrollment)[$objectives[0]]['label'], 'le libellé de l\'objectif est copié');

	}

	/**
	 * Sans compte, la page publique écrit le niveau ; la page de l'inscription par son jeton le
	 * remplace jusqu'au début de la date, refuse un envoi vide, puis ne l'écrit plus. Le jeton sur
	 * l'adresse d'un autre réseau ne mène à rien.
	 */
	public function testPublicAndToken(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $objectives] = $this->seedDate();

		$email = 'zztest.niveau-public@example.org';

		$this->actAs(new \user\User());

		$data = $this->executeView($this->getPath().'/formations/'.$eDate['id'].'/:doCreate', [
			'firstName' => 'Zztest',
			'lastName' => 'Niveau',
			'email' => $email,
			'structureName' => 'zzTest structure',
			'trainee' => DateEnrollment::FARMER,
			'commitment' => ['presence', 'cancel', 'conditions'],
			'rating' => [$objectives[1] => '3'],
		] + self::PERSONAL, 'POST');

		$this->assertTrue($data instanceof \stdClass, 'la page publique accepte l\'inscription : '.(is_string($data) ? $data : 'vue'));

		$eDateEnrollment = $this->getPublicLine($eDate, $email);

		$this->assertEquals([$objectives[1] => 3], $this->getLevels($eDateEnrollment), 'le niveau donné à l\'inscription');

		$path = $this->getPath().'/inscription/'.$eDateEnrollment['token'].'/:doLevel';

		$this->assertEquals([\FailAction::class, 'DateEnrollment::levels.empty'], $this->executePage($path, ['rating' => []]), 'un envoi sans aucun cran est refusé');
		$this->assertEquals(\RedirectAction::class, $this->executePage($path, ['rating' => [$objectives[0] => '1', $objectives[1] => '4']])[0], 'le rattrapage passe');
		$this->assertEquals([$objectives[0] => 1, $objectives[1] => 4], $this->getLevels($eDateEnrollment), 'et remplace le niveau donné');

		$eCommunityOther = \structure\CommunityLib::getByStructure($this->getCommunity(\structure\FixtureLib::G2));

		if($this->assertDecorPresent($eCommunityOther->notEmpty(), 'le réseau G2 du décor, à l\'adresse duquel le jeton ne mène à rien') === FALSE) {
			return;
		}

		$result = $this->executePage('reseau/'.$eCommunityOther['fqn'].'/inscription/'.$eDateEnrollment['token'].'/:doLevel', ['rating' => [$objectives[0] => '2']]);

		$this->assertTrue(in_array($result[0], [\ReloadAction::class, \RedirectAction::class], TRUE) === FALSE, 'sur l\'adresse d\'un autre réseau, le jeton n\'écrit rien ('.$result[0].')');
		$this->assertEquals([$objectives[0] => 1, $objectives[1] => 4], $this->getLevels($eDateEnrollment), 'le niveau reste');

		// Un jeton faux ne désigne aucune ligne
		$result = $this->executePage($this->getPath().'/inscription/'.str_repeat('z', strlen($eDateEnrollment['token'])).'/:doLevel', ['rating' => [$objectives[0] => '2']]);

		$this->assertTrue(in_array($result[0], [\ReloadAction::class, \RedirectAction::class], TRUE) === FALSE, 'un jeton faux n\'écrit rien ('.$result[0].')');
		$this->assertEquals([$objectives[0] => 1, $objectives[1] => 4], $this->getLevels($eDateEnrollment), 'le niveau reste après le jeton faux');

		// Le jeton d'une autre inscription n'atteint que la sienne, même quand l'envoi nomme la première
		$emailOther = 'zztest.niveau-public-autre@example.org';

		$this->executeView($this->getPath().'/formations/'.$eDate['id'].'/:doCreate', [
			'firstName' => 'Zztest',
			'lastName' => 'Autre',
			'email' => $emailOther,
			'structureName' => 'zzTest structure',
			'trainee' => DateEnrollment::FARMER,
			'commitment' => ['presence', 'cancel', 'conditions'],
		] + self::PERSONAL, 'POST');

		$eDateEnrollmentOther = $this->getPublicLine($eDate, $emailOther);

		if($this->assertDecorPresent($eDateEnrollmentOther->notEmpty(), 'une seconde ligne publique sur la date, dont le jeton sert à viser la première') === FALSE) {
			return;
		}

		$this->executePage($this->getPath().'/inscription/'.$eDateEnrollmentOther['token'].'/:doLevel', ['id' => (string)$eDateEnrollment['id'], 'token' => $eDateEnrollment['token'], 'rating' => [$objectives[0] => '2']]);

		$this->assertEquals([$objectives[0] => 1, $objectives[1] => 4], $this->getLevels($eDateEnrollment), 'le jeton d\'une autre inscription n\'écrit rien sur la première');
		$this->assertEquals([$objectives[0] => 2], $this->getLevels($eDateEnrollmentOther), 'il n\'écrit que sur la sienne');

		$this->actAs($this->eUserAdmin);

		$this->moveDate($eDate, 0, '11:00:00');

		$this->actAs(new \user\User());

		$result = $this->executePage($path, ['rating' => [$objectives[0] => '3']]);

		$this->actAs($this->eUserAdmin);

		$this->assertTrue(in_array($result[0], [\ReloadAction::class, \RedirectAction::class], TRUE) === FALSE, 'la date commencée, le rattrapage est refusé ('.$result[0].')');
		$this->assertEquals([$objectives[0] => 1, $objectives[1] => 4], $this->getLevels($eDateEnrollment), 'et rien ne change');

	}

	/**
	 * Une place ajoutée par l'équipe confirme sa venue et donne son niveau dans le même formulaire ;
	 * un niveau laissé vide n'empêche pas la confirmation.
	 */
	public function testCommit(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $objectives] = $this->seedDate();

		$eDateEnrollment = $this->enrollPublicConfirmed($eDate, 'zztest.niveau-venue@example.org');

		// La place ajoutée par l'équipe n'a pas encore pris ses engagements : écrit hors de `build()`,
		// le décor pose l'état que `createByCommunity()` laisse, qu'aucun formulaire de la personne
		// ne construit.
		$eDateEnrollment['committedAt'] = NULL;
		DateEnrollment::model()->select(['committedAt'])->update($eDateEnrollment);

		$this->actAs(new \user\User());

		$result = $this->executePage($this->getPath().'/inscription/'.$eDateEnrollment['token'].'/:doCommit', [
			'commitment' => ['presence', 'cancel', 'conditions'],
			'rating' => [$objectives[2] => '2'],
		]);

		$this->actAs($this->eUserAdmin);

		$this->assertEquals(\RedirectAction::class, $result[0], 'la venue confirmée : '.$result[1]);
		$this->assertTrue($this->getLine($eDateEnrollment['id'])['committedAt'] !== NULL, 'les engagements pris');
		$this->assertEquals([$objectives[2] => 2], $this->getLevels($eDateEnrollment), 'et le niveau avec eux');

	}

	/**
	 * Le membre rattrape son niveau depuis la fiche, par son panneau, jusqu'au début de la date ; un
	 * autre compte ne lit ni n'écrit la grille de cette ligne.
	 */
	public function testMemberCatchUp(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $objectives] = $this->seedDate();

		$eUser = $this->createMember();
		$eDateEnrollment = $this->enrollConfirmed($eDate, $eUser);

		$this->assertEquals([], $this->getLevels($eDateEnrollment), 'inscrit sans niveau');

		$this->actAs($eUser);

		$data = $this->executeView('learning/dateEnrollment:updateLevel', ['id' => (string)$eDateEnrollment['id']]);

		$this->assertTrue($data instanceof \stdClass, 'le panneau s\'ouvre au membre : '.(is_string($data) ? $data : 'vue'));
		$this->assertEquals([\FailAction::class, 'DateEnrollment::levels.empty'], $this->executePage('learning/dateEnrollment:doLevel', ['id' => (string)$eDateEnrollment['id']]), 'un envoi vide est refusé');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doLevel', ['id' => (string)$eDateEnrollment['id'], 'rating' => [$objectives[0] => '3']]), 'le rattrapage passe');

		$this->assertEquals([$objectives[0] => 3], $this->getLevels($eDateEnrollment), 'le niveau rattrapé');

		$eUserOther = $this->createMember();

		$this->actAs($eUserOther);

		$this->assertTrue(is_string($this->executeView('learning/dateEnrollment:updateLevel', ['id' => (string)$eDateEnrollment['id']])), 'un autre compte n\'ouvre pas le panneau');
		$this->assertTrue($this->executePage('learning/dateEnrollment:doLevel', ['id' => (string)$eDateEnrollment['id'], 'rating' => [$objectives[0] => '1']])[0] !== \ReloadAction::class, 'ni n\'écrit');

		$this->actAs($this->eUserAdmin);

		$this->assertTrue($this->executePage('learning/dateEnrollment:doLevel', ['id' => (string)$eDateEnrollment['id'], 'rating' => [$objectives[0] => '1']])[0] !== \ReloadAction::class, 'l\'équipe non plus');
		$this->assertEquals([$objectives[0] => 3], $this->getLevels($eDateEnrollment), 'le niveau reste celui du membre');

		$this->moveDate($eDate, 0, '11:00:00');

		$this->actAs($eUser);

		$result = $this->executePage('learning/dateEnrollment:doLevel', ['id' => (string)$eDateEnrollment['id'], 'rating' => [$objectives[0] => '4']]);

		$this->actAs($this->eUserAdmin);

		$this->assertTrue($result[0] !== \ReloadAction::class, 'la date commencée, le membre ne l\'écrit plus');
		$this->assertEquals([$objectives[0] => 3], $this->getLevels($eDateEnrollment), 'et rien ne change');

	}

	/**
	 * Une formation qui inscrit le jour même prend une place sur une date commencée, jusqu'à sa fin :
	 * le niveau de départ ne se donne plus, un niveau posté ne s'écrit pas.
	 */
	public function testStartedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $objectives] = $this->seedDate();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateExternal', [
			'id' => (string)$eDate['course']['id'],
			'externalOnly' => '0',
			'externalUrl' => '',
			'enrollmentEndDays' => '0',
		]), 'décor : l\'inscription jusqu\'au jour même');

		$this->moveDate($eDate, 0, '11:00:00');

		$eUser = $this->createMember();

		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, [$objectives[0] => '2']), 'la date commencée prend encore la place');
		$this->assertEquals([], $this->getLevels(DateEnrollmentLib::getByDateAndUser($eDate, $eUser)), 'sans le niveau posté');

	}

	/**
	 * L'accusé et le rappel d'une ligne publique mènent à la grille sous un bouton qui la nomme tant
	 * qu'elle attend un niveau ; donné, ou sans objectifs, le bouton reprend son libellé d'avant. Le
	 * libellé se lit dans l'e-mail, document remis à la personne, rendu par `getMails()` sans envoi.
	 */
	public function testMails(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedCatalogCourse();
		$eDate = $this->createDate($eCourse, 10);

		$eDateEnrollment = $this->enrollPublicConfirmed($eDate, 'zztest.niveau-mail@example.org');

		$this->assertEquals(['created' => FALSE, 'reminded' => FALSE], $this->getLevelButtons($eDateEnrollment), 'sans objectifs, pas de bouton de niveau');

		$this->assertEquals([\ReloadAction::class, NULL], $this->postObjectives($eCourse, array_map(fn(string $label) => [NULL, $label], self::LABELS)), 'décor : les objectifs posés');
		$objectives = ObjectiveLib::getByCourse($eCourse)->getIds();

		$this->assertEquals(['created' => TRUE, 'reminded' => TRUE], $this->getLevelButtons($eDateEnrollment), 'la grille en attente, les deux e-mails y mènent');

		$this->actAs(new \user\User());
		$this->assertEquals(\RedirectAction::class, $this->executePage($this->getPath().'/inscription/'.$eDateEnrollment['token'].'/:doLevel', ['rating' => [$objectives[0] => '2']])[0], 'décor : le niveau donné');
		$this->actAs($this->eUserAdmin);

		$this->assertEquals(['created' => FALSE, 'reminded' => FALSE], $this->getLevelButtons($eDateEnrollment), 'le niveau donné, le bouton reprend son libellé');

	}

	/**
	 * Une formation sans objectifs listés n'a pas de grille : un niveau posté ne s'écrit pas, et la
	 * ligne ne l'accepte pas ensuite.
	 */
	public function testWithoutObjectives(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seedCatalogCourse();
		$eDate = $this->createDate($eCourse, 10);

		$eUser = $this->createMember();

		$this->assertEquals([\ReloadAction::class, NULL], $this->enroll($eUser, $eDate, [123 => '2']), 'l\'inscription passe');

		$eDateEnrollment = DateEnrollmentLib::getByDateAndUser($eDate, $eUser);

		$this->assertEquals([], $this->getLevels($eDateEnrollment), 'aucun niveau écrit');

		$eDateEnrollment = $this->getLine($eDateEnrollment['id']);
		DateEnrollmentLib::fillLevels($eDateEnrollment);

		$this->assertFalse($eDateEnrollment->acceptLevel(), 'et la grille reste fermée');

	}

	/**
	 * La liste nomme qui a donné son niveau, et l'export rend le cran de chaque objectif, avec le
	 * libellé auquel la personne a répondu quand l'objectif a été retouché depuis.
	 */
	public function testListAndExport(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $objectives] = $this->seedDate();

		$eUserAnswered = $this->createMember();
		$eUserSilent = $this->createMember();

		$this->enroll($eUserAnswered, $eDate, [$objectives[0] => '1', $objectives[1] => '4']);
		$this->enroll($eUserSilent, $eDate, []);

		$this->postObjectives($eDate['course'], [
			[$objectives[0], 'zzTest Régler une bineuse à doigts'],
			[$objectives[1], self::LABELS[1]],
			[$objectives[2], self::LABELS[2]],
		]);

		$eDateExport = $this->prepareDate($eDate);
		$cDateEnrollment = DateEnrollmentLib::getByDate($eDate);

		DateEnrollmentLib::fillExport($eDateExport, $cDateEnrollment);

		$answered = [];

		foreach($cDateEnrollment as $eDateEnrollment) {
			$answered[$eDateEnrollment['user']['id']] = $eDateEnrollment['cObjectiveAnswerBefore']->notEmpty();
		}

		$this->assertEquals([$eUserAnswered['id'] => TRUE, $eUserSilent['id'] => FALSE], $answered, 'la liste nomme qui a répondu');

		$export = new DateEnrollmentUi()->getExport($eDateExport, $cDateEnrollment);

		$this->assertEquals(['Niveau de départ, zzTest Régler une bineuse à doigts', 'Niveau de départ, '.self::LABELS[1], 'Niveau de départ, '.self::LABELS[2]], array_slice($export[0], -3), 'une colonne par objectif, sous son libellé du jour');

		$cells = [];

		foreach(array_slice($export, 1) as $line) {
			$cells[$line[2]] = array_slice($line, -3);
		}

		$this->assertEquals([
			'Je ne connais pas, en réponse à « '.self::LABELS[0].' »',
			'Je pourrais l\'expliquer à quelqu\'un',
			'',
		], $cells[$eUserAnswered['email']], 'le cran de chaque objectif, et le libellé d\'alors sur l\'objectif retouché');
		$this->assertEquals(['', '', ''], $cells[$eUserSilent['email']], 'des cases vides sans niveau');

	}

	/**
	 * Un objectif répondu se retouche mais ne se retire pas de la liste par l'écran ; un objectif sans
	 * réponse se retire.
	 */
	public function testRemoveAnswered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $objectives] = $this->seedDate();

		$this->enroll($this->createMember(), $eDate, [$objectives[0] => '2']);

		$this->assertEquals([\FailAction::class, 'Course::objectiveList.answered'], $this->postObjectives($eDate['course'], [
			[$objectives[1], self::LABELS[1]],
			[$objectives[2], self::LABELS[2]],
		]), 'l\'objectif répondu ne se retire pas');

		$this->assertEquals($objectives, ObjectiveLib::getByCourse($eDate['course'])->getIds(), 'la liste reste entière');

		$this->assertEquals([\ReloadAction::class, NULL], $this->postObjectives($eDate['course'], [
			[$objectives[0], 'zzTest Régler une bineuse retouchée'],
			[$objectives[1], self::LABELS[1]],
		]), 'il se retouche, et un objectif sans réponse se retire');

		$cObjective = ObjectiveLib::getByCourse($eDate['course']);

		$this->assertEquals([$objectives[0], $objectives[1]], $cObjective->getIds(), 'l\'objectif sans réponse est retiré');
		$this->assertEquals('zzTest Régler une bineuse retouchée', $cObjective[$objectives[0]]['label'], 'l\'objectif répondu est retouché');

		ObjectiveAnswerLib::fillAnswers($cObjective);

		$this->assertEquals([1, 0], $cObjective->getColumn('answers'), 'le panneau compte qui a répondu');

	}

	/**
	 * Une date à dix jours d'une formation du réseau ouverte aux fermes, et ses trois objectifs,
	 * posés par le panneau de la fiche technique.
	 *
	 * @return array{0: Date, 1: int[]}
	 */
	private function seedDate(): array {

		$eCourse = $this->seedCatalogCourse();

		$eDate = $this->createDate($eCourse, 10);

		$result = $this->postObjectives($eCourse, array_map(fn(string $label) => [NULL, $label], self::LABELS));

		$this->assertEquals([\ReloadAction::class, NULL], $result, 'décor : les objectifs posés');

		return [DateLib::getById($eDate['id']), ObjectiveLib::getByCourse($eCourse)->getIds()];

	}

	/**
	 * Une formation du réseau ouverte aux fermes, au catalogue public, où le membre et la page
	 * publique prennent une place.
	 */
	private function seedCatalogCourse(): Course {

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eCourse['catalog'] = Course::ACCEPTED;
		CourseLib::updateCatalog($eCourse);

		return $eCourse;

	}

	/**
	 * La liste comme le panneau de la fiche technique la poste, une ligne par rang : `[id ou NULL, libellé]`.
	 */
	private function postObjectives(Course $eCourse, array $rows): array {

		$input = ['id' => (string)$eCourse['id'], 'objectiveList' => ['posted' => '1']];

		foreach($rows as $index => [$id, $label]) {
			$input['objectiveList']['id'][$index] = ($id === NULL) ? '' : (string)$id;
			$input['objectiveList']['label'][$index] = $label;
		}

		return $this->executePage('learning/course:doUpdateDetails', $input);

	}

	/**
	 * Pour l'accusé et le rappel, le bouton « Indiquer mon niveau de départ » dans le HTML de l'e-mail.
	 */
	private function getLevelButtons(DateEnrollment $eDateEnrollment): array {

		$buttons = [];

		foreach(['created', 'reminded'] as $event) {
			$mails = DateEnrollmentLib::getMails($this->getLine($eDateEnrollment['id']), $event);
			$buttons[$event] = str_contains($mails[0]['content'][2], s("Indiquer mon niveau de départ"));
		}

		return $buttons;

	}

	private function getLevels(DateEnrollment $eDateEnrollment): array {
		return ObjectiveAnswerLib::getBeforeByDateEnrollment($eDateEnrollment)->makeArray(fn(ObjectiveAnswer $e) => $e['rating'], preserveKeys: TRUE);
	}

	private function getPath(): string {
		return 'reseau/'.\structure\CommunityLib::getByStructure($this->eStructureNetwork)['fqn'];
	}

	private function getPublicLine(Date $eDate, string $email): DateEnrollment {

		return DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereEmail($email)
			->get();

	}

	/**
	 * Un compte fictif membre de la ferme rattachée au réseau.
	 */
	private function createMember(): \user\User {

		$eUser = $this->createPerson();
		$this->join($eUser, $this->eStructureFarm);

		return $eUser;

	}

	/**
	 * L'inscription par le panneau du membre, son niveau dans `rating[<objectif>]`.
	 */
	private function enroll(\user\User $eUser, Date $eDate, array $levels): array {

		$this->actAs($eUser);

		$result = $this->executePage('learning/dateEnrollment:doCreate', [
			'date' => (string)$eDate['id'],
			'commitment' => ['presence', 'cancel', 'conditions'],
			'structure' => '',
			'trainee' => DateEnrollment::FARMER,
			'rating' => $levels,
		] + self::PERSONAL);

		$this->actAs($this->eUserAdmin);

		return $result;

	}

}
?>
