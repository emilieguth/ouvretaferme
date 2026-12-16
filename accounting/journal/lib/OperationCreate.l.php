<?php
namespace journal;

/**
 * L'enregistrement de « Ajouter une écriture », depuis le formulaire (`operation:doCreate`) comme depuis
 * l'écriture de plusieurs justificatifs à la fois (`\proof\WritingBatchLib::write()`), qui lui donne l'entrée
 * que le formulaire aurait postée : une seule suite de contrôles et d'écritures pour les deux.
 */
class OperationCreateLib {

	/**
	 * Enregistre la saisie de `$input`, la grille telle que le formulaire la poste, et rend ses écritures avec les
	 * groupes qu'elle a créés : le sien, puis celui du règlement quand un associé ou une opération bancaire a payé,
	 * que le livre journal montre ensemble à l'arrivée (décidé le 2026-12-14). Un
	 * refus lève le `FailAction` de la chaîne d'erreur : rendu avant la transaction, il n'a rien ouvert ; rendu
	 * dedans, il l'annule d'abord. `$upload` porte le fichier joint à une saisie sans justificatif
	 * (`eProof`, `eFile`), que `ProofLib::buildDeposit()` a déjà jugé. `$hashLetter`, `$occurredAt` et `$cashLedgerAmounts`
	 * viennent du produit, jamais de la saisie : la lettre du groupe (`OperationLib::prepareOperations()`), la date de
	 * survenance de toutes ses lignes, quand elle précède la date d'écriture (PCG art. 1031-4), et ce que la correction
	 * d'un cahier porte sur son compte.
	 *
	 * @param array{eProof: \proof\Proof, eFile: \proof\File}|null $upload
	 * @return array{cOperation: \Collection, hashes: string[]}
	 */
	public static function create(\structure\Structure $eStructure, array $input, ?array $upload = NULL, string $hashLetter = '', ?string $occurredAt = NULL, array $cashLedgerAmounts = []): array {

		$fw = new \FailWatch();

		$hasProof = (isset($input['proof']) and $eStructure->canProof());
		$paidBy = var_filter($input['paidBy'] ?? NULL, '?string');

		$isAssociate = ($hasProof and $paidBy === \proof\WritingLib::ASSOCIATE);
		$associates = [];

		if($isAssociate) {

			// Le refus se rend avant la transaction, comme checkJournal() le rejuge ensuite : « Un associé » que ni
			// l'exercice de la pièce ni celui de « Payé le » ne proposent ; une pièce introuvable s'y refuse
			$eProof = \proof\WritingLib::getProof(var_filter($input['proof'], 'int'));

			if($eProof->notEmpty()) {

				$paidAt = var_filter($input['paidAt'] ?? NULL, '?string') ?: $eProof['date'];

				$eFinancialYearPaid = ($paidAt !== NULL and \util\DateLib::isValid($paidAt))
					? \financialYear\FinancialYearLib::getOpenFinancialYearByDate($paidAt)
					: new \financialYear\FinancialYear();

				if(
					\proof\WithoutProofLib::getKind(\proof\WritingLib::getFinancialYearForJournal($eProof, $eStructure['eFinancialYear'])) === \proof\WithoutProofLib::INDIVIDUAL and
					($eFinancialYearPaid->empty() or \proof\WithoutProofLib::getKind($eFinancialYearPaid) === \proof\WithoutProofLib::INDIVIDUAL)
				) {
					throw new \NotExpectedAction('Payer');
				}

			}

			$associates = \proof\WritingLib::getAssociates($input);
			$fw->validate();

		}

		// Le refus se rend avant la transaction : une ligne sans compte n'a rien à écrire
		OperationLib::checkAccountNumbers($input, array_keys($associates));

		$fw->validate();

		Operation::model()->beginTransaction();

		$eCashflow = new \bank\Cashflow();
		$isAssociateSettlement = FALSE;

		// Le justificatif se juge avant la première écriture : celles de la saisie ne doivent pas compter
		// parmi les écritures qui le ferment
		if($hasProof) {

			$checked = \proof\WritingLib::checkJournal($eStructure, var_filter($input['proof'], 'int'), $paidBy, $input);
			$eCashflow = $checked['eCashflow'];
			$isAssociateSettlement = $checked['isAssociateSettlement'];

			// Payée par un associé, la saisie prend l'exercice du paiement en trésorerie, et le compte courant de
			// l'associé dans la grille, sauf quand la facture s'écrit au 401 et l'associé dans son règlement
			$input = \proof\WritingLib::applyPaidAt($input, $checked);

			if($isAssociate and $isAssociateSettlement === FALSE and $fw->ok()) {
				$input = \proof\WritingLib::createAssociate($input, $associates);
			}

			if($fw->ok()) {
				\proof\WritingLib::checkPatternVat($eStructure, $checked['eProof'], PatternLib::getById(var_filter($input['pattern'] ?? NULL, '?int')), $checked['eFinancialYear'], $input);
			}

		}

		// En trésorerie, l'opération paie la charge dans le même groupe, qui porte sa banque. À l'engagement,
		// la facture s'écrit seule, et son règlement à part, depuis la ligne du fournisseur.
		$isCashflowGroup = ($eCashflow->notEmpty() and $checked['eFinancialYear']->isAccrualEnabled() === FALSE);

		if($isCashflowGroup) {
			$input['paymentMethod'] = $eCashflow['suggestedMethod']['id'];
			$input['paymentDate'] = $eCashflow['date'];
		}

		$cOperation = new \Collection();

		if($fw->ok()) {

			$cOperation = OperationLib::prepareOperations($eStructure, $input, eCashflow: $isCashflowGroup ? $eCashflow : new \bank\Cashflow(), hashLetter: $hashLetter, manualFrom: CashReceiptsBookLib::FROM_JOURNAL, cashLedgerAmounts: $cashLedgerAmounts);

			// Un refus de prepareOperations() a déjà dit pourquoi rien n'est enregistré
			if($cOperation->empty() === TRUE and $fw->ok()) {
				\Fail::log('Operation::allocate.noOperation');
			}

		}

		\financialYear\HasVatLib::checkOperations($eStructure, $cOperation);

		$hasProof = ($hasProof and $cOperation->notEmpty());

		// Un groupe issu d'une opération bancaire se justifie par elle (OperationLib::applyAttachable()), et le
		// justificatif lui est déjà rapproché
		$hasProofOperation = ($hasProof and $isCashflowGroup === FALSE);
		$eProofOperation = new \proof\Operation();
		$cOperationSettlement = new \Collection();

		if($hasProof) {

			if(\proof\WritingLib::hasEmployeeWithoutThirdParty($cOperation)) {
				\Fail::log('Operation::paidBy.thirdPartyEmployee');
			}

			if(\proof\WritingLib::hasSupplierWithoutThirdParty($cOperation)) {
				\Fail::log('Operation::paidBy.thirdPartySupplier');
			}

			if($hasProofOperation) {

				$eProofOperation->build(\proof\OperationLib::getPropertiesCreate(), [
					'proof' => $input['proof'],
					'hash' => $cOperation->first()['hash'],
				]);

			}

			if($fw->ok() and $eCashflow->notEmpty() and $isCashflowGroup === FALSE) {

				$eOperationInvoice = \proof\WritingLib::getSupplierOperation($cOperation, $checked['eProof']);

				$cOperationSettlement = \preaccounting\BankLib::createSettlement($eStructure, $eCashflow, $eOperationInvoice, $eOperationInvoice['hash'], $checked['eFinancialYear'], JournalSetting::HASH_LETTER_CASHFLOW);

				if($cOperationSettlement->empty()) {
					Operation::fail('paidBy.cashflowGone');
				}

			}

			if($fw->ok() and $isAssociateSettlement) {

				$eAccountAssociate = \proof\WritingLib::getAssociateAccount($paidBy, $associates, $checked);
				$cOperationSettlement = \proof\WritingLib::createAssociateSettlement($eStructure, $cOperation, $checked['eProof'], $eAccountAssociate, $checked);

				// Le règlement tombe dans l'exercice de « Payé le », qui peut ne pas être celui de la facture
				\financialYear\HasVatLib::checkOperations($eStructure, $cOperationSettlement);

			}

		}

		// Dernier geste avant la décision : ses refus tombent dans la chaîne d'erreur, que rollBack() défait
		if($upload !== NULL and $fw->ok()) {
			\proof\ProofLib::createByHash($upload['eProof'], $upload['eFile'], $cOperation->first()['hash']);
		}

		$fw->validate(onKo: fn() => Operation::model()->rollBack());

		// Les lignes que la saisie a fait naître autour des siennes, la TVA comprise, prennent la même survenance
		if($occurredAt !== NULL) {

			foreach(OperationLib::getByHash($cOperation->first()['hash']) as $eOperation) {
				$eOperation['occurredAt'] = $occurredAt;
				OperationLib::update($eOperation, ['occurredAt']);
			}

		}

		if($hasProofOperation) {
			\proof\OperationLib::create($eProofOperation);
		}

		if($eCashflow->notEmpty()) {
			\preaccounting\SuggestionLib::deleteBy($eCashflow, new \selling\Invoice());
		}

		// L'historique de la fiche du justificatif raconte les écritures qu'il a fait naître, et compte celles du groupe
		// où elle mène : un règlement en porte un autre, rapproché de son opération bancaire
		if($hasProof) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_WRITE, [
				'proof' => $checked['eProof'],
				'hash' => $cOperation->first()['hash'],
				'nOperation' => $cOperation->count(),
			]);
		}

		Operation::model()->commit();

		$ePattern = PatternLib::getById(var_filter($input['pattern'] ?? NULL, '?int'));

		if($ePattern->notEmpty()) {
			PatternLib::incrementUsed($ePattern);
		}

		return [
			'cOperation' => $cOperation,
			'hashes' => array_values(array_unique([$cOperation->first()['hash'], ...$cOperationSettlement->getColumn('hash')])),
		];

	}

}
?>
