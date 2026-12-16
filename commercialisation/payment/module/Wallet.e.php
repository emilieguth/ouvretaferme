<?php
namespace payment;

/**
 *
 *                   D/C
 * IN_PAYMENT        .../41x
 * IN_GIFT_VOUCHER   6xx/41x
 * IN_MANUAL         xxx/41x
 *
 * OUT_PAYMENT       41x/...
 * OUT_SALE          41x/Sale
 * OUT_INVOICE       41x/Invoice
 * OUT_MANUAL        41x/xxx
 */
class Wallet extends WalletElement {

	const DEBIT = 'debit';
	const CREDIT = 'credit';

	public static function getSelection(): array {

		return parent::getSelection() + [
			'structure' => \structure\StructureElement::getSelection(),
			'account?' => fn($e) => fn() => new \account\Account(['class' => $e['accountNumber']]),
			'sale' => \selling\SaleElement::getSelection(),
			'invoice' => \selling\InvoiceElement::getSelection(),
			'payment' => PaymentElement::getSelection()
		];

	}

	public function getReferenceDate(): string {
		return substr($this['createdAt'], 0, 10);
	}

	public function canRead(): bool {

		$this->expects(['structure']);

		return $this['structure']->canSelling();

	}

	public function acceptAccountingImport(): bool {

		return $this['accountingHash'] === NULL;

	}

	public function getType(): string {

		if($this->isCredit()) {
			return self::CREDIT;
		}

		if($this->isDebit()) {
			return self::DEBIT;
		}

		throw new \UnsupportedException();

	}

	public function isCredit(): bool {
		return in_array($this['source'], PaymentSetting::WALLET_CREDIT);
	}

	public function isDebit(): bool {
		return in_array($this['source'], PaymentSetting::WALLET_DEBIT);
	}

	public function requireAccount(): bool {

		$this->expects([
			'source', 'structure',
		]);

		return (
			$this['structure']->conf(\selling\Configuration::class)['walletHasAccounts'] and
			in_array($this['source'], PaymentSetting::WALLET_SOURCE_ACCOUNTS)
		);

	}

	public function requirePayment(): bool {

		$this->expects([
			'source',
		]);

		return in_array($this['source'], PaymentSetting::WALLET_SOURCE_PAYMENTS);

	}

	public function acceptUpdateAccount(): bool {

		$this->expects([
			'source', 'accountingHash',
		]);

		return (
			in_array($this['source'], PaymentSetting::WALLET_SOURCE_ACCOUNTS) and
			$this['accountingHash'] === NULL
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('customer')
			->replaceCheck(function(\selling\Customer $eCustomer): bool {

				return $eCustomer->notEmpty() and \selling\Customer::model()
					->select(\selling\Customer::getSelection())
					->whereWallet('!=', NULL)
					->whereStatus(\selling\Customer::ACTIVE)
					->whereStructure($this['structure'])
					->get($eCustomer);

			});

		$l->property('amount')
			->addAfterCheck('positive', function(?float $amount): bool {

				// La ligne s'écrit à deux décimales : 0,004 € passerait ici et s'écrirait à zéro.
				return (round($amount, 2) > 0.0);

			})
			->addAfterCheck('bounds', function(?float $amount): bool {

				// Un débit ne fait que baisser le solde.
				if($this->isCredit() === FALSE) {
					return TRUE;
				}

				return WalletLib::acceptCredit($this['customer'], $amount);

			})
			->addAfterCheck('cashflowTooMuch', function(?float $amount): bool {

				// Cas où on ne construit pas le wallet basé sur un cashflow
				if(isset($this['cashflow']) === FALSE or $this['cashflow']->empty()) {
					return TRUE;
				}
				if($this['cashflow']['type'] === \bank\Cashflow::DEBIT) {
					$amount *= -1;
					return $amount >= $this['cashflow']->getReconciliationMissing();
				} else {
					return $amount <= $this['cashflow']->getReconciliationMissing();
				}

			});

		$l->property('balance')
			->addAfterCheck('bounds', function(?float $balance): bool {

				// Le solde s'écrit aussi sur la fiche du client, dont la colonne est plus étroite que la ligne. Seule la
				// taille de la colonne borne : un solde initial négatif reporte une dette (décidé le 2026-12-06), que le
				// minimum à zéro du schéma de la fiche refuserait.
				[, $max] = \selling\Customer::model()->getPropertyRange('wallet');

				return (abs($balance) <= $max);

			});

		$l->property('accountNumber')
			->addAfterCast('account', function(?string &$accountNumber) {

				if($this->requireAccount() or $this->exists()) {
					return (
						$accountNumber !== NULL and
						\account\AccountLabelLib::isValid($accountNumber)
					);
				} else {
					$accountNumber = NULL;
					return TRUE;
				}

			});

		$l->property('payment')
			// L'étape rend le règlement par $value et ne le pose pas sur l'élément : le `set` du
			// cadriciel tourne après elle et écraserait la propriété avec l'élément vide que le cast
			// fabrique, aucun champ `payment` n'étant posté.
			->addAfterCheck('built', function(mixed &$value, \PropertyList $l) {

				if($this->requirePayment() === FALSE) {
					return TRUE;
				}

				$value = new Payment([
					'source' => Payment::WALLET,
					'structure' => $this['structure'],
					'customer' => $this['customer'],
					'status' => Payment::PAID
				]);

				$value->build(['method', 'paidAt'], $l->input);

				return TRUE;

			});

	}

}
?>
