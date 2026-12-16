<?php
namespace selling;

class Invoice extends InvoiceElement {

	/**
	 * Les deux files de relance, dans l'ordre où une facture les traverse, et leur réunion, que la liste
	 * filtre encore sous l'ancienne adresse `?reminder` sans valeur (mails envoyés, favoris).
	 */
	const REMINDER_FIRST = 'first';
	const REMINDER_SECOND = 'second';
	const REMINDER_ANY = 'any';

	/**
	 * Les factures échues que ni l'une ni l'autre file ne prend : déjà relancées sans deuxième relance
	 * à venir, ou réglées en partie. Elles attendent un geste à la main, que l'accueil nomme sur sa
	 * propre ligne (`InvoiceLib::applyUnreminded()`).
	 */
	const REMINDER_NONE = 'none';

	/** Les valeurs que la liste accepte pour `?reminder=`, `REMINDER_ANY` étant celle de l'adresse sans valeur. */
	const REMINDERS = [self::REMINDER_FIRST, self::REMINDER_SECOND, self::REMINDER_NONE];

	public static function getSelection(): array {

		return parent::getSelection() + [
			'customer' => CustomerElement::getSelection(),
			'structure' => \structure\StructureElement::getSelection(),
			'cPayment' => \payment\PaymentTransactionLib::delegateByInvoice(),
			'invoicing?' => fn($e) => \invoicing\InvoicingLib::delegate($e, 'invoicing'),
			'passSubscription' => new SaleModel()
				->wherePass('!=', NULL)
				->group('invoice')
				->delegateProperty('invoice', new \Sql('COUNT(*) > 0', 'bool'), fn($value) => ($value ?? FALSE)),
			// Lue depuis la facture, dont l'identifiant est toujours là : une délégation par `depositSale` ne pose rien sur une facture qui n'en a pas
			'passDeposit' => new InvoiceModel()
				->where(new SaleModel()->whereId(new \Sql('m1.depositSale'))->wherePass('!=', NULL)->existsSql())
				->delegateProperty('id', new \Sql('TRUE', 'bool'), fn($value) => ($value ?? FALSE))
		];

	}

	public function getReferenceDate(): string {
		return $this['date'];
	}

	public function assertAll(): bool {
		return $this['structure']->canWriteSelling();
	}

	public function canRead(): bool {

		$this->expects(['structure']);

		return (
			$this['structure']->canSelling() or
			$this['structure']->canAccounting()
		);

	}

	/**
	 * Le client de la facture, connecté.
	 */
	public function canCustomer(): bool {

		$this->expects([
			'customer' => ['user']
		]);

		$eUserOnline = \user\ConnectionLib::getOnline();

		return (
			$eUserOnline->notEmpty() and
			$eUserOnline->is($this['customer']['user'])
		);

	}

	/**
	 * Une facture que le client peut lire : un brouillon n'est encore qu'au producteur.
	 */
	public function acceptCustomerRead(): bool {

		$this->expects(['status']);

		return ($this['status'] !== Invoice::DRAFT);

	}

	public function canWrite(): bool {

		$this->expects(['structure']);

		return $this['structure']->canManage();

	}

	public function acceptSend(): bool {

		return (
			$this['status'] === Invoice::GENERATED
		);

	}

	/**
	 * Une facture s'envoie une fois par e-mail. L'envoi sur la plateforme agréée la ferme sans l'avoir envoyée au
	 * client, d'où l'exception à la fermeture ; un acompte fermé par sa facture finale, lui, ne part plus.
	 */
	public function acceptSendEmail(): bool {

		$this->expects(['emailedAt', 'createdAt', 'generation', 'closed', 'invoicing']);

		return (
			$this->acceptSend() and
			$this['emailedAt'] === NULL and
			($this['closed'] === FALSE or $this->isInvoicingSent())
		);

	}

	public function isEmailed(): bool {

		return (
			$this['emailedAt'] !== NULL
		);

	}

	/**
	 * La facture de la souscription d'un abonnement, dont la vente porte l'abonnement, ou l'une de ses factures
	 * d'acompte : l'abonnement et ses livraisons reposent sur elle, elle ne s'annule, ne se refait ni ne s'efface. Une
	 * facture d'acompte annulée rendrait son règlement à la vente, qui le facturerait une seconde fois
	 * (`\pass\PassLib::invoiceOnPayment()`).
	 */
	public function isPassSubscription(): bool {

		$this->expects(['passSubscription', 'passDeposit']);

		return ($this['passSubscription'] or $this['passDeposit']);

	}

	/**
	 * La facture finale d'une souscription d'abonnement : une seule vente, celle de la souscription, que l'avoir de ses
	 * livraisons, qui porte aussi l'abonnement, n'est pas (`Sale::isPassSubscription()`).
	 */
	public function isPassFinal(): bool {

		$this->expects(['profile', 'cSale']);

		return (
			$this['profile'] === Invoice::FINAL and
			$this['cSale']->count() === 1 and
			$this['cSale']->first()->isPassSubscription()
		);

	}

	/**
	 * L'avoir de livraisons annulées d'un abonnement (`\pass\PassLib::refund()`) : une seule vente, son avoir, et le profil
	 * de la finale. L'avoir d'une facture d'acompte n'en est pas un.
	 */
	public function isPassCreditNote(): bool {

		$this->expects(['profile', 'cSale']);

		return (
			$this['profile'] === Invoice::FINAL and
			$this['cSale']->count() === 1 and
			$this['cSale']->first()->isPassCreditNote()
		);

	}

