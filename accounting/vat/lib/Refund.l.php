<?php
namespace vat;

/**
 * Le PDF de la demande de remboursement de crédit de TVA.
 *
 * Généré à la demande et jamais conservé : la demande se modifie tant que la déclaration n'est pas
 * comptabilisée, et le document doit toujours dire ce qu'elle porte.
 */
class RefundLib {

	public static function generatePdf(\structure\Structure $eStructure, Declaration $eDeclaration): string {

		$url = \Lime::getUrl().\structure\StructureUi::urlConnected('/vat/pdf:refund', $eStructure).'&id='.$eDeclaration['id'];

		return \overview\PdfLib::build($url, new RefundUi()->getTitle(), \financialYear\PdfUi::getFooter(), NULL);

	}

}
?>
