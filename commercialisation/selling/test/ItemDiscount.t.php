<?php
namespace selling;

/**
 * Édition d'un article dont on ne modifie que la remise.
 *
 * `unitPriceDiscount` est un champ de formulaire virtuel : il n'existe pas sur le modèle Item.
 * Le callback `unitPriceDiscount.setValue` (Item.e.php) le convertit en deux vraies colonnes —
 * `unitPriceInitial` reçoit le prix catalogue, `unitPrice` reçoit le prix remisé — et
 * ItemLib::update() retire le nom virtuel de $properties (sinon `select('unitPriceDiscount')`
 * planterait) en le remplaçant par `unitPriceInitial`.
 *
 * Le fichier posait sa remise sur un article de la base de développement, et se contentait d'un
 * `assertPass()` quand cet article avait disparu : un rechargement de la base le rendait donc vert
 * sans rien avoir éprouvé. Il pose désormais sa vente et son article par le décor du catalogue.
 *
 * Lancement : dev/test package=selling file=ItemDiscount
 */
class ItemDiscountTest extends \catalog\CatalogFixtureTest {

	/** Le prix catalogue de l'article du décor : c'est lui que `unitPriceInitial` doit recevoir. */
	private const UNIT_PRICE = 3.32;

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	/** Un article de vente au prix catalogue, relu avec la sélection que l'édition attend. */
	private function createItemForDiscount(): Item {

		$eSale = $this->createSale();

		$cItem = $this->createItem($eSale, $this->getProduct(), number: 2.0, unitPrice: self::UNIT_PRICE);

		return ItemLib::getById($cItem->first()['id']);

	}

	public function testUpdateDiscountOnly(): void {

		foreach([Item::PRICE, Item::NUMBER, Item::UNIT_PRICE] as $locked) {
			$this->assertDiscountApplied($locked, '1.50', 1.5);
		}

	}

	/**
	 * Un prix remisé à 0 € (article offert) est une remise comme une autre : "0" ne doit pas
	 * être confondu avec « pas de remise ». Verrouillage sur le montant uniquement — sur la
	 * quantité, un prix unitaire nul est refusé (division par zéro, cf. unitPrice.division).
	 */
	public function testUpdateDiscountToZero(): void {

		foreach([Item::PRICE, Item::UNIT_PRICE] as $locked) {
			$this->assertDiscountApplied($locked, '0', 0.0);
		}

	}

	/** Verrouillage sur la quantité : un prix remisé nul ferait une division par zéro dans
	 *  preparePricing(). Doit être refusé proprement par unitPriceDiscount.division, pas exploser. */
	public function testUpdateDiscountToZeroLockedOnNumber(): void {

		$eItem = $this->createItemForDiscount();

		$fw = new \FailWatch();

		$eItem->build(
			ItemLib::getPropertiesUpdate()($eItem),
			$this->getPost($eItem, Item::NUMBER, '0', '0'),
			new \PropertyList('update')
		);

		$this->assertTrue($fw->ko(), 'quantité verrouillée + prix remisé nul : refusé');
		$this->assertEquals('selling\Item::unitPriceDiscount.division', $fw->getLast(), 'refusé par unitPriceDiscount.division');

	}

	/**
	 * Une vente ordinaire garde le prix remisé négatif, qu'elle emploie pour un retour ou un article offert : la règle
	 * unitPriceDiscount.negative ne vaut que pour la caisse (MarketSaleLock::testNegativeDiscountIsRefusedAtTheCash()).
	 */
	public function testUpdateDiscountNegativeKeptOnASale(): void {

		$this->assertDiscountApplied(Item::PRICE, '-1', -1.0);

	}

	private function assertDiscountApplied(string $locked, string $discountPosted, float $discountExpected): void {

		$eItem = $this->createItemForDiscount();

		$properties = ItemLib::getPropertiesUpdate()($eItem);
		$post = $this->getPost($eItem, $locked, $discountPosted, (string)round($discountExpected * $eItem['number'], 2));

		$fw = new \FailWatch();

		$eItem->build($properties, $post, new \PropertyList('update'));

		$this->assertTrue($fw->ok(), $locked.' : build sans erreur');

		ItemLib::update($eItem, $properties);

		$eItemUpdated = ItemLib::getById($eItem['id']);

		$this->assertEquals($discountExpected, $eItemUpdated['unitPrice'], $locked.'/'.$discountPosted.' : unitPrice reçoit le prix remisé');
		$this->assertEquals(self::UNIT_PRICE, $eItemUpdated['unitPriceInitial'], $locked.'/'.$discountPosted.' : unitPriceInitial reçoit le prix catalogue');

	}

	/**
	 * Le formulaire pré-remplit unitPrice avec unitPriceInitial et unitPriceDiscount avec unitPrice
	 * (cf. Item.u.php, describer de unitPrice). Ici seule la remise change.
	 */
	private function getPost(Item $eItem, string $locked, string $discount, string $price): array {

		return [
			'id' => $eItem['id'],
			'name' => $eItem['name'],
			'additional' => $eItem['additional'],
			'locked' => $locked,
			'origin' => $eItem['origin'],
			'organic' => $eItem['organic'],
			'qualities' => $eItem['qualities']->values(),
			'packaging' => $eItem['packaging'],
			'number' => $eItem['number'],
			'unitPrice' => (string)self::UNIT_PRICE,
			'unitPriceDiscount' => $discount,
			'price' => $price,
			'vatRate' => $eItem['vatRate'],
			'vatCode' => $eItem['vatCode'],
			'accountNumber' => $eItem['accountNumber'],
		];

	}

}
?>