	public function acceptRegenerate(): bool {
		return (
			$this->acceptUpdate() and
			$this->isPassSubscription() === FALSE
		);
	}

	public function acceptDownload(): bool {
		return $this['content']->notEmpty();
	}

	/**
	 * Une facture annulée ne porte plus ses ventes : leur avoir se crée depuis chacune d'elles. Un proforma n'a pas de
	 * valeur légale, il n'y a rien à corriger : il se modifie ou se supprime.
	 */
	public function acceptCreditNote(): bool {

		$this->expects(['status']);

		return (
			in_array($this['status'], [Invoice::CANCELED, Invoice::DRAFT], TRUE) === FALSE and
			$this->isPassSubscription() === FALSE
		);

	}

	public function acceptInvoicing(): bool {

		$this->expects([
			'content', 'dueDate', 'priceExcludingVat',
			'customer' => ['type', 'invoiceCountry'],
		]);

		return (
			$this['structure']->acceptInvoicing() and
			$this->acceptSend() and
			$this['content']->notEmpty() and
			$this['customer']->isElectronicInvoicing($this['structure']) and
			($this['dueDate'] !== NULL or $this['profile'] === Invoice::DEPOSIT or $this->isCreditNote())
		);
	}

	/**
	 * La facture remplit tout ce que la plateforme agréée demande sauf l'échéance, qu'une facture finale doit
	 * porter pour y être envoyée (`acceptInvoicing()`).
	 */
	public function isInvoicingWithoutDueDate(): bool {

		$this->expects([
			'content', 'dueDate', 'profile', 'priceExcludingVat',
			'customer' => ['type', 'invoiceCountry'],
		]);

		return (
			$this['dueDate'] === NULL and
			$this['profile'] === Invoice::FINAL and
			$this->isCreditNote() === FALSE and
			$this['structure']->acceptInvoicing() and
			$this->acceptSend() and
			$this['content']->notEmpty() and
			$this['customer']->isElectronicInvoicing($this['structure'])
		);

	}

	public static function isElectronicAddressMandatory(): bool {
		return (\Clock::date() >= SellingSetting::ELECTRONIC_ADDRESS_MANDATORY);
	}

	public function getElectronicAddressProperties(): array {

		$this->expects(['customer' => ['type', 'siret', 'invoiceCountry'], 'structure' => ['legalCountry']]);

		if($this['customer']->isElectronicInvoicing($this['structure']) === FALSE) {
			return [];
		}

		if($this['customer']->hasDataForElectronicAddress()) {
			return ['customerElectronicAddress', 'structureElectronicAddress'];
		} else {
			return ['structureElectronicAddress'];
		}

	}

	public function getCustomerElectronicAddress(): ?string {

		if(OTF_DEMO) {
			if($this['structure']['id'] === \structure\Structure::DEMO) {
				return '000000002';
			}
			return '000000001';
		}

		if(empty($this['customerElectronicAddress']) === FALSE) {
			return $this['customerElectronicAddress'];
		}

		if(empty($this['customer']['electronicAddress']) === FALSE) {
			return $this['customer']['electronicAddress'];
		}

		$thirdPartyElectronicAddress = $this->getCustomerElectronicAddressFromThirdParty();

		if($thirdPartyElectronicAddress !== NULL) {
			return $thirdPartyElectronicAddress;
		}

		if($this['structure']->conf(\structure\Feature::class)['hasPdp'] and ($this['customer']['siret'] ?? NULL) !== NULL) {
			return \invoicing\PlatformLib::getDefaultForSiren($this['customer']->siren());
		}

		return NULL;

	}

	/**
	 * Première adresse du tiers du client qui porte le SIREN de ce client.
	 * Le tiers porte aussi les adresses lues sur les factures reçues, qui ne désignent pas
	 * forcément le client : seule une adresse au SIREN du client peut le représenter.
	 * Le tiers est attendu chargé avec ses adresses : la méthode ne fait aucune requête.
	 */
	public function getCustomerElectronicAddressFromThirdParty(): ?string {

		$this->expects(['customer' => ['siret', 'thirdParty']]);

		$eCustomer = $this['customer'];

		if($eCustomer['thirdParty']->empty()) {
			return NULL;
		}

		$eCustomer['thirdParty']->expects(['electronicAddresses']);

		foreach($eCustomer['thirdParty']['electronicAddresses'] as $electronicAddress) {
			if(\invoicing\ElectronicAddressLib::checkValue($electronicAddress, $eCustomer['siret'])) {
				return $electronicAddress;
			}
		}

		return NULL;

	}

	/**
	 * @param bool $valueOnly par défaut on renvoie l'identifier mais on peut vouloir l'adresse complète de la plateforme si elle existe
	 * @return string|array{id: int, identifier: string, name: ?string}
	 */
	public function getStructureElectronicAddress(bool $valueOnly = TRUE): string|array {

		if(empty($this['structureElectronicAddress']) === FALSE) {
			return $this['structureElectronicAddress'];
		}

		if($this['structure']->conf(\structure\Feature::class)['hasPdp']) {
			$addressDefault = \invoicing\PlatformLib::getDefaultAddress();
			if($addressDefault !== NULL) {
				if($valueOnly === FALSE) {
					return $addressDefault;
				}
				return $addressDefault['identifier'];
			}
		}

		if($this['structure']->conf(Configuration::class)['defaultElectronicAddress']) {
			return $this['structure']->conf(Configuration::class)['defaultElectronicAddress'];
		}

		return '';

	}

