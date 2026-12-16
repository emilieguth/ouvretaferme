<?php
namespace cash;

class CsvUi {

	public static function getReference(Cash $eCash): ?string {

		return match($eCash['source']) {

			Cash::SELL_SALE => s("Vente n°{value}", $eCash['sale']['document']),
			Cash::SELL_INVOICE => s("Facture n°{value}", $eCash['invoice']['number']),
			Cash::INVOICING => ($eCash['invoicing']['number'] === NULL) ? NULL : s("Facture n°{value}", $eCash['invoicing']['number']),
			default => NULL

		};

	}

	public function getExportHeader(): array {

		return [
			s("Caisse"),
			s("Mode de règlement"),
			s("Opération"),
			s("Date"),
			s("Nature de l'opération"),
			s("Mouvement"),
			s("Montant HT"),
			s("Montant TTC"),
			s("TVA"),
			s("Taux de TVA"),
			s("Client"),
			s("Numéro de client"),
			s("Référence"),
			s("Solde de la caisse"),
		];

	}

}
?>
