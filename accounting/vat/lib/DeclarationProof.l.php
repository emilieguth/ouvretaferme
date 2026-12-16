<?php
namespace vat;

/**
 * Les factures citées par une première demande de remboursement de 3519 (R-86). Chaque ligne fige ce que la demande
 * déclare du justificatif choisi : il reste corrigible après l'envoi, la demande envoyée non.
 */
class DeclarationProofLib extends DeclarationProofCrud {

	// Le commentaire d'une première demande cite cinq factures au plus, une par zone (vol. II 2.1.3.2.2, vol. III 3.2.3.4)
	const int MAXIMUM = \company\DgfipLib::TEXT_ZONES;

	const array PROOF_PROPERTIES = ['id', 'direction', 'status', 'nature', 'thirdParty' => ['name'], 'thirdPartyName', 'number', 'date', 'amount', 'vatByRate', 'currency'];

	public static function getByDeclaration(Declaration $eDeclaration): \Collection {

		return DeclarationProof::model()
			->select(DeclarationProof::getSelection())
			->whereDeclaration($eDeclaration)
			->getCollection(index: 'proof');

	}

	/**
	 * Les cinq justificatifs d'achat de la période dont la TVA déductible est la plus forte, que la demande propose
	 * (R-86). La TVA vit dans un json par taux : le tri se fait ici, sur les seuls justificatifs qui la portent.
	 *
	 * @return array<int, array{proof: \proof\Proof, thirdPartyName: string, number: string, date: string, amount: float, vat: float}>
	 */
	public static function getSuggested(Declaration $eDeclaration): array {

		$eDeclaration->expects(['from', 'to']);

		$cProof = \proof\Proof::model()
			->select(self::PROOF_PROPERTIES)
			->whereDirection(\proof\Proof::IN)
			->whereStatus(\proof\Proof::ACTIVE)
			->whereDate('BETWEEN', new \Sql(\proof\Proof::model()->format($eDeclaration['from']).' AND '.\proof\Proof::model()->format($eDeclaration['to'])))
			->whereNumber('!=', NULL)
			->whereAmount('!=', NULL)
			->getCollection();

		$invoices = [];

		foreach($cProof as $eProof) {

			$invoice = self::getInvoice($eProof);

			if($invoice !== NULL) {
				$invoices[] = $invoice;
			}

		}

		usort($invoices, fn(array $invoice1, array $invoice2) => $invoice2['vat'] <=> $invoice1['vat']);

		return array_slice($invoices, 0, self::MAXIMUM);

	}

	/**
	 * Ce qu'une demande retient d'un justificatif d'achat actif : le fournisseur, le numéro, la date, le TTC en euros et
	 * la TVA déductible. Un justificatif à qui l'une manque n'identifie pas une facture pour le service (R-86), ni un
	 * autre document (devis, bon de livraison), ni un mouvement d'espèces, ni un échéancier, qui ne dit pas la TVA d'une
	 * échéance, même quand il les porte, ni un paiement d'impôt, une relance ou un bulletin de paie, qui ne sont pas
	 * des factures.
	 *
	 * @return array{proof: \proof\Proof, thirdPartyName: string, number: string, date: string, amount: float, vat: float}|null
	 */
	public static function getInvoice(\proof\Proof $eProof): ?array {

		$eProof->expects(['direction', 'status', 'nature', 'thirdParty', 'thirdPartyName', 'number', 'date', 'amount', 'vatByRate', 'currency']);

		if(
			$eProof['direction'] !== \proof\Proof::IN or
			$eProof['status'] !== \proof\Proof::ACTIVE or
			$eProof->isOther() or
			$eProof->isCashMovement() or
			$eProof->isPaymentSchedule() or
			$eProof->isTaxPayment() or
			$eProof->isReminder() or
			$eProof->isPayslip() or
			$eProof->isBankStatement() or
			$eProof->getCurrency() !== 'EUR'
		) {
			return NULL;
		}

		$vat = round(array_sum(array_column($eProof['vatByRate'] ?? [], 'amount')), 2);

		$invoice = [
			'proof' => $eProof,
			'thirdPartyName' => $eProof->getThirdPartyName(),
			'number' => $eProof['number'],
			'date' => $eProof['date'],
			'amount' => $eProof['amount'],
			'vat' => $vat,
		];

		if(
			in_array(NULL, $invoice, TRUE) or
			$invoice['thirdPartyName'] === '' or
			$invoice['vat'] <= 0.0
		) {
			return NULL;
		}

		return $invoice;

	}

	/**
	 * Aligne les factures de la demande sur les justificatifs choisis, en figeant de nouveau ce que chacun déclare. Le POST
	 * ne porte que des ids : chaque justificatif se relit sous verrou dans la base de la structure, qui en garantit
	 * l'appartenance.
	 *
	 * @param int[] $proofIds
	 */
	public static function synchronizeDeclaration(Declaration $eDeclaration, array $proofIds): void {

		$eDeclaration->expects(['id']);

		$proofIds = array_values(array_unique(array_map(intval(...), $proofIds)));

		if($proofIds === []) {
			\Fail::log('DeclarationProof::proof.empty');
			return;
		}

		if(count($proofIds) > self::MAXIMUM) {
			\Fail::log('DeclarationProof::proof.maximum', [self::MAXIMUM]);
			return;
		}

		DeclarationProof::model()->beginTransaction();

			$cProof = \proof\Proof::model()
				->select(self::PROOF_PROPERTIES)
				->whereId('IN', $proofIds)
				->option('for-update')
				->getCollection(index: 'id');

			$invoices = [];

			foreach($proofIds as $proofId) {

				$invoice = $cProof->offsetExists($proofId) ? self::getInvoice($cProof[$proofId]) : NULL;

				// Rien n'est encore écrit : la transaction se ferme sans rollBack(), qui défait aussi celle de l'appelant,
				// rollBack() vidant toute la pile (framework/core/Module.php)
				if($invoice === NULL) {
					DeclarationProof::model()->commit();
					\Fail::log('DeclarationProof::proof.invoice');
					return;
				}

				$invoices[] = $invoice;

			}

			self::deleteByDeclaration($eDeclaration);

			foreach($invoices as $invoice) {

				self::create(new DeclarationProof([
					'declaration' => $eDeclaration,
				] + $invoice));

			}

		DeclarationProof::model()->commit();

	}

	public static function deleteByDeclaration(Declaration $eDeclaration): void {

		$cDeclarationProof = DeclarationProof::model()
			->select('id')
			->whereDeclaration($eDeclaration)
			->getCollection();

		foreach($cDeclarationProof as $eDeclarationProof) {
			self::delete($eDeclarationProof);
		}

	}

	public static function deleteByFinancialYear(\financialYear\FinancialYear $eFinancialYear): void {

		$cDeclarationProof = DeclarationProof::model()
			->select('id')
			->whereDeclaration('IN', new DeclarationModel()->select('id')->whereFinancialYear($eFinancialYear)->getSql())
			->getCollection();

		foreach($cDeclarationProof as $eDeclarationProof) {
			self::delete($eDeclarationProof);
		}

	}

}
?>
