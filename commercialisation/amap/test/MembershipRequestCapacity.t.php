<?php
namespace amap;

/**
 * La capacité du collectif, et les trois seules lectures que le lot J en fait (lot J).
 *
 * `Configuration::isCollectiveFull()` a ses propres cas dans `ConfigurationTest::testCollectiveFull()` :
 * capacité nulle, en dessous, à égalité, au dessus. Ce fichier ne les rejoue pas, ni la cotisation
 * que la réception fige ou tait selon la place restante, qu'éprouve
 * `MembershipRequestTest::testAFullCollectiveAsksNoAmountAndRefusesNoOne()` : il éprouve ce que les
 * pages préparent pour les écrans.
 *
 * 1. la ligne de capacité, au dessus de la file, compte les clients actifs du collectif, ceux-là
 *    mêmes que compte l'écran des adhérents ; complet ou au delà, la page marque les demandes en
 *    attente de leur ordre d'arrivée, et elles seules ;
 * 2. la colonne Cotisation, qui sépare les deux sens d'un montant nul : le collectif ne demande rien,
 *    ou la file était pleine quand la demande est arrivée ;
 * 3. la pesée de l'acceptation, qui compte le foyer qui entre vraiment : un foyer déjà client actif
 *    n'en fait entrer aucun, et une demande venue d'ailleurs en fait entrer un ;
 * 4. le panneau « Ajouter un adhérent », qui pèse le foyer saisi sur le même compte (G11-02).
 *
 * Décor : `MembershipRequestFixtureTest`, qu'il partage avec `MembershipRequestTest`. Ses réglages
 * se posent sans champ facultatif (`fields: []`) : la demande déposée ne coche pas la charte.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). Chaque méthode pose ses clients et
 * ses réglages : aucune ne dépend du nombre de foyers qu'une base rechargée aura laissé.
 *
 * Lancement : dev/test package=amap file=MembershipRequestCapacity
 */
class MembershipRequestCapacityTest extends MembershipRequestFixtureTest {

	public function testTheCapacityLineCountsWhatTheMembersScreenCounts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure, fields: []);
		$this->createCustomer($eStructure, 'Adèle', 'zztest.adele@example.org');
		$this->createCustomer($eStructure, 'Basile', 'zztest.basile@example.org');

		$households = $this->countHouseholds($eStructure);

		$this->receive($eStructure);

		// Sous une place libre, chaque demande peut entrer : la marque d'ordre d'arrivée suit l'état.
		foreach([
			[$households + 1, FALSE, 'il reste une place'],
			[$households, TRUE, 'à égalité, le collectif est complet'],
			[$households - 1, TRUE, 'en dessous, il la dépasse']
		] as [$capacity, $ranked, $case]) {

			$this->configure($eStructure, fields: [], capacity: $capacity);

			$data = $this->screenData();

			$this->assertEquals($households, $data->households, $case.' : la file ne compte pas les foyers que compte l\'écran des adhérents');
			$this->assertEquals($ranked, $data->ranked, $case.' : les demandes en attente '.($ranked ? 'portent' : 'ne portent pas').' leur ordre d\'arrivée');

		}

		$this->configure($eStructure, fields: [], capacity: $households);

		$this->assertFalse($this->screenData(MembershipRequest::ACCEPTED)->ranked, 'les demandes acceptées ne portent aucun ordre d\'arrivée, même sur un collectif complet');

	}

	public function testTheAmountColumnSeparatesTheTwoSensesOfAnEmptyAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure, fields: []);
		$this->createCustomer($eStructure, 'Adèle', 'zztest.adele@example.org');

		$households = $this->countHouseholds($eStructure);

		$this->configure($eStructure, features: ['form', 'membership'], fields: [], amount: 25.0, capacity: $households + 1);

		$this->assertEquals(25.0, $this->receive($eStructure)['amount'], 'la demande ne porte pas le tarif que le foyer a choisi');

		$this->forget($eStructure);

		$this->configure($eStructure, features: ['form', 'membership'], fields: [], amount: 25.0, capacity: $households);

		$this->assertEquals(NULL, $this->receive($eStructure)['amount'], 'la demande arrivée sur une file pleine fige un tarif');
		$this->assertTrue($this->screenData()->eConfiguration->hasMembershipPrice(), 'un collectif qui demande une cotisation ne la fera pas régler à l\'entrée');

		$this->forget($eStructure);

		$this->configure($eStructure, fields: [], amount: NULL, capacity: $households + 1);

		$this->assertEquals(NULL, $this->receive($eStructure)['amount'], 'un collectif sans cotisation n\'annonce rien non plus');
		$this->assertFalse($this->screenData()->eConfiguration->hasMembershipPrice(), 'un collectif sans cotisation la fait régler à l\'entrée');

	}

	/** La pesée de l'acceptation compte le foyer qui entre vraiment : celui qui n'a pas encore de fiche. */
	public function testTheWeighCountsTheHouseholdThatActuallyEnters(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure, fields: []);
		$this->createCustomer($eStructure, 'Adèle', 'zztest.adele@example.org');

		$this->configure($eStructure, fields: [], capacity: $this->countHouseholds($eStructure) + 1);

		$this->assertTrue($this->receive($eStructure, ['email' => 'zztest.inconnue@example.org'])['customer']->empty(), 'la demande d\'une adresse inconnue vient d\'un client connu, et ne ferait entrer personne');

		$this->forget($eStructure);

		$this->assertTrue($this->receive($eStructure, ['email' => 'zztest.adele@example.org'])['customer']->notEmpty(), 'la demande d\'un foyer déjà client ne retrouve pas sa fiche, et ferait entrer un foyer de plus');

	}

	/**
	 * Le panneau « Ajouter un adhérent » pèse le foyer saisi sur les foyers que compte l'écran des
	 * adhérents, comme l'acceptation (arbitrage, G11-02).
	 */
	public function testAddingAMemberWeighsTheMembersScreenCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure, fields: []);
		$this->createCustomer($eStructure, 'Adèle', 'zztest.adele@example.org');

		$households = $this->countHouseholds($eStructure);

		$this->configure($eStructure, fields: [], capacity: $households);

		$action = $this->executePageAction('amap/customer:create', ['structure' => $eStructure['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals($households, $data->households, 'le panneau ne pèse pas le foyer saisi sur les foyers que compte l\'écran des adhérents');

	}

	/** La file vidée entre deux réglages : lue d'abord, supprimée ensuite par le Lib, comme partout ailleurs. */
	private function forget(\structure\Structure $eStructure): void {

		foreach(MembershipRequestLib::getByAmap($eStructure, MembershipRequest::WAITING) as $eMembershipRequest) {
			MembershipRequestLib::delete($eMembershipRequest);
		}

	}

}
?>
