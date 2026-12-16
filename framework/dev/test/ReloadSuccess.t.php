<?php
namespace dev;

/**
 * Le message de succès d'un ReloadAction en ajax voyage aussi avec le rechargement : si le rechargement
 * tombe sur une nouvelle version des fichiers, la page se recharge entièrement et ajax.js le pose dans
 * l'adresse (?success=), que la page relit.
 *
 * Lancement : dev/test package=dev file=ReloadSuccess
 */
class ReloadSuccessTest extends \Test {

	private ?string $requestedWith = NULL;

	public function setUp(): void {

		// Les actions ne répondent en instructions qu'à une requête ajax, que la ligne de commande n'est pas.
		$property = new \ReflectionProperty(\Route::class, 'requestedWith');
		$this->requestedWith = $property->getValue();
		$property->setValue(NULL, 'ajax');

	}

	public function tearDown(): void {
		new \ReflectionProperty(\Route::class, 'requestedWith')->setValue(NULL, $this->requestedWith);
	}

	public function testReloadCarriesSuccess(): void {

		$output = $this->run(new \ReloadAction('user', 'Ban::created'));

		$this->assertEquals([['ajaxReload', NULL, FALSE, TRUE, 'user\Ban::created']], $output['__redirect']);

	}

	public function testLayerReloadCarriesSuccess(): void {

		$output = $this->run(new \ReloadLayerAction('user', 'Ban::created'));

		$this->assertEquals([['ajaxReload', NULL, TRUE, FALSE, 'user\Ban::created']], $output['__redirect']);

	}

	public function testSuccessWithOptionsStaysOutOfTheReload(): void {

		$output = $this->run(new \ReloadAction('user', 'Ban::created', ['count' => 2]));

		$this->assertEquals([['ajaxReload', NULL, FALSE, TRUE, '']], $output['__redirect'], 'une adresse ne porte pas les options du message');

	}

	private function run(\Action $action): array {

		ob_start();
		$action->run();

		return json_decode(ob_get_clean(), TRUE);

	}

}
?>
