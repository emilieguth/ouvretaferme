<?php
namespace selling;

/**
 * La saisie d'une vente à plusieurs clients se ferme comme la saisie d'une vente seule.
 *
 * `sale:create` et `sale:doCreate` passent par `SalePage`, qui demande `canCreate` puis `acceptCreate`
 * (`Sale::acceptCreate()` : une identité légale et une TVA renseignée). `sale:createCollection` et
 * `sale:doCreateCollection` sont des routes d'une `Page` simple, qui ne demandaient que `canCreate` :
 * une structure dont la TVA n'est pas renseignée y ouvrait le panneau et y écrivait des ventes par une
 * adresse saisie à la main, alors que tous les boutons qui y mènent se cachent derrière `assertCreate()`.
 *
 * La structure du test perd sa réponse sur la TVA dans la transaction, comme `structure/test/VatConfigured`
 * le fait pour F3.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=SaleCollectionAccept
 */
class SaleCollectionAcceptTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/**
	 * La TVA laissée sans réponse, ce que la structure peut faire en n'ouvrant jamais le formulaire. Écrite sans
	 * `build()`, que le test n'éprouve pas : il pose l'état d'une structure qui n'a pas encore répondu.
	 */
	private function unanswerVat(): \structure\Structure {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => NULL]);

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();

		// La configuration se mémoïse par structure dans le processus : chaque statique reprend sa valeur de départ,
		// comme dans `structure/test/RoleLearning`.
		foreach(new \ReflectionClass(\structure\ConfigurationLib::class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {
			if($property->hasDefaultValue()) {
				$property->setValue(NULL, $property->getDefaultValue());
			}
		}

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$this->assertFalse(new Sale(['structure' => $eStructure])->acceptCreate(), 'prémisse : la structure ne crée plus de vente');

		return $eStructure;

	}

	/** L'action que lève la route, ou `aucune action`. */
	private function executePage(string $path, array $input, string $method): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = match($method) {
			'GET' => [$input, [], $input],
			'POST' => [[], $input, $input]
		};

		$level = ob_get_level();
		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			while(ob_get_level() > $level) {
				ob_end_clean();
			}
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	public function testCollectionClosedWithoutVat(): void {

		$eCustomer = $this->getCustomer();

		$this->assertEquals(\ViewAction::class, $this->executePage('selling/sale:createCollection', ['structure' => $this->eStructure['id'], 'customer' => $eCustomer['id']], 'GET'), 'prémisse : la TVA renseignée, le panneau s\'ouvre');

		$this->unanswerVat();

		$count = Sale::model()->whereStructure($this->eStructure)->count();

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('selling/sale:createCollection', ['structure' => $this->eStructure['id'], 'customer' => $eCustomer['id']], 'GET'), 'le panneau de la vente à plusieurs clients est refusé');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('selling/sale:doCreateCollection', [
			'structure' => $this->eStructure['id'],
			'customers' => [$eCustomer['id']],
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => Sale::CONFIRMED,
		], 'POST'), 'la vente postée est refusée');

		$this->assertEquals($count, Sale::model()->whereStructure($this->eStructure)->count(), 'aucune vente n\'est écrite');

	}

}
