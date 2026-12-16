<?php
namespace shop;

/**
 * Ce que le package `shop` apporte au centre de notifications côté affichage : les mots et l'icône
 * de ses types.
 *
 * Le moteur (`base/notification/ui/Notification.u.php`) tient la mise en page — la ligne, le groupe,
 * la méta, l'heure — et vient chercher ici tout ce qui parle de commande. Pendant du
 * `NotificationLib` du même package, et même convention de résolution que les `AlertUi`
 * (`framework/core/Fail.php`). Le contrat de la paire est écrit dans `base/notification/CLAUDE.md`
 * et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 *
 * ⚠️ Le nom de cette classe est fixe, pour la même raison que celui de `NotificationLib`, et elle ne
 * porte donc pas le suffixe `Ai` (décidé le 2026-09-20 : « Sans suffixe, commentaires
 * Ai »). Aucun constructeur : le moteur en instancie une par ligne rendue, et c'est lui qui déclare
 * la feuille et le script du centre.
 */
class NotificationUi {

	public function getTypeName(string $type): string {

		return match($type) {
			NotificationLib::SALE => s("Nouvelle commande en boutique"),
			NotificationLib::SALE_UPDATED => s("Commande modifiée en boutique"),
			NotificationLib::SALE_CANCELED => s("Commande annulée en boutique"),
			NotificationLib::DATE_END => s("Fin des commandes d'une livraison"),
			NotificationLib::SHARE => s("Nouveau producteur sur une boutique collective")
		};

	}

	/**
	 * Le libellé d'une portée du réglage des commandes, et sa teinte : celle des ventes aux
	 * particuliers et aux professionnels du reste du produit, la couleur de la marque pour toutes.
	 */
	public function getScope(string $value): string {

		return match($value) {
			NotificationLib::ALL => s("Toutes les ventes"),
			NotificationLib::PRIVATE => s("Particuliers"),
			NotificationLib::PRO => s("Professionnels")
		};

	}

	public function getScopeClass(string $value): string {

		return match($value) {
			NotificationLib::ALL => 'badge-primary',
			NotificationLib::PRIVATE => 'badge-private',
			NotificationLib::PRO => 'badge-pro'
		};

	}

	public function getTypeDescription(string $type, \structure\Structure $eStructure): string {

		return match($type) {
			NotificationLib::SALE => s("Une commande passée par un client sur une boutique en ligne."),
			NotificationLib::SALE_UPDATED => s("Un client modifie une commande passée sur une boutique en ligne."),
			NotificationLib::SALE_CANCELED => s("Une commande passée sur une boutique en ligne est annulée."),
			NotificationLib::DATE_END => s("Les commandes d'une livraison en boutique sont closes."),
			NotificationLib::SHARE => s("Un producteur rejoint une boutique collective que vous gérez.")
		};

	}

