<?php
namespace selling;

class Customer extends CustomerElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'structure' => \structure\StructureElement::getSelection(),
			'user' => ['email'],
			'category' => fn($e) => $e->getCategory(),
			'cGroup?' => fn($e) => fn() => \selling\CustomerGroupLib::askCollection($e['groups'], $e['structure']),
		];

	}

	public function getLegalName(): string {
		return ($this['legalName'] ?? $this['name']);
	}

	public function getName(): ?string {

		if($this->empty()) {
			return s("Anonyme");
		} else if($this->offsetExists('name') === FALSE) {
			// Un délégué dont la ligne n'existe plus est hydraté avec son seul id : une fiche supprimée
			// avant que sa cagnotte ne l'interdise reste nommée par les lignes de cette cagnotte
			return s("Client supprimé");
		} else {
			return $this['name'];
		}

	}

	/** Le SIREN du client, tête de son SIRET : la fiche ne porte pas les deux. */
	public function getSiren(): ?string {

		if($this->empty() or $this['siret'] === NULL) {
			return NULL;
		}

		return mb_substr($this['siret'], 0, 9);

	}

	/**
	 * Les adresses où partent les documents du type : celles de son champ, sinon l'adresse principale.
	 *
	 * @return string[]
	 */
	public function getDocumentEmails(string $type): array {

		$property = match($type) {
			Pdf::ORDER_FORM => 'orderFormEmail',
			Pdf::DELIVERY_NOTE => 'deliveryNoteEmail',
			Pdf::INVOICE => 'invoiceEmail',
		};

		$this->expects([$property, 'email']);

		if($this[$property] !== NULL) {
			return self::splitEmails($this[$property]);
		} else if($this['email'] !== NULL) {
			return [$this['email']];
		} else {
			return [];
		}

	}

	/**
	 * Une liste d'adresses saisie avec des virgules ou des points-virgules, sans les vides ni les doublons :
	 * deux adresses qui ne diffèrent que par la casse comptent pour une, la première écrite.
	 *
	 * @return string[]
	 */
	public static function splitEmails(?string $emails): array {

		$list = [];

		foreach(preg_split('/[,;]/', $emails ?? '') as $email) {

			$email = trim($email);

			if($email !== '') {
				$list[mb_strtolower($email)] ??= $email;
			}

		}

		return array_values($list);

	}

	public function calculateNumber(): ?string {

		return SellingSetting::CUSTOMER.$this['document'];

	}

	public function getCategory(): string {

		$this->expects(['type', 'destination']);

		if($this['destination'] === Customer::COLLECTIVE) {
			return Customer::COLLECTIVE;
		} else {
			return $this['type'];
		}

	}

	public function getTextCategory(bool $short = FALSE): string {

		return match($this->getCategory()) {
			Customer::COLLECTIVE => $short ? s("Point de vente") : s("Point de vente pour les particuliers"),
			Customer::PRIVATE => $short ? s("Particulier") : s("Client particulier"),
			Customer::PRO => $short ? s("Professionnel") : s("Client professionnel")
		};

	}

	public function siren(): string {

		$this->expects(['siret']);

		return mb_substr($this['siret'], 0, 9);

	}

	public function acceptHasWallet(): bool {

		return (
			$this->notEmpty() and
			$this->isPrivate() and
			$this->isIndividual()
		);

	}

	public function acceptEnableWallet(): bool {

		return (
			$this['structure']['isLegal'] and
			$this->acceptHasWallet() and
			$this->acceptWallet() === FALSE
		);

	}

	public function acceptDisableWallet(): bool {

		return (
			$this->acceptWallet()
		);

	}

	/**
	 * Un abonnement réglé par la cagnotte débite une part à chaque livraison faite : tant qu'il en reste à faire ou à
	 * régler, la cagnotte reste active. `passWalletHeld` vient de `\pass\PassLib::isWalletHeldByCustomer()` ou de
	 * `\pass\PassLib::fillWalletHeld()`.
	 */
	public function acceptDisableWalletPass(): bool {

		$this->expects(['passWalletHeld']);

		return ($this['passWalletHeld'] === FALSE);

	}

	public function hasWalletHistory(): bool {

		return (
			$this['walletLastCredit']->notEmpty() or
			$this['walletLastDebit']->notEmpty()
		);

	}

	/**
	 * Cette fiche peut-elle être absorbée par une autre ?
	 *
	 * Une fiche déjà fusionnée n'a plus d'historique à donner. Une cagnotte est un engagement
	 * financier nominatif : elle se solde sur sa propre fiche, elle ne se transporte pas (décision de
	 * l'utilisateur du 2026-09-06). C'est `usedWallet` et non `wallet` qui le dit : désactiver une
	 * cagnotte remet `wallet` à NULL et laisse ses lignes en place, si bien qu'un solde nul et une
	 * cagnotte jamais ouverte ne se distinguent plus (décision du 2026-09-06).
	 */
	public function acceptMerged(): bool {

		return (
			$this['mergedTo']->empty() and
			$this['usedWallet'] === FALSE
		);

	}

	/**
	 * ⚠️ Héritage coupé : sans ce `acceptDelete()`, la suppression retombe sur `acceptWrite()`, qui
	 * ne connaît que la structure. La condition de celui-ci est donc reprise ici, faute de quoi
	 * supprimer deviendrait possible là où écrire ne l'est pas.
	 */
	public function acceptDelete(): bool {

		return (
			$this->acceptWrite() and
			$this['usedWallet'] === FALSE
		);

	}

	/** UNIQUE(structure, user) : une fiche ne porte qu'un compte, deux comptes ne se réunissent pas. */
	public function acceptMergeUser(Customer $eCustomerMerged): bool {

		return (
			$this['user']->empty() or
			$eCustomerMerged['user']->empty() or
			$this['user']->is($eCustomerMerged['user'])
		);

	}

	/**
	 * La fusion déplace les abonnements de la fiche absorbée (`\pass\PassLib::updateCustomer()`) : un particulier dont un
	 * abonnement a des livraisons à faire ne va pas dans une fiche pro, comme il ne devient pas pro (`category.pass`).
	 * `passActive` vient de `\pass\PassLib::hasActiveByCustomer()`.
	 */
	public function acceptMergePass(Customer $eCustomerMerged): bool {

		$this->expects(['type']);
		$eCustomerMerged->expects(['type', 'passActive']);

		return (
			$this['type'] !== Customer::PRO or
			$eCustomerMerged['type'] === Customer::PRO or
			$eCustomerMerged['passActive'] === FALSE
		);

	}

	public function acceptWallet(): bool {

		return (
			$this->notEmpty() and
			$this['wallet'] !== NULL
		);

	}

	/**
	 * Un point de vente sort de la comptabilité client, dans les deux sens, et les trois accept*
	 * ci-dessous le disent chacun pour leur compte : c'est un lieu et non quelqu'un qui emporte des
	 * produits, il n'a ni nature à déclarer ni raison d'être écarté d'un périmètre où il n'entre pas.
	 * Trois questions distinctes qui partagent un motif, sans se subordonner l'une à l'autre.
	 */
	public function acceptAccountingIgnore(): bool {

		return (
			$this->notEmpty() and
			$this['accountingIgnoredAt'] === NULL and
			$this->isCollective() === FALSE
		);

	}

	/**
	 * Le client est-il écarté de la précomptabilité, et sa structure y a-t-elle accès ?
	 *
	 * Sert à la fois à afficher la section « Comptabilité » du formulaire et à décider si la
	 * propriété est modifiable : sans elle, un POST pourrait écarter un client par un chemin que
	 * l'écran ne propose pas.
	 */
	public function acceptAccountingRestore(): bool {

		return (
			$this->notEmpty() and
			$this['structure']->hasAccounting() and
			$this['accountingIgnoredAt'] !== NULL and
			$this->isCollective() === FALSE
		);

	}

	/**
	 * Un client écarté de la précomptabilité n'a pas de nature à déclarer, ses ventes n'allant nulle
	 * part. ⚠️ Ce n'est plus l'exclusif de acceptAccountingRestore() : sur un point de vente les deux
	 * répondent FALSE ensemble.
	 */
	public function acceptAccountingNature(): bool {

		return (
			$this->notEmpty() and
			$this['structure']->hasAccounting() and
			$this['accountingIgnoredAt'] === NULL and
			$this->isCollective() === FALSE
		);

	}

	/** Ne répond pas seule à « la section est-elle offerte » : assertSelfConsumption() la complète. */
	public function assertAccountingNature(): bool {

		return (
			$this->acceptAccountingNature() and
			$this->canManage()
		);

	}

	/**
	 * Expression unique de l'offre, lue par CustomerUi::updateSelfConsumption() et par
	 * CustomerLib::getPropertiesUpdate(). Un côté plus étroit que l'autre construirait des propriétés
	 * qu'aucun champ n'a rendues, et « champ non posté » vaut NULL (framework/core/Data.php:1795) :
	 * les deux colonnes seraient effacées par un enregistrement qui ne les montrait pas.
	 *
	 * ⚠️ Le droit vient en premier pour que le `and` court-circuite : le troisième terme lit le plan
	 * comptable, donc emprunte StructureLib::connectDatabase(). Placé avant, il ferait payer la
	 * connexion comptable à tout appelant de getPropertiesUpdate(), l'API et les tests compris.
	 * Une nature déjà déclarée répond avant lui pour la même raison, et parce qu'un client déclaré
	 * doit garder sa fiche même si le plan a perdu son compte de produit.
	 */
	public function assertSelfConsumption(): bool {

		return (
			$this->assertAccountingNature() and (
				$this['accountingNature'] !== NULL or
				CustomerLib::hasSelfConsumptionProductAccount($this)
			)
		);

	}

	public function acceptPublicWalletOnline(): bool {

		return (
			$this->acceptWallet() and
			$this['structure']->conf(Configuration::class)['walletOnline'] and
			\payment\LinkLib::getWalletPartner($this['structure']) !== NULL
		);

	}

	public function acceptSaleMarket(): bool {

		return (
			$this->notEmpty() and
			$this->isPrivate() and
			$this->isIndividual()
		);

	}

	public function acceptMarket(): bool {

		return (
			$this->notEmpty() and
			$this->isCollective()
		);

	}

	public function acceptAmap(): bool {

		$this->expects(['structure' => ['type']]);

		return $this['structure']->isAmap();

	}

	/** Une AMAP fermée garde ses adhérents et n'en prend plus de nouveaux (`Structure::acceptNewCustomer()`). */
	public function acceptAmapCreate(): bool {

		$this->expects(['structure' => ['type', 'status']]);

		return (
			$this->acceptAmap() and
			$this['structure']->acceptNewCustomer()
		);

	}

	public function acceptAmapHome(): bool {

		$this->expects(['status', 'mergedTo']);

		return (
			$this->acceptAmap() and
			$this['status'] === Customer::ACTIVE and
			$this['mergedTo']->empty()
		);

	}

	/**
	 * Une fiche s'invite à créer son compte tant qu'aucun compte ne la porte. La fiche collective d'un
	 * marché, qui sert tous les passants, ne se rattache à personne.
	 */
	public function acceptInvite(): bool {

		$this->expects(['user', 'destination']);

		return (
			$this['user']->empty() and
			$this['destination'] !== Customer::COLLECTIVE
		);

	}

	/**
	 * Le bureau invite un adhérent actif à créer son compte, à l'adresse de sa fiche, et renvoie une
	 * invitation en cours : `CustomerInviteLib::prepareInvite()` la remplace. Une fiche absorbée par
	 * une fusion est inactive, et ne s'invite donc pas.
	 */
	public function acceptAmapInvite(): bool {

		$this->expects(['email', 'user', 'status']);

		return (
			$this->acceptAmap() and
			$this['status'] === Customer::ACTIVE and
			$this['email'] !== NULL and
			$this['user']->empty()
		);

	}

	/**
	 * Le bureau renouvelle l'adhésion d'un adhérent actif qui arrive à son terme (`renewable`, posé
	 * par `amap\MembershipLib::fillForCustomers()`). Un adhérent retiré le jour même garde une
	 * adhésion valide jusqu'à ce jour, et ne se renouvelle pas pour autant.
	 */
	public function acceptAmapRenew(): bool {

		$this->expects(['status', 'eMembership']);

		return (
			$this->acceptAmap() and
			$this['status'] === Customer::ACTIVE and
			$this['eMembership']->notEmpty() and
			$this['eMembership']['renewable']
		);

	}

	/**
	 * Le bureau retire un adhérent actif (`amap\CustomerLib::retire()`) et réintègre un retiré : chaque
	 * geste a son état de départ, pour qu'aucun des deux ne passe par l'autre. Une fiche absorbée par
	 * une fusion est inactive sans être retirée (`CustomerMergeLib::merge()`) : la réintégrer la
	 * ferait reparaître à côté de la fiche qui l'a reprise.
	 */
	public function acceptAmapRetire(): bool {

		$this->expects(['status']);

		return (
			$this->acceptAmap() and
			$this['status'] === Customer::ACTIVE
		);

	}

	/**
	 * Un adhérent que le bureau a retiré, et non une fiche absorbée par une fusion, inactive elle
	 * aussi : le retiré garde dans l'espace AMAP la page de ce qu'il doit encore, la fiche absorbée
	 * n'y a plus rien (`page/home.p.php`). C'est aussi la seule fiche que le bureau réintègre
	 * (`page/customer.p.php`).
	 */
	public function acceptAmapRetired(): bool {

		$this->expects(['status', 'mergedTo']);

		return (
			$this->acceptAmap() and
			$this['status'] === Customer::INACTIVE and
			$this['mergedTo']->empty()
		);

	}

	/** Réintégrer fait revenir un adhérent, ce qu'une AMAP fermée ne fait plus, comme pour un producteur (`amap\Producer::acceptRestore()`). */
	public function acceptAmapRestore(): bool {

		$this->expects(['structure' => ['type', 'status']]);

		return (
			$this->acceptAmapRetired() and
			$this['structure']->acceptNewCustomer()
		);

	}

	public function acceptPurchase(): bool {

		return (
			$this->notEmpty() and
			$this->isPro()
		);

	}

	public function canPublic(): bool {

		return (
			$this['user']->notEmpty() and
			$this['user']->is(\user\ConnectionLib::getOnline())
		);

	}

	public function acceptPublicWallet(): bool {

		return (
			$this['wallet'] !== NULL and
			$this['structure']->conf(Configuration::class)['walletPublic']
		);

	}

	public function acceptInvoice(): bool {

		return (
			$this->notEmpty() and
			$this['destination'] !== Customer::COLLECTIVE
		);

	}

	/**
	 * Un client n'accepte d'être écrit que si sa ferme l'accepte.
	 *
	 * ⚠️ Sans cette délégation, le fichier client d'une ferme école s'écrit depuis n'importe quel compte
	 * connecté : `Structure::canSelling()` ouvre la ferme école, et le droit de lire passe par la même porte
	 * que celui d'écrire. Mesuré le 2026-09-05.
	 *
	 * La règle est posée en `accept*` et non en `can*` parce qu'elle décrit l'état de la ferme et
	 * non le rôle du lecteur : `ModuleApi` n'appelle que les `accept*` (`framework/core/Api.php:446`,
	 * `572`, `640`). Même forme que `selling\Sale::acceptWrite()`.
	 */
	public function acceptWrite(): bool {

		$this->expects(['structure', 'mergedTo']);

		return (
			$this['structure']->acceptWrite() and
			$this['mergedTo']->empty()
		);

	}

	/**
	 * ⚠️ Héritage coupé : `acceptCreate()` retombe sinon sur `acceptWrite()`, qui lit désormais
	 * `mergedTo` — une propriété qu'une fiche neuve ne porte pas au moment où `ModulePage` valide la
	 * paire. La règle ci-dessus ne concerne qu'une fiche déjà absorbée.
	 */
	public function acceptCreate(): bool {

		$this->expects(['structure' => ['type', 'status']]);

		return (
			$this['structure']->acceptWrite() and
			$this['structure']->acceptNewCustomer()
		);

	}

	/** Remettre active une fiche retirée fait revenir un adhérent, ce qu'une AMAP fermée ne fait plus. */
	public function acceptUpdateStatus(): bool {

		$this->expects(['status', 'structure' => ['type', 'status']]);

		return (
			$this['status'] === Customer::ACTIVE or
			$this['structure']->acceptNewCustomer()
		);

	}

	/** La paire que valident `doUpdateStatus` et `doUpdateStatusCollection`, pour décider d'un affichage. */
	public function assertUpdateStatus(): bool {
		return $this->assertUpdate() and $this->canManage() and $this->acceptUpdateStatus();
	}

	public function canRead(): bool {
		return $this['structure']->canSelling();
	}

	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canWriteSelling();

	}

	public function canManage(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	public function canDelete(): bool {
		return $this->canManage();
	}

	public static function validateCreateSale(\Collection $cCustomer, \structure\Structure $eStructure): void {

		if($cCustomer->empty()) {
			return;
		}

		$cCustomer->validateProperty('structure', $eStructure);

		$type = $cCustomer->first()['type'];

		foreach($cCustomer as $eCustomer) {

			if(
				$cCustomer->count() > 1 and
				$eCustomer->isCollective()
			) {
				throw new \FailAction('selling\Sale::customer.typeCollective');
			}

			if($eCustomer['type'] !== $type) {
				throw new \FailAction('selling\Sale::customer.typeConsistency');
			}

		}

	}

	public function hasVatCountry(): bool {

		return (
			$this->isPro() and
			$this['invoiceCountry']->notEmpty()
		);

	}

	public function isFrance(): bool {

		return (
			$this->isPro() and
			$this['invoiceCountry']->isFrance() or
			($this['invoiceCountry']->empty() and $this['deliveryCountry']->isFrance())
		);

	}

	public function isBelgium(): bool {

		return (
			$this->isPro() and
			$this['invoiceCountry']->isBelgium() or
			($this['invoiceCountry']->empty() and $this['deliveryCountry']->isBelgium())
		);

	}

	/**
	 * `ask()` et non `$this['invoiceCountry']['eu']` : un délégué est chargé par sa clé étrangère et
	 * ne porte que son id, alors que l'appartenance à l'Union est une colonne du pays.
	 */
	public function isEuropeanUnion(): bool {

		$eCountry = \user\Country::ask($this['invoiceCountry']);

		return ($eCountry->notEmpty() and $eCountry['eu']);

	}

	public function isPro(): bool {
		$this->expects(['type']);
		return $this['type'] === Customer::PRO;
	}

	public function isPrivate(): bool {
		$this->expects(['type']);
		return $this['type'] === Customer::PRIVATE;
	}

	public function isIndividual(): bool {
		$this->expects(['destination']);
		return $this['destination'] === Customer::INDIVIDUAL;
	}

	public function isCollective(): bool {
		$this->expects(['destination']);
		return $this['destination'] === Customer::COLLECTIVE;
	}

	public function getCountry(): \user\Country {

		$this->expects(['invoiceCountry', 'deliveryCountry']);

		if($this['invoiceCountry']->notEmpty()) {
			return $this['invoiceCountry'];
		} else {
			return $this['deliveryCountry'];
		}

	}

	public function hasAddress(): bool {
		return (
			$this->hasInvoiceAddress() or
			$this->hasDeliveryAddress()
		);
	}

	/**
	 * Le pays de facturation seul, et non `isFrance()`, qui se replie sur le pays de livraison :
	 * l'adresse électronique est une adresse de facturation, elle suit l'établissement facturé.
	 */
	public function hasDataForElectronicAddress(): bool {
		return (
			$this['invoiceCountry']->isFrance() and
			$this['siret'] !== NULL
		);
	}

	/**
	 * Les factures de ce client passent par une plateforme agréée quand la structure qui les émet et lui
	 * sont deux assujettis établis en France (CGI, art. 289 bis, I). La structure est française par le
	 * pays de son siège, pas par son numéro de TVA, et le client par son pays de facturation.
	 * Le SIRET n'y entre pas : il tient lieu d'assujettissement par choix du 16/11/2026, mais un client
	 * pro français qui n'en a pas reste dans le champ, il lui manque une donnée que
	 * `hasDataForElectronicAddress()` réclame avant tout envoi.
	 */
	public function isElectronicInvoicing(\structure\Structure $eStructure): bool {
		return (
			$eStructure->isFrance() and
			$this['type'] === Customer::PRO and
			$this['invoiceCountry']->isFrance()
		);
	}

	public function getBestInvoiceAddress(string $type = 'text'): ?string {

		if($this->hasInvoiceAddress()) {
			return $this->getInvoiceAddress($type);
		} else if($this->hasDeliveryAddress()) {
			return $this->getDeliveryAddress($type);
		} else {
			return NULL;
		}

	}

	public function hasInvoiceAddress(): bool {
		return ($this->exists() and $this['invoiceCity'] !== NULL);
	}

	public function getInvoiceAddress(string $type = 'text'): ?string {

		if($this->hasInvoiceAddress() === FALSE) {
			return NULL;
		}

		$address = $this['invoiceStreet1']."\n";
		if($this['invoiceStreet2'] !== NULL) {
			$address .= $this['invoiceStreet2']."\n";
		}

		$address .= $this['invoicePostcode'].' '.$this['invoiceCity'];

		if($this['invoiceCountry']->notEmpty()) {
			$address .= "\n".\user\Country::ask($this['invoiceCountry'])['name'];
		}

		return ($type === 'text') ? $address : \util\TextUi::multiline($address);

	}

	public function hasDeliveryAddress(): bool {
		return ($this->exists() and $this['deliveryCity'] !== NULL);
	}

	public function getDeliveryAddress(string $type = 'text'): ?string {

		if($this->hasDeliveryAddress() === FALSE) {
			return NULL;
		}

		$address = $this['deliveryStreet1']."\n";
		if($this['deliveryStreet2'] !== NULL) {
			$address .= $this['deliveryStreet2']."\n";
		}

		$address .= $this['deliveryPostcode'].' '.$this['deliveryCity'];

		if($this['deliveryCountry']->notEmpty()) {
			$address .= "\n".\user\Country::ask($this['deliveryCountry'])['name'];
		}

		return ($type === 'text') ? $address : \util\TextUi::multiline($address);

	}

	public function hasDistinctDeliveryAddress(): bool {
		return (
			$this->hasInvoiceAddress() and
			$this->hasDeliveryAddress() and
			toFqn($this->getInvoiceAddress()) !== toFqn($this->getDeliveryAddress())
		);
	}

	public function validateInvoiceErrors(): void {

		$fw = new \FailWatch();

		foreach($this->getInvoiceErrors() as $error) {
			\Fail::log($error, [$this]);
		}

		$fw->validate();

	}

	public function getInvoiceErrors(): array {

		if($this['type'] !== Customer::PRO) {
			return [];
		}

		$errors = [];

		if(
			$this->isFrance() and
			$this['siret'] === NULL
		) {
			$errors[] = 'selling\Customer::siret.invoice';
		}

		if(
			$this->hasDeliveryAddress() === FALSE and
			$this->hasInvoiceAddress() === FALSE
		) {
			$errors[] = 'selling\Customer::invoiceAddress.invoice';
		}

		return $errors;

	}

	public function getElectronicInvoiceErrors(\structure\Structure $eStructure): array {

		if(
			Invoice::isElectronicAddressMandatory() and
			$this->isElectronicInvoicing($eStructure) and
			$this->hasDataForElectronicAddress() and
			$this['electronicAddress'] === NULL
		) {
			return ['selling\Customer::electronicAddress.invoice'];
		}

		return [];

	}

	protected function hasAmapEmail(?string $email, \PropertyList $l, string $status): bool {

		if($email === NULL) {
			return FALSE;
		}

		$this->expects(['structure' => ['type']]);

		if($this['structure']->isAmap() === FALSE) {
			return FALSE;
		}

		if(
			$l->for === 'update' and
			$email === $this['email']
		) {
			return FALSE;
		}

		$mCustomer = Customer::model()
			->whereStructure($this['structure'])
			->whereEmail($email)
			->whereStatus($status)
			->whereMergedTo(NULL);

		if($l->for === 'update') {
			$mCustomer->whereId('!=', $this['id']);
		}

		if($l->origin === 'merge') {
			$mCustomer->whereId('!=', $this['eCustomerMerged']['id']);
		}

		return $mCustomer->exists();

	}

	public static function properties(\PropertyList $l): void {

		// Un nom se cite dans les phrases du produit et dans les champs où l'on choisit un client : un contrôle de sens
		// d'écriture y retournerait tout ce qui le suit, comme pour le nom d'une structure, et un caractère nul s'y
		// lit « � ». Invisibles à la saisie, personne ne peut les retirer : ils partent sans message.
		$format = function(?string &$name): bool {

			if($name === NULL) {
				return TRUE;
			}

			$name = \structure\StructureLib::removeDirectionControls(str_replace("\0", '', $name));

			if($name === NULL) {
				return FALSE;
			}

			// Le cadriciel a ôté les espaces avant ce retrait, ceux qui entouraient un contrôle restent à ôter
			$name = trim($name);

			if($name === '') {
				$name = NULL;
			}

			return TRUE;

		};

		// Un particulier sans compte garde au moins un prénom ou un nom. Quand une modification n'écrit que l'un des deux,
		// c'est l'autre tel qu'il est enregistré qui compte
		$l->property('firstName')
			->addAfterCast('format', $format)
			->addAfterCheck('empty', function(?string &$firstName, \PropertyList $l): bool {

				$this->expects(['user']);

				if($this->getCategory() !== Customer::PRIVATE) {
					$firstName = NULL;
					return TRUE;
				}

				if($this['user']->notEmpty()) {
					return ($firstName !== NULL);
				} else if($l->for === 'update' and $l->hasProperty('lastName') === FALSE) {
					$this->expects(['lastName']);
					return ($firstName !== NULL or $this['lastName'] !== NULL);
				} else {
					return TRUE;
				}

			});

		$l->property('lastName')
			->addAfterCast('format', $format)
			->addAfterCheck('empty', function(?string &$lastName, \PropertyList $l): bool {

				$this->expects(['user']);

				if($this->getCategory() !== Customer::PRIVATE) {
					$lastName = NULL;
					return TRUE;
				}

				if($this['user']->notEmpty()) {
					return ($lastName !== NULL);
				} else if($l->isBuilt('firstName')) {
					return ($lastName !== NULL or $this['firstName'] !== NULL);
				} else if($l->for === 'update') {
					$this->expects(['firstName']);
					return ($lastName !== NULL or $this['firstName'] !== NULL);
				} else {
					return TRUE;
				}

			});

		$l->property('email')
			->addAfterCheck('save', function(mixed $value, \PropertyList $l): bool {

				if($l->for === 'update') {
					$this->expects(['email']);
					$this['oldEmail'] = $this['email'];
				}

				return TRUE;

			})
			// Deux étapes et non une, parce qu'une étape ne lève que la clé de son nom : l'adresse d'un
			// retiré a son propre message, qui dit où le retrouver.
			->addAfterCheck('duplicate', fn(?string $email, \PropertyList $l): bool => ($this->hasAmapEmail($email, $l, Customer::ACTIVE) === FALSE))
			->addAfterCheck('retired', fn(?string $email, \PropertyList $l): bool => ($this->hasAmapEmail($email, $l, Customer::INACTIVE) === FALSE));

		$l->property('commercialName')
			->addAfterCast('format', $format)
			->addAfterCheck('empty', function(?string &$name): bool {

				if($this->getCategory() !== Customer::PRO) {
					$name = NULL;
					return TRUE;
				}

				return ($name !== NULL);

			});

		$l->property('contactName')
			->addAfterCast('format', $format)
			->addAfterCheck('empty', function(?string &$name): bool {

				$this->expects(['user']);

				if($this->getCategory() !== Customer::PRO) {
					$name = NULL;
				}

				return TRUE;

			});

		$l->property('name')
			->addAfterCast('format', $format)
			->addAfterCheck('empty', function(?string &$name): bool {

				$this->expects(['user']);

				if($this->getCategory() !== Customer::COLLECTIVE) {
					$name = NULL;
					return TRUE;
				}

				return ($name !== NULL);

			});

		// Une ligne d'adresse refusée n'est pas posée sur le client : son refus suffit, et l'adresse de facturation comme celle de
		// livraison ne se jugent pas sans elle
		$l->property('invoiceAddress')
			->addAfterCheck('empty', function(mixed $address, \PropertyList $l): bool {

				$l->skipIfInvalid(['invoiceStreet1', 'invoiceStreet2', 'invoicePostcode', 'invoiceCity']);

				return \user\User::buildAddress('invoice', $this, POST('isFromInvoicing', 'bool', FALSE) === FALSE);

			});

		$l->property('deliveryAddress')
			->addAfterCheck('empty', function(mixed $address, \PropertyList $l): bool {

				$l->skipIfInvalid(['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity']);

				return \user\User::buildAddress('delivery', $this);

			});

		$l->property('invoiceCountry')
			->replaceCheck(function(\user\Country $eCountry): bool {

				return (
					$eCountry->notEmpty() and
					\user\Country::model()
						->select(\user\Country::getSelection())
						->get($eCountry)
				);

			});

		$l->property('deliveryCountry')
			->replaceCheck(function(\user\Country $eCountry): bool {

				return (
					$eCountry->notEmpty() and
					\user\Country::model()
						->select(\user\Country::getSelection())
						->get($eCountry)
				);

			});

		$l->property('category')
			->addAfterCheck('user', function(?string $category, \PropertyList $l): bool {

				return match($l->for) {
					'create' => TRUE,
					'update' => ($category !== Customer::COLLECTIVE)
				};

			})
			// Changer de catégorie sans écrire le nom qu'elle demande laisserait un client sans nom, que la création
			// refuse (`commercialName.empty`, `lastName.empty`) : le nom enregistré doit alors suffire
			->addAfterCheck('name', function(?string $category, \PropertyList $l): bool {

				if($l->for === 'create') {
					return TRUE;
				}

				$this->expects(['commercialName', 'firstName', 'lastName']);

				if($category === Customer::PRO) {
					return ($l->hasProperty('commercialName') or $this['commercialName'] !== NULL);
				} else if($category === Customer::PRIVATE) {
					return ($l->hasProperty('firstName') or $l->hasProperty('lastName') or $this['firstName'] !== NULL or $this['lastName'] !== NULL);
				} else {
					return TRUE;
				}

			})
			// Si on change de catégorie, la cagnotte doit être vide
			->addAfterCheck('wallet', function(?string $category, \PropertyList $l): bool {

				if($l->for === 'create') {
					return TRUE;
				}

				return (
					$category === Customer::PRIVATE or
					$this->acceptWallet() === FALSE
				);

			})
			// Un abonnement se souscrit en particulier (`\pass\Pass::properties()`, étape `private`), et les ventes de ses
			// livraisons prennent le type du client au jour où elles naissent. On ne change donc pas le type d'un client en
			// cours d'abonnement (décidé le 2026-12-01). Seul le passage à pro est refusé : le retour au
			// particulier rend à l'abonnement le type de sa souscription.
			->addAfterCheck('pass', function(?string $category, \PropertyList $l): bool {

				if(
					$l->for === 'create' or
					$category !== Customer::PRO
				) {
					return TRUE;
				}

				$this->expects(['type']);

				return (
					$this['type'] === Customer::PRO or
					\pass\PassLib::hasActiveByCustomer($this) === FALSE
				);

			})
			->replaceSet(function(?string $category): bool {

				$this['category'] = $category;

				switch($category) {

					case Customer::PRIVATE :
						$this['type'] = Customer::PRIVATE;
						$this['destination'] = Customer::INDIVIDUAL;
						return TRUE;

					case Customer::COLLECTIVE :
						$this['type'] = Customer::PRIVATE;
						$this['destination'] = Customer::COLLECTIVE;
						return TRUE;

					case Customer::PRO :
						$this['type'] = Customer::PRO;
						$this['destination'] = NULL;
						return TRUE;

					default :
						return FALSE;

				}

			});

		$l->property('accountingIgnored')
			->replaceCheck(function(?bool $ignored): bool {

				// Le formulaire montre un oui/non, la base garde une date : elle dit aussi quand
				$this['accountingIgnoredAt'] = $ignored ?
					($this['accountingIgnoredAt'] ?? Customer::model()->now()) :
					NULL;

				return TRUE;

			});

		$l->property('accountingNature')
			// Ces règles portent un suffixe qui leur est propre, jamais « .check » : un callback
			// nommé « .check » REMPLACE celui du cadriciel (Data.php:1819), donc les bornes du .yml et
			// la conversion de la chaîne vide en NULL cessent de s'appliquer. Sous un autre nom, ils
			// s'ajoutent au contrôle de schéma au lieu de s'y substituer.
			->addAfterCheck('thirdParty', function(?string $nature): bool {

				return (
					$nature === NULL or
					$this['thirdParty']->notEmpty()
				);

			})
			// L'écran n'offre pas l'autoconsommation quand le compte de produit manque, mais il ne
			// garde rien : un POST forgé poserait une nature dont l'écriture n'aurait pas de
			// contrepartie à créditer.
			->addAfterCheck('product', function(?string $nature): bool {

				return (
					$nature === NULL or
					CustomerLib::hasSelfConsumptionProductAccount($this)
				);

			});

		$l->property('accountingAccountNumber')
			// Une nature vide ne gouverne pas de contrepartie : le compte repart avec elle, quelle que
			// soit la valeur reçue. En « .prepare », le seul rang qui précède le contrôle de schéma
			// (Data.php:1804-1830) : après lui, une valeur invalide serait refusée avant d'avoir pu être
			// effacée, et le refus se poserait sur un champ que l'écran a masqué. Le surcharger ne coûte
			// rien, contrairement à « .check » ci-dessus : son défaut ne traite que les propriétés editor.
			->addAfterCast('nature', function(?string &$class): bool {

				if($this['accountingNature'] === NULL) {
					$class = NULL;
				}

				return TRUE;

			})
			->addAfterCheck('required', function(?string $class): bool {

				return (
					$this['accountingNature'] === NULL or
					$class !== NULL
				);

			})
			->addAfterCheck('associate', function(?string $class): bool {

				return (
					$this['accountingNature'] === NULL or
					$class === NULL or
					CustomerLib::acceptSelfConsumptionAccount($this, $class)
				);

			});

		$l->property('walletEnabled')
			->replaceCheck(function(?bool $enable): bool {

				$this['wallet'] = NULL;
				$this['walletEnabled'] = (
					$this->acceptEnableWallet() and
					$enable
				);

				return TRUE;

			});

		$l->property('phone')
			->addAfterCheck('format', function(?string $phone): bool {

				return (
					$phone === NULL or
					preg_match('/^[0-9 \+]+$/si', $phone) > 0
				);

			});

		foreach(['orderFormEmail', 'deliveryNoteEmail', 'invoiceEmail'] as $property) {

			$l->property($property)
				// Avant le contrôle du schéma, qui borne la longueur de la liste telle qu'elle s'enregistre
				->addAfterCast('list', function(?string &$emails): bool {

					$list = Customer::splitEmails($emails);
					$emails = ($list === []) ? NULL : implode(', ', $list);

					return TRUE;

				})
				->addAfterCheck('email', function(?string $emails) use($property): bool {

					foreach(Customer::splitEmails($emails) as $email) {
						if(\Filter::check('email', $email) === FALSE) {
							// Un `return FALSE` ne transmet au message que la liste entière : l'adresse refusée passe par l'exception
							throw new \FailException('selling\Customer::'.$property.'.email', ['email' => $email]);
						}
					}

					return TRUE;

				})
				->addAfterCheck('max', fn(?string $emails): bool => count(Customer::splitEmails($emails)) <= SellingSetting::CUSTOMER_DOCUMENT_EMAILS);

		}

		// Un pays de facturation refusé n'est pas posé sur le client. Les étapes qui en dépendent (`siret`, `vatNumber`,
		// `vatApplication`, `electronicAddress`) s'abandonnent alors sans message, le refus du pays suffisant à dire quoi corriger.
		$l->property('siret')
			->addAfterCast('format', function(?string &$siret, \PropertyList $l) {

				$l->skipIfInvalid('invoiceCountry');

				\structure\Structure::prepareSiret($this, $siret);

			})
			->replaceCheck(fn(?string &$siret) => \structure\Structure::checkSiret($siret));

		$l->property('vatNumber')
			// Le refus du cast porterait la clé `vatNumber.check`, dont le message attend le pays que seul checkVatNumber() lui
			// passe : un tableau est donc refusé avant lui, sous sa propre clé
			->addBeforeCast('array', fn(mixed $value): bool => is_array($value) === FALSE)
			->addAfterCast('type', function(?string &$vatNumber) {

				if($this['type'] === \user\User::PRIVATE) {
					$vatNumber = NULL;
				}

			})
			->replaceCheck(function(?string &$vat, \PropertyList $l): bool {

				$l->skipIfInvalid('invoiceCountry');

				return \structure\Structure::checkVatNumber('selling\Customer', $this, $vat, TRUE);

			});

		$l->property('vatApplication')
			// Une valeur absente arrive ici avant le contrôle du schéma, qui la refuse à un professionnel
			->addAfterCast('type', function(?string &$vatApplication) {

				if($this['type'] === \user\User::PRIVATE) {
					$vatApplication = Customer::NORMAL;
				}

			})
			->addAfterCheck('normal', function(string $vatApplication, \PropertyList $l): bool {

				$l->skipIfInvalid('invoiceCountry');

				if(
					$vatApplication === self::INTRACOM or
					$vatApplication === self::EXTRACOM
				) {
					return $this['invoiceCountry']->is($this['structure']['legalCountry']) === FALSE;
				} else {
					return TRUE;
				}

			})
			->addAfterCheck('intracom', function(string $vatApplication, \PropertyList $l): bool {

				$l->skipIfInvalid('vatNumber');

				if($vatApplication === self::INTRACOM) {
					return (
						$this->isEuropeanUnion() and
						$this['vatNumber'] !== NULL
					);
				} else {
					return TRUE;
				}

			});

		$l->property('legalName')
			->addAfterCast('format', $format);

		$l->property('electronicAddress')
			->addAfterCast('type', function(?string &$electronicAddress, \PropertyList $l) {

				$l->skipIfInvalid('invoiceCountry');

				if(
					$this['type'] === \user\User::PRIVATE or
					$this['invoiceCountry']->isFrance() === FALSE
				) {
					$electronicAddress = NULL;
				}

			})
			// Sans SIRET, l'adresse n'a rien à quoi se comparer : le refus le dit, au lieu d'une discordance
			->addAfterCheck('siret', fn(?string $electronicAddress): bool => (empty($electronicAddress) or empty($this['siret']) === FALSE))
			->addAfterCheck('siren', function(?string &$electronicAddress): bool {

				if(empty($electronicAddress) or empty($this['siret'])) { // Capté dans le test précédent
					return TRUE;
				}

				return \invoicing\ElectronicAddressLib::checkValue($electronicAddress, $this['siret']);

			})
			->addAfterCheck('inactive', function(?string &$electronicAddress): bool {

				if(empty($this['siret']) or empty($electronicAddress)) { // Capté dans le test précédent
					return TRUE;
				}

				// On ne peut pas vérifier : la dev n'interroge pas l'annuaire, et hier est coupé, son appel ne partirait pas
				if($this['structure']->conf(\structure\Feature::class)['hasPdp'] === FALSE or \invoicing\PlatformLib::exists() === FALSE or in_array(LIME_ENV, [ENV_DEV, ENV_YESTERDAY], TRUE)) {
					return TRUE;
				}

				\structure\StructureLib::connectDatabase($this['structure']);

				// Trouvé sur l'annuaire FR mais inactive
				// Une plateforme injoignable se signale à l'étape exists, qui suit et la rencontrera aussi
				try {
					list($frenchAddress, $active) = \invoicing\PlatformLib::getFrenchDirectoryAddress($this->siren(), $electronicAddress);
				} catch(\invoicing\PlatformUnreachableException) {
					return TRUE;
				}

				if($frenchAddress === NULL) {
					return TRUE; // Non trouvée
				}

				return $active === TRUE;

			})
			->addAfterCheck('exists', function(?string &$electronicAddress): bool {

				if(empty($this['siret']) or empty($electronicAddress)) { // Capté dans le test précédent
					return TRUE;
				}

				// On ne peut pas vérifier : la dev n'interroge pas l'annuaire, et hier est coupé, son appel ne partirait pas
				if($this['structure']->conf(\structure\Feature::class)['hasPdp'] === FALSE or \invoicing\PlatformLib::exists() === FALSE or in_array(LIME_ENV, [ENV_DEV, ENV_YESTERDAY], TRUE)) {
					return TRUE;
				}

				\structure\StructureLib::connectDatabase($this['structure']);

				// L'adresse ne s'enregistre pas sans avoir été trouvée dans un annuaire : une plateforme
				// injoignable refuse la fiche par son propre message, et non par celui d'une adresse introuvable
				try {

					// Trouvé sur l'annuaire FR
					list($frenchAddress, $isActive) = \invoicing\PlatformLib::getFrenchDirectoryAddress($this->siren(), $electronicAddress);

					if($frenchAddress !== NULL and $isActive === TRUE) {
						$electronicAddress = $frenchAddress;
						return TRUE;
					}

					$peppolAddress = \invoicing\PlatformLib::getPeppolDirectoryAddress($electronicAddress);

				} catch(\invoicing\PlatformUnreachableException $e) {
					\Fail::log($e->getFqn());
					return TRUE;
				}

				if($peppolAddress !== NULL) {
					$electronicAddress = $peppolAddress;
					return TRUE;
				}

				return FALSE;

			});

		$l->property('defaultPaymentMethod')
			->replaceCheck(function(\payment\Method $eMethod): bool {

				if($eMethod->empty()) {
					return TRUE;
				}

				$this->expects(['structure']);

				// Le type de client ne se juge que sur un mode qui change : un client gardait déjà un mode qui ne lui
				// est plus proposé, et la modification de sa fiche ne doit pas le lui faire retirer
				return (
					\payment\MethodLib::isSelectable($this['structure'], $eMethod) and
					$eMethod->acceptCustomer($this) and (
						($this->exists() and $this['defaultPaymentMethod']->is($eMethod)) or
						$eMethod->acceptCustomerType($this)
					)
				);

			});

		// Un groupe qui n'est pas un groupe de la structure se refuse : écarté en silence, il viderait les groupes du client.
		// Un groupe de l'autre type n'est écarté que par un changement de catégorie écrit en même temps, que le
		// formulaire poste avec les groupes cochés pour l'ancienne
		$l->property('groups')
			// Le champ Groupe porte le type pour lequel il a été rendu (`groupsType`). Enregistrer pendant qu'il se recharge
			// pour une autre catégorie posterait les groupes de l'ancienne, ceux-ci vidés quand la catégorie change : la
			// fiche perdrait ses groupes. Un envoi sans ce champ (API) n'a pas de champ à recharger
			->addAfterCast('rendered', function(mixed $groups, \PropertyList $l): bool {

				// Une catégorie refusée laisse au client son type d'avant, quand le champ a été rendu pour celle postée :
				// la comparaison doublerait le refus de la catégorie d'un refus des groupes que personne n'a touchés
				$l->skipIfInvalid('category');

				$this->expects(['type']);

				return (
					post_exists('groupsType') === FALSE or
					POST('groupsType') === $this['type']
				);

			})
			->addAfterCast('owned', function(mixed &$groups, \PropertyList $l): bool {

				$this->expects(['structure', 'type']);

				$groups = (array)($groups ?? []);

				foreach($groups as $group) {
					if(\Filter::check('int32', $group) === FALSE) {
						return FALSE;
					}
				}

				$cCustomerGroup = \selling\CustomerGroup::model()
					->select(['id', 'type'])
					->whereId('IN', $groups)
					->whereStructure($this['structure'])
					->getCollection();

				if($cCustomerGroup->count() !== count(array_unique($groups))) {
					return FALSE;
				}

				$cCustomerGroupKept = $cCustomerGroup->find(fn(CustomerGroup $eCustomerGroup) => $eCustomerGroup['type'] === $this['type']);

				if(
					$cCustomerGroupKept->count() !== $cCustomerGroup->count() and
					$l->isBuilt('category') === FALSE
				) {
					return FALSE;
				}

				$groups = $cCustomerGroupKept->getIds();

				return TRUE;

			});

	}

	public function build(array $properties, array $input, \PropertyList $l = new \PropertyList()): void {

		\user\User::propertyAddress('delivery', $properties);
		\user\User::propertyAddress('invoice', $properties);

		parent::build($properties, $input, $l);

	}

}
?>
