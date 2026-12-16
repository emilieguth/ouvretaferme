<?php
namespace plant;

/**
 * La durée de conservation d'une espèce (`Plant.storage`, lot r9 des paniers) : toujours renseignée
 * sur le référentiel partagé, NULL sur la copie d'une structure tant qu'elle suit sa référence.
 *
 * - la copie d'une structure naît à NULL, quelle que soit la durée de sa référence
 *   (`PlantLib::duplicateForStructure()`) ;
 * - la durée que suit une espèce sans réglage est celle de sa référence, et 0 pour une espèce propre
 *   (`PlantLib::getStorageDefault()`) ;
 * - la fiche de l'espèce la règle dans les deux branches de `getPropertiesUpdate()`, et l'API ne
 *   l'exige pas ;
 * - le schéma borne la valeur, et un champ vide remet la copie à NULL ;
 * - une durée proposée par l'adresse de la fiche (« Conserver plus » des paniers) remplit le champ
 *   sans rien écrire, et la fiche dit à côté la durée en place.
 *
 * Lancement : dev/test package=plant file=PlantStorage
 */
class PlantStorageTest extends PlantFixtureTest {

	public function testDuplicate(): void {

		// Une structure sans aucune espèce : l'identifiant suit le plus grand de la base, et la
		// transaction emporte les copies.
		$eStructure = new \structure\Structure([
			'id' => \structure\Structure::model()->select(['id' => new \Sql('MAX(id)', 'int')])->get()['id'] + 1000,
		]);

		$this->assertEquals(0, Plant::model()->whereStructure($eStructure)->count(), 'la structure n\'a encore aucune espèce');

		$shared = \reference\Plant::model()
			->select(['id', 'storage'])
			->getCollection(index: 'id');

		$this->assertEquals(0, $shared->find(fn(\reference\Plant $ePlant) => $ePlant['storage'] === NULL)->count(), 'le référentiel partagé porte une durée sur chaque espèce');
		$this->assertTrue($shared->find(fn(\reference\Plant $ePlant) => $ePlant['storage'] > 0)->count() > 0, 'et des durées non nulles, que la copie ne doit pas reprendre');

		PlantLib::duplicateForStructure($eStructure);

		$cPlantCopy = Plant::model()
			->select(['reference', 'storage'])
			->whereStructure($eStructure)
			->getCollection();

		$this->assertEquals($shared->count(), $cPlantCopy->count(), 'une copie par espèce partagée');

		$copied = [];

		foreach($cPlantCopy as $ePlant) {

			if($ePlant['storage'] !== NULL) {
				$copied[] = $ePlant['reference']['id'].' : '.$ePlant['storage'];
			}

		}

		$this->assertEquals([], $copied, 'durées recopiées : '.implode(', ', $copied));

	}

	public function testDefault(): void {

		$ePlantShared = $this->getPlantGlobal();

		\reference\Plant::model()->update($ePlantShared, ['storage' => 7]);

		$ePlantCopy = new Plant([
			'name' => 'Copie du décor '.uniqid(),
			'structure' => $this->eStructure,
			'reference' => $ePlantShared,
			'cycle' => Plant::ANNUAL,
		]);

		PlantLib::create($ePlantCopy);

		$this->assertEquals(7, PlantLib::getStorageDefault(PlantLib::getById($ePlantCopy['id'])), 'une copie suit la durée de sa référence');
		$this->assertEquals(0, PlantLib::getStorageDefault(PlantLib::getById($this->getPlant()['id'])), 'une espèce propre, sans référence, ne se conserve pas');

	}

	/**
	 * Le libellé dit ce que la durée mesure, le temps qu'une récolte se garde (retour,
	 * lot r23c des paniers).
	 */
	public function testLabel(): void {

		$this->assertEquals('Durée de conservation après récolte', PlantUi::p('storage')->label);

	}

	/**
	 * La durée écrite à droite du nom de l'espèce, dans le prévisionnel financier (`PlantUi::getStorageDuration()`) :
	 * rien quand elle est vide ou nulle, en semaines sous 4 semaines, en mois entiers arrondis au-delà.
	 */
	public function testDuration(): void {

		$this->assertEquals('', PlantUi::getStorageDuration(NULL), 'une durée vide ne s\'écrit pas');
		$this->assertEquals('', PlantUi::getStorageDuration(0), 'une durée nulle non plus');
		$this->assertEquals("3\u{00A0}sem.", PlantUi::getStorageDuration(3), 'sous 4 semaines, en semaines');
		$this->assertEquals('1 mois', PlantUi::getStorageDuration(4), '4 semaines font un mois');
		$this->assertEquals('2 mois', PlantUi::getStorageDuration(8), '8 semaines font deux mois');
		$this->assertEquals('12 mois', PlantUi::getStorageDuration(52), '52 semaines font douze mois');

	}

	public function testProperties(): void {

		$ePlantOwn = PlantLib::getById($this->getPlant()['id']);

		$ePlantCopy = new Plant([
			'name' => 'Copie du décor '.uniqid(),
			'structure' => $this->eStructure,
			'reference' => $this->getPlantGlobal(),
			'fqn' => 'copie-'.uniqid(),
			'cycle' => Plant::ANNUAL,
		]);

		PlantLib::create($ePlantCopy);

		$ePlantCopy = PlantLib::getById($ePlantCopy['id']);

		// La branche du propriétaire demande un membre qui gère la structure (`Plant::isOwner()`).
		$eMember = \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id')
			->where('m1.structure', $this->eStructure)
			->where('m2.admin', TRUE)
			->where('m1.status', \structure\Member::IN)
			->get();

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eMember['user']);

