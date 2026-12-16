<?php
namespace journal;

class AlertUi {

	public static function getError(string $fqn, array $options): mixed {

		// Ces refus parlent de l'année que l'écran affiche, y compris quand build() passe l'élément
		// refusé : la tenue se lit sur l'année que StructureLib::load() pose sur la structure connectée.
		return match($fqn) {

			'Operation::accountNumber.notExists' => s("Un des numéros de compte n'existe pas dans le plan comptable."),
			'Operation::accountNumber.cashReceipts' => s("Ce compte n'a pas sa place au livre des recettes. Choisissez un compte de recette, de dépense, d'investissement, d'apport, d'emprunt ou de somme encaissée pour quelqu'un d'autre."),
			'Operation::vatRule.cashReceipts' => s("Cette règle de TVA ne va pas avec le sens de l'écriture. Choisissez une des règles que propose la liste."),
			'Operation::accountNumber.chosen' => fn(int $line) => s("Choisissez le compte de la ligne {value} dans la liste.", $line),
			'Operation::accountNumber.breakdown' => s("Au plan comptable agricole, choisissez un compte de 7011 à 7014 ou une de leurs subdivisions plutôt que 701."),
			'Operation::accountLabel.check', 'Operation::accountLabel.pad' => s("Sélectionnez un numéro de compte proposé."),
			'Operation::asset.notFound' => s("L'immobilisation sélectionnée n'existe pas."),
			'Operation::asset.cashReceipts' => s("Au livre des recettes, seuls l'achat du bien, à son compte d'immobilisation, et le produit de sa cession, au compte {value} ou {financial}, se rattachent à une immobilisation.", ['value' => \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS, 'financial' => \account\AccountSetting::PRODUCT_FINANCIAL_ASSET_VALUE_CLASS]),
			'Operation::asset.alreadySold' => s("La vente de cette immobilisation est déjà enregistrée au journal."),
			'Operation::asset.saleOnDelivery' => s("La TVA de cette vente est due à sa date de cession, enregistrez la vente depuis la fiche de l'immobilisation."),
			'Operation::asset.settlement' => s("Choisissez une cession de ce tiers qui n'est pas encore réglée et dont la TVA est due à l'encaissement."),

			'Operation::allocate.noOperation' => s("Aucune opération n'a pu être enregistrée."),
			'Operation::allocate.unbalanced' => fn(float $gap) => s("Il reste un écart de {value} entre les débits et les crédits. Ajoutez la contrepartie, ou saisissez l'écriture depuis son opération bancaire.", \util\TextUi::money($gap)),
			'Operation::allocate.unbalancedIncreased' => fn(float $before, float $after) => s("Cette modification fait passer l'écart entre les débits et les crédits de {before} à {after}. Ajoutez la contrepartie qui manque.", ['before' => \util\TextUi::money($before), 'after' => \util\TextUi::money($after)]),
			'Operation::attach.unbalanced' => fn(float $gap) => s("Ce rattachement laisserait un écart de {value} entre les débits et les crédits du groupe. Choisissez des écritures dont le montant correspond à l'opération bancaire.", \util\TextUi::money($gap)),
			'Operation::attach.cash' => fn(\cash\Cash $eCash) => s("Cette écriture appartient à l'opération n°{cash} du cahier de caisse n°{register}, qui la solde déjà. Elle ne peut donc pas être rattachée à une opération bancaire.", ['cash' => $eCash['position'], 'register' => $eCash['register']['id']]),
			'Operation::attach.opening' => s("Cette écriture reprend le bilan de l'exercice précédent, vous ne pouvez pas la rattacher à une opération bancaire. Enregistrez le règlement depuis l'opération bancaire."),
			'Operation::attach.bankAccount' => fn(string $accountLabel) => s("Le compte {value} est celui de la banque de ces opérations, et le rattachement ajoute déjà sa ligne. Choisissez le compte d'où vient ou où va l'argent.", '<b>'.encode($accountLabel).'</b>'),
			'Operation::attach.bankAccountShared' => fn(string $accountLabel, bool $acceptAccountNumber) => s("Le compte {value} est celui de cette banque et de vos autres banques, et le rattachement ajoute déjà sa ligne. Pour un virement entre vos banques, choisissez le compte 58 des virements internes, puis rattachez l'opération de l'autre banque au même compte 58.", '<b>'.encode($accountLabel).'</b>').($acceptAccountNumber ? ' '.s("Donnez aussi à chaque banque son propre numéro de compte comptable dans ses paramètres, pour suivre chacune au grand livre.") : ''),
			'Operation::attach.unbalancedIncreased' => fn(float $before, float $after) => s("Ce rattachement ferait passer l'écart entre les débits et les crédits de {before} à {after}. Choisissez des écritures dont le montant correspond à l'opération bancaire.", ['before' => \util\TextUi::money($before), 'after' => \util\TextUi::money($after)]),
			'Operation::paidBy.thirdPartyEmployee' => s("Choisissez le salarié dans le tiers de l'écriture au 421."),
			'Operation::paidBy.thirdPartySupplier' => s("Choisissez le fournisseur dans le tiers de l'écriture au 401."),
			'Operation::paidBy.supplierAttached' => s("Ce justificatif est déjà rattaché à une opération bancaire. Choisissez la contrepartie qui correspond à ce que ce justificatif règle."),
			'Operation::paidBy.cashflowAttached' => s("Ce justificatif est rattaché à l'opération bancaire qui le règle, et elle porte déjà la banque. Passez la charge à son compte."),
			'Operation::paidBy.cashflowAmount' => s("Le montant dû au fournisseur ne correspond plus à celui de l'opération bancaire."),
			'Operation::paidBy.cashflowGone' => s("Le rapprochement a été annulé, la saisie comptable n'est plus possible."),
			'Operation::paidBy.installment' => s("Une échéance de l'échéancier est enregistrée avec son règlement, par l'opération bancaire qui la prélève. Choisissez cette opération dans « Payé par »."),
			'Operation::paidBy.installmentChanged' => s("Cette saisie ne correspond plus à l'échéance prélevée. Elle a pu être enregistrée depuis un autre écran, ou une date de la grille n'est plus celle du prélèvement."),
			'Operation::paidAt.check' => fn(bool $credit) => $credit ? s("Indiquez la date à laquelle le fournisseur a remboursé l'associé.") : s("Indiquez la date à laquelle l'associé a payé."),
			'Operation::paidAt.financialYear' => fn(bool $credit) => $credit ? s("Aucun exercice ouvert ne contient la date à laquelle le fournisseur a remboursé l'associé.") : s("Aucun exercice ouvert ne contient la date à laquelle l'associé a payé."),
			'Operation::paidAt.regime' => fn(bool $credit) => $credit ? s("Le fournisseur a remboursé l'associé dans un exercice tenu dans un autre type de comptabilité que celui du justificatif.") : s("L'associé a payé dans un exercice tenu dans un autre type de comptabilité que celui du justificatif."),
			'Operation::paidAt.legalCategory' => fn(bool $credit) => $credit ? s("Le fournisseur a remboursé l'associé dans un exercice tenu en entreprise individuelle, qui n'a pas d'associé.") : s("L'associé a payé dans un exercice tenu en entreprise individuelle, qui n'a pas d'associé."),
			'Operation::paidAt.date' => fn(bool $credit) => $credit ? s("Les écritures sont datées du jour où le fournisseur a remboursé l'associé. Changez « Remboursé le » plutôt que la date d'une écriture.") : s("Les écritures sont datées du jour où l'associé a payé. Changez « Payé le » plutôt que la date d'une écriture."),
			'Operation::paidAt.thirdParty' => fn(bool $credit) => $credit ? s("Ce justificatif n'a pas de fournisseur. Sans lui, le remboursement de l'associé ne peut être enregistré qu'à la date du justificatif.") : s("Ce justificatif n'a pas de fournisseur. Sans lui, le paiement par l'associé ne peut être enregistré qu'à la date du justificatif."),
			'Operation::paidAt.supplierAccount' => fn(bool $credit) => $credit ? s("Votre plan comptable n'a pas de compte 401. Sans lui, le remboursement de l'associé ne peut être enregistré qu'à la date du justificatif.") : s("Votre plan comptable n'a pas de compte 401. Sans lui, le paiement par l'associé ne peut être enregistré qu'à la date du justificatif."),
			'Operation::paidAt.supplier' => fn(bool $credit) => $credit ? s("L'avoir reste dû par le fournisseur jusqu'à ce qu'il rembourse l'associé. Gardez la première ligne au compte 401 du fournisseur, sans autre payeur.") : s("Payée par un associé, la facture reste due au fournisseur jusqu'au paiement. Gardez la première ligne au compte 401 du fournisseur, sans autre payeur."),
			'Operation::paidAt.associateAccount' => fn(bool $credit) => $credit ? s("Ce compte courant n'est pas au plan de l'exercice où le fournisseur a remboursé l'associé. Choisissez « Un associé », puis son nom.") : s("Ce compte courant n'est pas au plan de l'exercice où l'associé a payé. Choisissez « Un associé », puis son nom."),
			'Operation::proof.notWritable' => s("Ce justificatif a déjà été pris en compte en comptabilité."),

			'Operation::paymentMethod.empty' => s("Le mode de paiement est nécessaire."),
			'Operation::paymentMethod.check' => s("Choisissez un mode de paiement dans la liste."),

			'JournalCode::name.check' => s("Donnez un nom au journal."),
			'JournalCode::code.check' => s("Le code d'un journal compte de 2 à 4 caractères."),
			'JournalCode::name.fec' => s("Le libellé ne peut pas contenir de barre verticale |, de tabulation ni de retour à la ligne, qui couperaient les zones du fichier des écritures comptables."),
			'JournalCode::code.fec' => s("Le code ne peut pas contenir de barre verticale |, de tabulation ni de retour à la ligne, qui couperaient les zones du fichier des écritures comptables."),
			'JournalCode::code.duplicate' => s("Ce code est déjà celui d'un autre journal."),
			'JournalCode::isReversable.custom' => s("Seul un journal que vous avez créé peut changer de réglage d'extourne."),
			'JournalCode::isBilan.custom' => s("Seul un journal que vous avez créé peut changer de réglage de bilan."),

			'Pattern::name.check' => s("Donnez un nom à cette trame."),
			'Pattern::status.check' => s("Cette trame ne peut être qu'activée ou désactivée."),
			'Pattern::thirdParty.check' => s("Choisissez des tiers proposés."),
			'Pattern::thirdPartiesList.unknown' => s("Un des tiers choisis n'existe pas ou a été supprimé."),
			'Pattern::thirdParty.tooMany' => s("Une trame ne peut pas porter plus de {max} tiers. Au-delà, c'est le compte qui rassemble, pas la trame.", $options),
			'Pattern::privateShare.check' => s("La part privée doit être un pourcentage compris entre 0,01 et 100."),
			'Pattern::privateAccountNumber.check' => s("Choisissez un compte proposé pour la part privée."),
			'Pattern::privateAccountNumber.missing' => s("Indiquez le compte qui reçoit la part privée, ou laissez la part vide."),
			'Pattern::privateAccountNumber.unexpected' => s("Indiquez la part privée à envoyer sur ce compte, ou effacez le compte."),
			'Pattern::privateAccountLabel.check' => s("Choisissez un numéro de compte proposé pour la part privée."),
			'Pattern::privateAccountNumber.notExists' => s("Le compte de la part privée n'existe pas dans le plan comptable."),
			'Pattern::privateAccountLabel.inconsistency' => s("Choisissez un numéro de compte proposé pour la part privée, qui descende du compte choisi."),
			'Pattern::linesOverCovered' => s("Les écritures de cette trame ventilent plus que le montant. « Tout le montant » ne se partage pas : employez des parts, ou une seule écriture qui prend ce qui reste à ventiler."),
			'Pattern::linesEmpty' => s("Une trame porte au moins une écriture. Ajoutez-en une avant d'enregistrer."),
			'Pattern::linesDuplicate' => s("La même écriture a été envoyée deux fois. Rechargez la page et recommencez."),
			'Pattern::linesSeveralRemaining' => s("Une seule écriture peut prendre ce qui reste à ventiler : deux se disputeraient le même montant."),
			'Pattern::linesNotCovered' => s("Les écritures de cette trame ne couvrent que {percentage} % du montant. Ajoutez une écriture qui prend tout le montant, ou ce qui reste à ventiler, ou complétez les parts jusqu'à 100 %.", $options),
			'Pattern::linesFixedNotCovered' => s("Un montant précis se retire du montant d'entrée, il ne le couvre pas. Ajoutez une écriture qui prend tout le montant, ou ce qui reste à ventiler."),
			'Pattern::patternRequiresAmount' => s("Renseignez le montant de l'écriture #1 : c'est lui que la trame ventile."),
			'Pattern::patternRequiresDate' => s("Renseignez la date de l'écriture #1 : la trame la reporte sur les écritures qu'elle ajoute."),
			'Pattern::patternRequiresBoth' => s("Renseignez la date et le montant de l'écriture #1 avant de choisir une trame."),
			'Pattern::patternInactive' => s("Cette trame a été désactivée : elle ne s'applique plus. Réactivez-la depuis vos trames pour vous en servir."),
			'Pattern::patternEmpty' => s("Cette trame ne contient aucune ligne. Complétez-la depuis vos trames pour vous en servir."),
			'Pattern::patternMissingAccount' => s("Un des comptes de cette trame n'existe pas dans le plan comptable de cet exercice. Corrigez la trame pour vous en servir."),
			'Pattern::patternProofWritten' => s("Une écriture a déjà été enregistrée avec ce justificatif, la trame ne s'y applique pas."),
			'Pattern::patternProofUnreliable' => s("Les montants lus sur ce justificatif ne tombent pas juste. Corrigez-les sur sa fiche avant de choisir une trame."),
			'Pattern::patternSeveralRates' => s("Cette trame répartit le montant entre plusieurs comptes. Elle ne s'applique pas à un justificatif qui contient deux taux de TVA."),
			'Pattern::patternAutoLiquidation' => s("Cette trame répartit le montant entre plusieurs comptes. Elle ne s'applique pas à un justificatif autoliquidé."),
			'Pattern::patternAutoLiquidationCoefficient' => s("Cette trame ne déduit qu'une partie de la TVA. Elle ne s'applique pas à un justificatif autoliquidé, dont la TVA se déduit en entier."),
			'Pattern::patternWithoutVat' => s("Cette trame enregistre l'achat sans TVA, alors que le justificatif en porte. Choisissez une autre trame ou saisissez les comptes."),
			'Pattern::patternVatGap' => s("Avec cette trame, la TVA serait de {vat} au lieu des {read} du justificatif. Elle n'est pas appliquée, choisissez une autre trame ou saisissez les comptes.", [
				'vat' => \util\TextUi::money($options['vat'] ?? 0),
				'read' => \util\TextUi::money($options['read'] ?? 0),
			]),
			'Pattern::patternVatGapUnsolved' => s("La TVA des écritures est de {vat}, elle doit être de {expected} pour ce justificatif. Corrigez la TVA d'une colonne avant d'enregistrer.", [
				'vat' => \util\TextUi::money($options['vat'] ?? 0),
				'expected' => \util\TextUi::money($options['expected'] ?? 0),
			]),
			'Pattern::patternOverflow' => \journal\PatternUi::getOverflow([
				'fixed' => $options['fixed'] ?? 0,
				'amount' => $options['amount'] ?? 0,
			]),

			'PatternLine::accountNumber.check' => s("Choisissez un compte proposé pour chaque écriture."),
			'PatternLine::accountNumber.notExists' => s("Un des comptes choisis n'existe pas dans le plan comptable."),
			'PatternLine::accountLabel.check' => s("Choisissez un numéro de compte proposé pour chaque écriture."),
			'PatternLine::accountLabel.inconsistency' => s("Le numéro de compte doit descendre du compte choisi sur la même écriture."),
			'PatternLine::description.check' => s("Le libellé d'une écriture ne peut pas être vide."),
			'PatternLine::type.check' => s("Indiquez si chaque écriture est un débit ou un crédit."),
			'PatternLine::amountMode.check' => s("Choisissez ce que chaque écriture prend du montant."),
			'PatternLine::amountMode.severalVatComplements' => s("Une trame ne porte qu'un seul complément de TVA : il reprend la part non déduite de toute la trame."),
			'PatternLine::amountMode.noVatAtAll' => s("Votre structure n'est pas assujettie à la TVA sur cet exercice : une écriture ne peut pas en compléter la part non déduite."),
			'PatternLine::amountMode.noVatToComplete' => s("Chaque complément de TVA répond à une écriture qui déduit sa TVA partiellement. Cette trame en compte plus que d'écritures à compléter."),
			'PatternLine::vatRule.check' => s("Choisissez une règle de TVA proposée."),
			'PatternLine::vatRule.unexpected' => s("Une écriture de complément de TVA ne porte pas de règle de TVA : elle reprend la part non déduite de l'écriture qu'elle complète."),
			'Pattern::privateShareWithAutoLiquidation' => s("Une trame ne peut pas combiner une part privée et une écriture en TVA autoliquidée : la TVA due porterait alors sur la seule part professionnelle, alors qu'elle est due sur la totalité de l'acquisition."),
			'PatternLine::vatRule.needsFullVat' => s("Une écriture en TVA autoliquidée déduit la totalité de sa TVA : la TVA due et la TVA déductible portent le même montant, et {siteName} ne sait pas les séparer. Indiquez 100 % de TVA déductible."),
			'PatternLine::vatRule.needsVat' => s("Une écriture en TVA autoliquidée doit indiquer sa part de TVA déductible, sinon aucune TVA ne serait calculée."),
			'PatternLine::vatRule.exemptWithVat' => s("Cette écriture porte de la TVA sous une règle qui n'en admet pas (« {value} »). Choisissez une règle qui la déduit ou la collecte, ou effacez le taux et la part déduite.", ['value' => \journal\OperationUi::p('vatRule')->values[$options[0]] ?? $options[0]]),
			'PatternLine::vatCoefficient.missingVatComplement' => s("Une écriture ne déduit qu'une partie de sa TVA. Ajoutez une écriture « complément de TVA » pour recevoir la part non déduite, sinon elle ne serait imputée nulle part."),
			'PatternLine::amountValue.check' => s("La part doit être un pourcentage compris entre 0,01 et 100."),
			'PatternLine::amountValue.missing' => s("Indiquez la part du montant d'entrée que prend cette écriture."),
			'PatternLine::amountValue.unexpected' => s("La part ne se renseigne que pour une écriture qui prend une part du montant d'entrée."),
			'PatternLine::amountFixed.check' => s("Le montant doit être supérieur à zéro."),
			'PatternLine::amountFixed.missing' => s("Indiquez le montant hors taxes que prend cette écriture."),
			'PatternLine::amountFixed.unexpected' => s("Le montant ne se renseigne que pour une écriture qui prend un montant précis."),
			'PatternLine::vatRate.notAllowed' => s("Ce compte ne porte pas de TVA : laissez le taux et la part déduite vides."),
			'PatternLine::vatCoefficient.notAllowed' => s("Ce compte ne porte pas de TVA : laissez le taux et la part déduite vides."),
			'PatternLine::vatRate.unexpected' => s("Un complément de TVA se calcule sur la TVA des autres écritures : il ne porte pas de taux."),
			'PatternLine::vatCoefficient.unexpected' => s("Un complément de TVA se calcule sur la TVA des autres écritures : il ne porte pas de part déduite."),
			'PatternLine::vatRate.missing' => s("Cette écriture déduit une part de sa TVA, mais rien ne dit à quel taux : son compte n'en fournit aucun. Indiquez le taux de TVA."),
			'PatternLine::vatRate.check' => s("Le taux de TVA doit être un pourcentage compris entre 0 et 100."),
			'PatternLine::vatCoefficient.check' => s("La part de TVA déduite doit être un pourcentage compris entre 0 et 100."),
			'PatternLine::vatCoefficient.missing' => s("Indiquez la part de TVA réellement déduite, ou laissez le taux de TVA vide si cette écriture n'en porte pas."),

			'Operation::cashflow.unbalanced' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Le total des écritures saisies ne correspond pas au montant de l'opération bancaire. Vérifiez les montants, le sens entrée / sortie et la TVA.") :
				s("Le total des écritures saisies ne correspond pas au montant de l'opération bancaire. Vérifiez les montants, le sens débit / crédit et la TVA."),
			'Operation::cash.unbalanced' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Le total des écritures saisies ne correspond pas au montant de l'opération de caisse. Vérifiez les montants, le sens entrée / sortie et la TVA.") :
				s("Le total des écritures saisies ne correspond pas au montant de l'opération de caisse. Vérifiez les montants, le sens débit / crédit et la TVA."),

			'Operation::description.check' => s("Veuillez saisir un libellé"),

			'Operation::journalCode.check' => s("Veuillez choisir un journal"),
			'Operation::journalCode.register' => s("Vous ne pouvez pas sortir d'un journal de bilan le report à nouveau du compte d'un cahier de caisse."),

			'Operation::document.check' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Saisissez un n° de facture ou de ticket valide") :
				s("Veuillez saisir une pièce comptable valide"),
			'Operation::documentDate.check' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Saisissez une date de facture ou de ticket valide") :
				s("Veuillez saisir une date de pièce comptable valide"),
			'Operation::thirdParty.check' => s("Veuillez choisir un tiers"),

			'Operation::removeLinkedToAsset' => s("Une des écritures que vous retirez est rattachée à une immobilisation. Modifiez-la si besoin, mais pour la supprimer, supprimez le groupe d'écritures entier."),
			'Operation::removeLinkedToCashflow' => s("Une des écritures que vous retirez est rattachée à une opération bancaire. Dissociez d'abord le rattachement depuis les opérations bancaires."),
			'Operation::removeLinkedToDeferral' => s("Une des écritures que vous retirez porte une charge ou un produit constaté d'avance. Supprimez d'abord le report depuis l'écran de clôture."),

			'Operation::deleteLinkedToAsset' => fn(array $assets, bool $acceptUnattach) => OperationUi::getAssetAcquisitionRefusal($assets, $acceptUnattach),
			'Operation::deleteAdvanceTakenOver' => fn(array $documents) => p("La pièce de {documents} reprend cet acompte. Supprimez d'abord ses écritures, puis celles de l'acompte.", "Les pièces de {documents} reprennent cet acompte. Supprimez d'abord leurs écritures, puis celles de l'acompte.", count($documents), ['documents' => implode(', ', $documents)]),

			'Operation::notUpdatable' => s("Ces écritures ne peuvent plus être modifiées. Elles ont peut-être été validées ou rattachées à une déclaration de TVA depuis l'ouverture du formulaire."),
			'Operation::sharedBetweenCashflowsNotUpdatable' => s("Ces écritures sont réglées par plusieurs opérations bancaires et ne peuvent pas être modifiées. Dissociez d'abord les rattachements depuis les opérations bancaires."),

			'Operation::cashflow.notWaiting' => s("Les écritures comptables ont déjà été créées pour cette opération bancaire."),
			'Operation::cashflowRequiredForAttach' => s("Veuillez choisir une opération bancaire"),
			'Operation::operationsRequiredForAttach' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Choisissez une écriture") :
				s("Veuillez choisir une écriture comptable"),
			'Operation::thirdPartyRequiredForAttach' => s("Veuillez choisir un tiers"),

			'Operation::thirdParty.unknown' => s("Choisissez un tiers pour ce paiement."),
			'Operation::amount.empty' => s("Indiquez un montant."),
			'Operation::amount.negative' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Le montant doit être positif. Choisissez entrée ou sortie pour modifier le sens de l'écriture.") :
				s("Le montant doit être positif. Utilisez le type débit / crédit pour modifier le sens de l'écriture."),
			'Operation::date.expense' => fn(array $assets) => p("{assets} est sorti avant cette date, et des frais de la ligne lui sont imputés. Retirez-les depuis la fiche du bien avant de redater l'écriture.", "{assets} sont sortis avant cette date, et des frais de la ligne leur sont imputés. Retirez-les depuis la fiche des biens avant de redater l'écriture.", count($assets), ['assets' => implode(', ', array_map(encode(...), $assets))]),
			'Operation::expense.shared' => fn(array $assets) => p("Des frais de cette ligne ont été imputés à {assets} depuis l'ouverture du formulaire. Rechargez la page avant d'enregistrer.", "Des frais de cette ligne ont été imputés à {assets} depuis l'ouverture du formulaire. Rechargez la page avant d'enregistrer.", count($assets), ['assets' => implode(', ', array_map(encode(...), $assets))]),
			'Operation::amount.expense' => fn(array $assets) => p("Les frais imputés à {assets} dépassent le nouveau montant de la ligne. Réduisez-les depuis la fiche du bien avant de corriger l'écriture.", "Les frais imputés à {assets} dépassent le nouveau montant de la ligne. Réduisez-les depuis la fiche des biens avant de corriger l'écriture.", count($assets), ['assets' => implode(', ', array_map(encode(...), $assets))]),

			'Operation::cashLedger.gone' => s("Votre cahier et votre comptabilité ne montrent plus cet écart. Rouvrez « Corriger » depuis la page du cahier."),
			'Operation::cashLedger.amount' => s("Saisissez sur le compte du cahier le montant de l'écart, ni plus ni moins."),
			'Operation::cashLedger.register' => s("Vous ne pouvez pas utiliser ici le compte d'un autre cahier de caisse."),

			'Operation::date.check' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("La date doit correspondre à l'année actuellement ouverte.") :
				s("La date doit correspondre à l'exercice comptable actuellement ouvert."),
			'Operation::date.financialYear' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("La date doit correspondre à une année ouverte.") :
				s("La date doit correspondre à un exercice comptable ouvert."),
			'Operation::date.severalFinancialYears' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Toutes les lignes d'une même écriture doivent être datées de la même année.") :
				s("Toutes les lignes d'une même écriture doivent être datées du même exercice comptable."),
			'Operation::account.check' => s("N'oubliez pas de choisir un numéro de compte !"),
			'Operation::account.notExists' => s("Le compte n'existe pas"),
			'Operation::accountLabel.register' => fn(\journal\Operation $e, string $accountLabel) => \cash\RegisterUi::getAccountHeld($e['eRegisterHolder'], $accountLabel).' '.s("Passez par votre cahier de caisse pour créer cette opération."),
			'Operation::accountLabel.registerOpening' => fn(\journal\Operation $e, string $accountLabel) => \cash\RegisterUi::getAccountHeld($e['eRegisterHolder'], $accountLabel).' '.s("Les à-nouveaux de cet exercice viennent de l'exercice précédent. Si le solde initial de votre cahier est faux, corrigez-le depuis le cahier. Si ces espèces manquent à l'exercice précédent, corrigez cette erreur dans l'exercice en cours, ou dans le précédent s'il est encore ouvert."),
			'Operation::accountLabel.inconsistency' => s("Le numéro de compte doit commencer par les mêmes chiffres que le compte."),
			'Operation::accountLabel.format' => s("Le numéro de compte doit être composé exactement de 8 chiffres."),

			'Operation::document.empty' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Le n° de facture ou de ticket est nécessaire pour enregistrer le document dans votre espace de stockage.") :
				s("Le nom de la pièce comptable est nécessaire pour enregistrer le document dans votre espace de stockage."),
			'Operation::attach.check' => s("Il n'y a pas d'opération à rattacher ?"),

			'Operation::FinancialYear.notUpdatable' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Il n'est plus possible d'écrire dans cette année.") :
				s("Il n'est plus possible d'écrire dans cet exercice comptable."),

			'Operation::lettering.alone' => s("Un lettrage réunit au moins deux écritures."),
			'Operation::lettering.scope' => s("Ces écritures ne peuvent plus être lettrées ou délettrées ensemble : l'une d'elles a changé depuis l'affichage. Rechargez la page et recommencez."),
			'Operation::lettering.accounts' => s("Un lettrage réunit les écritures d'un seul compte."),
			'Operation::lettering.unchanged' => s("Ces écritures sont déjà lettrées partiellement ensemble."),

			'Operation::selectedJournalCodeInconsistency' => s("Un problème technique est survenu avec le journal choisi. Veuillez rafraîchir la page et recommencer."),

			'Operation::typeProduitCharge.inconsistent' => s("Il n'est pas possible d'avoir en même temps une écriture de charge et une écriture de produit. Réalisez deux écritures séparément."),
			'Operation::thirdPartys.inconsistent' => s("Il n'est pas possible de créer des écritures pour plusieurs tiers différents, réalisez des écritures séparément par tiers."),

			'Operation::vatRuleNoWithVatValue.inconsistency' => (empty($options[0]) ? s("L'une des écritures a de la TVA indiquée : choisissez une règle de TVA !") : s("L'une des écritures a de la TVA indiquée malgré une règle de TVA \"{value}\"", OperationUi::p('vatRule')->values[$options[0]])),
			'Operation::vatRate.max' => s("Le taux de TVA ne peut pas dépasser {value}.", s("{value} %", \util\TextUi::number(\product\ProductSetting::getVatRateMax(\structure\Structure::getConnected()), NULL))),
			'Operation::vatStd.unknown' => s("Veuillez préciser le type de règle de TVA : collectée ou déductible. Le type de compte choisi ne permet pas une déduction automatique type de la règle."),

			'Operation::document.prepare' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Le n° de facture ou de ticket est obligatoire.") :
				s("La pièce comptable est obligatoire."),

			'Operation::validate.missingDocument' => \structure\Structure::getConnected()->acceptProof()
				? s("Une écriture sans pièce comptable ni justificatif ne peut pas être validée.<br /><link>Retrouver mes écritures sans pièce comptable ni justificatif</link>", ['link' => '<a class="btn btn-transparent" href="'.\structure\StructureUi::urlFinancialYear(eStructure: \structure\Structure::getConnected()).'/journal/livre-journal?hasDocument=0">'])
				: s("La pièce comptable des écritures est obligatoire pour valider les écritures<br /><link>Retrouver mes écritures sans pièce comptable</link>", ['link' => '<a class="btn btn-transparent" href="'.\structure\StructureUi::urlFinancialYear(eStructure: \structure\Structure::getConnected()).'/journal/livre-journal?hasDocument=0">']),

			'OperationAsset::asset.empty' => s("Veuillez choisir une immobilisation"),
			'OperationAsset::asset.check' => s("Veuillez choisir une immobilisation"),
			'OperationAsset::asset.canAttach' => s("Une immobilisation amortie, cédée ou mise au rebut ne reçoit plus de dépense complémentaire."),
			'OperationAsset::mode.check' => s("Veuillez choisir le type de rattachement"),
			'OperationAsset::operation.empty' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Choisissez une écriture") :
				s("Veuillez choisir une écriture comptable"),
			'OperationAsset::operation.noAmountLeft' => s("Il n'est plus possible de ventiler cette écriture comptable"),
			'OperationAsset::operation.cashReceipts' => s("Au livre des recettes, seuls l'achat du bien, à son compte d'immobilisation, et le produit de sa cession, au compte {value} ou {financial}, se rattachent à une immobilisation.", ['value' => \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS, 'financial' => \account\AccountSetting::PRODUCT_FINANCIAL_ASSET_VALUE_CLASS]),
			'OperationAsset::operation.alreadySold' => s("La vente de cette immobilisation est déjà enregistrée au journal."),
			'OperationAsset::operation.saleOnDelivery' => s("La TVA de cette vente est due à sa date de cession, enregistrez la vente depuis la fiche de l'immobilisation."),
			'OperationAsset::asset.noAmountLeft' => s("Il n'est plus possible de ventiler cette immobilisation"),
			'OperationAsset::amount.check', 'OperationAsset::amount.remaining' => s("Indiquez un montant à rattacher, au plus ce qui reste à ventiler"),
			'OperationAsset::amount.twin' => s("Cette écriture est déjà comprise dans la valeur de l'immobilisation. Rattachez-la comme justification."),

			default => null

		};

	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Operation::created' => s("L'écriture a bien été enregistrée."),
			'Operation::createdCashLedger' => s("L'écriture est dans votre livre-journal, modifiable jusqu'à sa validation."),
			'Operation::createdCreateAsset' => s("L'écriture a bien été enregistrée, et sa fiche d'immobilisation reste à créer ou à rattacher depuis sa ligne."),
			'Operation::createdSeveral' => s("Les écritures ont bien été enregistrées."),
			'Operation::createdSeveralCreateAsset' => s("Les écritures ont bien été enregistrées, et chaque fiche d'immobilisation reste à créer ou à rattacher depuis sa ligne."),
			'Operation::update' => s("L'écriture a bien été modifiée."),
			'Operation::updated' => s("L'écriture a bien été modifiée."),
			'Operation::updatedSeveral' => s("Les écritures ont bien été modifiées."),
			'Operation::updatedCreateAsset' => s("L'écriture a bien été modifiée, et sa fiche d'immobilisation reste à créer ou à rattacher depuis sa ligne."),
			'Operation::updatedSeveralCreateAsset' => s("Les écritures ont bien été modifiées, et chaque fiche d'immobilisation reste à créer ou à rattacher depuis sa ligne."),
			'Operation::deleted' => s("L'écriture a bien été supprimée."),
			'Operation::lettered' => s("Les écritures ont bien été lettrées."),
			'Operation::letteredPartially' => s("Les écritures ont bien été lettrées partiellement."),
			'Operation::unlettered' => s("Les écritures ont bien été délettrées."),
			'Operations::attached' => s("Les écritures ont bien été rattachées."),
			'Operation::attached' => s("L'écriture a bien été rattachée."),
			'Operation::attachedMultiple' => s("L'écriture a bien été rattachée aux opérations bancaires sélectionnées."),

			'Operations::updated' => s("Les opérations ont été modifiées."),
			'Operation::groups.validated' => s("Les groupes d'opérations ont bien été validés."),
			'Operation::group.validated' => s("Le groupe d'opérations a bien été validé."),

			'Declaration:created' => s("La déclaration de TVA a bien été créée."),

			'Deferral::operation.check', 'Deferral::operation.deferrable' => s("Choisissez une écriture de charge ou de produit de l'exercice."),
			'Deferral::startDate.check' => s("Indiquez le début de la période."),
			'Deferral::endDate.check' => s("Indiquez la fin de la période."),
			'Deferral::endDate.valid' => s("La période doit finir après la clôture de l'exercice."),
			'Deferral::endDate.after' => s("La période doit finir après son début."),
			'Deferral::amount.check' => s("Indiquez la part à reporter."),
			'Deferral::amount.operation' => s("La part à reporter ne peut pas dépasser le montant de l'écriture."),
			'Deferral::financialYear.check' => s("L'exercice n'accepte plus d'écriture."),

			'Stock::created' => s("Le stock a bien été enregistré."),
			'Stock::deleted' => s("Le stock a bien été supprimé."),
			'Stock::set' => s("Le stock a bien été enregistré pour cet exercice fiscal."),
			'Stock::reset' => s("Le stock a bien été enregistré à 0 à la fin de cet exercice fiscal."),
			'Stock::renew' => s("Le stock a bien été enregistré identique à l'exercice précédent pour cet exercice fiscal."),

			'Pattern::createdFromOperations' => s("La trame a bien été créée."),
			'Pattern::updated' => s("La trame a bien été modifiée."),
			'Pattern::deleted' => s("La trame a bien été supprimée. Les écritures déjà enregistrées n'ont pas changé."),

			'JournalCode::created' => s("Le journal a bien été créé."),
			'JournalCode::deleted' => s("Le journal a bien été supprimé."),
			'JournalCode::accountsUpdated' => s("Les numéros de compte de ce journal ont bien été modifiés."),

			default => null

		};


	}

}
?>
