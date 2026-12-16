<?php
namespace financialYear;

class FinancialYearUi {


	/**
	 * Le libellé d'un point de clôture, son explication et le libellé de son bouton.
	 *
	 * Ces textes vivent ici et non dans ClosingLib : un Lib calcule des états, il ne rédige pas. Le
	 * Lib rend donc la clé du point, son statut et les données qu'il a mesurées ; l'UI en tire la
	 * phrase, au singulier ou au pluriel, avec les comptes et les seuils que le lecteur doit voir.
	 */
	public static function getCheckTitle(array $check, \financialYear\FinancialYear $eFinancialYear): string {

		$isOk = ($check['status'] === \financialYear\ClosingLib::STATUS_OK);

		return match($check['key']) {

			'previousFinancialYear' => $isOk
				? ($eFinancialYear->isCashReceipts()
					? s("Les années précédentes sont clôturées")
					: s("Les exercices antérieurs sont clôturés"))
				: ($eFinancialYear->isCashReceipts()
					? p("Clôturer l'année {year}", "Clôturer les années antérieures, de la plus ancienne à la plus récente", $check['cFinancialYear']->count(), ['year' => self::getYear($check['cFinancialYear']->first())])
					: p("Clôturer l'exercice {year}", "Clôturer les exercices antérieurs, du plus ancien au plus récent", $check['cFinancialYear']->count(), ['year' => self::getYear($check['cFinancialYear']->first())])),

			'document' => \structure\Structure::getConnected()->acceptProof()
				? ($isOk
					? ($eFinancialYear->isCashReceipts()
						? s("Toutes les écritures non validées ont un n° de facture ou de ticket, ou un justificatif")
						: s("Toutes les écritures non validées ont une pièce comptable ou un justificatif"))
					: ($eFinancialYear->isCashReceipts()
						? p("Indiquer un n° de facture ou de ticket, ou un justificatif, à {value} écriture", "Indiquer un n° de facture ou de ticket, ou un justificatif, à {value} écritures", $check['count'])
						: p("Indiquer une pièce comptable ou un justificatif à {value} écriture", "Indiquer une pièce comptable ou un justificatif à {value} écritures", $check['count'])))
				: ($isOk
					? s("Toutes les écritures ont leur numéro de pièce")
					: ($eFinancialYear->isCashReceipts()
						? p("Indiquer le numéro de facture ou de ticket de {value} ligne", "Indiquer le numéro de facture ou de ticket de {value} lignes", $check['count'])
						: p("Indiquer un numéro de pièce à {value} écriture", "Indiquer un numéro de pièce à {value} écritures", $check['count']))),

			'unbalancedOperations' => $isOk
				? ($check['countFecImport'] > 0
					? p("{value} écriture déséquilibrée reprise de votre FEC ne bloque pas la clôture", "Les {value} écritures déséquilibrées reprises de votre FEC ne bloquent pas la clôture", $check['countFecImport'])
					: s("Tous vos groupes d'écritures sont équilibrés"))
				: p("Corriger {value} groupe d'écritures déséquilibré", "Corriger {value} groupes d'écritures déséquilibrés", $check['count']),

			'vatRate' => $isOk
				? s("Tous les taux de TVA sont dans les limites de la grille")
				: p("Vérifier le taux de TVA d'une écriture", "Vérifier le taux de TVA de {value} écritures", $check['count']),

			'vatFuel' => s("TVA déduite en entier sur le carburant"),

			'waitingAccount' => $isOk
				? s("Comptes d'attente 470 à 473 soldés")
				: p("Solder {value} compte d'attente", "Solder {value} comptes d'attente", count($check['accounts'])),

			'thirdPartyOther' => $isOk
				? s("Comptes de débiteurs et créditeurs divers {value}x soldés", \account\AccountSetting::OTHER_THIRD_PARTY_CLASS)
				: p("Vérifier un compte de débiteurs ou créditeurs divers non soldé", "Vérifier {value} comptes de débiteurs ou créditeurs divers non soldés", count($check['accounts'])),

			'cash' => self::getCashCheckTitle($check, $isOk, $eFinancialYear->isCashReceipts()),

			'cashInactive' => p("Un cahier de caisse désactivé contient des opérations validées qui ne sont pas reprises en comptabilité", "{value} cahiers de caisse désactivés contiennent des opérations validées qui ne sont pas reprises en comptabilité", $check['cCashInactive']->count()),

			'accrualImport' => $isOk
				? s("Toutes les factures et les ventes de l'exercice sont importées")
				: self::getAccrualImportTitle($check),

			'cashHigh' => $isOk
				? s("Votre solde de caisse reste sous {amount} ou sous {rate} % de vos ventes", ['amount' => \util\TextUi::money(\financialYear\ClosingLib::CASH_HIGH_AMOUNT, precision: 0), 'rate' => \financialYear\ClosingLib::CASH_HIGH_RATE * 100])
				: s("Vérifier un solde de caisse élevé"),

			// Le point ne naît que d'un compte créditeur : il n'a pas d'état conforme.
			'cashCredit' => p("Vérifier un compte de caisse au solde créditeur", "Vérifier {value} comptes de caisse au solde créditeur", count($check['accounts'])),

			'cashLedger' => $isOk
				? s("Chaque cahier de caisse a le même solde que son compte au grand livre")
				: p("Vérifier l'écart entre un cahier de caisse et son compte au grand livre", "Vérifier l'écart entre {value} cahiers de caisse et leur compte au grand livre", count($check['accounts'])),

			'balance' => $isOk
				? s("La balance de l'exercice est équilibrée")
				: s("Rééquilibrer la balance de l'exercice"),

			'debtBeyondOneYear' => $isOk
				? s("La part des dettes à plus d'un an tient dans le total des dettes hors avances et acomptes reçus sur commandes")
				: s("Ramener à {value} au plus la part des dettes à plus d'un an", \util\TextUi::money($check['limit'])),

			'internalAccount' => $isOk
				? s("Virements internes {value} soldés", \account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS)
				: p("Solder {value} compte de virement interne", "Solder {value} comptes de virement interne", count($check['accounts'])),

			'bankCashflow' => $isOk
				? s("Toutes les opérations bancaires de l'exercice ont leur écriture")
				: p("Traiter {value} opération bancaire sans écriture", "Traiter {value} opérations bancaires sans écriture", $check['count']),

			'bank' => s("Comparer le solde bancaire à votre relevé au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]),

			'hiddenAsset' => $isOk
				? s("Aucun achat en charge ne ressemble à une immobilisation")
				: p("Vérifier {value} achat qui pourrait être une immobilisation", "Vérifier {value} achats qui pourraient être des immobilisations", $check['cOperation']->count()),

			'proofMissing' => $isOk
				? s("Les dépenses sans justificatif restent sous le seuil")
				: s("Dépenses sans justificatif au-delà du seuil"),

			'vat' => s("Comparer vos comptes de TVA à vos déclarations de l'exercice"),

			'accrual' => $eFinancialYear->isCashAccounting()
				? s("Constater vos dettes et créances au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)])
				: s("Constater vos factures non parvenues et vos factures à établir"),

			'vatUnpaidDeducted' => $isOk
				? s("Compte {account} soldé au {date}", ['account' => \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS, 'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)])
				: s("Justifier {value} de TVA déduite au compte {account}", ['value' => \util\TextUi::money(abs($check['amount'])), 'account' => \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS]),

			// En trésorerie, seul le produit qu'un abonnement a reçu pour des livraisons à faire se reporte (ClosingDeferralLib::getPasses())
			'deferral' => $eFinancialYear->isCashAccounting()
				? s("Reporter vos produits constatés d'avance")
				: s("Reporter vos charges et produits constatés d'avance"),

			\financialYear\ReconciliationLib::CHECK_SALE_BREAKDOWN => $isOk
				? s("Ventes de produits finis ventilées de 7011 à 7014")
				: s("Ventiler vos ventes de produits finis"),

			\financialYear\ReconciliationLib::CHECK_PRIVATE_SHARE => s("Sortir la part privée de vos charges mixtes"),

			\financialYear\ClosingSelfConsumptionLib::CHECK => ClosingSelfConsumptionUi::getTitle($check['selfConsumption']),

			// La refermeture demande de SOLDER ce compte, la clôture d'en RÉPARTIR le solde : deux gestes
			// différents sur le même compte, d'où deux libellés sous la même clé.
			'membersAccount' => self::getMembersAccountCheckTitle($check, $isOk),

			'abnormalBalance' => $isOk
				? s("Vos comptes fournisseurs et clients sont dans le bon sens")
				: self::getAbnormalBalanceCheckTitle($check),

			'capitalUncalled' => $isOk
				? s("Le capital promis par vos associés est bien enregistré")
				: s("Vérifier si vos associés ont versé le capital promis"),

			'equityHalfCapital' => $isOk
				? s("Vos capitaux propres de {year} restent au moins égaux à la moitié de votre capital social", ['year' => self::getYear($eFinancialYear)])
				: s("Vos capitaux propres de {year} sont inférieurs à la moitié de votre capital social", ['year' => self::getYear($eFinancialYear)]),

			'associateAccount' => s("Comparer vos comptes courants d'associés aux relevés des associés"),

			'overdueThirdParty' => p("Examiner un tiers dont une somme reste due depuis plus de {days} jours", "Examiner {value} tiers dont une somme reste due depuis plus de {days} jours", count($check['overdueThirdParties']), ['days' => $check['overdueDays']]),

			'missingAsset' => p("Rattacher {value} écriture à une fiche d'immobilisation", "Rattacher {value} écritures à une fiche d'immobilisation", $check['cOperation']->count()),

			'manualAmortization' => p("{value} dotation aux amortissements saisie manuellement, à supprimer", "{value} dotations aux amortissements saisies manuellement, à supprimer", $check['cOperation']->count()),

			'manualDepreciation' => p("{value} dépréciation saisie manuellement, à supprimer", "{value} dépréciations saisies manuellement, à supprimer", $check['cOperation']->count()),

			'assetBrut' => $isOk
				? s("Le registre des immobilisations concorde avec la comptabilité")
				: p("Rapprocher {value} compte d'immobilisation du registre des fiches", "Rapprocher {value} comptes d'immobilisation du registre des fiches", count($check['brutDiscrepancies'])),

			'assetInProgress' => $isOk
				? s("Aucune immobilisation n'attend sa mise en service depuis plus d'un an")
				: p("Vérifier {value} immobilisation achetée il y a plus d'un an et toujours pas mise en service", "Vérifier {value} immobilisations achetées il y a plus d'un an et toujours pas mises en service", $check['cAssetInProgress']->count()),

			'grantBrut' => $isOk
				? s("Le registre des subventions d'investissement concorde avec la comptabilité")
				: p("Rapprocher {value} compte de subvention d'investissement du registre des fiches", "Rapprocher {value} comptes de subvention d'investissement du registre des fiches", count($check['brutDiscrepancies'])),

			'assetAmortization' => $isOk
				? s("Les amortissements cumulés concordent avec la comptabilité")
				: p("Rapprocher les amortissements de {value} compte du registre des fiches", "Rapprocher les amortissements de {value} comptes du registre des fiches", count($check['brutDiscrepancies'])),

			'disposalProduct' => $isOk
				? p(
					"La cession d'immobilisation de l'exercice a ses écritures comptables rattachées à une fiche d'immobilisation",
					"Toutes les cessions d'immobilisation de l'exercice ont des écritures comptables rattachées à une fiche d'immobilisation",
					$check['reconciliation']['complete']
				)
				: p(
					"Compléter {value} vente d'immobilisation",
					"Compléter {value} ventes d'immobilisation",
					$check['reconciliation']['toComplete']
				),

			'assetResumed' => p("{value} immobilisation reprise avec un montant déjà amorti qui ne suit pas son plan", "{value} immobilisations reprises avec un montant déjà amorti qui ne suit pas leur plan", $check['cAssetResumed']->count()),

			'excessOrphan' => s("Justifier {value} d'amortissements dérogatoires au compte {account}", ['value' => \util\TextUi::money($check['amount']), 'account' => \account\AccountSetting::EXCESS_AMORTIZATION_CLASS]),

			'excessMissing' => p("Constater {amount} d'amortissement dérogatoire sur {value} immobilisation", "Constater {amount} d'amortissement dérogatoire sur {value} immobilisations", $check['cAssetExcessMissing']->count(), ['amount' => \util\TextUi::money($check['amount'])]),

			'assetStarted' => p("{value} fiche entrée sans son historique d'amortissement", "{value} fiches entrées sans leur historique d'amortissement", $check['cAssetStarted']->count()),

			'deposit' => s("Comparer vos dépôts de garantie à vos justificatifs"),

			'payroll' => s("Comparer vos salaires et charges sociales à votre récapitulatif annuel de paie"),

			'otherResult' => s("Relire vos autres charges et autres produits de {year}", ['year' => self::getYear($eFinancialYear)]),

			'exceptionalResult' => p("Vérifier un compte exceptionnel qui n'existe plus depuis 2025", "Vérifier {value} comptes exceptionnels qui n'existent plus depuis 2025", $check['cOperationAccount']->count()),

			'fees' => self::getCheckFeesTitle($check),

			'assetOnRegister' => p("Vérifier que votre immobilisation est toujours présente", "Vérifier que vos {value} immobilisations sont toujours présentes", $check['cAssetOnRegister']->count()),

			'provisionRisks' => s("Vérifier vos provisions pour risques et charges"),

			'provisionRegulated' => s("Vérifier vos provisions réglementées"),

			'periodicCharge' => p("Vérifier les mois sans écriture d'une charge régulière", "Vérifier les mois sans écriture de {value} charges régulières", count($check['accounts'])),

			'previousVariation' => p("Vérifier une charge qui a beaucoup changé depuis {year}", "Vérifier {value} charges qui ont beaucoup changé depuis {year}", count($check['accounts']), ['year' => self::getYear($check['eFinancialYearPrevious'])]),

			'assetSupplier' => $check['hasEditable']
				? p("Vérifier un achat d'immobilisation enregistré chez un fournisseur courant", "Vérifier {value} achats d'immobilisations enregistrés chez un fournisseur courant", $check['cOperationAssetSupplier']->count())
				: p("Un achat d'immobilisation enregistré chez un fournisseur courant", "{value} achats d'immobilisations enregistrés chez un fournisseur courant", $check['cOperationAssetSupplier']->count()),

			'ownerAccount' => s("Relire les mouvements de votre compte de l'exploitant en {year}", ['year' => self::getYear($eFinancialYear)]),

			'social' => ($check['hasCharge'] ?? TRUE)
				? s("Comparer vos cotisations sociales à votre avis MSA")
				: s("Aucune cotisation sociale n'est enregistrée sur cet exercice"),

			'loan' => s("Comparer le solde de vos comptes d'emprunt à vos tableaux d'amortissement"),
			'loanInterest' => s("Comparer vos intérêts d'emprunt à vos tableaux d'amortissement"),
			'placement' => s("Comparer vos placements aux relevés de vos établissements"),

			'loanDebit' => $isOk
				? s("Aucun compte d'emprunt n'a plus de remboursements que de somme empruntée")
				: p("Corriger {value} compte d'emprunt qui a plus de remboursements que de somme empruntée", "Corriger {value} comptes d'emprunt qui ont plus de remboursements que de somme empruntée", count($check['accounts'])),

			'stock' => self::getStockCheckTitle($check, $isOk),
			'resultAllocation' => $isOk
				? s("Le résultat de {previous} est affecté", ['previous' => self::getPreviousName($check['eFinancialYearPrevious'])])
				: s("Affectez le résultat de {previous}", ['previous' => self::getPreviousName($check['eFinancialYearPrevious'])]),

			'nextAccounting' => s("Vérifier la tenue des comptes de l'exercice {year}", ['year' => self::getYear($check['eFinancialYearNext'])]),

		};

	}

	/**
	 * Trois états et non deux : le point paraît aussi à qui n'a aucun compte de stock mouvementé,
	 * puisque c'est par lui qu'on atteint l'écran d'inventaire.
	 *
	 * Le libellé conforme dit ce qui a été vérifié, et rien de plus : que chaque compte a reçu une
	 * écriture. Le contrôle ne sait pas si le montant enregistré est le bon, et « inventaire à jour »
	 * l'aurait laissé croire.
	 */
	private static function getStockCheckTitle(array $check, bool $isOk): string {

		if($check['status'] === \financialYear\ClosingLib::STATUS_INFO) {
			return s("Compter vos stocks et enregistrer votre inventaire");
		}

		if($isOk) {
			return s("Tous vos comptes de stock ont reçu une écriture cet exercice");
		}

		return p("Enregistrer l'inventaire de {value} compte de stock", "Enregistrer l'inventaire de {value} comptes de stock", count($check['accounts']));

	}

	private static function getMembersAccountCheckTitle(array $check, bool $isOk): string {

		if(($check['isReclose'] ?? FALSE) === FALSE) {
			return s("Répartir le solde du compte de l'exploitant {value}", \account\AccountSetting::OWNER_S_ACCOUNT_CLASS);
		}

		return $isOk
			? s("Compte de l'exploitant {value} soldé", \account\AccountSetting::OWNER_S_ACCOUNT_CLASS)
			: s("Solder le compte de l'exploitant {value}", \account\AccountSetting::OWNER_S_ACCOUNT_CLASS);

	}

	// Chaque nature à importer se compte à part, et le titre ne nomme que celles qui restent
	private static function getAccrualImportTitle(array $check): string {

		if($check['countPassWallet'] === 0) {
			return p("Importer {value} facture ou vente en comptabilité", "Importer {value} factures ou ventes en comptabilité", $check['countDocument']);
		} else if($check['countDocument'] === 0) {
			return p("Importer {value} règlement par la cagnotte en comptabilité", "Importer {value} règlements par la cagnotte en comptabilité", $check['countPassWallet']);
		} else {
			return s("Importer {documents} et {payments} en comptabilité", [
				'documents' => p("{value} facture ou vente", "{value} factures ou ventes", $check['countDocument']),
				'payments' => p("{value} règlement par la cagnotte", "{value} règlements par la cagnotte", $check['countPassWallet']),
			]);
		}

	}

	/**
	 * Trois gestes, trois endroits : on compte sa caisse chez soi, on importe les opérations validées
	 * depuis le menu d'import, on clôture un cahier depuis le cahier lui-même. Le libellé annonce
	 * ceux qui restent à faire, dans cet ordre, plutôt qu'un seul d'entre eux.
	 *
	 * Un comptage n'apparaît jamais seul : il n'est proposé que tant que le cahier peut encore être
	 * clôturé, donc toujours accompagné d'une clôture due. Les combinaisons sont donc les cinq
	 * couvertes ici, et non les sept que trois gestes indépendants donneraient.
	 */
	private static function getCashCheckTitle(array $check, bool $isOk, bool $isCashReceipts): string {

		if($isOk) {
			return s("Cahiers de caisse validés et importés");
		}

		$hasToCount = $check['cRegister']->find(fn($eRegister) => $eRegister['canCountCash'])->notEmpty();
		$nRegisterToClose = $check['cRegisterToClose']->count();

		if($check['cCashToImport']->empty()) {

			if($hasToCount) {
				return p("Compter la caisse et valider {value} cahier de caisse", "Compter la caisse et valider {value} cahiers de caisse", $nRegisterToClose);
			}

			return p("Valider {value} cahier de caisse", "Valider {value} cahiers de caisse", $nRegisterToClose);

		}

		// Le nombre porte sur les opérations : le cahier s'accorde à part, au singulier quand il est seul.
		if($hasToCount) {

			if($nRegisterToClose === 1) {
				return p("Compter la caisse, importer {value} opération de caisse et valider le cahier", "Compter la caisse, importer {value} opérations de caisse et valider le cahier", $check['count']);
			}

			return p("Compter la caisse, importer {value} opération de caisse et valider les cahiers", "Compter la caisse, importer {value} opérations de caisse et valider les cahiers", $check['count']);

		}

		// Sans clôture due, le libellé historique promettrait un geste qui n'existe plus.
		if($nRegisterToClose === 0) {
			return $isCashReceipts
				? p("Importer {value} opération de caisse dans le livre", "Importer {value} opérations de caisse dans le livre", $check['count'])
				: p("Importer {value} opération de caisse en comptabilité", "Importer {value} opérations de caisse en comptabilité", $check['count']);
		}

		if($nRegisterToClose === 1) {
			return $isCashReceipts
				? p("Importer {value} opération de caisse dans le livre puis valider le cahier", "Importer {value} opérations de caisse dans le livre puis valider le cahier", $check['count'])
				: p("Importer {value} opération de caisse en comptabilité puis valider le cahier", "Importer {value} opérations de caisse en comptabilité puis valider le cahier", $check['count']);
		}

		return $isCashReceipts
			? p("Importer {value} opération de caisse dans le livre puis valider les cahiers", "Importer {value} opérations de caisse dans le livre puis valider les cahiers", $check['count'])
			: p("Importer {value} opération de caisse en comptabilité puis valider les cahiers", "Importer {value} opérations de caisse en comptabilité puis valider les cahiers", $check['count']);

	}

	private static function getAbnormalBalanceCheckTitle(array $check): string {

		$parts = [];

		if($check['suppliers'] > 0) {
			$parts[] = p("{value} compte fournisseur", "{value} comptes fournisseurs", $check['suppliers']);
		}

		if($check['customers'] > 0) {
			$parts[] = p("{value} compte client", "{value} comptes clients", $check['customers']);
		}

		$parts = join(' '.s("et").' ', $parts);

		return $check['hasEditable']
			? s("Vérifier {parts} à l'envers", ['parts' => $parts])
			: s("{parts} à l'envers", ['parts' => $parts]);

	}

	/**
	 * L'explication du point, quand il y en a une. NULL quand le point est conforme : il n'y a rien à
	 * expliquer d'un contrôle passé, et le rappel de la règle encombrerait la liste.
	 */
	public static function getCheckDetail(array $check, FinancialYear $eFinancialYear): ?string {

		$isOk = ($check['status'] === \financialYear\ClosingLib::STATUS_OK);

		if($isOk === FALSE and $eFinancialYear->isCashReceipts() and in_array($check['key'], ['previousFinancialYear', 'document', 'cash', 'bankCashflow', \financialYear\ClosingSelfConsumptionLib::CHECK])) {
			return self::getCashReceiptsCheckDetail($check, $eFinancialYear);
		}

		// Les deux phrases du point hiddenAsset restent entières pour la traduction et partagent leurs arguments.
		$argumentsHiddenAsset = [
			'link' => '<a href="'.\learning\HelpArticleUi::urlArticle('asset/vocabulaire-des-immobilisations', 'asset-wording-asset-or-charge').'" target="_blank">',
			'value' => \util\TextUi::money(\account\AccountSetting::ASSET_THRESHOLD, precision: 0),
			'equipment' => \account\AccountSetting::SMALL_EQUIPMENT_CHARGE_CLASS,
			'office' => \account\AccountSetting::OFFICE_SUPPLIES_CHARGE_CLASS,
			'repair' => \account\AccountSetting::REPAIR_CHARGE_CLASS,
		];

		return match($check['key']) {

			'document' => $isOk ? NULL : (\structure\Structure::getConnected()->acceptProof()
				? s("Une écriture sans pièce comptable ni justificatif ne bloque pas la clôture. Pour les prochaines, activez « Pièce comptable automatique » sur vos <link>journaux</link>. Un numéro de pièce est alors proposé à chaque saisie.", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/journal/journalCode').'">'])
				: s("Une écriture sans numéro de pièce ne bloque pas la clôture. Pour les prochaines, activez « Pièce comptable automatique » sur vos <link>journaux</link>. Un numéro de pièce est alors proposé à chaque saisie.", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/journal/journalCode').'">'])),

			'unbalancedOperations' => self::getUnbalancedOperationsDetail($check, $isOk),

			'vatRate' => $isOk ? NULL : s("Une vente se fait à l'un des taux en vigueur, {rates}, ou sans TVA quand elle en est exonérée. Une vente à un autre taux ouvre sa propre ligne dans la déclaration de TVA. Un achat dont la TVA n'est déduite qu'en partie peut porter un taux plus bas que celui de sa facture, jamais plus haut que {max}.", [
				'rates' => self::getVatRateList($check['vatRates']),
				'max' => s("{value} %", \util\TextUi::number($check['vatRateMax'], NULL)),
			]),

			'vatFuel' => s("La TVA du gazole et de l'essence ne se déduit qu'à 80 % pour un véhicule conçu pour transporter des personnes ou à usage mixte, comme une voiture ou un pick-up à double cabine. Celle du carburant d'un tracteur, d'un engin ou d'un utilitaire à une seule rangée de sièges se déduit en entier (<link>en savoir plus</link>).", [
				'link' => '<a href="'.\learning\HelpArticleUi::urlArticle('how-to/comment-comptabiliser-la-tva-pour-le-carburant-des-vehicules-et-des-machines', 'vat-cars-which').'" target="_blank">',
			]),

			'debtBeyondOneYear' => $isOk ? NULL : s("Des écritures passées après votre saisie ont réduit le total des dettes hors avances et acomptes reçus sur commandes, et la part à moins d'un an deviendrait négative au bilan."),

			'waitingAccount' => $isOk ? NULL : s("Chaque compte doit être soldé pour lui-même : deux comptes qui se compensent ne suffisent pas."),

			'thirdPartyOther' => $isOk ? NULL : s("Un compte n°46 enregistre une somme due par un tiers ou à un tiers qui n'est ni un client, ni un fournisseur, ni l'État, ni un associé, comme une indemnité d'assurance à recevoir ou une charge restant à payer. Il peut rester un solde à la clôture si la somme est encore due. Si vous n'avez passé aucune écriture sur un compte depuis l'ouverture de l'exercice, son solde vient peut-être d'un oubli d'un exercice précédent."),

			\financialYear\ClosingSelfConsumptionLib::CHECK => ClosingSelfConsumptionUi::getIntro($eFinancialYear, $check['selfConsumption']),

			\financialYear\ReconciliationLib::CHECK_PRIVATE_SHARE => s("Certaines charges servent à la fois l'exploitation et la vie privée, comme le carburant, l'électricité, le téléphone ou une assurance. La part privée n'est pas une charge de l'exploitation, et sa TVA ne se déduit pas.").($isOk ? '' : ' '.s("Si vous sortez déjà la part privée à chaque saisie, ne saisissez rien ici et cliquez sur « J'ai vérifié ».")),

			'loanDebit' => $isOk ? NULL : s("Sur un compte d'emprunt, les remboursements ne peuvent pas dépasser la somme empruntée. Sinon, le bilan affiche une dette en dessous de zéro. L'onglet <link>« Comparer à vos documents »</link> de la clôture explique quoi corriger.", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/financialYear/:close').'&id='.$eFinancialYear['id'].'&tab='.self::getPhaseTab(ClosingLib::PHASE_RECONCILIATION).'">']),

			// Le comptage a maintenant son propre bloc, sous le tableau, avec le montant à retrouver :
			// le répéter ici en une phrase abstraite ne servait que la ligne qui ne l'avait pas.
			'cash' => $isOk ? NULL : s("Sans cela, ces opérations n'auront jamais d'écriture et l'exercice clos ne pourra plus les recevoir."),

			'accrualImport' => $isOk ? NULL : implode(' ', array_filter([
				$check['countDocument'] > 0 ? p("Si l'exercice est clôturé sans elle, cette facture ou cette vente n'entrera jamais en comptabilité.", "Si l'exercice est clôturé sans elles, ces factures et ces ventes n'entreront jamais en comptabilité.", $check['countDocument']).' '.p("Si vous l'avez déjà saisie à la main, ne l'importez pas et cliquez sur « J'ai vérifié ».", "Si vous les avez déjà saisies à la main, ne les importez pas et cliquez sur « J'ai vérifié ».", $check['countDocument']) : NULL,
				$check['countPassWallet'] > 0 ? s("Après la clôture, vous ne pourrez plus importer les règlements par la cagnotte de cet exercice.") : NULL,
			])),

			// Le geste qui écarte une opération reste dans le menu de sa ligne, et la phrase ne le nomme
			// pas : proposé ici, il deviendrait la façon la plus courte de lever le blocage.
			// Tant que l'exercice court, le comptage se compare au solde du jour ; l'exercice terminé, il se
			// compare au solde de sa fin, et ce qui a bougé dans la caisse depuis se défait à la main.
			'cashHigh' => $isOk ? NULL : ($eFinancialYear->isClosingSimulation()
				? s("Au {date}, les espèces de votre caisse représentent {rate} de vos ventes de l'exercice {year}. Avez-vous déposé des espèces à la banque sans enregistrer ce dépôt ? Avez-vous payé des achats en espèces sans les enregistrer en comptabilité ? Comptez votre caisse pour le vérifier.", ['date' => \util\DateUi::numeric($check['balanceDate'], \util\DateUi::DATE), 'rate' => \util\TextUi::pc($check['rate']), 'year' => self::getYear($eFinancialYear)])
				: s("Au {date}, les espèces de votre caisse représentaient {rate} de vos ventes de l'exercice {year}. Avez-vous déposé des espèces à la banque sans enregistrer ce dépôt ? Avez-vous payé des achats en espèces sans les enregistrer en comptabilité ? Comptez votre caisse, puis retirez ce qui y est entré et ajoutez ce qui en est sorti depuis le {date}.", ['date' => \util\DateUi::numeric($check['balanceDate'], \util\DateUi::DATE), 'rate' => \util\TextUi::pc($check['rate']), 'year' => self::getYear($eFinancialYear)])),

			'cashCredit' => p(
				"Au {date}, ce compte de caisse a un solde créditeur. Une caisse ne peut pas être négative, il manque une écriture ou l'une d'elles est en trop.",
				"Au {date}, ces comptes de caisse ont un solde créditeur. Une caisse ne peut pas être négative, il manque une écriture ou l'une d'elles est en trop.",
				count($check['accounts']),
				['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]
			),

			'cashLedger' => $isOk ? NULL : self::getCashLedgerCheckDetail($check, $eFinancialYear),

			'bankCashflow' => $isOk ? NULL : ($eFinancialYear->overlapsYears()
				? s("Chaque opération de votre banque dans l'exercice {year} doit avoir son écriture.", ['year' => self::getYear($eFinancialYear)])
				: s("Chaque opération de votre banque en {year} doit avoir son écriture.", ['year' => self::getYear($eFinancialYear)])),

			'bank' => s("Le solde de chaque compte bancaire doit égaler celui de votre relevé au {date}, une fois les opérations sans écriture enregistrées.", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]),

			'nextAccounting' => s("L'exercice {next} est tenu selon le plan comptable. Il s'ouvrira par un bilan d'ouverture, qui reprend ce que votre structure possède et doit au {date}, et que le livre des recettes {year} ne contient pas. Tant que {next} n'a pas d'écriture, vous pouvez encore le tenir au livre des recettes.", [
				'next' => self::getYear($check['eFinancialYearNext']),
				'date' => \util\DateUi::numeric($check['eFinancialYearNext']['startDate']),
				'year' => self::getYear($eFinancialYear),
			]),

			// Le libellé porte le geste à faire, parce que l'écriture ne le proposera pas : le bloc
			// « Immobilisations liées » d'OperationReadUi ne s'affiche que sur un compte de classe 2.
			// Sans cette phrase, l'utilisateur ouvre l'écriture et n'y trouve rien.
			// Le seuil se compare au montant de la ligne de charge, que la TVA y soit ou non : la phrase dit
			// ce que la liste compte, hors taxes chez un redevable, TVA comprise chez les autres.
			'hiddenAsset' => $isOk ? NULL : ($check['hasVat']
				? s("Un bien que vous utiliserez plusieurs années, comme un outil, une machine ou un aménagement, est une immobilisation, sauf s'il coûte peu (<link>en savoir plus</link>). Voici vos achats d'au moins {value} hors taxes en petit équipement (n°{equipment}), en fournitures administratives (n°{office}) et en entretien et réparations (n°{repair}). Si l'un d'eux est une immobilisation, ouvrez son écriture, passez-la sur un compte d'immobilisation, puis créez sa fiche depuis l'écriture.", $argumentsHiddenAsset)
				: s("Un bien que vous utiliserez plusieurs années, comme un outil, une machine ou un aménagement, est une immobilisation, sauf s'il coûte peu (<link>en savoir plus</link>). Voici vos achats d'au moins {value} TVA comprise en petit équipement (n°{equipment}), en fournitures administratives (n°{office}) et en entretien et réparations (n°{repair}). Si l'un d'eux est une immobilisation, ouvrez son écriture, passez-la sur un compte d'immobilisation, puis créez sa fiche depuis l'écriture.", $argumentsHiddenAsset)),

			'vat' => s("Après chaque déclaration, la TVA déductible {deductible} et la TVA collectée {collected} se virent en TVA à décaisser {debit} ou en crédit à reporter {credit}. Un solde qui reste sur {deductible} ou {collected} au dernier jour de l'exercice signale une période déclarée mais pas encore comptabilisée.", [
				'deductible' => \account\AccountSetting::VAT_BUY_CLASS_PREFIX,
				'collected' => \account\AccountSetting::VAT_SELL_CLASS_PREFIX,
				'debit' => \account\AccountSetting::VAT_DEBIT_CLASS,
				'credit' => \account\AccountSetting::VAT_CREDIT_CLASS,
			]),

			'accrual' => $eFinancialYear->isCashAccounting()
				? s("En trésorerie, une vente ou un achat de {year} n'entre dans vos comptes qu'à son règlement. Ce qui restait dû au {date} se constate ici pour figurer à votre bilan.", ['year' => self::getYear($eFinancialYear), 'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)])
				: s("Les FNP sont des charges dont la facture n'est pas encore arrivée, les FAE des produits que vous n'avez pas encore facturés."),

			'vatUnpaidDeducted' => $isOk ? NULL : self::getVatUnpaidDeductedDetail($check, $eFinancialYear),

			'deferral' => $eFinancialYear->isCashAccounting()
				? s("En trésorerie, un abonnement entre dans vos comptes à mesure que ses règlements sont importés. La part de leur produit qui dépasse celui des livraisons faites au {date}, jusqu'à la valeur des livraisons qui restent à faire, revient à l'exercice suivant. Elle sort du résultat de {year} et entre dans celui de l'exercice suivant, à son ouverture.", ['year' => self::getYear($eFinancialYear), 'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)])
				: s("Une charge constatée d'avance est la part d'une facture de l'exercice qui couvre l'exercice suivant. Un produit constaté d'avance est la part d'une vente de l'exercice qui revient à l'exercice suivant, parce que la livraison n'a pas encore eu lieu ou que la période vendue, un abonnement par exemple, continue après le {date}. Les deux sortent du résultat de {year} et entrent dans celui de l'exercice suivant, à son ouverture.", ['year' => self::getYear($eFinancialYear), 'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]),

			'membersAccount' => ($check['isReclose'] ?? FALSE)
				? ($isOk ? NULL : s("La refermeture ne crée aucune écriture : ce solde doit être traité à la main."))
				: s("Votre structure n'étant pas une entreprise individuelle, la clôture ne virera pas ce solde au capital {capital} : la répartition sur les comptes courants d'associés {associate} est à enregistrer vous-même.", [
				'capital' => \account\AccountSetting::CAPITAL_CLASS,
				'associate' => \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS,
			]),

			'abnormalBalance' => $isOk ? NULL : (
				$check['hasEditable']
					? s("D'habitude, vous devez de l'argent à vos fournisseurs et vos clients vous en doivent. Sur ces comptes, c'est l'inverse. Un acompte ou un avoir peut l'expliquer. Sinon, une facture ou un paiement a souvent été enregistré deux fois, ou sur le mauvais compte. Ouvrez chaque compte pour retrouver l'écriture en cause.")
					: s("Pour vos prochaines saisies, passez chaque facture et son règlement sur le même tiers. Un acompte ou un avoir peut aussi expliquer ces soldes.")
			),

			'equityHalfCapital' => $isOk ? NULL : s("Les associés décident, dans les quatre mois qui suivent l'approbation des comptes, s'il y a lieu de dissoudre la société (article L223-42 du code de commerce pour une SARL, L225-248 pour une SA ou une SAS)."),

			'capitalUncalled' => $isOk ? NULL : s("Vos associés se sont engagés à apporter ce capital (n°{uncalled}), mais rien n'indique qu'ils le doivent encore à la structure (n°{shareholders}). S'ils l'ont déjà versé, passez-le du compte n°{uncalled} au compte n°{paid}. Si la structure ne leur a pas encore demandé de le verser, inscrivez au compte n°{shareholders} ce qu'ils doivent encore.", [
				'uncalled' => \account\AccountSetting::CAPITAL_UNCALLED_CLASS,
				'shareholders' => \account\AccountSetting::SHAREHOLDERS_UNCALLED_CAPITAL_CLASS,
				'paid' => \account\AccountSetting::CAPITAL_CALLED_PAID_CLASS,
			]),

			'overdueThirdParty' => implode(' ', array_filter([
				s("Le retard se compte à partir de l'échéance de la facture, ou de sa date quand elle n'en a pas."),
				$check['hasOverdueCustomer'] ? s("Pour un client dont le paiement devient incertain, <link>enregistrez une écriture</link> qui passe sa créance au compte n°{doubtful} des clients douteux, et constatez au compte n°{depreciation} la part que vous risquez de perdre.", [
					'link' => '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:create').'">',
					'doubtful' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DOUBTFUL_CLASS,
					'depreciation' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEPRECIATION_CLASS,
				]) : NULL,
				$check['hasOverdueSupplier'] ? s("Une dette ancienne a souvent été réglée sans que le règlement soit lettré.") : NULL,
			])),

			'missingAsset' => p(
				"La clôture n'est pas bloquée, mais les amortissements de cette immobilisation ne seront pas comptabilisés.",
				"La clôture n'est pas bloquée, mais les amortissements de ces immobilisations ne seront pas comptabilisés.",
				$check['cOperation']->count()
			),

			'manualAmortization' => s("Ces écritures manuelles viennent en doublon des écritures automatiques de clôture que vous pouvez consulter dans la section <i>Ce que la clôture écrira pour vous</i>. Une fois la clôture confirmée, vos comptes d'amortissement porteront deux fois la même annuité. <br /><br /><u>Comment résoudre ce problème</u> ? Supprimez les écritures en doublon avant de clôturer, puis vérifiez que chaque immobilisation a bien sa fiche, avec sa date de reprise et son montant déjà amorti si elle a commencé à s'amortir avant la reprise sur {siteName}."),

			'manualDepreciation' => s("Ces écritures manuelles viennent en doublon des écritures automatiques de clôture que vous pouvez consulter dans la section <i>Ce que la clôture écrira pour vous</i>. Une fois la clôture confirmée, vos comptes de dépréciation porteront deux fois le même montant. <br /><br /><u>Comment résoudre ce problème</u> ? Supprimez les écritures en doublon avant de clôturer, puis constatez la dépréciation depuis la fiche de l'immobilisation concernée, avec son motif : c'est lui qui la rend déductible, et c'est la fiche qui répercute la perte de valeur sur le plan d'amortissement."),

			'assetInProgress' => $isOk ? NULL : s("Un bien que vous construisez ou plantez reste en cours tant qu'il n'est pas mis en service, et n'est donc pas amorti. Si l'un des biens de cette liste vous sert déjà, ouvrez sa fiche et choisissez « Mettre en service »."),

			'assetBrut' => $isOk ? NULL : s("Un écart n'est pas forcément une erreur : une cession de l'exercice en creuse un jusqu'à l'export des dotations."),

			'disposalProduct' => $isOk
				? s("Chacune porte son produit au journal et sa sortie du bilan.")
				: s("Une vente d'immobilisation s'écrit des deux côtés : le produit au journal, et la sortie du bien du bilan, qui comprend sa dotation complémentaire jusqu'au jour de la vente, le solde de ses amortissements et sa valeur nette comptable. Celles-ci n'ont qu'un seul côté, et tant que les deux ne se rejoignent pas le résultat de cession est faux."),

			'assetAmortization' => $isOk ? NULL : s("Le total amorti sur vos fiches d'immobilisation ne correspond pas au solde de vos comptes {account}. Vos valeurs d'acquisition peuvent concorder et vos amortissements diverger : c'est alors la valeur nette de votre bilan qui est fausse, et les dotations des prochains exercices avec elle. <br /><br /><u>Comment résoudre ce problème</u> ? La cause la plus fréquente est une reprise faite avec les cumuls de l'exercice précédent : ouvrez les fiches concernées et portez le montant déjà amorti à sa valeur au dernier jour de l'exercice qui précède la reprise. <br /><br />Un écart n'est pas forcément une erreur : un bien sorti pendant l'exercice a quitté ces comptes avec ses amortissements, et la dotation de l'exercice en cours n'y sera écrite qu'à la clôture.", ['account' => \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'x']),

			'grantBrut' => $isOk ? NULL : s("Une subvention d'investissement sans fiche reste au passif indéfiniment : c'est la fiche qui produit chaque année la quote-part reprise au résultat, du compte {grant} vers le compte {product}. <br /><br /><u>Comment résoudre ce problème</u> ? Pour une subvention encaissée sans fiche, créez-la depuis les immobilisations et rattachez-lui les biens qu'elle a financés. Pour une fiche sans écriture, passez l'encaissement en comptabilité.", [
				'grant' => \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS,
				'product' => \account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS,
			]),

			'assetStarted' => s("Ces fiches ont été créées avec leur date d'origine, antérieure à votre premier exercice sur {siteName}, mais sans date de reprise ni montant déjà amorti. Leur plan repart donc de zéro et amortira une seconde fois ce qui l'a déjà été chez votre précédent comptable. Pour une subvention, c'est sa quote-part des exercices antérieurs qui n'aura jamais été portée au résultat. <br /><br /><u>Comment résoudre ce problème</u> ? Ouvrez chaque fiche, ouvrez « L'amortissement de cette immobilisation a déjà commencé » et indiquez l'exercice de reprise : le montant déjà amorti sera calculé pour vous."),

			'assetResumed' => s("Pour ces immobilisations, le montant déjà amorti saisi à la reprise s'écarte de ce que leur propre plan aurait produit à cette date. Un montant trop faible fera amortir une seconde fois ce qui l'a déjà été chez votre précédent comptable ; un montant trop fort amputera les dotations qui restent, voire les annulera. Lorsque le plan était déjà achevé à la date de reprise, le reliquat ne s'amortira jamais et restera au bilan jusqu'à la sortie du bien. <br /><br /><u>Comment résoudre ce problème</u> ? Ouvrez chaque fiche : le montant attendu y est rappelé sous le champ. Portez-y le cumul figurant sur votre tableau d'amortissement au dernier jour de l'exercice précédant la reprise. Si ce cumul est le bon, c'est alors la durée ou la date de mise en service qui est à corriger. <br /><br />Un écart n'est pas forcément une erreur : votre précédent comptable a pu retenir une autre méthode. La tolérance est de 2 %."),

			'excessOrphan' => s("Votre compte {account} a un solde d'amortissements dérogatoires, mais aucune de vos fiches d'immobilisation n'est en dérogatoire ni n'a de solde repris : {siteName} n'écrira donc jamais la reprise de ce montant, qui resterait au passif indéfiniment alors qu'une provision réglementée doit finir reprise au résultat. Ce cas se produit typiquement après l'import d'une comptabilité dont le dérogatoire n'a pas été réparti sur les fiches. <br /><br /><u>Comment résoudre ce problème</u> ? Ouvrez chaque fiche concernée, dépliez « L'amortissement de cette immobilisation a déjà commencé » et renseignez le solde des amortissements dérogatoires à la reprise : les prochaines clôtures écriront alors les reprises. À défaut, soldez le compte par une opération diverse du compte {account} vers le compte {product}, au rythme du plan d'origine, saisie dans votre journal. Si le compte {product} n'est pas dans votre plan comptable, ajoutez-le d'abord depuis la page « Le plan comptable », avec le bouton « Créer un numéro de compte ».", ['account' => \account\AccountSetting::EXCESS_AMORTIZATION_CLASS, 'product' => \account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS]),

			'excessMissing' => p(
				"Cette immobilisation a une valeur résiduelle, qui n'est pas amortie en comptabilité. Au réel, l'amortissement fiscal est calculé sur le prix de revient entier, et l'écart avec l'amortissement comptable est déductible à condition d'être enregistré en amortissement dérogatoire à la clôture. La fiche n'est pas en dérogatoire : si vous clôturez sans la modifier, la part de cet exercice n'est pas déduite, et elle ne pourra plus l'être sur les exercices suivants. Pour la constater, ouvrez la fiche avec « Modifier » et enregistrez-la : elle passe en dérogatoire, et la clôture écrira le montant indiqué. Si vous ne souhaitez pas constater cet amortissement dérogatoire, cliquez sur « J'ai vérifié ».",
				"Ces immobilisations ont une valeur résiduelle, qui n'est pas amortie en comptabilité. Au réel, l'amortissement fiscal est calculé sur le prix de revient entier, et l'écart avec l'amortissement comptable est déductible à condition d'être enregistré en amortissement dérogatoire à la clôture. Ces fiches ne sont pas en dérogatoire : si vous clôturez sans les modifier, la part de cet exercice n'est pas déduite, et elle ne pourra plus l'être sur les exercices suivants. Pour la constater, ouvrez chaque fiche avec « Modifier » et enregistrez-la : elle passe en dérogatoire, et la clôture écrira le montant indiqué. Si vous ne souhaitez pas constater cet amortissement dérogatoire, cliquez sur « J'ai vérifié ».",
				$check['cAssetExcessMissing']->count()
			),

			'deposit' => s("Un dépôt de garantie, comme la caution d'un bail ou d'une location de matériel, vous sera rendu à la fin du contrat. Il reste dans vos comptes jusque-là. Si une caution vous a déjà été rendue, enregistrez l'argent reçu sur le compte n°{account}.", ['account' => \account\AccountSetting::DEPOSIT_CLASS]),

			'payroll' => s("D'une année à l'autre, les charges sociales de vos salariés suivent en général leurs salaires. Un écart important peut venir d'un changement dans vos embauches, comme davantage de saisonniers, ou d'une réduction de cotisations. Il peut aussi venir d'une cotisation enregistrée sur la mauvaise année ou sur le mauvais compte. Comparez ces deux montants à votre récapitulatif annuel de paie, ou au cumul de décembre de vos bulletins."),

			'associateAccount' => s("Comparez le solde de chaque compte courant au montant que l'associé reconnaît sur un relevé qu'il a signé."),

			'exceptionalResult' => s("Depuis les exercices ouverts en 2025, ces comptes n'existent plus (règlement ANC 2022-06). Changez le compte de leurs écritures. Une cession va aux comptes n°657 et n°757, une quote-part de subvention d'investissement au compte n°747, et les autres charges et produits de gestion aux comptes n°658 et n°758. Seul un événement majeur et inhabituel reste exceptionnel, aux comptes n°678 et n°778."),

			'fees' => self::getCheckFeesDetail($check),

			'assetOnRegister' => s("Une immobilisation reste à votre bilan tant que vous ne l'avez pas sortie, même amortie en totalité. Si un bien de cette liste a été vendu, donné, volé ou jeté, ouvrez sa fiche et choisissez « Céder l'immobilisation »."),

			'provisionRisks' => s("Un litige, une garantie donnée ou une amende nés avant la date de clôture, qui coûteront probablement de l'argent à la structure, se provisionnent au compte n°151 pour leur montant estimé. Une provision devenue sans objet se reprend au résultat."),

			'otherResult' => s("Ces comptes reçoivent ce qui n'est ni un achat, ni une vente de vos produits, comme un don reçu, une indemnité d'assurance, une pénalité, la vente d'une machine ou d'un animal reproducteur inscrit à votre bilan, ou un écart d'arrondi. Les charges et produits exceptionnels (n°{charge} et n°{product}) sont réservés à un événement important qui ne se produit presque jamais dans votre structure. Un achat ou une vente enregistré ici par erreur fausse le calcul de vos marges. Relisez-les et changez le compte de ceux qui n'y ont pas leur place.", [
				'charge' => \account\AccountSetting::CHARGE_EXCEPTIONAL_ACCOUNT_CLASS,
				'product' => \account\AccountSetting::PRODUCT_EXCEPTIONAL_ACCOUNT_CLASS,
			]),

			'periodicCharge' => s("Ces charges reviennent presque tous les mois, comme une prime d'assurance, un abonnement ou le carburant. Un mois sans écriture peut cacher une facture oubliée. Si une facture couvre deux mois, ou si le contrat s'est arrêté, il n'y a rien à corriger."),

			'previousVariation' => s("Ces charges ont varié d'au moins {amount} et d'au moins la moitié par rapport à l'exercice précédent. Une facture enregistrée deux fois, sur le mauvais compte ou sur le mauvais exercice peut l'expliquer. Si l'écart a une raison, comme une grosse réparation ou un nouveau contrat, il n'y a rien à corriger.", ['amount' => \util\TextUi::money(ClosingLib::PREVIOUS_VARIATION_AMOUNT, precision: 0)]),

			'assetSupplier' => $check['hasEditable']
				? s("Ces achats sont des immobilisations, mais leur fournisseur est enregistré sur un compte de fournisseurs courants (n°{supplier}). Au bilan, ce que vous devez pour une immobilisation se range à part, au compte n°{assetSupplier}. Ouvrez chaque écriture qui se modifie encore et passez la ligne du fournisseur sur un compte n°{assetSupplier}.", [
					'supplier' => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS,
					'assetSupplier' => \account\AccountSetting::THIRD_ACCOUNT_ASSET_SUPPLIER_DEBT_CLASS,
				])
				: s("Pour vos prochains achats d'immobilisations, enregistrez la dette du fournisseur sur un compte n°{assetSupplier}, que le bilan range à part des fournisseurs courants (n°{supplier}).", [
					'supplier' => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS,
					'assetSupplier' => \account\AccountSetting::THIRD_ACCOUNT_ASSET_SUPPLIER_DEBT_CLASS,
				]),

			'ownerAccount' => s("Le compte de l'exploitant (n°{account}) enregistre l'argent que vous apportez à votre exploitation et celui que vous en retirez pour vous. Un achat de l'exploitation payé avec votre argent personnel est un apport. Vérifiez que ces montants correspondent à ce que vous avez vraiment apporté ou prélevé.", ['account' => \account\AccountSetting::OWNER_S_ACCOUNT_CLASS]),

			// Sans la moindre cotisation, la carte pose déjà la question en toutes lettres : répéter la
			// règle du rapprochement au-dessus n'apprendrait rien et brouillerait ce qui est demandé.
			'social' => ($check['hasCharge'] ?? TRUE) === FALSE
				? NULL
				: s("Le solde du compte {charge} doit correspondre au total de vos cotisations personnelles de l'année. L'écart se régularise entre {charge} et {msa}, dont le solde représente ce qui reste dû à la caisse, un solde débiteur signalant au contraire un trop-versé.", [
				'charge' => \account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS,
				'msa' => \account\AccountSetting::MSA_CLASS,
			]),

			'loan' => s("Le solde de chaque compte doit égaler le capital restant dû du tableau de la banque. Un écart vient presque toujours d'une échéance mal ventilée entre le capital, les intérêts et l'assurance."),
			'loanInterest' => s("Le tableau d'amortissement de chaque emprunt donne les intérêts des échéances de l'exercice. Leur total doit égaler vos intérêts d'emprunt en comptabilité, sans les agios ni les intérêts de vos crédits de trésorerie."),
			'placement' => s("Comparez le solde de chaque compte au montant placé que donne le relevé de votre établissement, c'est-à-dire ce que vous avez versé ou payé pour vos titres, sans les plus-values ni les intérêts à recevoir."),

			'stock' => self::getStockCheckDetail($check, $isOk, $eFinancialYear),
			'resultAllocation' => self::getResultAllocationCheckDetail($check, $isOk, $eFinancialYear),
			'cashInactive' => self::getCashInactiveCheckDetail($check),
			'previousFinancialYear' => $isOk
				? NULL
				: s("Le bilan d'ouverture de cet exercice reprend le bilan de clôture du précédent : tant qu'un exercice antérieur reste ouvert, ce report peut encore changer. Un exercice sans aucune écriture se clôture aussi, à vide."),

			default => NULL,

		};

	}

	/**
	 * Au livre des recettes, la clôture ne refuse que l'ordre des exercices et la caisse : la phrase d'un
	 * point dit alors ce que la clôture rendra définitif, et non ce qui l'empêcherait comme au réel.
	 */
	private static function getCashReceiptsCheckDetail(array $check, FinancialYear $eFinancialYear): ?string {

		$year = self::getYear($eFinancialYear);

		// Un exercice déjà clos une fois et rouvert se referme : la phrase nomme le geste de la page.
		$isReclose = $eFinancialYear->acceptReClose();

		return match($check['key']) {

			'previousFinancialYear' => s("Les années se clôturent dans l'ordre. Clôturez l'année {year} avant celle-ci.", ['year' => self::getYear($check['cFinancialYear']->first())]),
			\financialYear\ClosingSelfConsumptionLib::CHECK => ClosingSelfConsumptionUi::getCashReceiptsDetail($check['selfConsumption']),
			'document' => $isReclose
				? s("Après la refermeture, ces lignes ne pourront plus être modifiées.")
				: s("Après la clôture, ces lignes ne pourront plus être modifiées."),
			'cash' => match($check['status']) {
				// Le brouillard et l'import refusent : la phrase du réel, vraie pour l'un comme pour l'autre
				\financialYear\ClosingLib::STATUS_BLOCKING => s("Sans cela, ces opérations n'auront jamais d'écriture et l'année clôturée ne pourra plus les recevoir."),
				// Un cahier sans brouillard sur l'exercice ne retient aucune vente : ce qui reste à craindre est
				// une opération datée de l'exercice saisie plus tard, qu'un cahier clôturé refuse (`date.past`).
				\financialYear\ClosingLib::STATUS_WATCH => s("Validez le cahier jusqu'au {date} : une opération ajoutée plus tard avec une date de l'exercice n'entrerait plus au livre-journal des recettes {year}.", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE), 'year' => $year]),
			},
			'bankCashflow' => $isReclose
				? s("Après la refermeture, l'année {year} ne pourra plus recevoir leurs écritures, et les encaissements manqueront au livre-journal des recettes.", ['year' => $year])
				: s("Après la clôture, l'année {year} ne pourra plus recevoir leurs écritures, et les encaissements manqueront au livre-journal des recettes.", ['year' => $year]),

		};

	}

	/**
	 * Ce que le point vérifie, suivi de l'explication de l'écart quand une seule concerne les cahiers. Le détail d'un point
	 * s'affiche dans un paragraphe : deux explications suivent le leur, chacune dans le sien (`getCashLedgerExplanations()`).
	 */
	private static function getCashLedgerCheckDetail(array $check, FinancialYear $eFinancialYear): string {

		$h = s("Au {date}, vous devez retrouver le solde de chaque cahier de caisse sur son compte au grand livre.", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]);

		$causes = self::getCashLedgerCauses($check);

		if(count($causes) === 1) {
			$h .= ' '.$causes[0][1];
		}

		return $h;

	}

	/** Les deux explications, chacune sous le nom de ses cahiers. Vide quand une seule tient dans le détail du point. */
	public static function getCashLedgerExplanations(array $check): string {

		$causes = self::getCashLedgerCauses($check);

		if(count($causes) === 1) {
			return '';
		}

		$h = '';

		foreach($causes as [$accounts, $explanation]) {
			$h .= '<p>'.implode(' ', array_map(fn(array $account) => \cash\RegisterUi::getName($account['eRegister']), $accounts)).'<br />'.$explanation.'</p>';
		}

		return $h;

	}

	/**
	 * Où chercher l'écart, selon que le cahier est seul sur son compte ou non. Chaque explication ne s'affiche que si un
	 * cahier en écart la concerne.
	 *
	 * Seul sur son compte, le cahier s'en écarte d'abord par son solde initial. Après une clôture tenue dans OTF, le bilan
	 * d'ouverture est celui de cette clôture (PCG art. 112-2, C. com. art. L123-19 al. 3) : les à-nouveaux ne bougent pas,
	 * et la saisie refuse toute écriture sur le compte d'un cahier actif (`Operation::properties()`, étapes `register` et
	 * `registerOpening`). Le texte ne cite donc que les gestes ouverts, au conditionnel, et dit que d'autres causes
	 * existent : ramener le solde initial d'un cahier juste au grand livre effacerait des espèces réelles.
	 *
	 * Sur un compte partagé, le solde initial est compté des deux côtés et une écriture saisie à la main ne revient à aucun
	 * cahier (`RegisterLib::getCashAccountParts()`) : seules comptent les écritures importées. Une écriture supprimée
	 * ne laisse pas d'écart, sa ligne de caisse redevient à importer (`OperationLib::replaceAccountingHash()`).
	 *
	 * @return array<array{array, string}> les comptes en écart et leur explication
	 */
	private static function getCashLedgerCauses(array $check): array {

		$accountsShared = array_filter($check['accounts'], fn(array $account) => $account['isShared']);
		$accountsAlone = array_filter($check['accounts'], fn(array $account) => $account['isShared'] === FALSE);

		// Ce qui borne la suppression suivie d'un nouvel import, partout où le geste est cité : l'opération d'un cahier
		// désactivé n'est plus importée (`CashLib::whereForAccounting()`), et la contrepartie d'un virement entre cahiers
		// revient au compte noté sur l'opération
		$importAgain = s("Une écriture validée ou rattachée à une déclaration de TVA ne peut plus être supprimée. Gardez celle d'un cahier désactivé, car son opération ne peut plus être importée. Après un virement entre deux cahiers, vérifiez aussi le compte de l'autre cahier.");

		$details = [];

		if($accountsAlone !== []) {
			$details[] = [$accountsAlone, $check['isOpeningFromClosing']
				? s("Les à-nouveaux de cet exercice reprennent le bilan de clôture de l'exercice précédent et restent tels quels. Si le solde initial de votre cahier est faux, corrigez-le depuis le cahier. Si vous avez modifié une écriture importée, supprimez-la, puis importez de nouveau l'opération.").' '.$importAgain.' '.s("D'autres causes sont possibles, par exemple un solde resté sur un autre compte de caisse. Le solde initial d'un cahier juste doit rester tel quel.")
				: s("Le solde initial d'un cahier n'est pas importé en comptabilité. Au premier exercice tenu en comptabilité, vous reportez dans les à-nouveaux du compte ce que la caisse contenait le premier jour. Un solde initial daté en cours d'exercice n'entre pas dans les à-nouveaux, et son écriture dépend de l'origine des espèces.")];
		}

		if($accountsShared !== []) {
			$details[] = [$accountsShared, s("Quand un compte reçoit les écritures de plusieurs cahiers, seuls le solde initial et les écritures importées d'un cahier sont comptés pour lui au grand livre. Un écart apparaît quand vous changez le compte, le montant ou le sens d'une écriture importée. Supprimez cette écriture, puis importez de nouveau l'opération.").' '.$importAgain];
		}

		return $details;

	}

	/** Une phrase par cahier désactivé, avec le nombre de ses opérations validées que la comptabilité ne reprend pas. */
	private static function getCashInactiveCheckDetail(array $check): string {

		$h = '<ul class="financial-year-check-list">';

			foreach($check['cCashInactive'] as $eCash) {
				$h .= '<li>'.p(
					"Le cahier n°{id} {method} est désactivé et contient {value} opération validée qui n'est pas reprise en comptabilité.",
					"Le cahier n°{id} {method} est désactivé et contient {value} opérations validées qui ne sont pas reprises en comptabilité.",
					$eCash['operations'],
					['id' => $eCash['register']['id'], 'method' => \cash\RegisterUi::getBadge($eCash['register']), 'value' => \util\TextUi::number($eCash['operations'])]
				).'</li>';
			}

		$h .= '</ul>';

		$h .= '<p>'.s("Une opération validée d'un cahier désactivé reste dans le cahier, avec sa signature, et n'est plus importée en comptabilité.").'</p>';

		return $h;

	}

	/**
	 * L'explication du point de stock.
	 *
	 * Elle ne décrit plus les écritures à passer : l'écran d'inventaire les produit lui-même, et
	 * dicter la saisie manuelle enverrait l'utilisateur faire à la main ce qu'un bouton fait pour
	 * lui, avec le risque de doublonner les écritures.
	 *
	 * Sur un exercice en cours, elle dit quand la saisie s'ouvrira : le point est visible toute
	 * l'année, mais l'inventaire ne se compte pas avant son dernier jour.
	 */
	private static function getStockCheckDetail(array $check, bool $isOk, FinancialYear $eFinancialYear): ?string {

		$date = \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE);

		$later = ($check['canRecord'] ?? TRUE) ? '' : '<br /><i>'.s("Vous pourrez saisir vos stocks dès le lendemain du dernier jour de l'exercice.").'</i>';

		if($check['status'] === \financialYear\ClosingLib::STATUS_INFO) {

			return s("Semences, engrais, aliments du bétail, emballages, produits finis invendus : ce qui vous reste au {date} figure à votre bilan, au prix payé pour ce que vous avez acheté et au coût de production pour ce que vous avez produit. Si vous n'avez aucun stock, il n'y a rien à faire.", [
				'date' => $date,
			]).$later;

		}

		if($isOk) {
			return NULL;
		}

		return s("Votre bilan affiche encore le stock de l'an dernier. C'est à vous de le mettre à jour une fois par an, à la clôture. <br /><br /><u>Comment gérer vos stocks</u> ? Comptez au {date} ce que vous avez en réserve (semences, engrais, aliments du bétail, emballages, mais aussi vos produits finis invendus), puis chiffrez-le : au prix payé pour ce que vous avez acheté, au coût de production pour ce que vous avez produit. L'enregistrement de votre inventaire passe les écritures pour vous.", [
			'date' => $date,
		]).$later;

	}

	/**
	 * Le point ne paraît sur l'écran de clôture qu'une fois le délai de six mois dépassé : avant, un
	 * résultat en attente est l'état normal et c'est la synthèse qui le rappelle. Le libellé n'a
	 * donc à couvrir que le retard.
	 */
	private static function getResultAllocationCheckDetail(array $check, bool $isOk, FinancialYear $eFinancialYear): string {

		if($isOk) {

			// Conforme, le point se range dans la pile repliée : le détail n'est lu que par qui
			// l'ouvre, et il n'a alors qu'une chose à dire, où lire la décision.
			return s("Il a rejoint les comptes décidés par votre assemblée générale, et votre compte de résultat est soldé.");

		}

		// La saisie est fermée : le point informe au lieu de reprocher, puisqu'il n'y a plus rien à
		// faire depuis cet écran.
		if(($check['canRecord'] ?? TRUE) === FALSE) {

			return s("Le résultat de l'exercice précédent n'a jamais été affecté, et le bilan de clôture de cet exercice a déjà été réalisé : l'affectation ne peut plus s'y enregistrer.");

		}

		return s("Le résultat de l'exercice précédent n'est pas encore affecté, alors que votre assemblée générale devait en décider avant le {deadline}. Tant qu'il ne l'est pas, deux résultats apparaissent dans le bilan : celui de l'exercice {previous} et celui de l'exercice {current}.", [
			'deadline' => \util\DateUi::numeric($check['deadline'], \util\DateUi::DATE),
			'previous' => self::getYear($check['eFinancialYearPrevious']),
			'current' => self::getYear($eFinancialYear),
		]);

	}

	const CHECK_REQUESTED_ANCHOR = 'financial-year-check-requested';
	const CLOSE_BLOCK_ANCHOR = 'financial-year-close';

	/**
	 * L'écran de clôture ouvert sur le point qui a écrit ce groupe d'écritures, seul endroit où elles
	 * se corrigent. L'ancre se pose sur la carte de ce point, que le navigateur ou la navigation ajax
	 * amènent à l'écran.
	 */
	public static function urlCheckByHash(FinancialYear $eFinancialYear, string $hash): string {
		return \structure\StructureUi::urlConnected('/financialYear/:close').'&id='.$eFinancialYear['id'].'&hash='.urlencode($hash).'#'.self::CHECK_REQUESTED_ANCHOR;
	}

	/**
	 * Le même renvoi pour un point qui n'a pas encore écrit de groupe : il se demande par sa clé, et la pile
	 * où il est rangé, celle des points vérifiés comprise, s'ouvre de la même façon.
	 */
	public static function urlCheckByKey(FinancialYear $eFinancialYear, string $key): string {
		return \structure\StructureUi::urlConnected('/financialYear/:close').'&id='.$eFinancialYear['id'].'&check='.urlencode($key).'#'.self::CHECK_REQUESTED_ANCHOR;
	}

	/**
	 * Les écritures reprises d'un FEC ne bloquent pas la clôture. Quand elles sont seules déséquilibrées,
	 * le détail dit que la clôture ne juge que la balance ; quand d'autres bloquent, il dit combien de
	 * celles qu'ouvre le lien ne sont pas à corriger.
	 */
	private static function getUnbalancedOperationsDetail(array $check, bool $isOk): ?string {

		$definition = s("Dans un groupe déséquilibré, le total des débits ne correspond pas au total des crédits.");

		if($check['countFecImport'] === 0) {
			return $isOk ? NULL : $definition;
		}

		if($isOk) {
			return $definition.' '.s("Pour les écritures reprises de votre FEC, la clôture ne demande que l'équilibre de la balance de l'exercice.");
		}

		return $definition.' '.p("{value} écriture déséquilibrée reprise de votre FEC ne bloque pas la clôture.", "Les {value} écritures déséquilibrées reprises de votre FEC ne bloquent pas la clôture.", $check['countFecImport']);

	}

	/**
	 * Le nom du point qui constate les dettes mène à son tableau, où la facture se coche ou ouvre ses deux gestes. Ce
	 * point peut être replié, conforme une fois l'écriture des dettes passée, ou vérifié sans elle : le lien passe par
	 * le groupe de l'écriture quand il existe, comme le livre journal, sinon par la clé du point, et les deux ouvrent
	 * sa pile. Sans facture tracée décochée, le solde vient d'un règlement rapproché que l'exercice n'a pas importé, ou
	 * d'une déclaration déposée après l'écriture des dettes, que cette écriture n'a pas pu solder.
	 */
	private static function getVatUnpaidDeductedDetail(array $check, FinancialYear $eFinancialYear): string {

		$arguments = [
			'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
			'account' => \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS,
			'link' => '<a href="'.(($check['accrualHash'] === NULL)
				? self::urlCheckByKey($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL)
				: self::urlCheckByHash($eFinancialYear, $check['accrualHash'])).'">',
		];

		if($check['count'] === 0) {
			return s("Au {date}, le compte {account} a un solde créditeur, et toutes les factures d'achat de « <link>Constater vos dettes et créances au {date}</link> » sont déjà cochées ou réglées. Importez les règlements rapprochés de l'exercice, puis reprenez les écritures de clôture.", $arguments);
		}

		return p(
			"Au {date}, le compte {account} a un solde créditeur. Une déclaration a déjà déduit cette TVA sur une facture d'achat qui n'a ni règlement enregistré ni dette constatée à cette date. Dans « <link>Constater vos dettes et créances au {date}</link> », cochez-la si elle était encore due, sinon rapprochez son règlement ou enregistrez son avoir.",
			"Au {date}, le compte {account} a un solde créditeur. Vos déclarations ont déjà déduit cette TVA sur {value} factures d'achat qui n'ont ni règlement enregistré ni dette constatée à cette date. Dans « <link>Constater vos dettes et créances au {date}</link> », cochez celles qui étaient encore dues, et pour les autres rapprochez leur règlement ou enregistrez leur avoir.",
			$check['count'],
			$arguments
		);

	}

	/** « 2,1 %, 5,5 %, 10 % ou 20 % » */
	private static function getVatRateList(array $vatRates): string {

		$vatRatesShown = array_map(fn(float $vatRate) => \util\TextUi::pc($vatRate, 2), $vatRates);

		return s("{list} ou {last}", ['last' => array_pop($vatRatesShown), 'list' => implode(', ', $vatRatesShown)]);

	}

	/** Le libellé du bouton, quand le point mène quelque part. */
	public static function getCheckUrlLabel(array $check, FinancialYear $eFinancialYear): ?string {

		return match($check['key']) {

			'previousFinancialYear' => $eFinancialYear->isCashReceipts() ? s("Voir l'année") : s("Voir l'exercice"),
			'nextAccounting' => s("Modifier l'exercice {year}", ['year' => self::getYear($check['eFinancialYearNext'])]),
			'document', 'unbalancedOperations', 'vatRate' => s("Voir ces écritures"),
			'bankCashflow' => match($check['cImportWaiting']->count()) {
				0 => s("Voir ces opérations"),
				1 => s("Terminer l'import"),
				default => s("Terminer les imports"),
			},
			// Au livre des recettes, ces deux points mènent au livre journal, pas au grand livre
			'waitingAccount', 'internalAccount' => $eFinancialYear->isCashReceipts() ? s("Voir ces écritures") : s("Voir le grand livre"),
			'loanDebit', 'thirdPartyOther', 'cashCredit' => s("Voir le grand livre"),
			// La clôture renvoie au grand livre du compte, la refermeture à sa balance.
			'membersAccount' => ($check['isReclose'] ?? FALSE) ? s("Voir la balance") : s("Voir le grand livre"),
			'cash' => $check['cCashToImport']->notEmpty()
				? ($eFinancialYear->isCashReceipts() ? s("Importer dans le livre") : s("Importer en comptabilité"))
				: s("Voir les cahiers de caisse"),
			'cashHigh' => s("Voir le grand livre"),
			'accrualImport' => s("Importer en comptabilité"),
			\financialYear\ClosingSelfConsumptionLib::CHECK => $check['selfConsumption']['isValueComplete'] ? s("Indiquer la TVA à rendre") : s("Saisir la valeur"),
			'balance' => s("Voir la balance"),
			'ownerAccount' => s("Voir les écritures"),
			'debtBeyondOneYear', 'equityHalfCapital' => s("Voir le bilan"),
			'assetBrut', 'grantBrut', 'assetAmortization', 'assetStarted', 'assetInProgress', 'assetOnRegister' => s("Voir les immobilisations"),
			'disposalProduct' => s("Voir les immobilisations"),
			'stock' => $check['status'] === \financialYear\ClosingLib::STATUS_OK ? s("Revoir l'inventaire") : s("Saisir l'inventaire"),
			// « Voir » et non « Revoir » : une affectation passée ne se remodifie plus depuis son écran,
			// qui l'affiche alors en lecture seule (ResultAllocationUi::getRecorded()).
			'resultAllocation' => $check['status'] === \financialYear\ClosingLib::STATUS_OK ? s("Voir l'affectation") : s("Affecter le résultat"),

			default => NULL,

		};

	}


	public function __construct() {

		\Asset::js('financialYear', 'financialYear.js');
		\Asset::css('financialYear', 'financialYear.css');
		\Asset::css('company', 'company.css');

	}

	public function getCloseTitle(\structure\Structure $eStructure, FinancialYear $eFinancialYear, bool $isReviewOpen = FALSE, ?string $question = NULL): string {

		return \main\DesignUi::getPageHeader(
			$eFinancialYear->isCashReceipts() ?
				s("Clôturer l'année {year}", ['year' => self::getYear($eFinancialYear)]) :
				s("Clôturer l'exercice comptable {year}", ['year' => self::getYear($eFinancialYear)]),
			back: ($question === NULL) ? \structure\StructureUi::urlOverview($eStructure, eFinancialYear: $eFinancialYear) : ReviewUi::urlBack($eStructure, $eFinancialYear, $question),
			// Venu d'une question de la revue, le retour y mène déjà : le bouton ferait doublon.
			tools: ($isReviewOpen and $question === NULL) ? ReviewUi::getEntry($eStructure, $eFinancialYear) : ''
		);

	}

	public function getRecloseTitle(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {

		return \main\DesignUi::getPageHeader(
			s("Refermer l'exercice comptable {year}", ['year' => self::getYear($eFinancialYear)]),
			back: \structure\StructureUi::urlOverview($eStructure, eFinancialYear: $eFinancialYear)
		);

	}

	public function getOpenTitle(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {

		return \main\DesignUi::getPageHeader(
			s("Ouvrir l'exercice comptable {year}", ['year' => self::getYear($eFinancialYear)]),
			back: \structure\StructureUi::urlOverview($eStructure, eFinancialYear: $eFinancialYear)
		);

	}

	public function createForm(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {

		$form = new \util\FormUi();

		$h = '';

		if(GET('message') === 'FinancialYear::toCreate') {
			$h .= \main\DesignUi::getCallout('info', $eStructure['eFinancialYear']->isCashReceipts() ?
				s("Avant de démarrer, votre structure a besoin d'une première année. Vous pouvez la créer dès maintenant !") :
				s("Avant de démarrer, votre structure a besoin d'un premier exercice comptable. Vous pouvez le créer dès maintenant !"));
		}

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/:doCreate'), ['id' => 'account-financialYear-create', 'autocomplete' => 'off']);

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('origin', GET('origin'));

			$h .= $form->dynamicGroups($eFinancialYear, [
				'startDate*', 'endDate*', 'taxSystem*', 'plan*', 'accountingMode', 'accountingType', 'legalCategory*', 'gaecFormat*', 'associates', 'incomeTax*'
			], [
				'taxSystem*' => function($d) use($eFinancialYear) {
					$d->values = self::getTaxSystemRadios($eFinancialYear);
					// `enum` liste les choix, `values` n'en porte que les libellés : un régime retiré des libellés le serait sans lui
					$d->enum = array_keys($d->values);
					$d->labelAfter = $this->getTaxSystemProposal($eFinancialYear);
				},
				'accountingMode' => function($d) use($eFinancialYear) {
					$d->after = $this->getAccountingModeAfterCashReceipts($eFinancialYear);
				},
			]);

			$h .= $form->group(
				content: $form->submit($eStructure['eFinancialYear']->isCashReceipts() ? s("Créer l'année") : s("Créer l'exercice"))
			);

		$h .= $form->close();

		return $h;

	}

	/**
	 * Les régimes à cocher. Les réels hors bénéfice agricole n'y paraissent que pour les structures de leur liste, et
	 * pour l'exercice qui porte déjà l'un d'eux (`FinancialYear::acceptTaxSystemGeneral()`) : le réel simplifié et le
	 * réel normal paraissent alors deux fois, et les deux du bénéfice agricole le disent sous leur libellé. Les
	 * libellés du describer restent nus, parce qu'ils entrent aussi dans des phrases.
	 */
	public static function getTaxSystemRadios(FinancialYear $eFinancialYear): array {

		$values = self::p('taxSystem')->values;

		foreach(FinancialYear::REAL_GENERAL as $taxSystem) {
			if($eFinancialYear->acceptTaxSystemGeneral($taxSystem) === FALSE) {
				unset($values[$taxSystem]);
			}
		}

		if(array_intersect(FinancialYear::REAL_GENERAL, array_keys($values)) !== []) {
			foreach([FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL] as $taxSystem) {
				$values[$taxSystem] .= '<div class="util-annotation">'.s("Bénéfice agricole").'</div>';
			}
		}

		return $values;

	}

	/**
	 * La phrase qui dit, sous le libellé du régime, ce que la moyenne des encaissements donne
	 * (`FinancialYearLib::proposeTaxSystem()`) : aucun régime n'est alors coché, le choix reste à faire.
	 * Elle conseille sans affirmer : la moyenne ignore ce que Ouvretaferme ne connaît pas, l'abattement de
	 * certains élevages comme les autres exploitations d'un entrepreneur individuel (décidé le 2026-11-08).
	 * À une EARL, elle dit en plus la condition de l'associé unique (CGI, art. 69 D), que le produit ne connaît pas
	 * (décidé le 2026-11-13).
	 */
	private function getTaxSystemProposal(FinancialYear $eFinancialYear): string {

		$proposal = $eFinancialYear['taxSystemProposal'];

		if($proposal === NULL) {
			return '';
		}

		$values = ['year' => $proposal['threshold']['year']];

		$text = match($proposal['taxSystem']) {
			FinancialYear::BA_REEL_SIMPLIFIE => $proposal['isProvisional'] ?
				s("D'après vos recettes à ce jour, votre structure devrait passer au réel simplifié en {year}.", $values) :
				s("D'après vos recettes, votre structure devrait passer au réel simplifié en {year}.", $values),
			FinancialYear::MICRO_BA => $proposal['isProvisional'] ?
				s("D'après vos recettes à ce jour, votre structure pourrait revenir au micro-BA en {year}, sauf si vous avez opté auprès des impôts pour rester au réel.", $values) :
				s("D'après vos recettes, votre structure pourrait revenir au micro-BA en {year}, sauf si vous avez opté auprès des impôts pour rester au réel.", $values),
		};

		if($proposal['taxSystem'] === FinancialYear::MICRO_BA and $eFinancialYear->isEarl()) {
			$text .= ' '.s("Une EARL n'a droit au micro-BA que si son associé unique est une personne physique qui la dirige.");
		}

		return \util\FormUi::info($text);

	}

	public function create(\structure\Structure $eStructure, FinancialYear $eFinancialYear): \Panel {

		return new \Panel(
			id: 'panel-account-financialYear-create',
			title: $eStructure['eFinancialYear']->isCashReceipts() ? s("Ajouter une année") : s("Créer un exercice comptable"),
			body: new FinancialYearUi()->createForm($eStructure, $eFinancialYear),
		);
	}

	/**
	 * La refermeture, dans la même forme que la clôture : le verdict d'abord, la liste des points
	 * ensuite, l'action à portée en permanence. C'est le même travail, il se présente pareil.
	 */
	public function reclose(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $checks, array $summary): string {

		$form = new \util\FormUi();
		$isBlocked = ($summary['blocking'] > 0);

		$submit = $form->submit(s("Refermer l'exercice comptable {year}", ['year' => self::getYear($eFinancialYear)]), [
			'class' => 'btn btn-lg btn-primary'.($isBlocked ? ' disabled' : ''),
			'data-waiter' => s("Refermeture en cours..."),
			...($isBlocked ? ['disabled' => 'disabled'] : [])
		]);

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/:doReclose'), ['id' => 'account-financialYear-reclose', 'autocomplete' => 'off']);

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('id', $eFinancialYear['id']);

			$h .= $this->closeVerdict($eFinancialYear, $summary, $submit);

			$h .= $this->closeChecks($eStructure, $eFinancialYear, $checks, $summary, withPhases: FALSE);

			$h .= '<div class="mt-2">';
				$h .= \main\DesignUi::getWeigh(
					'info',
					'lock',
					s("Refermer l'exercice comptable {year}", ['year' => self::getYear($eFinancialYear)]),
					NULL,
					[
						['icon' => 'lock', 'text' => s("<b>L'exercice {year}</b> sera de nouveau fermé à la saisie.", ['year' => self::getYear($eFinancialYear)])],
						['icon' => 'pencil', 'text' => s("<b>La refermeture</b> n'enregistrera aucune écriture, contrairement à la clôture. Les écritures nécessaires à la bonne clôture de l'exercice {year} resteront à votre charge.", ['year' => self::getYear($eFinancialYear)])]
					],
					[],
					TRUE
				);

				$h .= $submit;
			$h .= '</div>';

		$h .= $form->close();

		return $h;

	}

	public function getCloseCashReceiptsTitle(\structure\Structure $eStructure, FinancialYear $eFinancialYear, bool $isReclose): string {

		return \main\DesignUi::getPageHeader(
			self::getCloseCashReceiptsLabel($eFinancialYear, $isReclose),
			back: \structure\StructureUi::urlOverview($eStructure, eFinancialYear: $eFinancialYear)
		);

	}

	private static function getCloseCashReceiptsLabel(FinancialYear $eFinancialYear, bool $isReclose): string {

		return $isReclose
			? s("Refermer l'année {year}", ['year' => self::getYear($eFinancialYear)])
			: s("Clôturer l'année {year}", ['year' => self::getYear($eFinancialYear)]);

	}

	/**
	 * La clôture au livre des recettes, et sa refermeture : le verdict, les points restants en cartes,
	 * puis la pesée de ce que la clôture rend définitif. La pesée tient lieu de confirmation, et le
	 * bouton n'est que sous elle : placé dans le verdict, il permettrait de clôturer sans l'avoir lue.
	 *
	 * @param array<int, FinancialYear> $bookYears Chaque année du livre-journal que l'exercice porte, et l'exercice ouvert qui la gardera provisoire
	 */
	public function closeCashReceipts(\structure\Structure $eStructure, FinancialYear $eFinancialYear, bool $isReclose, array $checks, array $summary, bool $hasVat, array $bookYears, bool $hasCashArchive, bool $hasSellingArchive, array $closeLock = []): string {

		$form = new \util\FormUi();
		$year = self::getYear($eFinancialYear);

		$h = $form->openAjax(\structure\StructureUi::urlConnected($isReclose ? '/financialYear/:doReclose' : '/financialYear/:doClose'), ['id' => 'account-financialYear-close', 'autocomplete' => 'off']);

			$h .= $form->hidden('structure', $eStructure);
			$h .= $form->hidden('id', $eFinancialYear);

			// Les points restants ont été montrés : doReclose referme malgré eux.
			if($isReclose) {
				$h .= $form->hidden('confirmed', 1);
			}

			$h .= $this->closeVerdict($eFinancialYear, $summary, '');

			$h .= $this->closeChecks($eStructure, $eFinancialYear, $checks, $summary, withPhases: FALSE);

			// Un refus ne laisse rien à peser : il n'y a que la refermeture pour en montrer un, l'écran de
			// clôture revenant à la synthèse dès qu'un refus tient.
			if($summary['blocking'] === 0) {

				$consequences = [
					['icon' => '123', 'text' => s("<b>Vos recettes et vos dépenses de {year}</b> recevront leur numéro définitif et ne pourront plus être modifiées.", ['year' => $year])],
				];

				if($hasVat) {
					$consequences[] = ['icon' => 'receipt', 'text' => s("<b>Les déclarations de TVA de {year}</b> ne pourront plus être modifiées.", ['year' => $year])];
				}

				foreach($bookYears as $bookYear => $eFinancialYearOpen) {

					$consequences[] = ['icon' => 'journal-text', 'text' => $eFinancialYearOpen->empty()
						? s("<b>Le livre-journal des recettes {year}</b> deviendra définitif.", ['year' => $bookYear])
						: s("<b>Le livre-journal des recettes {year}</b> restera provisoire jusqu'à la clôture de l'année {next}.", ['year' => $bookYear, 'next' => self::getYear($eFinancialYearOpen)])
					];

				}

				$hasArchive = ($hasCashArchive or $hasSellingArchive);

				if($isReclose) {

					if($hasArchive) {
						$consequences[] = ['icon' => 'archive', 'text' => s("<b>De nouvelles archives de caisse et de ventes</b> seront produites, celles de la première clôture restent telles quelles.")];
					}

				} else {

					$consequences[] = ['icon' => 'archive', 'text' => $hasArchive
						? s("<b>Les archives de clôture, de caisse et de ventes</b> de {year} seront produites.", ['year' => $year])
						: s("<b>L'archive de clôture</b> de {year} sera produite.", ['year' => $year])
					];

				}

				$h .= '<div class="mt-2">';

					if($closeLock !== []) {
						$h .= $this->closeLocked($eStructure, $closeLock);
					} else {

						$h .= \main\DesignUi::getWeigh('info', 'lock', self::getCloseCashReceiptsLabel($eFinancialYear, $isReclose), NULL, $consequences, [], FALSE);

						$h .= $form->submit(self::getCloseCashReceiptsLabel($eFinancialYear, $isReclose), [
							'class' => 'btn btn-lg btn-primary',
							'data-waiter' => $isReclose ? s("Refermeture en cours...") : s("Clôture en cours..."),
						]);

					}

				$h .= '</div>';

			}

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le geste de clôture que l'offre tenue n'ouvre pas, pendant un essai (planche de l'essai, voile X, arbitrée le
	 * 14/11/2026) : le voile de DesignUi::getLocked(), à la place de la pesée et du bouton.
	 */
	protected function closeLocked(\structure\Structure $eStructure, array $closeLock): string {

		return implode('', \structure\StructureUi::getObserverEntries(
			'getFeatureLockEntries',
			$eStructure,
			\structure\Structure::FEATURE_CLOSING,
			$closeLock,
			fn(?string $offer, bool $trial = FALSE) => $trial ?
				s("Elle n'est pas comprise dans votre essai et s'ouvre avec la souscription à l'offre {offer}.", ['offer' => $offer]) :
				s("Elle s'ouvre avec la souscription à l'offre {offer}.", ['offer' => $offer])
		));

	}

	/** Pendant de la liste de getPropertiesUpdate() : la tenue se fige avec la première écriture. */
	private function getAccountingModeLock(FinancialYear $eFinancialYear): string {

		return \util\FormUi::info($eFinancialYear->isCashReceipts()
			? s("La tenue des comptes ne peut plus être modifiée une fois des recettes ou des dépenses enregistrées. Vous pourrez la choisir à nouveau à la création de l'année suivante.")
			: s("La tenue des comptes ne peut plus être modifiée une fois des écritures enregistrées."));

	}

	/**
	 * Après un livre des recettes, ce que demande le plan comptable : le livre n'a pas de bilan, et
	 * l'exercice s'ouvre donc sur un bilan d'ouverture à dresser.
	 */
	private function getAccountingModeAfterCashReceipts(FinancialYear $eFinancialYear): ?string {

		if($eFinancialYear['eFinancialYearPrevious']->isCashReceipts() === FALSE) {
			return NULL;
		}

		return \util\FormUi::info(s("Si vous choisissez une comptabilité selon le plan comptable, l'exercice {year} s'ouvrira par un bilan d'ouverture, qui reprend ce que votre structure possède et doit au {date}.", [
			'year' => self::getYear($eFinancialYear),
			'date' => \util\DateUi::numeric($eFinancialYear['startDate']),
		]));

	}

	private function getDatesLock(string $lock): ?string {

		$text = match($lock) {
			FinancialYear::DATES_LOCK_OPERATION => NULL,
			FinancialYear::DATES_LOCK_CLOSING => s("Les dates ne sont plus modifiables car des éléments de clôture sont enregistrés pour cet exercice."),
			FinancialYear::DATES_LOCK_VAT => s("Les dates ne sont plus modifiables car une déclaration ou une option de TVA est enregistrée pour cet exercice."),
			FinancialYear::DATES_LOCK_ASSET => s("Les dates ne sont plus modifiables car des amortissements ou des dépréciations d'immobilisations sont enregistrés pour cet exercice."),
			FinancialYear::DATES_LOCK_IMPORT => s("Les dates ne sont plus modifiables car un import de fichier FEC est en cours sur cet exercice."),
			FinancialYear::DATES_LOCK_CASH_RECEIPTS => s("Les dates suivent l'année civile car l'exercice est tenu au livre des recettes."),
		};

		return $text === NULL ? NULL : \util\FormUi::info($text);

	}

	public function update(\structure\Structure $eStructure, FinancialYear $eFinancialYear): \Panel {

		$form = new \util\FormUi();

		$h = '';

		if($eFinancialYear->isClosed()) {
			$h .= '<div class="util-block-info">';
				$h .= '<h4>'.s("Attention").'</h4>';
				$h .= $eFinancialYear->isCashReceipts() ?
					s("Certains paramètres ne sont plus modifiables car l'année est clôturée.") :
					s("Certains paramètres ne sont plus modifiables car l'exercice est clos.");
			$h .= '</div>';
		} else if($eFinancialYear['nOperation'] > 0) {
			$h .= '<div class="util-block-info">';
				$h .= '<h4>'.s("Attention").'</h4>';
				$h .= $eFinancialYear->isCashReceipts() ?
					s("Certains paramètres ne sont plus modifiables car des recettes ou des dépenses sont déjà enregistrées pour cette année.") :
					s("Certains paramètres ne sont plus modifiables car il y a des écritures comptables enregistrées pour cet exercice.");
			$h .= '</div>';
		}

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/:doUpdate'), ['id' => 'account-financialYear-update', 'autocomplete' => 'off']);

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('id', $eFinancialYear['id']);

			$h .= $form->dynamicGroups($eFinancialYear, ['startDate*', 'endDate*', 'taxSystem*', 'plan', 'accountingMode', 'accountingType', 'legalCategory*', 'gaecFormat*', 'associates', 'incomeTax*'], [
				'startDate*' => function($d) use($form, $eFinancialYear) {
					if($eFinancialYear['datesLock'] !== NULL) {
						$d->attributes['disabled'] = 'disabled';
					} else if($eFinancialYear['eFinancialYearPrevious']->notEmpty()) {
						// Un champ désactivé n'est pas posté, et les deux dates se construisent ensemble
						$d->attributes['disabled'] = 'disabled';
						$d->after = $form->hidden('startDate', $eFinancialYear['startDate']).\util\FormUi::info($eFinancialYear->isCashReceipts() ? s("Le début suit la fin de l'année précédente.") : s("Le début suit la fin de l'exercice précédent."));
					}
				},
				'endDate*' => function($d) use($form, $eFinancialYear) {
					if($eFinancialYear['datesLock'] !== NULL) {
						$d->attributes['disabled'] = 'disabled';
						$d->after = $this->getDatesLock($eFinancialYear['datesLock']);
					} else if($eFinancialYear['eFinancialYearNext']->notEmpty()) {
						$d->attributes['disabled'] = 'disabled';
						$d->after = $form->hidden('endDate', $eFinancialYear['endDate']).\util\FormUi::info($eFinancialYear->isCashReceipts() ? s("La fin précède le début de l'année suivante.") : s("La fin précède le début de l'exercice suivant."));
					}
				},
				'taxSystem*' => function($d) use($form, $eFinancialYear) {
					$d->values = self::getTaxSystemRadios($eFinancialYear);
					// `enum` liste les choix, `values` n'en porte que les libellés : un régime retiré des libellés le serait sans lui
					$d->enum = array_keys($d->values);
					if($eFinancialYear->isClosed()) {
						$d->attributes['disabled'] = 'disabled';
					} else if($eFinancialYear->acceptUpdateTaxSystem() === FALSE) {

						// Pendant de taxSystem.operations : avec des écritures, seuls les autres réels restent à choisir. Le
						// champ entier désactivé poste encore le régime coché, que taxSystem, toujours construit, attend.
						$real = [FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL, ...FinancialYear::REAL_GENERAL];

						if(in_array($eFinancialYear['taxSystem'], $real, TRUE)) {
							$d->attributes['callbackRadioAttributes'] = fn($option, $key) => in_array($key, $real, TRUE) ? [] : ['disabled' => 'disabled'];
						} else {
							$d->attributes['disabled'] = 'disabled';
						}

					}
					// Pendant de taxSystem.check : un régime réel impose une comptabilité complète,
					// que le mode ne peut plus devenir une fois des écritures enregistrées. C'est
					// `enum` qui liste les choix, `values` n'en porte que les libellés.
					if($eFinancialYear->isCashReceipts()) {
						$d->enum = [FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE];
					}
					// Corriger le régime d'un réel à l'autre ne touche pas aux déclarations de TVA déjà déposées
					// (`acceptTaxSystemChange()`) : elles restent celles du régime d'avant
					if(
						$eFinancialYear['hasVatDeclared'] and
						$eFinancialYear->isClosed() === FALSE and
						in_array($eFinancialYear['taxSystem'], [FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL, ...FinancialYear::REAL_GENERAL], TRUE)
					) {
						$d->after = \util\FormUi::info(s("Corriger le régime ne change pas les déclarations de TVA déjà déposées pour cet exercice."));
					}
				},
				'plan' => function($d) use($form, $eFinancialYear) {
					if($eFinancialYear->isClosed() or $eFinancialYear['nOperation'] > 0) {
						$d->attributes['disabled'] = 'disabled';
						$d->after = \util\FormUi::info(s("Le plan comptable ne peut plus être modifié une fois des écritures enregistrées."));
					} else {
						$d->after = \util\FormUi::info(s("Changer de plan remplace les comptes du plan. Les comptes que vous avez créés sont conservés."));
					}
				},
				// Une année clôturée n'a que le bandeau du haut : la raison vaut pour l'année encore en cours.
				'accountingMode' => function($d) use($form, $eFinancialYear) {
					if($eFinancialYear->isClosed() or $eFinancialYear['nOperation'] > 0) {
						$d->attributes['callbackRadioAttributes'] = fn() => ['disabled' => 'disabled'];
					}
					if($eFinancialYear->isClosed() === FALSE and $eFinancialYear['nOperation'] > 0) {
						$d->after = $this->getAccountingModeLock($eFinancialYear);
					} else if($eFinancialYear->isClosed() === FALSE) {
						$d->after = $this->getAccountingModeAfterCashReceipts($eFinancialYear);
					}
				},
				'accountingType' => function($d) use($form, $eFinancialYear) {
					if($eFinancialYear->isClosed() or $eFinancialYear['nOperation'] > 0) {
						$d->attributes['callbackRadioAttributes'] = fn() => ['disabled' => 'disabled'];
					}
					if($eFinancialYear->isClosed() === FALSE and $eFinancialYear['nOperation'] > 0) {
						$d->after = $this->getAccountingModeLock($eFinancialYear);
					}
				},
				'legalCategory*' => function($d) use($form, $eFinancialYear) {
					if($eFinancialYear->isClosed()) {
						$d->attributes['disabled'] = 'disabled';
					}
				},
			]);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-account-financialYear-update',
			title: $eFinancialYear->isCashReceipts() ? s("Modifier l'année") : s("Modifier un exercice comptable"),
			body: $h
		);

	}

	/**
	 * Le formulaire qu'un régime de TVA dépose dans son cas ordinaire, pour nommer l'option du
	 * panneau : « Simplifié agricole · CA12A ».
	 *
	 * Le simplifié agricole passe à la CA3 s'il est déclaré au mois ou au trimestre sur option
	 * (DeclarationLib::getCerfa()), ce que le choix de la fréquence dit juste en dessous ; le
	 * formulaire réellement servi est celui qu'affiche l'onglet Général, jamais celui-ci.
	 */
	private const VAT_SYSTEM_CERFA = [
		FinancialYear::SIMPLIFIE_AGRICOLE => \vat\Declaration::CA12A,
		FinancialYear::REEL_SIMPLIFIE => \vat\Declaration::CA12,
		FinancialYear::REEL_NORMAL => \vat\Declaration::CA3,
	];

	/**
	 * Le régime de TVA de l'exercice et sa fréquence de déclaration, seuls champs du panneau.
	 *
	 * Ouvert par la carte du bloc des déclarations et par le menu de l'écran de TVA. Les valeurs
	 * arrivent proposées (FinancialYearLib::prepareVatForNext()) et l'utilisateur les confirme : ce
	 * sont elles qui découpent les périodes à déclarer.
	 */
	public function updateVat(\structure\Structure $eStructure, FinancialYear $eFinancialYear): \Panel {

		$form = new \util\FormUi();

		// La question est « cet exercice avait-il ses valeurs quand on l'a chargé », et l'élément ne
		// peut plus y répondre : prepareVatForNext() vient d'y poser la proposition, et il les porte
		// toutes les deux dans les deux cas. C'est eOld, la copie que la page prend avant d'y
		// toucher, qui garde l'état d'origine.
		$eFinancialYear->expects(['eOld']);

		$hasVatSettings = $eFinancialYear['eOld']->hasVatSettings();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/:doUpdateVat', $eStructure), [
			'id' => 'account-financialYear-updateVat',
			'autocomplete' => 'off',
			// Le régime fiscal n'est pas un champ du panneau, et c'est lui qui commande les régimes
			// de TVA permis : le JS le lit ici plutôt que dans un champ qui n'existe pas.
			'data-tax-system' => $eFinancialYear['taxSystem'],
			// Au rendu comme au changement : sans cet appel, les fréquences que le régime proposé
			// n'admet pas restent affichées et cochables jusqu'à la première interaction.
			'onrender' => 'FinancialYear.changeVatSystem(this)',
			// L'option de la déclaration annuelle ne se pose pas sur un exercice qui tient dans une année
			// civile close au 31 décembre : les dates ne sont pas un champ du panneau non plus
			'data-vat-option-financial-year' => $eFinancialYear->isWithinCivilYear() ? '0' : '1',
		]);

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('id', $eFinancialYear['id']);

			$h .= $form->dynamicGroups($eFinancialYear, ['vatSystem*', 'vatFrequency*'], [
				'vatSystem*' => function($d) use($eFinancialYear) {

					foreach($d->values as $vatSystem => $label) {

						$label .= ' <span class="color-muted">'.\vat\DeclarationUi::p('cerfa')->values[self::VAT_SYSTEM_CERFA[$vatSystem]].'</span>';

						$reason = self::getVatSystemReason($eFinancialYear, $vatSystem);

						$d->values[$vatSystem] = ($reason === NULL)
							? $label
							: \util\FormUi::radioOption($label, $reason);

					}

					$d->attributes['callbackRadioAttributes'] = fn($option, $key) => (self::getVatSystemReason($eFinancialYear, $key) === NULL) ? [] : ['disabled' => 'disabled'];
					$d->after = self::getVatSystemNote($eFinancialYear);

				},
				'vatFrequency*' => function($d) use($eStructure, $eFinancialYear) {

					// Autant de colonnes que d'options rendues : c'est FinancialYear.changeVatSystem()
					// qui resserre la grille sur celles que le régime coché admet, au rendu comme au
					// changement. La poser d'emblée à ce nombre-là laisserait une colonne vide le
					// temps que le JS passe.
					$d->attributes['columns'] = count(FinancialYear::model()->getPropertyEnum('vatFrequency'));

					foreach($d->values as $vatFrequency => $label) {

						$reason = self::getVatFrequencyReason($eFinancialYear, $vatFrequency);

						$d->values[$vatFrequency] = ($reason === NULL)
							? $label
							: \util\FormUi::radioOption($label, $reason);

					}

					// Chaque fréquence porte les régimes qui l'admettent : FinancialYear.changeVatSystem()
					// masque les autres sans avoir à réécrire la matrice en JS.
					$d->after = self::getVatFrequencyNote($eStructure, $eFinancialYear);

					$d->attributes['callbackRadioAttributes'] = function($option, $key) use($eFinancialYear) {

						$vatSystems = array_filter(
							FinancialYear::model()->getPropertyEnum('vatSystem'),
							fn($vatSystem) => in_array($key, FinancialYear::getVatFrequencies($vatSystem), TRUE)
						);

						$attributes = ['data-vat-systems' => join(' ', $vatSystems)];

						if(self::getVatFrequencyReason($eFinancialYear, $key) !== NULL) {
							$attributes['disabled'] = 'disabled';
						}

						return $attributes;

					};

				},
			]);

			$h .= $form->dynamicGroup($eFinancialYear, 'vatOptionFinancialYear*', function($d) use($eFinancialYear) {

				foreach($d->values as $vatOptionFinancialYear => $label) {

					$reason = self::getVatOptionFinancialYearReason($eFinancialYear, (bool)$vatOptionFinancialYear);

					if($reason !== NULL) {
						$d->values[$vatOptionFinancialYear] = \util\FormUi::radioOption($label, $reason);
					} else if($vatOptionFinancialYear === 1) {
						$d->values[$vatOptionFinancialYear] = $label.' <span class="color-muted">'.s("{from} à {to}", [
							'from' => \util\DateUi::getMonthName((int)mb_substr($eFinancialYear['startDate'], 5, 2)),
							'to' => \util\DateUi::getMonthName((int)mb_substr($eFinancialYear['endDate'], 5, 2)),
						]).'</span>';
					}

				}

				$d->attributes['callbackRadioAttributes'] = fn($option, $key) => (self::getVatOptionFinancialYearReason($eFinancialYear, (bool)$key) === NULL) ? [] : ['disabled' => 'disabled'];
				$d->after = self::getVatOptionFinancialYearNote($eFinancialYear);

			});

			$h .= $form->dynamicGroup($eFinancialYear, 'vatOptionDate');

			$h .= $form->group(
				// Même partage que le titre : depuis le menu, on ne va pas ouvrir de déclaration
				content: $form->submit($hasVatSettings ? s("Enregistrer") : s("Enregistrer et ouvrir ma déclaration"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-account-financialYear-updateVat',
			// Le même panneau sert deux portes : la carte, qui pose les valeurs, et le menu, qui les
			// change. Un exercice déjà réglé n'ouvre aucune première déclaration.
			title: $hasVatSettings
				? s("Modifier le régime et la fréquence de TVA")
				: s("Ouvrir ma première déclaration"),
			subTitle: $eFinancialYear->isCashReceipts()
				? s("Année {value}", self::getUnbreakableLabel($eFinancialYear))
				: s("Exercice {value}", self::getUnbreakableLabel($eFinancialYear)),
			body: $h
		);

	}

	/**
	 * Pourquoi ce régime de TVA n'est pas ouvert à cet exercice, NULL quand il l'est.
	 *
	 * L'option reste listée et porte sa raison : celui qui cherche le régime qu'il croyait avoir
	 * apprend pourquoi il ne l'a pas, au lieu de le chercher dans une liste où il manque.
	 *
	 * « Pour la TVA » ouvre les deux phrases agricoles : le régime fiscal et le régime de TVA sont
	 * deux plans distincts, et la question posée en recette (« je ne peux pas être au réel ? »)
	 * venait de leur confusion. Le réel normal ajoute la route à suivre, la CA3 s'obtenant au
	 * simplifié agricole par une fréquence mensuelle ou trimestrielle, choisie au champ d'en dessous.
	 */
	private static function getVatSystemReason(FinancialYear $eFinancialYear, string $vatSystem): ?string {

		if(in_array($vatSystem, FinancialYear::getVatSystems($eFinancialYear['taxSystem']), TRUE) === FALSE) {

			return match($vatSystem) {
				FinancialYear::SIMPLIFIE_AGRICOLE => s("Réservé aux activités agricoles."),
				FinancialYear::REEL_NORMAL => s("Pour la TVA, une activité agricole relève du simplifié agricole, quel que soit son régime fiscal. Vos CA3 s'obtiennent en choisissant une fréquence mensuelle ou trimestrielle."),
				FinancialYear::REEL_SIMPLIFIE => s("Pour la TVA, une activité agricole relève du simplifié agricole, quel que soit son régime fiscal."),
			};

		}

		if($vatSystem === FinancialYear::REEL_SIMPLIFIE and FinancialYear::acceptsSimplifiedVat($eFinancialYear['startDate']) === FALSE) {
			return s("Supprimé pour les exercices ouverts après le {date}", ['date' => \util\DateUi::numeric(\vat\VatSetting::SIMPLIFIED_END)]);
		}

		return NULL;

	}

	/**
	 * Pourquoi cette fréquence n'est pas ouverte à cet exercice, NULL quand elle l'est : une déclaration
	 * déposée que la fréquence découperait, ou une déclaration rouverte qui garde la fréquence.
	 */
	private static function getVatFrequencyReason(FinancialYear $eFinancialYear, string $vatFrequency): ?string {

		$eFinancialYear->expects(['vatFrequenciesUncut', 'vatFrequencyLocked']);

		if(in_array($vatFrequency, $eFinancialYear['vatFrequenciesUncut'], TRUE) === FALSE) {
			return s("Une déclaration déposée couvre une partie de l'exercice");
		}

		if($eFinancialYear['vatFrequencyLocked'] !== NULL and $vatFrequency !== $eFinancialYear['vatFrequencyLocked']) {
			return s("Indisponible tant que la déclaration rouverte n'est pas déposée de nouveau");
		}

		return NULL;

	}

	/** La déclaration rouverte qui garde la fréquence, avec le lien pour la déposer de nouveau. */
	private static function getVatFrequencyNote(\structure\Structure $eStructure, FinancialYear $eFinancialYear): ?string {

		$eFinancialYear->expects(['eDeclarationVatReopened']);

		$eDeclaration = $eFinancialYear['eDeclarationVatReopened'];

		if($eDeclaration->empty()) {
			return NULL;
		}

		$period = [
			'from' => \util\DateUi::numeric($eDeclaration['from']),
			'to' => \util\DateUi::numeric($eDeclaration['to']),
		];

		return \util\FormUi::info(
			s("La déclaration du {from} au {to} est rouverte et compte des factures déduites avant leur règlement. Déposez-la de nouveau pour pouvoir changer la fréquence de déclaration.", $period).
			' <a href="'.\structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&from='.$eDeclaration['from'].'&id='.$eDeclaration['id'].'">'.s("Ouvrir la déclaration du {from} au {to}", $period).'</a>'
		);

	}

	/**
	 * Pourquoi cette option n'est pas ouverte à cet exercice, NULL quand elle l'est : une déclaration
	 * déposée qu'elle découperait d'abord, un fait, puis l'exercice précédent trimestriel.
	 */
	private static function getVatOptionFinancialYearReason(FinancialYear $eFinancialYear, bool $vatOptionFinancialYear): ?string {

		$eFinancialYear->expects(['vatOptionsFinancialYearUncut']);

		// Aucune option possible : l'annuelle est déjà refusée sous la fréquence, ou l'exercice ne pose pas la
		// question, et le groupe reste masqué
		if(
			$eFinancialYear['vatOptionsFinancialYearUncut'] !== [] and
			in_array($vatOptionFinancialYear, $eFinancialYear['vatOptionsFinancialYearUncut'], TRUE) === FALSE
		) {
			return s("Une déclaration déposée couvre une partie de l'exercice");
		}

		if($vatOptionFinancialYear and $eFinancialYear->isVatOptionFinancialYearPossibleAfterPrevious() === FALSE) {
			return s("L'exercice {value} est trimestriel, et celui-ci s'ouvre en cours de trimestre", self::getUnbreakableLabel($eFinancialYear['eFinancialYearPrevious']));
		}

		return NULL;

	}

	/**
	 * La ligne sous l'option : l'aide tant que « Exercice comptable » est ouvert, la ligne vers l'équipe
	 * quand seul l'exercice trimestriel précédent le ferme, rien quand une déclaration déposée le ferme.
	 */
	private static function getVatOptionFinancialYearNote(FinancialYear $eFinancialYear): ?string {

		$eFinancialYear->expects(['vatOptionsFinancialYearUncut']);

		if(in_array(TRUE, $eFinancialYear['vatOptionsFinancialYearUncut'], TRUE) === FALSE) {
			return NULL;
		}

		if($eFinancialYear->isVatOptionFinancialYearPossibleAfterPrevious() === FALSE) {
			return \util\FormUi::info(s("Si vous avez opté pour la déclaration selon l'exercice comptable, <link>contactez l'équipe sur Discord</link> : le trimestre coupé se traite au cas par cas.", ['link' => '<a href="'.\main\MainSetting::URL_DISCORD_INVITE.'" target="_blank">']));
		}

		return \util\FormUi::info(s("Choisissez l'exercice comptable seulement si vous avez notifié cette option à votre service des impôts."));

	}

	/**
	 * La note sous le régime, quand la proposition n'est plus celle de l'exercice précédent.
	 *
	 * Une seule règle change une proposition, celle de 2027 : la note dit donc ce qu'elle fait,
	 * plutôt que de reconstituer une phrase à partir des deux régimes.
	 */
	private static function getVatSystemNote(FinancialYear $eFinancialYear): ?string {

		if(
			$eFinancialYear['vatSystemPrevious'] !== FinancialYear::REEL_SIMPLIFIE
			or $eFinancialYear['vatSystem'] === FinancialYear::REEL_SIMPLIFIE
		) {
			return NULL;
		}

		return \util\FormUi::info(s("Votre exercice précédent était au <b>réel simplifié</b>. Ce régime est supprimé pour les exercices ouverts après le {date} : le <b>réel normal</b> vous est proposé, avec une déclaration <b>trimestrielle</b>.", [
			'date' => \util\DateUi::numeric(\vat\VatSetting::SIMPLIFIED_END),
		]));

	}

	/**
	 * Le tableau d'écritures des sections d'ouverture. Les deux colonnes qui changent d'une section
	 * à l'autre arrivent en closure : le libellé du compte et celui de l'écriture. Le tiers et la
	 * pièce ne s'affichent que pour un report qui en porte, ligne par ligne.
	 */
	private function openingTable(\Collection $cOperation, FinancialYear $eFinancialYear, \Closure $accountLabel, \Closure $entryLabel, bool $withThirdParties = FALSE): string {

		$h = '<div class="util-overflow">';

			$h .= '<table class="financialYear-item-table tr-even tr-hover">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Date").'</th>';
						$h .= '<th>'.s("Numéro de compte").'</th>';
						$h .= '<th>'.s("Libellé du compte").'</th>';
						if($withThirdParties) {
							$h .= '<th>'.s("Tiers").'</th>';
							$h .= '<th>'.s("Pièce").'</th>';
						}
						$h .= '<th class="text-end">'.s("Débit").'</th>';
						$h .= '<th class="text-end">'.s("Crédit").'</th>';
						$h .= '<th>'.s("Libellé écriture").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($cOperation as $eOperation) {

						$h .= '<tr>';

							$h .= '<td>'.\util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE).'</td>';
							$h .= '<td><span class="badge badge-reference">'.encode($eOperation['accountLabel']).'</span></td>';
							$h .= '<td>'.encode($accountLabel($eOperation)).'</td>';

							if($withThirdParties) {

								$h .= '<td>';
									if($eOperation['thirdParty']->notEmpty()) {
										$h .= encode($eOperation['thirdParty']['name']);
									}
								$h .= '</td>';

								$h .= '<td class="td-min-content">';
									$h .= encode($eOperation['document']);
									$h .= '<div class="util-annotation">'.\util\DateUi::numeric($eOperation['documentDate'], \util\DateUi::DATE).'</div>';
								$h .= '</td>';

							}

							$h .= '<td class="text-end t-highlight">';
								if($eOperation['type'] === \journal\Operation::DEBIT) {
									$h .= \util\TextUi::money($eOperation['amount']);
								}
							$h .= '</td>';

							$h .= '<td class="text-end t-highlight">';
								if($eOperation['type'] === \journal\Operation::CREDIT) {
									$h .= \util\TextUi::money($eOperation['amount']);
								}
							$h .= '</td>';

							$h .= '<td class="td-min-content">'.encode($entryLabel($eOperation)).'</td>';

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	private function retainedEarnings(\Collection $cOperation, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, array $summary): string {

		$title = s("Reprendre les soldes de l'exercice {year}", ['year' => self::getYear($eFinancialYearPrevious)]);

		if($cOperation->empty()) {

			return \main\DesignUi::getAccentCard('warning', NULL, $title, '<p>'.s("Il n'y a aucun solde à reprendre. Avez-vous bien effectué la saisie comptable de l'exercice précédent ainsi que son bilan de clôture ?").'</p>');

		}

		$body = '<p>'.s("Le solde de chaque compte de bilan de l'exercice {year} est repris à l'ouverture. Les comptes de charges et de produits ne le sont pas : ils se soldent dans le résultat.", ['year' => self::getYear($eFinancialYearPrevious)]).'</p>';

		$info = p("{value} compte de bilan", "{value} comptes de bilan", $summary['retained']['accounts']);

		if($eFinancialYear->isAccrualEnabled()) {

			$body .= '<p>'.s("Les comptes de tiers sont repris écriture par écriture, avec le tiers et la pièce : c'est ce que les règlements de l'exercice {year} viendront solder.", ['year' => self::getYear($eFinancialYear)]).'</p>';

			$body .= $this->openingTable(
				$cOperation,
				$eFinancialYear,
				fn($eOperation) => \account\Account::askByClass($eOperation['accountNumber'])['description'],
				fn($eOperation) => $eOperation['description'],
				withThirdParties: TRUE
			);

			$info .= ', '.p("{value} écriture", "{value} écritures", $summary['retained']['count']);

		} else {

			// getRetainedEarnings() suffixe la description du compte par le libellé de l'écriture, que la
			// dernière colonne porte déjà. Retirer le suffixe évite de le lire deux fois par ligne ; s'il
			// venait à changer de forme, il resterait simplement visible.
			$entryLabel = $this->getOpeningDescription($eFinancialYearPrevious);

			$body .= $this->openingTable(
				$cOperation,
				$eFinancialYear,
				fn($eOperation) => str_replace(' - '.$entryLabel, '', $eOperation['description']),
				fn($eOperation) => $entryLabel
			);

		}

		return self::closeWriting(
			'box-arrow-in-right',
			$title,
			$info,
			$body,
			$summary['retained']['count']
		);

	}

	private function result(\Collection $cOperationResult, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, float $result, array $summary): string {

		// En société, l'ouverture n'affecte plus : elle porte le résultat au compte de résultat et
		// s'arrête là, l'affectation étant une décision d'assemblée qui n'a pas encore été prise.
		$isIndividual = $eFinancialYear->isIndividual();

		$title = $isIndividual
			? s("Enregistrer et affecter le résultat de l'exercice {year}", ['year' => self::getYear($eFinancialYearPrevious)])
			: s("Enregistrer le résultat de l'exercice {year}", ['year' => self::getYear($eFinancialYearPrevious)]);

		if($cOperationResult->empty()) {

			return \main\DesignUi::getAccentCard('info', NULL, $title, '<p>'.s("Le résultat de l'exercice {year} est nul : il n'y a rien à enregistrer.", ['year' => self::getYear($eFinancialYearPrevious)]).'</p>');

		}

		$info = $result >= 0
			? s("Bénéfice de {value}", \util\TextUi::money($result))
			: s("Perte de {value}", \util\TextUi::money(abs($result)));

		$body = $isIndividual
			? '<p>'.s("Le résultat est enregistré puis affecté, ce qui explique que le report des soldes ci-dessus ne s'équilibre pas à lui seul.").'</p>'
			: '<p>'.s("Le résultat est porté à votre compte de résultat, ce qui explique que le report des soldes ci-dessus ne s'équilibre pas à lui seul. Vous pourrez affecter le résultat de l'exercice une fois la décision prise lors de votre assemblée générale.").'</p>';

		$body .= $this->openingTable(
			$cOperationResult,
			$eFinancialYear,
			fn($eOperation) => \account\Account::askByClass($eOperation['accountNumber'])['description'],
			fn($eOperation) => $eOperation['description']
		);

		return self::closeWriting(
			'calculator',
			$title,
			$info,
			$body,
			$summary['result']['count']
		);

	}

	/**
	 * Les recettes, les dépenses et leur différence d'un exercice au livre des recettes, en trois cartes. Les
	 * recettes et les dépenses sont celles du livre (`\journal\CashReceiptsBookLib::getSynthesis()`), investissements à part.
	 */
	public function cashReceipts(FinancialYear $eFinancialYear, array $summary, bool $hasVat): string {

		$h = '<h3 class="mt-2">'.s("Résultats").'</h3>';

		// La différence garde son signe et son libellé : au livre, elle ne se lit pas comme un
		// bénéfice ou une perte, aucun résultat imposable ne s'en déduit.
		$h .= \main\DesignUi::getFigures([
			\main\DesignUi::getFigure(\util\TextUi::money($summary['receipts'], precision: 0), $hasVat ? s("Recettes HT") : s("Recettes")),
			\main\DesignUi::getFigure(\util\TextUi::money($summary['expenses'], precision: 0), $hasVat ? s("Dépenses HT") : s("Dépenses"), annotation: \journal\CashReceiptsBookUi::getAssetsAnnotation($summary, precision: 0) ?? ''),
			\main\DesignUi::getFigure(\util\TextUi::money($summary['result'], precision: 0), s("Recettes moins dépenses")),
		], 'mb-2', '3');

		return $h;

	}

	/**
	 * Le bandeau de l'ouverture. Il porte le seul chiffre qui vaille : le total auquel le bilan
	 * s'équilibre, une fois le report des soldes et le résultat additionnés.
	 */
	public function openVerdict(FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, ?array $summary, int $entryMissing = 0, array $entryMissingRules = []): string {

		// Au livre des recettes, le report ne s'équilibre pas et n'a pas à le faire : un achat ou une
		// vente y est admis sans contrepartie. Annoncer un déséquilibre enverrait l'utilisateur
		// vérifier une balance qu'il ne peut pas corriger — l'écran de saisie ne lui permet même pas
		// d'ajouter la jambe manquante. Le garde correspondant est levé dans OpeningLib::open().
		// Sans total (`$summary` à NULL) hors du livre des recettes, une saisie est refusée par l'ouverture et laisse
		// inconnu le compte de l'exploitant (EntryBalanceLib::getBookScreen()) : rien ne peut s'annoncer prêt.
		$hasBalanceVerdict = ($eFinancialYear->isCashReceipts() === FALSE and $summary !== NULL);
		$isRefused = ($entryMissing === 0 and $eFinancialYear->isCashReceipts() === FALSE and $summary === NULL);

		$h = '<div id="financial-year-open-verdict" class="util-card mb-1">';

			$h .= '<div class="financial-year-verdict">';

				$h .= '<div class="financial-year-verdict-main">';

					if($isRefused) {
						$title = s("Corrigez le bilan d'entrée avant d'ouvrir");
					} else if($entryMissing > 0) {
						$title = p("Il reste {value} montant à saisir avant d'ouvrir", "Il reste {value} montants à saisir avant d'ouvrir", $entryMissing);
					} else if($hasBalanceVerdict === FALSE) {
						$title = s("Prêt à ouvrir l'exercice comptable {year}", ['year' => self::getYear($eFinancialYear)]);
					} else if($summary['isBalanced']) {
						$title = s("Le bilan d'ouverture s'équilibre à {value}", \util\TextUi::money($summary['debit']));
					} else {
						$title = s("Le bilan d'ouverture ne s'équilibre pas");
					}

					$h .= '<div class="financial-year-verdict-title">'.$title.'</div>';

					// Une saisie refusée n'a pas de texte : ses refus se lisent sous leur champ
					// (FinancialYear.showEntryBalanceErrors()).
					if($entryMissing > 0) {

						$date = \util\DateUi::numeric($eFinancialYearPrevious['endDate'], \util\DateUi::DATE);
						$isBank = in_array(EntryBalanceLib::RULE_TREASURY, $entryMissingRules, TRUE);
						$isAsset = in_array(EntryBalanceLib::RULE_ASSET, $entryMissingRules, TRUE);

						if($isBank and $isAsset) {
							$info = s("Le solde au {date} de chaque compte bancaire et la durée de chaque matériel.", ['date' => $date]);
						} else if($isBank) {
							$info = s("Le solde au {date} de chaque compte bancaire.", ['date' => $date]);
						} else {
							$info = s("La durée de chaque matériel.");
						}

						$h .= '<p class="financial-year-verdict-info">'.$info.'</p>';

					} else if(
						$isRefused === FALSE and
						($hasBalanceVerdict === FALSE or $summary['isBalanced'])
					) {

						$h .= '<p class="financial-year-verdict-info">'.s("Les écritures ci-dessous seront enregistrées au premier jour de l'exercice. L'opération est définitive.").'</p>';

					} else if($isRefused === FALSE) {

						$h .= '<p class="financial-year-verdict-info">'.s("Le total des débits et celui des crédits diffèrent de <b>{value}</b>. Vérifiez la balance de l'exercice {year} avant d'ouvrir.", [
							'value' => \util\TextUi::money(abs($summary['gap'])),
							'year' => self::getYear($eFinancialYearPrevious),
						]).'</p>';

					}

				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les créances et dettes que la clôture d'un exercice en trésorerie a constatées sur les comptes
	 * des tiers restent en à-nouveau quand l'exercice ouvert passe à l'engagement : leurs règlements
	 * les solderont, et rien ne les montre dans la liste des extournes.
	 */
	private function reversalCarried(FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, array $accrualCarried): string {

		$values = [
			'year' => self::getYear($eFinancialYearPrevious),
			'next' => self::getYear($eFinancialYear),
			'receivable' => \util\TextUi::money($accrualCarried['receivable']),
			'debt' => \util\TextUi::money($accrualCarried['debt']),
		];

		$h = '';

		if($accrualCarried['receivable'] !== 0.0) {
			$h .= \main\DesignUi::getCallout('info', s("Les créances constatées sur vos ventes de {year}, {receivable}, ne sont pas extournées. Elles restent sur vos comptes clients, et leurs règlements de {next} les solderont.", $values));
		}

		if($accrualCarried['debt'] !== 0.0) {
			$h .= \main\DesignUi::getCallout('info', s("Les dettes constatées sur vos achats de {year}, {debt}, ne sont pas extournées. Elles restent sur vos comptes fournisseurs, et leurs règlements de {next} les solderont.", $values));
		}

		return $h;

	}

	private function reversal(\util\FormUi $form, \Collection $cJournalCode, \Collection $ccOperation, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, bool $isEntryBalance = FALSE): string {

		$h = '<h2 class="mt-2">'.s("Extournes de l'exercice {year}", ['year' => self::getYear($eFinancialYearPrevious)]).'</h2>';

		if($eFinancialYearPrevious->empty()) {

			$h .= '<div class="util-empty">'.s("Il n'y a aucune écriture à extourner").'</div>';

			return $h;
		}

		if($cJournalCode->empty()) {

			$h .= \main\DesignUi::getCallout('info', s("Vous n'avez aucun journal extournable. Il n'y a donc aucune écriture à extourner."));

			return $h;

		}

		$hasExtournableOperations = $ccOperation->find(fn($cOperation) => $cOperation->notEmpty())->notEmpty();

		if($hasExtournableOperations === FALSE) {

			$h .= \main\DesignUi::getCallout('info', s("Aucun journal extournable n'a d'écriture à extourner."));
			return $h;

		}

		// Au bilan d'entrée, tous les journaux extournables sont contre-passés (OpeningLib::open()) : il n'y a
		// rien à choisir.
		if($isEntryBalance === FALSE) {
			$h .= '<div class="util-block-info">'.s("Décochez les journaux dont les écritures ne doivent pas être extournées").'</div>';
		}

		foreach($cJournalCode as $eJournalCode) {

			$h .= '<h4>';
				$journal = new \journal\JournalCodeUi()->getColoredName($eJournalCode);
				$title = s("Journal {value}", $journal);
				$h .= $isEntryBalance
					? $title
					: $form->checkbox('journalCode[]', $eJournalCode['id'], ['checked' => TRUE, 'callbackFieldAttributes' => ['class' => 'util-checkbox-baseline'], 'callbackLabel' => fn($input) => $input.'<span>'.$title.'</span>']);
			$h .= '</h4>';

			$cOperation = $ccOperation[$eJournalCode['id']] ?? new \Collection();

			if($cOperation->empty()) {

				$h .= \main\DesignUi::getCallout('info', s("Il n'y a aucune écriture à extourner dans ce journal."));

				continue;

			}

			$h .= '<div class="stick-sm util-overflow-sm">';

				$h .= '<table class="financialYear-item-table tr-even tr-hover">';

					$h .= '<thead>';

						$h .= '<tr>';

							$h .= '<th>'.s("Date").'</th>';
							$h .= '<th>'.s("Numéro de compte").'</th>';
							$h .= '<th>'.s("Libellé du compte").'</th>';
							$h .= '<th class="text-end">'.s("Débit").'</th>';
							$h .= '<th class="text-end">'.s("Crédit").'</th>';
							$h .= '<th>'.s("Libellé écriture").'</th>';

						$h .= '</tr>';

					$h .= '</thead>';

					$h .= '<tbody>';

					$totalDebit = 0;
					$totalCredit = 0;

						foreach($cOperation as $eOperation) {

							$h .= '<tr>';

								$h .= '<td>'.\util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE).'</td>';
								$h .= '<td><span class="badge badge-reference">'.encode($eOperation['accountLabel']).'</span></td>';
								$h .= '<td>'.encode(\account\Account::askByClass($eOperation['accountNumber'])['description']).'</td>';

								$h .= '<td class="text-end t-highlight">';
									if($eOperation['type'] === \journal\Operation::DEBIT) {
										$h .= \util\TextUi::money($eOperation['amount']);
										$totalDebit += $eOperation['amount'];
									} else {
										$h .= '';
									}
								$h .= '</td>';

								$h .= '<td class="text-end t-highlight">';
									if($eOperation['type'] === \journal\Operation::CREDIT) {
										$h .= \util\TextUi::money($eOperation['amount']);
										$totalCredit += $eOperation['amount'];
									} else {
										$h .= '';
									}
								$h .= '</td>';

								$h .= '<td>'.new FinancialYearUi()->getOpeningDescription($eFinancialYearPrevious).'</td>';

							$h .= '</tr>';

						}

						$h .= '<tr class="tr-bold row-highlight">';

							$h .= '<td></td>';
							$h .= '<td></td>';

							$h .= '<td>'.s("Totaux").'</td>';

							$h .= '<td class="text-end t-highlight">';
								$h .= \util\TextUi::money($totalDebit);
							$h .= '</td>';

							$h .= '<td class="text-end t-highlight">';
								$h .= \util\TextUi::money($totalCredit);
							$h .= '</td>';

							$h .= '<td></td>';

						$h .= '</tr>';

					$h .= '</tbody>';

				$h .= '</table>';
			$h .= '</div>';
		}

		return $h;

	}

	public function displayOperationMembersAccount(FinancialYear $eFinancialYear, float $amount, \Collection $cOperation): string {

		if($amount === 0.0 or $cOperation->empty()) {
			return '';
		}

		// Simulation d'écritures créées
		foreach($cOperation as &$eOperation) {
			$eOperation['id'] = uniqid();
			$eOperation['cashflow'] = new \bank\Cashflow();
			$eOperation['thirdParty'] = new \thirdParty\ThirdParty();
		}

		$h = '<div class="mt-1">';
			$h .= new \journal\JournalUi()->list(\structure\Structure::getConnected(), NULL, $cOperation, $eFinancialYear, readonly: TRUE);

		$h .= '</div>';

		return $h;
	}

	public function open(
		\structure\Structure $eStructure,
		FinancialYear $eFinancialYear,
		FinancialYear $eFinancialYearPrevious,
		\Collection $cOperation,
		\Collection $cOperationResult,
		\Collection $cJournalCode,
		\Collection $ccOperationReversed,
		array $accrualCarried,
		float $result,
		array $summary,
		?array $entryGroups = NULL,
		?array $entryTotals = NULL,
		int $entryMissing = 0,
		array $entryMissingRules = [],
		bool $isFirstReal = FALSE,
		array $entryOverdrafts = [],
	): string {

		$form = new \util\FormUi();

		$h  = $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/:doOpen'), ['id' => 'financial-year-open']);

			$h .= $form->hidden('id', $eFinancialYear['id']);

			$h .= $this->openVerdict($eFinancialYear, $eFinancialYearPrevious, $summary, $entryMissing, $entryMissingRules);

			// L'exercice en compta complète qui ne reprend pas les comptes du micro-BA, premier au réel ou suite d'un
			// livre des recettes, relit son bilan d'entrée, résultat compris, dans un seul tableau
			// (EntryBalanceLib::isEntryBalance()).
			if($entryGroups !== NULL) {
				$h .= new EntryBalanceUi()->getTable($form, $eFinancialYear, $eFinancialYearPrevious, $entryGroups, $entryTotals, $result, $isFirstReal);
			} else {
				$h .= $this->retainedEarnings($cOperation, $eFinancialYear, $eFinancialYearPrevious, $summary);
				$h .= $this->result($cOperationResult, $eFinancialYear, $eFinancialYearPrevious, $result, $summary);
			}

			// Un livre n'a aucun journal extournable : ses pièces dues sont contre-passées avec le bilan d'entrée.
			if($eFinancialYear->isAccounting() and $eFinancialYearPrevious->isCashReceipts() === FALSE) {

				$h .= $this->reversal($form, $cJournalCode, $ccOperationReversed, $eFinancialYear, $eFinancialYearPrevious, isEntryBalance: ($entryGroups !== NULL));
				$h .= $this->reversalCarried($eFinancialYear, $eFinancialYearPrevious, $accrualCarried);

			}

			$h .= '<div class="mt-2">';
				$h .= '<div id="financial-year-open-weigh">'.$this->openWeigh($eFinancialYear, $entryOverdrafts).'</div>';
				$h .= $this->openSubmit($form);
			$h .= '</div>';

		$h .= $form->close();

		return $h;

	}

	/**
	 * L'ouverture quand il n'y a pas d'exercice précédent dans Ouvretaferme : rien à reprendre, rien
	 * à écrire. Le bouton pose quand même la date d'ouverture et journalise l'événement, l'écran a
	 * donc le même châssis que les autres.
	 */
	public function openWithoutPrevious(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/:doOpen'));

			$h .= $form->hidden('id', $eFinancialYear['id']);

			$submit = $form->submit(s("Ouvrir l'exercice sans report à nouveau"), [
				'class' => 'btn btn-lg btn-primary',
				'data-waiter' => s("Ouverture en cours..."),
				'data-confirm' => s("L'opération d'ouverture est irréversible ! Confirmez-vous l'ouverture de l'exercice ?"),
			]);

			$h .= '<div class="util-card mb-1">';

				$h .= '<div class="financial-year-verdict">';

					$h .= '<div class="financial-year-verdict-main">';
						$h .= '<div class="financial-year-verdict-title">'.s("L'ouverture n'enregistrera aucune écriture").'</div>';
						$h .= '<p class="financial-year-verdict-info">'.s("Il n'y a pas d'exercice précédent dans Ouvretaferme, donc aucun solde à reprendre.").'</p>';
					$h .= '</div>';

					$h .= '<div class="financial-year-verdict-action">'.$submit.'</div>';

				$h .= '</div>';

			$h .= '</div>';

			$content = '<p>'.s("Enregistrez-les avant d'ouvrir l'exercice {year}, de l'une de ces deux façons :", ['year' => self::getYear($eFinancialYear)]).'</p>';
			$content .= '<ul>';
				$content .= '<li>'.s("Créer l'exercice précédent, y importer son fichier FEC, puis le clôturer.").'</li>';
				$content .= '<li>'.s("Ou enregistrer à la main les écritures de report à nouveau dans cet exercice.").'</li>';
			$content .= '</ul>';
			$content .= '<p>'.s("Vous pouvez aussi ouvrir l'exercice dès maintenant et commencer votre comptabilité : cet écran restera accessible tant que les soldes n'ont pas été repris.").'</p>';

			$h .= \main\DesignUi::getAccentCard('todo', NULL, s("Si vous avez besoin de reports à nouveau"), $content, margin: 'mt-2');

		$h .= $form->close();

		return $h;

	}

	/**
	 * Ce que l'ouverture enregistrera. Un compte bancaire saisi à découvert s'y signale en tête, sans bloquer, et le
	 * recompte du bilan d'entrée réécrit le bloc à chaque saisie (EntryBalanceLib::getBookScreen()).
	 */
	public function openWeigh(FinancialYear $eFinancialYear, array $overdrafts): string {

		$date = \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE);
		$consequences = [];

		foreach($overdrafts as $overdraft) {
			$consequences[] = ['icon' => 'exclamation-triangle', 'alert' => TRUE, 'text' => s("<b>{name}</b> sera à découvert de {value} au {date}.", ['name' => encode(new \bank\BankAccountUi()->getName($overdraft['eBankAccount'])), 'value' => \util\TextUi::money($overdraft['amount']), 'date' => $date])];
		}

		$consequences[] = ['icon' => 'journal-plus', 'text' => s("<b>Les écritures ci-dessus</b> seront enregistrées au {date}, et ne pourront plus être retirées.", ['date' => $date])];
		$consequences[] = ['icon' => 'file-earmark-text', 'text' => s("<b>Le bilan d'ouverture de l'exercice {year}</b> sera généré.", ['year' => self::getYear($eFinancialYear)])];

		return \main\DesignUi::getWeigh('info', 'journal-plus', s("Générer les écritures et le bilan d'ouverture"), NULL, $consequences, [], FALSE);

	}

	private function openSubmit(\util\FormUi $form): string {

		return $form->submit(s("Générer les écritures et le bilan d'ouverture"), [
			'class' => 'btn btn-lg btn-primary',
			'data-waiter' => s("Ouverture en cours..."),
		]);

	}

	/**
	 * L'à-nouveau et l'affectation nomment l'exercice précédent. L'affectation d'un premier exercice
	 * n'en a pas dans le logiciel : son 12 d'ouverture vient d'un exercice tenu ailleurs, dont on ne
	 * connaît que la fin, la veille de l'exercice courant, et ces deux libellés le désignent alors
	 * sans année.
	 */
	public function getOpeningDescription(FinancialYear $eFinancialYear): string {

		if($eFinancialYear->empty()) {
			return s("À nouveau exercice précédent");
		}

		return s("À nouveau exercice {value}", $eFinancialYear->getLabel());

	}
	public function getOpeningResult(FinancialYear $eFinancialYear): string {
		return s("Résultat exercice {value}", $eFinancialYear->getLabel());
	}
	public function getOpeningAffectResult(FinancialYear $eFinancialYear): string {

		if($eFinancialYear->empty()) {
			return s("Affectation résultat exercice précédent");
		}

		return s("Affectation résultat exercice {value}", $eFinancialYear->getLabel());

	}
	public function getMembersAccountClose(FinancialYear $eFinancialYear): string {
		return s("Solde compte de l'exploitant {value}", $eFinancialYear->getLabel());
	}

	/**
	 * Les quatre temps de la clôture, en frise.
	 *
	 * Le motif est celui du design system (`util-campaign`), déjà servi par les relevés de prix et
	 * la campagne d'évaluation des variétés : trois frises dessinées différemment sur le même
	 * produit se liraient comme trois dispositifs sans rapport.
	 *
	 * Ce qu'elle remplace : un bandeau de verdict qui énumérait en toutes lettres les points à
	 * vérifier, puis deux barres de progression posées sous lui. Le verdict répétait des libellés
	 * que les cartes affichent trois lignes plus bas, et les barres, isolées, ne disaient pas à quoi
	 * elles se rapportaient. Ici chaque barre est dans l'étape qu'elle mesure.
	 *
	 * Les deux premières étapes sont les phases du registre, dans leur ordre. Les deux dernières
	 * n'en sont pas : elles disent ce que la clôture fera et quand elle sera possible, deux
	 * questions que l'écran ne répondait qu'en pied de page.
	 *
	 * Les dates sont ce qui sauve la frise d'un contresens : la clôture n'est pas un parcours
	 * linéaire, un point d'inventaire peut se corriger avant un point de saisie. « Au 31/12 » n'est
	 * pas un rang, c'est un jour — et les deux sections de points restent l'une sous l'autre en
	 * dessous, aucune n'est masquée par l'étape en cours.
	 */
	/**
	 * L'étape sur laquelle l'écran s'ouvre : la première qui reste à traiter, la clôture elle-même
	 * si tout est réglé. C'est là que le travail attend, et c'est donc ce qu'on montre d'abord.
	 */
	/**
	 * L'onglet ouvert : celui que l'utilisateur a choisi s'il en a choisi un, sinon le premier qui a
	 * encore quelque chose à traiter.
	 *
	 * Le choix voyage dans l'URL et non dans un état de page : sans lui, un rechargement ou une
	 * action qui rend la main renvoyait sur la première étape non terminée, et l'utilisateur qui
	 * traitait l'inventaire repartait de la fiabilisation à chaque aller-retour.
	 */
	public static function getSelectedTab(array $summary, ?string $tabRequested = NULL): string {

		if(in_array($tabRequested, self::getTabs(), TRUE)) {
			return $tabRequested;
		}

		foreach(ClosingLib::PHASES as $phase) {

			$counts = $summary['phases'][$phase];

			if($counts[ClosingLib::STATUS_BLOCKING] + $counts[ClosingLib::STATUS_WATCH] > 0) {
				return self::getPhaseTab($phase);
			}

		}

		// Hors d'un emprunt débiteur, que la boucle ci-dessus a déjà vu bloquer, la comparaison ne rend
		// aucun verdict : elle ne s'ouvre donc pas d'elle-même sur un point en défaut, mais elle reste
		// l'étape à faire tant que tous ses points ne sont pas traités.
		$reconciliation = $summary['phases'][ClosingLib::PHASE_RECONCILIATION];

		if($reconciliation['count'] > $reconciliation['verified']) {
			return self::getPhaseTab(ClosingLib::PHASE_RECONCILIATION);
		}

		return self::TAB_CLOSE;

	}

	/** Les onglets que l'écran de clôture sait ouvrir, et les seules valeurs que l'URL peut porter. */
	public static function getTabs(): array {

		return [
			...array_map(fn($phase) => self::getPhaseTab($phase), ClosingLib::PHASES),
			self::TAB_WRITINGS,
			self::TAB_CLOSE,
		];

	}

	/**
	 * `$closingTrial` dit que l'essai en cours ferme la clôture (Subscription::TRIAL_CLOSED) : la dernière étape le
	 * montre dès la première, par le cachet de l'offre qui l'ouvre.
	 */
	public function closeCampaign(FinancialYear $eFinancialYear, array $summary, bool $isSimulation, bool $isBlocked, ?string $tabRequested = NULL, bool $closingTrial = FALSE): string {

		$selected = self::getSelectedTab($summary, $tabRequested);
		$steps = [];

		$rank = 0;

		foreach(ClosingLib::PHASES as $phase) {

			$counts = $summary['phases'][$phase];

			// Une étape sans aucun point disparaît du parcours : une structure qui n'a rien à
			// confronter n'a pas à voir une étape qui lui promet un geste sans objet.
			if($counts['count'] === 0) {
				continue;
			}

			$rank++;
			$remaining = $counts[ClosingLib::STATUS_BLOCKING] + $counts[ClosingLib::STATUS_WATCH];
			// L'étape de comparaison n'a pas de barre rouge pour dire qu'un écart l'attend : un écart ne
			// compte pas dans le verdict. Le triangle le dit à sa place, depuis la frise, sans quoi il
			// faudrait ouvrir l'étape pour apprendre qu'il y a quelque chose à y faire.
			$alert = ($phase === ClosingLib::PHASE_RECONCILIATION) ? $summary['gaps'] : 0;

			// Faite ou à faire, et rien d'autre : `is-active` désigne l'onglet ouvert, pas une position
			// dans le parcours. Une étape qui porterait 'active' comme état de départ se rallumerait
			// en même temps que l'onglet choisi, et deux cadres à la fois ne désignent plus rien.
			//
			// La comparaison se juge autrement : `remaining` y vaut zéro dès l'ouverture, sauf pour un
			// emprunt débiteur. C'est la coche qui dit que ses points ont été regardés, et un point
			// bloquant n'en garde aucune (ClosingLib::withCheck()), donc l'étape reste à faire.
			$state = ($phase === ClosingLib::PHASE_RECONCILIATION)
				? (($counts['verified'] === $counts['count']) ? 'done' : 'todo')
				: (($counts['total'] === 0 or $remaining === 0) ? 'done' : 'todo');

			$steps[] = [
				'phase' => $phase,
				'alert' => $alert,
				'tab' => self::getPhaseTab($phase),
				'date' => match($phase) {
					ClosingLib::PHASE_ENTRY => s("Dès maintenant"),
					ClosingLib::PHASE_INVENTORY => s("Au {value}", \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)),
					ClosingLib::PHASE_RECONCILIATION => s("Quand vous avez vos documents"),
				},
				'marker' => $rank,
				'label' => match($phase) {
					ClosingLib::PHASE_ENTRY => s("Fiabilisez votre saisie"),
					ClosingLib::PHASE_INVENTORY => s("Constatez l'inventaire"),
					ClosingLib::PHASE_RECONCILIATION => s("Comparez vos pièces"),
				},
				'description' => match($phase) {
					ClosingLib::PHASE_ENTRY => \structure\Structure::getConnected()->acceptProof()
						? s("Chaque écriture a sa pièce comptable ou son justificatif, les opérations de caisse sont importées, les comptes d'attente et de virement interne sont soldés.")
						: s("Chaque écriture a sa pièce, les opérations de caisse sont importées, les comptes d'attente et de virement interne sont soldés."),
					ClosingLib::PHASE_INVENTORY => s("Stocks et immobilisations. Votre bilan les portera tels qu'ils sont au dernier jour."),
					ClosingLib::PHASE_RECONCILIATION => s("Relevés de banque et de placement, déclarations de TVA, avis MSA, tableaux d'amortissement, récapitulatif de paie, relevés des associés et justificatifs de dépôt. Seuls vos documents peuvent confirmer ces soldes."),
				},
				'counts' => $counts,
				'state' => $state,
			];

		}

		$rank++;

		$steps[] = [
			'date' => s("Automatique"),
			'marker' => $rank,
			'label' => s("Relisez ce qui sera écrit"),
			'description' => s("Les dotations aux amortissements et aux dépréciations, ainsi que les étalements de subvention, sont calculés depuis vos fiches."),
			'counts' => NULL,
			'state' => 'todo',
			'tab' => self::TAB_WRITINGS,
		];

		if($isSimulation) {
			// Le bandeau de simulation, juste au-dessus, dit déjà que rien ne sera écrit : cette
			// étape dit ce que la clôture fera le jour venu, pas ce qu'elle ne fait pas aujourd'hui.
			$closeDescription = s("Une fois l'exercice terminé et les points bloquants levés, la clôture attribuera leurs numéros aux écritures et archivera le fichier FEC.");
		} else if($isBlocked) {
			$closeDescription = s("Traitez d'abord les points bloquants. La clôture attribuera leurs numéros aux écritures et archivera le fichier FEC.");
		} else {
			$closeDescription = s("La clôture attribuera leurs numéros aux écritures, générera les documents de l'exercice et archivera le fichier FEC.");
		}

		// Une simulation garde sa date d'ouverture, qui reste vraie pendant l'essai : le cachet seul dit l'offre.
		if($isSimulation) {
			$closeDate = s("À partir du {value}", \util\DateUi::numeric(date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day')), \util\DateUi::DATE));
		} else if($closingTrial) {
			$closeDate = s("Après souscription");
		} else {
			$closeDate = s("Maintenant");
		}

		$steps[] = [
			// La date d'ouverture de la clôture, et non « une fois l'exercice terminé » : le pied de
			// page la donnait déjà en toutes lettres, la frise doit dire la même chose.
			'date' => $closeDate,
			// Le cadenas dit ce qu'un rang ne dit pas : l'étape existe, elle n'est pas encore ouverte.
			'marker' => ($isSimulation or $closingTrial) ? \Asset::icon('lock-fill') : $rank + 1,
			'label' => s("Clôturez l'exercice").($closingTrial ? ' '.implode('', \structure\StructureUi::getObserverEntries('getFeatureStampEntries', \structure\Structure::FEATURE_CLOSING, TRUE)) : ''),
			'description' => $closeDescription,
			'counts' => NULL,
			'state' => ($isSimulation or $isBlocked) ? 'todo' : 'done',
			'tab' => self::TAB_CLOSE,
		];

		$h = '<div class="financial-year-campaign">';
			$h .= '<div class="util-campaign">';

				foreach($steps as $step) {

					// L'étape est un onglet : elle montre son panneau et cache les autres. `is-active`
					// marque celui qu'on regarde, pas une position dans le calendrier — les autres
					// gardent leur état de départ dans data-state, que le JS restaure en repartant.
					$tab = $step['tab'] ?? NULL;
					$state = $tab === $selected ? 'active' : $step['state'];
					$tag = $tab === NULL ? 'div' : 'a';

					$h .= '<'.$tag.' class="util-campaign-step is-'.$state.'"'.attrs([
						'data-tab' => $tab,
						'data-state' => $tab === NULL ? NULL : $step['state'],
					]).'>';

						$h .= '<div class="util-campaign-marker">'.$step['marker'].'</div>';

						$h .= '<div class="util-campaign-content">';

							$h .= '<div class="util-campaign-date">'.$step['date'].'</div>';
							$h .= '<div class="util-campaign-label">';
								if(($step['alert'] ?? 0) > 0) {
									$h .= '<span class="color-warning mr-1">'.\Asset::icon('exclamation-triangle').'</span>';
								}
								$h .= $step['label'];
							$h .= '</div>';
							$h .= '<div class="util-campaign-description">'.$step['description'].'</div>';

							// La comparaison n'a pas de conforme à atteindre : une barre à zéro pour cent
							// l'annoncerait en retard alors qu'elle est simplement d'une autre nature. Elle dit
							// donc ce qu'elle a, un nombre de pièces à comparer. Un emprunt débiteur, son seul
							// point bloquant, se signale par l'en-tête de l'étape et par sa carte.
							if(($step['phase'] ?? NULL) === ClosingLib::PHASE_RECONCILIATION) {

								$h .= '<div class="financial-year-campaign-progress">';

									$h .= '<div class="financial-year-campaign-count">'.(($step['counts']['verified'] > 0)
										? p("{value} comparé sur {total}", "{value} comparés sur {total}", $step['counts']['verified'], ['total' => $step['counts']['count']])
										: p("{value} pièce à comparer", "{value} pièces à comparer", $step['counts']['count'])
									).'</div>';

								$h .= '</div>';

							} else if(($step['counts']['total'] ?? 0) > 0) {

								$h .= '<div class="financial-year-campaign-progress">';

									$h .= \main\DesignUi::getProgress([
										[$step['counts'][ClosingLib::STATUS_OK], 'success'],
										[$step['counts'][ClosingLib::STATUS_WATCH], 'warning'],
										[$step['counts'][ClosingLib::STATUS_BLOCKING], 'danger'],
									], $step['counts']['total']);

									$h .= '<div class="financial-year-campaign-count">'.p(
										"{value} conforme sur {total}",
										"{value} conformes sur {total}",
										$step['counts'][ClosingLib::STATUS_OK],
										['total' => $step['counts']['total']]
									).'</div>';

								$h .= '</div>';

							}

						$h .= '</div>';

					$h .= '</'.$tag.'>';

				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le bandeau de verdict de la refermeture : combien de travail attend l'utilisateur, et sur quoi
	 * il va y passer le plus de temps.
	 *
	 * La clôture, elle, ouvre sur la frise `closeCampaign()`. La refermeture garde ce bandeau parce
	 * qu'elle n'a pas de temps à décrire : elle ne crée aucune écriture, et son registre n'est pas
	 * découpé en phases.
	 */
	public function closeVerdict(FinancialYear $eFinancialYear, array $summary, string $submit): string {

		$h = '<div class="util-card mb-1">';

			$h .= '<div class="financial-year-verdict">';

				$h .= '<div class="financial-year-verdict-main">';

					if($summary['blocking'] > 0) {
						$title = p("Il reste 1 point à traiter", "Il reste {value} points à traiter", $summary['blocking']);
					} else if($summary['watch'] !== []) {
						$title = s("Tout est prêt pour la clôture");
					} else {
						$title = s("Tout est conforme");
					}

					$h .= '<div class="financial-year-verdict-title">'.$title.'</div>';

					$sentences = [];

					if($summary['heaviest'] !== NULL) {
						$sentences[] = s("Le plus lourd : <b>{value}</b>.", ['value' => encode(self::getCheckTitle($summary['heaviest'], $eFinancialYear))]);
					}

					if($summary['watch'] !== []) {
						$sentences[] = p(
							"À vérifier, mais vous pouvez toujours clôturer : <b>{titles}</b>.",
							"À vérifier, mais vous pouvez toujours clôturer : <b>{titles}</b>.",
							count($summary['watch']),
							['titles' => join('</b>, <b>', array_map(fn($check) => encode(self::getCheckTitle($check, $eFinancialYear)), $summary['watch']))]
						);
					}

					foreach($sentences as $sentence) {
						$h .= '<p class="financial-year-verdict-info">'.$sentence.'</p>';
					}

				$h .= '</div>';

				if($submit !== '') {
					$h .= '<div class="financial-year-verdict-action">'.$submit.'</div>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La liste de travail : une section par phase, et dans chaque section les points à traiter
	 * d'abord, puis ceux à vérifier, puis les conformes repliés dans une pile.
	 */
	public function closeChecks(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $checks, array $summary, bool $withPhases = TRUE, ?string $tabRequested = NULL, ?string $checkRequested = NULL): string {

		$h = '';

		if($withPhases === FALSE) {
			return $this->closeChecksGroup($eStructure, $eFinancialYear, $checks);
		}

		$selected = self::getSelectedTab($summary, $tabRequested);

		foreach($summary['phases'] as $phase => $counts) {

			// `count` et non `total` : la phase de comparaison est faite de points informatifs, qui ne
			// comptent pas dans le verdict mais qui ont bien un panneau à montrer.
			if($counts['count'] === 0) {
				continue;
			}

			$cPhase = array_values(array_filter($checks, fn($check) => $check['phase'] === $phase));

			$body = '<h2 class="mt-2 financial-year-phase">';
				$body .= self::getPhaseLabel($phase);
				$body .= '<span class="financial-year-phase-info">'.self::getPhaseCounts($counts).'</span>';
			$body .= '</h2>';

			$body .= $this->closeChecksGroup($eStructure, $eFinancialYear, $cPhase, $phase, $checkRequested);

			$h .= self::tab(self::getPhaseTab($phase), $selected, $body);

		}

		return $h;

	}

	/**
	 * Un groupe de points : ce qui bloque d'abord, puis ce qui se vérifie, puis ce qui informe, et
	 * enfin les conformes repliés.
	 */
	private function closeChecksGroup(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $checks, ?string $phase = NULL, ?string $checkRequested = NULL): string {

		$h = '';

		// Un point coché dont les chiffres n'ont pas bougé sort du flux : c'est tout l'objet de la
		// coche. Un point coché dont la situation a changé y reste, au contraire — il faut le revoir.
		$isVerified = fn(array $check) => (($check['checked'] ?? NULL) !== NULL and ($check['checkedChanged'] ?? FALSE) === FALSE);

		$cVerified = array_values(array_filter($checks, $isVerified));
		$checks = array_values(array_filter($checks, fn($check) => $isVerified($check) === FALSE));

		foreach([ClosingLib::STATUS_BLOCKING, ClosingLib::STATUS_WATCH] as $status) {
			foreach($checks as $check) {
				if($check['status'] === $status) {
					$h .= $this->closeCheck($eStructure, $eFinancialYear, $check, $checkRequested);
				}
			}
		}

		$cInfo = array_values(array_filter($checks, fn($check) => $check['status'] === ClosingLib::STATUS_INFO));

		if($cInfo !== []) {

			// La pile n'existait que pour empêcher ces points d'occuper l'écran devant ceux qui
			// bloquent. Dans leur propre étape, il n'y a plus rien devant quoi passer, et un titre
			// replié qui répète celui du chapitre cacherait le seul contenu qu'il porte.
			if($phase === ClosingLib::PHASE_RECONCILIATION) {

				foreach(self::sortByTheme($cInfo) as $check) {
					$h .= $this->closeCheck($eStructure, $eFinancialYear, $check, $checkRequested);
				}

			} else {
				$h .= $this->closeChecksInfo($eStructure, $eFinancialYear, $cInfo, $checkRequested);
			}

		}

		if($cVerified !== []) {
			$h .= $this->closeChecksVerified($eStructure, $eFinancialYear, $cVerified, $checkRequested);
		}

		$cOk = array_values(array_filter($checks, fn($check) => $check['status'] === ClosingLib::STATUS_OK));

		if($cOk !== []) {
			$h .= $this->closeChecksDone($eStructure, $eFinancialYear, $cOk, $checkRequested);
		}

		return $h;

	}

	private static function getPhaseCounts(array $counts): string {

		$parts = [];

		if($counts[ClosingLib::STATUS_BLOCKING] > 0) {
			$parts[] = p("{value} bloquant", "{value} bloquants", $counts[ClosingLib::STATUS_BLOCKING]);
		}

		if($counts[ClosingLib::STATUS_WATCH] > 0) {
			$parts[] = p("{value} à vérifier", "{value} à vérifier", $counts[ClosingLib::STATUS_WATCH]);
		}

		return join(', ', $parts);

	}

	/**
	 * Un point à traiter ou à vérifier, en carte à liseré : le liseré porte le statut, jamais la
	 * décoration.
	 */
	private function closeCheck(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, ?string $checkRequested = NULL): string {

		$accent = match($check['status']) {
			ClosingLib::STATUS_BLOCKING => 'danger',
			ClosingLib::STATUS_WATCH => 'warning',
			ClosingLib::STATUS_INFO => 'info',
			ClosingLib::STATUS_OK => 'success',
		};

		$content = '';

		$detail = self::getCheckDetail($check, $eFinancialYear);

		if($detail !== NULL) {
			$content .= '<p>'.$detail.'</p>';
		}

		$content .= $this->closeCheckDetail($eStructure, $eFinancialYear, $check);

		// Un point revenu parce que les chiffres ont bougé doit dire lesquels, sinon l'utilisateur ne
		// comprend pas pourquoi il le revoit après l'avoir validé.
		if($check['checkedChanged'] ?? FALSE) {

			$content .= \main\DesignUi::getCallout('todo', new CheckUi()->getChangeMessage(
				$check['checked']['signature'],
				$check['signature'],
				$check['checked']['checkedAt'],
				($check['amount'] ?? NULL) !== NULL
			), 'mt-1');

		}

		$aside = ($check['key'] === 'accrual' and ClosingAccrualUi::hasTotal($eFinancialYear, $check) === FALSE) ? '' : $this->getCheckAmount($check);

		$buttons = '';

		if(($check['url'] ?? NULL) !== NULL) {
			$buttons .= '<a href="'.$check['url'].'" class="btn btn-outline-primary btn-sm">'.self::getCheckUrlLabel($check, $eFinancialYear).'</a>';
		}

		if($check['key'] === 'fees') {
			$buttons .= $this->getCheckFeesLinks($eStructure, $check);
		}

		// Un point pesé porte son « J'ai vérifié » sous sa pesée : un geste pesé ne se fait pas depuis le titre.
		// L'autoconsommation n'en a pas : elle se règle par ses valeurs et leurs écritures, jamais par une coche.
		if($check['weigh'] === [] and $check['key'] !== \financialYear\ClosingSelfConsumptionLib::CHECK) {
			$buttons .= $this->closeCheckVerify($eFinancialYear, $check);
		}

		if($buttons !== '') {
			$aside .= '<div class="util-card-buttons">'.$buttons.'</div>';
		}

		if($aside !== '') {
			$aside = '<div class="financial-year-check-aside">'.$aside.'</div>';
		}

		if($content !== '') {
			$content = '<div class="financial-year-check-content">'.$content.'</div>';
		}

		// L'ancre que vise le renvoi du livre journal (urlCheckByHash()) : la pile qui la contient est
		// déjà ouverte côté serveur, il ne reste qu'à y descendre. Montant et boutons vivent dans le titre,
		// à la suite du libellé, et ne bornent donc que lui : le contenu vient dessous, sur toute la
		// largeur, et un tableau de comptes courants ou un rapprochement d'immobilisation n'a aucune raison
		// d'être comprimé par un bouton.
		return \main\DesignUi::getAccentCard(
			$accent,
			($check['key'] === $checkRequested) ? self::CHECK_REQUESTED_ANCHOR : NULL,
			encode(self::getCheckTitle($check, $eFinancialYear)),
			$content,
			margin: 'mb-1',
			aside: $aside
		);

	}

	/**
	 * Le point des cotisations sociales : la comptabilité d'un côté, l'avis d'appel de l'autre.
	 *
	 * Trois chiffres suffisent à gauche, et ce sont ceux qui servent à remplir la case de droite : ce
	 * qui a été enregistré au titre de l'année, ce qui restait dû au dernier jour, ce qui est sorti
	 * vers la caisse. Le quatrième, celui que le logiciel ne connaîtra jamais, se saisit.
	 *
	 * Le rapprochement porte sur la charge et non sur la dette : l'avis dit ce qui a été appelé au
	 * titre de l'exercice, quelle qu'en soit la part déjà réglée.
	 */
	protected function closeCheckSocial(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$year = \financialYear\FinancialYearUi::getYear($eFinancialYear);

		// Aucun compte de cotisations mouvementé : il n'y a rien à confronter, mais quelque chose à
		// dire. La table n'aurait aucune ligne, et une table vide ne pose pas la question.
		if(($check['hasCharge'] ?? TRUE) === FALSE) {
			return $this->getSocialEmpty($eStructure, $check).$this->getSocialOther($eStructure, $eFinancialYear, $check);
		}

		$fields = [];

		foreach($check['balances'] as $accountLabel => $balance) {

			$fields[$accountLabel] = [
				'label' => 'n°'.$accountLabel,
				'name' => encode($balance['accountLabel']),
				'url' => \structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/grand-livre?accountLabel='.$accountLabel,
				'notes' => [],
				'thirdParty' => $this->getReconciliationThirdParty($eStructure, $balance),
				'extracted' => ($balance['extracted'] ?? FALSE),
				'stated' => $balance['stated'],
				'accounting' => $balance['charge'],
				'gap' => $balance['gap'],
				'reference' => (string)$accountLabel,
				'eFile' => $balance['eFile'],
				'fileLabel' => s("Déposer l'avis"),
			];

		}

		$headers = [
			'subject' => s("Compte de cotisations"),
			// La colonne du tiers n'a de sens qu'à plusieurs : elle sert à savoir de qui est l'avis, et
			// un exploitant seul n'a personne à distinguer.
			'thirdParty' => ((int)($check['associates'] ?? 0) > 1) ? s("Tiers") : NULL,
			'accounting' => s("Montant en comptabilité"),
			'stated' => s("Cotisations appelées au titre de {year}", ['year' => $year]),
		];

		$h = $eFinancialYear->acceptCheck()
			? $this->getReconciliationTable($eStructure, $eFinancialYear, $check, $fields, $headers)
			: $this->getReconciliationReadOnly($fields);

		// La dette et le réglé ne se ventilent pas par personne : le compte de la caisse est unique.
		// Ils vivent donc sous la table et non dans une ligne, où ils se seraient répétés à l'identique.
		//
		// Rien du tout quand les deux sont nuls, et c'est important : cela ne veut pas dire que tout est
		// payé. Le compte de la caisse est alors soit soldé, soit jamais mouvementé — les deux se
		// confondent, `removeNullBalances()` retirant de la balance tout compte dont le solde est nul.
		// Le second cas est réel : vu sur une structure qui porte la contrepartie de ses cotisations sur
		// un compte 4458 et n'utilise pas le 431. Lui annoncer qu'il ne lui restait rien à régler serait
		// une affirmation sur un compte dont elle ne se sert pas.
		if(round($check['debt'], 2) !== 0.0 or round($check['paid'], 2) !== 0.0) {

			$h .= '<p class="color-muted">'.s("Au {date}, il restait {debt} à régler à la MSA, et {paid} lui avaient été versés dans l'exercice.", [
				'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
				'debt' => '<b>'.\util\TextUi::money($check['debt']).'</b>',
				'paid' => '<b>'.\util\TextUi::money($check['paid']).'</b>',
			]).'</p>';

		}

		$h .= $this->getSocialOther($eStructure, $eFinancialYear, $check);

		$h .= $this->getReconciliationSharedAccount($check);
		$h .= $this->getReconciliationAmbiguity($eStructure, $eFinancialYear, $check);

		foreach($check['balances'] as $accountLabel => $balance) {

			if($balance['gap'] === NULL or round($balance['gap'], 2) === 0.0) {
				continue;
			}

			// Un écart par avis, nommé par son compte : chaque exploitant a le sien, et un total ne
			// dirait pas lequel des trois ne concorde pas.
			$h .= $this->getReconciliationVerdict($eStructure, $eFinancialYear, $check, $balance['gap'], [
				'conform' => '',
				'missing' => s("{account} : il manque {value} de cotisations sur l'exercice", [
					'account' => 'n°'.$accountLabel,
					'value' => '<b>'.\util\TextUi::money(abs((float)$balance['gap'])).'</b>',
				]),
				'excess' => s("{account} : il y a {value} de cotisations en trop sur l'exercice", [
					'account' => 'n°'.$accountLabel,
					'value' => '<b>'.\util\TextUi::money(abs((float)$balance['gap'])).'</b>',
				]),
				'missingDetail' => s("La MSA a appelé plus que ce qui est enregistré. La différence se constate en charge de l'exercice et augmente ce qui reste dû à la caisse."),
				'excessDetail' => s("La comptabilité porte plus que ce que la MSA a appelé. La différence se reprend en diminution de la charge et de ce qui reste dû."),
			], $balance['entry'], $balance['eReconciliation'], (string)$accountLabel);

		}

		return $h;

	}

	/**
	 * Le point des cahiers de caisse, en table : un cahier par ligne, son état sur chaque colonne.
	 *
	 * Tous les cahiers, et non les seuls qui bloquent. Sur une structure qui en tient quatre, deux
	 * listes indifférenciées ne disaient ni lequel était en règle, ni ce qu'il fallait faire de
	 * chacun — et le total affiché en titre, 1 210 opérations, venait presque entièrement d'un seul
	 * journal Stripe.
	 *
	 * Les deux blocages sont sur des colonnes distinctes parce qu'ils appellent des gestes distincts :
	 * un cahier clôturé trop tôt se clôture depuis le cahier, des opérations en attente s'importent
	 * depuis le menu d'import. Le triangle est donc posé sur la colonne concernée, jamais sur la ligne.
	 */
	protected function closeCheckCash(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$endDate = \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE);

		$h = '<div class="util-overflow">';

			// Au téléphone, le tableau ne garde que les deux blocages : l'action mène au cahier, comme
			// son nom en première colonne, et le solde n'appelle aucun geste.
			$h .= '<table class="tr-even financial-year-reconciliation-table financial-year-reconciliation-table-compact">';

				$h .= '<thead><tr>';
					$h .= '<th>'.s("Cahier de caisse").'</th>';
					$h .= '<th>'.s("Validé jusqu'au").'</th>';
					$h .= '<th class="text-end">'.s("Opérations à importer").'</th>';
					// La date est dans l'en-tête, et non sous-entendue : le solde affiché n'est pas
					// celui d'aujourd'hui, et rien d'autre ne le dirait.
					$h .= '<th class="text-end hide-xs-down">'.s("Solde au {date}", ['date' => $endDate]).'</th>';
					$h .= '<th class="hide-xs-down"></th>';
				$h .= '</tr></thead>';

				$h .= '<tbody>';

					foreach($check['cRegister'] as $eRegister) {

						$h .= '<tr>';

							$h .= '<td><a href="'.\structure\StructureUi::urlCash($eRegister, $eStructure).'">'.\cash\RegisterUi::getName($eRegister).'</a></td>';

							$h .= '<td class="financial-year-reconciliation-flag">';
								$h .= ($eRegister['closedAt'] === NULL) ? '<span class="color-muted">'.s("jamais validé").'</span>' : \util\DateUi::numeric($eRegister['closedAt']);
								$h .= $this->getCashWarning($eRegister['isCloseBlocking']);
							$h .= '</td>';

							$h .= '<td class="text-end financial-year-reconciliation-flag">';
								$h .= $eRegister['toImport'];
								$h .= $this->getCashWarning($eRegister['isImportBlocking']);
							$h .= '</td>';

							$h .= '<td class="text-end financial-year-reconciliation-accounting hide-xs-down"><b>'.\util\TextUi::money($eRegister['closingBalance']).'</b></td>';

							$h .= '<td class="text-end hide-xs-down">'.$this->getCashAction($eStructure, $eRegister).'</td>';

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		$h .= $this->getCashCount($eStructure, $eFinancialYear, $check['cRegister']);

		return $h;

	}

	/**
	 * Une ligne par cahier en écart avec son compte au grand livre, les deux soldes côte à côte. Le compte mène au grand
	 * livre, où l'écart se cherche écriture par écriture, et le cahier à ses opérations. Sur un compte que plusieurs
	 * cahiers tiennent, le grand livre ne donne que la part du cahier (`ClosingLib::getCashLedgerAccounts()`).
	 */
	protected function closeCheckCashLedger(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		// Le point des cahiers, au-dessus, donne le solde brouillard compris : celui-ci ne compte que ce que la
		// comptabilité a reçu, et le libellé le dit pour que les deux montants ne se contredisent pas.
		$labelRegister = s("Solde importé du cahier au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]);

		$h = self::getCashLedgerExplanations($check);

		$h .= '<table class="util-table-stack">';

			$h .= '<thead><tr>';
				$h .= '<th>'.s("Cahier de caisse").'</th>';
				$h .= '<th>'.s("Compte").'</th>';
				$h .= '<th class="text-end">'.$labelRegister.'</th>';
				$h .= '<th class="text-end">'.s("Solde au grand livre").'</th>';
				$h .= '<th class="text-end">'.s("Écart").'</th>';
			$h .= '</tr></thead>';

			$h .= '<tbody>';

				foreach($check['accounts'] as $account) {

					$eRegister = $account['eRegister'];

					$h .= '<tr>';
						$h .= '<td class="util-list-subject"><a href="'.\structure\StructureUi::urlCash($eRegister, $eStructure).'">'.\cash\RegisterUi::getName($eRegister).'</a></td>';
						$h .= '<td data-label="'.s("Compte n°").'"><a href="'.$urlJournal.'/grand-livre?accountLabel='.$account['accountLabel'].'">'.$account['accountLabel'].'</a></td>';
						$h .= '<td class="text-end util-table-stack-block" data-label="'.$labelRegister.'">'.\util\TextUi::money($account['register']).'</td>';
						$h .= '<td class="text-end util-table-stack-block" data-label="'.s("Solde au grand livre").'">';
							$h .= \util\TextUi::money($account['journal']);
							if($account['isShared']) {
								$h .= ' <small class="color-muted">'.s("part de ce cahier").'</small>';
							}
						$h .= '</td>';
						$h .= '<td class="text-end util-table-stack-block" data-label="'.s("Écart").'"><b>'.\util\TextUi::money(abs($account['gap'])).'</b></td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le geste que ce cahier attend, sur le cahier lui-même.
	 *
	 * Un seul lien, quel que soit le nombre de gestes : les opérations en attente s'importent depuis
	 * le menu d'import, pas depuis le cahier, mais c'est dans le cahier qu'on les voit et c'est là
	 * qu'on le clôture. Le libellé dit donc ce qu'on va y trouver, pas ce qu'on y fera.
	 */
	private function getCashAction(\structure\Structure $eStructure, \cash\Register $eRegister): string {

		if($eRegister['isImportBlocking'] and $eRegister['isCloseBlocking']) {
			$label = s("Voir les opérations et valider");
		} else if($eRegister['isImportBlocking']) {
			$label = s("Voir les opérations");
		} else if($eRegister['isCloseBlocking']) {
			$label = s("Valider le cahier");
		} else {
			return '';
		}

		return '<a href="'.\structure\StructureUi::urlCash($eRegister, $eStructure).'" class="btn btn-outline-primary btn-sm">'.$label.'</a>';

	}

	/**
	 * Le rappel de compter physiquement la caisse, vide quand aucun cahier ne s'y prête.
	 *
	 * La valeur de ce point n'est pas dans ce qu'il calcule, elle est dans ce qu'il rappelle au bon
	 * moment : une caisse d'espèces est le seul cahier dont le solde puisse être faux sans qu'aucune
	 * écriture ne le trahisse. Un cahier de chèques ou de carte n'a rien à compter, et lui demander
	 * un geste qui n'existe pas pour lui serait une fausse consigne.
	 */
	private function getCashCount(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cRegister): string {

		$cRegisterToCount = $cRegister->find(fn($eRegister) => $eRegister['canCountCash']);

		if($cRegisterToCount->empty()) {
			return '';
		}

		// Un bloc d'information, pas une alerte : rien n'est en défaut, on rappelle un geste. Sans
		// util-block-icon, le bloc pose lui-même son info-circle en pseudo-élément.
		$h = '<div class="util-block-info mt-1">';

			$h .= '<div>';

				$h .= '<h4>'.s("Comptez votre caisse").'</h4>';

				foreach($cRegisterToCount as $eRegister) {

					// Le cahier est le sujet de la phrase : son nom porte un badge de couleur, qui se
					// lit bien en tête et couperait la phrase en deux au milieu.
					$arguments = [
						'register' => \cash\RegisterUi::getName($eRegister),
						'amount' => '<b>'.\util\TextUi::money($eRegister['closingBalance']).'</b>',
						'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
					];

					// Le montant compte le brouillard, que le solde du cahier ignore tant qu'il n'est pas
					// validé : sans le dire, l'utilisateur qui compare les deux croirait à une erreur.
					if($eRegister['closingDraft'] !== 0.0) {
						$h .= '<p>'.s("Votre {register} doit contenir {amount} au {date}, une fois que vous aurez validé les opérations en attente. Comptez-le avant de clôturer : après, l'écart ne pourra plus être écrit dans cet exercice.", $arguments).'</p>';
					} else {
						$h .= '<p>'.s("Votre {register} doit contenir {amount} au {date}. Comptez-le avant de clôturer : après, l'écart ne pourra plus être écrit dans cet exercice.", $arguments).'</p>';
					}

					$h .= '<a href="'.\structure\StructureUi::urlConnected('/cash/cash:updateBalance', $eStructure).'&id='.$eRegister['id'].'" class="btn btn-outline-primary">';
						$h .= \Asset::icon('plus-slash-minus').' '.s("Constater un écart de caisse");
					$h .= '</a>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que dit le point quand aucune cotisation n'a été enregistrée.
	 *
	 * Ni verdict ni reproche : le logiciel ne sait pas si l'exploitant a oublié de saisir ou s'il n'a
	 * réellement rien à déclarer, et les deux existent. Il pose la question et donne l'endroit où
	 * répondre. C'est la seule posture tenable, mais se taire n'en était pas une : le point
	 * disparaissait exactement dans le cas où il servait le plus.
	 */
	private function getSocialEmpty(\structure\Structure $eStructure, array $check): string {

		$h = '<div class="util-block-info">';

			$h .= '<h4>'.s("Avez-vous oublié de saisir vos cotisations ?").'</h4>';

			$h .= '<p>'.s("Il n'y a aucune écriture sur le compte des cotisations sociales personnelles de l'exploitant (n°{charge}) pour cet exercice, alors que la MSA en appelle chaque année. Vérifiez votre avis annuel avant de clôturer, car une cotisation oubliée fausse votre résultat.", [
				'charge' => \account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS,
			]).'</p>';

			if($check['hasEmployeeCharge']) {
				$h .= '<p>'.s("Le compte n°{employee} reçoit les cotisations de vos salariés. Si vous y avez passé vos propres cotisations, reclassez-les en n°{charge}.", [
					'employee' => \account\AccountSetting::EMPLOYEE_SOCIAL_CHARGE_CLASS,
					'charge' => \account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS,
				]).'</p>';
			}

			// La saisie, et non le grand livre : il serait vide, c'est précisément ce que le point
			// vient de dire. Le lien ouvre le panneau d'écriture, qui laisse l'utilisateur sur sa
			// clôture au lieu de l'en sortir.
			$h .= '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:create', $eStructure).'" class="btn btn-outline-primary">'.s("Enregistrer une écriture comptable").'</a>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les autres organismes sociaux des salariés, un compte par phrase, crédit moins débit : ce qui
	 * reste à leur régler, ou ce qui leur a été versé en trop.
	 */
	private function getSocialOther(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		$h = '';

		foreach($check['otherSocialAccounts'] as $account) {

			$arguments = [
				'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
				'value' => '<b>'.\util\TextUi::money(abs($account['total'])).'</b>',
				'number' => '<a href="'.$urlJournal.'/grand-livre?accountLabel='.$account['accountLabel'].'">'.$account['accountLabel'].'</a>',
			];

			$h .= '<p class="color-muted">'.($account['total'] > 0
				? s("Au {date}, il restait {value} à régler aux autres organismes sociaux de vos salariés, comme leur caisse de retraite complémentaire (n°{number}).", $arguments)
				: s("Au {date}, vos versements aux autres organismes sociaux de vos salariés dépassaient de {value} les cotisations enregistrées (n°{number}). Une cotisation manque peut-être.", $arguments)
			).'</p>';

		}

		return $h;

	}

	/** Le triangle posé sur la colonne qui bloque, et sur elle seule. */
	private function getCashWarning(bool $isBlocking): string {

		if($isBlocking === FALSE) {
			return '';
		}

		return ' <span class="color-warning">'.\Asset::icon('exclamation-triangle').'</span>';

	}

	/**
	 * Le point de TVA : ce qui reste au 31 décembre, et ce que la déclaration en dit.
	 *
	 * Deux lignes fixes, une par compte d'arrivée, et non une par compte mouvementé. Un montant ne
	 * porte pas son sens : devoir 10 224,72 € et se voir reconnaître un crédit de 10 224,72 €
	 * s'écrivent avec les mêmes chiffres, et la déclaration elle-même les met dans deux cases dont
	 * elle ne remplit jamais qu'une. La colonne comptable n'a donc un chiffre que sur la ligne que le
	 * solde désigne, et la colonne de saisie accepte l'une ou l'autre — c'est le seul endroit de
	 * l'écran où l'utilisateur peut dire que le logiciel s'est trompé de sens, et c'est l'écart le
	 * plus grave.
	 *
	 * L'écriture, elle, ne dépend pas de l'écart : elle vire les comptes de TVA vers leur compte
	 * d'arrivée, ce que la déclaration appelle et que presque personne ne fait. Elle est donc proposée
	 * avant toute saisie, sous la table.
	 */
	protected function closeCheckVat(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);
		$fields = [];

		foreach($check['balances'] as $accountLabel => $balance) {

			// Le numéro de ligne du formulaire avant le libellé : c'est par lui que l'exploitant
			// retrouve le montant sur sa déclaration, et il n'y a pas de raison de le faire chercher
			// dans un document de cinquante lignes.
			$line = $check['lines'][$balance['side']] ?? NULL;

			$fields[$accountLabel] = [
				'label' => (($line === NULL) ? '' : '<span class="financial-year-reconciliation-line">'.$line.'</span> ').match($balance['side']) {
					'debit' => s("TVA à décaisser"),
					'refund' => s("Remboursement de TVA demandé"),
					'credit' => s("Crédit de TVA à reporter"),
				},
				'name' => '<span class="color-muted">n°'.$accountLabel.'</span>',
				'url' => $urlJournal.'/grand-livre?accountLabel='.$accountLabel,
				'notes' => [],
				'stated' => $balance['stated'],
				'accounting' => $balance['accounting'],
				'gap' => $balance['gap'],
				'reference' => (string)$accountLabel,
				'eFile' => $balance['eFile'],
				'fileLabel' => s("Déposer la déclaration"),
			];

		}

		$headers = [
			'subject' => s("Au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]),
			'accounting' => s("En comptabilité"),
			'stated' => s("Sur votre déclaration"),
		];

		$h = $eFinancialYear->acceptCheck()
			? $this->getReconciliationTable($eStructure, $eFinancialYear, $check, $fields, $headers)
			: $this->getReconciliationReadOnly($fields);

		$h .= $this->getVatAccounts($urlJournal, $check);
		$h .= $this->getVatVerdict($eStructure, $eFinancialYear, $check);
		$h .= $this->getVatEntry($eStructure, $eFinancialYear, $check);

		return $h;

	}

	/**
	 * Le détail des soldes dont le net est tiré.
	 *
	 * Personne ne confronte un chiffre qu'il ne peut pas décomposer : le net est une soustraction
	 * entre des comptes que l'utilisateur reconnaît, et c'est en les voyant qu'il repère la période
	 * manquante ou la TVA d'immobilisation récupérée deux fois.
	 */
	private function getVatAccounts(string $urlJournal, array $check): string {

		// La colonne d'après n'a de sens que si un solde change : sans écriture proposée ni écriture
		// passée, elle répéterait la première à l'identique sur chaque ligne.
		$hasEntry = ($check['accounts'] !== [] and array_filter($check['accounts'], fn($account) => round($account['before'] - $account['after'], 2) !== 0.0) !== []);

		$h = \main\DesignUi::getTitle('h4', s("Soldes des comptes de TVA"), class: 'mt-2');

		$h .= '<div class="util-overflow">';

			// Au téléphone, quand une écriture change les soldes, l'en-tête et les cellules ne gardent que
			// la colonne d'après les écritures, proposées ou passées : c'est le solde qui reste à la clôture.
			$h .= '<table class="tr-even financial-year-reconciliation-table financial-year-reconciliation-table-compact">';

				$h .= '<thead><tr>';
					$h .= '<th>'.s("Compte").'</th>';
					// Une fois l'écriture passée, la première colonne n'est plus le solde d'aujourd'hui mais
					// celui d'avant, et la seconde devient l'actuel : les deux en-têtes basculent ensemble,
					// sinon la table annoncerait comme courant un solde qui ne l'est plus.
					$h .= '<th class="text-end'.($hasEntry ? ' hide-xs-down' : '').'">'.($check['isWritten'] ? s("Avant les écritures") : s("Solde actuel")).'</th>';

					if($hasEntry) {
						$h .= '<th class="text-end">'.($check['isWritten'] ? s("Solde actuel") : s("Après les écritures proposées")).'</th>';
					}

				$h .= '</tr></thead>';

				$h .= '<tbody>';

					foreach($check['accounts'] as $account) {

						$url = $urlJournal.'/grand-livre?accountLabel='.trim(encode($account['accountDetail']), '0');

						$h .= '<tr>';

							$h .= '<td>';
								$h .= '<a href="'.$url.'">n°'.encode($account['accountDetail']).'</a> ';
								$h .= encode($account['description']);
								$h .= $this->getVatAccountWarning($url, $account);
							$h .= '</td>';

							$h .= '<td class="text-end financial-year-reconciliation-accounting'.($hasEntry ? ' hide-xs-down' : '').'">'.($account['moved']
								? $this->getVatBalance($account['before'])
								: '<span class="color-muted">'.s("jamais mouvementé").'</span>'
							).'</td>';

							if($hasEntry) {
								$h .= '<td class="text-end financial-year-reconciliation-accounting">'.$this->getVatBalance($account['after']).'</td>';
							}

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qu'un solde de TVA a d'anormal, quand il a quelque chose d'anormal.
	 *
	 * Deux cas, tous deux vus sur des structures réelles et tous deux invisibles jusqu'ici : le
	 * virement ne les touche pas, et ils passaient donc pour des lignes ordinaires. Le logiciel ne
	 * peut pas les corriger tout seul — il ne sait pas ce que le solde représente —, mais se taire
	 * revenait à les laisser se recopier d'exercice en exercice.
	 */
	private function getVatAccountWarning(string $url, array $account): string {

		// Un compte qui en regroupe d'autres : on écrit sur ses sous-comptes, pas sur lui. Le solde
		// vient presque toujours d'un à-nouveau, et l'à-nouveau le recopiera indéfiniment.
		// Mesuré le 2026-08-24 : quatre bases de développement sur vingt et une en portent un.
		if($account['isRoot'] ?? FALSE) {

			return '<div class="color-warning">'.\Asset::icon('exclamation-triangle').' '.s("Ce compte en regroupe d'autres : on n'écrit pas dessus. Ventilez ce solde sur le sous-compte qui convient, ou soldez-le. Sinon, l'à-nouveau le recopiera sur chaque exercice.").'</div>';

		}

		// Le compte d'arrivée déjà mouvementé avant le virement. Vu sur une structure réelle : quatre
		// ventes dont la TVA collectée était partie au crédit du 44551 au lieu du 44571, pour 6,91 €
		// que le net ignorait. Mais le même solde peut être une déclaration comptabilisée et pas
		// encore payée, ce qui est parfaitement normal au 31 décembre. Le grand livre tranche en un
		// coup d'œil : des lignes en journal de vente ne sont pas une déclaration.
		if($account['wasAlreadyMoved'] ?? FALSE) {

			return '<div class="color-warning">'.\Asset::icon('exclamation-triangle').' '.s("Ce compte portait déjà un solde avant l'écriture de clôture. Ou bien votre dernière déclaration est comptabilisée mais pas encore payée, et c'est normal. Ou bien de la TVA est partie sur ce compte au lieu du sien, et il faut la corriger : <link>vérifiez les écritures</link>.", ['link' => '<a href="'.$url.'">']).'</div>';

		}

		return '';

	}

	/**
	 * Un solde de compte, avec son sens, ou le mot qui dit qu'il n'y en a plus.
	 *
	 * « Soldé » et non « 0,00 € » : c'est l'état qu'on cherche à atteindre, et un zéro se lit comme
	 * un montant alors que c'est un aboutissement.
	 */
	private function getVatBalance(float $amount): string {

		if(round($amount, 2) === 0.0) {
			return '<span class="color-success">'.s("soldé").'</span>';
		}

		return \util\TextUi::money(abs($amount)).' <span class="color-muted">'.$this->getBalanceLabel($amount).'</span>';

	}

	/**
	 * Ce que la confrontation donne, quand elle a eu lieu.
	 *
	 * Trois issues et non deux, parce qu'un désaccord de sens n'est pas un écart de montant : quand
	 * la comptabilité dégage un crédit et la déclaration une somme à payer, ce n'est pas une
	 * différence de chiffres, c'est un désaccord sur ce qu'on doit. Une période entière n'a
	 * probablement pas été saisie, et l'annoncer comme « 11 464,72 € d'écart » ferait chercher une
	 * erreur de saisie là où il manque une déclaration.
	 *
	 * Aucune écriture proposée dans les trois cas : un écart avec la déclaration se règle en
	 * corrigeant une saisie ou en rectifiant la déclaration, jamais par une écriture de clôture. Sauf
	 * l'arrondi de la déclaration à l'euro, que l'écriture de virement porte en 658 ou 758
	 * (`ReconciliationLib::getVatRoundingLines()`).
	 */
	private function getVatVerdict(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$urlAccounts = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/grand-livre?accountLabel='.\account\AccountSetting::VAT_CLASS;

		$stated = [];
		$accounting = [];

		// Les lignes et non le net : après l'écriture de virement, le net retombe à zéro alors que
		// les comptes d'arrivée portent enfin ce que la déclaration doit confirmer. Un verdict tiré du
		// net annonçait alors « tout concorde » quel que soit le montant saisi.
		foreach($check['balances'] as $balance) {

			if($balance['stated'] !== NULL and round($balance['stated'], 2) !== 0.0) {
				$stated[$balance['side']] = round($balance['stated'], 2);
			}

			if($balance['accounting'] !== NULL and round($balance['accounting'], 2) !== 0.0) {
				$accounting[$balance['side']] = round($balance['accounting'], 2);
			}

		}

		if($stated === []) {
			return '';
		}

		// La déclaration porte un montant du côté que la comptabilité ne porte pas, et la comptabilité
		// porte le sien de l'autre : ce n'est pas une différence de montant, c'est un désaccord sur ce
		// qui est dû.
		$opposite = array_diff_key($stated, $accounting);

		if($opposite !== [] and array_diff_key($accounting, $stated) !== []) {

			$side = array_key_first($opposite);
			$other = array_key_first(array_diff_key($accounting, $stated));

			$h = '<div class="util-block-warning mt-1">';
				$h .= '<div>';
					// Le crédit se dit de deux façons selon sa destination, mais il reste un crédit face
					// à une somme à payer : le message ne distingue que le sens.
					$h .= '<h4>'.(($side === 'debit')
						? s("Votre comptabilité dégage un crédit, votre déclaration une somme à payer")
						: s("Votre comptabilité porte une somme à payer, votre déclaration un crédit")
					).'</h4>';
					$h .= '<p>'.s("Ce n'est pas une différence de montant, c'est un désaccord sur ce que vous devez : une période entière n'a probablement pas été saisie, ou une TVA a été récupérée deux fois. À régler avant de clôturer.").'</p>';
					$h .= '<div class="color-muted mb-1">'.s("Votre déclaration porte {stated}, votre comptabilité {accounting}.", [
						'stated' => '<b>'.\util\TextUi::money($stated[$side]).'</b>',
						'accounting' => '<b>'.\util\TextUi::money($accounting[$other]).'</b>',
					]).'</div>';
					$h .= '<a href="'.$urlAccounts.'" class="btn btn-outline-primary btn-sm">'.s("Voir le grand livre des comptes de TVA").'</a>';
				$h .= '</div>';
			$h .= '</div>';

			return $h;

		}

		$gaps = [];

		foreach($check['balances'] as $balance) {

			if($balance['gap'] !== NULL and round($balance['gap'], 2) !== 0.0) {
				$gaps[] = round($balance['gap'], 2);
			}

		}

		if($gaps === []) {
			return '<div class="financial-year-reconciliation-verdict color-success">'.\Asset::icon('check-circle').' '.s("Votre comptabilité et votre déclaration concordent.").'</div>';
		}

		// Un arrondi n'est pas un écart de fond : l'écriture proposée le porte, comme la liquidation.
		if($check['rounding'] !== []) {

			$eAccountRounding = $check['rounding'][0]['eAccount'];

			$h = '<div class="util-block-info mt-1">';
				$h .= '<div>';
					$h .= '<h4>'.s("{value} d'arrondi entre votre comptabilité et votre déclaration", ['value' => \util\TextUi::money($check['rounding'][0]['amount'])]).'</h4>';
					$h .= '<p>'.s("Votre déclaration est arrondie à l'euro le plus proche sur chaque ligne, alors que votre comptabilité va jusqu'au centime. En enregistrant l'écriture proposée, vous passez cette différence au compte {account}.", ['account' => encode($eAccountRounding['class'].' '.$eAccountRounding['description'])]).'</p>';
				$h .= '</div>';
			$h .= '</div>';

			return $h;

		}

		$h = '<div class="util-block-warning mt-1">';
			$h .= '<div>';
				$h .= '<h4>'.s("{value} d'écart entre votre comptabilité et votre déclaration", ['value' => \util\TextUi::money(abs(array_sum($gaps)))]).'</h4>';
				$h .= '<p>'.s("Aucune écriture de clôture ne corrige cet écart. Ou bien une facture a été saisie avec sa TVA après l'envoi de la déclaration, et il faudra la rectifier auprès des impôts. Ou bien une TVA a été récupérée à tort, et c'est la saisie qu'il faut corriger.").'</p>';
				$h .= '<a href="'.$urlAccounts.'" class="btn btn-outline-primary btn-sm">'.s("Voir le grand livre des comptes de TVA").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'écriture de virement, proposée avant toute saisie.
	 *
	 * C'est le seul défaut que ce point sache établir tout seul : les comptes de TVA ne sont pas
	 * soldés, et l'écriture qui les solde manque. Mesuré sur les bases de développement, cinq bases
	 * sur dix-huit seulement portent un mouvement sur un compte 44551 ou 44567 — le geste n'est
	 * presque jamais fait. Rien ne justifie donc de le retenir derrière un champ facultatif : un
	 * utilisateur pressé écrit et passe, son exercice est déjà mieux tenu.
	 *
	 * Vide quand il n'y a rien à virer, ou quand le compte d'arrivée manque au plan. Ce second cas
	 * ne devrait pas se produire — les deux comptes sont dans les trois plans génériques et dans les
	 * vingt plans de développement —, mais un plan se modifie, et proposer une écriture sur un compte
	 * inexistant serait une impasse. Ce cas-là est dit, plutôt que tu.
	 */
	private function getVatEntry(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		// L'écriture déjà passée se montre quand même : le net est alors nul, puisqu'elle a soldé les
		// comptes, et sans cela l'écran ne dirait même pas que la clôture a écrit quelque chose.
		if(($check['isWritten'] ?? FALSE) and $check['entry'] === []) {

			$h = '<div class="financial-year-reconciliation-entry mt-1">';

				$h .= \main\DesignUi::getTitle('h4', s("Écritures passées"));
				$h .= $this->getReconciliationEntryTable($check['written'], self::getReconciliationDescription($check['key'], $eFinancialYear));

				$h .= '<div class="util-card-buttons mt-1">';
					// Filtré sur le groupe : la date seule ramènerait toutes les écritures du 31 décembre,
					// et l'utilisateur devrait retrouver les siennes au milieu.
					$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/livre-journal?hash='.encode($check['writtenHash']).'" class="btn btn-outline-primary btn-sm">'.s("Voir au livre journal").'</a>';
				$h .= '</div>';

			$h .= '</div>';

			return $h;

		}

		// L'arrondi se propose aussi sur un virement déjà passé, quand il n'y a plus rien à virer
		if(round($check['net'], 2) === 0.0 and $check['rounding'] === []) {
			return '';
		}

		if($check['entry'] === []) {

			$h = '<div class="util-block-info mt-1">';
				$h .= '<div>';
					$h .= '<h4>'.s("Vos comptes de TVA ne sont pas soldés").'</h4>';
					$h .= '<p>'.s("Après votre dernière déclaration, ils se virent en TVA à décaisser (n°{debit}) ou en crédit de TVA à reporter (n°{credit}). Ces deux comptes ont disparu de votre plan comptable : recréez celui qui vous concerne pour que la clôture puisse proposer l'écriture.", [
						'debit' => \financialYear\ReconciliationLib::VAT_DEBIT,
						'credit' => \financialYear\ReconciliationLib::VAT_CREDIT,
					]).'</p>';
					$h .= '<a href="'.\structure\StructureUi::urlConnected('/account/', $eStructure).'&classPrefix='.\account\AccountSetting::VAT_CLASS.'" class="btn btn-outline-primary">'.s("Voir le plan comptable").'</a>';
				$h .= '</div>';
			$h .= '</div>';

			return $h;

		}

		$isWritten = ($check['isWritten'] ?? FALSE);

		$h = '<div class="financial-year-reconciliation-entry mt-1">';

			$h .= \main\DesignUi::getTitle('h4', $isWritten ? s("Écritures passées") : s("Écritures proposées"));

			$h .= $this->getReconciliationEntryTable($check['entry'], self::getReconciliationDescription($check['key'], $eFinancialYear));

			if($eFinancialYear->acceptCheck()) {
				$h .= $this->getVatEntryButtons($eStructure, $eFinancialYear, $check, $isWritten);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le bouton qui enregistre, ou le choix de la destination du crédit quand rien ne l'a établie.
	 *
	 * Un crédit de TVA se reporte sur l'exercice suivant ou se fait rembourser, et les deux vont sur
	 * des comptes différents : le report reste une dette de l'État envers nous qui s'imputera, le
	 * remboursement devient une créance qu'on encaissera. Le logiciel ne peut pas choisir — mesuré,
	 * quatre structures de développement font l'un et quatre l'autre — et un défaut se tromperait une
	 * fois sur deux sur un compte de bilan.
	 *
	 * Deux boutons plutôt qu'un sélecteur suivi d'un bouton : le choix et son effet sont le même
	 * geste, et un sélecteur laissé sur sa valeur par défaut se valide sans être lu.
	 */
	private function getVatEntryButtons(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, bool $isWritten): string {

		$form = new \util\FormUi();

		$attributes = [
			'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/:doWriteReconciliationEntry', $eStructure),
			'post-id' => $eFinancialYear['id'],
			'post-check-key' => $check['key'],
			'post-reference' => '',
			'post-insurance' => 0,
			// mousedown et non click : le délégué de `[data-ajax]` écoute en capture et coupe la
			// propagation, si bien qu'un onclick posé sur le bouton n'est jamais atteint.
			'onmousedown' => 'FinancialYearReconciliation.remember(this);',
		];

		$h = '';

		// Le choix ne se pose que sur un crédit, et seulement tant que rien ne l'a tranché : une
		// déclaration menée à son terme le dit, une écriture déjà passée aussi.
		if($check['net'] > 0 and $check['creditDestination'] === NULL) {

			$h .= '<div class="util-block-info mt-1">';
				$h .= '<div>';
					$h .= '<h4>'.s("Que faites-vous de ce crédit de TVA ?").'</h4>';
					$h .= '<p>'.s("Reporté, il s'imputera sur la TVA de l'exercice suivant. Remboursé, il devient une créance sur l'État que vous encaisserez. Les deux ne vont pas sur le même compte, et votre déclaration dit lequel vous avez choisi.").'</p>';

					$h .= '<div class="util-card-buttons">';

						$h .= $form->button(s("Le reporter"), ['class' => 'btn btn-outline-primary', 'post-destination' => \financialYear\ReconciliationLib::VAT_REPORT] + $attributes);
						$h .= $form->button(s("En demander le remboursement"), ['class' => 'btn btn-outline-primary', 'post-destination' => \financialYear\ReconciliationLib::VAT_REFUND] + $attributes);

					$h .= '</div>';
				$h .= '</div>';
			$h .= '</div>';

			return $h;

		}

		$h .= '<div class="util-card-buttons mt-1">';

			$h .= $form->button(
				$isWritten ? s("Réenregistrer ces écritures") : s("Enregistrer ces écritures"),
				['class' => 'btn '.($isWritten ? 'btn-outline-primary' : 'btn-primary'), 'post-destination' => $check['creditDestination'] ?? \financialYear\ReconciliationLib::VAT_REPORT] + $attributes
			);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le point des emprunts : une ligne par compte, chacune avec son tableau et son écart.
	 *
	 * Le seul des quatre points à pièce extérieure qui soit pluriel. Un montant unique ne tiendrait
	 * pas : un exercice peut porter neuf comptes 16, avec neuf banques et neuf tableaux, et un écart
	 * global ne dirait pas lequel corriger.
	 */
	protected function closeCheckLoan(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$fields = [];

		foreach($check['balances'] as $accountLabel => $balance) {

			$fields[$accountLabel] = [
				'label' => 'n°'.($balance['accountDetail'] ?: $accountLabel),
				'name' => encode($balance['accountLabel']),
				'url' => \structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/grand-livre?accountLabel='.$accountLabel,
				// Ce qui a été remboursé de capital dans l'exercice : le débit du compte, hors la part
				// débitrice de l'à-nouveau, qui n'est pas un flux de l'année. Ce n'est pas ce qui se
				// confronte au tableau, mais c'est ce qui rend un écart intelligible, puisque c'est le
				// seul flux de l'année où il a pu naître.
				'notes' => [s("{value} remboursés dans l'exercice", \util\TextUi::money(round($balance['debit'] - $balance['openingDebit'], 2)))],
				'stated' => $balance['stated'],
				'accounting' => $balance['capital'],
				'gap' => $balance['gap'],
				'reference' => (string)$accountLabel,
				'eFile' => $balance['eFile'],
				'fileLabel' => s("Déposer le tableau"),
			];

		}

		$headers = [
			'subject' => s("Emprunt"),
			'accounting' => s("Montant en comptabilité"),
			'stated' => s("Capital restant dû sur le tableau d'amortissement au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]),
		];

		$h = $eFinancialYear->acceptCheck()
			? $this->getReconciliationTable($eStructure, $eFinancialYear, $check, $fields, $headers)
			: $this->getReconciliationReadOnly($fields);

		$h .= $this->getReconciliationAmbiguity($eStructure, $eFinancialYear, $check);

		if($check['loanSchedule'] !== [] and $check['loanSchedule']['cLoan']->notEmpty()) {
			$h .= self::getLoanScheduleNote(p("{value} restant dû au {date} selon l'échéancier de {loans}", "{value} restant dû au {date} selon les échéanciers de {loans}", $check['loanSchedule']['cLoan']->count(), [
				'value' => \util\TextUi::money($check['loanSchedule']['remaining']),
				'date' => \util\DateUi::numeric($check['loanSchedule']['date'], \util\DateUi::DATE),
				'loans' => self::getLoanLinks($eStructure, $check['loanSchedule']['cLoan']),
			]));
		}

		foreach($check['balances'] as $accountLabel => $balance) {

			// Un emprunt débiteur n'a pas d'écriture d'intérêts à proposer, quel que soit l'écart : il
			// lui manque du capital, et le bloc dit d'où il vient probablement. Le bloc suit le statut du
			// point, que seul getChecks() décide : au livre des recettes, aucun bilan ne présente
			// l'emprunt, et le point reste informatif.
			if($check['hasDebit'] and $balance['isDebit']) {
				$h .= $this->getLoanDebit($eStructure, $eFinancialYear, $check, (string)$accountLabel, $balance);
				continue;
			}

			if($balance['gap'] === NULL or round($balance['gap'], 2) === 0.0) {
				continue;
			}

			// Un écart par emprunt, nommé par son compte : un total global ne dirait pas lequel des
			// neuf tableaux ne concorde pas, et c'est précisément ce qu'il faut savoir.
			$h .= $this->getReconciliationVerdict($eStructure, $eFinancialYear, $check, $balance['gap'], [
				'conform' => '',
				'missing' => s("Emprunt {account} : il manque {value} de capital en comptabilité", [
					'account' => 'n°'.($balance['accountDetail'] ?: $accountLabel),
					'value' => '<b>'.\util\TextUi::money(abs((float)$balance['gap'])).'</b>',
				]),
				'excess' => s("Emprunt {account} : la comptabilité porte {value} de capital de plus que le tableau", [
					'account' => 'n°'.($balance['accountDetail'] ?: $accountLabel),
					'value' => '<b>'.\util\TextUi::money(abs((float)$balance['gap'])).'</b>',
				]),
				'missingDetail' => s("C'est le défaut le plus courant : une échéance passée en totalité en remboursement de capital, alors qu'elle contenait aussi des intérêts et, le plus souvent, l'assurance emprunteur. L'écriture rétablit la ventilation."),
				'excessDetail' => s("Une échéance de l'année n'a peut-être pas été enregistrée, ou du capital a été passé en intérêts. Vérifiez les échéances de l'exercice avant de clôturer."),
			], $balance['entry'], $balance['eReconciliation'], (string)$accountLabel);

		}

		return $h;

	}

	/**
	 * Les intérêts de l'année, emprunt par emprunt, et leur total confronté au pied de la table à celui de
	 * la comptabilité. Une écriture d'échéance ne dit pas à quel emprunt revient son intérêt : la colonne
	 * comptable n'a de montant qu'au total, et l'écart ne se lit que là.
	 *
	 * La pièce est le tableau déposé pour le capital, que la ligne montre sans proposer de le remplacer :
	 * il se gère au point des emprunts.
	 */
	protected function closeCheckLoanInterest(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$fields = [];

		foreach($check['balances'] as $accountLabel => $balance) {

			$fields[$accountLabel] = [
				'label' => 'n°'.($balance['accountDetail'] ?: $accountLabel),
				'name' => encode($balance['accountLabel']),
				'url' => \structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/grand-livre?accountLabel='.$accountLabel,
				'stated' => $balance['stated'],
				'accounting' => NULL,
				'gap' => NULL,
				'reference' => (string)$accountLabel,
				'eFile' => $balance['eFile'],
				'fileCheckKey' => \financialYear\ReconciliationLib::CHECK_LOAN,
				'fileLabel' => NULL,
				'fileEmpty' => s("Aucun tableau déposé"),
			];

		}

		$headers = [
			'subject' => s("Emprunt"),
			'accounting' => s("Montant en comptabilité"),
			'stated' => s("Intérêts de l'exercice sur le tableau d'amortissement"),
			'file' => s("Tableau d'amortissement"),
		];

		$foot = '<tfoot>';
			$foot .= '<tr class="tr-bold">';
				$foot .= '<td>'.s("Total").'</td>';
				$foot .= '<td class="text-end financial-year-reconciliation-accounting">'.\util\TextUi::money($check['total']).'</td>';
				$foot .= '<td class="text-end">'.($check['stated'] === NULL ? \util\TextUi::none() : \util\TextUi::money($check['stated'])).'</td>';
				$foot .= '<td class="financial-year-reconciliation-state">'.self::getReconciliationState($check['gap']).'</td>';
				$foot .= '<td></td>';
			$foot .= '</tr>';
		$foot .= '</tfoot>';

		if($eFinancialYear->acceptCheck()) {
			$h = $this->getReconciliationTable($eStructure, $eFinancialYear, $check, $fields, $headers, $foot);
		} else {

			// Sans la table, le total comptable n'a plus de pied où se lire : il se dit avec les comptes
			// qu'il additionne.
			$h = '<dl class="util-presentation util-presentation-1 mb-1">';
				$h .= '<dt>'.($eFinancialYear->isAgriculturalPlan()
					? s("Intérêts d'emprunt en comptabilité, comptes n°6611 à n°6613")
					: s("Intérêts d'emprunt en comptabilité, compte n°6611 sans le n°66117")
				).'</dt>';
				$h .= '<dd><b>'.\util\TextUi::money($check['total']).'</b></dd>';
			$h .= '</dl>';

			$h .= $this->getReconciliationReadOnly($fields);

		}

		$h .= $this->getReconciliationAmbiguity($eStructure, $eFinancialYear, $check);

		if($check['loanSchedule'] !== []) {
			$h .= self::getLoanScheduleNote(p("{value} d'intérêts dans l'exercice selon l'échéancier de {loans}", "{value} d'intérêts dans l'exercice selon les échéanciers de {loans}", $check['loanSchedule']['cLoanInterest']->count(), [
				'value' => \util\TextUi::money($check['loanSchedule']['interest']),
				'loans' => self::getLoanLinks($eStructure, $check['loanSchedule']['cLoanInterest']),
			]));
		}

		$value = '<b>'.\util\TextUi::money(abs((float)$check['gap'])).'</b>';

		$h .= $this->getReconciliationVerdict($eStructure, $eFinancialYear, $check, $check['gap'], [
			'conform' => '',
			'missing' => s("Vos intérêts d'emprunt en comptabilité sont inférieurs de {value} à vos tableaux", ['value' => $value]),
			'excess' => s("Vos intérêts d'emprunt en comptabilité dépassent de {value} vos tableaux", ['value' => $value]),
			'missingDetail' => s("Une part des intérêts est peut-être restée dans le remboursement du capital, et le point des emprunts montre alors son propre écart. Elle a pu également être enregistrée en agios ou en frais bancaires."),
			'excessDetail' => self::withAccrualDetail(
				$eFinancialYear,
				s("Les intérêts d'un découvert ou d'un crédit de trésorerie ont peut-être été enregistrés avec ceux de vos emprunts, ou l'assurance de l'emprunt, ou une échéance l'a été deux fois."),
				s("Les intérêts courus à la clôture comptent aussi en comptabilité sans figurer sur les échéances de l'exercice.")
			),
		]);

		return $h;

	}

	/**
	 * Ce que disent les échéanciers des emprunts, sous le point, comme la note des intitulés ambigus. Le chiffre
	 * se montre à côté de la saisie et ne la pré-remplit pas : un montant proposé se valide sans être lu.
	 */
	private static function getLoanScheduleNote(string $text): string {
		return '<p class="color-muted">'.\Asset::icon('bank').' '.$text.'</p>';
	}

	/** Les emprunts, chacun vers sa fiche. */
	private static function getLoanLinks(\structure\Structure $eStructure, \Collection $cLoan): string {
		return implode(', ', $cLoan->makeArray(fn(\loan\Loan $eLoan) => '<a href="'.\loan\LoanUi::url($eLoan, $eStructure).'">'.encode($eLoan['name']).'</a>'));
	}

	protected function closeCheckPlacement(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		return $this->closeCheckBalances($eStructure, $eFinancialYear, $check, [
			'subject' => s("Placement"),
			'accounting' => s("Montant en comptabilité"),
			'stated' => s("Montant placé sur le relevé au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]),
		], s("Déposer le relevé"), [
			'missing' => fn(string $account, string $value) => s("Le solde du compte {account} est inférieur de {value} à votre relevé", ['account' => $account, 'value' => $value]),
			'excess' => fn(string $account, string $value) => s("Le solde du compte {account} dépasse de {value} votre relevé", ['account' => $account, 'value' => $value]),
			'missingDetail' => s("Un versement ou un achat de titres n'a peut-être pas été enregistré sur ce compte."),
			'excessDetail' => s("Un retrait, une vente ou un remboursement n'a peut-être pas été enregistré sur ce compte."),
		]);

	}

	/**
	 * Les écritures du dépôt d'abord, puis la confrontation de chaque compte à son justificatif : ce sont
	 * les écritures qui disent quel bail ou quel contrat chercher.
	 */
	protected function closeCheckDeposit(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$h = new \journal\JournalUi()->list($eStructure, NULL, $check['cOperationDeposit'], $eFinancialYear, readonly: TRUE);

		$h .= '<p class="mt-1">'.s("Comparez le solde de chaque compte au montant prévu par le bail, le contrat ou l'attestation de celui qui détient le dépôt.").'</p>';

		$h .= $this->closeCheckBalances($eStructure, $eFinancialYear, $check, [
			'subject' => s("Compte"),
			'accounting' => s("Montant en comptabilité"),
			'stated' => s("Montant sur le justificatif"),
		], s("Déposer le justificatif"), [
			'missing' => fn(string $account, string $value) => s("Le solde du compte {account} est inférieur de {value} à votre justificatif", ['account' => $account, 'value' => $value]),
			'excess' => fn(string $account, string $value) => s("Le solde du compte {account} dépasse de {value} votre justificatif", ['account' => $account, 'value' => $value]),
			'missingDetail' => s("Un dépôt versé n'a peut-être pas été enregistré sur ce compte, ou il l'a été en charge."),
			'excessDetail' => s("Un dépôt qui vous a été rendu, ou que le bailleur a gardé, n'a peut-être pas été enregistré."),
		]);

		return $h;

	}

	/**
	 * Un compte par ligne confronté à sa pièce, et un écart par compte, nommé : un total ne dirait pas
	 * lequel des justificatifs ne concorde pas.
	 *
	 * @param array $words Les titres en closure, qui reçoivent le compte et le montant de l'écart.
	 */
	private function closeCheckBalances(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, array $headers, string $fileLabel, array $words): string {

		$fields = [];

		foreach($check['balances'] as $accountLabel => $balance) {

			$fields[$accountLabel] = [
				'label' => 'n°'.($balance['accountDetail'] ?: $accountLabel),
				'name' => encode($balance['accountLabel']),
				'url' => \structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/grand-livre?accountLabel='.$accountLabel,
				'stated' => $balance['stated'],
				'accounting' => $balance['amount'],
				'gap' => $balance['gap'],
				'reference' => (string)$accountLabel,
				'eFile' => $balance['eFile'],
				'fileLabel' => $balance['hasFile'] ? $fileLabel : NULL,
			];

		}

		$h = $eFinancialYear->acceptCheck()
			? $this->getReconciliationTable($eStructure, $eFinancialYear, $check, $fields, $headers)
			: $this->getReconciliationReadOnly($fields);

		$h .= $this->getReconciliationAmbiguity($eStructure, $eFinancialYear, $check);
		$h .= $this->getBalanceVerdicts($eStructure, $eFinancialYear, $check, $words);

		return $h;

	}

	private function getBalanceVerdicts(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, array $words): string {

		$h = '';

		foreach($check['balances'] as $accountLabel => $balance) {

			if($balance['gap'] === NULL) {
				continue;
			}

			$account = 'n°'.($balance['accountDetail'] ?: $accountLabel);
			$value = '<b>'.\util\TextUi::money(abs((float)$balance['gap'])).'</b>';

			$h .= $this->getReconciliationVerdict($eStructure, $eFinancialYear, $check, $balance['gap'], [
				'conform' => '',
				'missing' => $words['missing']($account, $value),
				'excess' => $words['excess']($account, $value),
				'missingDetail' => $words['missingDetail'],
				'excessDetail' => $words['excessDetail'],
			]);

		}

		return $h;

	}

	/**
	 * Le cachet de la comptabilité à l'engagement, encore en bêta : sur le titre d'un écran ou d'une
	 * section qui n'existe qu'à l'engagement, et à côté du label d'une valeur qui ne se lit que là.
	 */
	public static function getAccrualBeta(): string {
		return '<span class="util-stamp ml-1">'.s("Bêta").'</span>';
	}

	/**
	 * À l'engagement, la comptabilité porte à la clôture ce qui est acquis sans être échu : intérêts
	 * courus, congés payés. Aucune pièce de l'exercice ne les montre, et un excédent peut venir de là. La
	 * trésorerie n'en enregistre aucun, ni le livre des recettes, ni un exercice où la porte de
	 * l'engagement est fermée (FinancialYear::isAccrualEnabled()).
	 */
	private static function withAccrualDetail(FinancialYear $eFinancialYear, string $detail, string $accrual): string {

		return $eFinancialYear->isAccrualEnabled() ? $detail.' '.$accrual : $detail;

	}

	/**
	 * Le solde de chaque compte 512 confronté au relevé du dernier jour.
	 *
	 * Le montant en comptabilité reste le solde du compte, celui que l'utilisateur retrouve au grand
	 * livre ; les opérations sans écriture se disent sous le compte et entrent dans l'écart, puisque le
	 * relevé, lui, les porte déjà. Aucune écriture n'est proposée : un écart bancaire est une opération
	 * manquante ou mal saisie, que seule la banque désigne.
	 */
	protected function closeCheckBank(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		if($check['balances'] === []) {
			return '';
		}

		$fields = $this->getBankFields($eStructure, $eFinancialYear, $check);

		$headers = [
			'subject' => s("Compte bancaire"),
			'accounting' => s("Montant en comptabilité"),
			'stated' => s("Solde du relevé au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]),
		];

		$h = $eFinancialYear->acceptCheck()
			? $this->getReconciliationTable($eStructure, $eFinancialYear, $check, $fields, $headers)
			: $this->getReconciliationReadOnly($fields);

		foreach($check['balances'] as $accountLabel => $balance) {

			// Un écart par compte, nommé : un total ne dirait pas lequel des relevés ne concorde pas. Le
			// sens ne change pas la phrase, la cause étant la même des deux côtés.
			$title = s("Le compte {account} a un écart de {value} avec votre relevé", [
				'account' => 'n°'.($balance['accountDetail'] ?: $accountLabel),
				'value' => \util\TextUi::money(abs((float)$balance['gap'])),
			]);

			$amounts = [
				'completed' => \util\TextUi::money($balance['completed']),
				'stated' => \util\TextUi::money((float)$balance['stated']),
			];

			$detail = ($balance['nWaiting'] === 0)
				? s("Votre comptabilité affiche {completed}, contre {stated} sur votre relevé.", $amounts)
				: p(
					"Une fois l'opération sans écriture enregistrée, votre comptabilité afficherait {completed}, contre {stated} sur votre relevé.",
					"Une fois les {value} opérations sans écriture enregistrées, votre comptabilité afficherait {completed}, contre {stated} sur votre relevé.",
					$balance['nWaiting'],
					$amounts
				);

			$h .= $this->getReconciliationVerdict($eStructure, $eFinancialYear, $check, $balance['gap'], [
				'conform' => '',
				'missing' => $title,
				'excess' => $title,
				'missingDetail' => $detail,
				'excessDetail' => $detail,
			]);

		}

		return $h;

	}

	/**
	 * Une ligne de la table par compte 512, avec sous le compte les opérations qui attendent leur
	 * écriture, en lien vers l'écran des opérations filtré sur leur compte bancaire.
	 */
	protected function getBankFields(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): array {

		$fields = [];

		foreach($check['balances'] as $accountLabel => $balance) {

			$notes = [];

			if($balance['nWaiting'] > 0) {

				$url = new \bank\CashflowOmniboxUi()->getUrl($eStructure, [], [
					'status' => \bank\Cashflow::WAITING,
					'periodStart' => $eFinancialYear['startDate'],
					'periodEnd' => $eFinancialYear['endDate'],
				], [
					'bankAccount' => $balance['cBankAccount']->first()['id'],
				]);

				$notes[] = '<a href="'.$url.'">'.p("{value} opération sans écriture pour {amount}", "{value} opérations sans écriture pour {amount}", $balance['nWaiting'], [
					'amount' => \util\TextUi::money($balance['waitingNet']),
				]).'</a>';

			}

			$fields[$accountLabel] = [
				'label' => 'n°'.($balance['accountDetail'] ?: $accountLabel),
				'name' => encode($balance['name']),
				'url' => \structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/grand-livre?accountLabel='.$accountLabel,
				'notes' => $notes,
				'stated' => $balance['stated'],
				'accounting' => $balance['balance'],
				'gap' => $balance['gap'],
				'reference' => (string)$accountLabel,
				'eFile' => $balance['eFile'],
				'fileLabel' => s("Déposer le relevé"),
			];

		}

		return $fields;

	}

	/**
	 * Les opérations bancaires de l'exercice sans écriture, comptées par compte bancaire et par sens.
	 *
	 * Le point ne les liste pas : leur nombre va jusqu'au millier, et c'est l'écran des opérations qui
	 * porte les gestes pour leur donner une écriture. Chaque nombre y mène, filtré sur son compte et
	 * son sens.
	 */
	protected function closeCheckBankCashflow(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		if($check['cCashflow']->empty()) {
			return '';
		}

		$getCell = function(\bank\Cashflow $eCashflow, string $type, int $count, float $value) use($eStructure, $eFinancialYear, $check): string {

			if($count === 0) {
				return '0';
			}

			$amount = \util\TextUi::money($value);

			// L'écran des opérations ne montre une opération que sur son compte bancaire. Sans compte, il
			// ne sert que si un import attend le sien : son bloc, au-dessus de l'écran, porte le geste.
			if($eCashflow['account']->empty() and $check['cImportWaiting']->empty()) {
				return s("{value} pour {amount}", ['value' => $count, 'amount' => $amount]);
			}

			$url = new \bank\CashflowOmniboxUi()->getUrl($eStructure, [], [
				'status' => \bank\Cashflow::WAITING,
				'type' => $type,
				'periodStart' => $eFinancialYear['startDate'],
				'periodEnd' => $eFinancialYear['endDate'],
			], [
				'bankAccount' => $eCashflow['account']->empty() ? NULL : $eCashflow['account']['id'],
			]);

			return s("{link}{value}{linkEnd} pour {amount}", [
				'link' => '<a href="'.$url.'">',
				'value' => $count,
				'linkEnd' => '</a>',
				'amount' => $amount,
			]);

		};

		$h = '<div class="util-overflow">';

			$h .= '<table class="tr-even">';

				$h .= '<thead><tr>';
					$h .= '<th>'.s("Compte bancaire").'</th>';
					$h .= '<th class="text-end">'.s("Encaissements").'</th>';
					$h .= '<th class="text-end">'.s("Paiements").'</th>';
				$h .= '</tr></thead>';

				$h .= '<tbody>';

					foreach($check['cCashflow'] as $eCashflow) {

						$h .= '<tr>';

							$h .= '<td>';
								// Le compte bancaire d'une opération est facultatif au schéma : sans lui, la ligne se compte à part.
								if($eCashflow['account']->empty()) {
									$h .= '<span class="color-muted">'.s("Sans compte bancaire").'</span>';
								} else {
									$h .= ($eCashflow['accountLabel'] === NULL ? '' : '<b>n°'.$eCashflow['accountLabel'].'</b> ');
									$h .= encode($eCashflow['account']['description']);
								}
							$h .= '</td>';

							$h .= '<td class="text-end">'.$getCell($eCashflow, \bank\Cashflow::CREDIT, $eCashflow['nCredit'], $eCashflow['credit']).'</td>';
							$h .= '<td class="text-end">'.$getCell($eCashflow, \bank\Cashflow::DEBIT, $eCashflow['nDebit'], $eCashflow['debit']).'</td>';

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les groupes d'écritures sans pièce, chacun avec les gestes qui le lèvent (R-51) : sa pièce, saisie
	 * par « Modifier l'écriture », ou un justificatif, rattaché au groupe saisi à la main ou à l'opération
	 * bancaire ou à la ligne de caisse dont il est issu (G4-9). Plusieurs cibles ouvrent un menu.
	 */
	protected function closeCheckDocument(\structure\Structure $eStructure, array $check): string {

		if($check['cOperation']->empty()) {
			return '';
		}

		$hasProof = $eStructure->acceptProof();

		$h = '<div class="util-overflow">';

			$h .= '<table class="tr-even">';

				$h .= '<thead><tr>';
					$h .= '<th class="hide-xs-down">'.s("Date").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '<th class="hide-xs-down"></th>';
				$h .= '</tr></thead>';

				$h .= '<tbody>';

					foreach($check['cOperation'] as $eOperation) {

						$buttons = '';

						if($eOperation->assertUpdateFromRead()) {
							$buttons .= '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:update', $eStructure).'&id='.$eOperation['id'].'" class="btn btn-xs btn-outline-primary">'.s("Indiquer un numéro de pièce").'</a>';
						}

						if($hasProof) {
							$buttons .= $this->getDocumentAttachButton($eOperation);
						}

						$h .= '<tr>';
							$h .= '<td class="hide-xs-down">'.\util\DateUi::numeric($eOperation['groupDate'], \util\DateUi::DATE).'</td>';
							// Sur un téléphone, la date et les gestes passent sous le libellé, que deux boutons côte à côte écraseraient
							$h .= '<td>';
								$h .= '<a href="'.\journal\OperationUi::url($eOperation).'">'.encode($eOperation['description']).'</a>';
								$h .= '<div class="util-annotation">';
									$h .= '<span class="hide-sm-up">'.\util\DateUi::numeric($eOperation['groupDate'], \util\DateUi::DATE).' · </span>';
									$h .= p("{value} écriture", "{value} écritures", $eOperation['nMissing']);
								$h .= '</div>';
								if($buttons !== '') {
									$h .= '<div class="flex-buttons mt-1 hide-sm-up">'.$buttons.'</div>';
								}
							$h .= '</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($eOperation['groupAmount']).'</td>';
							$h .= '<td class="text-end hide-xs-down">'.($buttons === '' ? '' : '<div class="flex-buttons">'.$buttons.'</div>').'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	protected function getDocumentAttachButton(\journal\Operation $eOperation): string {

		$label = s("Rapprocher un justificatif");

		$urls = [new \proof\ProofUi()->getOperationAttachUrl($eOperation)];

		foreach($eOperation['cCashflowSource'] as $eCashflow) {
			$urls[] = new \proof\ProofUi()->getAttachUrl($eCashflow);
		}

		foreach($eOperation['cCashSource'] as $eCash) {
			$urls[] = new \proof\ProofUi()->getAttachUrl($eCash);
		}

		$urls = array_values(array_filter($urls, fn($url) => $url !== ''));

		if($urls === []) {
			return '';
		}

		if(count($urls) === 1) {
			return '<a href="'.$urls[0].'" class="btn btn-xs btn-outline-primary">'.$label.'</a>';
		}

		$h = '<a class="btn btn-xs btn-outline-primary dropdown-toggle" data-dropdown="bottom-end">'.$label.'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= new \proof\ProofUi()->getOperationAttachItems($eOperation);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un compte d'emprunt débiteur, et la cause probable que ClosingLib::withLoanDebitCause() a lue.
	 * Seules les causes où un capital manque proposent une saisie : ailleurs, elle compterait
	 * l'emprunt deux fois.
	 *
	 * Le lien de saisie ne préremplit que la ligne du compte d'emprunt : la contrepartie se reprend
	 * du bilan de clôture précédent, et aucune n'est prescrite (PCG, art. 112-2). Dans un journal de
	 * bilan au premier jour, la saisie est un à-nouveau ; la correction d'un capital qui manquait
	 * déjà à l'exercice précédent n'en est pas un, d'où sa date laissée à l'utilisateur.
	 */
	private function getLoanDebit(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, string $accountLabel, array $balance): string {

		$eFinancialYearPrevious = $check['eFinancialYearPrevious'];
		$previous = self::getYear($eFinancialYearPrevious);
		$current = self::getYear($eFinancialYear);
		$start = \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE);
		$previousStart = \util\DateUi::numeric($eFinancialYearPrevious['startDate'], \util\DateUi::DATE);

		$url = \structure\StructureUi::urlConnected('/journal/operation:create', $eStructure).'&financialYear='.$eFinancialYear['id'].'&type='.\journal\Operation::CREDIT.'&accountLabel='.$accountLabel;

		if($balance['entryAccounts']['loan']['eAccount']->notEmpty()) {
			// La saisie retrouve le compte par AccountLib::ask(), dans un plan indexé par numéro de compte.
			$url .= '&account='.$balance['entryAccounts']['loan']['eAccount']['class'];
		}

		if($check['eJournalCodeBilan']->notEmpty()) {
			$url .= '&journalCode='.$check['eJournalCodeBilan']['id'];
		}

		// Le bilan à recopier ou à comparer est arrêté la veille du premier jour, qui est la fin de l'exercice précédent.
		$end = \util\DateUi::numeric($eFinancialYearPrevious['endDate'], \util\DateUi::DATE);

		// Un exercice précédent tenu hors de Ouvretaferme, une reprise de FEC, n'a pas de bilan à ouvrir.
		$previousOpening = $eFinancialYearPrevious->exists()
			? s("<link>bilan de départ de {previous}</link>", ['previous' => $previous, 'link' => '<a href="'.\structure\StructureUi::urlFinancialYear($eFinancialYearPrevious, $eStructure).'/etats-financiers/bilan?balanceType=opening">'])
			: s("bilan de départ de {previous}", ['previous' => $previous]);

		$correction = s("Comparez le {opening} dans {siteName} à votre bilan au {before}, et cherchez la somme qui diffère. La correction s'enregistre dans l'exercice {current} avec le bouton ci-dessous. Sur la seconde ligne du formulaire, mettez le compte de cette somme et l'écart, au débit. Ce n'est pas une dépense, votre résultat ne change pas.", ['opening' => $previousOpening, 'current' => $current, 'before' => \util\DateUi::numeric($check['eFinancialYearBeforePrevious']['endDate'], \util\DateUi::DATE)]);
		$correctionButton = '<a href="'.$url.'" class="btn btn-outline-primary btn-sm">'.s("Enregistrer la correction").'</a>';

		[$paragraphs, $button] = match($balance['debitCause']) {

			// Sans aucun à-nouveau, ce n'est pas la somme de l'emprunt qui manque, c'est tout le bilan de départ.
			\financialYear\ClosingLib::LOAN_DEBIT_NEVER_ENTERED => $eFinancialYear->hasOpeningBalance()
				? [
					[
						s("Votre bilan de départ du {date} ne contient pas la somme due sur cet emprunt. Pour compenser, une autre somme de ce bilan est forcément fausse du même montant.", ['date' => $start]),
						s("Comparez <link>votre bilan de départ dans {siteName}</link> à votre bilan au {end}, et cherchez la somme qui diffère. Sur la seconde ligne du formulaire, mettez le compte de cette somme et l'écart, au débit.", ['end' => $end, 'link' => '<a href="'.\structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/etats-financiers/bilan?balanceType=opening">']),
					],
					'<a href="'.$url.'&date='.$eFinancialYear['startDate'].'" class="btn btn-outline-primary btn-sm"><span class="hide-xs-down">'.s("Enregistrer la somme restant à rembourser au {date}", ['date' => $start]).'</span><span class="hide-sm-up">'.s("Enregistrer la somme due au {date}", ['date' => $start]).'</span></a>',
				]
				: [
					[
						s("{siteName} connaît vos remboursements de cet emprunt, mais rien de ce que vous possédiez et deviez le {date}, premier jour de votre comptabilité dans {siteName}. Ni cet emprunt, ni votre banque, ni votre matériel n'y sont.", ['date' => $start]),
						s("Recopiez ligne par ligne, avec le bouton ci-dessous, votre bilan au {end}. Côté actif, recopiez la colonne Brut au débit et la colonne Amortissements au crédit. Côté passif, chaque somme va au crédit, sauf une somme précédée d'un moins, comme une perte, qui va au débit. « Ajouter une autre écriture » ajoute une ligne. La somme due sur cet emprunt figure sur ce bilan, la même que sur le tableau de remboursement de votre banque.", ['end' => $end]),
					],
					'<a href="'.$url.'&date='.$eFinancialYear['startDate'].'" class="btn btn-outline-primary btn-sm">'.s("Recopier le bilan au {date}", ['date' => $end]).'</a>',
				],

			\financialYear\ClosingLib::LOAN_DEBIT_REPORTED_DEBIT => [
				[
					s("Votre exercice {previous} s'est terminé avec le même problème sur ce compte. Son bilan de départ du {date} ne contient pas la somme due sur cet emprunt. Pour compenser, une autre somme de ce bilan est forcément fausse du même montant.", ['previous' => $previous, 'date' => $previousStart]),
					$correction,
				],
				$correctionButton,
			],

			\financialYear\ClosingLib::LOAN_DEBIT_NOT_REPORTED => [
				[
					s("À la fin de l'exercice {previous}, {siteName} ne connaissait aucune somme due sur cet emprunt. Le plus souvent, la somme due le {date} n'a jamais été enregistrée, et une autre somme du bilan de départ de {previous} est fausse du même montant pour compenser.", ['previous' => $previous, 'date' => $previousStart]),
					$correction,
				],
				$correctionButton,
			],

			\financialYear\ClosingLib::LOAN_DEBIT_EXCEEDED => [
				[
					s("Au {date}, il vous restait {value} à rembourser sur ce compte, et les remboursements enregistrés depuis dépassent cette somme. Une échéance contient souvent des intérêts et une assurance, qui ne remboursent pas l'emprunt. Une échéance a aussi pu être enregistrée deux fois.", ['date' => $start, 'value' => \util\TextUi::money($balance['opening'])]),
					s("Comparez chaque échéance de l'exercice {current} au tableau d'amortissement de votre banque.", ['current' => $current]),
				],
				'',
			],

			\financialYear\ClosingLib::LOAN_DEBIT_PREVIOUS_OPEN => [
				[
					s("Votre exercice {previous} n'est pas encore clôturé. Tant qu'il ne l'est pas, la somme qu'il vous restait à rembourser à la fin de l'exercice {previous} n'apparaît pas dans l'exercice {current}.", ['previous' => $previous, 'current' => $current]),
					s("Clôturez d'abord l'exercice {previous}, puis revenez sur cette page.", ['previous' => $previous]),
				],
				'',
			],

			\financialYear\ClosingLib::LOAN_DEBIT_SIBLING => [
				$this->getLoanDebitSibling($balance['accountDetail'] ?: $accountLabel, $current, $balance['debitSiblings']),
				'',
			],

		};

		$h = '<div class="util-block-warning mt-1">';
			$h .= '<div>';
				$h .= '<h4>'.s("Sur le compte n°{account}, vous avez enregistré {value} de remboursements de plus que la somme empruntée", [
					'account' => $balance['accountDetail'] ?: $accountLabel,
					'value' => \util\TextUi::money(abs($balance['capital'])),
				]).'</h4>';
				foreach($paragraphs as $paragraph) {
					$h .= '<p>'.$paragraph.'</p>';
				}
				$h .= $button.' ';
				$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/grand-livre?accountLabel='.$accountLabel.'" class="btn btn-outline-primary btn-sm">'.s("Voir les écritures du compte").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le capital reporté sur un ou plusieurs comptes voisins. Avec un seul, les remboursements y vont
	 * s'il porte le même emprunt ; avec plusieurs, chacun va sur le compte du prêt qu'il rembourse
	 * (complément du 10/10/2026, 3, à la planche du lot emprunt débiteur). Les deux comptes se
	 * nomment, le bloc étant lu par quelqu'un qui ne sait pas lequel est « celui-ci ».
	 */
	private function getLoanDebitSibling(string $account, string $current, array $siblings): array {

		if(count($siblings) === 1) {

			return [
				s("La somme qu'il vous restait à rembourser est sur le compte n°{sibling}, mais les remboursements de l'exercice {current} ont été enregistrés sur le compte n°{account}.", ['sibling' => $siblings[0], 'current' => $current, 'account' => $account]),
				s("Si ces deux numéros désignent le même emprunt, modifiez chaque remboursement de l'exercice {current} pour le passer du compte n°{account} au compte n°{sibling}.", ['current' => $current, 'account' => $account, 'sibling' => $siblings[0]]),
			];

		} else {

			$last = array_pop($siblings);

			return [
				s("Les sommes qu'il vous restait à rembourser sont sur les comptes {list} et n°{last}, mais les remboursements de l'exercice {current} ont été enregistrés sur le compte n°{account}.", ['list' => 'n°'.implode(', n°', $siblings), 'last' => $last, 'current' => $current, 'account' => $account]),
				s("Modifiez chaque remboursement de l'exercice {current} pour le passer sur le compte de l'emprunt qu'il rembourse.", ['current' => $current]),
			];

		}

	}

	/**
	 * Le conteneur d'un rapprochement, avec ce que le JS doit savoir pour le poster.
	 *
	 * Pas de <form> : l'écran de clôture est **lui-même** un formulaire, celui qui poste la clôture,
	 * et deux formulaires ne s'imbriquent pas en HTML. Le navigateur supprime celui de l'intérieur et
	 * rattache ses champs à l'extérieur, sans rien signaler — mesuré ici : le capital restant dû d'un
	 * emprunt partait dans la requête de clôture de l'exercice, où il était ignoré. Les valeurs sont
	 * donc ramassées en JS et postées par Ajax.Query.
	 */
	private function getReconciliationOpen(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$h = '<div class="financial-year-reconciliation-form"';
			$h .= ' data-url="'.\structure\StructureUi::urlConnected('/financialYear/:doReconcile', $eStructure).'"';
			$h .= ' data-financial-year="'.$eFinancialYear['id'].'"';
			$h .= ' data-check-key="'.$check['key'].'"';
			// Rouvre la pile après un enregistrement. `onrender` et non `navigation.wakeup` : celui-ci
			// n'est émis que sur une navigation vers une autre page, jamais sur le rechargement sur
			// place que renvoie une ReloadAction — mesuré, zéro réveil après un enregistrement.
			$h .= ' onrender="FinancialYearReconciliation.reopen(this)"';
		$h .= '>';

		return $h;

	}

	private function getReconciliationSubmit(): string {

		return new \util\FormUi()->button(
			s("Enregistrer"),
			['class' => 'btn btn-primary', 'onclick' => 'FinancialYearReconciliation.save(this);']
		);

	}

	private function getReconciliationClose(): string {

		\Asset::js('financialYear', 'reconciliation.js');

		return '</div>';

	}

	/**
	 * Le tiers du compte, ou de quoi le désigner.
	 *
	 * C'est ce qui dit de qui est l'avis. Le plan comptable porte déjà le lien — `Account.thirdParty`
	 * existe — mais il est presque toujours vide, et les sous-comptes de cotisations ne sont souvent
	 * même pas créés : `findByAccountNumber()` remonte alors au compte générique 646, partagé par
	 * toutes les lignes. Les trois cas se distinguent donc, et le geste proposé n'est pas le même.
	 *
	 * Renseigner le tiers ici le renseigne partout : c'est le compte du plan qu'on nomme, pas une
	 * étiquette locale à cet écran.
	 */
	protected function getReconciliationThirdParty(\structure\Structure $eStructure, array $balance): string {

		$eAccount = $balance['eAccount'] ?? new \account\Account();

		// Le compte de la ligne n'existe pas au plan : il n'y a rien à qui rattacher un tiers, et le
		// premier geste est de créer le compte.
		if(($balance['hasOwnAccount'] ?? FALSE) === FALSE) {

			return '<a href="'.\structure\StructureUi::urlConnected('/account/:create', $eStructure).'" class="btn btn-outline-primary btn-xs">'.s("Créer ce compte").'</a>';

		}

		if($eAccount['thirdParty']->notEmpty()) {

			return '<a href="'.\structure\StructureUi::urlConnected('/thirdParty/:view', $eStructure).'&id='.$eAccount['thirdParty']['id'].'">'.encode($eAccount['thirdParty']['name']).'</a>';

		}

		return '<a href="'.\structure\StructureUi::urlConnected('/account/:update', $eStructure).'&id='.$eAccount['id'].'" class="btn btn-outline-primary btn-xs">'.s("Associer un tiers").'</a>';

	}

	/**
	 * Ce qu'il faut saisir quand plusieurs associés cotisent sur un même compte.
	 *
	 * La MSA appelle par personne : une structure à trois associés reçoit trois avis. Le plus souvent
	 * elle tient un compte de cotisations par personne, et chaque ligne reçoit alors son avis — vérifié
	 * sur les bases de dev, où le nombre de comptes mouvementés dans l'exercice égale partout le nombre
	 * d'associés déclarés. Mais rien ne l'impose : une structure peut n'en tenir qu'un seul.
	 *
	 * Dans ce cas la ligne unique porte la somme des cotisations de tous, et c'est la somme des avis
	 * qu'il faut y saisir. Le dire évite d'y reporter un seul avis et de conclure à un écart qui
	 * n'existe pas.
	 */
	private function getReconciliationSharedAccount(array $check): string {

		$associates = (int)($check['associates'] ?? 0);

		if($associates < 2 or count($check['balances']) !== 1) {
			return '';
		}

		return '<p class="color-muted">'.s("Vos {value} associés cotisent sur un seul compte : indiquez le total de leurs avis.", $associates).'</p>';

	}

	/**
	 * Le conseil qui règle l'ambiguïté à sa racine, quand deux lignes portent le même intitulé.
	 *
	 * Le lien vers le grand livre permet de savoir qui est qui, mais il faut le suivre à chaque fois.
	 * Nommer les sous-comptes dans le plan comptable le dit une fois pour toutes, et sur tous les
	 * écrans du produit, pas seulement ici.
	 */
	private function getReconciliationAmbiguity(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		if(\financialYear\ClosingLib::hasAmbiguousLabels($check) === FALSE) {
			return '';
		}

		// Le plan s'ouvre filtré sur la famille du point et sur l'exercice regardé : sans cela il faut
		// retrouver ses comptes parmi tout le plan, et le geste proposé coûte plus qu'il ne rapporte.
		$url = \structure\StructureUi::urlConnected('/account/', $eStructure)
			.'&classPrefix='.\financialYear\ReconciliationLib::getAccountPrefix($check['key'])
			.'&financialYear='.$eFinancialYear['id'];

		return '<p class="color-muted">'.s("Vos comptes portent le même intitulé : {link} pour les distinguer d'un coup d'œil, ici et partout ailleurs.", [
			'link' => '<a href="'.$url.'">'.s("nommez-les dans votre plan comptable").'</a>',
		]).'</p>';

	}

	/**
	 * Le rapprochement d'un point, en table : une ligne par compte, ses deux montants en regard.
	 *
	 * En table plutôt qu'en suite de champs pour deux raisons. Le point des emprunts est pluriel — un
	 * exercice peut porter neuf comptes 16 — et ce que chaque colonne demande se lit alors une fois
	 * en en-tête au lieu d'être répété sous chaque champ. Et les deux montants d'une même ligne se
	 * comparent d'un coup d'œil, ce qui est exactement le geste attendu.
	 *
	 * La MSA n'a qu'une ligne et emprunte pourtant la même table : un rapprochement se lit de la même
	 * façon d'un point à l'autre, et deux mises en page pour un même geste demanderaient de
	 * réapprendre à lire d'une carte à la suivante.
	 *
	 * Les en-têtes viennent de l'appelant : ce qui se confronte n'est pas la même chose ici et là, et
	 * c'est précisément ce que la colonne doit dire. L'en-tête des emprunts porte **capital restant
	 * dû**, le solde du compte que le bilan montre, et non le capital remboursé de l'année.
	 */
	protected function getReconciliationTable(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, array $fields, array $headers, string $foot = ''): string {

		$h = $this->getReconciliationOpen($eStructure, $eFinancialYear, $check);

			$h .= '<div class="util-overflow">';

				$h .= '<table class="tr-even financial-year-reconciliation-table">';

					$h .= '<thead><tr>';
						$h .= '<th>'.$headers['subject'].'</th>';

						if(($headers['thirdParty'] ?? NULL) !== NULL) {
							$h .= '<th>'.$headers['thirdParty'].'</th>';
						}

						$h .= '<th class="text-end">'.$headers['accounting'].'</th>';
						$h .= '<th class="text-end">'.$headers['stated'].'</th>';
						// Sans intitulé : la colonne ne porte qu'un signe, et le nommer prendrait plus de
						// place que ce qu'elle contient.
						$h .= '<th></th>';
						$h .= '<th>'.($headers['file'] ?? s("Pièce justificative")).'</th>';
					$h .= '</tr></thead>';

					$h .= '<tbody>';

						foreach($fields as $accountLabel => $field) {

							$h .= '<tr data-wrapper="amount['.$accountLabel.']">';

								$h .= '<td>';

									// Le numéro mène aux écritures du compte. C'est souvent le seul moyen de savoir
									// qui est qui : la MSA appelle par personne, mais une structure qui tient un
									// sous-compte par exploitant ne les nomme pas forcément dans son plan, et l'écran
									// répète alors le même intitulé générique sur chaque ligne. Vérifié sur la
									// structure de référence, dont le plan ne connaît que le compte 646.
									$h .= '<b>'.(($field['url'] ?? NULL) === NULL ? $field['label'] : '<a href="'.$field['url'].'">'.$field['label'].'</a>').'</b>';
									$h .= (($field['name'] ?? '') === '' ? '' : ' '.$field['name']);

									// Ce qui situe sans se confronter : le capital remboursé de l'année pour un
									// emprunt, ce qui reste dû et ce qui a été réglé pour la MSA. C'est là que
									// naissent les écarts, et c'est ce qui les rend intelligibles.
									foreach($field['notes'] ?? [] as $note) {
										$h .= '<div class="color-muted">'.$note.'</div>';
									}

								$h .= '</td>';

								if(($headers['thirdParty'] ?? NULL) !== NULL) {
									$h .= '<td>'.($field['thirdParty'] ?? '').'</td>';
								}

								// Sans montant, un tiret et non un zéro : sur la TVA, la ligne que le sens du solde
								// ne désigne pas ne porte rien, et un 0,00 € s'y lirait comme un solde nul constaté.
								$h .= '<td class="text-end financial-year-reconciliation-accounting">'.(($field['accounting'] === NULL)
									? \util\TextUi::none()
									: '<b>'.\util\TextUi::money($field['accounting']).'</b>'
								).'</td>';

								$h .= $this->getReconciliationCells($eStructure, $eFinancialYear, $check, $accountLabel, $field['reference'], $field, $field['fileLabel'], TRUE);

							$h .= '</tr>';

						}

					$h .= '</tbody>';

					$h .= $foot;

				$h .= '</table>';

			$h .= '</div>';

			$h .= $this->getReconciliationSubmit();

		$h .= $this->getReconciliationClose();

		return $h;

	}

	/**
	 * Les trois cellules qui confrontent une ligne à sa pièce : le montant de la pièce, l'état, la pièce
	 * elle-même. Une seule écriture pour toutes les cartes, qu'un rapprochement se lise et se saisisse
	 * de la même façon d'un point à l'autre. En saisie quand l'appelant le dit, en lecture sinon : la
	 * table de rapprochement ne se rend qu'en saisie, les cartes qui la remplacent dans les deux modes.
	 *
	 * Sans libellé de dépôt, la ligne ne reçoit pas de pièce : elle montre au plus celle d'un autre
	 * point, sans la remplacer ni la supprimer d'ici. Une ligne qui ne se compare pas dit pourquoi à la
	 * place du montant, et garde sa pièce.
	 */
	private function getReconciliationCells(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, string $accountLabel, string $reference, array $field, ?string $fileLabel, bool $acceptCheck, ?string $notComparable = NULL): string {

		if($notComparable !== NULL) {
			$h = '<td class="text-end"><span class="color-muted">'.$notComparable.'</span></td>';
		} else if($acceptCheck) {

			$form = new \util\FormUi();

			$h = '<td class="text-end">';

				// Le champ est pré-rempli par ce qui a déjà été saisi, jamais par le solde comptable : un
				// montant proposé égal au solde se valide sans être lu, et l'écart ne serait alors jamais
				// trouvé. La colonne d'à côté montre le solde, celle-ci reste à remplir.
				// Seul le relevé bancaire porte son signe : un compte peut finir à découvert.
				$h .= '<div class="financial-year-reconciliation-input">'.$form->inputGroup(
					$form->number('amount['.$accountLabel.']', $field['stated'], ['step' => 0.01] + ($check['key'] === \financialYear\ReconciliationLib::CHECK_BANK ? [] : ['min' => 0])).
					$form->unit(s("€"))
				).'</div>';

				// Un chiffre qu'on n'a pas écrit soi-même se vérifie avant de clôturer dessus. La note
				// disparaît dès que l'utilisateur enregistre : la saisie reprend la main sur la lecture, et
				// prétendre le contraire ferait douter des deux.
				if($field['extracted'] ?? FALSE) {
					$h .= '<div class="color-muted financial-year-reconciliation-extracted">'.\Asset::icon('magic').' '.s("extrait de l'avis").'</div>';
				}

			$h .= '</td>';

		} else {
			$h = '<td class="text-end">'.($field['stated'] === NULL ? '<span class="color-muted">'.s("non comparé").'</span>' : \util\TextUi::money($field['stated'])).'</td>';
		}

		$h .= '<td class="financial-year-reconciliation-state">'.self::getReconciliationState($field['gap']).'</td>';

		// Une pièce qu'on ne dépose pas d'ici et qui manque se dit, quand le point la nomme : sans elle, la
		// cellule vide ne dit pas si le tableau manque ou si la ligne n'en attend pas.
		if($fileLabel !== NULL and $acceptCheck) {
			$file = $this->getReconciliationFile($eStructure, $eFinancialYear, $check, $reference, $field['eFile'], $fileLabel);
		} else if($field['eFile']->empty() and ($field['fileEmpty'] ?? NULL) !== NULL) {
			$file = '<span class="color-muted">'.$field['fileEmpty'].'</span>';
		} else {
			$file = $this->getReconciliationFileDownload($eStructure, $eFinancialYear, $field['fileCheckKey'] ?? $check['key'], $reference, $field['eFile']);
		}

		$h .= '<td>'.$file.'</td>';

		return $h;

	}

	/**
	 * Le même rapprochement sur un exercice qui ne se saisit plus.
	 *
	 * Un exercice clôturé, ou la simulation d'une clôture : le formulaire n'y aurait aucun effet, et
	 * l'afficher quand même apprendrait à l'utilisateur que ses saisies se perdent parfois.
	 */
	protected function getReconciliationReadOnly(array $fields): string {

		$h = '<dl class="util-presentation util-presentation-1">';

			foreach($fields as $field) {
				$h .= '<dt>'.$field['label'].(($field['name'] ?? '') === '' ? '' : ' '.$field['name']).'</dt>';
				$h .= '<dd>'.(($field['stated'] === NULL) ? '<span class="color-muted">'.s("non comparé").'</span>' : \util\TextUi::money($field['stated'])).'</dd>';
			}

		$h .= '</dl>';

		return $h;

	}

	/**
	 * La pièce d'un rapprochement : ce qui a été déposé, et de quoi le remplacer.
	 *
	 * Le champ vit hors du formulaire de saisie et désigne le sien par l'attribut `form` : un
	 * formulaire d'envoi de fichier ne peut pas s'imbriquer dans un formulaire ajax, et sans cet
	 * attribut il faudrait choisir entre la bonne composition et le bon balisage.
	 */
	private function getReconciliationFile(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, string $reference, File $eFile, string $label): string {

		$form = new \util\FormUi();

		$id = self::getReconciliationFileId($check['key'], $reference);

		$h = '<div class="financial-year-reconciliation-file">';

			$h .= $this->getReconciliationFileLink($eStructure, $eFinancialYear, $check['key'], $reference, $eFile);

			// Aucune garde sur acceptCheck() ici : la ligne n'existe que dans la table ou le formulaire,
			// et ni l'un ni l'autre n'est rendu quand la saisie n'est plus possible. La répéter rendait
			// ce bloc inatteignable en test, et le dépôt n'y était donc jamais vérifié.
			//
			// Le champ ne vit dans aucun formulaire, pour la raison dite plus haut : son contenu part en
			// FormData dès qu'un fichier est choisi. Ce qui identifie la cible voyage dans ce corps et
			// non dans l'URL : une action d'écriture lit son élément en POST, et un id resté en
			// paramètre d'URL fait échouer la page sur un exercice introuvable.
			$h .= $form->file('reconciliationFile', [
				'id' => $id.'-input',
				'class' => 'hide',
				'data-url' => \structure\StructureUi::urlConnected('/financialYear/:doReconcileFile', $eStructure),
				'data-financial-year' => $eFinancialYear['id'],
				'data-check-key' => $check['key'],
				'data-reference' => $reference,
				'onchange' => 'FinancialYearReconciliation.upload(this);',
			]);

			$h .= '<label id="label-'.$id.'" class="btn btn-outline-primary btn-xs" data-waiter="'.s("Envoi en cours...").'" onclick="FinancialYearReconciliation.choose(\''.$id.'\');">';
				$h .= $eFile->empty() ? $label : s("Remplacer");
			$h .= '</label>';

			if($eFile->notEmpty()) {

				$h .= $form->button(
					s("Supprimer"),
					[
						'class' => 'btn btn-outline-primary btn-xs',
						'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/:doDeleteReconcileFile', $eStructure),
						'post-id' => $eFinancialYear['id'],
						'post-check-key' => $check['key'],
						'post-reference' => $reference,
						'data-confirm' => s("Voulez-vous supprimer ce document ?"),
						'onmousedown' => 'FinancialYearReconciliation.remember(this);',
					]
				);

			}

		$h .= '</div>';

		return $h;

	}

	private function getReconciliationFileDownload(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $checkKey, string $reference, File $eFile): string {

		if($eFile->empty()) {
			return '';
		}

		return '<div class="financial-year-reconciliation-file">'.$this->getReconciliationFileLink($eStructure, $eFinancialYear, $checkKey, $reference, $eFile).'</div>';

	}

	private function getReconciliationFileLink(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $checkKey, string $reference, File $eFile): string {

		if($eFile->empty()) {
			return '';
		}

		$url = \structure\StructureUi::urlConnected('/financialYear/:downloadReconcileFile', $eStructure).'&id='.$eFinancialYear['id'].'&checkKey='.$checkKey.'&reference='.$reference;

		return '<a href="'.$url.'" data-ajax-download data-waiter class="btn btn-outline-primary btn-xs">'.\Asset::icon('download').' '.encode($eFile['name']).'</a>';

	}

	/**
	 * Un identifiant par ligne : neuf emprunts, neuf champs de dépôt, et un id partagé les ferait
	 * tous pointer sur le premier.
	 */
	private static function getReconciliationFileId(string $checkKey, string $reference): string {

		return 'reconciliation-file-'.$checkKey.($reference === '' ? '' : '-'.$reference);

	}

	/**
	 * Ce que l'écart raconte, une fois les deux côtés connus.
	 *
	 * Trois états, et le troisième n'est pas le contraire du deuxième : pas encore confronté, égal,
	 * différent. Rendre la même chose pour « rien saisi » et pour « écart nul » ferait passer un
	 * point jamais vérifié pour un point conforme, ce qui est exactement l'erreur que la clôture doit
	 * empêcher.
	 */
	protected function getReconciliationVerdict(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, ?float $gap, array $words, array $entry = [], Reconciliation $eReconciliation = new Reconciliation(), string $reference = ''): string {

		if($gap === NULL) {
			return '';
		}

		if(round($gap, 2) === 0.0) {

			if($words['conform'] === '') {
				return '';
			}

			return '<div class="financial-year-reconciliation-verdict color-success">'.\Asset::icon('check-circle').' '.$words['conform'].'</div>';

		}

		// Le sens compte : la comptabilité porte moins que la pièce, ou davantage. Les deux cas ont
		// une cause différente, et l'un des deux n'a pas d'écriture à proposer.
		$isMissing = ($gap < 0);

		$h = '<div class="util-block-warning mt-1">';


			$h .= '<div>';

				$h .= '<h4>'.($isMissing ? $words['missing'] : $words['excess']).'</h4>';
				$h .= '<p>'.($isMissing ? $words['missingDetail'] : $words['excessDetail']).'</p>';

			$h .= '</div>';

		$h .= '</div>';

		$h .= $this->getReconciliationEntry($eStructure, $eFinancialYear, $check, $gap, $entry, $eReconciliation, $reference);

		return $h;

	}

	/**
	 * L'écriture que la régularisation passerait, dans la forme du journal.
	 *
	 * En table de journal — compte, libellé, débit, crédit — et non en phrase : c'est ainsi que
	 * l'utilisateur lit ses écritures partout ailleurs dans le produit, et une écriture qu'on
	 * s'apprête à passer doit se relire avant, dans la forme où elle existera après.
	 *
	 * Rien quand aucune écriture n'est proposée : sur un emprunt dont la comptabilité porte plus de
	 * capital que le tableau, la cause n'est pas unique, et suggérer au hasard coûterait plus cher
	 * que de laisser l'utilisateur regarder ses échéances.
	 */
	private function getReconciliationEntry(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, float $gap, array $entry, Reconciliation $eReconciliation, string $reference): string {

		if($entry === []) {
			return '';
		}

		$description = self::getReconciliationDescription($check['key'], $eFinancialYear);
		$isWritten = ($eReconciliation['hash'] ?? NULL) !== NULL;

		$h = '<div class="financial-year-reconciliation-entry"';
			$h .= ' data-amount="'.abs($gap).'"';
		$h .= '>';

			$h .= \main\DesignUi::getTitle('h4', $isWritten ? s("Écritures passées") : s("Écritures proposées"));

			// La ventilation ne concerne que l'emprunt : ce qui n'était pas du capital dans une échéance
			// peut être de l'intérêt, de l'assurance, ou les deux. Le logiciel ne sait pas les
			// distinguer, le tableau de la banque si.
			if($check['key'] === \financialYear\ReconciliationLib::CHECK_LOAN and $eFinancialYear->acceptCheck()) {
				$h .= $this->getReconciliationSplit($gap);
			}

			$h .= $this->getReconciliationEntryTable($entry, $description, $check['insuranceAccountLabel'] ?? '');

			if($eFinancialYear->acceptCheck()) {
				$h .= $this->getReconciliationEntryButtons($eStructure, $eFinancialYear, $check, $reference, $isWritten);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les lignes d'une écriture proposée, en tableau de journal.
	 *
	 * Partagée par les trois points : la régularisation d'un écart de cotisations ou d'emprunt, et le
	 * virement des comptes de TVA. La forme est celle du livre journal, parce que c'est là que
	 * l'écriture finira et que c'est cette forme-là que l'utilisateur relira demain. Sous 768 px,
	 * chaque ligne se lit en deux rangées, le compte et son montant puis le libellé, comme l'écriture
	 * des autres points (`ClosingSelectionUi::getEntryTable()`).
	 */
	private function getReconciliationEntryTable(array $entry, string $description, string $insuranceAccountLabel = ''): string {

		$h = '<div class="util-overflow">';

			$h .= '<table class="tr-even util-table-stack financial-year-reconciliation-operations">';

				$h .= '<thead><tr>';
					$h .= '<th>'.s("Compte").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="text-end">'.s("Débit").'</th>';
					$h .= '<th class="text-end">'.s("Crédit").'</th>';
				$h .= '</tr></thead>';

				$h .= '<tbody>';

					foreach($entry as $line) {

						// Les deux lignes de charge portent leur rôle : le JS de ventilation met à jour
						// leur montant sans avoir à deviner laquelle est laquelle. Sans compte d'assurance
						// — la TVA n'en a pas —, le rôle ne sert à personne et ne gêne rien.
						$role = ($line['type'] === \journal\Operation::CREDIT) ? 'total' : (($line['accountLabel'] === $insuranceAccountLabel) ? 'insurance' : 'interests');

						// Une ligne nulle est présente mais masquée : le JS de ventilation la révèle dès
						// qu'elle reçoit un montant, et elle ne s'écrira pas tant qu'elle vaut zéro.
						$h .= '<tr data-line="'.$role.'"'.((round($line['amount'], 2) === 0.0) ? ' class="hide"' : '').'>';
							$h .= '<td class="util-list-subject financial-year-reconciliation-account">'.encode($line['accountLabel']).'</td>';
							$h .= '<td>'.encode($description).'</td>';
							$h .= '<td class="text-end financial-year-reconciliation-amount financial-year-reconciliation-debit" data-label="'.s("Débit").'">'.($line['type'] === \journal\Operation::DEBIT ? \util\TextUi::money($line['amount']) : '').'</td>';
							$h .= '<td class="text-end financial-year-reconciliation-amount financial-year-reconciliation-credit" data-label="'.s("Crédit").'">'.($line['type'] === \journal\Operation::CREDIT ? \util\TextUi::money($line['amount']) : '').'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La part d'assurance dans ce qui n'était pas du capital.
	 *
	 * Une échéance d'emprunt contient du capital, des intérêts et, presque toujours, l'assurance
	 * emprunteur. Mettre tout le surplus en intérêts serait faux dans le cas courant, et pas d'un
	 * peu : l'intérêt est une charge financière, l'assurance une charge d'exploitation, et les deux
	 * ne se lisent pas au même endroit du compte de résultat.
	 *
	 * Zéro par défaut, parce qu'il faut bien une valeur et que celle-là est vérifiable d'un coup
	 * d'œil sur le tableau — lequel est ouvert, l'utilisateur venant d'y lire le capital restant dû.
	 * Le reste part en intérêts.
	 *
	 * La phrase qui précède le champ n'est pas une politesse : « dont assurance » ne dit pas dont
	 * quoi, et un champ qu'on ne comprend pas se remplit au hasard ou se laisse à zéro par défaut,
	 * ce qui revient à ne rien avoir demandé. Le montant à répartir y est rappelé.
	 */
	private function getReconciliationSplit(float $gap): string {

		$form = new \util\FormUi();

		$h = '<p>'.s("Les {value} qui n'étaient pas du capital sont des intérêts, de l'assurance emprunteur, ou les deux.", ['value' => '<b>'.\util\TextUi::money(abs($gap)).'</b>']).'</p>';

		$h .= '<div class="financial-year-reconciliation-split">';

			$h .= '<label class="form-control-label" for="reconciliation-insurance">'.s("Part d'assurance").'</label>';

			$h .= '<div class="financial-year-reconciliation-input">'.$form->inputGroup(
				$form->number('insurance', NULL, [
					'id' => 'reconciliation-insurance',
					'step' => 0.01,
					'min' => 0,
					'max' => abs($gap),
					'placeholder' => '0,00',
					'oninput' => 'FinancialYearReconciliation.split(this);',
				]).
				$form->unit(s("€"))
			).'</div>';

			$h .= '<span class="color-muted">'.s("Le reste part en intérêts. Votre tableau d'amortissement donne les deux, échéance par échéance.").'</span>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les deux gestes qu'un écart appelle : l'écrire, ou dire qu'il est normal.
	 *
	 * Le second n'invente rien — il pose la coche « j'ai vérifié » que le point porte déjà, laquelle
	 * se rouvre d'elle-même si la comptabilité ou le montant relevé bougent. Un écart peut être
	 * parfaitement justifié, et la clôture n'a pas à exiger une écriture pour avancer.
	 */
	private function getReconciliationEntryButtons(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check, string $reference, bool $isWritten): string {

		$form = new \util\FormUi();

		$h = '<div class="util-card-buttons mt-1">';

			$h .= $form->button(
				$isWritten ? s("Réécrire l'écriture") : s("Passer l'écriture"),
				[
					'class' => 'btn '.($isWritten ? 'btn-outline-primary' : 'btn-primary'),
					'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/:doWriteReconciliationEntry', $eStructure),
					'post-id' => $eFinancialYear['id'],
					'post-check-key' => $check['key'],
					'post-reference' => $reference,
					// Tenu à jour par le JS de ventilation à chaque saisie : sa valeur de départ est zéro,
					// qui est aussi la proposition affichée.
					'post-insurance' => 0,
					// mousedown et non click : le délégué de `[data-ajax]` écoute en capture et coupe la
					// propagation (ajax.js:1484), si bien qu'un onclick posé sur le bouton n'est jamais
					// atteint. Mesuré ici : la pile ne se rouvrait pas après le passage de l'écriture,
					// alors que le même appel fonctionnait à la main.
					'onmousedown' => 'FinancialYearReconciliation.remember(this);',
				]
			);

			if($isWritten === FALSE) {

				$h .= $form->button(
					s("L'écart est normal, ne rien écrire"),
					[
						'class' => 'btn btn-outline-primary',
						'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/:doToggleCheck', $eStructure),
						'post-id' => $eFinancialYear['id'],
						'post-check-key' => $check['key'],
						'post-verified' => 1,
					]
				);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le verdict d'une ligne, en un signe.
	 *
	 * Trois états et non deux : rien du tout tant qu'aucun montant n'a été saisi. Un point jamais
	 * confronté ne mérite ni le triangle, qui accuserait à tort, ni le tick, qui déclarerait conforme
	 * ce que personne n'a regardé — c'est cette confusion-là que la clôture existe pour empêcher.
	 */
	private static function getReconciliationState(?float $gap): string {

		if($gap === NULL) {
			return '';
		}

		if(round($gap, 2) === 0.0) {
			return '<span class="color-success">'.\Asset::icon('check-lg').'</span>';
		}

		return '<span class="color-warning">'.\Asset::icon('exclamation-triangle').'</span>';

	}

	/**
	 * Le libellé que porteront les écritures de régularisation.
	 *
	 * Ici et non dans le Lib : c'est du texte rédigé, et il traverse jusqu'au journal où il sera lu
	 * des années plus tard. Il nomme la cause et l'exercice, faute de quoi une écriture retrouvée en
	 * grand livre ne dirait pas d'où elle vient.
	 */
	public static function getReconciliationDescription(string $checkKey, FinancialYear $eFinancialYear): string {

		$year = self::getYear($eFinancialYear);

		return match($checkKey) {
			\financialYear\ReconciliationLib::CHECK_SOCIAL => s("Régularisation cotisations MSA {year}", ['year' => $year]),
			\financialYear\ReconciliationLib::CHECK_LOAN => s("Régularisation intérêts d'emprunt {year}", ['year' => $year]),
			\financialYear\ReconciliationLib::CHECK_VAT => s("Solde des comptes de TVA {year}", ['year' => $year]),
			\financialYear\ReconciliationLib::CHECK_ACCRUAL => s("Factures non parvenues et à établir {year}", ['year' => $year]),
			\financialYear\ReconciliationLib::CHECK_DEFERRAL => s("Charges et produits constatés d'avance {year}", ['year' => $year]),
			\financialYear\ReconciliationLib::CHECK_SALE_BREAKDOWN => s("Ventilation des ventes de produits finis {year}", ['year' => $year]),
			\financialYear\ReconciliationLib::CHECK_PRIVATE_SHARE => s("Part privée {year}", ['year' => $year]),
		};

	}

	/**
	 * Le nom d'un point de clôture qui se confronte à une pièce extérieure.
	 *
	 * Distinct du titre affiché sur la carte, qui se compose avec les chiffres du moment et ne veut
	 * plus rien dire relu ailleurs. Celui-ci nomme le point et rien d'autre, ce qu'attend un
	 * historique.
	 *
	 * Sans default, comme le libellé des écritures : une clé inconnue doit échouer plutôt que de
	 * nommer un point au hasard.
	 */
	public static function getReconciliationLabel(string $checkKey): string {

		return match($checkKey) {
			\financialYear\ReconciliationLib::CHECK_BANK => s("le solde bancaire"),
			\financialYear\ReconciliationLib::CHECK_SOCIAL => s("les cotisations sociales"),
			\financialYear\ReconciliationLib::CHECK_LOAN => s("les emprunts"),
			\financialYear\ReconciliationLib::CHECK_VAT => s("la TVA"),
			\financialYear\ReconciliationLib::CHECK_ACCRUAL => s("les factures non parvenues et à établir"),
			\financialYear\ReconciliationLib::CHECK_DEFERRAL => s("les charges et produits constatés d'avance"),
			\financialYear\ReconciliationLib::CHECK_SALE_BREAKDOWN => s("la ventilation des ventes de produits finis"),
			\financialYear\ReconciliationLib::CHECK_PRIVATE_SHARE => s("la part privée des charges mixtes"),
			\financialYear\ReconciliationLib::CHECK_LOAN_INTEREST => s("les intérêts d'emprunt"),
			\financialYear\ReconciliationLib::CHECK_ASSOCIATE_ACCOUNT => s("les comptes courants d'associés"),
			\financialYear\ReconciliationLib::CHECK_DEPOSIT => s("les dépôts de garantie"),
			\financialYear\ReconciliationLib::CHECK_PAYROLL => s("les salaires et les charges sociales des salariés"),
			\financialYear\ReconciliationLib::CHECK_PLACEMENT => s("les placements"),
		};

	}

	/**
	 * Le nom d'une pièce déposée sur un exercice, d'après sa nature.
	 *
	 * Sans article, contrairement au nom d'un point : une pièce s'annonce après deux points, là où
	 * un point de clôture se désigne dans la phrase.
	 *
	 * Sans default pour la même raison que les autres : une nature sans nom passerait pour une pièce
	 * quelconque partout où elle est annoncée.
	 */
	public static function getFileLabel(string $type): string {

		return match($type) {
			\financialYear\FileLib::TYPE_INVENTORY => s("feuille de comptage de l'inventaire"),
			\financialYear\FileLib::TYPE_ALLOCATION => s("procès-verbal d'affectation du résultat"),
			\financialYear\FileLib::TYPE_ACCOUNTING => s("dossier comptable"),
			\financialYear\FileLib::TYPE_SOCIAL => s("avis d'appel MSA"),
			\financialYear\FileLib::TYPE_LOAN => s("tableau d'amortissement d'emprunt"),
			\financialYear\FileLib::TYPE_BANK => s("relevé bancaire"),
			\financialYear\FileLib::TYPE_VAT => s("déclaration de TVA"),
			\financialYear\FileLib::TYPE_ASSOCIATE_ACCOUNT => s("relevé de compte courant d'associé"),
			\financialYear\FileLib::TYPE_DEPOSIT => s("justificatif de dépôt de garantie"),
			\financialYear\FileLib::TYPE_PAYROLL => s("récapitulatif annuel de paie"),
			\financialYear\FileLib::TYPE_PLACEMENT => s("relevé de placement"),
		};

	}

	/**
	 * Les ventes incomplètes, chacune avec le pendant que le logiciel lui trouve.
	 *
	 * L'appariement n'est qu'une proposition : le rapprochement ne se fait que sur un montant
	 * strictement égal, et l'utilisateur garde la main. Là où rien ne correspond, on le dit plutôt que
	 * de suggérer au hasard — un mauvais rapprochement coûte plus cher que pas de rapprochement.
	 */
	private function closeCheckDisposalProduct(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$reconciliation = $check['reconciliation'];

		if($check['status'] === ClosingLib::STATUS_OK) {
			return '';
		}

		$h = '<div class="util-cards util-cards-1 mt-1">';

		foreach($reconciliation['orphanOperations'] as $eOperation) {

			$assetId = $reconciliation['matches'][$eOperation['id']] ?? NULL;
			$eAssetMatched = ($assetId === NULL) ? new \asset\Asset() : $reconciliation['orphanAssets']->findById($assetId);

			if($eAssetMatched->notEmpty()) {
				// Le rapprochement n'est qu'une proposition, faite sur l'égalité des montants :
				// le dire évite de le prendre pour un fait établi, alors que le panneau laisse
				// changer la fiche et que la vente peut concerner un tout autre bien.
				$counterpart = '<div class="util-annotation">'.s("Même montant, cette immobilisation peut-être ?").'</div>';
				$counterpart .= '<b>'.encode($eAssetMatched['description']).'</b>';
				$counterpart .= '<div class="color-muted">'.s("cédée le {date} pour {amount}", [
					'date' => \util\DateUi::numeric($eAssetMatched['endedDate']),
					'amount' => \util\TextUi::money($eAssetMatched['amountSold']),
				]).'</div>';
			} else {
				$counterpart = '<span class="color-muted">'.s("Aucune immobilisation ne correspond à ce montant").'</span>';
			}

			$url = \structure\StructureUi::urlConnected('/asset/:attach', $eStructure).'&id='.$eOperation['id'];

			if($eAssetMatched->notEmpty()) {
				$url .= '&asset='.$eAssetMatched['id'];
			}

			$h .= $this->closeCheckDisposal(
				\util\TextUi::money($eOperation['amount']).' '.s("encaissés le {value}", \util\DateUi::numeric($eOperation['date'])),
				encode($eOperation['description']),
				$counterpart,
				$url,
				$eAssetMatched->notEmpty() ? s("Vérifier et rattacher") : s("Choisir l'immobilisation")
			);

		}

		// Le produit est au journal et rattaché, mais le bien est toujours au bilan : c'est la sortie
		// qui manque, et avec elle la dotation complémentaire, le solde du cumul et la valeur nette
		// comptable. Le geste est le panneau de cession, qui écrit tout ce jeu d'un coup.
		// L'origine voyage dans le lien : la cession enregistrée doit rendre la main à l'écran
		// d'où elle a été ouverte, et non à la fiche du bien comme lorsqu'on part du registre.
		//
		// Clôturé une fois, l'exercice ne reçoit plus la sortie (`Asset::endedDate.closed`) : la ligne nomme l'exercice qui
		// la recevra, ou mène à sa création quand il n'existe pas encore.
		$eFinancialYearDisposal = $reconciliation['eFinancialYearDisposal'];

		foreach($reconciliation['pendingAssets'] as $eAsset) {

			$urlDispose = \structure\StructureUi::urlConnected('/asset/:dispose', $eStructure).'&id='.$eAsset['id'].'&origin=closing&originFinancialYear='.$eFinancialYear['id'];

			if($eFinancialYear->hasClosed() === FALSE) {
				$counterpart = s("Le produit est enregistré, la sortie du bilan reste à écrire");
				$url = $urlDispose;
				$verb = s("Enregistrer la cession");
			} else if($eFinancialYearDisposal->notEmpty()) {
				$counterpart = s("Le produit est enregistré. Cet exercice a déjà été clôturé une fois, la sortie du bilan s'enregistre sur l'exercice {value}.", self::getYear($eFinancialYearDisposal));
				$url = $urlDispose;
				$verb = s("Enregistrer la cession sur {value}", self::getYear($eFinancialYearDisposal));
			} else {
				$counterpart = s("Le produit est enregistré. Cet exercice a déjà été clôturé une fois, la sortie du bilan s'enregistrera sur l'exercice suivant.");
				$url = \structure\StructureUi::urlConnected('/financialYear/:create', $eStructure);
				$verb = s("Créer l'exercice suivant");
			}

			$h .= $this->closeCheckDisposal(
				encode($eAsset['description']),
				s("vendue, mais toujours au bilan pour {value}", \util\TextUi::money($eAsset['value'])),
				'<span class="color-muted">'.$counterpart.'</span>',
				$url,
				$verb
			);

		}

		// Les fiches sorties sans produit : celles qu'aucune écriture n'a réclamées ci-dessus. Le geste
		// n'est pas un rattachement mais une saisie, et le lien mène donc à la fiche.
		$matchedAssetIds = array_values($reconciliation['matches']);

		foreach($reconciliation['orphanAssets'] as $eAsset) {

			if(in_array($eAsset['id'], $matchedAssetIds)) {
				continue;
			}

			$h .= $this->closeCheckDisposal(
				encode($eAsset['description']),
				s("cédée le {date} pour {amount}", [
					'date' => \util\DateUi::numeric($eAsset['endedDate']),
					'amount' => \util\TextUi::money($eAsset['amountSold']),
				]),
				'<span class="color-muted">'.s("Le produit de cette vente n'est pas au journal").'</span>',
				$eAsset['assertSale']
					? \structure\StructureUi::urlConnected('/asset/:sale', $eStructure).'&id='.$eAsset['id'].'&origin=closing&originFinancialYear='.$eFinancialYear['id']
					: \structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure),
				$eAsset['assertSale'] ? s("Créer l'écriture de vente") : s("Voir la fiche")
			);

		}

		$h .= '</div>';

		return $h;

	}

	private function closeCheckDisposal(string $title, string $summary, string $counterpart, string $url, string $verb): string {

		$h = '<div class="util-deck">';
			$h .= \main\DesignUi::getDeckHeadVisual('', $title, $summary, aside: $counterpart, after: '<div class="util-deck-doors"><a href="'.$url.'" class="btn btn-sm btn-outline-primary">'.$verb.'</a></div>');
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le bouton « j'ai vérifié », sur les points que le logiciel ne peut pas trancher.
	 *
	 * Il ne paraît que sur les points informatifs et à vérifier. Un point bloquant n'a rien à
	 * déclarer — le logiciel sait qu'il n'est pas fait — et un point conforme est déjà tranché par
	 * le calcul. La coche est un marque-page pour une clôture qu'on mène en plusieurs fois, jamais
	 * une dérogation : elle ne débloque rien.
	 *
	 * Un contour, coché ou non et sous une pesée comme dans un titre : c'est un seul geste, qui garde
	 * une seule forme, et sur la carte il est l'action posée à droite de son titre.
	 */
	public function closeCheckVerify(FinancialYear $eFinancialYear, array $check, bool $isSmall = TRUE): string {

		if($eFinancialYear->acceptCheck() === FALSE) {
			return '';
		}

		if(in_array($check['status'], [ClosingLib::STATUS_INFO, ClosingLib::STATUS_WATCH]) === FALSE) {
			return '';
		}

		$isChecked = (($check['checked'] ?? NULL) !== NULL and ($check['checkedChanged'] ?? FALSE) === FALSE);

		return new \util\FormUi()->button(
			$isChecked ? s("Je n'ai pas vérifié") : s("J'ai vérifié"),
			[
				'class' => 'btn btn-outline-primary'.($isSmall ? ' btn-sm' : ''),
				'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/:doToggleCheck'),
				'post-id' => $eFinancialYear['id'],
				'post-check-key' => $check['key'],
				'post-verified' => $isChecked ? '0' : '1',
			]
		);

	}

	/**
	 * Ce qu'un point ajoute au-delà de son libellé : la liste des comptes, des journaux, des
	 * écritures. Seuls les points qui en ont besoin en produisent.
	 */
	private function closeCheckDetail(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		// Le point nomme un nombre de fiches sans dire lesquelles : le libellé annonçait « 5 fiches
		// entrées sans leur historique » et la carte n'en montrait aucune, laissant l'utilisateur
		// les chercher dans un registre qui en compte 28.
		if(in_array($check['key'], ['assetStarted', 'assetResumed'])) {

			$cAsset = $check['cAssetStarted'] ?? $check['cAssetResumed'];

			$h = '<ul class="financial-year-check-list">';
				foreach($cAsset as $eAsset) {
					$h .= '<li>';
						$h .= '<a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'">'.encode($eAsset['description']).'</a> ';
						$h .= '<span class="color-muted">'.s("mise en service le {value}", \util\DateUi::numeric($eAsset['startDate'])).'</span>';

						// Posé par getResumedWithRemainder() sur les seules fiches qu'elle retient.
						if(($eAsset['expectedAmortization'] ?? NULL) !== NULL) {
							$h .= '<br /><span class="color-muted">'.s("montant déjà amorti saisi {value}, attendu {expected}", [
								'value' => \util\TextUi::money($eAsset['economicAmortization']),
								'expected' => '<b>'.\util\TextUi::money($eAsset['expectedAmortization']).'</b>',
							]).'</span>';
						}

					$h .= '</li>';
				}
			$h .= '</ul>';

			return $h;

		}

		if($check['key'] === 'excessMissing') {

			$h = '<ul class="financial-year-check-list">';
				foreach($check['cAssetExcessMissing'] as $eAsset) {
					$h .= '<li>';
						$h .= '<a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'">'.encode($eAsset['description']).'</a> ';
						$h .= '<span class="color-muted">'.s("{value} de dérogatoire sur l'exercice", \util\TextUi::money($eAsset['excessMissing'])).'</span>';

						// Une dotation enregistrée fige la fiche (Asset::acceptUpdateAll()) : aucun geste ne peut plus
						// y poser le dérogatoire.
						if($eAsset['isUpdatable'] === FALSE) {
							$h .= '<br /><span class="color-muted">'.s("Une dotation est déjà enregistrée sur cette fiche, qui ne peut plus être modifiée.").'</span>';
						} else if($eAsset->assertUpdate()) {
							$h .= ' <a href="'.\structure\StructureUi::urlConnected('/asset/:update', $eStructure).'&id='.$eAsset['id'].'" class="btn btn-sm btn-outline-primary">'.s("Modifier").'</a>';
						}

					$h .= '</li>';
				}
			$h .= '</ul>';

			return $h;

		}

		// Les deux chiffres que la loi compare, chacun avec ce qu'il mesure : le titre dit déjà lequel
		// l'emporte.
		if($check['key'] === 'equityHalfCapital' and $check['status'] !== \financialYear\ClosingLib::STATUS_OK) {

			return \main\DesignUi::getFigures([
				\main\DesignUi::getFigure(\util\TextUi::money($check['amount']), s("Capitaux propres au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'])])),
				\main\DesignUi::getFigure(\util\TextUi::money($check['halfCapital']), s("Moitié de votre capital social de {capital}", ['capital' => \util\TextUi::money($check['capital'])])),
			], layout: '2');

		}

		// Même forme de données que les comptes d'attente, mais l'inverse à dire : là un solde qui
		// n'aurait pas dû rester, ici une valeur qui n'a pas bougé.
		if($check['key'] === 'stock' and ($check['accounts'] ?? []) !== []) {

			$h = '<ul class="financial-year-check-list">';
				foreach($check['accounts'] as $account) {
					$h .= '<li>'.s("Compte n°{accountNumber} : {value}, valeur inchangée depuis l'an dernier", [
						'accountNumber' => '<a href="'.$urlJournal.'/grand-livre?accountLabel='.$account['accountLabel'].'">'.$account['accountLabel'].'</a>',
						'value' => '<b>'.\util\TextUi::money(abs($account['total'])).'</b>',
					]).'</li>';
				}
			$h .= '</ul>';

			return $h;

		}

		if(in_array($check['key'], ['waitingAccount', 'internalAccount', 'loanDebit', 'resultAllocation', 'capitalUncalled', 'cashCredit']) and ($check['accounts'] ?? []) !== []) {

			// Au livre des recettes, le compte mène au livre journal comme le bouton du point : le grand
			// livre relève de la comptabilité complète.
			$urlAccount = $urlJournal.($eFinancialYear->isCashReceipts() ? '/livre-journal' : '/grand-livre').'?accountLabel=';

			$h = '<ul class="financial-year-check-list">';
				foreach($check['accounts'] as $account) {
					$h .= '<li>'.s("Compte n°{accountNumber} : solde <b>{type}</b> de {value}", [
						'accountNumber' => '<a href="'.$urlAccount.$account['accountLabel'].'">'.$account['accountLabel'].'</a>',
						'type' => $this->getBalanceLabel($account['total'] * -1),
						'value' => \util\TextUi::money(abs($account['total'])),
					]).'</li>';
				}
			$h .= '</ul>';

			return $h;

		}

		// Les deux points qui reçoivent l'autre côté du rapprochement : le logiciel n'en tient qu'un,
		// et l'écran demande le second plutôt que de laisser l'utilisateur comparer de tête.
		if($check['key'] === 'social') {
			return $this->closeCheckSocial($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'loan') {
			return $this->closeCheckLoan($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'loanInterest') {
			return $this->closeCheckLoanInterest($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'placement') {
			return $this->closeCheckPlacement($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'vat') {
			return $this->closeCheckVat($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'bank') {
			return $this->closeCheckBank($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'document') {
			return $this->closeCheckDocument($eStructure, $check);
		}

		if($check['key'] === 'bankCashflow') {
			return $this->closeCheckBankCashflow($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'cash') {
			return $this->closeCheckCash($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'cashLedger' and $check['accounts'] !== []) {
			return $this->closeCheckCashLedger($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'accrual') {
			return new ClosingAccrualUi()->closeCheckDetail($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'deferral') {
			return new ClosingDeferralUi()->closeCheckDetail($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === \financialYear\ReconciliationLib::CHECK_SALE_BREAKDOWN) {
			return new ClosingSaleBreakdownUi()->closeCheckDetail($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === \financialYear\ReconciliationLib::CHECK_PRIVATE_SHARE) {
			return new ClosingPrivateShareUi()->closeCheckDetail($eStructure, $eFinancialYear, $check);
		}

		// Au livre, la carte de la clôture mène à la page du point, qui porte la saisie
		if($check['key'] === \financialYear\ClosingSelfConsumptionLib::CHECK) {
			return $eFinancialYear->isCashReceipts() ? '' : new ClosingSelfConsumptionUi()->closeCheckDetail($eStructure, $eFinancialYear, $check['selfConsumption']);
		}

		if($check['key'] === 'thirdPartyOther' and $check['accounts'] !== []) {
			return '<div class="util-overflow">'.$this->closeCheckOtherThirdParty($eStructure, $eFinancialYear, $check).'</div>';
		}

		if($check['key'] === 'associateAccount') {
			return $this->closeCheckAssociateAccount($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'overdueThirdParty') {
			return '<div class="util-overflow">'.new \journal\ThirdPartyBalanceUi()->listOverdueForClosing($eStructure, $eFinancialYear, $check).'</div>';
		}

		if($check['key'] === 'disposalProduct') {
			return $this->closeCheckDisposalProduct($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'abnormalBalance' and $check['balances'] !== []) {
			return '<div class="util-overflow">'.$this->closeCheckAbnormalBalance($eStructure, $eFinancialYear, $check).'</div>';
		}

		if($check['key'] === 'assetInProgress' and $check['cAssetInProgress']->notEmpty()) {

			$h = '<ul class="financial-year-check-list">';
				foreach($check['cAssetInProgress'] as $eAsset) {
					$h .= '<li>';
						$h .= '<a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'">'.encode($eAsset['description']).'</a> ';
						$h .= '<span class="color-muted">'.s("n°{account}, achat du {date}, {value}", [
							'account' => $eAsset['accountLabel'],
							'date' => \util\DateUi::numeric($eAsset['referenceDate'], \util\DateUi::DATE),
							'value' => \util\TextUi::money($eAsset['value']),
						]).'</span>';
					$h .= '</li>';
				}
			$h .= '</ul>';

			return $h;

		}

		if($check['key'] === 'deposit') {
			return $this->closeCheckDeposit($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'periodicCharge') {
			return '<div class="util-overflow">'.$this->closeCheckPeriodicCharge($eStructure, $eFinancialYear, $check).'</div>';
		}

		if($check['key'] === 'previousVariation') {
			return '<div class="util-overflow">'.$this->closeCheckPreviousVariation($eStructure, $eFinancialYear, $check).'</div>';
		}

		// La ligne du fournisseur seulement : c'est elle qui change de compte.
		if($check['key'] === 'assetSupplier') {
			return new \journal\JournalUi()->list($eStructure, NULL, $check['cOperationAssetSupplier'], $eFinancialYear, readonly: TRUE);
		}

		if($check['key'] === 'ownerAccount') {
			return '<div class="util-overflow">'.$this->closeCheckOwnerAccount($check['movements']).'</div>';
		}

		if($check['key'] === 'payroll') {
			return $this->closeCheckPayroll($eStructure, $eFinancialYear, $check);
		}

		if(in_array($check['key'], ['otherResult', 'exceptionalResult'])) {

			$isVatSplit = $check['isVatSplit'];

			// Repères tirés de BOI-TVA-SECT-80-30-20-10, § 70, 100 et 130, et de l'article 261 du CGI.
			$h = $isVatSplit
				? '<p>'.s("Une écriture de ces comptes est soumise à la TVA quand elle paie une livraison ou une prestation, comme la vente d'une machine dont vous aviez déduit la TVA à l'achat ou une aide qui complète le prix de vos produits. Une indemnité qui répare seulement un dommage, comme une indemnité d'assurance ou de calamité agricole, une aide sans lien avec vos prix de vente et une subvention d'équipement ne le sont pas.").'</p>'
				: '';

			return $h.'<div class="util-overflow">'.$this->closeCheckOtherResult($eStructure, $eFinancialYear, $check['cOperationAccount'], $isVatSplit).'</div>';

		}

		if($check['key'] === 'fees') {
			return $this->closeCheckFees($eStructure, $eFinancialYear, $check);
		}

		if($check['key'] === 'assetOnRegister') {
			return '<div class="util-overflow">'.$this->closeCheckAssetOnRegister($eStructure, $check['cAssetOnRegister']).'</div>';
		}

		if($check['key'] === 'provisionRisks') {
			return '<div class="util-overflow">'.$this->closeCheckProvisions($eStructure, $eFinancialYear, $check['accounts']).'</div>';
		}

		// Une provision par ligne : l'aide d'un seul tenant était trop longue à lire.
		if($check['key'] === 'provisionRegulated') {

			$h = '<ul>';
				$h .= '<li>'.s("Un amortissement fiscal plus rapide que l'amortissement comptable, dégressif par exemple, s'enregistre pour la différence en amortissement dérogatoire au compte n°145. Il se reprend ensuite au résultat au fil de la durée de vie du bien.").'</li>';
				$h .= '<li>'.s("La provision pour hausse de valeur du stock de vaches laitières et allaitantes est plafonnée à 15 000 € par exercice (article 73 A du CGI). Ce plafond est multiplié par le nombre d'associés exploitants d'un GAEC ou d'une EARL, dans la limite de quatre. Sans contrat de vente pluriannuel, la provision et le plafond sont réduits de 10 % pour l'exercice clos en 2025, de 20 % pour l'exercice clos en 2026 et de 25 % ensuite.").'</li>';
				$h .= '<li>'.s("La provision pour hausse des prix (n°143) est interdite aux exploitants agricoles (article 72 C du CGI).").'</li>';
				$h .= '<li>'.s("La déduction pour épargne de précaution (article 73 du CGI) ne s'enregistre pas en comptabilité. Elle se déduit du résultat sur la liasse fiscale.").'</li>';
			$h .= '</ul>';

			return $h.'<div class="util-overflow">'.$this->closeCheckProvisions($eStructure, $eFinancialYear, $check['accounts']).'</div>';

		}

		if($check['key'] === 'cashHigh' and $check['status'] === ClosingLib::STATUS_WATCH) {
			return $this->closeCheckCashCount($eStructure, $check);
		}

		if($check['key'] === 'missingAsset' and $check['cOperation']->notEmpty()) {
			return new \journal\JournalUi()->list($eStructure, NULL, $check['cOperation'], $eFinancialYear, readonly: TRUE, columnsSelected: ['assetReference']);
		}

		// Écritures à supprimer : la liste est là pour les retrouver dans le journal, pas pour les
		// rattacher à une fiche, d'où l'absence de colonne d'immobilisation.
		if(in_array($check['key'], ['manualAmortization', 'manualDepreciation']) and $check['cOperation']->notEmpty()) {
			return new \journal\JournalUi()->list($eStructure, NULL, $check['cOperation'], $eFinancialYear, readonly: TRUE);
		}

		if($check['key'] === 'vatFuel') {

			$h = '';

			foreach($check['accounts'] as $account) {
				$h .= '<p>'.p("{value} écriture du compte {account} déduit toute sa TVA, pour {amount} hors taxe.", "{value} écritures du compte {account} déduisent toute leur TVA, pour {amount} hors taxe.", $account['count'], [
					'account' => '<a href="'.$urlJournal.'/grand-livre?accountLabel='.$account['accountLabel'].'">'.$account['accountLabel'].'</a>',
					'amount' => \util\TextUi::money($account['debit']),
				]).'</p>';
			}

			return $h;

		}

		// Ces écritures sont des charges : elles n'ont pas de fiche à référencer, donc pas de colonne
		// d'immobilisation à afficher.
		if($check['key'] === 'hiddenAsset' and $check['cOperation']->notEmpty()) {
			return new \journal\JournalUi()->list($eStructure, NULL, $check['cOperation'], $eFinancialYear, readonly: TRUE);
		}

		if(in_array($check['key'], ['assetBrut', 'grantBrut', 'assetAmortization']) and $check['brutDiscrepancies'] !== []) {

			$h = '<ul class="financial-year-check-list">';
				foreach($check['brutDiscrepancies'] as $class => $discrepancy) {

					// Le sens de l'écart dit quoi faire, et c'est la seule chose que le logiciel sait.
					// On nomme le geste et non le constat : « une écriture sans fiche » répétait ce
					// que les deux montants disaient déjà, et contredisait à la lettre le point
					// missingAsset qui annonce qu'aucune écriture n'attend d'être rattachée — les
					// deux disaient vrai, mais on ne peut pas demander au lecteur de le démêler.
					$origin = $discrepancy['gap'] > 0
						? s("écriture à passer en comptabilité")
						: s("fiche à créer au registre");

					$h .= '<li>'.s("Compte n°{class} : {register} au registre, {journal} en comptabilité, soit {gap} d'écart ({origin})", [
						'class' => '<a href="'.$urlJournal.'/grand-livre?accountLabel='.$class.'">'.$class.'</a>',
						'register' => \util\TextUi::money($discrepancy['register']),
						'journal' => \util\TextUi::money($discrepancy['journal']),
						'gap' => '<b>'.\util\TextUi::money(abs($discrepancy['gap'])).'</b>',
						'origin' => $origin,
					]).'</li>';

				}
			$h .= '</ul>';

			return $h;

		}

		return '';

	}

	/**
	 * Une ligne par compte 46 non soldé, le sens du solde en deux colonnes comme une balance. Le compte
	 * qui n'a reçu aucune écriture depuis l'ouverture porte une marque : c'est lui qui cache le plus
	 * souvent un oubli d'un exercice précédent.
	 */
	private function closeCheckOtherThirdParty(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Numéro de compte").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="text-end">'.s("Solde débiteur").'</th>';
					$h .= '<th class="text-end">'.s("Solde créditeur").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

			foreach($check['accounts'] as $account) {

				$h .= '<tr>';
					$h .= '<td><a href="'.$urlJournal.'/grand-livre?accountLabel='.$account['accountLabel'].'">'.encode($account['accountLabel']).'</a></td>';
					$h .= '<td>';
						$h .= encode($account['description']);
						if($account['operations'] === 0) {
							$h .= '<div><span class="badge badge-warning">'.s("Aucune écriture depuis l'ouverture").'</span></div>';
						}
					$h .= '</td>';
					$h .= '<td class="text-end t-highlight">'.($account['total'] > 0 ? \util\TextUi::money($account['total']) : '').'</td>';
					$h .= '<td class="text-end t-highlight">'.($account['total'] < 0 ? \util\TextUi::money(-$account['total']) : '').'</td>';
				$h .= '</tr>';

			}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les soldes fournisseurs et clients à l'envers, sur le modèle du point des tiers en retard : un
	 * tiers mène à son solde, un compte sans tiers à son grand livre.
	 */
	private function closeCheckAbnormalBalance(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		$sides = [
			\journal\ThirdPartyBalanceLib::CUSTOMER => s("Client"),
			\journal\ThirdPartyBalanceLib::SUPPLIER => s("Fournisseur"),
		];

		$h = '<table class="tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Tiers").'</th>';
					$h .= '<th></th>';
					$h .= '<th>'.s("Numéro de compte").'</th>';
					$h .= '<th class="text-end">'.s("Solde").'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

			foreach($check['balances'] as $balance) {

				if($balance['eThirdParty']->empty()) {
					$name = ($balance['description'] !== NULL) ? encode($balance['description']) : s("Aucun tiers");
					$url = $urlJournal.'/grand-livre?accountLabel='.$balance['accountLabel'];
				} else {
					$name = encode($balance['eThirdParty']['name']);
					$url = \journal\ThirdPartyBalanceUi::urlFiltered($eStructure, $balance['side'], \journal\ThirdPartyBalanceLib::VIEW_BALANCE, ['thirdParty' => $balance['thirdPartyKey']], $eFinancialYear);
				}

				$h .= '<tr>';
					$h .= '<td>'.$name.'</td>';
					$h .= '<td>'.$sides[$balance['side']].'</td>';
					$h .= '<td>'.encode($balance['accountLabel']).'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money(abs($balance['total'])).' <small class="color-muted">'.$this->getBalanceLabel($balance['total']).'</small></td>';
					$h .= '<td class="text-center td-min-content"><a class="btn btn-xs btn-outline-primary" href="'.$url.'">'.s("Voir").'</a></td>';
				$h .= '</tr>';

			}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les salaires et les charges de l'année, comparés à l'exercice précédent, et sur les deux lignes le
	 * montant du récapitulatif annuel de paie. Le rapport des charges aux salaires reste sans saisie :
	 * aucun document ne le donne.
	 *
	 * Le récapitulatif est une seule pièce : elle se dépose sur la ligne des salaires, et celle des
	 * charges se confronte au même document.
	 */
	private function closeCheckPayroll(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$payroll = $check['payroll'];
		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);
		$acceptCheck = $eFinancialYear->acceptCheck();

		$years = [$payroll['current']];
		$headers = [self::getYear($eFinancialYear)];

		if($payroll['previous'] !== NULL) {
			$years[] = $payroll['previous'];
			$headers[] = self::getYear($payroll['eFinancialYearPrevious']);
		}

		$lines = [
			$check['salaryLabel'] => ['label' => s("Salaires bruts des salariés (n°{value})", \account\AccountSetting::EMPLOYEE_SALARY_CLASS), 'total' => 'salary'],
			$check['socialLabel'] => ['label' => s("Charges sociales des salariés (n°{value})", \account\AccountSetting::EMPLOYEE_SOCIAL_CHARGE_CLASS), 'total' => 'social'],
		];

		$h = $acceptCheck ? $this->getReconciliationOpen($eStructure, $eFinancialYear, $check) : '';

		$h .= '<div class="util-overflow">';
			$h .= '<table class="tr-even financial-year-reconciliation-table">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th></th>';
						foreach($headers as $header) {
							$h .= '<th class="text-end">'.$header.'</th>';
						}
						$h .= '<th class="text-end">'.s("Montant du récapitulatif annuel de paie").'</th>';
						$h .= '<th></th>';
						$h .= '<th>'.s("Pièce justificative").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($lines as $accountLabel => $line) {

						$balance = $check['balances'][$accountLabel];

						$h .= '<tr data-wrapper="amount['.$accountLabel.']">';
							$h .= '<td>'.$line['label'].'</td>';
							foreach($years as $year) {
								$h .= '<td class="text-end">'.\util\TextUi::money($year[$line['total']]).'</td>';
							}

							$h .= $this->getReconciliationCells($eStructure, $eFinancialYear, $check, $accountLabel, $accountLabel, $balance, $balance['hasFile'] ? s("Déposer le récapitulatif") : NULL, $acceptCheck);
						$h .= '</tr>';

					}

					$h .= '<tr>';
						$h .= '<td><b>'.s("Charges sociales pour 100 € de salaire").'</b></td>';
						foreach($years as $year) {
							$h .= '<td class="text-end">'.($year['rate'] === NULL ? '' : '<b>'.\util\TextUi::money($year['rate'], precision: 0).'</b>').'</td>';
						}
						$h .= '<td></td><td></td><td></td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		if($acceptCheck) {
			$h .= $this->getReconciliationSubmit();
			$h .= $this->getReconciliationClose();
		}

		$salaryLabel = $check['salaryLabel'];
		$socialLabel = $check['socialLabel'];

		$salaryValue = '<b>'.\util\TextUi::money(abs((float)$check['balances'][$salaryLabel]['gap'])).'</b>';
		$socialValue = '<b>'.\util\TextUi::money(abs((float)$check['balances'][$socialLabel]['gap'])).'</b>';

		$h .= $this->getReconciliationVerdict($eStructure, $eFinancialYear, $check, $check['balances'][$salaryLabel]['gap'], [
			'conform' => '',
			'missing' => s("Vos salaires bruts en comptabilité sont inférieurs de {value} à votre récapitulatif", ['value' => $salaryValue]),
			'excess' => s("Vos salaires bruts en comptabilité dépassent de {value} votre récapitulatif", ['value' => $salaryValue]),
			'missingDetail' => s("Un salaire de l'année n'a peut-être pas été enregistré, ou il l'a été au net plutôt qu'au brut."),
			'excessDetail' => self::withAccrualDetail(
				$eFinancialYear,
				s("Un salaire a peut-être été enregistré deux fois, ou celui d'une autre année l'a été dans cet exercice."),
				s("Les congés payés acquis et non pris à la clôture comptent aussi en comptabilité sans figurer sur le récapitulatif.")
			),
		]);

		$h .= $this->getReconciliationVerdict($eStructure, $eFinancialYear, $check, $check['balances'][$socialLabel]['gap'], [
			'conform' => '',
			'missing' => s("Vos charges sociales en comptabilité sont inférieures de {value} à votre récapitulatif", ['value' => $socialValue]),
			'excess' => s("Vos charges sociales en comptabilité dépassent de {value} votre récapitulatif", ['value' => $socialValue]),
			'missingDetail' => s("Un appel de cotisations de l'année n'a peut-être pas été enregistré, ou il l'a été sur un autre compte."),
			'excessDetail' => self::withAccrualDetail(
				$eFinancialYear,
				s("Vos propres cotisations ont peut-être été enregistrées au compte n°645 au lieu du compte n°646, ou un appel d'une autre année l'a été dans cet exercice."),
				s("Les charges sur les congés payés à la clôture comptent aussi en comptabilité sans figurer sur le récapitulatif.")
			),
		]);

		foreach(array_merge($payroll['due'], $payroll['advance']) as $account) {

			$arguments = [
				'date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
				'value' => '<b>'.\util\TextUi::money(abs($account['total'])).'</b>',
				'number' => '<a href="'.$urlJournal.'/grand-livre?accountLabel='.$account['accountLabel'].'">'.$account['accountLabel'].'</a>',
			];

			// Le sens du solde, et non le compte, dit ce qu'il en est : un compte de salaires débiteur
			// porte une avance, un compte d'avances créditeur une somme à verser.
			$h .= '<p class="color-muted">'.($account['total'] > 0
				? s("Au {date}, il restait {value} de salaires à verser à vos salariés (n°{number}).", $arguments)
				: s("Au {date}, vous aviez avancé {value} à vos salariés (n°{number}).", $arguments)
			).'</p>';

		}

		return $h;

	}

	/**
	 * Chaque charge régulière avec ses montants du mois en barres, et les mois sans écriture en toutes
	 * lettres : la forme de l'année dit si le mois vide ressemble à un oubli ou à une charge irrégulière.
	 */
	private function closeCheckPeriodicCharge(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		$h = '<table class="tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Numéro de compte").'</th>';
					$h .= '<th>'.s("Intitulé").'</th>';
					$h .= '<th>';
						$h .= '<div class="financial-year-periodic-bars">';
							$h .= '<div class="util-bars-axis" style="--bars: '.count($check['months']).'">';
								foreach($check['months'] as $month) {
									$h .= '<span>'.mb_strtoupper(mb_substr(\util\DateUi::getMonthName((int)substr($month, 5, 2)), 0, 1)).'</span>';
								}
							$h .= '</div>';
						$h .= '</div>';
					$h .= '</th>';
					$h .= '<th>'.s("Mois sans écriture").'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

			foreach($check['accounts'] as $account) {

				$h .= '<tr>';
					$h .= '<td>'.encode($account['accountLabel']).'</td>';
					$h .= '<td>'.encode($account['description']).'</td>';
					$h .= '<td>'.self::getPeriodicBars($account).'</td>';
					$h .= '<td><b>'.implode(', ', array_map(fn($month) => \util\DateUi::getMonthName((int)substr($month, 5, 2)), $account['missing'])).'</b></td>';
					$h .= '<td class="text-center td-min-content"><a class="btn btn-xs btn-outline-primary" href="'.$urlJournal.'/grand-livre?accountLabel='.$account['accountLabel'].'">'.s("Voir").'</a></td>';
				$h .= '</tr>';

			}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les montants du mois d'une charge régulière en barres, à l'échelle du mois le plus chargé, que
	 * l'écran de clôture et la revue manuelle montrent pareillement.
	 *
	 * @param array $chart Une entrée de `accounts` ou de `charts` de ClosingLib::getPeriodicCharges()
	 */
	public static function getPeriodicBars(array $chart): string {

		$h = '<div class="financial-year-periodic-bars">';
			$h .= '<div class="util-bars-max">'.\util\TextUi::money($chart['max']).'</div>';
			$h .= '<div class="util-bars" style="--bars: '.count($chart['bars']).'; color: var(--accounting)">';

				foreach($chart['bars'] as $bar) {
					$h .= '<span style="--bar: '.$bar.'"></span>';
				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les charges qui ont beaucoup changé, sur le modèle du tableau des salaires, avec l'écart.
	 */
	private function closeCheckPreviousVariation(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		$yearPrevious = self::getYear($check['eFinancialYearPrevious']);

		$h = '<table class="tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Numéro de compte").'</th>';
					$h .= '<th>'.s("Intitulé").'</th>';
					$h .= '<th class="text-end">'.self::getYear($eFinancialYear).'</th>';
					$h .= '<th class="text-end">'.($check['isProrated'] ? s("{year} (sur {value} mois)", ['year' => $yearPrevious, 'value' => $check['months']]) : $yearPrevious).'</th>';
					$h .= '<th class="text-end">'.s("Écart").'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

			foreach($check['accounts'] as $account) {

				$h .= '<tr>';
					$h .= '<td>'.encode($account['accountLabel']).'</td>';
					$h .= '<td>'.encode($account['description']).'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money($account['total']).'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money($account['previous']).'</td>';
					$h .= '<td class="text-end"><b>'.($account['gap'] > 0 ? '+' : '').\util\TextUi::money($account['gap']).'</b></td>';
					$h .= '<td class="text-center td-min-content"><a class="btn btn-xs btn-outline-primary" href="'.$urlJournal.'/grand-livre?accountLabel='.$account['accountLabel'].'">'.s("Voir").'</a></td>';
				$h .= '</tr>';

			}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les apports puis les prélèvements de l'exploitant, chacun sous une tête qui porte son total.
	 */
	private function closeCheckOwnerAccount(array $movements): string {

		$h = '<table class="tbody-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Numéro de compte").'</th>';
					$h .= '<th>'.s("Intitulé").'</th>';
					$h .= '<th class="text-end">'.s("Écritures").'</th>';
					$h .= '<th class="text-end">'.s("Montant hors TVA").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($movements as $direction => $group) {

				$h .= '<tbody class="tbody-group tbody-group-head">';
					$h .= '<tr class="tr-title">';
						$h .= '<td colspan="2">'.match($direction) {
							'in' => s("Vos apports"),
							'out' => s("Vos prélèvements"),
						}.'</td>';
						$h .= '<td class="text-end">'.$group['operations'].'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($group['total']).'</td>';
					$h .= '</tr>';
				$h .= '</tbody>';

				$h .= '<tbody class="tbody-group-sub">';
					foreach($group['lines'] as $line) {
						$h .= '<tr class="tr-sub">';
							$h .= '<td>'.encode($line['accountLabel']).'</td>';
							$h .= '<td>'.encode($line['description']).'</td>';
							$h .= '<td class="text-end">'.$line['operations'].'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($line['total']).'</td>';
						$h .= '</tr>';
					}
				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le titre du point des honoraires : les bénéficiaires au-delà du seuil quand le payé suffit pour chacun, les tiers
	 * que ce qui n'est pas compté comme payé pourrait faire passer quand il y en a un, sinon les écritures sans tiers
	 * qui pourraient faire passer le seuil, toutes années civiles de l'exercice additionnées. Le titre ne demande de
	 * rattacher que les écritures que l'écran laisse encore modifier, comme le bloc de chaque exercice.
	 */
	private static function getCheckFeesTitle(array $check): string {

		$threshold = \util\TextUi::money(\fees\FeesSetting::THRESHOLD, precision: 0);

		$beneficiaries = array_sum(array_column($check['years'], 'beneficiaries'));
		$retained = array_sum(array_column($check['years'], 'retained'));

		if($beneficiaries > 0 and $beneficiaries === $retained) {
			return p("Vérifier un bénéficiaire d'honoraires, de commissions ou de frais d'actes au-delà de {threshold}", "Vérifier {value} bénéficiaires d'honoraires, de commissions ou de frais d'actes au-delà de {threshold}", $beneficiaries, [
				'threshold' => $threshold,
			]);
		}

		if($beneficiaries > 0) {
			return p("Vérifier un tiers dont les honoraires, commissions ou frais d'actes peuvent dépasser {threshold}", "Vérifier {value} tiers dont les honoraires, commissions ou frais d'actes peuvent dépasser {threshold}", $beneficiaries, [
				'threshold' => $threshold,
			]);
		}

		// Par identifiant d'écriture : une écriture réglée sur deux années civiles est dans chacune
		$financialYears = array_merge(...array_map(fn(array $year) => $year['withoutThirdParty']['financialYears'] ?? [], $check['years']));
		$operationsUpdatable = array_replace([], ...array_column($financialYears, 'operationsUpdatable'));

		$operations = count($operationsUpdatable);
		$updatable = count(array_filter($operationsUpdatable));

		if($operations > 0 and $updatable === 0) {
			return p("Retrouver le bénéficiaire d'une écriture d'honoraires, de commissions ou de frais d'actes", "Retrouver le bénéficiaire de {value} écritures d'honoraires, de commissions ou de frais d'actes", $operations);
		}

		if($operations > 0 and $updatable === $operations) {
			return p("Rattacher une écriture d'honoraires, de commissions ou de frais d'actes à son bénéficiaire", "Rattacher {value} écritures d'honoraires, de commissions ou de frais d'actes à leur bénéficiaire", $operations);
		}

		if($operations > 0) {
			return p("Retrouver le bénéficiaire de {operations} écritures d'honoraires, de commissions ou de frais d'actes et en rattacher une", "Retrouver le bénéficiaire de {operations} écritures d'honoraires, de commissions ou de frais d'actes et en rattacher {value}", $updatable, [
				'operations' => $operations,
			]);
		}

		$paymentProviders = array_merge(...array_column($check['years'], 'paymentProviders'));

		// Comme pour les tiers : un prestataire que seules ses commissions sans date de règlement font montrer n'a pas
		// dépassé le seuil
		if(array_all($paymentProviders, fn(array $paymentProvider) => $paymentProvider['total'] > \fees\FeesSetting::THRESHOLD)) {
			return p("Vérifier les commissions d'un prestataire de paiement au-delà de {threshold}", "Vérifier les commissions de {value} prestataires de paiement au-delà de {threshold}", count($paymentProviders), [
				'threshold' => $threshold,
			]);
		}

		return p("Vérifier les commissions d'un prestataire de paiement qui peuvent dépasser {threshold}", "Vérifier les commissions de {value} prestataires de paiement qui peuvent dépasser {threshold}", count($paymentProviders), [
			'threshold' => $threshold,
		]);

	}

	/**
	 * La règle de la DAS2, ce que le point fait des frais d'actes quand il en montre, puis ce que compte la colonne du
	 * payé, au-dessus d'un tableau de tiers seulement : le bloc des écritures sans tiers et celui d'un prestataire de
	 * paiement disent eux-mêmes ce que leurs montants comptent.
	 */
	private static function getCheckFeesDetail(array $check): string {

		$h = s("Vous déclarez sur la DAS2 les honoraires, commissions et vacations payés à un même bénéficiaire quand leur total dépasse {threshold} dans l'année civile.", [
			'threshold' => \util\TextUi::money(\fees\FeesSetting::THRESHOLD, precision: 0),
		]);

		if(array_any($check['years'], fn(array $fees) => $fees['deeds'])) {
			$h .= ' '.s("Les frais d'actes sont comptés ici pour être vérifiés avant la déclaration. Vous pouvez ne pas déclarer les honoraires d'un notaire ou d'un huissier fixés au tarif réglementaire pour les actes portés à son répertoire, et les frais qu'il a payés pour votre compte, comme l'enregistrement d'un acte, ne sont pas à déclarer.");
		}

		$years = array_keys(array_filter($check['years'], fn(array $fees) => $fees['accounts'] !== []));

		if(count($years) === 1) {
			$h .= ' '.s("Les montants de la colonne « Payé en {year} » sont les sommes payées à chaque tiers en {year}, TVA comprise.", ['year' => $years[0]]);
		} else if(count($years) > 1) {
			$h .= ' '.s("Les montants des colonnes « Payé en » sont les sommes payées à chaque tiers pendant l'année civile, TVA comprise.");
		}

		return $h;

	}

	/**
	 * Par année civile que l'exercice recoupe, les bénéficiaires d'honoraires au-delà du seuil, les écritures sans tiers
	 * qui pourraient le faire passer, et les prestataires de paiement au-delà du seuil : le grand livre ne filtre que
	 * sur un tiers nommé, les écritures sans tiers se lisent donc dans celui du compte.
	 */
	private function closeCheckFees(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$urlBook = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/grand-livre';

		// Le titre compte déjà les écritures sans tiers quand elles sont tout ce que montre une seule année civile
		$beneficiaries = array_sum(array_column($check['years'], 'beneficiaries'));
		$withCount = (count($check['years']) > 1 or $beneficiaries > 0);

		$h = '';

		foreach($check['years'] as $year => $fees) {

			if(count($check['years']) > 1) {
				$h .= '<h4>'.$year.'</h4>';
			}

			if($fees['accounts'] !== []) {

				$h .= '<div class="util-overflow">';
					$h .= '<table class="tr-even tr-hover">';

						$h .= '<thead>';
							$h .= '<tr>';
								$h .= '<th>'.s("Tiers").'</th>';
								$h .= '<th class="hide-sm-down">'.s("Numéro de compte").'</th>';
								$h .= '<th class="text-end hide-sm-down">'.s("Écritures").'</th>';
								$h .= '<th class="text-end">'.s("Payé en {year}", ['year' => $year]).'</th>';
								$h .= '<th></th>';
							$h .= '</tr>';
						$h .= '</thead>';

						$h .= '<tbody>';

						foreach($fees['accounts'] as $line) {

							$h .= '<tr>';
								$h .= '<td>';
									$h .= encode($line['eThirdParty']['name']);
									$h .= $this->getCheckFeesSetAside($line);
								$h .= '</td>';
								$h .= '<td class="hide-sm-down">'.encode($line['accountLabels']).'</td>';
								$h .= '<td class="text-end hide-sm-down">'.$line['operations'].'</td>';
								$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($line['total']).'</td>';
								$h .= '<td class="text-center td-min-content"><a class="btn btn-xs btn-outline-primary" href="'.$urlBook.'?thirdParty='.$line['eThirdParty']['id'].'">'.s("Voir").'</a></td>';
							$h .= '</tr>';

						}

						$h .= '</tbody>';

					$h .= '</table>';
				$h .= '</div>';

			}

			if($fees['withoutThirdParty'] !== NULL) {
				$h .= $this->getCheckFeesWithoutThirdParty($eFinancialYear, $year, $fees['withoutThirdParty'], $withCount);
			}

			// Aucun des textes lus (CGI 240, BOI-BIC-DECLA-30-70-20 § 180 et § 290) ne dit si la commission d'un prestataire de paiement est à déclarer : le point la montre sans trancher
			foreach($fees['paymentProviders'] as $paymentProvider) {

				$content = '';

				if($paymentProvider['total'] !== 0.0) {
					$content .= '<p>'.s("{name} a retenu {amount} de commissions sur vos encaissements en {year}, TVA comprise.", [
						'name' => encode($paymentProvider['eThirdParty']['name']),
						'amount' => '<b>'.\util\TextUi::money($paymentProvider['total']).'</b>',
						'year' => $year,
					]).'</p>';
				}
				if($paymentProvider['setAside'] !== 0.0) {
					$content .= '<p>'.s("{amount} de commissions de {name} n'ont pas de date de règlement, TVA comprise.", [
						'name' => encode($paymentProvider['eThirdParty']['name']),
						'amount' => '<b>'.\util\TextUi::money($paymentProvider['setAside']).'</b>',
					]).'</p>';
				}
				$content .= '<p>'.(($paymentProvider['total'] !== 0.0 and $paymentProvider['setAside'] !== 0.0)
					? s("Ces montants sont montrés à part, sans être comptés avec un bénéficiaire.")
					: s("Ce montant est montré à part, sans être compté avec un bénéficiaire.")).'</p>';
				$content .= '<p>'.s("Demandez à votre service des impôts des entreprises si ces commissions font partie de celles à déclarer sur la DAS2.").'</p>';
				$content .= '<p><a class="btn btn-sm btn-outline-primary" href="'.$urlBook.'?thirdParty='.$paymentProvider['eThirdParty']['id'].'">'.s("Voir").'</a></p>';

				$h .= \main\DesignUi::getCallout('info', $content, 'mt-1 mb-0');

			}

		}

		return $h;

	}

	/**
	 * Les écritures sans tiers d'une année civile, leurs montants, puis l'exercice qui porte chacune, avec le geste que
	 * ses écritures permettent, une phrase par ligne. Une facture restée due à la clôture d'un exercice à l'engagement
	 * est dans l'exercice d'avant : clos, il ne permet plus de la modifier. Un exercice ouvert refuse aussi une écriture
	 * validée ou rattachée à une déclaration de TVA, et la phrase ne demande de rattacher que celles qu'il laisse
	 * modifier. Le grand livre de leurs comptes est dans la tête de la carte (getCheckFeesLinks()).
	 */
	private function getCheckFeesWithoutThirdParty(FinancialYear $eFinancialYear, int $year, array $withoutThirdParty, bool $withCount): string {

		$threshold = \util\TextUi::money(\fees\FeesSetting::THRESHOLD, precision: 0);
		$financialYears = $withoutThirdParty['financialYears'];

		$isHere = (count($financialYears) === 1 and $financialYears[0]['eFinancialYear']->is($eFinancialYear));

		$sentences = [];

		if($withCount) {
			$sentences[] = p("Une écriture d'honoraires, de commissions ou de frais d'actes n'a pas de tiers.", "{value} écritures d'honoraires, de commissions ou de frais d'actes n'ont pas de tiers.", $withoutThirdParty['operations']);
		}

		// Le payé et ce que le relevé met de côté, chacun avec son montant : le second n'est pas payé
		if($withoutThirdParty['total'] !== 0.0) {
			$sentences[] = s("{amount} ont été payés en {year}, TVA comprise.", ['amount' => '<b>'.\util\TextUi::money($withoutThirdParty['total']).'</b>', 'year' => $year]);
		}

		if($withoutThirdParty['setAside'] !== 0.0) {
			$sentences[] = s("{value} de factures n'ont pas de date de règlement, TVA comprise.", '<b>'.\util\TextUi::money($withoutThirdParty['setAside']).'</b>');
		}

		foreach($financialYears as $financialYear) {

			$eFinancialYearOperation = $financialYear['eFinancialYear'];
			$values = ['year' => FinancialYearUi::getYear($eFinancialYearOperation), 'threshold' => $threshold];

			if($isHere === FALSE) {
				$sentences[] = (count($financialYears) === 1
					? p("Elle est dans l'exercice {year}.", "Elles sont dans l'exercice {year}.", $financialYear['operations'], $values)
					: p("L'une est dans l'exercice {year}.", "{value} sont dans l'exercice {year}.", $financialYear['operations'], $values));
			}

			$updatable = count(array_filter($financialYear['operationsUpdatable']));
			$locked = $financialYear['operations'] - $updatable;

			if($locked === 0) {
				$sentences[] = p("Rattachez-la à son bénéficiaire pour savoir s'il dépasse {threshold}.", "Rattachez chacune à son bénéficiaire pour savoir s'il dépasse {threshold}.", $financialYear['operations'], $values);
			} else if($eFinancialYearOperation->acceptAdd() === FALSE) {
				$sentences[] = p("Cet exercice est clos et elle ne peut plus être modifiée. Retrouvez son bénéficiaire sur sa facture pour savoir s'il dépasse {threshold}.", "Cet exercice est clos et elles ne peuvent plus être modifiées. Retrouvez le bénéficiaire de chacune sur sa facture pour savoir s'il dépasse {threshold}.", $financialYear['operations'], $values);
			} else if($updatable === 0) {
				$sentences[] = p("Elle ne peut plus être modifiée. Retrouvez son bénéficiaire sur sa facture pour savoir s'il dépasse {threshold}.", "Elles ne peuvent plus être modifiées. Retrouvez le bénéficiaire de chacune sur sa facture pour savoir s'il dépasse {threshold}.", $financialYear['operations'], $values);
			} else {
				$sentences[] = p("L'une ne peut plus être modifiée. Retrouvez son bénéficiaire sur sa facture.", "{value} d'entre elles ne peuvent plus être modifiées. Retrouvez le bénéficiaire de chacune sur sa facture.", $locked);
				$sentences[] = p("Rattachez celle qui reste à son bénéficiaire.", "Rattachez les {value} autres, chacune à son bénéficiaire.", $updatable);
				$sentences[] = s("Vous saurez ainsi si un bénéficiaire dépasse {threshold}.", $values);
			}

		}

		$content = '';

		foreach($sentences as $sentence) {
			$content .= '<p>'.$sentence.'</p>';
		}

		$h = \main\DesignUi::getCallout('todo', $content, 'mt-1 mb-0');

		return $h;

	}

	/**
	 * Le grand livre des comptes qui portent des écritures sans tiers, un lien par compte et par exercice, le grand
	 * livre ne filtrant que sur un préfixe. « Voir ces écritures » ne se dit que d'un lien seul sur une carte sans
	 * tableau de tiers : à côté d'un tableau, il ne dirait pas de quelles écritures il s'agit.
	 */
	private function getCheckFeesLinks(\structure\Structure $eStructure, array $check): string {

		$links = [];
		$financialYearIds = [];

		foreach($check['years'] as $fees) {

			foreach($fees['withoutThirdParty']['financialYears'] ?? [] as $financialYear) {

				$eFinancialYearOperation = $financialYear['eFinancialYear'];
				$urlBook = \structure\StructureUi::urlJournal($eStructure, $eFinancialYearOperation).'/grand-livre';

				foreach(array_keys($financialYear['accounts']) as $accountPrefix) {
					$url = $urlBook.'?accountLabel='.urlencode((string)$accountPrefix);
					$links[$url] = [(string)$accountPrefix, FinancialYearUi::getYear($eFinancialYearOperation)];
					$financialYearIds[$eFinancialYearOperation['id']] = TRUE;
				}

			}

		}

		$hasTable = array_any($check['years'], fn(array $fees) => $fees['accounts'] !== []);

		$h = '';

		foreach($links as $url => [$accountPrefix, $financialYearLabel]) {

			if(count($links) === 1 and $hasTable === FALSE) {
				$label = s("Voir ces écritures");
			} else if(count($financialYearIds) === 1) {
				$label = s("Voir le compte {value}", $accountPrefix);
			} else {
				$label = s("Voir le compte {account} en {year}", ['account' => $accountPrefix, 'year' => $financialYearLabel]);
			}

			$h .= '<a href="'.$url.'" class="btn btn-outline-primary btn-sm">'.$label.'</a>';

		}

		// La carte mène au relevé de chaque année civile qu'elle contrôle, où se règle ce qu'elle signale (décidé le 2026-12-01)
		foreach(array_keys($check['years']) as $year) {
			$h .= '<a href="'.\fees\FeesUi::url($eStructure, $year).'" class="btn btn-outline-primary btn-sm">'.s("Voir la déclaration des honoraires {value}", $year).'</a>';
		}

		return $h;

	}

	/**
	 * Sous le nom du tiers, ce que le relevé ne compte pas comme payé, chaque sorte avec son montant, et la part d'un
	 * avoir déduite d'une facture d'une autre nature.
	 */
	private function getCheckFeesSetAside(array $line): string {

		$h = '';

		if($line['unpaid'] !== 0.0) {
			$h .= '<div class="util-annotation">'.s("{value} de factures sans date de règlement", \util\TextUi::money($line['unpaid'])).'</div>';
		}

		if($line['opening'] !== 0.0) {
			$h .= '<div class="util-annotation">'.s("{value} réglés sur des à-nouveaux sans facture retrouvée", \util\TextUi::money($line['opening'])).'</div>';
		}

		if($line['otherNature'] !== 0.0) {
			$h .= '<div class="util-annotation">'.s("{value} d'avoirs déduits d'une facture d'une autre nature", \util\TextUi::money($line['otherNature'])).'</div>';
		}

		return $h;

	}

	/** Les biens au registre, par date de mise en service, chacun vers sa fiche. */
	private function closeCheckAssetOnRegister(\structure\Structure $eStructure, \Collection $cAsset): string {

		$h = '<table class="tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Immobilisation").'</th>';
					$h .= '<th class="hide-sm-down">'.s("Numéro de compte").'</th>';
					$h .= '<th class="hide-sm-down">'.s("Mise en service").'</th>';
					$h .= '<th>'.s("Fin d'amortissement").'</th>';
					$h .= '<th class="text-end">'.s("Valeur d'origine").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

			foreach($cAsset as $eAsset) {

				$h .= '<tr>';
					$h .= '<td><a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'">'.encode($eAsset['description']).'</a></td>';
					$h .= '<td class="hide-sm-down">'.encode($eAsset['accountLabel']).'</td>';
					$h .= '<td class="hide-sm-down">'.\util\DateUi::numeric($eAsset['startDate'], \util\DateUi::DATE).'</td>';
					// Un bien qui ne s'amortit pas, comme un terrain, n'a pas de fin d'amortissement
					$h .= '<td>'.($eAsset['endDate'] !== NULL ? \util\DateUi::numeric($eAsset['endDate'], \util\DateUi::DATE) : '').'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money($eAsset['value']).'</td>';
				$h .= '</tr>';

			}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/** Les comptes de provision de l'exercice, comme au tableau des provisions de la liasse. */
	private function closeCheckProvisions(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $provisions): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		$h = '<table class="tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Numéro de compte").'</th>';
					$h .= '<th>'.s("Intitulé").'</th>';
					$h .= '<th class="text-end">'.s("Début").'</th>';
					$h .= '<th class="text-end">'.s("Mouvements").'</th>';
					$h .= '<th class="text-end">'.s("Fin").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

			foreach($provisions as $provision) {

				$h .= '<tr>';
					$h .= '<td><a href="'.$urlJournal.'/grand-livre?accountLabel='.$provision['accountLabel'].'">'.encode($provision['accountLabel']).'</a></td>';
					$h .= '<td>'.encode($provision['description']).'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money($provision['opening']).'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money($provision['movement']).'</td>';
					$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($provision['total']).'</td>';
				$h .= '</tr>';

			}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/** Les autres charges et autres produits, un total par compte et le grand livre du compte. */
	private function closeCheckOtherResult(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cOperation, bool $isVatSplit = FALSE): string {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);

		$h = '<table class="tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Numéro de compte").'</th>';
					$h .= '<th>'.s("Intitulé").'</th>';
					$h .= '<th class="text-end">'.s("Écritures").'</th>';
					if($isVatSplit) {
						$h .= '<th class="text-end">'.s("Avec TVA").'</th>';
						$h .= '<th class="text-end">'.s("Sans TVA").'</th>';
					}
					$h .= '<th class="text-end">'.s("Solde").'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

			foreach($cOperation as $eOperation) {

				$h .= '<tr>';
					$h .= '<td>'.encode($eOperation['accountLabel']).'</td>';
					$h .= '<td>'.encode($eOperation['description']).'</td>';
					$h .= '<td class="text-end">'.$eOperation['operations'].'</td>';
					// Une colonne reste vide quand le compte n'a aucune écriture de ce côté : un zéro se lirait
					// comme des écritures qui se compensent.
					if($isVatSplit) {
						$h .= '<td class="text-end">'.($eOperation['operationsWithVat'] > 0 ? $this->getVatSplitAmount($eOperation['totalWithVat'], $eOperation['total']) : '').'</td>';
						$h .= '<td class="text-end">'.($eOperation['operationsWithoutVat'] > 0 ? $this->getVatSplitAmount($eOperation['totalWithoutVat'], $eOperation['total']) : '').'</td>';
					}
					$h .= '<td class="text-end">'.\util\TextUi::money(abs($eOperation['total'])).' <small class="color-muted">'.$this->getBalanceLabel($eOperation['total']).'</small></td>';
					$h .= '<td class="text-center td-min-content"><a class="btn btn-xs btn-outline-primary" href="'.$urlJournal.'/grand-livre?accountLabel='.$eOperation['accountLabel'].'">'.s("Voir").'</a></td>';
				$h .= '</tr>';

			}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le comptage des espèces, billet par billet et pièce par pièce, comparé au compte n°53 et à chaque
	 * cahier d'espèces qui peut encore recevoir un écart. La somme se fait dans le navigateur
	 * (FinancialYearCashCount) et rien n'est enregistré.
	 *
	 * Les champs n'ont pas de nom : ils vivent dans le formulaire de clôture, et un champ nommé
	 * partirait avec elle.
	 */
	private function closeCheckCashCount(\structure\Structure $eStructure, array $check): string {

		$form = new \util\FormUi();

		$date = \util\DateUi::numeric($check['balanceDate'], \util\DateUi::DATE);

		$column = function(string $title, array $faces) use ($form): string {

			$rows = '';

			foreach($faces as $face) {

				$id = 'financial-year-cash-count-'.str_replace('.', '-', (string)$face);

				$cells = '<label for="'.$id.'">'.($face >= 1
					? \util\TextUi::money($face, precision: 0)
					: p("{value} centime", "{value} centimes", (int)round($face * 100))
				).'</label>';
				$cells .= $form->number(attributes: ['id' => $id, 'min' => 0, 'step' => 1, 'inputmode' => 'numeric', 'placeholder' => '0', 'data-face' => $face]);
				$cells .= '<span data-amount></span>';

				$rows .= \main\DesignUi::getRow('div', $cells);

			}

			$h = '<div class="util-board-column">';
				$h .= '<h3 class="util-board-column-title">'.$title.'</h3>';
				$h .= '<div class="util-board-column-body">'.\main\DesignUi::getRows($rows).'</div>';
			$h .= '</div>';

			return $h;

		};

		$h = '<div class="financial-year-cash-count mt-2" data-book="'.$check['amount'].'" oninput="FinancialYearCashCount.update(this)" onkeydown="FinancialYearCashCount.keydown(event)">';

			$h .= '<div class="util-board-columns">';
				$h .= $column(s("Billets"), [500, 200, 100, 50, 20, 10, 5]);
				$h .= $column(s("Pièces"), [2, 1, 0.5, 0.2, 0.1, 0.05, 0.02, 0.01]);
			$h .= '</div>';

			$cells = '<span>'.s("Solde du compte n°{account} au {date}", ['account' => \account\AccountSetting::CASH_ACCOUNT_CLASS, 'date' => $date]).'</span>';
			$cells .= '<b>'.\util\TextUi::money($check['amount']).'</b>';

			$rows = \main\DesignUi::getRow('div', $cells);

			foreach($check['cRegister'] as $eRegister) {
				$cells = '<span>'.s("Solde du {register} au {date}", ['register' => \cash\RegisterUi::getName($eRegister), 'date' => $date]).'</span>';
				$cells .= '<b>'.\util\TextUi::money($check['cashCountBalances'][$eRegister['id']]).'</b>';
				$rows .= \main\DesignUi::getRow('div', $cells);
			}

			$rows .= \main\DesignUi::getRow('div', '<span>'.s("Espèces comptées").'</span><b data-counted></b>', 'hide', ['data-counted-row']);

			$h .= \main\DesignUi::getRows($rows);

			// Le montant de l'écart se calcule dans le navigateur : {value} reste dans la phrase, et s()
			// effacerait les accolades d'un repère qu'on ne lui donne pas.
			$h .= '<div class="mt-1 hide" data-result';
				$h .= ' '.attr('data-equal', s("Vos espèces correspondent à votre comptabilité."));
				$h .= ' '.attr('data-less', s("Il manque {value} dans votre caisse par rapport à votre comptabilité. Enregistrez les dépôts à la banque et les achats en espèces oubliés, puis comptez de nouveau.", ['value' => '{value}']));
				$h .= ' '.attr('data-more', s("Votre caisse contient {value} de plus que votre comptabilité. Une vente encaissée en espèces n'a peut-être pas été enregistrée.", ['value' => '{value}']));
			$h .= '></div>';

			foreach($check['cRegister'] as $eRegister) {

				$register = \cash\RegisterUi::getName($eRegister);

				$h .= '<div class="mt-1 hide" data-register-result="'.$check['cashCountBalances'][$eRegister['id']].'"';
					$h .= ' '.attr('data-equal', s("Vos espèces correspondent à votre {register}.", ['register' => $register]));
					$h .= ' '.attr('data-gap', s("Vos espèces et votre {register} ont {value} d'écart. Constatez cet écart pour corriger le solde du cahier.", ['register' => $register, 'value' => '{value}']));
				$h .= '>';
					$h .= '<p data-text></p>';
					$h .= '<a href="'.\structure\StructureUi::urlConnected('/cash/cash:updateBalance', $eStructure).'&id='.$eRegister['id'].'" class="btn btn-outline-primary" data-register-button>';
						$h .= \Asset::icon('plus-slash-minus').' '.s("Constater un écart de caisse");
					$h .= '</a>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les points que l'utilisateur a déclaré avoir vérifiés lui-même.
	 *
	 * Ils gardent leur contenu, comme les informatifs : on peut vouloir rouvrir un point validé
	 * pour revoir un chiffre. La date de la vérification accompagne chacun — c'est elle qui permet
	 * de reprendre une clôture entamée sans se demander où on en était.
	 */
	private function closeChecksVerified(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $checks, ?string $checkRequested = NULL): string {

		$layers = min(count($checks) - 1, 3);

		$h = '<div class="util-deck '.($layers > 0 ? 'util-deck-'.$layers : '').' '.self::getDeckOpen($checks, $checkRequested).' mb-2">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				'<div class="util-icon util-icon-sm util-icon-round util-icon-muted color-success">'.\Asset::icon('person-check').'</div>',
				p("{value} point que vous avez vérifié", "{value} points que vous avez vérifiés", count($checks)),
				toggle: \main\DesignUi::getDeckToggle()
			);

			$h .= '<div class="util-deck-fold">';
				$h .= '<div class="util-deck-content">';
					foreach(self::sortByTheme($checks) as $check) {
						$h .= $this->closeCheck($eStructure, $eFinancialYear, $check, $checkRequested);
					}
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'alerte posée sur la tête d'une pile qui cache quelque chose à faire.
	 *
	 * La pile des points à confronter est repliée par défaut, et c'est voulu : dépliée, elle occupait
	 * la moitié de l'écran. Mais deux choses peuvent s'y cacher sans que rien ne les annonce. Un point
	 * périmé, qui revient dans le flux mais retombe dans la pile s'il est informatif. Et un écart
	 * constaté entre un solde et la pièce qui lui fait face, sur les cotisations ou sur un emprunt :
	 * celui-là appelle une écriture, et il serait absurde qu'il faille ouvrir la pile pour l'apprendre.
	 *
	 * Le triangle le dit depuis l'extérieur.
	 */
	private function closeChecksAlert(array $checks): string {

		$nStale = count(array_filter($checks, fn($check) => ($check['checkedChanged'] ?? FALSE)));
		$nGap = count(array_filter($checks, fn($check) => \financialYear\ClosingLib::hasReconciliationGap($check)));

		if($nStale === 0 and $nGap === 0) {
			return '';
		}

		return '<span class="color-warning">'.\Asset::icon('exclamation-triangle').'</span>';

	}

	/**
	 * Les points informatifs se replient aussi, mais entiers.
	 *
	 * Ils ne demandent aucune action et ne se comptent nulle part : ce sont des montants à
	 * confronter à une pièce que le logiciel n'a pas. Dépliés, ils occupaient la moitié de l'écran
	 * et poussaient hors de vue les points qui bloquent vraiment (mesuré sur une structure,
	 * cinq cartes sur onze pour 4,7 écrans de haut).
	 *
	 * Contrairement aux points conformes, qui tiennent en une ligne de titre, ceux-ci gardent leur
	 * contenu : c'est le détail des soldes qu'on vient chercher, pas le libellé.
	 */
	private function closeChecksInfo(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $checks, ?string $checkRequested = NULL): string {

		$layers = min(count($checks) - 1, 3);

		$h = '<div class="util-deck '.($layers > 0 ? 'util-deck-'.$layers : '').' '.self::getDeckOpen($checks, $checkRequested).' mb-2">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				// color-secondary et non color-info : --info est un token de fond (#e1eaff), illisible
				// en couleur de texte. C'est --secondary que portent les liserés des cartes de cette
				// pile, l'icône s'aligne donc sur ce qu'elle annonce.
				'<div class="util-icon util-icon-sm util-icon-round util-icon-muted color-secondary">'.\Asset::icon('info-circle').'</div>',
				// Ne parle plus de documents : les points qui se confrontent à une pièce ont leur propre
				// étape depuis qu'ils pèsent un écran chacun. Ce qui reste ici est informatif sans être
				// un rapprochement, comme un résultat non affecté sur un exercice qu'on ne peut plus saisir.
				p("{value} point pour information", "{value} points pour information", count($checks)),
				aside: $this->closeChecksAlert($checks),
				toggle: \main\DesignUi::getDeckToggle()
			);

			$h .= '<div class="util-deck-fold">';
				$h .= '<div class="util-deck-content">';
					foreach(self::sortByTheme($checks) as $check) {
						$h .= $this->closeCheck($eStructure, $eFinancialYear, $check, $checkRequested);
					}
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les points conformes ne disparaissent pas : celui qui prépare sa clôture veut voir ce qui est
	 * déjà fait. Ils tiennent en une ligne, dépliable.
	 *
	 * Sauf ceux qui ont écrit : leurs écritures ne se corrigent que depuis leur carte, le livre journal
	 * les refusant, et une ligne ne mènerait nulle part. Ils viennent entiers, après les lignes, et
	 * comptent dans la tête de pile comme les autres.
	 */
	private function closeChecksDone(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $checks, ?string $checkRequested = NULL): string {

		$layers = min(count($checks) - 1, 3);

		$checks = self::sortByTheme($checks);

		$isWritten = fn(array $check) => $check['isWritten'];

		$checksWritten = array_values(array_filter($checks, $isWritten));
		$checksRow = array_values(array_filter($checks, fn($check) => $isWritten($check) === FALSE));

		$h = '<div class="util-deck '.($layers > 0 ? 'util-deck-'.$layers : '').' '.self::getDeckOpen($checks, $checkRequested).' mb-2">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				'<div class="util-icon util-icon-sm util-icon-round util-icon-muted color-success">'.\Asset::icon('check-lg').'</div>',
				p("{value} point conforme", "{value} points conformes", count($checks)),
				toggle: \main\DesignUi::getDeckToggle()
			);

			$h .= '<div class="util-deck-fold">';
				foreach($checksRow as $check) {
					$title = encode(self::getCheckTitle($check, $eFinancialYear));

					// Conforme ne veut pas dire terminé pour toujours : l'inventaire des stocks se
					// corrige, et sans ce lien l'écran qui l'a produit devient inatteignable dès
					// que le point passe au vert.
					if(($check['url'] ?? NULL) !== NULL) {
						$title = '<a href="'.$check['url'].'">'.$title.'</a>';
					}

					$h .= '<div class="util-deck-row">';
						$h .= '<span class="color-success">'.\Asset::icon('check-lg').'</span>';
						$h .= '<span class="util-deck-row-name">'.$title.'</span>';
					$h .= '</div>';
				}
				if($checksWritten !== []) {
					$h .= '<div class="util-deck-content">';
						foreach($checksWritten as $check) {
							$h .= $this->closeCheck($eStructure, $eFinancialYear, $check, $checkRequested);
						}
					$h .= '</div>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/** Une pile s'ouvre d'elle-même quand elle contient le point vers lequel renvoie le livre journal. */
	private static function getDeckOpen(array $checks, ?string $checkRequested): string {

		foreach($checks as $check) {
			if($check['key'] === $checkRequested) {
				return 'util-deck-open';
			}
		}

		return '';

	}

	/**
	 * Le bouton de clôture. Il apparaît deux fois, en tête dans le verdict et en pied après ce que
	 * la clôture écrira : sur un écran qu'on parcourt, l'action ne doit jamais être hors de portée.
	 * Désactivé, sa raison se lit dans l'étape « Clôturez l'exercice » de la frise.
	 */
	private function closeSubmit(FinancialYear $eFinancialYear, bool $isBlocked, bool $hasImport, \util\FormUi $form): string {

		$submit = $form->submit(
			s("Clôturer l'exercice comptable {year}", ['year' => self::getYear($eFinancialYear)]), [
				'class' => 'btn btn-lg '.($hasImport ? 'btn-danger' : 'btn-primary').($isBlocked ? ' disabled' : ''),
				'data-waiter' => s("Clôture en cours..."),
				...($isBlocked ? ['disabled' => 'disabled'] : [])
			],
		);

		return $submit;

	}

	/**
	 * Les points conformes se lisent d'affilée : les ranger par thème évite de sauter d'un
	 * équilibre à une pièce comptable puis à un compte soldé.
	 */
	private static function sortByTheme(array $checks): array {

		$order = [ClosingLib::THEME_BALANCE => 0, ClosingLib::THEME_SETTLED => 1, ClosingLib::THEME_COMPLETE => 2];

		usort($checks, fn($a, $b) => $order[$a['theme']] <=> $order[$b['theme']]);

		return $checks;

	}

	/**
	 * L'habillage commun de « ce que la clôture écrira » : un en-tête qui résume, le détail au clic.
	 *
	 * L'épaisseur suit la règle du design system, min(nombre − 1, 3), et se calcule donc sur le
	 * contenu réel : une pile à un seul élément ne prend aucun modificateur.
	 */
	public static function closeWriting(string $icon, string $title, string $info, string $body, int $count): string {

		$layers = min($count - 1, 3);

		$h = '<div class="util-deck '.($layers > 0 ? 'util-deck-'.$layers : '').' mb-2">';

			$h .= \main\DesignUi::getDeckHeadVisual('<div class="util-icon util-icon-sm util-icon-round util-icon-accounting">'.\Asset::icon($icon).'</div>', $title, $info, toggle: \main\DesignUi::getDeckToggle());

			$h .= '<div class="util-deck-fold">';
				$h .= '<div class="util-deck-content">'.$body.'</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les quatre panneaux de l'écran de clôture, un par étape de la frise. Un seul est visible à la
	 * fois : c'est ce qui ramène l'écran d'un listing de trois hauteurs de fenêtre à une seule.
	 *
	 * Les deux premiers sont les phases du registre, les deux derniers ce que la clôture écrira et
	 * la clôture elle-même. La bascule est côté client : tous les points sont déjà calculés pour
	 * remplir les barres de la frise, un rechargement par onglet n'économiserait aucune requête.
	 */
	const TAB_WRITINGS = 'writings';
	const TAB_CLOSE = 'close';

	private static function getPhaseTab(string $phase): string {
		return $phase;
	}

	/**
	 * L'habillage d'un panneau. Il porte son nom pour que la frise le retrouve, et se cache si ce
	 * n'est pas celui qu'on regarde.
	 */
	private static function tab(string $name, string $selected, string $content): string {

		if(trim($content) === '') {
			return '';
		}

		return '<div class="financial-year-tab'.($name === $selected ? '' : ' hide').'" data-tab="'.$name.'">'.$content.'</div>';

	}

	private static function getPhaseLabel(string $phase): string {

		return match($phase) {
			ClosingLib::PHASE_ENTRY => s("Fiabiliser la saisie"),
			ClosingLib::PHASE_INVENTORY => s("Écritures d'inventaire"),
			ClosingLib::PHASE_RECONCILIATION => s("Comparer à vos documents"),
		};

	}

	// Le montant de la marge d'un point, identifié par sa clé : les FNP et FAE le remplacent à chaque
	// geste sans recharger l'écran.
	public function getCheckAmount(array $check): string {

		if(($check['amount'] ?? NULL) === NULL) {
			return '';
		}

		$h = '<div class="financial-year-check-amount" id="financial-year-check-amount-'.$check['key'].'">';
			// Des capitaux propres négatifs se lisent négatifs : c'est leur montant, pas un solde dont un
			// libellé dirait le sens.
			$h .= \util\TextUi::money(($check['key'] === 'equityHalfCapital') ? $check['amount'] : abs($check['amount']));
			$h .= '<small>'.$this->getCheckAmountLabel($check).'</small>';
		$h .= '</div>';

		return $h;

	}

	// Les FNP et FAE, les CCA et PCA ne sont pas un solde : leur montant est ce qui reste à constater
	// ou à reporter, ou ce qui l'est.
	protected function getCheckAmountLabel(array $check): string {

		if($check['key'] === 'accrual') {
			return $check['isWritten'] ? s("constatés") : s("à constater");
		}

		if($check['key'] === 'deferral') {
			return $check['isWritten'] ? s("reportés") : s("à reporter");
		}

		if($check['key'] === 'proofMissing') {
			return s("sans justificatif");
		}

		if($check['key'] === 'excessMissing') {
			return s("à constater");
		}

		if($check['key'] === 'equityHalfCapital') {
			return s("capitaux propres");
		}

		if($check['key'] === \financialYear\ReconciliationLib::CHECK_SALE_BREAKDOWN) {
			return ($check['status'] === \financialYear\ClosingLib::STATUS_OK) ? s("ventilés") : s("à ventiler");
		}

		return $this->getBalanceLabel($check['amount']);

	}

	/**
	 * Une part de solde s'affiche en valeur absolue comme le solde, et ne dit son sens que lorsqu'il
	 * s'oppose à celui du solde : sans lui, les deux parts ne se liraient pas comme une somme.
	 */
	protected function getVatSplitAmount(float $amount, float $total): string {

		$h = \util\TextUi::money(abs($amount));

		if((round($amount, 2) <=> 0) !== (round($total, 2) <=> 0)) {
			$h .= ' <small class="color-muted">'.$this->getBalanceLabel($amount).'</small>';
		}

		return $h;

	}

	// L'arrondi précède la comparaison : une somme de différences de flottants laisse un résidu qui
	// ferait passer un solde nul pour débiteur, alors que le montant affiché, lui, dit 0,00 €.
	protected function getBalanceLabel(float $value): string {

		return match(round($value, 2) <=> 0) {
			-1 => s("créditeur"),
			0 => s("nul"),
			1 => s("débiteur"),
		};

	}
	/**
	 * Les comptes courants avec leur histoire de l'année, et sur chaque ligne le solde que l'associé
	 * reconnaît sur son relevé : la saisie entre dans la table existante plutôt que dans une seconde,
	 * qui répéterait chaque compte.
	 *
	 * Un compte revenu à zéro mais débiteur en cours d'année reste dans la table sans rien à confronter :
	 * la balance ne le porte plus.
	 */
	protected function closeCheckAssociateAccount(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$acceptCheck = $eFinancialYear->acceptCheck();

		$warningDebitor = FALSE;
		$associateMonths = $check['associateAccounts']->first()['associateBars']['months'];

		$h = $acceptCheck ? $this->getReconciliationOpen($eStructure, $eFinancialYear, $check) : '';

		$h .= '<div class="util-overflow">';

		// Même montage que le livre journal, qui sert le point voisin des immobilisations : thead
		// collant, tbody explicite, util-overflow-md. Sans le thead, l'en-tête comptait pour une ligne
		// dans l'alternance de `tr-even` et le tableau ne se lisait pas comme son voisin.
		$h .= '<div class="stick-sm util-overflow-md mt-1">';

			$h .= '<table class="tr-even tr-hover">';

				$h .= '<thead class="thead-sticky">';
					$h .= '<tr>';
						$h .= '<th>'.s("Tiers").'</th>';
						$h .= '<th>'.s("Numéro de compte").'</th>';
						// Le numéro identifie déjà la ligne : c'est le libellé qui cède la place à la saisie sous xl.
						$h .= '<th class="hide-xl-down">'.s("Libellé").'</th>';
						$h .= '<th class="text-end">'.s("Solde").'</th>';
						$h .= '<th>';
							$h .= '<div class="financial-year-periodic-bars">';
								$h .= '<div>'.s("Solde le plus bas du mois").'</div>';
								$h .= '<div class="util-bars-axis" style="--bars: '.count($associateMonths).'">';
									foreach(array_keys($associateMonths) as $month) {
										$h .= '<span>'.mb_strtoupper(mb_substr(\util\DateUi::getMonthName((int)substr($month, 5, 2)), 0, 1)).'</span>';
									}
								$h .= '</div>';
							$h .= '</div>';
						$h .= '</th>';
						$h .= '<th>'.s("Statut").'</th>';
						$h .= '<th class="text-end">'.s("Solde reconnu par l'associé au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]).'</th>';
						$h .= '<th></th>';
						$h .= '<th>'.s("Pièce justificative").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

				foreach($check['associateAccounts'] as $eOperationAccount) {

					$accountLabel = $eOperationAccount['accountLabel'];
					$balance = $check['balances'][$accountLabel] ?? NULL;

					$h .= '<tr'.($balance === NULL ? '' : ' data-wrapper="amount['.$accountLabel.']"').'>';

						// Le tiers et l'intitulé sont ceux du compte du plan, où chaque associé reçoit son compte et
						// son tiers. Deux associés laissés sur le même compte du plan partagent donc ces deux
						// colonnes, et seul le numéro à huit chiffres de la colonne suivante les distingue.
						$h .= '<td>';
							if($eOperationAccount['account']['thirdParty']->notEmpty()) {
								$h .= '<a href="'.\structure\StructureUi::urlConnected('/thirdParty/:view').'&id='.$eOperationAccount['account']['thirdParty']['id'].'">'.encode($eOperationAccount['account']['thirdParty']['name']).'</a>';
							} else {
								$h .= \util\TextUi::none();
							}
						$h .= '</td>';

						$h .= '<td>';
							$h .= '<a href="'.\structure\StructureUi::urlConnected('/account/').'&classPrefix='.encode($eOperationAccount['account']['class']).'">'.encode($accountLabel).'</a>';
						$h .= '</td>';

						$h .= '<td class="hide-xl-down">';
							$h .= encode($eOperationAccount['account']['description']);
						$h .= '</td>';

						$h .= '<td class="text-end t-highlight">';
							$h .= \util\TextUi::money($eOperationAccount['amount'] * -1);
						$h .= '</td>';

						$h .= '<td>';
							$h .= '<div class="financial-year-periodic-bars">';
								$h .= '<div class="util-bars-max">'.\util\TextUi::money($eOperationAccount['associateBars']['max']).'</div>';
								$h .= '<div class="util-bars-signed" style="--bars: '.count($eOperationAccount['associateBars']['bars']).'; color: var(--accounting)">';
									foreach($eOperationAccount['associateBars']['bars'] as $bar) {
										$h .= '<span style="--up: '.$bar['up'].'; --down: '.$bar['down'].'"></span>';
									}
								$h .= '</div>';
							$h .= '</div>';
						$h .= '</td>';

						$h .= '<td>';

							// Le statut juge l'exercice entier : un compte revenu au crédit à la fin a pu être
							// débiteur un jour, et l'associé devait alors de l'argent à la structure
							if($eOperationAccount['amount'] > 0) {
								$h .= '<span class="color-danger">'.\Asset::icon('x-lg').' '.s("Solde débiteur").' <sup>'.\Asset::icon('asterisk').'</sup></span>';
								$warningDebitor = TRUE;
							} else if($eOperationAccount['debitMax'] > 0) {
								$h .= '<span class="color-danger">'.\Asset::icon('x-lg').' '.s("Débiteur en cours d'année").' <sup>'.\Asset::icon('asterisk').'</sup></span>';
								$warningDebitor = TRUE;
							} else {
								$h .= '<span class="color-success">'.\Asset::icon('check-lg').' '.s("Solde créditeur").'</span>';
							}

						$h .= '</td>';

						$h .= ($balance === NULL)
							? '<td></td><td></td><td></td>'
							: $this->getReconciliationCells($eStructure, $eFinancialYear, $check, $accountLabel, $accountLabel, $balance, s("Déposer le relevé"), $acceptCheck, $balance['comparable'] ? NULL : s("Pas de comparaison sur un solde débiteur"));

						$h .= '<td class="text-center td-min-content">';
							$h .= '<a class="btn btn-xs btn-outline-primary" href="'.\structure\StructureUi::urlJournal($eStructure).'/grand-livre?accountLabel='.$accountLabel.'">';
								$h .= s("Voir");
							$h .= '</a>';
						$h .= '</td>';

					$h .= '</tr>';
				}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		$h .= '</div>';

		if($acceptCheck) {
			$h .= $this->getReconciliationSubmit();
			$h .= $this->getReconciliationClose();
		}

		if($warningDebitor) {
			$h .= '<div class="color-danger">';
				$h .= '<sup>'.\Asset::icon('asterisk').'</sup>'.' '.s("Un solde débiteur veut dire que l'associé doit de l'argent à la structure. Vérifiez qu'une écriture n'a pas été passée sur le mauvais compte.");
			$h .= '</div>';
		}

		$h .= $this->getBalanceVerdicts($eStructure, $eFinancialYear, $check, [
			'missing' => fn(string $account, string $value) => s("Le solde du compte {account} est inférieur de {value} au relevé de l'associé", ['account' => $account, 'value' => $value]),
			'excess' => fn(string $account, string $value) => s("Le solde du compte {account} dépasse de {value} le relevé de l'associé", ['account' => $account, 'value' => $value]),
			'missingDetail' => s("Un apport, une rémunération ou des intérêts portés au compte courant n'ont peut-être pas été enregistrés. Reprenez les mouvements de l'exercice avec l'associé."),
			'excessDetail' => s("Un retrait de l'associé, ou une dépense payée pour lui, n'a peut-être pas été enregistré sur son compte courant. Reprenez les mouvements de l'exercice avec l'associé."),
		]);

		return $h;
	}

	public function close(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAssetGrant, \Collection $cAsset, array $accountsToSettle, array $checks, array $summary, bool $isSimulation, ?string $tabRequested = NULL, ?string $checkRequested = NULL, array $closeLock = []): string {

		// Le point vers lequel renvoie le livre journal ouvre son étape, et non celle qui reste à faire :
		// c'est lui qu'on est venu corriger.
		foreach($checks as $check) {
			if($check['key'] === $checkRequested) {
				$tabRequested = self::getPhaseTab($check['phase']);
			}
		}

		$form = new \util\FormUi();
		$isBlocked = ($summary['blocking'] > 0);

		$h = '<div class="util-block stick-xs mt-1 mb-1">';

			$h .= '<dl class="util-presentation util-presentation-2">';

				$h .= '<dt>'.s("Exercice").'</dt>';
				$h .= '<dd>'.self::getYear($eFinancialYear).'</dd>';

				$h .= '<dt>'.\structure\ConfigurationUi::p('hasVat')->label.'</dt>';
				$h .= '<dd>'.($eFinancialYear['hasVat'] ? s("Oui") : s("Non")).'</dd>';

				$h .= '<dt>'.s("Période").'</dt>';
				$h .= '<dd>'.s("du {startDate} au {endDate}", [
					'startDate' => \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE),
					'endDate' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
				]).'</dd>';

				// Le régime et la fréquence se lisent sur l'exercice, pas sur la structure : cet écran
				// fige un exercice, et c'est sous son régime à lui que ses déclarations ont été
				// déposées. Le régime figure à côté de la fréquence parce que c'est lui qui décide du
				// formulaire, ce que la fréquence seule ne disait pas.
				if($eFinancialYear['hasVat']) {

					$h .= '<dt>'.self::p('vatSystem')->label.'</dt>';
					$h .= '<dd>'.(
						$eFinancialYear['vatSystem'] !== NULL
							? self::p('vatSystem')->values[$eFinancialYear['vatSystem']]
							: '<span class="util-empty">'.s("Non renseigné").'</span>'
					).'</dd>';

					$h .= '<dt>'.self::p('vatFrequency')->label.'</dt>';
					$h .= '<dd>'.(
						$eFinancialYear['vatFrequency'] !== NULL
							? self::p('vatFrequency')->values[$eFinancialYear['vatFrequency']]
							: '<span class="util-empty">'.s("Non renseignée").'</span>'
					).'</dd>';

				}

				$h .= '<dt>'.self::p('taxSystem')->label.'</dt>';
				$h .= '<dd>'.self::p('taxSystem')->values[$eFinancialYear['taxSystem']].'</dd>';

			$h .= '</dl>';
		$h .= '</div>';

		if($isSimulation) {

			$h .= '<div class="util-block-info">';
				$h .= '<h4>'.s("Ceci est une simulation").'</h4>';
				$h .= '<p>'.s("L'exercice n'est pas terminé. Les montants ci-dessous sont projetés au {endDate} à partir des écritures déjà enregistrées, et aucune écriture ne sera créée.", [
					'endDate' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
				]).'</p>';
			$h .= '</div>';

		}

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/:doClose'), ['id' => 'account-financialYear-close', 'autocomplete' => 'off']);

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('id', $eFinancialYear['id']);

			// `$closeLock` est vide quand l'offre ouvre la clôture, sinon il a la forme de StructureLib::getFeatureOffer() pour une fonctionnalité refusée.
			$h .= $this->closeCampaign($eFinancialYear, $summary, $isSimulation, $isBlocked, $tabRequested, ($closeLock !== [] and $closeLock['trial']));

			$h .= $this->closeChecks($eStructure, $eFinancialYear, $checks, $summary, tabRequested: $tabRequested, checkRequested: $checkRequested);

			$selected = self::getSelectedTab($summary, $tabRequested);

			$writings = '<h2 class="mt-2">'.s("Ce que la clôture écrira pour vous").'</h2>';

			// En société la clôture n'écrit rien sur ce compte : le point est dans la liste des
			// contrôles, pas ici.
			if($accountsToSettle['membersAccount'] !== 0.0 and $eFinancialYear->isIndividual()) {

				$body = s("Le compte {membersAccount} n'étant pas soldé, les écritures de solde avec le compte de capital {capitalAccount} seront créées à la clôture :", ['membersAccount' => '<b>'.\account\AccountSetting::OWNER_S_ACCOUNT_CLASS.'</b>', 'capitalAccount' => '<b>'.\account\AccountSetting::CAPITAL_CLASS.'</b>']);

				$body .= $this->displayOperationMembersAccount($eFinancialYear, $accountsToSettle['membersAccount'], $accountsToSettle['cOperationMembersAccount']);

				$writings .= self::closeWriting(
					'person',
					s("Solde du compte de l'exploitant"),
					\util\TextUi::money(abs($accountsToSettle['membersAccount'])),
					$body,
					1
				);

			}

			$writings .= $this->showGainLossOnDisposalAsset($eStructure, $eFinancialYear);

			if($cAsset->notEmpty()) {
				$writings .= new \asset\RegisterUi()->listForClosing($eStructure, $eFinancialYear, $cAsset);
			}

			if($cAssetGrant->notEmpty()) {
				$writings .= new \asset\RegisterUi()->listGrantsForClosing($eStructure, $eFinancialYear, $cAssetGrant);
			}

			$h .= self::tab(self::TAB_WRITINGS, $selected, $writings);

			if($isSimulation) {

				$close = '<h2 class="mt-2">'.s("Clôturer l'exercice comptable {year}", ['year' => self::getYear($eFinancialYear)]).'</h2>';

				$close .= \main\DesignUi::getCallout('info', s("Vous pourrez réaliser la clôture à partir du {date}, une fois l'exercice terminé.", [
					'date' => \util\DateUi::numeric(date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day')), \util\DateUi::DATE),
				]));

			} else if($eFinancialYear->acceptClosingStructure() === FALSE) {

				$close = \main\DesignUi::getCallout('info', s("Une structure de test ne clôture pas son exercice comptable."), 'mt-2');

			} else if($closeLock !== []) {

				$close = '<div class="mt-2">'.$this->closeLocked($eStructure, $closeLock).'</div>';

			} else {

				$year = self::getYear($eFinancialYear);

				$consequences = [
					['icon' => '123', 'text' => s("<b>Les écritures de l'exercice {year}</b> recevront leurs numéros définitifs.", ['year' => $year])],
					['icon' => 'file-earmark-text', 'text' => s("<b>Les documents de l'exercice {year}</b> seront générés.", ['year' => $year])],
					['icon' => 'archive', 'text' => s("<b>Le fichier FEC de l'exercice {year}</b> sera archivé.", ['year' => $year])]
				];

				$hasImport = (
					$eFinancialYear['cImport']->notEmpty() and
					$eFinancialYear['cImport']->find(fn($e) => in_array($e['status'], [Import::WAITING, Import::IN_PROGRESS, Import::FEEDBACK_TO_TREAT, Import::FEEDBACK_REQUESTED]))->notEmpty()
				);

				if($hasImport) {
					$consequences[] = ['icon' => 'x-circle', 'text' => s("<b><link>L'import de fichier FEC en cours</link></b> sera annulé.", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/financialYear/fec:import').'&financialYear='.$eFinancialYear['id'].'">'])];
				}

				$close = '<div class="mt-2">';
					$close .= \main\DesignUi::getWeigh(
						$hasImport ? 'danger' : 'info',
						'lock',
						s("Clôturer l'exercice comptable {year}", ['year' => $year]),
						NULL,
						$consequences,
						[],
						FALSE
					);

					$close .= $this->closeSubmit($eFinancialYear, $isBlocked, $hasImport, $form);
				$close .= '</div>';

			}

			$h .= self::tab(self::TAB_CLOSE, $selected, $close);

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le prix d'un bien sorti dans l'exercice. Une mise au rebut n'accepte aucun prix (Asset::acceptDisposalAmount()) :
	 * sa case reste vide. Un prix qui peut encore venir, l'indemnité d'un sinistre pas encore accordée, ou une fiche sortie
	 * avant le champ du motif, prend le tiret.
	 */
	private static function getDisposalAmount(\asset\Asset $eAsset): string {

		$eAsset->expects(['amountSold']);

		if($eAsset['amountSold'] !== NULL) {
			return \util\TextUi::money($eAsset['amountSold']);
		}

		if($eAsset->acceptDisposalAmount() === FALSE) {
			return '';
		}

		return \util\TextUi::none();

	}

	protected function showGainLossOnDisposalAsset(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		$cAssetDisposed = $eFinancialYear['cAssetDisposed'];

		if($cAssetDisposed->empty()) {
			return '';
		}

		$h = '<div class="util-overflow">';

		$h .= '<table class="tr-hover tr-even util-table-stack">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Immobilisation").'</th>';
					$h .= '<th>'.s("Date de sortie").'</th>';
					$h .= '<th class="text-end">'.s("Prix HT").'</th>';
					$h .= '<th class="text-end">'.s("VNC").'</th>';
					$h .= '<th class="text-end">'.s("Résultat").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				foreach($cAssetDisposed as $eAssetDisposed) {

					$h .= '<tr>';
						$h .= '<td class="util-list-subject"><a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAssetDisposed['id'], $eStructure).'">'.encode($eAssetDisposed['description']).'</a></td>';
						$h .= '<td data-label="'.s("Date de sortie").'">'.\util\DateUi::numeric($eAssetDisposed['endedDate']).'</td>';
						$h .= '<td class="text-end t-highlight" data-label="'.s("Prix HT").'">'.self::getDisposalAmount($eAssetDisposed).'</td>';
						$h .= '<td class="text-end t-highlight" data-label="'.s("VNC").'">'.\util\TextUi::money($eAssetDisposed['disposalNetValue']).'</td>';
						$h .= '<td class="text-end t-highlight" data-label="'.s("Résultat").'">'.\util\TextUi::money($eAssetDisposed['disposalResult']).'</td>';
					$h .= '</tr>';

				}
			$h .= '</tbody>';
		$h .= '</table>';

		$h .= '</div>';

		return self::closeWriting(
			'graph-up-arrow',
			p("{value} sortie d'immobilisation", "{value} sorties d'immobilisation", $cAssetDisposed->count()),
			s("{value} de résultat", \util\TextUi::money($eFinancialYear['disposalResult'])),
			$h,
			$cAssetDisposed->count()
		);
	}

	/**
	 * La pièce justificative des écritures d'inventaire.
	 *
	 * Obligatoire et non décoratif : une écriture sans document ni numéro compte dans
	 * OperationLib::countMissingDocuments(), que la synthèse de clôture signale. Des écritures produites
	 * par le logiciel qui s'y ajouteraient seraient du bruit.
	 */
	public static function getInventoryDocument(\financialYear\FinancialYear $eFinancialYear): string {
		return s("Inventaire {value}", self::getYear($eFinancialYear));
	}

	/**
	 * Le libellé nomme le compte plutôt que de répéter « stock » : dans le grand livre du compte,
	 * on sait déjà de quel stock il s'agit, mais dans le livre journal les deux écritures se
	 * suivent et c'est leur sens qui doit se lire d'un coup d'œil.
	 */
	public static function getInventoryCancelDescription(array $line): string {
		return s("Annulation stock {value}", $line['description'] ?? $line['accountLabel']);
	}

	public static function getInventoryRecordDescription(array $line): string {
		return s("Stock inventorié {value}", $line['description'] ?? $line['accountLabel']);
	}

	/**
	 * Le libellé d'un exercice posé dans une phrase d'écran. Les espaces insécables autour du tiret
	 * n'empêchent pas le navigateur de couper après lui : seul le trait d'union insécable (U+2011) garde
	 * « 2025 - 2026 » sur une ligne. getLabel() reste tel quel pour les titres, les exports et la recherche.
	 */
	public static function getUnbreakableLabel(\financialYear\FinancialYear $eFinancialYear): string {

		return str_replace("\u{00A0}-\u{00A0}", "\u{00A0}\u{2011}\u{00A0}", $eFinancialYear->getLabel());

	}

	/**
	 * L'exercice précédent nommé dans une phrase : par son année quand il est tenu dans le logiciel, sans
	 * année pour un premier exercice, dont le précédent a été tenu ailleurs.
	 */
	public static function getPreviousName(FinancialYear $eFinancialYearPrevious): string {

		if($eFinancialYearPrevious->empty()) {
			return s("l'exercice précédent");
		}

		return s("l'exercice {year}", ['year' => self::getYear($eFinancialYearPrevious)]);

	}

	public static function getYear(\financialYear\FinancialYear $eFinancialYear): string {

		if($eFinancialYear->empty()) {
			return '';
		}

		if($eFinancialYear->overlapsYears() === FALSE) {
			return substr($eFinancialYear['startDate'], 0, 4);
		}

		return substr($eFinancialYear['startDate'], 0, 4).' - '.substr($eFinancialYear['endDate'], 0, 4);

	}

	/** Le statut de l'exercice, en badge à côté du titre de la page. */
	public function getStatusBadge(FinancialYear $eFinancialYear): string {

		[$icon, $label, $color] = $this->getStatus($eFinancialYear);

		return '<span class="badge badge-'.$color.'">'.\Asset::icon($icon).' '.$label.'</span>';

	}

	// Statut de l'exercice : [icône, libellé, couleur du badge]
	private function getStatus(FinancialYear $eFinancialYear): array {

		if($eFinancialYear['status'] !== FinancialYearElement::OPEN) {
			return ['lock-fill', $eFinancialYear->isCashReceipts() ? s("Clôturée") : s("Clôturé"), 'neutral'];
		}

		if($eFinancialYear['closeDate'] !== NULL) {
			return ['unlock-fill', s("Rouvert"), 'danger'];
		}

		if($eFinancialYear['openDate'] === NULL and $eFinancialYear->isCashReceipts() === FALSE) {
			return ['clock-history', s("En attente d'ouverture"), 'warning'];
		}

		return ['play-fill', s("En cours"), 'success'];

	}

	// En deçà, les graphiques n'ont pas assez de matière pour valoir un geste en évidence
	const ANALYZE_OPERATIONS = 100;

	/**
	 * Les gestes de l'exercice, en disques à droite de sa fiche : l'ouverture et la clôture d'abord, qui restent à
	 * qui tient les comptes, puis les analyses, qui s'ouvrent au droit de consultation. Le FEC et son attestation
	 * sont parmi les documents (`DocumentUi::getFec()`).
	 *
	 * @param bool $isStart L'exercice n'a encore aucune écriture : ses départs, bilan d'ouverture
	 *                      compris, sont dans l'affiche de démarrage et non à côté de la fiche.
	 * @param bool $closingTrial L'essai en cours ferme la clôture (Subscription::TRIAL_CLOSED) : le geste qui y mène
	 *                      porte le cachet de l'offre qui l'ouvre, et mène toujours aux étapes qui la préparent.
	 */
	private function getDiscs(\structure\Structure $eStructure, FinancialYear $eFinancialYear, bool $subscriptionClosed, bool $isStart, bool $closingTrial): string {

		$h = '';

		if($subscriptionClosed) {
			return $this->getDiscsMore($eStructure, $eFinancialYear, $subscriptionClosed);
		}

		if($eStructure->canManageAccounting()) {
			$h .= $this->getDiscsManage($eFinancialYear, $isStart, $closingTrial);
		}

		if(
			$eFinancialYear['nOperation'] > self::ANALYZE_OPERATIONS and
			($eStructure->canManageAccounting() or $eStructure->canAnalyzeAccounting())
		) {
			$h .= \main\DesignUi::getDiscLink(s("Analyses financières"), 'bar-chart', ['href' => \structure\StructureUi::urlAnalyzeAccounting($eStructure)]);
		}

		if($h !== '') {
			$h = '<div class="util-record-actions util-discs">'.$h.'</div>';
		}

		return $h.$this->getDiscsMore($eStructure, $eFinancialYear, $subscriptionClosed);

	}

	private function getDiscsManage(FinancialYear $eFinancialYear, bool $isStart, bool $closingTrial): string {

		$closeStamp = $closingTrial ? implode('', \structure\StructureUi::getObserverEntries('getFeatureStampEntries', \structure\Structure::FEATURE_CLOSING, TRUE)) : '';
		$urlClose = \structure\StructureUi::urlConnected('/financialYear/:close').'&id='.$eFinancialYear['id'];

		if($eFinancialYear['status'] !== FinancialYearElement::OPEN) {
			return '';
		}

		if($eFinancialYear['closeDate'] !== NULL) {

			if($eFinancialYear->acceptReClose()) {
				return \main\DesignUi::getDiscLink(s("Refermer"), 'lock', [
					'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/:doReclose'),
					'post-id' => $eFinancialYear['id'],
				]);
			}

		} else if($eFinancialYear->isCashReceipts()) {

			// Le geste n'est offert que si la clôture est possible : sinon, le bloc de clôture sous la
			// fiche dit ce qui manque, et la page n'a rien à montrer de plus.
			if($eFinancialYear->acceptClose() and $eFinancialYear['closeChecks'] === []) {
				return \main\DesignUi::getDiscLink(s("Clôturer l'année {year}", ['year' => self::getYear($eFinancialYear)]).$closeStamp, 'lock', ['href' => $urlClose]);
			}

		} else if($eFinancialYear['openDate'] === NULL) {

			if($isStart === FALSE and $eFinancialYear->acceptOpen()) {
				return \main\DesignUi::getDiscLink(s("Réaliser le bilan d'ouverture"), 'door-open', ['href' => \structure\StructureUi::urlConnected('/financialYear/:open').'&id='.$eFinancialYear['id']]);
			}

		} else if($eFinancialYear->acceptCloseView()) {

			// L'écran de clôture et non le geste final : un exercice terminé que la clôture refuse
			// encore, déséquilibré par exemple, y trouve le point bloquant et le lien pour le corriger.
			// Le geste reste gardé par `acceptClose()` sur `doClose`. `acceptCloseView()` accepte aussi
			// l'exercice qui n'a pas de prédécesseur : la simulation reste offerte à un tout premier
			// exercice en cours, qui n'a rien à reporter.
			if($eFinancialYear->isClosingSimulation()) {
				return \main\DesignUi::getDiscLink(s("Simuler le bilan de clôture"), 'clipboard-data', ['href' => $urlClose]);
			} else {
				return \main\DesignUi::getDiscLink(s("Réaliser le bilan de clôture").$closeStamp, 'clipboard-check', ['href' => $urlClose]);
			}

		}

		return '';

	}

	/**
	 * Les gestes rares de l'exercice, dans un second groupe de disques sous les gestes courants : sa modification,
	 * son import, ses seuils et ses archives, puis la réouverture et la suppression, qui ne se défont pas et
	 * passent en dernier.
	 */
	private function getDiscsMore(\structure\Structure $eStructure, FinancialYear $eFinancialYear, bool $subscriptionClosed): string {

		if($eStructure->canAnalyzeAccounting() === FALSE) {
			return '';
		}

		$canManage = ($eStructure->canManageAccounting() and $subscriptionClosed === FALSE);

		$h = '';

		if($canManage) {
			$h .= \main\DesignUi::getDiscLink($eFinancialYear->isCashReceipts() ? s("Modifier l'année") : s("Modifier l'exercice"), 'pencil', ['href' => \structure\StructureUi::urlConnected('/financialYear/:update').'&id='.$eFinancialYear['id']]);
		}

		if($canManage and $eFinancialYear->acceptImportFec() and $eFinancialYear['nOperation'] > 0) {
			$h .= \main\DesignUi::getDiscLink($eFinancialYear['cImport']->notEmpty() ? s("Import FEC") : s("Importer un fichier FEC"), 'journal-arrow-up', ['href' => \structure\StructureUi::urlConnected('/financialYear/fec:import')]);
		}

		$h .= \main\DesignUi::getDiscLink(s("Archives"), 'archive', ['href' => \structure\StructureUi::urlConnected('/financialYear/archives')]);

		// Un exercice dont le suivant a été clôturé ne propose pas de se rouvrir (décidé le 2026-11-11). Celui
		// que bloque un autre exercice ouvert dit pourquoi dans sa fiche (`getRecord()`).
		if($canManage and $this->isReOpenable($eFinancialYear) and $eFinancialYear['reOpenLock'] === NULL) {
			$h .= \main\DesignUi::getDiscLink(s("Rouvrir"), 'unlock', [
				'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/:doReopen'),
				'post-id' => $eFinancialYear['id'],
				'data-confirm' => $eFinancialYear->isCashReceipts() ?
					s("Voulez-vous réellement rouvrir cette année ? N'effectuez cette action que si vous maîtrisez ce que vous faites et pour une durée très limitée. Notez qu'aucune écriture ne sera enregistrée automatiquement à la refermeture.") :
					s("Voulez-vous réellement rouvrir cet exercice ? N'effectuez cette action que si vous maîtrisez ce que vous faites et pour une durée très limitée. Notez qu'aucune écriture ne sera enregistrée automatiquement à la refermeture."),
			]);
		}

		if($canManage and $eFinancialYear->acceptDelete()) {
			$h .= \main\DesignUi::getDiscLink($eFinancialYear->isCashReceipts() ? s("Supprimer l'année") : s("Supprimer l'exercice"), 'trash', [
				'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/:doDelete'),
				'post-id' => $eFinancialYear['id'],
				'data-confirm' => s("Cette opération est définitive, toutes les informations liées seront supprimées. Confirmez-vous cette suppression ?"),
			]);
		}

		return '<div class="util-record-actions util-discs">'.$h.'</div>';

	}

	/**
	 * `FinancialYear::acceptReOpen()` sans ses lectures en base : la page a déjà posé `isNextClosed`, et le verrou
	 * se lit à part parce qu'il ne retire pas le geste, il le remplace par sa raison dans la fiche.
	 */
	private function isReOpenable(FinancialYear $eFinancialYear): bool {
		return ($eFinancialYear->isClosed() and $eFinancialYear['isNextClosed'] === FALSE);
	}

	private function getReOpenLock(FinancialYear $eFinancialYear, FinancialYear $eFinancialYearNext): string {

		$values = ['year' => self::getYear($eFinancialYearNext)];

		return match($eFinancialYear['reOpenLock']) {
			FinancialYear::REOPEN_LOCK_NEXT_OPENED => $eFinancialYear->isCashReceipts()
				? s("L'exercice {year} est déjà ouvert, avec un bilan d'ouverture établi d'après cette année.", $values)
				: s("L'exercice {year} est déjà ouvert, avec un bilan d'ouverture établi d'après cet exercice.", $values),
			FinancialYear::REOPEN_LOCK_OPEN_COUNT => s("Vous avez déjà {value} exercices ouverts actuellement.", FinancialYearSetting::MAX_FINANCIAL_YEAR_OPEN),
		};

	}

	/**
	 * Ce qu'attend la clôture d'un exercice au livre, à la place du bouton qu'elle n'offre pas encore :
	 * le lendemain de son dernier jour, puis les points qui la refusent, que le bloc de clôture détaille.
	 */
	private function getCloseCashReceiptsWaiting(\structure\Structure $eStructure, FinancialYear $eFinancialYear): ?string {

		if($eFinancialYear->acceptCloseCashReceipts() === FALSE or $eFinancialYear['closeDate'] !== NULL) {
			return NULL;
		}

		if($eFinancialYear->isClosingSimulation()) {
			return s("À partir du {date}", ['date' => \util\DateUi::numeric(date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 day')))]);
		}

		if($eFinancialYear['closeChecks'] !== []) {
			return p("{value} point à régler", "{value} points à régler", count($eFinancialYear['closeChecks'])).
				'<br /><a class="financial-year-meta-link" href="'.\structure\StructureUi::urlOverview($eStructure, eFinancialYear: $eFinancialYear).'#'.self::CLOSE_BLOCK_ANCHOR.'">'.s("voir ci-dessous").'</a>';
		}

		return NULL;

	}

	/**
	 * Le bloc de clôture d'un exercice au livre, sous sa carte : ce qui refuse la clôture, une carte par
	 * point avec le geste qui le règle. Les avertissements restent sur la page de clôture.
	 */
	public function getCloseCashReceiptsBlock(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {

		if($eFinancialYear['closeChecks'] === [] and $eFinancialYear['selfConsumptionCheck'] === NULL) {
			return '';
		}

		$h = '<h3 id="'.self::CLOSE_BLOCK_ANCHOR.'" class="mt-2">'.s("La clôture de l'année {year}", ['year' => self::getYear($eFinancialYear)]).'</h3>';

		foreach($eFinancialYear['closeChecks'] as $check) {
			$h .= $this->closeCheck($eStructure, $eFinancialYear, $check);
		}

		if($eFinancialYear['selfConsumptionCheck'] !== NULL) {
			$h .= new ClosingSelfConsumptionUi()->getSummaryCard($eStructure, $eFinancialYear, $eFinancialYear['selfConsumptionCheck']);
		}

		return $h;

	}

	public function getMeta(string $label, string $value): string {

		return '<div class="financial-year-meta">'.
			'<div class="financial-year-meta-label">'.$label.'</div>'.
			'<div class="financial-year-meta-value">'.$value.'</div>'.
		'</div>';

	}

	/**
	 * Le rappel d'affectation, sur la synthèse de l'exercice.
	 *
	 * C'est la porte d'entrée réelle de l'écran d'affectation. Le point de clôture ne paraît qu'une
	 * fois le délai dépassé, et le parcours de clôture ne s'ouvre pas au mois de juin : sans ce
	 * rappel, la fonctionnalité serait atteignable mais introuvable.
	 *
	 * Teinte « à faire » tant que l'assemblée peut encore se tenir dans les temps, rouge une fois le
	 * délai dépassé, puisque le retard bloque alors la clôture. Rien en
	 * entreprise individuelle, où l'ouverture a déjà porté le résultat au compte de l'exploitant et
	 * où il n'y a pas d'assemblée.
	 */
	public function getResultAllocationReminder(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {

		if(($eFinancialYear['unallocatedResult'] ?? []) === [] or $eFinancialYear['hasAllocationResult'] === FALSE) {
			return '';
		}

		$isLate = ($eFinancialYear['isResultAllocationLate'] ?? FALSE);

		$total = 0.0;

		foreach($eFinancialYear['unallocatedResult'] as $account) {
			$total += abs($account['total']);
		}

		$content = '<p>'.s("Le résultat de l'exercice précédent, {value}, n'est pas encore affecté. Votre assemblée générale doit décider s'il est mis en réserve, distribué ou reporté à nouveau.", \util\TextUi::money($total)).'</p>';

		if($isLate) {
			$content .= '<p>'.s("Le délai de six mois pour tenir cette assemblée est dépassé. Votre exercice ne pourra pas être clôturé tant que le résultat n'est pas affecté.").'</p>';
		}

		$content .= '<div class="util-buttons mt-1">';
			$content .= '<a href="'.\structure\StructureUi::urlConnected('/financialYear/allocation', $eStructure).'&id='.$eFinancialYear['id'].'" class="btn btn-primary">'.s("Affecter le résultat").'</a>';
		$content .= '</div>';

		return \main\DesignUi::getAccentCard(
			$isLate ? 'danger' : 'todo',
			NULL,
			$isLate ? s("Le résultat de l'exercice précédent n'est toujours pas affecté") : s("Le résultat de l'exercice précédent attend son affectation"),
			$content
		);

	}

	/**
	 * L'exercice qui suit un livre attend son bilan d'ouverture, que Ouvretaferme ne propose pas encore :
	 * la carte reste tant que l'exercice n'est pas ouvert, première écriture comprise.
	 */
	public function getOpeningAfterCashReceipts(FinancialYear $eFinancialYear): string {

		if($eFinancialYear['isOpeningAfterCashReceipts'] === FALSE) {
			return '';
		}

		$values = [
			'year' => self::getYear($eFinancialYear),
			'previous' => self::getYear($eFinancialYear['previous']),
		];

		return \main\DesignUi::getAccentCard('info', NULL, s("Le bilan d'ouverture de {year} arrive dans une prochaine version", $values), '<p>'.s("Le livre des recettes {previous} ne contient pas de bilan. Ouvretaferme vous proposera celui de {year}, et vous pourrez le corriger avant d'ouvrir l'exercice. Vous pouvez déjà enregistrer vos écritures.", $values).'</p>');

	}

	/**
	 * L'affiche d'un exercice sans écriture, pour qui peut écrire. Elle porte tous les départs, et
	 * l'offre d'import d'historique quand elle s'applique : deux affiches de démarrage ne se suivent pas.
	 */
	public function getStart(\structure\Structure $eStructure, FinancialYear $eFinancialYear, bool $canOpen, bool $canImportFec, bool $hasHistoryOffer, \company\AccountingHelp $eAccountingHelp): string {

		$content = '';

		if($eFinancialYear->isCashReceipts()) {
			$content .= '<p>'.s("Votre année s'affichera ici dès votre première recette ou dépense.").'</p>';
		} else {
			$content .= '<p>'.s("Le bilan et le compte de résultat seront disponibles dès que vous aurez enregistré vos premières écritures comptables.").'</p>';
		}

		$buttons = '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:create', $eStructure).'" class="btn btn-primary">'.\journal\JournalUi::getCreateLabel($eFinancialYear).'</a>';
		$buttons .= '<a href="'.\structure\StructureUi::urlBankOperations($eStructure).'" class="btn btn-outline-primary">'.s("Partir de mes opérations bancaires").'</a>';

		if($canOpen) {
			$buttons .= '<a href="'.\structure\StructureUi::urlConnected('/financialYear/:open', $eStructure).'&id='.$eFinancialYear['id'].'" class="btn btn-outline-primary">'.s("Réaliser le bilan d'ouverture").'</a>';
		}

		if($canImportFec) {
			$buttons .= '<a href="'.\structure\StructureUi::urlConnected('/financialYear/fec:import', $eStructure).'&financialYear='.$eFinancialYear['id'].'" class="btn btn-outline-primary">'.s("Importer un fichier FEC").'</a>';
		}

		if($hasHistoryOffer) {

			[, $text, $button] = $this->getHistoryOfferParts($eStructure, $eAccountingHelp);

			$content .= $text;
			$buttons .= $button;

		}

		return \main\DesignUi::getStartPoster(
			title: $eFinancialYear->isCashReceipts() ? s("Commencez votre année") : s("Démarrez votre exercice"),
			word: $eFinancialYear->isCashReceipts() ? s("année") : s("exercice"),
			content: $content,
			buttons: $buttons
		);

	}

	public function getEmpty(bool $isCashReceipts): string {

		return \main\DesignUi::getBlockEmpty($isCashReceipts ? s("Il n'y a aucune écriture sur cette année") : s("Il n'y a aucune écriture comptable sur cet exercice"));

	}

	public function getHistoryOffer(\structure\Structure $eStructure, \company\AccountingHelp $eAccountingHelp): string {

		[$title, $text, $button] = $this->getHistoryOfferParts($eStructure, $eAccountingHelp);

		return \main\DesignUi::getStartPoster(
			title: $title,
			content: $text,
			buttons: $button
		);

	}

	/**
	 * @return array [titre de l'affiche, texte, bouton]
	 */
	private function getHistoryOfferParts(\structure\Structure $eStructure, \company\AccountingHelp $eAccountingHelp): array {

		$url = \structure\StructureUi::urlBase($eStructure).'/company/accountingHelp?origin='.\company\OnboardingLib::ORIGIN_FINANCIAL_YEAR;

		if($eAccountingHelp->empty()) {

			$text = '<p>'.s("Avec vos fichiers FEC et vos tableaux d'amortissements, {siteName} peut importer votre historique de comptabilité pour vous.").'</p>';

			// Pendant un essai, l'offre que nomme la phrase d'abonnement est déjà celle que la structure essaie (Subscription::TRIAL_CLOSED).
			if($eStructure['accountingHelpTrial']) {
				$text .= '<p class="util-annotation">'.s("L'aide à la reprise de votre comptabilité n'est pas comprise dans votre essai. Souscrivez à l'offre {offer} pour accéder à cette fonctionnalité.", ['offer' => encode(first(\structure\StructureUi::getObserverEntries('getFeatureOfferLinks', $eStructure, \structure\Structure::FEATURE_ACCOUNTING_HELP))['name'])]).'</p>';
			} else if($eStructure['hasAccountingHelp'] === FALSE) {
				$text .= '<p class="util-annotation">'.s("Cette fonctionnalité est disponible avec un abonnement à une offre Gestion ou Pilotage.").'</p>';
			}

			return [
				s("Le saviez-vous ? {siteName} peut importer votre historique de comptabilité !"),
				$text,
				'<a href="'.$url.'" class="btn btn-outline-primary">'.s("Déposer mes documents").'</a>'
			];

		} else {

			return [
				s("Vous avez une demande d'import d'historique de comptabilité"),
				'<p>'.s("{siteName} va s'occuper de votre demande prochainement !").'</p>',
				'<a href="'.$url.'" class="btn btn-outline-primary">'.s("Voir ma demande").'</a>'
			];

		}

	}

	/**
	 * La fiche de l'exercice, sur le modèle de celle d'une facture : ses informations en rangées à puces, la
	 * période en tête, et ses gestes en disques à droite. Le statut est dans la tête de page.
	 */
	public function view(\structure\Structure $eStructure, FinancialYear $eFinancialYear, bool $subscriptionClosed, bool $isStart, bool $closingTrial = FALSE): string {

		\Asset::css('financialYear', 'financialYear.css');

		$h = '';

		if($eFinancialYear['cImport']->notEmpty()) {

			foreach($eFinancialYear['cImport'] as $eImport) {

				$h .= '<div class="financial-year-details-element">';

					if(in_array($eImport['status'], [Import::WAITING, Import::FEEDBACK_TO_TREAT, Import::IN_PROGRESS])) {

						$h .= '<div class="mt-1">';
							$h .= \Asset::icon('journal-arrow-up');
							$h .= ' ';
							$h .= s("Import FEC en cours");
						$h .= '</div>';
						if($subscriptionClosed === FALSE) {
							$h .= '<div class="financial-year-actions">';
								$h .= '<a href="'.\structure\StructureUi::urlConnected('/financialYear/fec:import').'&financialYear='.$eFinancialYear['id'].'" class="btn btn-outline-primary">';
									$h .= s("Voir l'import");
								$h .= '</a>';
							$h .= '</div>';
						}

					} else if($eImport['status'] === Import::FEEDBACK_REQUESTED) {

						$h .= \main\DesignUi::getCallout('todo', s("Action en attente pour l'import FEC"), 'mt-1');
						if($subscriptionClosed === FALSE) {
							$h .= '<div class="financial-year-actions">';
								$h .= '<a href="'.\structure\StructureUi::urlConnected('/financialYear/fec:import').'&financialYear='.$eFinancialYear['id'].'" class="btn btn-outline-primary">';
									$h .= s("Voir l'import");
								$h .= '</a>';
							$h .= '</div>';
						}

					}
				$h .= '</div>';

			}

		}

		$record = $this->getRecord($eStructure, $eFinancialYear, $subscriptionClosed);
		$discs = $this->getDiscs($eStructure, $eFinancialYear, $subscriptionClosed, $isStart, $closingTrial);

		if($discs === '') {
			return $h.'<div class="mb-2">'.$record.'</div>';
		}

		$h .= \main\DesignUi::getLayoutAside($record, $discs, 'md', attributes: ['class' => 'mb-2']);

		return $h;

	}

	private function getRecord(\structure\Structure $eStructure, FinancialYear $eFinancialYear, bool $subscriptionClosed): string {

		$items = \main\DesignUi::getRecordItem(s("Période"), '<span class="util-record-lead">'.s("{from} au {to}", [
			'from' => \util\DateUi::numeric($eFinancialYear['startDate']),
			'to' => \util\DateUi::numeric($eFinancialYear['endDate']),
		]).'</span>');

		// Deux de ces rangées n'apprennent rien au livre des recettes : le régime y est nécessairement
		// micro, la comptabilité nécessairement de trésorerie (`accountingType.cashReceipts` la force dès
		// que le mode est CASH_RECEIPTS).
		// Les seuils dépendent du régime fiscal, sauf celui de la TVA, que montre la déclaration de TVA
		$thresholds = $eFinancialYear['hasThresholds'] ?
			'<a href="'.\structure\StructureUi::urlOverview($eStructure, 'exercice:seuils', $eFinancialYear).'">'.s("Voir les seuils").'</a>' :
			'';

		if($eFinancialYear->isCashReceipts() === FALSE) {
			$items .= \main\DesignUi::getRecordItem(s("Régime fiscal"), self::p('taxSystem')->values[$eFinancialYear['taxSystem']], $thresholds);
		}

		$legalCategoryAction = '';

		$legalCategory = self::p('legalCategory')->values[$eFinancialYear['legalCategory']];

		if($eFinancialYear['legalCategory'] === \structure\StructureSetting::CATEGORIE_GAEC) {

			$urlUpdate = \structure\StructureUi::urlConnected('/financialYear/:update', $eStructure).'&id='.$eFinancialYear['id'];

			if($eFinancialYear['gaecFormat']) {

				$unknown = \Asset::icon('exclamation-triangle').' '.s("Forme du GAEC inconnue");

				if($eStructure->canManageAccounting() and $subscriptionClosed === FALSE) {
					$unknown = '<a class="color-warning" href="'.$urlUpdate.'">'.$unknown.'</a>';
				}

				$legalCategory = FinancialYearUi::p('gaecFormat')->values[$eFinancialYear['gaecFormat']] ?? $unknown;

			}

			if($eFinancialYear['associates'] > 0) {
				$legalCategory .= '<span class="financial-year-meta-secondary">'.p("{value} associé·e", "{value} associé·e·s", $eFinancialYear['associates']).'</span>';
			}

			if($eFinancialYear['gaecFormat'] === NULL) {
				if($eFinancialYear['associates'] === 0) {
					$invitation = s("Renseigner le type de GAEC et le nombre d'associé·e·s");
				} else {
					$invitation = s("Renseigner le type de GAEC");
				}
			} else {
				if($eFinancialYear['associates'] === 0) {
					$invitation = s("Renseigner le nombre d'associé·e·s");
				} else {
					$invitation = NULL;
				}
			}

			if($invitation !== NULL and $eStructure->canManageAccounting() and $subscriptionClosed === FALSE) {
				$legalCategoryAction = '<a href="'.$urlUpdate.'">'.$invitation.'</a>';
			}

		}

		$items .= \main\DesignUi::getRecordItem(self::p('legalCategory')->label, $legalCategory, $legalCategoryAction);

		if($eFinancialYear->isCashReceipts() === FALSE) {
			$items .= \main\DesignUi::getRecordItem(
				s("Comptabilité").match($eFinancialYear['accountingType']) {
					FinancialYear::CASH => '',
					FinancialYear::ACCRUAL => self::getAccrualBeta(),
				},
				match($eFinancialYear['accountingType']) {
					FinancialYear::CASH => s("Trésorerie"),
					FinancialYear::ACCRUAL => s("Engagement"),
				}
			);
		}

		$items .= \main\DesignUi::getRecordItem(s("Tenue des comptes"), match($eFinancialYear['accountingMode']) {
			FinancialYear::CASH_RECEIPTS => s("Livre des recettes"),
			FinancialYear::ACCOUNTING => self::p('plan')->values[$eFinancialYear['plan']],
		}, $eFinancialYear->isCashReceipts() ? $thresholds : '');

		if($eStructure->canManageAccounting() and $subscriptionClosed === FALSE) {

			$close = $this->getCloseCashReceiptsWaiting($eStructure, $eFinancialYear);

			if($close !== NULL) {
				$items .= \main\DesignUi::getRecordItem(s("Clôture"), $close);
			}

		}

		if(
			$eStructure->canManageAccounting() and $subscriptionClosed === FALSE and
			$this->isReOpenable($eFinancialYear) and $eFinancialYear['reOpenLock'] !== NULL
		) {
			$items .= \main\DesignUi::getRecordItem(s("Réouverture"), $this->getReOpenLock($eFinancialYear, $eFinancialYear['eFinancialYearNext']));
		}

		if(
			$eFinancialYear['cImport']->notEmpty() and
			$eFinancialYear['cImport']->first()['status'] === Import::DONE
		) {
			$items .= \main\DesignUi::getRecordItem(s("Import FEC"), \Asset::icon('journal-check').' '.s("Terminé"));
		}

		return \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', fit: 'wide');

	}

	public function getTranslation(string $fqn, ?string $more): string {

		return match($fqn) {
			'amortize' => s("Amortissement {value}", $more),
			'open' => s("Ouverture {value}", $more),
			'close' => s("Clôture {value}", $more),
		};

	}

	/**
	 * Ce que la question du nombre d'associés montre pour une seule forme juridique, l'astérisque du GAEC ou l'aide
	 * de chaque forme : FinancialYear.changeLegalCategory() la montre quand la forme change dans le formulaire.
	 */
	private static function getAssociatesVariant(int $legalCategory, ?int $legalCategoryCurrent, string $content, string $tag = 'div'): string {

		return '<'.$tag.' data-legal-category="'.$legalCategory.'" class="'.($legalCategory === $legalCategoryCurrent ? '' : 'hide').'">'.$content.'</'.$tag.'>';

	}

	public static function p(string $property): \PropertyDescriber {

		$d = FinancialYear::model()->describer($property, [
			'startDate' => s("Date de début"),
			'endDate' => s("Date de fin"),
			'taxSystem' => s("Régime fiscal"),
			'incomeTax' => s("Impôt sur les bénéfices"),
			'ancillaryAttached' => s("Activité annexe"),
			'selfConsumptionVat' => s("Autoconsommation des associés"),
			'accountingType' => s("Type de comptabilité"),
			'accountingMode' => s("Comment tenez-vous votre comptabilité ?"),
			'legalCategory' => s("Forme juridique"),
			'gaecFormat' => s("Type de GAEC"),
			'associates' => s("Nombre d'associé·e·s exploitant·e·s"),
			'plan' => s("Plan comptable"),
			'vatSystem' => s("Régime de TVA"),
			'vatFrequency' => s("Fréquence de déclaration"),
			'vatOptionDate' => s("Date de l'option pour le mensuel"),
			'vatOptionFinancialYear' => s("Période de la déclaration annuelle"),
		]);

		switch($property) {

			case 'accountingType' :
				$accrual = '<h4>'.s("Comptabilité à l'engagement").'<span class="util-stamp ml-1">'.s("Fonctionnalité en bêta").'</span></h4>';
				$accrual .= '<ul>';
					$accrual .= '<li>'.s("Obligatoire lorsque votre structure est imposée au régime réel normal, possible dans les autres régimes.").'</li>';
				$accrual .= '</ul>';

				$cash = '<h4>'.s("Comptabilité de trésorerie").'</h4>';
				$cash .= '<ul>';
					$cash .= '<li>'.s("Généralement lorsque votre structure est imposée au régime du micro-BA, micro-entreprise ou au réel simplifié").'</li>';
				$cash .= '</ul>';

				$d->values = [
					FinancialYear::CASH => $cash,
					FinancialYear::ACCRUAL => $accrual,
				];

				$d->required = TRUE;
				$d->group = fn(FinancialYear $e) => (in_array(($e['taxSystem'] ?? NULL), FinancialYear::ACCRUAL_REQUIRED, TRUE) === FALSE and ($e['accountingMode'] ?? NULL) === FinancialYear::ACCOUNTING) ? [] : ['class' => 'hide'];

				break;

			case 'incomeTax' :
				$d->values = function(FinancialYear $e) {

					$ir = '<h4>'.s("Impôt sur le revenu (IR)").'</h4>';
					$ir .= '<ul>';
						$ir .= '<li>'.s("Automatique pour une entreprise individuelle, une EARL, un GAEC, une SCEA ou une SARL dont l'associé unique est une personne physique").'</li>';
						// Le bénéfice agricole ne se nomme que là où un réel qui n'en relève pas se propose, comme dans les radios du régime
						if(array_filter(FinancialYear::REAL_GENERAL, fn(string $taxSystem) => $e->acceptTaxSystemGeneral($taxSystem)) !== []) {
							$ir .= '<li>'.($e['isTaxReturnOpen'] ? s("Déclaration de résultat 2139 au réel simplifié agricole, préparée par {siteName}") : s("Déclaration de résultat 2139 au réel simplifié agricole.").' '.\Asset::icon('exclamation-triangle').' '.s("{siteName} ne la fournit pas encore")).'</li>';
							$ir .= '<li>'.($e['isTaxReturnOpen'] ? s("Déclaration de résultat 2143 au réel normal agricole, préparée par {siteName}") : s("Déclaration de résultat 2143 au réel normal agricole.").' '.\Asset::icon('exclamation-triangle').' '.s("{siteName} ne la fournit pas encore")).'</li>';
							$ir .= '<li>'.s("Hors bénéfice agricole, une déclaration de résultat que {siteName} ne fournit pas").'</li>';
						} else {
							$ir .= '<li>'.($e['isTaxReturnOpen'] ? s("Déclaration de résultat 2139 au réel simplifié, préparée par {siteName}") : s("Déclaration de résultat 2139 au réel simplifié.").' '.\Asset::icon('exclamation-triangle').' '.s("{siteName} ne la fournit pas encore")).'</li>';
							$ir .= '<li>'.($e['isTaxReturnOpen'] ? s("Déclaration de résultat 2143 au réel normal, préparée par {siteName}") : s("Déclaration de résultat 2143 au réel normal.").' '.\Asset::icon('exclamation-triangle').' '.s("{siteName} ne la fournit pas encore")).'</li>';
						}
					$ir .= '</ul>';

					$is = '<h4>'.s("Impôt sur les sociétés (IS)").'</h4>';
					$is .= '<ul>';
						$is .= '<li>'.s("Automatique pour une SA, une SAS ou une SARL à plusieurs associés, sur option pour les autres formes").'</li>';
						$is .= '<li>'.($e['isTaxReturnOpen'] ? s("Déclaration de résultat 2065 au réel simplifié, avec ses tableaux 2033, que {siteName} prépare") : s("Déclaration de résultat 2065, avec une 2033 au réel simplifié.").' '.\Asset::icon('exclamation-triangle').' '.s("{siteName} ne la fournit pas encore")).'</li>';
						$is .= '<li>'.s("Déclaration de résultat 2065, avec une 2050 au réel normal.").' '.\Asset::icon('exclamation-triangle').' '.s("{siteName} ne la fournit pas encore").'</li>';
					$is .= '</ul>';

					return [
						FinancialYear::IR => $ir,
						FinancialYear::IS => $is,
					];

				};

				$d->required = TRUE;
				$d->group = fn(FinancialYear $e) => [
					'class' => ($e['taxSystem'] === NULL or $e->isMicro()) ? 'hide' : '',
					'data-proposed' => json_encode(FinancialYear::INCOME_TAX_BY_LEGAL_CATEGORY),
					'data-chosen' => ($e['incomeTax'] !== NULL and $e['isIncomeTaxProposed'] === FALSE) ? '1' : '0',
				];
				// Un champ désactivé n'est pas posté : au micro, l'exercice ne garde pas d'impôt. Le disabled se pose
				// sur chaque bouton, que changeTaxSystem() réactive : radios() porte ses attributs sur le bloc qui les
				// entoure, et un .form-control[disabled] n'y reçoit plus aucun clic (form.css)
				$d->attributes = fn(\util\FormUi $form, FinancialYear $e) => [
					'onchange' => 'FinancialYear.changeIncomeTax(this)',
					'callbackRadioAttributes' => fn() => ($e['taxSystem'] === NULL or $e->isMicro()) ? ['disabled' => 'disabled'] : [],
				];

				break;

			case 'plan':
				$d->values = [
					FinancialYear::AGRICULTURAL => s("Plan comptable agricole"),
					FinancialYear::GENERAL => s("Plan comptable général"),
					FinancialYear::ASSOCIATION => s("Plan comptable des associations"),
				];
				$d->group = fn(FinancialYear $e) => (($e->exists() === FALSE or $e->isMicro() === FALSE) ? [] : ['class' => 'hide']);
				$d->after = function(\util\FormUi $form, FinancialYear $e) {

					if($e->exists()) {
						return \util\FormUi::info(s("Votre dernier exercice était configuré sur le <b>{value}</b>. Si vous en changez, vos numéros de compte personnalisés ne seront pas reportés et vous devrez les recréer en cas de besoin.", FinancialYearUi::p('plan')->values[$e['plan']])).'</p>';
					}

					return NULL;

				};
				break;

			case 'accountingMode' :
				$accounting = '<h4>'.s("Je tiens une comptabilité selon le plan comptable").'</h4>';
				$accounting .= '<ul>';
					$accounting .= '<li>'.s("J'enregistre mes écritures comptables").'</li>';
					$accounting .= '<li>'.s("Je gère mes immobilisations").'</li>';
				$accounting .= '</ul>';

				// Une année déjà tenue au livre parle comme lui, la comptabilité complète garde ses mots.
				$d->values = function(FinancialYear $e) use($accounting) {

					if($e->isCashReceipts()) {
						$cashReceipt = '<h4>'.s("Je tiens un livre des recettes").'</h4>';
						$cashReceipt .= '<ul>';
							$cashReceipt .= '<li>'.s("J'enregistre mes recettes, mes dépenses et mes investissements").'</li>';
						$cashReceipt .= '</ul>';
					} else {
						$cashReceipt = '<h4>'.s("Je tiens uniquement un livre des recettes et un registre des achats").'</h4>';
						$cashReceipt .= '<ul>';
							$cashReceipt .= '<li>'.s("J'enregistre uniquement les rentrées d'argent et les achats").'</li>';
						$cashReceipt .= '</ul>';
					}

					return [
						FinancialYear::ACCOUNTING => $accounting,
						FinancialYear::CASH_RECEIPTS => $cashReceipt,
					];

				};

				$d->required = TRUE;
				$d->group = fn(FinancialYear $e) => (in_array(($e['taxSystem'] ?? NULL), [FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE])) ? [] : ['class' => 'hide'];
				$d->attributes['onchange'] = 'FinancialYear.changeAccountingMode(this)';

				break;

			case 'startDate' :
			case 'endDate' :
				$d->prepend = \Asset::icon('calendar-date');
				break;

			case 'taxSystem':
				$d->values = [
					FinancialYear::MICRO_BA => s("Micro-BA"),
					FinancialYear::MICRO_ENTREPRISE => s("Micro-entreprise"),
					FinancialYear::BA_REEL_SIMPLIFIE => s("Réel simplifié"),
					FinancialYear::BA_REEL_NORMAL => s("Réel normal"),
					FinancialYear::REEL_SIMPLIFIE_GENERAL => s("Réel simplifié"),
					FinancialYear::REEL_NORMAL_GENERAL => s("Réel normal"),
				];
				$d->required = TRUE;
				$d->attributes['onchange'] = 'FinancialYear.changeTaxSystem(this)';
				break;

			case 'vatSystem':
				$d->values = [
					FinancialYear::SIMPLIFIE_AGRICOLE => s("Simplifié agricole"),
					FinancialYear::REEL_SIMPLIFIE => s("Réel simplifié"),
					FinancialYear::REEL_NORMAL => s("Réel normal"),
				];
				$d->required = TRUE;
				$d->attributes['onchange'] = 'FinancialYear.changeVatSystem(this)';
				break;

			case 'vatFrequency':
				$d->values = [
					FinancialYear::MONTHLY => s("Mensuelle"),
					FinancialYear::QUARTERLY => s("Trimestrielle"),
					FinancialYear::ANNUALLY => s("Annuelle"),
				];
				$d->required = TRUE;
				$d->attributes['onchange'] = 'FinancialYear.changeVatSystem(this)';
				break;

			case 'ancillaryAttached':
				$d->field = 'radio';
				$d->values = [
					1 => s("Rattachée au bénéfice agricole"),
					0 => s("Déclarée à part"),
				];
				$d->required = TRUE;
				$d->attributes['columns'] = 2;
				break;

			case 'selfConsumptionVat':
				$d->field = 'radio';
				$d->values = [
					FinancialYear::EXEMPTION => s("Sans TVA sur ce qui est pris, et la TVA déduite sur les achats qui ont servi à le produire est reversée"),
					FinancialYear::SELF_SUPPLY => s("Avec TVA sur ce qui est pris, au taux des produits"),
				];
				$d->required = TRUE;
				break;

			case 'vatOptionFinancialYear':
				$d->field = 'radio';
				$d->values = [
					0 => s("Année civile"),
					1 => s("Exercice comptable"),
				];
				$d->required = TRUE;
				$d->attributes['columns'] = 2;
				break;

			case 'vatOptionDate':
				$d->prepend = \Asset::icon('calendar-date');
				$d->after = \util\FormUi::info(s("Seulement si vous avez notifié l'option pendant l'année : votre première déclaration va alors du 1<sup>er</sup> janvier à la fin de ce mois. Laissez vide si l'option date d'une année précédente."));
				break;

			case 'legalCategory':
				$d->field = \structure\StructureUi::p($property)->field;
				$d->values = \structure\StructureUi::p($property)->values;
				$d->attributes['onchange'] = 'FinancialYear.changeLegalCategory(this)';
				break;

			case 'gaecFormat':
				$d->required = TRUE;
				$d->values = [
					FinancialYear::PARTIAL => s("GAEC partiel"),
					FinancialYear::TOTAL => s("GAEC total"),
				];
				$d->group = fn(FinancialYear $e) => (($e['legalCategory'] ?? NULL) === \structure\StructureSetting::CATEGORIE_GAEC) ? [] : ['class' => 'hide'];
				$d->after = \util\FormUi::info(s("Un GAEC <b>total</b> est un GAEC constitué d'associés dont <b>aucun</b> n'exerce à titre individuel d'activité agricole.<br />Un GAEC <b>partiel</b> est un GAEC dont <b>tous</b> les associés exercent à titre individuel une activité agricole."));
				break;

			// Un GAEC le doit pour la taxe sur le chiffre d'affaires, une EARL le donne pour le plafond de la DEP, que
			// ses seuls associés exploitants multiplient. financialYear.js montre l'aide de la forme choisie.
			case 'associates':
				$d->field = 'select';
				// Requis pour toute forme, l'astérisque au GAEC seul : un select requis n'a pas d'option vide, et un exercice
				// enregistré sans nombre ne transmet plus son impôt sur les bénéfices au suivant (getNeighbourOrigin()).
				$d->required = TRUE;
				$d->values = [];
				for($i = 1; $i < 10; $i++) {
					$d->values[$i] = $i;
				}
				$d->group = fn(FinancialYear $e) => in_array($e['legalCategory'] ?? NULL, [\structure\StructureSetting::CATEGORIE_GAEC, 6598], TRUE) ? [] : ['class' => 'hide'];
				$d->labelAfter = fn(FinancialYear $e) => self::getAssociatesVariant(\structure\StructureSetting::CATEGORIE_GAEC, $e['legalCategory'] ?? NULL, \util\FormUi::asterisk(), 'span');
				$d->after = fn(\util\FormUi $form, FinancialYear $e) => self::getAssociatesVariant(\structure\StructureSetting::CATEGORIE_GAEC, $e['legalCategory'] ?? NULL, \util\FormUi::info(s("Nombre d'associé·e·s au 1<sup>er</sup> janvier de l'année, utilisé pour le calcul de la taxe sur le chiffre d'affaires des exploitations agricoles.")))
					.self::getAssociatesVariant(6598, $e['legalCategory'] ?? NULL, \util\FormUi::info(s("Le plus grand nombre au cours de l'exercice, qui multiplie le plafond de la déduction pour épargne de précaution.")));
				break;

			case 'status':
				$d->values = [
					FinancialYear::OPEN => \Asset::icon('unlock').' '.s("Ouvert"),
					FinancialYear::CLOSE => \Asset::icon('lock').' '.s("Clôturé"),
				];
				break;

		}

		return $d;

	}

	/**
	 * Le dossier comptable de l'exercice, tel que le cabinet l'a remis.
	 *
	 * Première carte des documents et déjà dépliée : c'est la pièce de référence, celle qu'on ouvre
	 * pour confronter les états calculés par l'outil à ceux qu'a arrêtés le cabinet. La replier la
	 * mettrait au même rang que les documents produits ici, alors qu'elle sert à les vérifier.
	 *
	 * Réservée aux exercices importés de bout en bout par un FEC : ce sont ceux dont un cabinet tient
	 * la comptabilité, donc les seuls à recevoir un dossier. Un import abouti ne suffit pas, il peut
	 * ne couvrir qu'une partie de l'exercice — mesuré sur le parc : quatorze imports partiels contre
	 * vingt et un complets. Restriction temporaire, à lever quand l'outil saura produire ce dossier
	 * lui-même ; le déposé cohabitera alors avec le généré.
	 */
	public function getAccountingFile(\structure\Structure $eStructure, FinancialYear $eFinancialYear, File $eFile): string {

		// Un dossier déjà déposé reste accessible quoi qu'il arrive : le masquer parce que la
		// couverture a changé le rendrait irrécupérable.
		if($eFile->empty() and ImportLib::isFullyImported($eFinancialYear) === FALSE) {
			return '';
		}

		$form = new \util\FormUi();

		$h = '<div class="util-deck util-deck-open">';

			$h .= \main\DesignUi::getDeckHead('folder2-open', 'accounting', s("Dossier comptable"), $eFile->notEmpty() ? s("Déposé") : s("Aucun"), toggle: \main\DesignUi::getDeckToggle());

			$h .= '<div class="util-deck-fold">';

				$h .= '<div class="util-deck-row">';

					if($eFile->notEmpty()) {

						$url = \structure\StructureUi::urlConnected('/overview/index:downloadAccountingFile', $eStructure);

						$h .= '<a href="'.$url.'" data-ajax-download data-waiter class="util-deck-row-name">'.encode($eFile['name']).'</a>';

						$h .= '<a href="'.$url.'" data-ajax-download data-waiter class="btn btn-outline-primary btn-sm">'.\Asset::icon('download').' '.s("Télécharger").'</a>';

					} else {

						$h .= '<span class="util-deck-row-name color-muted">'.s("Déposez ici une copie des comptes annuels fournis par votre comptable pour historique").'</span>';

					}

					$h .= $form->file('accountingFile', [
						'id' => 'accounting-file-input',
						'class' => 'hide',
						'form' => 'accounting-file',
						'onchange' => 'FinancialYearAccountingFile.upload(this);',
					]);

					$h .= '<label id="label-accounting-file" class="btn btn-outline-primary btn-sm" data-waiter="'.s("Envoi...").'" onclick="FinancialYearAccountingFile.choose();">';
						$h .= $eFile->empty() ? s("Déposer") : s("Remplacer");
					$h .= '</label>';

					if($eFile->notEmpty()) {

						$h .= $form->button(
							\Asset::icon('trash'),
							[
								'class' => 'btn btn-outline-primary btn-sm',
								'data-ajax' => \structure\StructureUi::urlConnected('/overview/index:doDeleteAccountingFile', $eStructure),
								'post-id' => $eFinancialYear['id'],
								'data-confirm' => s("Voulez-vous supprimer ce dossier comptable ?"),
							]
						);

					}

					// Le formulaire de dépôt, réduit à ses champs cachés : le champ de fichier le désigne
					// par son attribut form. Masqué dans la ligne, il n'est ni une case de la grille qui
					// porte le bloc, ni un étage du bloc.
					$h .= $form->openUrl(
						\structure\StructureUi::urlConnected('/overview/index:doAccountingFile', $eStructure),
						['id' => 'accounting-file', 'class' => 'hide', 'binary' => TRUE, 'method' => 'post']
					);

						$h .= $form->hidden('structure', $eStructure['id']);
						$h .= $form->hidden('id', $eFinancialYear['id']);

					$h .= $form->close();

				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		\Asset::js('financialYear', 'accountingFile.js');

		return $h;

	}
}

?>
