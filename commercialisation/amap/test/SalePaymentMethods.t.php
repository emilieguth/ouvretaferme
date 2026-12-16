<?php
namespace amap;

/**
 * Les moyens qu'accepte une vente de distribution (`SaleLib::getPaymentMethodsAcceptedBySales()`), que
 * lisent le panneau de règlement de la vente, son écriture et le « Réglé » de la feuille.
 *
 * Ce qui s'y prouve :
 * 1. une vente n'accepte que les moyens que son contrat accepte encore, et non ceux qu'il nomme : sous
 *    la cagnotte, la carte n'en est pas un tant que le producteur n'encaisse pas la recharge par carte ;
 * 2. le mode se lit souscription par souscription : une dérogation à la cagnotte retire la carte à la
 *    seule vente de son adhérent, dans une même lecture de plusieurs ventes ;
 * 3. une vente qui réunit un contrat vidé par ce filtre et un autre contrat ferme son panneau, et le
 *    moyen de l'autre contrat posté est refusé ;
 * 4. un contrat qui ne nomme aucun moyen n'ajoute rien à la vente qu'il partage, et une vente dont
 *    aucun contrat n'en nomme reste ouverte à tous ceux de la structure.
 *
 * Décor : `SubscriptionFixtureTest`, un contrat réglé à la distribution, un second contrat du même
 * producteur au besoin, et les ventes de la première distribution. La carte de la structure
 * productrice est active et sa recharge par carte fermée, deux préalables gardés par chaque scène.
 *
 * Lancement : dev/test package=amap file=SalePaymentMethods
 */
class SalePaymentMethodsTest extends SubscriptionFixtureTest {

	public function testTheCardIsRefusedUnderTheWallet(): void {

		if($this->assertFixtures() === FALSE or $this->assertCardDecor() === FALSE) {
			return;
		}

		$scene = $this->saleScene([\payment\MethodLib::CHECK, \payment\MethodLib::CARD]);

		[$eContract, $cSale] = $scene;

		$this->assertEquals([\payment\MethodLib::CARD, \payment\MethodLib::CHECK], $this->accepted($cSale['Agathe']), 'témoin : un contrat réglé à la distribution n\'accepte pas la carte qu\'il nomme');

		// Le mode change après la vente : le passage à la cagnotte et l'ouverture des cagnottes qu'il
		// entraîne ne sont pas le sujet, seule la lecture du mode au moment du règlement l'est.
		$this->tune($eContract, ['paymentMode' => Contract::WALLET]);

		$this->assertEquals([\payment\MethodLib::CHECK], $this->accepted($cSale['Agathe']), 'la vente d\'un contrat en cagnotte accepte la carte sans recharge par carte');

	}

	public function testADerogationIsReadPerSubscription(): void {

		if($this->assertFixtures() === FALSE or $this->assertCardDecor() === FALSE) {
			return;
		}

		$scene = $this->saleScene([\payment\MethodLib::CHECK, \payment\MethodLib::CARD], derogation: Contract::WALLET);

		[, $cSale] = $scene;

		$methodsBySale = SaleLib::getPaymentMethodsAcceptedBySales($cSale);

		$this->assertEquals([\payment\MethodLib::CARD, \payment\MethodLib::CHECK], $this->fqns($methodsBySale[$cSale['Agathe']['id']]), 'la dérogation de Bruno retire la carte à la vente d\'Agathe');
		$this->assertEquals([\payment\MethodLib::CHECK], $this->fqns($methodsBySale[$cSale['Bruno']['id']]), 'la vente de Bruno, en cagnotte par dérogation, accepte la carte sans recharge par carte');

		$this->assertEquals([\payment\MethodLib::CHECK], $this->methodsOffered($cSale['Bruno']), 'le panneau de la vente de Bruno propose la carte');

	}