	/*
	 * Le PDF et son XML Factur-X lisent ces deux adresses, que Factur-X exige identiques des deux côtés.
	 * Les sources de getStructureElectronicAddress() et getCustomerElectronicAddress() qui vivent dans la
	 * base de la structure sont recopiées sur la facture avant le rendu (InvoiceLib::updateElectronicAddresses()).
	 */
	public function getDocumentStructureElectronicAddress(): ?string {

		$this->expects(['structure', 'structureElectronicAddress']);

		return self::getDocumentElectronicAddress($this['structureElectronicAddress'] ?: $this['structure']->conf(Configuration::class)['defaultElectronicAddress']);

	}

	public function getDocumentCustomerElectronicAddress(): ?string {

		$this->expects(['customerElectronicAddress', 'customer' => ['electronicAddress']]);

		return self::getDocumentElectronicAddress($this['customerElectronicAddress'] ?: $this['customer']['electronicAddress']);

	}

	private static function getDocumentElectronicAddress(?string $electronicAddress): ?string {

		if($electronicAddress === NULL or $electronicAddress === '') {
			return NULL;
		}

		return \invoicing\ElectronicAddressLib::formatFullAddress(
			\invoicing\ElectronicAddressLib::extractScheme($electronicAddress) ?? \invoicing\InvoicingSetting::FR_SCHEME_ID,
			\invoicing\ElectronicAddressLib::extractIdentifier($electronicAddress)
		);

	}

	/**
	 * Un avoir sait-il quelle facture il corrige ?
	 *
	 * OTF le retrouve par la vente d'origine, qu'un avoir désigne par `duplicateOf`, et l'avoir d'une
	 * facture d'acompte, qui n'a pas de vente clonée, nomme lui-même l'acompte qu'il corrige par
	 * `creditNoteOf`. Une facture négative saisie directement, sans passer par « créer un avoir »,
	 * n'en a aucune.
	 */
	public function hasCorrectedInvoice(): bool {

		$this->expects(['id', 'sales', 'creditNoteOf']);

		return InvoiceLib::getCorrectedByCreditNote($this)->notEmpty();

	}

	public function acceptDownloadInvoicing(): bool {

		$this->expects(['structure', 'priceExcludingVat', 'sales', 'creditNoteOf', 'customerElectronicAddress', 'structureElectronicAddress', 'customer' => ['type', 'siret', 'electronicAddress', 'thirdParty', 'invoiceCountry']]);

		if($this['customer']['type'] !== Customer::PRO) {
			return FALSE;
		}

		// BR-FR-CO-05 exige d'un avoir la référence à la facture qu'il corrige (BT-25)
		if($this->isCreditNote() and $this->hasCorrectedInvoice() === FALSE) {
			return FALSE;
		}

		// Lu avant `acceptInvoicing()` et non dans la même condition : il charge le tiers du client avec ses adresses,
		// que les appelants lisent ensuite quel que soit le verdict
		$missing = $this->getElectronicAddressesMissing();

		return ($this->acceptInvoicing() and $missing === []);
	}

	/**
	 * Les adresses de facturation électronique qui manquent à la facture pour partir, parmi
	 * `customerElectronicAddress` et `structureElectronicAddress`.
	 */
	public function getElectronicAddressesMissing(): array {

		$this->expects(['structure', 'customerElectronicAddress', 'structureElectronicAddress', 'customer' => ['siret', 'electronicAddress', 'thirdParty']]);

		\structure\StructureLib::connectDatabase($this['structure']);

		if(
			$this['customer']['thirdParty']->notEmpty() and
			$this['customer']['thirdParty']->offsetExists('electronicAddresses') === FALSE
		) {
			$this['customer']['thirdParty'] = \thirdParty\ThirdPartyLib::getById($this['customer']['thirdParty']);
		}

		$properties = [];

		if(
			empty($this['customerElectronicAddress']) and
			$this['customer']['electronicAddress'] === NULL and
			$this->getCustomerElectronicAddressFromThirdParty() === NULL
		) {
			$properties[] = 'customerElectronicAddress';
		}

		if(
			$this['structureElectronicAddress'] === NULL and
			$this['structure']->conf(Configuration::class)['defaultElectronicAddress'] === NULL and
			($this['structure']->conf(\structure\Feature::class)['hasPdp'] === FALSE or \invoicing\PlatformLib::getDefaultAddress() === NULL)
		) {
			$properties[] = 'structureElectronicAddress';
		}

		return $properties;

	}

	/**
	 * Les adresses que demande le panneau de préparation de la facture électronique : celles qui manquent,
	 * ou les deux quand aucune ne manque, pour les modifier avant l'envoi.
	 */
	public function getElectronicAddressesToConfigure(): array {

		return $this->getElectronicAddressesMissing() ?: ['customerElectronicAddress', 'structureElectronicAddress'];

	}

	public function acceptSendInvoicing(): bool {

		return $this->acceptDownloadInvoicing() and $this['invoicing']->empty();

	}

	public function isInvoicingSent(): bool {

		return $this['invoicing']->notEmpty();

	}

