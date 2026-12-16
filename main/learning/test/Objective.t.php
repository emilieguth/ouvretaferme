<?php
namespace learning;

require_once __DIR__.'/LearningFixture.t.php';

/**
 * Les objectifs listés d'une formation (G195, lot 1). La liste devient la seule source des objectifs
 * dès sa première pose (`Course::objectivesListedAt`) : la fiche, `hasObjectives()` et les cartes du
 * catalogue la lisent, même vide, et le texte d'avant reste en base sans être ni lu ni écrit. Tant
 * qu'elle n'est pas posée, le texte se lit comme avant, et le panneau propose la liste d'après lui.
 *
 * L'attestation de présence est éprouvée dans `PresenceAttestation.t.php` (`testObjectivesListed()`),
 * l'API dans `Api.t.php` (`testObjectiveList()`).
 *
 * Lancement : dev/test package=learning file=Objective
 */
class ObjectiveTest extends LearningFixtureTest {

	const COMMUNITY_OTHER = \structure\FixtureLib::G3;

	/**
	 * Une puce par objectif ; à défaut, une ligne, un paragraphe comme un retour à la ligne. Les blancs
	 * se resserrent, et rien ne se perd : un libellé trop long et les objectifs au-delà du nombre permis
	 * restent dans la liste proposée, que l'enregistrement refuse alors comme toute saisie.
	 */
	public function testProposed(): void {

		$propose = fn(?string $text): array => array_values(ObjectiveLib::getProposed(new Course(['objectives' => $text]))->getColumn('label'));

		$this->assertEquals([], $propose(NULL), 'sans texte, rien');
		$this->assertEquals(['Régler la bineuse', 'Choisir un outil & le sol'], $propose('<main><p>Vous saurez :</p><ul><li><p>Régler   la bineuse</p></li><li><p>Choisir un outil &amp; le sol</p></li></ul></main>'), 'une puce par objectif, la phrase d\'introduction laissée');
		$this->assertEquals(['Régler la bineuse', 'Choisir un outil', 'Estimer le temps', 'Repérer le stade'], $propose('<main><p>Régler la bineuse</p><p>Choisir un outil<br/>Estimer le temps<br/>Repérer le stade</p><p> </p></main>'), 'sans puce, un objectif par ligne, chaque retour à la ligne compris');

		[, $max] = Objective::model()->getPropertyRange('label');

		$this->assertEquals([str_repeat('a', $max + 10)], $propose('<main><p>'.str_repeat('a', $max + 10).'</p></main>'), 'un libellé trop long reste entier');
		$this->assertEquals(Objective::MAX + 3, count($propose('<main><ul>'.str_repeat('<li><p>Un objectif</p></li>', Objective::MAX + 3).'</ul></main>')), 'les objectifs au-delà du nombre permis restent');
		$this->assertEquals([], $propose('<main><p>non fermé'), 'un texte illisible ne propose rien');

	}

	/**
	 * Ce que la proposition ne reprend pas reste nommé, pour que le panneau le montre : autour des
	 * puces, la phrase d'introduction et le paragraphe final ; un texte illisible, entier. Un texte
	 * écrit hors de l'éditeur, sans `<main>`, se lit sans avertissement.
	 */
	public function testLeftOut(): void {

		$propose = fn(?string $text): array => array_values(ObjectiveLib::getProposed(new Course(['objectives' => $text]))->getColumn('label'));
		$left = fn(?string $text): array => ObjectiveLib::getLeftOut(new Course(['objectives' => $text]));

		$text = '<main><p>À la fin de la formation, vous saurez :</p><ul><li><p>Régler la bineuse</p></li><li><p>Choisir un outil</p></li></ul><p>Et aussi estimer le temps de passage.</p></main>';

		$this->assertEquals(['Régler la bineuse', 'Choisir un outil'], $propose($text), 'les puces sont proposées');
		$this->assertEquals(['À la fin de la formation, vous saurez :', 'Et aussi estimer le temps de passage.'], $left($text), 'la phrase d\'introduction et le paragraphe final restent nommés');

		$this->assertEquals([], $left('<main><p>Régler la bineuse</p><p>Choisir un outil</p></main>'), 'sans puce, tout est proposé, rien ne reste');
		$this->assertEquals([], $left(NULL), 'sans texte, rien');
		$this->assertEquals(['non fermé'], $left('<main><p>non fermé'), 'un texte illisible reste entier de côté');

		$warnings = [];
		set_error_handler(function(int $level, string $message) use(&$warnings): bool {
			$warnings[] = $message;
			return TRUE;
		});

		try {
			$bare = $propose('<p>Régler la bineuse</p><p>Choisir un outil</p>');
			$bareLeft = $left('<p>Vous saurez :</p><ul><li>Régler la bineuse</li></ul>');
			$propose('<p>non fermé');
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'un texte sans <main> ou illisible ne lève aucun avertissement');
		$this->assertEquals(['Régler la bineuse', 'Choisir un outil'], $bare, 'un texte sans <main> se lit comme les autres');
		$this->assertEquals(['Vous saurez :'], $bareLeft, 'et nomme ce qu\'il laisse');

	}

