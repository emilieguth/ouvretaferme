<?php
namespace editor;

/**
 * Une sous-liste posée directement dans une liste, sans item autour. Chrome la produit quand on sort
 * d'une sous-liste par deux retours à la ligne, et le nettoyage la jetait avec tout son texte, sans
 * rien signaler.
 *
 * Lancement : dev/test package=editor file=XmlList
 */
class XmlListTest extends \Test {

	private function toXml(string $html): string {
		return (string)new \editor\XmlLib()->fromHtml($html);
	}

	public function testAListAfterAnItemIsNestedInIt(): void {

		$this->assertEquals(
			'<main><ul><li>un<ul><li>deux</li></ul></li><li>trois</li></ul></main>',
			$this->toXml('<ul><li>un</li><ul><li>deux</li></ul><li>trois</li></ul>')
		);

		$this->assertEquals(
			'<main><ol><li>un<ol><li>deux</li></ol><ol><li>trois</li></ol></li></ol></main>',
			$this->toXml('<ol><li>un</li><ol><li>deux</li></ol><ol><li>trois</li></ol></ol>'),
			'deux sous-listes à la suite vont dans le même item'
		);

	}

	public function testAListWithoutItemBeforeItGetsOne(): void {

		$this->assertEquals(
			'<main><ul><li><ul><li>deux</li></ul></li><li>trois</li></ul></main>',
			$this->toXml('<ul><ul><li>deux</li></ul><li>trois</li></ul>')
		);

	}

	public function testTheDepthLimitStillApplies(): void {

		$this->assertEquals(
			'<main><ol><li>a<ol><li>b<ol><li>c</li><li>d</li></ol></li></ol></li></ol></main>',
			$this->toXml('<ol><li>a</li><ol><li>b</li><ol><li>c</li><ol><li>d</li></ol></ol></ol></ol>'),
			'au-delà de '.EditorSetting::LIST_DEPTH_LIMIT.' niveaux, les items remontent dans la liste parente'
		);

	}

	public function testAWellFormedListIsUnchanged(): void {

		$this->assertEquals(
			'<main><ul><li>un<ul><li>deux</li></ul></li><li>trois</li></ul></main>',
			$this->toXml('<ul><li>un<ul><li>deux</li></ul></li><li>trois</li></ul>')
		);

	}

}
?>
