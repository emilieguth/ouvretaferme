<?php
namespace town;

/**
 * Le bouton de l'éditeur d'avatar, celui du plan 3D (`\user\UserAvatarUi::getSceneButton()`), posé à côté de « Vue
 * d'ensemble ». L'éditeur refuse qui n'a la 3D dans aucune de ses structures (`avatar.p.php`,
 * `\map\SceneLib::isOpenByStructures()`) : le bourg ne montre le bouton qu'à l'utilisateur que la page lui passe, et le
 * bouton mène à l'éditeur, qui s'ouvre en panneau par-dessus le bourg et le rend à sa fermeture.
 *
 * Lancement : dev/test package=town file=Avatar
 */
class AvatarTest extends \Test {

	public function testLinkFollowsTheAvatarRight(): void {

		$ui = new class extends TownUi {

			public function tools(\user\User $eUserEditor): string {
				return $this->getTools($eUserEditor);
			}

		};

		// Un utilisateur sans avatar enregistré : le bouton montre le visage d'où part l'éditeur
		$eUser = new \user\User(['id' => 1, 'eUserAvatar' => new \user\UserAvatar()]);

		$this->assertFalse(str_contains($ui->tools(new \user\User()), 'href="/user/avatar"'), 'sans accès à l\'éditeur, le bourg ne mène pas à l\'éditeur d\'avatar');
		$this->assertEquals(1, substr_count($ui->tools($eUser), 'href="/user/avatar"'), 'avec l\'accès, un lien mène à l\'éditeur d\'avatar');

	}

}
?>
