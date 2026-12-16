<?php
namespace plant;

require_once __DIR__.'/../../../base/structure/test/PageReplayFixture.php';

/**
 * Un fournisseur posé sur une variété appartient à la structure de la variété, y compris pour un compte qui gère deux
 * structures et pourrait poster, sur une variété de l'une, le fournisseur de l'autre. La page de la variété
 * (`plant/variety`, gestes `doQuick` et `doUpdate`) est rejouée au nom de ce compte, sur une variété de B, avec un
 * fournisseur de A : la variété ressort sans fournisseur.
 *
 * Décor : le même compte administre F6 (A) et F7 (B). Variétés et fournisseurs vivent dans la base de leur structure,
 * que la transaction de la méthode couvre toutes les deux.
 *
 * Lancement : dev/test package=plant file=VarietySupplierStructure
 */
class VarietySupplierStructureTest extends PlantFixtureTest {

	use \structure\PageReplayFixture;

	const STRUCTURE = \structure\FixtureLib::F7;

	const STRUCTURE_OTHER = \structure\FixtureLib::F6;

	/** La route que `ModulePage::quick()` pose pour le module. */
	const ROUTE_QUICK = '/@module/plant/Variety/doQuick';

	const EMAIL_ADMIN = 'decor.c.admin@example.org';

	private \user\User $eUser;

	private \structure\Structure $eStructureOther;

	public function setUp(): void {

		parent::setUp();

		$this->eUser = \user\UserLib::getByEmail(self::EMAIL_ADMIN);
		$this->eStructureOther = \structure\StructureLib::getById(self::STRUCTURE_OTHER);

	}

	public function testQuickRefusesSupplierOfAnotherStructure(): void {

		foreach(['supplierSeed', 'supplierPlant'] as $property) {

			$eSupplierOther = $this->getSupplierOtherAbsentHere();

			if($eSupplierOther->empty()) {
				return;
			}

			$eVariety = $this->createVariety();

			$thrown = $this->replayPage('plant/variety', self::ROUTE_QUICK, 'POST', $this->eUser, [
				'structure' => $this->eStructure['id'],
				'id' => $eVariety['id'],
				'property' => $property,
				$property => $eSupplierOther['id'],
			]);

			$this->assertRefusedBy($thrown, ['Variety::'.$property.'.check'], 'doQuick sur '.$property);
			$this->assertSupplierEmpty($eVariety, $property, 'doQuick');

		}

	}

	public function testUpdateRefusesSupplierOfAnotherStructure(): void {

		$eSupplierOther = $this->getSupplierOtherAbsentHere();

		if($eSupplierOther->empty()) {
			return;
		}

		$eVariety = $this->createVariety();

		$thrown = $this->replayPage('plant/variety', 'doUpdate', 'POST', $this->eUser, [
			'structure' => $this->eStructure['id'],
			'id' => $eVariety['id'],
			'name' => $eVariety['name'],
			'supplierSeed' => $eSupplierOther['id'],
			'supplierPlant' => $eSupplierOther['id'],
		]);

		$this->assertRefusedBy($thrown, ['Variety::supplierSeed.check', 'Variety::supplierPlant.check'], 'doUpdate');
		$this->assertSupplierEmpty($eVariety, 'supplierSeed', 'doUpdate');
		$this->assertSupplierEmpty($eVariety, 'supplierPlant', 'doUpdate');

	}

	/** Le témoin : le fournisseur de B se pose, sans quoi les refus ci-dessus ne diraient rien du rejeu. */
	public function testQuickAcceptsSupplierOfSameStructure(): void {

		$eSupplier = new \work\Supplier([
			'name' => 'Fournisseur de B '.uniqid(),
			'structure' => $this->eStructure,
		]);

		\work\SupplierLib::create($eSupplier);

		$eVariety = $this->createVariety();

		$this->replayPage('plant/variety', self::ROUTE_QUICK, 'POST', $this->eUser, [
			'structure' => $this->eStructure['id'],
			'id' => $eVariety['id'],
			'property' => 'supplierSeed',
			'supplierSeed' => $eSupplier['id'],
		]);

		$this->connect($this->eStructure);

		$eVarietyRead = Variety::model()
			->select(['supplierSeed'])
			->whereId($eVariety['id'])
			->get();

		$this->assertTrue($eVarietyRead['supplierSeed']->is($eSupplier), 'supplierSeed de la variété de B porte le fournisseur de B après doQuick');

	}

