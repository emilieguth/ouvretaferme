<?php
namespace payment;

/**
 * La correction de la date d'un règlement de cagnotte déjà noté (`PaymentLib::updatePaidAt()`), que l'onglet Règlements
 * d'un contrat d'AMAP appelle depuis la feuille de date d'une échéance réglée.
 *
 * `WalletLib::create()` clôt le règlement à sa création, et `update()` ne réécrit plus un règlement clos : la fonction
 * redate ce seul règlement, sans toucher au reste de la ligne, à la ligne de cagnotte ni au solde du client. Elle refuse
 * un règlement d'une autre source, et celui que la banque, la comptabilité, un cahier de caisse, la facture
 * électronique, le TPE ou un paiement en ligne a repris, relu sous verrou ; un règlement resté ouvert se redate ; la
 * date passe par `build()`, qui refuse le futur et le vide.
 *
 * Isolation : la transaction de la méthode, annulée en tearDown() (`\pass\WalletFixtureTest`).
 *
 * Lancement : dev/test package=payment file=PaymentWalletPaidAt
 */
class PaymentWalletPaidAtTest extends \pass\WalletFixtureTest {

	private const PAID_AT = '2026-12-05';
	private const PAID_AT_CORRECTED = '2026-11-28';

	/** Un crédit de cagnotte par chèque, tel que le menu « Créditer » de la fiche du client l'écrit. */
	private function creditByCheck(): Payment {

		$this->setClock(self::TODAY);

		$eWallet = new Wallet([
			'structure' => $this->eStructure,
			'customer' => $this->getCustomer(),
			'source' => Wallet::IN_PAYMENT,
			'amount' => 40.0,
			'payment' => new Payment([
				'method' => MethodLib::getByFqn($this->eStructure, MethodLib::CHECK),
				'paidAt' => self::PAID_AT,
			]),
		]);

		$this->runOpen(fn() => WalletLib::create($eWallet));

		return $this->read($eWallet['payment']);

	}

	private function read(Payment $ePayment): Payment {

		return Payment::model()
			->select(Payment::getSelection())
			->whereId($ePayment)
			->get();

	}

	/** La ligne en base, colonne par colonne, un délégué réduit à son identifiant pour que deux lectures se comparent. */
	private function readRow(Payment $ePayment): array {

		return $this->flatten(Payment::model()
			->select(Payment::model()->getProperties())
			->whereId($ePayment)
			->get());

	}

	private function readWallet(Payment $ePayment): array {

		return $this->flatten(Wallet::model()
			->select(Wallet::model()->getProperties())
			->wherePayment($ePayment)
			->get());

	}

	private function flatten(\Element $e): array {

		return array_map(
			fn($value) => ($value instanceof \Element) ? ($value->empty() ? NULL : $value['id']) : $value,
			$e->getArrayCopy()
		);

	}

	/** Rend les clés des échecs levés, ou NULL si la date a été écrite. */
	private function updatePaidAt(Payment $ePayment, ?string $paidAt): ?string {

		$fw = new \FailWatch();

		$updated = PaymentLib::updatePaidAt($ePayment, ['paidAt' => $paidAt]);

		$this->assertEquals($updated, $fw->ok(), 'le retour dit ce que le FailWatch dit');

		return $updated ? NULL : implode(', ', array_column($fw->get(), 1));

	}

	public function testUpdateWritesPaidAtOnly(): void {

		$ePayment = $this->creditByCheck();

		$this->assertTrue($ePayment->acceptUpdatePaidAt(), 'le crédit noté, clos, se redate');

		$rowBefore = $this->readRow($ePayment);
		$walletBefore = $this->readWallet($ePayment);
		$balanceBefore = $this->balance();

		$this->assertEquals(NULL, $this->updatePaidAt($ePayment, self::PAID_AT_CORRECTED));
		$this->assertEquals(self::PAID_AT_CORRECTED, $ePayment['paidAt'], 'l\'élément de l\'appelant porte la date écrite');

		$rowAfter = $this->readRow($ePayment);

		$this->assertEquals(self::PAID_AT_CORRECTED, $rowAfter['paidAt'], 'la date est écrite');
		$this->assertEquals(['paidAt' => self::PAID_AT_CORRECTED], array_diff_assoc($rowAfter, $rowBefore), 'seule la date change sur le règlement');
		$this->assertEquals($walletBefore, $this->readWallet($ePayment), 'la ligne de cagnotte reste telle quelle');
		$this->assertEquals($balanceBefore, $this->balance(), 'le solde du client ne bouge pas');

		$this->assertEquals(NULL, $this->updatePaidAt($ePayment, self::TODAY), 'la date se corrige de nouveau, vers le jour même');

	}

	/** @return array<string, array{0: string, 1: mixed}> la colonne qu'une reprise hors de la cagnotte pose, et sa valeur */
	private static function getTaken(): array {

		return [
			'rapproché' => ['cashflow', 1],
			'comptabilisé' => ['accountingHash', 'AI00000000000000TEST'],
			'pris par un cahier de caisse' => ['cash', 1],
			'transmis à la plateforme' => ['partnerId', 1],
			'payé en ligne' => ['onlineCheckoutId', 'cs_test_paidAt'],
			'encaissé au TPE' => ['externalId', 'sumup_tx_paidAt'],
		];

	}

