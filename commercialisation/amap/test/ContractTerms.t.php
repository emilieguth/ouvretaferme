<?php
namespace amap;

/**
 * La fiche des conditions en tête d'un contrat (`ContractUi::getTerms()`), des deux côtés.
 *
 * Ce qui s'y prouve :
 * 1. côté ferme, la page compte les AMAP que la ferme livre, comme sa liste d'AMAP les lit : c'est ce
 *    qui décide si la fiche nomme l'AMAP ;
 * 2. les noms que les utilisateurs écrivent, l'AMAP, le producteur et les points de retrait, sortent
 *    échappés de la fiche, qui les pose dans des rangs qui n'échappent rien.
 *
 * Décor : `SubscriptionFixtureTest`, un contrat ouvert sur quatre semaines.
 *
 * Lancement : dev/test package=amap file=ContractTerms
 */
class ContractTermsTest extends SubscriptionFixtureTest {

	const UNSAFE_NAME = '<i onmouseover="x">Zznom</i>';
	const UNSAFE_POINT = '<i onmouseover="x">Zzpoint</i>';

	public function testTheProducerSideCountsTheAmapsItServes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(4);

		$this->connect($this->userProducer);

		$data = $this->producerData($eContract);

		$this->assertTrue($data->eProducer->offsetExists('amapsServed'), 'la page de la ferme ne compte plus les AMAP qu\'elle livre, et la fiche ne sait plus si elle doit nommer l\'AMAP');

		$served = ProducerLib::getByProducer($this->getStructure($this->structureFirst))->count();

		$this->assertTrue($served >= 1, 'témoin : la ferme du décor ne livre aucune AMAP');
		$this->assertEquals($served, $data->eProducer['amapsServed'], 'la fiche ne compte pas les AMAP que la ferme livre comme sa liste d\'AMAP');

	}

	public function testTheTermsEscapeWhatUsersWrite(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(4);

		$this->connect($this->userProducer);

		$dataProducer = $this->producerData($eContract);

		$this->connect(self::USER);

		$dataAmap = $this->viewData('ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id']);

		// Les noms se changent sur des copies : le rattachement de la ferme vient d'une collection
		// mémorisée pour le processus (`ProducerLib::getMemorizedByProducer()`), que les tests suivants
		// liraient.
		$eProducerFarm = clone $dataProducer->eProducer;
		$eProducerFarm['amap'] = clone $eProducerFarm['amap'];
		$eProducerFarm['amap']['name'] = self::UNSAFE_NAME;
		// Le rang de l'AMAP ne paraît qu'à une ferme qui en sert plusieurs.
		$eProducerFarm['amapsServed'] = 2;

		$eProducerAmap = clone $dataAmap->eProducer;
		$eProducerAmap['producer'] = clone $eProducerAmap['producer'];
		$eProducerAmap['producer']['name'] = self::UNSAFE_NAME;

		foreach([[$dataProducer, $eProducerFarm], [$dataAmap, $eProducerAmap]] as [$data, $eProducer]) {

			if($this->assertDecorPresent($data->eContract['cPoint']->notEmpty(), 'un point de retrait au calendrier de l\'AMAP') === FALSE) {
				return;
			}

			$ePoint = clone $data->eContract['cPoint']->first();
			$ePoint['name'] = self::UNSAFE_POINT;

			$eContractTerms = clone $data->eContract;
			$eContractTerms['cPoint'] = new \Collection([$ePoint['id'] => $ePoint]);

			$terms = new ContractUi()->getTerms($data->eStructure, $eProducer, $eContractTerms, $data->side);

			foreach([self::UNSAFE_NAME, self::UNSAFE_POINT] as $unsafe) {
				$this->assertFalse(str_contains($terms, $unsafe), 'la fiche du contrat, côté '.$data->side.', pose un nom saisi sans l\'échapper');
				// Témoin : sans lui, l'assertion qui précède passerait sur une fiche qui ne montre plus le nom.
				$this->assertTrue(str_contains($terms, encode($unsafe)), 'témoin : la fiche du contrat, côté '.$data->side.', ne montre plus un nom saisi');
			}

		}

	}

	/**
	 * Chaque produit de la fiche porte de quoi savoir s'il a une image : la fiche ne pose sa vignette
	 * que sur `vignette` non nulle, et une colonne absente se lit comme une image absente, sans échec.
	 */
	public function testEachProductCarriesItsVignette(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(4);

		$this->connect($this->userProducer);

		$dataProducer = $this->producerData($eContract);

		$this->connect(self::USER);

		$dataAmap = $this->viewData('ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id']);

		foreach([$dataProducer, $dataAmap] as $data) {

			if($this->assertDecorPresent($data->eContract['cContractProduct']->notEmpty(), 'un produit au contrat du décor') === FALSE) {
				return;
			}

			foreach($data->eContract['cContractProduct'] as $eContractProduct) {
				$this->assertTrue($eContractProduct['product']->offsetExists('vignette'), 'la fiche du contrat, côté '.$data->side.', ne sait pas si le produit a une image');
			}

		}

	}

	private function producerData(Contract $eContract): \stdClass {
		return $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id']);
	}

}
