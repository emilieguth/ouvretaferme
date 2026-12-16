<?php
namespace selling;

/**
 * Pourquoi une vente n'accueille pas de ligne de plus : les quatre motifs de
 * `Sale::getCreateItemsRefusal()`, et leur accord avec la garde `acceptCreateItems()`.
 *
 * Les quatre refus se décident dans `selling`, et un appelant les nomme à l'écran : la création des
 * ventes d'une distribution d'AMAP (`amap\DistributionUi::getSaleRefusal()`). Ce qui s'y prouve est
 * que chaque refus rend sa propre constante, dans le bon ordre, et que la garde reste exactement
 * « aucun motif ».
 *
 * Aucune écriture et aucune lecture en base : les quatre refus ne lisent que l'élément.
 *
 * Lancement : dev/test package=selling file=SaleCreateItemsRefusal
 */
class SaleCreateItemsRefusalTest extends \Test {

	public function testEachRefusalNamesItself(): void {

		$this->assertEquals(
			Sale::CREATE_ITEMS_REFUSED_MARKET,
			$this->sale(Sale::SALE_MARKET, Sale::CONFIRMED)->getCreateItemsRefusal(),
			'une vente au marché ne refuse pas pour son profil'
		);

		$this->assertEquals(
			Sale::CREATE_ITEMS_REFUSED_INVOICED,
			$this->sale(Sale::SALE, Sale::CONFIRMED, new Invoice(['id' => 1]))->getCreateItemsRefusal(),
			'une vente facturée ne refuse pas pour sa facture'
		);

		$this->assertEquals(
			Sale::CREATE_ITEMS_REFUSED_STATUS,
			$this->sale(Sale::SALE, Sale::DELIVERED)->getCreateItemsRefusal(),
			'une vente livrée ne refuse pas pour son statut'
		);

		$this->assertEquals(
			Sale::CREATE_ITEMS_REFUSED_COMPOSITION_CLOSED,
			$this->sale(Sale::COMPOSITION, Sale::CONFIRMED, new Invoice(), '2000-01-01')->getCreateItemsRefusal(),
			'une composition dont le délai d\'écriture est passé ne refuse pas pour sa composition'
		);

		$this->assertEquals(
			NULL,
			$this->sale(Sale::SALE, Sale::CONFIRMED)->getCreateItemsRefusal(),
			'une vente confirmée et non facturée refuse une ligne de plus'
		);

	}

	/**
	 * La garde est exactement « aucun motif ».
	 *
	 * `ModuleApi` n'appelle que les `accept*` et lit celle-ci (`api/Sale_0_1beta.a.php`,
	 * `api/Composition_0_1beta.a.php`) : elle garde donc son `bool`, et c'est cette équivalence qui
	 * garantit que l'API et l'écran répondent sur la même règle.
	 */
	public function testTheGuardAgreesWithTheMotive(): void {

		$sales = [
			'marché' => $this->sale(Sale::SALE_MARKET, Sale::CONFIRMED),
			'facturée' => $this->sale(Sale::SALE, Sale::CONFIRMED, new Invoice(['id' => 1])),
			'livrée' => $this->sale(Sale::SALE, Sale::DELIVERED),
			'composition close' => $this->sale(Sale::COMPOSITION, Sale::CONFIRMED, new Invoice(), '2000-01-01'),
			'ouverte' => $this->sale(Sale::SALE, Sale::CONFIRMED)
		];

		$diverging = [];

		foreach($sales as $case => $eSale) {

			if($eSale->acceptCreateItems() !== ($eSale->getCreateItemsRefusal() === NULL)) {
				$diverging[] = $case;
			}

		}

		$this->assertEquals([], $diverging, 'la garde et le motif ne disent pas la même chose : '.implode(', ', $diverging));

	}

	/**
	 * Une vente qui n'existe qu'en mémoire : les quatre refus ne lisent que ces quatre propriétés, et
	 * aucune n'a besoin d'une ligne en base.
	 *
	 * `deliveredAt` est une date de livraison dont seule la composition se sert, pour dire si son délai
	 * d'écriture est passé.
	 */
	protected function sale(string $profile, string $preparationStatus, Invoice $eInvoice = new Invoice(), string $deliveredAt = '2026-01-01'): Sale {

		return new Sale([
			'profile' => $profile,
			'preparationStatus' => $preparationStatus,
			'invoice' => $eInvoice,
			'deliveredAt' => $deliveredAt,
			'overpaidAllocation' => NULL
		]);

	}

}
?>
