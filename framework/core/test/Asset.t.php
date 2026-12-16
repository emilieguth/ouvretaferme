<?php
namespace core;

/**
 * L'ordre des scripts d'une page entière (`Asset::importHtml()`). Un script écrit dans la page (`Asset::jsContent()`)
 * passe après les fichiers, minifiés ou non : celui qu'écrit `Template::formatInstructions()` pose un écouteur de
 * `DOMContentLoaded` qui ouvre le panneau, et lime.js doit avoir posé le sien avant, qui rend la page
 * (`document.body.parseRender()`). Dans l'autre ordre, chaque `onrender` du panneau est joué deux fois.
 */
class AssetTest extends \Test {

	public function testInlineScriptAfterFiles() {

		$minifyInitial = \dev\DevSetting::$minify;

		try {

			foreach([FALSE, TRUE] as $minify) {

				\dev\DevSetting::$minify = $minify;

				\Asset::getJs();
				\Asset::js('util', 'lime.js');
				\Asset::jsContent('<script>/* asset-test */</script>');
				\Asset::js('util', 'ajax.js');

				$html = \Asset::importHtml();

				$inline = strpos($html, '/* asset-test */');
				$file = strrpos($html, '<script type="text/javascript" src=');

				$this->assertTrue($file !== FALSE and $inline > $file, ($minify ? 'minifié' : 'non minifié').' : le script écrit dans la page suit le dernier fichier');

			}

		} finally {
			\dev\DevSetting::$minify = $minifyInitial;
		}

	}

}
?>
