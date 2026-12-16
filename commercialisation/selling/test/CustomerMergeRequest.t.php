<?php
namespace selling;

/**
 * Fusionner une fiche qui porte une demande d'adhésion en attente.
 *
 * La demande d'un foyer reçue avant la fusion désigne la fiche qui sera absorbée. Elle doit suivre
 * sur la fiche conservée, sans quoi l'acceptation créerait l'adhésion sur une fiche inactive que
 * plus aucun écran ne montre. C'est `CustomerMergeLib::merge()` qui la fait suivre, par
 * `\amap\MembershipRequestLib::updateCustomer()` ; `CustomerColumnSentinel` déclare la colonne,
 * ce test prouve le geste.
 *
 * Décor : l'AMAP de `\amap\SubscriptionFixtureTest`, dont la transaction est annulée à chaque
 * méthode.
 *
 * Lancement : dev/test package=selling file=CustomerMergeRequest
 */
class CustomerMergeRequestTest extends \amap\SubscriptionFixtureTest {

	public function testAWaitingRequestFollowsTheKeptFiche(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomerKept = $this->customer($eStructureAmap, 'Delphine');
		$eCustomerMerged = $this->customer($eStructureAmap, 'Delphine');
		$eCustomerOther = $this->customer($eStructureAmap, 'Gilles');

		$eMembershipRequest = $this->createRequest($eStructureAmap, $eCustomerMerged, 'zztest.delphine@example.org');
		$eMembershipRequestOther = $this->createRequest($eStructureAmap, $eCustomerOther, 'zztest.gilles@example.org');

		$fw = new \FailWatch();

		CustomerMergeLib::merge($this->reload($eCustomerKept), $this->reload($eCustomerMerged));

		$this->assertTrue($fw->ok(), 'témoin : la fusion passe');

		$this->assertEquals($eCustomerKept['id'], $this->getRequestCustomer($eMembershipRequest)['id'], 'la demande en attente suit la fiche conservée');
		$this->assertEquals($eCustomerOther['id'], $this->getRequestCustomer($eMembershipRequestOther)['id'], 'la demande d\'un autre foyer ne bouge pas');

	}

	protected function createRequest(\structure\Structure $eStructureAmap, Customer $eCustomer, string $email): \amap\MembershipRequest {

		// Sans `build()` ni `MembershipRequestLib::create()` : le décor veut une demande déjà rattachée
		// à la fiche qu'il désigne, ce que la réception ne fait que par le courriel et sur une AMAP au
		// formulaire allumé. `build()` aurait vérifié les longueurs des quatre champs du foyer, fixes ici.
		$e = new \amap\MembershipRequest([
			'amap' => $eStructureAmap,
			'firstName' => $eCustomer['firstName'],
			'lastName' => 'Test',
			'email' => $email,
			'phone' => '0639980000',
			'fields' => [],
			'amount' => NULL,
			'status' => \amap\MembershipRequest::WAITING,
			'customer' => $eCustomer
		]);

		\amap\MembershipRequest::model()->insert($e);

		return $e;

	}

	protected function getRequestCustomer(\amap\MembershipRequest $e): Customer {

		return \amap\MembershipRequest::model()
			->select(['customer'])
			->whereId($e['id'])
			->get()['customer'];

	}

	protected function reload(Customer $e): Customer {

		return Customer::model()
			->select(CustomerMergeLib::getSelection())
			->whereId($e['id'])
			->get();

	}

}
?>
