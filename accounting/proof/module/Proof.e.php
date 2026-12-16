<?php
namespace proof;

class Proof extends ProofElement {

	/**
	 * `attached` dit si le justificatif porte au moins un rattachement, à l'une des trois cibles. Il se
	 * calcule à chaque lecture plutôt que de se stocker : les cibles disparaissent par une dizaine de
	 * chemins (suppression d'une opération, d'une ligne de caisse, correction ou suppression d'une
	 * écriture), et un état stocké se désynchroniserait au premier oubli.
	 */
	public static function getSelection(): array {

		return parent::getSelection() + [
			'customFolder' => ['name'],
			'thirdParty' => ['name'],
			'attached' => ProofLib::getAttachedSql(),
			'declared' => ProofLib::getDeclaredSql(),
			// Les demandes qui le déclarent, la dernière à l'avoir déclaré en tête : le menu nomme celle qui interdit la suppression
			'cDeclarationProof' => \vat\DeclarationProof::model()
				->select(['id', 'declaration' => ['cerfa', 'from', 'to']])
				->sort(['id' => SORT_DESC])
				->delegateCollection('proof'),
		];

	}

	/** Ce que lit `ProofUi::getName()` : le nom donné, le nom de lecture ou le nom du fichier. */
	public static function getNameSelection(): array {

		return [
			'name', 'fileName', 'reading', 'edited', 'nature', 'number', 'date',
			'thirdPartyName', 'thirdParty' => ['name'],
		];

	}

	/**
	 * Ce que lit « Mes justificatifs » : la ligne, la fiche et la suppression d'un dépôt (DM-3, DM-4). Ni
	 * rattachement, ni proposition, ni nom de dossier, que le déposant ne voit pas : `isAttached` suffit à
	 * dire « Rapproché », et un dossier fixe ou libre à dire « Rangé ».
	 */
	public static function getDepositSelection(): array {

		return [
			'id', ...self::getNameSelection(),
			'type', 'files', 'size', 'amount', 'currency', 'direction', 'email', 'status', 'folder', 'customFolder',
			'readHash', 'erasedAt', 'createdAt', 'createdBy',
			'attached' => ProofLib::getAttachedSql(),
			'declared' => ProofLib::getDeclaredSql(),
			'isAttached' => ProofLib::getAttachedOrAssetSql(),
		];

	}

	/**
	 * Le justificatif tel qu'un lien le charge, sous une opération, une ligne de caisse ou une proposition.
	 * Ni `attached` ni `declared`, qui citent `m1.id` et lèveraient en délégué, ni le texte lu, qui pèse
	 * jusqu'à plusieurs pages par justificatif et ne sert qu'à la recherche de la liste (`fillExcerpts()`).
	 */
	public static function getLinkSelection(): array {

		return array_diff(ProofElement::getSelection(), ['text']) + [
			'thirdParty' => ['name'],
		];

	}

	public function getDate(): string {

		$this->expects(['date', 'createdAt']);

		return $this['date'] ?? substr($this['createdAt'], 0, 10);

	}

	/** Le mois de dépôt, qui range la liste des justificatifs : il ne change pas quand on complète la date. */
	public function getDepositMonth(): string {

		$this->expects(['createdAt']);

		return substr($this['createdAt'], 0, 7);

	}

	/** Le jour de dépôt, qui range la liste des justificatifs : il ne change pas quand on complète la date. */
	public function getDepositDay(): string {

		$this->expects(['createdAt']);

		return substr($this['createdAt'], 0, 10);

	}

	/**
	 * Ce qui range la liste sous le tri `$sort` (R-45) : le jour de dépôt, le mois du document, ou
	 * l'année de l'un ou de l'autre dans un dossier (`$year`). Une chaîne vide range ensemble les
	 * documents sans date, et rien ne range une liste triée par nom ou par montant.
	 */
	public function getPeriod(string $sort, bool $year): ?string {

		$this->expects(['date', 'createdAt']);

		if(self::isDepositSort($sort)) {
			return substr($this['createdAt'], 0, $year ? 4 : 10);
		}

		$date = match(rtrim($sort, '+-')) {
			'date' => $this['date'] ?? '',
			'name', 'amount' => NULL,
		};

		return ($date === NULL) ? NULL : substr($date, 0, $year ? 4 : 7);

	}

	/** Le tri `$sort` range la liste par date de dépôt, dans un sens ou dans l'autre (`getPeriod()`). */
	public static function isDepositSort(string $sort): bool {
		return (rtrim($sort, '+-') === 'createdAt');
	}

	/**
	 * Le tri d'un onglet qui n'en demande pas. « Nouveaux » est ce qui vient d'arriver, les derniers dépôts
	 * en tête ; ailleurs on cherche un document par sa date, les plus récents en tête (décidé le 2026-12-12).
	 */
	public static function getSortDefault(string $tab): string {
		return ($tab === 'todo') ? ProofLib::SORT_DEFAULT : 'date-';
	}

	public function getThirdPartyName(): ?string {

		$this->expects(['nature', 'thirdParty', 'thirdPartyName']);

		if($this->isCashMovement()) {
			return NULL;
		}

		if($this['thirdParty']->notEmpty()) {
			return $this['thirdParty']['name'];
		}

		return $this['thirdPartyName'];

	}

	public function getCurrency(): string {

		$this->expects(['currency']);

		return $this['currency'] ?? 'EUR';

	}

	public function hasValues(): bool {

		$this->expects(['reading', 'edited']);

		return (
			$this['reading'] === Proof::READ or
			$this['edited']->value(Proof::AMOUNT)
		);

	}

	/**
	 * Un document lu qui n'est ni une facture, ni un avoir, ni un ticket, comme un devis ou un bon de
	 * livraison. Il garde ce qu'il imprime, mais rien ne le propose contre un paiement, ne le note ni ne
	 * le compare aux factures reçues, rien ne disant qu'il se paie (LP-5) : il se rattache à la main, par
	 * la recherche, ou change de type.
	 */
	public function isOther(): bool {

		$this->expects(['nature']);

		return ($this['nature'] === Proof::OTHER);

	}

	/**
	 * Un mouvement de fonds entre la structure et sa banque : un retrait d'espèces, une remise d'espèces ou
	 * une remise de chèques, dont la pièce justifie l'opération bancaire. La banque n'y est pas un
	 * fournisseur, et une remise de chèques réunit plusieurs tireurs dont aucun n'est celui de l'opération, donc
	 * aucun tiers ne s'y affiche ni n'y compte, même lu ou reconnu avant que la nature ne change, et
	 * l'écriture reste celle de l'opération bancaire, jamais un achat.
	 */
	public function isCashMovement(): bool {

		$this->expects(['nature']);

		return self::isCashMovementNature($this['nature']);

	}

	public static function isCashMovementNature(?string $nature): bool {
		return in_array($nature, [Proof::CASH_WITHDRAWAL, Proof::CASH_DEPOSIT, Proof::CHEQUE_DEPOSIT], TRUE);
	}

	/**
	 * « Créer les écritures » sur une sélection se propose à qui tient la comptabilité d'une structure qui a un
	 * exercice ouvert, comme la saisie unitaire (`WritingLib::isWritable()`) : sans exercice ouvert, aucune pièce
	 * ne s'écrit, et sans aucun exercice, le plan que liraient les payeurs est le plan générique, qui n'est celui
	 * d'aucun exercice (`\account\AccountLib::askByClass()`).
	 */
	public static function acceptBatchWriting(\structure\Structure $eStructure): bool {

		$eStructure->expects(['cFinancialYear']);

		return (
			$eStructure->canManageAccounting() and
			$eStructure['cFinancialYear']->contains(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear['status'] === \financialYear\FinancialYear::OPEN)
		);

	}

