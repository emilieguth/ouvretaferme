<?php
namespace payment;

/**
 * Le passage des règlements en comptabilité. `setImported()` et `cancelAccounting()` sont les seuls endroits du
 * produit qui posent ou retirent l'empreinte d'un règlement (`accountingHash`), en dehors de la remise à zéro de la
 * comptabilité et de `journal\OperationLib::replaceAccountingHash()`. Chaque pose et chaque retrait écrit sa ligne à
 * l'historique de la facture réglée (`selling\HistoryLib::createByPayments()`), sauf quand `replaceAccountingHash()`
 * remplace l'empreinte du règlement par une empreinte neuve (renommage du groupe, pièce réécrite, affectation du
 * résultat refaite), le règlement restant alors en comptabilité (`InvoiceHistorySentinel`). `setImportedByExternal()`
 * et `setImportedByWallet()` écrivent la ligne d'entrée sans poser d'empreinte : le retrait retrouve ces règlements
 * par l'empreinte de la ligne du cahier ou de la cagnotte (`preaccounting\ImportLib::getPaymentsByExternal()`) et
 * leur écrit sa ligne avec celle des autres (`withExternal()`).
 */
class PaymentAccountingLib extends PaymentCrud {

	public static function setImported(Payment $ePayment, string $hash): void {

		if($ePayment->exists() === FALSE) {
			throw new \NotExpectedAction();
		}

		self::createHistory(Payment::model()->whereId($ePayment), $hash);

		Payment::model()->update($ePayment, ['accountingHash' => $hash]);

		PaymentLib::close($ePayment);

	}

	/**
	 * Écrit à l'historique la ligne `invoice-payment-accounted` des factures que règlent les règlements de
	 * `$eElement`, sauf pour une facture dont un règlement porte déjà l'empreinte `$hash` (`createHistory()`), et rien
	 * d'autre. Aucun règlement ne reçoit l'empreinte ici : un règlement garde celle de la pièce qui l'a fait entrer en
	 * comptabilité (`setImported()`).
	 */
	public static function setImportedByExternal(\selling\Sale|\selling\Invoice $eElement, string $hash): void {

		if($eElement->exists() === FALSE) {
			throw new \NotExpectedAction();
		}

		self::createHistory(Payment::model()
			->whereInvoice($eElement, if: $eElement instanceof \selling\Invoice)
			->whereSale($eElement, if: $eElement instanceof \selling\Sale), $hash);

	}

	/**
	 * Écrit à l'historique la ligne `invoice-payment-accounted` des factures que règlent les règlements payés par la
	 * cagnotte `$eWallet`, sauf pour une facture dont un règlement porte déjà l'empreinte `$hash` (`createHistory()`),
	 * et rien d'autre. Aucun règlement ne reçoit l'empreinte ici.
	 */
	public static function setImportedByWallet(Wallet $eWallet, string $hash): void {

		if($eWallet->exists() === FALSE) {
			throw new \NotExpectedAction();
		}

		self::createHistory(Payment::model()->whereMethodWallet($eWallet), $hash);

	}

	/**
	 * Supprime le lien entre le paiement et la comptabilité. Un hash n'est unique que dans sa structure : dans la
	 * base commune, sans cette borne, le règlement d'une autre structure qui porte le même hash serait délié.
	 * Les règlements que l'import d'une ligne du cahier ou d'une cagnotte a dits intégrés sans leur poser
	 * l'empreinte suivent celle de la ligne ou de la cagnotte, qui reste sur les écritures : leur ligne de
	 * retrait vient de `journal\OperationLib::replaceAccountingHash()` quand ces écritures sont supprimées.
	 */
	public static function cancelAccounting(\structure\Structure $eStructure, string $hash): void {

		$cPayment = \selling\HistoryLib::getPaymentsWithInvoice(Payment::model()
			->whereStructure($eStructure)
			->whereAccountingHash($hash));

		Payment::model()
			->whereStructure($eStructure)
			->whereAccountingHash($hash)
			->update(['accountingHash' => NULL, 'accountingDifference' => NULL]);

		\selling\HistoryLib::createByPayments($cPayment, 'invoice-payment-unaccounted');

	}

	/**
	 * Les règlements `$cPayment`, qui portent l'empreinte retirée, et ceux de `$cPaymentExternal` dont la facture
	 * n'en a aucun parmi eux : à l'entrée, `createHistory()` n'écrit rien par le document pour une facture dont un
	 * règlement porte déjà l'empreinte, et `selling\HistoryLib::createByPayments()` n'écrit qu'une ligne par facture.
	 */
	public static function withExternal(\Collection $cPayment, \Collection $cPaymentExternal): \Collection {

		$invoices = $cPayment->getColumnCollection('invoice')->getIds();

		foreach($cPaymentExternal as $ePayment) {
			if(in_array($ePayment['invoice']['id'], $invoices) === FALSE) {
				$cPayment[] = $ePayment;
			}
		}

		return $cPayment;

	}

	/**
	 * La ligne d'historique des factures réglées par les règlements que `$mPayment` désigne, pour l'empreinte
	 * `$hash`. Un règlement qui la porte déjà n'écrit rien, et une facture dont un règlement la porte déjà non
	 * plus : l'import d'une ligne passe d'abord le règlement de la ligne (`setImported()`), puis son document
	 * (`setImportedByExternal()`, `preaccounting\ImportLib`), et l'empreinte n'est unique que dans sa structure,
	 * d'où la borne sur celle des règlements.
	 */
	private static function createHistory(PaymentModel $mPayment, string $hash): void {

		$cPayment = $mPayment
			->select(['id', 'structure', 'invoice', 'accountingHash'])
			->whereInvoice('!=', NULL)
			->getCollection()
			->find(fn(Payment $ePayment) => $ePayment['accountingHash'] !== $hash);

		if($cPayment->empty()) {
			return;
		}

		$invoicesDone = Payment::model()
			->whereStructure($cPayment->first()['structure'])
			->whereInvoice('IN', $cPayment->getColumnCollection('invoice'))
			->whereAccountingHash($hash)
			->getColumn('invoice')
			->getIds();

		\selling\HistoryLib::createByPayments(
			$cPayment->find(fn(Payment $ePayment) => in_array($ePayment['invoice']['id'], $invoicesDone) === FALSE),
			'invoice-payment-accounted'
		);

	}

}
?>
