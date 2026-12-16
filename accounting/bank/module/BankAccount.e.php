<?php
namespace bank;

class BankAccount extends BankAccountElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'account?' => fn($e) => fn() => new \account\Account(['class' => $e['accountNumber']]),
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptDelete(): bool {

		$this->expects(['status', 'hasCashflowLinked']);

		return ($this['status'] !== BankAccount::INACTIVE and $this['hasCashflowLinked'] === FALSE);

	}

	public function acceptDeactivate(): bool {

		return ($this['status'] === BankAccount::ACTIVE and $this->acceptDelete() === FALSE);

	}

	public function acceptReactivate(): bool {

		$this->expects(['status']);

		return ($this['status'] === BankAccount::INACTIVE);

	}

	public function acceptUpdateStatus(): bool {

		return ($this->acceptReactivate() or $this->acceptDeactivate());

	}

	/**
	 * Le numéro d'une banque change tant qu'aucune des écritures qu'il emporte n'est validée : elles le suivent sur
	 * le nouveau compte (`BankAccountLib::getOperationsMoved()`), et le solde de la banque reste sur un seul compte.
	 * Une écriture validée ne se modifie plus, et la laisser sur l'ancien compte couperait ce solde en deux. Une
	 * banque encore sans numéro peut toujours en recevoir un.
	 */
	public function acceptUpdateAccountNumber(): bool {

		// Une banque pas encore enregistrée n'a aucune opération
		if($this->exists() === FALSE) {
			return TRUE;
		}

		$this->expects(['accountNumber']);

		return (
			$this['accountNumber'] === NULL or
			BankAccountLib::getOperationsMoved($this, $this['accountNumber'])->find(fn(\journal\Operation $eOperation) => $eOperation['validatedAt'] !== NULL)->empty()
		);

	}

	public function acceptImport(): bool {

		$this->expects(['status']);

		return ($this['status'] === BankAccount::ACTIVE);

	}

	public function acceptRevokeEnableBanking(): bool {

		return $this->exists() and $this['enableBankingAccountId'] !== NULL;

	}

	public function acceptRefreshEnableBanking(): bool {

		return (
			$this->exists() and
			$this['enableBankingAccountId'] !== NULL and
			$this['status'] === BankAccount::ACTIVE
		);

	}

	/**
	 * L'IBAN se saisit sur la fiche d'un compte sans connexion bancaire. Celui d'un compte connecté vient de sa banque :
	 * les relevés reçus par e-mail s'y reconnaissent (`\proof\BankStatementLib::getBankAccount()`), et un IBAN saisi
	 * prendrait le pas sur lui au contrôle du relevé (R-14).
	 */
	public function acceptUpdateIban(): bool {

		// Une banque pas encore enregistrée n'a pas de connexion
		if($this->exists() === FALSE) {
			return TRUE;
		}

		$this->expects(['enableBankingIban']);

		return ($this['enableBankingIban'] === NULL);

	}

	// La connexion crée son compte en INITIALIZING et ne le passe ACTIVE qu'au retour de la banque : seul le compte désactivé est refusé
	public function acceptConnectEnableBanking(): bool {

		return ($this->exists() and $this['status'] !== BankAccount::INACTIVE);

	}

	/**
	 * Un compte que les impôts peuvent prélever : actif, avec l'IBAN et le BIC que la ligne de paiement porte (R-84, R-95),
	 * et la case de R-21 cochée.
	 */
	public function acceptVatPayment(): bool {

		if($this->empty()) {
			return FALSE;
		}

		$this->expects(['status', 'iban', 'bic', 'paymentConfirmedAt']);

		return (
			$this['status'] === BankAccount::ACTIVE and
			$this['iban'] !== NULL and
			$this['bic'] !== NULL and
			$this['paymentConfirmedAt'] !== NULL
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('status')
			->addAfterCheck('transition', fn(string $status): bool => match($status) {
				BankAccount::INACTIVE => $this->acceptDeactivate(),
				BankAccount::ACTIVE => $this->acceptReactivate(),
				BankAccount::INITIALIZING => FALSE,
			});

		$l->property('description')
			->addAfterCheck('duplicate', function (?string $description): bool {

				if(empty($description)) {
					return TRUE;
				}

				return BankAccount::model()
					->whereDescription($description)
					->where(fn() => 'id != '.$this['id'], if: isset($this['id']))
					->whereStatus(BankAccount::ACTIVE)
					->exists() === FALSE;

			});

		$l->property('accountNumber')
			->addAfterCheck('checkIsBank', function(?string &$accountNumber): bool {

				if($accountNumber === NULL) {
					return TRUE;
				}

				return \account\AccountLabelLib::isFromClass($accountNumber, \account\AccountSetting::BANK_ACCOUNT_CLASS);

			})
			->addAfterCheck('exists', function(?string $accountNumber): bool {

				if($accountNumber === NULL) {
					return TRUE;
				}

				$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

				$eAccount = \account\AccountLib::askByClass($accountNumber, $eFinancialYear);

				return $eAccount->notEmpty();

			})
			// Modifier une écriture rattachée à une opération de la banque recrée sa ligne de banque sur ce
			// numéro (OperationLib::createBankOperationFromCashflow()) : il ne se vide plus une fois une opération
			// rattachée, et ne change que si les écritures qu'il emporte peuvent le suivre, cf. acceptUpdateAccountNumber()
			->addAfterCheck('linked', function(?string $accountNumber): bool {

				if(isset($this['id']) === FALSE) {
					return TRUE;
				}

				$eBankAccountBefore = BankAccount::model()
					->select(['id', 'accountNumber'])
					->whereId($this['id'])
					->get();

				if($eBankAccountBefore['accountNumber'] === NULL or $accountNumber === $eBankAccountBefore['accountNumber']) {
					return TRUE;
				}

				if($accountNumber === NULL) {
					return BankAccountLib::hasCashflowLinked($this) === FALSE;
				}

				return $eBankAccountBefore->acceptUpdateAccountNumber();

			})
			// 512 et 5121 regroupent les banques, quelle que soit leur écriture (5120, 51210000), et chacune a sa
			// subdivision (PCG, art. 1215-51 et 1121-1). Un numéro inchangé passe, comme celui que garde une banque
			// d'avant la numérotation. La reprise d'un FEC rattache la banque au compte que le cabinet a tenu, et une
			// ferme de formation sème sa banque principale sur le 512 que ses leçons décrivent.
			->addAfterCheck('generic', function(?string $accountNumber, \PropertyList $l): bool {

				if($accountNumber === NULL or in_array($l->origin, ['reprise', 'training'], TRUE)) {
					return TRUE;
				}

				if(isset($this['id'])) {

					$accountNumberBefore = BankAccount::model()
						->whereId($this['id'])
						->getValue('accountNumber');

					if($accountNumber === $accountNumberBefore) {
						return TRUE;
					}

				}

				return in_array(
					rtrim(\account\AccountLabelLib::pad($accountNumber), '0'),
					[\account\AccountSetting::BANK_ACCOUNT_CLASS, \account\AccountSetting::DEFAULT_BANK_ACCOUNT_LABEL],
					TRUE
				) === FALSE;

			})
			// Chaque banque a son compte au grand livre (PCG, art. 1215-51). Un numéro inchangé passe : les banques
			// qui partagent déjà le leur se modifient toujours, et en sortent par un numéro libre.
			->addAfterCheck('taken', function(?string $accountNumber): bool {

				if($accountNumber === NULL) {
					return TRUE;
				}

				if(isset($this['id'])) {

					$accountNumberBefore = BankAccount::model()
						->whereId($this['id'])
						->getValue('accountNumber');

					if($accountNumber === $accountNumberBefore) {
						return TRUE;
					}

				}

				return BankAccountLib::isAccountNumberTaken($accountNumber, isset($this['id']) ? $this : new BankAccount()) === FALSE;

			});

		$l->property('iban')
			->addAfterCast('normalize', function(?string &$iban): bool {

				if($iban !== NULL) {
					$iban = mb_strtoupper(preg_replace('/\s+/', '', $iban));
				}

				return TRUE;

			})
			// Un IBAN saisi se corrige sans s'effacer : le télérèglement de la TVA (R-84) et le contrôle des relevés (R-14)
			// s'y fient. Seule la fiche du compte (`BankAccountLib::getPropertiesUpdate()`) laisse vide celui qui n'en a
			// jamais reçu
			->addAfterCheck('empty', fn(?string $iban, \PropertyList $l): bool => (
				$iban !== NULL or
				($l->for === 'update' and $this['iban'] === NULL)
			))
			// Clé de contrôle ISO 13616 : les quatre premiers caractères passent en fin, chaque lettre
			// devient deux chiffres (A = 10), et le nombre obtenu vaut 1 modulo 97. Le calcul se fait par
			// tranches, le nombre dépassant de loin la précision d'un entier.
			->addAfterCheck('checksum', function(?string $iban): bool {

				if($iban === NULL) {
					return TRUE;
				}

				if(preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]+$/', $iban) !== 1) {
					return FALSE;
				}

				$digits = preg_replace_callback('/[A-Z]/', fn(array $matches) => (string)(ord($matches[0]) - 55), mb_substr($iban, 4).mb_substr($iban, 0, 4));

				$remainder = 0;

				foreach(str_split($digits, 7) as $chunk) {
					$remainder = (int)($remainder.$chunk) % 97;
				}

				return $remainder === 1;

			})
			// Un relevé reçu par e-mail rejoint le compte actif dont l'IBAN s'imprime sur lui : deux comptes qui le
			// portent, saisi ou repris de leur connexion, ne se départageraient pas (`\proof\BankStatementLib::getBankAccount()`)
			->addAfterCheck('duplicate', function(?string $iban): bool {

				if($iban === NULL) {
					return TRUE;
				}

				$cBankAccount = BankAccount::model()
					->select(['iban', 'enableBankingIban'])
					->where(fn() => 'id != '.$this['id'], if: isset($this['id']))
					->whereStatus(BankAccount::ACTIVE)
					->getCollection();

				foreach($cBankAccount as $eBankAccount) {

					foreach([$eBankAccount['iban'], $eBankAccount['enableBankingIban']] as $ibanOther) {

						if($ibanOther !== NULL and mb_strtoupper(preg_replace('/\s+/', '', $ibanOther)) === $iban) {
							return FALSE;
						}

					}

				}

				return TRUE;

			});

		// ISO 9362 : quatre lettres ou chiffres pour la banque, deux lettres pour le pays, deux lettres ou chiffres pour la
		// localité, puis trois pour l'agence, en option. Le motif borne aussi la longueur, à 8 ou 11
		// Facultatif sur le compte, il est porté par la ligne de paiement d'un envoi aux impôts (R-95)
		$l->property('bic')
			->required(fn(\PropertyList $l): bool => $l->for === 'vatPayment')
			->addAfterCast('normalize', function(?string &$bic): bool {

				if($bic !== NULL) {
					$bic = mb_strtoupper(preg_replace('/\s+/', '', $bic));
				}

				return TRUE;

			})
			->replaceCheck(fn(?string $bic): bool => (
				$bic === NULL or
				preg_match('/^[A-Z0-9]{4}[A-Z]{2}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic) === 1
			));

		// Case de R-21, qui atteste un IBAN : elle se demande pour un compte qui n'est pas confirmé, et pour l'IBAN
		// construit avant elle dans le même geste, que `BankAccountLib::update()` décocherait sinon (CL-57)
		$l->property('paymentConfirmed')
			->required(fn(\PropertyList $l): bool => (
				$this['paymentConfirmedAt'] === NULL or
				$l->isBuilt('iban')
			))
			->replaceSet(function(?string $paymentConfirmed): void {

				if($paymentConfirmed !== NULL) {
					$this['paymentConfirmedAt'] = \Clock::datetime();
					$this['paymentConfirmedBy'] = \user\ConnectionLib::getOnline();
				}

			});

		$l->property('aspspCountry')
			->replaceCheck(function(\user\Country &$eCountry): bool {

				$eCountry = \user\CountryLib::getById($eCountry);

				if($eCountry->exists() === FALSE) {

					$eCountry = \user\CountryLib::getById(\user\UserSetting::FR);

				}

				return $eCountry->exists();

			});

		$l->property('aspspName')
			->addAfterCheck('known', function(?string $aspspName, \PropertyList $l): bool {

				if($l->isBuilt('aspspCountry') === FALSE or $this['aspspCountry']->empty()) {
					return TRUE;
				}

				return $aspspName !== NULL and in_array($aspspName, AggregatorLib::getAspspNames($this['aspspCountry']['code']));

			});

		$l->property('enableBankingImportFrom')
			->replaceCheck(function(?string $enableBankingImportFrom): bool {

				return $enableBankingImportFrom !== NULL and mb_strlen($enableBankingImportFrom) === 10 and \util\DateLib::isValid($enableBankingImportFrom);

			})
			->addAfterCheck('future', function(?string $enableBankingImportFrom): bool {

				return $enableBankingImportFrom <= \Clock::date();

			})
			->addAfterCheck('overlap', function(?string $enableBankingImportFrom, \PropertyList $l): bool {

				if($enableBankingImportFrom === NULL or mb_strlen($enableBankingImportFrom) !== 10 or \util\DateLib::isValid($enableBankingImportFrom) === FALSE) {
					return TRUE; // capté par .check
				}

				if($l->for === 'create') {
					return TRUE;
				}

				$lastCashflow = \bank\Cashflow::model()
					->whereAccount($this)
					->sort(['date' => SORT_DESC])
					->getValue('date');

				return ($lastCashflow === NULL or $lastCashflow <= $enableBankingImportFrom);

			});

	}

}
?>
