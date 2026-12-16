<?php
namespace invoicing;

class Line extends LineElement {

	public static function properties(\PropertyList $l): void {

		// Un compte que le plan de la structure n'a pas encore se choisit aussi, depuis la proposition d'une nature :
		// la borne est celle des classes que le champ ouvre, en caractères de numéro de compte
		$l->property('accountNumber')
			->addAfterCheck('classes', fn(?string $accountNumber): bool => (
				$accountNumber === NULL or (
					preg_match('/^[0-9A-Z]+$/', $accountNumber) === 1 and
					array_any(self::getAccountClassPrefixes(), fn(string $classPrefix): bool => str_starts_with($accountNumber, $classPrefix))
				)
			))
			->addAfterCheck('breakdown', fn(?string $accountNumber): bool => \account\SaleBreakdownLib::isRefusedForConnected($accountNumber) === FALSE);

	}

	/** Les classes de compte qu'une ligne de facture électronique peut recevoir, celles du champ et de la recherche des achats. */
	public static function getAccountClassPrefixes(): array {

		return [
			\account\AccountSetting::PRODUCT_ACCOUNT_CLASS,
			\account\AccountSetting::CHARGE_ACCOUNT_CLASS,
			\account\AccountSetting::THIRD_PARTY_GENERAL_CLASS,
			\account\AccountSetting::ASSET_GENERAL_CLASS,
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptUpdateAccountNumber(): bool {

		$this->expects(['invoicing']);
		$this['invoicing']->expects(['profile']);

		return (
			$this['invoicing']['profile'] !== Invoicing::DEPOSIT
			and $this->isAccountable()
			and $this->isZero() === FALSE
		);

	}

	/**
	 * Seule une ligne de détail, ou sans sous-type (BT-X-8), entre dans les totaux de la facture (règle BR-FREXT-CO-13 de
	 * la norme XP Z12-012, annexe A V1.2, citée dans `BusinessRuleUi`) : une ligne de groupe reprend la somme des lignes de détail qu'elle réunit, une ligne
	 * d'information n'a pas de montant. Tout ce qui classe, somme ou répartit les lignes d'une facture ne lit
	 * donc que celles-là, et le détail de la facture les montre toutes.
	 */
	public function isAccountable(): bool {

		$this->expects(['subtype']);

		return in_array($this['subtype'], [Line::GROUP, Line::INFORMATION], TRUE) === FALSE;

	}

	/**
	 * Le numéro de compte d'une ligne est le mode de la comptabilité complète (décidé le 2026-10-21) : le livre
	 * des recettes écrit tout achat au 60 et toute vente au 70 sans lire la ligne
	 * (`RatioTransactionLib::getAccountFromItem()`), donc il n'en demande pas.
	 *
	 * L'exercice qui décide est celui de la date de la facture, à défaut le dernier (décidé le 2026-11-26) : une
	 * facture reçue peut précéder la création de l'exercice qui la portera. Sans date, le dernier décide aussi.
	 */
	public function acceptAccountNumberByFinancialYear(): bool {

		$this->expects(['invoicing']);
		$this['invoicing']->expects(['date']);

		$eFinancialYear = ($this['invoicing']['date'] === NULL)
			? \financialYear\FinancialYearLib::getLastFinancialYear()
			: \financialYear\FinancialYearLib::getFinancialYearForDateOrLast($this['invoicing']['date']);

		return ($eFinancialYear->isCashReceipts() === FALSE);

	}

	/**
	 * La sélection de la facture que lisent les routes du compte de ligne : son état
	 * (`acceptUpdateAccountNumber()`) et les dates dont l'exercice décide (`acceptAccountNumberByPayments()`).
	 * Les règlements vivent dans la base commune, chargés en une requête pour toutes les factures d'un lot.
	 */
	public static function getInvoicingSelectionForAccountNumber(): array {

		return [
			'profile', 'date',
			'cPayment' => \payment\Payment::model()
				->select(['id', 'paidAt'])
				->whereStructure(\structure\Structure::getConnected())
				->delegateCollection('invoicing', 'id'),
		];

	}

	/**
	 * La garde des routes du compte de ligne, plus large que celle de la fiche (décidé le 2026-11-26) : l'import
	 * place une facture dans l'exercice de sa date à l'engagement, de son règlement en trésorerie
	 * (`FecInvoicingLib::generate()`), et l'écran des achats liste ses lignes au mois du règlement. Une facture datée
	 * d'un exercice au livre et réglée dans un exercice au réel attend donc son compte de cet écran, et seule une
	 * facture dont la date et tous les règlements tombent au livre le refuse.
	 *
	 * Un règlement sans date n'entre dans aucun mois de l'écran des achats (`ResumeLib::getMissingAccounts()` filtre
	 * sur `paidAt`) : il ne décide de rien. Les exercices sont lus une fois par structure (`FinancialYearLib::getAll()`).
	 */
	public function acceptAccountNumberByPayments(): bool {

		if($this->acceptAccountNumberByFinancialYear()) {
			return TRUE;
		}

		$this['invoicing']->expects(['cPayment']);

		return $this['invoicing']['cPayment']->find(fn(\payment\Payment $ePayment) => (
			$ePayment['paidAt'] !== NULL
			and \financialYear\FinancialYearLib::getFinancialYearForDateOrLast($ePayment['paidAt'])->isCashReceipts() === FALSE
		))->notEmpty();

	}

	// Le compte ne reçoit que le montant HT de la ligne, la TVA se comptabilise depuis la ventilation de la facture
	public function isZero(): bool {

		$this->expects(['netPriceExcludingVat']);

		return ((float)$this['netPriceExcludingVat'] === 0.0);

	}

	public function getAccountNumber(): ?string {

		if($this['accountNumber']) {
			return $this['accountNumber'];
		}

		$eItem = $this->getItem();

		if($eItem->notEmpty()) {
			return $eItem->getAccountNumber();
		}

		return NULL;

	}

	/**
	 * Ce que l'export écrit de la ligne, `$amount`, réparti entre ses comptes, comme `\selling\Item::getAccountShares()` :
	 * le compte de la ligne d'abord, sinon celui du produit d'abonnement que son rang désigne (`getItemRank()`), sinon les
	 * parts de l'article qu'elle recouvre (`getItem()`), sinon la ligne entière sans compte.
	 *
	 * @return list<array{0: ?string, 1: float}>
	 */
	public function getAccountShares(float $amount): array {

		if($this['accountNumber']) {
			return [[$this['accountNumber'], $amount]];
		}

		$eItem = $this->getItem();

		if($eItem->empty()) {
			return [[NULL, $amount]];
		}

		$rank = $this->getItemRank();

		if($rank !== NULL) {
			return $eItem->getAccountSharesOfRank($rank, $amount);
		}

		return $eItem->getAccountShares($amount);

	}

	/**
	 * Chaque part de la ligne a-t-elle un compte (`getAccountShares()`) : une ligne de plateforme d'un abonnement dont
	 * chaque produit a son compte en a un, même quand l'article n'en a pas.
	 */
	public function hasAccountNumber(): bool {
		return array_all($this->getAccountShares(1.0), fn(array $share) => $share[0] !== NULL);
	}

	/**
	 * L'article vendu que la ligne recouvre, ou un article vide quand elle n'en recouvre aucun.
	 *
	 * ⚠️ La garde de re-liaison BT-126 s'applique **au-dessus** de l'item pré-chargé et non à sa
	 * place : attachItemsToLines() pose `item` sans regarder `profile`, donc une facture d'acompte
	 * porte un item non vide que cette méthode doit refuser. Une ligne d'acompte n'a d'ailleurs
	 * aucun article derrière elle — le générateur en émet une par taux de TVA (UblBuilder::
	 * buildDepositLine()), et son BT-126 est un numéro de ligne, pas un identifiant d'article.
	 */
	public function getItem(): \selling\Item {

		// Re-liaison BT-126 : seulement pour une facture finale issue d'une invoice OTF
		if(
			$this['invoicing']['invoice']->empty()
			or $this['invoicing']['profile'] !== \invoicing\Invoicing::FINAL
		) {
			return new \selling\Item();
		}

		// Item pré-chargé en batch (cf. preaccounting\InvoicingLib::attachItemsToLines) sinon requête unitaire (fallback)
		if($this->offsetExists('item')) {
			return $this['item'];
		}

		return \selling\Item::model()
			->select(\preaccounting\ResumeLib::itemPropertiesSelect())
			->whereId($this->getItemIdentifier())
			->whereSale('IN', $this['invoicing']['invoice']['sales'])
			->whereStructure(\structure\Structure::getConnected())
			->get();

	}

	/**
	 * L'identifiant de l'article que dit BT-126. La finale d'un abonnement porte une ligne par produit et par livraison,
	 * numérotée `<article>-<produit>-<position>` (`\pass\PassLib::getInvoiceLines()`) ; toute autre ligne de Ouvretaferme
	 * porte l'article seul. Une facture d'un autre logiciel peut suivre la même forme : c'est à l'appelant de vérifier que
	 * l'article est bien d'une vente de la facture.
	 */
	public function getItemIdentifier(): string {

		$this->expects(['identifier']);

		if(preg_match('/^([0-9]+)-[0-9]+-[0-9]+$/', (string)$this['identifier'], $matches) === 1) {
			return $matches[1];
		}

		return (string)$this['identifier'];

	}

	/**
	 * Le rang du produit d'abonnement que BT-126 désigne sous la forme `<article>-<produit>-<position>`, à partir de un,
	 * dans l'ordre du contenu (`\pass\PassLib::getInvoiceLines()`), ou `NULL` sous toute autre forme.
	 */
	public function getItemRank(): ?int {

		$this->expects(['identifier']);

		if(preg_match('/^[0-9]+-([0-9]+)-[0-9]+$/', (string)$this['identifier'], $matches) === 1) {
			return (int)$matches[1];
		}

		return NULL;

	}

}
?>
