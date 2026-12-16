<?php
namespace invoicing;

/**
 * Le squelette d'une facture émise dans la liste, InvoicingLib::fillSending().
 *
 * Pendant les minutes qui suivent l'envoi, la PA n'a rendu ni date ni tiers : la ligne s'affichait
 * vide. fillSending() la repère pour que la liste dise que l'envoi est en cours, puis, au-delà de
 * SENDING_DELAY, qu'il n'est pas confirmé. Une première synchronisation peut ne rendre que
 * l'événement de dépôt (cf. \pdp\EmptyDetailSyncTest) : la facture reste en cours d'envoi. Une
 * facture en erreur, ou qui porte un statut au-delà de l'envoi, garde son affichage.
 *
 * Les éléments sont montés en mémoire, fillSending() ne lisant que ce qu'ils portent.
 *
 * Lancement : dev/test package=invoicing file=ListSending
 */
class ListSendingTest extends \Test {

	const NOW = '2026-11-17 10:00:00';

	private function build(array $values): Invoicing {

		return new Invoicing($values + [
			'direction' => Invoicing::OUT,
			'status' => Invoicing::WAITING,
			'pdpStatus' => NULL,
			'date' => NULL,
			'createdAt' => self::NOW,
		]);

	}

	private function fill(Invoicing $eInvoicing): Invoicing {

		InvoicingLib::fillSending(new \Collection([$eInvoicing]));

		return $eInvoicing;

	}

	public function testRecentSkeletonIsSending(): void {

		$this->setClock(self::NOW);

		$eInvoicing = $this->fill($this->build(['createdAt' => '2026-11-17 09:58:00']));

		$this->assertTrue($eInvoicing['isSending'], 'squelette envoyé il y a deux minutes : un envoi');
		$this->assertTrue($eInvoicing['isSendWaiting'], 'squelette envoyé il y a deux minutes : en cours');
		$this->assertFalse($eInvoicing['isSendStalled'], 'squelette envoyé il y a deux minutes : pas bloqué');

	}

	public function testSkeletonStallsAfterDelay(): void {

		$this->setClock(self::NOW);

		$justBefore = date('Y-m-d H:i:s', strtotime(self::NOW) - InvoicingSetting::SENDING_DELAY + 60);
		$justAfter = date('Y-m-d H:i:s', strtotime(self::NOW) - InvoicingSetting::SENDING_DELAY - 60);

		$eInvoicingBefore = $this->fill($this->build(['createdAt' => $justBefore]));
		$eInvoicingAfter = $this->fill($this->build(['createdAt' => $justAfter]));

		$this->assertTrue($eInvoicingBefore['isSendWaiting'], 'une minute avant le délai : encore en cours');
		$this->assertFalse($eInvoicingBefore['isSendStalled'], 'une minute avant le délai : pas bloqué');
		$this->assertTrue($eInvoicingAfter['isSending'], 'une minute après le délai : toujours un squelette');
		$this->assertFalse($eInvoicingAfter['isSendWaiting'], 'une minute après le délai : plus en cours');
		$this->assertTrue($eInvoicingAfter['isSendStalled'], 'une minute après le délai : bloqué');

	}

	/** La PA a confirmé l'envoi : passé le délai, la ligne reprend son statut et n'est pas dite non confirmée. */
	public function testAcceptedSkeletonAfterDelayIsNotStalled(): void {

		$this->setClock(self::NOW);

		$eInvoicing = $this->fill($this->build([
			'pdpStatus' => InvoicingSetting::STATUS_API_ACCEPTED,
			'createdAt' => date('Y-m-d H:i:s', strtotime(self::NOW) - InvoicingSetting::SENDING_DELAY - 60),
		]));

		$this->assertTrue($eInvoicing['isSending'], 'toujours sans contenu : un envoi');
		$this->assertFalse($eInvoicing['isSendWaiting'], 'passé le délai : plus en cours');
		$this->assertFalse($eInvoicing['isSendStalled'], 'acceptée par la PA : pas non confirmée');

	}

	public function testRejectedWithoutDateIsNotSending(): void {

		$this->setClock(self::NOW);

		// La forme des deux lignes en erreur relevées en dev le 17/11 : synchronisées, sans date, rejetées
		$eInvoicingRejected = $this->fill($this->build([
			'status' => Invoicing::SYNCHRONIZED,
			'pdpStatus' => InvoicingSetting::STATUS_REJECTED_BY_PLATFORM,
		]));

		$eInvoicingWaitingRejected = $this->fill($this->build([
			'pdpStatus' => InvoicingSetting::STATUS_API_REJECTED,
		]));

		$eInvoicingError = $this->fill($this->build([
			'status' => Invoicing::ERROR,
		]));

		$this->assertFalse($eInvoicingRejected['isSending'], 'rejet synchronisé sans date : affichage inchangé');
		$this->assertFalse($eInvoicingWaitingRejected['isSending'], 'squelette rejeté : affichage inchangé');
		$this->assertFalse($eInvoicingError['isSending'], 'facture en erreur : affichage inchangé');
		$this->assertFalse($eInvoicingError['isSendWaiting'], 'facture en erreur : jamais en cours');
		$this->assertFalse($eInvoicingError['isSendStalled'], 'facture en erreur : jamais bloquée');

	}

	/** La forme qu'EmptyDetailSyncTest relève après une première synchronisation sans contenu. */
	public function testUploadedWithoutContentIsSending(): void {

		$this->setClock(self::NOW);

		$eInvoicing = $this->fill($this->build([
			'status' => Invoicing::SYNCHRONIZED,
			'pdpStatus' => InvoicingSetting::STATUS_API_UPLOADED,
		]));

		$this->assertTrue($eInvoicing['isSending'], 'synchronisée sans date, seulement déposée chez la PA : un envoi');
		$this->assertTrue($eInvoicing['isSendWaiting'], 'synchronisée sans date, seulement déposée chez la PA : en cours');

	}

	public function testOtherInvoicesAreNotSending(): void {

		$this->setClock(self::NOW);

		$eInvoicingIn = $this->fill($this->build(['direction' => Invoicing::IN]));
		$eInvoicingSynchronized = $this->fill($this->build([
			'status' => Invoicing::SYNCHRONIZED,
			'pdpStatus' => InvoicingSetting::STATUS_API_UPLOADED,
			'date' => '2026-11-17',
		]));
		$eInvoicingCashed = $this->fill($this->build(['pdpStatus' => InvoicingSetting::STATUS_CASHED]));

		$this->assertFalse($eInvoicingIn['isSending'], 'facture reçue : jamais un envoi');
		$this->assertFalse($eInvoicingSynchronized['isSending'], 'facture synchronisée avec sa date : plus un envoi');
		$this->assertFalse($eInvoicingCashed['isSending'], 'squelette déjà encaissé : son statut s\'affiche');

	}

}
?>