	public function acceptUpdate(): bool {
		return (
			$this['closed'] === FALSE and
			in_array($this['status'], [Invoice::DRAFT, Invoice::GENERATED])
		);
	}

	/**
	 * La relance qu'attend la facture, `REMINDER_FIRST` ou `REMINDER_SECOND`, ou `NULL` si elle n'en
	 * attend aucune. C'est le critère de `InvoiceLib::applyReminder()`, lu sur une facture : les deux se
	 * modifient ensemble, une garde appelée ligne par ligne ne pouvant pas lancer une requête par facture.
	 * Le test `InvoiceReminder` les compare cas par cas, file par file. Seule la requête écarte la finale d'un
	 * abonnement que ses avoirs couvrent (`\pass\PaymentLib::applyFinalsNotCovered()`), que l'élément ne voit pas :
	 * la relance d'une facture la refuse par `InvoiceLib::isFinalCovered()`.
	 */
	public function getPendingReminder(): ?string {

		$this->expects(['structure', 'status', 'paymentStatus', 'priceIncludingVat', 'dueDate', 'remindedAt', 'secondRemindedAt']);

		if(
			$this['status'] !== Invoice::GENERATED or
			in_array($this['paymentStatus'], [NULL, Invoice::NOT_PAID], TRUE) === FALSE or
			$this['priceIncludingVat'] <= 0 or
			$this['dueDate'] === NULL or
			$this['dueDate'] >= \Clock::date()
		) {
			return NULL;
		}

		if($this['remindedAt'] === NULL) {
			return Invoice::REMINDER_FIRST;
		}

		$days = $this['structure']->conf(Configuration::class)['invoiceSecondReminderDays'];

		if(
			$days !== NULL and
			$this['secondRemindedAt'] === NULL and
			$this['remindedAt'] <= InvoiceLib::getSecondReminderDay($days)
		) {
			return Invoice::REMINDER_SECOND;
		}

		return NULL;

	}

	/**
	 * Une facture qui attend encore son règlement : émise, d'un montant positif, sans règlement complet ni
	 * renoncement. `InvoiceLib::applyAwaitingPayment()` en est le pendant dans une requête, et les deux
	 * doivent dire la même chose : les tuiles de la liste comptent par l'une, ses rangs s'affichent par l'autre.
	 * Seule la requête écarte la finale d'un abonnement que ses avoirs couvrent
	 * (`\pass\PaymentLib::applyFinalsNotCovered()`) : l'élément ne lit que la facture.
	 */
	public function isAwaitingPayment(): bool {

		$this->expects(['status', 'paymentStatus', 'priceIncludingVat']);

		return (
			$this['status'] === Invoice::GENERATED and
			$this['priceIncludingVat'] > 0 and
			in_array($this['paymentStatus'], [NULL, Invoice::NOT_PAID, Invoice::PARTIAL_PAID, Invoice::FAILED], TRUE)
		);

	}

	/**
	 * Le nombre de jours écoulés depuis l'échéance d'une facture qui attend son règlement, ou `NULL` si elle
	 * n'est pas échue ou n'attend rien : un brouillon, un avoir ou une facture trop perçue n'est jamais en retard.
	 */
	public function getLateDays(): ?int {

		$this->expects(['profile', 'dueDate']);

		if(
			$this['profile'] !== Invoice::FINAL or
			$this->isAwaitingPayment() === FALSE or
			$this['dueDate'] === NULL or
			$this['dueDate'] >= \Clock::date()
		) {
			return NULL;
		}

		return (int)round((strtotime(\Clock::date()) - strtotime($this['dueDate'])) / 86400);

	}

	public function acceptReminder(): bool {
		return ($this->getPendingReminder() !== NULL);
	}

	// La facture d'une souscription d'abonnement naît confirmée, et une génération qui échoue la remet en attente
	// (`InvoiceLib::generateFail()`) : elle n'est jamais au brouillon, et ne s'efface pas
	public function acceptDelete(): bool {
		return (
			$this['status'] === Invoice::DRAFT and
			$this->isPassSubscription() === FALSE
		);
	}

	public static function validateBatch(\Collection $cInvoice): void {

		if($cInvoice->empty()) {

			throw new \FailAction('selling\Invoice::invoices.check');

		} else {

			$eStructure = $cInvoice->first()['structure'];

			foreach($cInvoice as $eInvoice) {

				if($eInvoice['structure']['id'] !== $eStructure['id']) {
					throw new \NotExpectedAction('Different structures');
				}

			}
		}

	}


	public function isPaymentOnline(?string $status = \payment\Payment::PAID): bool {

		$this->expects(['cPayment']);
		return \payment\PaymentLib::isOnline($this['cPayment'], $status);

	}

	public function canUpdatePayment(): bool {
		return $this->canUpdate();
	}

	public function acceptUpdatePayment(): bool {

		return (
			$this['status'] === Invoice::GENERATED and
			$this['invoicing']->empty() and
			$this['profile'] === Invoice::FINAL
		);
	}

	/**
	 * La finale d'un abonnement que ses avoirs soldent (`InvoiceLib::getSettled()`) n'attend plus de règlement : elle se
	 * dit Soldée, sans panneau de règlement, et sa page comme l'API refusent de changer ses règlements. Un règlement
	 * attendu de plus ne s'y dirait jamais payé (`\pass\PaymentLib::getPaidAmountAccepted()`). La question coûte une
	 * lecture, d'où une méthode à part de `acceptUpdatePayment()`, que les listes de factures posent à chaque ligne.
	 */
	public function acceptUpdatePaymentUnsettled(): bool {

		$this->expects(['priceIncludingVat', 'sales']);

		return (InvoiceLib::getSettled(new \Collection([$this['id'] => $this])) === []);

	}

