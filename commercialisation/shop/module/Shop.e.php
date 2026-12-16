<?php
namespace shop;

class Shop extends ShopElement {

	const CUSTOMIZE_OPEN = 'shop-open';

	const WELCOME_DATE = 'date';
	const WELCOME_PRODUCTS = 'products';

	/**
	 * Le thème est chargé avec son fqn, et pas seulement son identifiant : c'est
	 * lui qui nomme la feuille de style (design-<fqn>.css), donc toute page qui
	 * affiche une boutique en a besoin.
	 */
	public static function getSelection(): array {

		return parent::getSelection() + [
			'customDesign' => Design::getSelection()
		];

	}

	public static function isEmbed(): bool {
		return get_exists('embed');
	}

	/** La boutique ne s'ouvre que depuis le site de sa structure (`embedUrl`), et la requête n'en vient pas. */
	public function isEmbedRequired(): bool {

		$this->expects(['embedOnly']);

		return (
			$this['embedOnly'] and
			self::isEmbed() === FALSE
		);

	}

	public function validateShare(\structure\Structure $eStructure, string $validatePersonal = 'canRead', string $validateShared = 'canRead'): self {

		if($this->canShare($eStructure, $validatePersonal, $validateShared) === FALSE) {
			throw new \NotAllowedAction();
		}

		return $this;

	}

	public function canShare(\structure\Structure $eStructure, string $validatePersonal = 'canRead', string $validateShared = 'canRead'): bool {

		if(
			$this->empty() or
			$this['shared'] === FALSE
		) {
			return $this->$validatePersonal();
		} else {

			$this->expects(['shared']);

			return (
				($validateShared === 'canRead' and ($this->canRead() or $this->canShareRead($eStructure))) or
				($validateShared === 'canWrite' and $this->canWrite() and $this->acceptWrite())
			);

		}

	}

	public function isApproximate(): bool {

		$this->expects(['approximate', 'paymentWallet']);

		return (
			$this['approximate'] and
			$this->isCardProposed() === FALSE and
			$this['paymentWallet'] === FALSE
		);

	}

	/**
	 * La carte compte comme proposée au client. Une boutique collective peut l'allumer avant que son panier ne demande
	 * de mode de règlement (`hasPayment`) : la carte n'y pèse qu'à partir de là. Une boutique personnelle se lit sur
	 * `paymentCard` seul.
	 */
	public function isCardProposed(): bool {

		$this->expects(['paymentCard']);

		if($this['paymentCard'] === FALSE) {
			return FALSE;
		}

		if($this->isPersonal()) {
			return TRUE;
		}

		$this->expects(['hasPayment']);

		return $this['hasPayment'];

	}

	public function isShared(): bool {

		$this->expects(['shared']);
		return $this['shared'];

	}

	/**
	 * Un partenaire d'une boutique partagée ne compte que ses ventes, comme il ne lit que les siennes
	 * (`canSelectStructure()`) : un total de la boutique à côté de sa liste ne correspondrait à rien de ce
	 * qu'il voit, et le chiffre des autres s'en déduirait par différence (décidé le 21/10).
	 */
	public function isStructureBound(\structure\Structure $eStructure): bool {

		$this->expects(['shared', 'structure']);

		return (
			$this['shared'] and
			$this['structure']->is($eStructure) === FALSE
		);

	}

	/**
	 * Seul l'animateur d'une boutique partagée choisit le producteur dont il lit les ventes et les produits :
	 * un partenaire ne lit que les siens, sans quoi il lirait le client, l'état et le montant des ventes d'un autre.
	 */
	public function canSelectStructure(\structure\Structure $eStructure): bool {

		$this->expects(['shared', 'structure']);

		return (
			$this['shared'] and
			$this['structure']->is($eStructure)
		);

	}

	public function getStructureBound(\structure\Structure $eStructure): \structure\Structure {
		return $this->isStructureBound($eStructure) ? $eStructure : new \structure\Structure();
	}

	public function isPersonal(): bool {

		$this->expects(['shared']);
		return $this['shared'] === FALSE;

	}

	public function isAmap(): bool {

		$this->expects(['structure' => ['type']]);
		return $this['structure']->isAmap();

	}