	/**
	 * Un avis de versement : la pièce par laquelle un organisme annonce une somme qu'il verse à la structure,
	 * aide, subvention, indemnité ou remboursement. C'est une recette, toujours (`ProofLib::prepareNature()`),
	 * dont le tiers est l'organisme. Rien n'y est acheté ni vendu : ni TVA, ni échéance, ni mode de règlement,
	 * et aucune écriture ne se tire de la pièce, le compte qui reçoit la somme ne s'y lisant pas.
	 */
	public function isPaymentNotice(): bool {

		$this->expects(['nature']);

		return ($this['nature'] === Proof::PAYMENT_NOTICE);

	}

	/**
	 * Un appel de cotisations sociales personnelles de l'exploitant ou d'un associé (MSA, URSSAF, caisse de
	 * retraite). C'est une charge, toujours (`ProofLib::prepareNature()`), dont le tiers est l'organisme, qui se
	 * règle comme une facture, à son échéance. Une cotisation obligatoire ne paie aucune livraison ni aucune
	 * prestation : aucune TVA ne s'y applique (CGI, art. 256, I).
	 */
	public function isSocialContribution(): bool {

		$this->expects(['nature']);

		return ($this['nature'] === Proof::SOCIAL_CONTRIBUTION);

	}

	/**
	 * Un échéancier : la pièce par laquelle un fournisseur (énergie, assurance) annonce plusieurs paiements
	 * datés d'un même contrat. Son montant est le total, et chaque échéance se règle à part
	 * (`getInstallments()`). Ce n'est pas une facture : ni TVA, ni reste à régler, ni échéance unique. Le
	 * total n'est jamais une dette : à l'engagement, chaque échéance prélevée passe par le 401 de son
	 * fournisseur, à la date et au montant du prélèvement, puis l'opération qui la prélève la règle
	 * (`WritingLib::isInstallmentWritable()`).
	 */
	public function isPaymentSchedule(): bool {

		$this->expects(['nature']);

		return ($this['nature'] === Proof::PAYMENT_SCHEDULE);

	}

	/**
	 * Un paiement d'impôt : le certificat de prise en compte du paiement ou l'avis par lequel l'administration
	 * fiscale constate ou demande un paiement de la structure (TVA, CFE, taxe foncière). Il justifie le
	 * prélèvement qui le règle, sans écriture : il solde une dette fiscale, il n'achète rien. Son numéro est la
	 * référence de la déclaration ou de l'avis, un code de formulaire qui revient d'une année à l'autre.
	 */
	public function isTaxPayment(): bool {

		$this->expects(['nature']);

		return ($this['nature'] === Proof::TAX_PAYMENT);

	}

	/**
	 * Une relance : la lettre par laquelle un fournisseur rappelle ou met en demeure de payer une ou plusieurs
	 * factures impayées. Elle justifie le paiement qui la solde, sans écriture : l'achat, sa TVA et sa dette
	 * restent ceux de la facture d'origine, et les frais de recouvrement qu'elle ajoute se saisissent à part. Son
	 * numéro est celui de la facture relancée, qu'il ne désigne donc pas elle.
	 */
	public function isReminder(): bool {

		$this->expects(['nature']);

		return ($this['nature'] === Proof::REMINDER);

	}

	/**
	 * Un relevé de versements : la pièce par laquelle une plateforme d'encaissement (SumUp, Stripe, PayPal, un
	 * terminal de carte de banque) reverse à la structure les paiements par carte de ses clients, après en avoir
	 * retenu ses frais. C'est une recette, toujours (`ProofLib::prepareNature()`), dont le tiers est la
	 * plateforme. Son montant est le brut des paiements et son reste à régler le versé, que la banque reçoit et
	 * sur lequel il se rapproche (`getAmountDue()`). Il solde des ventes déjà faites et porte les frais de la
	 * plateforme, qu'aucune compensation ne mêle aux ventes (C. com., art. L123-19) : aucune écriture ne se tire
	 * de la pièce, ni d'achat, ni de vente.
	 */
	public function isPayoutStatement(): bool {

		$this->expects(['nature']);

		return ($this['nature'] === Proof::PAYOUT_STATEMENT);

	}

	/**
	 * Un bulletin de paie : la pièce que la structure remet à son salarié au paiement du salaire (C. trav.,
	 * art. L3243-2). C'est une charge de personnel, toujours (`ProofLib::prepareNature()`), dont le tiers est le
	 * salarié, sans TVA (CGI, art. 256 A). Son montant est le brut (art. R3243-1, 7°) et son reste à régler le net
	 * payé (10°), que la banque débite et sur lequel il se rapproche (`getAmountDue()`). Aucune écriture ne se tire
	 * de la pièce : une charge portée au net compenserait le brut avec les retenues (C. com., art. L123-19).
	 */
	public function isPayslip(): bool {

		$this->expects(['nature']);

		return ($this['nature'] === Proof::PAYSLIP);

	}

	/**
	 * Un relevé bancaire : le relevé de compte qu'une banque édite pour une période, avec ses soldes et ses
	 * mouvements, que la structure dépose ou que la banque envoie à l'adresse de dépôt. Il part dans les imports du
	 * compte (`BankStatementLib::send()`), qui créent les opérations bancaires : il ne justifie aucune opération, ne se
	 * rapproche de rien, et aucune écriture ne se tire de lui.
	 */
	public function isBankStatement(): bool {

		$this->expects(['nature']);

		return ($this['nature'] === Proof::BANK_STATEMENT);

	}

	/**
	 * Le relevé bancaire peut partir dans les imports d'un compte choisi à la main : actif et son fichier gardé. Qu'il
	 * ne soit pas déjà parti, ou que son import ait été refusé depuis, se lit sur l'import
	 * (`BankStatementLib::isSent()`).
	 */
	public function acceptBankStatement(): bool {

		$this->expects(['status', 'nature', 'erasedAt']);

		return (
			$this['status'] === Proof::ACTIVE and
			$this->isBankStatement() and
			$this['erasedAt'] === NULL
		);

	}

	/**
	 * Les natures dont le reste à régler est la somme payée, que la banque porte et qui se saisit à la main : le
	 * versé d'un relevé de versements, le net payé d'un bulletin de paie. Celui d'une autre pièce ne se prouve
	 * que par la lecture (`ReaderLib::secure()`).
	 */
	public static function hasPaidAmountNature(?string $nature): bool {

		return in_array($nature, [Proof::PAYOUT_STATEMENT, Proof::PAYSLIP], TRUE);

	}

	// Une somme payée saisie à la main est positive et ne dépasse pas le montant de la pièce (`properties()`)
	private static function isPaidWithin(Proof $e, ?float $amountDueForPayment): bool {

		return (
			$amountDueForPayment === NULL or
			($amountDueForPayment > 0 and ($e['amount'] === NULL or $amountDueForPayment <= abs($e['amount'])))
		);

	}

	/**
	 * Les natures qui portent des échéances : l'échéancier, et l'appel de cotisations sociales mensualisé
	 * (décidé le 2026-11-13). Une autre pièce qui en imprime, une facture payable en trois fois, n'en garde
	 * aucune : rien ne dit qu'elle se règle à part.
	 */
	public static function hasInstallmentsNature(?string $nature): bool {
		return in_array($nature, [Proof::PAYMENT_SCHEDULE, Proof::SOCIAL_CONTRIBUTION], TRUE);
	}

	/**
	 * Les échéances lues `[{date, amount}]`, triées par date, quand la nature en porte et que leur somme
	 * fait encore le montant au centime : un total corrigé à la main depuis la lecture ne les confirme plus,
	 * et rien ne se règle alors échéance par échéance. NULL sinon.
	 */
	public function getInstallments(): ?array {

		$this->expects(['nature', 'amount', 'installments']);

		if(
			self::hasInstallmentsNature($this['nature']) === FALSE or
			$this['installments'] === NULL or
			$this['amount'] === NULL
		) {
			return NULL;
		}

		$cents = array_sum(array_map(fn(array $installment) => (int)round($installment['amount'] * 100), $this['installments']));

		return ($cents === (int)round($this['amount'] * 100)) ? $this['installments'] : NULL;

	}

