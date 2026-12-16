<?php
namespace pass;

/**
 * Décor des tests d'un abonnement réglé par la cagnotte : une offre COUNT de six livraisons à 30 €, soit une part de
 * 5 € par livraison, la cagnotte du client du décor créditée au montant voulu, et la structure du décor ouverte au
 * package le temps de chaque geste, comme une route l'est (`runOpen()`).
 *
 * Isolation : la transaction de la méthode, annulée en tearDown().
 */
abstract class WalletFixtureTest extends PassFixtureTest {

	const TODAY = '2026-12-05';

	protected function createWalletOffer(array $input = []): Offer {
		return $this->createOffer($input + ['type' => Offer::COUNT, 'deliveries' => 6, 'paymentMode' => Offer::WALLET]);
	}

	protected function subscribeWallet(Offer $eOffer, \selling\Customer $eCustomer = new \selling\Customer()): Pass {
		return $this->runOpen(fn() => $this->subscribe($eOffer, ['startAt' => NULL], $eCustomer));
	}

	/**
	 * Un crédit de la cagnotte, comme le menu « Créditer » l'écrit, qui notifie `walletCreated` et rattrape les parts
	 * dues sur la structure ouverte.
	 */
	protected function credit(float $amount, \selling\Customer $eCustomer = new \selling\Customer()): void {

		if($eCustomer->empty()) {
			$eCustomer = $this->getCustomer();
		}

		// Sans `build()`, qui vérifierait le montant positif et le libellé du formulaire de crédit : le décor veut un
		// solde exact, et le crédit n'est pas ce que ces tests éprouvent. `create()` ouvre la cagnotte à sa première ligne.
		$this->runOpen(fn() => \payment\WalletLib::create(new \payment\Wallet([
			'customer' => $eCustomer,
			'structure' => $this->eStructure,
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => round($amount, 2),
			'description' => 'Crédit du décor',
			'createdAt' => \Clock::datetime()
		])));

	}

	protected function balance(\selling\Customer $eCustomer = new \selling\Customer()): float {

		if($eCustomer->empty()) {
			$eCustomer = $this->getCustomer();
		}

		return round((float)\selling\Customer::model()
			->select('wallet')
			->whereId($eCustomer)
			->get()['wallet'], 2);

	}

	// Le réglé de la souscription, par les règlements payés de sa vente
	protected function paid(Pass $ePass): float {

		return round(\payment\Payment::model()
			->select(['id', 'amountIncludingVat'])
			->whereSale($ePass['sale'])
			->whereStatus(\payment\Payment::PAID)
			->getCollection()
			->sum('amountIncludingVat'), 2);

	}

	protected function done(Pass $ePass, int $position): bool {
		return $this->runOpen(fn() => DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first()));
	}

	protected function undo(Pass $ePass, int $position): bool {
		return $this->runOpen(fn() => DeliveryLib::undo($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first()));
	}

	protected function getSale(Pass $ePass): \selling\Sale {
		return \selling\SaleLib::getById($ePass['sale']['id']);
	}

}
?>
