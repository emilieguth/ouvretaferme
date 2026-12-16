<?php
namespace shop;

/**
 * Ce que `ShareLib::create()` et `RangeLib::create()` laissent derrière elles quand la clé dupliquée
 * refuse leur insertion, **une transaction englobante ouverte**.
 *
 * Les deux méthodes ouvrent leur propre transaction et attrapent la `DuplicateException`. Une pile
 * de transactions imbriquées n'a qu'un compteur (`framework/core/Module.php:1873`) : `commit()` le
 * décrémente d'un cran, `rollBack()` le remet à zéro et annule tout, y compris ce que l'appelant
 * avait écrit avant d'entrer. Sortir du `catch` sans refermer est le troisième défaut : le compteur
 * reste un cran trop haut et le `COMMIT` de l'appelant ne part jamais.
 *
 * ⚠️ L'invariant n'est pas « la pile à zéro » : ce serait vrai sans appelant, et le cas nominal en a
 * un — `ProducerLib::restore()` et `ContractLib::publish()` ouvrent la leur avant d'appeler. Ce qui
 * se prouve ici est que la pile **revient à sa valeur d'entrée**, et que l'écriture faite par
 * l'appelant **avant** le doublon est toujours en base après, relue par une seconde requête.
 *
 * Écrit autrement, le contrôle serait vert sur une correction fausse : un `rollBack()` rend aussi
 * une pile « propre », en emportant la transaction de l'appelant avec elle.
 *
 * Lancement : dev/test package=shop file=DuplicateTransaction
 */
class DuplicateTransactionTest extends ShopSharedFixtureTest {

	/**
	 * La transaction que le harnais ouvre autour de chaque méthode (`\dev\ApiTest`) **est** l'appelant
	 * englobant : c'est exactement la position de `ProducerLib::restore()`.
	 */
	private function getTransactionStack(): int {

		// ⚠️ Le compteur est indexé par `host:port` (`framework/core/Module.php:1675`) et non par
		// module : tout le produit tient sur un seul serveur, bases de structure comprises, donc la
		// somme **est** la pile. Lire la clé sur un modèle demanderait qu'il se soit déjà connecté,
		// ce qui n'est pas vrai d'un `Xxx::model()` qu'aucune requête n'a encore servi.
		$stack = new \ReflectionProperty(\ModuleModel::class, 'dbTransactionStack')->getValue();

		return array_sum($stack);

	}

	public function testShareDuplicateKeepsCallerTransaction(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eShop = $this->createShop(TRUE);

		$stackBefore = $this->getTransactionStack();

		if($stackBefore === 0) {
			$this->assertFail('aucune transaction englobante ouverte : le cas ne prouve rien');
			return;
		}

		// L'écriture de l'appelant, faite avant le doublon : c'est elle qu'un `rollBack()` emporterait. La
		// participation est une ligne du producteur A, qui l'écrit
		$eShareKept = new Share(['shop' => $eShop, 'structure' => $this->eStructureA]);
		$this->inStructure($this->eStructureA, fn() => ShareLib::create($eShareKept));

		$duplicate = FALSE;

		try {
			$this->inStructure($this->eStructureA, fn() => ShareLib::create(new Share(['shop' => $eShop, 'structure' => $this->eStructureA])));
		} catch(\DuplicateException) {
			$duplicate = TRUE;
		}

		$this->assertTrue($duplicate, 'UNIQUE(shop, structure) ne refuse pas la seconde participation : le cas ne prouve rien');
		$this->assertEquals($stackBefore, $this->getTransactionStack(), 'la pile de transactions ne revient pas à sa valeur d\'entrée après le doublon');

		$this->assertTrue(
			Share::model()->whereId($eShareKept['id'])->exists(),
			'la participation écrite avant le doublon n\'est plus en base : la transaction de l\'appelant a été emportée'
		);

	}

	public function testRangeDuplicateKeepsCallerTransaction(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eShop = $this->createShop(TRUE);
		$eCatalog = $this->createCatalog($eShop);

		$stackBefore = $this->getTransactionStack();

		if($stackBefore === 0) {
			$this->assertFail('aucune transaction englobante ouverte : le cas ne prouve rien');
			return;
		}

		$eShareKept = new Share(['shop' => $eShop, 'structure' => $this->eStructureA]);
		$this->inStructure($this->eStructureA, fn() => ShareLib::create($eShareKept));

		RangeLib::create($this->getRange($eShop, $eCatalog));

		$fw = new \FailWatch();

		RangeLib::create($this->getRange($eShop, $eCatalog));

		$this->assertTrue($fw->has('Range::duplicate'), 'UNIQUE(shop, catalog) ne refuse pas le second rayon : le cas ne prouve rien');
		$this->assertEquals($stackBefore, $this->getTransactionStack(), 'la pile de transactions ne revient pas à sa valeur d\'entrée après le doublon');

		$this->assertTrue(
			Share::model()->whereId($eShareKept['id'])->exists(),
			'la participation écrite avant le doublon n\'est plus en base : la transaction de l\'appelant a été emportée'
		);

	}

	private function createCatalog(Shop $eShop): \catalog\Catalog {

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();

		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), [
			'name' => 'zzTest doublon '.uniqid(),
			'type' => $eShop['type'],
			'availability' => \catalog\Catalog::CUSTOM
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('catalogue refusé : '.json_encode($fw->get())));

		\catalog\CatalogLib::create($eCatalog);

		return $eCatalog;

	}

	private function getRange(Shop $eShop, \catalog\Catalog $eCatalog): Range {

		$eRange = new Range([
			'shop' => $eShop,
			'structure' => $this->eStructure,
			'department' => NULL,
			'cCatalog' => new \Collection([$eCatalog['id'] => $eCatalog]),
			'cDateAvailable' => new \Collection()
		]);

		$fw = new \FailWatch();

		$eRange->build(RangeLib::getPropertiesCreate(), [
			'catalog' => $eCatalog['id'],
			'status' => Range::AUTO,
			'datesList' => []
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('rayon refusé : '.json_encode($fw->get())));

		return $eRange;

	}

}
?>
