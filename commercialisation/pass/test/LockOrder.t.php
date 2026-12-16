<?php
namespace pass;

/**
 * L'ordre des verrous des gestes de l'abonnement : l'abonnement d'abord, puis la vente, puis le lien de paiement
 * (`PassLib::lock()`). Un règlement de souscription relit l'abonnement sous verrou après avoir pris la vente
 * (`PassLib::invoiceOnPayment()`) : un geste qui prendrait la vente avant l'abonnement s'interbloquerait avec lui.
 *
 * La course ne se rejoue pas dans la transaction d'un test : l'ordre se lit à la trace des requêtes, comme
 * `vat\DeclarationAttachmentTest::assertLockOrder()`, qui lit la clause de verrou que rend l'ORM au lieu de la
 * recopier. Une seule connexion, et aucune clé étrangère en base : la trace dit tous les verrous du geste.
 * `getLockedTables()` sert aussi aux tests du TPE, du lien SumUp et du cahier de caisse.
 *
 * Lancement : dev/test package=pass file=LockOrder
 */
class LockOrderTest extends InvoiceRefusedFixtureTest {

	/**
	 * Les tables que le geste verrouille, par une lecture `for-update` ou par une écriture, dans l'ordre de leur premier
	 * verrou. La table d'une requête, et non celle d'une sous-requête : une lecture porte l'alias `m1`, une écriture la
	 * nomme en tête.
	 */
	public static function getLockedTables(\Closure $gesture): array {

		ob_start();
		\Database::setDebug(TRUE);

		try {
			$gesture();
		} finally {
			\Database::setDebug(FALSE);
			$trace = ob_get_clean();
		}

		$plain = (string)new PassModel()->select('id')->getSql();
		$lockClause = substr((string)new PassModel()->select('id')->option('for-update')->getSql(), strlen($plain) - 1, -1);

		if($lockClause === '') {
			throw new \Exception('La clause de verrou de l\'ORM ne se lit pas');
		}

		$tables = [];

		foreach(explode("\n", $trace) as $line) {

			if(
				str_contains($line, $lockClause) and
				preg_match('/FROM (?:`[^`]+`\.)?`([^`]+)` AS `m1`/', $line, $match) === 1
			) {
				$table = $match[1];
			} else if(preg_match('/ : (?:UPDATE|INSERT INTO|INSERT IGNORE INTO|REPLACE INTO|DELETE FROM) (?:`[^`]+`\.)?`([^`]+)`/', $line, $match) === 1) {
				$table = $match[1];
			} else {
				continue;
			}

			if(in_array($table, $tables, TRUE) === FALSE) {
				$tables[] = $table;
			}

		}

		return $tables;

	}

	/**
	 * Le geste verrouille `$first` en premier, hors de ce qui le précède dans l'ordre des verrous (l'offre, la fiche du
	 * client d'une cagnotte), puis `$after`, chacune présente et dans cet ordre.
	 */
	public static function assertLockOrder(\Test $test, array $tables, string $first, array $after, string $label): void {

		$ahead = [Offer::model()->getTable(), \selling\Customer::model()->getTable()];
		$tablesFrom = array_values(array_filter($tables, fn(string $table) => in_array($table, $ahead, TRUE) === FALSE or $table === $first));

		$test->assertEquals($first, $tablesFrom[0] ?? NULL, $label.' : '.$first.' est verrouillé en premier, trace '.implode(', ', $tables));

		$tables = $tablesFrom;
		$position = 0;

		foreach($after as $table) {

			$found = array_search($table, $tables, TRUE);

			$test->assertTrue($found !== FALSE, $label.' : contrôle du décor, le geste verrouille '.$table);
			$test->assertTrue($found !== FALSE and $found > $position, $label.' : '.$table.' vient après '.$tables[$position].', trace '.implode(', ', $tables));

			if($found !== FALSE) {
				$position = $found;
			}

		}

	}

