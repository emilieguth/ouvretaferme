<?php
namespace journal;

class Operation extends OperationElement {

	const PROPERTIES_BATCH = ['journalCode', 'document', 'documentDate', 'thirdParty', 'description'];

	/** Celles dont l'effacement est un geste valide, et non une saisie oubliée. */
	const PROPERTIES_BATCH_EMPTIABLE = ['document', 'documentDate', 'thirdParty'];

	const VAT_KEPT_RATE = 'rate';
	const VAT_KEPT_ALL = 'all';

	public static function getSelection(): array {

		return parent::getSelection() + [
			'operation' => ['id', 'accountLabel', 'operation', 'cOperationAsset' => OperationAssetLib::delegateByOperation()],
			'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'),
			'vatAccount?' => fn($e) => \account\Account::delegate($e, 'vatAccountNumber'),
			'journalCode' => fn($e) => $e->notEmpty() ? \journal\JournalCodeLib::ask($e['journalCode'], \structure\Structure::getConnected()) : new JournalCode(),
			'thirdParty' => \thirdParty\ThirdParty::getSelection(),
			'paymentMethod' => \payment\Method::getSelection(),
			'financialYear' => \financialYear\FinancialYearElement::getSelection(),
			'cOperationCashflow' => OperationCashflowLib::delegateByOperation(),
			'cOperationAsset' => OperationAssetLib::delegateByOperation(),
			'createdBy' => ['id', 'firstName', 'lastName'],
			// La période que nomme la raison d'une écriture rattachée (OperationUi::getVatDeclarationReason())
			'vatDeclaration' => ['from', 'to'],
			// new OperationModel() et non Operation::model() : le singleton est celui de la requête
			// appelante, le réutiliser ici l'effacerait.
			'cOperationHash' => new OperationModel()
				->select([
					'id', 'hash', 'accountLabel', 'type', 'amount', 'number', 'financialYear' => \financialYear\FinancialYearElement::getSelection(),
					'cOperationAsset' => \journal\OperationAssetLib::delegateByOperation(),
					// Pour isSharedBetweenCashflows() : le livre-journal la demande sur chaque ligne, et une
					// requête par ligne n'y serait pas tenable. La collection déléguée en fait une pour le lot,
					// et ne lit que l'opération bancaire, seule chose que la méthode compte.
					'cOperationCashflow' => new OperationCashflowModel()
						->select(['cashflow'])
						->delegateCollection('operation')
				])
				->delegateCollection('hash', propertyParent: 'hash'),
			'cash' => \cash\Cash::model()
				->select(\cash\Cash::getSelection())
				->delegateElement('accountingHash', propertyParent: 'hash'),
			'reconciliation' => \bank\Reconciliation::model()
				->select(\bank\Reconciliation::getSelection())
				->delegateElement('accountingHash', propertyParent: 'hash')
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/**
	 * Une écriture d'immobilisation ne fait naître une fiche qu'au débit, où elle porte l'acquisition. Au crédit,
	 * c'est un avoir ou une sortie : la fiche du bien existe déjà, et l'avoir s'y rattache (ADD, qui baisse sa
	 * valeur, AssetLib::attach()), sans quoi une fiche naîtrait d'un montant positif pris en valeur absolue.
	 * La subvention d'investissement (13x) se reçoit au crédit, et c'est là que sa fiche naît.
	 */
	public function acceptCreateAsset(): bool {

		return (
			\asset\AssetLib::isGrant($this['accountLabel']) or
			(\asset\AssetLib::isAsset($this['accountLabel']) and $this['type'] === Operation::DEBIT)
		) and
		$this->acceptAttachAsset();

	}

	/** Les deux questions d'un coup, pour l'écran : la lecture seule voit l'écriture sans pouvoir en créer la fiche. */
	public function assertCreateAsset(): bool {
		return ($this->acceptCreateAsset() and $this->canWrite());
	}

	/** Les deux questions d'un coup, pour l'écran : la lecture seule voit l'écriture sans pouvoir la rattacher. */
	public function assertAttachAsset(): bool {
		return ($this->acceptAttachAsset() and $this->canWrite());
	}

	public function acceptAttachAsset(): bool {

		return (
			$this->acceptAssetLink($this['financialYear']) and
			(
				\asset\AssetLib::isAsset($this['accountLabel']) or
				\asset\AssetLib::isGrant($this['accountLabel']) or
				// Le produit de cession : c'est par lui qu'une vente déjà saisie, ou importée d'un FEC,
				// retrouve la fiche qu'elle solde. Le champ du formulaire ne couvre que la saisie du jour.
				\asset\AssetLib::isDisposalProduct($this['accountLabel']) or
				\account\AccountLabelLib::isFromClasses($this['accountLabel'], [\account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS, \account\AccountSetting::EXTERNAL_CHARGE_BUY_ACCOUNT_CLASS, \account\AccountSetting::OTHER_EXTERNAL_CHARGE_BUY_ACCOUNT_CLASS])
			) and
			(
				isset($this['cOperationAsset']) === FALSE or // Cas de la création d'une écriture
				$this['cOperationAsset']->empty() or
				$this['cOperationAsset']->sum(fn($e) => $e['amount']) < $this['amount']
			)
		);

	}

	/**
	 * Ce compte appelle-t-il la désignation d'une immobilisation au moment de la saisie ?
	 *
	 * Trois familles, celles où l'écriture porte toujours sur une fiche : l'immobilisation elle-même,
	 * la subvention d'investissement, et le produit de cession. Les comptes de charge en sont exclus
	 * à dessein — une immobilisation passée en charge est un cas rare que le bouton de rattrapage
	 * traite déjà, et demander la fiche sur chaque achat noierait le formulaire.
	 *
	 * La créance de cession s'y ajoute là où son règlement se saisit, à l'affectation d'une opération
	 * bancaire : la page y prépare les cessions dont la TVA reste à basculer ($cAssetSettleable), et le
	 * champ ne vaut que s'il a une cession à proposer.
	 */
	public function acceptAssetSelection(\financialYear\FinancialYear $eFinancialYear, \Collection $cAssetSettleable = new \Collection()): bool {

		// Une ligne vierge n'a pas encore de compte : le formulaire de saisie en affiche une d'entrée,
		// et le panneau d'affectation d'une opération bancaire aussi. Pas de compte, pas de champ.
		if(isset($this['accountLabel']) === FALSE or $this['accountLabel'] === NULL) {
			return FALSE;
		}

		if($this->acceptAssetLink($eFinancialYear) === FALSE) {
			return FALSE;
		}

		if($this->isAssetSettlement()) {
			return $cAssetSettleable->notEmpty();
		}

		return (
			\asset\AssetLib::isAsset($this['accountLabel']) or
			\asset\AssetLib::isGrant($this['accountLabel']) or
			\asset\AssetLib::isDisposalProduct($this['accountLabel'])
		);

	}

	/**
	 * L'écriture peut-elle porter le lien d'une fiche dans cet exercice ?
	 *
	 * Au livre des recettes, deux écritures seulement. L'achat du bien, au compte d'immobilisation, désigne la
	 * fiche dont il justifie le prix de revient et la date d'acquisition, que la plus-value demande. Le produit
	 * de cession désigne la fiche que la vente solde : ce mode ne tient pas de sortie du bilan (dispose() n'y
	 * écrit ni 21x, ni 28x, ni 657), et le prix de cession y est exclu des recettes (article 64 bis du CGI),
	 * d'où le 757 ou le 7671 et non un 70. Ni l'immobilisation en cours ni la dépréciation n'y désignent un
	 * bien (`Asset::accountNumber.cashReceipts`), et la subvention n'y a pas de fiche.
	 *
	 * L'exercice est passé et non lu sur l'écriture : une ligne en cours de saisie n'en porte pas encore,
	 * c'est celui de la grille qui la reçoit. Le champ de saisie, le panneau de rattachement et leurs deux
	 * refus serveur lisent ce seul critère.
	 */
	public function acceptAssetLink(\financialYear\FinancialYear $eFinancialYear): bool {

		return (
			$eFinancialYear->isCashReceipts() === FALSE or
			$this->isAssetDisposalProduct() or
			(
				\asset\AssetLib::isAsset($this['accountLabel']) and
				\account\AccountLabelLib::isFromClasses($this['accountLabel'], [\account\AccountSetting::IN_PROGRESS_ASSETS_CLASS, \account\AccountSetting::ASSET_DEPRECIATION_CLASS]) === FALSE
			)
		);

	}

	/**
	 * L'écriture porte-t-elle sur la créance d'une cession d'immobilisation, dont le règlement
	 * fait basculer la TVA de la vente ?
	 */
	public function isAssetSettlement(): bool {
		return \account\AccountLabelLib::isFromClass($this['accountLabel'], \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS);
	}

	/** L'écriture porte-t-elle le produit de la cession d'une immobilisation, que la fiche vendue désigne ? */
	public function isAssetDisposalProduct(): bool {
		return \asset\AssetLib::isDisposalProduct($this['accountLabel']);
	}

	/** Le montant de la ligne, positif au débit. */
	public function getSignedAmount(): float {
		return match($this['type']) {
			Operation::DEBIT => $this['amount'],
			Operation::CREDIT => -$this['amount'],
		};
	}

	public function isFinancialAccount(): bool {

		if(isset($this['accountLabel']) === FALSE or $this['accountLabel'] === NULL) {
			return FALSE;
		}

		return \account\AccountLabelLib::isFromClass($this['accountLabel'], (string)\account\AccountSetting::FINANCIAL_GENERAL_CLASS);

	}

	/**
	 * Montant non encore attaché à une immo
	 */
	public function amountLeftToAttachToAsset(): float {
		return round($this['amount'] - ($this['cOperationAsset']->sum(fn($e) => $e['amount']) ?? 0), 2);
	}
	/**
	 * Montant déjà attaché à une immo
	 */
	public function amountAttachedToAsset(): float {

		if(\asset\AssetLib::isAsset($this['accountLabel']) === FALSE and \asset\AssetLib::isGrant($this['accountLabel']) === FALSE) {
			return 0;
		}

		return round(($this['cOperationAsset']->sum(fn($e) => $e['amount']) ?? 0), 2);
	}

	/**
	 * Une écriture peut recevoir un rattachement tant que son groupe n'est pas soldé : une écriture réglée
	 * en plusieurs fois reste rattachable après un premier rattachement, chaque opération bancaire y
	 * ajoutant sa propre contrepartie de banque. En comptabilité, un groupe soldé ne se propose pas même
	 * sans lien bancaire : sa contrepartie de banque le déséquilibrerait, et OperationLib::validateAttach()
	 * refuserait le rattachement. Le livre des recettes rattache une dépense saisie sans contrepartie.
	 * Une écriture d'un cahier de caisse ne se rattache jamais : le cahier est sa contrepartie, même quand le
	 * livre des recettes l'écrit sans elle (OperationLib::validateAttach()).
	 */
	public function acceptAttachCashflow(): bool {

		$this->expects(['cash']);

		if(
			$this->acceptCashflowLinkEdit() === FALSE or
			$this['cash']->notEmpty()
		) {
			return FALSE;
		}

		if($this['financialYear']->isCashReceipts() and $this['cOperationCashflow']->empty()) {
			return TRUE;
		}

		return $this->hashBalance() !== 0.0;

	}

	/**
	 * Les deux questions d'un coup, pour l'écran : le rapprochement est une écriture, et la lecture seule
	 * voit l'écriture sans pouvoir la rattacher.
	 */
	public function assertAttachCashflow(): bool {
		return ($this->acceptAttachCashflow() and $this->canWrite());
	}

	public function acceptCashflowLinkEdit(): bool {

		$this->expects(['financialYear' => ['accountingType']]);

		return ($this['financialYear']->isAccrualEnabled() === FALSE);

	}

	/**
	 * Solde du groupe d'écritures, contreparties de banque comprises : 0 quand la pièce est équilibrée
	 */
	public function hashBalance(): float {

		$this->expects(['cOperationHash']);

		return round($this['cOperationHash']->sum(fn($e) => $e['type'] === Operation::DEBIT ? $e['amount'] : -1 * $e['amount']) ?? 0, 2);

	}

	/**
	 * L'écran propose-t-il de valider le journal jusqu'à cette date ?
	 *
	 * Volontairement plus large qu'OperationLib::validateLockUntil(), qui exige en plus la pièce
	 * comptable ou le justificatif : c'est justement le panneau qui dit qu'ils manquent, et par quel
	 * lien retrouver les écritures concernées. Les confondre fermait ce message à 13 201 écritures sur
	 * 87 structures, dont 17 le perdaient en totalité.
	 *
	 * Le verrouillage périodique appartient aux comptabilités en partie double : il rend les
	 * écritures intangibles et prépare le FEC, que le livre des recettes ne produit pas.
	 */
	public function acceptLockView(): bool {

		$this->expects(['financialYear']);

		return $this['financialYear']->isCashReceipts() === FALSE and $this['number'] === NULL;

	}

	/**
	 * Le groupe est-il réglé par plusieurs opérations bancaires ?
	 *
	 * Chacune y a posé sa propre contrepartie de banque, et le formulaire n'en ouvre qu'une : les
	 * autres seraient recalculées depuis le mauvais relevé, ou perdues. Vu en vrai : une charge de
	 * commissions cartes réglée par dix prélèvements, dix contreparties de 0,23 € à 6,68 €.
	 *
	 * La requête est admise ici : acceptUpdate() n'est appelée que sur l'écran d'une écriture, jamais
	 * en boucle sur une liste.
	 */
	public function isSharedBetweenCashflows(): bool {

		// Le groupe est déjà là quand la lecture vient d'une liste ou d'un écran d'écriture : on le
		// compte plutôt que d'interroger la base une fois par ligne affichée.
		if(isset($this['cOperationHash'])) {

			$cashflows = [];

			foreach($this['cOperationHash'] as $eOperationHash) {

				foreach($eOperationHash['cOperationCashflow'] ?? new \Collection() as $eOperationCashflow) {
					$cashflows[$eOperationCashflow['cashflow']['id']] = TRUE;
				}

			}

			return count($cashflows) > 1;

		}

		$this->expects(['hash']);

		return OperationCashflow::model()
			->select(['cashflow'])
			->whereHash($this['hash'])
			->group('cashflow')
			->getCollection()
			->count() > 1;

	}

	/**
	 * Une régularisation, un groupe de FNP et FAE ou de charges et produits constatés d'avance passés
	 * par la clôture : le point qui l'a écrit le relit par son hash et le remplace en entier, une
	 * retouche à la main lui échapperait. La clôture seule le remplace, par
	 * OperationLib::deleteClosingEntry().
	 */
	public function isWrittenByClosing(): bool {

		return in_array(mb_substr($this['hash'], -1), [JournalSetting::HASH_LETTER_RECONCILIATION, JournalSetting::HASH_LETTER_ACCRUAL, JournalSetting::HASH_LETTER_DEFERRAL], TRUE);

	}

	/**
	 * Un report à nouveau saisi, au sens de `OperationLib::applyOpening()` : daté du premier jour de son exercice,
	 * dans un journal de bilan. Le livre des recettes ne tient pas de bilan, il n'en a pas, et une écriture d'opération
	 * bancaire est un mouvement de l'exercice, quel que soit le journal choisi.
	 */
	public function isOpeningEntry(): bool {

		$this->expects(['date', 'journalCode', 'hash', 'manualFrom', 'financialYear' => ['startDate', 'accountingMode']]);

		if(
			$this['financialYear']->isCashReceipts() or
			$this['journalCode']->empty() or
			$this['manualFrom'] === CashReceiptsBookLib::FROM_BANK or
			mb_substr($this['hash'], -1) === JournalSetting::HASH_LETTER_CASHFLOW
		) {
			return FALSE;
		}

		return (
			$this['date'] === $this['financialYear']['startDate'] and
			JournalCodeLib::getForBilan()->offsetExists($this['journalCode']['id'])
		);

	}

	public function getAncillaryMoveRefusal(): ?string {

		if($this['number'] !== NULL) {
			return 'validated';
		} else if($this->isWrittenByClosing()) {
			return 'closing';
		} else if($this->isLinkedToAsset()) {
			return 'asset';
		} else if($this['lettering'] !== NULL) {
			return 'lettered';
		} else {
			return NULL;
		}

	}

	public function acceptMoveAccount(): bool {
		return ($this->getAncillaryMoveRefusal() === NULL and $this['financialYear']->acceptAdd());
	}

	public function acceptUpdate(): bool {

		return (
			$this->acceptUpdateLine() and
			// Le rattachement après coup n'interdit plus rien par lui-même : il l'a fait tant qu'une
			// modification détruisait le groupe pour le recréer, ce qui n'aurait laissé ni les
			// contreparties de banque ni les rattachements. Seule reste la raison qui tient encore.
			$this->isSharedBetweenCashflows() === FALSE
		);

	}

	/** Ce que la ligne dit seule de sa modification, sans la requête sur son groupe : se lit en boucle. */
	public function acceptUpdateLine(): bool {
		return ($this->getWriteRefusal() === NULL);
	}

	/**
	 * Le libellé, la pièce et le tiers se corrigent aussi sur un à-nouveau repris de la clôture : aucun ne change son
	 * montant ni son compte, et sans tiers il ne se lettrerait pas. L'exercice se lit à part, getWriteRefusal() nommant
	 * l'à-nouveau avant d'arriver à lui.
	 */
	public function acceptUpdateQuick(): bool {

		return (
			in_array($this->getWriteRefusal(), [NULL, 'retained', 'fecImport'], TRUE) and
			$this['financialYear']->acceptAdd() and
			$this->isSharedBetweenCashflows() === FALSE
		);

	}

	public function assertUpdateFromRead(): bool {

		$this->expects(['cOperationHash']);

		return (
			$this->canUpdate() and
			$this->canWrite() and
			$this->acceptWrite() and
			$this['cOperationHash']->find(fn($e) => $e->isLinkedToAssetValue())->empty() and
			$this->isSharedBetweenCashflows() === FALSE
		);

	}

	/**
	 * Ce qui interdit de modifier ou de supprimer une écriture enregistrée, NULL quand rien ne l'interdit. La
	 * validation passe devant le rattachement à une déclaration de TVA : en comptabilité, le dépôt valide ce
	 * qu'il rattache, et le cadenas d'une écriture validée suffit à le dire. Le rattachement reste la raison
	 * d'une écriture qu'aucun numéro ne fige, au livre des recettes, où rien ne numérote, comme de la
	 * liquidation d'une déclaration ou d'un envoi par EDI en attente de son compte rendu.
	 * Une écriture importée d'un FEC reste modifiable comme une saisie tant que son exercice est ouvert,
	 * sauf ses à-nouveaux : ils reportent la clôture du cabinet, qu'aucune retouche dans OTF ne doit défaire.
	 * Ceux que l'ouverture calcule tiennent à la même règle : le bilan d'ouverture d'un exercice correspond au
	 * bilan de clôture du précédent (PCG, art. 112-2). Ceux que la structure saisit à la main restent les siens.
	 */
	public function getWriteRefusal(): ?string {

		if($this->isWrittenByClosing()) {
			return 'closing';
		} else if($this['number'] !== NULL) {
			return 'validated';
		} else if($this['vatDeclaration']->notEmpty()) {
			return 'vatDeclaration';
		} else if(mb_substr($this['hash'], -1) === JournalSetting::HASH_LETTER_RETAINED) {
			return 'retained';
		} else if(
			$this->isFecImported() and
			$this['isOpening']
		) {
			return 'fecImport';
		} else if($this['financialYear']->acceptAdd() === FALSE) {
			return 'financialYear';
		} else {
			return NULL;
		}

	}

	/** Une écriture reprise du FEC d'un cabinet, sur la lettre de son groupe (`OperationLib::isFecImportHash()`). */
	public function isFecImported(): bool {

		return OperationLib::isFecImportHash($this['hash']);

	}

	/**
	 * Un à-nouveau repris de la clôture, que l'ouverture l'ait écrit, contre-passations et affectation du résultat
	 * comprises, ou qu'un FEC l'ait apporté. Se lit à part de getWriteRefusal(), qui nomme la validation avant lui. Un
	 * report saisi à la main n'en est pas un.
	 */
	public function isCarriedFromClosing(): bool {

		return (
			mb_substr($this['hash'], -1) === JournalSetting::HASH_LETTER_RETAINED or
			($this->isFecImported() and $this['isOpening'])
		);

	}

	/** Le cadenas d'une écriture : validée, ou rattachée à une déclaration de TVA, qui l'a figée sans la numéroter. */
	public function isLocked(): bool {

		return (
			$this['number'] !== NULL or
			$this['vatDeclaration']->notEmpty()
		);

	}

	public function acceptWrite(): bool {

		if($this->exists()) {
			return ($this->getWriteRefusal() === NULL);
		}

		if(isset($this['financialYear']) === FALSE or $this['financialYear']->empty()) {
			return TRUE;
		}

		return $this['financialYear']->acceptAdd();

	}

	public function isNotLinkedToAsset(): bool {

		return $this['cOperationAsset']->empty();

	}

	public function isLinkedToAsset(): bool {

		return $this['cOperationAsset']->notEmpty();

	}

	/**
	 * Ce compte appelle-t-il un frais au moment de la saisie (F-01, F-12) ? Une charge de classe 6, hors les
	 * dotations (68), que la fiche montre déjà dans son plan, et l'impôt sur les bénéfices (69), qui ne s'impute
	 * à aucun bien. Le livre des recettes ne détaille pas ses charges et n'en porte aucun.
	 *
	 * L'exercice est passé pour la même raison que dans acceptAssetLink() : une ligne en saisie n'en porte pas.
	 */
	public function acceptExpenseSelection(\financialYear\FinancialYear $eFinancialYear): bool {

		if(isset($this['accountLabel']) === FALSE or $this['accountLabel'] === NULL) {
			return FALSE;
		}

		return (
			$eFinancialYear->isCashReceipts() === FALSE and
			\account\AccountLabelLib::isFromClass($this['accountLabel'], \account\AccountSetting::CHARGE_ACCOUNT_CLASS) and
			\account\AccountLabelLib::isFromClasses($this['accountLabel'], [\account\AccountSetting::CHARGE_DEPRECIATION_PROVISION_ACCOUNT_CLASS, \account\AccountSetting::CHARGE_PROFIT_TAX_ACCOUNT_CLASS]) === FALSE
		);

	}

	/**
	 * Le champ « Immobilisation » d'une charge, qui ne paraît que si la structure a un bien à lui proposer (FI-01).
	 * La règle d'écriture vient en premier : seule une charge interroge les biens de la structure.
	 */
	public function acceptExpenseField(\financialYear\FinancialYear $eFinancialYear): bool {
		return ($this->acceptExpenseSelection($eFinancialYear) and \asset\ExpenseLib::hasAssets());
	}

	/**
	 * L'écriture enregistrée peut-elle recevoir un frais ? Une ligne à 0 € n'a rien à imputer (FI-05), et une
	 * ligne qui augmente déjà la valeur d'une fiche ne peut pas en être aussi un coût (FI-28).
	 */
	public function acceptExpense(): bool {

		$this->expects(['accountLabel', 'amount', 'financialYear', 'cOperationAsset']);

		return (
			$this->acceptExpenseSelection($this['financialYear']) and
			$this['amount'] !== 0.0 and
			$this->isNotLinkedToAssetValue()
		);

	}

	/** Un frais seul qui vaut toute la ligne : il la suit quand elle change, et le champ de saisie peut le montrer (F-04). */
	public function isExpenseWhole(\Collection $cExpense): bool {

		return (
			$cExpense->count() === 1 and
			round($cExpense->first()['amount'], 2) === round($this->getExpenseAmount(), 2)
		);

	}

	/** Le montant de la ligne vu d'un frais : positif au débit, négatif au crédit, comme un avoir (FI-06). */
	public function getExpenseAmount(): float {

		$this->expects(['amount', 'type']);

		return match($this['type']) {
			Operation::DEBIT => $this['amount'],
			Operation::CREDIT => -$this['amount'],
		};

	}

	/**
	 * Un lien qui a modifié la fiche, et lui seul, interdit de modifier l'écriture : AssetLib::attach()
	 * en mode ADD a augmenté la valeur brute de l'immobilisation du montant de l'écriture, qu'une
	 * écriture réécrite laisserait faux sans rien pour le signaler.
	 *
	 * Un lien MATCH ne fige pas l'écriture : il désigne la fiche sans rien lui ajouter, et la
	 * modification le reprend sur l'écriture qui remplace l'ancienne. Il empêche seulement de la
	 * supprimer (isLinkedToAssetAcquisition()).
	 */
	public function isLinkedToAssetValue(): bool {

		return $this['cOperationAsset']->find(fn($e) => $e['mode'] === OperationAsset::ADD)->notEmpty();

	}

	public function isNotLinkedToAssetValue(): bool {

		return $this->isLinkedToAssetValue() === FALSE;

	}

	/**
	 * L'écriture fonde-t-elle la valeur d'une fiche, qu'elle l'ait augmentée (ADD) ou qu'elle en justifie
	 * l'acquisition (MATCH) ?
	 *
	 * Supprimée, elle laisserait la fiche sans l'écriture qui porte son prix de revient, ou gonflée d'un
	 * montant qui n'est plus au journal. Le lien ne part pas en cascade avec elle, parce que la fiche peut
	 * porter des dotations : on dissocie d'abord, depuis l'écriture. Une fiche amortie ou mise en service ne
	 * s'en dissocie plus (OperationAsset::acceptUnattach()), et l'écriture reste alors au journal.
	 *
	 * Une dotation, une écriture de sortie ou un règlement de cession se suppriment sans rien fausser :
	 * l'écart entre le registre et le journal est alors exactement ce que le contrôle de clôture assetBrut
	 * sait dire.
	 */
	public function isLinkedToAssetAcquisition(): bool {

		return $this['cOperationAsset']->find(fn($e) => $e->isAcquisition())->notEmpty();

	}

	public function acceptDelete(): bool {
		return ($this->acceptWrite() and $this->isLinkedToAssetAcquisition() === FALSE);
	}

	public function acceptDeleteFromReconciliation(): bool {

		$cReconciliation = $this['cOperationCashflow']->first()['cashflow']['cReconciliation']->find(fn($eReconciliation) => $eReconciliation['accountingHash'] === $this['hash']);

		return (
			$this->acceptDelete() and
			$cReconciliation->notEmpty() and
			$cReconciliation->find(fn($eReconciliation) => $eReconciliation->acceptDeleteOperations() === FALSE)->empty()
		);

	}

	/**
	 * L'opération bancaire dont le panneau supprime cette écriture et son groupe (`deAllocate`, `cashflow.p.php`), ou
	 * un élément vide. La première suffit quand le groupe est réglé en plusieurs fois : le panneau nomme les autres, qu'il
	 * détache avec elle. Vide quand le groupe vient d'un rapprochement, que ce panneau ne défait pas, ou quand une ligne
	 * du groupe fonde la valeur d'une fiche, comme sur la page de l'opération bancaire.
	 */
	public function getCashflowToDelete(): \bank\Cashflow {

		$this->expects(['hash', 'cOperationCashflow', 'cOperationHash']);

		if($this['cOperationCashflow']->empty()) {
			return new \bank\Cashflow();
		}

		$eCashflow = $this['cOperationCashflow']->first()['cashflow'];

		if(
			in_array($this['hash'], $eCashflow['cReconciliation']->getColumn('accountingHash'), TRUE) or
			$this['cOperationHash']->find(fn(Operation $eOperation) => $eOperation->isLinkedToAssetAcquisition())->notEmpty()
		) {
			return new \bank\Cashflow();
		}

		return $eCashflow;

	}

	public static function validateBatch(\Collection $cOperation): void {

		foreach($cOperation as $eOperation) {

			$eOperation->validate('acceptWrite');

		}

	}

	/**
	 * Les propriétés qu'une modification en masse peut toucher, filtrées de ce qui arrive du client.
	 *
	 * Aucune n'entre dans l'équilibre du groupe ni dans le calcul de la TVA : les écrire ne demande
	 * donc ni de détruire le groupe ni de le recréer, contrairement à prepareOperations(). Toute
	 * addition à cette liste doit d'abord répondre à la question « le groupe reste-t-il équilibré,
	 * et ses écritures de TVA restent-elles justes ? » — pour amount, type, accountNumber, vatRate
	 * et vatRule, la réponse est non.
	 */
	public static function validateBatchProperties(array $properties): array {

		$properties = array_values(array_intersect(self::PROPERTIES_BATCH, $properties));

		if($properties === []) {
			throw new \NotExpectedAction('No updatable property given');
		}

		return $properties;

	}

	public static function properties(\PropertyList $l): void {

		$l->property('journalCode')
			->replaceCheck(function(?JournalCode &$eJournalCode): bool {

				if($eJournalCode->empty()) {
					return TRUE;
				}

				$eJournalCode = JournalCodeLib::getById($eJournalCode['id']);

				return $eJournalCode->notEmpty();

			});

		$l->property('financialYear')
			->replaceCheck(function(?\financialYear\FinancialYear &$eFinancialYear): bool {

				if($eFinancialYear === NULL or $eFinancialYear->empty()) {
					return FALSE;
				}

				$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();

				if(in_array($eFinancialYear['id'], $cFinancialYear->getIds())) {
					$eFinancialYear = $cFinancialYear->find(fn ($e) => $e->is($eFinancialYear))->first();
					return TRUE;
				}

				return FALSE;

			});

		$l->property('accountNumber')
			->addAfterCheck('notExists', function(?string &$accountNumber): bool {

				$this->expects(['financialYear']);

				if($accountNumber === NULL) {
					return FALSE;
				}

				return \account\AccountLib::askByClass($accountNumber, eFinancialYear: $this['financialYear'])->notEmpty();

			})
			->addAfterCheck('breakdown', function(?string $accountNumber, \PropertyList $l): bool {

				if($l->origin !== 'entry') {
					return TRUE;
				}

				$l->skipIfNotBuilt('date');

				return \account\SaleBreakdownLib::isRefusedForJournal(\account\SaleBreakdownLib::getFinancialYear($this['date']), $accountNumber) === FALSE;

			})
			// Au livre des recettes, une saisie à la main ne prend que les comptes du livre. Ce que le produit
			// écrit lui-même (liquidation de TVA, rapprochement, formation) n'a pas d'écran de saisie et passe.
			// Une ligne déjà en base garde son compte : un groupe posé avant que la liste se resserre reste
			// modifiable.
			->addAfterCheck('cashReceipts', function(?string $accountNumber, \PropertyList $l): bool {

				if($l->origin !== 'entry' or $this['manualFrom'] === NULL or $accountNumber === NULL) {
					return TRUE;
				}

				if($this['financialYear']->isCashReceipts() === FALSE or $accountNumber === $this['accountNumberBefore']) {
					return TRUE;
				}

				$l->skipIfNotBuilt('date');

				$vatOnDebits = \structure\ConfigurationLib::getVatOnDebitsByDate(\structure\Structure::getConnected(), $this['date']);

				return \journal\CashReceiptsBookLib::acceptAccount(
					$accountNumber,
					$vatOnDebits,
					$this['manualFrom'] === \journal\CashReceiptsBookLib::FROM_BANK,
					$this['financialYear']->isIndividual()
				);

			});

		$l->property('accountLabel')
			->addAfterCast('pad', function(?string &$accountLabel, \PropertyList $l): bool {

				if($l->isBuilt('accountNumber') === FALSE) {
					return TRUE;
				}

				if($this['financialYear']->isCashReceipts()) {

					$accountLabel = \account\AccountLabelLib::pad($this['accountNumber']);
					return TRUE;
				}

				// Un compte a 8 caractères, sauf le numéro propre d'un tiers, qui va jusqu'à 10 et n'est admis plus
				// long que si une fiche le porte.
				if(mb_strlen($accountLabel) === \account\AccountLabelLib::ACCOUNT_LABEL_SIZE) {
					$accountLabel = \account\AccountLabelLib::pad($accountLabel);
					return TRUE;
				}

				return (
					mb_strlen($accountLabel) > \account\AccountLabelLib::ACCOUNT_LABEL_SIZE and
					\thirdParty\ThirdPartyLib::isAccountNumberTaken($accountLabel)
				);

			})
			->addAfterCheck('inconsistency', function(?string $accountLabel, \PropertyList $l): bool {

				if($l->isBuilt('accountNumber') === FALSE) {
					return TRUE;
				}

				return \account\AccountLabelLib::isFromClass($accountLabel, $this['accountNumber']);

			})
			// Le compte d'un cahier de caisse ne reçoit que ce que le cahier écrit : une écriture saisie
			// à la main y ferait un solde que le cahier ne connaît pas. Seul le report à nouveau y entre,
			// le cahier n'écrivant jamais son solde initial : il l'attend dans les à-nouveaux de son compte
			// (`RegisterLib::getInitialKept()`). Sans date construite, rien ne dit que la saisie est un report à
			// nouveau, et le refus tient. L'écriture qui corrige l'écart du cahier avec son compte y entre aussi : son
			// hash vient du serveur, qui a relu l'écart avant de le tirer (`cash\LedgerGapLib::prepareCorrection()`).
			->addAfterCheck('register', function(string $accountLabel, \PropertyList $l): bool {

				if($l->origin !== 'entry') {
					return TRUE;
				}

				$this['eRegisterHolder'] = \cash\RegisterLib::getHolderForEntry($accountLabel, $this['hash']);

				return (
					$this['eRegisterHolder']->empty() or
					\journal\OperationLib::isCashLedgerHash($this['hash']) or
					(
						$l->isBuilt('date') and
						$this->isOpeningEntry()
					)
				);

			})
			// Le report à nouveau n'y entre pas non plus quand les à-nouveaux viennent d'un exercice tenu dans OTF
			// (`RegisterLib::isOpeningFromClosing()`) : l'erreur est dans le solde initial du cahier ou dans la
			// comptabilité (PCG art. 122-6), et le refus laisse les deux ouvertes. L'écriture de correction du cahier est
			// celle qui corrige la comptabilité dans l'exercice en cours, et elle passe.
			->addAfterCheck('registerOpening', function(string $accountLabel, \PropertyList $l): bool {

				return (
					$l->origin !== 'entry' or
					$this['eRegisterHolder']->empty() or
					\journal\OperationLib::isCashLedgerHash($this['hash']) or
					\cash\RegisterLib::isOpeningFromClosing($this['financialYear']) === FALSE
				);

			});

		$l->property('date')
			->addAfterCast('financialYear', function(string $date): bool {

				$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();
				$eFinancialYearDate = $cFinancialYear->find(
					fn($e) => $date >= $e['startDate'] and $date <= $e['endDate'],
					limit: 1,
					default: new \financialYear\FinancialYear()
				);

				return $eFinancialYearDate->notEmpty();

			})
			->addAfterCheck('empty', function(?string $date): bool {

				return $date !== NULL;

			});

		$l->property('description')
			->addAfterCheck('empty', function(?string $description): bool {

				return $description !== NULL;

			});

		$l->property('amount')
			->addAfterCheck('empty', function(?float $amount): bool {

				return $amount !== NULL;

			})
			->addAfterCheck('negative', function(float $amount): bool {

				return $amount >= 0.0;

			});

		$l->property('type')
			->addAfterCheck('empty', function(?string $type): bool {

				return $type !== NULL;

			});

		$l->property('thirdParty')
			->addAfterCheck('unknown', function(?\thirdParty\ThirdParty &$eThirdParty): bool {

				if($eThirdParty->empty()) {
					return TRUE;
				}

				$eThirdParty = \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);
				return $eThirdParty->notEmpty();

			});

		$l->property('cashflow')
			->replaceCheck(function(?\bank\Cashflow $eCashflow): bool {

				if($eCashflow->empty()) {
					return TRUE;
				}

				$eCashflow = \bank\CashflowLib::getById($eCashflow['id']);

				return $eCashflow->exists();

			});

		$l->property('vatRate')
			->addAfterCast('vat', function(?float &$vatRate, \PropertyList $l): bool {

				if($l->isBuilt('date') === FALSE) {
					return TRUE;
				}

				$this->expects(['date']);

				$eStructure = \structure\Structure::getConnected();

				if(
					$l->origin !== 'document' and
					\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $this['date']) === FALSE
				) {
					$vatRate = 0;
				}

				$vatRate = (float)$vatRate;
				return TRUE;

			})
			// Seule la saisie a un champ à corriger : un document reçu ou une écriture créée par une
			// immobilisation font échouer leur lot entier sur un refus, sans que personne puisse y répondre.
			->addAfterCheck('max', function(float $vatRate, \PropertyList $l): bool {

				if($l->origin !== 'entry') {
					return TRUE;
				}

				$vatRateMax = \product\ProductSetting::getVatRateMax(\structure\Structure::getConnected());

				return ($vatRateMax === NULL or $vatRate <= $vatRateMax);

			});

