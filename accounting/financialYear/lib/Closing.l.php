<?php
namespace financialYear;

Class ClosingLib {

	// Les deux temps de la clôture, dans l'ordre où ils se font
	/** La profondeur à partir de laquelle un compte de TVA est un compte d'imputation. */
	const VAT_LEAF_LENGTH = 5;

	const PHASE_ENTRY = 'entry';
	const PHASE_INVENTORY = 'inventory';
	// Les points dont la pièce de référence est extérieure au logiciel. Une étape à part parce que
	// ces pièces n'existent pas avant la fin de l'exercice : le relevé de décembre arrive en janvier,
	// l'avis MSA en début d'année, la déclaration après la dernière période. Les réclamer dans une
	// étape intitulée « dès maintenant » revenait à demander des documents que personne n'a encore.
	const PHASE_RECONCILIATION = 'reconciliation';

	/** L'ordre du parcours, et la seule liste à tenir à jour quand une phase s'ajoute. */
	const PHASES = [self::PHASE_ENTRY, self::PHASE_INVENTORY, self::PHASE_RECONCILIATION];

	const STATUS_BLOCKING = 'blocking';
	const STATUS_WATCH = 'watch';
	const STATUS_OK = 'ok';

	// Un point que le logiciel ne peut pas trancher : il se confronte à une pièce extérieure, un
	// relevé bancaire. Il n'est ni conforme ni non conforme, donc il sort du décompte.
	const STATUS_INFO = 'info';

	// La cause probable d'un emprunt débiteur, que son bloc dit à l'écran de clôture
	// (withLoanDebitCause()). Celles où un capital manque proposent sa saisie ; les autres disent où
	// regarder, une saisie y compterait l'emprunt deux fois.
	const LOAN_DEBIT_NEVER_ENTERED = 'never-entered';
	const LOAN_DEBIT_NOT_REPORTED = 'not-reported';
	const LOAN_DEBIT_REPORTED_DEBIT = 'reported-debit';
	const LOAN_DEBIT_EXCEEDED = 'exceeded';
	const LOAN_DEBIT_PREVIOUS_OPEN = 'previous-open';
	const LOAN_DEBIT_SIBLING = 'sibling';

	// Les causes pour lesquelles closeFinancialYear() refuse de clôturer. Chacune doit avoir son
	// message dans AlertUi::getError() : un fail sans entrée y remonte NULL et ne s'affiche pas,
	// l'utilisateur voit alors un échec sans explication. ClosingChecksTest le vérifie.
	const CLOSE_REFUSALS = [
		'notClosedPreviousFinancialYear',
		'notClosedInternalAccount',
		'notClosedWaitingAccount',
		'notClosedBalance',
		'notClosedCashRegister',
		'notClosedCashImport',
		'notClosedResultAllocation',
		'notClosedDebtBeyondOneYear',
		'notClosedLoanDebit',
		'notClosedBankCashflow',
	];

	// Au livre des recettes, la clôture n'impose rien de ce que vérifie le réel : ces causes-là
	// avertissent seulement. Ne refusent que l'ordre des exercices et ce qui empêcherait l'archive de
	// caisse ou laisserait une recette hors du livre devenu définitif.
	const CLOSE_REFUSALS_CASH_RECEIPTS = [
		'notClosedPreviousFinancialYear',
		'notClosedCashDraft',
		'notClosedCashImport',
	];

	const CLOSE_WARNINGS_CASH_RECEIPTS = [
		'notClosedDocument',
		'notClosedCashRegister',
		'notClosedBankCashflow',
		'notClosedWaitingAccount',
		'notClosedInternalAccount',
		'notClosedSelfConsumption',
		'notClosedNextAccounting',
	];

	// Les thèmes ordonnent les points conformes : les équilibres d'abord, puis ce qui doit être
	// soldé, puis ce qui doit être complet.
	const THEME_BALANCE = 'balance';
	const THEME_SETTLED = 'settled';
	const THEME_COMPLETE = 'complete';

	// Une caisse se signale au-dessus des deux seuils à la fois : le montant écarte les petites caisses,
	// la part des ventes les structures qui vendent beaucoup en espèces.
	const CASH_HIGH_AMOUNT = 5000.0;
	const CASH_HIGH_RATE = 0.1;

	// Un exercice entier traversé sans mise en service.
	const ASSET_IN_PROGRESS_MONTHS = 12;

	// Une charge régulière se signale quand elle a des écritures au moins 10 mois sur 12 sans en avoir
	// tous les mois : en dessous, elle est saisonnière ou trimestrielle, et un mois vide n'y dit rien.
	// Les deux derniers mois ne sont pas attendus, leur facture arrivant souvent le mois suivant, et
	// le point se tait sous 6 mois attendus. Seuils mesurés sur la copie de production le 12/10/2026.
	const PERIODIC_CHARGE_MONTHS = 10;
	const PERIODIC_CHARGE_MONTHS_MIN = 6;
	const PERIODIC_CHARGE_MONTHS_PENDING = 2;

	// Au-delà, le bouton du point mène au livre journal filtré
	const DOCUMENT_GROUPS = 10;

	// Une charge a beaucoup changé quand l'écart avec l'exercice précédent passe les deux seuils à la
	// fois : le montant écarte les petites charges, la part celles qui varient peu.
	const PREVIOUS_VARIATION_CLASSES = [
		\account\AccountSetting::EXTERNAL_CHARGE_BUY_ACCOUNT_CLASS,
		\account\AccountSetting::OTHER_EXTERNAL_CHARGE_BUY_ACCOUNT_CLASS,
		\account\AccountSetting::CHARGE_TAX_ACCOUNT_CLASS,
	];
	const PREVIOUS_VARIATION_AMOUNT = 1000.0;
	const PREVIOUS_VARIATION_RATE = 0.5;

	// La plus petite barre d'un compte courant, en part de la demi-hauteur : sans elle, 89,08 € de
	// dette d'un mois contre 32 918,80 € au plus haut ne se verraient pas (mesuré sur un exercice 2025).
	const ASSOCIATE_BAR_MIN = 0.1;

	/**
	 * Les contrôles de la clôture, sous forme de données et non de HTML.
	 *
	 * Un contrôle porte son statut, son libellé rédigé à l'impératif, son chiffre-clé et l'endroit
	 * où le traiter. C'est ce qui permet à l'écran de compter, de trier et de replier ce qui est
	 * conforme, toutes choses impossibles quand chaque contrôle produit son propre bloc de HTML.
	 *
	 * Aucune requête ici : tout arrive par $data, préparé par la page.
	 *
	 * Le poids sert à désigner le point le plus lourd dans le verdict. Il compte des choses à faire
	 * (des écritures, des opérations), pas des euros : c'est le temps que ça prendra qui intéresse.
	 */
	public static function getChecks(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $data): array {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);
		$checks = [];

		// --- Fiabiliser la saisie ---------------------------------------------------------------

		// Les exercices d'avant se ferment en premier : le bilan d'ouverture de celui-ci reprend
		// leur bilan de clôture, et tant qu'ils restent ouverts ce report peut encore bouger. Un
		// exercice créé pour porter le passé et jamais clôturé, comme en laisse l'import d'une
		// comptabilité, tombe aussi sous ce point, et c'est voulu : il se clôture à vide. Le plus
		// ancien d'abord : c'est lui qui se clôture en premier, et que la carte désigne.
		$cFinancialYearPreviousOpen = $data['cFinancialYearPreviousOpen']->sort(['startDate' => SORT_ASC]);
		$eFinancialYearPreviousOpen = $cFinancialYearPreviousOpen->first() ?? new FinancialYear();
		$checks[] = [
			'key' => 'previousFinancialYear',
			'theme' => self::THEME_COMPLETE,
			'phase' => self::PHASE_ENTRY,
			'status' => $cFinancialYearPreviousOpen->notEmpty() ? self::STATUS_BLOCKING : self::STATUS_OK,
			'weight' => $cFinancialYearPreviousOpen->count(),
			'cFinancialYear' => $cFinancialYearPreviousOpen,
			'url' => $cFinancialYearPreviousOpen->notEmpty()
				? \structure\StructureUi::urlFinancialYear($eFinancialYearPreviousOpen, $eStructure).'/etats-financiers/'
				: NULL,
		];

		$nDocument = $data['nOperationWithoutDocument'];
		$checks[] = [
			'key' => 'document',
			'theme' => self::THEME_COMPLETE,
			'phase' => self::PHASE_ENTRY,
			'status' => $nDocument > 0 ? self::STATUS_WATCH : self::STATUS_OK,
			'weight' => $nDocument,
			'count' => $nDocument,
			'cOperation' => $data['cOperationWithoutDocument'],
			'url' => $nDocument > 0 ? $urlJournal.'/livre-journal?hasDocument=0' : NULL,
		];

		// Les deux contrôles d'équilibre n'ont pas d'objet au livre des recettes : le mode admet
		// qu'un achat ou une vente n'ait pas de contrepartie, et l'écran de saisie ne propose même
		// pas de la renseigner (JournalUi, OperationWriteUi::getOperationGeneral()). Les maintenir
		// bloquants revenait à interdire la clôture pour une saisie que le produit encourage :
		// mesuré, 18 exercices sur 85 en étaient empêchés, dont un déjà clôturé par le passé.
		if($eFinancialYear->isCashReceipts() === FALSE) {

			// Les écritures reprises d'un FEC sont comptées à part, sans bloquer, et le lien reste pour elles
			// seules : le point les annonce, la liste qu'il ouvre doit pouvoir les montrer.
			$nUnbalanced = $data['nOperationUnbalanced'];
			$nUnbalancedFecImport = $data['nOperationUnbalancedFecImport'];
			$checks[] = [
				'key' => 'unbalancedOperations',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_ENTRY,
				'status' => $nUnbalanced > 0 ? self::STATUS_BLOCKING : self::STATUS_OK,
				'weight' => $nUnbalanced,
				'count' => $nUnbalanced,
				'countFecImport' => $nUnbalancedFecImport,
				'url' => ($nUnbalanced > 0 or $nUnbalancedFecImport > 0) ? $urlJournal.'/livre-journal?unbalanced=1' : NULL,
			];

		}

		// Un taux de vente hors de la grille ouvre sa propre ligne dans la déclaration de TVA. La
		// condition est celle du livre journal, pour que le compte du point et la liste qu'il ouvre
		// soient les mêmes lignes (journal\OperationLib::applyVatRateCondition()). Sans grille, cette
		// condition ne retient aucune écriture : le point se dirait conforme sans avoir rien comparé,
		// et il se tait, comme celui du carburant.
		$vatRateMax = \product\ProductSetting::getVatRateMax($eStructure);

		if($data['hasVat'] and $vatRateMax !== NULL) {

			$nVatRate = $data['nOperationVatRate'];
			$checks[] = [
				'key' => 'vatRate',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_ENTRY,
				'status' => $nVatRate > 0 ? self::STATUS_WATCH : self::STATUS_OK,
				'weight' => $nVatRate,
				'count' => $nVatRate,
				'vatRates' => array_values(array_filter(\product\ProductSetting::getVatRates($eStructure))),
				'vatRateMax' => $vatRateMax,
				'url' => $nVatRate > 0 ? $urlJournal.'/livre-journal?vatRate=1' : NULL,
			];

		}

		// NULL quand le point n'est pas calculé, sans TVA ou hors de la métropole : ReviewLib::getChecksComputed()
		// lit la même valeur pour savoir si son absence dit que rien n'a été relevé.
		if($data['fuelFullyDeducted'] !== NULL and $data['fuelFullyDeducted'] !== []) {

			$checks[] = [
				'key' => 'vatFuel',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_ENTRY,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				'count' => array_sum(array_column($data['fuelFullyDeducted'], 'count')),
				'accounts' => $data['fuelFullyDeducted'],
			];

		}

		$waitingAccounts = $data['waitingAccounts'];
		$checks[] = [
			'key' => 'waitingAccount',
			'theme' => self::THEME_SETTLED,
			'phase' => self::PHASE_ENTRY,
			'status' => $waitingAccounts !== [] ? self::STATUS_BLOCKING : self::STATUS_OK,
			'weight' => count($waitingAccounts),
			'accounts' => $waitingAccounts,
			'url' => $waitingAccounts !== [] ? $urlJournal.'/grand-livre?accountLabel='.\account\AccountSetting::WAITING_ACCOUNT_CLASS : NULL,
		];

		// Un 46 peut rester ouvert à bon droit, une indemnité encore due, une charge restant à payer :
		// le point demande de le relire, il ne bloque rien. Le livre des recettes n'a pas de comptes de
		// tiers à solder.
		if($eFinancialYear->isCashReceipts() === FALSE) {

			$otherThirdPartyAccounts = $data['otherThirdPartyAccounts'];
			$checks[] = [
				'key' => 'thirdPartyOther',
				'theme' => self::THEME_SETTLED,
				'phase' => self::PHASE_ENTRY,
				'status' => $otherThirdPartyAccounts !== [] ? self::STATUS_WATCH : self::STATUS_OK,
				'weight' => count($otherThirdPartyAccounts),
				'accounts' => $otherThirdPartyAccounts,
				'url' => $otherThirdPartyAccounts !== [] ? $urlJournal.'/grand-livre?accountLabel='.\account\AccountSetting::OTHER_THIRD_PARTY_CLASS : NULL,
			];

		}

		// Une structure qui ne tient aucune caisse n'a pas ce contrôle à passer : l'annoncer conforme
		// lui ferait croire à une vérification qui n'a jamais eu lieu.
		if($data['hasCashRegister']) {

			$checks[] = self::getCashCheck($eStructure, $eFinancialYear, $data);

			if($data['cCashInactive']->notEmpty()) {
				$checks[] = self::getCashInactiveCheck($data['cCashInactive']);
			}

		}

		// Un document laissé hors de l'exercice clos n'y entre plus. Le point avertit sans bloquer : une
		// facture déjà saisie à la main ne doit pas être importée, et rien ne l'écarte de la comptabilité
		// (ResumeLib::countAccrualDocumentsToImport()). Le débit de cagnotte qui porte la part d'un abonnement
		// compte comme un document, à l'engagement comme en trésorerie, où la part livrée se constate aussi au
		// 4181 (ResumeLib::countPassWalletDebitsToImport()) : en trésorerie, le point ne naît que de lui.
		if(
			$eFinancialYear->isAccrualEnabled() or
			$data['nPassWalletDebitToImport'] > 0
		) {

			$nAccrualDocumentToImport = $data['nAccrualDocumentToImport'] + $data['nPassWalletDebitToImport'];

			$checks[] = [
				'key' => 'accrualImport',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_ENTRY,
				'status' => $nAccrualDocumentToImport > 0 ? self::STATUS_WATCH : self::STATUS_OK,
				'weight' => $nAccrualDocumentToImport,
				'count' => $nAccrualDocumentToImport,
				// Le titre nomme chaque nature présente (`\financialYear\FinancialYearUi`)
				'countDocument' => $data['nAccrualDocumentToImport'],
				'countPassWallet' => $data['nPassWalletDebitToImport'],
				'url' => $nAccrualDocumentToImport > 0 ? \structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/import/ventes:synthese' : NULL,
			];

		}

		// Une caisse très remplie vient souvent d'espèces déposées à la banque sans que la sortie de
		// caisse soit enregistrée, ou d'achats payés en espèces et jamais saisis. Le point ne naît que
		// d'un n°53 débiteur : au livre des recettes, il est créditeur, et le point se tait.
		$cashBalance = $data['cashBalance'];

		if($cashBalance > 0.0) {

			$isCashHigh = self::isCashHigh($cashBalance, $data['cashSales']);

			$checks[] = [
				'key' => 'cashHigh',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_ENTRY,
				'status' => $isCashHigh ? self::STATUS_WATCH : self::STATUS_OK,
				'weight' => 0,
				'amount' => $isCashHigh ? $cashBalance : NULL,
				'balanceDate' => $eFinancialYear->getBalanceDate(),
				'rate' => $isCashHigh ? round($cashBalance / $data['cashSales'] * 100) : NULL,
				// Un écart avec le cahier se constate par une opération de caisse : seul un cahier qui
				// peut encore en recevoir à cette date se compare au comptage.
				'cRegister' => $isCashHigh
					? self::withCashState($data['cRegister'], $data['cRegisterToClose'], $data['cCashToImport'], $data['cashClosingBalances'], $eFinancialYear['endDate'])->find(fn(\cash\Register $eRegister) => $eRegister['canCountCash'])
					: new \Collection(),
				'cashCountBalances' => $data['cashCountBalances'],
				'url' => $isCashHigh ? $urlJournal.'/grand-livre?accountLabel='.\account\AccountSetting::CASH_ACCOUNT_CLASS : NULL,
			];

		}

		// Une caisse ne peut pas être négative : un compte de caisse créditeur à la fin de l'exercice dit
		// qu'il manque une écriture ou que l'une d'elles est en trop. Compte par compte, une caisse
		// débitrice ne masquant pas une caisse créditrice. Le point ne bloque pas : seule la pièce dit
		// laquelle corriger. Il se tait au livre des recettes, qui admet une recette sans contrepartie :
		// les espèces encaissées n'y passent pas forcément par le compte de caisse quand leur dépôt en
		// banque, lui, le crédite (preaccounting\FecCashLib::generateBankLines()).
		if($eFinancialYear->isCashReceipts() === FALSE and $data['cashCreditAccounts'] !== []) {

			$checks[] = [
				'key' => 'cashCredit',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_ENTRY,
				'status' => self::STATUS_WATCH,
				'weight' => count($data['cashCreditAccounts']),
				'accounts' => $data['cashCreditAccounts'],
				'url' => $urlJournal.'/grand-livre?accountLabel='.\account\AccountSetting::CASH_ACCOUNT_CLASS,
			];

		}

		// Le solde d'un cahier de caisse se retrouve sur son compte au grand livre : un écart qui laisse le compte débiteur
		// n'apparaît dans aucun des deux points précédents. Le point ne bloque pas, une part de compte partagé ou un
		// cahier Stripe pouvant garder un écart que seule la pièce explique, et cashCredit signale déjà le cas le plus grave.
		// Il se tait comme cashCredit au livre des recettes, et quand aucun cahier ne tient de compte de caisse : il n'y
		// aurait rien à comparer.
		if($eFinancialYear->isCashReceipts() === FALSE and $data['cashLedgerAccounts'] !== []) {

			$cashLedgerAccounts = array_values(array_filter($data['cashLedgerAccounts'], fn(array $account) => $account['gap'] !== 0.0));

			$checks[] = [
				'key' => 'cashLedger',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_ENTRY,
				'status' => $cashLedgerAccounts !== [] ? self::STATUS_WATCH : self::STATUS_OK,
				'weight' => count($cashLedgerAccounts),
				'accounts' => $cashLedgerAccounts,
				'isOpeningFromClosing' => $data['isCashLedgerOpeningFromClosing'],
			];

		}

		// Même raison : la balance d'un livre des recettes ne s'équilibre pas, et n'a pas à le faire.
		if($eFinancialYear->isCashReceipts() === FALSE) {

			$isBalanced = $data['isBalanced'];
			$checks[] = [
				'key' => 'balance',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_ENTRY,
				'status' => $isBalanced ? self::STATUS_OK : self::STATUS_BLOCKING,
				'weight' => $isBalanced ? 0 : 1,
				'url' => $urlJournal.'/balance',
			];

		}

		if($data['debtTerm'] !== NULL) {
			$checks[] = self::getDebtBeyondOneYearCheck($eStructure, $eFinancialYear, $data['debtTerm']);
		}

		$internalAccount = $data['internalAccount'];
		$checks[] = [
			'key' => 'internalAccount',
			'theme' => self::THEME_SETTLED,
			'phase' => self::PHASE_ENTRY,
			'status' => $internalAccount !== [] ? self::STATUS_BLOCKING : self::STATUS_OK,
			'weight' => count($internalAccount),
			'accounts' => $internalAccount,
			'url' => $internalAccount !== [] ? $urlJournal.'/grand-livre?accountLabel='.\account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS : NULL,
		];

		// Une opération bancaire de l'exercice sans écriture manque à la comptabilité, et au micro-BA un
		// encaissement manque aussi aux recettes déclarées. Rien ne la rattrape une fois l'exercice clos,
		// d'où le blocage, exercice en cours compris. Le point n'existe
		// pas sans opération bancaire dans l'exercice : il n'aurait rien à affirmer.
		if($data['cCashflowBank']->notEmpty()) {
			$checks[] = self::getBankCashflowCheck($eStructure, $eFinancialYear, $data['cCashflowBank'], $data['cImportWaiting']);
		}

		// Le solde bancaire se confronte au relevé, comme les cotisations à l'avis MSA : le point compte
		// un écart sans rendre de verdict. Le livre des recettes n'a pas de 512 à confronter.
		if($eFinancialYear->isCashReceipts() === FALSE) {

			$checks[] = [
				'key' => 'bank',
				'theme' => self::THEME_SETTLED,
				'phase' => self::PHASE_RECONCILIATION,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				'amount' => $data['trialBalanceBankTotal'],
				'balances' => self::withBankReconciliation($data['trialBalanceBank'], $data['cCashflowBank'], $data['cReconciliationBank'], $data['cFileBank'], $data['cBankAccount']),
			];

		}

		// Le pendant de missingAsset, dans l'autre sens : une immobilisation passée en charge. Le
		// logiciel ne peut pas trancher, seule la facture le dit, donc il montre et laisse juger.
		// Sans objet au livre des recettes, qui n'immobilise pas.
		if($eFinancialYear->isCashReceipts() === FALSE) {

			$cOperationPotentialAsset = $data['cOperationPotentialAsset'];

			$checks[] = [
				'key' => 'hiddenAsset',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_ENTRY,
				'status' => $cOperationPotentialAsset->notEmpty() ? self::STATUS_WATCH : self::STATUS_OK,
				'weight' => 0,
				'cOperation' => $cOperationPotentialAsset,
				'hasVat' => $data['hasVat'],
			];

			// Le seuil des dépenses sans justificatif ne bloque rien (R-65) : la ligne dit le cumul. À 0, il ne
			// signale rien.
			$proofMissingCumul = $data['proofMissingCumul'];
			$isProofMissingAbove = ($data['proofMissingThreshold'] > 0 and $proofMissingCumul > 0.0 and $proofMissingCumul >= $data['proofMissingThreshold']);

			$checks[] = [
				'key' => 'proofMissing',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_ENTRY,
				'status' => $isProofMissingAbove ? self::STATUS_WATCH : self::STATUS_OK,
				'weight' => 0,
				'amount' => $proofMissingCumul,
			];

		}

		// Troisième point qui se confronte à une pièce extérieure : la déclaration déposée. Le
		// logiciel sait tenir les déclarations, mais presque personne ne s'en sert — mesuré sur les
		// données de dev, 11 déclarations pour 263 exercices assujettis. Compter les déclarations
		// manquantes accuserait donc 93 % des structures qui ont simplement déclaré ailleurs. On
		// montre les soldes et on laisse confronter, comme pour le relevé bancaire.
		// Une structure non assujettie ne voit pas le point, même quand elle mouvemente le 4452 de la
		// TVA qu'elle autoliquide sur un achat (`\proof\WritingLib::getOperationsAutoLiquidation()`) :
		// la garde sur l'assujettissement, plus bas, l'écarte.
		$vatBalances = $data['trialBalanceVat'];

		// Deux conditions, et la garde sur l'assujettissement n'est pas redondante avec les soldes :
		// une structure qui a cessé d'être redevable en cours d'année garde ses comptes mouvementés,
		// et lui proposer une écriture de TVA de fin de période n'aurait pas de sens.
		if($vatBalances !== [] and $data['hasVat']) {

			$vatAmounts = self::getVatAmounts($vatBalances, $data['cAccountPlan']);

			// Le numéro complet et non la classe : `findByAccountNumber()` descend les préfixes en
			// partant du numéro **amputé d'un caractère**, et ne teste donc jamais celui qu'on lui
			// donne. Chercher `44551` répondait `4455`, qui existe dans tous les plans — le compte
			// paraissait présent quel que soit le plan, et le garde-fou ne gardait rien.
			$vatDebitLabel = \account\AccountLabelLib::pad(ReconciliationLib::VAT_DEBIT);
			$vatCreditLabel = \account\AccountLabelLib::pad(ReconciliationLib::VAT_CREDIT);

			$vatRefundLabel = \account\AccountLabelLib::pad(ReconciliationLib::VAT_REIMBURSE);

			$vatEntryAccounts = [
				'debit' => ['eAccount' => \account\AccountLib::findByAccountNumber($data['cAccountPlan'], $vatDebitLabel), 'accountLabel' => $vatDebitLabel],
				ReconciliationLib::VAT_REPORT => ['eAccount' => \account\AccountLib::findByAccountNumber($data['cAccountPlan'], $vatCreditLabel), 'accountLabel' => $vatCreditLabel],
				ReconciliationLib::VAT_REFUND => ['eAccount' => \account\AccountLib::findByAccountNumber($data['cAccountPlan'], $vatRefundLabel), 'accountLabel' => $vatRefundLabel],
			];

			// La destination reste sur le point : l'écran l'annonce, et la propose au choix quand rien
			// ne l'a établie.
			$vatWrittenForDestination = self::getVatWrittenEntry($data['cReconciliationVat'], $data['cAccountPlan']);
			$vatDestination = self::getVatCreditDestination($data['eVatDeclaration'], $vatWrittenForDestination);

			$vatEntry = ReconciliationLib::getVatEntryLines($vatAmounts['toClear'], $vatAmounts['net'], $vatEntryAccounts, $vatDestination ?? ReconciliationLib::VAT_REPORT);
			// Une fois l'écriture passée, la balance la contient : le net retombe à zéro et il n'y a
			// plus rien à proposer. Ce sont alors ses propres lignes qui font la colonne « après ».
			$vatWritten = $vatWrittenForDestination;

			$vatAccounts = self::withVatEntryEffect($vatBalances, $vatEntry, $data['cAccountPlan'], $vatWritten);

			$vatReconciliation = self::withVatReconciliation($vatAccounts, $vatAmounts['net'], $data['cReconciliationVat'], $data['cFileVat'], $data['cAccountPlan'], $vatDestination);

			$vatRoundingAccounts = self::getVatRoundingAccounts($data['cAccountPlan']);
			$vatRounding = self::getVatRounding($vatReconciliation, $vatBalances, $vatEntry, $vatWritten, $vatRoundingAccounts, $vatAmounts['net'], $data, $vatDestination);
			$vatEntryRounded = self::getVatRoundedEntry($vatEntry, $vatWritten, $vatRounding, $vatRoundingAccounts);

			if($vatEntryRounded === []) {
				$vatRounding = [];
			} else {
				// Le compte d'arrivée au montant déclaré : l'écriture réenregistrée remplace celle qui est passée
				$vatAccounts = self::withVatEntryEffect($vatBalances, ($vatEntry === []) ? array_merge(self::reverseLines($vatWritten), $vatEntryRounded) : $vatEntryRounded, $data['cAccountPlan'], $vatWritten);
				$vatEntry = $vatEntryRounded;
			}

			// Le tableau des comptes de TVA ne montre ni le 658 ni le 758, que l'écriture passée y ferait
			// entrer : ce ne sont pas des comptes de TVA, et leur solde porte bien d'autres écritures.
			foreach($vatRoundingAccounts as $account) {
				unset($vatAccounts[$account['accountLabel']]);
			}

			$checks[] = [
				'key' => 'vat',
				'theme' => self::THEME_SETTLED,
				'phase' => self::PHASE_RECONCILIATION,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				// Chaque compte avec son solde d'avant et celui d'après : c'est de ces soldes que le net
				// se déduit, et personne ne confronte un net sans pouvoir en vérifier le détail.
				'accounts' => $vatAccounts,
				'balances' => $vatReconciliation,
				'net' => $vatAmounts['net'],
				// L'écriture de virement, la même quel que soit l'écart : elle vire ce que la
				// comptabilité contient. Vide quand tout est déjà soldé, ou quand le compte d'arrivée
				// n'existe pas au plan.
				'entry' => $vatEntry,
				// Ce qui a déjà été écrit, pour que l'écran puisse le montrer : une fois l'écriture
				// passée, le net retombe à zéro et il n'y aurait plus rien à afficher — pas même le
				// fait que la clôture a écrit quelque chose.
				'written' => $vatWritten,
				// Son groupe, qui est le seul filtre du livre journal capable de le retrouver : la date
				// seule y ramène toutes les écritures du 31 décembre, souvent des dizaines.
				'writtenHash' => self::getVatEntryHash($data['cReconciliationVat']),
				'isWritten' => self::hasVatEntry($data['cReconciliationVat']),
				// Les numéros de ligne du formulaire que cette structure dépose : c'est là que
				// l'exploitant lira le montant qu'on lui demande de recopier, et sans eux il doit le
				// chercher dans une déclaration qui compte cinquante lignes.
				'lines' => self::getVatCerfaLines($data['vatCerfa']),
				// Ce que l'exploitant fera de son crédit, et d'où on le sait. NULL quand rien ne l'a
				// établi : l'écran demande alors, plutôt que de supposer.
				'creditDestination' => $vatDestination,
				'hasDeclaration' => $data['eVatDeclaration']->notEmpty(),
				'refundAccountLabel' => $vatRefundLabel,
				// De quoi recalculer l'écriture avec une autre destination, au moment d'écrire.
				'toClear' => $vatAmounts['toClear'],
				'entryAccounts' => $vatEntryAccounts,
				// Les deux lignes de l'arrondi de la déclaration, vides quand l'écart n'en est pas un : l'écran
				// le dit, et l'écriture se recalcule avec elles au moment d'écrire.
				'rounding' => $vatRounding,
				'roundingAccounts' => $vatRoundingAccounts,
			];

		}

		// Les FNP et FAE restent à la main de l'utilisateur, pas de la clôture : c'est un point de la
		// liste, dont l'écriture se passe d'un clic, pas une des écritures que la clôture va passer
		// elle-même. En trésorerie aussi, pour les pièces de l'exercice encore dues au dernier jour ;
		// sans objet au livre des recettes, qui ne connaît que ce qui est encaissé.
		if($eFinancialYear->isCashReceipts() === FALSE) {

			// Le groupe passé est la seule mémoire du choix de l'utilisateur : les candidates s'y relisent
			// cochées ou non, et ce qu'il a saisi à la main en revient.
			$accrualCandidates = \financialYear\ClosingAccrualLib::applyWritten($data['accrualCandidates'], $data['cOperationAccrual']);
			$accrualManualCandidates = \financialYear\ClosingAccrualLib::getCandidatesFromWritten($accrualCandidates, $data['cOperationAccrual'], $data['cAccountPlan']);

			$accrualEntryData = \financialYear\ClosingAccrualLib::getEntryData($accrualCandidates, $accrualManualCandidates, $data['cOperationAccrual'], $data['cAccountPlan'], $eFinancialYear);

			$checks[] = [
				'key' => 'accrual',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_ENTRY,
				'status' => self::getAccrualStatus($eFinancialYear, $accrualCandidates, $data['cOperationAccrual'], $accrualEntryData),
				'weight' => 0,
				'candidates' => $accrualCandidates,
				// Ce que l'écran dit des pièces anciennes qu'il ne propose pas
				'excluded' => $data['accrualExcluded'],
				'manualCandidates' => $accrualManualCandidates,
				'manualPartials' => [],
				'hasVat' => $data['hasVat'],
				// Ce qui a déjà été écrit, relu au journal, et son groupe, seul filtre du livre journal
				// capable de le retrouver parmi les écritures du dernier jour.
				'cOperationWritten' => $data['cOperationAccrual'],
				'writtenHash' => ReconciliationLib::getEntryHash($data['cReconciliationAccrual']),
				'isWritten' => $data['cOperationAccrual']->notEmpty(),
				'eJournalCode' => $data['eJournalCodeAccrual'],
			// Les lignes que le clic passera, telles que l'écran les montre : ce qui est affiché est
			// exactement ce qui sera écrit.
			] + $accrualEntryData;

			// La taxe qu'une déclaration a déduite sur une facture laissée sans dette reste au crédit du 44585 : à
			// vérifier à côté du point qui la constate, jamais bloquant (ClosingAccrualLib::getDeductedCheck()).
			$deductedCheck = ($eFinancialYear->isCashAccounting() and $data['hasVat'])
				? \financialYear\ClosingAccrualLib::getDeductedCheck($accrualCandidates, $accrualEntryData['entry'], $data['cOperationAccrual']->notEmpty(), $data['trialBalanceVat'])
				: NULL;

			if($deductedCheck !== NULL) {

				$checks[] = [
					'key' => 'vatUnpaidDeducted',
					'theme' => self::THEME_BALANCE,
					'phase' => self::PHASE_ENTRY,
					'status' => $deductedCheck['status'],
					'weight' => ($deductedCheck['status'] === self::STATUS_WATCH) ? $deductedCheck['count'] : 0,
					// Sous ce nom, getCheckSignature() retient le montant pour la coche « j'ai vérifié ».
					'amount' => $deductedCheck['amount'],
					'count' => $deductedCheck['count'],
					// Le groupe de l'écriture des dettes, quand elle est passée : le lien du point y renvoie
					// comme le livre journal, ce qui ouvre la pile où le point des dettes s'est rangé.
					'accrualHash' => ReconciliationLib::getEntryHash($data['cReconciliationAccrual']),
				];

			}

		}

		// Les CCA et PCA, de même, dans l'autre sens du temps : un point à part, à côté des FNP et FAE.
		// En trésorerie, il ne paraît que pour une souscription entrée en produit, même quand son report
		// tombe à zéro, ou pour le report déjà passé, qu'il faut pouvoir reprendre quand la souscription
		// n'y est plus.
		if($eFinancialYear->isCashAccounting() === FALSE or $data['deferralCandidates'] !== [] or $data['deferralExcluded'] !== [] or $data['cOperationDeferral']->notEmpty()) {

			// Sa mémoire ne tient pas dans le groupe seul, les reports de l'exercice la portent : ce qui
			// a été saisi à la main en revient, et ce que le journal ne propose plus aussi.
			$deferralWrittenHash = ReconciliationLib::getEntryHash($data['cReconciliationDeferral']);
			$deferralCandidates = \financialYear\ClosingDeferralLib::applyWritten($data['deferralCandidates'], $data['cOperationDeferral'], $data['cDeferralWritten'], $deferralWrittenHash);
			[$deferralManualCandidates, $deferralWrittenCandidates] = \financialYear\ClosingDeferralLib::getCandidatesFromWritten($deferralCandidates, $data['cDeferralWritten'], $deferralWrittenHash, $eFinancialYear);
			$deferralCandidates = array_merge($deferralCandidates, $deferralWrittenCandidates);

			$checks[] = [
				'key' => 'deferral',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_ENTRY,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				'candidates' => $deferralCandidates,
				// Les souscriptions dont le report tombe à zéro, que l'écran dit sans les proposer
				'excluded' => $data['deferralExcluded'],
				'manualCandidates' => $deferralManualCandidates,
				'cOperationWritten' => $data['cOperationDeferral'],
				'writtenHash' => $deferralWrittenHash,
				'isWritten' => $data['cOperationDeferral']->notEmpty(),
				'eJournalCode' => $data['eJournalCodeAccrual'],
			] + \financialYear\ClosingDeferralLib::getEntryData($deferralCandidates, $deferralManualCandidates, $data['cOperationDeferral'], $data['cAccountPlan'], $eFinancialYear);

		}

		if($data['trialBalanceSaleBreakdown'] !== NULL) {

			$saleBreakdown = self::getSaleBreakdownCheck($data);

			if($saleBreakdown['saleBalances'] !== [] or $saleBreakdown['isWritten']) {
				$checks[] = $saleBreakdown;
			}

		}

		if($data['privateShare'] !== NULL) {

			$privateShare = self::getPrivateShareCheck($eFinancialYear, $data);

			if($privateShare['privateShares'] !== []) {
				$checks[] = $privateShare;
			}

		}

		// Après la part privée : la TVA à rendre se calcule sur ce qui a été consommé, avant l'entrée TVA
		// de la phase des rapprochements, qui la reprend.
		if($data['selfConsumption'] !== NULL) {
			$checks[] = ClosingSelfConsumptionLib::getCheck($data['selfConsumption']);
		}

		// Trois points à relire, sans état conforme : ils montrent ce qui ressemble à un oubli ou à une
		// erreur de compte, et seule la pièce dit si c'en est un.
		if($data['periodicCharges']['accounts'] !== []) {

			$checks[] = [
				'key' => 'periodicCharge',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_ENTRY,
				'status' => self::STATUS_WATCH,
				'weight' => 0,
				'months' => $data['periodicCharges']['months'],
				'accounts' => $data['periodicCharges']['accounts'],
			];

		}

		if($data['previousVariations'] !== NULL and $data['previousVariations']['accounts'] !== []) {

			$checks[] = [
				'key' => 'previousVariation',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_ENTRY,
				'status' => self::STATUS_WATCH,
				'weight' => 0,
			] + $data['previousVariations'];

		}

		if($data['cOperationAssetSupplier']->notEmpty()) {

			// Une écriture validée ou déclarée en TVA ne se modifie plus : le point n'y demande aucun geste
			$hasEditable = $data['cOperationAssetSupplier']->find(fn(\journal\Operation $eOperation) => $eOperation->acceptUpdate())->notEmpty();

			$checks[] = [
				'key' => 'assetSupplier',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_ENTRY,
				'status' => $hasEditable ? self::STATUS_WATCH : self::STATUS_INFO,
				'weight' => 0,
				'hasEditable' => $hasEditable,
				'cOperationAssetSupplier' => $data['cOperationAssetSupplier'],
			];

		}

		// --- Écritures d'inventaire -------------------------------------------------------------

		// En entreprise individuelle, la clôture vire elle-même ce solde au capital : c'est une des
		// écritures qu'elle passe, elle s'annonce ailleurs. En société elle n'écrit rien, et la
		// répartition sur les comptes courants d'associés reste à la charge de l'utilisateur : c'est
		// donc un point de la liste. Sans blocage, la clôture l'acceptant tel quel.
		$membersAccount = $data['membersAccount'];

		if($membersAccount !== 0.0 and $eFinancialYear->isIndividual() === FALSE) {

			$checks[] = [
				'key' => 'membersAccount',
				'theme' => self::THEME_SETTLED,
				'phase' => self::PHASE_INVENTORY,
				'status' => self::STATUS_WATCH,
				'weight' => 0,
				// getMembersAccountValue() rend du crédit moins débit, getBalanceLabel() attend l'inverse
				'amount' => $membersAccount * -1,
				'url' => $urlJournal.'/grand-livre?accountLabel='.\account\AccountSetting::OWNER_S_ACCOUNT_CLASS,
			];

		}

		$associateAccounts = $data['associateAccounts'];

		if($associateAccounts->notEmpty()) {

			// Débiteur un seul jour suffit : l'associé devait alors de l'argent à la structure.
			$hasDebtor = $associateAccounts->find(fn($e) => $e['debitMax'] > 0)->notEmpty();

			// Le relevé de l'associé dit ce que la structure lui doit : le solde se lit au crédit. Une ligne
			// débitrice au dernier jour ne se compare pas, et un montant saisi avant qu'elle le devienne ne
			// fait pas d'écart.
			$balancesAssociate = self::withBalanceReconciliation($data['trialBalanceAssociateAccount'], $data['cReconciliationAssociateAccount'], $data['cFileAssociateAccount'], TRUE);

			foreach($balancesAssociate as $accountLabel => $balance) {

				$balancesAssociate[$accountLabel]['comparable'] = ReconciliationLib::acceptAmount(ReconciliationLib::CHECK_ASSOCIATE_ACCOUNT, $balance);

				if($balancesAssociate[$accountLabel]['comparable'] === FALSE) {
					$balancesAssociate[$accountLabel]['stated'] = NULL;
					$balancesAssociate[$accountLabel]['gap'] = NULL;
				}

			}

			$checks[] = [
				'key' => 'associateAccount',
				'theme' => self::THEME_SETTLED,
				'phase' => self::PHASE_RECONCILIATION,
				'status' => self::STATUS_WATCH,
				'weight' => 0,
				'hasDebtor' => $hasDebtor,
				// amount vient déjà en débit moins crédit, comme l'attend getBalanceLabel()
				'amount' => array_sum($associateAccounts->getColumn('amount')),
				'associateAccounts' => $associateAccounts,
				'balances' => $balancesAssociate,
			];

		}

		// Un fournisseur qui doit de l'argent à la structure, un client à qui elle en doit : le bilan
		// les présente en autres créances et en autres dettes (PCG art. 1214-40 et PCG art. 1214-41), et la
		// cause est souvent une facture ou un règlement enregistré deux fois, ou sur le mauvais compte.
		// Le livre des recettes et une association n'ont pas de bilan à ce modèle : la page passe NULL.
		$abnormalBalances = $data['abnormalBalances'];

		if($abnormalBalances !== NULL) {

			// Une écriture validée ou déclarée en TVA ne se modifie plus : si aucun solde n'en garde une
			// modifiable, le point ne demande aucun geste et ne donne qu'un conseil pour la suite
			$hasEditable = array_any($abnormalBalances, fn(array $balance) => $balance['hasEditable']);

			$checks[] = [
				'key' => 'abnormalBalance',
				'theme' => self::THEME_SETTLED,
				'phase' => self::PHASE_INVENTORY,
				'status' => ($abnormalBalances === []) ? self::STATUS_OK : ($hasEditable ? self::STATUS_WATCH : self::STATUS_INFO),
				'weight' => 0,
				'hasEditable' => $hasEditable,
				'balances' => $abnormalBalances,
				'suppliers' => count(array_filter($abnormalBalances, fn(array $balance) => $balance['side'] === \journal\ThirdPartyBalanceLib::SUPPLIER)),
				'customers' => count(array_filter($abnormalBalances, fn(array $balance) => $balance['side'] === \journal\ThirdPartyBalanceLib::CUSTOMER)),
				'frozenSuppliers' => $data['abnormalFrozen']['suppliers'],
				'frozenCustomers' => $data['abnormalFrozen']['customers'],
			];

		}

		// Le capital souscrit et non appelé reste au n°1011, et ce que les associés doivent encore lui
		// fait face au n°109 (PCG art. 1211-10). Un n°1011 sans n°109 en face dit que la contrepartie
		// est ailleurs, souvent un capital déjà versé resté au n°1011 au lieu du n°1013. Une entreprise
		// individuelle n'a pas de capital souscrit : la page passe NULL.
		$capitalUncalled = $data['capitalUncalled'];

		if($capitalUncalled !== NULL) {

			// Crédit moins débit, comme les autres listes de comptes : le n°1011 créditeur et le n°109
			// débiteur s'annulent quand ils se répondent.
			$capitalGap = round(array_sum(array_column($capitalUncalled, 'total')), 2);

			$checks[] = [
				'key' => 'capitalUncalled',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_INVENTORY,
				'status' => $capitalGap !== 0.0 ? self::STATUS_WATCH : self::STATUS_OK,
				'weight' => 0,
				// getBalanceLabel() attend du débit moins crédit
				'amount' => $capitalGap !== 0.0 ? $capitalGap * -1 : NULL,
				'accounts' => $capitalGap !== 0.0 ? $capitalUncalled : [],
			];

		}

		// Des capitaux propres tombés sous la moitié du capital social obligent les associés à décider,
		// dans les quatre mois de l'approbation des comptes, s'il y a lieu de dissoudre la société
		// (articles L223-42 et L225-248 du code de commerce). La clôture le signale, au centime, et
		// ne bloque rien : la loi juge sur les comptes approuvés.
		$equityHalfCapital = $data['equityHalfCapital'];

		if($equityHalfCapital !== NULL) {

			$checks[] = [
				'key' => 'equityHalfCapital',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_INVENTORY,
				'status' => (round($equityHalfCapital['equity'], 2) < $equityHalfCapital['halfCapital']) ? self::STATUS_WATCH : self::STATUS_OK,
				'weight' => 0,
				'amount' => $equityHalfCapital['equity'],
				'capital' => $equityHalfCapital['capital'],
				'halfCapital' => $equityHalfCapital['halfCapital'],
				'url' => \structure\StructureUi::urlOverview($eStructure, 'bilan', $eFinancialYear),
			];

		}

		// Les tiers dont une somme reste due au-delà de la dernière tranche de l'ancienneté. Une créance
		// impayée depuis si longtemps se provisionne ou se passe en perte, une dette ancienne a souvent
		// été réglée sans que le règlement soit lettré : la clôture le signale et n'écrit rien. La liste
		// ne vient que d'un exercice à l'engagement dont la porte est ouverte, et c'est la donnée qui
		// gouverne le point.
		$overdueThirdParties = $data['overdueThirdParties'];

		if($overdueThirdParties !== []) {

			// Pas de bouton sur le point : les tiers se répartissent entre les deux côtés de l'onglet,
			// chaque ligne du tableau mène donc au sien.
			$checks[] = [
				'key' => 'overdueThirdParty',
				'theme' => self::THEME_SETTLED,
				'phase' => self::PHASE_INVENTORY,
				'status' => self::STATUS_INFO,
				'weight' => count($overdueThirdParties),
				'overdueDays' => \journal\ThirdPartyBalanceLib::getOverdueDays(),
				'overdueThirdParties' => $overdueThirdParties,
				// L'aide parle des clients douteux et des dettes anciennes selon les côtés présents
				'hasOverdueCustomer' => array_any($overdueThirdParties, fn($line) => $line['side'] === \journal\ThirdPartyBalanceLib::CUSTOMER),
				'hasOverdueSupplier' => array_any($overdueThirdParties, fn($line) => $line['side'] === \journal\ThirdPartyBalanceLib::SUPPLIER),
			];

		}

		// Les trois points d'immobilisation se taisent au livre des recettes, qui ne tient pas de
		// registre : la page leur passe des listes vides, et annoncer « toutes les écritures ont leur
		// fiche » ferait croire à une vérification qui n'a pas eu lieu.
		if($eFinancialYear->isCashReceipts() === FALSE) {

			// Ce point n'a pas d'état conforme, et c'est délibéré.
			//
			// getWithoutAsset() ne voit que les écritures encore rattachables à la main : il écarte
			// les à-nouveaux, les imports FEC et tout ce qui est déjà numéroté. Il ne peut donc pas
			// conclure qu'« aucune écriture n'attend de fiche » — il l'ignore pour tout ce qu'il ne
			// regarde pas. Sur une structure dont les treize écritures 2xx sont toutes des
			// à-nouveaux ou des imports FEC et dont le registre est vide, ce verdict contredisait
			// frontalement le point assetBrut qui réclamait sept fiches.
			//
			// C'est assetBrut qui porte la question globale : lui compare le registre entier au
			// journal entier, et son état conforme, lui, vaut pour tout. Celui-ci ne sert qu'à
			// proposer une action quand elle existe, et se tait sinon.
			$cOperationMissingAsset = $data['cOperationMissingAsset'];

			if($cOperationMissingAsset->notEmpty()) {

				$checks[] = [
					'key' => 'missingAsset',
					'theme' => self::THEME_COMPLETE,
					'phase' => self::PHASE_INVENTORY,
					'status' => self::STATUS_WATCH,
					'weight' => 0,
					'cOperation' => $cOperationMissingAsset,
				];

			}

			// La clôture calcule les dotations depuis les fiches sans regarder le journal : une dotation
			// déjà saisie à la main s'y ajoute au lieu de la remplacer, et le compte d'amortissement
			// porte deux fois l'annuité. La balance reste équilibrée des deux côtés, donc rien d'autre
			// ne le signale.
			//
			// Pas de point conforme ici, contrairement aux autres : ne rien avoir saisi à la main est
			// le cas normal, pas un contrôle passé. L'annoncer ferait de la place à un point qui ne
			// concerne presque personne.
			//
			// Et rien à signaler non plus si la clôture n'écrit aucune dotation : ces écritures ne
			// doublonnent alors avec rien — elles sont même la seule comptabilisation de
			// l'amortissement, et demander leur suppression la ferait disparaître. Deux situations
			// mènent là : aucune fiche du tout (4 des 13 structures concernées sur la copie de
			// production), ou des fiches dont le plan ne commence qu'après cet exercice, reprises
			// plus tard ou mises en service après (une structure et ses 102 fiches reprises au
			// 01/01/2026, face à un exercice 2025).
			$cOperationManualAmortization = $data['cOperationManualAmortization'];

			if($cOperationManualAmortization->notEmpty() and $data['hasAmortizationToWrite']) {

				$checks[] = [
					'key' => 'manualAmortization',
					'theme' => self::THEME_COMPLETE,
					'phase' => self::PHASE_INVENTORY,
					'status' => self::STATUS_WATCH,
					'weight' => 0,
					'cOperation' => $cOperationManualAmortization,
				];

			}

			// Même motif pour les dépréciations : un 29x qu'aucune fiche ne porte, alors que la clôture
			// s'apprête à en écrire un. Le compte 29 n'est pas couvert par la recherche ci-dessus, qui
			// ne regarde que les 28x et les 139x.
			$cOperationManualDepreciation = $data['cOperationManualDepreciation'];

			if($cOperationManualDepreciation->notEmpty() and $data['hasDepreciationToWrite']) {

				$checks[] = [
					'key' => 'manualDepreciation',
					'theme' => self::THEME_COMPLETE,
					'phase' => self::PHASE_INVENTORY,
					'status' => self::STATUS_WATCH,
					'weight' => 0,
					'cOperation' => $cOperationManualDepreciation,
				];

			}

			// Une reprise incomplète : le plan de ces fiches s'était achevé avant leur date de reprise,
			// et le montant déjà amorti saisi reste sous leur base. Le reliquat ne s'amortira jamais,
			// il restera au bilan jusqu'à ce que la fiche soit corrigée ou le bien sorti.
			$cAssetResumed = $data['cAssetResumed'];

			if($cAssetResumed->notEmpty()) {

				$checks[] = [
					'key' => 'assetResumed',
					'theme' => self::THEME_BALANCE,
					'phase' => self::PHASE_INVENTORY,
					'status' => self::STATUS_WATCH,
					'weight' => 0,
					'cAssetResumed' => $cAssetResumed,
				];

			}

			// Une fiche entrée avec sa date d'origine mais sans son passé : ni date de reprise, ni
			// montant déjà amorti. Elle repart de zéro et amortira une seconde fois ce qui l'a déjà
			// été ailleurs ; pour une subvention, c'est sa quote-part des exercices antérieurs qui
			// n'aura jamais été portée au résultat.
			$cAssetStarted = $data['cAssetStarted'];

			if($cAssetStarted->notEmpty()) {

				$checks[] = [
					'key' => 'assetStarted',
					'theme' => self::THEME_BALANCE,
					'phase' => self::PHASE_INVENTORY,
					'status' => self::STATUS_WATCH,
					'weight' => 0,
					'cAssetStarted' => $cAssetStarted,
					// Le point tient des biens et des subventions, et le registre les range sur deux onglets.
					'url' => \structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/immobilisations?tab='.($cAssetStarted->find(fn($eAsset) => $eAsset['isGrant'] === FALSE)->empty() ? 'grant' : 'asset'),
				];

			}

			// Le registre des fiches et les écritures peuvent diverger sans que rien ne le dise : une
			// fiche saisie sans écriture, une écriture sans fiche, un à-nouveau oublié. Le bilan étant
			// calculé sur les écritures, une fiche orpheline n'apparaît nulle part.
			$brutDiscrepancies = $data['brutDiscrepancies'];

			$checks[] = [
				'key' => 'assetBrut',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_INVENTORY,
				'status' => $brutDiscrepancies !== [] ? self::STATUS_WATCH : self::STATUS_OK,
				'weight' => 0,
				'brutDiscrepancies' => $brutDiscrepancies,
				// Le rapprochement compte aussi les 23x, que le registre range sur leur propre onglet.
				'url' => $brutDiscrepancies !== [] ? \structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/immobilisations?tab='.(array_all(array_keys($brutDiscrepancies), fn($class) => \asset\AssetLib::isInProgress((string)$class)) ? 'inProgress' : 'asset') : NULL,
			];

			// Un bien en cours n'est pas amorti tant qu'il n'est pas mis en service. Une fiche qui attend
			// depuis plus d'un exercice traversé désigne souvent un bien qui sert déjà.
			$cAssetInProgress = $data['cAssetInProgress'];

			$checks[] = [
				'key' => 'assetInProgress',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_INVENTORY,
				'status' => $cAssetInProgress->notEmpty() ? self::STATUS_WATCH : self::STATUS_OK,
				'weight' => 0,
				'cAssetInProgress' => $cAssetInProgress,
				'url' => $cAssetInProgress->notEmpty() ? \structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/immobilisations?tab=inProgress' : NULL,
			];

			// Un bien vendu, donné, volé ou jeté reste au bilan tant que sa sortie n'est pas saisie, et rien
			// dans le journal ne le dit : la clôture demande de confirmer que chaque bien est encore là.
			$cAssetOnRegister = $data['cAssetOnRegister'];

			if($cAssetOnRegister->notEmpty()) {

				$checks[] = [
					'key' => 'assetOnRegister',
					'theme' => self::THEME_BALANCE,
					'phase' => self::PHASE_INVENTORY,
					'status' => self::STATUS_INFO,
					'weight' => 0,
					'cAssetOnRegister' => $cAssetOnRegister,
					'url' => \structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/immobilisations?tab=asset',
				];

			}

			// Le brut concorde peut sans que les cumuls concordent : deux registres portant les mêmes
			// valeurs d'acquisition peuvent différer entièrement sur ce qui a été amorti. C'est le
			// contrôle qui manquait quand une structure a repris ses fiches avec les cumuls de
			// l'exercice précédent — un quart du cumul d'écart, invisible parce que seul le brut
			// était rapproché.
			$amortizationDiscrepancies = $data['amortizationDiscrepancies'];

			$checks[] = [
				'key' => 'assetAmortization',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_INVENTORY,
				'status' => $amortizationDiscrepancies !== [] ? self::STATUS_WATCH : self::STATUS_OK,
				'weight' => 0,
				// Même clé que pour assetBrut : la signature de la coche et le rendu du détail la
				// lisent tous deux sous ce nom.
				'brutDiscrepancies' => $amortizationDiscrepancies,
				'url' => $amortizationDiscrepancies !== [] ? \structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/immobilisations?tab=asset' : NULL,
			];

			// Même rapprochement côté passif, pour les subventions d'investissement : une subvention
			// encaissée sans fiche reste au 13x indéfiniment, puisque c'est la fiche qui produit
			// chaque année la quote-part reprise au résultat. Mesuré sur la copie de production :
			// 12 structures sur 21 ayant une subvention n'ont aucune fiche pour la porter.
			//
			// Pas de point conforme sans matière, à la différence d'assetBrut : la grande majorité des
			// structures n'a jamais touché de subvention, et leur annoncer que « le registre des
			// subventions concorde » serait un point de plus à lire pour rien. getGrantBrutDiscrepancies()
			// rend un tableau vide dans les deux cas, c'est le registre qui les départage — un 13x non
			// nul sans fiche produit un écart, il n'échappe donc pas au test.
			$grantDiscrepancies = $data['grantDiscrepancies'];

			if($data['cAssetGrant']->notEmpty() or $grantDiscrepancies !== []) {

				$checks[] = [
					'key' => 'grantBrut',
					'theme' => self::THEME_BALANCE,
					'phase' => self::PHASE_INVENTORY,
					'status' => $grantDiscrepancies !== [] ? self::STATUS_WATCH : self::STATUS_OK,
					'weight' => 0,
					// Même clé que pour assetBrut : la signature de « j'ai vérifié » et le rendu du
					// détail la lisent tous deux sous ce nom.
					'brutDiscrepancies' => $grantDiscrepancies,
					'url' => $grantDiscrepancies !== [] ? \structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/immobilisations?tab=grant' : NULL,
				];

			}

			// Une vente s'écrit des deux mains, et rien ne vérifiait qu'elles se rejoignent. Le point
			// annonce sa conformité quand elles se rejoignent toutes : un contrôle muet ne prouve rien,
			// et la clôture est le moment où l'on veut savoir que celui-là a bien tourné.
			//
			// Pas de point sans matière, comme grantBrut : une structure qui n'a jamais rien vendu n'a
			// pas à lire que ses cessions concordent.
			$disposalReconciliation = $data['disposalReconciliation'] ?? [
				'complete' => 0,
				'toComplete' => 0,
				'orphanOperations' => new \Collection(),
				'orphanAssets' => new \Collection(),
				'pendingAssets' => new \Collection(),
				'eFinancialYearDisposal' => new FinancialYear(),
				'matches' => [],
			];

			$hasDisposalOrphan = ($disposalReconciliation['toComplete'] > 0);

			if($hasDisposalOrphan or $disposalReconciliation['complete'] > 0) {

				$checks[] = [
					'key' => 'disposalProduct',
					'theme' => self::THEME_COMPLETE,
					'phase' => self::PHASE_INVENTORY,
					'status' => $hasDisposalOrphan ? self::STATUS_WATCH : self::STATUS_OK,
					'weight' => 0,
					'reconciliation' => $disposalReconciliation,
				];

			}

			// Un 145 que rien ne reprendra jamais : le compte ne bouge que par les fiches, et
			// aucune n'est en dérogatoire ni ne porte de solde repris. Le cas type est une
			// comptabilité importée dont le dérogatoire n'a pas été ventilé sur les fiches — le
			// solde resterait au passif indéfiniment, alors qu'une provision réglementée doit
			// finir reprise au résultat. Pas de point conforme sans matière, comme grantBrut :
			// un 145 à zéro sans fiche dérogatoire est simplement l'absence du sujet.
			$orphanExcessBalance = $data['orphanExcessBalance'];

			if($orphanExcessBalance != 0.0) {

				$checks[] = [
					'key' => 'excessOrphan',
					'theme' => self::THEME_BALANCE,
					'phase' => self::PHASE_INVENTORY,
					'status' => self::STATUS_WATCH,
					'weight' => 0,
					// Sous ce nom, getCheckSignature() retient le montant pour la coche « j'ai vérifié ».
					'amount' => $orphanExcessBalance,
				];

			}

			// Une fiche à valeur résiduelle restée hors du dérogatoire : au réel, la clôture la doterait sans
			// constater l'écart, que l'article 39 B du CGI fait alors perdre pour de bon. La structure garde le
			// choix, le point lui montre ce que coûte de ne rien faire. Absent sans fiche concernée, comme
			// excessOrphan : AmortizationLib::getExcessMissing() ne retient rien au micro ni au livre des recettes.
			$cAssetExcessMissing = $data['cAssetExcessMissing'];

			if($cAssetExcessMissing->notEmpty()) {

				$checks[] = [
					'key' => 'excessMissing',
					'theme' => self::THEME_BALANCE,
					'phase' => self::PHASE_INVENTORY,
					'status' => self::STATUS_WATCH,
					'weight' => 0,
					// Sous ce nom, getCheckSignature() retient le montant pour la coche « j'ai vérifié ».
					'amount' => round($cAssetExcessMissing->sum('excessMissing'), 2),
					'cAssetExcessMissing' => $cAssetExcessMissing,
				];

			}

		}

		// L'inventaire est intermittent : les comptes de classe 3 ne bougent qu'à la clôture, où le
		// stock de l'an dernier s'annule et celui de l'exercice s'enregistre. Un compte repris à
		// l'ouverture et jamais mouvementé depuis est donc resté à la valeur de l'exercice
		// précédent — un bilan faux, que rien d'autre ne signale : la balance reste équilibrée,
		// l'à-nouveau ayant sa contrepartie.
		//
		// Le point paraît à tout le monde, et c'est ce lien qui donne accès à l'écran d'inventaire :
		// c'est le seul du produit. Le réserver à qui a déjà des écritures de classe 3 le rendait
		// circulaire, puisque ces écritures ne naissent que d'un inventaire — une structure qui n'en
		// a jamais fait ne voyait donc pas le chemin qui l'y mène. Et le régime ne dit pas qui tient
		// un stock : une structure au micro-BA sous DJA tient une comptabilité au plan comptable
		// agricole, avec bilan.
		$stockAccounts = $data['stockAccounts'];

		// Un compte soldé à l'ouverture n'a rien à reprendre : son absence de mouvement est l'état
		// normal d'un stock épuisé, pas un oubli.
		//
		// Rien n'est reproché sur une simulation, et ce n'est pas de la prudence : en cours
		// d'exercice, un compte de stock figé est l'état **normal**, les comptes de classe 3 ne
		// bougeant qu'à la clôture. Le reprocher au mois d'août serait faux. Mesuré : 5 des 8
		// exercices ouverts qui portent des comptes figés ne sont pas encore terminés.
		$stockExamined = ($stockAccounts !== [] and $eFinancialYear->isClosingSimulation() === FALSE);

		$stockAccountsFrozen = $stockExamined
			? array_filter(
				$stockAccounts,
				fn($account) => $account['movements'] === 0 and round($account['total'], 2) !== 0.0
			)
			: [];

		// Pas de conforme quand rien n'a été examiné : annoncer que les comptes de stock ont tous reçu
		// une écriture à qui n'en a aucun ferait passer une absence de matière pour une vérification.
		if($stockAccountsFrozen !== []) {
			$stockStatus = self::STATUS_WATCH;
		} else if($stockExamined) {
			$stockStatus = self::STATUS_OK;
		} else {
			$stockStatus = self::STATUS_INFO;
		}

		// L'écran d'inventaire refuse un exercice en cours (FinancialYear::acceptInventory) : on ne
		// compte pas un stock avant son dernier jour. Le bouton y mènerait donc à une page fermée.
		$stockCanRecord = ($eFinancialYear->isClosingSimulation() === FALSE);

		$checks[] = [
			'key' => 'stock',
			'theme' => self::THEME_COMPLETE,
			'phase' => self::PHASE_INVENTORY,
			'status' => $stockStatus,
			'weight' => count($stockAccountsFrozen),
			'accounts' => $stockAccountsFrozen,
			'canRecord' => $stockCanRecord,
			// L'URL vaut aussi pour l'état conforme : l'inventaire se corrige, et sans elle l'écran
			// deviendrait inatteignable une fois le point passé au vert.
			'url' => $stockCanRecord
				? \structure\StructureUi::urlConnected('/financialYear/inventory', $eStructure).'&id='.$eFinancialYear['id']
				: NULL,
		];

		// L'affectation du résultat de l'exercice précédent.
		//
		// Bloquant, et c'est assumé : clôturer un exercice qui traîne encore le résultat de l'année
		// d'avant produit un bilan faux, où le 12 côtoie le résultat de l'exercice qu'on est en
		// train de fermer. Le point porte donc une URL, sans quoi il serait une impasse.
		//
		// La sévérité suit le calendrier légal : l'assemblée doit se tenir dans les six mois de la
		// clôture de l'exercice précédent — la date de fin d'exercice, pas celle à laquelle le bilan
		// a été fait, qui ferait glisser le délai au profit des retardataires.
		$unallocatedResult = $data['unallocatedResult'];
		$allocationDeadline = $data['allocationDeadline'];
		$allocationLate = (\Clock::date() > $allocationDeadline);
		$allocationCanRecord = $data['allocationCanRecord'];

		// Sans résultat à affecter, pas de point du tout : ni reproche, ni conforme. Un compte 12
		// soldé l'est aussi quand il n'y avait rien à y mettre.
		if(round($data['allocationResult'], 2) !== 0.0) {

			$allocationUrl = $allocationCanRecord
				? \structure\StructureUi::urlConnected('/financialYear/allocation', $eStructure).'&id='.$eFinancialYear['id']
				: NULL;

			if($unallocatedResult === []) {

				// Conforme, et le point garde son URL : l'écran montre alors la répartition écrite, en
				// lecture seule, et sans le point il deviendrait inatteignable juste après avoir été
				// rempli. Une affectation passée ne se remodifie plus, elle se corrige au journal.
				$checks[] = [
					'key' => 'resultAllocation',
					'theme' => self::THEME_SETTLED,
					'phase' => self::PHASE_INVENTORY,
					'status' => self::STATUS_OK,
					'weight' => 0,
					'accounts' => [],
					'deadline' => $allocationDeadline,
					'canRecord' => $allocationCanRecord,
					'eFinancialYearPrevious' => $data['eFinancialYearPreviousForAllocation'],
					'url' => $allocationUrl,
				];

			} else if($allocationLate) {

				// Avant l'échéance, l'écran de clôture se tait : un résultat non affecté est l'état
				// normal de toute société de janvier à juin, et c'est la synthèse qui le rappelle.
				//
				// Et il ne bloque que si la saisie est encore possible. Sur un exercice dont le bilan
				// de clôture a été réalisé — déclôture comprise, reopen() ne réinitialise pas
				// closeDate — l'écran d'affectation refuse : un point bloquant y reprocherait sans
				// offrir d'endroit où agir, ce qui est l'impasse que testCheckShape() interdit.
				$checks[] = [
					'key' => 'resultAllocation',
					'theme' => self::THEME_SETTLED,
					'phase' => self::PHASE_INVENTORY,
					'status' => $allocationCanRecord ? self::STATUS_BLOCKING : self::STATUS_INFO,
					'weight' => count($unallocatedResult),
					'accounts' => $unallocatedResult,
					'deadline' => $allocationDeadline,
					'canRecord' => $allocationCanRecord,
					'eFinancialYearPrevious' => $data['eFinancialYearPreviousForAllocation'],
					'url' => $allocationUrl,
				];

			}

		}

		// Trois points à relire, sans état conforme : sans dépôt, sans salaire, ou sans autre charge ni
		// autre produit, il n'y a rien à relire.
		if($data['cOperationDeposit']->notEmpty()) {

			$checks[] = [
				'key' => 'deposit',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_RECONCILIATION,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				'cOperationDeposit' => $data['cOperationDeposit'],
				'balances' => self::withBalanceReconciliation($data['trialBalanceDeposit'], $data['cReconciliationDeposit'], $data['cFileDeposit'], FALSE),
			];

		}

		if($data['payroll'] !== NULL) {

			$salaryLabel = \account\AccountLabelLib::pad(\account\AccountSetting::EMPLOYEE_SALARY_CLASS);

			$checks[] = [
				'key' => 'payroll',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_RECONCILIATION,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				'payroll' => $data['payroll'],
				'salaryLabel' => $salaryLabel,
				'socialLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::EMPLOYEE_SOCIAL_CHARGE_CLASS),
				'balances' => self::withBalanceReconciliation($data['trialBalancePayroll'], $data['cReconciliationPayroll'], $data['cFilePayroll'], FALSE, $salaryLabel),
			];

		}

		// Depuis les exercices ouverts au 1er janvier 2025, cessions, quote-part de subvention et
		// pénalités sont de l'exploitation (règlement ANC 2022-06) : aucun de ces comptes n'est une
		// anomalie, le point les montre pour qu'un achat ou une vente rangé là par erreur se voie.
		$cOperationOtherResult = $data['cOperationOtherResult'];

		if($cOperationOtherResult->notEmpty()) {

			$checks[] = [
				'key' => 'otherResult',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_INVENTORY,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				'cOperationAccount' => $cOperationOtherResult,
				// Une structure redevable relit aussi ce qui porte une TVA : une indemnité qui ne fait
				// que réparer un dommage n'en porte pas, la vente d'une machine en porte.
				'isVatSplit' => ($data['hasVat'] and $eFinancialYear->isCashReceipts() === FALSE),
			];

		}

		// Depuis les exercices ouverts au 1er janvier 2025, ces comptes n'existent plus (règlement ANC
		// 2022-06, art. 27) : une écriture qui y reste se range sur un autre compte.
		$cOperationExceptionalClosed = $data['cOperationExceptionalClosed'];

		if($cOperationExceptionalClosed->notEmpty()) {

			$checks[] = [
				'key' => 'exceptionalResult',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_INVENTORY,
				'status' => self::STATUS_WATCH,
				'weight' => 0,
				'cOperationAccount' => $cOperationExceptionalClosed,
				'isVatSplit' => FALSE,
			];

		}

		// Les honoraires payés à un même bénéficiaire au-delà du seuil se déclarent (CGI, art. 240), sur les sommes
		// payées dans l'année civile (BOI-BIC-DECLA-30-70-20-20250212 § 160) : le point compte, par le relevé de chaque
		// année civile que l'exercice recoupe (`\fees\BeneficiaryLib::getByYear()`), les bénéficiaires au-delà du seuil,
		// ceux que les sommes mises de côté par le relevé y feraient passer, et les écritures sans tiers, et renvoie au
		// grand livre.
		if($data['fees'] !== []) {

			$checks[] = [
				'key' => 'fees',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_INVENTORY,
				'status' => self::STATUS_WATCH,
				'weight' => 0,
				'years' => $data['fees'],
			];

		}

		// Rien à rappeler sans écriture : un litige ou un dérogatoire que la structure n'a jamais
		// enregistré ne se devine pas depuis le journal.
		if($data['provisionRisks'] !== []) {

			$checks[] = [
				'key' => 'provisionRisks',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_INVENTORY,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				'accounts' => $data['provisionRisks'],
			];

		}

		if($data['provisionRegulated'] !== []) {

			$checks[] = [
				'key' => 'provisionRegulated',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_INVENTORY,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				'accounts' => $data['provisionRegulated'],
			];

		}

		// En entreprise individuelle seulement, getChecksData() ne lisant le compte 108 que là.
		if($data['ownerMovements'] !== []) {

			$checks[] = [
				'key' => 'ownerAccount',
				'theme' => self::THEME_COMPLETE,
				'phase' => self::PHASE_INVENTORY,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				'movements' => $data['ownerMovements'],
				'url' => $urlJournal.'/grand-livre?accountLabel='.\account\AccountSetting::OWNER_S_ACCOUNT_CLASS,
			];

		}

		// Quatrième point qui se confronte à une pièce extérieure, ici l'avis annuel de la MSA. Le
		// logiciel connaît la charge enregistrée, pas celle qui a été appelée : il montre, reçoit le
		// chiffre de l'avis et conclut.
		//
		// Le point paraît **même sans le moindre mouvement**, et c'est délibéré. Un exploitant paie des
		// cotisations tous les ans : un exercice qui porte des écritures mais aucune cotisation est
		// presque toujours une saisie oubliée, et c'est le cas où la clôture a le plus à dire. Se taire
		// faute de matière reviendrait à valider l'oubli — le contraire de ce qu'un contrôle fait.
		//
		// La garde porte donc sur l'exercice, pas sur les comptes : un exercice encore vierge n'a rien
		// à se reprocher, tout y est à saisir, et l'accuser d'un oubli n'aurait aucun sens.
		$socialBalances = $data['trialBalanceSocial'];

		if($socialBalances !== [] or $data['nOperation'] > 0) {

			$socialAmounts = self::getSocialAmounts($socialBalances);

			$checks[] = [
				'key' => 'social',
				'theme' => self::THEME_SETTLED,
				'phase' => self::PHASE_RECONCILIATION,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				// Une ligne par compte de cotisations, et non un total : la MSA appelle **par personne**,
				// chaque exploitant reçoit son avis, et une structure à trois associés tient trois
				// sous-comptes 646. Vérifié sur la structure de référence, dont les trois comptes portent
				// chacun 2 239,00 € et correspondent chacun à un avis distinct. Demander un seul montant
				// obligerait à additionner les avis de tête, et un écart ne dirait pas lequel est en cause.
				'balances' => self::withSocialReconciliation(
					$socialAmounts['charges'],
					$data['cReconciliationSocial'],
					$data['cFileSocial'],
					$data['socialDebtAccount'],
					$data['cAccountPlan']
				),
				// La dette envers la caisse et ce qui lui a été réglé restent globaux : le compte 431 ne
				// se ventile pas par personne, et rien ne permettrait de le répartir.
				'debt' => $socialAmounts['debt'],
				'paid' => $socialAmounts['paid'],
				'debtAccountLabel' => $data['socialDebtAccount']['accountLabel'] ?? '',
				// Le nombre d'avis attendus, qui n'est pas toujours le nombre de lignes. Mesuré sur les
				// bases de dev : sur un exercice donné, le nombre de comptes de cotisations mouvementés
				// égale le nombre d'associés partout où il y a des mouvements. Mais rien ne l'impose, et
				// une structure à plusieurs associés qui les tient sur un seul compte doit savoir qu'on
				// lui demande la somme de leurs avis. Seul celui d'un GAEC compte ici : une EARL n'y donne que ses
				// associés exploitants, pour le plafond de la DEP.
				'associates' => $eFinancialYear->isGaec() ? $eFinancialYear['associates'] : NULL,
				// Ce que l'UI doit savoir pour choisir entre deux discours : confronter des montants, ou
				// signaler qu'il n'y en a aucun. Le nombre d'écritures de l'exercice accompagne la
				// nuance : sans lui, l'écran ne saurait pas distinguer un oubli d'un exercice à peine
				// ouvert, alors que ces deux situations n'appellent pas la même phrase.
				'hasCharge' => ($socialAmounts['charges'] !== []),
				'hasEmployeeCharge' => ($data['trialBalanceEmployeeSocial'] !== []),
				'nOperation' => $data['nOperation'],
				// Les autres organismes sociaux des salariés, retraite complémentaire par exemple, ne
				// passent pas par l'avis de la MSA : leurs soldes se lisent à côté, sans rapprochement.
				'otherSocialAccounts' => $data['otherSocialAccounts'],
			];

		}

		// Comme le solde bancaire, le capital restant dû se confronte à une pièce extérieure : le
		// tableau d'amortissement de la banque. Une structure sans emprunt n'a pas ce point à passer.
		//
		// Le seul des quatre qui soit pluriel : un exercice peut porter neuf comptes 16, chacun avec
		// son tableau et son écart. Le rapprochement se fait donc ligne à ligne.
		$loanBalances = $data['trialBalanceLoan'];

		if($loanBalances !== []) {

			$loanBalances = self::withLoanReconciliation($loanBalances, $data['cReconciliationLoan'], $data['cFileLoan'], $data['loanInterestsAccount'], $data['cAccountPlan'], $data['loanInsuranceAccount']);
			$loanBalances = self::withLoanDebitCause($loanBalances, $data['eFinancialYearPreviousForAllocation']);
			$loanDebitAccounts = self::getLoanDebitAccounts($loanBalances);

			// Un emprunt débiteur bloque, sans « J'ai vérifié » : le bilan le présenterait en négatif au
			// passif, et rien d'autre que la saisie qui manque ne le rend juste (arbitrage du
			// 10/10/2026, statut B de la planche du lot emprunt débiteur). closeFinancialYear() porte le
			// même refus, par la même liste.
			$isLoanDebit = ($loanDebitAccounts !== [] and $eFinancialYear->isCashReceipts() === FALSE);

			// Un premier exercice tenu dans Ouvretaferme peut porter un report : la période qui le
			// précède se dit alors par ses dates, comme celle d'avant.
			$eFinancialYearPrevious = $data['eFinancialYearPreviousForAllocation']->empty()
				? new FinancialYear(FinancialYearLib::getPreviousFinancialYearDates($eFinancialYear))
				: $data['eFinancialYearPreviousForAllocation'];

			$checks[] = [
				'key' => 'loan',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_RECONCILIATION,
				'status' => $isLoanDebit ? self::STATUS_BLOCKING : self::STATUS_INFO,
				'weight' => $isLoanDebit ? count($loanDebitAccounts) : 0,
				'hasDebit' => $isLoanDebit,
				// Ce que le bloc d'un compte débiteur doit dire et proposer : l'exercice qui a reporté
				// le solde, la période dont le bilan de clôture le portait, que la structure ait tenu
				// cet exercice dans Ouvretaferme ou non, et le journal où se saisit un report.
				'eFinancialYearPrevious' => $eFinancialYearPrevious,
				'eFinancialYearBeforePrevious' => new FinancialYear(FinancialYearLib::getPreviousFinancialYearDates($eFinancialYearPrevious)),
				'eJournalCodeBilan' => $data['cJournalCodeBilan']->first() ?? new \journal\JournalCode(),
				'amount' => $data['trialBalanceLoanTotal'],
				'balances' => $loanBalances,
				'gapTotal' => self::getLoanGapTotal($loanBalances),
				// Ce que disent les échéanciers des emprunts, au niveau du point : un emprunt sur le 164 ne
				// rencontre jamais une ligne 1642xxxx, et un appariement compte à compte resterait muet.
				'loanSchedule' => $data['loanSchedule'],
				// Le numéro du compte d'assurance descend jusqu'au rendu, qui doit distinguer la ligne
				// d'assurance de celle des intérêts pour les mettre à jour à la saisie.
				'insuranceAccountLabel' => $data['loanInsuranceAccount']['accountLabel'] ?? '',
			];

		}

		// Le tableau d'amortissement donne aussi les intérêts de l'année, que le résultat porte en charges
		// financières. Un point à part et non une colonne de celui des emprunts : il s'enregistre et se
		// coche pour lui-même.
		if($data['trialBalanceLoanInterest'] !== []) {

			$checks[] = [
				'key' => 'loanInterest',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_RECONCILIATION,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				// Les intérêts de l'exercice selon les échéanciers, pour tout le point, comme au point des emprunts
				'loanSchedule' => $data['loanSchedule'],
			] + self::withLoanInterestReconciliation($data['trialBalanceLoanInterest'], $data['loanInterestTotal'], $data['cReconciliationLoanInterest'], $data['cFileLoan']);

		}

		// Les valeurs mobilières de placement se justifient par le relevé de fin d'année de la banque. Les
		// immobilisations financières (27) n'en ont pas : des parts sociales ou un prêt se prouvent par
		// un contrat.
		if($data['trialBalancePlacement'] !== []) {

			$balancesPlacement = self::withBalanceReconciliation($data['trialBalancePlacement'], $data['cReconciliationPlacement'], $data['cFilePlacement'], FALSE);

			$checks[] = [
				'key' => 'placement',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_RECONCILIATION,
				'status' => self::STATUS_INFO,
				'weight' => 0,
				'amount' => round(array_sum(array_column($balancesPlacement, 'amount')), 2),
				'balances' => $balancesPlacement,
			];

		}

		// Les groupes et la pesée d'un point ne se préparent que là où l'écran se rend
		// (`ClosingAccrualLib::getScreenData()`) : ils lisent le résultat de l'exercice, ce que ni
		// l'écriture ni la signature d'un point n'ont à payer. Un point qui ne passe aucune écriture
		// n'en a écrit aucune.
		return array_map(fn(array $check) => $check + ['groups' => [], 'weigh' => [], 'isWritten' => FALSE], $checks);

	}

	/**
	 * Le tableau du point des écritures sans pièce. Il sert dès qu'une écriture manque de pièce, quel
	 * que soit le statut que le point en tire (R-51).
	 */
	private static function getOperationsWithoutDocument(\structure\Structure $eStructure, FinancialYear $eFinancialYear, int $nOperationWithoutDocument): \Collection {

		if($nOperationWithoutDocument === 0) {
			return new \Collection();
		}

		$cOperationWithoutDocument = \journal\OperationLib::getMissingDocumentGroups($eStructure, $eFinancialYear, self::DOCUMENT_GROUPS);

		if($eStructure->acceptProof()) {
			\proof\OperationLib::fillOperations($cOperationWithoutDocument);
		}

		return $cOperationWithoutDocument;

	}

	/**
	 * Le point des opérations bancaires de l'exercice sans écriture, le même à la clôture au réel et au
	 * livre des recettes.
	 */
	private static function getBankCashflowCheck(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cCashflowBank, \Collection $cImportWaiting): array {

		$nCashflowWaiting = self::countCashflowWaiting($cCashflowBank);
		$cCashflowWaiting = $cCashflowBank->find(fn($eCashflow) => $eCashflow['nWaiting'] > 0);

		// L'écran des opérations montre un compte bancaire à la fois : le bouton ouvre le premier qui
		// attend, et le tableau du point mène à chacun des autres. Un import qui attend son compte
		// passe avant quand l'exercice a des opérations sans compte, puisque ce sont les siennes : son
		// bloc s'affiche au-dessus de l'écran, quel que soit le compte ouvert. Sans l'un ni l'autre,
		// l'écran n'a rien à montrer d'une opération sans compte, et le point ne mène nulle part.
		$cBankAccountWaiting = $cCashflowWaiting
			->find(fn($eCashflow) => $eCashflow['account']->notEmpty())
			->getColumnCollection('account');
		$hasCashflowWithoutAccount = $cCashflowWaiting->find(fn($eCashflow) => $eCashflow['account']->empty())->notEmpty();
		$cImportWaiting = $hasCashflowWithoutAccount ? $cImportWaiting : new \Collection();
		$hasUrl = ($nCashflowWaiting > 0 and ($cImportWaiting->notEmpty() or $cBankAccountWaiting->notEmpty()));
		$eBankAccountOpened = $cImportWaiting->empty() ? ($cBankAccountWaiting->first() ?? new \bank\BankAccount()) : new \bank\BankAccount();

		return [
			'key' => 'bankCashflow',
			'theme' => self::THEME_COMPLETE,
			'phase' => self::PHASE_ENTRY,
			'status' => $nCashflowWaiting > 0 ? self::STATUS_BLOCKING : self::STATUS_OK,
			'weight' => $nCashflowWaiting,
			'count' => $nCashflowWaiting,
			'cCashflow' => $cCashflowWaiting,
			'cImportWaiting' => $cImportWaiting,
			'url' => $hasUrl
				? new \bank\CashflowOmniboxUi()->getUrl($eStructure, [], [
					'status' => \bank\Cashflow::WAITING,
					'periodStart' => $eFinancialYear['startDate'],
					'periodEnd' => $eFinancialYear['endDate'],
				], [
					'bankAccount' => $eBankAccountOpened->empty() ? NULL : $eBankAccountOpened['id'],
				])
				: NULL,
		];

	}

	/**
	 * Le point des cahiers de caisse, le même à la clôture et à la refermeture : ce sont les deux gestes
	 * qui figent l'exercice et produisent ses archives.
	 */
	private static function getCashCheck(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $data): array {

		$cRegisterToClose = $data['cRegisterToClose'];
		$cCashToImport = $data['cCashToImport'];
		$nCashToImport = (int)array_sum($cCashToImport->getColumn('operations'));
		$hasCash = ($cRegisterToClose->notEmpty() or $cCashToImport->notEmpty());

		// Deux causes, deux endroits : on importe les opérations validées depuis le menu d'import,
		// mais on clôture un cahier depuis le cahier lui-même.
		$urlCash = $cCashToImport->notEmpty()
			? \structure\StructureUi::urlBase($eStructure).'/import/ventes:synthese'
			: \structure\StructureUi::urlCash(eStructure: $eStructure);

		return [
			'key' => 'cash',
			'theme' => self::THEME_COMPLETE,
			'phase' => self::PHASE_ENTRY,
			'status' => $hasCash ? self::STATUS_BLOCKING : self::STATUS_OK,
			'weight' => $nCashToImport + $cRegisterToClose->count(),
			'count' => $nCashToImport,
			'cRegisterToClose' => $cRegisterToClose,
			'cCashToImport' => $cCashToImport,
			'cRegister' => self::withCashState($data['cRegister'], $cRegisterToClose, $cCashToImport, $data['cashClosingBalances'], $eFinancialYear['endDate']),
			'url' => $hasCash ? $urlCash : NULL,
		];

	}

	/**
	 * Les opérations validées d'un cahier désactivé ne sont plus réclamées (`CashLib::whereForAccounting()`) : le point
	 * dit, sans bloquer, combien restent ainsi hors de la comptabilité de l'exercice, à la clôture comme à la
	 * refermeture (décidé le 2026-11-24).
	 */
	private static function getCashInactiveCheck(\Collection $cCashInactive): array {

		return [
			'key' => 'cashInactive',
			'theme' => self::THEME_COMPLETE,
			'phase' => self::PHASE_ENTRY,
			'status' => self::STATUS_INFO,
			'weight' => 0,
			'count' => (int)array_sum($cCashInactive->getColumn('operations')),
			'cCashInactive' => $cCashInactive,
		];

	}

	/**
	 * Les contrôles de la refermeture, dans la même forme que ceux de la clôture.
	 *
	 * La liste est plus courte : l'exercice a déjà été clôturé une fois, ses écritures de clôture
	 * existent, et seules les rouvertures qui ont déséquilibré quelque chose comptent.
	 */
	public static function getRecloseChecks(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $data): array {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);
		$checks = [];

		$membersAccount = $data['membersAccountValue'];
		$checks[] = [
			'key' => 'membersAccount',
			'theme' => self::THEME_SETTLED,
			'phase' => self::PHASE_ENTRY,
			'status' => $membersAccount !== 0.0 ? self::STATUS_BLOCKING : self::STATUS_OK,
			'weight' => $membersAccount !== 0.0 ? 1 : 0,
			// La refermeture pose la même question que la clôture sur d'autres comptes, mais pas sur
			// celui-ci : là elle demande de répartir un solde, ici de le solder. Le libellé en dépend.
			'isReclose' => TRUE,
			// getMembersAccountValue() rend du crédit moins débit, getBalanceLabel() attend l'inverse
			'amount' => $membersAccount !== 0.0 ? $membersAccount * -1 : NULL,
			'url' => $membersAccount !== 0.0 ? $urlJournal.'/balance?accountLabel='.\account\AccountSetting::OWNER_S_ACCOUNT_CLASS : NULL,
		];

		$waitingAccounts = $data['waitingAccounts'];
		$checks[] = [
			'key' => 'waitingAccount',
			'theme' => self::THEME_SETTLED,
			'phase' => self::PHASE_ENTRY,
			'status' => $waitingAccounts !== [] ? self::STATUS_BLOCKING : self::STATUS_OK,
			'weight' => count($waitingAccounts),

			'accounts' => $waitingAccounts,
			'url' => $waitingAccounts !== [] ? $urlJournal.'/grand-livre?accountLabel='.\account\AccountSetting::WAITING_ACCOUNT_CLASS : NULL,
		];

		$internalAccount = $data['internalAccount'];
		$checks[] = [
			'key' => 'internalAccount',
			'theme' => self::THEME_SETTLED,
			'phase' => self::PHASE_ENTRY,
			'status' => $internalAccount !== [] ? self::STATUS_BLOCKING : self::STATUS_OK,
			'weight' => count($internalAccount),

			'accounts' => $internalAccount,
			'url' => $internalAccount !== [] ? $urlJournal.'/grand-livre?accountLabel='.\account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS : NULL,
		];

		// Un cahier créé après la clôture peut porter des lignes datées dans l'exercice rouvert, et être désactivé avant
		// leur import
		if($data['hasCashRegister']) {

			$checks[] = self::getCashCheck($eStructure, $eFinancialYear, $data);

			if($data['cCashInactive']->notEmpty()) {
				$checks[] = self::getCashInactiveCheck($data['cCashInactive']);
			}

		}

		// Comme à la clôture : rien à contrôler au livre des recettes. checkReclose() y déclare déjà
		// la balance équilibrée pour ne pas bloquer ; afficher le point conforme reviendrait à
		// annoncer une vérification qui n'a pas eu lieu.
		if($eFinancialYear->isCashReceipts() === FALSE) {

			$isBalanced = $data['isBalanced'];
			$checks[] = [
				'key' => 'balance',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_ENTRY,
				'status' => $isBalanced ? self::STATUS_OK : self::STATUS_BLOCKING,
				'weight' => $isBalanced ? 0 : 1,

				'url' => $urlJournal.'/balance',
			];

		}

		if($data['debtTerm'] !== NULL) {
			$checks[] = self::getDebtBeyondOneYearCheck($eStructure, $eFinancialYear, $data['debtTerm']);
		}

		// La refermeture n'a pas de point des emprunts à comparer : elle ne dit que les comptes à
		// corriger, comme pour un compte d'attente. Pas au livre des recettes, où la clôture ne le
		// contrôle pas : l'afficher conforme annoncerait une vérification qui n'a pas eu lieu.
		if($eFinancialYear->isCashReceipts() === FALSE) {

			$loanDebitAccounts = $data['loanDebitAccounts'];
			$checks[] = [
				'key' => 'loanDebit',
				'theme' => self::THEME_BALANCE,
				'phase' => self::PHASE_ENTRY,
				'status' => $loanDebitAccounts !== [] ? self::STATUS_BLOCKING : self::STATUS_OK,
				'weight' => count($loanDebitAccounts),
				'accounts' => $loanDebitAccounts,
				'url' => $loanDebitAccounts !== [] ? $urlJournal.'/grand-livre?accountLabel='.\account\AccountSetting::LOANS_CLASS : NULL,
			];

		}

		// Même forme que les points de la clôture, que l'écran rend avec la même méthode
		return array_map(fn(array $check) => $check + ['groups' => [], 'weigh' => [], 'isWritten' => FALSE], $checks);

	}

	private static function getDebtBeyondOneYearCheck(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $debtTerm): array {

		return [
			'key' => 'debtBeyondOneYear',
			'theme' => self::THEME_BALANCE,
			'phase' => self::PHASE_ENTRY,
			'status' => $debtTerm['isOver'] ? self::STATUS_BLOCKING : self::STATUS_OK,
			'weight' => $debtTerm['isOver'] ? 1 : 0,
			'limit' => $debtTerm['limit'],
			'url' => \structure\StructureUi::urlOverview($eStructure, 'bilan', $eFinancialYear).'#overview-sheet-debt-label',
		];

	}

	/**
	 * Tout ce dont getChecks() a besoin, en une seule préparation.
	 *
	 * Elle vit ici et non dans la page parce que deux endroits en ont besoin : l'écran de clôture,
	 * qui l'affiche, et la bascule d'une coche « j'ai vérifié », qui doit refiger la signature du
	 * point sur des chiffres calculés côté serveur. Laisser le navigateur renvoyer la signature
	 * ferait enregistrer une vérification portant sur des montants déjà périmés.
	 *
	 * Rend aussi les collections d'immobilisations, que la vue réutilise pour « ce que la clôture
	 * écrira » : elles coûtent une simulation complète du plan d'amortissement, il n'est pas
	 * question de la refaire une seconde fois dans la page.
	 */
	public static function getChecksData(\structure\Structure $eStructure, FinancialYear $eFinancialYear): array {

			$accountsToSettle = [
				'membersAccount' => \journal\OperationLib::getMembersAccountValue($eFinancialYear),
				'waitingAccounts' => \journal\OperationLib::getWaitingAccountValues($eFinancialYear),
				'internalAccount' => \journal\OperationLib::getInternalTransferAccountValues($eFinancialYear),
			];

			if($accountsToSettle['membersAccount'] !== 0.0) {
				$accountsToSettle['cOperationMembersAccount'] = \financialYear\ClosingLib::getMembersAccountCloseOperation($eFinancialYear, '', $accountsToSettle['membersAccount']);
			}

			// Un groupe repris d'un FEC ne bloque pas la clôture : la règle du 2026-11-22 ne demande que
			// l'équilibre de l'ensemble importé, et le point de la balance juge l'exercice entier. Le groupe se
			// reconnaît à sa lettre, ou à la colonne import de ses lignes, que replaceHash() laisse en place
			// quand un rattachement le renomme en a, puis une dissociation en w. Une seule ligne importée
			// suffit, même quand un rattachement commun a fondu une saisie dans le groupe (choix du
			// 2026-11-22) : la saisie déséquilibrée fait bloquer la clôture par la balance de l'exercice, sauf
			// si un autre déséquilibre de l'exercice la compense.
			[$cOperationUnbalancedAll] = \journal\OperationLib::getUnbalanced(search: new \Search(['financialYear' => $eFinancialYear]));

			$hashesFecImport = [];

			foreach($cOperationUnbalancedAll as $eOperation) {
				if(str_ends_with($eOperation['hash'], \journal\JournalSetting::HASH_LETTER_FEC_IMPORT) or $eOperation['import']->notEmpty()) {
					$hashesFecImport[$eOperation['hash']] = TRUE;
				}
			}

			$cOperationUnbalanced = $cOperationUnbalancedAll->find(fn(\journal\Operation $eOperation) => isset($hashesFecImport[$eOperation['hash']]) === FALSE);

			if($eFinancialYear->isCashReceipts()) {

				$cAssetGrant = new \Collection();
				$cAsset = new \Collection();
				$cOperationMissingAsset = new \Collection();
				$cOperationPotentialAsset = new \Collection();
				$cOperationManualAmortization = new \Collection();
				$cOperationManualDepreciation = new \Collection();
				$cAssetResumed = new \Collection();
				$cAssetStarted = new \Collection();
				$cAssetDisposed = new \Collection();
				$hasAmortizationToWrite = FALSE;
				$hasDepreciationToWrite = FALSE;
				$brutDiscrepancies = [];
				$grantDiscrepancies = [];
				$amortizationDiscrepancies = [];
				$orphanExcessBalance = 0.0;
				$cAssetExcessMissing = new \Collection();
				$disposalReconciliation = \asset\AssetLib::getDisposalReconciliation($eFinancialYear);

			} else {

				$cAssetGrant = \asset\AssetLib::getGrantsByFinancialYear($eFinancialYear);
				\asset\AmortizationLib::simulateGrants($eFinancialYear, $cAssetGrant);
				foreach($cAssetGrant as &$eAsset) {
					$eAsset['isAmortizationMissing'] = \asset\AmortizationLib::hasAmortizationMissing($eAsset);
				}

				$cAsset = \asset\AssetLib::getAssetsByFinancialYear($eFinancialYear);
				\asset\AmortizationLib::simulate($eFinancialYear, $cAsset);

				$cAssetDisposed = new \Collection();

				foreach($cAsset as &$eAsset) {

					$eAsset['table'] = \asset\AmortizationLib::computeTable($eAsset);

					// Rebut et perte sortent sous le statut SCRAPPED : les écarter laissait leur valeur nette,
					// passée en charge au 657, hors du résultat annoncé.
					if(
						in_array($eAsset['status'], [\asset\Asset::SOLD, \asset\Asset::SCRAPPED]) and
						$eAsset['endedDate'] >= $eFinancialYear['startDate'] and
						$eAsset['endedDate'] <= $eFinancialYear['endDate']
					) {

						// La valeur nette de la fiche relue après la sortie : le cumul qu'elle retranche est celui
						// que dispose() a soldé au 28x, la dépréciation celle qu'il a reprise au 78.
						$eAsset['disposalNetValue'] = \asset\AssetLib::getNetValue($eAsset);

						// Une sortie sans contrepartie n'a pas de prix : le résultat est la valeur nette perdue.
						$eAsset['disposalResult'] = round((float)($eAsset['amountSold'] ?? 0) - $eAsset['disposalNetValue'], 2);

						$cAssetDisposed->append($eAsset);

					}

				}

				$cOperationMissingAsset = \journal\OperationLib::getWithoutAsset($eFinancialYear);
				$cOperationPotentialAsset = \journal\OperationLib::getPotentialAssets($eFinancialYear);
				$cOperationManualAmortization = \journal\OperationLib::getAmortizationWithoutAsset($eFinancialYear);
				$cOperationManualDepreciation = \journal\OperationLib::getDepreciationWithoutAsset($eFinancialYear);
				$hasDepreciationToWrite = \asset\DepreciationLib::hasSomethingToWrite($eFinancialYear);
				$cAssetResumed = \asset\AssetLib::getResumedWithRemainder();
				$cAssetStarted = \asset\AssetLib::getStartedBeforeFirstFinancialYear();
				// Ce que la clôture écrira vraiment, et non le simple fait d'avoir des fiches : simulate()
				// vient de poser sur chacune les écritures qu'elle produira, vides quand aucune période
				// du plan ne tombe sur cet exercice — le cas d'une fiche reprise plus tard, ou mise en
				// service après. C'est la donnée qu'affiche « Ce que la clôture écrira pour vous ».
				// find() et non filter(), qui viderait les collections encore utilisées pour l'affichage.
				$hasAmortizationToWrite = (
					$cAsset->find(fn($eAsset) => $eAsset['operations']->notEmpty())->notEmpty()
					or $cAssetGrant->find(fn($eAsset) => $eAsset['operations']->notEmpty())->notEmpty()
				);
				$brutDiscrepancies = \asset\AssetLib::getBrutDiscrepancies($eFinancialYear, $cAsset);
				$grantDiscrepancies = \asset\AssetLib::getGrantBrutDiscrepancies($eFinancialYear);
				$amortizationDiscrepancies = \asset\AssetLib::getAmortizationDiscrepancies($eFinancialYear);
				$orphanExcessBalance = \asset\AssetLib::getOrphanExcessBalance($eFinancialYear);
				$cAssetExcessMissing = \asset\AmortizationLib::getExcessMissing($eFinancialYear, $cAsset);
				$disposalReconciliation = \asset\AssetLib::getDisposalReconciliation($eFinancialYear);

			}

			$nOperationWithoutDocument = \journal\OperationLib::countMissingDocuments($eStructure, $eFinancialYear);

			$cOperationWithoutDocument = self::getOperationsWithoutDocument($eStructure, $eFinancialYear, $nOperationWithoutDocument);
			$eFinancialYear['cImport'] = \financialYear\ImportLib::getByFinancialYear($eFinancialYear);
			$eFinancialYear['cAssetDisposed'] = $cAssetDisposed;
			$eFinancialYear['disposalResult'] = round($cAssetDisposed->sum('disposalResult'), 2);

			// Les comptes soldés sont retirés de chacune de ces listes : une ligne à 0,00 € n'apporte
			// rien à un rapprochement avec une pièce extérieure. Les totaux n'en bougent pas.
			$search = new \Search(['accountLabel' => \account\AccountSetting::BANK_ACCOUNT_CLASS, 'precision' => 8]);
			$eFinancialYear['trialBalanceBank'] = \financialYear\ClosingLib::removeNullBalances(\journal\TrialBalanceLib::extractByAccounts($search, $eFinancialYear));
			$eFinancialYear['trialBalanceBankTotal'] = round(array_sum(array_map(fn($balance) => $balance['debit'] - $balance['credit'], $eFinancialYear['trialBalanceBank'])), 2);
			// Les opérations bancaires de l'exercice, par compte bancaire : le point des opérations sans
			// écriture les compte, et le rapprochement du solde en tire ce que chaque 512 porterait une
			// fois elles enregistrées. Le livre des recettes n'a pas de 512, la requête n'y servirait pas.
			$eFinancialYear['cCashflowBank'] = $eFinancialYear->isCashReceipts() ? new \Collection() : \bank\CashflowLib::getWaitingByAccount($eFinancialYear);
			// Un import resté sans compte bancaire tient ses opérations hors de tout compte, et c'est l'écran
			// des opérations qui porte le geste qui le termine : le point y renvoie plutôt qu'à un compte.
			$eFinancialYear['cImportWaiting'] = $eFinancialYear['cCashflowBank']->notEmpty() ? \bank\ImportLib::getWaitingImports() : new \Collection();
			// Les comptes bancaires du menu, qui donnent leur nom au 512 qu'ils portent, opérations ou non.
			$eFinancialYear['cBankAccount'] = $eFinancialYear->isCashReceipts() ? new \Collection() : \bank\BankAccountLib::getList();

			// Les comptes d'intérêts et d'assurance déjà mouvementés : la régularisation doit écrire sur
			// ceux que la structure tient, et non sur les racines, qu'elle n'a peut-être jamais ouvertes.
			$eFinancialYear['trialBalanceLoanInterests'] = \journal\TrialBalanceLib::extractByAccounts(
				new \Search(['accountLabel' => \account\AccountSetting::CHARGE_BANK_INTERESTS_ACCOUNT_CLASS, 'precision' => 8]),
				$eFinancialYear
			);
			$eFinancialYear['trialBalanceLoanInsurance'] = \journal\TrialBalanceLib::extractByAccounts(
				new \Search(['accountLabel' => \account\AccountSetting::CHARGE_INSURANCE_ACCOUNT_CLASS, 'precision' => 8]),
				$eFinancialYear
			);

			// Les à-nouveaux ne se lisent que s'il y a un emprunt : sans lui, la requête ne servirait à rien.
			$trialBalanceLoan = self::getLoanBalances($eFinancialYear);
			$eFinancialYear['trialBalanceLoan'] = \financialYear\ClosingLib::removeNullBalances(($trialBalanceLoan === [])
				? []
				: \journal\TrialBalanceLib::fillOpening($trialBalanceLoan, self::getLoanSearch(), $eFinancialYear));
			$eFinancialYear['trialBalanceLoanTotal'] = round(array_sum(array_map(fn($balance) => $balance['debit'] - $balance['credit'], $eFinancialYear['trialBalanceLoan'])), 2);

			$search = new \Search(['accountLabel' => \account\AccountSetting::VAT_CLASS, 'precision' => 8]);
			$eFinancialYear['trialBalanceVat'] = \financialYear\ClosingLib::removeNullBalances(\journal\TrialBalanceLib::extractByAccounts($search, $eFinancialYear));

			// La charge de l'année et la dette envers la caisse se lisent ensemble : c'est leur
			// rapprochement que l'avis MSA permet de faire. La part salariale en est retirée.
			$eFinancialYear['trialBalanceSocial'] = \financialYear\ClosingLib::removeNullBalances(\financialYear\ClosingLib::mergeSocialBalances(
				\journal\TrialBalanceLib::extractByAccounts(
					new \Search(['accountLabel' => \account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS, 'precision' => 8]),
					$eFinancialYear
				),
				\journal\TrialBalanceLib::extractByAccounts(
					new \Search(['accountLabel' => \account\AccountSetting::MSA_CLASS, 'precision' => 8]),
					$eFinancialYear
				)
			));

			// Le compte des salariés n'entre pas dans le rapprochement : il ne sert qu'à dire où sont
			// allées les cotisations de l'exploitant quand le 646 reste vide, passées en 645 par erreur.
			$eFinancialYear['trialBalanceEmployeeSocial'] = \financialYear\ClosingLib::removeNullBalances(\journal\TrialBalanceLib::extractByAccounts(
				new \Search(['accountLabel' => \account\AccountSetting::EMPLOYEE_SOCIAL_CHARGE_CLASS, 'precision' => 8]),
				$eFinancialYear
			));

			// Ce que les pièces extérieures disent, et les pièces elles-mêmes. Deux requêtes par point
			// et pas une par compte : un exercice peut porter neuf emprunts.
			$eFinancialYear['cReconciliationSocial'] = \financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_SOCIAL);
			$eFinancialYear['cReconciliationLoan'] = \financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_LOAN);
			// Une pièce par compte de cotisations : chaque exploitant dépose son propre avis.
			$eFinancialYear['cFileSocial'] = \financialYear\FileLib::getByTypeAll($eFinancialYear, \financialYear\FileLib::TYPE_SOCIAL);
			$eFinancialYear['cFileLoan'] = \financialYear\FileLib::getByTypeAll($eFinancialYear, \financialYear\FileLib::TYPE_LOAN);
			$eFinancialYear['cReconciliationBank'] = \financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_BANK);
			// Un relevé par compte 512, comme un tableau par emprunt.
			$eFinancialYear['cFileBank'] = \financialYear\FileLib::getByTypeAll($eFinancialYear, \financialYear\FileLib::TYPE_BANK);
			$eFinancialYear['cReconciliationVat'] = \financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_VAT);
			// Les intérêts n'ont pas de pièce à eux : ils se lisent sur le tableau déjà déposé pour l'emprunt.
			$eFinancialYear['cReconciliationLoanInterest'] = \financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_LOAN_INTEREST);
			$eFinancialYear['cReconciliationAssociateAccount'] = \financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_ASSOCIATE_ACCOUNT);
			$eFinancialYear['cFileAssociateAccount'] = \financialYear\FileLib::getByTypeAll($eFinancialYear, \financialYear\FileLib::TYPE_ASSOCIATE_ACCOUNT);
			$eFinancialYear['cReconciliationDeposit'] = \financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_DEPOSIT);
			$eFinancialYear['cFileDeposit'] = \financialYear\FileLib::getByTypeAll($eFinancialYear, \financialYear\FileLib::TYPE_DEPOSIT);
			$eFinancialYear['cReconciliationPayroll'] = \financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_PAYROLL);
			$eFinancialYear['cFilePayroll'] = \financialYear\FileLib::getByTypeAll($eFinancialYear, \financialYear\FileLib::TYPE_PAYROLL);
			$eFinancialYear['cReconciliationPlacement'] = \financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_PLACEMENT);
			$eFinancialYear['cFilePlacement'] = \financialYear\FileLib::getByTypeAll($eFinancialYear, \financialYear\FileLib::TYPE_PLACEMENT);
			// Les FNP et FAE passées par la clôture : la ligne ne porte que le hash du groupe, et c'est
			// le groupe qui se montre, relu au journal, puisque les candidates ont pu bouger depuis.
			$eFinancialYear['cReconciliationAccrual'] = \financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_ACCRUAL);
			$accrualHash = \financialYear\ReconciliationLib::getEntryHash($eFinancialYear['cReconciliationAccrual']);
			$eFinancialYear['cOperationAccrual'] = ($accrualHash === NULL) ? new \Collection() : \journal\OperationLib::getByHash($accrualHash);
			$eFinancialYear['eJournalCodeAccrual'] = \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_REVERSABLE);
			// Les CCA et PCA de même, plus les reports de l'exercice, qui en sont la mémoire.
			$eFinancialYear['cReconciliationDeferral'] = \financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_DEFERRAL);
			$deferralHash = \financialYear\ReconciliationLib::getEntryHash($eFinancialYear['cReconciliationDeferral']);
			$eFinancialYear['cOperationDeferral'] = ($deferralHash === NULL) ? new \Collection() : \journal\OperationLib::getByHash($deferralHash);
			$eFinancialYear['cDeferralWritten'] = \journal\DeferralLib::getByFinancialYear($eFinancialYear);
			if(\account\SaleBreakdownLib::isRequired($eFinancialYear) and $eFinancialYear->isCashReceipts() === FALSE) {
				$eFinancialYear['cReconciliationSaleBreakdown'] = \financialYear\ReconciliationLib::getByCheck($eFinancialYear, \financialYear\ReconciliationLib::CHECK_SALE_BREAKDOWN);
				$saleBreakdownHash = \financialYear\ReconciliationLib::getEntryHash($eFinancialYear['cReconciliationSaleBreakdown']);
				$eFinancialYear['cOperationSaleBreakdown'] = ($saleBreakdownHash === NULL) ? new \Collection() : \journal\OperationLib::getByHash($saleBreakdownHash);
				$eFinancialYear['trialBalanceSaleBreakdown'] = \journal\TrialBalanceLib::extractByAccounts(
					new \Search(['accountLabel' => \account\AccountSetting::PRODUCT_FINISHED_ACCOUNT_CLASS, 'precision' => 8]),
					$eFinancialYear
				);
			} else {
				$eFinancialYear['cReconciliationSaleBreakdown'] = NULL;
				$eFinancialYear['cOperationSaleBreakdown'] = new \Collection();
				$eFinancialYear['trialBalanceSaleBreakdown'] = NULL;
			}
			// Une seule déclaration, mais rangée comme les autres pièces : la même colonne d'écran la
			// dépose et la relit, et getByTypeAll rend une collection indexée par référence.
			$eFinancialYear['cFileVat'] = \financialYear\FileLib::getByTypeAll($eFinancialYear, \financialYear\FileLib::TYPE_VAT);
			// L'assujettissement tel que l'exercice l'a vécu, changement d'avis en cours d'année
			// compris : c'est la fonction que le livre journal emploie déjà pour la même question.
			$eFinancialYear['hasVat'] = \financialYear\FinancialYearLib::getHasVatByFinancialYear($eStructure, $eFinancialYear);
			$eFinancialYear['vatCerfa'] = \vat\DeclarationLib::getCerfa($eFinancialYear);
			// La déclaration menée à son terme, quand il y en a une : elle seule dit ce que l'exploitant
			// a décidé de son crédit, reporté ou remboursé.
			$eFinancialYear['eVatDeclaration'] = \financialYear\ClosingLib::getVatDeclaration($eFinancialYear);

			// Les comptes que la régularisation d'un écart mouvementerait, résolus une fois au plan :
			// l'écriture proposée nomme des comptes réels, et non les racines de la nomenclature, qui
			// ne sont pas des comptes sur lesquels on écrit.
			$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

			$eFinancialYear['cAccountPlan'] = $cAccount;
			// Le compte de la caisse, unique : c'est la contrepartie de toutes les régularisations de
			// cotisations, quel que soit l'exploitant dont l'avis est en cause.
			$eFinancialYear['socialDebtAccount'] = \financialYear\ClosingLib::findMovedAccount($cAccount, $eFinancialYear['trialBalanceSocial'], \account\AccountSetting::MSA_CLASS);
			$eFinancialYear['loanInterestsAccount'] = \financialYear\ClosingLib::findMovedAccount($cAccount, $eFinancialYear['trialBalanceLoanInterests'], (string)\account\AccountSetting::CHARGE_BANK_INTERESTS_ACCOUNT_CLASS);
			$eFinancialYear['loanInsuranceAccount'] = \financialYear\ClosingLib::findMovedAccount($cAccount, $eFinancialYear['trialBalanceLoanInsurance'], (string)\account\AccountSetting::CHARGE_INSURANCE_ACCOUNT_CLASS);

			$eFinancialYear['isBalanced'] = \journal\TrialBalanceLib::isBalanced($eFinancialYear);

			// Cahiers de caisse
			$eFinancialYear['cRegisterToClose'] = \financialYear\ClosingLib::getRegistersToClose($eFinancialYear);
			$eFinancialYear['cCashToImport'] = \financialYear\ClosingLib::getCashToImport($eFinancialYear);
			$eFinancialYear['cRegister'] = \cash\RegisterLib::getAll();
			$eFinancialYear['cashClosingBalances'] = \financialYear\ClosingLib::getCashClosingBalances($eFinancialYear['cRegister'], $eFinancialYear['endDate']);

			// Le nombre d'écritures de l'exercice : il ne sert pas à un verdict, mais à distinguer un
			// exercice où l'on a oublié de saisir quelque chose d'un exercice qu'on vient d'ouvrir.
			$eFinancialYear['nOperation'] = \journal\OperationLib::countByFinancialYear($eFinancialYear);

			// Comptes courants d'associés
			$eFinancialYear['associateAccounts'] = \journal\OperationLib::getAssociateAccounts($eFinancialYear);

			foreach($eFinancialYear['associateAccounts'] as $eOperationAccount) {
				$eOperationAccount['associateBars'] = self::getAssociateBars($eFinancialYear, $eOperationAccount['debitMaxByMonth'], $eOperationAccount['endByMonth']);
			}

			// Pas de garde sur le mode ni sur le régime : c'est la donnée qui gouverne ce point.
			// Un exercice sans compte de classe 3 n'en verra rien, et c'est le cas de tous les
			// livres des recettes (mesuré : les 377 écritures de stock de la copie de production
			// sont toutes en comptabilité complète) comme de la plupart des micro-BA, qui n'ont
			// pas de bilan. Une condition de régime aurait en plus tu le point à qui tient un
			// stock volontairement, pour sa gestion.
			$stockAccounts = \journal\OperationLib::getStockAccounts($eFinancialYear);

			// Les tiers anciens se lisent au dernier jour, comme la balance : la liste est vide porte close.
			$overdueThirdParties = \journal\ThirdPartyBalanceLib::getOverdue($eFinancialYear, $eFinancialYear['endDate']);

			// Les souscriptions d'abonnement, que les deux étapes lisent sous la même condition : une lecture pour les deux
			// (`ClosingAccrualLib::getPassSales()`), aucune quand aucune ne les lit
			$passSales = ($eFinancialYear->isAccrualEnabled() or \financialYear\ClosingDeferralLib::acceptCashPasses($eFinancialYear))
				? \financialYear\ClosingAccrualLib::getPassSales($eStructure, $eFinancialYear)
				: NULL;

			// Les FNP et FAE que l'engagement sait proposer, aux comptes que l'import écrirait, ou en
			// trésorerie les pièces encore dues au dernier jour : la liste est vide porte close.
			['candidates' => $accrualCandidates, 'excluded' => $accrualExcluded] = \financialYear\ClosingAccrualLib::getCandidatesWithExcluded($eStructure, $eFinancialYear, $cAccount, $passSales);
			['candidates' => $deferralCandidates, 'excluded' => $deferralExcluded] = \financialYear\ClosingDeferralLib::getCandidatesWithExcluded($eStructure, $eFinancialYear, $cAccount, $passSales);

			// Le résultat de l'exercice précédent, tant qu'il n'a pas rejoint sa destination. Lu sur
			// le solde du compte 12 et non sur nos propres lignes d'affectation : les exercices
			// ouverts avant cet écran, les imports FEC et les écritures passées à la main n'en ont
			// aucune et sont pourtant affectés.
			$unallocatedResult = \journal\OperationLib::getUnallocatedResultValues($eFinancialYear);

			$eFinancialYearPreviousForAllocation = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

			$allocationDeadline = ResultAllocationLib::getDeadline($eFinancialYear);

			// Le résultat de l'exercice précédent : sans lui, un compte 12 soldé ne prouve rien. Il
			// l'est aussi quand il n'y avait rien à affecter, et annoncer « c'est fait » à qui n'avait
			// rien à faire ferait passer une absence de matière pour une vérification.
			$allocationResult = ResultAllocationLib::getResult($eFinancialYear, $eFinancialYearPreviousForAllocation);

			// L'écran refuse un exercice dont le bilan de clôture a été réalisé, déclôture comprise :
			// reopen() ne réinitialise pas closeDate. Le point garderait sinon une URL vers une page
			// fermée, ce qui est une impasse.
			$allocationCanRecord = $eFinancialYear->acceptAllocation();

			// Une seule balance de l'exercice, au compte près, d'où chaque point tire ses classes : une
			// extraction parcourt toutes les écritures de l'exercice, quelle que soit la classe demandée.
			$trialBalance = \journal\TrialBalanceLib::extractByAccounts(new \Search(['precision' => 8]), $eFinancialYear);

			// La caisse se lit au jour du comptage : aujourd'hui tant que l'exercice court, sa fin ensuite.
			// C'est ce chiffre que les espèces comptées doivent retrouver, et les ventes se lisent au même
			// jour pour que la part de la caisse ait un sens.
			$cashDate = $eFinancialYear->getBalanceDate();
			$trialBalanceCash = ($cashDate === $eFinancialYear['endDate'])
				? $trialBalance
				: \journal\TrialBalanceLib::extractByAccounts(new \Search(['precision' => 8, 'endDate' => $cashDate]), $eFinancialYear);

			$cashBalance = self::sumBalances(self::filterBalances($trialBalanceCash, \account\AccountSetting::CASH_ACCOUNT_CLASS));
			$cashSales = -1 * self::sumBalances(self::filterBalances($trialBalanceCash, \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS));

			// Le solde des cahiers au même jour, lu seulement quand le point se déclenche. L'exercice
			// terminé, c'est le solde de clôture déjà lu pour le point des cahiers.
			$cashCountBalances = [];

			if(self::isCashHigh($cashBalance, $cashSales)) {

				if($eFinancialYear->isClosingSimulation()) {

					$cashCountUntil = \cash\CashLib::getBalanceUntil($eFinancialYear['cRegister'], $cashDate);
					$cashCountDrafts = \cash\CashLib::getDraftUntil($eFinancialYear['cRegister'], $cashDate);

					foreach($eFinancialYear['cRegister'] as $eRegister) {
						$cashCountBalances[$eRegister['id']] = round($cashCountUntil[$eRegister['id']] + $cashCountDrafts[$eRegister['id']], 2);
					}

				} else {
					$cashCountBalances = $eFinancialYear['cashClosingBalances'];
				}

			}

			// Les intitulés du plan de l'exercice, pour nommer un compte qu'aucun tiers ne porte.
			$accountLabels = \account\AccountLib::getLabels($eStructure, $eFinancialYear);

			$balanceSheetModel = \overview\BalanceSheetModelLib::getModel($eFinancialYear);

			[$abnormalBalances, $abnormalFrozen] = ($eFinancialYear->isCashReceipts() or $balanceSheetModel === NULL)
				? [NULL, NULL]
				: self::getAbnormalBalances($eFinancialYear, $eFinancialYearPreviousForAllocation, $balanceSheetModel, $accountLabels);

			$capitalUncalled = ($eFinancialYear->isCashReceipts() or $eFinancialYear->isIndividual())
				? NULL
				: self::getCreditBalances(self::filterBalances($trialBalance, \account\AccountSetting::CAPITAL_UNCALLED_CLASS, \account\AccountSetting::SHAREHOLDERS_UNCALLED_CAPITAL_CLASS));

			$equityHalfCapital = self::getEquityHalfCapital($eFinancialYear, $balanceSheetModel, $trialBalance);

			$cAssetInProgress = $eFinancialYear->isCashReceipts()
				? new \Collection()
				: \asset\AssetLib::getWaitingOlderThan($eFinancialYear, self::ASSET_IN_PROGRESS_MONTHS);

			$cOperationOtherResult = \journal\OperationLib::getTotalsByAccount($eFinancialYear, [
				\account\AccountSetting::CHARGE_OTHER_ACCOUNT_CLASS,
				\account\AccountSetting::CHARGE_EXCEPTIONAL_ACCOUNT_CLASS,
				\account\AccountSetting::PRODUCT_OTHER_ACCOUNT_CLASS,
				\account\AccountSetting::PRODUCT_EXCEPTIONAL_ACCOUNT_CLASS,
			]);

			foreach($cOperationOtherResult as $eOperation) {
				$eOperation['description'] = \account\AccountLib::findLabel($accountLabels, $eOperation['accountLabel']);
			}

			// Les comptes que le règlement ANC 2022-06 retire du plan ont leur propre point sur un exercice
			// ouvert depuis le 1er janvier 2025 : la même lecture, répartie entre les deux.
			if($eFinancialYear->hasExceptionalClassesClosed()) {

				$exceptionalClosedClasses = array_merge(\account\AccountSetting::EXCEPTIONAL_CLASSES_CLOSED, \account\AccountSetting::EXCEPTIONAL_PRODUCT_CLASSES_CLOSED);
				$isExceptionalClosed = fn($eOperation) => array_any($exceptionalClosedClasses, fn($class) => str_starts_with($eOperation['accountLabel'], $class));

				$cOperationExceptionalClosed = $cOperationOtherResult->find($isExceptionalClosed);
				$cOperationOtherResult = $cOperationOtherResult->find(fn($eOperation) => $isExceptionalClosed($eOperation) === FALSE);

			} else {
				$cOperationExceptionalClosed = new \Collection();
			}

			$fees = self::getFees($eFinancialYear);

			// Le livre des recettes ne tient ni provision ni registre, et le micro ne porte pas de
			// provision réglementée.
			$provisions = $eFinancialYear->isCashReceipts()
				? []
				: self::getProvisions($eFinancialYear, [\account\AccountSetting::PROVISION_CLASS, \account\AccountSetting::REGULATED_PROVISIONS_CLASS], $accountLabels);

			$provisionRisks = array_values(array_filter($provisions, fn(array $provision) => str_starts_with($provision['accountLabel'], (string)\account\AccountSetting::PROVISION_CLASS)));

			$provisionRegulated = $eFinancialYear->isMicro()
				? []
				: array_values(array_filter($provisions, fn(array $provision) => str_starts_with($provision['accountLabel'], (string)\account\AccountSetting::REGULATED_PROVISIONS_CLASS)));

			$cAssetOnRegister = $eFinancialYear->isCashReceipts()
				? new \Collection()
				: \asset\AssetLib::getOnRegister($eFinancialYear);

			$periodicCharges = self::getPeriodicCharges(
				\journal\OperationLib::getTotalsByAccountAndMonth($eFinancialYear, \account\AccountSetting::PERIODIC_CHARGE_CLASSES),
				$eFinancialYear,
				$accountLabels
			);

			$privateShare = $eFinancialYear->isCashReceipts()
				? NULL
				: self::getPrivateShareData($eFinancialYear, $eFinancialYearPreviousForAllocation, self::filterBalances($trialBalance, ...\account\AccountSetting::PRIVATE_SHARE_CHARGE_CLASSES));

			// Un exercice entamé se comparerait à une année pleine, et un précédent tenu au livre des
			// recettes range ses charges autrement.
			$previousVariations = (
				$eFinancialYear->isEnded() and
				$eFinancialYearPreviousForAllocation->notEmpty() and
				$eFinancialYearPreviousForAllocation->isCashReceipts() === $eFinancialYear->isCashReceipts()
			)
				? self::getPreviousVariations(
					\journal\OperationLib::getTotalsByAccount($eFinancialYear, self::PREVIOUS_VARIATION_CLASSES),
					\journal\OperationLib::getTotalsByAccount($eFinancialYearPreviousForAllocation, self::PREVIOUS_VARIATION_CLASSES),
					$eFinancialYear,
					$eFinancialYearPreviousForAllocation,
					$accountLabels
				)
				: NULL;

			$cOperationAssetSupplier = $eFinancialYear->isCashReceipts()
				? new \Collection()
				: \journal\OperationLib::getAssetPurchasesOnSupplier($eFinancialYear);

			$ownerMovements = $eFinancialYear->isIndividual()
				? self::getOwnerMovements(\journal\OperationLib::getOwnerMovements($eFinancialYear), \journal\OperationLib::countOwnerMovements($eFinancialYear), $accountLabels)
				: [];

			// Le libellé vient du plan, du compte le plus précis qu'il nomme : le plan ne nomme pas chaque
			// sous-compte.
			$otherThirdPartyAccounts = $eFinancialYear->isCashReceipts()
				? []
				: \journal\OperationLib::getOtherThirdPartyValues($eFinancialYear);

			foreach($otherThirdPartyAccounts as $accountLabel => $account) {
				$otherThirdPartyAccounts[$accountLabel]['description'] = \account\AccountLib::findLabel($accountLabels, $account['accountLabel']);
			}

		return [
			'cFinancialYearPreviousOpen' => FinancialYearLib::getPreviousNotClosed($eFinancialYear),
			'unallocatedResult' => $unallocatedResult,
			'allocationDeadline' => $allocationDeadline,
			'allocationResult' => $allocationResult,
			'eFinancialYearPreviousForAllocation' => $eFinancialYearPreviousForAllocation,
			'allocationCanRecord' => $allocationCanRecord,
			'nOperationWithoutDocument' => $nOperationWithoutDocument,
			'cOperationWithoutDocument' => $cOperationWithoutDocument,
			'nOperationUnbalanced' => $cOperationUnbalanced->count(),
			'nOperationUnbalancedFecImport' => count($hashesFecImport),
			'nOperationVatRate' => $eFinancialYear['hasVat'] ? \journal\OperationLib::countVatRateToCheck($eStructure, $eFinancialYear) : 0,
			'fuelFullyDeducted' => $eFinancialYear['hasVat'] ? \journal\OperationLib::getFuelFullyDeducted($eStructure, $eFinancialYear) : NULL,
			'proofMissingCumul' => \proof\WithoutProofLib::getCumul($eFinancialYear),
			'proofMissingThreshold' => $eStructure->conf(\account\Configuration::class)['proofMissingThreshold'],
			'membersAccount' => $accountsToSettle['membersAccount'],
			'waitingAccounts' => $accountsToSettle['waitingAccounts'],
			'internalAccount' => $accountsToSettle['internalAccount'],
			'hasCashRegister' => \cash\RegisterLib::getAll()->notEmpty(),
			'nAccrualDocumentToImport' => $eFinancialYear->isAccrualEnabled() ? \preaccounting\ResumeLib::countAccrualDocumentsToImport($eStructure, $eFinancialYear) : 0,
			'nPassWalletDebitToImport' => $eFinancialYear->isCashReceipts() ? 0 : \preaccounting\ResumeLib::countPassWalletDebitsToImport($eStructure, $eFinancialYear),
			'nOperation' => $eFinancialYear['nOperation'],
			'cRegisterToClose' => $eFinancialYear['cRegisterToClose'],
			'cCashToImport' => $eFinancialYear['cCashToImport'],
			'cCashInactive' => \cash\CashLib::countWaitingAccountingImport($eFinancialYear['startDate'], $eFinancialYear['endDate'], \cash\Register::INACTIVE),
			'cRegister' => $eFinancialYear['cRegister'],
			'cashClosingBalances' => $eFinancialYear['cashClosingBalances'],
			'isBalanced' => $eFinancialYear['isBalanced'],
			'debtTerm' => \overview\BalanceSheetModelLib::getDebtTermCheck($eFinancialYear),
			'trialBalanceBank' => $eFinancialYear['trialBalanceBank'],
			'trialBalanceBankTotal' => $eFinancialYear['trialBalanceBankTotal'],
			'cCashflowBank' => $eFinancialYear['cCashflowBank'],
			'cImportWaiting' => $eFinancialYear['cImportWaiting'],
			'cBankAccount' => $eFinancialYear['cBankAccount'],
			'cReconciliationBank' => $eFinancialYear['cReconciliationBank'],
			'cFileBank' => $eFinancialYear['cFileBank'],
			'trialBalanceLoan' => $eFinancialYear['trialBalanceLoan'],
			'trialBalanceLoanTotal' => $eFinancialYear['trialBalanceLoanTotal'],
			// Ce que disent les échéanciers des emprunts, lu une fois pour les deux points qui les nomment. Rien
			// ne vient pré-remplir la saisie : le chiffre des tableaux s'affiche à côté.
			'loanSchedule' => \loan\LoanSetting::acceptLinks($eStructure) ? \loan\LoanLib::getClosingSchedule($eFinancialYear) : [],
			'trialBalanceVat' => $eFinancialYear['trialBalanceVat'],
			'trialBalanceSocial' => $eFinancialYear['trialBalanceSocial'],
			'trialBalanceEmployeeSocial' => $eFinancialYear['trialBalanceEmployeeSocial'],
			'cAccountPlan' => $eFinancialYear['cAccountPlan'],
			'socialDebtAccount' => $eFinancialYear['socialDebtAccount'],
			'loanInterestsAccount' => $eFinancialYear['loanInterestsAccount'],
			'loanInsuranceAccount' => $eFinancialYear['loanInsuranceAccount'],
			'cJournalCodeBilan' => \journal\JournalCodeLib::getForBilan(),
			'hasVat' => $eFinancialYear['hasVat'],
			'vatCerfa' => $eFinancialYear['vatCerfa'],
			'eVatDeclaration' => $eFinancialYear['eVatDeclaration'],
			'cReconciliationVat' => $eFinancialYear['cReconciliationVat'],
			'cFileVat' => $eFinancialYear['cFileVat'],
			'cReconciliationAccrual' => $eFinancialYear['cReconciliationAccrual'],
			'cOperationAccrual' => $eFinancialYear['cOperationAccrual'],
			'eJournalCodeAccrual' => $eFinancialYear['eJournalCodeAccrual'],
			'cReconciliationDeferral' => $eFinancialYear['cReconciliationDeferral'],
			'cOperationDeferral' => $eFinancialYear['cOperationDeferral'],
			'cDeferralWritten' => $eFinancialYear['cDeferralWritten'],
			'cReconciliationSaleBreakdown' => $eFinancialYear['cReconciliationSaleBreakdown'],
			'cOperationSaleBreakdown' => $eFinancialYear['cOperationSaleBreakdown'],
			'trialBalanceSaleBreakdown' => $eFinancialYear['trialBalanceSaleBreakdown'],
			'cReconciliationSocial' => $eFinancialYear['cReconciliationSocial'],
			'cReconciliationLoan' => $eFinancialYear['cReconciliationLoan'],
			'cFileSocial' => $eFinancialYear['cFileSocial'],
			'cFileLoan' => $eFinancialYear['cFileLoan'],
			'brutDiscrepancies' => $brutDiscrepancies,
			'grantDiscrepancies' => $grantDiscrepancies,
			'amortizationDiscrepancies' => $amortizationDiscrepancies,
			'orphanExcessBalance' => $orphanExcessBalance,
			'cAssetExcessMissing' => $cAssetExcessMissing,
			'disposalReconciliation' => $disposalReconciliation,
			'associateAccounts' => $eFinancialYear['associateAccounts'],
			'stockAccounts' => $stockAccounts,
			'overdueThirdParties' => $overdueThirdParties,
			'accrualCandidates' => $accrualCandidates,
			'accrualExcluded' => $accrualExcluded,
			'deferralCandidates' => $deferralCandidates,
			'deferralExcluded' => $deferralExcluded,
			'cOperationMissingAsset' => $cOperationMissingAsset,
			'cOperationPotentialAsset' => $cOperationPotentialAsset,
			'cOperationManualAmortization' => $cOperationManualAmortization,
			'cOperationManualDepreciation' => $cOperationManualDepreciation,
			'cAssetResumed' => $cAssetResumed,
			'cAssetStarted' => $cAssetStarted,
			'hasAmortizationToWrite' => $hasAmortizationToWrite,
			'hasDepreciationToWrite' => $hasDepreciationToWrite,
			'cashBalance' => $cashBalance,
			'cashSales' => $cashSales,
			'cashCountBalances' => $cashCountBalances,
			'cashCreditAccounts' => self::getCashCreditAccounts($trialBalance),
			'cashLedgerAccounts' => $eFinancialYear->isCashReceipts()
				? []
				: self::getCashLedgerAccounts($eFinancialYear['cRegister'], \cash\RegisterLib::getCashAccountParts($eFinancialYear['cRegister'], $eFinancialYear), $trialBalance),
			// La même condition que la garde du report à nouveau sur le compte d'un cahier (`Operation::properties()`, étape
			// `registerOpening`) : le détail du point dit où corriger l'écart, et ne peut pas envoyer vers des à-nouveaux que la
			// saisie refuse. Elle relit l'exercice précédent que cette page a déjà : lui passer celui-ci ferait deux
			// façons de poser la question, une pour la garde et une pour l'écran.
			'isCashLedgerOpeningFromClosing' => ($eFinancialYear->isCashReceipts() === FALSE and \cash\RegisterLib::isOpeningFromClosing($eFinancialYear)),
			'abnormalBalances' => $abnormalBalances,
			'abnormalFrozen' => $abnormalFrozen,
			'capitalUncalled' => $capitalUncalled,
			'equityHalfCapital' => $equityHalfCapital,
			'cAssetInProgress' => $cAssetInProgress,
			'cOperationDeposit' => \journal\OperationLib::getByClass($eFinancialYear, \account\AccountSetting::DEPOSIT_CLASS),
			'payroll' => self::getPayroll($trialBalance, $eFinancialYearPreviousForAllocation),
			// Les soldes que les points d'inventaire confrontent à leur pièce. Les à-nouveaux sont des
			// écritures de l'exercice : une caution versée il y a dix ans a donc encore sa ligne.
			'trialBalanceAssociateAccount' => self::removeNullBalances(self::filterBalances($trialBalance, \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS)),
			'trialBalanceDeposit' => self::removeNullBalances(self::filterBalances($trialBalance, \account\AccountSetting::DEPOSIT_CLASS)),
			'trialBalancePayroll' => self::getPayrollBalances($trialBalance),
			'trialBalancePlacement' => self::getPlacementBalances($trialBalance),
			'trialBalanceLoanInterest' => self::getLoanInterestBalances($trialBalance),
			'loanInterestTotal' => self::getLoanInterestTotal($trialBalance, $eFinancialYear),
			'cReconciliationLoanInterest' => $eFinancialYear['cReconciliationLoanInterest'],
			'cReconciliationAssociateAccount' => $eFinancialYear['cReconciliationAssociateAccount'],
			'cFileAssociateAccount' => $eFinancialYear['cFileAssociateAccount'],
			'cReconciliationDeposit' => $eFinancialYear['cReconciliationDeposit'],
			'cFileDeposit' => $eFinancialYear['cFileDeposit'],
			'cReconciliationPayroll' => $eFinancialYear['cReconciliationPayroll'],
			'cFilePayroll' => $eFinancialYear['cFilePayroll'],
			'cReconciliationPlacement' => $eFinancialYear['cReconciliationPlacement'],
			'cFilePlacement' => $eFinancialYear['cFilePlacement'],
			'cOperationOtherResult' => $cOperationOtherResult,
			'cOperationExceptionalClosed' => $cOperationExceptionalClosed,
			'fees' => $fees,
			'provisionRisks' => $provisionRisks,
			'provisionRegulated' => $provisionRegulated,
			'cAssetOnRegister' => $cAssetOnRegister,
			'periodicCharges' => $periodicCharges,
			'privateShare' => $privateShare,
			'selfConsumption' => ClosingSelfConsumptionLib::getData($eStructure, $eFinancialYear),
			'otherThirdPartyAccounts' => $otherThirdPartyAccounts,
			'previousVariations' => $previousVariations,
			'cOperationAssetSupplier' => $cOperationAssetSupplier,
			'ownerMovements' => $ownerMovements,
			'otherSocialAccounts' => self::getCreditBalances(self::filterBalances($trialBalance, \account\AccountSetting::EMPLOYEE_OTHER_SOCIAL_CLASS)),

			// Pour la vue seulement : ce que la clôture écrira, et les comptes à solder
			'accountsToSettle' => $accountsToSettle,
			'cAsset' => $cAsset,
			'cAssetGrant' => $cAssetGrant,
			'cOperationUnbalanced' => $cOperationUnbalanced,
		];

	}

	/**
	 * Les capitaux propres d'une société commerciale et son capital social, que le point compare : NULL
	 * hors société commerciale, au livre des recettes, sans modèle de bilan, ou sans capital au 101.
	 * Le capital se prend au nominal, libéré ou non, donc le 101 entier, 1011 compris, sans retrancher
	 * le 109, qui reste à l'actif.
	 */
	private static function getEquityHalfCapital(FinancialYear $eFinancialYear, ?string $balanceSheetModel, array $trialBalance): ?array {

		if($eFinancialYear->isCashReceipts() or $eFinancialYear->isCommercialCompany() === FALSE or $balanceSheetModel === NULL) {
			return NULL;
		}

		$capital = round(array_sum(array_column(self::getCreditBalances(self::filterBalances($trialBalance, \account\AccountSetting::CAPITAL_CLASS)), 'total')), 2);

		if($capital <= 0.0) {
			return NULL;
		}

		return [
			'equity' => \overview\BalanceSheetModelLib::getEquity($eFinancialYear),
			'capital' => $capital,
			'halfCapital' => round($capital / 2, 2),
		];

	}

	/**
	 * Les lignes d'une balance au compte près dont le compte commence par l'une de ces classes. La
	 * comparaison se fait en chaîne : PHP range en entier une clé de tableau faite de chiffres.
	 */
	private static function filterBalances(array $trialBalance, string|int ...$classes): array {

		return array_filter(
			$trialBalance,
			fn($accountLabel) => array_any($classes, fn($class) => str_starts_with((string)$accountLabel, (string)$class)),
			ARRAY_FILTER_USE_KEY
		);

	}

	/**
	 * Par année civile que l'exercice recoupe, ce que le relevé des honoraires signale : les tiers au-delà du seuil, frais
	 * d'actes compris, chacun avec ses comptes, son nombre d'écritures, ce qui lui a été payé et ce que le relevé met de
	 * côté pour lui, et les écritures sans tiers quand elles pourraient faire passer le seuil au tiers nommé qui en est
	 * le plus proche sans l'avoir passé. Une petite écriture isolée reste tue. Une année sans l'un ni l'autre n'est pas
	 * rendue.
	 *
	 * Les montants sont TTC : le formulaire DAS2-T-SD n° 10144*31 porte le « MONTANT DES SOMMES VERSÉES (toutes taxes
	 * comprises) ». Que le seuil se compare à ce montant TTC est une lecture déduite du formulaire, qui n'indique « que
	 * les sommes supérieures à 2 400 euros » dans cette colonne : aucun paragraphe du BOI-BIC-DECLA-30-70-20-20250212 ne
	 * le dit.
	 *
	 * Le relevé ne compte pas comme payées les factures sans date de règlement (`unpaid`, `openFromAccrual`) ni les
	 * règlements d'à-nouveaux qu'aucune facture retrouvée ne reçoit (`openingWithoutPrevious`, `openingUnallocated`) :
	 * aucun texte lu ne dit si le crédit d'un compte fournisseur vaut « inscription au crédit d'un compte ouvert à son
	 * nom » (BOI-BIC-DECLA-30-70-20-20250212 § 160), et un règlement passé en banque sans lettrage ne date pas la facture
	 * qu'il paie. Un tiers que ces montants feraient passer au-delà du seuil avec ce qui lui est payé est donc montré,
	 * les deux montants séparés : le point ne tranche pas, la structure regarde. La part d'un avoir déduite d'une facture
	 * d'une autre nature (`creditNoteOtherNature`) a pu baisser ce qui est payé au tiers : toutes ses factures entrent
	 * dans l'imputation (`BeneficiaryLib::getOpeningRatio()`). Elle fait donc montrer le tiers comme le mis de côté,
	 * annotée avec lui, sans compter parmi les bénéficiaires que le seul payé fait passer au-delà du seuil (`retained`).
	 *
	 * Les écritures sans tiers que le relevé met de côté comptent avec les écritures sans tiers payées pour décider du
	 * bloc sans tiers, les deux montants séparés. Une écriture réglée en partie a sa part payée et son reste mis de
	 * côté : elle compte une fois. Le bloc dit dans quel exercice chacune se trouve, une facture restée due à la clôture
	 * d'un exercice à l'engagement (`openFromAccrual`) étant dans l'exercice d'avant, que la clôture a pu fermer.
	 *
	 * Les commissions qu'un prestataire de paiement retient (`paymentProvider` du relevé) ne sont comptées avec aucun
	 * tiers : aucun texte lu ne dit si elles relèvent de l'article 240 du CGI. Un prestataire qui en reçoit plus que le
	 * seuil dans l'année est montré à part, avec son montant, sans que le point dise s'il se déclare. Ses commissions
	 * sans date de règlement vont avec lui, leur montant à part du payé, et comptent avec le payé pour le seuil.
	 *
	 * @return array [année => [
	 *   'beneficiaries' => int, les tiers montrés,
	 *   'retained' => int, ceux que le seul payé fait passer au-delà du seuil,
	 *   'total' => float, ce qui leur est payé,
	 *   'setAside' => float, ce que le relevé met de côté pour eux,
	 *   'accounts' => [['eThirdParty', 'accountLabels', 'operations', 'total', 'unpaid', 'opening', 'otherNature']],
	 *   'withoutThirdParty' => ?['operations' => int, 'total' => float, 'setAside' => float, 'financialYears' => [['eFinancialYear', 'operations' => int, 'operationsUpdatable' => [id => bool], 'accounts' => [préfixe => int]]]],
	 *   'paymentProviders' => [['eThirdParty', 'operations', 'total', 'setAside']],
	 *   'deeds' => bool, des frais d'actes parmi les écritures montrées,
	 * ]]
	 */
	private static function getFees(FinancialYear $eFinancialYear): array {

		$fees = [];

		$newLine = fn(\thirdParty\ThirdParty $eThirdParty) => ['eThirdParty' => $eThirdParty, 'total' => 0.0, 'unpaid' => 0.0, 'opening' => 0.0, 'otherNature' => 0.0, 'operations' => []];

		for($year = (int)substr($eFinancialYear['startDate'], 0, 4); $year <= (int)substr($eFinancialYear['endDate'], 0, 4); $year++) {

			$report = \fees\BeneficiaryLib::getByYear($year);

			$withoutThirdPartyReport = $report['withoutThirdParty'];
			$beneficiaries = [];

			foreach($report['beneficiaries'] as $thirdParty => $beneficiary) {
				$beneficiaries[$thirdParty] = ['total' => $beneficiary['total'], 'operations' => $beneficiary['operations']] + $newLine($beneficiary['eThirdParty']);
			}

			// Les frais d'actes restent au choix de la structure dans le relevé, mais le point les compte avec les sommes
			// du même tiers : les honoraires d'un avocat ou d'un expert passés au 6227 se déclarent
			// (BOI-BIC-DECLA-30-70-20-20250212 § 280)
			foreach($report['deeds']['operations'] as $detail) {

				$eThirdParty = $detail['eOperation']['thirdParty'];

				if($eThirdParty->empty()) {
					$withoutThirdPartyReport['operations'][] = $detail;
					$withoutThirdPartyReport['total'] = round($withoutThirdPartyReport['total'] + $detail['amount'], 2);
					continue;
				}

				$beneficiaries[$eThirdParty['id']] ??= $newLine($eThirdParty);
				$beneficiaries[$eThirdParty['id']]['total'] = round($beneficiaries[$eThirdParty['id']]['total'] + $detail['amount'], 2);
				$beneficiaries[$eThirdParty['id']]['operations'][] = $detail;

			}

			// Les factures sans date de règlement, à part du payé, avec ou sans tiers, et celles d'un prestataire de paiement
			// avec lui
			$withoutThirdPartySetAside = [];
			$paymentProviderSetAside = [];

			foreach([...$report['unpaid'], ...$report['openFromAccrual']] as $detail) {

				$eThirdParty = $detail['eOperation']['thirdParty'];

				if($eThirdParty->empty()) {
					$withoutThirdPartySetAside[] = $detail;
					continue;
				}

				if(\fees\BeneficiaryLib::isPaymentProvider($detail['eOperation'])) {
					$paymentProviderSetAside[] = $detail;
					continue;
				}

				$beneficiaries[$eThirdParty['id']] ??= $newLine($eThirdParty);
				$beneficiaries[$eThirdParty['id']]['unpaid'] = round($beneficiaries[$eThirdParty['id']]['unpaid'] + $detail['amount'], 2);
				$beneficiaries[$eThirdParty['id']]['operations'][] = $detail;

			}

			// Les règlements d'à-nouveaux qu'aucune facture retrouvée ne reçoit, et la part d'avoir déduite d'une facture
			// d'une autre nature, qui ne portent que l'identifiant du tiers
			$opening = [];
			$otherNature = [];

			foreach([...$report['openingWithoutPrevious'], ...$report['openingUnallocated']] as $line) {
				$opening[$line['thirdParty']] = round(($opening[$line['thirdParty']] ?? 0.0) + $line['amount'], 2);
			}

			foreach($report['creditNoteOtherNature'] as $line) {
				$otherNature[$line['thirdParty']] = round(($otherNature[$line['thirdParty']] ?? 0.0) + $line['amount'], 2);
			}

			$thirdPartiesMissing = array_values(array_diff(array_keys($opening + $otherNature), array_keys($beneficiaries)));

			$cThirdParty = ($thirdPartiesMissing === []) ? new \Collection() : \thirdParty\ThirdParty::model()
				->select(['id', 'name'])
				->whereId('IN', $thirdPartiesMissing)
				->getCollection(NULL, NULL, 'id');

			foreach($opening as $thirdParty => $amount) {
				$beneficiaries[$thirdParty] ??= $newLine($cThirdParty[$thirdParty]);
				$beneficiaries[$thirdParty]['opening'] = $amount;
			}

			foreach($otherNature as $thirdParty => $amount) {
				$beneficiaries[$thirdParty] ??= $newLine($cThirdParty[$thirdParty]);
				$beneficiaries[$thirdParty]['otherNature'] = $amount;
			}

			$reach = fn(array $beneficiary) => $beneficiary['total'] + $beneficiary['unpaid'] + $beneficiary['opening'] + $beneficiary['otherNature'];

			$shown = array_filter($beneficiaries, fn(array $beneficiary) => (
				$beneficiary['total'] > \fees\FeesSetting::THRESHOLD or
				$reach($beneficiary) > \fees\FeesSetting::THRESHOLD
			));
			uasort($shown, fn(array $a, array $b) => [$b['total'], $reach($b)] <=> [$a['total'], $reach($a)]);

			$belowMax = max([0.0, ...array_map($reach, array_diff_key($beneficiaries, $shown))]);

			$withoutThirdParty = NULL;

			$withoutThirdPartyOperations = [...$withoutThirdPartyReport['operations'], ...$withoutThirdPartySetAside];
			$withoutThirdPartySetAsideTotal = round(array_sum(array_column($withoutThirdPartySetAside, 'amount')), 2);

			if(
				$withoutThirdPartyOperations !== [] and
				$withoutThirdPartyReport['total'] + $withoutThirdPartySetAsideTotal + $belowMax > \fees\FeesSetting::THRESHOLD
			) {

				$withoutThirdParty = [
					'operations' => count(array_unique(array_map(fn(array $detail) => $detail['eOperation']['id'], $withoutThirdPartyOperations))),
					'total' => $withoutThirdPartyReport['total'],
					'setAside' => $withoutThirdPartySetAsideTotal,
					'financialYears' => self::getFeesFinancialYears($withoutThirdPartyOperations),
				];

			}

			$paymentProviders = [];

			foreach([...$report['paymentProvider']['operations'], ...$paymentProviderSetAside] as $detail) {
				$paymentProviders[$detail['eOperation']['thirdParty']['id']] ??= ['eThirdParty' => $detail['eOperation']['thirdParty'], 'operations' => [], 'total' => 0.0, 'setAside' => 0.0];
				$paymentProviders[$detail['eOperation']['thirdParty']['id']]['operations'][$detail['eOperation']['id']] = TRUE;
			}

			foreach($report['paymentProvider']['operations'] as $detail) {
				$paymentProviders[$detail['eOperation']['thirdParty']['id']]['total'] = round($paymentProviders[$detail['eOperation']['thirdParty']['id']]['total'] + $detail['amount'], 2);
			}

			foreach($paymentProviderSetAside as $detail) {
				$paymentProviders[$detail['eOperation']['thirdParty']['id']]['setAside'] = round($paymentProviders[$detail['eOperation']['thirdParty']['id']]['setAside'] + $detail['amount'], 2);
			}

			$paymentProviders = array_values(array_map(
				fn(array $paymentProvider) => ['operations' => count($paymentProvider['operations'])] + $paymentProvider,
				array_filter($paymentProviders, fn(array $paymentProvider) => $paymentProvider['total'] + $paymentProvider['setAside'] > \fees\FeesSetting::THRESHOLD)
			));

			if($shown !== [] or $withoutThirdParty !== NULL or $paymentProviders !== []) {

				// Les écritures montrées qui portent des frais d'actes, avec ou sans tiers
				$deedsPrefixes = array_map(strval(...), array_keys(\fees\FeesSetting::DEEDS_ACCOUNTS));

				$accountLabelsShown = [
					...array_map(fn(array $detail) => $detail['eOperation']['accountLabel'], array_merge(...array_column($shown, 'operations'))),
					...array_map(strval(...), array_merge(...array_map(fn(array $financialYear) => array_keys($financialYear['accounts']), $withoutThirdParty['financialYears'] ?? []))),
				];

				$fees[$year] = [
					'beneficiaries' => count($shown),
					'retained' => count(array_filter($shown, fn(array $beneficiary) => $beneficiary['total'] > \fees\FeesSetting::THRESHOLD)),
					'total' => round(array_sum(array_column($shown, 'total')), 2),
					'setAside' => round(array_sum(array_column($shown, 'unpaid')) + array_sum(array_column($shown, 'opening')), 2),
					'accounts' => array_values(array_map(fn(array $beneficiary) => [
						'eThirdParty' => $beneficiary['eThirdParty'],
						'accountLabels' => implode(', ', array_unique(array_map(fn(array $operation) => $operation['eOperation']['accountLabel'], $beneficiary['operations']))),
						'operations' => count(array_unique(array_map(fn(array $operation) => $operation['eOperation']['id'], $beneficiary['operations']))),
						'total' => $beneficiary['total'],
						'unpaid' => $beneficiary['unpaid'],
						'opening' => $beneficiary['opening'],
						'otherNature' => $beneficiary['otherNature'],
					], $shown)),
					'withoutThirdParty' => $withoutThirdParty,
					'paymentProviders' => $paymentProviders,
					'deeds' => array_any($accountLabelsShown, fn(string $accountLabel) => array_any($deedsPrefixes, fn(string $prefix) => str_starts_with($accountLabel, $prefix))),
				];
			}

		}

		return $fees;

	}

	/**
	 * Les exercices qui portent des écritures sans tiers, du plus ancien au plus récent, chacun avec son nombre
	 * d'écritures par compte du relevé, le grand livre ne filtrant que sur un préfixe. Les comptes sont ceux du plan de
	 * l'exercice qui porte l'écriture : le 6225 n'est un honoraire qu'au plan agricole.
	 *
	 * Chaque écriture dit aussi si elle peut encore être rattachée à un tiers, par `Operation::acceptUpdate()`, la garde
	 * du geste qui pose le tiers : un exercice ouvert refuse encore une écriture validée, rattachée à une déclaration de
	 * TVA, écrite par la clôture, reprise d'elle en à-nouveau ou réglée par plusieurs opérations bancaires.
	 *
	 * @return array [['eFinancialYear', 'operations' => int, 'operationsUpdatable' => [id => bool], 'accounts' => [préfixe => int]]]
	 */
	private static function getFeesFinancialYears(array $details): array {

		$accountLabels = [];

		foreach($details as $detail) {
			$accountLabels[$detail['eOperation']['financialYear']['id']][$detail['eOperation']['id']] = $detail['eOperation']['accountLabel'];
		}

		// Le relevé des honoraires lit la même chose pour proposer « Rattacher »
		$operationsUpdatable = \fees\BeneficiaryLib::getUpdatable(array_merge(...array_map(array_keys(...), array_values($accountLabels))));

		$cFinancialYear = FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereId('IN', array_keys($accountLabels))
			->sort(['startDate' => SORT_ASC])
			->getCollection();

		$financialYears = [];

		foreach($cFinancialYear as $eFinancialYear) {

			$prefixes = \fees\FeesSetting::getPrefixesWithDeeds($eFinancialYear);

			$accounts = array_count_values(array_map(
				fn(string $accountLabel) => (string)array_find($prefixes, fn(string $prefix) => str_starts_with($accountLabel, $prefix)),
				$accountLabels[$eFinancialYear['id']]
			));

			$financialYears[] = [
				'eFinancialYear' => $eFinancialYear,
				'operations' => count($accountLabels[$eFinancialYear['id']]),
				'operationsUpdatable' => array_intersect_key($operationsUpdatable, $accountLabels[$eFinancialYear['id']]),
				'accounts' => $accounts,
			];

		}

		return $financialYears;

	}

	/**
	 * Les comptes de provision de ces classes qui portent une écriture sur l'exercice, crédit moins débit :
	 * le solde d'ouverture, le mouvement de l'exercice et le solde de clôture, comme au tableau des
	 * provisions de la liasse.
	 */
	private static function getProvisions(FinancialYear $eFinancialYear, array $classes, array $accountLabels): array {

		$provisions = [];

		foreach(\journal\OperationLib::getOpeningAndMovementByAccount($eFinancialYear, $classes) as $eOperation) {
			$provisions[] = [
				'accountLabel' => $eOperation['accountLabel'],
				'description' => \account\AccountLib::findLabel($accountLabels, $eOperation['accountLabel']),
				'opening' => round(-1 * $eOperation['opening'], 2),
				'movement' => round(-1 * $eOperation['movement'], 2),
				'total' => round(-1 * ($eOperation['opening'] + $eOperation['movement']), 2),
			];
		}

		return $provisions;

	}

	/**
	 * Le solde, débit moins crédit, d'un extrait de balance.
	 */
	private static function sumBalances(array $balances): float {

		return round(array_sum(array_map(fn($balance) => $balance['debit'] - $balance['credit'], $balances)), 2);

	}

	/**
	 * Un extrait de balance en liste de comptes non soldés, crédit moins débit, la forme que lisent les
	 * points qui listent des comptes (waitingAccount, resultAllocation).
	 */
	private static function getCreditBalances(array $balances): array {

		$accounts = [];

		foreach(self::removeNullBalances($balances) as $accountLabel => $balance) {
			$accounts[] = [
				'accountLabel' => (string)$accountLabel,
				'total' => round($balance['credit'] - $balance['debit'], 2),
			];
		}

		return $accounts;

	}

	/**
	 * Les comptes de caisse créditeurs d'une balance au compte près, crédit moins débit, au centime :
	 * la règle du bilan (BalanceSheetModelLib::ANOMALY_CASH_CREDIT), lue ici sur la balance parce que
	 * le bilan ne se dresse pas au plan associatif.
	 */
	public static function getCashCreditAccounts(array $trialBalance): array {

		return array_values(array_filter(
			self::getCreditBalances(self::filterBalances($trialBalance, \account\AccountSetting::CASH_ACCOUNT_CLASS)),
			fn(array $account) => $account['total'] > 0.0
		));

	}

	public static function isCashHigh(float $cashBalance, float $sales): bool {

		return (
			$cashBalance > self::CASH_HIGH_AMOUNT and
			$sales > 0.0 and
			$cashBalance > $sales * self::CASH_HIGH_RATE
		);

	}

	/**
	 * Un solde fournisseur que le bilan range en autres créances, ou un solde client qu'il range en
	 * autres dettes : son sens est l'inverse de celui du compte. Les acomptes (409, 419) en sortent :
	 * leur sens est celui de leur nature, et au système abrégé le modèle range 4096 à 4098 en autres
	 * créances alors qu'un solde débiteur y est normal.
	 *
	 * $amount se lit débit moins crédit.
	 */
	public static function isAbnormalBalance(string $model, string $accountLabel, float $amount, bool $isIndividual): bool {

		if(
			$amount === 0.0 or
			str_starts_with($accountLabel, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS) or
			str_starts_with($accountLabel, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEPOSIT_CLASS)
		) {
			return FALSE;
		}

		$side = ($amount > 0) ? \overview\BalanceSheetModelLib::ASSETS : \overview\BalanceSheetModelLib::LIABILITIES;
		$post = \overview\BalanceSheetModelLib::findPostByAccount($model, $accountLabel, $side, $isIndividual, $amount);

		if(str_starts_with($accountLabel, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_CLASS)) {
			return ($post === [\overview\BalanceSheetModelLib::ASSETS, 'otherReceivables']);
		}

		if(str_starts_with($accountLabel, \account\AccountSetting::THIRD_ACCOUNT_CUSTOMER_CLASS)) {
			return ($post === [\overview\BalanceSheetModelLib::LIABILITIES, 'otherDebts']);
		}

		return FALSE;

	}

	/**
	 * Les soldes fournisseurs et clients à l'envers, à la clôture, un par tiers sur les comptes
	 * collectifs et un par compte ailleurs, avec ce qui les nomme : le tiers, à défaut l'intitulé du
	 * compte au plan.
	 *
	 * Un solde de tiers qui n'a bougé ni dans l'exercice ni dans le précédent n'y figure pas : la
	 * structure n'a plus de pièce récente pour le comprendre, et il ne change pas le résultat. Un solde
	 * sans tiers reste, il n'a pas de dernier mouvement qui lui soit propre. Les soldes figés écartés
	 * se comptent par côté : la revue ne tient pas pour justifiés des soldes qu'elle n'a pas regardés.
	 */
	private static function getAbnormalBalances(FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, string $model, array $accountLabels): array {

		$isIndividual = $eFinancialYear->isIndividual();

		// Un solde de tiers a toujours un dernier mouvement, son écriture ou son à-nouveau : un exercice
		// précédent absent ne peut donc pas l'égaler par is(), qui tient deux éléments vides pour égaux
		$cOperationAbnormal = \overview\BalanceSheetLib::getSupplierCustomerBalances($eFinancialYear)
			->find(fn(\journal\Operation $eOperation) => self::isAbnormalBalance($model, $eOperation['accountLabel'], round($eOperation['amount'], 2), $isIndividual));

		$isRecent = fn(\journal\Operation $eOperation) => (
			$eOperation['thirdParty']->empty() or
			$eOperation['eFinancialYearLast']->is($eFinancialYear) or
			$eOperation['eFinancialYearLast']->is($eFinancialYearPrevious)
		);

		$cOperation = $cOperationAbnormal->find($isRecent);
		$cOperationFrozen = $cOperationAbnormal->find(fn(\journal\Operation $eOperation) => $isRecent($eOperation) === FALSE);

		$frozen = [
			'suppliers' => $cOperationFrozen->find(fn(\journal\Operation $eOperation) => str_starts_with($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_CLASS))->count(),
			'customers' => $cOperationFrozen->find(fn(\journal\Operation $eOperation) => str_starts_with($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_CUSTOMER_CLASS))->count(),
		];

		$thirdPartyIds = $cOperation
			->find(fn(\journal\Operation $eOperation) => $eOperation['thirdParty']->notEmpty())
			->getColumnCollection('thirdParty')
			->getIds();

		$cThirdParty = ($thirdPartyIds === [])
			? new \Collection()
			: \thirdParty\ThirdParty::model()
				->select(['id', 'name'])
				->whereId('IN', $thirdPartyIds)
				->getCollection(index: 'id');

		// Un solde se juge sur les écritures qui le composent, comme BalanceSheetLib::getThirdPartyBalances() le
		// forme : un compte collectif (401, 404, 411) par tiers, une ligne sans tiers sur son compte exact, et
		// tout autre compte (408, 409, 416, 419...) d'un seul solde qui somme les écritures de tous les tiers
		$isCollective = fn(string $accountLabel) => array_any(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES, fn(string $class) => str_starts_with($accountLabel, $class));
		$getKey = fn(\journal\Operation $eOperation) => $eOperation['accountLabel'].'|'.(($isCollective($eOperation['accountLabel']) and $eOperation['thirdParty']->notEmpty()) ? $eOperation['thirdParty']['id'] : '');

		$editables = [];

		$accountLabels = array_unique($cOperation->getColumn('accountLabel'));
		$accountLabelsCollective = array_values(array_filter($accountLabels, $isCollective));
		$accountLabelsOther = array_values(array_filter($accountLabels, fn(string $accountLabel) => $isCollective($accountLabel) === FALSE));

		foreach([$accountLabelsCollective, $accountLabelsOther] as $accountLabelsRead) {

			if($accountLabelsRead === []) {
				continue;
			}

			$mOperationEntry = \journal\Operation::model()
				->select(\journal\Operation::getSelection())
				->whereFinancialYear($eFinancialYear)
				// Un à-nouveau reporte le solde sans le causer : le retoucher ne corrige pas un solde à l'envers
				->whereIsOpening(FALSE)
				->whereAccountLabel('IN', $accountLabelsRead);

			if($accountLabelsRead === $accountLabelsCollective) {

				if($thirdPartyIds === []) {
					$mOperationEntry->whereThirdParty(NULL);
				} else {
					$mOperationEntry->or(
						fn() => $this->whereThirdParty('IN', $thirdPartyIds),
						fn() => $this->whereThirdParty(NULL),
					);
				}

			}

			foreach($mOperationEntry->getCollection() as $eOperationEntry) {

				if($eOperationEntry->acceptUpdate()) {
					$editables[$getKey($eOperationEntry)] = TRUE;
				}

			}

		}

		$balances = [];

		foreach($cOperation as $eOperation) {

			$eThirdParty = $eOperation['thirdParty']->empty() ? new \thirdParty\ThirdParty() : $cThirdParty[$eOperation['thirdParty']['id']];

			$balances[] = [
				'side' => str_starts_with($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_CLASS)
					? \journal\ThirdPartyBalanceLib::SUPPLIER
					: \journal\ThirdPartyBalanceLib::CUSTOMER,
				'accountLabel' => $eOperation['accountLabel'],
				'eThirdParty' => $eThirdParty,
				'thirdPartyKey' => \journal\ThirdPartyBalanceLib::getKey($eOperation, $eThirdParty),
				'description' => \account\AccountLib::findLabel($accountLabels, $eOperation['accountLabel']),
				'total' => round($eOperation['amount'], 2),
				'hasEditable' => isset($editables[$getKey($eOperation)]),
			];

		}

		// Les fournisseurs d'abord, comme le titre du point les nomme, puis les tiers d'un même compte par leur nom
		usort($balances, fn(array $a, array $b) => [$a['side'] !== \journal\ThirdPartyBalanceLib::SUPPLIER, $a['accountLabel'], $a['eThirdParty']['name'] ?? ''] <=> [$b['side'] !== \journal\ThirdPartyBalanceLib::SUPPLIER, $b['accountLabel'], $b['eThirdParty']['name'] ?? '']);

		return [$balances, $frozen];

	}

	/**
	 * Les lignes de balance des salaires et des charges sociales des salariés, par racine. Les
	 * rémunérations de l'exploitant et du gérant (EMPLOYEE_SALARY_EXCLUDED_CLASSES) n'ont pas de
	 * bulletin, donc pas de place dans le récapitulatif annuel de paie : getPayrollBalances() et
	 * getPayroll() les écartent ici, une fois pour les deux, et jugent sur le même total si le point existe.
	 */
	private static function getPayrollLines(array $trialBalance): array {

		return [
			\account\AccountSetting::EMPLOYEE_SALARY_CLASS => array_diff_key(
				self::filterBalances($trialBalance, \account\AccountSetting::EMPLOYEE_SALARY_CLASS),
				self::filterBalances($trialBalance, ...\account\AccountSetting::EMPLOYEE_SALARY_EXCLUDED_CLASSES)
			),
			\account\AccountSetting::EMPLOYEE_SOCIAL_CHARGE_CLASS => self::filterBalances($trialBalance, \account\AccountSetting::EMPLOYEE_SOCIAL_CHARGE_CLASS),
		];

	}

	/**
	 * Les salaires et les charges sociales des salariés, une ligne par racine et non par sous-compte :
	 * le récapitulatif annuel de paie donne un total brut et un total de cotisations, sans la
	 * ventilation que la structure a pu choisir dans son plan. Vide sans salaire, comme getPayroll().
	 */
	public static function getPayrollBalances(array $trialBalance): array {

		$payrollLines = self::getPayrollLines($trialBalance);

		if(self::sumBalances($payrollLines[\account\AccountSetting::EMPLOYEE_SALARY_CLASS]) === 0.0) {
			return [];
		}

		$balances = [];

		foreach($payrollLines as $class => $lines) {

			$balances[\account\AccountLabelLib::pad($class)] = [
				// PHP a rangé la racine en entier, comme toute clé de tableau faite de chiffres.
				'account' => (string)$class,
				'debit' => round(array_sum(array_column($lines, 'debit')), 2),
				'credit' => round(array_sum(array_column($lines, 'credit')), 2),
			];

		}

		return $balances;

	}

	/** Les placements que le relevé de fin d'année justifie, comptes soldés retirés. */
	public static function getPlacementBalances(array $trialBalance): array {

		return self::removeNullBalances(array_diff_key(
			self::filterBalances($trialBalance, \account\AccountSetting::PLACEMENT_CLASS),
			self::filterBalances($trialBalance, ...\account\AccountSetting::PLACEMENT_EXCLUDED_CLASSES)
		));

	}

	/**
	 * Les emprunts dont le tableau donne des intérêts pour l'année : chaque compte d'emprunt mouvementé,
	 * soldé ou non, hors prime de remboursement et hors intérêts courus, qui n'ont pas de tableau.
	 */
	public static function getLoanInterestBalances(array $trialBalance): array {

		return array_filter(
			self::filterBalances($trialBalance, \account\AccountSetting::LOANS_CLASS),
			fn($accountLabel) => (
				str_starts_with((string)$accountLabel, (string)\account\AccountSetting::BOND_PREMIUM_CLASS) === FALSE and
				str_starts_with((string)$accountLabel, \account\AccountSetting::LOAN_ACCRUED_INTERESTS_CLASS) === FALSE
			),
			ARRAY_FILTER_USE_KEY
		);

	}

	/**
	 * Les intérêts d'emprunt de l'exercice, débit moins crédit, ceux que les tableaux d'amortissement
	 * détaillent (`AccountLabelLib::isLoanInterest()`).
	 */
	public static function getLoanInterestTotal(array $trialBalance, FinancialYear $eFinancialYear): float {

		$balances = array_filter(
			$trialBalance,
			fn($accountLabel) => \account\AccountLabelLib::isLoanInterest((string)$accountLabel, $eFinancialYear['plan']),
			ARRAY_FILTER_USE_KEY
		);

		return self::sumBalances($balances);

	}

	/**
	 * Les salaires bruts et les charges sociales des salariés de l'exercice et du précédent, et ce que
	 * la structure leur doit ou leur a avancé au dernier jour. NULL sans salaire dans l'exercice.
	 */
	private static function getPayroll(array $trialBalance, FinancialYear $eFinancialYearPrevious): ?array {

		$readTotals = function(array $trialBalanceRead): array {

			$payrollLines = self::getPayrollLines($trialBalanceRead);

			$salary = self::sumBalances($payrollLines[\account\AccountSetting::EMPLOYEE_SALARY_CLASS]);
			$social = self::sumBalances($payrollLines[\account\AccountSetting::EMPLOYEE_SOCIAL_CHARGE_CLASS]);

			return [
				'salary' => $salary,
				'social' => $social,
				// Ce que coûtent en charges 100 € de salaire : le chiffre qui se compare d'une année à l'autre.
				'rate' => ($salary > 0.0) ? round($social / $salary * 100) : NULL,
			];

		};

		$current = $readTotals($trialBalance);

		if($current['salary'] === 0.0) {
			return NULL;
		}

		return [
			'current' => $current,
			'previous' => $eFinancialYearPrevious->empty() ? NULL : $readTotals(\journal\TrialBalanceLib::extractByAccounts(new \Search(['precision' => 8]), $eFinancialYearPrevious)),
			'eFinancialYearPrevious' => $eFinancialYearPrevious,
			'due' => self::getCreditBalances(self::filterBalances($trialBalance, \account\AccountSetting::EMPLOYEE_DUE_CLASS)),
			'advance' => self::getCreditBalances(self::filterBalances($trialBalance, \account\AccountSetting::EMPLOYEE_ADVANCE_CLASS)),
		];

	}

	/**
	 * Les mois de l'exercice, au format Y-m, du premier au dernier.
	 */
	private static function getMonths(string $startDate, string $endDate): array {

		$months = [];
		$month = substr($startDate, 0, 7);

		while($month <= substr($endDate, 0, 7)) {
			$months[] = $month;
			$month = date('Y-m', strtotime($month.'-01 +1 month'));
		}

		return $months;

	}

	/**
	 * Les charges régulières qui ont un mois sans écriture, compte par compte, avec leur total de
	 * chaque mois de l'exercice (`accounts`), et le même dessin pour chaque compte lu, relevé ou non
	 * (`charts`), que la revue montre en face de chaque compte. Rien n'est relevé quand l'exercice
	 * n'attend pas encore assez de mois pour juger (`isComputed`).
	 *
	 * @param array $totals [accountLabel => ['Y-m' => total]], de OperationLib::getTotalsByAccountAndMonth()
	 */
	public static function getPeriodicCharges(array $totals, FinancialYear $eFinancialYear, array $accountLabels): array {

		$months = self::getMonths($eFinancialYear['startDate'], $eFinancialYear['endDate']);

		$lastExpected = date('Y-m', strtotime(substr(\Clock::date(), 0, 7).'-01 -'.self::PERIODIC_CHARGE_MONTHS_PENDING.' months'));
		$monthsExpected = array_values(array_filter($months, fn($month) => $month <= $lastExpected));

		$isComputed = (count($monthsExpected) >= self::PERIODIC_CHARGE_MONTHS_MIN);
		$threshold = (int)round(self::PERIODIC_CHARGE_MONTHS * count($monthsExpected) / 12);

		$chart = function(array $totalsByMonth, array $missing) use($months): array {

			$totalsByMonthAll = array_combine($months, array_map(fn($month) => $totalsByMonth[$month] ?? 0.0, $months));
			$max = max($totalsByMonthAll);

			return [
				'months' => $totalsByMonthAll,
				'max' => $max,
				// La hauteur de chaque barre : le mois le plus chargé du compte en fait l'échelle, et un
				// mois porté au crédit, un avoir, n'a pas de barre
				'bars' => array_map(fn($total) => ($max > 0 and $total > 0) ? round($total / $max, 3) : 0, $totalsByMonthAll),
				'missing' => $missing,
			];

		};

		$accounts = [];
		$charts = [];

		foreach($totals as $accountLabel => $totalsByMonth) {

			// Un mois dont les écritures s'annulent, une facture et son avoir, n'a rien coûté
			$missing = array_values(array_diff($monthsExpected, array_keys(array_filter($totalsByMonth, fn($total) => $total !== 0.0))));
			$moved = count($monthsExpected) - count($missing);

			$isMissing = ($isComputed and $missing !== [] and $moved >= $threshold);

			$charts[(string)$accountLabel] = $chart($totalsByMonth, $isMissing ? $missing : []);

			if($isMissing) {

				$accounts[] = [
					'accountLabel' => (string)$accountLabel,
					'description' => \account\AccountLib::findLabel($accountLabels, (string)$accountLabel),
					...$charts[(string)$accountLabel],
					'total' => round(array_sum($totalsByMonth), 2),
				];

			}

		}

		return [
			'months' => $months,
			'accounts' => $accounts,
			'charts' => $charts,
			'isComputed' => $isComputed,
		];

	}

	/**
	 * Le solde le plus débiteur de chaque mois d'un compte courant, et la barre qui le dessine de part
	 * et d'autre de zéro. Un mois sans écriture garde le solde de fin du mois précédent, zéro avant
	 * la première écriture. Un mois qui n'a pas commencé n'a ni solde ni barre : reporter le solde
	 * dessinerait une dette qui n'existe pas encore.
	 *
	 * @param array $debitMaxByMonth ['Y-m' => solde le plus débiteur du mois, en fin de journée], de OperationLib::getAssociateAccounts()
	 * @param array $endByMonth ['Y-m' => solde de fin du mois], de la même lecture
	 */
	public static function getAssociateBars(FinancialYear $eFinancialYear, array $debitMaxByMonth, array $endByMonth): array {

		$monthCurrent = substr(\Clock::date(), 0, 7);

		$months = [];
		$balance = 0.0;

		foreach(self::getMonths($eFinancialYear['startDate'], $eFinancialYear['endDate']) as $month) {

			if($month > $monthCurrent) {
				$months[$month] = NULL;
			} else if(array_key_exists($month, $debitMaxByMonth)) {
				$months[$month] = $debitMaxByMonth[$month];
				$balance = $endByMonth[$month];
			} else {
				$months[$month] = $balance;
			}

		}

		$max = max(array_map(fn($debit) => abs($debit ?? 0.0), $months));

		return [
			'months' => $months,
			'max' => $max,
			// Une seule échelle pour les deux sens, le mois le plus éloigné de zéro : la barre monte quand
			// l'associé est resté créditeur tout le mois, descend quand il a dû de l'argent un jour
			'bars' => array_map(fn($debit) => [
				'up' => ($debit !== NULL and $debit < 0.0) ? round(max(-$debit / $max, self::ASSOCIATE_BAR_MIN), 3) : 0,
				'down' => ($debit !== NULL and $debit > 0.0) ? round(max($debit / $max, self::ASSOCIATE_BAR_MIN), 3) : 0,
			], $months),
		];

	}

	/**
	 * Les charges de l'exercice qui ont beaucoup changé depuis l'exercice précédent, compte par
	 * compte. Un précédent d'une autre durée est ramené à celle de l'exercice, au prorata des mois.
	 */
	public static function getPreviousVariations(\Collection $cOperationCurrent, \Collection $cOperationPrevious, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, array $accountLabels): array {

		$monthsCurrent = count(self::getMonths($eFinancialYear['startDate'], $eFinancialYear['endDate']));
		$monthsPrevious = count(self::getMonths($eFinancialYearPrevious['startDate'], $eFinancialYearPrevious['endDate']));

		$totalsCurrent = [];
		$totalsPrevious = [];

		foreach($cOperationCurrent as $eOperation) {
			$totalsCurrent[$eOperation['accountLabel']] = $eOperation['total'];
		}

		foreach($cOperationPrevious as $eOperation) {
			$totalsPrevious[$eOperation['accountLabel']] = $eOperation['total'];
		}

		$accountLabelsCompared = array_unique(array_merge(array_keys($totalsCurrent), array_keys($totalsPrevious)));
		sort($accountLabelsCompared, SORT_STRING);

		$accounts = [];

		foreach($accountLabelsCompared as $accountLabel) {

			$current = round($totalsCurrent[$accountLabel] ?? 0.0, 2);
			$previous = round(($totalsPrevious[$accountLabel] ?? 0.0) * $monthsCurrent / $monthsPrevious, 2);
			$gap = round($current - $previous, 2);

			// Un précédent nul compte comme un écart de 100 %
			$isAboveRate = ($previous === 0.0 or abs($gap) >= abs($previous) * self::PREVIOUS_VARIATION_RATE);

			if(abs($gap) < self::PREVIOUS_VARIATION_AMOUNT or $isAboveRate === FALSE) {
				continue;
			}

			$accounts[] = [
				'accountLabel' => (string)$accountLabel,
				'description' => \account\AccountLib::findLabel($accountLabels, (string)$accountLabel),
				'total' => $current,
				'previous' => $previous,
				'gap' => $gap,
			];

		}

		return [
			'accounts' => $accounts,
			'months' => $monthsCurrent,
			'isProrated' => ($monthsCurrent !== $monthsPrevious),
			'eFinancialYearPrevious' => $eFinancialYearPrevious,
		];

	}

	/**
	 * Les mouvements du compte de l'exploitant, les apports d'abord, puis les prélèvements. La ligne en
	 * face d'un apport est débitée, celle d'un prélèvement créditée.
	 *
	 * @param array $operations [type => nombre d'écritures], de OperationLib::countOwnerMovements()
	 */
	public static function getOwnerMovements(\Collection $cOperation, array $operations, array $accountLabels): array {

		$movements = [
			\journal\Operation::DEBIT => [],
			\journal\Operation::CREDIT => [],
		];

		foreach($cOperation as $eOperation) {

			$movements[$eOperation['type']][] = [
				'accountLabel' => $eOperation['accountLabel'],
				'description' => \account\AccountLib::findLabel($accountLabels, $eOperation['accountLabel']),
				'operations' => $eOperation['operations'],
				'total' => round($eOperation['total'], 2),
			];

		}

		$groups = [];

		foreach($movements as &$lines) {
			usort($lines, fn($line1, $line2) => strcmp($line1['accountLabel'], $line2['accountLabel']));
		}
		unset($lines);

		foreach(['in' => \journal\Operation::DEBIT, 'out' => \journal\Operation::CREDIT] as $direction => $type) {

			if($movements[$type] === []) {
				continue;
			}

			$groups[$direction] = [
				'operations' => $operations[$type],
				'total' => round(array_sum(array_column($movements[$type], 'total')), 2),
				'lines' => $movements[$type],
			];

		}

		return $groups;

	}

	/**
	 * Ce qu'une coche « j'ai vérifié » retient du point, pour savoir plus tard si la situation a
	 * changé.
	 *
	 * La signature est **volontairement grossière** : un total arrondi à l'euro et un nombre de
	 * lignes. Une signature fine — chaque solde au centime — sauterait au moindre ajustement et
	 * l'utilisateur reverrait sans cesse des points qu'il vient de valider ; la coche perdrait son
	 * seul intérêt, qui est de tenir entre deux séances de travail.
	 *
	 * Elle réagit donc à ce qui compte : un montant qui bouge d'un euro, un compte qui apparaît ou
	 * disparaît. Elle laisse passer deux mouvements qui se compensent exactement à l'euro près, ce
	 * qui est le prix assumé de la tolérance.
	 *
	 * Aucune requête : tout se lit dans le point lui-même, tel que getChecks() l'a construit.
	 */
	public static function getCheckSignature(array $check): array {

		$lines = 0;
		$total = NULL;

		// Un montant affiché fait toujours foi : c'est le chiffre que l'utilisateur a lu
		if(($check['amount'] ?? NULL) !== NULL) {
			$total = (int)round($check['amount']);
		}

		foreach(['balances', 'accounts', 'brutDiscrepancies', 'overdueThirdParties', 'candidates', 'privateShares'] as $property) {

			if(($check[$property] ?? []) === []) {
				continue;
			}

			$lines += count($check[$property]);

			// À défaut de montant affiché, on somme ce que les lignes montrent. Le chiffre obtenu
			// n'a pas de sens comptable — additionner une charge et une dette n'en a aucun — mais il
			// ne sert qu'à détecter un changement, jamais à être montré.
			if($total === NULL) {
				$total = (int)round(array_sum(array_map(
					fn($line) => $line['debit'] ?? $line['register'] ?? $line['total'] ?? $line['overdue'] ?? $line['amountIncludingVat'] ?? 0,
					$check[$property]
				)) - array_sum(array_map(
					fn($line) => $line['credit'] ?? $line['journal'] ?? 0,
					$check[$property]
				)));
			}

		}

		// Le rapprochement des cessions porte ses lignes dans deux collections imbriquées : sans ce
		// décompte, la coche « j'ai vérifié » survivrait à l'apparition d'une vente incomplète de plus.
		if(($check['reconciliation'] ?? NULL) !== NULL) {

			$lines += $check['reconciliation']['orphanOperations']->count();
			$lines += $check['reconciliation']['orphanAssets']->count();
			$lines += $check['reconciliation']['pendingAssets']->count();

			if($total === NULL) {
				$total = (int)round(
					$check['reconciliation']['orphanOperations']->sum(fn($e) => $e['amount'])
					+ $check['reconciliation']['orphanAssets']->sum(fn($e) => $e['amountSold'])
					+ $check['reconciliation']['pendingAssets']->sum(fn($e) => $e['value'])
				);
			}

		}

		// Le point des honoraires porte ses tiers par année civile. Régler une facture mise de côté fait passer son montant
		// du mis de côté au payé sans changer leur somme ni le nombre de tiers, et le tiers peut passer alors au-delà du
		// seuil : le payé, le mis de côté, la part d'avoir d'une autre nature et les commissions des prestataires de
		// paiement sont signés chacun à part.
		$feesSignature = NULL;

		if(($check['years'] ?? NULL) !== NULL) {

			$feesSignature = ['setAside' => 0, 'otherNature' => 0, 'paymentProvider' => 0];

			foreach($check['years'] as $fees) {
				$lines += $fees['beneficiaries'] + ($fees['withoutThirdParty']['operations'] ?? 0) + count($fees['paymentProviders']);
				$total = ($total ?? 0) + (int)round($fees['total'] + ($fees['withoutThirdParty']['total'] ?? 0.0));
				$feesSignature['setAside'] += (int)round($fees['setAside'] + ($fees['withoutThirdParty']['setAside'] ?? 0.0) + array_sum(array_column($fees['paymentProviders'], 'setAside')));
				$feesSignature['otherNature'] += (int)round(array_sum(array_column($fees['accounts'], 'otherNature')));
				$feesSignature['paymentProvider'] += (int)round(array_sum(array_column($fees['paymentProviders'], 'total')));
			}

		}

		// Un point qui ne porte que son nombre de lignes, comme celui des taux de TVA : une ligne de plus
		// ou de moins est le seul changement qu'il puisse montrer.
		if($lines === 0 and ($check['count'] ?? NULL) !== NULL) {
			$lines = $check['count'];
		}

		foreach(['cOperation', 'associateAccounts', 'cRegisterToClose', 'cAssetInProgress', 'cAssetOnRegister'] as $property) {

			if(($check[$property] ?? NULL) === NULL) {
				continue;
			}

			$lines += $check[$property]->count();

		}

		// Les points à relire n'ont ni montant ni ligne au sens des autres : sans leurs chiffres, la
		// coche survivrait à un dépôt, un salaire, une pénalité ou un apport corrigés après coup.
		if(($check['cOperationDeposit'] ?? NULL) !== NULL) {

			$lines += $check['cOperationDeposit']->count();

			if($total === NULL) {
				$total = (int)round($check['cOperationDeposit']->sum(fn($e) => ($e['type'] === \journal\Operation::DEBIT) ? $e['amount'] : -$e['amount']));
			}

		}

		if(($check['cOperationAccount'] ?? NULL) !== NULL) {

			$lines += $check['cOperationAccount']->count();

			if($total === NULL) {
				$total = (int)round($check['cOperationAccount']->sum(fn($e) => $e['total']));
			}

		}

		// Un taux posé sur une écriture sans changer son montant déplace sa ligne d'une colonne à
		// l'autre : la coche doit tomber. La clé ne paraît que quand une part porte une TVA, pour
		// qu'une signature figée avant elle reste comparable.
		$vat = NULL;

		if(($check['isVatSplit'] ?? FALSE)) {

			$vat = (int)round($check['cOperationAccount']->sum(fn($e) => $e['totalWithVat']));

			if($vat === 0) {
				$vat = NULL;
			}

		}

		if(($check['cOperationAssetSupplier'] ?? NULL) !== NULL) {

			$lines += $check['cOperationAssetSupplier']->count();

			if($total === NULL) {
				$total = (int)round(-$check['cOperationAssetSupplier']->sum(fn($e) => $e['due']));
			}

		}

		if(($check['movements'] ?? NULL) !== NULL) {

			foreach($check['movements'] as $group) {
				$lines += count($group['lines']);
			}

			if($total === NULL) {
				$total = (int)round(array_sum(array_column($check['movements'], 'total')));
			}

		}

		if(($check['payroll'] ?? NULL) !== NULL) {

			$lines += count($check['payroll']['due']) + count($check['payroll']['advance']);

			if($total === NULL) {
				$total = (int)round(
					$check['payroll']['current']['salary']
					+ $check['payroll']['current']['social']
					+ array_sum(array_column($check['payroll']['due'], 'total'))
					+ array_sum(array_column($check['payroll']['advance'], 'total'))
				);
			}

		}

		// Ce que l'utilisateur a lu sur sa pièce entre dans la signature au même titre que ce que
		// dit la comptabilité. Sans lui, corriger le montant d'un avis MSA après avoir coché
		// laisserait le point replié sur un écart que plus personne ne verrait — la coche
		// protégerait alors exactement ce contre quoi elle est censée prémunir.
		$stated = self::getSignatureStated($check);

		$signature = ['total' => $total, 'lines' => $lines];

		if($stated !== NULL) {
			$signature['stated'] = $stated;
		}

		if($vat !== NULL) {
			$signature['vat'] = $vat;
		}

		if($feesSignature !== NULL) {
			$signature += $feesSignature;
		}

		return $signature;

	}

	/**
	 * Le total, à l'euro, de ce que les pièces extérieures ont dit sur ce point.
	 *
	 * NULL quand le point n'a rien à confronter ou que rien n'a encore été saisi : la clé est alors
	 * absente de la signature, et une signature enregistrée avant l'existence de ce mécanisme reste
	 * comparable à celle d'aujourd'hui. Sans quoi toutes les coches déjà posées se seraient
	 * rouvertes le jour de la mise en service.
	 */
	private static function getSignatureStated(array $check): ?int {

		if(($check['stated'] ?? NULL) !== NULL) {
			return (int)round($check['stated']);
		}

		$stated = array_filter(array_column($check['balances'] ?? [], 'stated'), fn($value) => $value !== NULL);

		return ($stated === []) ? NULL : (int)round(array_sum($stated));

	}

	/**
	 * La signature a-t-elle bougé depuis la coche ?
	 *
	 * Rend un booléen et rien d'autre : la phrase qui l'explique appartient à CheckUi,
	 * un Lib n'ayant pas à fabriquer de texte affichable.
	 *
	 * ksort avant de comparer : la signature relue de la base revient dans son ordre de stockage,
	 * et === sur deux tableaux exige le même ordre de clés. Sans ce tri, aucune coche n'aurait
	 * jamais paru valide — le point serait revenu à chaque affichage, en signalant un changement
	 * portant sur des chiffres identiques.
	 */
	public static function hasSignatureChanged(array $before, array $after): bool {

		ksort($before);
		ksort($after);

		return ($before !== $after);

	}

	/**
	 * Les points tels que l'écran de clôture les montre : le point des FNP et FAE complété de ce que
	 * son écran calcule, et chaque point confronté à sa coche. La revue manuelle lit les mêmes, pour
	 * qu'une question ne dise jamais autre chose que le point qu'elle reprend.
	 *
	 * Les coches se lisent sur un exercice terminé seulement, quel que soit le droit de celui qui
	 * regarde : sur une simulation, les montants sont projetés au dernier jour de l'exercice et
	 * bougeront encore, et une coche posée sur eux serait déjà périmée. Celles déjà posées ne sont
	 * pas perdues pour autant, elles réapparaissent quand l'exercice est terminé.
	 */
	public static function getScreenChecks(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $checksData): array {

		$checks = self::getChecks($eStructure, $eFinancialYear, $checksData);

		foreach($checks as &$check) {
			if($check['key'] === ReconciliationLib::CHECK_ACCRUAL) {
				$check = ClosingAccrualLib::getScreenData($eFinancialYear, $check) + $check;
			}
		}
		unset($check);

		$cCheck = $eFinancialYear->isClosingSimulation()
			? new \Collection()
			: CheckLib::getByFinancialYear($eFinancialYear);

		return array_map(fn(array $check) => self::withCheck($check, $cCheck), $checks);

	}

	/**
	 * Le point, avec la coche « j'ai vérifié » qui le concerne. Les deux signatures sont posées : l'UI a
	 * besoin des deux pour dire ce qui a changé, et ce n'est pas à elle de les calculer. L'affichage
	 * et l'aperçu d'un point passent tous deux par ici, pour que le bouton rendu sous une pesée dise
	 * la même chose dans les deux.
	 */
	public static function withCheck(array $check, \Collection $cCheck): array {

		$check['checked'] = NULL;
		$check['checkedChanged'] = FALSE;

		// Une coche ne lève pas un point bloquant. Celle du point des emprunts a pu être posée quand il
		// n'était qu'informatif, et ses chiffres n'ont pas à bouger pour qu'il bloque : la garder le
		// sortirait de l'écran pendant que la clôture reste refusée.
		if($cCheck->offsetExists($check['key']) === FALSE or $check['status'] === self::STATUS_BLOCKING) {
			return $check;
		}

		$eCheck = $cCheck[$check['key']];

		$check['checked'] = $eCheck;
		$check['signature'] = self::getCheckSignature($check);
		$check['checkedChanged'] = self::hasSignatureChanged($eCheck['signature'], $check['signature']);

		return $check;

	}

	/**
	 * Le verdict du point des FNP et FAE. À l'engagement, il reste informatif. En trésorerie, une
	 * pièce encore due au dernier jour est une charge ou un produit que rien n'a fait entrer dans
	 * l'exercice : le point la signale tant que l'écriture n'est pas passée telle qu'il la propose, et
	 * « J'ai vérifié » le ferme comme tout point à surveiller (arbitrage du 09/10/2026,
	 * directions A et C de la planche du lot créances et dettes).
	 */
	private static function getAccrualStatus(FinancialYear $eFinancialYear, array $candidates, \Collection $cOperationWritten, array $entryData): string {

		if($eFinancialYear->isCashAccounting() === FALSE or $candidates === []) {
			return self::STATUS_INFO;
		}

		if($cOperationWritten->notEmpty() and $entryData['isDiverging'] === FALSE and $entryData['newCandidates'] === 0) {
			return self::STATUS_OK;
		}

		return self::STATUS_WATCH;

	}

	public static function getSaleBreakdownCheck(array $data, ?array $amounts = NULL): array {

		$cOperationWritten = $data['cOperationSaleBreakdown'];

		$balances = \financialYear\ClosingSaleBreakdownLib::getBalances($data['trialBalanceSaleBreakdown'], $cOperationWritten, $data['cAccountPlan']);
		$targets = \financialYear\ClosingSaleBreakdownLib::getTargets($data['cAccountPlan']);
		$amounts ??= \financialYear\ClosingSaleBreakdownLib::getWrittenAmounts($targets, $cOperationWritten);

		$entryData = \financialYear\ClosingSaleBreakdownLib::getEntryData($balances, $targets, $amounts, $cOperationWritten);

		$isWritten = $cOperationWritten->notEmpty();

		return [
			'key' => ReconciliationLib::CHECK_SALE_BREAKDOWN,
			'theme' => self::THEME_COMPLETE,
			'phase' => self::PHASE_ENTRY,
			'status' => (($isWritten and $entryData['isDiverging'] === FALSE) or $entryData['total'] === 0.0) ? self::STATUS_OK : self::STATUS_WATCH,
			'weight' => count($balances),
			// Pas sous `balances`, que le rapprochement à une pièce extérieure lit comme les comptes à
			// confronter : ces soldes-ci ne se confrontent à rien.
			'saleBalances' => $balances,
			'saleTargets' => $targets,
			'cOperationWritten' => $cOperationWritten,
			'writtenHash' => ReconciliationLib::getEntryHash($data['cReconciliationSaleBreakdown']),
			'isWritten' => $isWritten,
		] + $entryData;

	}

	/**
	 * Ce que la part privée lit en base : les groupes passés de l'exercice et ceux de l'exercice
	 * précédent, qui préremplissent les pourcentages, et la TVA déduite sur chaque charge.
	 *
	 * Rien n'est lu quand aucune charge mixte n'est mouvementée et qu'aucun groupe n'est passé.
	 */
	private static function getPrivateShareData(FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, array $trialBalance): array {

		$cReconciliation = ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_PRIVATE_SHARE);

		if($trialBalance === [] and $cReconciliation->empty()) {
			return [
				'trialBalance' => [],
				'vat' => [],
				'cReconciliation' => $cReconciliation,
				'cOperationWrittenByCharge' => [],
				'cOperationPreviousByCharge' => [],
				'previousTotals' => [],
			];
		}

		$cReconciliationPrevious = ReconciliationLib::getByCheck($eFinancialYearPrevious, ReconciliationLib::CHECK_PRIVATE_SHARE);

		$hashes = array_values(array_filter(array_merge(
			$cReconciliation->getColumn('hash'),
			$cReconciliationPrevious->getColumn('hash')
		)));

		$cOperation = ($hashes === []) ? new \Collection() : \journal\OperationLib::getByHashes($hashes);

		$cOperationPreviousByCharge = ClosingPrivateShareLib::getWrittenByCharge($cReconciliationPrevious, $cOperation);

		$previousTotals = [];

		if($cOperationPreviousByCharge !== []) {
			foreach(\journal\OperationLib::getTotalsByAccount($eFinancialYearPrevious, \account\AccountSetting::PRIVATE_SHARE_CHARGE_CLASSES) as $eOperation) {
				$previousTotals[$eOperation['accountLabel']] = round($eOperation['total'], 2);
			}
		}

		return [
			'trialBalance' => $trialBalance,
			'vat' => \journal\OperationLib::getDeductibleVatByCharge($eFinancialYear, \account\AccountSetting::PRIVATE_SHARE_CHARGE_CLASSES),
			'cReconciliation' => $cReconciliation,
			'cOperationWrittenByCharge' => ClosingPrivateShareLib::getWrittenByCharge($cReconciliation, $cOperation),
			'cOperationPreviousByCharge' => $cOperationPreviousByCharge,
			'previousTotals' => $previousTotals,
		];

	}

	/**
	 * Le point de la part privée, avec les pourcentages postés quand l'écran les envoie, ceux des groupes
	 * passés sinon, et à défaut ceux de l'exercice précédent.
	 *
	 * Un point pour information : une part privée n'existe pas partout, et qui la sort déjà à la saisie
	 * coche « J'ai vérifié ». Les groupes passés le rendent conforme tant qu'ils correspondent aux
	 * charges du moment.
	 */
	public static function getPrivateShareCheck(FinancialYear $eFinancialYear, array $data, ?array $rates = NULL): array {

		$privateShare = $data['privateShare'];
		$cOperationWrittenByCharge = $privateShare['cOperationWrittenByCharge'];

		$partners = ClosingPrivateShareLib::getPartners($eFinancialYear, $data['cAccountPlan']);
		$balances = ClosingPrivateShareLib::getBalances($privateShare['trialBalance'], $privateShare['vat'], $cOperationWrittenByCharge, $data['cAccountPlan']);

		$writtenRates = [];

		foreach($cOperationWrittenByCharge as $accountLabel => $cOperationWritten) {
			$writtenRates[$accountLabel] = ClosingPrivateShareLib::getWrittenRates($cOperationWritten, $accountLabel, $balances[$accountLabel]['total'], $partners);
		}

		$isWritten = ($cOperationWrittenByCharge !== []);

		$rates ??= $isWritten
			? array_filter($writtenRates)
			: ClosingPrivateShareLib::getPreviousRates($privateShare['cOperationPreviousByCharge'], $privateShare['previousTotals'], $balances, $partners);

		$entryData = ClosingPrivateShareLib::getEntryData($balances, $partners, $rates, $writtenRates, $cOperationWrittenByCharge, $data['cAccountPlan']);

		$cOperationWritten = new \Collection();

		foreach($cOperationWrittenByCharge as $cOperationCharge) {
			$cOperationWritten->mergeCollection($cOperationCharge);
		}

		return [
			'key' => ReconciliationLib::CHECK_PRIVATE_SHARE,
			'theme' => self::THEME_COMPLETE,
			'phase' => self::PHASE_INVENTORY,
			'status' => ($isWritten and $entryData['isDiverging'] === FALSE) ? self::STATUS_OK : self::STATUS_INFO,
			'weight' => 0,
			// Pas sous `balances`, que le rapprochement à une pièce extérieure lit comme les comptes à
			// confronter : ces soldes-ci ne se confrontent à rien.
			'privateShares' => $balances,
			'partners' => $partners,
			'insuranceLine' => ClosingPrivateShareLib::getInsuranceLine($balances),
			'cReconciliation' => $privateShare['cReconciliation'],
			'cOperationWritten' => $cOperationWritten,
			'writtenLines' => ClosingPrivateShareLib::getWrittenLines($cOperationWritten, $partners),
			'isWritten' => $isWritten,
		] + $entryData;

	}

	/**
	 * Les comptes soldés sortent de l'affichage.
	 *
	 * Un compte qui a bougé puis s'est soldé reste dans l'extrait de balance, parce qu'il a bien eu
	 * des mouvements. Mais une ligne à 0,00 € n'apprend rien à qui vient confronter des montants à
	 * une pièce extérieure — elle allonge la carte sans rien y ajouter.
	 *
	 * L'arrondi précède la comparaison : une différence de flottants laisse un résidu qui ferait
	 * survivre une ligne dont le montant affiché dit pourtant 0,00 €.
	 */
	public static function removeNullBalances(array $balances): array {

		return array_filter(
			$balances,
			fn($balance) => round($balance['debit'] - $balance['credit'], 2) !== 0.0
		);

	}

	/**
	 * Les soldes à confronter à l'avis annuel de la MSA : la charge personnelle de l'exploitant d'un
	 * côté, ce qui reste dû à la caisse de l'autre.
	 *
	 * Le compte des salariés en est écarté. Côté charges le plan comptable sépare déjà l'exploitant
	 * (646) des salariés (645), mais côté tiers tout ce qui va à la MSA atterrit sous 431 : sans ce
	 * retrait, la part salariale se retrouverait dans un rapprochement qui ne la concerne pas.
	 *
	 * Aucune requête ici : les soldes arrivent par la page.
	 */
	public static function mergeSocialBalances(array $charges, array $msa): array {

		return $charges + array_filter(
			$msa,
			fn($accountLabel) => str_starts_with($accountLabel, \account\AccountSetting::MSA_EMPLOYEE_CLASS) === FALSE,
			ARRAY_FILTER_USE_KEY
		);

	}

	/**
	 * Où ranger la pièce d'un point, une fois vérifié que ce point l'accepte.
	 *
	 * Rend le couple type / référence que `FileLib` attend. Le type vient de la clé du point ; la
	 * référence est le compte pour l'emprunt, qui en a un tableau par ligne, et la chaîne vide pour
	 * la MSA, dont l'avis est unique.
	 *
	 * Le contrôle porte sur le compte reçu, jamais sur la seule clé : un POST se fabrique à la main,
	 * et une pièce rangée sous un compte que l'exercice ne mouvemente pas ne serait plus jamais
	 * relue par personne, tout en occupant la place de dix mégaoctets.
	 *
	 * Journalise plutôt que de lever : l'appelant tient un FailWatch, et c'est lui qui décide de la
	 * réponse — une redirection pour un envoi de fichier, des instructions ajax ailleurs.
	 */
	public static function getReconciliationFileTarget(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $checkKey, string $reference): array {

		if(in_array($checkKey, ReconciliationLib::CHECK_KEYS) === FALSE) {
			\Fail::log('Reconciliation::checkNotReconcilable');
			return ['', ''];
		}

		$checks = self::getChecks($eStructure, $eFinancialYear, self::getChecksData($eStructure, $eFinancialYear));
		$check = NULL;

		foreach($checks as $candidate) {
			if($candidate['key'] === $checkKey) {
				$check = $candidate;
			}
		}

		if($check === NULL) {
			\Fail::log('Reconciliation::checkNotReconcilable');
			return ['', ''];
		}

		return ReconciliationLib::getFileTarget($check, $reference);

	}

	/**
	 * L'écart, l'écriture et la ligne d'un compte donné, tels que le point les porte.
	 *
	 * Sert à l'action qui passe l'écriture : elle relit le point plutôt que de croire ce que le
	 * navigateur lui envoie, et doit ensuite retrouver la ligne visée. Les deux points en portent
	 * une par compte — un avis MSA par exploitant, un tableau d'amortissement par emprunt.
	 *
	 * Rend un rapprochement vide quand le compte n'appartient pas au point : c'est le refus, et
	 * l'appelant le distingue d'un écart sans écriture proposée, qui n'est pas la même erreur.
	 *
	 * Aucune requête : le point arrive tel que getChecks() l'a construit.
	 */
	public static function getReconciliationEntry(array $check, string $reference): array {

		foreach($check['balances'] as $accountLabel => $balance) {

			if((string)$accountLabel === $reference) {
				return [$balance['gap'], $balance['entry'], $balance['eReconciliation']];
			}

		}

		return [NULL, [], new Reconciliation()];

	}

	/**
	 * Les lignes d'écriture d'un compte, recalculées avec la ventilation que l'utilisateur a saisie.
	 *
	 * Le point porte déjà une écriture, calculée sans part d'assurance : c'est celle que l'écran
	 * propose par défaut. Au moment d'écrire, la ventilation change les montants, et il faut la
	 * refaire — reprendre celle de l'affichage écrirait tout en intérêts quoi que l'utilisateur ait
	 * saisi. La ventilation ne concerne que les emprunts ; sur les cotisations elle vaut zéro et ne
	 * change rien, la contrepartie n'ayant qu'un compte possible.
	 *
	 * Aucune requête : les comptes ont été résolus une fois par la page.
	 */
	public static function getReconciliationEntryLines(array $check, string $reference, float $insurance): array {

		foreach($check['balances'] as $accountLabel => $balance) {

			if((string)$accountLabel !== $reference) {
				continue;
			}

			return ReconciliationLib::getEntryLines(
				$check['key'],
				(float)$balance['gap'],
				$balance['entryAccounts'],
				$insurance
			);

		}

		return [];

	}

	/**
	 * Deux lignes de ce point portent-elles le même intitulé de compte ?
	 *
	 * Le cas est courant et il gêne : une structure qui tient un sous-compte de cotisations par
	 * exploitant ne les nomme pas forcément dans son plan comptable. Le plan ne connaît alors que le
	 * compte générique, chaque ligne hérite du même intitulé, et l'écran affiche deux fois
	 * « Cotisations sociales personnelles de l'exploitant » sans dire lequel est celui de qui.
	 * Mesuré sur la structure de référence, dont le plan ne contient que le compte 646 pour trois
	 * sous-comptes mouvementés.
	 *
	 * Aucune requête : le point arrive tel que getChecks() l'a construit.
	 */
	public static function hasAmbiguousLabels(array $check): bool {

		$labels = array_column($check['balances'] ?? [], 'accountLabel');

		return (count($labels) > 1 and count(array_unique($labels)) < count($labels));

	}

	/**
	 * Ce point porte-t-il un écart entre un solde et la pièce qui lui fait face ?
	 *
	 * Sert à la tête de la pile des points à confronter, repliée par défaut : sans ce décompte, un
	 * écart constaté et l'écriture qu'il appelle resteraient cachés derrière un titre qui ne dit rien.
	 *
	 * Les deux formes cohabitent : la MSA porte un écart unique, les emprunts et le relevé bancaire un
	 * par compte. Un point sans rapprochement, comme la TVA, n'en porte aucun et rend faux.
	 *
	 * Aucune requête : le point arrive tel que getChecks() l'a construit.
	 */
	public static function hasReconciliationGap(array $check): bool {

		if(($check['gap'] ?? NULL) !== NULL and round($check['gap'], 2) !== 0.0) {
			return TRUE;
		}

		foreach($check['balances'] ?? [] as $balance) {

			if(($balance['gap'] ?? NULL) !== NULL and round($balance['gap'], 2) !== 0.0) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le virement de TVA a-t-il déjà été écrit ?
	 *
	 * Une seule écriture pour tout le point, contrairement aux deux autres, où chaque compte porte la
	 * sienne : c'est un virement de fin de période, pas la régularisation d'un écart. Le hash vit donc
	 * sur l'une des deux lignes, celle du compte d'arrivée du moment, et il suffit d'en trouver une.
	 */
	public static function hasVatEntry(\Collection $cReconciliation): bool {

		return (self::getVatEntryHash($cReconciliation) !== NULL);

	}

	/** Le groupe d'écritures que le virement de TVA a produit, ou NULL. */
	public static function getVatEntryHash(\Collection $cReconciliation): ?string {

		return ReconciliationLib::getEntryHash($cReconciliation);

	}

	/**
	 * Les lignes de l'écriture de TVA, recalculées avec la destination que l'utilisateur a désignée.
	 *
	 * Le point en porte déjà une, calculée avec ce que la déclaration ou l'écriture précédente
	 * disaient : c'est celle que l'écran montre. Au moment d'écrire, le bouton cliqué peut dire autre
	 * chose — c'est tout l'objet du choix — et reprendre celle de l'affichage écrirait au compte que
	 * l'utilisateur vient précisément de ne pas choisir.
	 *
	 * Aucune requête : les comptes ont été résolus une fois par la page.
	 */
	public static function getVatEntryLines(array $check, string $creditDestination): array {

		$entry = ReconciliationLib::getVatEntryLines(
			$check['toClear'],
			$check['net'],
			$check['entryAccounts'],
			$creditDestination
		);

		// L'arrondi porte sur le compte d'arrivée confronté : une autre destination l'écarte.
		$entryRounded = self::getVatRoundedEntry($entry, $check['written'], $check['rounding'], $check['roundingAccounts']);

		return ($entryRounded === []) ? $entry : $entryRounded;

	}

	/**
	 * L'écriture de virement augmentée de l'arrondi, vide quand il n'y a pas d'arrondi à y porter.
	 *
	 * Le virement à proposer, ou celui déjà passé quand il n'y a plus rien à virer : un montant déclaré
	 * saisi après l'enregistrement fait apparaître l'arrondi sur une écriture qui ne le porte pas, et
	 * c'est elle qu'il faut réenregistrer.
	 */
	public static function getVatRoundedEntry(array $entry, array $written, array $rounding, array $accountsRounding): array {

		if($rounding === []) {
			return [];
		}

		$entryTransfer = ($entry === []) ? $written : $entry;

		if($entryTransfer === []) {
			return [];
		}

		return ReconciliationLib::withVatRounding($entryTransfer, $rounding, $accountsRounding);

	}

	/**
	 * Les deux lignes de l'arrondi, vides quand l'écart avec la déclaration n'en est pas un.
	 *
	 * L'arrondi se mesure sur le virement seul, sans celui qu'une écriture passée porterait déjà : un
	 * montant déclaré corrigé après l'enregistrement s'arrondit contre les centimes de la comptabilité,
	 * pas contre le premier arrondi. Une confrontation sans écart n'a rien à arrondir, même quand
	 * l'écriture passée en porte un.
	 */
	private static function getVatRounding(array $reconciliation, array $balances, array $entry, array $written, array $accountsRounding, float $net, array $data, ?string $destination): array {

		$gaps = array_filter($reconciliation, fn($balance) => ($balance['gap'] !== NULL and round($balance['gap'], 2) !== 0.0));

		if($gaps === []) {
			return [];
		}

		$writtenTransfer = self::withoutVatRounding($written, $accountsRounding);

		if($entry !== [] or $writtenTransfer === $written) {
			return ReconciliationLib::getVatRoundingLines($reconciliation, $accountsRounding);
		}

		$accountsTransfer = self::withVatEntryEffect($balances, array_merge(self::reverseLines($written), $writtenTransfer), $data['cAccountPlan'], $written);
		$reconciliationTransfer = self::withVatReconciliation($accountsTransfer, $net, $data['cReconciliationVat'], $data['cFileVat'], $data['cAccountPlan'], $destination);

		return ReconciliationLib::getVatRoundingLines($reconciliationTransfer, $accountsRounding);

	}

	/**
	 * L'écriture passée sans son arrondi : la ligne du 658 ou du 758 retourne au compte d'arrivée, qui
	 * en était la contrepartie et que l'écriture finit toujours par mouvementer.
	 */
	private static function withoutVatRounding(array $written, array $accountsRounding): array {

		$labelsRounding = [(string)$accountsRounding['charge']['accountLabel'], (string)$accountsRounding['product']['accountLabel']];
		$arrivalLabels = array_map(fn($class) => \account\AccountLabelLib::pad($class), [ReconciliationLib::VAT_DEBIT, ReconciliationLib::VAT_CREDIT, ReconciliationLib::VAT_REIMBURSE]);

		$linesArrival = array_values(array_filter($written, fn($line) => in_array((string)$line['accountLabel'], $arrivalLabels, TRUE)));

		if($linesArrival === []) {
			return $written;
		}

		return array_map(function($line) use($labelsRounding, $linesArrival) {

			if(in_array((string)$line['accountLabel'], $labelsRounding, TRUE)) {
				$line['accountLabel'] = $linesArrival[0]['accountLabel'];
				$line['eAccount'] = $linesArrival[0]['eAccount'];
			}

			return $line;

		}, $written);

	}

	/** Les lignes d'une écriture dans l'autre sens, pour en retrancher l'effet. */
	private static function reverseLines(array $lines): array {

		return array_map(function($line) {
			$line['type'] = ($line['type'] === \journal\Operation::DEBIT) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;
			return $line;
		}, $lines);

	}

	/**
	 * Les deux comptes de l'arrondi, ceux de la liquidation : 658 en charge, 758 en produit.
	 *
	 * La racine exacte et non `findByAccountNumber()`, qui remonterait d'un 658 supprimé jusqu'à la
	 * classe 65 et écrirait sur un regroupement. Un compte absent du plan ne reçoit rien, et l'écran
	 * décrit alors l'écart comme les autres.
	 */
	public static function getVatRoundingAccounts(\Collection $cAccount): array {

		$accounts = [];

		foreach(['charge' => \account\AccountSetting::CHARGES_OTHER_CLASS, 'product' => \account\AccountSetting::PRODUCT_OTHER_CLASS] as $key => $class) {

			$accounts[$key] = [
				'eAccount' => $cAccount->offsetExists($class) ? $cAccount[$class] : new \account\Account(),
				'accountLabel' => \account\AccountLabelLib::pad($class),
			];

		}

		return $accounts;

	}

	/**
	 * Où va le crédit de TVA : reporté sur l'exercice suivant, ou remboursé par l'État.
	 *
	 * Trois sources, dans cet ordre de fiabilité, et le premier qui répond l'emporte.
	 *
	 * La déclaration menée à son terme, d'abord : sa case 8002 porte ce dont le remboursement est
	 * demandé, sur les trois formulaires. C'est la seule source qui dise la décision elle-même, et non
	 * une trace de ce qu'elle a produit. Une déclaration en brouillon ne compte pas — rien n'y est
	 * arrêté.
	 *
	 * L'écriture déjà passée ensuite : si la clôture a écrit, elle a écrit quelque part, et
	 * réenregistrer ne doit pas changer de compte en silence.
	 *
	 * Sinon NULL, et c'est à l'exploitant de dire. On ne devine pas : mesuré le 2026-08-24, quatre
	 * structures de développement reportent et quatre se font rembourser. Un défaut se tromperait une
	 * fois sur deux, sur une écriture qui touche un compte de bilan.
	 */
	public static function getVatCreditDestination(\vat\Declaration $eDeclaration, array $written): ?string {

		if($eDeclaration->notEmpty() and $eDeclaration['status'] !== \vat\Declaration::DRAFT) {

			$refund = round((float)($eDeclaration['data']['8002'] ?? 0), 2);

			return ($refund > 0) ? ReconciliationLib::VAT_REFUND : ReconciliationLib::VAT_REPORT;

		}

		foreach($written as $line) {

			if(str_starts_with((string)$line['accountLabel'], ReconciliationLib::VAT_REIMBURSE)) {
				return ReconciliationLib::VAT_REFUND;
			}

			if(str_starts_with((string)$line['accountLabel'], ReconciliationLib::VAT_CREDIT)) {
				return ReconciliationLib::VAT_REPORT;
			}

		}

		return NULL;

	}

	/**
	 * La dernière déclaration de l'exercice menée à son terme, vide s'il n'y en a pas.
	 *
	 * La dernière, parce qu'une structure au réel en dépose quatre ou douze : c'est celle qui clôt la
	 * période qui porte le sort du crédit. Un brouillon n'est pas retenu, rien n'y étant arrêté.
	 */
	public static function getVatDeclaration(FinancialYear $eFinancialYear): \vat\Declaration {

		return \vat\Declaration::model()
			->select(\vat\Declaration::getSelection())
			->whereTo('>=', $eFinancialYear['startDate'])
			->whereTo('<=', $eFinancialYear['endDate'])
			->whereStatus('!=', \vat\Declaration::DRAFT)
			->sort(['to' => SORT_DESC])
			->get();

	}

	/**
	 * Où lire, sur la déclaration, les deux montants que la clôture confronte.
	 *
	 * Les numéros viennent des formulaires du produit, qui les portent déjà pour la saisie assistée :
	 * les inventer serait la dernière chose à faire sur un document officiel, et ils changent d'un
	 * CERFA à l'autre. Le crédit à reporter est ligne 27 sur une CA3, 51 sur une CA12, 38 sur une
	 * CA12A ; la TVA due ligne 28, 28 et 23.
	 *
	 * Rien pour un formulaire inconnu : mieux vaut ne pas guider que guider vers une case fausse.
	 */
	public static function getVatCerfaLines(?string $cerfa): array {

		return match($cerfa) {

			// La ligne du remboursement est celle de la case 8002, la même sur les trois formulaires :
			// c'est là que se lit ce dont le remboursement est demandé.
			\vat\Declaration::CA3 => ['debit' => s("ligne 28"), 'credit' => s("ligne 27"), 'refund' => s("ligne 26")],
			\vat\Declaration::CA12 => ['debit' => s("ligne 28"), 'credit' => s("ligne 51"), 'refund' => s("ligne 50")],
			\vat\Declaration::CA12A => ['debit' => s("ligne 23"), 'credit' => s("ligne 38"), 'refund' => s("ligne 37")],

			default => [],

		};

	}

	/**
	 * Ce que les comptes de TVA disent au dernier jour, et ce qu'il faudrait en virer.
	 *
	 * Ne retient que la TVA déductible et la TVA collectée : ce sont les seules que la déclaration
	 * solde. Les acomptes, la TVA à régulariser et les comptes intracommunautaires ont leur propre
	 * vie et ne se virent pas en fin de période.
	 *
	 * ⚠️ `44567`, le crédit à reporter, commence par `4456` comme la TVA déductible. L'écarter est
	 * indispensable : sans cela, un crédit reporté de l'an dernier serait compté comme de la TVA
	 * déductible de l'exercice et le net serait faux du montant du report.
	 *
	 * Le signe du net suit celui d'un solde comptable : positif, la structure a payé plus de TVA
	 * qu'elle n'en a collecté, et un crédit lui est dû.
	 */
	public static function getVatAmounts(array $balances, \Collection $cAccount = new \Collection()): array {

		$toClear = [];
		$net = 0.0;

		foreach($balances as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;

			if(self::isVatToClear($accountLabel) === FALSE) {
				continue;
			}

			$amount = round($balance['debit'] - $balance['credit'], 2);

			if($amount === 0.0) {
				continue;
			}

			$toClear[$accountLabel] = [
				'amount' => $amount,
				'label' => $balance['accountLabel'],
				'eAccount' => \account\AccountLib::findByAccountNumber($cAccount, $accountLabel),
			];

			$net += $amount;

		}

		return ['toClear' => $toClear, 'net' => round($net, 2)];

	}

	/**
	 * Un compte que la déclaration solde : TVA déductible, collectée, et acomptes versés.
	 *
	 * L'acompte a sa place ici même s'il n'est ni de la déductible ni de la collectée : c'est de la
	 * TVA déjà versée à l'État, elle s'impute sur ce que la déclaration réclame, et elle se solde donc
	 * avec le reste au dernier jour. L'oublier surestimerait la dette du montant des acomptes.
	 *
	 * La TVA due intracommunautaire (4452) aussi, et pour une raison de symétrie : une acquisition
	 * intracommunautaire s'autoliquide, la même somme allant à la déductible (445662) et au dû (4452).
	 * Ne prendre que la première comptait un crédit qui n'existe pas — vu sur une structure réelle,
	 * 128,74 € des deux côtés dont un seul entrait dans le net.
	 *
	 * Le reste de la famille 4458 n'y est pas, et chaque exclusion a sa raison. Le crédit reporté
	 * (44567) et le remboursement demandé (44583) sont des comptes d'**arrivée** : les solder
	 * annulerait l'écriture qu'on vient de proposer. La TVA sur factures non parvenues et à établir
	 * (44586, 44587) suit le sort des FNP et FAE, pas celui d'une déclaration.
	 *
	 * ⚠️ La racine `4458` est mouvementée sur trois bases de développement, et jamais pour de la TVA :
	 * cotisations MSA mensualisées sur l'une, frais de notaire sur une autre. Le tableau des soldes la
	 * signale comme regroupement ; elle n'entre pas dans le calcul.
	 */
	private static function isVatToClear(string $accountLabel): bool {

		// Le crédit reporté porte le préfixe de la TVA déductible : l'écarter d'abord.
		if(str_starts_with($accountLabel, \account\AccountSetting::VAT_CREDIT_CLASS)) {
			return FALSE;
		}

		return (
			str_starts_with($accountLabel, \account\AccountSetting::VAT_BUY_CLASS_PREFIX) or
			str_starts_with($accountLabel, \account\AccountSetting::VAT_SELL_CLASS_PREFIX) or
			str_starts_with($accountLabel, \account\AccountSetting::VAT_DEPOSIT_CLASS) or
			str_starts_with($accountLabel, \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS)
		);

	}

	/**
	 * Les lignes de l'écriture de TVA déjà enregistrée, vides tant qu'il n'y en a pas.
	 *
	 * Sans elles, le tableau des soldes devient faux dès l'écriture passée : la balance la contient,
	 * le compte d'arrivée paraît alors porter un solde d'avant la clôture, et l'avertissement qui
	 * signale une TVA mal ventilée se déclenche sur l'écriture qu'on vient de proposer soi-même.
	 * Vu en enregistrant pour de bon sur une structure réelle.
	 */
	public static function getVatWrittenEntry(\Collection $cReconciliation, \Collection $cAccount = new \Collection()): array {

		$hash = self::getVatEntryHash($cReconciliation);

		if($hash === NULL) {
			return [];
		}

		$lines = [];

		foreach(\journal\OperationLib::getByHash($hash) as $eOperation) {

			// Le compte du plan et non un élément vide : une fois l'écriture passée, les comptes qu'elle
			// a soldés sortent de la balance, et c'est d'ici que le tableau tire leur intitulé.
			$lines[] = [
				'accountLabel' => (string)$eOperation['accountLabel'],
				'type' => $eOperation['type'],
				'amount' => (float)$eOperation['amount'],
				'eAccount' => \account\AccountLib::findByAccountNumber($cAccount, (string)$eOperation['accountLabel']),
			];

		}

		return $lines;

	}

	/**
	 * Chaque compte de TVA, avec son solde d'aujourd'hui et celui que l'écriture laisserait.
	 *
	 * Montrer les soldes actuels ne suffit pas : c'est ce que l'écriture en fera qui intéresse, et
	 * personne ne devrait avoir à l'additionner de tête sur cinq lignes. La colonne d'après rend
	 * l'écriture lisible avant de l'enregistrer — les comptes de la période s'y soldent, ceux qui
	 * portent un reliquat d'une déclaration antérieure gardent le leur, et le compte d'arrivée
	 * apparaît même s'il n'a jamais bougé.
	 *
	 * Aucune requête : les soldes et l'écriture arrivent construits.
	 */
	public static function withVatEntryEffect(array $balances, array $entry, \Collection $cAccount = new \Collection(), array $written = []): array {

		// Trois sources pour un même tableau, et il faut les trois. La balance donne le solde
		// d'aujourd'hui. L'écriture déjà passée est **dedans** : elle se retranche pour retrouver le
		// solde d'avant la clôture, sans quoi le compte d'arrivée paraîtrait porter un solde antérieur
		// et l'avertissement qui signale une TVA mal ventilée se déclencherait sur notre propre
		// écriture. Et l'écriture proposée n'y est pas encore : elle s'ajoute pour donner l'après.
		//
		// Un compte que l'écriture a soldé sort de la balance — `removeNullBalances()` retire tout
		// solde nul —, d'où le passage par l'union des trois listes plutôt que par la seule balance.
		$writtenEffect = self::sumVatEffect($written);
		$entryEffect = self::sumVatEffect($entry);

		$current = [];
		$labels = [];

		foreach($balances as $accountLabel => $balance) {
			$accountLabel = (string)$accountLabel;
			$current[$accountLabel] = round($balance['debit'] - $balance['credit'], 2);
			$labels[$accountLabel] = ['detail' => $balance['accountDetail'] ?? $accountLabel, 'description' => $balance['accountLabel']];
		}

		foreach([$written, $entry] as $lines) {

			foreach($lines as $line) {

				$accountLabel = (string)$line['accountLabel'];

				if(isset($labels[$accountLabel]) === FALSE) {
					$labels[$accountLabel] = ['detail' => $accountLabel, 'description' => $line['eAccount']['description'] ?? ''];
				}

			}

		}

		$accounts = [];

		foreach($labels as $accountLabel => $label) {

			$before = round(($current[$accountLabel] ?? 0.0) - ($writtenEffect[$accountLabel] ?? 0.0), 2);
			$after = round($before + ($writtenEffect[$accountLabel] ?? 0.0) + ($entryEffect[$accountLabel] ?? 0.0), 2);

			$accounts[$accountLabel] = [
				'accountLabel' => $accountLabel,
				'accountDetail' => $label['detail'],
				'description' => $label['description'],
				'before' => $before,
				'after' => $after,
				// Jamais mouvementé, ce qui n'est pas « soldé » : un compte qu'on a vidé et un compte
				// dont on ne s'est jamais servi ont le même solde et ne disent pas la même chose. Le
				// second n'existe ici que parce que l'écriture le fera exister.
				'moved' => (round($before, 2) !== 0.0),
				// Un compte qui en regroupe d'autres n'est pas un compte sur lequel on écrit. Le
				// critère est le plan lui-même et non une longueur de numéro : le plan agricole tient
				// des feuilles à cinq chiffres (44551) comme à six (445662), et une règle de longueur
				// accuserait les unes ou laisserait passer les autres.
				'isRoot' => self::hasChildAccount($cAccount, $accountLabel),
			];

		}

		// Le compte d'arrivée qui portait déjà quelque chose avant le virement : deux causes possibles,
		// aussi légitimes l'une que l'autre, et le logiciel ne sait pas trancher. Il le dit.
		foreach([ReconciliationLib::VAT_DEBIT, ReconciliationLib::VAT_CREDIT] as $class) {

			$accountLabel = \account\AccountLabelLib::pad($class);

			if(isset($accounts[$accountLabel]) and round($accounts[$accountLabel]['before'], 2) !== 0.0) {
				$accounts[$accountLabel]['wasAlreadyMoved'] = TRUE;
			}

		}

		ksort($accounts);

		return $accounts;

	}

	/** L'effet d'une écriture sur chaque compte, en solde signé. */
	private static function sumVatEffect(array $lines): array {

		$effect = [];

		foreach($lines as $line) {

			$accountLabel = (string)$line['accountLabel'];
			$amount = ($line['type'] === \journal\Operation::DEBIT) ? $line['amount'] : -$line['amount'];

			$effect[$accountLabel] = round(($effect[$accountLabel] ?? 0.0) + $amount, 2);

		}

		return $effect;

	}

	/**
	 * Ce compte n'est-il qu'un regroupement, sur lequel personne ne devrait écrire ?
	 *
	 * Deux conditions, et il faut les deux. Avoir des sous-comptes ne suffit pas : `44566` en a un
	 * (`445662`, la TVA déductible intracommunautaire) et reste le compte sur lequel tout le monde
	 * impute sa TVA déductible ; `44571` de même avec `445719`. Les signaler accuserait la saisie
	 * normale de la moitié des structures.
	 *
	 * D'où le seuil de profondeur : dans le plan agricole, les comptes de TVA sur lesquels on écrit
	 * sont tous à cinq chiffres au moins — 44551, 44562, 44566, 44567, 44571. Ce qui est plus court
	 * regroupe : 445, 4455, 4456, 4458. La seconde condition écarte `4452`, court mais sans
	 * sous-compte, donc bien une feuille malgré ses quatre chiffres.
	 */
	private static function hasChildAccount(\Collection $cAccount, string $accountLabel): bool {

		$class = rtrim($accountLabel, '0');

		if($class === '' or mb_strlen($class) >= self::VAT_LEAF_LENGTH) {
			return FALSE;
		}

		return $cAccount->find(fn($eAccount) => (
			$eAccount['class'] !== $class and
			str_starts_with($eAccount['class'], $class)
		))->notEmpty();

	}

	/**
	 * Les deux lignes du point de TVA : ce qui reste à décaisser, ce qui reste à reporter.
	 *
	 * Deux lignes fixes et non une par compte mouvementé, contrairement aux cotisations : la
	 * déclaration ne détaille pas par compte comptable, elle conclut sur un seul montant, dans l'une
	 * de ses deux cases. La colonne comptable ne porte donc un chiffre que sur une des deux lignes,
	 * celle que le sens du net désigne, et la colonne de saisie accepte l'une ou l'autre — c'est là
	 * que l'utilisateur peut dire que le logiciel s'est trompé de sens.
	 */
	public static function withVatReconciliation(array $accounts, float $net, \Collection $cReconciliation, \Collection $cFile, \Collection $cAccount = new \Collection(), ?string $creditDestination = NULL): array {

		// Le solde du compte d'arrivée une fois l'écriture passée, et non le net calculé. Trois
		// raisons, et chacune suffirait. Un compte d'arrivée peut porter un solde qui ne vient pas de
		// l'exercice — une déclaration comptabilisée et pas encore payée —, et la déclaration le porte
		// aussi : le confronter au net seul annoncerait un désaccord de sens là où les deux
		// s'accordent. Après l'écriture, le net retombe à zéro et les deux lignes affichaient « — »,
		// c'est-à-dire rien à confronter au moment même où tout est en place. Et c'est bien ce solde
		// que la déclaration donne : ce qui restera dû ou à recevoir au 31 décembre.
		//
		// Les numéros complets et non les classes : ce sont des comptes sur lesquels on écrit, et le
		// journal les porte en huit chiffres comme tous les autres.
		$lines = [];

		$creditClass = ($creditDestination === ReconciliationLib::VAT_REFUND)
			? ReconciliationLib::VAT_REIMBURSE
			: ReconciliationLib::VAT_CREDIT;

		foreach(['debit' => ReconciliationLib::VAT_DEBIT, 'credit' => $creditClass] as $side => $class) {

			$accountLabel = \account\AccountLabelLib::pad($class);

			// Le net en secours quand le compte d'arrivée n'est ni mouvementé ni touché par une
			// écriture : c'est le cas d'un plan qui ne le connaît pas, où rien n'a pu être proposé. Ce
			// qui reste dû ou à recevoir existe quand même, et doit rester confrontable.
			$after = isset($accounts[$accountLabel])
				? round($accounts[$accountLabel]['after'], 2)
				: round($net, 2);

			// Le sens du compte décide de ce qu'un solde y signifie : le 44551 est une dette, donc
			// créditeur ; le 44567 une créance, donc débiteur. Un solde à l'envers ne se confronte pas,
			// il se corrige, et la ligne n'a alors rien à annoncer.
			$amount = ($side === 'debit') ? -$after : $after;

			// Le côté sert à trois choses qui doivent rester d'accord : le libellé de la ligne, le
			// numéro de case du formulaire, et le verdict. Un crédit dont le remboursement est demandé
			// n'est ni la même ligne du CERFA ni le même compte qu'un crédit reporté.
			$lineSide = ($side === 'credit' and $creditDestination === ReconciliationLib::VAT_REFUND) ? 'refund' : $side;

			$lines[$accountLabel] = ['label' => $lineSide, 'accounting' => ($amount > 0) ? $amount : NULL];

		}

		$balances = [];

		foreach($lines as $accountLabel => $line) {

			$accountLabel = (string)$accountLabel;

			$eReconciliation = $cReconciliation->offsetExists($accountLabel)
				? $cReconciliation[$accountLabel]
				: new Reconciliation();

			$stated = ($eReconciliation->empty() or $eReconciliation['amount'] === NULL) ? NULL : (float)$eReconciliation['amount'];

			// L'absence de montant comptable vaut zéro pour la comparaison : une déclaration qui porte
			// une somme à payer alors que la comptabilité dégage un crédit doit ressortir en écart, et
			// non passer pour une ligne jamais confrontée.
			$gap = ReconciliationLib::getGap($line['accounting'] ?? 0.0, $stated);

			$balances[$accountLabel] = [
				'accountNumber' => $accountLabel,
				'accountDetail' => $accountLabel,
				'side' => $line['label'],
				'accounting' => $line['accounting'],
				'stated' => $stated,
				'gap' => $gap,
				'eFile' => $cFile->offsetExists($accountLabel) ? $cFile[$accountLabel] : new File(),
				'hasFile' => TRUE,
				'eReconciliation' => $eReconciliation,
				'eAccount' => \account\AccountLib::findByAccountNumber($cAccount, $accountLabel),
			];

		}

		return $balances;

	}

	/**
	 * Chaque compte de cotisations, augmenté de ce que dit l'avis qui lui correspond.
	 *
	 * Même forme que les emprunts, et pour la même raison : la MSA appelle par personne, chaque
	 * exploitant reçoit son avis annuel, et une structure à plusieurs associés tient un sous-compte
	 * par personne. Le rapprochement se fait donc ligne à ligne, chacune avec sa pièce.
	 *
	 * Aucune requête : les soldes, les rapprochements et les pièces arrivent par la page.
	 */
	public static function withSocialReconciliation(array $charges, \Collection $cReconciliation, \Collection $cFile, array $debtAccount = [], \Collection $cAccount = new \Collection()): array {

		$balances = [];

		foreach($charges as $accountLabel => $charge) {

			$accountLabel = (string)$accountLabel;

			$eReconciliation = $cReconciliation->offsetExists($accountLabel)
				? $cReconciliation[$accountLabel]
				: new Reconciliation();

			$stated = ($eReconciliation->empty() or $eReconciliation['amount'] === NULL) ? NULL : (float)$eReconciliation['amount'];

			$eAccount = \account\AccountLib::findByAccountNumber($cAccount, $accountLabel);

			$entryAccounts = [
				'charge' => ['eAccount' => $eAccount, 'accountLabel' => $accountLabel],
				'debt' => $debtAccount ?: ['eAccount' => new \account\Account(), 'accountLabel' => ''],
			];

			// L'avis d'appel se confronte à la charge de l'année, pas à la dette : c'est le total appelé
			// au titre de l'exercice qu'il porte, quelle qu'en soit la part déjà réglée.
			$gap = ReconciliationLib::getGap($charge['amount'], $stated);

			$balances[$accountLabel] = [
				'accountNumber' => $accountLabel,
				'accountLabel' => $charge['label'],
				'accountDetail' => $accountLabel,
				'charge' => $charge['amount'],
				'stated' => $stated,
				'gap' => $gap,
				'eFile' => $cFile->offsetExists($accountLabel) ? $cFile[$accountLabel] : new File(),
				'hasFile' => TRUE,
				'eReconciliation' => $eReconciliation,
				'entryAccounts' => $entryAccounts,
				'entry' => ($gap === NULL) ? [] : ReconciliationLib::getEntryLines(ReconciliationLib::CHECK_SOCIAL, $gap, $entryAccounts),
				// Le compte du plan et son tiers, pour dire de qui est l'avis. `findByAccountNumber()`
				// remonte aux préfixes : le compte rendu n'est celui de la ligne que si la structure l'a
				// vraiment créé, et c'est ce que dit `hasOwnAccount`. Sans lui, on afficherait le tiers du
				// compte générique 646 sur chacune des lignes, et modifier l'un les modifierait toutes.
				'eAccount' => $eAccount,
				'hasOwnAccount' => ($eAccount->notEmpty() and trim($eAccount['class'], '0') === trim($accountLabel, '0')),
				// D'où vient le montant : saisi, ou lu dans la pièce déposée. L'écran doit le dire —
				// un chiffre qu'on n'a pas écrit soi-même se vérifie avant de clôturer dessus.
				'extracted' => ($eReconciliation->notEmpty() and $eReconciliation['source'] === Reconciliation::EXTRACTED),
			];

		}

		return $balances;

	}

	/**
	 * Ce que l'écran met en regard des avis MSA.
	 *
	 * Les charges reviennent **compte par compte** et non en total : la MSA appelle par personne, et
	 * chaque sous-compte 646 correspond à un exploitant et à son avis. Les additionner ferait perdre
	 * ce qui permet justement de rapprocher.
	 *
	 * La dette envers la caisse et ce qui lui a été réglé restent globaux : le compte 431 ne se
	 * ventile pas par personne, et rien ne permettrait de le répartir.
	 *
	 * Les sens ne sont pas interchangeables : une charge est débitrice, une dette créditrice. Les
	 * additionner sans les distinguer donnerait un nombre sans signification comptable.
	 *
	 * Aucune requête : les soldes arrivent par la page.
	 */
	public static function getSocialAmounts(array $balances): array {

		$charges = [];
		$debt = 0.0;
		$paid = 0.0;

		foreach($balances as $accountLabel => $balance) {

			// PHP a fait de la clé un entier si elle n'était que des chiffres, ce qui est le cas de
			// tout numéro de compte : sans ce retour à la chaîne, la comparaison de préfixe repose sur
			// une coercition implicite.
			$accountLabel = (string)$accountLabel;

			if(str_starts_with($accountLabel, (string)\account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS)) {

				$charges[$accountLabel] = [
					'amount' => round($balance['debit'] - $balance['credit'], 2),
					'label' => $balance['accountLabel'],
				];

				continue;

			}

			if(str_starts_with($accountLabel, \account\AccountSetting::MSA_CLASS)) {
				$debt += $balance['credit'] - $balance['debit'];
				// Ce qui a été débité du compte de la caisse pendant l'exercice, c'est-à-dire réglé.
				$paid += $balance['debit'];
			}

		}

		return [
			'charges' => $charges,
			'debt' => round($debt, 2),
			'paid' => round($paid, 2),
		];

	}

	/**
	 * Le compte d'une famille que l'exercice mouvemente réellement, à défaut celui du plan.
	 *
	 * L'écriture proposée doit nommer un compte sur lequel on écrit. Une structure qui tient un
	 * 646100 n'a pas de compte 646000, et proposer la racine reviendrait à suggérer d'ouvrir un
	 * compte que la structure a précisément choisi de ne pas tenir.
	 *
	 * Le premier compte mouvementé de la famille l'emporte, la balance étant triée par numéro. En
	 * l'absence de mouvement — la MSA sans dette au 31/12 en est le cas courant — on retombe sur le
	 * plan, où le compte existe même s'il n'a rien reçu.
	 *
	 * Aucune requête : le plan et les soldes arrivent par la page.
	 */
	public static function findMovedAccount(\Collection $cAccount, array $balances, string $class): array {

		foreach($balances as $accountLabel => $balance) {

			if(str_starts_with((string)$accountLabel, $class)) {
				return [
					'eAccount' => \account\AccountLib::findByAccountNumber($cAccount, (string)$accountLabel),
					'accountLabel' => (string)$accountLabel,
				];
			}

		}

		// Le numéro se déduit de la famille et non du compte trouvé au plan : celui-ci est indexé par
		// des classes courtes, et écrire sur la classe reviendrait à mouvementer un autre compte que
		// celui qu'on a lu. Vu en vrai : l'écriture créditait 16420000 pour un emprunt tenu en
		// 16420405, sans rien solder.
		$accountLabel = \account\AccountLabelLib::pad($class);

		return [
			'eAccount' => \account\AccountLib::findByAccountNumber($cAccount, $accountLabel),
			'accountLabel' => $accountLabel,
		];

	}

	/**
	 * Chaque compte d'emprunt, augmenté de ce que dit son tableau d'amortissement.
	 *
	 * Le capital restant dû est le solde créditeur du compte : un emprunt est une dette, et la
	 * lecture inverse — débit moins crédit — rendrait un capital négatif sur tous les emprunts en
	 * cours.
	 *
	 * Une ligne dont personne n'a saisi le tableau garde `stated` et `gap` à NULL, ce qui n'est pas
	 * la même chose qu'un écart nul : l'écran doit pouvoir distinguer « conforme » de « pas encore
	 * confronté ». C'est la distinction que la clôture perd si on la remplace par un zéro.
	 *
	 * Aucune requête : les soldes, les rapprochements et les pièces arrivent par la page.
	 */
	public static function withLoanReconciliation(array $balances, \Collection $cReconciliation, \Collection $cFile, array $interestsAccount = [], \Collection $cAccount = new \Collection(), array $insuranceAccount = []): array {

		foreach($balances as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;

			$eReconciliation = $cReconciliation->offsetExists($accountLabel)
				? $cReconciliation[$accountLabel]
				: new Reconciliation();

			$stated = ($eReconciliation->empty() or $eReconciliation['amount'] === NULL) ? NULL : (float)$eReconciliation['amount'];

			$balances[$accountLabel]['accountNumber'] = $accountLabel;

			$balances[$accountLabel]['capital'] = round($balance['credit'] - $balance['debit'], 2);
			$balances[$accountLabel]['stated'] = $stated;
			$balances[$accountLabel]['gap'] = ReconciliationLib::getGap($balances[$accountLabel]['capital'], $stated);
			$balances[$accountLabel]['eFile'] = $cFile->offsetExists($accountLabel) ? $cFile[$accountLabel] : new File();
			$balances[$accountLabel]['hasFile'] = TRUE;
			$balances[$accountLabel]['eReconciliation'] = $eReconciliation;
			$balances[$accountLabel]['entryAccounts'] = [
				'interests' => $interestsAccount ?: ['eAccount' => new \account\Account(), 'accountLabel' => ''],
				'insurance' => $insuranceAccount ?: ['eAccount' => new \account\Account(), 'accountLabel' => ''],
				// Le compte de la ligne, à huit chiffres : c'est lui qui porte le solde à régulariser.
				'loan' => ['eAccount' => \account\AccountLib::findByAccountNumber($cAccount, $accountLabel), 'accountLabel' => $accountLabel],
			];

			$balances[$accountLabel]['isDebit'] = ($balances[$accountLabel]['capital'] < 0.0);

			// L'écriture par défaut, sans part d'assurance : c'est celle que l'écran propose, et le
			// champ de ventilation la corrige avant qu'elle ne s'écrive. Un emprunt débiteur n'en a pas :
			// l'écart vient d'un capital qui manque, et des intérêts ne le combleraient qu'en faussant le
			// résultat. doReconcileEntry refuse alors par noEntryToWrite.
			$balances[$accountLabel]['entry'] = ($balances[$accountLabel]['gap'] === NULL or $balances[$accountLabel]['isDebit']) ? [] : ReconciliationLib::getEntryLines(
				ReconciliationLib::CHECK_LOAN,
				$balances[$accountLabel]['gap'],
				$balances[$accountLabel]['entryAccounts']
			);

		}

		return $balances;

	}

	/**
	 * Les intérêts de l'année, emprunt par emprunt, confrontés ensemble au total des comptes 661 que les
	 * tableaux détaillent. Une écriture d'échéance ne dit pas à quel emprunt revient son intérêt : un
	 * seul écart se calcule donc, sur le point, et chaque ligne n'en porte aucun.
	 *
	 * L'écart attend que chaque emprunt ait son montant : la somme d'une partie des tableaux, confrontée
	 * au total de tous, ferait paraître un écart qui n'est qu'une saisie en cours.
	 *
	 * Un emprunt remboursé dans l'année a sa ligne, son compte soldé ayant porté des intérêts. La pièce
	 * est le tableau déposé pour le capital, que la ligne montre sans le gérer.
	 *
	 * Aucune requête.
	 */
	public static function withLoanInterestReconciliation(array $balances, float $total, \Collection $cReconciliation, \Collection $cFileLoan): array {

		foreach($balances as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;

			$eReconciliation = $cReconciliation->offsetExists($accountLabel)
				? $cReconciliation[$accountLabel]
				: new Reconciliation();

			$balances[$accountLabel]['accountNumber'] = $accountLabel;
			$balances[$accountLabel]['stated'] = ($eReconciliation->empty() or $eReconciliation['amount'] === NULL) ? NULL : (float)$eReconciliation['amount'];
			$balances[$accountLabel]['gap'] = NULL;
			$balances[$accountLabel]['eFile'] = $cFileLoan->offsetExists($accountLabel) ? $cFileLoan[$accountLabel] : new File();
			$balances[$accountLabel]['hasFile'] = FALSE;
			$balances[$accountLabel]['eReconciliation'] = $eReconciliation;
			// L'écart des intérêts se lit sur le total : aucune ligne ne propose d'écriture.
			$balances[$accountLabel]['entry'] = [];

		}

		$stated = array_column($balances, 'stated');
		$isComplete = ($stated !== [] and in_array(NULL, $stated, TRUE) === FALSE);

		return [
			'balances' => $balances,
			'total' => $total,
			'stated' => $isComplete ? round(array_sum($stated), 2) : NULL,
			'gap' => $isComplete ? ReconciliationLib::getGap($total, array_sum($stated)) : NULL,
		];

	}

	/**
	 * Les comptes d'un point d'inventaire confrontés à leur pièce : relevé de compte courant d'associé,
	 * justificatif de dépôt de garantie, récapitulatif annuel de paie, relevé de placement.
	 *
	 * Le solde se lit dans le sens où la pièce donne son montant, positif : crédit moins débit pour ce
	 * que la structure doit à un associé, débit moins crédit pour le reste.
	 *
	 * Une pièce par compte, sauf quand une seule couvre toutes les lignes : `$fileAccountLabel` la pose
	 * alors sur la sienne, comme le récapitulatif de paie sur le 641, et les autres lignes se confrontent
	 * au même document sans le redéposer.
	 *
	 * Aucune requête.
	 */
	public static function withBalanceReconciliation(array $balances, \Collection $cReconciliation, \Collection $cFile, bool $isCredit, ?string $fileAccountLabel = NULL): array {

		foreach($balances as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;

			$eReconciliation = $cReconciliation->offsetExists($accountLabel)
				? $cReconciliation[$accountLabel]
				: new Reconciliation();

			$stated = ($eReconciliation->empty() or $eReconciliation['amount'] === NULL) ? NULL : (float)$eReconciliation['amount'];
			$amount = round($isCredit ? $balance['credit'] - $balance['debit'] : $balance['debit'] - $balance['credit'], 2);

			$balances[$accountLabel]['accountNumber'] = $accountLabel;
			$balances[$accountLabel]['amount'] = $amount;
			$balances[$accountLabel]['stated'] = $stated;
			$balances[$accountLabel]['gap'] = ReconciliationLib::getGap($amount, $stated);
			$balances[$accountLabel]['eFile'] = $cFile->offsetExists($accountLabel) ? $cFile[$accountLabel] : new File();
			$balances[$accountLabel]['hasFile'] = ($fileAccountLabel === NULL or $fileAccountLabel === $accountLabel);
			$balances[$accountLabel]['eReconciliation'] = $eReconciliation;
			// Un écart sur ces soldes a plusieurs causes possibles : il se cherche dans les écritures, le
			// logiciel n'en propose pas.
			$balances[$accountLabel]['entry'] = [];

		}

		return $balances;

	}

	/**
	 * Le nombre d'opérations bancaires de l'exercice encore sans écriture, tous comptes confondus.
	 *
	 * Aucune requête : les comptes arrivent tels que CashflowLib::getWaitingByAccount() les a lus.
	 */
	public static function countCashflowWaiting(\Collection $cCashflow): int {

		return (int)$cCashflow->sum('nWaiting');

	}

	/**
	 * Les comptes 512 à confronter au relevé, chacun avec ce que la comptabilité porterait une fois ses
	 * opérations sans écriture enregistrées, et l'écart avec le relevé saisi.
	 *
	 * Un 512 soldé entre aussi dès qu'un compte bancaire qui lui est rattaché a des opérations dans
	 * l'exercice : un solde nul ne prouve pas qu'il est juste, et c'est souvent celui où rien n'a été
	 * saisi. Plusieurs comptes bancaires rattachés au même 512 s'additionnent. Les opérations d'un compte
	 * bancaire sans numéro de compte ne se rapportent à aucun 512 : elles restent au point des
	 * opérations sans écriture.
	 *
	 * L'écart suit getGap() : positif, la comptabilité porterait plus que le relevé. Aucune écriture
	 * n'est proposée : un écart bancaire est une opération manquante ou mal saisie, et l'écrire en
	 * charge la cacherait.
	 *
	 * Un 512 que porte un compte bancaire se nomme comme lui, du nom que lui donne la carte des
	 * opérations, et du nom de chacun quand plusieurs le partagent : c'est sous ce nom que la structure
	 * reconnaît son relevé. Les autres gardent le libellé de leur compte comptable.
	 *
	 * Aucune requête : tout arrive par getChecksData().
	 */
	public static function withBankReconciliation(array $balances, \Collection $cCashflow, \Collection $cReconciliation, \Collection $cFile, \Collection $cBankAccount): array {

		foreach($cCashflow as $eCashflow) {

			$accountLabel = $eCashflow['accountLabel'];

			if($accountLabel !== NULL and array_key_exists($accountLabel, $balances) === FALSE) {
				$balances[$accountLabel] = [
					'account' => NULL,
					'accountDetail' => $accountLabel,
					'debit' => 0.0,
					'credit' => 0.0,
					'accountLabel' => $eCashflow['account']['description'],
				];
			}

		}

		ksort($balances, SORT_STRING);

		foreach($balances as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;

			$cCashflowAccount = $cCashflow->find(fn($eCashflow) => $eCashflow['accountLabel'] === $accountLabel);
			$cBankAccountNamed = $cBankAccount->find(fn($eBankAccount) => $eBankAccount['accountNumber'] !== NULL and \account\AccountLabelLib::pad($eBankAccount['accountNumber']) === $accountLabel);

			$eReconciliation = $cReconciliation->offsetExists($accountLabel)
				? $cReconciliation[$accountLabel]
				: new Reconciliation();

			$stated = ($eReconciliation->empty() or $eReconciliation['amount'] === NULL) ? NULL : (float)$eReconciliation['amount'];

			$waitingCredit = round($cCashflowAccount->sum('credit'), 2);
			$waitingDebit = round($cCashflowAccount->sum('debit'), 2);

			$bankBalance = round($balance['debit'] - $balance['credit'], 2);
			$completed = round($bankBalance + $waitingCredit - $waitingDebit, 2);

			$balances[$accountLabel] += [
				'accountNumber' => $accountLabel,
				'name' => $cBankAccountNamed->empty() ? $balance['accountLabel'] : implode(', ', $cBankAccountNamed->getColumn('description')),
				'balance' => $bankBalance,
				'nWaiting' => (int)$cCashflowAccount->sum('nWaiting'),
				'waitingNet' => round($waitingCredit - $waitingDebit, 2),
				'nWaitingCredit' => (int)$cCashflowAccount->sum('nCredit'),
				'waitingCredit' => $waitingCredit,
				'nWaitingDebit' => (int)$cCashflowAccount->sum('nDebit'),
				'waitingDebit' => $waitingDebit,
				// Ceux vers qui mène la note du point : un compte bancaire sans opération en attente n'y a rien à montrer.
				'cBankAccount' => $cCashflowAccount
					->find(fn($eCashflow) => $eCashflow['nWaiting'] > 0)
					->getColumnCollection('account'),
				'completed' => $completed,
				'stated' => $stated,
				'gap' => ReconciliationLib::getGap($completed, $stated),
				'eFile' => $cFile->offsetExists($accountLabel) ? $cFile[$accountLabel] : new File(),
				'hasFile' => TRUE,
				'eReconciliation' => $eReconciliation,
				'entry' => [],
			];

		}

		return $balances;

	}

	/**
	 * La cause probable de chaque emprunt débiteur, lue d'abord sur son à-nouveau, puis sur
	 * l'exercice précédent tenu dans Ouvretaferme et sur les reports des autres comptes d'emprunt
	 * (complément du 10/10/2026 à la planche du lot emprunt débiteur) :
	 * - un report débiteur : le capital manquait déjà à l'exercice précédent ;
	 * - un report créditeur : les remboursements de l'exercice le dépassent ;
	 * - aucun report, l'exercice précédent n'étant pas clos : il n'a pas encore été reporté ;
	 * - aucun report, mais un compte voisin en a reçu un : le capital y a été reporté et les
	 *   remboursements passés ici. Un voisin est de la même racine à trois chiffres, un emprunt de
	 *   même nature, et n'est pas un compte d'intérêts courus (quatrième chiffre 8), qui ne porte pas
	 *   de capital (complément du 10/10/2026, 3) ;
	 * - aucun report d'un exercice précédent clos en comptabilité complète : le capital manque
	 *   depuis son ouverture ;
	 * - sinon, l'emprunt est antérieur à la tenue dans Ouvretaferme et son capital n'a jamais été saisi.
	 *
	 * `$eFinancialYearPrevious` est l'exercice précédent en base, vide s'il n'y en a pas.
	 */
	public static function withLoanDebitCause(array $balances, FinancialYear $eFinancialYearPrevious): array {

		$reported = [];

		foreach($balances as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;

			if($balance['opening'] > 0.0 and mb_substr($accountLabel, 3, 1) !== '8') {
				$reported[] = $accountLabel;
			}

		}

		foreach($balances as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;
			$siblings = array_values(array_filter($reported, fn(string $accountLabelReported) => $accountLabelReported !== $accountLabel and mb_substr($accountLabelReported, 0, 3) === mb_substr($accountLabel, 0, 3)));

			if($balance['isDebit'] === FALSE) {
				$cause = NULL;
			} else if($balance['opening'] < 0.0) {
				$cause = self::LOAN_DEBIT_REPORTED_DEBIT;
			} else if($balance['opening'] > 0.0) {
				$cause = self::LOAN_DEBIT_EXCEEDED;
			} else if($eFinancialYearPrevious->notEmpty() and $eFinancialYearPrevious->isClosed() === FALSE) {
				$cause = self::LOAN_DEBIT_PREVIOUS_OPEN;
			} else if($siblings !== []) {
				$cause = self::LOAN_DEBIT_SIBLING;
			} else if($eFinancialYearPrevious->notEmpty() and $eFinancialYearPrevious->isAccounting()) {
				$cause = self::LOAN_DEBIT_NOT_REPORTED;
			} else {
				$cause = self::LOAN_DEBIT_NEVER_ENTERED;
			}

			$balances[$accountLabel]['debitCause'] = $cause;
			$balances[$accountLabel]['debitSiblings'] = ($cause === self::LOAN_DEBIT_SIBLING) ? $siblings : [];

		}

		return $balances;

	}

	private static function getLoanSearch(): \Search {

		return new \Search(['accountLabel' => \account\AccountSetting::LOANS_CLASS, 'precision' => 8]);

	}

	/**
	 * Les comptes d'emprunt de l'exercice, à huit chiffres. Le point de la clôture et les deux refus,
	 * de clôture et de refermeture, lisent ici : l'écran ne peut pas bloquer sur une liste et le Lib
	 * clôturer sur une autre.
	 *
	 * La prime de remboursement (169) est débitrice par nature et n'a pas de tableau de banque à lui
	 * opposer : ce n'est pas un emprunt. La balance ne filtre que par début de numéro, d'où le retrait
	 * sur les clés.
	 */
	public static function getLoanBalances(FinancialYear $eFinancialYear): array {

		return array_filter(
			\journal\TrialBalanceLib::extractByAccounts(self::getLoanSearch(), $eFinancialYear),
			fn($accountLabel) => str_starts_with((string)$accountLabel, (string)\account\AccountSetting::BOND_PREMIUM_CLASS) === FALSE,
			ARRAY_FILTER_USE_KEY
		);

	}

	/**
	 * Les comptes d'emprunt débiteurs, dans la forme des comptes d'attente (`accountLabel`, et `total`
	 * en crédit moins débit) pour que la refermeture les liste comme eux. Un emprunt n'est jamais
	 * débiteur : son capital restant dû manque, ou les remboursements saisis le dépassent, et le bilan
	 * le présenterait en négatif au passif.
	 */
	public static function getLoanDebitAccounts(array $loanBalances): array {

		$accounts = [];

		foreach($loanBalances as $accountLabel => $balance) {

			$total = round($balance['credit'] - $balance['debit'], 2);

			if($total < 0.0) {
				$accounts[(string)$accountLabel] = new \AnonymousElement(['accountLabel' => (string)$accountLabel, 'total' => $total]);
			}

		}

		return $accounts;

	}

	/**
	 * La somme des écarts constatés sur les emprunts, ou NULL si aucun tableau n'a été confronté.
	 *
	 * NULL et 0,00 € disent deux choses opposées — rien n'a été vérifié, ou tout concorde — et
	 * l'écran ne peut pas les annoncer de la même façon.
	 */
	public static function getLoanGapTotal(array $balances): ?float {

		$gaps = array_filter(array_column($balances, 'gap'), fn($gap) => $gap !== NULL);

		return ($gaps === []) ? NULL : round(array_sum($gaps), 2);

	}

	/**
	 * Le décompte par phase et par statut, plus le point bloquant le plus lourd.
	 */
	public static function summarizeChecks(array $checks): array {

		$phases = [];

		foreach(self::PHASES as $phase) {
			// `count` compte tous les points, `total` seulement ceux qui rendent un verdict. Les deux
			// diffèrent sur la phase de comparaison, faite de points informatifs, sauf celui des
			// emprunts quand un compte est débiteur : sans `count`, son étape se croirait vide et ne
			// paraîtrait jamais.
			$phases[$phase] = [self::STATUS_BLOCKING => 0, self::STATUS_WATCH => 0, self::STATUS_OK => 0, self::STATUS_INFO => 0, 'total' => 0, 'count' => 0, 'verified' => 0];
		}

		$blocking = 0;
		$watch = [];
		$heaviest = NULL;
		// Les écarts constatés entre un solde et la pièce qui lui fait face. Ils ne rendent pas le
		// point bloquant — c'est l'utilisateur qui juge —, mais rien d'autre ne les annoncerait de
		// l'extérieur : un point de comparaison ne bloque que pour un emprunt débiteur, quel que soit
		// l'écart.
		$gaps = 0;

		foreach($checks as $check) {

			$phases[$check['phase']]['count']++;

			// Un point coché dont les chiffres n'ont pas bougé est traité, et c'est le seul aboutissement
			// qu'un point informatif connaisse : il n'a pas de conforme à atteindre.
			if(($check['checked'] ?? NULL) !== NULL and ($check['checkedChanged'] ?? FALSE) === FALSE) {
				$phases[$check['phase']]['verified']++;
			}

			// L'alerte s'affiche sur l'étape des pièces : un écart d'un point resté à l'inventaire y serait
			// annoncé sans y figurer.
			if($check['phase'] === self::PHASE_RECONCILIATION and self::hasReconciliationGap($check)) {
				$gaps++;
			}

			// Un point informatif ne se compte pas dans le verdict : il n'en donne pas.
			if($check['status'] === self::STATUS_INFO) {
				$phases[$check['phase']][self::STATUS_INFO]++;
				continue;
			}

			$phases[$check['phase']][$check['status']]++;
			$phases[$check['phase']]['total']++;

			if($check['status'] === self::STATUS_BLOCKING) {

				$blocking++;

				if($heaviest === NULL or $check['weight'] > $heaviest['weight']) {
					$heaviest = $check;
				}

			} else if($check['status'] === self::STATUS_WATCH) {
				// Le point entier, pas son libellé : celui-ci se rédige dans l'UI, qui le résout depuis
				// la clé au moment de l'afficher.
				$watch[] = $check;
			}

		}

		return ['phases' => $phases, 'blocking' => $blocking, 'watch' => $watch, 'heaviest' => $heaviest, 'gaps' => $gaps];

	}

	/**
	 * Les cahiers de caisse qu'il reste à clôturer jusqu'à la fin de l'exercice.
	 *
	 * Une clôture d'exercice les laisserait avec leur brouillard : ces opérations ne seraient jamais
	 * validées, donc jamais comptabilisées, et l'exercice clos ne pourrait plus les recevoir.
	 */
	public static function getRegistersToClose(FinancialYear $eFinancialYear): \Collection {

		return \cash\RegisterLib::getNotClosedUntil($eFinancialYear['endDate']);

	}

	/**
	 * Le solde de chaque cahier à la fin de l'exercice, et non celui d'aujourd'hui, qu'une clôture
	 * faite plusieurs mois après ne retrouverait jamais dans la caisse. Le brouillard y compte : ses
	 * opérations ont bien fait entrer ou sortir l'argent qu'on va compter, et un cahier encore ouvert
	 * sur l'exercice en porte presque toujours. Chaque cahier reçoit aussi son brouillard
	 * (closingDraft), que l'écran détaille.
	 */
	public static function getCashClosingBalances(\Collection $cRegister, string $endDate): array {

		$cashBalances = \cash\CashLib::getBalanceUntil($cRegister, $endDate);
		$cashDrafts = \cash\CashLib::getDraftUntil($cRegister, $endDate);

		$closingBalances = [];

		foreach($cRegister as $eRegister) {
			$eRegister['closingDraft'] = $cashDrafts[$eRegister['id']];
			$closingBalances[$eRegister['id']] = round($cashBalances[$eRegister['id']] + $cashDrafts[$eRegister['id']], 2);
		}

		return $closingBalances;

	}

	/**
	 * Le solde de chaque cahier tenu sur un compte de caisse au dernier jour de l'exercice, face à celui de son compte au
	 * grand livre, à-nouveaux compris, ou à sa seule part quand d'autres cahiers tiennent le même compte
	 * (`RegisterLib::getCashAccountParts()`, qui dit aussi quels cahiers se comparent et leur solde). Le cahier ne compte
	 * que son solde initial et ses opérations validées et importées : le brouillard et une opération qui attend son
	 * import n'ont pas d'écriture, et le point cash bloque déjà la clôture tant qu'il en reste sur l'exercice.
	 *
	 * Aucune requête : les cahiers, leurs soldes, leurs parts et la balance arrivent par la page.
	 *
	 * @return list<array{eRegister: \cash\Register, accountLabel: string, isShared: bool, register: float, journal: float, gap: float}>
	 * Une ligne par cahier comparé, écart nul compris. `gap` est le solde du cahier moins celui du grand livre.
	 */
	public static function getCashLedgerAccounts(\Collection $cRegister, array $parts, array $trialBalance): array {

		$accounts = [];

		foreach($cRegister as $eRegister) {

			if(array_key_exists($eRegister['id'], $parts) === FALSE) {
				continue;
			}

			['accountLabel' => $accountLabel, 'register' => $register, 'part' => $part] = $parts[$eRegister['id']];

			// La balance ne garde que les comptes mouvementés : un compte sans écriture dans l'exercice est soldé
			$balance = $trialBalance[$accountLabel] ?? ['debit' => 0.0, 'credit' => 0.0];

			$journal = ($part !== NULL) ? $part : round($balance['debit'] - $balance['credit'], 2);

			$accounts[] = [
				'eRegister' => $eRegister,
				'accountLabel' => $accountLabel,
				'isShared' => ($part !== NULL),
				'register' => $register,
				'journal' => $journal,
				'gap' => round($register - $journal, 2),
			];

		}

		return $accounts;

	}

	/**
	 * Tous les cahiers de caisse, avec ce que la clôture leur demande.
	 *
	 * Tous, et non les seuls qui bloquent : un cahier en règle doit se voir, sinon rien ne distingue
	 * « je n'en ai pas » de « il est en ordre ». C'est la même raison qui fait afficher les emprunts
	 * conformes à côté de ceux qui ne le sont pas.
	 *
	 * Deux choses peuvent bloquer, et elles n'ont ni la même cause ni le même geste : un cahier
	 * clôturé trop tôt se clôture depuis le cahier lui-même, des opérations non importées s'importent
	 * depuis le menu d'import. Elles sont donc portées séparément, chacune sur sa colonne.
	 *
	 * Aucune requête : les cahiers, les décomptes et les soldes arrivent par la page. C'est ce qui
	 * permet aux tests de fabriquer un exercice sans base par structure, où la table des opérations
	 * de caisse n'existe pas.
	 */
	public static function withCashState(\Collection $cRegister, \Collection $cRegisterToClose, \Collection $cCashToImport, array $closingBalances, string $endDate): \Collection {

		// Les opérations en attente sont groupées par cahier, mais la collection est indexée par la
		// ligne et non par le cahier : on la réindexe une fois plutôt que de la parcourir par cahier.
		$toImport = [];

		foreach($cCashToImport as $eCash) {
			$toImport[$eCash['register']['id']] = (int)$eCash['operations'];
		}

		foreach($cRegister as $eRegister) {

			$eRegister['toImport'] = $toImport[$eRegister['id']] ?? 0;
			$eRegister['isImportBlocking'] = ($eRegister['toImport'] > 0);
			// Le même critère que le point lui-même, et non une comparaison de dates réécrite ici : la
			// clôture refuserait sur getNotClosedUntil(), et un écran qui conclurait autrement
			// annoncerait un cahier en règle que la clôture rejetterait ensuite sans rien dire.
			$eRegister['isCloseBlocking'] = $cRegisterToClose->offsetExists($eRegister['id']);

			// Le solde à la fin de l'exercice, et non celui d'aujourd'hui : c'est celui-là que
			// l'utilisateur doit retrouver dans sa caisse, et les deux diffèrent dès que des
			// opérations ont été saisies depuis.
			$eRegister['closingBalance'] = $closingBalances[$eRegister['id']] ?? 0.0;

			// Le comptage n'a de sens que pour une caisse d'espèces, et il n'est plus possible une
			// fois le cahier clôturé au-delà de la fin d'exercice : CashLib::create() refuse toute
			// opération datée avant closedAt, et par une exception, sans message. Proposer alors le
			// geste enverrait l'utilisateur dans un mur.
			$eRegister['canCountCash'] = ($eRegister->acceptUpdateBalance() and $eRegister['isCloseBlocking']);

		}

		return $cRegister;

	}

	/**
	 * L'exercice qui suit un livre, quand il est tenu selon le plan comptable et qu'aucune écriture ne
	 * le fige encore : il s'ouvrira sur un bilan d'ouverture que le livre ne contient pas, et sa tenue
	 * peut encore revenir au livre. Un exercice vide sinon.
	 */
	private static function getNextAccounting(FinancialYear $eFinancialYear): FinancialYear {

		$eFinancialYearNext = FinancialYearLib::getNextFinancialYear($eFinancialYear);

		if(
			$eFinancialYearNext->empty() or
			$eFinancialYearNext->isCashReceipts() or
			\journal\OperationLib::countByFinancialYear($eFinancialYearNext) > 0
		) {
			return new FinancialYear();
		}

		return $eFinancialYearNext;

	}

	/**
	 * Les opérations de caisse de l'exercice validées mais pas encore importées en comptabilité,
	 * regroupées par cahier. Sans cet import, elles n'existent dans aucune écriture.
	 */
	public static function getCashToImport(FinancialYear $eFinancialYear): \Collection {

		return \cash\CashLib::countWaitingAccountingImport($eFinancialYear['startDate'], $eFinancialYear['endDate']);

	}

	/**
	 * Les points de la clôture au livre, ce qui refuse et ce qui avertit, une entrée par cause : l'écran,
	 * la clôture et la refermeture lisent tous trois cette liste, et ne peuvent donc pas diverger.
	 *
	 * Un cahier qui porte du brouillard sur l'exercice n'est compté qu'une fois, au refus : clôturer le
	 * cahier valide son brouillard (`RegisterLib::close()`), et c'est ce brouillard que l'archive de
	 * caisse refuse. Un cahier non clôturé sans brouillard sur la période laisse l'archive se produire.
	 */
	public static function getCashReceiptsChecks(\structure\Structure $eStructure, FinancialYear $eFinancialYear): array {

		$checks = self::getCashReceiptsRefusalChecks($eFinancialYear);
		$registersDraft = $checks['notClosedCashDraft']->getColumnCollection('register')->getIds();

		return $checks + [
			'notClosedDocument' => \journal\OperationLib::countMissingDocuments($eStructure, $eFinancialYear),
			'notClosedCashRegister' => $checks['cRegisterToClose']->find(fn(\cash\Register $eRegister) => in_array($eRegister['id'], $registersDraft) === FALSE),
			'notClosedBankCashflow' => \bank\CashflowLib::getWaitingByAccount($eFinancialYear),
			'notClosedWaitingAccount' => \journal\OperationLib::getWaitingAccountValues($eFinancialYear),
			'notClosedInternalAccount' => \journal\OperationLib::getInternalTransferAccountValues($eFinancialYear),
			'notClosedSelfConsumption' => ClosingSelfConsumptionLib::getData($eStructure, $eFinancialYear),
			'notClosedNextAccounting' => self::getNextAccounting($eFinancialYear),
		];

	}

	/**
	 * Les seuls points qui refusent la clôture au livre, sans les avertissements : la carte de
	 * l'exercice en a besoin pour savoir si elle offre le bouton, et le bloc de clôture de la synthèse
	 * pour les montrer.
	 *
	 * La liste entière des cahiers à clôturer accompagne les causes (cRegisterToClose) : la carte de la
	 * caisse les montre tous, brouillard compris, et n'a pas à la relire.
	 */
	public static function getCashReceiptsRefusalChecks(FinancialYear $eFinancialYear): array {

		return [
			'cRegisterToClose' => self::getRegistersToClose($eFinancialYear),
			'notClosedPreviousFinancialYear' => FinancialYearLib::getPreviousNotClosed($eFinancialYear),
			'notClosedCashDraft' => \cash\CashLib::countDraft($eFinancialYear['startDate'], $eFinancialYear['endDate']),
			'notClosedCashImport' => self::getCashToImport($eFinancialYear),
		];

	}

	/** Les causes de `getCashReceiptsChecks()` qui ne sont pas satisfaites, parmi celles demandées. */
	public static function getCashReceiptsFailing(array $checks, array $causes): array {

		return array_values(array_filter($causes, fn(string $cause) => match($cause) {
			'notClosedPreviousFinancialYear', 'notClosedCashDraft', 'notClosedCashImport', 'notClosedCashRegister', 'notClosedNextAccounting' => $checks[$cause]->notEmpty(),
			'notClosedDocument' => $checks[$cause] > 0,
			'notClosedBankCashflow' => self::countCashflowWaiting($checks[$cause]) > 0,
			'notClosedWaitingAccount', 'notClosedInternalAccount' => count($checks[$cause]) > 0,
			'notClosedSelfConsumption' => ($checks[$cause] !== NULL and $checks[$cause]['isComplete'] === FALSE),
		}));

	}

	/**
	 * Les points de `getCashReceiptsChecks()` qui ne sont pas satisfaits, dans la forme des points de la
	 * clôture au réel, pour que l'écran du livre les rende avec les mêmes cartes. Un refus y est bloquant,
	 * un avertissement à vérifier : la clôture au livre ne demande rien d'autre que de les avoir lus.
	 *
	 * Seules les causes de $causes sont jugées : la page de clôture les veut toutes, le bloc de la
	 * synthèse les refus seuls, que `getCashReceiptsRefusalChecks()` suffit à porter.
	 */
	public static function getCashReceiptsCloseChecks(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $checks, array $causes): array {

		$failing = self::getCashReceiptsFailing($checks, $causes);
		$status = fn(string $cause) => in_array($cause, self::CLOSE_REFUSALS_CASH_RECEIPTS) ? self::STATUS_BLOCKING : self::STATUS_WATCH;

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);
		$closeChecks = [];

		if(in_array('notClosedPreviousFinancialYear', $failing)) {

			// Le plus ancien d'abord : c'est lui qui se clôture en premier, et que la carte désigne
			$cFinancialYearPreviousOpen = $checks['notClosedPreviousFinancialYear']->sort(['startDate' => SORT_ASC]);

			$closeChecks[] = [
				'key' => 'previousFinancialYear',
				'theme' => self::THEME_COMPLETE,
				'status' => $status('notClosedPreviousFinancialYear'),
				'weight' => $cFinancialYearPreviousOpen->count(),
				'cFinancialYear' => $cFinancialYearPreviousOpen,
				'url' => \structure\StructureUi::urlFinancialYear($cFinancialYearPreviousOpen->first(), $eStructure).'/etats-financiers/',
			];

		}

		if(in_array('notClosedDocument', $failing)) {

			$closeChecks[] = [
				'key' => 'document',
				'theme' => self::THEME_COMPLETE,
				'status' => $status('notClosedDocument'),
				'weight' => $checks['notClosedDocument'],
				'count' => $checks['notClosedDocument'],
				'cOperation' => self::getOperationsWithoutDocument($eStructure, $eFinancialYear, $checks['notClosedDocument']),
				'url' => $urlJournal.'/livre-journal?hasDocument=0',
			];

		}

		// Un seul point pour la caisse, comme au réel : le brouillard et l'import refusent, un cahier
		// sans brouillard sur l'exercice avertit, et les trois se traitent depuis le même tableau.
		$failingCash = array_values(array_intersect(['notClosedCashDraft', 'notClosedCashImport', 'notClosedCashRegister'], $failing));

		if($failingCash !== []) {

			$cRegister = \cash\RegisterLib::getAll();

			$check = self::getCashCheck($eStructure, $eFinancialYear, [
				'cRegisterToClose' => $checks['cRegisterToClose'],
				'cCashToImport' => $checks['notClosedCashImport'],
				'cRegister' => $cRegister,
				'cashClosingBalances' => self::getCashClosingBalances($cRegister, $eFinancialYear['endDate']),
			]);
			$check['status'] = array_intersect($failingCash, self::CLOSE_REFUSALS_CASH_RECEIPTS) !== [] ? self::STATUS_BLOCKING : self::STATUS_WATCH;

			$closeChecks[] = $check;

		}

		if(in_array('notClosedBankCashflow', $failing)) {

			$check = self::getBankCashflowCheck($eStructure, $eFinancialYear, $checks['notClosedBankCashflow'], \bank\ImportLib::getWaitingImports());
			$check['status'] = $status('notClosedBankCashflow');

			$closeChecks[] = $check;

		}

		// Prévient sans refuser : la tenue de l'exercice suivant se change encore par « Modifier l'exercice »
		if(in_array('notClosedNextAccounting', $failing)) {

			$closeChecks[] = [
				'key' => 'nextAccounting',
				'theme' => self::THEME_COMPLETE,
				'status' => $status('notClosedNextAccounting'),
				'weight' => 0,
				'eFinancialYearNext' => $checks['notClosedNextAccounting'],
				'url' => \structure\StructureUi::urlConnected('/financialYear/:update', $eStructure).'&id='.$checks['notClosedNextAccounting']['id'],
			];

		}

		foreach([
			'notClosedWaitingAccount' => ['waitingAccount', \account\AccountSetting::WAITING_ACCOUNT_CLASS],
			'notClosedInternalAccount' => ['internalAccount', \account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS],
		] as $cause => [$key, $class]) {

			if(in_array($cause, $failing)) {

				$closeChecks[] = [
					'key' => $key,
					'theme' => self::THEME_SETTLED,
					'status' => $status($cause),
					'weight' => count($checks[$cause]),
					'accounts' => $checks[$cause],
					// Le grand livre relève de la comptabilité complète. Aucune section du livre ne range ces
					// comptes : l'onglet Général du livre journal les lit, et lui seul applique le compte.
					'url' => $urlJournal.'/livre-journal?accountLabel='.$class,
				];

			}

		}

		// La valeur de l'autoconsommation et la TVA à rendre se saisissent sur la page du point (CL-64)
		if(in_array('notClosedSelfConsumption', $failing)) {

			$closeChecks[] = [
				'key' => ClosingSelfConsumptionLib::CHECK,
				'theme' => self::THEME_COMPLETE,
				'status' => $status('notClosedSelfConsumption'),
				'weight' => 0,
				'selfConsumption' => $checks['notClosedSelfConsumption'],
				'url' => \structure\StructureUi::urlConnected('/financialYear/selfConsumption', $eStructure).'&id='.$eFinancialYear['id'],
			];

		}

		// Même forme que les points de la clôture, que l'écran rend avec la même méthode
		return array_map(fn(array $check) => $check + ['phase' => self::PHASE_ENTRY, 'groups' => [], 'weigh' => [], 'isWritten' => FALSE], $closeChecks);

	}

	/**
	 * L'état clos et sa date, posés sur l'élément avant d'être extraits : update() travaille sur un
	 * clone, et tout ce qui suit interroge cet élément. ArchiveLib::create() lui demande isClosed()
	 * avant d'archiver le bilan de clôture, qui sortait donc de l'archive de clôture sans la moindre
	 * erreur.
	 */
	private static function updateClosed(FinancialYear $eFinancialYear): void {

		$eFinancialYear['status'] = FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = new \Sql('NOW()');

		$propertiesIdentity = FinancialYearLib::prepareIdentity(\structure\Structure::getConnected(), $eFinancialYear);

		FinancialYear::model()->update($eFinancialYear, $eFinancialYear->extracts(array_merge(['status', 'closeDate'], $propertiesIdentity)));

	}

	/** Une refermeture garde la date de la première clôture, et l'identité qu'un exercice a déjà figée. */
	private static function updateReclosed(FinancialYear $eFinancialYear): void {

		$propertiesIdentity = FinancialYearLib::prepareIdentity(\structure\Structure::getConnected(), $eFinancialYear);

		FinancialYear::model()->update($eFinancialYear, ['status' => FinancialYear::CLOSE] + $eFinancialYear->extracts($propertiesIdentity));

	}

	public static function closeFinancialYear(\structure\Structure $eStructure, FinancialYear $eFinancialYear): bool {

		if($eFinancialYear->isCashReceipts()) {
			return self::closeCashReceipts($eStructure, $eFinancialYear);
		}

		// Les causes de refus sont journalisées séparément, et toutes sont évaluées : un booléen
		// unique pour plusieurs raisons renvoyait l'utilisateur à l'écran deviner laquelle s'appliquait, et
		// s'il en avait plusieurs il les découvrait une par une. Le surcoût porte sur une action rare
		// et délibérée.
		//
		// Ces conditions sont le miroir exact des points bloquants de getChecks() : si l'écran
		// autorisait et que le Lib refusait, l'échec serait muet.
		$isRefused = FALSE;

		foreach(self::CLOSE_REFUSALS as $failName) {

			// Pas de default : une cause ajoutée à la constante sans sa condition ici doit tomber
			// bruyamment, pas passer pour satisfaite.
			$isFailing = match($failName) {
				'notClosedPreviousFinancialYear' => FinancialYearLib::getPreviousNotClosed($eFinancialYear)->notEmpty(),
				'notClosedInternalAccount' => count(\journal\OperationLib::getInternalTransferAccountValues($eFinancialYear)) > 0,
				'notClosedWaitingAccount' => count(\journal\OperationLib::getWaitingAccountValues($eFinancialYear)) > 0,
				'notClosedBalance' => \journal\TrialBalanceLib::isBalanced($eFinancialYear) === FALSE,
				'notClosedCashRegister' => self::getRegistersToClose($eFinancialYear)->notEmpty(),
				'notClosedCashImport' => self::getCashToImport($eFinancialYear)->notEmpty(),
				// Miroir exact du point bloquant resultAllocation, échéance comprise : avant les six
				// mois l'écran ne fait qu'avertir, et refuser ici rendrait ce silence trompeur. Sur
				// un exercice de douze mois l'échéance est de toute façon dépassée quand la clôture
				// devient possible ; la condition n'a d'effet que sur un exercice court.
				'notClosedResultAllocation' => (
					\journal\OperationLib::getUnallocatedResultValues($eFinancialYear) !== []
					and self::isResultAllocationLate($eFinancialYear)
				),
				'notClosedDebtBeyondOneYear' => \overview\BalanceSheetModelLib::isDebtTermOver(\overview\BalanceSheetModelLib::getDebtTermCheck($eFinancialYear)),
				'notClosedLoanDebit' => self::getLoanDebitAccounts(self::getLoanBalances($eFinancialYear)) !== [],
				'notClosedBankCashflow' => self::countCashflowWaiting(\bank\CashflowLib::getWaitingByAccount($eFinancialYear)) > 0,
			};

			if($isFailing) {
				\Fail::log('FinancialYear::'.$failName);
				$isRefused = TRUE;
			}

		}

		if($isRefused) {
			return FALSE;
		}

		FinancialYear::model()->beginTransaction();

		// L'exercice se verrouille avant la première écriture de la clôture, comme la numérotation et le dépôt d'une
		// déclaration le prennent avant les lignes qu'ils lisent sous verrou : des dotations insérées avant lui
		// s'interbloqueraient avec un dépôt qui tient l'exercice. Son statut se relit dans ce verrou, une clôture
		// concurrente ayant pu passer les mêmes refus et valider l'exercice pendant l'attente.
		$eFinancialYearLocked = FinancialYear::model()
			->select('status')
			->whereId($eFinancialYear)
			->getForUpdate();

		if($eFinancialYearLocked['status'] === FinancialYear::CLOSE) {

			\Fail::log('FinancialYear::notClosed');

			// Rien n'est écrit : la transaction se referme sur sa lecture, un rollBack() vidant aussi celle de l'appelant
			FinancialYear::model()->commit();
			return FALSE;

		}

		// 0- Annuler tous les imports FEC en attente
		ImportLib::cancelAll($eFinancialYear);

		// 1- Calcul des amortissements classe 2. + des étalements de subvention
		\asset\AssetLib::amortizeAll($eFinancialYear);

		// 3- Solder le compte de l'exploitant si nécessaire
		// Réservé à l'entreprise individuelle : en société, le solde du compte de l'exploitant se
		// répartit sur les comptes courants d'associés, que le virement vers le capital écraserait.
		$balanceMemberAccount = \journal\OperationLib::getMembersAccountValue($eFinancialYear);
		if($balanceMemberAccount !== 0.0 and $eFinancialYear->isIndividual()) {
			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_INVENTORY);
			$cOperation = ClosingLib::getMembersAccountCloseOperation($eFinancialYear, $hash, $balanceMemberAccount);
			\journal\OperationLib::createCollection($cOperation);
		}

		// Mettre les numéros d'écritures
		\journal\OperationLib::setNumbers($eFinancialYear);

		self::updateClosed($eFinancialYear);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_CLOSE, $eFinancialYear);

		FinancialYear::model()->commit();

		FinancialYearLib::deleteCache($eStructure);

		// Met à jour tous les fichiers de l'exercice
		DocumentLib::regenerateAll($eStructure, $eFinancialYear);

		// Génère les archives
		$eArchive = new Archive([
			'reason' => Archive::CLOSING,
			'financialYear' => $eFinancialYear,
			'from' => $eFinancialYear['startDate'],
			'to' => $eFinancialYear['endDate'],
		]);
		ArchiveLib::create($eArchive);

		self::createCashAndSellingArchives($eStructure, $eFinancialYear);

		DocumentLib::cleanBilanCache($eFinancialYear);

		return TRUE;

	}

	/**
	 * La clôture au livre des recettes : elle ne passe aucune écriture, ni amortissement ni solde du
	 * compte de l'exploitant, et ne fait que figer l'exercice. Ses écritures reçoivent leurs numéros,
	 * et ses archives sont produites comme au réel, plus les livres des années qu'elle rend définitives.
	 */
	private static function closeCashReceipts(\structure\Structure $eStructure, FinancialYear $eFinancialYear): bool {

		$checks = self::getCashReceiptsChecks($eStructure, $eFinancialYear);
		$refusals = self::getCashReceiptsFailing($checks, self::CLOSE_REFUSALS_CASH_RECEIPTS);

		if($refusals !== []) {

			foreach($refusals as $failName) {
				\Fail::log('FinancialYear::'.$failName);
			}

			return FALSE;

		}

		FinancialYear::model()->beginTransaction();

		\journal\OperationLib::setNumbers($eFinancialYear);

		self::updateClosed($eFinancialYear);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_CLOSE, $eFinancialYear);

		FinancialYear::model()->commit();

		// Avant tout ce qui lit l'état provisoire des livres : getAll() est mémoïsé, et garderait
		// l'exercice ouvert.
		FinancialYearLib::deleteCache($eStructure);

		$books = self::getBooksMadeFinal($eFinancialYear);

		$eArchive = new Archive([
			'reason' => Archive::CLOSING,
			'financialYear' => $eFinancialYear,
			'from' => $eFinancialYear['startDate'],
			'to' => $eFinancialYear['endDate'],
			'documents' => array_merge(ArchiveSetting::CASH_RECEIPTS_TYPES, $books),
		]);
		ArchiveLib::create($eArchive);

		self::regenerateBooks($eStructure, $books);

		self::createCashAndSellingArchives($eStructure, $eFinancialYear);

		return TRUE;

	}

	/**
	 * Le livre-journal des recettes et le registre des achats des années que l'exercice lit et qui ne
	 * sont plus provisoires, en types annuels (`income-book-2026`). Ils n'existent que derrière
	 * l'activité annexe ou la porte de la micro-entreprise, comme leur édition (`IncomeBookLib::getYears()`). Seule
	 * la clôture d'un exercice tenu au livre des recettes les fige : en comptabilité complète, l'archive refuse tout
	 * document annuel (`FinancialYear::acceptArchive()`).
	 */
	public static function getBooksMadeFinal(FinancialYear $eFinancialYear): array {

		$books = [];
		$purchaseYears = \journal\PurchaseBookLib::getYearsByFinancialYear($eFinancialYear);

		foreach(\journal\IncomeBookLib::getYearsByFinancialYear($eFinancialYear) as $year) {

			if(\journal\IncomeBookLib::isProvisional($year)) {
				continue;
			}

			$books[] = Document::getYearlyType(DocumentLib::INCOME_BOOK, $year);

			if(in_array($year, $purchaseYears, TRUE)) {
				$books[] = Document::getYearlyType(DocumentLib::PURCHASE_BOOK, $year);
			}

		}

		return $books;

	}

	/**
	 * Les années du livre-journal de l'exercice, et pour chacune l'exercice ouvert qui la gardera
	 * provisoire après la clôture : un exercice décalé partage une année avec son voisin, dont le livre
	 * ne devient définitif qu'avec la dernière clôture. Un exercice vide dit que la clôture la fige.
	 *
	 * @return array<int, FinancialYear>
	 */
	public static function getBookYearsAtClose(FinancialYear $eFinancialYear): array {

		$years = [];

		foreach(\journal\IncomeBookLib::getYearsByFinancialYear($eFinancialYear) as $year) {

			$years[$year] = \journal\IncomeBookLib::getFinancialYears($year)->find(fn(FinancialYear $eFinancialYearOther) => (
				$eFinancialYearOther->is($eFinancialYear) === FALSE and
				$eFinancialYearOther->isClosed() === FALSE
			), limit: 1, default: new FinancialYear());

		}

		return $years;

	}

	/**
	 * Les PDF d'un livre devenu définitif, chez chaque exercice qui le porte : un exercice décalé lit deux
	 * années, et l'exercice voisin qui partage l'une d'elles garderait sinon un titre « provisoire ».
	 */
	private static function regenerateBooks(\structure\Structure $eStructure, array $books): void {

		foreach($books as $book) {

			foreach(\journal\IncomeBookLib::getFinancialYears(Document::getYear($book)) as $eFinancialYearReader) {

				if(DocumentLib::hasContent($eFinancialYearReader, $book)) {
					DocumentLib::regenerateAll($eStructure, $eFinancialYearReader, [$book]);
				}

			}

		}

	}

	public static function checkReclose(FinancialYear $eFinancialYear): ?array {

		if($eFinancialYear->isCashReceipts()) {

			$checks = self::getCashReceiptsChecks(\structure\Structure::getConnected(), $eFinancialYear);
			$failing = self::getCashReceiptsFailing($checks, array_merge(self::CLOSE_REFUSALS_CASH_RECEIPTS, self::CLOSE_WARNINGS_CASH_RECEIPTS));

			return ($failing === []) ? NULL : $checks;

		}

		$membersAccountValue = \journal\OperationLib::getMembersAccountValue($eFinancialYear);
		$waitingAccounts = \journal\OperationLib::getWaitingAccountValues($eFinancialYear);
		$internalAccount = \journal\OperationLib::getInternalTransferAccountValues($eFinancialYear);
		$isBalanced = \journal\TrialBalanceLib::isBalanced($eFinancialYear);
		$debtTerm = \overview\BalanceSheetModelLib::getDebtTermCheck($eFinancialYear);
		// Le même refus qu'à la clôture : un exercice rouvert ne se referme pas sur un emprunt débiteur.
		$loanDebitAccounts = self::getLoanDebitAccounts(self::getLoanBalances($eFinancialYear));
		// Le même aussi pour la caisse : la refermeture produit les archives de l'exercice, qu'un
		// brouillard sur la période ferait refuser, et une opération validée mais pas importée
		// n'aurait plus d'exercice ouvert pour la recevoir.
		$cRegisterToClose = self::getRegistersToClose($eFinancialYear);
		$cCashToImport = self::getCashToImport($eFinancialYear);

		if(
			$membersAccountValue === 0.0 and
			count($waitingAccounts) === 0 and
			count($internalAccount) === 0 and
			$isBalanced === TRUE and
			\overview\BalanceSheetModelLib::isDebtTermOver($debtTerm) === FALSE and
			$loanDebitAccounts === [] and
			$cRegisterToClose->empty() and
			$cCashToImport->empty()
		) {
			return NULL;
		}

		$cRegister = \cash\RegisterLib::getAll();

		return [
			'membersAccountValue' => $membersAccountValue,
			'waitingAccounts' => $waitingAccounts,
			'internalAccount' => $internalAccount,
			'isBalanced' => $isBalanced,
			'debtTerm' => $debtTerm,
			'loanDebitAccounts' => $loanDebitAccounts,
			'hasCashRegister' => $cRegister->notEmpty(),
			'cRegisterToClose' => $cRegisterToClose,
			'cCashToImport' => $cCashToImport,
			'cCashInactive' => \cash\CashLib::countWaitingAccountingImport($eFinancialYear['startDate'], $eFinancialYear['endDate'], \cash\Register::INACTIVE),
			'cRegister' => $cRegister,
			'cashClosingBalances' => self::getCashClosingBalances($cRegister, $eFinancialYear['endDate']),
		];

	}

	public static function reclose(FinancialYear $eFinancialYear): void {

		if($eFinancialYear->isCashReceipts()) {
			self::recloseCashReceipts($eFinancialYear);
			return;
		}

		// On revérifie les équilibres
		if(self::checkReclose($eFinancialYear) !== NULL) {
			throw new \FailAction('FinancialYear::reclose.check');
		}

		// On attribue des numéros aux nouvelles écritures
		\journal\OperationLib::setNumbers($eFinancialYear);

		self::updateReclosed($eFinancialYear);

		FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_RECLOSE, $eFinancialYear);

		self::createCashAndSellingArchives(\structure\Structure::getConnected(), $eFinancialYear);

	}

	/**
	 * Au livre, seuls les refus de la clôture empêchent de refermer : les avertissements ont été montrés
	 * et l'utilisateur a refermé quand même. Les archives déjà produites restent telles quelles, et
	 * celles des livres redevenus définitifs s'y ajoutent.
	 */
	private static function recloseCashReceipts(FinancialYear $eFinancialYear): void {

		$eStructure = \structure\Structure::getConnected();

		$refusals = self::getCashReceiptsFailing(self::getCashReceiptsChecks($eStructure, $eFinancialYear), self::CLOSE_REFUSALS_CASH_RECEIPTS);

		if($refusals !== []) {

			foreach($refusals as $failName) {
				\Fail::log('FinancialYear::'.$failName);
			}

			return;

		}

		\journal\OperationLib::setNumbers($eFinancialYear);

		self::updateReclosed($eFinancialYear);

		FinancialYearLib::deleteCache($eStructure);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_RECLOSE, $eFinancialYear);

		$books = self::getBooksMadeFinal($eFinancialYear);

		if($books !== []) {

			$eArchive = new Archive([
				'reason' => Archive::CLOSING,
				'financialYear' => $eFinancialYear,
				'from' => $eFinancialYear['startDate'],
				'to' => $eFinancialYear['endDate'],
				'documents' => $books,
			]);
			ArchiveLib::create($eArchive);

			self::regenerateBooks($eStructure, $books);

		}

		self::createCashAndSellingArchives($eStructure, $eFinancialYear);

	}

	/**
	 * L'archive de caisse et l'archive de ventes de l'exercice, que chaque clôture produit, refermeture comprise : la
	 * période est figée à ce moment-là (BOI-TVA-DECLA-30-10-30, § 220). Une refermeture en produit une nouvelle paire,
	 * l'ancienne reste. Ce que ces archives refuseraient est écarté avant l'écriture du statut : un exercice pas encore
	 * révolu (FinancialYear::acceptClose()), et un brouillon de caisse sur la période, par getRegistersToClose() que
	 * la clôture et checkReclose() exigent vide. Un brouillon ne peut vivre que dans un cahier actif et initialisé : la
	 * désactivation supprime les brouillons (RegisterLib::update()), et aucune ligne n'entre avant le solde initial.
	 */
	private static function createCashAndSellingArchives(\structure\Structure $eStructure, FinancialYear $eFinancialYear): void {

		\cash\ArchiveLib::createForFinancialYear($eFinancialYear);
		\selling\ArchiveLib::createForFinancialYear($eStructure, $eFinancialYear);

	}

	/**
	 * Le délai de six mois pour tenir l'assemblée est-il dépassé ?
	 *
	 * Le délai court aussi pour un premier exercice : son 12 d'ouverture est le résultat d'un exercice
	 * clôturé ailleurs, que l'assemblée affecte dans les mêmes six mois.
	 */
	public static function isResultAllocationLate(FinancialYear $eFinancialYear): bool {

		return (\Clock::date() > ResultAllocationLib::getDeadline($eFinancialYear));

	}

	/**
	 * Les deux écritures qui soldent le compte de l'exploitant. Elles s'affichent dans le livre-journal avant d'être
	 * écrites (`JournalUi::list()`), qui lit chaque colonne d'une écriture lue en base, survenance comprise.
	 */
	public static function getMembersAccountCloseOperation(FinancialYear $eFinancialYearPrevious, string $hash, float $amount): \Collection {

		$cOperation = new \Collection();
		if($amount === 0.0) {
			return new \Collection();
		}

		$cAccount = \account\AccountLib::askByClasses([\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, \account\AccountSetting::CAPITAL_CLASS]);

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		$eAccountMember = $cAccount->find(fn($e) => $e['class'] === (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, limit: 1, default: new \account\Account());
		$values = [
			'account' => $eAccountMember,
			'accountNumber' => $eAccountMember['class'],
			'accountLabel' => \account\AccountLabelLib::pad($eAccountMember['class']),
			'document' => new \financialYear\FinancialYearUi()->getTranslation('close', \financialYear\FinancialYearUi::getYear($eFinancialYearPrevious)),
			'date' => $eFinancialYearPrevious['endDate'],
			'occurredAt' => $eFinancialYearPrevious['endDate'],
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => new FinancialYearUi()->getMembersAccountClose($eFinancialYearPrevious),
			'amount' => abs($amount),
			'type' => $amount < 0 ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
			'financialYear' => $eFinancialYearPrevious,
			'hash' => $hash,
			'journalCode' => $eJournalCode,
		];

		$cOperation->append(new \journal\Operation($values));

		$eAccountCapital = $cAccount->find(fn($e) => $e['class'] === (string)\account\AccountSetting::CAPITAL_CLASS, limit: 1, default: new \account\Account());
		$values = [
			'account' => $eAccountCapital,
			'accountNumber' => $eAccountCapital['class'],
			'accountLabel' => \account\AccountLabelLib::pad($eAccountCapital['class']),
			'document' => new \financialYear\FinancialYearUi()->getTranslation('close', \financialYear\FinancialYearUi::getYear($eFinancialYearPrevious)),
			'date' => $eFinancialYearPrevious['endDate'],
			'occurredAt' => $eFinancialYearPrevious['endDate'],
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => new FinancialYearUi()->getMembersAccountClose($eFinancialYearPrevious),
			'amount' => abs($amount),
			'type' => $amount > 0 ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
			'financialYear' => $eFinancialYearPrevious,
			'hash' => $hash,
			'journalCode' => $eJournalCode,
		];

		$cOperation->append(new \journal\Operation($values));

		return $cOperation;

	}

}
