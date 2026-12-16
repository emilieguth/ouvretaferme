<?php
namespace amap;

/**
 * Les adresses d'un contrat se construisent sur la structure de consultation, celle dont l'écran
 * porte l'adresse, et non sur une structure recalculée depuis le contrat.
 *
 * Ce qui s'y prouve :
 * 1. sous la structure productrice, les quatre constructeurs rendent exactement les adresses
 *    servies avant que leur premier argument ne change de sens : aucune adresse ne bouge ;
 * 2. `urlArchive()` ne dépend que du contrat et du côté, qu'il nomme à l'archivage en page entière ;
 * 3. le bouton « Ajouter un produit au contrat » de l'onglet Souscriptions et la sortie « Laisser en
 *    brouillon » de la marche 3 prennent la structure qu'on leur passe. L'épreuve passe celle de
 *    l'AMAP, qu'aucun des deux ne pourrait trouver sur le contrat : une méthode qui la recalculerait
 *    rendrait encore la structure productrice.
 *
 * Lancement : dev/test package=amap file=ContractUrl
 */
class ContractUrlTest extends SubscriptionFixtureTest {

	public function testConstructorsServeTheSameAddresses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect($this->userProducer);

		$eStructureProducer = $this->getStructure($this->structureFirst);
		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$base = '/ferme/'.$eStructureProducer['id'].'/amap/'.$eProducer['id'].'/contrats';

		$this->assertEquals($base, ContractUi::url($eStructureProducer, $eProducer));
		$this->assertEquals($base.'/creer', ContractUi::urlCreate($eStructureProducer, $eProducer));
		$this->assertEquals($base.'/creer?profile=x+y', ContractUi::urlCreate($eStructureProducer, $eProducer, 'x y'));
		$this->assertEquals('/amap/contract:archive?id='.$eContract['id'], ContractUi::urlArchive($eContract, Contract::PRODUCER));
		$this->assertEquals('/amap/contract:archive?id='.$eContract['id'].'&origin=amap', ContractUi::urlArchive($eContract, Contract::AMAP));
		$this->assertEquals($base.'/'.$eContract['id'].'/publier', ContractUi::urlPublish($eStructureProducer, $eContract));
		$this->assertEquals($base.'/'.$eContract['id'], ContractUi::urlContract($eStructureProducer, $eContract));
		$this->assertEquals($base.'/'.$eContract['id'].'/produits?success=amap%5CContract%3A%3Acreated', ContractUi::urlContract($eStructureProducer, $eContract, 'produits', 'amap\Contract::created'));

	}

	public function testScreensTakeTheStructureTheyAreGiven(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Le propriétaire : le bouton de l'onglet Souscriptions ne paraît qu'à `assertUpdate()`.
		$this->connect($this->userProducer);

		$eStructureProducer = $this->getStructure($this->structureFirst);
		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		// Ce que la page prépare avant les deux écrans, et sans quoi ils lèveraient.
		$eContract['cSubscription'] = new \Collection();
		$eContract['cContractProduct'] = new \Collection();
		$eContract['cDistribution'] = new \Collection();
		$eContract['placesLeft'] = SubscriptionLib::getPlacesLeft($eContract);
		$eContract['pointsServed'] = ProducerLib::getPointsByAmap($eProducer['amap'])->count();
		$eContract['producer']['holds'] = DistributionHolderLib::countUpcomingByProducer($eContract['producer']);

		$eStructureAmap = $eProducer['amap'];
		$this->assertTrue($eStructureAmap->is($eStructureProducer) === FALSE, 'le décor confond la structure de l\'AMAP et celle du producteur, l\'épreuve ne distinguerait rien');

		foreach([[$eStructureProducer, Contract::PRODUCER], [$eStructureAmap, Contract::AMAP]] as [$eStructure, $side]) {

			$sheet = ContractUi::urlContract($eStructure, $eContract);

			// Le bouton ouvre le panneau d'ajout, dont l'adresse porte le contrat et le côté d'où il
			// s'ouvre : la création d'un produit y ramène.
			$subscriptions = new ContractUi()->getSubscriptions($eStructure, $eContract, $side);
			$this->assertTrue(str_contains($subscriptions, 'href="'.ContractProductUi::urlCreate($eContract, $side).'"'), 'l\'onglet Souscriptions n\'ouvre pas le panneau d\'ajout sous la structure '.$eStructure['id'].' qu\'on lui passe');

			// Ce que la page pose sur le contrat avant la marche (`page/contract.p.php`, `$applyContract`).
			$eContract['cContractProductTotalNegative'] = $eContract->getProductsTotalNegative();

			$ccOffer = ContractProductLib::getOffersByContract($eContract);
			ContractProductLib::fillCandidates($eContract, $ccOffer);

			$lines = new ContractProductUi()->getTunnelLines($eStructure, $eContract, $ccOffer, ContractProductLib::getNewProduct($eContract));
			$this->assertTrue(str_contains($lines, 'href="'.$sheet.'"'), 'la marche 3 ne laisse pas en brouillon sous la structure '.$eStructure['id'].' qu\'on lui passe');

		}

	}

}
