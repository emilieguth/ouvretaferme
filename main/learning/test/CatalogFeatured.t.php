<?php
namespace learning;

require_once __DIR__.'/LearningNetworkFixture.t.php';

/**
 * « Premiers pas » (lot catalogue-attractif, planche v3) : la rangée que l'équipe de Ouvretaferme
 * choisit pour ouvrir le catalogue public, vue du catalogue. Une formation dépubliée la quitte, elle ne
 * reparaît pas dans la rangée de sa thématique, et une carte sans vignette porte l'ami de sa thématique.
 *
 * Le choix se pose par `CourseLib::updateFeatured()`, comme la page de l'administration le pose : les
 * gestes de cette page, et leurs droits, sont éprouvés à part, hors de la copie publique qui ne
 * l'emporte pas. Les formations du décor sont écrites dans la transaction du test : la base de dev a
 * son propre catalogue, que les assertions laissent de côté en ne regardant que les formations du test.
 *
 * Lancement : dev/test package=learning file=CatalogFeatured
 */
class CatalogFeaturedTest extends LearningNetworkFixtureTest {

	/**
	 * Une formation de réseau en ligne naît payée par le réseau, comme dans `CatalogCircuit.t.php` :
	 * l'offre n'est pas le sujet de ce fichier. Une formation de réseau demandée ou acceptée porte la
	 * date de sa demande ou de la décision, que le décor commun ne pose pas faute de passer par
	 * `updateCatalog()` : les listes de l'administration l'affichent.
	 */
	protected function createCourse(\structure\Structure $eStructureCommunity, string $status, string $catalog, bool $classified = TRUE, string $type = Course::ONLINE): Course {

		$eCourse = parent::createCourse($eStructureCommunity, $status, $catalog, $classified, $type);

		if(
			$eCourse->isNetwork() and
			$eCourse->isDated() === FALSE
		) {
			$eCourse['offer'] = Course::NETWORK;
			CourseLib::update($eCourse, ['offer']);
		}

		if(
			$eCourse->isNetwork() and
			$eCourse['catalog'] !== Course::PRIVATE
		) {
			$eCourse['catalogAt'] = \Clock::datetime();
			CourseLib::update($eCourse, ['catalogAt']);
		}

		return $eCourse;

	}

	/**
	 * Une formation dépubliée quitte les premiers pas, comme une formation qui sort du catalogue
	 * (tranché, diff-2) : republiée, elle n'y revient que par un nouveau choix.
	 * Dépublier passe par `doUpdateStatus` sur le web et par `PUT` dans l'API, tous deux par
	 * `CourseLib::update()`, que le test appelle aussi pour le second chemin.
	 */
	public function testUnpublish(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourseWeb = $this->createCourse(new \structure\Structure(), Course::PUBLISHED, Course::ACCEPTED);
		$eCourseLib = $this->createCourse(new \structure\Structure(), Course::PUBLISHED, Course::ACCEPTED);

		$this->feature($eCourseWeb);
		$this->feature($eCourseLib);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/course:doUpdateStatus', ['id' => $eCourseWeb['id'], 'status' => Course::DRAFT]), 'l\'équipe la dépublie');

		$eCourseLib = $this->getCourse($eCourseLib['id']);
		$eCourseLib['status'] = Course::DRAFT;
		CourseLib::update($eCourseLib, ['status']);

		foreach([$eCourseWeb, $eCourseLib] as $eCourse) {
			$eCourse = $this->getCourse($eCourse['id']);
			$this->assertEquals(Course::DRAFT, $eCourse['status'], 'en brouillon');
			$this->assertFalse($eCourse['featured'], 'dépubliée, hors des premiers pas');
			$this->assertEquals(NULL, $eCourse['featuredAt'], 'sans date');
		}

		$this->executePage('learning/course:doUpdateStatus', ['id' => $eCourseWeb['id'], 'status' => Course::PUBLISHED]);

