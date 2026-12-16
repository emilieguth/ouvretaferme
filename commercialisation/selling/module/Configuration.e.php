<?php
namespace selling;

class Configuration extends ConfigurationElement {

	// Les trois choix de l'arrondi de caisse, qu'un seul champ du formulaire poste sous `marketRound`, et que deux
	// colonnes gardent pour l'API, qui lit et écrit chacune
	const ROUND_NO = 'no';
	const ROUND_BUTTON = 'button';
	const ROUND_AUTO = 'auto';

	public static function getSelection(): array {

		$selection = Configuration::model()->getProperties();

		if(\structure\StructureSetting::hasAccountingApp()) {
			$selection['walletCustomerAccount?'] = fn($e) => \account\Account::delegate($e, 'walletCustomerAccountNumber');
			$selection['walletGiftVoucherAccount?'] = fn($e) => \account\Account::delegate($e, 'walletGiftVoucherAccountNumber');
		}

		return $selection;

	}

	/**
	 * Les documents de vente ne se règlent que pour une structure légale, seule à en émettre : le
	 * panneau ne propose la page qu'à elle, et l'envoi direct d'un formulaire bute ici.
	 */
	public function acceptUpdateDocuments(): bool {

		return (
			$this['structure']->isLegal() and
			$this['structure']->acceptDocuments()
		);

	}

	public function acceptUpdateExportSettings(): bool {
		return $this['structure']->acceptExportSettings();
	}

	public function acceptUpdateMarketSettings(): bool {
		return $this['structure']->acceptMarketSettings();
	}

	/** Une vente de caisse s'arrondit, au bouton comme d'elle-même (`SaleLib::round()`, `SaleLib::acceptRoundAuto()`). */
	public function acceptRound(): bool {
		return ($this['marketRound'] or $this['marketRoundAuto']);
	}

	public function getRoundMode(): string {

		$this->expects(['marketRound', 'marketRoundAuto']);

		if($this['marketRoundAuto']) {
			return Configuration::ROUND_AUTO;
		} else if($this['marketRound']) {
			return Configuration::ROUND_BUTTON;
		} else {
			return Configuration::ROUND_NO;
		}

	}

	public function acceptUpdateVat(): bool {

		return (
			$this['structure']->acceptVat() and
			$this['structure']->isCountryVatAllowed()
		);

	}

	public function canRead(): bool {
		return $this->canReadBy(\user\ConnectionLib::getOnline());
	}

	public function canReadBy(\user\User $eUser): bool {

		$this->expects(['structure']);
		return $this['structure']->canManageBy($eUser);

	}

	/**
	 * Écrire les réglages des ventes revient à qui gère, comme les lire (`configuration.p.php`). Le droit se dit ici
	 * plutôt que par le défaut d'`Element`, qui fait suivre l'écriture à la lecture : l'API le juge sous ce nom
	 * (`ModuleApi::validateGesture()`), et une lecture ouverte un jour à l'équipe n'ouvrirait pas l'écriture.
	 */
	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	public static function getNumber(string $code, int $document): string {

		$prefix = rtrim($code, '#');
		$zero = strlen($code) - strlen($prefix);

		return $prefix.($zero > 1 ? sprintf('%0'.$zero.'d', $document) : $document);

	}

