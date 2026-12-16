<?php
namespace selling;

/**
 * Une campagne d'e-mails ne garde pas la légende d'une photo, ni à l'écriture ni dans son éditeur.
 *
 * Aucune écriture en base.
 *
 * Lancement : dev/test package=selling file=CampaignCaption
 */
class CampaignCaptionTest extends \Test {

	public function testContentRemovesCaption(): void {

		$image = '<div data-type="image" data-w="100" data-h="80" data-url="https://media.exemple.org/photo.jpg" data-color="#ffffff"></div>';

		$eCampaign = new Campaign();

		$fw = new \FailWatch();
		$eCampaign->build(['content'], ['content' => '<p>Avant.</p><figure data-interactive="true">'.$image.'<figcaption>Une légende</figcaption></figure><p>Après.</p>']);
		$this->assertEquals([], $fw->get(), 'contenu accepté');

		$this->assertEquals(
			'<main><p>Avant.</p><figure interactive="true"><image url="https://media.exemple.org/photo.jpg" color="#ffffff" width="100" height="80"/></figure><p>Après.</p></main>',
			$eCampaign['content'],
			'la photo reste, sa légende est retirée'
		);

	}

	public function testEditorHidesCaption(): void {

		$field = new \editor\EditorUi()->field('content', CampaignUi::p('content')->options);

		$this->assertTrue(str_contains($field, 'data-figure-caption="0"'), 'l\'éditeur d\'une campagne cache la légende');

	}

}
?>