	/**
	 * Ce qu'une nature n'a pas. Un mouvement de fonds à la banque (`isCashMovement()`) n'a ni sens d'achat ou de vente, ni tiers, ni TVA, ni
	 * reste à régler, ni échéance, ni mode de règlement ; un avis de versement n'a ni TVA, ni reste à régler,
	 * ni échéance, ni mode de règlement ; un appel de cotisations sociales n'a pas de TVA ; un paiement d'impôt
	 * n'a ni TVA ni reste à régler ; une relance n'a ni échéance, ni TVA, ni reste à régler, qui sont ceux de
	 * la facture relancée ; un relevé de versements n'a ni échéance, ni TVA, ni mode de règlement, et garde
	 * le versé en reste à régler ; un bulletin de paie non plus, et garde le net payé en reste à régler ; un relevé
	 * bancaire n'a rien de plus qu'un mouvement de fonds, ses mouvements partant dans les imports de la banque. Ce
	 * qui en reste en base d'une lecture précédente revient tel quel si la nature est rendue, sauf le sens que
	 * la nature fixe (`getNatureDirection()`).
	 */
	public static function getPropertiesOutsideNature(?string $nature): array {

		return match($nature) {
			Proof::CASH_WITHDRAWAL, Proof::CASH_DEPOSIT, Proof::CHEQUE_DEPOSIT => ['direction', 'thirdParty', 'siren', 'dueDate', 'vatByRate', 'amountDueForPayment', 'paymentMethod'],
			// Un relevé bancaire porte des soldes et des opérations, aucun montant qui se rapproche ou s'écrit
			Proof::BANK_STATEMENT => ['direction', 'thirdParty', 'siren', 'amount', 'dueDate', 'vatByRate', 'amountDueForPayment', 'paymentMethod'],
			Proof::PAYMENT_NOTICE => ['dueDate', 'vatByRate', 'amountDueForPayment', 'paymentMethod'],
			Proof::SOCIAL_CONTRIBUTION => ['vatByRate'],
			Proof::PAYMENT_SCHEDULE => ['dueDate', 'vatByRate', 'amountDueForPayment'],
			Proof::TAX_PAYMENT => ['vatByRate', 'amountDueForPayment'],
			Proof::REMINDER => ['dueDate', 'vatByRate', 'amountDueForPayment'],
			Proof::PAYOUT_STATEMENT => ['dueDate', 'vatByRate', 'paymentMethod'],
			// Le salarié n'a pas de SIREN : un numéro lu pour lui serait un identifiant personnel (`ReadLib::normalize()`)
			Proof::PAYSLIP => ['siren', 'dueDate', 'vatByRate', 'paymentMethod'],
			NULL, Proof::INVOICE, Proof::CREDIT_NOTE, Proof::RECEIPT, Proof::OTHER => [],
		};

	}

	/**
	 * Le sens qu'une nature fixe, `NULL` quand elle le laisse à la lecture et à la correction : un avis de
	 * versement ou un relevé de versements est une recette, un appel de cotisations sociales, un échéancier, un paiement d'impôt, une relance ou un bulletin de paie une charge. Les lecteurs du sens (écriture
	 * d'achat, TVA déductible, charges à payer, signe de l'opération cherchée) n'ont alors rien à savoir de
	 * ces natures.
	 */
	public static function getNatureDirection(?string $nature): ?string {

		return match($nature) {
			Proof::PAYMENT_NOTICE, Proof::PAYOUT_STATEMENT => Proof::OUT,
			Proof::SOCIAL_CONTRIBUTION, Proof::PAYMENT_SCHEDULE, Proof::TAX_PAYMENT, Proof::REMINDER, Proof::PAYSLIP => Proof::IN,
			NULL, Proof::INVOICE, Proof::CREDIT_NOTE, Proof::RECEIPT, Proof::OTHER, Proof::CASH_WITHDRAWAL, Proof::CASH_DEPOSIT, Proof::CHEQUE_DEPOSIT, Proof::BANK_STATEMENT => NULL,
		};

	}

	/** La nature du justificatif a cette propriété (`getPropertiesOutsideNature()`). */
	public function hasNatureProperty(string $property): bool {

		$this->expects(['nature']);

		return (in_array($property, self::getPropertiesOutsideNature($this['nature']), TRUE) === FALSE);

	}

	/**
	 * Le SIREN de l'émetteur dont on est sûr : le SIREN lu s'il passe sa clé, sinon celui d'un numéro de
	 * TVA français lu à clé juste, sinon aucun. La lecture n'écrit plus de SIREN à clé fausse
	 * (`ReaderLib::secure()`), mais la colonne garde ce qu'une saisie à la main ou une lecture plus
	 * ancienne y a mis.
	 */
	public function getSiren(): ?string {

		$this->expects(['siren', 'vatNumber']);

		if($this['siren'] !== NULL and \taxReturn\TaxReturnLib::checkSirenKey($this['siren'])) {
			return $this['siren'];
		}

		return ReadLib::getSirenByVatNumber($this['vatNumber']);

	}

	/**
	 * La correction à la main qui rend caduc chaque doute : le SIREN et le numéro de TVA se corrigent avec
	 * le tiers, comme à la lecture (`ReadLib::EDITED`). Les deux sets partagent leurs constantes de classe
	 * sans partager leurs bits, `SIREN` et `NUMBER` valant tous deux 2 : un bit de `doubted` ne se lit
	 * jamais dans `edited`, toujours par ce tableau.
	 */
	const DOUBTED_EDITED = [
		Proof::THIRD_PARTY => Proof::THIRD_PARTY,
		Proof::SIREN => Proof::THIRD_PARTY,
		Proof::VAT_NUMBER => Proof::THIRD_PARTY,
		Proof::AMOUNT => Proof::AMOUNT,
		Proof::VAT => Proof::VAT,
		Proof::DATE => Proof::DATE,
		Proof::AMOUNT_DUE => Proof::AMOUNT,
		Proof::INSTALLMENTS => Proof::AMOUNT,
	];

	/**
	 * Un SIREN dont on n'est pas sûr (`getSiren()`) alors que la pièce en porte un : lu sans être écrit, ou
	 * écrit à clé fausse par une saisie ou une lecture plus ancienne. Il se montre « ? », jamais par sa valeur.
	 */
	public function isSirenDoubted(): bool {

		return (
			$this->getSiren() === NULL and
			($this['siren'] !== NULL or $this->isDoubted(Proof::SIREN))
		);

	}

	/**
	 * Le montant que le paiement de la pièce règle, au signe de son montant : son reste à régler quand la
	 * lecture l'a prouvé (`ReaderLib::secure()`), son TTC sinon, et toujours son TTC pour une nature
	 * qui n'a pas de reste (`getPropertiesOutsideNature()`). Un reste de 0 € n'attend aucun paiement :
	 * `getAmountCompared()` lui préfère le TTC.
	 */
	public function getAmountDue(): ?float {

		$this->expects(['nature', 'amount', 'amountDueForPayment']);

		if($this['amountDueForPayment'] === NULL or $this->hasNatureProperty('amountDueForPayment') === FALSE) {
			return $this['amount'];
		}

		return $this['amountDueForPayment'];

	}

	/**
	 * Ce que la plateforme retient d'un relevé de versements, frais, remboursements et rétrofacturations : le
	 * brut moins le versé, que la lecture a confirmés ensemble (`ReaderLib::secure()`). NULL sans
	 * l'un des deux.
	 */
	public function getPayoutRetained(): ?float {

		$this->expects(['nature', 'amount', 'amountDueForPayment']);

		if($this->isPayoutStatement() === FALSE or $this['amount'] === NULL or $this['amountDueForPayment'] === NULL) {
			return NULL;
		}

		return round($this['amount'] - $this['amountDueForPayment'], 2);

	}