	/**
	 * Le panneau s'ouvre aussi sur une connexion à refaire pour créer des liens, pour proposer de la refaire.
	 */
	public function acceptDisplayPaymentLink(): bool {

		return (
			$this->acceptPaymentLinkState() and
			(
				\payment\LinkLib::getPartners($this['structure']) !== [] or
				\payment\LinkLib::acceptReconnect($this['structure'])
			)
		);

	}

	public function acceptPaymentLink(): bool {

		return (
			$this->acceptPaymentLinkState() and
			\payment\LinkLib::getPartners($this['structure']) !== []
		);

	}

	/**
	 * Encaisser au TPE ce qui reste dû : le règlement passe par le TPE, et il reste quelque chose à encaisser.
	 */
	public function acceptTerminalCheckout(): bool {
		return (
			$this->acceptTerminalPayment() and
			\payment\PaymentTransactionLib::getOwedByElement($this) > 0.0
		);
	}

	/**
	 * Ce qui a été payé au-delà du net à payer, acompte déduit, NULL sans trop-perçu.
	 */
	public function getOverpaid(): ?float {

		$this->expects(['netPriceIncludingVat', 'paymentAmount']);

		$overpaid = -\payment\PaymentTransactionLib::getOwedByElement($this);

		return ($overpaid > 0.0) ? $overpaid : NULL;

	}

	/**
	 * Choisir ce que devient le trop-perçu (`\payment\OverpaidLib`), comme sur une vente ordinaire : la facture d'un
	 * abonnement a son propre geste (`\pass\PassLib::refundOverpaid()`), et celle d'une AMAP un prix que l'AMAP
	 * réécrit. Le choix se fige dès qu'un règlement est en comptabilité. Une facture que ses règlements ne dépassent
	 * pas n'a aucun trop-perçu à traiter, quel que soit son statut de règlement.
	 */
	public function acceptOverpaid(): bool {

		$this->expects(['paymentStatus', 'netPriceIncludingVat', 'paymentAmount']);

		return (
			$this['paymentStatus'] === Invoice::OVERPAID and
			$this->getOverpaid() !== NULL and
			$this->acceptOverpaidAllocation()
		);

	}

	/**
	 * Ce qui permet de choisir l'issue d'un trop-perçu, son existence mise à part : la seule liste, que lisent la fiche
	 * (`acceptOverpaid()`) et le rapprochement bancaire (`acceptReconciliateOverpaid()`).
	 */
	public function acceptOverpaidAllocation(): bool {

		$this->expects(['passSubscription', 'passDeposit', 'structure' => ['type']]);

		return (
			$this->acceptUpdatePayment() and
			$this->acceptUpdatePaymentUnsettled() and
			$this['passSubscription'] === FALSE and
			$this['passDeposit'] === FALSE and
			$this['structure']->isAmap() === FALSE and
			\payment\OverpaidLib::hasPaymentAccounted($this) === FALSE
		);

	}

	/**
	 * Un virement qui dépasse le reste de la facture la règle en entier (`\bank\ReconciliationLib::acceptOverpaid()`)
	 * quand il est son premier règlement payé, seul à porter le trop-perçu, et que la facture en offrira le choix.
	 */
	public function acceptReconciliateOverpaid(): bool {

		$this->expects(['netPriceIncludingVat', 'cPayment']);

		return (
			$this->acceptReconciliate() and
			$this['netPriceIncludingVat'] > 0.0 and
			$this['cPayment']->find(fn(\payment\Payment $ePayment) => $ePayment['status'] === \payment\Payment::PAID)->empty() and
			$this->acceptOverpaidAllocation()
		);

	}

	/**
	 * Une facture dont la structure a choisi de rendre le trop-perçu reçoit le virement sortant qui le rend, tant qu'il en
	 * reste à rendre. Lu sur un débit seulement : `acceptReconciliate()` la refuse, et doit la refuser à tout encaissement.
	 */
	public function acceptReconciliateRefund(): bool {

		$this->expects(['invoicing', 'netPriceIncludingVat', 'paymentAmount']);

		return (
			$this['invoicing']->empty() and
			$this['netPriceIncludingVat'] >= 0.0 and
			($this['paymentAmount'] ?? 0.0) > $this['netPriceIncludingVat'] and
			\payment\OverpaidLib::getRefundLeft($this) > 0.0
		);

	}

	public function isOverpaidAllocationFrozen(): bool {
		return \payment\OverpaidLib::isFrozen($this);
	}

	public function isOverpaidAllocationUndone(): bool {
		return \payment\OverpaidLib::isUndone($this);
	}

	/**
	 * Le règlement passe par le TPE tant qu'il se change encore, comme pour un lien de paiement. Le reste dû
	 * n'y entre pas : l'envoi depuis la fiche le juge en plus (`acceptTerminalCheckout()`).
	 */
	public function acceptTerminalPayment(): bool {
		return $this->acceptPaymentLinkState();
	}

