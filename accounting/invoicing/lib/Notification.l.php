<?php
namespace invoicing;

/**
 * Ce que le package `invoicing` apporte au centre de notifications, hors affichage : une facture
 * électronique reçue d'un fournisseur.
 *
 * Le contrat de la paire `NotificationLib` + `NotificationUi` est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 *
 * ⚠️ Le nom de cette classe est fixe, parce que c'est lui que la convention résout depuis le segment
 * qui précède le premier tiret du type (`invoicing-received` → `invoicing`) : elle ne porte donc pas
 * le suffixe `Ai` des fichiers écrits par une IA (décidé le 2026-09-20, « Sans suffixe,
 * commentaires Ai »).
 *
 * ⚠️ Les factures vivent dans la base de chaque structure (`structure_<id>`), et la file les traite
 * toutes dans un même processus : la relecture branche ses packages sur la base de la structure de
 * la tâche, jamais sur celle de la structure connectée (`on()`).
 */
class NotificationLib {

	/**
	 * Une facture électronique entrante arrivée par la plateforme, `reference` portant la facture.
	 * Une par facture, sans groupe : chacune se traite à part.
	 */
	const string RECEIVED = 'invoicing-received';

	/**
	 * Les types que ce package émet (le détail des clés est dans `shop\NotificationLib::getTypes()`
	 * et `notification\NotificationLib::getTypes()`).
	 *
	 * Reçue par qui lit la comptabilité, accès limité compris : c'est la règle de
	 * `Structure::canObserveAccounting()` (tranché le 2026-09-21, « Accès comptable »).
	 * `hasPdp` et non `hasAccounting` : la facturation électronique se tient sans comptabilité.
	 */
	public static function getTypes(): array {

		return [
			self::RECEIVED => [
				'right' => 'accounting',
				'rightValues' => [\structure\Role::LIMITED, \structure\Role::FULL],
				'feature' => 'hasPdp',
				'family' => \notification\NotificationSetting::ACCOUNTING,
				'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
				'default' => \notification\NotificationSetting::ON,
				'once' => TRUE
			]
		];

	}

	public static function received(\structure\Structure $eStructure, Invoicing $eInvoicing): void {

		\notification\NotificationLib::emit($eStructure, self::RECEIVED, $eInvoicing['id']);

	}

	/**
	 * La facture, relue seulement si elle est entrante : une sortante n'a rien à annoncer à celui qui
	 * l'a émise.
	 *
	 * Une facture rejetée par la plateforme ne s'annonce pas non plus, pour la même raison que l'e-mail
	 * ne part pas (`NotifyLib::sendNotifications()`) : le fournisseur doit la réémettre, et la structure
	 * ne l'a pas reçue. Le rejet se relit ici, au traitement, et non à l'émission : il peut arriver
	 * par une synchronisation postérieure à celle qui a mis la demande en file.
	 */
	public static function describe(string $type, \structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$eInvoicing = \notification\NotificationLib::on($eStructure, fn() => Invoicing::model()
			->select([
				'number', 'priceIncludingVat', 'paymentDueDate', 'pdpStatus',
				'seller' => ['name']
			])
			->whereId($reference)
			->whereDirection(Invoicing::IN)
			->get(), ['invoicing', 'thirdParty']);

		if(
			$eInvoicing->empty() or
			in_array($eInvoicing['pdpStatus'], InvoicingSetting::REJECTED_STATUSES, TRUE)
		) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => NULL,
			'content' => [
				'seller' => $eInvoicing['seller']->empty() ? NULL : $eInvoicing['seller']['name'],
				'number' => $eInvoicing['number'],
				'dueDate' => $eInvoicing['paymentDueDate'],
				'amount' => $eInvoicing['priceIncludingVat']
			]
		]);

	}

	public static function getAmount(\notification\Notification $eNotification): ?float {

		return $eNotification['content']['amount'];

	}

	public static function getGroupName(\notification\Notification $eNotification): ?string {

		return NULL;

	}

	/**
	 * ⚠️ Construite depuis la structure qui reçoit, jamais par `InvoicingUi::url()`, qui lit la
	 * structure connectée : le clic se traite sur une route du moteur, qui n'est d'aucune structure.
	 */
	public static function getUrl(\notification\Notification $eNotification): string {

		return \structure\StructureUi::urlBase($eNotification['eStructure']).'/facturation-electronique/facture/'.$eNotification['reference'];

	}

}
?>