	public static function properties(\PropertyList $l): void {

		// Le formulaire poste l'un des trois choix de `getRoundMode()` sous `marketRound`, l'API un booléen par colonne
		$l->property('marketRound')
			->addBeforeCast('mode', function(mixed &$value): bool {

				if($value === Configuration::ROUND_NO) {
					$value = FALSE;
				} else if(in_array($value, [Configuration::ROUND_BUTTON, Configuration::ROUND_AUTO], TRUE)) {
					$value = TRUE;
				}

				return TRUE;

			});

		$l->property('marketRoundAuto')
			->addBeforeCast('mode', function(mixed &$value, \PropertyList $l): bool {

				// Non posté par le formulaire, qui le dit dans le choix de `marketRound`
				if($value === NULL) {
					$value = (($l->input['marketRound'] ?? NULL) === Configuration::ROUND_AUTO);
				}

				return TRUE;

			});

		$l->property('documentInvoices')
			->addAfterCheck('min', function(int &$value): bool {
				return ($value >= 1);
			})
			->addAfterCheck('consistency', function(int &$value): bool {

				$this->expects(['invoicePrefix']);

				$max = Invoice::model()
					->whereStructure($this['structure'])
					->whereNumber('LIKE', $this['invoicePrefix'].'%')
					->getValue(new \Sql('MAX(document)'));

				$this['invoicePrefixMin'] = $max - 80;

				return ($value > $this['invoicePrefixMin']);

			})
			->replaceSet(function(int &$value): void {
				$this['documentInvoices'] = $value - 1;
			});

		$l->property('invoiceDueDays')
			->addAfterCast('due', function(?int &$days): bool {
				if($this['invoiceDue'] === FALSE) {
					$days = NULL;
				}
				return TRUE;
			});

		$l->property('invoiceDueMonth')
			->addAfterCast('due', function(?bool &$month): bool {
				if($this['invoiceDue'] === FALSE) {
					$month = NULL;
				} else {
					$month ??= FALSE;
				}
				return TRUE;
			})
			->addAfterCheck('consistency', function(?bool &$month, \PropertyList $l): bool {

				if(
					$this['invoiceDue'] === FALSE or
					$l->isBuilt('invoiceDueDays') === FALSE
				) {
					return TRUE;
				}

				return (
					$this['invoiceDueDays'] !== NULL or
					$month !== FALSE
				);

			});

		$l->property('invoicePrefix')
			->addAfterCast('uppercase', function(string &$prefix): bool {
				$prefix = strtoupper($prefix);
				return TRUE;
			})
			->addAfterCheck('fqn', function(string $prefix): bool {
				return preg_match('/^[a-z0-9\-\_]*[a-z\-\_]$/si', rtrim($prefix, '#')) > 0;
			});

		// Un groupe de cases tout décoché ne poste rien : l'absence vaut ensemble vide
		foreach(['documentContacts', 'documentItemDetails'] as $property) {

			$l->property($property)
				->addAfterCast('default', function(?\Set &$values): bool {

					$values ??= new \Set();

					return TRUE;

				});

		}

		$l->property('invoiceCollection')->required();
		$l->property('invoiceLateFees')->required();
		$l->property('invoiceDiscount')->required();

		// L'annuaire range les adresses d'une entreprise sous son SIREN : une adresse qui en nomme un autre désigne une autre entreprise.
		$l->property('defaultElectronicAddress')
			->addAfterCheck('siren', function(?string $defaultElectronicAddress): bool {

				if($defaultElectronicAddress === NULL) {
					return TRUE;
				}

				$this->expects(['structure' => ['siret']]);

				return \invoicing\ElectronicAddressLib::checkValue($defaultElectronicAddress, $this['structure']['siret']);

			});

		$l->property('defaultVat')
			->replaceCheck(function(int $vat): bool {
				return array_key_exists($vat, \product\ProductSetting::getVatRates($this['structure']));
			});

		// Une livraison au taux inconnu s'écrirait sans taux : le choix vide la calcule sur les articles vendus
		$l->property('defaultVatShipping')
			->replaceCheck(function(?int $vat): bool {
				return (
					$vat === NULL or (
						$vat !== \product\ProductSetting::VAT_UNKNOWN and
						array_key_exists($vat, \product\ProductSetting::getVatRates($this['structure']))
					)
				);
			});

		$l->property('marketSalePaymentMethod')
			->replaceCheck(function(\payment\Method $ePaymentMethod) {

				if($ePaymentMethod->empty()) {
					return TRUE;
				}

				$cPaymentMethod = \payment\MethodLib::getForMarket($this['structure'], new Customer());

				return $cPaymentMethod->offsetExists($ePaymentMethod['id']);

			});

		$l->property('walletCustomerAccountNumber')
			->addAfterCheck('class', function(?string &$walletCustomerAccountNumber, \PropertyList $l) {

				if($l->isBuilt('walletHasAccounts') === FALSE) {
					throw new \UnsupportedException();
				}

				if($this['walletHasAccounts'] === FALSE or $walletCustomerAccountNumber === NULL) {
					return TRUE;
				}

				if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
					return FALSE;
				}

				\structure\StructureLib::connectDatabase($this['structure']);

				return \account\AccountLabelLib::isFromClass($walletCustomerAccountNumber, \structure\StructureSetting::WALLET_CUSTOMER_CLASS);

			});

		$l->property('walletGiftVoucherAccountNumber')
			->addAfterCheck('class', function(?string &$walletGiftVoucherAccountNumber, \PropertyList $l) {

				if($l->isBuilt('walletHasAccounts') === FALSE) {
					throw new \UnsupportedException();
				}

				if($this['walletHasAccounts'] === FALSE or $walletGiftVoucherAccountNumber === NULL) {
					return TRUE;
				}

				if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
					return FALSE;
				}

				\structure\StructureLib::connectDatabase($this['structure']);

				return \account\AccountLabelLib::isFromClass($walletGiftVoucherAccountNumber, \structure\StructureSetting::WALLET_GIFT_VOUCHER_CLASS);

			});

		$l->property('walletHasAccounts')
			->addAfterCast('accounting', function(bool &$walletHasAccounts) {

				// Les numéros se choisissent dans le plan comptable, qui ne s'installe qu'avec la comptabilité
				if($this['structure']->hasAccounting() === FALSE) {
					$walletHasAccounts = FALSE;
				}

			});

		$l->property('walletShopAutoCreate')
			->addAfterCast('negative', function(bool &$walletShopAutoCreate) {

				if($this['walletShopNegative'] === FALSE) {
					$walletShopAutoCreate = FALSE;
				}

			});

		$l->property('walletOnlineMax')
			->addAfterCheck('consistency', function(int $amount, \PropertyList $l) {

				if($l->isInvalid('walletOnlineMin')) {
					return TRUE;
				}

				return ($amount >= $this['walletOnlineMin']);

			});

		$l->property('walletOnlineDefault')
			->addAfterCheck('consistency', function(int $amount, \PropertyList $l) {

				if(
					$l->isInvalid('walletOnlineMin') or
					$l->isInvalid('walletOnlineMax')
				) {
					return TRUE;
				}

				return ($amount >= $this['walletOnlineMin'] and $amount <= $this['walletOnlineMax']);

			});

	}

}
?>