	/**
	 * Les réglages qu'une AMAP ne fait pas sur sa boutique : son écran de paramètres et ses modes de livraison
	 * sont ceux d'une ferme, refusés à l'AMAP, qui règle sa boutique dans ses propres paramètres.
	 */
	public function acceptNotAmap(): bool {

		$this->expects(['structure' => ['type']]);
		return $this['structure']->isAmap() === FALSE;

	}

	public function isOpen(): bool {

		$this->expects(['status']);
		return $this['status'] === Shop::OPEN;

	}

	public function isClosed(): bool {

		$this->expects(['status']);
		return $this['status'] === Shop::CLOSED;

	}

	/**
	 * La boutique ne sert pas ses clients : sa structure l'a fermée, ou l'AMAP a éteint sa fonction boutique
	 * (`acceptAmapShop()`), qui la ferme sans toucher à son état. C'est la seule question que posent les écrans
	 * de la boutique, en tête comme sur chaque livraison, pour qu'aucun ne la dise ouverte quand un autre la dit fermée.
	 */
	public function isClosedToCustomers(): bool {

		return (
			$this->isClosed() or
			$this->acceptAmapShop() === FALSE
		);

	}

	public function isDeleted(): bool {

		$this->expects(['status']);
		return $this['status'] === Shop::DELETED;

	}

	public function canShareRead(\structure\Structure $e): bool {

		return (
			$e->canWrite() and
			\shop\ShareLib::match($this, $e)
		);

	}

	/**
	 * `canShareRead()` pour le compte connecté : membre d'une structure qui participe à la boutique. La liste des
	 * participations se lit une fois par boutique (`ShareLib::getByShop()`), et la page la reprend ensuite.
	 */
	public function canShareReadOnline(): bool {

		if(\structure\MemberLib::getOnline()->empty()) {
			return FALSE;
		}

		return ShareLib::getByShop($this)->contains(fn(Share $eShare) => $eShare['structure']->canWrite());

	}

	/**
	 * La boutique d'une AMAP est celle de ses adhérents : une fiche active de l'AMAP, que seul son bureau pose
	 * (`amap\CustomerLib`). Une commande y ferait entrer chez l'AMAP, comme adhérent, quiconque a un compte.
	 */
	public function acceptAmapCustomer(\selling\Customer $e): bool {

		return (
			$e->notEmpty() and
			$e['structure']->is($this['structure']) and
			$e->acceptAmapHome() and
			$this->acceptAmapShop()
		);

	}

	/**
	 * La boutique d'une AMAP ne sert ses adhérents que si l'AMAP l'a allumée : éteinte, seuls le bureau
	 * et les producteurs la lisent encore, et les adhérents passent leurs commandes par date par le
	 * contrat. Une boutique qui n'est pas celle d'une AMAP n'a pas d'option à lire.
	 */
	public function acceptAmapShop(): bool {

		$this->expects(['structure' => ['type']]);

		return (
			$this['structure']->isAmap() === FALSE or
			$this['structure']->conf(\amap\Configuration::class)->hasFeature('shop')
		);

	}

	public function canCustomerRead(\selling\Customer $e): bool {

		// Sans le type, `isAmap()` lirait une clé absente et rendrait faux : la garde tomberait ouverte.
		$this->expects(['limitCustomers', 'limitGroups', 'structure' => ['type']]);

		if($this['structure']->isAmap()) {

			return (
				$this->acceptAmapCustomer($e) or
				$this->canRead() or
				$this->canShareReadOnline()
			);

		}

		return (
			($this['limitCustomers'] === [] and $this['limitGroups'] === []) or
			$this->canRead() or
			($e->notEmpty() and in_array($e['id'], $this['limitCustomers'])) or
			($e->notEmpty() and array_intersect($e['groups'], $this['limitGroups']))
		);

	}

	public function acceptPublicRead(): bool {
		return $this->isClosed() === FALSE;
	}

	public function assertPublicRead(\selling\Customer $eCustomer): bool {

		return (
			$this->canCustomerRead($eCustomer) and (
				$this->acceptPublicRead() or
				($this->canWrite() and $this->acceptWrite())
			)
		);

	}

	public function acceptAnonymous(): bool {
		return $this['type'] === Shop::PRIVATE;
	}

