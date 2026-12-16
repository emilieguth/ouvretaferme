<?php
namespace catalog;

/**
 * Les limitations d'une offre, telles que la liste des produits d'une livraison les affiche
 * (`OfferUi::getLimits()`). Demandé le 19/09 : « faut afficher les limitations sur cette page comme
 * sur le catalogue, actuellement elles sont cachées ». Deux trous : une offre réservée ou interdite
 * à un seul groupe de clients ne disait rien, la liste de clients vide suffisant à taire la ligne,
 * et une mise en avant au libellé libre (`Offer::CUSTOM`) ne s'affichait pas.
 *
 * Rendu seul, sans base : l'offre et ses listes se construisent en mémoire.
 *
 * Lancement : dev/test package=product file=OfferLimits
 */
class OfferLimitsTest extends \Test {

	public function testGroupOnly(): void {

		$eCustomerGroup = new \selling\CustomerGroup(['id' => 1, 'name' => 'Épiceries', 'color' => '#000000']);
		$cCustomerGroup = new \Collection([1 => $eCustomerGroup]);

		$hOnly = $this->render($this->createOffer(['limitGroups' => [1]]), $cCustomerGroup);
		$this->assertTrue(str_contains($hOnly, '/selling/customerGroup:get?id=1'), 'une offre réservée à un seul groupe ne le dit pas');

		$hExclude = $this->render($this->createOffer(['excludeGroups' => [1]]), $cCustomerGroup);
		$this->assertTrue(str_contains($hExclude, '/selling/customerGroup:get?id=1'), 'une offre interdite à un seul groupe ne le dit pas');

		$this->assertTrue($hOnly !== $hExclude, 'une offre réservée à un groupe et une offre interdite à ce groupe disent la même chose');

	}

	public function testCustomPromotion(): void {

		$h = $this->render($this->createOffer(['promotion' => Offer::CUSTOM, 'promotionCustom' => 'Récolte du jour']), new \Collection());
		$this->assertTrue(str_contains($h, 'Récolte du jour'), 'une mise en avant au libellé libre ne s\'affiche pas');

	}

	private function createOffer(array $values): Offer {

		return new Offer($values + [
			'promotion' => Offer::NONE,
			'promotionCustom' => NULL,
			'packaging' => NULL,
			'limitMin' => NULL,
			'limitMax' => NULL,
			'limitCustomers' => [],
			'limitGroups' => [],
			'excludeCustomers' => [],
			'excludeGroups' => [],
			'limitStartAt' => NULL,
			'limitEndAt' => NULL,
		]);

	}

	private function render(Offer $eOffer, \Collection $cCustomerGroup): string {

		$method = new \ReflectionMethod(OfferUi::class, 'getLimits');

		return $method->invoke(new OfferUi(), $eOffer, new \Collection(), $cCustomerGroup, TRUE);

	}

}
?>
