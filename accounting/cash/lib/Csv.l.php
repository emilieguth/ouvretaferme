<?php
namespace cash;

class CsvLib {

	public static function getExport(string $from, string $to, bool $isCashReceipts): array {

		$cCash = Cash::model()
			->select(CashElement::getSelection() + [
				'register' => [
					'paymentMethod' => ['name']
				],
				'customer' => ['name', 'number'],
				'sale' => ['document'],
				'invoice' => ['number'],
				'invoicing' => ['number']
			])
			->whereDate('BETWEEN', new \Sql(Cash::model()->format($from).' AND '.Cash::model()->format($to)))
			->whereStatus(Cash::VALID)
			->sort([
				'register' => SORT_ASC,
				'position' => SORT_ASC
			])
			->getCollection();

		$output = [
			new CsvUi()->getExportHeader()
		];

		foreach($cCash as $eCash) {

			$output[] = [
				$eCash['register']['id'],
				$eCash['register']['paymentMethod']['name'],
				$eCash['position'],
				\util\DateUi::numeric($eCash['date']),
				CashUi::getText($eCash['source'], $eCash['type'], $isCashReceipts, $eCash['date']),
				CashUi::getTypeLabel($eCash['type'], $isCashReceipts),
				\util\TextUi::csvNumber($eCash['amountExcludingVat']),
				\util\TextUi::csvNumber($eCash['amountIncludingVat']),
				\util\TextUi::csvNumber($eCash['vat']),
				\util\TextUi::csvNumber($eCash['vatRate']),
				$eCash['customer']->empty() ? NULL : $eCash['customer']['name'],
				$eCash['customer']->empty() ? NULL : $eCash['customer']['number'],
				CsvUi::getReference($eCash),
				\util\TextUi::csvNumber($eCash['balance']),
			];

		}

		return $output;

	}

}
?>