		$this->assertTrue($ePlantOwn->isOwner(), 'une espèce propre, que la structure possède');
		$this->assertFalse($ePlantCopy->isOwner(), 'une copie du référentiel, qu\'elle ne possède pas');

		$this->assertTrue(in_array('storage', PlantLib::getPropertiesUpdate()($ePlantOwn), TRUE), 'la fiche règle la durée d\'une espèce propre');
		$this->assertTrue(in_array('storage', PlantLib::getPropertiesUpdate()($ePlantCopy), TRUE), 'et celle d\'une copie');
		$this->assertFalse(in_array('storage', PlantLib::getPropertiesUpdate('api')($ePlantOwn), TRUE), 'l\'API ne l\'exige pas');

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	public function testBuild(): void {

		$ePlant = PlantLib::getById($this->getPlant()['id']);

		$fw = new \FailWatch();
		$ePlant->build(['storage'], ['storage' => '53']);
		$this->assertTrue($fw->has('Plant::storage.check'), 'au-delà de 52 semaines, refusée');

		$fw = new \FailWatch();
		$ePlant->build(['storage'], ['storage' => '12']);
		$this->assertTrue($fw->ok(), 'une durée dans les bornes');
		$this->assertEquals(12, $ePlant['storage']);

		$fw = new \FailWatch();
		$ePlant->build(['storage'], ['storage' => '']);
		$this->assertTrue($fw->ok(), 'un champ vide');
		$this->assertEquals(NULL, $ePlant['storage'], 'remet l\'espèce sur sa durée courante');

		$this->assertTrue(\plant\AlertUi::getError('Plant::storage.check') !== NULL, 'le refus a son message');

	}

	public function testProposed(): void {

		$ePlant = new Plant([
			'name' => 'Copie proposée '.uniqid(),
			'structure' => $this->eStructure,
			'reference' => $this->getPlantGlobal(),
			'fqn' => 'copie-'.uniqid(),
			'cycle' => Plant::ANNUAL,
		]);

		PlantLib::create($ePlant);

		$eMember = \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id')
			->where('m1.structure', $this->eStructure)
			->where('m2.admin', TRUE)
			->where('m1.status', \structure\Member::IN)
			->get();

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eMember['user']);

		try {

			$default = PlantLib::getStorageDefault(PlantLib::getById($ePlant['id']));
			$proposed = ($default === 17) ? 18 : 17;

			$ePlantForm = $this->runUpdate($ePlant, (string)$proposed);

			$this->assertTrue($ePlantForm['storageProposed'], 'une durée dans les bornes est proposée');
			$this->assertEquals($proposed, $ePlantForm['storage'], 'elle remplit le champ');
			$this->assertEquals(NULL, $ePlantForm['storageSaved'], 'la fiche garde la durée en place, ici celle de la référence');
			$this->assertEquals(NULL, Plant::model()->select(['storage'])->whereId($ePlant['id'])->get()['storage'], 'rien ne s\'écrit');

			$form = new PlantUi()->update($ePlantForm)->body;

			$this->assertEquals((string)$proposed, $this->getField($form), 'le champ porte la durée proposée');
			$this->assertTrue(str_contains($form, p("{value} semaine aujourd'hui", "{value} semaines aujourd'hui", $default)), 'la durée en place se lit à côté');

			Plant::model()->update($ePlant, ['storage' => 5]);

			$ePlantForm = $this->runUpdate($ePlant, (string)$proposed);

			$this->assertEquals(5, $ePlantForm['storageSaved'], 'une durée réglée est la durée en place');
			$this->assertTrue(str_contains(new PlantUi()->update($ePlantForm)->body, s("{value} semaines aujourd'hui", ['value' => 5])), 'et la fiche la dit');

			foreach(['53', '-1', 'abc'] as $refused) {

				$ePlantForm = $this->runUpdate($ePlant, $refused);

				$this->assertFalse($ePlantForm['storageProposed'], 'hors des bornes du schéma, rien n\'est proposé ('.$refused.')');
				$this->assertEquals('5', $this->getField(new PlantUi()->update($ePlantForm)->body), 'le champ garde la durée en place ('.$refused.')');
				$this->assertFalse(str_contains(new PlantUi()->update($ePlantForm)->body, "aujourd'hui"), 'et la fiche ne dit rien de plus ('.$refused.')');

			}

			$ePlantForm = $this->runUpdate($ePlant, NULL);

			$this->assertFalse($ePlantForm['storageProposed'], 'sans durée dans l\'adresse, la fiche d\'avant');

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	private function getField(string $form): ?string {

		return \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$form.'</body></html>', LIBXML_NOERROR)
			->querySelector('input[name="storage"]')
			?->getAttribute('value');

	}

	/** Ouvre la fiche comme le lien « Conserver plus », et rend l'espèce que la vue reçoit. */
	private function runUpdate(Plant $ePlant, ?string $storage): Plant {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'GET');

		$_GET = ['structure' => (string)$this->eStructure['id'], 'id' => (string)$ePlant['id']] + (($storage === NULL) ? [] : ['storage' => $storage]);
		$_REQUEST = $_GET;

		$getPages = new \ReflectionMethod(\Page::class, 'getPages');
		$data = new \stdClass();

		try {
			\Page::execute($getPages->invoke(NULL, 'plant/plant:update'), $data);
			throw new \LogicException('la page n\'a rien rendu');
		} catch(\ViewAction) {
			return $data->e;
		} finally {
			$_GET = [];
			$_REQUEST = [];
			$method->setValue(NULL, $methodBefore);
			\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);
			\structure\Structure::setConnected($this->eStructure);
		}

	}

}
?>
