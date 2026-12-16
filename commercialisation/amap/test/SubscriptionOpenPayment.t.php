<?php
namespace amap;

/**
 * La figure « Règlement » de la tête d'un contrat, dans le formulaire de plusieurs contrats
 * (`SubscriptionUi::getContractOpenFigures()`) : un contrat qui propose de régler en un nombre de
 * fois choisi dit ces nombres aux mots de la ligne Règlement de sa fiche
 * (`ContractUi::getRulePayment()`), et non le compte des échéances du nombre proposé d'avance, que
 * la carte cochée dessous contredirait.
 *
 * Ce qui s'y prouve :
 * 1. sous l'échéancier, en 1 ou 3 fois, le contrat que lit la figure propose ces nombres ;
 * 2. le minimum par échéance ne change pas la figure, comme sous la phrase « Règlement » du formulaire ;
 * 3. sur facture, des nombres gardés en base par le champ masqué ne se proposent pas et la facture
 *    ne pose aucune échéance ; l'échéancier sans nombre coché garde ses échéances.
 *
 * Décor : `SubscriptionFixtureTest`, huit jeudis et un contrat ouvert, à trois dates de règlement.
 *
 * Lancement : dev/test package=amap file=SubscriptionOpenPayment
 */
class SubscriptionOpenPaymentTest extends SubscriptionFixtureTest {

	public function testTheFigureSaysTheCountsOfTheContractRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContract = $this->scheduleScene([1, 3]);

		$card = $this->openCard($eContract);

		$this->assertTrue($eContract->asksPaymentCounts(), 'l\'échéancier ne propose pas de nombre de fois');
		$this->assertEquals([1, 3], $eContract['paymentCounts'], 'la figure ne lit pas les nombres proposés');
		$this->assertEquals(3, count($eContract['dueDates']), 'le décor ne pose pas trois échéances au nombre proposé d\'avance');

		$this->tune($eContract, ['paymentMin' => 250]);

		$this->assertEquals($card, $this->openCard($eContract), 'le minimum par échéance change la figure');

	}

	public function testWithoutAChoiceTheFigureKeepsCountingTheDues(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContract = $this->scheduleScene([1, 3]);

		// Le champ masqué garde les nombres en base sous un mode qui ne les propose pas
		// (`Contract::asksPaymentCounts()`).
		$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]);

		$this->openCard($eContract);

		$this->assertFalse($eContract->asksPaymentCounts(), 'la facture propose des nombres de fois');
		$this->assertEquals([], $eContract['dueDates'], 'la facture compte des échéances, alors qu\'elle n\'en pose aucune');

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentCounts' => NULL]);
		$this->openCard($eContract);

		$this->assertEquals(3, count($eContract['dueDates']), 'l\'échéancier sans nombre coché ne pose plus ses échéances');

	}

	/** Le contrat de la scène sous l'échéancier, à trois dates de règlement, en `$paymentCounts` fois. */
	private function scheduleScene(?array $paymentCounts): Contract {

		$this->connect(self::USER);

		[, $eContract, , , $cDistribution] = $this->scene();

		// Sans `build()` : le décor veut un contrat ouvert à ces dates et à ces nombres, que la marche
		// du règlement éprouve ailleurs (`SubscriptionPaymentMinimum`).
		$this->tune($eContract, [
			'paymentMode' => Contract::SCHEDULE,
			'paymentDates' => [
				$this->getDeliveryDate($this->nth($cDistribution, 0)),
				$this->getDeliveryDate($this->nth($cDistribution, 3)),
				$this->getDeliveryDate($this->nth($cDistribution, 6))
			],
			'paymentCounts' => $paymentCounts,
			'paymentMin' => NULL
		]);

		$this->connect($this->userProducer);

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$eContractRead['cMethodAccepted'] = ContractLib::getPaymentMethods($eContractRead);

		return $eContractRead;

	}

	/** Les figures de la tête du contrat, telles que la section du formulaire de plusieurs contrats les pose. */
	private function openCard(Contract $eContract): string {

		SubscriptionLib::fillEngagement(new \Collection([$eContract['id'] => $eContract]));

		return SubscriptionUi::getContractOpenFigures($eContract);

	}

}
