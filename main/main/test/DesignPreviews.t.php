<?php
namespace main;

/**
 * Le balisage des vignettes que lisent les scripts des pages qui en ajoutent ou en retirent : la balise de la vignette
 * qui ajoute (`a.util-previews-add` pour mention.js, `label.util-previews-add` pour attachment.js) et la croix en enfant
 * direct de sa vignette (forum-photo.js, mention.js). Le rendu attendu s'écrit en nowdoc, que PreviewsSentinel ne lit pas.
 */
class DesignPreviewsTest extends \Test {

	public function testAddTagFollowsItsArguments() {

		$this->assertTrue(str_starts_with(DesignUi::getPreviewsAdd('camera', 'Photos', '<input type="file"/>'), '<label '), 'la vignette qui porte un champ de fichier n\'est pas un label');
		$this->assertTrue(str_starts_with(DesignUi::getPreviewsAdd('flower2', 'Cultures', url: '/forum/mention:selector?a=1&b=2'), '<a '), 'la vignette qui mène au sélecteur n\'est pas un lien');
		$this->assertTrue(str_contains(DesignUi::getPreviewsAdd('flower2', 'Cultures', url: '/forum/mention:selector?a=1&b=2'), 'href="/forum/mention:selector?a=1&amp;b=2"'), 'l\'adresse de la vignette qui ajoute n\'est pas échappée');

		$this->assertRefused(fn() => DesignUi::getPreviewsAdd('camera', 'Photos', '<input type="file"/>', '/selector'), 'une vignette qui porte un champ et une adresse est acceptée');

	}

	public function testItem() {

		$this->assertEquals(
			<<<'HTML'
			<div class="util-previews-item util-previews-selected" data-proof-file="3"><div class="util-preview util-preview-photo"><img/></div><span>Page 2</span><input type="hidden"/><a class="util-previews-remove" data-id="3"><svg/><span class="util-previews-remove-name">Retirer la page 2</span></a></div>
			HTML,
			preg_replace('/<svg.*?<\/svg>/s', '<svg/>', DesignUi::getPreviewsItem('<img/>', 'Page 2', remove: DesignUi::getPreviewsRemove('Retirer la page 2', ['data-id' => '3']), selected: TRUE, attributes: ['data-proof-file' => '3'], fields: '<input type="hidden"/>'))
		);

		$this->assertTrue(str_starts_with(DesignUi::getPreviewsItem('<img/>', 'Photo 1', url: '/file?id=1&page=2'), '<a class="util-previews-item" href="/file?id=1&amp;page=2" target="_blank">'), 'la vignette d\'un fichier ne l\'ouvre pas dans un nouvel onglet');

	}

	/**
	 * Sur deux lignes, le gabarit d'un script garde son gras et son annotation vides, qu'il remplit ; sans détail ni
	 * libellé, la vignette n'a que son aperçu.
	 */
	public function testLabel() {

		$this->assertEquals(
			<<<'HTML'
			<div class="util-previews-item"><div class="util-preview util-preview-photo"></div><span class="util-text-ellipsis"><b></b><br><span class="util-annotation"></span></span></div>
			HTML,
			DesignUi::getPreviewsItem('', '', '')
		);

		$this->assertEquals(
			<<<'HTML'
			<div class="util-previews-item"><div class="util-preview util-preview-photo"></div></div>
			HTML,
			DesignUi::getPreviewsItem('')
		);

	}

	/**
	 * Une variante passe par son argument : une classe des vignettes passée par `$class` ou par `$attributes` est refusée.
	 */
	public function testVariantsGoThroughArguments() {

		$this->assertRefused(fn() => DesignUi::getPreviews('', class: 'util-previews-large'), 'util-previews-large passe par $class');
		$this->assertRefused(fn() => DesignUi::getPreviews('', attributes: ['class' => 'mt-1']), 'la classe passe par $attributes');
		$this->assertRefused(fn() => DesignUi::getPreviewsItem('', attributes: ['class' => 'util-previews-selected']), 'la vignette prend sa classe de $attributes');
		$this->assertRefused(fn() => DesignUi::getPreviewsRemove('Retirer', ['class' => 'hide']), 'la croix prend sa classe de $attributes');

		$this->assertTrue(str_contains(DesignUi::getPreviews('', class: 'mt-1 forum-photos-field'), 'class="util-previews mt-1 forum-photos-field"'), 'une marge et une marque de script sont refusées');

	}

	private function assertRefused(\Closure $call, string $message): void {

		try {
			$call();
			$this->assertFail($message);
		} catch(\Exception) {
			$this->assertPass();
		}

	}

}
?>
