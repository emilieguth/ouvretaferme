<?php
namespace proof;

class AlertUi {

	public static function getError(string $fqn): mixed {

		return match($fqn) {

			'Proof::fileName.check' => s("Donnez un nom au fichier."),
			'Proof::name.check' => s("Le nom est trop long."),
			'Proof::attach.empty' => s("Cochez au moins une ligne à rapprocher."),
			'Proof::writingClosed' => s("Vous ne pouvez pas créer d'écritures depuis ce justificatif."),
			'Proof::thirdParty.check', 'Proof::thirdParty.unknown' => s("Ce tiers n'existe plus."),
			'Proof::date.check' => s("Indiquez une date valide."),
			'Proof::direction.check' => s("Indiquez s'il s'agit d'un achat ou d'une vente."),
			'Proof::number.check' => s("La référence est trop longue."),
			'Proof::siren.check' => s("Un SIREN compte 9 chiffres."),
			'Proof::siren.key' => s("Ce SIREN est incorrect."),
			'Proof::amount.check' => s("Indiquez un montant valide."),
			'Proof::currency.check' => s("Choisissez une devise."),
			'Proof::currency.code' => s("Choisissez une devise."),
			'Proof::vatByRate.cast' => s("Indiquez un taux et un montant de TVA."),
			'Proof::vatByRate.rates' => s("Indiquez un taux de TVA entre 0 et 100 % et un montant valide."),
			'Proof::vatByRate.duplicateRate' => s("Indiquez chaque taux une seule fois."),
			'Proof::vatByRate.vatOverAmount' => s("La TVA dépasse le montant TTC."),
			'Proof::amountDueForPayment.check' => s("Indiquez un montant versé valide."),
			'Proof::amountDueForPayment.payout' => s("Le montant versé doit être positif, sans dépasser le montant des paiements."),
			'Proof::amountDueForPayment.payslip' => s("Le net payé doit être positif, sans dépasser le salaire brut."),
			'Proof::dueDate.check' => s("Indiquez une date d'échéance valide."),
			'Proof::folder.check' => s("Choisissez un dossier."),
			'Proof::payer.check' => s("Dites qui a payé ce justificatif."),
			'Proof::payer.required' => s("Dites qui a payé ce justificatif."),
			'Proof::payer.depositor' => s("Seul un associé relié à son compte courant répond à cette question."),
			'Proof::folder.customFolderUnknown' => s("Ce dossier n'existe plus."),
			'Proof::delete.status' => s("Ce justificatif a déjà été supprimé."),
			'Proof::purge.status' => s("Ce justificatif n'est plus dans la corbeille."),
			'Proof::trialMax' => fn(int $max) => s("Votre essai comprend {value} justificatifs. Souscrivez à une offre pour en déposer d'autres.", $max),
			// Un déposant supprime ses dépôts sans pouvoir ni détacher ni retirer d'une demande : on ne lui prescrit pas ces gestes
			'Proof::delete.attached' => fn(bool $canWrite) => $canWrite ? s("Ce justificatif est rapproché, annulez le rapprochement avant de le supprimer.") : s("Ce justificatif a été rapproché, il ne peut plus être supprimé."),
			'Proof::delete.declared' => fn(bool $canWrite) => $canWrite ? s("Ce justificatif est rattaché à une demande de remboursement de TVA, retirez-le de la demande avant de le supprimer.") : s("Ce justificatif a été déclaré dans une demande de remboursement de TVA, il ne peut plus être supprimé."),
			'Proof::delete.documented' => s("Une écriture repose sur ce justificatif."),
			'Proof::delete.folder' => s("Ce justificatif a été rangé dans un dossier, il ne peut plus être supprimé."),
			'Proof::purge.documented' => s("Une écriture repose sur ce justificatif."),
			'Proof::nature.check' => s("Choisissez le type du document."),
			'Proof::bankAccount.check' => s("Choisissez un compte bancaire actif."),
			'Proof::amount.sign' => fn(Proof $e) => match($e['nature']) {
				Proof::INVOICE => s("Le montant d'une facture est positif. Si c'est un avoir, changez son type d'abord."),
				Proof::RECEIPT => s("Le montant d'un ticket est positif. Si c'est un avoir, changez son type d'abord."),
				Proof::OTHER => s("Le montant d'un document qui n'est ni une facture, ni un avoir, ni un ticket est positif. Si c'est un avoir, changez son type d'abord."),
				Proof::CREDIT_NOTE => s("Le montant d'un avoir est négatif. Si c'est une facture, changez son type d'abord."),
				Proof::CASH_WITHDRAWAL => s("Le montant d'un retrait d'espèces est positif."),
				Proof::CASH_DEPOSIT => s("Le montant d'une remise d'espèces est positif."),
				Proof::PAYMENT_NOTICE => s("Le montant d'un avis de versement est positif."),
				Proof::SOCIAL_CONTRIBUTION => s("Le montant d'un appel de cotisations sociales est positif."),
				Proof::PAYMENT_SCHEDULE => s("Le montant d'un échéancier est positif."),
				Proof::TAX_PAYMENT => s("Le montant d'un paiement d'impôt est positif."),
				Proof::CHEQUE_DEPOSIT => s("Le montant d'une remise de chèques est positif."),
				Proof::REMINDER => s("Le montant d'une relance est positif."),
				Proof::PAYOUT_STATEMENT => s("Le montant d'un relevé de versements est positif."),
				Proof::PAYSLIP => s("Le montant d'un bulletin de paie est positif."),
				Proof::BANK_STATEMENT => s("Le montant d'un relevé bancaire est positif."),
			},
			'Proof::vatByRate.sign' => fn(Proof $e) => match($e['nature']) {
				Proof::INVOICE => s("La TVA d'une facture est positive. Si c'est un avoir, changez son type d'abord."),
				Proof::RECEIPT => s("La TVA d'un ticket est positive. Si c'est un avoir, changez son type d'abord."),
				Proof::OTHER => s("La TVA d'un document qui n'est ni une facture, ni un avoir, ni un ticket est positive. Si c'est un avoir, changez son type d'abord."),
				Proof::CREDIT_NOTE => s("La TVA d'un avoir est négative. Si c'est une facture, changez son type d'abord."),
				Proof::CASH_WITHDRAWAL => s("La TVA d'un retrait d'espèces est positive."),
				Proof::CASH_DEPOSIT => s("La TVA d'une remise d'espèces est positive."),
				Proof::PAYMENT_NOTICE => s("La TVA d'un avis de versement est positive."),
				Proof::SOCIAL_CONTRIBUTION => s("La TVA d'un appel de cotisations sociales est positive."),
				Proof::PAYMENT_SCHEDULE => s("La TVA d'un échéancier est positive."),
				Proof::TAX_PAYMENT => s("La TVA d'un paiement d'impôt est positive."),
				Proof::CHEQUE_DEPOSIT => s("La TVA d'une remise de chèques est positive."),
				Proof::REMINDER => s("La TVA d'une relance est positive."),
				Proof::PAYOUT_STATEMENT => s("La TVA d'un relevé de versements est positive."),
				Proof::PAYSLIP => s("La TVA d'un bulletin de paie est positive."),
				Proof::BANK_STATEMENT => s("La TVA d'un relevé bancaire est positive."),
			},
			'Proof::direction.filled', 'Proof::thirdParty.filled', 'Proof::siren.filled', 'Proof::date.filled', 'Proof::number.filled', 'Proof::dueDate.filled', 'Proof::amount.filled', 'Proof::amountDueForPayment.filled', 'Proof::vatByRate.filled', 'Proof::paymentMethod.filled' => s("Une valeur déjà posée ne change plus sur un justificatif rapproché."),

			'File::content.received' => s("Fichier non reçu"),
			'File::content.type' => s("Ni un PDF, ni une photo"),
			'File::content.heif' => s("Photo HEIC illisible, à enregistrer en JPEG"),
			'File::content.compress' => fn(int $size) => ProofUi::getTooBigCompressed($size),
			'File::content.tooBig' => fn(File $e, string $value) => ProofUi::getTooBig(strlen($value)),
			'File::content.truncated' => s("Fichier incomplet, illisible"),
			'File::content.locked' => s("Protégé par un mot de passe"),
			'File::content.page' => s("Un PDF ne s'ajoute pas comme une page"),
			// Le justificatif existant n'est nommé qu'à qui voit la comptabilité : il peut être celui d'un autre (DM-12)
			'File::content.duplicate' => fn(Proof $eProof) => $eProof->canRead() ? new ProofUi()->getDuplicate($eProof) : s("Ce fichier a déjà été déposé."),

			'Distinct::source.check' => s("Choisissez ce qui est gardé."),
			'Distinct::source.nothing' => s("Ce justificatif n'est plus signalé, rien n'est à garder."),

			'File::proof.attached' => s("Ce justificatif est rapproché, annulez le rapprochement avant de retirer sa dernière page."),
			'File::proof.documented' => s("Une écriture repose sur ce justificatif, qui ne peut donc pas perdre sa dernière page."),
			'File::proof.declared' => s("Une demande de remboursement de TVA déclare ce justificatif, qui ne peut donc pas perdre sa dernière page."),
			'File::proof.full' => ProofUi::getLimit(),
			'File::proof.deposit' => s("Ce justificatif a été rapproché ou rangé, ses pages ne peuvent plus changer."),

			'Cash::proof.check', 'Cashflow::proof.check', 'Operation::proof.check', 'Asset::proof.check', 'Cash::proof.empty', 'Cashflow::proof.empty', 'Operation::proof.empty', 'Asset::proof.empty' => s("Ce justificatif n'existe plus."),
			'Cash::proof.attach', 'Cashflow::proof.attach', 'Operation::proof.attach', 'Asset::proof.attach' => s("Ce justificatif est dans la corbeille, restaurez-le avant de le rapprocher."),

			'Cash::cash.check', 'Cash::cash.empty' => s("Cette ligne du cahier de caisse n'existe plus."),
			'Cash::cash.attachable' => s("Cette ligne du cahier de caisse a été supprimée, ou reprend une opération bancaire avec laquelle rapprocher le justificatif."),
			'Cash::cash.already' => s("Ce justificatif est déjà rapproché de cette ligne du cahier de caisse."),

			'Cashflow::cashflow.check', 'Cashflow::cashflow.empty' => s("Cette opération bancaire n'existe plus."),
			'Cashflow::cashflow.attachable' => s("Cette opération bancaire a été supprimée."),
			'Cashflow::delete.written' => s("Ce rapprochement porte des écritures comptables. Supprimez d'abord les écritures de ce justificatif ou de l'opération bancaire, puis annulez le rapprochement."),
			'Cashflow::delete.writtenLocked' => s("Des écritures validées ou prises dans une déclaration de TVA ont été passées sur l'opération bancaire depuis ce rapprochement, qui reste en place."),
			'Cashflow::cashflow.already' => s("Ce justificatif est déjà rapproché de cette opération bancaire."),
			'Cashflow::proof.commission' => fn(\selling\Sale|\selling\Invoice $document, float $due, float $transfer, float $commission, float $total) => ProofUi::getCommissionGap($document, $due, $transfer, $commission, $total),
			'Cashflow::proof.commissionThirdParty' => s("Ce justificatif vient d'un autre tiers que le client de la vente ou de la facture rapprochée."),
			'Cashflow::proof.commissionPaymentEntered' => s("L'opération bancaire est rapprochée d'un règlement déjà saisi sur la vente ou la facture. La commission de ce justificatif ne peut être retenue que sur un règlement créé par le rapprochement."),
			'Cashflow::proof.commissionPass' => s("Le règlement rapproché est celui d'un abonnement, qui ne peut pas être réglé en partie. Annulez le rapprochement de l'opération bancaire avant de changer ses justificatifs."),
			'Cashflow::proof.commissionPayment' => s("Le règlement de la vente ou de la facture rapprochée ne peut plus changer de montant. Annulez le rapprochement de l'opération bancaire avant de changer ses justificatifs."),

			'Operation::hash.check' => s("Ce rapprochement n'a pas pu être fait. Rechargez la page pour voir l'état actuel."),
			'Operation::hash.empty' => s("Cette écriture n'existe plus."),
			'Operation::hash.attachable' => s("Cette écriture ne peut pas recevoir de justificatif. Si elle vient d'une opération bancaire ou du cahier de caisse, rapprochez le justificatif de l'opération ou de la ligne de caisse. Un à-nouveau reporte le bilan de l'exercice précédent et n'a pas de pièce."),
			'Operation::hash.already' => s("Ce justificatif est déjà rapproché de cette écriture."),

			'Asset::asset.check', 'Asset::asset.empty' => s("Cette immobilisation n'existe plus."),
			'Asset::asset.already' => s("Ce justificatif est déjà rapproché de cette immobilisation."),

			'OperationMissing::reason.check' => s("Choisissez un motif."),
			'OperationMissing::reasonText.check' => s("La raison est trop longue."),
			'OperationMissing::reasonText.required' => s("Indiquez pourquoi le justificatif manque."),

			'Folder::name.check' => s("Donnez au dossier un nom de {value} caractères au plus.", Folder::model()->getPropertyRange('name')[1]),
			'Folder::name.duplicate' => s("Ce nom est déjà pris."),

			'Proof::readAgain.service' => s("La lecture des justificatifs est fermée à cette structure, par son offre ou parce que c'est une structure de formation."),
			'Proof::readAgain.reading' => s("Une lecture de ce justificatif est déjà en cours."),
			'Proof::readAgain.status' => s("Ce justificatif est supprimé ou son fichier n'est plus conservé, il n'y a rien à relire."),
			'Proof::readAgain.attached' => s("La lecture ne se relance pas sur un justificatif rapproché ou joint à une immobilisation, elle changerait ce qu'il couvre."),
			'Proof::readAgain.declared' => s("Une demande de remboursement de TVA cite ce justificatif, sa lecture ne se relance pas."),
			'Proof::readAgain.documented' => s("Ce justificatif est la pièce d'une écriture, sa lecture ne se relance pas."),

			default => null,

		};

	}