	public function assertAll(): bool {
		return $this['structure']->canWriteSelling();
	}

	public function canRead(): bool {

		$this->expects(['structure', 'shared']);
		return $this['structure']->canSelling();

	}

	public function acceptCreate(): bool {

		$this->expects(['structure']);

		return match($this['shared']) {
			NULL => ($this->acceptCreateNotShared() or $this->acceptCreateShared()),
			FALSE => $this->acceptCreateNotShared(),
			TRUE => $this->acceptCreateShared()
		};

	}

	public function acceptCreateNotShared(): bool {

		$this->expects(['structure']);

		return $this['structure']->isProducer();

	}

	public function acceptCreateShared(): bool {

		$this->expects(['structure']);

		// Une AMAP n'a qu'une boutique, celle qui naît avec elle : son calendrier de distributions s'y
		// adosse date par date (`amap\Distribution.shopDate`, UNIQUE), et une seconde boutique donnerait
		// deux calendriers au même collectif. Le compte se borne à l'AMAP : une structure de type `shop` en
		// ouvre autant qu'elle veut.
		if($this['structure']->isAmap()) {
			return ShopLib::getByAmap($this['structure'])->empty();
		}

		return $this['structure']->isShop();

	}

	/**
	 * Une boutique pleine (`ShareLib::isFull()`) n'invite plus : l'invitation ne mènerait nulle part, son
	 * acceptation étant refusée au plafond.
	 */
	public function acceptInviteProducer(): bool {

		$this->expects(['shared', 'status']);

		return (
			$this['shared'] and
			$this['status'] !== Shop::DELETED and
			ShareLib::isFull($this) === FALSE
		);

	}

	public function acceptShare(): bool {

		$this->expects(['structure', 'shared', 'status']);

		return (
			$this['shared'] === FALSE and
			$this['status'] !== Shop::DELETED and
			$this['structure']->isProducer()
		);

	}

	/**
	 * Le geste reste proposé à une boutique qui ne remplit pas cette condition : c'est le panneau qui
	 * l'explique et qui renvoie associer un catalogue, une entrée disparue n'apprenant rien à
	 * personne. Seule l'action la pose, en deuxième garde de `doShare`.
	 */
	public function acceptShareCatalog(): bool {

		return ShopLib::hasCatalogToShare($this);

	}

	/**
	 * Posée par l'action seule, comme `acceptShareCatalog()` : le panneau affiche le refus avec le
	 * nombre de commandes qui attendent, au lieu d'une entrée qui disparaîtrait sans explication.
	 */
	public function acceptCutPayment(): bool {

		return ShopLib::countWaitingCardPayment($this) === 0;

	}

	public function acceptUnshare(): bool {

		$this->expects(['structure', 'shared', 'status']);

		return (
			$this['shared'] === TRUE and
			$this['status'] !== Shop::DELETED and
			$this['structure']->isProducer()
		);

	}

	// L'organisatrice d'une boutique collective ouverte à la carte partagée la règle elle-même
	public function acceptSharedCard(): bool {

		$this->expects(['shared', 'structure']);

		return (
			$this->isShared() and
			ShopSetting::isSharedCardActive($this['structure'])
		);

	}

	public function acceptWallet(): bool {

		return $this['type'] === Shop::PRIVATE;

	}

	public function canCreate(): bool {

		$this->expects(['structure']);

		return (
			$this['structure']->canManage()
		);

	}

	public function canWrite(): bool {

		$this->expects(['structure']);

		return $this['structure']->canManage();

	}

	public function acceptWrite(): bool {

		$this->expects(['status']);

		return $this['status'] !== Shop::DELETED;

	}

	/**
	 * La boutique d'une AMAP porte son calendrier de distributions (`amap\Distribution.shopDate`) et les producteurs qui
	 * y livrent : elle ne se supprime pas. Seule la fin de l'AMAP l'efface (`amap\CloseLib`), par `ShopLib`.
	 */
	public function acceptDelete(): bool {

		$this->expects(['status', 'structure' => ['type']]);

		return (
			$this->acceptWrite() and
			$this['structure']->isAmap() === FALSE
		);

	}

