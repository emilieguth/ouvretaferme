<?php
namespace preaccounting;

class Suggestion extends SuggestionElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
				'cashflow' => \bank\Cashflow::getSelection(),
				'payment' => \payment\PaymentElement::getSelection() + [
					'invoice' => \selling\InvoiceElement::getSelection() + ['customer' => \selling\Customer::getSelection()],
					'invoicing' => \invoicing\InvoicingElement::getSelection(),
					'sale' => \selling\SaleElement::getSelection(),
					'method' => \payment\MethodElement::getSelection(),
				],
				'paymentMethod' => \payment\MethodElement::getSelection(),
				'invoice' => \selling\InvoiceElement::getSelection() + ['customer' => \selling\Customer::getSelection()],
				'invoicing' => \invoicing\InvoicingElement::getSelection() + ['seller' => \thirdParty\ThirdPartyElement::getSelection(), 'buyer' => \thirdParty\ThirdPartyElement::getSelection()],
			];
	}

	public static function properties(\PropertyList $l): void {

		$l->property('paymentMethod')
			->addAfterCheck('owned', function(\payment\Method $eMethod): bool {

				if($eMethod->empty()) {
					return TRUE;
				}

				return \payment\MethodLib::deferred(\structure\Structure::getConnected())->offsetExists($eMethod['id']);

			})
			->addAfterCheck('purchase', function(\payment\Method $eMethod): bool {

				if($eMethod->empty() or $this->isPurchase() === FALSE) {
					return TRUE;
				}

				return \payment\MethodLib::getForPurchase(\structure\Structure::getConnected())->offsetExists($eMethod['id']);

			})
			// Une vente se rapproche d'une opération bancaire avec un mode dont l'argent arrive sur le relevé, comme au
			// panneau de rapprochement (`\bank\ReconciliationLib::getMethodsForSale()`)
			->addAfterCheck('sale', function(\payment\Method $eMethod): bool {

				if($eMethod->empty() or $this->isPurchase()) {
					return TRUE;
				}

				return \bank\ReconciliationLib::getMethodsForSale(\structure\Structure::getConnected())->offsetExists($eMethod['id']);

			})
			// Une ligne de banque Stripe se rapproche par le cahier de caisse Stripe (décidé le 2026-12-02), comme au panneau
			// de rapprochement (`\bank\Reconciliation`, étape `online`)
			->addAfterCheck('online', function(\payment\Method $eMethod): bool {

				if($eMethod->empty()) {
					return TRUE;
				}

				// Le mode posté n'est qu'un identifiant : il se lit parmi ceux de la structure, que l'étape `owned` a vérifiés
				$cMethod = \payment\MethodLib::deferred(\structure\Structure::getConnected());

				return (
					$cMethod->offsetExists($eMethod['id']) === FALSE or
					$cMethod[$eMethod['id']]->isOnline() === FALSE
				);

			});

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptIgnore(): bool {

		return $this['status'] === \preaccounting\Suggestion::WAITING;

	}

	public function acceptReconciliate(): bool {

		if($this['status'] !== \preaccounting\Suggestion::WAITING) {
			return FALSE;
		}

		if($this->isPurchase()) {
			return $this->acceptPurchaseMethod();
		}

		// Une ligne de banque Stripe ne crée pas de carte en ligne sur une pièce (`\bank\ReconciliationLib::create()`)
		return (
			$this['paymentMethod']->notEmpty() and
			$this['paymentMethod']->isOnline() === FALSE
		);

	}

	/**
	 * Un achat en attente se rapproche avec le mode du règlement que la structure a déjà enregistré, quel
	 * qu'il soit (décidé le 2026-11-24), et sinon avec un mode qui paie un fournisseur : ce que la structure
	 * propose à ses clients n'en dit rien. Le règlement est posé par `SuggestionLib::preparePaymentRecorded()`.
	 * Une vente, ou une proposition qui n'attend plus, n'est pas concernée.
	 */
	public function acceptPurchaseMethod(): bool {

		if(
			$this['status'] !== \preaccounting\Suggestion::WAITING or
			$this->isPurchase() === FALSE
		) {
			return TRUE;
		}

		$this->expects(['paymentRecorded']);

		return (
			$this['paymentRecorded']->notEmpty() or
			($this['paymentMethod']->notEmpty() and $this['paymentMethod']->acceptPurchase())
		);

	}

	/**
	 * Une proposition règle un achat quand elle porte une facture électronique dont la structure est
	 * l'acheteur : une auto-facture reçue la fait vendeur (`\invoicing\Invoicing::isBuyer()`), et reste une
	 * vente.
	 */
	public function isPurchase(): bool {

		$this->expects(['source', 'invoicing']);

		return (
			$this['source'] === Suggestion::INVOICING and
			$this['invoicing']->notEmpty() and
			$this['invoicing']->isBuyer()
		);

	}

	public function acceptUpdate(): bool {

		return $this['status'] === Suggestion::WAITING;

	}

}
?>