	public function testTakenRefused(): void {

		foreach(self::getTaken() as $label => [$property, $value]) {

			$ePayment = $this->creditByCheck();

			// Sans `PaymentLib` : chaque reprise s'écrit par son propre package (rapprochement, import comptable, cahier
			// de caisse, plateforme), dont le décor coûterait plus que ce que le cas éprouve, la seule colonne posée
			Payment::model()
				->whereId($ePayment)
				->update([$property => $value]);

			$ePayment = $this->read($ePayment);

			$this->assertFalse($ePayment->acceptUpdatePaidAt(), $label.' : l\'état est fermé');
			$this->assertEquals('Payment::paidAt.notUpdatable', $this->updatePaidAt($ePayment, self::PAID_AT_CORRECTED), $label.' : la correction est refusée');
			$this->assertEquals(self::PAID_AT, $this->readRow($ePayment)['paidAt'], $label.' : la date reste');

		}

	}

	/** L'appelant garde l'élément lu avant le rapprochement : la fonction relit l'état en base et refuse. */
	public function testTakenAfterCallerReadRefused(): void {

		$ePayment = $this->creditByCheck();

		$this->assertTrue($ePayment->acceptUpdatePaidAt(), 'l\'élément de l\'appelant, lu avant, se croit ouvert');

		// Sans `PaymentLib` : le rapprochement s'écrit par le package bank, seule la colonne qu'il pose compte ici
		Payment::model()
			->whereId($ePayment)
			->update(['cashflow' => 1]);

		$this->assertEquals('Payment::paidAt.notUpdatable', $this->updatePaidAt($ePayment, self::PAID_AT_CORRECTED), 'la garde se relit en base');
		$this->assertEquals(self::PAID_AT, $this->readRow($ePayment)['paidAt'], 'la date reste');

	}

	/** Un règlement que rien n'a payé n'a pas de date à corriger. */
	public function testNotPaidRefused(): void {

		$ePayment = $this->creditByCheck();

		// Sans `PaymentLib` : `WalletLib::create()` paie toujours, l'état éprouvé est celui que l'accept doit fermer
		Payment::model()
			->whereId($ePayment)
			->update(['status' => Payment::NOT_PAID, 'paidAt' => NULL]);

		$ePayment = $this->read($ePayment);

		$this->assertFalse($ePayment->acceptUpdatePaidAt(), 'non payé, l\'état est fermé');
		$this->assertEquals('Payment::paidAt.notUpdatable', $this->updatePaidAt($ePayment, self::PAID_AT_CORRECTED));
		$this->assertEquals(NULL, $this->readRow($ePayment)['paidAt'], 'aucune date n\'est posée');

	}

	/** Un règlement de cagnotte resté ouvert se redate aussi : la clôture ne dit pas qu'un tiers tient sa date. */
	public function testOpenUpdated(): void {

		$ePayment = $this->creditByCheck();

		// Sans `PaymentLib` : `WalletLib::create()` clôt toujours, et aucun geste du produit ne rouvre un règlement payé
		Payment::model()
			->whereId($ePayment)
			->update(['closed' => FALSE, 'closedAt' => NULL]);

		$ePayment = $this->read($ePayment);

		$this->assertTrue($ePayment->acceptUpdatePaidAt(), 'ouvert, il se redate');
		$this->assertEquals(NULL, $this->updatePaidAt($ePayment, self::PAID_AT_CORRECTED));
		$this->assertEquals(self::PAID_AT_CORRECTED, $this->readRow($ePayment)['paidAt']);

	}

	/** Le règlement par la cagnotte d'une part d'abonnement : source SALE, clos par `PaymentLib::writeWallet()`. */
	public function testOtherSourceRefused(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(50.0);

		$this->assertTrue($this->runOpen(fn() => WalletLib::debitSale($this->getSale($ePass), 5.0)), 'le décor débite une part');

		$ePayment = Payment::model()
			->select(Payment::getSelection())
			->whereSale($ePass['sale'])
			->whereStatus(Payment::PAID)
			->get();

		if($this->assertDecorPresent($ePayment->notEmpty() and $ePayment['closed'], 'le débit de la part, payé et clos') === FALSE) {
			return;
		}

		$this->assertEquals(Payment::SALE, $ePayment['source']);
		$this->assertFalse($ePayment->acceptUpdatePaidAt(), 'un règlement de vente n\'est pas un règlement de cagnotte');
		$this->assertEquals('Payment::paidAt.notUpdatable', $this->updatePaidAt($ePayment, self::PAID_AT_CORRECTED));
		$this->assertEquals(self::TODAY, $this->readRow($ePayment)['paidAt'], 'la date reste');

	}

	public function testDateJudgedByBuild(): void {

		$ePayment = $this->creditByCheck();

		$this->assertEquals('Payment::paidAt.future', $this->updatePaidAt($ePayment, '2026-12-06'), 'le lendemain est refusé');
		$this->assertEquals('Payment::paidAt.empty', $this->updatePaidAt($ePayment, ''), 'une date vide est refusée');
		$this->assertEquals('Payment::paidAt.empty', $this->updatePaidAt($ePayment, NULL), 'une date absente est refusée');
		$this->assertEquals(self::PAID_AT, $this->readRow($ePayment)['paidAt'], 'la date reste');

		$this->assertEquals(NULL, $this->updatePaidAt($ePayment, '2019-01-01'), 'aucune borne basse');

	}

}
?>