	protected static function getAttachedBatch(int $count, int $refused): string {

		$h = ($count === 0) ? s("Aucun justificatif n'a été rapproché.") : p("Le justificatif a bien été rapproché.", "Les {value} justificatifs ont bien été rapprochés.", $count);

		if($refused > 0) {
			$h .= ' '.p("{value} justificatif a changé depuis sa proposition et reste à rapprocher.", "{value} justificatifs ont changé depuis leur proposition et restent à rapprocher.", $refused);
		}

		return $h;

	}

	/**
	 * Le texte décidé le 2026-12-14, avec le lien vers les groupes créés au livre journal, celui de toutes les années
	 * (`financialYearReset`) : une pièce d'un exercice voisin encore ouvert s'écrit dans le sien.
	 */
	protected static function getWrittenBatch(int $count, int $ignored, string $hashes): string {

		if($count === 0) {
			$h = s("Aucune écriture comptable n'a été créée.");
		} else {
			$h = p("Les écritures comptables du justificatif ont été créées (<link>voir les écritures</link>).", "Les écritures comptables de {value} justificatifs ont été créées (<link>voir les écritures</link>).", $count, [
				'link' => '<a href="'.\structure\StructureUi::urlConnected('/journal/livre-journal').'&hash='.encode($hashes).'&financialYearReset">',
			]);
		}

		if($ignored > 0) {
			$h .= ' '.p("{value} justificatif ignoré reste dans Nouveaux.", "{value} justificatifs ignorés restent dans Nouveaux.", $ignored);
		}

		return $h;

	}

