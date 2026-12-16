<?php
namespace account;

class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			'Account::financialYear.check' => s("Créez d'abord un exercice comptable pour y rattacher ce compte."),
			'Account::financialYear.closed' => s("Cet exercice est clôturé, son plan comptable ne reçoit plus de numéro de compte."),
			'Account::description.check' => s("Indiquez le libellé du compte, en {value} caractères au plus.", Account::model()->getPropertyRange('description')[1]),
			'Account::description.fec' => s("Le libellé ne peut pas contenir de barre verticale |, de tabulation ni de retour à la ligne, qui couperaient les zones du fichier des écritures comptables."),
			'Account::class.duplicate' => s("Ce numéro de compte existe déjà."),
			'Account::class.takenByThirdParty' => s("Ce numéro de compte est déjà attribué à un tiers."),
			'Account::class.extendsThirdParty' => s("Le numéro de compte d'un tiers commence par ce numéro, et les deux se confondraient dans la balance."),
			'Account::delete.impossible' => s("Il n'est pas possible de supprimer ce numéro de compte car il est utilisé."),

			'Account::status.used' => s("Ce numéro ne peut plus être désactivé car il est déjà employé par une écriture, une trame de saisie, un produit, une vente, un client, une cagnotte, une caisse, un emprunt, une immobilisation ou un inventaire. Retirez-le de ces éléments avant de le désactiver."),
			'Account::status.check' => s("Ce statut de compte n'existe pas."),

			'Account::class.unknown' => s("Le premier numéro de ce compte n'est pas dans le plan comptable. Le compte doit commencer par un chiffre de 1 à 7."),
			'Account::class.size' => s("Le numéro de compte doit contenir entre 4 et 8 chiffres."),
			'Account::class.numeric' => s("Le numéro de compte doit être composé de chiffres uniquement."),
			'Account::thirdParty.check', 'Account::thirdParty.associate' => s("Pour des comptes courants d'associé, un tiers doit être indiqué pour savoir à qui appartient le compte."),
			'Account::vatRate.check', 'Account::vatRate.known' => s("Ce taux de TVA n'est pas dans la grille du pays de votre structure."),
			'Account::thirdParty.unknown' => s("Ce tiers n'existe plus."),
			'Account::vatRate.checkConsistency' => s("Il n'est pas possible d'indiquer un taux de TVA car il n'y a pas de compte de TVA autorisé"),
			'Account::vatClass.check' => s("Le numéro de compte de TVA saisi n'est pas valide."),
			'Account::vatClass.prefix' => s("Le compte de TVA doit commencer par {vat}.", ['vat' => '<b>'.AccountSetting::VAT_CLASS.'</b>']),
			'Account::vatClass.consistency' => function(Account $e) {

				$message = s("Le compte de TVA indiqué est incompatible avec le numéro de compte que vous avez saisi.");

				$class = (int)mb_substr($e['class'], 0, 1);

				$vatClass = match($class) {
					AccountSetting::PRODUCT_ACCOUNT_CLASS => AccountSetting::VAT_SELL_CLASS_PREFIX,
					AccountSetting::CHARGE_ACCOUNT_CLASS => AccountSetting::VAT_BUY_CLASS_PREFIX,
					AccountSetting::ASSET_GENERAL_CLASS => AccountSetting::VAT_ASSET_CLASS,
					default => NULL,
				};

				if($vatClass !== NULL) {
					$message .= ' '.s("Pour un numéro de compte de classe {class}, le numéro de compte de TVA doit commencer par {vat}", ['class' => '<b>'.$class.'</b>', 'vat' => '<b>'.$vatClass.'</b>']);
				} else {
					$message .= ' '.s("Ce numéro de compte n'accepte pas de numéro de TVA associé.");
				}
				return $message;
			},

			'Account::incomeCategory.check' => s("Cette catégorie de revenu n'existe pas."),
			'Account::incomeCategory.required' => s("Choisissez la catégorie de revenu de l'activité annexe."),
			'Account::incomeCategory.incomeClass' => s("Seul un numéro de compte de charge ou de produit, de classe 6 ou 7, peut être dans l'activité annexe."),
			'Account::incomeCategory.prefixCrossing' => function(Account $e) {

				if(str_starts_with($e['class'], AccountSetting::PRODUCT_ASSET_VALUE_CLASS)) {
					return s("Un sous-compte de l'activité annexe ne peut pas commencer par {prefix} sous un compte plus court, car ses écritures entreraient dans la ligne des cessions de la déclaration de TVA.", ['prefix' => AccountSetting::PRODUCT_ASSET_VALUE_CLASS]);
				}

				return s("Un sous-compte de l'activité annexe ne peut pas commencer par {first} ou {second} sous un compte plus court, car ses écritures entreraient dans l'assiette de l'ADAR.", ['first' => AccountSetting::PRODUCT_PAC_DIRECT_ACCOUNT_CLASS, 'second' => AccountSetting::INCOME_GRANT_CLASS]);

			},

			'Account::sharedIncomeCategory.check', 'Account::sharedIncomeCategory.declared' => s("Choisissez une catégorie de revenu que porte déjà un compte de l'activité annexe de cet exercice."),
			'Account::sharedPartPercent.check' => s("La part doit être supérieure à zéro, sans dépasser 100 %."),
			'Account::sharedPartPercent.required' => s("Indiquez la part de l'activité annexe."),

			'AncillaryMove::empty' => s("Cochez au moins une écriture, une ligne du cahier de caisse ou un produit à déplacer."),

			'Configuration::proofMissingThreshold.check', 'Configuration::proofAccountAmount.check' => s("Indiquez un montant positif ou nul, en euros."),
			'Configuration::proofAccountShare.check' => s("Indiquez un pourcentage compris entre 0 et 100."),
			'Configuration::vatRof.check' => s("La référence s'écrit TVA suivi d'un numéro de 1 à 999, par exemple TVA2."),
			'Configuration::taxReturnRof.check' => s("La référence s'écrit BA ou IS suivi d'un numéro de 1 à 99999, par exemple IS2."),
			'Configuration::taxReturnRof.prefix' => s("Une liasse au bénéfice agricole a une référence qui commence par BA, une liasse à l'impôt sur les sociétés une référence qui commence par IS."),
			'Configuration::vatPaymentMethod.empty' => s("Choisissez le compte prélevé, ou le paiement dans votre espace professionnel."),
			'Configuration::vatPaymentBankAccount.active' => s("Ce compte bancaire n'est plus actif, choisissez-en un autre."),
			'Configuration::reconciliationDifferenceAmountMax.check' => s("L'écart maximum doit être compris entre {min} € et {max} €.", ['min' => 0, 'max' => \bank\BankSetting::MAX_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC]),

			'ThirdParty::name.duplicate' => s("Ce tiers existe déjà, utilisez-le directement ?"),

			default => self::getErrorAccountNumber($fqn)

		};

	}

	/**
	 * Les numéros de compte par profil de produit, une propriété par profil et par clientèle
	 * (`Configuration::properties()`), qu'aucune liste écrite ici ne suivrait quand un profil s'ajoute.
	 */
	protected static function getErrorAccountNumber(string $fqn): ?string {

		if(str_starts_with($fqn, 'Configuration::') === FALSE) {
			return NULL;
		}

		if(str_ends_with($fqn, 'AccountNumber.check') or str_ends_with($fqn, 'AccountNumber.class')) {
			return s("Seuls les numéros de compte de classe {value} sont permis.", '<b>'.AccountSetting::PRODUCT_ACCOUNT_CLASS.'</b>');
		} else if(str_ends_with($fqn, 'AccountNumber.breakdown')) {
			return s("Choisissez un compte de 7011 à 7014 ou une de leurs subdivisions, conformément au plan comptable agricole");
		} else {
			return NULL;
		}

	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Account::created' => s("Le numéro de compte personnalisé a bien été créé."),
			'Account::updated' => s("Les informations de ce numéro de compte ont bien été modifiées."),
			'Account::deleted' => s("Le numéro de compte personnalisé a bien été supprimé."),
			'AncillaryMove::moved' => s("Le déplacement vers l'activité annexe a bien été fait."),
			'AncillaryMove::cancelled' => s("Le déplacement a bien été annulé."),
			'Configuration::updated' => s("La configuration a bien été mise à jour."),

			'Pdp::connected' => s("Votre structure est bien connectée à la plateforme agréée !"),

			default => null

		};

	}

}
?>
