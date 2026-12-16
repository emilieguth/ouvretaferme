<?php
namespace shop;

/**
 * L'ordre des producteurs d'une boutique collective, posé par glisser-déposer (lot 7, recette 5, retour 8) :
 * `shop/:doUpdatePositions` reçoit l'ordre complet des `Share` de la boutique et le réécrit à partir de 1.
 *
 * - l'ordre posté est écrit tel quel ;
 * - un ordre qui ne nomme pas exactement les `Share` de la boutique est refusé sans rien écrire : un compte
 *   différent, un doublon, le `Share` d'une autre boutique, ou les identifiants de structure des producteurs,
 *   que `ShareLib::getByShop()` emploie comme index de sa collection (remarque 2 de l'architecte) ;
 * - le tri est réservé à qui gère la boutique : le producteur, que `doIncrementPosition` laissait passer, est
 *   refusé, comme l'écran qui ne lui montre pas la poignée.
 *
 * Lancement : dev/test package=shop file=SharePositions
 */
class SharePositionsTest extends ShopSharedFixtureTest {

	public function testOrderWritten(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eShop = $this->createSharedShop();
		[$shareA, $shareB] = $this->getShareIds($eShop);

		$this->assertEquals([$shareA => 1, $shareB => 2], $this->readPositions($eShop), 'les producteurs ne partent pas dans l\'ordre où ils ont rejoint la boutique : le cas ne prouve rien');

		$action = $this->runPositions($eShop, [$shareB, $shareA]);

		$this->assertTrue($action instanceof \VoidAction, 'l\'ordre posté par l\'administratrice n\'est pas accepté : '.get_class($action));
		$this->assertEquals([$shareA => 2, $shareB => 1], $this->readPositions($eShop), 'l\'ordre posté n\'est pas écrit');

	}

	public function testOrderRefused(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eShop = $this->createSharedShop();
		[$shareA, $shareB] = $this->getShareIds($eShop);

		$eShopOther = $this->createSharedShop();
		[$shareOther] = $this->getShareIds($eShopOther);

		$structures = [$this->eStructureA['id'], $this->eStructureB['id']];

		if(array_intersect($structures, [$shareA, $shareB]) !== []) {
			$this->assertFail('un identifiant de structure est aussi celui d\'un Share de la boutique : le refus par structure ne prouve rien');
			return;
		}

		foreach([
			'un compte différent' => [$shareA],
			'un doublon' => [$shareA, $shareA],
			'le Share d\'une autre boutique' => [$shareA, $shareOther],
			'les identifiants de structure' => $structures
		] as $case => $ids) {

			$action = $this->runPositions($eShop, $ids);

			$this->assertTrue($action instanceof \FailAction, $case.' n\'est pas refusé : '.get_class($action));

			if($action instanceof \FailAction) {
				$this->assertTrue(str_contains(json_encode($this->getFailWatch($action)->get()), 'positionsIncomplete'), $case.' n\'est pas refusé par Share::positionsIncomplete');
			}

			$this->assertEquals([$shareA => 1, $shareB => 2], $this->readPositions($eShop), $case.' écrit un ordre');

		}

		$this->assertTrue($this->runPositions($eShop, 'pas un tableau') instanceof \NotExpectedAction, 'des positions qui ne sont pas un tableau ne sont pas refusées');

	}

	public function testProducerRefused(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eShop = $this->createSharedShop();
		[$shareA, $shareB] = $this->getShareIds($eShop);

		$action = $this->runPositions($eShop, [$shareB, $shareA], $this->eUserA);

		$this->assertTrue($action instanceof \NotAllowedAction, 'le producteur n\'est pas refusé par le droit : '.get_class($action));
		$this->assertEquals([$shareA => 1, $shareB => 2], $this->readPositions($eShop), 'le refus du producteur écrit un ordre');

		// L'administratrice passe sur la même boutique : le refus tient au droit, pas à la requête
		$this->assertTrue($this->runPositions($eShop, [$shareB, $shareA]) instanceof \VoidAction, 'l\'administratrice est refusée aussi : le refus du producteur ne prouve rien');

	}

	// ---- Outils

	/** Les identifiants de `Share` de la boutique, dans l'ordre où `createSharedShop()` fait rejoindre A puis B. */
	private function getShareIds(Shop $eShop): array {

		return Share::model()
			->select('id')
			->whereShop($eShop)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->getIds();

	}

	private function readPositions(Shop $eShop): array {

		$positions = [];

		$cShare = Share::model()
			->select(['id', 'position'])
			->whereShop($eShop)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cShare as $eShare) {
			$positions[$eShare['id']] = $eShare['position'];
		}

		return $positions;

	}

	/** Exécute `shop/:doUpdatePositions` par la vraie page et rend l'action levée. */
	private function runPositions(Shop $eShop, array|string $ids, \user\User $eUser = new \user\User()): \Action {

		$this->forgetConnection();
		$this->forgetShares();

		\user\ConnectionLib::setOnline($eUser->empty() ? $this->getAdmin() : $eUser);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		// La route suit la convention package/page:action, absente des routes déclarées :
		// getCompatiblePages() ne la trouve pas, getPages() la résout
		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_POST = [
			'id' => $eShop['id'],
			'positions' => is_array($ids) ? json_encode($ids) : $ids
		];
		$_REQUEST = $_POST;

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		try {
			\Page::execute($getPages->invoke(NULL, 'shop/:doUpdatePositions'), new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			$_POST = [];
			$_REQUEST = [];
			$requestMethod->setValue(NULL, $requestMethodBefore);
			$this->forgetShares();
		}

		throw new \Exception('shop/:doUpdatePositions n\'a levé aucune action');

	}

	private function getFailWatch(\FailAction $action): \FailWatch {
		return new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
	}

	/** `ShareLib::getByShop()` garde la collection d'une boutique pour la requête : un appel suivant lirait l'ordre d'avant. */
	private function forgetShares(): void {

		foreach(new \ReflectionClass(ShareLib::class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

			if($property->getDeclaringClass()->getName() === ShareLib::class and $property->hasDefaultValue()) {
				$property->setValue(NULL, $property->getDefaultValue());
			}

		}

	}

}
?>
