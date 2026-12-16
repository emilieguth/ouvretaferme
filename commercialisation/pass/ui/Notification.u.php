<?php
namespace pass;

/**
 * Ce que le package `pass` apporte au centre de notifications côté affichage : les mots et l'icône d'un abonnement
 * souscrit en ligne, et d'un débit d'échéance sur carte qui n'aboutit pas.
 *
 * Pendant du `NotificationLib` du même package. Le contrat de la paire est écrit dans `base/notification/CLAUDE.md` et
 * tenu par `base/notification/test/NotificationTypeSentinel.t.php`. Nom fixe et sans suffixe `Ai`, pour la même raison
 * que le Lib.
 */
class NotificationUi {

	public function getTypeName(string $type): string {

		return match($type) {
			NotificationLib::SUBSCRIPTION => s("Nouvel abonnement en boutique"),
			NotificationLib::CARD_FAILED => s("Débit d'échéance refusé")
		};

	}

	public function getTypeDescription(string $type, \structure\Structure $eStructure): string {

		return match($type) {
			NotificationLib::SUBSCRIPTION => s("Un client s'abonne à une offre sur une boutique en ligne."),
			NotificationLib::CARD_FAILED => s("La carte d'un abonné refuse le débit d'une échéance.")
		};

	}

	/** @return array [classes, svg] */
	public function getIcon(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::SUBSCRIPTION => ['util-icon-commercialisation', \Asset::icon('arrow-repeat')],
			NotificationLib::CARD_FAILED => ['util-icon-commercialisation', \Asset::icon('credit-card')]
		};

	}

	/**
	 * Une offre au nombre de livraisons n'a pas de première date : la phrase s'arrête alors à l'offre.
	 */
	public function getText(\notification\Notification $eNotification): string {

		$values = [
			'customer' => $this->getActor($eNotification),
			'offer' => encode($eNotification['content']['offer'])
		];

		return match($eNotification['type']) {
			NotificationLib::SUBSCRIPTION => ($eNotification['content']['startAt'] === NULL) ?
				s("{customer} s'abonne à {offer}", $values) :
				s("{customer} s'abonne à {offer} à partir du {date}", $values + ['date' => PassUi::getDate($eNotification['content']['startAt'])]),
			NotificationLib::CARD_FAILED => $this->getCardFailedText($eNotification, $values)
		};

	}

	/**
	 * Un débit illisible n'est pas un refus de la carte : le prestataire ne dit pas encore s'il a débité. Un compte que
	 * le prestataire n'autorise pas à encaisser ne présente pas la carte : c'est le dossier de la structure qui bloque.
	 * Une notification émise avant que son contenu porte `chargesPending` garde la phrase du refus.
	 */
	private function getCardFailedText(\notification\Notification $eNotification, array $values): string {

		$values['date'] = \util\DateUi::numeric($eNotification['content']['dueAt']);

		if($eNotification['content']['card'] === Payment::UNKNOWN) {
			return s("Le débit de l'échéance du {date} de {customer} reste à vérifier", $values);
		}

		if(($eNotification['content']['chargesPending'] ?? NULL) !== NULL) {
			return s("Finissez votre dossier chez {provider} pour encaisser l'échéance du {date} de {customer}", $values + ['provider' => encode($eNotification['content']['chargesPending'])]);
		}

		return s("La carte de {customer} refuse le débit de l'échéance du {date}", $values);

	}

	public function getGroupText(\notification\Notification $eNotificationHead): string {

		$number = $eNotificationHead['cNotificationGroup']->count();
		$values = ['offer' => encode($eNotificationHead['content']['offer'])];

		// Un compte que le prestataire n'autorise pas à encaisser fait échouer le même matin chaque débit de l'offre : le
		// groupe est l'affichage courant de ce cas, et la dernière notification dit la cause de toutes. Une notification
		// émise avant que son contenu porte `chargesPending` n'a pas la clé
		if(
			$eNotificationHead['type'] === NotificationLib::CARD_FAILED and
			($eNotificationHead['content']['chargesPending'] ?? NULL) !== NULL
		) {

			$values['provider'] = encode($eNotificationHead['content']['chargesPending']);

			return $eNotificationHead['earlier'] ?
				p("{value} échéance de {offer} attendait plus tôt votre dossier chez {provider}", "{value} échéances de {offer} attendaient plus tôt votre dossier chez {provider}", $number, $values) :
				p("{value} échéance de {offer} attend votre dossier chez {provider}", "{value} échéances de {offer} attendent votre dossier chez {provider}", $number, $values);

		}

		// La part reçue avant les nouvelles (`earlier`, cf. `\notification\NotificationLib::group()`) ne dit pas
		// « nouveau » : elle se lirait comme une seconde arrivée.
		if($eNotificationHead['earlier']) {

			return match($eNotificationHead['type']) {
				NotificationLib::SUBSCRIPTION => p("{value} abonnement à {offer} souscrit plus tôt", "{value} abonnements à {offer} souscrits plus tôt", $number, $values),
				NotificationLib::CARD_FAILED => p("{value} débit refusé plus tôt sur {offer}", "{value} débits refusés plus tôt sur {offer}", $number, $values)
			};

		}

		return match($eNotificationHead['type']) {
			NotificationLib::SUBSCRIPTION => p("{value} nouvel abonnement à {offer}", "{value} nouveaux abonnements à {offer}", $number, $values),
			NotificationLib::CARD_FAILED => p("{value} débit refusé sur {offer}", "{value} débits refusés sur {offer}", $number, $values)
		};

	}

	public function getActor(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			NotificationLib::SUBSCRIPTION, NotificationLib::CARD_FAILED => ($eNotification['content']['customer'] === NULL) ? s("Anonyme") : encode($eNotification['content']['customer'])
		};

	}

	/**
	 * La boutique et le montant, comme une commande reçue en boutique.
	 */
	public function getDetails(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::SUBSCRIPTION => [encode($eNotification['content']['shop']), \notification\NotificationUi::getMoney($eNotification['amount'])],
			NotificationLib::CARD_FAILED => [encode($eNotification['content']['offer']), \notification\NotificationUi::getMoney($eNotification['amount'])]
		};

	}

	public function getGroupDetails(\notification\Notification $eNotificationHead): array {

		return match($eNotificationHead['type']) {
			NotificationLib::SUBSCRIPTION => [encode($eNotificationHead['content']['shop']), \notification\NotificationUi::getMoney($eNotificationHead['amountGroup'])],
			NotificationLib::CARD_FAILED => [encode($eNotificationHead['content']['offer']), \notification\NotificationUi::getMoney($eNotificationHead['amountGroup'])]
		};

	}

}
?>
