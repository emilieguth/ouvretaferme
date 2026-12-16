<?php
namespace shop;

/**
 * Le succès de la création d'un point de retrait ne parle de boutiques que là où il y en a à
 * configurer : une AMAP reçoit un message sans renvoi aux boutiques, une ferme garde le sien.
 *
 * La création passe par la vraie route (`shop/point:doCreate`), donc par `build()` et `PointLib`,
 * pour l'AMAP et pour la structure productrice témoin du décor du package `amap`, dont
 * le compte `self::USER` est administrateur des deux côtés. Le message se lit dans `AlertUi::getSuccess()`,
 * comme l'écran le lit, et doit exister : un message absent passerait sinon pour un message sans
 * boutiques.
 *
 * Isolation : chaque point créé est retiré par `PointLib::delete()`, comme depuis l'écran, et même
 * quand un contrôle échoue. Pas de transaction : `TransactionSentinel` la réserve à `TransactionTest`,
 * dont ce fichier ne peut pas hériter puisqu'il hérite du décor du package `amap`.
 *
 * Lancement : dev/test package=shop file=PointCreatedAmap
 */
class PointCreatedAmapTest extends \amap\AmapFixtureTest {

	public function init(): void {

		parent::init();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	public function testCreatedMessage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$amap = $this->createPlace($this->amap);
		$farm = $this->createPlace($this->producer);

		$this->assertEquals('Point::place.createdAmap', $amap, 'l\'AMAP reçoit son propre message');
		$this->assertEquals('Point::place.created', $farm, 'la ferme garde le sien');

		$messageAmap = AlertUi::getSuccess($amap);
		$messageFarm = AlertUi::getSuccess($farm);

		if($messageAmap === NULL or $messageFarm === NULL) {
			$this->assertFail('message absent de AlertUi::getSuccess() : '.($messageAmap === NULL ? $amap : $farm));
			return;
		}

		$this->assertFalse(str_contains($messageAmap, 'boutique'), 'le message de l\'AMAP ne renvoie pas aux boutiques');
		$this->assertTrue(str_contains($messageFarm, 'boutique'), 'celui de la ferme y renvoie, ce qui prouve que la recherche sait trouver');

	}

	/** Le nom du succès levé par la création d'un point de retrait, ou la raison de l'échec */
	private function createPlace(int $structure): string {

		$name = 'zzTest point '.$structure;

		// Le point est une ligne de la structure qui le crée : la page l'écrit et le retrait le relit sous elle
		$action = $this->inStructure($this->getStructure($structure), function() use($structure, $name) {

			try {

				return $this->executePageAction('shop/point:doCreate', [
					'structure' => $structure,
					'type' => Point::PLACE,
					'name' => $name,
					'place' => 'Salle des fêtes',
					'address' => '1 place de la Mairie',
				]);

			} finally {

				$cPoint = Point::model()
					->select(['id', 'structure'])
					->whereStructure($structure)
					->whereName($name)
					->getCollection();

				foreach($cPoint as $ePoint) {
					PointLib::delete($ePoint);
				}

			}

		});

		if($action instanceof \ReloadAction === FALSE) {
			return $action === NULL ? 'aucune action' : get_class($action);
		}

		return new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action);

	}

}
?>