	public function testCancel(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL]);

		$tables = self::getLockedTables(fn() => $this->assertTrue(PassLib::cancel($this->getReason($ePass)), 'résilié'));

		self::assertLockOrder($this, $tables, Pass::model()->getTable(), [\selling\Sale::model()->getTable()], 'Résilier');

	}

	/**
	 * Le lien se désactive en dernier, sous le verrou de l'abonnement et de la vente (`\payment\LinkLib::deleteByElement()`).
	 * Sans page ouverte chez SumUp, sa désactivation n'appelle personne (`\sumup\LinkLib::deactivate()`).
	 */
	public function testCancelWithLink(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL]);
		$eSale = $this->getSale($ePass);

		// Sans build() : il vérifierait le montant restant dû et la validité saisis au formulaire « Créer un lien de
		// paiement », que le cas n'éprouve pas. Sans page de paiement (`checkoutId`), rien ne part chez SumUp
		$eLink = new \payment\Link([
			'source' => \payment\Link::SALE,
			'sale' => $eSale,
			'invoice' => new \selling\Invoice(),
			'partner' => \payment\Link::SUMUP,
			'customer' => $eSale['customer'],
			'structure' => $eSale['structure'],
			'amountIncludingVat' => (float)$eSale['priceIncludingVat'],
			'validUntil' => date('Y-m-d', \Clock::shift('+ 5 days')),
			'status' => \payment\Link::ACTIVE,
		]);

		\payment\Link::model()->insert($eLink);

		$tables = self::getLockedTables(fn() => $this->assertTrue(PassLib::cancel($this->getReason($ePass)), 'résilié'));

		self::assertLockOrder($this, $tables, Pass::model()->getTable(), [\selling\Sale::model()->getTable(), \payment\Link::model()->getTable()], 'Résilier une vente qui porte un lien');

	}

	public function testCancelPayment(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date()));

		$ePass = PassLib::getById($ePass['id']);
		PaymentLib::fill($ePass);
		PassLib::fillDepositsToCancel($ePass);

		if($this->assertDecorPresent($ePass['cInvoiceDepositCancel']->count() === 1, 'l\'acompte de la 1re échéance, proposé') === FALSE) {
			return;
		}

		$ePaymentDeposit = $ePass['cInvoiceDepositCancel']->first()['depositPayment'];

		$tables = self::getLockedTables(fn() => $this->assertTrue(PassLib::cancelPayment($ePass, $ePaymentDeposit, 'Chèque impayé'), 'annulé'));

		self::assertLockOrder($this, $tables, Pass::model()->getTable(), [\selling\Sale::model()->getTable()], 'Annuler un règlement');

	}

	public function testRefundOverpaid(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);

		$this->assertTrue(PassLib::cancel($this->getReason($ePass)), 'résilié');

		$ePass = PassLib::getById($ePass['id']);
		$ePass['overpaid'] = PaymentLib::getOverpaid($ePass, $this->getSale($ePass));

		if($this->assertDecorPresent($ePass->acceptRefund(), 'un trop-perçu à rembourser') === FALSE) {
			return;
		}

		$tables = self::getLockedTables(fn() => $this->assertTrue(PassLib::refundOverpaid($ePass, new \payment\Payment([
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'paidAt' => \Clock::date(),
		])), 'remboursé'));

		self::assertLockOrder($this, $tables, Pass::model()->getTable(), [\selling\Sale::model()->getTable()], 'Rembourser le trop-perçu');

	}

	public function testDeliveryDoneUndo(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first();

		$tables = self::getLockedTables(fn() => $this->assertTrue(DeliveryLib::done($eDelivery), 'faite'));

		self::assertLockOrder($this, $tables, Pass::model()->getTable(), [Delivery::model()->getTable()], 'Marquer livrée');

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first();

		$tables = self::getLockedTables(fn() => $this->assertTrue(DeliveryLib::undo($eDelivery), 'remise à livrer'));

		self::assertLockOrder($this, $tables, Pass::model()->getTable(), [Delivery::model()->getTable()], 'Remettre à livrer');

	}

	private function createCountOffer(): Offer {
		return $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
	}

	// La « Dernière livraison prise », la dernière faite (forme de `CancelTest::getReason()`)
	private function getReason(Pass $ePass): Pass {

		$cDeliveryDone = DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['status'] === Delivery::DONE);

		return new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $cDeliveryDone->empty() ? 0 : $cDeliveryDone->last()['id']]);

	}

	private function doneDeliveries(Pass $ePass, int $number): void {

		foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= $number and $e['status'] === Delivery::PLANNED) as $eDelivery) {
			$this->assertTrue(DeliveryLib::done($eDelivery));
		}

	}

}
?>
