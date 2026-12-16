<?php
namespace amap;

/**
 * Les têtes des écrans AMAP vus de la structure qui livre (B3 L7b, chantier dashboard) : la liste
 * des AMAP, la liste des contrats sous la page d'une AMAP, la liste des contrats sous la fiche d'un
 * producteur côté collectif, les marches du tunnel d'ouverture et l'inscription d'un adhérent.
 *
 * Chacune se rend, et la liste des contrats côté collectif n'offre la création que sur une date
 * tenue. Les marches du tunnel se rendent dans `Vocabulary.t.php`. La page d'une AMAP elle-même (`HeaderUi::getAmap()`) est éprouvée dans `Producer.t.php`, et
 * la tête d'une souscription dans `Subscription.t.php`.
 *
 * Tout se monte en mémoire : ces têtes ne lisent que des identifiants et des noms, posés ici. Rien
 * n'est écrit, d'où l'absence de décor et de transaction.
 */
class ProducerHeaderTest extends \Test {

	const STRUCTURE_PRODUCER = 999999991;
	const STRUCTURE_AMAP = 999999992;
	const PRODUCER = 999999993;
	const CONTRACT = 999999994;

	public function testAmapListHead(): void {

		$this->assertTrue(new ListUi()->getTitle(new \Collection([self::PRODUCER => $this->producer()])) !== '', 'la tête des AMAP se rend');

	}

	public function testProducerContractListIsASection(): void {

		$this->assertTrue(new ContractUi()->getListTitle($this->structureProducer(), $this->producer(), 3, TRUE) !== '', 'la tête des contrats côté producteur se rend');

	}

	public function testCollectiveContractListHead(): void {

		$eProducer = $this->producer();
		$cDistributionHeld = new \Collection([1 => new Distribution(['id' => 1])]);

		$head = new ContractUi()->getAmapListTitle($this->structureAmap(), $eProducer, $cDistributionHeld, TRUE);

		$this->assertTrue(str_contains($head, ContractUi::urlCreate($this->structureAmap(), $eProducer)), 'avec une date tenue, la création n\'est pas offerte');

		$headClosed = new ContractUi()->getAmapListTitle($this->structureAmap(), $eProducer, new \Collection(), TRUE);

		$this->assertFalse(str_contains($headClosed, ContractUi::urlCreate($this->structureAmap(), $eProducer)), 'sans date tenue, la création est encore offerte');

	}

	public function testEnrollHead(): void {

		$eContract = new Contract([
			'id' => self::CONTRACT,
			'name' => 'Légumes 2026',
			'producer' => $this->producer(),
			'subscriptionEndAt' => NULL
		]);

		$this->assertTrue(new SubscriptionUi()->getEnrollHeader($this->structureProducer(), $eContract, 4, '2026-10-06', '2026-10-27') !== '', 'la tête de l\'inscription se rend');

	}

	private function structureProducer(): \structure\Structure {
		return new \structure\Structure(['id' => self::STRUCTURE_PRODUCER, 'name' => 'Ferme du Coteau']);
	}

	private function structureAmap(): \structure\Structure {
		return new \structure\Structure(['id' => self::STRUCTURE_AMAP, 'name' => 'AMAP des Vergers', 'logo' => NULL]);
	}

	private function producer(): Producer {

		return new Producer([
			'id' => self::PRODUCER,
			'producer' => $this->structureProducer(),
			'amap' => $this->structureAmap()
		]);

	}

}
?>
