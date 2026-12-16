<?php
namespace selling;

/**
 * Le client du collectif d'une vente faite sur une boutique partagée (`Sale.sharedCustomer`), posé
 * par l'étape `shopDate` de `Sale::properties()` (I1, morceau 0a).
 *
 * L'étape retrouve la fiche du client chez la structure de la boutique par son compte. Un client
 * sans compte n'a rien qui l'y relie : `whereUser()` sur un compte vide devenait `user IS NULL`, et la
 * vente recevait la première fiche sans compte de la structure, celle d'une autre personne. Mesuré en
 * dev le 03/10 : 43 des 59 ventes d'AMAP portaient ainsi la fiche 76759.
 *
 * Ce qui s'y prouve :
 * 1. un client sans compte ne reçoit aucune fiche du collectif, et non celle d'un autre ;
 * 2. un client avec compte reçoit la fiche que son compte a chez la structure de la boutique.
 *
 * Le chemin des AMAP, qui connaît la fiche de l'adhérent par sa souscription et la repose après le
 * `build()`, est éprouvé par `amap/test/Sale.t.php` (`testEachSaleCarriesItsOwnMemberAsSharedCustomer`).
 *
 * Décor : `\amap\SubscriptionFixtureTest`, dont la boutique du collectif est partagée et dont le
 * producteur de la scène (`structureFirst`) fait partie du partage.
 *
 * Lancement : dev/test package=selling file=SaleSharedCustomer
 */
class SaleSharedCustomerTest extends \amap\SubscriptionFixtureTest {

	public function testACustomerWithoutAccountGetsNoSharedCustomer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, , , $ePoint, $cDistribution] = $this->scene();

		// Une fiche sans compte chez le collectif, celle que l'ancienne requête rendait à tort.
		$eCustomerAmap = $this->customer($eStructureAmap, 'Témoin');

		$this->assertTrue($eCustomerAmap['user']->empty(), 'témoin : la fiche du collectif a un compte');

		$eCustomer = $this->customer($this->getStructure($this->structureFirst), 'Noé');

		$this->assertTrue($eCustomer['user']->empty(), 'témoin : le client du producteur a un compte');

		$eSale = $this->build($eCustomer, $ePoint, $this->nth($cDistribution, 0));

		$this->assertTrue($eSale['shopShared'], 'témoin : la vente n\'est pas faite sur une boutique partagée');
		$this->assertTrue($eSale['sharedCustomer']->empty(), 'un client sans compte reçoit une fiche du collectif, qui n\'est pas la sienne');

	}

	public function testACustomerWithAccountGetsItsOwnSharedCustomer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, , , $ePoint, $cDistribution] = $this->scene();

		$eUser = $this->getUser(self::USER);

		// Une fiche par compte et par structure : celle du collectif se reprend si le décor l'a déjà.
		$eCustomerAmap = CustomerLib::getByUserAndStructure($eUser, $eStructureAmap);

		if($eCustomerAmap->empty()) {
			$eCustomerAmap = $this->customer($eStructureAmap, 'Compte', $eUser);
		}

		$eStructure = $this->getStructure($this->structureFirst);

		$eCustomer = CustomerLib::getByUserAndStructure($eUser, $eStructure);

		if($eCustomer->empty()) {
			$eCustomer = $this->customer($eStructure, 'Compte', $eUser);
		}

		$eSale = $this->build($eCustomer, $ePoint, $this->nth($cDistribution, 0));

		$this->assertEquals($eCustomerAmap['id'], $eSale['sharedCustomer']['id'], 'un client avec compte ne reçoit pas sa fiche du collectif');

	}

	private function build(Customer $eCustomer, \shop\Point $ePoint, \amap\Distribution $eDistribution): Sale {

		$eSale = new Sale([
			'structure' => $this->getStructure($this->structureFirst),
			'profile' => Sale::SALE,
			'shopPoint' => $ePoint
		]);

		$fw = new \FailWatch();

		// Sous la structure de la vente, comme la tâche des ventes d'AMAP qui l'ouvre avant de construire
		$this->inStructure($eSale['structure'], fn() => $eSale->build(SaleLib::getPropertiesCreate()($eSale), [
			'customer' => $eCustomer['id'],
			'shopDate' => $eDistribution['shopDate']['id'],
			'deliveredAt' => $this->getDeliveryDate($eDistribution),
			'preparationStatus' => Sale::CONFIRMED
		], new \PropertyList('create')));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('vente refusée : '.json_encode($fw->get())));

		return $eSale;

	}

}
?>