	/**
	 * Le montant auquel le panneau de rattachement compare les paiements : celui que le paiement règle
	 * (`getAmountDue()`), sauf un reste de 0 €, qu'aucun paiement ne règle plus. Le paiement à retrouver
	 * est alors celui de l'acompte, que la pièce reprend sur son TTC. Les propositions le cherchent aussi
	 * sur ce TTC (`SuggestionLib::isCandidate()`, décidé le 2026-12-13).
	 */
	public function getAmountCompared(): ?float {

		$amountDue = $this->getAmountDue();

		return ($amountDue !== NULL and (int)round($amountDue * 100) === 0) ? $this['amount'] : $amountDue;

	}

	/**
	 * La pièce oppose-t-elle à son total un montant lu que le paiement règle, net payé, versé ou reste à
	 * régler (`getAmountDue()`) ? Une proposition le montre sous le total. Un reste de 0 € n'en est pas un :
	 * le paiement à retrouver est celui du TTC (`getAmountCompared()`).
	 */
	public function hasAmountDue(): bool {

		$this->expects(['nature', 'amountDueForPayment']);

		return (
			$this['amountDueForPayment'] !== NULL and
			$this->hasNatureProperty('amountDueForPayment') and
			(int)round($this['amountDueForPayment'] * 100) !== 0
		);

	}

	/**
	 * Le montant, sans signe, que le justificatif oppose à l'opération qu'il justifie quand les deux
	 * diffèrent, sur la fiche et dans le panneau de rattachement : celui que le paiement règle
	 * (`getAmountCompared()`), donc le reste à régler quand la lecture l'a prouvé, puisque c'est lui que
	 * l'opération paie, et non le total (décidé le 2026-11-14). Le signe dit le sens du mouvement et non sa
	 * valeur. NULL quand les deux montants sont égaux, quand l'un manque, et pour une autre devise que
	 * l'euro, qui ne se compare pas.
	 */
	public function getAmountGap(?float $operationAmount): ?float {

		if($operationAmount === NULL) {
			return NULL;
		}

		$amount = $this->getAmountCompared();

		if(
			$amount === NULL or
			$this->getCurrency() !== 'EUR' or
			(int)round(abs($amount) * 100) === (int)round(abs($operationAmount) * 100)
		) {
			return NULL;
		}

		return round(abs($amount), 2);

	}

	/**
	 * Le montant que la ligne du justificatif montre dans le panneau de rattachement et dans la section des
	 * justificatifs de la page d'une opération bancaire, et que la recherche trouve aussi. Face à un paiement,
	 * opération bancaire ou ligne de caisse, celui qui lui est comparé (`getAmountCompared()`), le même que
	 * la note d'écart : le net payé d'un bulletin de paie, le versé d'un relevé de versements, le reste à
	 * régler d'une pièce qui déduit un acompte. Sans paiement, pour un groupe d'écritures saisi au TTC ou
	 * une immobilisation, le total.
	 */
	public function getAmountAttach(?float $operationAmount): ?float {

		return ($operationAmount === NULL) ? $this['amount'] : $this->getAmountCompared();

	}

	/** Une valeur que la lecture a lue sans l'écrire, et que personne n'a saisie depuis. */
	public function isDoubted(int $doubt): bool {

		$this->expects(['doubted', 'edited']);

		return (
			$this['doubted']->value($doubt) and
			$this['edited']->value(self::DOUBTED_EDITED[$doubt]) === FALSE
		);

	}

	/**
	 * La pièce dont la structure doit la TVA à la place du fournisseur : un achat qui porte la mention
	 * et ne facture aucune TVA. Une vente qui la porte est la facture que la structure émet, l'acheteur
	 * autoliquidant seul. Une pièce qui facture une TVA se reprend comme toute autre, et des taux dont le
	 * total ne fait pas le montant y refusent l'écriture (`WritingLib::VAT_MISMATCH`).
	 */
	public function isAutoLiquidated(): bool {

		$this->expects(['nature', 'direction', 'vatAutoLiquidation', 'vatByRate']);

		// La mention lue sous une autre nature reste en base comme sa TVA (`getPropertiesOutsideNature()`)
		return (
			$this->hasNatureProperty('vatByRate') and
			$this['vatAutoLiquidation'] and
			$this['direction'] === Proof::IN and
			array_filter($this['vatByRate'] ?? [], fn(array $rate) => round((float)$rate['amount'], 2) !== 0.0) === []
		);

	}

	/**
	 * Déposé par une clé d'API : un dépôt par clé est signé du compte d'API (`main/Lime.s.php`), qui ne
	 * dépose rien autrement.
	 */
	public function isDepositedByApi(): bool {

		$this->expects(['createdBy']);

		return (
			$this['createdBy']->notEmpty() and
			$this['createdBy']['id'] === \user\UserSetting::$apiUserId
		);

	}

	public function isReading(): bool {

		return ($this['reading'] === Proof::READING and $this->hasValues() === FALSE);

	}

	/**
	 * Des propositions à décider : elles disparaissent dès qu'une opération est rattachée, sauf pour les
	 * échéances lues qui restent à régler (`SuggestionLib::isCandidate()`), et ne se montrent qu'à qui peut
	 * rattacher.
	 */
	public function isProposed(): bool {

		return (
			$this->assertAttach() and
			($this['linked'] === 0 or $this->getInstallments() !== NULL) and
			$this['cSuggestion']->notEmpty()
		);

	}

	/**
	 * Le justificatif a un rattachement ou une proposition à montrer, que la section des rapprochements de
	 * sa fiche porte au-dessus du rapprochement manuel quand il est ouvert (décidé le 2026-10-31).
	 */
	public function hasLinksToShow(): bool {

		return ($this['linked'] > 0 or $this->isProposed());

	}

	/**
	 * Reste à rattacher, par la règle de `ProofLib::getTodoSql()` lue sur l'élément : `linked` compte aussi
	 * les immobilisations dont le justificatif est un document (`ProofLib::fillLinks()`), et un relevé bancaire
	 * parti dans les imports est traité. Les deux se changent ensemble.
	 */
	public function isTodo(): bool {

		$this->expects(['bankImport', 'nature']);

		// Un relevé parti dans les imports est traité ; corrigé depuis en une autre nature, il redevient à traiter
		return ($this['status'] === Proof::ACTIVE and $this['folder'] === NULL and $this['linked'] === 0 and ($this['bankImport']->empty() or $this->isBankStatement() === FALSE));

	}

	/**
	 * Reste à rattacher et le rattachement est une tâche : un autre document reste dans « Nouveaux », mais
	 * rien ne dit qu'il se paie (`isOther()`), donc rien ne l'annonce à rapprocher (décidé le 2026-10-31). Un
	 * relevé bancaire ne se rapproche de rien (`isBankStatement()`).
	 */
	public function isToReconciliate(): bool {

		return ($this->isTodo() and $this->isOther() === FALSE and $this->isBankStatement() === FALSE);

	}

	public function isUnreadable(): bool {

		return ($this['reading'] === Proof::UNREADABLE and $this->hasValues() === FALSE);

	}

	/** Déposé quand l'offre ne donnait pas la lecture, et pas encore rempli à la main (AP-5). */
	public function isReadLocked(): bool {

		return ($this['reading'] === Proof::LOCKED and $this->hasValues() === FALSE);

	}

	public function getMimeType(): string {

		$this->expects(['type', 'files']);

		if($this['files'] > 1) {
			return 'application/pdf';
		}

		return match($this['type']) {
			Proof::PDF => 'application/pdf',
			Proof::JPEG => 'image/jpeg',
			Proof::PNG => 'image/png',
		};

	}

	public function getDownloadName(): string {

		$this->expects(['fileName']);

		$extensions = match($this->getMimeType()) {
			'application/pdf' => ['pdf'],
			'image/jpeg' => ['jpg', 'jpeg'],
			'image/png' => ['png'],
		};

		if(in_array(strtolower(pathinfo($this['fileName'], PATHINFO_EXTENSION)), $extensions)) {
			return $this['fileName'];
		}

		return $this->getBaseName().'.'.$extensions[0];

	}

