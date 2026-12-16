<?php
namespace map;

/**
 * La page publique de la scène 3D, que la structure ouvre depuis le bouton Partager de l'onglet 3D et que tout le monde lit sans
 * compte, sous l'adresse de son jeton (`/ferme/<structure>/3d/<jeton>`). La scène y est celle de `SceneLib::getForPublic()`.
 */
class ScenePublicUi {

	public function __construct() {

		\Asset::js('map', 'scenePublic.js');

	}

	public static function url(Configuration $e): string {

		$e->expects(['sceneToken', 'structure']);

		return \Lime::getUrl().\structure\StructureUi::urlStructure($e['structure']).'/3d/'.$e['sceneToken'];

	}

	/**
	 * Le modèle importé d'un bâtiment ou d'un élément, servi au visiteur par le jeton de la page qu'il regarde.
	 */
	public static function urlModel(string $sceneToken, DecorUpload $eDecorUpload): string {
		return \structure\StructureUi::urlStructure($eDecorUpload['structure']).'/3d/'.$sceneToken.'/modele/'.$eDecorUpload['id'];
	}

	/**
	 * Le bouton de la rangée de la scène, à côté du plein écran, qui ouvre la carte de la page publique (`getShare()`).
	 */
	public function getShareButton(): string {

		return '<button type="button" class="btn btn-form" data-scene-share="true" onclick="MapScenePublic.toggle(this)">'.\Asset::icon('share').'<span class="hide-sm-down">'.s("Partager").'</span></button>';

	}

	/**
	 * La carte posée sur la scène, de la forme de celle des calques : l'interrupteur ouvre ou ferme la page, et la page ouverte
	 * donne son lien. Elle est seule rendue par l'ouverture et la fermeture.
	 *
	 * Drapeau refermé, une page encore ouverte se ferme toujours, mais une page fermée ne se rouvre plus (`acceptShareScene()`) :
	 * l'interrupteur se verrouille alors, ce qui lui retire son action, et la note dit pourquoi. La carte reste ainsi jusqu'au
	 * prochain chargement, qui ne la rend plus, ni le bouton Partager (`SceneUi::get()`).
	 */
	public function getShare(Configuration $e, bool $open = FALSE): string {

		$e->expects(['id', 'sceneToken']);

		$on = ($e['sceneToken'] !== NULL);
		$reopen = $e->assertShareScene();

		$h = '<div id="map-scene-share" class="util-card plan-mapview-zones map-scene-layers map-scene-share'.($open ? '' : ' hide').'" data-scene-share-card="true">';

			$h .= '<div class="plan-column-title">'.s("Page publique").'</div>';

			$h .= '<div class="plan-item">';

				$h .= '<div class="plan-item-title">';
					$h .= '<span class="plan-item-text">';
						$h .= '<span class="plan-item-name">'.s("La ferme en 3D").'</span>';
					$h .= '</span>';
					$h .= \util\TextUi::switch([
						'class' => 'field-switch-sm',
						'data-ajax' => $on ? '/map/configuration:doCloseScene' : '/map/configuration:doOpenScene',
						'post-structure' => $e['structure']['id'],
						'post-id' => $e['id'],
						'disabled' => ($on === FALSE and $reopen === FALSE)
					], $on, textOn: s("Ouverte"), textOff: s("Fermée"));
				$h .= '</div>';

				if($on) {

					$url = self::url($e);

					$h .= '<div class="map-scene-share-link"><a href="'.encode($url).'" target="_blank">'.encode($url).'</a></div>';
					$h .= '<div class="flex-buttons">';
						// Pas TextUi::copy(), dont doCopy() confirme la copie par une alerte native au lieu du toast du design system
						$h .= '<button type="button" class="btn btn-sm btn-outline-primary" data-url="'.encode($url).'" data-copied="'.encode(s("Lien copié")).'" onclick="MapScenePublic.copy(this)">'.\Asset::icon('clipboard').' '.s("Copier le lien").'</button>';
						$h .= '<a href="'.encode($url).'" target="_blank" class="btn btn-sm btn-outline-primary">'.\Asset::icon('box-arrow-up-right').' '.s("Voir la page").'</a>';
					$h .= '</div>';

				}

				if($reopen) {
					$h .= \util\FormUi::info(s("Fermée, la page ne s'ouvre plus. Rouverte, elle prend un nouveau lien."));
				} else if($on) {
					$h .= \util\FormUi::info(s("La page publique n'est plus proposée à cette structure. Fermée, elle ne pourra pas être rouverte."));
				} else {
					$h .= \util\FormUi::info(s("La page publique n'est plus proposée à cette structure."));
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La scène prend toute la page. Le visiteur n'y a que le nom de la structure, le partage et la frise : ni décor, ni calques, ni
	 * photo, ni fiche, rien de ce qui demande un compte.
	 */
	public function get(\structure\Structure $eStructure, Configuration $eConfiguration, array $scene, array $bake, int $week, int $day, int $weeks): string {

		$uiScene = new SceneUi();

		$h = $uiScene->getFrame($scene, public: TRUE);

			$h .= \main\DesignUi::getLogoWait();

			$h .= new \scene\SceneUi()->getContainer('map-scene-canvas', $bake);

			$h .= '<div class="map-scene-bar">';
				// La page est la scène, plein écran et sans en-tête de gabarit : le nom n'est qu'une étiquette posée dessus, un h2, le h1
				// restant aux bandes du design system
				$h .= '<div class="util-card map-scene-public-name"><h2>'.encode($eStructure['name']).'</h2></div>';
				$h .= '<div class="map-scene-screen">';
					$h .= '<button type="button" class="btn btn-primary" data-url="'.encode(self::url($eConfiguration)).'" data-title="'.encode($eStructure['name']).'" data-copied="'.encode(s("Lien copié")).'" onclick="MapScenePublic.share(this)">'.\main\DesignUi::getGestureLabel('share', s("Partager")).'</button>';
					$h .= $uiScene->getFullscreen();
				$h .= '</div>';
			$h .= '</div>';

			$h .= $uiScene->getTimeline($scene, $week, $day, $weeks);

			$h .= '<div class="util-helper map-scene-attribution map-scene-public-credit">';
				$h .= s("par {logo}", ['logo' => '<a href="'.\Lime::getUrl().'">'.\Asset::svg('main', 'svg/logo-otf.svg').s("{siteName}").'</a>']);
			$h .= '</div>';

			$h .= $uiScene->getSheet(public: TRUE);
			$h .= $uiScene->getRuins();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une page fermée et un lien qui n'a jamais existé rendent le même écran : il ne dit ni le nom de la structure, ni qu'elle existe.
	 */
	public function getClosed(): string {

		return \main\DesignUi::getPageHero(s("Cette page n'est pas en ligne"), lead: s("La personne qui vous a donné ce lien l'a peut-être fermée."));

	}

}
?>
