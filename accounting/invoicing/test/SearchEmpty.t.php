<?php
namespace invoicing;

/**
 * La recherche des factures électroniques n'est offerte que sur un sens qui en porte (chantier ds-compta,
 * lot 13). Sans aucune facture, elle ne trouverait rien et l'omnibox disparaît ; une recherche posée qui
 * ne trouve rien la garde. Le sens de l'écran est porté par la recherche sans être un filtre de
 * l'utilisateur : sans l'exclure, le drapeau ne vaudrait jamais vrai.
 *
 * La route est exécutée pour de vrai (\Page::execute), sur F1, qui ne porte aucune facture électronique
 * et que le test équipe de `hasPdp` dans sa transaction, sans quoi la page renvoie vers l'activation. Le
 * modèle de `executePage()` est `accounting/account/test/AncillaryRoute.t.php`.
 *
 * Lancement : dev/test package=invoicing file=SearchEmpty
 */
class SearchEmptyTest extends \account\AccountingTest {

	public function setUp(): void {

		parent::setUp();

		\structure\FeatureLib::updateFeature($this->eStructure, 'hasPdp', TRUE);
		self::forgetFeature();

	}

	public function tearDown(): void {

		parent::tearDown();

		self::forgetFeature();

	}

	/**
	 * Le rollback ne défait pas la mémoïsation de `Structure::conf()`, qui garde ce qu'elle a lu
	 * dans la transaction : sans purge, les tests suivants liraient l'état de celui-ci.
	 */
	private static function forgetFeature(): void {
		\structure\FeatureLib::forgetAll();
	}

	public function testStructureWithoutInvoicingHasNoSearch(): void {

		$this->assertEquals(0, Invoicing::model()->count(), 'le décor ne porte aucune facture électronique');

		foreach(['@/facturation-electronique/achats/', '@/facturation-electronique/ventes/'] as $path) {

			$dataView = new \stdClass();

			$this->assertEquals(\ViewAction::class, $this->executePage($path, [], $dataView), $path.' s\'affiche');
			$this->assertTrue($dataView->isInvoicingEmpty, $path.' sans facture : pas de recherche');

		}

	}

	public function testSearchWithoutResultKeepsTheSearch(): void {

		foreach(['@/facturation-electronique/achats/', '@/facturation-electronique/ventes/'] as $path) {

			$dataView = new \stdClass();

			$this->assertEquals(\ViewAction::class, $this->executePage($path, ['number' => 'Aucune facture ne porte ce numéro'], $dataView), $path.' s\'affiche');
			$this->assertTrue($dataView->cInvoicing->empty(), $path.' la recherche ne trouve rien');
			$this->assertFalse($dataView->isInvoicingEmpty, $path.' une recherche sans résultat garde sa recherche');

		}

	}

	/**
	 * Exécute la route comme le ferait le navigateur, sous l'administrateur du décor, et rend la classe de
	 * ce qu'elle lève ; sur une `ViewAction`, ce que la page passe à la vue est rendu dans `$dataView`.
	 */
	private function executePage(string $path, array $input, \stdClass &$dataView): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		// StructureLib::load() lit REQUEST('structure'), et la page lit GET()
		$request = $input + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return 'aucune action';
		} catch(\ViewAction $action) {
			$dataView = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			return \ViewAction::class;
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

}
?>
