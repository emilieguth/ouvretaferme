<?php
namespace pass;

/**
 * La reprise des échéances réglées qu'une ancienne troncature a retirées ou réduites (`PaymentLib::restore()`), et la
 * sélection du script qui l'appelle (`commercialisation/pass/migration/2026-12-02-abonnement-echeances-reglees.php`).
 * L'état abimé est écrit en base : le produit ne le fabrique plus, la troncature s'arrêtant au reçu de la souscription.
 *
 * Lancement : dev/test package=pass file=PaymentRestore
 */
class PaymentRestoreTest extends PassFixtureTest {

	const SCRIPT = __DIR__.'/../migration/2026-12-02-abonnement-echeances-reglees.php';

	/**
	 * 36 € en trois fois, deux échéances réglées, puis abimé comme le faisait l'ancienne troncature : la 1re réduite à
	 * 6 €, la 2e et la 3e retirées. La reprise rend les deux échéances réglées, entières, à leurs dates de la
	 * souscription et à la structure de l'abonnement, puis ne change plus rien.
	 */
	public function testRestore(): void {

		[$ePass, $eSale, $dueAts] = $this->createDamaged(['type' => Offer::COUNT, 'deliveries' => 6, 'price' => 36.0]);

		$script = require self::SCRIPT;
		$base = \user\User::model()->getDatabase();

		$this->assertTrue(in_array($ePass['id'], $script->getDamaged($base), TRUE), 'le script sélectionne l\'abonnement abimé');

		$this->assertTrue(PaymentLib::restore($ePass), 'repris');

		$ePassRead = PassLib::getById($ePass['id'], Pass::getSelection());
		PaymentLib::fill($ePassRead);

		$this->assertEquals([12.0, 12.0], array_values($ePassRead['cPayment']->getColumn('amount')), 'les deux échéances réglées, entières');
		$this->assertEquals([TRUE, TRUE], array_values($ePassRead['cPayment']->getColumn('paid')), 'réglées');
		$this->assertEquals([$this->eStructure['id']], array_values(array_unique($ePassRead['cPayment']->getColumnCollection('structure')->getIds())), 'à la structure de l\'abonnement');
		$this->assertEquals(array_slice($dueAts, 0, 2, TRUE), $ePassRead['cPayment']->getColumn('dueAt'), 'aux dates de la souscription');

		$this->assertFalse(in_array($ePass['id'], $script->getDamaged($base), TRUE), 'repris, il sort de la sélection');

		$this->assertFalse(PaymentLib::restore($ePass), 'rejouée, la reprise ne fait rien');
		$this->assertEquals([12.0, 12.0], array_values(PaymentLib::getByPass($ePass)->getColumn('amount')), 'et ne change rien');

	}

	/**
	 * Sur une offre à dates, les échéances suivent les livraisons de la souscription, lues en base.
	 */
	public function testRestoreDates(): void {

		[$ePass, $eSale, $dueAts] = $this->createDamaged(['price' => 36.0]);

		$this->assertTrue(PaymentLib::restore($ePass), 'repris');

		$cPayment = PaymentLib::getByPass($ePass);

		$this->assertEquals([12.0, 12.0], array_values($cPayment->getColumn('amount')), 'les deux échéances réglées, entières');
		$this->assertEquals(array_slice($dueAts, 0, 2, TRUE), $cPayment->getColumn('dueAt'), 'aux dates de la souscription');

	}

	/**
	 * Un règlement d'une autre structure posé sur la même vente ne compte ni dans la sélection, ni dans la reprise :
	 * compté, il ferait remonter la 3e échéance.
	 */
	public function testOtherStructureDoesNotCount(): void {

		[$ePass, $eSale] = $this->createDamaged(['type' => Offer::COUNT, 'deliveries' => 6, 'price' => 36.0]);

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		$this->asConnected($eStructureOther, function() use($eSale, $eStructureOther) {

			$ePayment = new \payment\Payment([
				'source' => \payment\Payment::SALE,
				'sale' => $eSale,
				'structure' => $eStructureOther,
				'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
				'methodName' => 'Autre structure',
				'amountIncludingVat' => 12.0,
				'status' => \payment\Payment::PAID,
				'paidAt' => \Clock::date(),
			]);

			\payment\Payment::model()->insert($ePayment);

		});

		$this->assertTrue(PaymentLib::restore($ePass), 'repris');
		$this->assertEquals([12.0, 12.0], array_values(PaymentLib::getByPass($ePass)->getColumn('amount')), 'le règlement de l\'autre structure ne fait pas remonter la 3e');
		$this->assertEquals(24.0, PaymentLib::getPaid($eSale), 'le réglé de la fiche ne compte pas non plus le règlement de l\'autre structure');

	}

	// 36 € en trois fois, deux échéances réglées, puis la 1re réduite à 6 € et les deux autres retirées ; rend aussi
	// les dates des échéances à la souscription, par position
	private function createDamaged(array $offer): array {

		$eOffer = $this->createOffer($offer);
		$ePass = $this->subscribe($eOffer, ($eOffer->isCount() ? ['startAt' => NULL] : []) + ['payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		\payment\PaymentTransactionLib::addCollection($eSale, new \Collection([new \payment\Payment([
			'structure' => $this->eStructure,
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'amountIncludingVat' => 12.0,
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date(),
		])]));

		$cPayment = PaymentLib::getByPass($ePass);
		$dueAts = $cPayment->getColumn('dueAt');

		if($this->assertDecorPresent($cPayment->count() === 3, 'trois échéances à la souscription') === FALSE) {
			return [$ePass, $eSale, $dueAts];
		}

		Payment::model()->delete($cPayment[3]);
		Payment::model()->delete($cPayment[2]);
		Payment::model()->update($cPayment[1], ['amount' => 6.0]);

		return [$ePass, $eSale, $dueAts];

	}

}
?>