		$l->property('vatRule')
			->addAfterCast('vat', function(?string &$vatRule, \PropertyList $l) : bool {

				if($l->isBuilt('date') === FALSE) {
					return TRUE;
				}

				$this->expects(['date']);

				$eStructure = \structure\Structure::getConnected();

				if(
					$l->origin !== 'document' and
					\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $this['date']) === FALSE
				) {

					$vatRule = Operation::VAT_0;

				} else if(
					$vatRule === NULL and
					// « Aucune règle » choisie dans le formulaire arrive en chaîne vide, que le cast de l'enum rend
					// NULL comme l'absence : seule l'entrée distingue ce choix, qui tient, d'une ligne écrite sans
					// règle (import, trame, écriture dérivée), qui reçoit celle du compte.
					($l->input['vatRule'] ?? NULL) !== '' and
					$l->isBuilt('accountNumber') and
					$this['accountNumber'] !== NULL
				) {

					$eFinancialYear = $this['financialYear'] ?? new \financialYear\FinancialYear();

					$vatRule = \account\AccountLib::getVatRule(
						$eStructure,
						\account\AccountLib::askByClass($this['accountNumber'], $eFinancialYear),
						$eFinancialYear,
						$this['date']
					);

				}

				return TRUE;

			})
			// Au livre des recettes, une saisie à la main ne prend que les règles de son sens, celles que le
			// formulaire propose (`Operation.refreshVatRules()`). Une ligne déjà en base garde sa règle, comme
			// elle garde son compte.
			->addAfterCheck('cashReceipts', function(?string $vatRule, \PropertyList $l): bool {

				if($l->origin !== 'entry' or $this['manualFrom'] === NULL or $vatRule === NULL) {
					return TRUE;
				}

				if($this['financialYear']->isCashReceipts() === FALSE or $vatRule === $this['vatRuleBefore']) {
					return TRUE;
				}

				$l->skipIfNotBuilt('type');

				return in_array($vatRule, \journal\CashReceiptsBookLib::VAT_RULES[$this['type']], TRUE);

			});

		$l->property('paymentMethod')
			// Un mode d'une autre structure se refuse comme un champ, jamais par une action levée : prepareOperations()
			// construit les écritures dans la transaction que la page a ouverte, qu'une action quitterait sans l'annuler
			->replaceCheck(fn(\payment\Method $eMethod): bool => (
				$eMethod->empty() or
				\payment\MethodLib::deferred(\structure\Structure::getConnected())->offsetExists($eMethod['id'])
			));

	}

}
?>