	/**
	 * Le panneau propose la liste d'après le texte tant qu'elle n'est pas posée, et le dit ; posée, il
	 * montre la liste, sans le dire.
	 */
	public function testPanel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourseWithText('<main><ul><li><p>Régler la bineuse</p></li><li><p>Choisir un outil</p></li></ul></main>');

		$data = $this->executeView('learning/course:updateDetails', ['id' => $eCourse['id']]);

		if($this->assertTrue($data instanceof \stdClass, 'le panneau s\'ouvre') === FALSE) {
			return;
		}

		$this->assertTrue($data->e['objectivesProposed'], 'la liste est proposée');
		$this->assertEquals([], $data->e['objectivesLeft'], 'tout le texte est repris');
		$this->assertEquals(['Régler la bineuse', 'Choisir un outil'], array_values($data->e['cObjective']->getColumn('label')), 'd\'après le texte');

		$eCourseLong = $this->createCourseWithText('<main><ul>'.str_repeat('<li><p>Un objectif</p></li>', Objective::MAX + 1).'</ul></main>');
		$dataLong = $this->executeView('learning/course:updateDetails', ['id' => $eCourseLong['id']]);

		$this->assertEquals(Objective::MAX + 1, $dataLong->e['cObjective']->count(), 'un texte plus long que la liste permise est proposé en entier');
		$this->assertEquals([\FailAction::class, 'Course::objectiveList.max'], $this->post($eCourseLong, array_map(fn(string $label) => [NULL, $label], array_values($dataLong->e['cObjective']->getColumn('label')))), 'et son enregistrement le refuse');
		$this->assertFalse($this->getCourse($eCourseLong['id'])->isObjectivesListed(), 'sans rien poser');

		$this->post($eCourse, [[NULL, 'Régler la bineuse']]);

		$data = $this->executeView('learning/course:updateDetails', ['id' => $eCourse['id']]);

