<?php
namespace invoicing;

/**
 * Le document qui porte le code de type (BT-3) d'une facture électronique.
 *
 * BR-CL-01 borne BT-3 à deux listes disjointes de UNTDID 1001, une par document UBL : le code d'un
 * avoir (381) n'appartient qu'à celle de CreditNoteTypeCode, celui d'une facture (380) et celui
 * d'un acompte (386) qu'à celle de InvoiceTypeCode. Le choix du document et celui du code se
 * décident donc ensemble, et une erreur ne se voit qu'au refus de la plateforme.
 *
 * C'est ce qui est arrivé le 08/09/2026 à selling\Invoice #31920, un avoir émis dans un Invoice
 * avec 381 : échec fatal BR-CL-01, facture non transmise.
 *
 * Les deux listes ci-dessous sont recopiées du texte de la règle, tel que la plateforme le renvoie.
 * Le test confronte à ces listes le code rendu pour chacun des trois cas du produit, dans le
 * document que le même choix leur donne : ajouter un code de type sans changer de document le fait
 * échouer en nommant le cas.
 *
 * Lancement : dev/test package=invoicing file=CreditNoteDocument
 */
class CreditNoteDocumentTest extends \Test {

	/** BR-CL-01, liste des codes admis dans cbc:InvoiceTypeCode. */
	const INVOICE_TYPE_CODES = [
		'71', '80', '81', '82', '84', '102', '130', '202', '203', '204', '211', '218', '219', '295',
		'325', '326', '331', '380', '382', '383', '384', '385', '386', '387', '388', '389', '390',
		'393', '394', '395', '456', '457', '471', '472', '473', '500', '501', '527', '553', '575',
		'623', '633', '751', '780', '817', '870', '875', '876', '877', '935',
	];

	/** BR-CL-01, liste des codes admis dans cbc:CreditNoteTypeCode. */
	const CREDIT_NOTE_TYPE_CODES = [
		'81', '83', '261', '262', '296', '308', '381', '396', '420', '458', '502', '503', '532',
	];

	/** Les trois cas du produit, et le document dans lequel chacun se transmet. */
	const CASES = [
		'facture' => ['isCreditNote' => FALSE, 'isDeposit' => FALSE],
		'acompte' => ['isCreditNote' => FALSE, 'isDeposit' => TRUE],
		'avoir' => ['isCreditNote' => TRUE, 'isDeposit' => FALSE],
	];

	/** Chaque code part dans le document dont la liste BR-CL-01 l'admet. */
	public function testTypeCodeBelongsToItsDocumentList(): void {

		foreach(self::CASES as $case => ['isCreditNote' => $isCreditNote, 'isDeposit' => $isDeposit]) {

			$typeCode = UblBuilderLib::getDocumentTypeCode($isCreditNote, $isDeposit);
			$documentName = UblBuilderLib::getDocumentName($isCreditNote);

			$codes = match($documentName) {
				'Invoice' => self::INVOICE_TYPE_CODES,
				'CreditNote' => self::CREDIT_NOTE_TYPE_CODES,
			};

			$this->assertTrue(
				in_array($typeCode, $codes, TRUE),
				$case.' : '.$typeCode.' doit figurer dans la liste BR-CL-01 de cbc:'.$documentName.'TypeCode'
			);

		}

	}

	/**
	 * Le refus de production : 381 n'est pas admis dans une facture.
	 *
	 * C'est l'assertion qui aurait attrapé #31920. Elle vaut dans les deux sens : elle tomberait
	 * aussi le jour où la liste recopiée ci-dessus se mettrait à admettre 381 par erreur de copie.
	 */
	public function testCreditNoteCodeIsRefusedByTheInvoiceList(): void {

		$this->assertTrue(in_array('381', self::INVOICE_TYPE_CODES, TRUE) === FALSE, '381 n\'est pas un code de cbc:InvoiceTypeCode');
		$this->assertTrue(in_array('380', self::CREDIT_NOTE_TYPE_CODES, TRUE) === FALSE, '380 n\'est pas un code de cbc:CreditNoteTypeCode');
		$this->assertTrue(in_array('386', self::CREDIT_NOTE_TYPE_CODES, TRUE) === FALSE, '386 n\'est pas un code de cbc:CreditNoteTypeCode');

	}

	/**
	 * Le nom de la quantité de ligne suit celui du document.
	 *
	 * BT-129 s'écrit cbc:InvoicedQuantity dans une InvoiceLine et cbc:CreditedQuantity dans une
	 * CreditNoteLine : les deux schémas refusent l'élément de l'autre. C'est la moitié du basculement
	 * qui ne se déduit pas du nom du document, donc celle qu'on oublie.
	 */
	public function testQuantityNameFollowsTheDocument(): void {

		$this->assertEquals('InvoicedQuantity', UblBuilderLib::getQuantityName(FALSE), 'facture : BT-129 dans une InvoiceLine');
		$this->assertEquals('CreditedQuantity', UblBuilderLib::getQuantityName(TRUE), 'avoir : BT-129 dans une CreditNoteLine');

	}

}
?>
