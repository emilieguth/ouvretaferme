<?php
namespace account;

class Configuration extends ConfigurationElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'proofThresholdsUpdatedBy' => ['firstName', 'lastName'],
			'vatPaymentBankAccount' => ['description', 'accountNumber', 'iban', 'bic', 'status', 'paymentConfirmedAt', 'paymentConfirmedBy' => ['firstName', 'lastName']],
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function canUpdateProofThresholds(): bool {
		return \structure\Structure::getConnected()->canProof();
	}

	public function acceptUpdateAncillaryActivity(): bool {

		$this->expects(['hasAncillaryActivity']);

		return (
			Account::isAncillaryOpen() and
			($this['hasAncillaryActivity'] === FALSE or AccountLib::countAncillary() === 0)
		);

	}

	public function acceptInformTaxOffice(): bool {

		$this->expects(['hasAncillaryActivity', 'ancillaryTaxOfficeInformedAt']);

		return (
			Account::isAncillaryOpen() and
			$this['hasAncillaryActivity'] and
			$this['ancillaryTaxOfficeInformedAt'] === NULL
		);

	}

	public function acceptResetTaxOffice(): bool {

		$this->expects(['hasAncillaryActivity', 'ancillaryTaxOfficeInformedAt']);

		return (
			Account::isAncillaryOpen() and
			$this['hasAncillaryActivity'] and
			$this['ancillaryTaxOfficeInformedAt'] !== NULL
		);

	}

	/**
	 * La référence de TVA ne sert qu'à l'envoi aux impôts : elle se change quand ses écrans sont ouverts.
	 */
	public function acceptUpdateVatRof(): bool {
		return \company\TeletransmissionLib::isOpen();
	}

	/**
	 * La référence que porte un envoi : celle que la structure a réglée, sinon celle que porte presque toute obligation de TVA.
	 */
	public function getVatRof(): string {

		$this->expects(['vatRof']);

		return $this['vatRof'] ?? \account\AccountSetting::ROF_DEFAULT;

	}

	public function assertUpdateVatRof(): bool {
		return $this->acceptUpdateVatRof() and $this->canWrite();
	}

	/**
	 * La référence de la liasse ne sert qu'à l'envoi aux impôts, comme celle de TVA. Elle se change depuis l'envoi d'un
	 * exercice, qui pose avant toute validation le préfixe de sa liasse (`taxReturnRofPrefix`, BA ou IS) : la référence
	 * réglée ne vaut que pour les liasses de ce préfixe.
	 */
	public function acceptUpdateTaxReturnRof(): bool {
		return \company\TeletransmissionLib::isOpen();
	}

	public function assertUpdateTaxReturnRof(): bool {
		return $this->acceptUpdateTaxReturnRof() and $this->canWrite();
	}

	/**
	 * La référence que la structure a réglée, NULL tant qu'elle garde celle que l'envoi propose
	 * (`\company\TeletransmissionLib::getTaxReturnRof()`, qui lit les liasses acceptées).
	 */
	public function getTaxReturnRof(): ?string {

		$this->expects(['taxReturnRof']);

		return $this['taxReturnRof'];

	}

	/**
	 * Le paiement réglé à l'étape Autoriser, tel qu'il peut partir : payé par la structure elle-même (R-93), ou prélevé sur
	 * un compte actif dont l'IBAN et le BIC sont posés et dont la case de R-21 est cochée. Une case décochée par un IBAN
	 * changé, ou un compte désactivé depuis, rouvrent l'étape.
	 */
	public function acceptVatPayment(): bool {

		$this->expects(['vatPaymentMethod', 'vatPaymentBankAccount']);

		return match($this['vatPaymentMethod']) {
			NULL => FALSE,
			Configuration::SELF => TRUE,
			Configuration::BANK => $this['vatPaymentBankAccount']->acceptVatPayment(),
		};

	}

	public static function properties(\PropertyList $l): void {

		// TVA suivi d'un numéro de 1 à 999, ce qui couvre la longueur et le jeu de caractères du schéma
		$l->property('vatRof')
			->replaceCheck(fn(?string $vatRof): bool => ($vatRof !== NULL and preg_match('/^TVA[1-9][0-9]{0,2}$/', $vatRof) === 1));

		// BA ou IS suivi d'un rang de 1 à 5 chiffres, ce qui couvre la longueur et le jeu de caractères du schéma ; le
		// préfixe est celui de la liasse de l'exercice dont l'envoi règle la référence
		$l->property('taxReturnRof')
			->replaceCheck(fn(?string $taxReturnRof): bool => ($taxReturnRof !== NULL and \account\ConfigurationLib::isTaxReturnRof($taxReturnRof)))
			->addAfterCheck('prefix', function(string $taxReturnRof): bool {

				$this->expects(['taxReturnRofPrefix']);

				return \account\ConfigurationLib::isTaxReturnRof($taxReturnRof, $this['taxReturnRofPrefix']);

			});

		// Une seule liste de boutons porte les comptes prélevables et le paiement par la structure elle-même (R-93) : le
		// mode se lit dans la valeur choisie, construit avant le compte qu'il rend facultatif
		$l->property('vatPaymentMethod')
			->replaceArgument(fn(): string => 'vatPaymentBankAccount')
			->replaceCast(function(mixed &$value): bool {

				if($value !== NULL) {
					$value = ($value === Configuration::SELF) ? Configuration::SELF : Configuration::BANK;
				}

				return TRUE;

			})
			->addAfterCheck('empty', fn(?string $vatPaymentMethod): bool => $vatPaymentMethod !== NULL);

		$l->property('vatPaymentBankAccount')
			->replaceCast(function(mixed &$value, \PropertyList $l): bool {

				if($l->isBuilt('vatPaymentMethod') and $this['vatPaymentMethod'] === Configuration::BANK) {
					$value = \bank\BankAccountLib::getById(var_filter($value, '?int'));
				} else {
					$value = new \bank\BankAccount();
				}

				return TRUE;

			})
			// L'IBAN, le BIC et la case de R-21 se saisissent sur le compte dans le même geste
			// (`ConfigurationLib::buildVatPaymentBankAccount()`) : seul l'état du compte se juge ici
			->addAfterCheck('active', fn(\bank\BankAccount $eBankAccount): bool => (
				$this['vatPaymentMethod'] !== Configuration::BANK or
				($eBankAccount->notEmpty() and $eBankAccount['status'] === \bank\BankAccount::ACTIVE)
			));

		$l->property('profileAccountNumber')
			->addAfterCast('profiles', function(?array &$profileAccountNumber) {

				if($profileAccountNumber === NULL) {
					$profileAccountNumber = [];
					return TRUE;
				}

				$profiles = \product\Product::model()->getPropertyEnum('profile');

				foreach($profileAccountNumber as $profile => &$accounts) {

					foreach($accounts as $type => $value) {
						if(empty($value) or in_array($type, ['privateAccountNumber', 'proAccountNumber'], TRUE) === FALSE) {
							unset($accounts[$type]);
						}
					}

					if(empty($accounts) or in_array($profile, $profiles, TRUE) === FALSE) {
						unset($profileAccountNumber[$profile]);
					}

				}

				return TRUE;

			});

		$l->property('reconciliationDifferenceAmountMax')
			->replaceCheck(function(int $amount): bool {

				return ($amount >= 0 and $amount <= \bank\BankSetting::MAX_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC);

			})
;

		// Dérivées de l'enum, sinon un profil ajouté entrerait sans contrôle de classe.
		foreach(\product\Product::model()->getPropertyEnum('profile') as $profile) {
			$l->property($profile.'PrivateAccountNumber')
				->addAfterCheck('class', self::checkAccountNumber())
				->addAfterCheck('breakdown', self::checkAccountNumberBreakdown());
			$l->property($profile.'ProAccountNumber')
				->addAfterCheck('class', self::checkAccountNumber())
				->addAfterCheck('breakdown', self::checkAccountNumberBreakdown());
		}

	}

	protected static function checkAccountNumber(): \Closure {

		return function(?string $accountNumber) {

			return empty($accountNumber) or AccountLabelLib::isFromClass($accountNumber, AccountSetting::PRODUCT_ACCOUNT_CLASS);

		};

	}

	protected static function checkAccountNumberBreakdown(): \Closure {

		return fn(?string $accountNumber) => SaleBreakdownLib::isRefusedForConnected($accountNumber) === FALSE;

	}

}
?>