	public function getBaseName(): string {

		$this->expects(['fileName']);

		return preg_replace('/\.(pdf|jpe?g|png|heic|heif)$/i', '', $this['fileName']);

	}

	/**
	 * La pièce que porte la ligne d'écriture du justificatif : son numéro lu, ou le nom de son fichier.
	 * Le nom donné par la structure n'y entre pas : la pièce reconnaît l'écriture déjà passée, et un
	 * renommage fait après coup ferait reproposer la charge à payer (R-40a).
	 */
	public function getDocument(): string {

		$this->expects(['number', 'fileName']);

		return $this->getNumberDocument() ?? str_replace(', ', ' ', $this['fileName']);

	}

	/**
	 * La pièce que porte le numéro seul, NULL sans numéro : « Créer les écritures » laisse alors la pièce
	 * vide, que le numéro comble quand il arrive (`WritingLib::updateMissingDocument()`). La virgule
	 * suivie d'une espace sépare les pièces d'une ligne du groupe (`ClosingAccrualUi::getEntryDocument()`,
	 * la contrepartie de banque) : un numéro qui la porte se relirait en deux pièces, et ne serait plus
	 * reconnu pour celle du justificatif (`ProofLib::fillDocumented()`).
	 */
	public function getNumberDocument(): ?string {

		$this->expects(['number']);

		return ($this['number'] === NULL) ? NULL : str_replace(', ', ' ', $this['number']);

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	// Déposer est ouvert à toute l'équipe (DM-1), qui ne voit pas forcément la comptabilité.
	public function canCreate(): bool {
		return \structure\Structure::getConnected()->canDepositProof();
	}

	// Ce que « Mes justificatifs » sert à qui l'a déposé, et à lui seul, qu'il voie ou non la
	// comptabilité : la liste comptable sert les autres (DM-2). Son rôle peut avoir perdu le dépôt
	// depuis, ce qu'il a déposé reste à lui.
	public function canReadDeposit(): bool {

		$this->expects(['createdBy']);

		return (
			\structure\Structure::getConnected()->canReadDepositProof() and
			$this['createdBy']->is(\user\ConnectionLib::getOnline())
		);

	}

	// Compléter son dépôt ou en relancer la lecture demande encore le droit de déposer. Le retirer, non :
	// rien de ce que la comptabilité n'a pas encore traité ne reste contre son gré (`canDelete()`).
	public function canWriteDeposit(): bool {
		return (
			$this->canReadDeposit() and
			\structure\Structure::getConnected()->canDepositProof()
		);
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function canDelete(): bool {
		return (
			$this->canWrite() or
			$this->canReadDeposit()
		);
	}

	// L'offre de la structure ouvre la fonctionnalité, jamais l'utilisatrice (R-33).
	public function acceptCreate(): bool {

		$eStructure = \structure\Structure::getConnected();

		return (
			$eStructure->hasAccounting() and
			$eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT)
		);

	}

	public function acceptWrite(): bool {

		$this->expects(['status']);

		return (
			$this->acceptCreate() and
			$this['status'] !== Proof::DELETED
		);

	}

	public function acceptAttach(): bool {

		return (
			$this->acceptWrite() and
			$this['status'] === Proof::ACTIVE
		);

	}

	// Un justificatif rattaché ne se supprime pas : il faut d'abord le détacher (R-24, CL-31). Celui de
	// la corbeille se restaure ou se supprime définitivement (`acceptPurge()`). Celui qu'une demande de
	// remboursement cite ne se supprime pas non plus, tant qu'elle le cite (R-86). Celui dont une écriture
	// porte la pièce se conserve, détaché compris : le détruire laisserait l'écriture sans sa pièce
	// (`ProofLib::fillDocumented()`, qui dit de quels exercices).
	public function acceptDelete(): bool {

		$this->expects(['documented', 'attached', 'declared', 'status']);

		return (
			$this->acceptWrite() and
			$this['documented'] === FALSE and
			$this['attached'] === FALSE and
			$this['declared'] === FALSE and
			$this['status'] === Proof::ACTIVE
		);

	}

	// Un dépôt mis à la corbeille sort de « Mes justificatifs » (DM-10).
	public function acceptReadDeposit(): bool {

		$this->expects(['status']);

		return ($this['status'] !== Proof::DELETED);

	}

	// Le déposant touche à son dépôt tant que la comptabilité n'en a rien fait : ni rapproché, ni joint
	// à une immobilisation, ce que sa liste montre aussi comme rapproché (`isAttached`), ni rangé
	// (DM-4). `ProofLib::lockForDelete()` et `FileLib` relisent cet état sous verrou.
	public function acceptDeposit(): bool {

		$this->expects(['status', 'folder', 'customFolder', 'isAttached']);

		return (
			$this['status'] === Proof::ACTIVE and
			$this['isAttached'] === FALSE and
			$this['folder'] === NULL and
			$this['customFolder']->empty()
		);

	}

	public function acceptDeleteDeposit(): bool {

		return (
			$this->acceptDelete() and
			$this->acceptDeposit()
		);

	}

	public function assertDeleteDeposit(): bool {
		return ($this->canReadDeposit() and $this->acceptDeleteDeposit());
	}

	/**
	 * Ce qui interdit la suppression à qui pourrait la faire, dans l'ordre où ProofLib::delete() le refuse : `documented`,
	 * `attached`, `declared`, ou NULL quand rien ne l'interdit ou que la question ne se pose pas (droit, corbeille).
	 * `documented` passe en premier : détacher ne rouvrirait pas la suppression.
	 *
	 * `declared` se lit sur les demandes que le menu nomme, et non sur la colonne du même nom : les deux viennent de deux
	 * requêtes, et une demande retirée entre elles laisserait le menu sans demande à nommer. La suppression, elle, relit
	 * la colonne sous verrou.
	 */
	public function getDeleteRefusal(): ?string {

		$this->expects(['documented', 'attached', 'cDeclarationProof', 'status']);

		if(
			$this->canDelete() === FALSE or
			$this->acceptWrite() === FALSE or
			$this['status'] !== Proof::ACTIVE
		) {
			return NULL;
		}

		if($this['documented']) {
			return 'documented';
		}

		if($this['attached']) {
			return 'attached';
		}

		if($this['cDeclarationProof']->notEmpty()) {
			return 'declared';
		}

		return NULL;

	}

	public function acceptDistinct(): bool {
		return $this->acceptAttach();
	}

	// Le rangement ne dépend pas du rattachement (DO-2) : il reste ouvert sur un justificatif rattaché à
	// un exercice clos, qui ne change rien à ses écritures.
	public function acceptFolder(): bool {
		return $this->acceptAttach();
	}

	// Seul l'associé qui a déposé le justificatif dit l'avoir payé de son argent (Q2 B), et la réponse ne
	// change plus une fois le justificatif rattaché : l'écriture qu'on en a tirée la porte.
	public function acceptPayer(): bool {

		$this->expects(['status', 'attached', 'eThirdPartyAssociate']);

		return (
			$this['status'] === Proof::ACTIVE and
			$this['attached'] === FALSE and
			$this['eThirdPartyAssociate']->notEmpty()
		);

	}

	// Qui dépose : l'auteur du justificatif, ou la personne connectée qui le crée
	public function getDepositor(): \user\User {

		if($this->exists()) {
			return $this['createdBy'];
		}

		return \user\ConnectionLib::getOnline();

	}

	// Le contrat se lit sur ses fichiers : un justificatif dont la conservation a pris fin n'a plus rien à lire
	public function acceptCreateLoan(): bool {

		$this->expects(['folder', 'erasedAt']);

		return (
			$this->acceptAttach() and
			$this['folder'] === Proof::LOAN and
			$this['erasedAt'] === NULL
		);

	}

	/**
	 * La lecture a reconnu une vente de la structure, que l'import de ventes peut reprendre depuis les fichiers du
	 * justificatif : une facture, un ticket ou un autre document, jamais un avis de versement. L'import refuse une
	 * facture en photos (`\external\Document::PHOTO_INVOICE`), et un document de plus de fichiers qu'il n'en prend
	 * (`ExternalSetting::FILES_MAX`), qui ne se proposent donc pas.
	 */
	public function acceptCreateSale(): bool {

		$this->expects(['reading', 'direction', 'nature', 'type', 'files', 'erasedAt']);

		return (
			$this->acceptAttach() and
			$this['reading'] === Proof::READ and
			$this['direction'] === Proof::OUT and
			in_array($this['nature'], [Proof::INVOICE, Proof::RECEIPT, Proof::OTHER], TRUE) and
			($this['nature'] !== Proof::INVOICE or $this['type'] === Proof::PDF) and
			$this['files'] <= \external\ExternalSetting::FILES_MAX and
			$this['erasedAt'] === NULL
		);

	}

	public function acceptCorrect(): bool {

		$this->expects(['attached']);

		return (
			$this->acceptAttach() and
			($this['attached'] === FALSE or $this->hasClosedLink() === FALSE)
		);

	}

	public function acceptCorrectProperty(string $property): bool {

		$this->expects(['attached', 'direction', 'nature', 'thirdParty', 'date', 'number', 'dueDate', 'amount', 'vatByRate']);

		if($this->acceptCorrect() === FALSE) {
			return FALSE;
		}

		if($this->hasNatureProperty($property) === FALSE) {
			return FALSE;
		}

		if($property === 'direction' and self::getNatureDirection($this['nature']) !== NULL) {
			return FALSE;
		}

		// Le versé d'un relevé de versements et le net payé d'un bulletin de paie se saisissent, ils font le
		// rapprochement (`hasPaidAmountNature()`)
		if($property === 'amountDueForPayment') {

			if(self::hasPaidAmountNature($this['nature']) === FALSE) {
				return FALSE;
			}

			$this->expects(['amountDueForPayment']);

		}

		if($this['attached'] === FALSE) {
			return TRUE;
		}

		return match($property) {
			'direction' => FALSE,
			// Le mode ne sert qu'à proposer une opération, et le justificatif rattaché a déjà la sienne
			'paymentMethod' => FALSE,
			'thirdParty' => $this['thirdParty']->empty(),
			// Corriger la nature retourne le signe d'un montant figé sans en changer la valeur absolue,
			// donc ce que la pièce rattachée couvre
			'nature' => TRUE,
			'date', 'number', 'dueDate', 'amount', 'amountDueForPayment', 'vatByRate' => ($this[$property] === NULL),
			// Un SIREN à clé fausse vaut non lu, comme pour reconnaître le tiers
			'siren' => ($this->getSiren() === NULL),
		};

	}

	/**
	 * « Choisir le tiers » se propose quand la lecture a de quoi préremplir la création qui finit sa liste
	 * (`ProofLib::fillThirdParty()`) : un SIREN sûr, dont l'annuaire donne le nom, ou un nom lu, confirmé
	 * ou non (décidé le 2026-11-13).
	 */
	public function acceptCreateThirdParty(): bool {

		$this->expects(['thirdParty', 'thirdPartyName', 'thirdPartyNameDoubtful']);

		return (
			$this['thirdParty']->empty() and
			(
				$this['thirdPartyName'] !== NULL or
				$this['thirdPartyNameDoubtful'] !== NULL or
				$this->getSiren() !== NULL
			)
		);

	}

	public function acceptComplete(): bool {

		$this->expects(['nature', 'thirdParty', 'thirdPartyName', 'date', 'amount', 'vatByRate', 'isVatRequired']);

		// Un mouvement d'espèces n'a ni tiers ni TVA à compléter, un avis de versement pas de TVA, un relevé bancaire
		// pas de montant (`getPropertiesOutsideNature()`)
		return (
			$this->acceptCorrect() and
			(
				($this->hasNatureProperty('thirdParty') and $this->getThirdPartyName() === NULL) or
				$this['date'] === NULL or
				($this->hasNatureProperty('amount') and $this['amount'] === NULL) or
				($this->hasNatureProperty('vatByRate') and $this['isVatRequired'] and $this['vatByRate'] === NULL)
			)
		);

	}

	/**
	 * « Corriger » sur un justificatif qui a ses valeurs, là où `acceptComplete()` le propose quand il en
	 * manque (G4-5) : libre, tout se change ; rattaché, il ne reste que la référence quand elle manque, les
	 * autres valeurs que `acceptComplete()` demande étant remplies. L'échéance et une TVA facultative
	 * n'appellent pas le geste, comme elles ne l'appellent pas dans `acceptComplete()`.
	 */
	public function acceptModify(): bool {

		$this->expects(['attached', 'number']);

		return (
			$this->acceptCorrect() and
			$this->acceptComplete() === FALSE and
			($this['attached'] === FALSE or $this['number'] === NULL)
		);

	}

	public function acceptEdit(): bool {
		return ($this->acceptComplete() or $this->acceptModify());
	}

	// Le nom donné n'entre dans aucune écriture (R-40a) : un justificatif rattaché, même à un exercice
	// clos, se renomme comme les autres
	public function acceptRename(): bool {
		return $this->acceptWrite();
	}

	public function acceptFiles(): bool {

		return (
			$this->hasClosedLink() === FALSE and
			$this->acceptWrite() and
			$this->isErased() === FALSE
		);

	}

	public function hasClosedLink(): bool {

		$this->expects(['cProofCashflow', 'cProofCash', 'cProofOperation']);

		foreach(['cProofCashflow', 'cProofCash', 'cProofOperation'] as $property) {

			if($this[$property]->find(fn($eLink) => $eLink['eFinancialYear']->notEmpty() and $eLink['eFinancialYear']->isClosed())->notEmpty()) {
				return TRUE;
			}

		}

		return FALSE;

	}

	public function acceptReading(): bool {

		return (
			$this->acceptWrite() and
			$this->isErased() === FALSE
		);

	}

	/**
	 * Une page ajoutée ou retirée ne renvoie à la lecture qu'un justificatif que le dépôt y a envoyé : celui
	 * qu'il n'y a pas envoyé (rattachement, dossier fixe) n'a pas d'état de lecture, et un justificatif fermé
	 * à la lecture le reste (AP-4). Rangé depuis dans un dossier fixe, il n'est plus lu (DO-5).
	 */
	public function acceptReadAfterPage(): bool {

		$this->expects(['folder', 'reading']);

		return (
			$this['folder'] === NULL and
			in_array($this['reading'], [Proof::READING, Proof::READ, Proof::UNREADABLE], TRUE)
		);

	}

	/**
	 * Ce qui interdit à l'administration de relancer la lecture (`ReadLib::pushAgain()`), ou NULL. Une
	 * relecture réécrit ce que personne n'a corrigé à la main et qu'elle rend : sur un justificatif dont dépendent un
	 * rapprochement, une immobilisation, une demande de remboursement de TVA ou la pièce d'une écriture,
	 * elle changerait ce qu'ils couvrent sans que la structure l'ait demandé.
	 */
	public function getReadAgainRefusal(): ?string {

		$this->expects(['status', 'erasedAt', 'isAttached', 'declared', 'documented']);

		if($this['status'] === Proof::DELETED or $this->isErased()) {
			return 'status';
		}

		if($this['isAttached']) {
			return 'attached';
		}

		if($this['declared']) {
			return 'declared';
		}

		if($this['documented']) {
			return 'documented';
		}

		return NULL;

	}

	public function assertAttach(): bool {
		return ($this->canWrite() and $this->acceptAttach());
	}

	/** Sa seule proposition se rattache d'un geste (`SuggestionLib::fillAttachable()`). */
	public function assertAttachSuggestion(): bool {
		return ($this['attachable'] and $this->assertAttach());
	}

	public function assertDistinct(): bool {
		return ($this->canWrite() and $this->acceptDistinct());
	}

	public function assertComplete(): bool {
		return ($this->canWrite() and $this->acceptComplete());
	}

	public function assertModify(): bool {
		return ($this->canWrite() and $this->acceptModify());
	}

	public function assertCorrect(): bool {
		return ($this->canWrite() and $this->acceptCorrect());
	}

	public function assertCorrectProperty(string $property): bool {
		return ($this->canWrite() and $this->acceptCorrectProperty($property));
	}

	public function assertFolder(): bool {
		return ($this->canWrite() and $this->acceptFolder());
	}

	public function assertPayer(): bool {
		return ($this->canWrite() and $this->acceptPayer());
	}

	public function assertRestore(): bool {
		return ($this->canWrite() and $this->acceptRestore());
	}

	public function assertRename(): bool {
		return ($this->canWrite() and $this->acceptRename());
	}

	public function assertPurge(): bool {
		return ($this->canWrite() and $this->acceptPurge());
	}

	public function acceptRestore(): bool {

		$this->expects(['status']);

		return (
			$this->acceptCreate() and
			$this['status'] === Proof::DELETED
		);

	}

	// La corbeille n'existe qu'avec la conservation des fichiers (CL-56) : ce qui s'y trouve se purge à la demande (R-46),
	// sauf le justificatif dont une écriture porte la pièce, mis à la corbeille avant qu'elle la porte
	// (`ProofLib::fillDocumented()`, qui dit de quels exercices)
	public function acceptPurge(): bool {

		$this->expects(['documented', 'status']);

		return (
			$this->acceptCreate() and
			$this['documented'] === FALSE and
			$this['status'] === Proof::DELETED
		);

	}

	/**
	 * Ce qui interdit la suppression définitive à qui pourrait la faire : `documented`, ou NULL quand rien ne
	 * l'interdit ou que la question ne se pose pas (droit, hors de la corbeille). Une méthode à part de
	 * getDeleteRefusal(), qui ne répond qu'hors de la corbeille.
	 */
	public function getPurgeRefusal(): ?string {

		$this->expects(['documented', 'status']);

		if(
			$this->canWrite() === FALSE or
			$this->acceptCreate() === FALSE or
			$this['status'] !== Proof::DELETED
		) {
			return NULL;
		}

		return $this['documented'] ? 'documented' : NULL;

	}

	public function isErased(): bool {

		$this->expects(['erasedAt']);

		return ($this['erasedAt'] !== NULL);

	}

	/** Un avoir est négatif, une facture, un ticket, un mouvement de fonds à la banque, un avis de versement, un appel de cotisations, un échéancier, un paiement d'impôt, une relance, un relevé de versements, un bulletin de paie, un relevé bancaire ou un autre document positifs (R-08c). */
	public static function getNatureSign(string $nature): int {

		return match($nature) {
			Proof::CREDIT_NOTE => -1,
			Proof::INVOICE, Proof::RECEIPT, Proof::OTHER, Proof::CASH_WITHDRAWAL, Proof::CASH_DEPOSIT, Proof::PAYMENT_NOTICE, Proof::SOCIAL_CONTRIBUTION, Proof::PAYMENT_SCHEDULE, Proof::TAX_PAYMENT, Proof::CHEQUE_DEPOSIT, Proof::REMINDER, Proof::PAYOUT_STATEMENT, Proof::PAYSLIP, Proof::BANK_STATEMENT => 1,
		};

	}

	/** La TVA par taux au signe `$sign`, base comprise, sans toucher aux valeurs absolues. */
	public static function getVatByRateSigned(array $vatByRate, int $sign): array {

		foreach($vatByRate as $key => $rate) {
			$vatByRate[$key]['base'] = ($rate['base'] === NULL) ? NULL : round(abs($rate['base']) * $sign, 2);
			$vatByRate[$key]['amount'] = round(abs($rate['amount']) * $sign, 2);
		}

		return $vatByRate;

	}

	public static function properties(\PropertyList $l): void {

		// Un nom de fichier plus long que la colonne se coupe plutôt que de refuser le dépôt : c'est
		// le fichier qui compte, son nom n'est qu'un repère (CL-47).
		$l->property('fileName')
			->addAfterCast('cut', function(?string &$value): bool {

				if($value !== NULL) {
					$value = mb_substr(trim($value), 0, \Filter::MAX_TEXT8_SIZE);
				}

				return TRUE;

			});

		// « Ranger dans un dossier » mêle les dossiers fixes et les dossiers libres dans un même choix : il
		// poste une valeur de l'enum ou l'id d'un dossier libre. L'étape pose toujours les deux colonnes,
		// l'une vide, pour qu'un justificatif ne soit jamais rangé dans deux dossiers (DL-2), quel que soit
		// le geste qui le range, dépôt ou rangement.
		$l->property('folder')
			->addBeforeCast('customFolderUnknown', function(mixed &$value, \PropertyList $l): bool {

				$l->addBuilt('customFolder');

				// L'API ne publie que les dossiers fixes : un id de dossier libre y reste une valeur hors de
				// l'enum, que le schéma refuse ensuite
				if(
					$value === NULL or $value === '' or
					in_array($value, ProofLib::FOLDERS, TRUE) or
					$l->origin === 'api'
				) {
					$this['customFolder'] = new Folder();
					return TRUE;
				}

				$this['customFolder'] = FolderLib::getById((int)$value);
				$value = NULL;

				return $this['customFolder']->notEmpty();

			});

		// Seule la fiche écrit la réponse, que le dépôt demandait jusqu'au 2026-12-12 : elle passe de l'une à
		// l'autre valeur, jamais à l'absence de réponse qu'aucun geste ne rendrait, et ne vaut que pour
		// l'associé qui a déposé (`acceptPayer()`)
		$l->property('payer')
			->required()
			->addAfterCheck('depositor', fn(): bool => \thirdParty\ThirdPartyLib::getAssociateByUser($this->getDepositor())->notEmpty());

		// Un achat autoliquidé ne facture aucune TVA : les taux que le champ rapide masque sans les retirer du
		// formulaire sont remplacés par une TVA nulle, que `isAutoLiquidated()` demande. Une vente garde les
		// siens, l'acheteur autoliquidant seul.
		$l->property('vatByRate')
			->addBeforeCast('autoLiquidation', function(mixed &$value, \PropertyList $l): bool {

				if(
					$l->isBuilt('vatAutoLiquidation') and
					$this['vatAutoLiquidation'] and
					$this['direction'] === Proof::IN
				) {
					$value = [['rate' => 0, 'amount' => 0]];
				}

				return TRUE;

			})
			->replaceCast(function(mixed &$value): bool {

				if($value === NULL) {
					return TRUE;
				}

				if(is_array($value) === FALSE) {
					return FALSE;
				}

				$rates = [];

				foreach($value as $rate) {

					if(is_array($rate) === FALSE) {
						return FALSE;
					}

					if(($rate['amount'] ?? '') === '') {
						continue;
					}

					if(
						is_numeric($rate['rate'] ?? NULL) === FALSE or
						is_numeric($rate['amount']) === FALSE
					) {
						return FALSE;
					}

					$rates[] = [
						'rate' => round((float)$rate['rate'], 2),
						'base' => NULL,
						'amount' => round((float)$rate['amount'], 2),
					];

				}

				$value = ($rates === []) ? NULL : $rates;

				return TRUE;

			})
			->addAfterCheck('rates', function(?array &$vatByRate): bool {

				if($vatByRate === NULL) {
					return TRUE;
				}

				if($this['vatByRate'] !== NULL) {

					foreach($vatByRate as $key => $rate) {

						foreach($this['vatByRate'] as $rateRead) {
							if((float)$rateRead['rate'] === $rate['rate']) {
								$vatByRate[$key]['base'] = $rateRead['base'];
							}
						}

					}

				}

				return (ProofLib::normalizeVatByRate($vatByRate) !== NULL);

			})
			->addAfterCheck('duplicateRate', function(?array $vatByRate): bool {

				if($vatByRate === NULL) {
					return TRUE;
				}

				$rates = array_column($vatByRate, 'rate');

				return (count($rates) === count(array_unique($rates)));

			})
			->addAfterCheck('vatOverAmount', function(?array $vatByRate): bool {

				if($vatByRate === NULL or $this['amount'] === NULL) {
					return TRUE;
				}

				return (abs(array_sum(array_column($vatByRate, 'amount'))) <= abs($this['amount']));

			});

		$l->property('currency')
			->addAfterCheck('code', fn(?string $currency): bool => ($currency === NULL or ProofLib::normalizeCurrency($currency) === $currency));

		foreach(['direction', 'thirdParty', 'siren', 'date', 'number', 'dueDate', 'amount', 'amountDueForPayment', 'vatByRate', 'paymentMethod'] as $property) {
			$l->property($property)->addAfterCheck('filled', fn(): bool => $this->acceptCorrectProperty($property));
		}

		// Un SIREN saisi à la main se vérifie comme un SIREN lu (`ReadLib::secureNumbers()`) : un numéro qui ne passe
		// pas sa clé ne s'enregistre pas
		$l->property('siren')
			// Les espaces du numéro tel qu'il s'imprime, retirés comme sur la fiche d'un tiers
			->addAfterCast('spaces', function(?string &$siren): bool {

				$siren = \thirdParty\ThirdParty::normalizeSiret($siren);

				return TRUE;

			})
			->addAfterCheck('key', fn(?string $siren): bool => ($siren === NULL or \taxReturn\TaxReturnLib::checkSirenKey($siren)));

		// Un avoir est négatif, une facture ou un ticket positifs (R-08c). `nature` se construit avant
		// `amount` et `vatByRate`, `build()` suivant l'ordre de la liste, donc leurs étapes lisent la nature
		// arrêtée par ce build. Corriger la nature remet au même signe un montant et une TVA qu'on ne
		// poste pas, ou qu'on reposte tels qu'en base, la fiche repostant ses valeurs préremplies, figés
		// compris sur un justificatif rattaché ; un montant ou une TVA changés au signe contraire sont
		// refusés. Un signe remis à la nature n'est pas une correction : la valeur absolue reste celle que
		// la lecture a rendue, et une relecture la remplace.
		$l->property('nature')
			->addAfterCheck('sign', function(?string $nature, \PropertyList $l): bool {

				if($nature === NULL) {
					return TRUE;
				}

				$sign = self::getNatureSign($nature);

				// Le reste à régler d'une pièce, le versé d'un relevé de versements et le net payé d'un bulletin de
				// paie ne se valent pas : la valeur lue pour l'un ne passe pas à l'autre, elle se vide, sauf une
				// somme payée postée avec la nature
				if(
					$l->hasProperty('amountDueForPayment') === FALSE and
					$this['amountDueForPayment'] !== NULL and
					$nature !== $this['nature'] and
					(self::hasPaidAmountNature($nature) or self::hasPaidAmountNature($this['nature']))
				) {
					$this['amountDueForPayment'] = NULL;

					if($l->isBuilt('amountDueForPayment') === FALSE) {
						$l->addBuilt('amountDueForPayment');
					}

				}

				if($l->hasProperty('amount') === FALSE and $this['amount'] !== NULL and $this['amount'] * $sign < 0) {
					$this['amount'] = -$this['amount'];
					$l->addBuilt('amount');
				}

				if($l->hasProperty('vatByRate') === FALSE and $this['vatByRate'] !== NULL) {

					$vatByRate = self::getVatByRateSigned($this['vatByRate'], $sign);

					if($vatByRate != $this['vatByRate']) {
						$this['vatByRate'] = $vatByRate;
						$l->addBuilt('vatByRate');
					}

				}

				return TRUE;

			});

		$l->property('amount')
			->addAfterCheck('sign', function(?float &$amount): bool {

				if($amount === NULL or $this['nature'] === NULL) {
					return TRUE;
				}

				$sign = self::getNatureSign($this['nature']);

				if($amount === $this['amount']) {
					$amount = round(abs($amount) * $sign, 2);
					return TRUE;
				}

				return ($amount * $sign >= 0);

			});

		// Saisi à la main, le versé d'un relevé de versements est ce que la plateforme a viré, le net payé d'un
		// bulletin de paie ce que le salarié a reçu : une somme positive, qui ne dépasse pas le brut des
		// paiements reversés ou du salaire. `amount` et `nature` se construisent avant
		$l->property('amountDueForPayment')
			->addAfterCheck('payout', function(?float $amountDueForPayment): bool {
				return ($this['nature'] === Proof::PAYSLIP or self::isPaidWithin($this, $amountDueForPayment));
			})
			->addAfterCheck('payslip', function(?float $amountDueForPayment): bool {
				return ($this['nature'] !== Proof::PAYSLIP or self::isPaidWithin($this, $amountDueForPayment));
			});

		$l->property('vatByRate')
			->addAfterCheck('sign', function(?array &$vatByRate): bool {

				if($vatByRate === NULL or $this['nature'] === NULL) {
					return TRUE;
				}

				$sign = self::getNatureSign($this['nature']);

				if($vatByRate == $this['vatByRate']) {
					$vatByRate = self::getVatByRateSigned($vatByRate, $sign);
					return TRUE;
				}

				foreach($vatByRate as $rate) {
					if($rate['amount'] * $sign < 0) {
						return FALSE;
					}
				}

				return TRUE;

			});

		$l->property('thirdParty')
			->addAfterCheck('unknown', function(?\thirdParty\ThirdParty &$eThirdParty): bool {

				if($eThirdParty->empty()) {
					return TRUE;
				}

				$eThirdParty = \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);
				return $eThirdParty->notEmpty();

			})
			->addAfterCheck('edited', function(\thirdParty\ThirdParty $eThirdParty, \PropertyList $l): bool {

				if($eThirdParty->is($this['thirdParty']) === FALSE) {

					$this['edited']->value(Proof::THIRD_PARTY, TRUE);

					if($l->isBuilt('edited') === FALSE) {
						$l->addBuilt('edited');
					}

				}

				return TRUE;

			});

		foreach(['direction', 'nature', 'siren', 'date', 'number', 'amount', 'amountDueForPayment', 'currency', 'vatAutoLiquidation', 'vatByRate', 'paymentMethod'] as $property) {

			$l->property($property)
				->addAfterCheck('edited', function(mixed $value, \PropertyList $l) use($property): bool {

					$previous = match($property) {
						'currency' => $this->getCurrency(),
						// Comparé à celui que le formulaire affiche : un SIREN à clé fausse ne s'y montre pas
						'siren' => $this->getSiren(),
						// Comparés au signe de la nature, qui les a peut-être retournés dans ce build
						'amount' => ($this['amount'] === NULL or $this['nature'] === NULL) ? $this['amount'] : round(abs($this['amount']) * self::getNatureSign($this['nature']), 2),
						'vatByRate' => ($this['vatByRate'] === NULL or $this['nature'] === NULL) ? $this['vatByRate'] : self::getVatByRateSigned($this['vatByRate'], self::getNatureSign($this['nature'])),
						default => $this[$property],
					};
					$changed = is_array($value) ? ($value != $previous) : ($value !== $previous);

					if($changed) {

						$this['edited']->value(ReadLib::EDITED[$property], TRUE);

						if($property === 'amount') {

							$this['edited']->value(Proof::CURRENCY, TRUE);

							// Le reste à régler ne se prouve plus contre un TTC saisi à la main
							// (`ReaderLib::secure()`) : il se vide, et seul le versé d'un relevé de
							// versements, posté avec le montant, se construit ensuite
							$this['amountDueForPayment'] = NULL;

							if($l->isBuilt('amountDueForPayment') === FALSE) {
								$l->addBuilt('amountDueForPayment');
							}

						}

						if($l->isBuilt('edited') === FALSE) {
							$l->addBuilt('edited');
						}

					}

					return TRUE;

				});

		}

	}

}
?>