	private function acceptPaymentLinkState(): bool {

		return (
			$this->acceptUpdatePayment() and
			$this['paymentStatus'] !== Invoice::PAID and
			$this['status'] === Invoice::GENERATED
		);

	}

	public function acceptReconciliate(): bool {

		if($this['invoicing']->notEmpty()) {
			return FALSE;
		}

		// Une facture d'avoir porte un total négatif : ce qui reste à rembourser l'est aussi
		if($this['priceIncludingVat'] < 0) {
			return ($this['priceIncludingVat'] <= ($this['paymentAmount'] ?? 0));
		}

		return ($this['priceIncludingVat'] >= ($this['paymentAmount'] ?? 0));

	}

	public function acceptReplacePayment(): bool {

		return (
			$this->acceptUpdatePayment() and
			$this['paymentStatus'] !== Sale::PAID and
			$this['paymentStatus'] !== Sale::PARTIAL_PAID and
			$this['paymentStatus'] !== Sale::OVERPAID
		);

	}

	public function acceptNeverPaid(): bool {

		return (
			$this->acceptReplacePayment() and
			$this['paymentStatus'] !== Sale::NEVER_PAID
		);

	}

	public function acceptPayPayment(): bool {

		return (
			$this->acceptUpdatePayment() and
			$this['paymentStatus'] === Sale::NOT_PAID
		);

	}

	public function acceptManageAccountingGapAutomatically(): bool {

		return $this['cPayment']->count() <= 1;

	}

	public function isCreditNote(): bool {
		return ($this['priceExcludingVat'] < 0.0);
	}

	public function isDeposit(): bool {
		return ($this['profile'] === Invoice::DEPOSIT);
	}

	public function calculateNumber(\structure\Structure $eStructure): ?string {

		$this->expects(['document']);

		if($this['document'] === NULL) {
			return NULL;
		} else {
			$code = $eStructure->conf(Configuration::class)['invoicePrefix'];
			return Configuration::getNumber($code, $this['document']);
		}

	}

	public function getTaxes(): string {

		$this->expects(['hasVat', 'taxes']);

		if($this['hasVat']) {
			return SaleUi::p('taxes')->values[$this['taxes']];
		} else {
			return '';
		}

	}

	/**
	 * Une facture validée dont l'envoi a été refusé ou rejeté s'annule pour être refaite sous un nouveau
	 * numéro : la plateforme refuse de recevoir deux fois un numéro refusé. Seul le moyen de paiement choisi
	 * est admis, sans encaissement : l'annulation d'une facture de plusieurs ventes supprime ses règlements
	 * (cf. PaymentTransactionLib::dissociateFinalInvoice()).
	 */
	public function acceptCancelRefused(): bool {

		$this->expects(['status', 'profile', 'invoicing', 'cPayment', 'accountingHash']);

		return (
			$this['status'] === Invoice::GENERATED and
			$this['profile'] === Invoice::FINAL and
			$this->isPassSubscription() === FALSE and
			$this['accountingHash'] === NULL and
			$this['cPayment']->find(fn($ePayment) => (
				$ePayment['status'] !== \payment\Payment::NOT_PAID or
				$ePayment['accountingHash'] !== NULL
			))->empty() and
			$this['invoicing']->notEmpty() and
			$this['invoicing?']($this)->isRefusedOrRejected()
		);

	}

	public function assertCancelRefused(): bool {

		return (
			$this->acceptCancelRefused() and
			$this->canWrite()
		);

	}

	/**
	 * La facture annulée se recrée tant qu'une de ses ventes reste à facturer : une fois recréée, elle
	 * n'a plus rien à proposer.
	 */
	public function acceptRecreateRefused(): bool {

		$this->expects(['status', 'profile', 'invoicing', 'sales']);

		return (
			$this['status'] === Invoice::CANCELED and
			$this['profile'] === Invoice::FINAL and
			$this->isPassSubscription() === FALSE and
			$this['invoicing']->notEmpty() and
			$this['invoicing?']($this)->isRefusedOrRejected() and
			SaleLib::existsWithoutInvoice($this['sales'])
		);

	}

	public function assertRecreateRefused(): bool {

		return (
			$this->acceptRecreateRefused() and
			$this->canWrite()
		);

	}

	public function acceptStatusCanceled(): bool {

		return (
			$this['status'] === Invoice::GENERATED and
			$this->isPassSubscription() === FALSE and
			$this['closed'] === FALSE and
			$this['accountingHash'] === NULL and
			(
				$this['cPayment']->empty() or
				$this['cPayment']->find(fn($ePayment) => $ePayment['cashStatus'] === \payment\Payment::VALID or $ePayment['accountingHash'] !== NULL)->empty()
			)
		);
	}

	public function acceptStatusConfirmed(): bool {
		return ($this['status'] === Invoice::DRAFT);
	}

	public function hasAllAccounts(): bool {

		$this->expects(['cSale']);

		// Vérifie si tous les items ont un numéro de compte
		foreach($this['cSale'] as $eSale) {
			if($eSale->hasAllAccounts() === FALSE) {
				return FALSE;
			}
		}

		return TRUE;
	}

