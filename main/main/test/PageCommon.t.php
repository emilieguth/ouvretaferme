<?php
namespace main;

/**
 * `PageLib::common()` sur un compte connecté sans aucune structure : une collection vide n'a qu'un niveau, et
 * ce qui la parcourt par niveaux lève « Invalid depth » sur toute page de ce compte (correctif du 2026-11-01).
 * Il y pose aussi l'accueil communautaire (`hasCommunityHome`), qui suit la communauté ouverte ou fermée au compte,
 * et reste fermé sans le package forum, que la copie publique du dépôt n'a pas (`ForumLib::isOpen()`).
 *
 * Lancement : dev/test package=main file=PageCommon
 */
class PageCommonTest extends \Test {

	public function testAccountWithoutStructure(): void {

		$eUser = \user\UserLib::getByEmail('decor.sans.structure@example.org');

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte du décor sans structure, structure/configure/fixtureAi le pose') === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);
		\session\SessionLib::set('userDeletedAt', NULL);

		$property = new \ReflectionProperty(\Route::class, 'requestedWith');
		$requestedWith = $property->getValue();

		// Toutes les formations sont ouvertes en dev : le compte n'y aurait droit que par ce réglage, pas par ses structures.
		$active = \learning\LearningSetting::$active;

		// La communauté est ouverte à tous en dev : fermée puis ouverte au compte, la production la fermant à tous hors
		// super-administrateur, et l'accueil communautaire la suit.
		$forumOpen = MainSetting::$forumOpen;

		$request = new \ReflectionProperty(\Page::class, 'currentRequest');
		$name = new \ReflectionProperty(\Page::class, 'currentName');
		$pageInitial = [$request->getValue(), $name->getValue()];

		foreach([FALSE, TRUE] as $isOpen) {

			// La page que Page::build() a trouvée avant les constructeurs, que lisent les gardes de common()
			$data = new \stdClass();
			$data->__page = ['type' => 'http'];

			try {
				$property->setValue(NULL, 'http');
				$request->setValue(NULL, 'index');
				$name->setValue(NULL, 'index');
				\learning\LearningSetting::$active = FALSE;
				MainSetting::$forumOpen = fn(\user\User $eUser): bool => $isOpen;
				PageLib::common($data);
			} finally {
				$property->setValue(NULL, $requestedWith);
				$request->setValue(NULL, $pageInitial[0]);
				$name->setValue(NULL, $pageInitial[1]);
				\learning\LearningSetting::$active = $active;
				MainSetting::$forumOpen = $forumOpen;
			}

			$this->assertTrue($data->isLogged);
			$this->assertTrue($data->ccStructureUser->empty());
			$this->assertEquals(0, $data->nStructureUser);
			$this->assertFalse($data->hasLearning);
			$this->assertEquals($isOpen and \structure\StructureSetting::hasForumPackage(), $data->hasCommunityHome, $isOpen ? 'communauté ouverte au compte, si le package forum est installé' : 'communauté fermée au compte');
			$this->assertFalse($data->hasAvatar);

		}

	}

}
?>
