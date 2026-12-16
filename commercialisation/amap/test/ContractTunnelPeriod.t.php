<?php
namespace amap;

/**
 * La marche « La période » du parcours d'ouverture, qui ne demande plus que le nom et les deux
 * bornes : la clôture des souscriptions et les places se règlent à la relecture (décidé le
 * 2026-11-23).
 *
 * Ce qui s'y prouve :
 * 1. la création postée sans clôture ni places passe, et écrit le brouillon avec les deux vides ;
 * 2. la période d'un brouillon changée rejuge la clôture enregistrée contre la période postée : une
 *    clôture que le début repoussé met à plus d'un an avant lui est refusée (`early`), au bandeau
 *    puisque la marche n'a pas son champ, avec un lien vers l'option « Souscriptions » ;
 * 3. une clôture que la période changée contient reste écrite telle qu'enregistrée, et une clôture
 *    postée malgré tout sur la marche n'est pas écrite.
 *
 * Le refus d'une clôture que la période raccourcie laisse dehors (`inPeriod`) est éprouvé avec les
 * autres réglages qui dépendent de la période, dans `ContractTunnelReopenTest`.
 *
 * Décor : `SubscriptionFixtureTest`, huit jeudis de distribution tenus par le producteur et, pour les
 * cas 2 et 3, un brouillon de panier qui les couvre.
 *
 * Lancement : dev/test package=amap file=ContractTunnelPeriod
 */
class ContractTunnelPeriodTest extends SubscriptionFixtureTest {

	public function testTheCreationLeavesTheClosingAndThePlacesEmpty(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $cDistribution] = $this->held();

		$name = 'zzTest période '.uniqid();

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/contract:doCreate', [
				'producer' => $eProducer['id'],
				'name' => $name,
				'profile' => Contract::SEASON_BASKET,
				'startAt' => $this->getDeliveryDate($this->nth($cDistribution, 0)),
				'endAt' => $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
			]),
			'la création postée par la marche, sans clôture ni places, est refusée'
		);

		$eContract = Contract::model()
			->select(['subscriptionEndAt', 'places'])
			->whereProducer($eProducer)
			->whereName($name)
			->get();

		$this->assertEquals([NULL, NULL], [$eContract['subscriptionEndAt'], $eContract['places']], 'la création écrit une clôture ou des places que la marche ne demande pas');

	}

	public function testThePeriodMovedRejudgesTheStoredClosing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $cDistribution] = $this->draft();

		$first = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$second = $this->getDeliveryDate($this->nth($cDistribution, 1));

		// Moins d'un an avant la première date, plus d'un an avant la seconde.
		$closing = new \DateTimeImmutable($first)->modify('-1 year')->modify('+3 days')->format('Y-m-d');

		$this->tune($eContract, ['subscriptionEndAt' => $closing]);

		$this->assertEquals(
			[\FailAction::class, 'Contract::subscriptionEndAt.early, Contract::periodClosing'],
			$this->executePage('amap/contract:doUpdatePeriod', ['id' => $eContract['id'], 'startAt' => $second, 'endAt' => $eContract['endAt']]),
			'un début repoussé à plus d\'un an de la clôture enregistrée passe, ou le bandeau ne renvoie pas aux souscriptions'
		);

		$this->assertTrue(
			str_contains(AlertUi::getError('Contract::periodClosing')($eContract), ContractUi::urlUpdateRule($eContract, ContractLib::RULE_SUBSCRIPTIONS)),
			'le renvoi du bandeau n\'ouvre pas l\'option « Souscriptions » du contrat'
		);

		$this->assertEquals([$first, $closing], array_values(ContractLib::getById($eContract['id'], ['startAt', 'subscriptionEndAt'])->extracts(['startAt', 'subscriptionEndAt'])), 'la période refusée est écrite, ou la clôture change');

	}

	public function testTheClosingKeptIsWrittenUnchanged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $cDistribution] = $this->draft();

		$second = $this->getDeliveryDate($this->nth($cDistribution, 1));
		$third = $this->getDeliveryDate($this->nth($cDistribution, 2));

		$this->tune($eContract, ['subscriptionEndAt' => $third]);

		// La clôture postée vient d'un formulaire forgé : la marche n'a pas ce champ.
		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/contract:doUpdatePeriod', ['id' => $eContract['id'], 'startAt' => $second, 'endAt' => $eContract['endAt'], 'subscriptionEndAt' => $eContract['endAt']]),
			'une période changée qui contient la clôture enregistrée est refusée'
		);

		$this->assertEquals([$second, $third], array_values(ContractLib::getById($eContract['id'], ['startAt', 'subscriptionEndAt'])->extracts(['startAt', 'subscriptionEndAt'])), 'la période n\'est pas écrite, ou la clôture enregistrée change');

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	/**
	 * Huit jeudis de distribution sur l'AMAP du décor, tous tenus par le producteur, au nom de qui la
	 * suite se joue.
	 *
	 * @return array{0: Producer, 1: \Collection}
	 */
	private function held(): array {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);

		$this->shop($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 8);

		$eProducer = $this->link($this->structureFirst);

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistribution);

		$this->connect($this->userProducer);

		return [$eProducer, $cDistribution];

	}

	/**
	 * Un brouillon de panier sur toutes les dates tenues.
	 *
	 * @return array{0: Contract, 1: \Collection}
	 */
	private function draft(): array {

		[$eProducer, $cDistribution] = $this->held();

		$this->connect(self::USER);

		$eContract = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->connect($this->userProducer);

		return [$eContract, $cDistribution];

	}

}
?>