	public static function properties(\PropertyList $l): void {

		// Le choix se poste seul, et ne s'efface pas par l'écran : un trop-perçu qui disparaît l'efface (`\payment\OverpaidLib::reset()`)
		$l->property('overpaidAllocation')
			->required();

		$l->property('sales')
			->addAfterCast('accepted', function(array &$sales, \PropertyList $l): bool {

				$this->expects(['customer']);

				foreach($sales as $key => $saleId) {
					$sales[$key] = (int)$saleId;
				}

				$this['cSale'] = SaleLib::getAcceptedForInvoice($this['customer'], $sales, pass: $l->origin === 'pass');

				if($this['cSale']->empty()) {
					return FALSE;
				}

				return TRUE;

			})
			->addAfterCheck('complete', function(array &$sales): bool {

				return ($this['cSale']->count() === count($sales));

			})
			// Une vente déjà en comptabilité se facture seule : la facture reprend son empreinte (`InvoiceLib::createFinal()`),
			// et n'en porte qu'une
			->addAfterCheck('accounted', function(): bool {

				$this->expects(['cSale']);

				return (
					$this['cSale']->count() < 2 or
					$this['cSale']->contains(fn(Sale $eSale) => $eSale->isAccounted()) === FALSE
				);

			})
			// Le règlement d'un avoir remboursé par Stripe passe sur la facture une fois accepté (`associateFinalInvoice()`) :
			// en attente, la facture n'aurait pas le règlement de son remboursement
			->addAfterCheck('refundPending', function(): bool {

				$this->expects(['cSale']);

				return $this['cSale']->contains(fn(Sale $eSale) => $eSale->isOnlineRefundPending()) === FALSE;

			})
			// Une facture de plusieurs ventes ne reprend que le règlement de la première : celui d'un remboursement Stripe
			// ne la suivrait pas
			->addAfterCheck('refundGrouped', function(): bool {

				$this->expects(['cSale']);

				return (
					$this['cSale']->count() < 2 or
					$this['cSale']->contains(fn(Sale $eSale) => $eSale->isOnlineRefundSent()) === FALSE
				);

			})
			->addAfterCheck('profiles', function(): bool {

				$this->expects(['cSale']);

				$profiles = $this['cSale']->getColumn('profile');

				return (count(array_unique($profiles)) === 1);

			})
			->addAfterCheck('taxes', function(): bool {

				$this->expects(['cSale']);

				$taxes = $this['cSale']->getColumn('taxes');

				return (count(array_unique($taxes)) === 1);

			})
			->addAfterCheck('status', function(): bool {

				$this->expects(['cSale']);

				$status = array_count_values($this['cSale']->getColumn('preparationStatus'));

				if(array_key_exists(Sale::DELIVERED, $status)) {
					return count($status) === 1;
				} else {
					return $this['cSale']->count() === 1;
				}

			})
			->addAfterCheck('month', function(): bool {

				$this->expects(['cSale']);

				$dates = $this['cSale']->getColumn('deliveredAt');
				array_walk($dates, fn(&$date) => $date = substr($date, 0, 7));

				return (count(array_unique($dates)) === 1);

			})
			->addAfterCheck('paid', function(): bool {

				$this->expects(['cSale']);

				if($this['cSale']->count() < 2) {
					return TRUE;
				} else {
					return $this['cSale']->contains(fn($eSale) => in_array($eSale['paymentStatus'], [NULL, Sale::NOT_PAID, Sale::FAILED]) === FALSE) === FALSE;
				}

			})
			->addAfterCheck('hasVat', function(): bool {

				$this->expects(['cSale']);

				$hasVat = $this['cSale']->getColumn('hasVat');

				return (count(array_unique($hasVat)) === 1);

			})
			// Une vente qui attend au TPE se paierait par la carte sans que la facture le sache
			->addAfterCheck('readerCheckout', function(): bool {

				$this->expects(['cSale']);

				return \payment\TerminalLib::isSentBySales($this['cSale']) === FALSE;

			});

		$l->property('date')
			->addAfterCheck('future', function(string $date): bool {

				return ($date <= \Clock::date());

			})
			->addAfterCheck('past', function(string $date): bool {

				$this->expects(['structure']);

				$this['lastDate'] = \selling\InvoiceLib::getLastDate($this['structure']);

				return ($this['lastDate'] === NULL or $date >= $this['lastDate']);

			});

		$l->property('dueDate')
			->addAfterCast('credit', function(?string &$dueDate, \PropertyList $l): bool {

				if($l->isBuilt('sales') === FALSE) {
					return TRUE;
				}

				// Une facture d'avoir ne demande aucun règlement au client : son échéance est facultative, et seule celle saisie
				// est gardée (décidé le 2026-11-30). « Facturer un client » ne sait qu'à l'envoi si sa sélection fait un avoir,
				// et son formulaire dit si l'échéance vient du délai de la configuration (`dueDateEntered`). Absent (API,
				// création depuis une vente, régénération), l'échéance reçue vaut saisie
				if($this['cSale']->sum('priceExcludingVat') < 0) {

					if(POST('dueDateEntered', 'bool', TRUE) === FALSE) {
						$dueDate = NULL;
					}

					return TRUE;

				} else {
					return ($dueDate !== NULL);
				}

			})
			->addAfterCheck('consistency', function(?string $dueDate, \PropertyList $l): bool {

				if(
					$dueDate === NULL or
					$l->isInvalid('date')
				) {
					return TRUE;
				}

				$this->expects(['date']);

				return ($dueDate >= $this['date']);

			});

		// Les conditions de la configuration suivent la règle de l'échéance (`dueDate.credit`) : « Facturer un client » les
		// pré-remplit, et un avoir ne garde que celles que le vendeur a écrites (`paymentConditionEntered`, décidé le
		// 2026-12-10). Absent (API, création depuis une vente, facture recréée), le texte reçu est gardé
		$l->property('paymentCondition')
			->addAfterCast('credit', function(?string &$paymentCondition, \PropertyList $l): bool {

				if(
					$l->isBuilt('sales') and
					$this['cSale']->sum('priceExcludingVat') < 0 and
					POST('paymentConditionEntered', 'bool', TRUE) === FALSE
				) {
					$paymentCondition = NULL;
				}

				return TRUE;

			});

		$l->property('status')
			->replaceCheck(function(string &$status): bool {

				return in_array($status, [Invoice::DRAFT, Invoice::CONFIRMED]);

			});

		$l->property('customerElectronicAddress')
			->addAfterCheck('empty', function(?string $customerElectronicAddress): bool {

				if($customerElectronicAddress === NULL) {
					return (
						$this->exists() === FALSE and (
							self::isElectronicAddressMandatory() === FALSE or
							$this['customer']->isElectronicInvoicing($this['structure']) === FALSE
						)
					);
				}

				return TRUE;

			})
			->addAfterCheck('siret', function(?string $customerElectronicAddress): bool {

				if($customerElectronicAddress === NULL) {
					return TRUE; // Récupéré dans un autre test
				}

				return \invoicing\ElectronicAddressLib::checkValue($customerElectronicAddress, $this['customer']['siret']);

			})
			->addAfterCheck('exists', function(?string &$customerElectronicAddress): bool {

				if($customerElectronicAddress === NULL) {
					return TRUE; // Récupéré dans un autre test
				}
				// On ne peut pas vérifier : ni la dev ni la démo n'interrogent l'annuaire, et hier est coupé, son appel ne partirait pas
				if($this['structure']->conf(\structure\Feature::class)['hasPdp'] === FALSE or \invoicing\PlatformLib::exists() === FALSE or in_array(LIME_ENV, [ENV_DEV, ENV_YESTERDAY], TRUE) or OTF_DEMO) {
					return TRUE;
				}

				// L'adresse ne s'enregistre pas sans avoir été trouvée dans un annuaire : une plateforme
				// injoignable refuse la facture par son propre message, et non par celui d'une adresse introuvable
				try {

					// Trouvé sur l'annuaire FR
					list($frenchAddress, $isActive) = \invoicing\PlatformLib::getFrenchDirectoryAddress($this['customer']->siren(), $customerElectronicAddress);

					if($frenchAddress !== NULL and $isActive === TRUE) {
						$customerElectronicAddress = $frenchAddress;
						return TRUE;
					}

					$peppolAddress = \invoicing\PlatformLib::getPeppolDirectoryAddress($customerElectronicAddress);

				} catch(\invoicing\PlatformUnreachableException $e) {
					\Fail::log($e->getFqn());
					return TRUE;
				}

				if($peppolAddress !== NULL) {
					// Seul chemin d'adresse qui échappait au contournement du scheme public : une entrée
					// Chorus Pro restée en 0225 est rejetée à l'envoi, et ElectronicAddressLib::isPublic() ne la
					// reconnaît pas non plus, donc le report d'ouverture ne la retient pas davantage.
					$customerElectronicAddress = \invoicing\ElectronicAddressLib::normalizePublicScheme($peppolAddress);
					return TRUE;
				}

				return FALSE;

			});

		$l->property('structureElectronicAddress')
			->addAfterCast('identifier', function(?string &$structureElectronicAddress): bool {

				if($structureElectronicAddress === NULL) {
					return TRUE; // Récupéré dans un autre test
				}

				if($this['structure']->conf(\structure\Feature::class)['hasPdp']) {

					\structure\StructureLib::connectDatabase($this['structure']);

					// Un texte saisi sans être choisi arrive aussi ici : sans ctype_digit(), MySQL lirait « 12abc » comme l'adresse 12
					if(ctype_digit($structureElectronicAddress)) {
						$address = \invoicing\PlatformLib::getAddress((int)$structureElectronicAddress);
						if($address !== NULL) {
							$structureElectronicAddress = $address['identifier'];
						}
					}

				}

				return TRUE;

			})
			->addAfterCheck('empty', function(?string $structureElectronicAddress): bool {

				if($structureElectronicAddress === NULL) {
					return (
						$this->exists() === FALSE and (
							self::isElectronicAddressMandatory() === FALSE or
							$this['customer']->isElectronicInvoicing($this['structure']) === FALSE
						)
					);
				}

				return TRUE;

			})
			->addAfterCheck('proposed', function(?string $structureElectronicAddress): bool {

				if(
					$structureElectronicAddress === NULL or
					$this['structure']->conf(\structure\Feature::class)['hasPdp'] === FALSE or
					\invoicing\PlatformLib::exists() === FALSE // On ne peut pas vérifier
				) {
					return TRUE;
				}

				return \invoicing\PlatformLib::getAddressByIdentifier($structureElectronicAddress) !== NULL;

			})
			->addAfterCheck('siret', function(?string $structureElectronicAddress): bool {

				if($structureElectronicAddress === NULL) {
					return TRUE; // Récupéré dans un autre test
				}

				return \invoicing\ElectronicAddressLib::checkValue($structureElectronicAddress, $this['structure']['siret']);

			});

	}

}
?>
