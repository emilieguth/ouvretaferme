<?php
namespace amap;

/**
 * Un compte qui ne gère ni l'AMAP ni la ferme, ici un adhérent, trouve introuvable la page d'un rattachement, et la page
 * n'ouvre aucune structure (`ProducerLib::readByElement()`).
 *
 * Décor : la scène de `SubscriptionFixtureTest`, son contrat ouvert et la souscription signée d'un adhérent.
 *
 * Lancement : dev/test package=amap file=ProducerUpdateStranger
 */
class ProducerUpdateStrangerTest extends SubscriptionFixtureTest {

	public function testStranger(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Inconnu', $this->getUser($this->userEmployee));
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$eProducer = $this->producer($eContract);

		$this->connect($this->userEmployee);

		// Comme une requête : aucune structure ouverte, les réglages mémorisés oubliés
		\structure\Structure::resetConnected();
		\structure\StructureLib::disconnectDatabase(\Database::getPackages());
		$this->forgetSeed();

		try {
			$result = $this->renderRoute('amap/producer:update?id='.$eProducer['id']);
		} finally {
			$opened = \structure\Structure::hasConnected();
		}

		$this->assertEquals(\NotExistsAction::class, $result, 'un adhérent ouvre la page d\'un rattachement');
		$this->assertFalse($opened, 'un adhérent ouvre une structure sur la page d\'un rattachement');

	}

}
?>
