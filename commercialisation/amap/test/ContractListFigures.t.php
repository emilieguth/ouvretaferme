<?php
namespace amap;

/**
 * Le centre de la fiche d'un contrat sur la page Contrats : ce qu'il a signé et livré, lus pour toute
 * la page (`BalanceLib::fillAmountsByContracts()`).
 *
 * 1. chaque contrat publié porte les sommes du bilan (`BalanceLib::getByContract()`), les siennes et
 *    non celles d'un autre contrat du même producteur, côté producteur comme côté collectif ;
 * 2. un brouillon n'a pas de montant ;
 * 3. un contrat publié sans adhérent n'a rien signé ;
 * 4. la lecture coûte autant de requêtes pour un contrat que pour deux.
 *
 * Décor : `BalanceFixtureTest`, deux contrats du même producteur sur la saison de huit semaines à
 * 12,50 €, deux adhérents sur le premier et un sur le second, la première date livrée, l'horloge le
 * lendemain.
 *
 * Lancement : dev/test package=amap file=ContractListFigures
 */
class ContractListFiguresTest extends BalanceFixtureTest {

	public function testEachContractCarriesItsBalanceFigures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractSecond, $eContractDraft] = $this->figuresScene();

		foreach([Contract::PRODUCER, Contract::AMAP] as $side) {

			$data = $this->readList($eContract, $side);

			foreach([$eContract, $eContractSecond] as $eContractBalance) {

				$figures = BalanceLib::getByContract(ContractLib::getById($eContractBalance['id'], Contract::getSelection()), wallets: FALSE)['figures'];
				$eContractRead = $data->cContract[$eContractBalance['id']];

				$this->assertEquals($figures['signed'], $eContractRead['signed'], 'côté '.$side.', le signé du contrat '.$eContractBalance['name'].' n\'est pas celui de son bilan');
				$this->assertEquals($figures['deliveredAmount'], $eContractRead['deliveredAmount'], 'côté '.$side.', le livré du contrat '.$eContractBalance['name'].' n\'est pas celui de son bilan');

			}

			// Témoins : huit paniers à 12,50 € signés par adhérent, le premier livré.
			$this->assertEquals([200.0, 25.0], [$data->cContract[$eContract['id']]['signed'], $data->cContract[$eContract['id']]['deliveredAmount']], 'côté '.$side.', le premier contrat ne porte pas ses deux adhérents');
			$this->assertEquals([100.0, 12.5], [$data->cContract[$eContractSecond['id']]['signed'], $data->cContract[$eContractSecond['id']]['deliveredAmount']], 'côté '.$side.', le second contrat ne porte pas son seul adhérent');

			$this->assertEquals(NULL, $data->cContract[$eContractDraft['id']]['signed'], 'côté '.$side.', le brouillon a un montant signé');

		}

	}

	public function testAContractWithoutSubscriberSignsNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene();

		$data = $this->readList($eContract, Contract::PRODUCER);

		$this->assertEquals([0.0, 0.0], [$data->cContract[$eContract['id']]['signed'], $data->cContract[$eContract['id']]['deliveredAmount']], 'le contrat publié sans adhérent a des montants');

	}

	public function testTheAmountsCostTheSameForOneOrTwoContracts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractSecond] = $this->figuresScene();

		$read = fn(array $contracts) => new \Collection(array_combine(
			array_map(fn(Contract $e) => $e['id'], $contracts),
			array_map(fn(Contract $e) => ContractLib::getById($e['id'], Contract::getSelection()), $contracts)
		));

		$cContractOne = $read([$eContract]);
		$cContractTwo = $read([$eContract, $eContractSecond]);

		$one = $this->countQueries(fn() => BalanceLib::fillAmountsByContracts($cContractOne));
		$two = $this->countQueries(fn() => BalanceLib::fillAmountsByContracts($cContractTwo));

		$this->assertTrue($one > 0, 'témoin : la lecture d\'un contrat ne fait aucune requête');
		$this->assertEquals($one, $two, 'la lecture des montants coûte une requête de plus par contrat');

	}

	/**
	 * Le contrat de la saison avec Agathe et Basile, un second contrat du même producteur avec Chloé,
	 * un brouillon, la première date livrée et l'horloge le lendemain.
	 */
	private function figuresScene(): array {

		[$eContract, , $cDistribution] = $this->closeScene('Agathe');

		$this->engageOther($eContract, $cDistribution, 'Basile');

		[$eContractSecond, $eProductSecond] = $this->secondContract($eContract);

		$this->engage($this->sceneAmap, $eContractSecond, $this->customer($this->sceneAmap, 'Chloe'), $eProductSecond, $this->scenePoint, $cDistribution);

		$eContractDraft = $this->contract($this->producer($eContract), $this->day(200), $this->day(300));

		$this->deliver($eContract, $this->nth($cDistribution, 0));

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 0)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		return [$eContract, $eContractSecond, $eContractDraft];

	}

	/**
	 * La page telle que la route la prépare, connecté comme qui la lit de ce côté. Les rattachements
	 * sont mémoïsés par processus (`ProducerLib::getMemorizedByProducer()`) : la remise à zéro fait
	 * relire ce que le décor vient d'écrire.
	 */
	private function readList(Contract $eContract, string $side): \stdClass {

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$this->connect(match($side) {
			Contract::PRODUCER => $this->userProducer,
			Contract::AMAP => self::USER
		});

		$url = match($side) {
			Contract::PRODUCER => 'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats',
			Contract::AMAP => 'ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/contrats'
		};

		$action = $this->executePageAction($url, [], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la page Contrats ne s\'ouvre pas sur '.$url);

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

}
?>