	/** Le même geste, posté sur l'adresse de A, n'atteint pas la variété de B, rangée dans une autre base. */
	public function testQuickOnOtherStructureDoesNotReachVariety(): void {

		$eSupplierOther = $this->getSupplierOtherAbsentHere();

		if($eSupplierOther->empty()) {
			return;
		}

		$eVariety = $this->createVariety();

		$thrown = $this->replayPage('plant/variety', self::ROUTE_QUICK, 'POST', $this->eUser, [
			'structure' => $this->eStructureOther['id'],
			'id' => $eVariety['id'],
			'property' => 'supplierSeed',
			'supplierSeed' => $eSupplierOther['id'],
		]);

		$this->assertTrue($thrown instanceof \NotExistsAction, 'doQuick sur l\'adresse de A ne trouve pas la variété de B, '.get_class($thrown).' levée');
		$this->assertSupplierEmpty($eVariety, 'supplierSeed', 'doQuick sur l\'adresse de A');

	}

	/**
	 * Un fournisseur de A dont l'identifiant ne désigne aucun fournisseur dans la base de B : sans quoi le geste
	 * poserait, à bon droit, le fournisseur de B qui porte le même numéro, et le cas ne jugerait rien.
	 */
	private function getSupplierOtherAbsentHere(): \work\Supplier {

		if($this->assertDecorPresent(
			$this->eUser->notEmpty() and $this->isMember($this->eStructure) and $this->isMember($this->eStructureOther),
			self::EMAIL_ADMIN.' est membre de F6 et de F7'
		) === FALSE) {
			return new \work\Supplier();
		}

		$this->connect($this->eStructureOther);

		$eSupplier = new \work\Supplier([
			'name' => 'Fournisseur de A '.uniqid(),
			'structure' => $this->eStructureOther,
		]);

		\work\SupplierLib::create($eSupplier);

		$this->connect($this->eStructure);

		$isAbsent = \work\Supplier::model()
			->whereId($eSupplier['id'])
			->exists() === FALSE;

		if($this->assertDecorPresent($isAbsent, 'le fournisseur #'.$eSupplier['id'].' de A n\'a pas de numéro jumeau dans la base de B') === FALSE) {
			return new \work\Supplier();
		}

		return $eSupplier;

	}

	private function isMember(\structure\Structure $eStructure): bool {

		return \structure\Member::model()
			->whereStructure($eStructure)
			->whereUser($this->eUser)
			->exists();

	}

	private function connect(\structure\Structure $eStructure): void {

		\structure\Structure::resetConnected();
		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

	}

	/** Le refus vient de l'étape qui borne le fournisseur à la structure de la variété (`Variety::properties()`), et non d'un droit. */
	private function assertRefusedBy(\Throwable $thrown, array $fails, string $gesture): void {

		$this->assertTrue($thrown instanceof \FailAction, $gesture.' est refusé par un échec de saisie, '.get_class($thrown).' levée');

		if($thrown instanceof \FailAction) {

			foreach($fails as $fail) {
				$this->assertTrue($thrown->getFailWatch()->has($fail), $gesture.' lève '.$fail);
			}

		}

	}

	private function assertSupplierEmpty(Variety $eVariety, string $property, string $gesture): void {

		$this->connect($this->eStructure);

		$eVarietyRead = Variety::model()
			->select([$property])
			->whereId($eVariety['id'])
			->get();

		$this->assertTrue($eVarietyRead->notEmpty(), 'la variété #'.$eVariety['id'].' de B existe après '.$gesture);
		$this->assertTrue($eVarietyRead[$property]->empty(), $property.' de la variété de B reste vide après '.$gesture.' avec un fournisseur de A');

	}

}
?>
