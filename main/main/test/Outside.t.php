<?php
namespace main;

/**
 * L'instant d'une connexion, gardé jusqu'à la première page affichée (`OutsideLib`), et l'écran qui nomme un autre site.
 *
 * Aucune base : la session de la ligne de commande est un tableau, vidé après chaque cas.
 *
 * Lancement : dev/test package=main file=Outside
 */
class OutsideTest extends \Test {

	const URL = 'https://site.example.org/boutique';

	private array $serverInitial;
	private \ReflectionProperty $requestedWith;
	private ?string $requestedWithInitial;

	public function setUp(): void {

		$this->serverInitial = $_SERVER;

		$this->requestedWith = new \ReflectionProperty(\Route::class, 'requestedWith');
		$this->requestedWithInitial = $this->requestedWith->getValue();

		$_SERVER['SERVER_NAME'] = \Lime::getHost();
		unset($_SERVER['HTTP_SEC_FETCH_DEST']);

		\session\SessionLib::clean();

	}

	public function tearDown(): void {

		$this->requestedWith->setValue(NULL, $this->requestedWithInitial);

		\session\SessionLib::clean();

		$_SERVER = $this->serverInitial;

	}

	public function testOpenHasAnEnd(): void {

		$now = \Clock::timestamp();

		$this->assertFalse(OutsideLib::isOpen(), 'sans connexion');

		$this->setClock(date('Y-m-d H:i:s', $now));
		OutsideLib::open();

		$this->setClock(date('Y-m-d H:i:s', $now + OutsideLib::TIMEOUT));
		$this->assertTrue(OutsideLib::isOpen(), 'jusqu\'au bout du délai');

		$this->setClock(date('Y-m-d H:i:s', $now + OutsideLib::TIMEOUT + 1));
		$this->assertFalse(OutsideLib::isOpen(), 'et pas au-delà');

	}

	public function testOnlyADisplayedPageCloses(): void {

		// [ce que le navigateur dit charger, l'instant reste noté]
		foreach([['image', TRUE], ['iframe', TRUE], ['empty', TRUE], ['document', FALSE], [NULL, FALSE]] as [$dest, $expected]) {

			OutsideLib::open();

			if($dest === NULL) {
				unset($_SERVER['HTTP_SEC_FETCH_DEST']);
			} else {
				$_SERVER['HTTP_SEC_FETCH_DEST'] = $dest;
			}

			$this->assertTrue(str_contains($this->render('http'), '<!DOCTYPE html>'), 'témoin : le document entier');
			$this->assertEquals($expected, OutsideLib::isOpen(), 'document rendu pour '.($dest ?? 'un navigateur qui ne le dit pas'));

		}

		OutsideLib::open();

		$this->assertFalse(str_contains($this->render('ajax'), '<!DOCTYPE html>'), 'témoin : une réponse ajax');
		$this->assertTrue(OutsideLib::isOpen(), 'une réponse ajax n\'est pas une page affichée');

	}

	public function testInside(): void {

		$host = \Lime::getSessionHosts()[0] ?? '';

		if($this->assertDecorPresent($host !== '', 'un hôte déclaré pour ce mode') === FALSE) {
			return;
		}

		$shop = \Lime::getProtocol().'://boutique.'.\Lime::getDomain().'/zz';

		// [adresse, sous www, sous l'hôte déclaré]
		foreach([
			['/', TRUE, TRUE],
			['/zz?a=1#b', TRUE, TRUE],
			[\Lime::getUrl().'/zz', TRUE, FALSE],
			[$shop, TRUE, FALSE],
			[strtoupper($shop), TRUE, FALSE],
			[\Lime::getHostUrl($host).'/zz', FALSE, TRUE],
			[strtoupper(\Lime::getHostUrl($host)).'/zz', FALSE, TRUE],
			[self::URL, FALSE, FALSE],
			['//site.example.org/', FALSE, FALSE],
			['', FALSE, FALSE],
			[\Lime::getHostUrl($host).':99999/', FALSE, FALSE],
		] as [$url, $expectedSite, $expectedHost]) {

			$_SERVER['SERVER_NAME'] = \Lime::getHost();
			$this->assertEquals($expectedSite, OutsideLib::isInside($url), '« '.$url.' » sous www');

			$_SERVER['SERVER_NAME'] = $host;
			$this->assertEquals($expectedHost, OutsideLib::isInside($url), '« '.$url.' » sous l\'hôte déclaré');

		}

	}

	public function testCheck(): void {

		$this->assertEquals(NULL, $this->check(self::URL), 'sans connexion récente, la page renvoie d\'elle-même');

		OutsideLib::open();

		$this->assertEquals(NULL, $this->check('/zz'), 'une page du site n\'a pas d\'écran');
		$this->assertEquals(self::URL, $this->check(self::URL), 'un autre site se nomme avant d\'y aller');

	}

	public function testScreen(): void {

		$url = self::URL.'?a="><b>';
		$h = new OutsideUi()->get($url);

		$this->assertTrue(str_contains($h, 'site.example.org<'), 'le titre nomme l\'hôte');
		$this->assertTrue(str_contains($h, 'href="'.encode($url).'"'), 'le lien mène à l\'adresse, échappée');

		// Sous un hôte sans accueil (le site d'une structure), l'accueil est celui de www
		$_SERVER['SERVER_NAME'] = 'site.'.\Lime::getDomain();
		$this->assertTrue(str_contains(new OutsideUi()->get($url), 'href="'.\Lime::getUrl().'/"'), 'l\'accueil a une page');

		// Montrée entière, l'adresse s'échappe une fois dans l'écran, et reste brute dans le titre de l'onglet, que le gabarit échappe
		$urlMarkup = 'ftp://site.example.org/?a&b<b>';

		$this->assertTrue(str_contains(new OutsideUi()->get($urlMarkup), encode(OutsideUi::getTitle($urlMarkup)).'<'), 'le titre de l\'écran est échappé');
		$this->assertTrue(str_contains(OutsideUi::getTitle($urlMarkup), $urlMarkup), 'le titre de l\'onglet ne l\'est pas encore');

		// Une adresse où un autre nom précède ou suit l'hôte se montre entière
		foreach(['https://nom:mot@site.example.org/', 'https://site.example.org\\@nom.example.org/'] as $urlFull) {
			$this->assertTrue(str_contains(OutsideUi::getTitle($urlFull), $urlFull), $urlFull);
		}

	}

	private function check(string $url): ?string {

		$data = new \stdClass();

		try {
			OutsideLib::check($data, $url);
			return NULL;
		} catch(\ViewAction) {
			return $data->outsideUrl;
		}

	}

	/** L'écran rendu par son gabarit : la page entière, ou sa réponse ajax. */
	private function render(string $requestedWith): string {

		$data = new \stdClass();
		$data->eUserOnline = new \user\User();
		$data->isLogged = FALSE;
		$data->logInExternal = NULL;
		$data->browserObsolete = FALSE;
		$data->isTab = FALSE;
		$data->tos = NULL;
		$data->ccStructureUser = new \Collection();
		$data->outsideUrl = self::URL;

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$this->requestedWith->setValue(NULL, $requestedWith);

		$level = ob_get_level();
		ob_start();

		try {

			new \ViewAction($data, 'main/outside')->run();

			$output = '';

			while(ob_get_level() > $level) {
				$output = ob_get_clean().$output;
			}

			return $output;

		} finally {

			while(ob_get_level() > $level) {
				ob_end_clean();
			}

			$this->requestedWith->setValue(NULL, $this->requestedWithInitial);

		}

	}

}
?>
