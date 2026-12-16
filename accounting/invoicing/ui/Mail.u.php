<?php
namespace invoicing;

Class MailUi {

	public function getIncomingInvoicingMail(\structure\Structure $eStructure, \invoicing\Invoicing $eInvoicing): array {

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("Vous venez de recevoir une nouvelle facture électronique.").'</p>';

		return \main\MailSoftwareUi::format(
			s("Une nouvelle facture électronique est arrivée"),
			$content,
			facts: [
				s("De") => encode($eInvoicing['seller']['name']),
				s("Référence") => encode($eInvoicing['number']),
				s("Montant") => \util\TextUi::money($eInvoicing['netPriceIncludingVat'], precision: 2),
			],
			buttonLabel: s("Consulter la facture en ligne"),
			buttonUrl: \Lime::getUrl().InvoicingUi::url($eInvoicing),
			attachment: s("Duplicata de la facture au format PDF"),
			footer: FALSE
		);

	}

}