	protected static function getCorrectedBatch(string $property, int $count, int $ignored): string {

		if($count === 0) {
			$h = s("Aucun justificatif n'a été corrigé.");
		} else {
			$h = match($property) {
				'thirdParty' => p("Le tiers du justificatif est corrigé.", "Le tiers des {value} justificatifs est corrigé.", $count),
				'nature' => p("Le type du justificatif est corrigé.", "Le type des {value} justificatifs est corrigé.", $count),
			};
		}

		if($ignored > 0) {
			$h .= ' '.p("{value} justificatif ignoré garde le sien.", "{value} justificatifs ignorés gardent le leur.", $ignored);
		}

		return $h;

	}

	protected static function getTrashedBatch(int $count, int $ignored): string {

		$h = ($count === 0) ? s("Aucun justificatif n'est allé à la corbeille.") : p("Le justificatif est dans la corbeille.", "Les {value} justificatifs sont dans la corbeille.", $count);

		if($ignored > 0) {
			$h .= ' '.p("{value} justificatif ignoré reste dans Nouveaux.", "{value} justificatifs ignorés restent dans Nouveaux.", $ignored);
		}

		return $h;

	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Proof::attached' => p("Le justificatif a bien été rapproché.", "Les {value} justificatifs ont bien été rapprochés.", $options['count']),
			'Proof::attachedBatch' => self::getAttachedBatch($options['count'], $options['refused']),
			'Proof::writtenBatch' => self::getWrittenBatch($options['count'], $options['ignored'], $options['hashes']),
			'Proof::correctedBatch' => self::getCorrectedBatch($options['property'], $options['count'], $options['ignored']),
			'Proof::trashedBatch' => self::getTrashedBatch($options['count'], $options['ignored']),
			'Proof::rejected' => s("Cette proposition ne vous sera plus faite."),
			'Proof::folderUpdated' => s("Le dossier du justificatif est mis à jour."),
			'Proof::folderUpdatedBatch' => ($options['count'] === 0) ? s("Aucun justificatif n'a changé de dossier.") : p("Le dossier du justificatif est mis à jour.", "Le dossier des {value} justificatifs est mis à jour.", $options['count']),
			'Proof::detached' => p("Le rapprochement du justificatif a bien été annulé.", "Les rapprochements des {value} justificatifs ont bien été annulés.", $options['count']),
			'Proof::updated' => s("Les justificatifs de la ligne ont bien été mis à jour."),
			'Proof::restored' => s("Le justificatif a bien été restauré."),
			'Proof::bankStatementSent' => s("Le relevé est parti dans les imports du compte."),
			'Proof::completed' => s("Le justificatif a bien été complété."),
			'Proof::renamed' => s("Le justificatif a bien été renommé."),
			'Proof::trashed' => s("Le justificatif est dans la corbeille."),
			'Proof::deleted' => s("Le justificatif a bien été supprimé."),
			'Proof::purged' => s("Le justificatif a bien été supprimé définitivement."),
			'Proof::readAgain' => s("La lecture du justificatif est relancée."),

			'File::deleted' => s("La page a bien été retirée."),

			'Distinct::createdProof' => s("Les deux justificatifs sont gardés."),
			'Distinct::createdInvoicing' => s("Le justificatif est gardé à côté de la facture électronique."),

			'Cashflow::deleted', 'Cash::deleted', 'Operation::deleted', 'Asset::deleted' => s("Le rapprochement du justificatif a bien été annulé."),

			'OperationMissing::created' => s("L'écriture est marquée justificatif manquant."),
			'OperationMissing::updated' => s("Le motif est modifié."),
			'OperationMissing::deleted' => s("La marque de l'écriture est retirée."),

			'Folder::created' => ($options['count'] === 0) ? s("Le dossier est créé.") : p("Le dossier est créé, le justificatif y est rangé.", "Le dossier est créé, les {value} justificatifs y sont rangés.", $options['count']),
			'Folder::updated' => s("Le dossier est renommé."),
			'Folder::deleted' => s("Le dossier est supprimé, ses justificatifs sont hors dossier."),

			default => null,

		};

	}

}
?>