	public function countPaymentMethods(): int {

		if($this['hasPayment']) {

			return (
				(int)$this['paymentCard'] +
				(int)$this['paymentWallet'] +
				(int)$this['paymentTransfer'] +
				(int)$this['paymentOffline']
			);

		} else {
			return 0;
		}

	}

	public function acceptCancelPaymentMethod(?string $fqn): int {

		switch($fqn) {

			case \payment\MethodLib::ONLINE_CARD :
				return FALSE;

			case \payment\MethodLib::WALLET :
				return ($this->markWalletAsPaid() === FALSE);

			case \payment\MethodLib::TRANSFER :
			case NULL :
				return TRUE;

		}

	}

	public function markWalletAsPaid(): bool {

		return match($this['structure']->conf(\selling\Configuration::class)['walletShopPaymentStatus']) {
			\selling\Configuration::PAID => ($this->isApproximate() === FALSE),
			\selling\Configuration::NOT_PAID => FALSE,
		};

	}

	public function acceptFeature(string $feature): bool {
		return ShopLib::acceptFeature($this, $feature);
	}

	/**
	 * Une boutique collective ne range ses produits par rayons que sur
	 * sharedGroup = DEPARTMENT : dans les autres cas il n'y a rien à parcourir,
	 * et le réglage n'a donc pas à être proposé.
	 */
	public function acceptCustomTabs(): bool {
		return (
			($this->isShared() === FALSE) or
			($this->isShared() === TRUE and $this['sharedGroup'] === Shop::DEPARTMENT)
		);
	}

