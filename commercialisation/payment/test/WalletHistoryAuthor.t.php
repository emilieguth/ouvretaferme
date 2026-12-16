<?php
namespace payment;

/**
 * Une ligne de cagnotte sans auteur s'affiche dans l'historique du client.
 *
 * `createdBy` est nullable (`payment.yml`) : une ligne écrite sans personne connectée, par un avis de
 * paiement ou une tâche planifiée, n'a pas d'auteur. L'historique nommait l'auteur de chaque ligne sans
 * le vérifier, et la fiche du client levait « Properties firstName, lastName of Element user\User are
 * not set » (production, /client/3516, le 2026-11-11).
 *
 * Aucune écriture : les éléments sont construits à la main, rien ne se lit en base.
 *
 * Lancement : dev/test package=payment file=WalletHistoryAuthor
 */
class WalletHistoryAuthorTest extends \Test {

	public function testAWalletLineWithoutAuthorIsShown(): void {

		$eStructure = new \structure\Structure(['id' => 1234]);

		$eCustomer = new \selling\Customer([
			'id' => 1,
			'structure' => $eStructure,
			'wallet' => 12.0
		]);

		$cWallet = new \Collection([
			new Wallet([
				'id' => 1,
				'structure' => $eStructure,
				'customer' => $eCustomer,
				'source' => Wallet::IN_MANUAL,
				'amount' => 12.0,
				'balance' => 12.0,
				'payment' => new Payment(),
				'sale' => new \selling\Sale(),
				'invoice' => new \selling\Invoice(),
				'accountNumber' => NULL,
				'description' => NULL,
				'accountingHash' => NULL,
				'createdAt' => '2026-11-11 08:00:00',
				'createdBy' => new \user\User()
			])
		]);

		$h = new WalletUi()->getHistory($eCustomer, $cWallet, 0);

		$this->assertEquals(1, substr_count($h, 'wallet-item-name'), 'la ligne sans auteur est rendue');

	}

}
?>
