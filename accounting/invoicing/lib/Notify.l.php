<?php
namespace invoicing;

Class NotifyLib {

	const NOTIFY = 'invoicing.notify';

	public static function queueNotifications(\structure\Structure $eStructure): void {

		\queue\QueueLib::push($eStructure['id'], self::NOTIFY, $eStructure['id']);

	}

	/**
	 * SENDING est la réservation de sendNotifications(), et la file ne sert qu'une tâche par structure
	 * à la fois : une facture encore SENDING en début de tour a été laissée par un tour mort, et
	 * repart, quitte à recevoir son e-mail deux fois si le tour est mort après l'envoi.
	 * Une facture passée WAITING pendant l'envoi n'a pas été lue par ce tour, d'où le report.
	 */
	public static function notifyByTask(\queue\Task $eTask): void {

		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		Invoicing::model()
			->whereNotificationStatus(Invoicing::SENDING)
			->update(['notificationStatus' => Invoicing::WAITING]);

		self::sendNotifications($eStructure);

		if(Invoicing::model()->whereNotificationStatus(Invoicing::WAITING)->count() > 0) {
			throw new \queue\TaskPostponed('invoices waiting for their notification', 1);
		}

	}

	public static function sendNotifications(\structure\Structure $eStructure): void {

		$cInvoicing = Invoicing::model()
			->select(Invoicing::getSelection())
			->whereNotificationStatus(Invoicing::WAITING)
			->getCollection();

		foreach($cInvoicing as $eInvoicing) {

			if(in_array($eInvoicing['pdpStatus'], InvoicingSetting::REJECTED_STATUSES)) {
				Invoicing::model()->update($eInvoicing, ['notificationStatus' => Invoicing::NO]);
				continue;
			}

			$affected = Invoicing::model()->update($eInvoicing, ['notificationStatus' => Invoicing::SENDING]);

			if($affected === 0) {
				continue;
			}

			try {

				// Le PDF déjà rendu, par un envoi qui a échoué ou par la facture ouverte avant son e-mail, est celui qui
				// part : le rendre à nouveau laisserait l'ancien orphelin.
				$pdf = \invoicing\InvoicingLib::getPdfContent($eInvoicing);
				$content = new \invoicing\MailUi()->getIncomingInvoicingMail($eStructure, $eInvoicing);

				new \mail\SendLib()
					->setTo($eStructure['legalEmail'])
					->setContent(...$content)
					->addAttachment($pdf, $eInvoicing['number'].'.pdf', 'application/pdf')
					->send();

			} catch(\Throwable $e) {

				// La transaction de generatePdf() est annulée d'abord, sinon l'écriture partirait avec elle.
				Invoicing::model()->rollBack();
				Invoicing::model()->update($eInvoicing, ['notificationStatus' => Invoicing::WAITING]);
				throw $e;

			}

			Invoicing::model()->update($eInvoicing, [
				'notificationStatus' => Invoicing::SENT,
				'notificationAt' => new \Sql('NOW()'),
			]);
		}

	}

}
