<?php
namespace proof;

/**
 * La marque « justificatif manquant » d'un groupe d'écritures saisi à la main (lot 6, L6f, R-101 à
 * R-106). Elle se tient par le hash du groupe, comme le rattachement d'un justificatif, et le suit
 * quand il est recréé (`OperationLib::replaceAccountingHash()`).
 */
class OperationMissingLib extends OperationMissingCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['reason', 'reasonText'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['reason', 'reasonText'];
	}

	public static function getByHash(string $hash): OperationMissing {

		return OperationMissing::model()
			->select(OperationMissing::getSelection())
			->whereHash($hash)
			->get();

	}

	/**
	 * Ce que le panneau du motif montre du groupe : ses écritures, son montant, celui des lignes hors
	 * des classes 4 et 5 qui portent l'étiquette (`OperationLib::fillOperations()`), à défaut ses
	 * débits, et la TVA qu'il déduit avec l'écriture qui la porte (CL-75, Q2).
	 */
	public static function fillGroup(OperationMissing $e): void {

		$cOperation = \journal\OperationLib::getByHash($e['hash']);

		$amount = 0.0;
		$debit = 0.0;

		foreach($cOperation as $eOperation) {

			if($eOperation['type'] === \journal\Operation::DEBIT) {
				$debit += $eOperation['amount'];
			}

			if(\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], [\account\AccountSetting::THIRD_PARTY_GENERAL_CLASS, \account\AccountSetting::FINANCIAL_GENERAL_CLASS]) === FALSE) {
				$amount += $eOperation['amount'];
			}

		}

		$e['cOperation'] = $cOperation;
		$e['amount'] = round(($amount > 0.0) ? $amount : $debit, 2);
		$e['vatDeductible'] = WithoutProofLib::getDeductibleVat($cOperation);
		$e['eOperationVat'] = WithoutProofLib::getDeductibleVatOperation($cOperation);

	}

	/**
	 * Un groupe se marque quand il est saisi à la main (R-107), qu'il pourrait recevoir un justificatif
	 * (R-101, R-102), qu'il n'en a aucun (R-61), qu'il n'est pas déjà marqué, que l'exercice est ouvert
	 * (R-23), qu'aucune facture électronique reçue ne le justifie déjà (R-106), ni un numéro de pièce
	 * (`OperationLib::isNumbered()`).
	 */
	public static function isMarkable(string $hash): bool {

		if(self::isWritten($hash) === FALSE) {
			return FALSE;
		}

		$date = \journal\Operation::model()
			->whereHash($hash)
			->getValue(new \Sql('MIN(date)'));

		return (
			$date !== NULL and
			ProofLib::isClosedDate($date) === FALSE and
			OperationLib::isAttachable($hash) and
			Operation::model()->whereHash($hash)->exists() === FALSE and
			OperationMissing::model()->whereHash($hash)->exists() === FALSE and
			\invoicing\Invoicing::model()->whereAccountingHash($hash)->exists() === FALSE and
			OperationLib::isNumbered([$hash]) === FALSE
		);

	}

	/**
	 * Seul un groupe saisi à la main se marque (R-107) : ceux que OTF génère (autoconsommation,
	 * à-nouveaux, inventaire, ventes importées) ont leur pièce ailleurs, et une reprise FEC garde ses
	 * justificatifs au cabinet.
	 */
	public static function isWritten(string $hash): bool {
		return str_ends_with($hash, \journal\JournalSetting::HASH_LETTER_WRITE);
	}

	public static function create(OperationMissing $e): void {

		$e->expects(['hash', 'reason', 'reasonText']);

		OperationMissing::model()->beginTransaction();

			parent::create($e);

			self::synchronizeTrace($e['hash']);

		OperationMissing::model()->commit();

	}

	public static function delete(OperationMissing $e): void {

		$e->expects(['id', 'hash']);

		OperationMissing::model()->beginTransaction();

			parent::delete($e);

			self::synchronizeTrace($e['hash']);

		OperationMissing::model()->commit();

	}

	public static function deleteByHash(string $hash): void {

		$eOperationMissing = self::getByHash($hash);

		if($eOperationMissing->notEmpty()) {
			self::delete($eOperationMissing);
		}

	}

	/**
	 * La trace de R-103 : un groupe marqué qui ne déduit aucune TVA compte ses charges sans TVA dans le
	 * cumul, un groupe qui en déduit ou qui n'est plus marqué n'y compte pas.
	 */
	public static function synchronizeTrace(string $hash): void {

		\journal\OperationLib::unmarkWithoutProof($hash);

		if(
			OperationMissing::model()->whereHash($hash)->exists() and
			WithoutProofLib::getDeductibleVat(\journal\OperationLib::getByHash($hash)) === 0.0
		) {
			\journal\OperationLib::markWithoutProof($hash);
		}

	}

	/**
	 * Suit un groupe recréé sous un autre hash (CL-71). Un groupe supprimé (`$hashNew` à NULL) emporte sa
	 * marque (CL-72), et ses écritures avec leur trace.
	 */
	public static function replaceHash(string $hash, ?string $hashNew): void {

		$eOperationMissing = self::getByHash($hash);

		if($eOperationMissing->empty()) {
			return;
		}

		if($hashNew === NULL) {
			self::delete($eOperationMissing);
			return;
		}

		$eOperationMissing['hash'] = $hashNew;

		self::update($eOperationMissing, ['hash']);

	}

	/**
	 * Un groupe marqué que l'on rattache à une opération bancaire se justifie désormais sur elle (R-102,
	 * CL-73) : sa marque passe à l'opération si celle-ci peut en porter une (`acceptProofStatus()`, une
	 * dépense sur exercice ouvert) et n'a ni marque, ni justificatif, ni dispense, et tombe sinon. Ce
	 * transfert n'est pas un retrait : la trace suit l'opération, elle reste tant que celle-ci est
	 * marquée justificatif manquant et tombe dans tous les autres cas (R-61, R-103). Appelée dans la
	 * transaction du rattachement, qui verse les écritures de `$hash` dans le groupe `$hashAttach`.
	 */
	public static function moveToCashflow(string $hash, string $hashAttach, \bank\Cashflow $eCashflow): void {

		$eOperationMissing = self::getByHash($hash);

		if($eOperationMissing->empty()) {
			return;
		}

		$eCashflow = \bank\CashflowLib::getById($eCashflow, ['id', 'type', 'date', 'status', 'proofStatus']);
		$hasProof = CashflowLib::getByCashflow($eCashflow)->notEmpty();

		OperationMissing::model()->beginTransaction();

			// La marque passe à l'opération, elle n'est pas retirée : delete() ferait tomber la trace
			parent::delete($eOperationMissing);

			if(
				$eCashflow['proofStatus'] === NULL and
				$hasProof === FALSE and
				$eCashflow->acceptProofStatus()
			) {

				$eCashflow['proofStatus'] = \bank\Cashflow::MISSING;
				$eCashflow['proofReason'] = $eOperationMissing['reason'];
				$eCashflow['proofReasonText'] = $eOperationMissing['reasonText'];

				\bank\CashflowLib::update($eCashflow, ['proofStatus']);

			}

			if($eCashflow['proofStatus'] !== \bank\Cashflow::MISSING) {
				\journal\OperationLib::unmarkWithoutProof($hashAttach);
			}

		OperationMissing::model()->commit();

	}

}
?>
