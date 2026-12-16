<?php
namespace journal;

/**
 * replaceAccountingHash() réécrit des tables de la base commune, où un hash de groupe d'écritures
 * n'est unique que borné par sa structure. Le remplacement fait dans une structure ne doit pas
 * atteindre la ligne d'une autre structure qui porterait le même hash.
 *
 * Lancement : dev/test package=journal file=ReplaceAccountingHash
 */
class ReplaceAccountingHashTest extends \bank\BankFixtureTest {

	public function testReplaceStaysInTheConnectedStructure(): void {

		$eSale = $this->createSaleIn(\structure\FixtureLib::F2);
		$eSaleOther = $this->createSaleIn(\structure\FixtureLib::F3);

		// La structure de la première vente tient lieu de structure connectée, le temps du remplacement. Les tables de
		// la base de structure ne portent pas le hash, tiré au hasard, et n'ont rien à réécrire.
		$eStructureDecor = \structure\Structure::getConnected();
		\structure\Structure::setConnected($eSale['structure']);

		$hash = OperationLib::generateHash();
		$hashNew = OperationLib::generateHash();

		// Sans SaleLib : le cas pose le même hash dans deux structures, ce que le produit ne fait pas,
		// pour éprouver la borne de structure de la réécriture
		\selling\Sale::model()->whereId('IN', [$eSale['id'], $eSaleOther['id']])->update(['accountingHash' => $hash]);

		OperationLib::replaceAccountingHash($hash, $hashNew);

		\structure\Structure::setConnected($eStructureDecor);

		$this->assertEquals($hashNew, \selling\Sale::model()->whereId($eSale)->getValue('accountingHash'), 'la vente de la structure connectée suit le hash');
		$this->assertEquals($hash, \selling\Sale::model()->whereId($eSaleOther)->getValue('accountingHash'), 'la vente de l\'autre structure garde le sien');

	}

	/**
	 * Une vente d'une autre structure du décor que celle du test, posée dans la transaction de la méthode : une
	 * installation neuve n'en porte pas hors de la structure du test. Par le modèle, sans `SaleLib::create()` ni
	 * `build()` : la réécriture ne lit de la vente que sa structure et son hash, et `SaleLib::create()` ouvrirait la
	 * base de cette structure.
	 */
	private function createSaleIn(int $structure): \selling\Sale {

		$eSale = new \selling\Sale([
			'structure' => new \structure\Structure(['id' => $structure]),
			'profile' => \selling\Sale::SALE,
			'taxes' => \selling\Sale::INCLUDING,
			'type' => \selling\Customer::PRIVATE,
			'hasVat' => TRUE,
			'priceExcludingVat' => 10.0,
			'priceIncludingVat' => 10.55,
			'preparationStatus' => \selling\Sale::DELIVERED,
			'deliveredAt' => \Clock::date(),
		]);

		\selling\Sale::model()->insert($eSale);

		return $eSale;

	}

}
?>
