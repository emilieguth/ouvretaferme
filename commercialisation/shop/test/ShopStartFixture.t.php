<?php
namespace shop;

/**
 * Le décor commun des tests de la mise en route (`/shop/:doStart`) : l'envoi du parcours tel que le
 * formulaire le poste, et la page exécutée comme par une requête. Abstraite, donc ignorée par
 * `TestLib::run()`.
 */
abstract class ShopStartFixtureTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ShopModel();
	}

	public function setUp(): void {

		parent::setUp();

		// La page valide `canCreate` sur un membre qui gère la structure de référence.
		\user\ConnectionLib::setOnline($this->getAdmin());

	}

	protected function runPage(array $input): \Action {

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		// `shop/:doStart` suit la convention package/page:action et ne figure pas dans les routes
		// déclarées : getCompatiblePages() ne la trouve pas, getPages() la résout.
		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_POST = $input;
		$_REQUEST = $input;

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		try {
			\Page::execute($getPages->invoke(NULL, 'shop/:doStart'), new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			$_POST = [];
			$_REQUEST = [];
			$requestMethod->setValue(NULL, $requestMethodBefore);
		}

		throw new \Exception('doStart n\'a levé aucune action');

	}

	/** Un point de retrait de la structure du test, posé dans sa transaction quand elle n'a aucun mode actif. */
	protected function requirePoint(): void {

		if(PointLib::getByStructure($this->eStructure)->empty()) {
			$this->createPoint();
		}

	}

	protected function createPoint(): Point {

		$ePoint = new Point([
			'structure' => $this->eStructure,
			'name' => 'Point de la mise en route '.uniqid(),
			'type' => Point::PLACE,
			'status' => Point::ACTIVE,
		]);

		// Sans build() : il jugerait le nom, le lieu, l'adresse et les créneaux que saisit le gérant ; le test pose un mode complet et éprouve son usage, pas sa saisie
		PointLib::create($ePoint);

		return $ePoint;

	}

	/** L'envoi du parcours tel que le formulaire le poste, pour une boutique personnelle de la structure de référence. */
	protected function getInput(string $fqn, array $input = []): array {

		// Sans mode actif, c'est le parcours qui en crée un (`getPointInput()`) : un cas qui ne le
		// demande pas reçoit un point de retrait posé dans sa transaction.
		if(array_key_exists('pointCreate', $input) === FALSE) {
			$this->requirePoint();
		}

		$points = [];
		PointLib::getByStructure($this->eStructure)->map(function(Point $ePoint) use(&$points) {
			$points[] = $ePoint['id'];
		}, depth: 2);

		$deliveryDate = date('Y-m-d', strtotime('+10 days'));

		return $input + [
			'structure' => $this->eStructure['id'],
			'shared' => '0',
			'source' => 'date-direct',
			'date' => '1',
			'name' => 'Boutique mise en route',
			'fqn' => $fqn,
			'email' => '',
			'type' => Shop::PRIVATE,
			'continuous' => '0',
			'deliveryDate' => $deliveryDate,
			'orderStartAt' => date('Y-m-d', strtotime('+2 days')).'T08:00',
			'orderEndAt' => date('Y-m-d', strtotime('+8 days')).'T20:00',
			'hasPoint' => '1',
			'points' => $points,
		];

	}

	protected function getShopByFqn(string $fqn): Shop {

		return Shop::model()
			->select(['id', 'shared', 'status'])
			->whereFqn($fqn)
			->get();

	}

	/**
	 * La structure de référence privée de ses modes, le temps de la transaction du test : ils passent
	 * en supprimés, ce qui est l'état d'une structure dont les modes ont servi puis ont été retirés, et
	 * leurs noms restent pris.
	 */
	protected function withoutPoints(): array {

		// `PointLib::delete()` efface pour de bon un mode qu'aucune date ni vente ne cite, et son nom se
		// libère : une mise en route qui les coche tous les fait servir avant qu'ils passent en supprimés.
		$action = $this->runPage($this->getInput('test-start-points-'.uniqid()));
		$this->assertEquals(\RedirectAction::class, get_class($action), 'la mise en route qui fait servir les modes a été refusée');

		$cPoint = Point::model()
			->select(['id', 'structure', 'name'])
			->whereStructure($this->eStructure)
			->whereStatus(Point::ACTIVE)
			->getCollection();

		foreach($cPoint as $ePoint) {
			PointLib::delete($ePoint);
		}

		$this->assertTrue(PointLib::getByStructure($this->eStructure)->empty(), 'la structure de référence garde un mode actif');

		return $cPoint->getColumn('name');

	}

	protected function getPointInput(string $fqn, array $input = []): array {

		$input = $this->getInput($fqn, $input + [
			'pointCreate' => [Point::PLACE],
			'point' => [
				'name' => ['place-0' => 'Point mise en route '.uniqid()],
				'place' => ['place-0' => 'Saint-Alban'],
				'address' => ['place-0' => '12 rue des Augustins'],
			],
		]);

		unset($input['points']);

		return $input;

	}

}
