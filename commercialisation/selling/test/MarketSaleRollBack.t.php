<?php
namespace selling;

/**
 * Une vente de caisse ouverte en ligne nait avec son règlement par défaut, et les deux disparaissent ensemble
 * quand elle ne peut pas être gardée (chantier caisse, lot L1c) : son numéro de document est déjà pris, ou son
 * marché a été clôturé entre l'affichage et l'insertion. Le vendeur lit alors un refus. La clôture de nuit, elle,
 * passe au marché suivant quand l'un d'eux lève.
 *
 * Ces trois sorties passent par `rollBack()`, qui remet la pile du cadriciel à zéro quel que soit l'étage : la
 * transaction de `setUp()` est annulée avec le reste, décor compris (`CLOSED_BY_TEST`). Chaque cas prend donc
 * ses comptes sur la structure avant de créer son décor, et ne fait plus que lire après le refus.
 *
 * Lancement : dev/test package=selling file=MarketSaleRollBack
 */
class MarketSaleRollBackTest extends \catalog\CatalogFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	private \payment\Method $eMethodDefault;

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/**
	 * La structure du décor n'a pas de mode de règlement par défaut en caisse, et sans lui la création en ligne
	 * n'écrit aucun règlement : compter les règlements ne prouverait rien. Il est posé en base dans la transaction
	 * du test, qui l'annule avec le reste du décor.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->eMethodDefault = \payment\MethodLib::getForMarket($this->eStructure, new Customer())->first();

		ConfigurationLib::updateProperty($this->eStructure, 'marketSalePaymentMethod', new \payment\Method(['id' => $this->eMethodDefault['id']]));

	}

	/** Les ventes de caisse et les règlements de la structure : ce qu'un refus ne doit pas faire grandir. */
	private function countWritten(): array {

		return [
			'ventes' => Sale::model()
				->whereStructure($this->eStructure)
				->whereProfile(Sale::SALE_MARKET)
				->count(),
			'règlements' => \payment\Payment::model()
				->whereStructure($this->eStructure)
				->count(),
		];

	}

	/** Un marché ouvert dont la prochaine vente tirera un numéro de document déjà pris. */
	private function openMarketWithDocumentTaken(): Sale {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket($eSaleMarket);

		$this->assertTrue($fw->ok(), 'vente du décor refusée : '.$fw);

		// Sans le Lib : aucun geste du produit ne renumérote une vente. Elle prend le numéro que le compteur
		// rendra à la suivante, sans que le compteur de la structure soit touché
		Sale::model()->update($eSale, ['document' => $eSale['document'] + 1]);

		return SaleLib::getById($eSaleMarket['id']);

	}

	public function testOnlineSaleIsBornWithItsDefaultPayment(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket($eSaleMarket);

		$this->assertTrue($fw->ok(), (string)$fw);

		$cPayment = \payment\Payment::model()
			->select(['method', 'status', 'amountIncludingVat'])
			->whereSale($eSale)
			->getCollection();

		$this->assertEquals(1, $cPayment->count(), 'un règlement nait avec la vente');
		$this->assertEquals($this->eMethodDefault['id'], $cPayment->first()['method']['id']);
		$this->assertEquals(\payment\Payment::NOT_PAID, $cPayment->first()['status']);
		$this->assertEquals(0.0, $cPayment->first()['amountIncludingVat']);
		$this->assertFalse($eSale['replayed']);

	}

	public function testOnlineSaleNotInsertedIsRefused(): void {

		$written = $this->countWritten();

		$eSaleMarket = $this->openMarketWithDocumentTaken();

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket($eSaleMarket);

		$this->assertTrue($eSale->empty(), 'aucune vente n\'est rendue');
		$this->assertTrue($fw->has('Sale::market.createOnline'), (string)$fw);
		$this->assertEquals(1, $fw->count());
		$this->assertFalse(Sale::model()->inTransaction(), 'plus rien n\'est ouvert');
		$this->assertEquals($written, $this->countWritten(), 'ni vente ni règlement ne reste');

	}

	public function testOnlineSaleNotInsertedAnswers409(): void {

		$written = $this->countWritten();

		$eSaleMarket = $this->openMarketWithDocumentTaken();

		$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']]);

		$this->assertEquals(409, $response['status'], json_encode($response['body']));
		$this->assertEquals('market_sale_not_created', $response['body'][0]['code'] ?? NULL);
		$this->assertEquals($written, $this->countWritten(), 'ni vente ni règlement ne reste');

	}

	/** Le marché que la page a chargé vend encore, celui de la base est clos : seule la lecture verrouillante le dit. */
	public function testOnlineSaleOnAMarketClosedMeanwhileIsRefused(): void {

		$written = $this->countWritten();

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		// Sans le Lib : `MarketLib::close()` clôt le marché en entier, quand le cas ne veut que la ligne que la
		// création relit sous verrou
		Sale::model()->update(new Sale(['id' => $eSaleMarket['id']]), ['preparationStatus' => Sale::DELIVERED]);

		$this->assertTrue($eSaleMarket->isMarketSelling(), 'l\'élément de la page croit le marché ouvert');

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket($eSaleMarket);

		$this->assertTrue($eSale->empty(), 'aucune vente n\'est rendue');
		$this->assertTrue($fw->has('Sale::canNotSell'), (string)$fw);
		$this->assertEquals(1, $fw->count());
		$this->assertFalse(Sale::model()->inTransaction(), 'plus rien n\'est ouvert');
		$this->assertEquals($written, $this->countWritten(), 'ni vente ni règlement ne reste');

	}

	/** Un marché sans sa structure fait lever la clôture avant toute écriture : le suivant est quand même tenté. */
	public function testExpiredMarketThatThrowsDoesNotStopTheNextOnes(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$traces = [];

		set_error_handler(function(int $level, string $message) use (&$traces): bool {
			$traces[] = $message;
			return TRUE;
		});

		try {

			MarketLib::closeExpiredCollection(new \Collection([
				new Sale(['id' => $eSaleMarket['id'], 'preparationStatus' => Sale::SELLING]),
				new Sale(['id' => $eSaleMarket['id'] + 1, 'preparationStatus' => Sale::SELLING]),
			]));

		} finally {
			restore_error_handler();
		}

		$this->assertEquals(2, count($traces), 'chaque marché laisse sa trace : '.json_encode($traces));
		$this->assertTrue(str_contains($traces[0], '#'.$eSaleMarket['id'].' '), $traces[0]);
		$this->assertEquals(1, preg_match('/sur une erreur [A-Za-z\\\\]+ en \\/.+\\.php:[0-9]+ : /', $traces[0]), 'la trace dit la classe de l\'exception, son fichier et sa ligne : '.$traces[0]);
		$this->assertTrue(str_contains($traces[1], '#'.($eSaleMarket['id'] + 1).' '), $traces[1]);
		$this->assertFalse(Sale::model()->inTransaction(), 'plus rien n\'est ouvert pour le marché suivant');

	}

}
?>