		$this->assertFalse($data->e['objectivesProposed'], 'posée, la liste n\'est plus proposée');
		$this->assertEquals(['Régler la bineuse'], array_values($data->e['cObjective']->getColumn('label')), 'le panneau montre la liste posée');

	}

	/**
	 * L'enregistrement pose la liste dans l'ordre posté et date la première pose, une fois. Un objectif
	 * se reprend par son id, se range et se retire ; le texte reste en base, et la fiche, `hasObjectives()`
	 * et les cartes lisent la liste, même vide.
	 */
	public function testSave(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$text = '<main><p>Un texte d\'objectifs.</p></main>';
		$eCourse = $this->createCourseWithText($text);

		$this->assertTrue($eCourse->hasObjectives(), 'le texte tient lieu d\'objectifs');
		$this->assertTrue(str_contains((string)CourseUi::getObjectives($eCourse), 'Un texte d'), 'la fiche lit le texte');

		$this->assertEquals([\ReloadAction::class, NULL], $this->post($eCourse, []), 'une première liste vide passe');
		$this->assertFalse($this->getCourse($eCourse['id'])->isObjectivesListed(), 'sans se poser sur le texte, que le panneau n\'a pas su lire');

		$this->assertEquals([\ReloadAction::class, NULL], $this->post($eCourse, [[NULL, 'Régler la bineuse'], [NULL, ''], [NULL, 'Choisir un outil']]), 'la liste se pose');

		$eCourseListed = $this->getCourse($eCourse['id']);

		$this->assertEquals(['Régler la bineuse', 'Choisir un outil'], array_values($eCourseListed['cObjective']->getColumn('label')), 'dans l\'ordre posté, la ligne vide écartée');
		$this->assertEquals([0, 1], array_values($eCourseListed['cObjective']->getColumn('position')), 'rangée');
		$this->assertTrue($eCourseListed->isObjectivesListed(), 'la première pose est datée');
		$this->assertEquals($text, $eCourseListed['objectives'], 'le texte reste en base, intact');

		$objectives = CourseUi::getObjectives($eCourseListed);

		$this->assertTrue(str_contains((string)$objectives, 'Régler la bineuse') and str_contains((string)$objectives, '<li>'), 'la fiche lit la liste, en puces');
		$this->assertFalse(str_contains((string)$objectives, 'Un texte d'), 'et tait le texte');

		CourseLib::fillGoals(new \Collection([$eCourseListed]));

		$this->assertEquals(['Régler la bineuse', 'Choisir un outil'], $eCourseListed['goals'], 'les cartes du catalogue lisent la liste');

		[$first, $second] = $eCourseListed['cObjective']->getIds();

		// La date de la première pose ne bouge plus : reculée ici, elle doit le rester. Écrite sans le Lib,
		// qu'aucun chemin du produit n'emprunte pour la changer, et sans `build()`, qui ne la construit pas.
		Course::model()->update($eCourseListed, ['objectivesListedAt' => '2026-01-01 00:00:00']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->post($eCourse, [[$second, 'Choisir un outil de désherbage'], [$first, 'Régler la bineuse'], [NULL, 'Estimer le temps']]), 'la liste se reprend');

		$eCourseReordered = $this->getCourse($eCourse['id']);

		$this->assertEquals([$second, $first], array_slice($eCourseReordered['cObjective']->getIds(), 0, 2), 'les objectifs gardent leur id, rangés');
		$this->assertEquals(['Choisir un outil de désherbage', 'Régler la bineuse', 'Estimer le temps'], array_values($eCourseReordered['cObjective']->getColumn('label')), 'retouchés, et un objectif s\'ajoute');
		$this->assertEquals('2026-01-01 00:00:00', $eCourseReordered['objectivesListedAt'], 'la première pose garde sa date');

		$this->assertEquals([\ReloadAction::class, NULL], $this->post($eCourse, [[$first, 'Régler la bineuse']]), 'un objectif se retire');
		$this->assertEquals([$first], $this->getCourse($eCourse['id'])['cObjective']->getIds(), 'celui que la liste ne reprend pas part');

		$this->assertEquals([\ReloadAction::class, NULL], $this->post($eCourse, []), 'la liste se vide');

		$eCourseEmptied = $this->getCourse($eCourse['id']);

		$this->assertFalse($eCourseEmptied->hasObjectives(), 'vidée, la formation n\'a plus d\'objectifs, le texte restant en base');
		$this->assertEquals(NULL, CourseUi::getObjectives($eCourseEmptied), 'la fiche n\'en montre aucun');

		CourseLib::fillGoals(new \Collection([$eCourseEmptied]));

		$this->assertEquals([], $eCourseEmptied['goals'], 'les cartes non plus');

	}

	/**
	 * Le POST n'atteint que les objectifs de sa formation, ne dépasse pas le nombre permis, et le panneau
	 * reste à qui modifie la formation. Un panneau ouvert avant la liste ne la poste pas : il est refusé
	 * plutôt que de la poser vide.
	 */
	public function testRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourseWithText(NULL);

		$this->assertEquals([\FailAction::class, 'Course::objectiveList.cast'], $this->executePage('learning/course:doUpdateDetails', ['id' => (string)$eCourse['id']]), 'un panneau ouvert avant la liste, qui ne la poste pas, est refusé');
		$this->assertFalse($this->getCourse($eCourse['id'])->isObjectivesListed(), 'sans rien poser');

		$eCourseOther = $this->createCourse($this->getCommunity(self::COMMUNITY_OTHER), Course::DRAFT, Course::PRIVATE);
		$eObjectiveOther = new Objective(['course' => $eCourseOther, 'label' => 'Un objectif d\'ailleurs', 'position' => 0]);
		ObjectiveLib::create($eObjectiveOther);

		$this->assertEquals([\FailAction::class, 'Course::objectiveList.check'], $this->post($eCourse, [[$eObjectiveOther['id'], 'Repris']]), 'l\'objectif d\'une formation d\'une autre structure n\'est pas repris');
		$this->assertEquals('Un objectif d\'ailleurs', $this->getCourse($eCourseOther['id'])['cObjective'][$eObjectiveOther['id']]['label'] ?? NULL, 'il reste tel quel');
		$this->assertFalse($this->getCourse($eCourse['id'])->isObjectivesListed(), 'et rien n\'est posé');

		$this->post($eCourse, [[NULL, 'Régler la bineuse']]);
		$id = $this->getCourse($eCourse['id'])['cObjective']->first()['id'];

		$this->assertEquals([\FailAction::class, 'Course::objectiveList.check'], $this->post($eCourse, [[$id, 'Une'], [$id, 'Deux']]), 'un id posté deux fois');
		$this->assertEquals([\FailAction::class, 'Course::objectiveList.max'], $this->post($eCourse, array_fill(0, Objective::MAX + 1, [NULL, 'Un objectif'])), 'une liste trop longue');
		$this->assertEquals([\FailAction::class, 'Objective::label.check'], $this->post($eCourse, [[NULL, str_repeat('a', Objective::model()->getPropertyRange('label')[1] + 1)]]), 'un libellé trop long');
		$this->assertEquals(['Régler la bineuse'], array_values($this->getCourse($eCourse['id'])['cObjective']->getColumn('label')), 'aucun refus n\'écrit');

		$this->actAs($this->eUserReader);

		$this->assertEquals([\NotAllowedAction::class, NULL], $this->post($eCourse, [[NULL, 'Un objectif']]), 'qui ne modifie pas la formation ne pose pas sa liste');

	}

	/**
	 * La copie d'une formation reprend sa liste, dans son ordre, et la date de sa pose.
	 */
	public function testDuplicate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourseWithText(NULL);

		$this->post($eCourse, [[NULL, 'Régler la bineuse'], [NULL, 'Choisir un outil']]);

		$eCourseCopy = CourseLib::duplicate($this->getCourse($eCourse['id']), new Course(['community' => $eCourse['community'], 'name' => 'zzTest copie objectifs']));
		$eCourseCopy = $this->getCourse($eCourseCopy['id']);

		$this->assertEquals(['Régler la bineuse', 'Choisir un outil'], array_values($eCourseCopy['cObjective']->getColumn('label')), 'la copie reprend la liste, dans son ordre');
		$this->assertTrue($eCourseCopy->isObjectivesListed(), 'posée');

		CourseLib::delete($eCourseCopy);

		$this->assertEquals(0, Objective::model()->whereCourse($eCourseCopy)->count(), 'la formation supprimée emporte ses objectifs');

	}

	/**
	 * Une formation du groupe de formation du décor. Le texte se pose par le Lib, comme l'éditeur
	 * l'écrivait avant la liste : le panneau n'écrit plus que la liste, et `build()` n'a rien à vérifier
	 * sur une valeur que l'éditeur produisait.
	 */
	private function createCourseWithText(?string $text): Course {

		$eCourse = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::DRAFT, Course::PRIVATE);

		$eCourse['objectives'] = $text;
		CourseLib::update($eCourse, ['objectives']);

		return $this->getCourse($eCourse['id']);

	}

	/**
	 * La liste comme le panneau la poste, une ligne par rang : `[id ou NULL, libellé]`.
	 */
	private function post(Course $eCourse, array $rows): array {

		$input = ['id' => (string)$eCourse['id'], 'objectiveList' => ['posted' => '1']];

		foreach($rows as $index => [$id, $label]) {
			$input['objectiveList']['id'][$index] = ($id === NULL) ? '' : (string)$id;
			$input['objectiveList']['label'][$index] = $label;
		}

		return $this->executePage('learning/course:doUpdateDetails', $input);

	}

}
?>
