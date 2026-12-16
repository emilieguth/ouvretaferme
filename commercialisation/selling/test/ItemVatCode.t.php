<?php
namespace selling;

/**
 * Couple taux / code de TVA d'une ligne de vente à sa création, ItemLib::prepareCreate().
 *
 * `vatCode` est absent de getPropertiesCreate() : il n'est jamais construit depuis le POST, et
 * une ligne créée sans lui gardait le défaut de schéma `S` quel que soit son taux. Une structure
 * assujettie qui vend un produit paramétré à 0 % produisait donc le couple (S, 0), que la norme
 * EN 16931 rejette (BR-S-05 : un code « Standard rated » exige un taux strictement positif). Le
 * refus ne se voyait qu'à l'envoi de la facture au PDP, des mois plus tard, sur une facture déjà
 * remise au client. 14 177 lignes portaient l'incohérence dans la base de dev au 01/09/2026.
 *
 * La déduction est faite à la préparation et non par un contrôle de build() parce que le
 * formulaire de création n'expose pas le code : seule l'édition d'une ligne existante le propose,
 * et là les callbacks vatCode.zero / vatCode.notZero (Item.e.php) tiennent déjà la cohérence.
 *
 * Le code retenu pour un taux nul est `E`, exonéré, et non `O`, hors du champ d'application de la
 * taxe : `O` décrit une opération que la TVA n'atteint pas, et la norme en tire trois conséquences
 * incompatibles avec une vente ordinaire d'un assujetti — la ligne ne doit porter aucun taux
 * (BR-O-05) alors que le générateur en émet toujours un, la facture ne doit pas porter le numéro de
 * TVA du vendeur (BR-O-02) alors qu'un assujetti l'affiche, et aucune autre catégorie de TVA ne
 * peut coexister sur la facture (BR-O-11, BR-O-12), ce qui exclut toute facture mixte. `E` exige au
 * contraire le numéro de TVA du vendeur (BR-E-02), demande un taux nul (BR-E-05) et se mélange aux
 * autres catégories.
 *
 * Lancement : dev/test package=selling file=ItemVatCode
 */
class ItemVatCodeTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	/**
	 * Une ligne de vente à 0 %, exonérée, telle que la redresse `perso/fixItemVatCodeAi`.
	 *
	 * Le taux et le code se posent après la création : `ItemLib::prepareCreate()` déduit le code du
	 * taux, et c'est justement cette déduction que les deux cas d'édition ne veulent pas éprouver —
	 * ils portent sur ce que l'édition d'une ligne déjà à 0 % accepte ensuite.
	 */
	private function createItemZeroRated(): Item {

		$eSale = $this->createSale();

		$cItem = $this->createItem($eSale, $this->getProduct());

		$eItem = ItemLib::getById($cItem->first()['id']);
		$eItem['vatRate'] = 0.0;
		$eItem['vatCode'] = Item::E;

		ItemLib::update($eItem, ['vatRate', 'vatCode']);

		return ItemLib::getById($eItem['id']);

	}

	/** Le cas de production : produit à « 0 % - Pas de TVA » vendu par une structure assujettie. */
	public function testZeroRateIsExempt(): void {

		$eItem = $this->prepare(hasVat: TRUE, vatRate: 0.0);

		$this->assertEquals(Item::E, $eItem['vatCode'], 'taux nul chez un assujetti : exonéré, jamais S');

	}

	/**
	 * `O` interdit le taux sur la ligne (BR-O-05), le numéro de TVA du vendeur (BR-O-02) et toute
	 * autre catégorie sur la facture (BR-O-11) : le poser ici échangerait un rejet contre un autre.
	 */
	public function testZeroRateIsNeverOutOfScope(): void {

		$this->assertTrue($this->prepare(hasVat: TRUE, vatRate: 0.0)['vatCode'] !== Item::O, 'un assujetti ne sort jamais du champ de la taxe');

	}

	public function testPositiveRateIsStandard(): void {

		foreach([2.1, 5.5, 10.0, 20.0] as $vatRate) {
			$this->assertEquals(Item::S, $this->prepare(hasVat: TRUE, vatRate: $vatRate)['vatCode'], $vatRate.' % : code standard');
		}

	}

	/**
	 * Aucun couple sorti de la préparation ne doit pouvoir être refusé par la norme : un code
	 * exonérant (Z, E, O) exige un taux nul, tout autre code un taux strictement positif.
	 */
	public function testEveryPreparedPairIsValid(): void {

		foreach([0.0, 2.1, 5.5, 10.0, 20.0] as $vatRate) {

			$eItem = $this->prepare(hasVat: TRUE, vatRate: $vatRate);
			$isExempting = in_array($eItem['vatCode'], [Item::Z, Item::E, Item::O]);

			$this->assertEquals($vatRate === 0.0, $isExempting, $vatRate.' % : le code exonérant et le taux nul vont ensemble');

		}

	}

	/** La structure non assujettie garde sa déduction, qui tient déjà compte de l'application de TVA. */
	public function testNonLiableStructureKeepsItsOwnRule(): void {

		$eItem = $this->prepare(hasVat: FALSE, vatRate: 5.5);

		$this->assertEquals(0.0, $eItem['vatRate'], 'non assujetti : le taux est ramené à zéro');
		$this->assertEquals(Item::E, $eItem['vatCode'], 'non assujetti en vente française : exempté');

	}

	/**
	 * L'édition d'une ligne à 0 % doit rester possible : le select de Item.u.php masquait `E` aux
	 * structures assujetties, si bien qu'une ligne préparée avec ce code n'aurait pas retrouvé sa
	 * valeur dans la liste, et que son enregistrement aurait buté sur vatCode.zero.
	 */
	public function testExemptCodeSurvivesAnEdit(): void {

		$eItem = $this->createItemZeroRated();

		$fw = new \FailWatch();

		$eItem->build(ItemLib::getPropertiesUpdate()($eItem), $this->getPost($eItem, Item::E), new \PropertyList('update'));

		$this->assertTrue($fw->ok(), 'un code exonérant sur une ligne à 0 % passe la validation');
		$this->assertEquals(Item::E, $eItem['vatCode'], 'le code posté est bien retenu');

	}

	/** Le garde-fou qui reste dû : le code standard sur cette même ligne doit être refusé. */
	public function testStandardCodeIsRefusedOnAZeroRatedLine(): void {

		$eItem = $this->createItemZeroRated();

		$fw = new \FailWatch();

		$eItem->build(ItemLib::getPropertiesUpdate()($eItem), $this->getPost($eItem, Item::S), new \PropertyList('update'));

		$this->assertTrue($fw->ko(), 'le code standard sur une ligne à 0 % est refusé');
		$this->assertEquals('selling\Item::vatCode.zero', $fw->getLast(), 'refusé par vatCode.zero');

	}

	/**
	 * `O` choisi à l'édition est refusé, pour la raison qui écarte déjà la préparation de ce code
	 * (testZeroRateIsNeverOutOfScope). Le formulaire le proposait : la facture #34497 de la structure
	 * 266 a été refusée le 30/09/2026 en BR-O-01, BR-O-02 et BR-O-05 sur une cagette à 0 € rangée en O.
	 */
	public function testOutOfScopeCodeIsRefusedOnALiableSale(): void {

		$eItem = $this->createItemZeroRated();

		$fw = new \FailWatch();

		$eItem->build(ItemLib::getPropertiesUpdate()($eItem), $this->getPost($eItem, Item::O), new \PropertyList('update'));

		$this->assertTrue($fw->ko(), 'le code hors champ est refusé dans une vente assujettie');
		$this->assertEquals('selling\Item::vatCode.outOfScope', $fw->getLast(), 'refusé par vatCode.outOfScope');

	}

	private function getPost(Item $eItem, string $vatCode): array {

		return [
			'id' => $eItem['id'],
			'name' => $eItem['name'],
			'additional' => $eItem['additional'],
			'locked' => $eItem['locked'],
			'origin' => $eItem['origin'],
			'organic' => $eItem['organic'],
			'qualities' => $eItem['qualities']->values(),
			'packaging' => $eItem['packaging'],
			'number' => $eItem['number'],
			'unitPrice' => $eItem['unitPrice'],
			'price' => $eItem['price'],
			'vatRate' => $eItem['vatRate'],
			'vatCode' => $vatCode,
			'accountNumber' => $eItem['accountNumber'],
		];

	}

	/**
	 * Une ligne sans taux dans une vente avec TVA compterait comme exonérée sans que personne l'ait dit :
	 * la préparation refuse, chaque chemin de vente l'ayant écartée avant (`Product::acceptVatRate()`).
	 * Sans TVA, le taux est nul et la ligne passe.
	 */
	public function testNoRateUnderVatIsRefused(): void {

		try {
			$this->prepare(hasVat: TRUE, vatRate: NULL);
			$this->assertTrue(FALSE, 'une ligne sans taux sous TVA ne se prépare pas');
		} catch(\Exception $e) {
			$this->assertEquals('Item without VAT rate in a sale with VAT', $e->getMessage());
		}

		$this->assertEquals(0.0, $this->prepare(hasVat: FALSE, vatRate: NULL)['vatRate'], 'sans TVA, le taux est nul');

	}

	private function prepare(bool $hasVat, ?float $vatRate): Item {

		$eSale = new Sale([
			'structure' => new \structure\Structure(['id' => 1]),
			'profile' => Sale::SALE,
			'type' => Sale::PRO,
			'taxes' => Sale::EXCLUDING,
			'hasVat' => $hasVat,
			'vatApplication' => Sale::NORMAL,
			'preparationStatus' => Sale::DRAFT,
			'deliveredAt' => \Clock::date(),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		$eItem = new Item([
			'sale' => $eSale,
			'product' => new \product\Product(),
			'nature' => Item::GOOD,
			'locked' => Item::PRICE,
			'unitPrice' => 10.0,
			'unitPriceInitial' => NULL,
			'number' => 1.0,
			'packaging' => NULL,
			'vatRate' => $vatRate,
		]);

		ItemLib::prepareCreate($eItem);

		return $eItem;

	}

}
?>
