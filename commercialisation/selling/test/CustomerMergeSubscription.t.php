<?php
namespace selling;

/**
 * Fusionner une fiche qui porte des souscriptions d'AMAP.
 *
 * Une souscription désigne un foyer par trois colonnes : `customer` (l'adhérent), `customerProducer`
 * (la fiche du même foyer chez le producteur) et `customerSecond` (le second adhérent). La fusion doit
 * faire suivre les trois sur la fiche conservée, par `\amap\SubscriptionLib::updateCustomer()`, sans
 * quoi la souscription reste sur une fiche inactive que plus aucun écran ne montre.
 *
 * La branche qui ne se lit pas d'un coup d'œil est celle où les deux fiches fusionnées se
 * rejoignent sur une même souscription : le second adhérent devient alors le premier, et
 * `customerSecond` retombe à vide plutôt que de nommer deux fois le même foyer.
 *
 * `customer` et `customerSecond` sont des fiches du collectif, `customerProducer` une fiche chez le
 * producteur : une fusion ne réunit que deux fiches d'une même structure, il en faut donc une de
 * chaque côté.
 *
 * Décor : `\amap\SubscriptionFixtureTest`. Les souscriptions sont signées par le chemin du produit
 * (`engage()`), sur le contrat ouvert de la scène, et la transaction est annulée à chaque méthode.
 *
 * Lancement : dev/test package=selling file=CustomerMergeSubscription
 */
class CustomerMergeSubscriptionTest extends \amap\SubscriptionFixtureTest {

	public function testTheMemberColumnsFollowTheKeptFiche(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomerKept = $this->customer($eStructureAmap, 'Delphine');
		$eCustomerMerged = $this->customer($eStructureAmap, 'Delphine');
		$eCustomerOther = $this->customer($eStructureAmap, 'Gilles');

		$eSubscriptionMerged = $this->engageWith($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerMerged, $eCustomerOther);
		$eSubscriptionSecond = $this->engageWith($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerOther, $eCustomerMerged);
		$eSubscriptionJoined = $this->engageWith($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerKept, $eCustomerMerged);
		$eSubscriptionUntouched = $this->engageWith($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $eCustomerOther, new Customer());

		$this->merge($eCustomerKept, $eCustomerMerged);

		$eSubscription = $this->getSubscription($eSubscriptionMerged);
		$this->assertEquals($eCustomerKept['id'], $eSubscription['customer']['id'], 'l\'adhérent d\'une souscription suit la fiche conservée');
		$this->assertEquals($eCustomerOther['id'], $eSubscription['customerSecond']['id'], 'le second adhérent d\'un autre foyer ne bouge pas');

		$eSubscription = $this->getSubscription($eSubscriptionSecond);
		$this->assertEquals($eCustomerOther['id'], $eSubscription['customer']['id'], 'l\'adhérent d\'un autre foyer ne bouge pas');
		$this->assertEquals($eCustomerKept['id'], $eSubscription['customerSecond']['id'], 'le second adhérent suit la fiche conservée');

		$eSubscription = $this->getSubscription($eSubscriptionJoined);
		$this->assertEquals($eCustomerKept['id'], $eSubscription['customer']['id'], 'l\'adhérent conservé reste le premier');
		$this->assertTrue($eSubscription['customerSecond']->empty(), 'le second adhérent ne retombe pas à vide quand il rejoint le premier');

		$eSubscription = $this->getSubscription($eSubscriptionUntouched);
		$this->assertEquals($eCustomerOther['id'], $eSubscription['customer']['id'], 'une souscription sans lien avec la fusion bouge');
		$this->assertTrue($eSubscription['customerSecond']->empty(), 'un second adhérent apparaît sur une souscription sans lien avec la fusion');

	}

	public function testTheProducerFicheFollowsTheKeptFiche(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscriptionKept = $this->engageWith($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $this->customer($eStructureAmap, 'Delphine'), new Customer());
		$eSubscriptionMerged = $this->engageWith($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $this->customer($eStructureAmap, 'Delphine'), new Customer());

		$eCustomerProducerKept = $this->getSubscription($eSubscriptionKept)['customerProducer'];
		$eCustomerProducerMerged = $this->getSubscription($eSubscriptionMerged)['customerProducer'];

		$this->assertTrue($eCustomerProducerKept->is($eCustomerProducerMerged) === FALSE, 'témoin : les deux foyers ont la même fiche chez le producteur');

		$this->merge($eCustomerProducerKept, $eCustomerProducerMerged);

		$this->assertEquals($eCustomerProducerKept['id'], $this->getSubscription($eSubscriptionMerged)['customerProducer']['id'], 'la fiche chez le producteur suit la fiche conservée');
		$this->assertEquals($eCustomerProducerKept['id'], $this->getSubscription($eSubscriptionKept)['customerProducer']['id'], 'la fiche conservée chez le producteur a bougé');

	}

	/** La souscription signée d'un adhérent, avec son second adhérent s'il en a un. */
	protected function engageWith(\structure\Structure $eStructureAmap, \amap\Contract $eContract, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution, Customer $eCustomer, Customer $eCustomerSecond): \amap\Subscription {

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());
		$input['customerSecond'] = $eCustomerSecond->empty() ? '' : $eCustomerSecond['id'];

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);

		\amap\SubscriptionLib::sign($eSubscription, $this->consent());

		return $eSubscription;

	}

	/** La fusion au nom de l'administrateur du collectif, qui doit passer. */
	protected function merge(Customer $eCustomerKept, Customer $eCustomerMerged): void {

		$this->connect(self::USER);

		$fw = new \FailWatch();

		CustomerMergeLib::merge($this->reload($eCustomerKept), $this->reload($eCustomerMerged));

		$this->assertTrue($fw->ok(), 'témoin : la fusion passe');

	}

	protected function getSubscription(\amap\Subscription $e): \amap\Subscription {

		return \amap\Subscription::model()
			->select(['customer', 'customerProducer', 'customerSecond'])
			->whereId($e['id'])
			->get();

	}

	protected function reload(Customer $e): Customer {

		return Customer::model()
			->select(CustomerMergeLib::getSelection())
			->whereId($e['id'])
			->get();

	}

}
?>
