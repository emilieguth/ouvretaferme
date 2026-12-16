<?php
namespace media;

/**
 * Une image d'un élément d'une base de structure part avec sa structure, sans quoi `connectStructure()`
 * refuse le geste (`MediaLib`). Le cadre la porte, et sa liste de gestes aussi : ouverte, elle quitte le
 * cadre pour le pied de la page (`Lime.Dropdown.open()`), et « Supprimer cette photo » ne retrouvait
 * plus la structure. Le logo d'un site ne se supprimait plus.
 *
 * Aucune écriture : les éléments sont construits à la main, rien ne se lit en base.
 *
 * Lancement : dev/test package=media file=MediaCameraStructure
 */
class MediaCameraStructureTest extends \Test {

	public function testTheListOfAStructureImageCarriesItsStructure(): void {

		$eWebsite = new \website\Website([
			'id' => 1,
			'structure' => new \structure\Structure(['id' => 1234]),
			'logo' => '61a81d79f3a6c4c7010p#C1175A002'
		]);

		$html = new WebsiteLogoUi()->getCamera($eWebsite, size: '6rem');

		$this->assertEquals(1, preg_match('#<ul class="[^"]*media-image-dropdown-list[^"]*"[^>]*data-structure="1234"#', $html), 'la liste des gestes porte la structure');
		$this->assertEquals(1, preg_match('#<div class="media-image-upload[^"]*"[^>]*data-structure="1234"#', $html), 'le cadre la porte toujours');

	}

	public function testTheListOfACommonImageCarriesNoStructure(): void {

		$eUser = new \user\User([
			'id' => 1,
			'vignette' => NULL,
			'firstName' => 'Louise',
			'lastName' => 'Martin'
		]);

		$html = new UserVignetteUi()->getCamera($eUser, size: '6rem');

		$this->assertEquals(0, substr_count($html, 'data-structure'), 'une image de la base commune ne nomme aucune structure');

	}

}
?>
