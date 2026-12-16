<?php
namespace amap;

/**
 * Les cagnottes à recharger que compte chaque contrat de la liste du producteur
 * (`WalletLib::fillByProducer()`), quand une même cagnotte règle deux contrats : Lea signe les
 * légumes sur les deux premières dates de la saison et les œufs sur les trois dernières, et n'a
 * qu'une cagnotte chez le producteur. Camille, qui a crédité toute sa saison de légumes, ne compte
 * nulle part.
 *
 * 1. une cagnotte qui ne couvre pas la prochaine date compte dans le contrat qui la livre, avec son
 *    échéance, et non dans celui dont les dates sont passées et réglées ;
 * 2. une cagnotte qui laisse aussi des ventes livrées impayées compte en plus dans le contrat de ces
 *    ventes, sans échéance ;
 * 3. sans aucune date à venir, elle ne compte que dans le contrat de ces ventes, sans échéance.
 *
 * Lancement : dev/test package=amap file=WalletDueByContract
 */
class WalletDueByContractTest extends BalanceFixtureTest {

	public function testAWalletCountsInTheContractOfItsNextDateOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractEggs, $cDistribution] = $this->dueScene(credited: 25.0);

		$walletsDue = $this->walletsDue($eContract);

		$this->assertFalse(isset($walletsDue[$eContract['id']]), 'les légumes, dont les dates de Lea sont passées et réglées, comptent sa cagnotte à recharger');
		$this->assertEquals(['wallets' => 1, 'dueAt' => $this->getDeliveryDate($this->nth($cDistribution, 5))], $walletsDue[$eContractEggs['id']] ?? NULL, 'les œufs ne comptent pas la cagnotte de Lea avec leur prochaine date');

	}

	public function testUnpaidSalesCountInTheirContractWithoutDueDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractEggs, $cDistribution] = $this->dueScene(credited: 0.0);

		$walletsDue = $this->walletsDue($eContract);

		$this->assertEquals(['wallets' => 1, 'dueAt' => NULL], $walletsDue[$eContract['id']] ?? NULL, 'les légumes ne comptent pas la cagnotte de Lea, qui laisse leurs deux paniers livrés impayés, ou lui prêtent l\'échéance des œufs');
		$this->assertEquals(['wallets' => 1, 'dueAt' => $this->getDeliveryDate($this->nth($cDistribution, 5))], $walletsDue[$eContractEggs['id']] ?? NULL, 'les œufs ne comptent pas la cagnotte de Lea avec leur prochaine date');

	}

	/**
	 * Lea n'a signé que les légumes, sur les deux premières dates, sans rien créditer : sa cagnotte
	 * n'a plus de date à venir (`uncoveredAt` vide), et ses deux paniers livrés restent à régler. La
	 * lecture ne lève aucune erreur de PHP, qui la passerait en dev pour une erreur de la page.
	 */
	public function testUnpaidSalesWithoutUpcomingDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');

		$eSubscriptionLea = $this->engage($this->sceneAmap, $eContract, $this->customer($this->sceneAmap, 'Lea'), $this->sceneProduct, $this->scenePoint, $cDistribution, [$this->nth($cDistribution, 0)['id'], $this->nth($cDistribution, 1)['id']]);

		$this->credit($eSubscriptionCamille, 100.0);

		foreach([0, 1, 2] as $position) {
			$this->deliver($eContract, $this->nth($cDistribution, $position));
		}

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 2)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$errors = [];

		set_error_handler(function(int $code, string $message, string $file, int $line) use(&$errors): bool {
			$errors[] = $message.' ('.basename($file).':'.$line.')';
			return TRUE;
		});

		try {
			$walletsDue = $this->walletsDue($eContract);
		} finally {
			restore_error_handler();
		}

		$eCustomerLea = $this->customerProducerOf($eSubscriptionLea);
		$eCustomer = WalletLib::getByContracts(new \Collection([$eContract['id'] => $eContract]))[$eCustomerLea['id']] ?? new \selling\Customer();

		if($this->assertDecorPresent($eCustomer->notEmpty() and $eCustomer['due'] and $eCustomer['uncoveredAt'] === NULL, 'la cagnotte de Lea à recharger, sans date à venir') === FALSE) {
			return;
		}

		$this->assertEquals(['wallets' => 1, 'dueAt' => NULL], $walletsDue[$eContract['id']] ?? NULL, 'les légumes ne comptent pas la cagnotte de Lea, qui laisse leurs deux paniers livrés impayés');
		$this->assertEquals([], $errors, 'la lecture des cagnottes lève une erreur de PHP');

	}

	/**
	 * La saison du décor, les deux contrats de Lea, ses deux paniers de légumes livrés, puis le
	 * lendemain de la troisième date : il ne reste à Lea que les œufs à venir. `$credited` est ce que
	 * Lea a mis sur sa cagnotte avant les livraisons.
	 *
	 * Rend les légumes, les œufs et les distributions de la saison.
	 */
	private function dueScene(float $credited): array {

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');
		[$eContractEggs, $eProductEggs] = $this->secondContract($eContract);

		$eCustomerLea = $this->customer($this->sceneAmap, 'Lea');

		$eSubscriptionLea = $this->engage($this->sceneAmap, $eContract, $eCustomerLea, $this->sceneProduct, $this->scenePoint, $cDistribution, [$this->nth($cDistribution, 0)['id'], $this->nth($cDistribution, 1)['id']]);
		$eSubscriptionLeaEggs = $this->engage($this->sceneAmap, $eContractEggs, $eCustomerLea, $eProductEggs, $this->scenePoint, $cDistribution, [$this->nth($cDistribution, 5)['id'], $this->nth($cDistribution, 6)['id'], $this->nth($cDistribution, 7)['id']]);

		$this->assertEquals($this->customerProducerOf($eSubscriptionLea)['id'], $this->customerProducerOf($eSubscriptionLeaEggs)['id'], 'témoin : les deux contrats de Lea ne se règlent pas sur la même cagnotte');

		$this->credit($eSubscriptionCamille, 100.0);

		if($credited > 0.0) {
			$this->credit($eSubscriptionLea, $credited);
		}

		foreach([0, 1, 2] as $position) {
			$this->deliver($eContract, $this->nth($cDistribution, $position));
		}

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 2)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		return [$eContract, $eContractEggs, $cDistribution];

	}

	/** Ce que la liste des contrats lit des cagnottes à recharger, par contrat. */
	private function walletsDue(Contract $eContract): array {

		$eProducer = $this->producer($eContract);

		WalletLib::fillByProducer($eProducer);

		return $eProducer['walletsDueByContract'];

	}

}
?>
