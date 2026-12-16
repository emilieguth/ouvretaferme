<?php
namespace selling;

class MarketDevice extends MarketDeviceElement {

	// Le secret scelle chaque vente du service : aucune lecture courante ne le charge, et seules la vérification du
	// sceau et la prise rejouée le lisent par leur propre sélection (MarketDeviceLib::getSecret())
	public static function getSelection(): array {

		return array_values(array_diff(parent::getSelection(), ['secret']));

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canSelling();

	}

	/**
	 * La clé d'un service, son maillon et ses ventes en attente se lisent par celui qui l'a pris et par qui gère : un
	 * autre vendeur n'a pas à les recevoir, comme sur les écrans (`MarketDeviceLib::getSelectionScreen()`). Ce n'est
	 * pas `canReturnBy()`, qui demande en plus au preneur le droit d'écrire une vente : un jeton qui ne porte que la
	 * lecture du marché ne l'a pas, et le preneur y lit encore son propre service.
	 */
	public function canReadKeyBy(\user\User $eUser): bool {

		$this->expects(['structure', 'user']);

		if($eUser->empty()) {
			return FALSE;
		}

		return (
			$this['user']->is($eUser) or
			$this['structure']->canManageBy($eUser)
		);

	}

	/**
	 * Prendre un service et encaisser sous lui demandent de vendre pour la structure, comme la caisse de l'appareil
	 * le demande sur le marché (`Sale::canWrite()`, `marketDevice.p.php`). Le droit se dit ici plutôt que par le défaut
	 * d'`Element`, qui ferait suivre l'écriture à `canRead()`, ouvert à une ferme école : l'API le juge sous ce nom
	 * (`ModuleApi::validateGesture()`). Rendre un service et le déclarer perdu jugent en plus une personne nommée
	 * (`canReturnBy()`, `canDeclareLostBy()`).
	 */
	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canWriteSelling();

	}

	/**
	 * Un appareil n'envoie de vente que sur un marché qui vend. Celle qu'il envoie sur un marché qui ne vend plus
	 * (clos, terminé, facturé ou annulé) a bien eu lieu, mais elle n'entre pas dans le marché. Elle est mise de côté
	 * entière hors des totaux, en attendant que le gérant la reprenne (MarketDeviceSetAsideLib::create()). Un
	 * marché qui n'a pas encore ouvert n'a rien pu vendre, et l'envoi est refusé.
	 *
	 * Les états sont nommés ici plutôt que lus par Sale::isLocked(), qui répond à une autre question et compte
	 * aussi un panier.
	 */
	public function acceptSend(): bool {

		$this->expects(['market' => ['profile', 'preparationStatus']]);

		return $this['market']->isMarketSelling();

	}

	public function acceptSetAside(): bool {

		$this->expects(['market' => ['profile', 'preparationStatus', 'closed', 'invoice']]);

		return $this['market']->isMarketOver();

	}

	// Déclarer un poste perdu le retire des postes ouverts que voit la clôture : c'est une décision de gérant, que
	// le vendeur qui voit la liste ne prend pas
	public function canDeclareLost(): bool {
		return $this->canDeclareLostBy(\user\ConnectionLib::getOnline());
	}

	public function canDeclareLostBy(\user\User $eUser): bool {

		$this->expects(['structure']);
		return $this['structure']->canManageBy($eUser);

	}

	public function assertDeclareLost(): bool {

		return (
			$this->canDeclareLost() and
			$this->acceptDeclareLost()
		);

	}

	/**
	 * Un appareil se déclare perdu quand le marché a été clôturé sans lui et qu'il n'a pas rendu son service depuis :
	 * le constat de clôture dit qu'il manquait, celui de perte qu'il ne reviendra pas. Un service rendu a vidé sa
	 * file, il n'y a rien à perdre.
	 */
	public function acceptDeclareLost(): bool {

		$this->expects(['status', 'closedAt', 'lostAt']);

		return (
			$this['closedAt'] !== NULL and
			$this['lostAt'] === NULL and
			$this->isOpen()
		);

	}

	/**
	 * Rendre un service depuis la session : celui qui l'a pris, depuis son appareil, ou un gérant qui le déclare rendu
	 * à sa place. Un autre vendeur n'y touche pas : depuis que les envois d'un service rendu sont mis de côté, le
	 * rendre arrêterait la caisse de son collègue. Le preneur qui a perdu le rôle de vente, ou quitté la structure, ne
	 * ferme plus le poste qu'il avait pris : c'est au gérant de le fermer, ou de le déclarer perdu une fois le marché
	 * clôturé (acceptDeclareLost()).
	 */
	public function canReturn(): bool {
		return $this->canReturnBy(\user\ConnectionLib::getOnline());
	}

	/**
	 * La règle de `canReturn()` pour une personne qui n'est pas en ligne : sous une clé d'API, la personne en ligne
	 * est le compte de l'API, et c'est celle de la clé qui rend le service.
	 */
	public function canReturnBy(\user\User $eUser): bool {

		$this->expects(['structure', 'user']);

		if($eUser->empty()) {
			return FALSE;
		}

		return (
			(
				$this['user']->is($eUser) and
				$this['structure']->canWriteSellingBy($eUser)
			) or
			$this['structure']->canManageBy($eUser)
		);

	}

	public function acceptReturn(): bool {
		return $this->isOpen();
	}

	public function assertReturn(): bool {

		return (
			$this->canReturn() and
			$this->acceptReturn()
		);

	}

	public function isOpen(): bool {

		$this->expects(['status']);

		return $this['status'] === MarketDevice::OPEN;

	}

	/**
	 * Le poste de caisse tient des ventes en cours, les partage et en reçoit (lots R17 et R18) : ouvert, ni clôturé avec
	 * son marché, ni déclaré perdu. La clôture laisse le service ouvert pour les ventes payées qu'il enverra encore,
	 * mais un marché clôturé ne vend plus, et aucune vente en cours n'y reste.
	 */
	public function acceptSharing(): bool {

		$this->expects(['status', 'closedAt', 'lostAt']);

		return (
			$this->isOpen() and
			$this['closedAt'] === NULL and
			$this['lostAt'] === NULL
		);

	}

	/**
	 * Une carte attend sur le TPE et retient le poste (`\payment\TerminalLib::applyToMarket()`). Un envoi échu ne le
	 * retient plus à l'écran : son rendu le relit chez le prestataire et tranche (`MarketDeviceLib::returnService()`).
	 */
	public function isCharging(): bool {

		$this->expects(['charging']);

		return (
			$this['charging'] !== NULL and
			$this['charging']['expired'] === FALSE
		);

	}

	/**
	 * Le poste de caisse se tait depuis plus longtemps que le rythme du partage de ses ventes en cours ne le permet
	 * (lot R17) : il n'a pas de réseau, ou son écran dort. Ses ventes se lisent avec l'heure de son dernier signe, et
	 * on ne lui transfère plus de vente, qu'il ne recevrait pas avant son retour (lot R18).
	 */
	public function isSilent(): bool {

		$this->expects(['signaledAt']);

		return (
			$this['signaledAt'] === NULL or
			$this['signaledAt'] < date('Y-m-d H:i:s', \Clock::shift('-'.SellingSetting::MARKET_DEVICE_SILENCE.' seconds'))
		);

	}

	/** L'ouverture pose aussi `lastSeenAt` : tant qu'il n'a pas bougé, l'appareil n'a rien envoyé. */
	public function hasSent(): bool {

		$this->expects(['createdAt', 'lastSeenAt']);

		return $this['lastSeenAt'] !== $this['createdAt'];

	}

	public static function properties(\PropertyList $l): void {

		// crypto.randomUUID() ne tire que des uuid v4, en minuscules
		$l->property('key')
			->addAfterCheck('uuid', fn(string $key): bool => preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $key) === 1);

		// 32 octets tirés par l'appareil, en hexadécimal minuscule comme le sceau qu'il calcule avec. La colonne est
		// nullable pour les services pris avant le scellement, mais une prise sans secret ne pourrait rien envoyer
		$l->property('secret')
			->required()
			->addBeforeCast('string', fn(mixed $secret): bool => ($secret === NULL or is_string($secret)))
			->addAfterCheck('hex', fn(string $secret): bool => preg_match('/^[0-9a-f]{64}\z/', $secret) === 1);

		// Hors du rendu, un champ absent vaut 0, comme toute colonne entière non nullable que build() lit à NULL.
		// Le rendu du service n'a de sens que sur une file déclarée vide : ce 0 la dirait vide à la place de l'appareil
		$l->property('pending')
			->required(fn(\PropertyList $l): bool => $l->for === 'return');

		// Au rendu, un numéro absent serait lu à NULL puis ramené à 0, la colonne n'étant pas nullable : il
		// déclarerait le dernier numéro à la place de l'appareil
		$l->property('sequence')
			->required();

	}

}
?>