	public function testAContractEmptiedByTheFilterClosesTheMixedSale(): void {

		if($this->assertFixtures() === FALSE or $this->assertCardDecor() === FALSE) {
			return;
		}

		$scene = $this->saleScene([\payment\MethodLib::CARD], [\payment\MethodLib::CHECK]);

		[$eContract, $cSale] = $scene;

		$eSale = $cSale['Agathe'];

		$this->assertEquals([\payment\MethodLib::CARD, \payment\MethodLib::CHECK], $this->accepted($eSale), 'témoin : la vente des deux contrats n\'accepte pas l\'union de leurs moyens');

		$this->tune($eContract, ['paymentMode' => Contract::WALLET]);

		$this->assertEquals([], SaleLib::getPaymentMethodsAccepted($eSale), 'un contrat dont aucun moyen n\'est plus accepté laisse la vente se régler par les moyens de l\'autre');
		$this->assertEquals([], $this->methodsOffered($eSale), 'le panneau de la vente fermée propose encore un moyen');

		$eMethodCheck = \payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::CHECK);

		$this->assertEquals(
			[\FailAction::class, 'Payment::method.contract'],
			$this->executePage('selling/sale:doUpdatePaymentCollection', $this->posted($eSale, $eMethodCheck)),
			'le chèque de l\'autre contrat est accepté sur la vente fermée'
		);

