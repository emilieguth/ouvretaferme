<?php
namespace financialYear;

class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		// Un refus de build() se lit sur l'année en construction, que isCashReceipts() tient pour vide
		// tant qu'elle n'est pas créée : le mode se lit sur la propriété.
		$isCashReceipts = fn(FinancialYear $e): bool => $e['accountingMode'] === FinancialYear::CASH_RECEIPTS;
		// Les refus qui ne reçoivent pas d'année parlent de celle que l'écran affiche : la tenue se lit
		// sur l'année que StructureLib::load() pose sur la structure connectée.

		return match($fqn) {

			'Accrual::invoice.structure', 'Accrual::sale.structure' => s("Une pièce constatée n'appartient pas à votre structure."),

			'Archive::documents.check' => s("Choisissez les documents à archiver parmi ceux que propose la liste."),

			'FecPdf::fileLocked' => s("Ce PDF est déjà en cours de création. Réessayez dans quelques secondes."),
			'Income::amountExcludingVat.check' => s("Indiquez les recettes HT de l'année, zéro si la catégorie n'en a pas eu."),
			'Income::amountExcludingVat.agricultural' => s("Indiquez les recettes de l'activité agricole de l'année, zéro si elle n'en a pas eu."),
			'Income::amountIncludingVat.check' => s("Indiquez les recettes TTC de l'année, zéro si la catégorie n'en a pas eu."),
			'Income::amountIncludingVat.excludingVat' => s("Les recettes TTC ne peuvent pas être inférieures aux recettes HT."),
			'Income::amountTaxableIncludingVat.check', 'Income::amountSubsidy.check' => s("Indiquez un montant positif, ou laissez le champ vide."),
			'Income::amountTaxableIncludingVat.includingVat' => s("Les recettes soumises à la TVA sont comprises dans les recettes TTC, et ne peuvent pas les dépasser."),
			'Income::amountSubsidy.excludingVat' => s("Les aides et subventions sont comprises dans les recettes HT, et ne peuvent pas les dépasser."),

			'Inventory::accountLabel.check', 'Inventory::accountLabel.stock' => s("Ce compte n'est pas un compte de stock : seuls les comptes de classe 3 s'inventorient."),
			'Inventory::newAccountLabel.check' => s("Ce compte ne peut pas être inventorié : choisissez un compte de stock de votre plan comptable."),
			'Inventory::nothingToRecord' => s("Indiquez ce que vous avez compté."),
			'Inventory::valueMissing' => s("Indiquez le montant compté, sinon la contrepartie choisie ne sera pas enregistrée."),
			'Inventory::addedValueMissing' => s("Indiquez le montant compté pour ce compte, ou retirez-le de la liste."),
			'Inventory::variationAccountLabel.check', 'Inventory::variationAccountLabel.variation' => s("La contrepartie doit être un compte de variation de stocks : {supplies} pour ce que vous achetez, {products} pour ce que vous produisez.", ['supplies' => \account\AccountSetting::STOCK_VARIATION_SUPPLIES_CLASS, 'products' => \account\AccountSetting::STOCK_VARIATION_PRODUCTS_CLASS]),

			'ResultAllocation::accountLabel.check', 'ResultAllocation::accountLabel.destination' => s("Ce compte ne peut pas recevoir le résultat : choisissez un report à nouveau, une réserve, un compte de l'exploitant ou un compte courant d'associé."),
			'ResultAllocation::amount.check', 'ResultAllocation::amount.positive' => s("Indiquez une part supérieure à zéro, ou retirez cette ligne."),
			'ResultAllocation::remaining' => s("La somme des parts doit être égale au résultat à affecter."),
			'ResultAllocation::entryValidated' => s("Les écritures de cette affectation sont validées et ne peuvent plus être remplacées. Passez la correction dans une nouvelle écriture."),
			'ResultAllocation::allocationDate' => s("La date est nécessaire pour créer les écritures comptables."),

			'File::fileInvalid' => s("Ce fichier n'a pas pu être reçu. Vérifiez qu'il n'est pas vide et réessayez."),
			'File::fileTooBig' => s("Ce fichier dépasse {value} Mo.", FileLib::MAX_SIZE / 1024 / 1024),

			'Reconciliation::amount.check', 'Reconciliation::amount.positive' => s("Indiquez un montant positif, ou laissez le champ vide si vous n'avez pas encore votre document."),
			'Reconciliation::amountNotComparable' => s("Ce compte courant est débiteur et ne se compare pas au relevé de l'associé."),
			'Reconciliation::nothingToRecord' => s("Indiquez au moins un montant relevé sur votre document."),
			'Reconciliation::checkKey.check' => s("Ce point de clôture ne se compare à aucun document."),
			'Reconciliation::checkNotReconcilable' => s("Ce point de clôture ne se compare à aucun document, ou ne concerne pas cet exercice."),
			'Reconciliation::accountNotReconcilable' => s("Ce compte n'est pas mouvementé sur cet exercice."),
			'Reconciliation::fileNotExpected' => s("Ce compte ne reçoit pas de pièce."),
			'Reconciliation::noEntryToWrite' => s("Cet écart ne se régularise pas par une écriture automatique : sa cause n'est pas certaine, et il faut la chercher dans les écritures de l'exercice."),
			'Reconciliation::entryValidated' => s("Ces écritures de clôture sont validées et ne peuvent plus être remplacées. Passez la correction dans une nouvelle écriture."),
			'Reconciliation::noAccrualToWrite' => s("Aucune facture non parvenue ni facture à établir à constater sur cet exercice."),
			'Reconciliation::proofAccountCharge' => s("Choisissez un compte de charge (classe 6)."),
			'Reconciliation::candidateAccountMissing' => s("Une pièce cochée n'a pas de numéro de compte. Définissez-le avant de la constater."),
			'Reconciliation::manualAccount' => s("Choisissez un compte."),
			'Reconciliation::manualAmountNegative' => s("Le montant HT ne peut pas être négatif."),
			'Reconciliation::manualFamily' => s("Cette ligne ne dit pas si elle est une facture non parvenue ou une facture à établir."),
			'Reconciliation::manualDocumentProposed' => s("Cette pièce figure déjà dans la liste, cochez-la plutôt que de la saisir."),
			'Reconciliation::noDeferralToWrite' => s("Aucune charge ni produit constaté d'avance à reporter sur cet exercice."),
			'Reconciliation::noSaleBreakdownToWrite' => s("Aucune vente de produits finis à ventiler sur cet exercice."),
			'Reconciliation::saleBreakdownRemaining' => s("Répartissez la totalité des ventes à ventiler entre les comptes de 7011 à 7014 avant de passer l'écriture."),
			'Reconciliation::privateShareOver' => s("La part privée d'une charge ne peut pas dépasser 100 % ni être négative."),
			'Reconciliation::noPrivateShareToWrite' => s("Indiquez la part privée d'au moins une charge avant de passer les écritures."),
			'Reconciliation::deferralFamily' => s("Cette ligne ne dit pas si elle est une charge ou un produit constaté d'avance."),
			'Reconciliation::deferralOperationProposed' => s("La pièce cochée dans la liste reporte déjà toute cette écriture. Décochez-la pour reporter une autre part."),
			'Reconciliation::deferralAmountLeft' => s("La part dépasse ce que la pièce cochée dans la liste laisse sur cette écriture. Décochez-la pour reporter toute la part."),
			'Reconciliation::deferralOperationTaken' => s("La ligne au-dessus reporte déjà tout ce qui reste de cette écriture. Réduisez sa part pour en laisser à cette ligne."),
			'Reconciliation::deferralAmountShared' => s("Avec les lignes au-dessus, cette part dépasse ce qui reste de l'écriture. Réduisez-la ou décochez une ligne."),
			'Reconciliation::insuranceOutOfBounds' => s("La part d'assurance ne peut pas dépasser l'écart à régulariser."),
			'Reconciliation::vatDestinationUnknown' => s("Dites ce que vous faites de votre crédit de TVA : le reporter sur l'exercice suivant, ou en demander le remboursement."),

			'FinancialYear::incomeTax.check', 'FinancialYear::incomeTax.required' => s("Choisissez entre l'impôt sur le revenu et l'impôt sur les sociétés."),
			'FinancialYear::incomeTax.general' => s("Choisissez entre l'impôt sur le revenu et l'impôt sur les sociétés, dont dépend la liasse de l'exercice."),
			'FinancialYear::ancillaryAttached.check', 'FinancialYear::ancillaryAttached.required' => s("Dites si vous rattachez votre activité annexe au bénéfice agricole."),
			'FinancialYear::hasVatMissing' => fn(FinancialYear $e) => $e->isCashReceipts() ?
				s("Indiquez d'abord si la structure était redevable de la TVA sur cette année.") :
				s("Indiquez d'abord si la structure était redevable de la TVA sur cet exercice."),
			'FinancialYear::debtBeyondOneYear.check' => s("La part des dettes à plus d'un an est un montant positif."),
			'FinancialYear::debtBeyondOneYear.limit' => s("La part des dettes à plus d'un an ne peut pas dépasser {value}, le total des dettes hors avances et acomptes reçus sur commandes.", \util\TextUi::money($options[0]['debtLimit'])),
			'FinancialYear::incomeTax.micro' => s("Un exercice au micro n'a pas d'impôt sur les bénéfices à indiquer."),
			'FinancialYear::accountingType.check' => s("Choisissez entre la comptabilité de trésorerie et la comptabilité à l'engagement."),
			'FinancialYear::taxSystem.accrual' => s("Le réel normal impose la comptabilité à l'engagement, choisissez-la avec lui."),
			'FinancialYear::taxSystem.accrualFrozen' => s("Le réel normal impose la comptabilité à l'engagement, que cet exercice ne peut plus prendre puisqu'il a déjà des écritures. Choisissez le réel normal pour l'exercice suivant."),
			'FinancialYear::accountingMode.accountingType' => s("Le livre des recettes impose la comptabilité de trésorerie, choisissez-la avec lui."),
			'FinancialYear::taxSystem.check', 'FinancialYear::taxSystem.cashReceipts', 'FinancialYear::accountingMode.micro' => s("Un livre des recettes ne se tient qu'au micro-BA ou en micro-entreprise. Un régime réel impose une comptabilité complète : créez un exercice au plan comptable agricole pour y passer."),
			'FinancialYear::operationsRecorded' => s("Une écriture vient d'être enregistrée sur l'exercice, qui ne se modifie plus de la même façon. Rechargez la page pour reprendre."),
			'FinancialYear::taxSystem.required' => s("Choisissez le régime fiscal de l'exercice."),
			'FinancialYear::taxSystem.general' => s("Ce régime fiscal n'est pas disponible pour votre structure."),
			'FinancialYear::taxSystem.deposited' => s("La liasse de cet exercice est déposée. Revenez au brouillon de la liasse pour corriger le régime."),
			'FinancialYear::taxSystem.operations' => s("Le régime fiscal ne change plus une fois des écritures enregistrées sur l'exercice."),
			'FinancialYear::vatSystem.check', 'FinancialYear::vatSystem.allowed' => s("Ce régime de TVA ne correspond pas au régime fiscal de votre exercice."),
			'FinancialYear::vatSystem.abolished' => s("Le régime simplifié de TVA est supprimé pour les exercices ouverts après le {date}. Choisissez le réel normal.", ['date' => \util\DateUi::numeric(\vat\VatSetting::SIMPLIFIED_END)]),
			'FinancialYear::vatFrequency.check', 'FinancialYear::vatFrequency.allowed' => s("Cette fréquence de déclaration n'est pas possible avec le régime de TVA choisi."),
			'FinancialYear::vatFrequency.covered' => s("Une déclaration déjà déposée couvre une partie de cet exercice, et cette fréquence la découperait."),
			'FinancialYear::vatFrequency.reopened' => fn(FinancialYear $e) => s("La fréquence de déclaration ne peut pas changer tant que la déclaration du {from} au {to}, rouverte, compte des factures déduites avant leur règlement. Déposez-la de nouveau, puis changez la fréquence.", [
				'from' => \util\DateUi::numeric($e['eDeclarationVatReopened']['from']),
				'to' => \util\DateUi::numeric($e['eDeclarationVatReopened']['to']),
			]),
			'FinancialYear::vatOptionDate.check' => s("Cette date n'est pas valide."),
			'FinancialYear::vatOptionDate.governed' => self::getVatOptionDateGovernedError($options[0]),
			'FinancialYear::vatOptionFinancialYear.check', 'FinancialYear::vatOptionFinancialYear.required' => s("Choisissez la période de la déclaration annuelle."),
			'FinancialYear::vatOptionFinancialYear.covered' => s("Une déclaration déjà déposée couvre une partie de cet exercice, et cette période la découperait."),
			'FinancialYear::vatOptionFinancialYear.quarter' => s("L'exercice précédent est trimestriel et celui-ci s'ouvre en cours de trimestre : la déclaration selon l'exercice n'est pas possible ici."),
			'FinancialYear::vatOptionDate.early', 'FinancialYear::vatOptionDate.ended' => self::getVatOptionDateRangeError($options[0], $options[1]),
			'FinancialYear::vatOptionDate.late' => self::getVatOptionDateRangeError($options[0], $options[1]).' '.s("Une option notifiée à partir du 5 mai ne prend effet qu'au 1er janvier suivant : choisissez le mensuel au début du prochain exercice."),
			'FinancialYear::startDate.check', 'FinancialYear::startDate.overlap' => fn(FinancialYear $e) => $isCashReceipts($e) ?
				s("Cette date est incluse dans une autre année.") :
				s("Cette date est incluse dans un autre exercice."),
			'FinancialYear::endDate.check', 'FinancialYear::endDate.overlap' => fn(FinancialYear $e) => $isCashReceipts($e) ?
				s("Cette date est incluse dans une autre année.") :
				s("Cette date est incluse dans un autre exercice."),
			'FinancialYear::startDate.loseOperations' => fn(FinancialYear $e) => $isCashReceipts($e) ?
				s("En modifiant cette date, certaines écritures ne seront plus rattachées à une année existante.") :
				s("En modifiant cette date, certaines écritures ne seront plus rattachées à un exercice existant."),
			'FinancialYear::startDate.date' => fn(FinancialYear $e) => $isCashReceipts($e) ?
				s("{siteName} ne prend pas en charge les années qui débutent en cours de mois") :
				s("{siteName} ne prend pas en charge les exercices qui débutent en cours de mois"),
			'FinancialYear::endDate.date' => fn(FinancialYear $e) => $isCashReceipts($e) ?
				s("{siteName} ne prend pas en charge les années qui se terminent en cours de mois") :
				s("{siteName} ne prend pas en charge les exercices qui se terminent en cours de mois"),
			'FinancialYear::endDate.loseOperations' => fn(FinancialYear $e) => $isCashReceipts($e) ?
				s("En modifiant cette date, certaines écritures ne seront plus rattachées à une année existante.") :
				s("En modifiant cette date, certaines écritures ne seront plus rattachées à un exercice existant."),
			'FinancialYear::endDate.after' => s("La date de fin de votre exercice comptable doit être après la date de début"),
			'FinancialYear::endDate.intervalMin' => s("L'exercice comptable doit durer au minimum 1 mois"),
			'FinancialYear::endDate.intervalMax' => s("L'exercice comptable ne peut pas durer plus de 24 mois."),
			'FinancialYear::endDate.cover' => fn(FinancialYear $e) => $isCashReceipts($e) ?
				s("Une autre année est comprise entre ces deux dates.") :
				s("Un autre exercice est compris entre ces deux dates."),
			'FinancialYear::endDate.civilYear' => s("Au livre des recettes, l'année se termine le 31 décembre."),
			'FinancialYear::accountingMode.civilYear' => s("Cet exercice ne se termine pas le 31 décembre de l'année où il commence et ne peut donc pas être tenu au livre des recettes. Gardez la comptabilité complète, ou modifiez d'abord ses dates par « Modifier l'exercice » pour le caler sur l'année civile."),
			'FinancialYear::accountingMode.civilYearLocked' => s("Cet exercice ne se termine pas le 31 décembre de l'année où il commence et ses dates ne peuvent plus être modifiées. Il reste tenu en comptabilité complète."),
			'FinancialYear::startDate.previous' => fn(FinancialYear $e) => $isCashReceipts($e) ?
				s("Le début de l'année suit la fin de l'année précédente et ne peut pas être modifié.") :
				s("Le début de l'exercice suit la fin de l'exercice précédent et ne peut pas être modifié."),
			'FinancialYear::endDate.next' => fn(FinancialYear $e) => $isCashReceipts($e) ?
				s("La fin de l'année précède le début de l'année suivante et ne peut pas être modifiée.") :
				s("La fin de l'exercice précède le début de l'exercice suivant et ne peut pas être modifiée."),
			'FinancialYear::startDate.vatAbolished' => s("Le régime simplifié de TVA est supprimé pour les exercices ouverts après le {date}. Changez d'abord le régime de TVA de l'exercice.", ['date' => \util\DateUi::numeric(\vat\VatSetting::SIMPLIFIED_END)]),
			'FinancialYear::checkNotVerifiable' => s("Ce point ne peut pas être marqué comme vérifié : soit il bloque la clôture, soit il est déjà conforme."),

			'FinancialYear::notClosed' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("L'année n'a pas pu être clôturée. Vérifiez les points listés sur la page de clôture.") :
				s("L'exercice comptable n'a pas pu être clôturé. Veuillez vérifier les points listés sur la page de clôture."),

			'FinancialYear::notClosedPreviousFinancialYear' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("L'année n'a pas été clôturée, parce qu'une année précédente est encore ouverte.") :
				s("L'exercice n'a pas été clôturé : un exercice antérieur est encore ouvert."),
			'FinancialYear::notClosedInternalAccount' => s("L'exercice n'a pas été clôturé : des comptes de virement interne {value} ne sont pas soldés.", \account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS),
			'FinancialYear::notClosedWaitingAccount' => s("L'exercice n'a pas été clôturé, car des comptes d'attente 470 à 473 ne sont pas soldés. Chaque compte doit l'être pour lui-même, deux comptes qui se compensent ne suffisent pas."),
			'FinancialYear::notClosedBalance' => s("L'exercice n'a pas été clôturé : sa balance n'est pas équilibrée."),
			'FinancialYear::notClosedCashRegister' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("L'année n'a pas été clôturée, parce que des cahiers de caisse ne sont pas validés.") :
				s("L'exercice n'a pas été clôturé, parce que des cahiers de caisse ne sont pas validés."),
			'FinancialYear::notClosedCashImport' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("L'année n'a pas été clôturée, parce que des opérations de caisse n'ont pas été importées dans le livre.") :
				s("L'exercice n'a pas été clôturé : des opérations de caisse n'ont pas été importées en comptabilité."),
			'FinancialYear::notClosedCashDraft' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("L'année n'a pas été clôturée, parce que des opérations de caisse de l'année sont encore à valider.") :
				s("L'exercice n'a pas été clôturé, parce que des opérations de caisse de l'exercice sont encore à valider."),
			'FinancialYear::notClosedResultAllocation' => s("L'exercice n'a pas été clôturé : le résultat de l'exercice précédent n'a pas encore été affecté."),
			'FinancialYear::notClosedDebtBeyondOneYear' => s("L'exercice n'a pas été clôturé, parce que la part des dettes à plus d'un an saisie au bilan dépasse désormais le total des dettes hors avances et acomptes reçus sur commandes."),
			'FinancialYear::notClosedLoanDebit' => s("L'exercice n'a pas été clôturé, parce qu'un compte d'emprunt a plus de remboursements que de somme empruntée. L'onglet « Comparer à vos documents » explique quoi corriger."),
			'FinancialYear::notClosedBankCashflow' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("L'année n'a pas été clôturée, parce que des opérations bancaires de l'année n'ont pas encore d'écriture.") :
				s("L'exercice n'a pas été clôturé, parce que des opérations bancaires de l'exercice n'ont pas encore d'écriture."),
			'FinancialYear::allocationDate.check' => s("Veuillez indiquer une date valide."),
			'FinancialYear::allocationDate.range' => s("La date doit tomber dans l'exercice comptable en cours."),

			'FinancialYear::legalCategory.check' => s("Veuillez choisir la forme juridique de votre exploitation."),
			'FinancialYear::gaecFormat.check', 'FinancialYear::gaecFormat.gaec' => s("Veuillez indiquer si votre GAEC est total ou partiel."),
			'FinancialYear::associates.check', 'FinancialYear::associates.gaec' => s("Veuillez indiquer le nombre d'associé·e·s de votre GAEC."),
			'FinancialYear::reclose.check' => s("Un problème est survenu lors de la refermeture de l'exercice."),
			'FinancialYear::opening.check' => s("Le bilan d'ouverture n'est pas équilibré, l'exercice n'a pas été ouvert. Vérifiez la balance de l'exercice précédent."),
			'EntryBalance::amount.negative' => s("Saisissez un montant positif."),
			'EntryBalance::amount.receivableAbove' => s("Une créance ne peut pas être retenue au-delà de ce que le client doit."),
			'EntryBalance::amount.bankMissing' => s("Saisissez le solde de ce compte bancaire au dernier jour du livre des recettes."),
			'EntryBalance::amount.assetAbove' => s("Un bien ne peut pas être retenu au-delà de sa valeur au prorata de sa durée restante."),
			'EntryBalance::amount.assetLinear' => s("Au micro-BA, la valeur d'un bien suit l'amortissement linéaire de sa durée d'usage."),
			'EntryBalance::amount.belowResidual' => s("Un bien ne peut pas être retenu sous sa valeur résiduelle."),
			'EntryBalance::duration.missing' => s("Saisissez la durée de ce bien, en mois."),
			'EntryBalance::duration.tooLong' => s("La durée de ce bien dépasse cinquante ans."),
			'EntryBalance::account.stock' => s("Choisissez un compte de stock."),
			'EntryBalance::type.empty' => s("Indiquez si l'État vous doit de la TVA ou si vous en devez."),

			'Import::filename.notFound' => s("Veuillez choisir un fichier"),
			'Import::financialYearStatus.check' => s("Que fait-on après l'import du fichier ?"),
			'Import::openingAction.check' => s("Que faire des à-nouveaux du fichier ?"),
			'Import::status.check' => s("Un import ne peut qu'être annulé."),
			'Import::status.running' => s("Le traitement de cet import a commencé, il ne peut plus être annulé."),
			'Import::status.notCancellable' => s("Cet import vient d'être traité, il ne peut plus être annulé."),
			'Import::attach.running' => s("Le rapprochement bancaire de cet exercice est déjà en cours."),
			'Import::attach.notDone' => s("Le rapprochement bancaire de cet import ne peut pas être relancé."),
			'Import::attachTie.notDone' => s("Le rapprochement bancaire de cet import ne peut plus être modifié."),
			'Import::attachTie.choice' => s("Cette écriture ne peut plus être rapprochée de cette opération bancaire. Rechargez la page pour voir les choix possibles."),
			'Import::withdraw.refused' => s("Cet import ne peut plus être retiré tel que la page le montre. Rechargez la page pour voir ce qui a changé."),
			'Import::financialYearStatus.balanced' => s("La balance du fichier n'est pas équilibrée, l'exercice ne peut pas être clôturé."),
			'Import::financialYear.hole' => fn(string $filename) => s("Aucun exercice ne peut être créé pour les dates du fichier {value}, qui tombent entre deux de vos exercices.", ['value' => encode($filename)]),
			'Import::journal.check' => s("Choisissez un de vos journaux, ou créez celui du cabinet."),
			'Import::account.check' => s("Choisissez un compte de votre plan comptable."),
			'Import::bankAccountNumber.check' => s("Choisissez un des comptes proposés."),
			'Import::bankAccountNumber.duplicate' => s("Ce compte est déjà choisi pour un autre compte bancaire."),
			'Import::payment.check' => s("Choisissez un de vos moyens de paiement."),
			'Import::thirdParty.check' => s("Choisissez de créer ce tiers, de rattacher ses lignes à un de vos tiers, ou de les importer sans tiers."),
			'Import::thirdParty.attach' => s("Choisissez un de vos tiers."),
			'Import::unbalanced.check' => s("Dites si vous importez ces écritures telles quelles."),
			'Import::siren.check' => s("Dites si ce fichier est celui de votre structure."),
			'Import::lot.changed' => s("Ces fichiers ont changé depuis l'ouverture de la page, dans un autre onglet par exemple. Rechargez la page pour voir où en est leur import."),

			'Import::accountNotCorresponding' => s("Le numéro de compte du FEC doit commencer par les mêmes chiffres que le compte choisi. Vous pouvez créer le compte auquel affecter cette écriture, ou modifier votre sélection."),

			'Review::questionKey.check', 'Review::questionKey.known' => s("Cette question ne fait pas partie de la revue de cet exercice."),
			'Review::verified.check', 'Review::verified.given' => s("Indiquez si vous avez vérifié cette question."),

			'SelfConsumption::customer.check' => s("Ce client n'est pas déclaré en autoconsommation dans votre structure."),
			'SelfConsumption::vatRate.check' => s("Indiquez un taux de TVA entre 0 et 100 %."),
			'SelfConsumption::periodEnd.check' => s("Choisissez une date de l'exercice."),
			'SelfConsumption::value.check' => s("Indiquez une valeur positive ou nulle, au centime près."),
			'SelfConsumption::closed', 'SelfConsumptionReversal::closed' => s("Cet exercice est clôturé et ne reçoit plus d'écriture."),
			'SelfConsumption::duplicate' => s("Une valeur est déjà saisie pour ce client, ce taux et cette période."),
			'SelfConsumptionReversal::duplicate' => s("Un montant de TVA à rendre est déjà saisi pour cet exercice."),
			'SelfConsumption::written' => s("Cette valeur est déjà écrite au journal. Pour la corriger, supprimez d'abord ses écritures."),
			'SelfConsumption::undecided' => s("Choisissez d'abord comment votre GAEC traite l'autoconsommation de ses associés."),
			'SelfConsumption::productAccount' => s("Le compte 73 est absent ou désactivé dans votre plan comptable. Activez-le pour écrire cette valeur."),
			'SelfConsumption::vatAccount' => s("Le compte 44571 est absent ou désactivé dans votre plan comptable. Activez-le pour écrire cette valeur."),

			'SelfConsumptionReversal::status.check' => s("Indiquez si vous saisissez un montant ou si vous avez déjà rendu cette TVA."),
			'SelfConsumptionReversal::amount.check', 'SelfConsumptionReversal::amount.empty' => s("Indiquez un montant de TVA à rendre supérieur à zéro."),
			'SelfConsumptionReversal::date.check', 'SelfConsumptionReversal::date.empty', 'SelfConsumptionReversal::date.financialYear' => s("Choisissez une date de l'exercice."),
			'SelfConsumptionReversal::written' => s("Ce montant est déjà écrit au journal. Pour le corriger, supprimez d'abord ses écritures."),
			'SelfConsumptionReversal::vatAccount' => s("Le compte 44552 est absent ou désactivé dans votre plan comptable. Activez-le pour écrire ce montant."),
			'SelfConsumption::validated' => s("Les écritures de cette valeur sont validées au journal, la valeur ne se modifie plus."),
			'SelfConsumptionReversal::validated' => s("L'écriture de ce montant est validée au journal, le montant ne se modifie plus."),
			'SelfConsumptionReversal::notDue' => s("Votre structure n'a pas de TVA à rendre sur son autoconsommation de cet exercice."),
			'SelfConsumptionReversal::ownerAccount' => s("Le compte de l'exploitant, compte n°108, est absent ou désactivé dans votre plan comptable. Activez-le, ou choisissez un autre compte dans « Plus d'options »."),
			'SelfConsumptionReversal::account.check' => s("Choisissez un compte actif de votre plan comptable, en dehors des comptes de TVA."),
			'FinancialYear::selfConsumptionVat.check', 'FinancialYear::selfConsumptionVat.required' => s("Choisissez comment traiter les produits pris par les associés."),

			default => null

		};

	}

	private static function getVatOptionDateGovernedError(FinancialYear $eFinancialYear): string {

		$arguments = [
			'year' => mb_substr($eFinancialYear['startDate'], 0, 4),
			'label' => FinancialYearUi::getUnbreakableLabel($eFinancialYear['eFinancialYearVatGoverning']),
		];

		// Sans autre exercice pour porter l'année, c'est celui-ci : il s'ouvre après le 4 mai, trop tard pour
		// que l'option vaille cette année (BOI-TVA-SECT-80-30-60-20 § 130)
		return $eFinancialYear['eFinancialYearVatGoverning']->empty()
			? s("Une option notifiée à partir du 5 mai ne prend effet qu'au 1er janvier suivant : choisissez le mensuel au début du prochain exercice.")
			: s("La date d'option se pose sur l'exercice {label}, qui porte les déclarations de {year}.", $arguments);

	}

	private static function getVatOptionDateRangeError(FinancialYear $eFinancialYear, ?string $vatOptionDate): string {

		[$start, $end] = $eFinancialYear->getVatOptionDateRange($vatOptionDate);

		return s("Choisissez une date comprise entre le {start} et le {end}.", [
			'start' => \util\DateUi::numeric($start, \util\DateUi::DATE),
			'end' => \util\DateUi::numeric($end, \util\DateUi::DATE),
		]);

	}

	private static function getTieNeighbours(array $dates): string {

		$neighbours = array_map(fn(string $date) => s("du {value}", \util\DateUi::numeric($date, \util\DateUi::DATE)), $dates);

		if(count($neighbours) === 1) {
			return $neighbours[0];
		}

		return s("{list} et {last}", ['list' => implode(', ', array_slice($neighbours, 0, -1)), 'last' => last($neighbours)]);

	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Archive::created' => s("Les documents d'archive ont bien été générés."),

			'Income::saved' => s("Les recettes de l'année ont bien été enregistrées."),

			'SelfConsumption::saved' => s("Les valeurs de votre autoconsommation ont bien été enregistrées."),
			'SelfConsumption::manualRecognized' => s("Ces écritures sont retenues comme la valeur de votre autoconsommation."),
			'SelfConsumption::manualUnrecognized' => s("Ces écritures ne sont plus retenues comme la valeur de votre autoconsommation."),
			'SelfConsumptionReversal::saved' => s("La TVA à rendre a bien été enregistrée."),
			'SelfConsumptionReversal::deleted' => s("La TVA à rendre a bien été retirée."),
			'FinancialYear::selfConsumptionVatSaved' => s("Votre choix a bien été enregistré."),

			'FinancialYear::created' => s("L'exercice comptable a bien été créé."),
			'FinancialYear::createdCashReceipts' => s("L'année a bien été créée."),
			'FinancialYear::updated' => s("L'exercice comptable a bien été mis à jour."),
			'FinancialYear::updatedCashReceipts' => s("L'année a bien été mise à jour."),
			'FinancialYear::taxSystemSaved' => s("Le régime fiscal de l'exercice est enregistré."),
			'FinancialYear::vatUpdated' => s("Les paramètres de déclaration de TVA ont bien été enregistrés."),
			'FinancialYear::checked' => s("C'est noté !"),
			'FinancialYear::closed' => s("L'exercice comptable a bien été clôturé."),
			'FinancialYear::closedCashReceipts' => s("L'année a bien été clôturée."),
			'FinancialYear::open' => s("Le bilan d'ouverture a bien été effectué."),
			'FinancialYear::reopen' => s("L'exercice comptable a bien été rouvert ! Faites bien attention..."),
			'FinancialYear::reopenCashReceipts' => s("L'année a bien été rouverte ! Faites bien attention..."),
			'FinancialYear::reclose' => s("L'exercice comptable a bien été refermé."),
			'FinancialYear::recloseCashReceipts' => s("L'année a bien été refermée."),
			'FinancialYear::deleted' => s("L'exercice comptable a bien été supprimé."),
			'FinancialYear::deletedCashReceipts' => s("L'année a bien été supprimée."),

			'ResultAllocation::recorded' => s("L'affectation du résultat a bien été enregistrée."),
			'ResultAllocation::deleted' => s("La ligne a bien été retirée, avec les écritures qu'elle avait produites."),
			'ResultAllocation::fileStored' => s("Votre procès-verbal a bien été enregistré."),
			'ResultAllocation::fileDeleted' => s("Votre procès-verbal a bien été supprimé."),

			'Reconciliation::recorded' => s("Votre rapprochement a bien été enregistré."),
			// « écritures » et non « écriture » : au sens du produit, une écriture est une ligne, et ces
			// points en enregistrent deux à quatre. Ni « régularisation » : le solde des comptes de TVA
			// est un virement de fin de période, pas la correction d'un écart.
			'Reconciliation::entryWritten' => s("Les écritures ont bien été enregistrées dans votre journal."),
			'Reconciliation::fileStored' => s("Votre document a bien été enregistré."),
			'Reconciliation::fileRead' => s("Votre document a bien été enregistré, et le montant en a été extrait. Vérifiez-le avant de clôturer."),
			'Reconciliation::fileDeleted' => s("Votre document a bien été supprimé."),

			'Inventory::recorded' => s("L'inventaire a bien été enregistré, et les écritures de stock passées."),
			'Inventory::deleted' => s("Le compte a été retiré de votre inventaire, et ses écritures de stock supprimées."),
			'Inventory::fileStored' => s("Votre feuille de comptage a bien été enregistrée."),
			'Inventory::fileDeleted' => s("Votre feuille de comptage a bien été supprimée."),

			'File::accountingStored' => s("Votre dossier comptable a bien été enregistré."),
			'File::accountingDeleted' => s("Votre dossier comptable a bien été supprimé."),

			'FinancialYear::pdf.generationStackedGeneric' => s("Le document sera bientôt généré."),
			'FinancialYear::pdf.generationStacked' => [
				DocumentLib::CLOSING_PROVISIONAL => s("Le bilan de clôture provisoire sera généré dans quelques instants."),
				DocumentLib::OPENING => s("Le bilan d'ouverture sera généré dans quelques instants."),
				DocumentLib::OPENING_PROVISIONAL => s("Le bilan d'ouverture provisoire sera généré dans quelques instants."),
				DocumentLib::OPENING_DETAILED => s("Le bilan d'ouverture détaillé sera généré dans quelques instants."),
				DocumentLib::CLOSING => s("Le bilan de clôture sera généré dans quelques instants."),
				DocumentLib::CLOSING_DETAILED => s("Le bilan de clôture détaillé sera généré dans quelques instants."),
				DocumentLib::INCOME_STATEMENT => s("Le compte de résultat sera généré dans quelques instants."),
				DocumentLib::INCOME_STATEMENT_DETAILED => s("Le compte de résultat détaillé sera généré dans quelques instants."),
				DocumentLib::SIG => s("Le SIG sera généré dans quelques instants."),
				DocumentLib::ASSET_AMORTIZATION => s("Le tableau des amortissements sera généré dans quelques instants."),
				DocumentLib::ASSET_ACQUISITION => s("Le tableau des acquisitions sera généré dans quelques instants."),
				DocumentLib::BALANCE => s("La balance sera générée dans quelques instants."),
				DocumentLib::BALANCE_DETAILED => s("La balance détaillée sera générée dans quelques instants."),
			][$options['type']].($options['actions'] ?? ''),

			'Import::created' => s("L'import est lancé, cette page suit son avancement."),
			'Import::cancelled' => s("Cet import a bien été annulé !"),
			'Import::attachRequested' => s("Le rapprochement bancaire est relancé."),
			'Import::withdrawn' => s("L'import est retiré, ses écritures sont supprimées de l'exercice."),
			'Import::attachTieDone' => s("L'opération bancaire est rapprochée de l'écriture choisie."),
			'Import::attachTieNeighbourDone' => p(
				"L'opération bancaire du {date} est rapprochée de l'écriture choisie. Ce choix départage les écritures possibles de l'opération {neighbours}, qui est rapprochée elle aussi.",
				"L'opération bancaire du {date} est rapprochée de l'écriture choisie. Ce choix départage les écritures possibles des opérations {neighbours}, qui sont rapprochées elles aussi.",
				count($options['dates']) - 1,
				[
					'date' => \util\DateUi::numeric($options['dates'][0], \util\DateUi::DATE),
					'neighbours' => self::getTieNeighbours(array_slice($options['dates'], 1)),
				]
			),

			default => null

		};

	}

}
?>