	public static function properties(\PropertyList $l): void {

		$l->property('structure')
			->addAfterCast('loaded', function(?string $structure) {

				$this['structure'] = \structure\StructureLib::getById($structure);

			})
			->replaceCheck(function() {

				return $this['structure']->notEmpty() and $this['structure']->canManage();

			});

		// Une boutique ne devient supprimée que par ShopLib::delete(), qui sort ses producteurs et ferme ses dates, et une
		// route n'y mène que par doDelete, sous acceptDelete(). DELETED posté sur status sauterait ce ménage et cette garde.
		$l->property('status')
			->replaceCheck(fn(?string $status): bool => (Shop::model()->check('status', $status) and $status !== Shop::DELETED));

		$l->property('fqn')
			->addAfterCast('lowercase', function(?string &$fqn, \PropertyList $l) {

				if($l->for === 'update') {
					$this['oldFqn'] = $this['fqn'];
				}

				// La colonne est en ascii_bin : sans cette normalisation, deux adresses qui ne
				// diffèrent que par la casse cohabitent en base et se confondent dans une URL.
				if($fqn !== NULL) {
					$fqn = strtolower($fqn);
				}

			});

		$l->property('email')
			->addAfterCheck('empty', function(?string $email) {

				if($this['shared']) {
					return ($email !== NULL);
				} else {
					return TRUE;
				}

			});

		$l->property('terms')
			->addAfterCheck('content', function(?string $terms) {

				return (
					$terms === NULL or
					mb_strlen(strip_tags($terms)) > 0
				);

			});

		// La page publique d'une boutique réservée à l'intégration redirige vers cette adresse (isEmbedRequired())
		$l->property('embedOnly')
			->addAfterCheck('url', function(bool $embedOnly): bool {

				$this->expects(['embedUrl']);

				return (
					$embedOnly === FALSE or
					$this['embedUrl'] !== NULL
				);

			});

		$l->property('commentCaption')
			->addAfterCast('comment', function(?string &$caption, \PropertyList $l) {

				if($l->isBuilt('comment') === FALSE) {
					return TRUE;
				}

				if($this['comment'] === FALSE) {
					$caption = NULL;
				}

			});

		$l->property('payment')
			->replaceCheck(function() {

				$this->expects(['paymentCard', 'paymentOffline', 'paymentTransfer', 'paymentWallet']);

				return (
					$this['paymentCard'] or
					$this['paymentOffline'] or
					$this['paymentTransfer'] or
					$this['paymentWallet']
				);

			});

		// Une structure qui a choisi que personne n'encaisse ne propose pas la carte : le client ne la verrait pas. La carte
		// d'une boutique collective n'est pas encaissée par l'organisatrice mais par chaque producteur, sur son compte : elle
		// demande le drapeau (étape `shared`) et des producteurs qui peuvent tous la recevoir (étape `sharedLinked`).
		$l->property('paymentCard')
			->addAfterCheck('cardPartnerNone', function(bool $paymentCard): bool {

				$this->expects(['structure', 'shared']);

				return (
					$paymentCard === FALSE or
					$this->isShared() or
					\payment\ConfigurationLib::isCardPartnerNone($this['structure']) === FALSE
				);

			})
			->addAfterCheck('shared', function(bool $paymentCard): bool {

				$this->expects(['shared']);

				return (
					$paymentCard === FALSE or
					$this->isPersonal() or
					$this->acceptSharedCard()
				);

			})
			->addAfterCheck('sharedLinked', function(bool $paymentCard): bool {

				return (
					$paymentCard === FALSE or
					$this->isPersonal() or
					ShareLib::isCardLinked($this)
				);

			});

		$l->property('paymentWallet')
			->addAfterCast('feature', function(bool &$status) {

				if($this['structure']->conf(\structure\Feature::class)['hasWallet'] === FALSE) {
					$status = FALSE;
				}

			});

		$l->property('paymentMethod')
			->replaceCheck(function(\payment\Method $eMethod): bool {

				if($eMethod->empty()) {
					return TRUE;
				}

				$this->expects(['structure', 'hasPayment']);

				if($this['hasPayment']) {
					return FALSE;
				}

				$cMethod = \payment\MethodLib::getDefaultForShop($this['structure']);

				return $cMethod->offsetExists($eMethod['id']);

			});

		foreach(['emailOpenWeekday', 'emailOpenTime'] as $property) {

			$l->property($property)
				->addAfterCheck('required', function(mixed $value, \PropertyList $l): bool {

					return (
						$value !== NULL or
						$l->isBuilt('emailOpen') === FALSE or
						$this['emailOpen'] === FALSE
					);

				});

		}

		$l->property('limitCustomers')
			->addAfterCast('collection', fn(mixed &$customers) => \selling\CustomerLib::buildCollection($this, $customers, FALSE));

		$l->property('limitGroups')
			->addAfterCast('collection', fn(mixed &$groups) => \selling\CustomerGroupLib::buildCollection($this, $groups, TRUE));

		$l->property('customColor')
			->addAfterCheck('contrast', function(?string $color): bool {

				if(
					$color === NULL or
					strcasecmp($color, $this['customColor'] ?? '') === 0
				) {
					return TRUE;
				}

				$contrast = \util\ColorUi::getContrast($color, isTextBlack: FALSE);

				return ($contrast === NULL or $contrast >= 3.0);

			});

		$l->property('customBackground')
			->addAfterCheck('light', function(?string $color): bool {

				if($color === NULL) {
					return TRUE;
				}

				$average = array_sum([
					hexdec(substr($color, 1, 2)),
					hexdec(substr($color, 3, 2)),
					hexdec(substr($color, 5, 2)),
				]) / 3;

				return ($average > 200);

			});

		$l->property('customFont')
			->replaceCheck(function(?string $customFont): bool {
				return $customFont === NULL or \main\CustomizeUi::isCustomFont($customFont, \main\CustomizeUi::CUSTOM_FONTS);
			});

		$l->property('customTitleFont')
			->replaceCheck(function(?string $customFont): bool {
				return $customFont === NULL or \main\CustomizeUi::isCustomFont($customFont, \main\CustomizeUi::CUSTOM_TITLE_FONTS);
			});

		$l->property('shopShare')
			->addAfterCheck('empty', function(?string $value): bool {
				return ($value !== NULL);
			});

		$l->property('shared')
			->addAfterCheck('structure', function(bool $shared): bool {

				return match($shared) {
					TRUE => $this->acceptCreateShared(),
					FALSE => $this->acceptCreateNotShared()
				};

			});

	}

	public function build(array $properties, array $input, \PropertyList $l = new \PropertyList()): void {

		// Une boutique collective n'a pas d'autre mode de règlement que la carte : l'éteindre ne laisse rien à proposer
		if(
			array_intersect($properties, ['paymentCard', 'paymentOffline', 'paymentTransfer', 'paymentWallet']) and
			$this->isPersonal()
		) {
			$properties[] = 'payment';
		}

		parent::build($properties, $input, $l);

	}

}
?>
