<?php
namespace bank;

/**
 * Le décor commun des tests du rapprochement d'un avoir : les documents des trois sources (vente,
 * facture de commercialisation, facture électronique), le panneau ouvert sur un mouvement, et la
 * lecture de ce qu'un rapprochement a écrit.
 *
 * Ce fichier ne porte aucun cas : `ReconciliationCreditNote` éprouve le rapprochement d'un avoir
 * seul, `ReconciliationCompensated` la facture et ses avoirs rapprochés en un geste.
 */
abstract class ReconciliationFixtureTest extends BankFixtureTest {

	const AMOUNT = 20.44;

	public function init(): void {

		parent::init();

		// Le rapprochement lit la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	/**
	 * Une facture électronique du tiers du décor, dont le type et le signe sont ce que le cas éprouve.
	 *
	 * Nous ne sommes jamais nous-mêmes un tiers : il loge dans `seller` sur une facture reçue et dans
	 * `buyer` sur une facture émise.
	 */
	protected function createInvoicing(string $direction, int $type, float $price): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => $direction,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => $type,
			'date' => date('Y-m-d'),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => match($direction) {
				\invoicing\Invoicing::IN => $this->getThirdParty(),
				\invoicing\Invoicing::OUT => new \thirdParty\ThirdParty(),
			},
			'buyer' => match($direction) {
				\invoicing\Invoicing::IN => new \thirdParty\ThirdParty(),
				\invoicing\Invoicing::OUT => $this->getThirdParty(),
			},
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => $price,
			'priceIncludingVat' => $price,
			'netPriceIncludingVat' => $price,
			'hasVat' => FALSE,
			'vat' => 0.0,
			// Hors des statuts de acceptPaymentSent() : rapprocher une facture approuvée émet un fr:211
			// vers la PA, que la structure de test ne peut pas joindre, et le cas n'en dit rien
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_SENT,
			'visible' => TRUE,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	/** Un règlement saisi à la main, du signe de la facture qu'il règle. */
	protected function createPayment(\invoicing\Invoicing $eInvoicing): \payment\Payment {

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => $eInvoicing,
			'structure' => $this->eStructure,
			'amountIncludingVat' => $eInvoicing['netPriceIncludingVat'],
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => date('Y-m-d'),
		]);

		\payment\Payment::model()->insert($ePayment);

		return $ePayment;

	}

	/**
	 * Le panneau ouvert sur un mouvement du sens demandé, pour le tiers du décor. Un mouvement non
	 * persisté suffit (`buildCashflow()`).
	 */
	protected function buildReconciliation(string $type): Reconciliation {

		return new Reconciliation([
			'cashflow' => $this->buildCashflow($type, self::AMOUNT),
			'amount' => self::AMOUNT,
		]);

	}

	protected function getMissing(Cashflow $eCashflow): float {

		return round(CashflowLib::getById($eCashflow['id'])->getReconciliationMissing(), 2);

	}

	protected function getReconciliationAmounts(Cashflow $eCashflow): array {

		return Reconciliation::model()
			->select(['id', 'amount'])
			->whereCashflow($eCashflow)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->getColumn('amount');

	}

	/** Le règlement vit dans la base commune, le mouvement dans celle de sa structure : l'id du mouvement n'est unique que dans cette base. */
	protected function getPaymentAmounts(Cashflow $eCashflow): array {

		return \payment\Payment::model()
			->select(['id', 'amountIncludingVat'])
			->whereStructure($this->eStructure)
			->whereCashflow($eCashflow)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->getColumn('amountIncludingVat');

	}

	protected function getSign(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $eElement): int {

		return ($eElement['priceIncludingVat'] < 0) ? -1 : 1;

	}

}
?>
