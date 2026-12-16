<?php
namespace bank;

Class AlertUi {

	public static function getError(string $fqn): mixed {

		// Ces refus parlent de l'année que l'écran affiche : la tenue se lit sur l'année que
		// StructureLib::load() pose sur la structure connectée.
		return match($fqn) {

			'Annotation::text.empty' => s("Veuillez saisir votre annotation"),
			'Annotation::text.check' => s("Une annotation compte au plus {value} caractères.", \util\TextUi::number(\bank\Annotation::model()->getPropertyRange('text')[1])),

			'BankAccount::description.check' => s("Veuillez donner un nom à votre compte bancaire."),
			'BankAccount::description.duplicate' => s("Ce nom a déjà été donné à un compte bancaire, choisissez-en un autre ?"),
			'BankAccount::importRejected' => s("Le compte bancaire est créé, mais le fichier joint n'a pas pu être importé. Importez de nouveau un relevé OFX ou PDF depuis cette page."),
			'BankAccount::status.transition' => s("Ce compte bancaire ne peut pas être désactivé ou réactivé."),
			'BankAccount::iban.empty' => s("Indiquez l'IBAN du compte"),
			'BankAccount::iban.check' => s("IBAN incomplet"),
			'BankAccount::iban.checksum' => s("IBAN incorrect, vérifiez sa saisie"),
			'BankAccount::iban.duplicate' => s("Cet IBAN est déjà celui d'un autre compte bancaire."),
			'BankAccount::bic.check' => s("BIC incorrect, il compte 8 ou 11 lettres et chiffres"),
			'BankAccount::bic.required' => s("Indiquez le BIC du compte"),
			'BankAccount::paymentConfirmed.required' => s("Cochez la case pour confirmer la déclaration du compte aux impôts et le mandat remis à votre banque."),
			'BankAccount::accountNumber.checkIsBank' => s("Ce numéro de compte ne correspond pas à la banque. Le numéro doit commencer par {value}.", '<b>'.\account\AccountSetting::BANK_ACCOUNT_CLASS.'</b>'),
			'BankAccount::accountNumber.exists' => s("Aucun numéro de compte correspondant n'existe dans votre plan comptable, <link>créez-le</link> ou choisissez-en un autre !", ['link' => '<a href="'.\structure\StructureUi::urlFinancialYear().'/account:create" target="_blank">']),
			'BankAccount::accountNumber.generic' => s("Choisissez un sous-compte propre à ce compte bancaire, par exemple {value}.", '<b>'.\account\AccountSetting::DEFAULT_BANK_ACCOUNT_LABEL.'1</b>'),
			'BankAccount::accountNumber.taken' => s("Ce numéro de compte comptable est déjà celui d'un autre compte bancaire, ou il en est une subdivision. Choisissez-en un autre."),
			'BankAccount::accountNumber.linked' => s("Des écritures de ce compte bancaire sont validées, il n'est plus possible de modifier son numéro de compte comptable."),

			'Cashflow::allocate.noOperation' => s("Aucune opération n'a pu être enregistrée."),
			'Cashflow::allocate.supplierDebt' => s("Il n'y a aucune facture ni dette à solder par ce règlement. Enregistrez d'abord la facture ou la dette à solder."),
			'Cashflow::missingTreatment.check' => s("Choisissez comment passer cette dépense sans justificatif."),
			'Cashflow::missingTreatment.vat' => s("Une charge sans justificatif se passe sans TVA déduite."),
			'Cashflow::allocateGroup.tooSmall' => s("Sélectionnez au moins deux opérations bancaires à regrouper dans une même écriture."),
			'Cashflow::allocateGroup.paymentMethod' => s("Veuillez sélectionner un moyen de paiement."),
			'Cashflow::allocateGroup.unbalanced' => s("Le total de vos écritures doit être égal au total des opérations bancaires regroupées."),
			'Cashflow::status.restored' => s("Une opération restaurée revient en attente d'écriture."),
			'Cashflow::suggestedMethod.check', 'Cashflow::suggestedMethod.owned' => s("Choisissez un moyen de paiement dans la liste."),
			'Cashflow::internal' => s("Une erreur interne est survenue."),
			'Cashflow::similarUnavailable' => s("Cette opération a changé depuis l'ouverture de la liste et ne peut plus servir de point de départ. Choisissez-en une autre ou une trame."),
			'Cashflow::deallocateLocked' => s("Ces écritures ne peuvent plus être modifiées, ni dissociées de l'opération bancaire. Passez la correction dans une nouvelle écriture."),
			'Cashflow::noSelectedOperation' => s("Sélectionnez au moins une écriture à rattacher."),
			'Cashflow::thirdPartyRequiredForAttach' => s("Indiquez le tiers lié à cette opération."),
			'Cashflow::operationsRequiredForAttach' => s("Sélectionnez au moins une écriture."),
			'Cashflow::operationsRegisterForAttach' => fn(\cash\Register $eRegister, \journal\Operation $eOperation) => \cash\RegisterUi::getAccountHeld($eRegister, $eOperation['accountLabel']).' '.s("L'écriture du {value} ne peut donc pas être rattachée à une opération bancaire.", \util\DateUi::numeric($eOperation['date'])),
			'Cashflow::operationsFinancialYearForAttach' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Les écritures à rattacher doivent appartenir à l'année de l'opération bancaire.") :
				s("Les écritures à rattacher doivent appartenir à l'exercice de l'opération bancaire."),
			'Cashflow::operationsClosedForAttach' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Ces écritures appartiennent à une année clôturée et ne peuvent plus être rattachées à une opération bancaire.") :
				s("Ces écritures appartiennent à un exercice clôturé et ne peuvent plus être rattachées à une opération bancaire."),
			'Cashflow::register.check' => s("Sélectionnez un cahier de caisse dans la liste."),
			'Cashflow::proofStatus.check' => s("Choisissez si un justificatif manque ou n'est pas requis."),
			'Cashflow::proofStatus.justified' => s("Cette opération bancaire porte déjà un justificatif."),
			'Cashflow::proofReason.check', 'Cashflow::proofReason.required' => s("Choisissez un motif."),
			'Cashflow::proofReasonText.check' => s("La raison est trop longue."),
			'Cashflow::proofReasonText.required' => s("Indiquez pourquoi le justificatif manque."),

			'EmptyPeriod::endDate.gap' => s("Cette période ne correspond plus à une période sans import du compte. Rechargez la page pour voir les périodes à jour."),

			'Import::ofxFormat' => s("Votre fichier ne semble pas être au format OFX."),
			'Import::ofxMissing' => s("Aucun fichier n'a été reçu, veuillez sélectionner un fichier OFX."),
			'Import::ofxSeveralBankId' => s("Le fichier à importer provient de plusieurs banques différentes, veuillez en importer un avec une seule banque d'origine."),
			'Import::ofxSeveralAccountId' => s("Le fichier à importer contient plusieurs comptes bancaires différents, veuillez en importer un avec des opérations provenant d'un seul compte bancaire."),
			'Import::ofxSize' => s("Votre import ne peut pas excéder 1 Mo, merci de réduire la taille de votre fichier."),
			'Import::ofxDate' => s("Aucune date lisible dans ce fichier, il ne peut pas être importé. Si vous l'avez obtenu en convertissant un relevé PDF, demandez plutôt un fichier OFX à votre banque."),
			'Import::pdfFormat' => fn(string $filename) => s("Le fichier <i>{name}</i> n'est ni un relevé PDF ni un fichier OFX.", ['name' => encode($filename)]),
			'Import::pdfSize' => fn(int|string $size) => s("{size}, au-delà de {max}", ['size' => \util\TextUi::size($size), 'max' => \util\TextUi::size(\bank\BankSetting::IMPORT_PDF_SIZE_MAX)]),
			'Import::pdfRealService' => fn(string $filename) => s("Une structure de formation n'importe que des fichiers OFX, <i>{name}</i> n'a donc pas été déposé.", ['name' => encode($filename)]),
			'Import::pdfTest' => fn(string $filename) => s("Une structure de test n'importe pas de relevé PDF, <i>{name}</i> n'a donc pas été déposé.", ['name' => encode($filename)]),
			'Import::pdfImported' => fn(string $filename) => s("Le relevé <i>{name}</i> est déjà déposé sur ce compte.", ['name' => encode($filename)]),
			'Import::pdfLocked' => fn(string $filename) => s("Le fichier <i>{name}</i> est protégé par un mot de passe.", ['name' => encode($filename)]),
			'Import::pdfSent' => fn(string $filename) => s("Le fichier <i>{name}</i> n'a pas pu être envoyé. Déposez-le de nouveau.", ['name' => encode($filename)]),
			'Import::pdfUnreadable' => fn(string $filename) => s("Le fichier <i>{name}</i> n'a pas pu être lu. Téléchargez de nouveau le relevé depuis votre banque, il est peut-être incomplet.", ['name' => encode($filename)]),
			'Import::pdfPages' => fn(string $filename) => s("Le fichier <i>{name}</i> dépasse {value} pages.", ['name' => encode($filename), 'value' => \bank\BankSetting::IMPORT_PDF_PAGES_MAX]),
			'Import::pdfFiles' => fn(string $filename) => s("{value} relevés sont déjà en cours de lecture sur ce compte. Déposez <i>{name}</i> quand leur lecture sera finie.", ['name' => encode($filename), 'value' => \bank\BankSetting::IMPORT_PDF_FILES_MAX]),
			'Import::pdfBatch' => s("Déposez au plus {value} relevés PDF à la fois.", \bank\BankSetting::IMPORT_PDF_FILES_MAX),
			'Import::ofxBatch' => fn(string $filename) => s("Le fichier <i>{name}</i> est un fichier OFX, il se dépose seul. Déposez d'abord vos relevés PDF, puis le fichier OFX.", ['name' => encode($filename)]),
			'Import::ofxError' => s("Une erreur est survenue lors de l'import de votre fichier. Est-ce bien un fichier OFX ?"),
			'Import::ofxEmpty' => s("Ce fichier ne contient aucun mouvement. Vérifiez la période choisie lors du téléchargement dans votre banque."),
			'Import::nothingImported' => s("Aucun mouvement n'a été importé, n'avez-vous pas déjà importé ce fichier ?"),
			'Import::nothingImportedNoFinancialYear' => s("Aucun mouvement n'a été importé, avez-vous bien créé l'année de ces opérations bancaires ?"),
			'Import::account.check' => s("Choisissez un compte existant"),
			'Import::account.active' => s("Ce compte bancaire est désactivé, choisissez-en un autre."),
			'Import::bankAccountInconsistency' => s("Le numéro de compte détecté dans cet import ne correspond pas au numéro de compte habituel."),

			'Reconciliation::amount.check' => s("Indiquez un montant valide."),
			'Reconciliation::amount.positive' => s("Indiquez un montant supérieur à zéro."),
			'Reconciliation::amount.settles' => s("Ce règlement est plus élevé que ce qui reste à rapprocher sur l'opération bancaire. Rapprochez-le pour tout ce reste."),
			'Reconciliation::amount.overpaid' => s("Rapprochez la vente ou la facture pour ce qui lui reste, ou pour tout le montant de l'opération bancaire, qui la passe en trop-perçu."),
			'Reconciliation::amount.refund' => s("Le montant dépasse ce qui reste à rembourser au client ou ce qui reste à rapprocher sur l'opération bancaire."),
			'Reconciliation::amount.tooHigh' => s("Le montant ne peut pas excéder celui de la vente ou de la facture choisie."),
			'Reconciliation::creditNotes.check' => s("Un avoir coché ne peut pas être déduit de cette opération bancaire."),
			'Reconciliation::creditNotes.document' => s("Un avoir se déduit d'une vente ou d'une facture choisie dans « Rapprocher avec ... »."),
			'Reconciliation::others.check' => s("Une des lignes cochées ne peut pas être rapprochée de cette opération bancaire."),
			'Reconciliation::others.creditNotes' => s("Un avoir ne se déduit que d'une vente ou d'une facture cochée seule."),
			'Reconciliation::others.duplicate' => s("Le même document est coché deux fois."),
			'Reconciliation::others.compensation' => s("Un avoir ne se rapproche qu'avec une ligne cochée seule."),
			'Reconciliation::others.refund' => s("Cochez seule la vente ou la facture dont vous remboursez le trop-perçu."),
			'Reconciliation::others.whole' => s("Quand plusieurs lignes sont cochées, chacune est rapprochée pour tout ce qui lui reste."),
			'Reconciliation::others.tooHigh' => s("Les lignes cochées dépassent ce qui reste à rapprocher sur cette opération bancaire."),
			'Reconciliation::others.commission' => s("Le virement et la commission du justificatif d'achat rattaché ne font pas ce qui reste à payer sur la vente ou la facture choisie."),
			'Reconciliation::others.commissionPaymentEntered' => s("La vente ou la facture choisie porte déjà un règlement que rien n'a rapproché. La commission du justificatif d'achat rattaché ne peut être retenue que sur un règlement créé par le rapprochement."),
			'Reconciliation::others.commissionThirdParty' => s("Le justificatif d'achat rattaché à cette opération bancaire vient d'un autre tiers que le client de la vente ou de la facture choisie."),
			'Reconciliation::cashflow.check', 'Reconciliation::cashflow.exists' => s("L'opération bancaire à rapprocher est introuvable."),
			'Reconciliation::invoice.check', 'Reconciliation::invoice.source' => s("Veuillez choisir une facture à rapprocher."),
			'Reconciliation::invoicing.check', 'Reconciliation::invoicing.source' => s("Veuillez choisir une facture électronique à rapprocher."),
			'Reconciliation::sale.check', 'Reconciliation::sale.source' => s("Veuillez choisir une vente à rapprocher."),
			'Reconciliation::sale.passWallet' => s("Le client règle cet abonnement par sa cagnotte, à chaque livraison faite."),
			'Reconciliation::sale.direction', 'Reconciliation::invoice.direction', 'Reconciliation::invoicing.direction' => s("Ce document ne va pas dans le sens de cette opération bancaire : seul un avoir peut venir en déduction."),
			'Reconciliation::cashflow.stripe' => s("Rapprochez un versement Stripe depuis le cahier de caisse Stripe, pas depuis une vente ou une facture."),
			'Reconciliation::cashflow.accounted' => s("L'écriture de cette opération bancaire ne peut plus recevoir de facture électronique. Elle doit être modifiable, en trésorerie, couvrir toute l'opération et ne porter aucune dette fournisseur."),
			'Reconciliation::invoicing.accounted' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Cette facture électronique est déjà rapprochée ou dans le livre.") :
				s("Cette facture électronique est déjà rapprochée ou comptabilisée."),
			'Reconciliation::amount.accounted' => s("Cette facture électronique n'a ni règlement ni reste à payer du montant de l'opération bancaire."),
			'Reconciliation::payment.check', 'Reconciliation::payment.reconcilable' => s("Ce règlement ne peut pas être rapproché de cette opération bancaire."),
			'Reconciliation::paymentMethod.check', 'Reconciliation::paymentMethod.known' => s("Veuillez sélectionner un moyen de paiement."),
			'Reconciliation::paymentMethod.online' => s("Rapprochez un versement Stripe depuis le cahier de caisse Stripe, pas depuis une vente ou une facture."),
			'Reconciliation::source.check' => s("Veuillez sélectionner l'élément à rapprocher dans la liste."),
			'Reconciliation::cashflow.selected' => s("Cochez au moins une opération bancaire à rapprocher du règlement."),
			'Reconciliation::cashflow.reconcilable' => s("Une des opérations bancaires cochées ne peut pas être rapprochée de ce règlement."),
			'Reconciliation::cashflow.tooHigh' => s("Les opérations bancaires cochées dépassent le règlement."),
			'Reconciliation::cashflow.settled' => s("Les opérations bancaires plus anciennes soldent déjà le règlement, décochez la plus récente."),
			'Reconciliation::payment.split' => s("Ce règlement ne peut pas être rapproché de ces opérations bancaires."),

			'Statement::periodStart.check' => s("Indiquez la date de début"),
			'Statement::periodEnd.check' => s("Indiquez la date de fin"),
			'Statement::periodEnd.consistency' => s("La date de fin ne peut pas être antérieure à la date de début"),
			'Statement::periodEnd.tooMany' => s("Le relevé ne peut pas dépasser {value} opérations. Réduisez la période pour le télécharger.", \util\TextUi::number(\bank\BankSetting::STATEMENT_MAX)),

			'EnableBanking::notConfigured' => s("La connexion avec votre banque n'est pas configurée. Veuillez contacter le support."),
			'EnableBanking::jwtFailed' => s("La connexion avec votre banque a échoué. Veuillez contacter le support."),
			'EnableBanking::requestFailed' => s("La connexion avec votre banque a échoué. Vérifiez votre connexion et réessayez."),
			'EnableBanking::unauthorized' => s("L'accès à votre banque a été refusé. Veuillez reconnecter votre compte."),
			'EnableBanking::httpError' => s("Votre banque a retourné une erreur. Veuillez réessayer ultérieurement."),
			'EnableBanking::invalidJson' => s("Votre banque a retourné une erreur. Veuillez réessayer ultérieurement."),
			'EnableBanking::authorizationFailed' => s("L'autorisation d'accès à votre banque a échoué. Veuillez réessayer."),
			'EnableBanking::authorizationDenied' => s("La connexion avec votre banque n'a pas été autorisée. Vous pouvez la relancer depuis les paramétrages du compte."),
			'EnableBanking::authorizationUnavailable' => s("Votre banque ou notre partenaire bancaire n'a pas pu finaliser la connexion. Réessayez dans quelques minutes."),
			'EnableBanking::invalidState' => s("Le lien de connexion avec votre banque est invalide ou a expiré."),
			'EnableBanking::unknownStructure' => s("La structure associée à cette banque est introuvable."),
			'EnableBanking::unknownAccount' => s("Le compte bancaire associé à cette connexion est introuvable."),
			'EnableBanking::alreadyConnected' => s("Ce compte bancaire est déjà connecté sur {siteName}."),
			'EnableBanking::inactiveAccount' => s("Ce compte bancaire a été désactivé, il ne peut plus être connecté à votre banque."),
			'EnableBanking::noSessionId', 'EnableBanking::noValidUntil' => s("Impossible de se connecter avec votre banque. Veuillez réessayer."),
			'EnableBanking::noAccounts' => s("Aucun compte bancaire n'a été retourné par votre banque."),
			'EnableBanking::noMatchingAccount' => s("Aucun compte bancaire correspondant n'a pu être identifié. Veuillez réessayer."),
			'EnableBanking::connectionLost' => s("La connexion à votre compte bancaire a été perdue. Veuillez l'autoriser à nouveau depuis les paramétrages du compte."),
			'EnableBanking::notConnected' => s("Votre banque n'est pas connectée, veuillez le faire depuis les paramétrages du compte."),
			'BankAccount::aspspName.check', 'BankAccount::aspspName.known' => s("Veuillez sélectionner une banque dans la liste."),
			'BankAccount::aspspName.unknown' => s("Notre partenaire bancaire ne reconnaît plus cette banque. Sélectionnez-la de nouveau dans la liste, et contactez le support si le problème persiste."),
			'BankAccount::enableBankingImportFrom.check' => s("Veuillez indiquer la première date à partir de laquelle importer les opérations bancaires."),
			'BankAccount::enableBankingImportFrom.future' => s("L'import ne peut pas commencer à une date future."),
			'BankAccount::enableBankingImportFrom.overlap' => s("Vous ne pouvez pas choisir cette date car il y aurait des doublons compte tenu des imports déjà réalisés."),

			default => null,
		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Cashflow::allocated' => s("Les écritures ont bien été attribuées."),
			'Cashflow::allocatedGroup' => s("Les écritures ont bien été créées et rattachées à toutes les opérations bancaires sélectionnées."),
			'Cashflow::copied' => s("Les écritures ont bien été copiées à l'identique."),
			'Cashflow::cashCreated' => s("L'opération bancaire a bien été importée dans le cahier de caisse sélectionné."),
			'Cashflow::walletCreated' => s("L'opération bancaire a bien été ajoutée dans la cagnotte du client."),
			'Cashflow::deallocated.delete' => s("L'opération bancaire a bien été dissociée et les écritures supprimées."),
			'Cashflow::deallocated.dissociate' => s("L'opération bancaire a bien été dissociée des écritures."),
			'Cashflow::deleted' => s("L'opération bancaire a bien été supprimée."),
			'Cashflow::undeleted' => s("L'opération bancaire a bien été remise."),
			'Cashflow::attached' => s("L'opération bancaire a bien été rattachée !"),
			'Cashflow::proofNotRequired' => s("L'opération bancaire est marquée sans justificatif requis."),
			'Cashflow::proofMissing' => s("L'opération bancaire est marquée justificatif manquant."),
			'Cashflow::proofUnmarked' => s("La marque de l'opération bancaire est retirée."),

			'Import::full' => s("L'import de votre relevé bancaire a bien été effectué !"),
			'Import::partial' => s("L'import de votre relevé bancaire a bien été partiellement effectué, consultez l'import pour plus de détails."),
			'Import::deleted' => s("L'import a bien été supprimé."),
			'Import::createdAndAccountSelected' => s("L'import de votre relevé bancaire a bien été réalisé, et le compte bancaire paramétré."),

			'BankAccount::deleted' => s("Le compte bancaire et les opérations bancaires associées ont bien été supprimés."),
			'BankAccount::updated' => s("Le compte bancaire a bien été mis à jour."),
			'BankAccount::deactivated' => s("Le compte bancaire a bien été désactivé."),
			'BankAccount::reactivated' => s("Le compte bancaire a bien été réactivé."),
			'BankAccount::created' => s("Le compte bancaire a bien été créé."),
			'BankAccount::createdReading' => s("Le compte bancaire a bien été créé, et son relevé est en cours de lecture."),

			'Reconciliation::created' => s("Le rapprochement bancaire a bien été enregistré."),
			'Reconciliation::createdCommission' => s("Le rapprochement bancaire a bien été enregistré. Rattachez le justificatif de la commission pour solder la vente."),
			'Reconciliation::deleted' => s("Le rapprochement bancaire sélectionné a bien été annulé."),

			'Suggestion::calculated' => s("Les rapprochements bancaires de cette opération bancaire ont bien été calculés."),

			'EnableBanking::connected' => s("Votre compte bancaire est bien connecté."),
			'EnableBanking::stillConnected' => s("Votre banque répond de nouveau, vos opérations bancaires viennent d'être mises à jour."),
			'EnableBanking::refreshed' => s("Les opérations et le solde de votre compte bancaire ont été actualisés."),
			'EnableBanking::revoked' => s("L'accès à ce compte bancaire a bien été révoqué."),
			'EnableBanking::selectionFailed' => s("Le compte bancaire choisi n'a pas pu être connecté. Veuillez relancer la connexion depuis les paramétrages du compte."),

			default => null,

		};


	}

}

?>