	/**
	 * La teinte de la section du produit dont relève le type, et son icône : le moteur en fait la
	 * pastille de couleur qui ouvre chaque ligne.
	 *
	 * @return array [classes, svg]
	 */
	public function getIcon(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::SALE => ['util-icon-commercialisation', \Asset::icon('basket3')],
			NotificationLib::SALE_UPDATED => ['util-icon-commercialisation', \Asset::icon('pencil')],
			NotificationLib::SALE_CANCELED => ['util-icon-commercialisation', \Asset::icon('x-circle')],
			NotificationLib::DATE_END => ['util-icon-commercialisation', \Asset::icon('calendar-check')],
			NotificationLib::SHARE => ['util-icon-commercialisation', \Asset::icon('people')]
		};

	}

	public function getText(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			NotificationLib::SALE, NotificationLib::SALE_UPDATED, NotificationLib::SALE_CANCELED => $this->getSaleText($eNotification),
			NotificationLib::DATE_END => s("Commandes closes pour la livraison du {date}", ['date' => $this->getDelivery($eNotification)]),
			NotificationLib::SHARE => s("{structure} a rejoint la boutique {shop}", [
				'structure' => $this->getActor($eNotification),
				'shop' => encode($eNotification['content']['shop'])
			])
		};

	}

	/**
	 * Une commande saisie à la main n'a pas de date de livraison : la phrase s'arrête alors au client.
	 */
	private function getSaleText(\notification\Notification $eNotification): string {

		$customer = $this->getActor($eNotification);

		if($eNotification['content']['deliveryDate'] === NULL) {

			return match($eNotification['type']) {
				NotificationLib::SALE => s("Commande de {customer} reçue", ['customer' => $customer]),
				NotificationLib::SALE_UPDATED => s("Commande de {customer} modifiée", ['customer' => $customer]),
				NotificationLib::SALE_CANCELED => s("Commande de {customer} annulée", ['customer' => $customer])
			};

		}

		$values = [
			'customer' => $customer,
			'date' => $this->getDelivery($eNotification)
		];

		return match($eNotification['type']) {
			NotificationLib::SALE => s("Commande de {customer} reçue pour une livraison le {date}", $values),
			NotificationLib::SALE_UPDATED => s("Commande de {customer} modifiée pour une livraison le {date}", $values),
			NotificationLib::SALE_CANCELED => s("Commande de {customer} annulée pour une livraison le {date}", $values)
		};

	}

	public function getGroupText(\notification\Notification $eNotificationHead): string {

		// Un créneau et une participation ne se groupent pas (`group` à NULL) : leur tête est seule, et
		// son texte est celui de la ligne.
		return match($eNotificationHead['type']) {
			NotificationLib::SALE, NotificationLib::SALE_UPDATED, NotificationLib::SALE_CANCELED => $this->getSaleGroupText($eNotificationHead),
			NotificationLib::DATE_END, NotificationLib::SHARE => $this->getText($eNotificationHead)
		};

	}

	private function getSaleGroupText(\notification\Notification $eNotificationHead): string {

		$number = $eNotificationHead['cNotificationGroup']->count();

		// La part reçue avant les nouvelles (`earlier`, cf. `\notification\NotificationLib::group()`) ne
		// dit pas « nouvelle » : elle se lirait comme une seconde arrivée.
		if($eNotificationHead['earlier']) {
			return $this->getSaleEarlierGroupText($eNotificationHead, $number);
		}

		if($eNotificationHead['content']['deliveryDate'] === NULL) {

			return match($eNotificationHead['type']) {
				NotificationLib::SALE => p("{value} nouvelle commande", "{value} nouvelles commandes", $number),
				NotificationLib::SALE_UPDATED => p("{value} commande modifiée", "{value} commandes modifiées", $number),
				NotificationLib::SALE_CANCELED => p("{value} commande annulée", "{value} commandes annulées", $number)
			};

		}

		$values = ['date' => $this->getDelivery($eNotificationHead)];

		return match($eNotificationHead['type']) {
			NotificationLib::SALE => p("{value} nouvelle commande pour une livraison le {date}", "{value} nouvelles commandes pour une livraison le {date}", $number, $values),
			NotificationLib::SALE_UPDATED => p("{value} commande modifiée pour une livraison le {date}", "{value} commandes modifiées pour une livraison le {date}", $number, $values),
			NotificationLib::SALE_CANCELED => p("{value} commande annulée pour une livraison le {date}", "{value} commandes annulées pour une livraison le {date}", $number, $values)
		};

	}

	private function getSaleEarlierGroupText(\notification\Notification $eNotificationHead, int $number): string {

		if($eNotificationHead['content']['deliveryDate'] === NULL) {

			return match($eNotificationHead['type']) {
				NotificationLib::SALE => p("{value} commande reçue plus tôt", "{value} commandes reçues plus tôt", $number),
				NotificationLib::SALE_UPDATED => p("{value} commande modifiée plus tôt", "{value} commandes modifiées plus tôt", $number),
				NotificationLib::SALE_CANCELED => p("{value} commande annulée plus tôt", "{value} commandes annulées plus tôt", $number)
			};

		}

		$values = ['date' => $this->getDelivery($eNotificationHead)];

		return match($eNotificationHead['type']) {
			NotificationLib::SALE => p("{value} commande reçue plus tôt pour une livraison le {date}", "{value} commandes reçues plus tôt pour une livraison le {date}", $number, $values),
			NotificationLib::SALE_UPDATED => p("{value} commande modifiée plus tôt pour une livraison le {date}", "{value} commandes modifiées plus tôt pour une livraison le {date}", $number, $values),
			NotificationLib::SALE_CANCELED => p("{value} commande annulée plus tôt pour une livraison le {date}", "{value} commandes annulées plus tôt pour une livraison le {date}", $number, $values)
		};

	}

	public function getActor(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			NotificationLib::SALE, NotificationLib::SALE_UPDATED, NotificationLib::SALE_CANCELED => ($eNotification['content']['customer'] === NULL) ? s("Anonyme") : encode($eNotification['content']['customer']),
			NotificationLib::DATE_END => encode($eNotification['content']['shop']),
			NotificationLib::SHARE => encode($eNotification['content']['structure'])
		};

	}

	/**
	 * Ce que la méta d'une ligne ajoute à la structure : la boutique et le montant d'une commande, le
	 * nombre de commandes et leur total à la fin d'un créneau. Le moteur saute les morceaux absents, un
	 * montant inconnu ne laissant pas de trou.
	 */
	public function getDetails(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::SALE, NotificationLib::SALE_UPDATED, NotificationLib::SALE_CANCELED => [encode($eNotification['content']['shop']), \notification\NotificationUi::getMoney($eNotification['amount'])],
			NotificationLib::DATE_END => [
				encode($eNotification['content']['shop']),
				p("{value} commande", "{value} commandes", $eNotification['content']['sales']),
				\notification\NotificationUi::getMoney($eNotification['amount'])
			],
			NotificationLib::SHARE => []
		};

	}

	public function getGroupDetails(\notification\Notification $eNotificationHead): array {

		return match($eNotificationHead['type']) {
			NotificationLib::SALE, NotificationLib::SALE_UPDATED, NotificationLib::SALE_CANCELED => [encode($eNotificationHead['content']['shop']), \notification\NotificationUi::getMoney($eNotificationHead['amountGroup'])],
			NotificationLib::DATE_END, NotificationLib::SHARE => $this->getDetails($eNotificationHead)
		};

	}

	private function getDelivery(\notification\Notification $eNotification): string {

		$date = $eNotification['content']['deliveryDate'];

		return lcfirst(\util\DateUi::getDayName(date('N', strtotime($date)))).' '.\util\DateUi::numeric($date, \util\DateUi::DAY_MONTH);

	}

}
?>
