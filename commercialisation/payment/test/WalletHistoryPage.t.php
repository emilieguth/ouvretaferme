<?php
namespace payment;

/**
 * L'historique de la cagnotte se pagine, sur la fiche client comme sur la page du client.
 *
 * `WalletLib::getByCustomer()` ne lisait que les vingt dernières lignes, sans pagination : les plus
 * anciennes n'apparaissaient nulle part (production, /client/20956, le 2026-12-10). La lecture compte
 * désormais toutes les lignes, et les deux historiques posent la pagination au-delà de `NUMBER`.
 *
 * Le test lit l'adresse des liens de page, qui décide de la page et de l'onglet rouverts. Aucune
 * écriture : les éléments sont construits à la main, rien ne se lit en base.
 *
 * Lancement : dev/test package=payment file=WalletHistoryPage
 */
class WalletHistoryPageTest extends \Test {

	public function testTheCustomerHistoryIsPaginated(): void {

		$eCustomer = $this->getCustomer();

		$h = new WalletUi()->getHistory($eCustomer, $this->getWallets($eCustomer, WalletLib::NUMBER + 1), 0);

		$this->assertTrue(str_contains($h, '/client/'.$eCustomer['id'].'?tab=wallet&walletPage=1'), 'une ligne de plus que la page mène à la page suivante, sur l\'onglet Cagnotte');

		$h = new WalletUi()->getHistory($eCustomer, $this->getWallets($eCustomer, WalletLib::NUMBER), 0);

		$this->assertFalse(str_contains($h, 'walletPage='), 'une page pleine ne mène à aucune autre');

	}

	public function testThePublicHistoryIsPaginated(): void {

		$eCustomer = $this->getCustomer();

		$h = new WalletUi()->getPublicHistory($this->getWallets($eCustomer, WalletLib::NUMBER + 1), 0);

		$this->assertTrue(str_contains($h, 'page=1'), 'la page du client mène aussi à la page suivante');

	}

	private function getCustomer(): \selling\Customer {

		return new \selling\Customer([
			'id' => 1,
			'structure' => new \structure\Structure(['id' => 1234]),
			'wallet' => 12.0,
			'status' => \selling\Customer::ACTIVE
		]);

	}

	/**
	 * Une page de lignes, qui en compte `$found` en tout.
	 */
	private function getWallets(\selling\Customer $eCustomer, int $found): \Collection {

		$cWallet = new \Collection([
			new Wallet([
				'id' => 1,
				'structure' => $eCustomer['structure'],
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
				'createdAt' => '2026-12-10 08:00:00',
				'createdBy' => new \user\User()
			])
		]);

		return $cWallet->setFound($found);

	}

}
?>
