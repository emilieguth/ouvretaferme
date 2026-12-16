<?php
namespace selling;

/**
 * Deux envois simultanés de la même vente d'un appareil : le second lit « pas encore de vente », puis perd
 * l'insertion sur l'unicité (marketDevice, marketSequence). `SaleLib::create()` rattrape ce doublon sans
 * lever et rend une vente sans id, que `MarketLib::createFromMarket()` relit en dehors de toute transaction.
 *
 * Ce rattrapage passe par `rollBack()`, qui remet la pile du cadriciel à zéro quel que soit l'étage : la
 * transaction de `setUp()` est annulée avec le reste, c'est ce que la classe éprouve (`CLOSED_BY_TEST`).
 * Rien ne s'écrit après ce point. Le gagnant n'est pas validé par une autre connexion, il disparaît donc
 * avec le rollback : la relecture qui le retrouve se juge en production, pas ici.
 *
 * Lancement : dev/test package=selling file=MarketDeviceDuplicate
 */
class MarketDeviceDuplicateTest extends MarketDeviceFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	const KEY = '7c1d2e3f-4a5b-4c6d-8e7f-9a0b1c2d3e4f';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	public function testSecondInsertOfTheSameSequenceIsSwallowed(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$this->takeService($eSaleMarket, self::KEY);

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => 1,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::datetime(),
		]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($eSale->exists());

		// L'envoi concurrent, arrivé jusqu'à l'insertion
		$eSaleConcurrent = new Sale($eSale->extracts([
			'structure', 'customer', 'profile', 'type', 'taxes', 'hasVat', 'deliveredAt',
			'marketParent', 'marketDevice', 'marketSequence', 'marketChainHash', 'soldAt'
		]));

		SaleLib::fillVat($eSaleConcurrent);
		SaleLib::create($eSaleConcurrent);

		$this->assertFalse($eSaleConcurrent->exists(), 'le doublon est rattrapé sans lever et ne rend pas d\'id');
		$this->assertTrue($fw->ok(), 'et ne pose aucun fail : '.json_encode($fw->get()));

	}

	/**
	 * Une insertion perdue pour une autre raison que le rejeu : le numéro de document est déjà pris. Rien
	 * n'est à relire, la vente n'existe pas, et l'API le dit par un 409 que l'appareil lit comme « à renvoyer ».
	 * Un 200 lui ferait retirer de sa file une vente qui n'a jamais été écrite.
	 */
	public function testInsertLostOnAnotherDuplicateAnswers409(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$this->takeService($eSaleMarket, self::KEY);

		$body = [
			'market' => $eSaleMarket['id'],
			'key' => self::KEY,
			'pending' => 0,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::datetime(),
		];

		$first = $this->callApi('POST', 'marketSale', body: $this->seal($eSaleMarket, $body + ['marketSequence' => 1]));
		$this->assertEquals(201, $first['status'], json_encode($first['body']));

		// Le compteur recule d'un cran : la vente suivante tire le numéro de document de la première
		$document = Sale::model()
			->whereId($first['body']['id'])
			->getValue('document');

		ConfigurationLib::updateProperty($this->eStructure, 'documentSales', $document - 1);

		$second = $this->callApi('POST', 'marketSale', body: $this->seal($eSaleMarket, $body + ['marketSequence' => 2]));

		$this->assertEquals(409, $second['status'], json_encode($second['body']));
		$this->assertEquals('market_sale_not_created', $second['body'][0]['code'] ?? NULL);

	}

}
?>
