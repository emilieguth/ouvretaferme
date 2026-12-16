<?php
namespace selling;

/**
 * Ce que le package `selling` apporte au centre de notifications côté affichage : les mots et l'icône
 * d'un nouveau client, d'une facture non réglée à échéance, d'une vente de caisse mise de côté et d'une
 * carte de caisse à vérifier.
 *
 * Pendant du `NotificationLib` du même package. Le contrat de la paire est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 * Nom fixe et sans suffixe `Ai`, pour la même raison que le Lib.
 */
class NotificationUi {

	public function getTypeName(string $type): string {

		return match($type) {
			NotificationLib::CUSTOMER => s("Nouveau client"),
			NotificationLib::INVOICE_DUE => s("Facture non réglée à échéance"),
			NotificationLib::MARKET_DEVICE_SET_ASIDE => s("Vente de caisse mise de côté"),
			NotificationLib::MARKET_DEVICE_CARD => s("Carte de caisse à vérifier")
		};

	}

	public function getTypeDescription(string $type, \structure\Structure $eStructure): string {

		return match($type) {
			NotificationLib::CUSTOMER => s("Un client crée sa fiche en commandant sur une boutique en ligne."),
			NotificationLib::INVOICE_DUE => s("Une facture dont l'échéance est passée n'est pas encore réglée."),
			NotificationLib::MARKET_DEVICE_SET_ASIDE => s("Un poste de caisse envoie une vente qui ne peut plus entrer dans son marché. Elle attend dans la page Postes de caisse qu'un administrateur l'ajoute au marché ou la laisse hors du marché."),
			NotificationLib::MARKET_DEVICE_CARD => s("Une carte encaissée au TPE ne correspond à aucune vente du marché, ou deux ventes la comptent.")
		};

	}

	/** @return array [classes, svg] */
	public function getIcon(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::CUSTOMER => ['util-icon-commercialisation', \Asset::icon('person-plus')],
			NotificationLib::INVOICE_DUE => ['util-icon-commercialisation', \Asset::icon('hourglass-bottom')],
			NotificationLib::MARKET_DEVICE_SET_ASIDE => ['util-icon-commercialisation', \Asset::icon('inbox')],
			NotificationLib::MARKET_DEVICE_CARD => ['util-icon-commercialisation', \Asset::icon('credit-card')]
		};

	}

	public function getText(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			NotificationLib::CUSTOMER => s("{customer} est un nouveau client", ['customer' => $this->getActor($eNotification)]),
			NotificationLib::INVOICE_DUE => s("Facture {number} de {customer} non réglée à son échéance du {date}", [
				'number' => encode($eNotification['content']['number']),
				'customer' => $this->getActor($eNotification),
				'date' => \util\DateUi::numeric($eNotification['content']['dueDate'])
			]),
			NotificationLib::MARKET_DEVICE_SET_ASIDE => p("{value} vente de {market} mise de côté", "{value} ventes de {market} mises de côté", $eNotification['content']['sales'], [
				'market' => $this->getActor($eNotification)
			]),
			NotificationLib::MARKET_DEVICE_CARD => p("{value} carte de {market} à vérifier", "{value} cartes de {market} à vérifier", $eNotification['content']['cards'], [
				'market' => $this->getActor($eNotification)
			])
		};

	}

	public function getGroupText(\notification\Notification $eNotificationHead): string {

		$number = $eNotificationHead['cNotificationGroup']->count();

		// La part reçue avant les nouvelles (`earlier`, cf. `\notification\NotificationLib::group()`) ne
		// dit pas « nouveau » : elle se lirait comme une seconde arrivée.
		if($eNotificationHead['earlier']) {

			return match($eNotificationHead['type']) {
				NotificationLib::CUSTOMER => p("{value} client arrivé plus tôt", "{value} clients arrivés plus tôt", $number),
				NotificationLib::INVOICE_DUE => p("{value} facture non réglée arrivée à échéance plus tôt", "{value} factures non réglées arrivées à échéance plus tôt", $number),
				NotificationLib::MARKET_DEVICE_SET_ASIDE => p("Ventes mises de côté plus tôt sur {value} marché", "Ventes mises de côté plus tôt sur {value} marchés", $number),
				NotificationLib::MARKET_DEVICE_CARD => p("Cartes à vérifier plus tôt sur {value} marché", "Cartes à vérifier plus tôt sur {value} marchés", $number)
			};

		}

		return match($eNotificationHead['type']) {
			NotificationLib::CUSTOMER => p("{value} nouveau client", "{value} nouveaux clients", $number),
			NotificationLib::INVOICE_DUE => p("{value} facture non réglée à échéance", "{value} factures non réglées à échéance", $number),
			NotificationLib::MARKET_DEVICE_SET_ASIDE => p("Ventes mises de côté sur {value} marché", "Ventes mises de côté sur {value} marchés", $number),
			NotificationLib::MARKET_DEVICE_CARD => p("Cartes à vérifier sur {value} marché", "Cartes à vérifier sur {value} marchés", $number)
		};

	}

	public function getActor(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			NotificationLib::CUSTOMER, NotificationLib::INVOICE_DUE => encode($eNotification['content']['customer']),
			NotificationLib::MARKET_DEVICE_SET_ASIDE, NotificationLib::MARKET_DEVICE_CARD => encode(new Customer($eNotification['content']['customer'])->getName())
		};

	}

	public function getDetails(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::CUSTOMER => [CustomerUi::getCategories()[$eNotification['content']['customerType']]],
			NotificationLib::INVOICE_DUE => [\notification\NotificationUi::getMoney($eNotification['amount'])],
			NotificationLib::MARKET_DEVICE_SET_ASIDE => $this->getSetAsideDetails($eNotification),
			NotificationLib::MARKET_DEVICE_CARD => [\notification\NotificationUi::getMoney($eNotification['amount'])]
		};

	}

	/**
	 * Le montant, puis le nombre de ventes que le vendeur a mises de côté lui-même. Une notification décrite avant le lot L4
	 * de caisse est en base sans `refused`, et aucune de ses ventes ne l'était.
	 */
	protected function getSetAsideDetails(\notification\Notification $eNotification): array {

		$details = [\notification\NotificationUi::getMoney($eNotification['amount'])];
		$refused = $eNotification['content']['refused'] ?? 0;

		if($refused > 0) {
			$details[] = p("{value} mise de côté par le vendeur", "{value} mises de côté par le vendeur", $refused);
		}

		return $details;

	}

	/**
	 * Le groupe d'une journée : le total des factures, des ventes mises de côté ou des cartes à vérifier, rien pour
	 * des clients, dont le groupe se lit déjà dans leurs noms.
	 */
	public function getGroupDetails(\notification\Notification $eNotificationHead): array {

		return match($eNotificationHead['type']) {
			NotificationLib::CUSTOMER => [],
			NotificationLib::INVOICE_DUE => [\notification\NotificationUi::getMoney($eNotificationHead['amountGroup'])],
			NotificationLib::MARKET_DEVICE_SET_ASIDE, NotificationLib::MARKET_DEVICE_CARD => [\notification\NotificationUi::getMoney($eNotificationHead['amountGroup'])]
		};

	}

}
?>
