<?php
namespace shop;

/**
 * Le script d'intégration complète d'une boutique (`/shop/public/embed-full.js`) tourne sur l'origine
 * du site qui l'intègre, et son écouteur `message` navigue sur ordre (`redirect`). Toute fenêtre qui
 * détient une référence vers la page peut lui poster un message : l'écouteur n'écoute que l'iframe de
 * la boutique, à l'origine de cette iframe, et ne suit qu'une adresse en http(s).
 *
 * Le comportement tient au navigateur : ce test juge le texte rendu, qui porte le contrat. L'origine
 * comparée doit être celle de l'adresse que charge l'iframe, sinon la boutique elle-même serait ignorée.
 *
 * Lancement : dev/test package=shop file=ShopEmbedScript
 */
class ShopEmbedScriptTest extends ShopPageFixtureTest {

	private function render(Shop $eShop): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$get = ['id' => $eShop['id'], 'target' => 'otf-full-'.$eShop['id']];

		[$getInitial, $requestInitial] = [$_GET, $_REQUEST];
		[$_GET, $_REQUEST] = [$get, $get];

		// Le lanceur exécute tous les fichiers du package dans un seul processus : la route ne se
		// trouve que sous la méthode posée ici, pas sous celle qu'un fichier précédent a laissée
		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'GET');

		ob_start();

		try {
			\Page::execute(\Route::getCompatiblePages('shop/public/embed-full.js'), new \stdClass());
		} catch(\Action $action) {
			$this->assertTrue(FALSE, 'le script est rendu sans action, '.get_class($action).' levée');
		} finally {
			$script = ob_get_clean();
			[$_GET, $_REQUEST] = [$getInitial, $requestInitial];
			$method->setValue(NULL, $methodBefore);
		}

		return $script;

	}

	public function testListenerOnlyFollowsTheShopIframe(): void {

		$eShop = $this->createShop();

		$fw = new \FailWatch();
		$eShop->build(['embedUrl'], ['embedUrl' => 'https://example.org/boutique']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ShopLib::update($eShop, ['embedUrl']);

		$script = $this->render($eShop);

		$this->assertTrue(
			preg_match('/otfIframe(\d+)\.src = "([^"]+)";/', $script, $matchSrc) === 1,
			'le script pose l\'adresse de l\'iframe'
		);

		[, $key, $src] = $matchSrc;

		$this->assertTrue(
			preg_match('/e\.source !== otfIframe'.$key.'\.contentWindow \|\|\s+e\.origin !== "([^"]+)"\s+\) \{\s+return;/', $script, $matchOrigin) === 1,
			'l\'écouteur rend la main à tout message qui ne vient pas de l\'iframe de la boutique, à son origine'
		);

		$origin = $matchOrigin[1];

		$this->assertEquals(ShopUi::domain(), $origin, 'l\'origine attendue est le domaine des boutiques');
		$this->assertTrue(
			str_starts_with($src, $origin.'/'),
			'l\'iframe charge une adresse de l\'origine attendue : '.$src.' sous '.$origin
		);

		// La garde précède toute lecture du message : rien de height, scroll ni redirect n'est lu avant elle.
		$this->assertTrue(
			strpos($script, 'e.source !== otfIframe'.$key) < strpos($script, 'let message = e.data;'),
			'la garde de source et d\'origine précède la lecture du message'
		);

		$this->assertTrue(
			preg_match("/redirect\.protocol !== 'http:' &&\s+redirect\.protocol !== 'https:'\s+\) \{\s+return;/", $script) === 1,
			'une adresse de redirection hors http(s) est ignorée'
		);

		$this->assertTrue(
			str_contains($script, 'window.location = redirect.href;') and
			str_contains($script, 'location = message.redirect') === FALSE,
			'la page ne navigue que vers l\'adresse relue par new URL()'
		);

	}

}
?>
