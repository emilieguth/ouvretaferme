<?php
namespace aggregate;

/**
 * Les fermes que les projections des plantations et des récoltes lisent, par une seule sélection
 * (`PlantingProjectionLib::getStructures()`) : consentantes, actives et installées (`StructureLib::getConsenting()`),
 * créées il y a `PlantingSetting::FARM_DAYS` jours au moins, et situées dans une région ouverte de la carte. Une
 * ferme qui y entre à tort est comptée sur la carte de tout le monde dès la nuit suivante, sans rien à l'écran.
 *
 * Chaque écart est éprouvé avec son pendant retenu, sur une ferme consentante de la base de dev, dont l'âge et le
 * département sont posés dans la transaction, annulée après chaque méthode.
 *
 * Lancement : dev/test package=aggregate file=PlantingProjection
 */
class PlantingProjectionTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new PlantingModel();
	}

	/**
	 * Une ferme consentante hors du décor des tests, avec une fiche de lieu.
	 */
	private function getStructureConsenting(): \structure\Structure {

		$cStructure = \structure\StructureLib::getConsenting();

		if($cStructure->empty()) {
			return new \structure\Structure();
		}

		$eSystem = \structure\System::model()
			->select(['structure'])
			->whereStructure('IN', $cStructure)
			->whereStructure('NOT IN', \structure\StructureSetting::FIXTURE_STRUCTURES)
			->sort(['structure' => SORT_ASC])
			->get();

		return $eSystem->empty() ? new \structure\Structure() : $eSystem['structure'];

	}

	/**
	 * L'âge et le lieu d'une ferme n'ont pas de geste dans le produit : ils sont posés en base, dans la transaction.
	 */
	private function place(\structure\Structure $eStructure, int $days, string $department): void {

		\structure\Structure::model()
			->whereId($eStructure)
			->update(['createdAt' => date('Y-m-d H:i:s', \Clock::shift('-'.$days.' days'))]);

		\structure\System::model()
			->whereStructure($eStructure)
			->update(['placeDepartment' => $department]);

	}

	public function testFarmEntersAtThirtyDays(): void {

		$this->setClock('2026-11-25 12:00:00');

		$eStructure = $this->getStructureConsenting();

		if($this->assertDecorPresent($eStructure->notEmpty(), 'une ferme consentante hors du décor, avec sa fiche de lieu') === FALSE) {
			return;
		}

		$this->place($eStructure, 29, '35');

		$this->assertFalse(PlantingProjectionLib::getStructures()->offsetExists($eStructure['id']), 'une ferme de 29 jours n\'entre pas');

		$this->place($eStructure, 30, '35');

		$cStructure = PlantingProjectionLib::getStructures();

		$this->assertTrue($cStructure->offsetExists($eStructure['id']), 'une ferme de 30 jours entre');
		$this->assertEquals('35', $cStructure[$eStructure['id']]['department'], 'la ferme porte son département');

	}

	public function testOverseasFarmIsLeftOut(): void {

		$this->setClock('2026-11-25 12:00:00');

		$eStructure = $this->getStructureConsenting();

		if($this->assertDecorPresent($eStructure->notEmpty(), 'une ferme consentante hors du décor, avec sa fiche de lieu') === FALSE) {
			return;
		}

		$this->place($eStructure, 60, '974');

		$this->assertFalse(PlantingProjectionLib::getStructures()->offsetExists($eStructure['id']), 'une ferme d\'outre-mer n\'entre pas');

	}

	public function testNotConsentingOrClosedFarmIsLeftOut(): void {

		$this->setClock('2026-11-25 12:00:00');

		$eStructure = $this->getStructureConsenting();

		if($this->assertDecorPresent($eStructure->notEmpty(), 'une ferme consentante hors du décor, avec sa fiche de lieu') === FALSE) {
			return;
		}

		$this->place($eStructure, 60, '35');

		$this->assertTrue(PlantingProjectionLib::getStructures()->offsetExists($eStructure['id']), 'la ferme consentante, âgée et située entre');

		// Le refus de partage et la fermeture ont leur geste dans les paramètres de la ferme, qui écrit aussi ailleurs :
		// seule compte ici la colonne que la sélection lit.
		\structure\Structure::model()
			->whereId($eStructure)
			->update(['consentData' => FALSE]);

		$this->assertFalse(PlantingProjectionLib::getStructures()->offsetExists($eStructure['id']), 'une ferme qui ne consent pas n\'entre pas');

		\structure\Structure::model()
			->whereId($eStructure)
			->update(['consentData' => TRUE, 'status' => \structure\Structure::CLOSED]);

		$this->assertFalse(PlantingProjectionLib::getStructures()->offsetExists($eStructure['id']), 'une ferme fermée n\'entre pas');

	}

	public function testSchoolFarmIsLeftOut(): void {

		$this->setClock('2026-11-25 12:00:00');

		$eStructure = $this->getStructureConsenting();

		if($this->assertDecorPresent($eStructure->notEmpty(), 'une ferme consentante hors du décor, avec sa fiche de lieu') === FALSE) {
			return;
		}

		$this->place($eStructure, 60, '35');

		// Le type de ferme n'a pas de geste qui ne touche qu'à lui : seule compte ici la colonne que la sélection lit.
		\structure\Structure::model()
			->whereId($eStructure)
			->update(['producerType' => \structure\Structure::SCHOOL]);

		$this->assertFalse(PlantingProjectionLib::getStructures()->offsetExists($eStructure['id']), 'une ferme école n\'entre pas, ses cultures sont pédagogiques');

	}

}
?>