		$this->assertFalse($this->getCourse($eCourseWeb['id'])['featured'], 'republiée, elle attend un nouveau choix');

	}

	/**
	 * Sans filtre, une formation des premiers pas ne reparaît pas dans la rangée de sa thématique,
	 * dont « Voir les N formations » la compte pourtant. Un filtre posé retire les premiers pas et
	 * rend la rangée entière, la formation comprise.
	 */
	public function testRows(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		// Une rangée suit l'ordre des noms et s'arrête à trois cartes : nommée pour passer devant les
		// formations de la base de dev, la formation choisie y serait la première si elle n'en était
		// pas écartée.
		$eCourse = $this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::ACCEPTED);
		$eCourse['name'] = '0 zzTest formation choisie';
		CourseLib::update($eCourse, ['name']);

		$this->feature($eCourse);

		$this->actAs($this->eUserReader);

		$data = $this->executeView('formations', []);

		$this->assertTrue(in_array($eCourse['id'], $data->cCourseFeatured->getIds()), 'elle ouvre le catalogue');
		$this->assertTrue($data->cThemeCatalog->offsetExists($this->eTheme['id']), 'sa thématique a sa rangée');

		$eThemeRow = $data->cThemeCatalog[$this->eTheme['id']];

		$this->assertFalse(in_array($eCourse['id'], $eThemeRow['cCourse']->getIds()), 'elle ne reparaît pas dans sa rangée');
		$this->assertEquals(CourseLib::getCatalog()->find(fn(Course $e) => $e['theme']->is($this->eTheme))->count(), $eThemeRow['courses'], 'la thématique compte toutes ses formations');
		$this->assertTrue($eThemeRow['cCourse']->count() <= CourseLib::CATALOG_ROW, 'trois cartes au plus');

		$data = $this->executeView('formations', ['theme' => $this->eTheme['id']]);

		$this->assertTrue($data->cCourseFeatured->empty(), 'filtrée, pas de premiers pas');
		$this->assertTrue(in_array($eCourse['id'], $data->cThemeCatalog[$this->eTheme['id']]['cCourse']->getIds()), 'la rangée entière, elle comprise');
		$this->assertFalse($data->cThemeCatalog[$this->eTheme['id']]['more'], 'sans « Voir les N formations »');

	}

	/**
	 * Une carte sans vignette porte l'ami de sa thématique, et son rang dans la rangée l'alterne avec
	 * le second. Chaque icône de thématique a ses deux amis.
	 */
	public function testFriend(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertEquals(Theme::ICONS, array_keys(ThemeUi::FRIENDS), 'un couple d\'amis par icône de thématique');

		foreach(ThemeUi::FRIENDS as $icon => $friends) {
			foreach($friends as $friend) {
				$this->assertTrue(is_file(\Package::getPath('main').'/static/image/friends/'.$friend.'.svg'), $icon.' : '.$friend.'.svg existe');
			}
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->getCourse($this->createCourse($this->eStructureNetwork, Course::PUBLISHED, Course::ACCEPTED)['id']);

		if($this->assertDecorPresent($eCourse['vignette'] === NULL, 'une formation sans vignette') === FALSE) {
			return;
		}

		$cCourse = new \Collection([$eCourse['id'] => $eCourse]);
		CourseLib::fillCounts($cCourse);
		ProgressLib::fillDone($this->eUserAdmin, $cCourse);

		$friends = ThemeUi::FRIENDS[$this->eTheme['icon']];

		$first = new CourseUi()->getCard($eCourse, FALSE, FALSE, position: 0);
		$second = new CourseUi()->getCard($eCourse, FALSE, FALSE, position: 1);

		$this->assertTrue(str_contains($first, \Asset::svg('main', 'friends/'.$friends[0].'.svg')), 'le premier ami au premier rang : '.$first);
		$this->assertTrue(str_contains($second, \Asset::svg('main', 'friends/'.$friends[1].'.svg')), 'le second au rang suivant');

	}

	/**
	 * Le choix de l'équipe, écrit par `CourseLib::updateFeatured()` comme `learning/admin/catalog:doFeature`
	 * l'écrit, sans les validations de la page : les formations choisies ici sont publiées et acceptées,
	 * et les tests qui en partent éprouvent ce que le choix change ailleurs.
	 */
	private function feature(Course $eCourse): void {

		$eCourse = $this->getCourse($eCourse['id']);
		$eCourse['featured'] = TRUE;

		CourseLib::updateFeatured($eCourse);

	}

}
?>