		$this->assertEquals(0, \payment\Payment::model()->whereSale($eSale)->whereStatus(\payment\Payment::PAID)->count(), 'le refus a écrit un règlement');

	}

	public function testAContractNamingNoMethodDoesNotContribute(): void {

		if($this->assertFixtures() === FALSE or $this->assertCardDecor() === FALSE) {
			return;
		}

		$scene = $this->saleScene([], [\payment\MethodLib::CHECK]);

		[$eContract, $cSale, $eContractSecond] = $scene;

		$eSale = $cSale['Agathe'];

		$this->assertEquals([\payment\MethodLib::CHECK], $this->accepted($eSale), 'un contrat qui ne nomme aucun moyen ouvre la vente qu\'il partage à d\'autres moyens');

		// Le contrat vide passé à la cagnotte n'est pas filtré pour autant : il ne nomme toujours rien.
		$this->tune($eContract, ['paymentMode' => Contract::WALLET]);

		$this->assertEquals([\payment\MethodLib::CHECK], $this->accepted($eSale), 'un contrat en cagnotte qui ne nomme aucun moyen ferme la vente qu\'il partage');

		$this->tune($eContractSecond, ['paymentMethods' => []]);

		$this->assertEquals(NULL, SaleLib::getPaymentMethodsAccepted($eSale), 'une vente dont aucun contrat ne nomme de moyen est bornée');

	}

	/**
	 * Un contrat réglé à la distribution qui nomme ces moyens, la souscription signée d'Agathe, et les
	 * ventes de la première distribution, indexées par prénom. Un second jeu de moyens ajoute un second
	 * contrat du même producteur, souscrit par Agathe, dont la vente réunit alors les deux. Une
	 * dérogation ajoute Bruno au premier contrat, réglé selon ce mode.
	 *
	 * @return array{0: Contract, 1: \Collection, 2: Contract}
	 */
	private function saleScene(array $methods, ?array $methodsSecond = NULL, ?string $derogation = NULL): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$eProducer = $this->producer($eContract);

		$this->tune($eContract, ['paymentMethods' => $this->methodIds($eStructureProducer, $methods)]);

		$customers = ['Agathe' => $this->customer($eStructureAmap, 'Agathe')];

		$this->engage($eStructureAmap, $eContract, $customers['Agathe'], $eProduct, $ePoint, $cDistribution);

		$eContractSecond = new Contract();

		if($methodsSecond !== NULL) {

			$eContractSecond = $this->contract(
				$eProducer,
				$this->getDeliveryDate($this->nth($cDistribution, 0)),
				$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
			);

			$eProductSecond = $this->product();

			$this->offer($this->ownCatalog($this->shop($eStructureAmap)), $eProductSecond);
			$this->line($eContractSecond, $eProductSecond, $this->ownCatalog($this->shop($eStructureAmap)));
			$this->open($eContractSecond);
			$this->tune($eContractSecond, ['paymentMethods' => $this->methodIds($eStructureProducer, $methodsSecond)]);

			$this->connect($this->userProducer);
			$this->engage($eStructureAmap, $eContractSecond, $customers['Agathe'], $eProductSecond, $ePoint, $cDistribution);

		}

		if($derogation !== NULL) {

			$this->connect(self::USER);

			$customers['Bruno'] = $this->customer($eStructureAmap, 'Bruno');

			$this->connect($this->userProducer);

			$eSubscriptionBruno = $this->engage($eStructureAmap, $eContract, $customers['Bruno'], $eProduct, $ePoint, $cDistribution);

			$this->assertEquals(
				[\ReloadAction::class, NULL],
				$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscriptionBruno['id'], 'paymentMode' => $derogation, 'invoicing' => Contract::MONTHLY]),
				'témoin : la dérogation de Bruno est refusée'
			);

		}

		$eDistribution = DistributionLib::getById($this->nth($cDistribution, 0)['id']);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$cSale = new \Collection();

		foreach($customers as $firstName => $eCustomer) {

			$eCustomerProducer = Subscription::model()
				->select(['customerProducer'])
				->whereContract($eContract)
				->whereCustomer($eCustomer)
				->get()['customerProducer'];

			$cSale[$firstName] = \selling\Sale::model()
				->select(\selling\Sale::getSelection())
				->whereShopDate($eDistribution['shopDate'])
				->whereCustomer($eCustomerProducer)
				->get();

		}

		$this->connect($this->userProducer);

		return [$eContract, $cSale, $eContractSecond];

	}

	/**
	 * Les deux préalables des scènes : la carte active chez la structure productrice, sans laquelle son
	 * retrait sous la cagnotte ne prouverait rien, et sa recharge par carte fermée, sans quoi la carte
	 * resterait un moyen de la cagnotte.
	 */
	private function assertCardDecor(): bool {

		$eStructureProducer = $this->getStructure($this->structureFirst);
		$eMethodCard = \payment\MethodLib::getByFqn($eStructureProducer, \payment\MethodLib::CARD);

		return (
			$this->assertDecorPresent($eMethodCard->notEmpty() and $eMethodCard['status'] === \payment\Method::ACTIVE, 'la carte active de la structure productrice') and
			$this->assertDecorPresent(ContractLib::acceptWalletOnline(new Contract(['producer' => new Producer(['producer' => $eStructureProducer])])) === FALSE, 'la recharge par carte fermée chez la structure productrice')
		);

	}

	private function methodIds(\structure\Structure $eStructure, array $methods): array {
		return array_map(fn(string $fqn) => \payment\MethodLib::getByFqn($eStructure, $fqn)['id'], $methods);
	}

	/** Les moyens qu'accepte la vente, par leur fqn triés, NULL pour une vente qui n'en borne aucun. */
	private function accepted(\selling\Sale $eSale): ?array {

		$methods = SaleLib::getPaymentMethodsAccepted($eSale);

		return ($methods === NULL) ? NULL : $this->fqns($methods);

	}

	/** Des identifiants de moyens, rendus par leur fqn triés. */
	private function fqns(array $methods): array {

		$fqns = array_map(fn(int $method) => \payment\MethodLib::getById($method, ['fqn'])['fqn'], $methods);
		sort($fqns);

		return $fqns;

	}

	/** Les moyens du panneau de la vente, par leur fqn triés, tels que la route les pose. */
	private function methodsOffered(\selling\Sale $eSale): array {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('selling/sale:updatePayment', ['id' => $eSale['id']], 'GET'));

		$methods = $data->e['cPaymentMethod']->getColumn('fqn');
		sort($methods);

		return $methods;

	}

	/** Un règlement payé du montant de la vente, posté comme le panneau le poste, gabarit compris. */
	private function posted(\selling\Sale $eSale, \payment\Method $eMethod): array {

		return [
			'id' => $eSale['id'],
			'payment' => ['', ''],
			'method' => [$eMethod['id']],
			'status' => [\payment\Payment::PAID],
			'amountIncludingVat' => [$eSale['priceIncludingVat']],
			'paidAt' => [\Clock::date()]
		];

	}

}
?>
