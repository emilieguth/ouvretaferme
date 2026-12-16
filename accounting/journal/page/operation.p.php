<?php
new \journal\OperationPage(function($data) {
	\user\ConnectionLib::checkLogged();

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

})
	->quick(['document', 'document', 'thirdParty', 'description'], action: function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_OPERATION_QUICK, ['operation' => $data->e, 'property' => POST('property')]);

		throw new ReloadLayerAction();

	}, validate: ['canUpdate', 'acceptUpdateQuick'])
	->read(['/@/journal/operation/{id}', '/journal/operation/'], function($data) {

		$cOperation = \journal\OperationLib::getByHash($data->e['hash']);

		$data->e = $cOperation[$data->e['id']];

		// Le groupe entier, avant que la ligne suivante n'en retire les lignes de trésorerie : c'est
		// sur lui que se décide la trame, et l'écran n'offre le geste que s'il aboutit.
		\journal\PatternDraftLib::getDraft($cOperation, $refusal);

		$data->e['patternRefusal'] = $refusal;

		// Le montant d'une ligne n'est hors taxe que si une ligne de TVA du groupe s'y rattache : celui d'une ligne de
		// banque, de tiers ou de TVA est le montant du mouvement. Un acompte (409, 419) se passe TTC, TVA rattachée ou non
		// (OperationLib::manageDeposit()).
		$data->isExcludingVat = (
			\account\AccountLabelLib::isDeposit($data->e['accountLabel']) === FALSE and
			$cOperation->find(fn($eOperationVat) => $eOperationVat['operation']->is($data->e))->notEmpty()
		);

		// Même filtre que le livre journal : la ligne demandée reste celle que l'URL désigne, seul le
		// détail du groupe se réduit.
		$data->e['cOperationHash'] = \journal\OperationLib::withoutTreasuryLines($cOperation, $data->eStructure['eFinancialYear']);

		$data->e['eOperationBearer'] = new \journal\Operation();

		if($data->eStructure->canProof()) {

			\proof\OperationLib::fillOperations($data->e['cOperationHash']);

			$data->e['eOperationBearer'] = $data->e['cOperationHash']->find(fn($eOperation) => $eOperation['isBearer'], limit: 1, default: new \journal\Operation());

		}

		$data->eStructure['loans'] = \loan\LoanSetting::acceptLinks($data->eStructure) ? \loan\LoanLib::getByAccounts() : [];

		throw new ViewAction($data);
	})
	->read('update', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');

		$data->cJournalCode = \journal\JournalCodeLib::deferred();

		$data->referer = SERVER('HTTP_REFERER');

		$data->cOperation = \journal\OperationLib::getByHash($data->e['hash']);

		// Retirer une ligne la supprime, avec tout ce qu'elle porte : le bouton ne s'affiche donc que sur
		// celles qui ne portent ni immobilisation ni report. Le lien vers l'opération bancaire n'y fait pas
		// obstacle : le formulaire s'ouvre avec elle, refait sa contrepartie et refuse un total qui ne la
		// couvre plus. Le compte des reports se fait ici, en une requête pour le groupe, pour que l'UI n'ait
		// qu'à lire.
		$operationsWithDeferral = \journal\DeferralLib::getOperationsWithDeferral($data->cOperation);

		// Les frais de chaque ligne, que le champ « Immobilisation » d'une charge rappelle
		$cExpenseByOperation = \asset\ExpenseLib::getByOperations($data->cOperation);

		foreach($data->cOperation as $eOperation) {

			$eOperation->validate('isNotLinkedToAssetValue');

			$eOperation['cExpense'] = $cExpenseByOperation[$eOperation['id']] ?? new Collection();

			$eOperation['acceptRemove'] = (
				$eOperation['cOperationAsset']->empty() and
				isset($operationsWithDeferral[$eOperation['id']]) === FALSE
			);

		}

		$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->eStructure, NULL, FALSE, NULL);

		$cOperationCashflow = new Collection();
		foreach($data->cOperation as $eOperation) {
			$cOperationCashflow->mergeCollection($eOperation['cOperationCashflow']);
		}

		if($cOperationCashflow->notEmpty()) {
			$data->eCashflow = \bank\CashflowLib::getById($cOperationCashflow->first()['cashflow']['id']);
		} else {
			$data->eCashflow = new \bank\Cashflow();
		}

		$data->hasVat = \structure\ConfigurationLib::getHasVatByDate($data->eStructure, $data->cOperation->first()['date']);

		// L'exercice de l'écriture, et non celui que la structure a en cours : le formulaire y borne la
		// date, et l'écran refusait d'enregistrer une écriture dont la date sortait de l'exercice
		// consulté. Il suffisait d'avoir regardé un autre exercice avant d'ouvrir la modification.
		$data->eFinancialYear = $data->e['financialYear']->notEmpty()
			? $data->e['financialYear']
			: $data->eStructure['eFinancialYear'];

		if(\financialYear\HasVatLib::prepare($data, $data->eFinancialYear, 'operationUpdate')) {
			throw new ViewAction($data, 'financialYear/hasVat:panel');
		}

		// La pièce du groupe, au pied du formulaire, sur les lignes que le livre journal affiche
		$data->proofUpload = ($data->eStructure->canProof() and new \proof\Proof()->assertCreate());
		$data->eOperationBearer = new \journal\Operation();
		$data->eProofOperationRemovable = new \proof\Operation();

		if($data->proofUpload) {

			$cOperationDisplayed = \journal\OperationLib::withoutTreasuryLines($data->cOperation, $data->eFinancialYear);

			\proof\OperationLib::fillOperations($cOperationDisplayed);

			$data->eOperationBearer = $cOperationDisplayed->find(fn($eOperation) => $eOperation['isBearer'], limit: 1, default: new \journal\Operation());

			if($data->eOperationBearer->notEmpty()) {
				$data->eProofOperationRemovable = \proof\OperationLib::getRemovable($data->eOperationBearer);
			}

		}

		$data->restrictsIntracomGoods = (\vat\DeclarationLib::getCerfa($data->eFinancialYear) === \vat\Declaration::CA12);

		$data->withoutProof = NULL;
		$data->withoutProofFound = NULL;

		if($data->eCashflow->notEmpty() and $data->eCashflow->canProofStatus()) {

			$treatment = \proof\WithoutProofLib::getTreatment($data->cOperation);

			$cOperationMain = $data->cOperation->find(fn($eOperation) => (
				\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::VAT_CLASS) === FALSE and
				$eOperation['accountNumber'] !== $data->eCashflow['account']['accountNumber']
			));

			if($data->eCashflow->acceptWithoutProof() and $treatment !== NULL and $cOperationMain->count() === 1) {

				$data->withoutProof = \proof\WithoutProofLib::prepare($data->eStructure, $data->eFinancialYear, abs($data->eCashflow['amount']), $data->e['hash']) + [
					'treatment' => $treatment,
					'account' => ($treatment === \proof\WithoutProofLib::NOT_CHARGE) ? $cOperationMain->first()['accountNumber'] : NULL,
				];

			} else if(
				$data->eCashflow['proofStatus'] !== \bank\Cashflow::MISSING and
				$treatment !== NULL and
				\proof\WithoutProofLib::isProofFound($data->eCashflow, $data->e['hash'])
			) {
				$data->withoutProofFound = $treatment;
			}

		}

		throw new ViewAction($data);
	}, addValidate: ['acceptUpdate'])
	->post('doUpdate', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');

		$fw = new FailWatch();

		$eCashflow = \bank\CashflowLib::getById(POST('cashflow'));

		$treatment = NULL;

		if($eCashflow->notEmpty() and $eCashflow->canProofStatus() and $eCashflow->acceptWithoutProof() and POST('missingTreatment') !== '') {

			$treatment = POST('missingTreatment');

			if(in_array($treatment, [\proof\WithoutProofLib::NOT_CHARGE, \proof\WithoutProofLib::CHARGE], TRUE) === FALSE) {
				\bank\Cashflow::fail('missingTreatment.check', wrapper: 'missingTreatment');
			}

		}

		$proofName = \proof\FileLib::getUploadedName('proofFile');
		$proofRemove = POST('proofRemove', '?int');

		$eProofUploaded = new \proof\Proof(['eStructure' => $data->eStructure]);
		$eFileUploaded = new \proof\File();
		$eProofOperationRemoved = new \proof\Operation();

		if($proofName !== NULL or $proofRemove !== NULL) {

			$data->eStructure->validate('canProof');
			$eProofUploaded->validate('canCreate', 'acceptCreate');

			// Le hash vient du formulaire : le groupe qu'il désigne se relit pour juger s'il s'écrit encore
			$cOperationGroup = \journal\OperationLib::getByHash(POST('hash'));

			if($cOperationGroup->empty()) {
				throw new NotExpectedAction('Operation group');
			}

			$cOperationGroup->first()->validate('acceptUpdate');

			if($proofRemove !== NULL) {

				$cProofOperation = \proof\OperationLib::getByHash(POST('hash'));

				if(
					$cProofOperation->count() !== 1 or
					$cProofOperation->first()['proof']['id'] !== $proofRemove
				) {
					throw new NotExpectedAction('Proof link');
				}

				$eProofOperationRemoved = $cProofOperation->first();
				$eProofOperationRemoved->validate('acceptDelete');
				$eProofOperationRemoved['proof']->validate('canDelete');

			}

			if($proofName !== NULL) {
				$eFileUploaded = \proof\ProofLib::buildDeposit($eProofUploaded, \proof\FileLib::getUploaded('proofFile'), ['fileName' => $proofName], wrapper: fn() => 'proofFile');
			}

		}

		// prepareOperations() lève depuis son propre FailWatch, qui ne rend que ses erreurs : celles de la page se valident avant
		$fw->validate();

		$hadTrace = \proof\WithoutProofLib::hasTrace(POST('hash'));

		\journal\Operation::model()->beginTransaction();

		// Le retrait se juge sur le groupe tel qu'il est, l'attache sur le hash que la modification lui laisse
		if($eProofOperationRemoved->notEmpty()) {
			\proof\ProofLib::deleteByOperation($eProofOperationRemoved);
		}

		$cOperation = \journal\OperationLib::prepareOperations($data->eStructure, $_POST, 'update', $eCashflow, manualFrom: $eCashflow->empty() ? \journal\CashReceiptsBookLib::FROM_JOURNAL : \journal\CashReceiptsBookLib::FROM_BANK);

		if($cOperation->notEmpty()) {

			$hash = $cOperation->first()['hash'];

			if(
				$treatment === \proof\WithoutProofLib::CHARGE and
				\proof\WithoutProofLib::isChargeWithoutVat($cOperation) === FALSE
			) {
				\bank\Cashflow::fail('missingTreatment.vat', wrapper: 'missingTreatment');
			}

			\proof\WithoutProofLib::synchronizeTrace($hash, $treatment, $hadTrace);

		}

		\financialYear\HasVatLib::checkOperations($data->eStructure, $cOperation);

		// Sur le hash du groupe recréé par prepareOperations(), et en dernier : ses refus tombent dans le FailWatch de la page, que rollBack() défait
		if($proofName !== NULL and $cOperation->notEmpty() and $fw->ok()) {
			\proof\ProofLib::createByHash($eProofUploaded, $eFileUploaded, $cOperation->first()['hash']);
		}

		if($fw->ko()) {
			\journal\Operation::model()->rollBack();
		} else {
			\journal\Operation::model()->commit();
		}

		$fw->validate();

		// Le fichier du justificatif retiré ne s'efface qu'une fois le retrait validé
		\media\ProofFileLib::deleteFiles();

		$success = $cOperation->count() > 1 ? 'Operation::updatedSeveral' : 'Operation::updated';

		if(\journal\OperationLib::containsWithoutAsset($cOperation)) {
			$data->url = \structure\StructureUi::urlFinancialYear($cOperation->first()['financialYear']).'/journal/livre-journal?hash='.$cOperation->first()['hash'].'&needsAsset=1&success=journal\\'.$success.'CreateAsset';
		} else {
			$data->url = \structure\StructureUi::urlFinancialYear($cOperation->first()['financialYear']).'/journal/livre-journal?hash='.$cOperation->first()['hash'].'&success=journal\\'.$success;
		}

		$data->cOperation = $cOperation;

		throw new ViewAction($data);

	})
	->read('delete', function($data) {

		\structure\Structure::validateConnected('canManageAccounting');

		$data->cOperation = \journal\OperationLib::getByHash($data->e['hash']);
		$data->assetAcquisitions = \journal\OperationLib::getAssetAcquisitions($data->cOperation);

		throw new ViewAction($data);

	})

	->doDelete(function($data) {

		// Supprimée depuis son propre écran, l'écriture n'a plus d'écran où revenir : recharger l'URL
		// courante rejouerait la page d'une écriture qui n'existe plus. Le livre journal de son exercice
		// est le lieu qui la contenait.
		if(POST('origin') === 'operation') {
			throw new RedirectAction(\structure\StructureUi::urlFinancialYear($data->e['financialYear'], $data->eStructure).'/journal/livre-journal?success=journal\\Operation::deleted');
		}

		throw new ReloadAction('journal', 'Operation::deleted');

	})
;

new \journal\OperationPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

	// Payment methods
	$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->eStructure, NULL, FALSE, NULL);
})
	->applyElement(function($data, \journal\Operation $e) {
		$e['cPaymentMethod'] = $data->cPaymentMethod;
		$e['structure'] = $data->eStructure;
	})
	->create(function($data) {

		$eProof = new \proof\Proof();

		if(get_exists('proof') and $data->eStructure->canProof()) {

			$eProof = \proof\WritingLib::getProof(GET('proof', 'int'));

			if($eProof->notEmpty()) {
				$data->eStructure['eFinancialYear'] = \proof\WritingLib::getFinancialYearForJournal($eProof, $data->eStructure['eFinancialYear']);
			}

		}

		$data->correction = NULL;

		// L'écriture qui corrige l'écart d'un cahier avec son compte, ouverte depuis le panneau « Corriger » du cahier : elle
		// s'écrit dans l'exercice que le cahier compare, quel que soit celui qu'on consulte
		if(get_exists('cashLedger') and get_exists('proof') === FALSE) {

			$eRegister = \cash\RegisterLib::getById(GET('cashLedger', 'int'));

			if($eRegister->empty()) {
				throw new NotExpectedAction('Register');
			}

			$data->correction = \cash\LedgerGapLib::getCorrection($eRegister, GET('cashLedgerCause'), GET('cashLedgerAccount', '?string'));

			// Un lien ouvert avant que la cause soit corrigée : le panneau du cahier dit où en est l'écart
			if($data->correction === NULL) {
				throw new RedirectAction(\structure\StructureUi::urlConnected('/cash/register:ledger').'&id='.$eRegister['id']);
			}

			$data->eStructure['eFinancialYear'] = $data->correction['eFinancialYear'];

		}

		if(\financialYear\HasVatLib::prepare($data, $data->eStructure['eFinancialYear'], 'operationCreate')) {
			throw new ViewAction($data, 'financialYear/hasVat:panel');
		}

		if(get_exists('account') === TRUE) {
			$eAccount = \account\AccountLib::ask(GET('account', 'int'), $data->eStructure, $data->eStructure['eFinancialYear']);
		} else {
			$eAccount = new \account\Account();
		}

		if(get_exists('cashflow') === TRUE) {
			$eCashflow = \bank\CashflowLib::getById(GET('cashflow', 'int'));
		} else {
			$eCashflow = new \bank\Cashflow();
		}
		// Apply default bank account label if the class is a bank account class.
		$label = '';
		if(get_exists('accountLabel') and mb_strlen(GET('accountLabel') > 0)) {
			$label = GET('accountLabel');
		} elseif($eAccount->exists() === TRUE and $eAccount['class'] === \account\AccountSetting::BANK_ACCOUNT_CLASS) {
			$eAccountBank = \bank\BankAccountLib::getDefaultAccount();
			if($eAccountBank->exists() === TRUE) {
				$label = $eAccountBank['accountLabel'];
			}
		}

		// Third party
		$thirdParty = \thirdParty\ThirdPartyLib::getById(GET('thirdParty', 'int'));
		$cJournalCode = \journal\JournalCodeLib::deferred();
		$eJournalCode = \journal\JournalCodeLib::ask(GET('journalCode', 'int'));

		// Au livre des recettes, la saisie part de l'onglet ouvert : ses comptes et le sens de ses lignes
		$section = \journal\CashReceiptsBookLib::readSection($data->eStructure['eFinancialYear'], GET('journalCode'));

		if($section !== NULL) {
			$sectionEntry = \journal\CashReceiptsBookLib::getSectionEntry($section);
		} else {
			$sectionEntry = ['prefixes' => [], 'type' => NULL];
		}

		// Une dépense en espèces s'écrit au cahier de caisse quand la structure en tient un
		$eMethodCash = $data->eStructure['eFinancialYear']->isCashReceipts() ? \payment\MethodLib::getByFqn($data->eStructure, \payment\MethodLib::CASH) : new \payment\Method();

		if($eMethodCash->notEmpty()) {
			$eRegisterCash = \cash\RegisterLib::getByPaymentMethod($eMethodCash);
		} else {
			$eRegisterCash = new \cash\Register();
		}

		$data->e->merge([
			'structure' => $data->eStructure['id'],
			'account' => $eAccount,
			'accountLabel' => $label,
			'vatRate' => GET('vatRate', '?float') ?? $eAccount['vatRate'] ?? NULL,
			'thirdParty' => $thirdParty,
			'date' => GET('date'),
			'description' => GET('description'),
			'document' => GET('document'),
			'type' => GET('type', '?string') ?? $sectionEntry['type'],
			'amount' => GET('amount', '?float'),
			'cashflow' => $eCashflow,
			'journalCode' => $eJournalCode,
			'classPrefixes' => $sectionEntry['prefixes'],
			'eRegisterCash' => $eRegisterCash,
		]);

		$data->cJournalCode = $cJournalCode;
		$data->hasVat = \structure\ConfigurationLib::getHasVatByDate($data->eStructure, $data->eStructure['eFinancialYear']['endDate']);
		$data->restrictsIntracomGoods = (\vat\DeclarationLib::getCerfa($data->eStructure['eFinancialYear']) === \vat\Declaration::CA12);

		// get next document
		if($cJournalCode->find(fn($e) => $e['documentNumberAuto'])->notEmpty()) {
			$data->nextDocument = \journal\OperationLib::getNextDocument($data->eStructure['eFinancialYear']);
		} else {
			$data->nextDocument = NULL;
		}

		if(get_exists('proof') and $data->eStructure->canProof()) {

			if($eProof->empty()) {
				throw new NotExpectedAction('Proof not found');
			}

			// Une adresse de saisie se rouvre après que la saisie s'est fermée (onglet resté ouvert, retour arrière,
			// opération bancaire écrite entre-temps) : la fiche du justificatif dit où en sont ses écritures
			if(\proof\WritingLib::isWritable($data->eStructure, $eProof, $data->eStructure['eFinancialYear']) === FALSE) {
				throw new RedirectAction(\proof\ProofUi::url($eProof, $data->eStructure).'&error=proof\\Proof::writingClosed');
			}

			$data->proofWriting = \proof\WritingLib::prepareJournal($eProof, $data->eStructure['eFinancialYear']);
			$data->cPatternOperation = $data->proofWriting['cOperation'];

			// Un justificatif ne se saisit ici que reçu (isWritable()) : une facture, un avoir, un ticket ou l'échéance d'un échéancier y est une pièce d'achat
			if(
				$data->e['journalCode']->empty() and
				in_array($eProof['nature'], [\proof\Proof::INVOICE, \proof\Proof::CREDIT_NOTE, \proof\Proof::RECEIPT, \proof\Proof::PAYMENT_SCHEDULE], TRUE)
			) {
				$data->e['journalCode'] = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_BUY);
			}

			$data->ePatternSelected = new \journal\Pattern();

		} else if($data->correction !== NULL) {

			$origin = GET('cashLedgerOrigin');
			$data->correction['origin'] = in_array($origin, $data->correction['origins'], TRUE) ? $origin : ($data->correction['origins'][0] ?? NULL);

			$data->proofWriting = NULL;
			$data->ePatternSelected = new \journal\Pattern();
			$data->e['patternOverflow'] = NULL;
			$data->e['journalCode'] = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);
			$data->e['date'] = $data->correction['date'];

			$data->cPatternOperation = \cash\LedgerGapLib::getCorrectionOperations($data->correction, $data->correction['origin']);

			foreach($data->cPatternOperation as $eOperation) {
				$eOperation['structure'] = $data->eStructure;
				$eOperation['cPaymentMethod'] = $data->cPaymentMethod;
			}

		} else {

			$data->proofWriting = NULL;

			$data->ePatternSelected = \journal\PatternLib::getById(GET('pattern', '?int'));

			$amountIncludingVAT = GET('amountIncludingVAT', '?float');
			$patternAmount = $amountIncludingVAT ?? GET('amount', '?float');

			if($amountIncludingVAT !== NULL and $data->e['amount'] !== NULL) {

				$data->e['vatAmount'] = round($amountIncludingVAT - $data->e['amount'], 2);
				$data->e['amountIncludingVAT'] = $amountIncludingVAT;

			}

			$data->patternOverflow = NULL;

			$cPatternOperation = \journal\PatternLib::apply(
				$data->ePatternSelected,
				$patternAmount,
				$data->e['description'] ?? '',
				$data->e['date'],
				$data->eStructure['eFinancialYear'],
				$data->patternOverflow,
				eThirdPartyEntered: $data->e['thirdParty']
			);

			$data->cPatternOperation = new Collection();

			if($cPatternOperation->notEmpty()) {

				$data->cPatternOperation[] = $data->e;

				foreach($cPatternOperation as $eOperation) {
					$data->cPatternOperation[] = $eOperation;
				}

			} else {
				$data->ePatternSelected = new \journal\Pattern();
			}

			$data->e['patternOverflow'] = $data->patternOverflow;

		}

		$data->isCommon = (\journal\OperationLib::hasDivergentValues($data->cPatternOperation, ['date', 'document', 'thirdParty']) === FALSE);

		// Une saisie depuis un justificatif a le sien, une saisie depuis une opération bancaire se justifie par elle
		$data->proofUpload = (
			$data->proofWriting === NULL and
			$eCashflow->empty() and
			$data->eStructure->canProof() and
			new \proof\Proof()->assertCreate()
		);

		// Le compte d'une écriture sur un 16 ou un 661 renvoie à ses emprunts, ou à leur saisie. L'échéancier
		// d'emprunt relève de la comptabilité complète, le livre des recettes n'y renvoie pas.
		$data->eStructure['loansLink'] = (
			$data->eStructure['eFinancialYear']->isCashReceipts() === FALSE and
			\loan\LoanSetting::acceptLinks($data->eStructure)
		);
		$data->eStructure['cLoan'] = $data->eStructure['loansLink'] ? \loan\LoanLib::getWithAccount() : new Collection();
		$data->eStructure['loanCreate'] = ($data->eStructure['loansLink'] and new \loan\Loan()->assertCreate());

		throw new ViewAction($data);

	})
	->post('assetField', function($data) {

		$data->index = POST('index', 'int');
		$data->accountLabel = \account\AccountLabelLib::pad(POST('accountLabel'));

		// L'identifiant du formulaire revient du navigateur : il est recopié dans les attributs du
		// champ produit, donc il ne se prend pas tel quel.
		$data->form = in_array(POST('form'), ['journal-operation-create', 'journal-operation-update', 'bank-cashflow-allocate'])
			? POST('form')
			: 'journal-operation-create';

		$data->eOperation = new \journal\Operation(['accountLabel' => $data->accountLabel]);
		$data->cAssetSettleable = new \Collection();

		// Une ligne déjà écrite garde ses frais quand son compte change (F-04) : un champ rendu vide les
		// détacherait tous à l'enregistrement, ceux des autres biens compris. Elle se relit avec le montant
		// écrit, celui que ses frais portent, qui seul dit si l'un d'eux la prend entière.
		$eOperationWritten = \journal\OperationLib::getById(POST('id', '?int'), ['id', 'amount', 'type']);

		if($eOperationWritten->exists()) {
			$data->eOperation->merge($eOperationWritten);
			$data->eOperation['cExpense'] = \asset\ExpenseLib::getByOperation($data->eOperation);
		}

		// La date de la ligne, dont dépend le taux proposé à la vente d'une fiche (`OperationWriteUi::getAssetField()`)
		$data->date = \journal\Operation::POST('date', 'date');

		// Le règlement d'une cession ne se saisit qu'à l'affectation d'une opération bancaire, la seule
		// à écrire la bascule de sa TVA (`AssetLib::writeVatFlip()`).
		if(
			$data->form === 'bank-cashflow-allocate' and
			\account\AccountLabelLib::isFromClass($data->accountLabel, \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS)
		) {
			$data->cAssetSettleable = \asset\AssetLib::getSettleable(\thirdParty\ThirdPartyLib::getById(POST('thirdParty')));
		}

		throw new ViewAction($data);

	})
	->post('selectAccount', function($data) {

		$data->index = POST('index');
		$vatRate = POST('vatRate', '?float');
		$data->eAccount = \account\AccountLib::getById(POST('account'));

		if($vatRate !== NULL) {
			$data->eAccount['vatRate'] = $vatRate;
		}

		throw new ViewAction($data);

	})
	->post('selectThirdParty', function($data) {

		$data->index = POST('index');
		$data->eThirdParty = \thirdParty\ThirdPartyLib::getById(POST('thirdParty'));

		throw new ViewAction($data);

	})
	->post('addOperation', function($data) {

		$data->index = POST('index');

		$eThirdParty = post_exists('thirdParty') ? \thirdParty\ThirdPartyLib::getById(POST('thirdParty')) : new \thirdParty\ThirdParty();
		$cJournalCode = \journal\JournalCodeLib::deferred();
		$eJournalCode = \journal\JournalCodeLib::ask(POST('code', 'int'));
		$data->eOperation = new \journal\Operation([
			'account' => new \account\Account(),
			'thirdParty' => $eThirdParty,
			'cJournalCode' => $cJournalCode,
			'journalCode' => $eJournalCode
		]);
		$data->hasVat = \financialYear\FinancialYearLib::getHasVatByFinancialYear($data->eStructure, $data->eStructure['eFinancialYear']);
		$data->restrictsIntracomGoods = (\vat\DeclarationLib::getCerfa($data->eStructure['eFinancialYear']) === \vat\Declaration::CA12);

		throw new ViewAction($data);

	})
	->post('selectPattern', function($data) {

		$ePattern = \journal\PatternLib::getById(POST('pattern', '?int'));

		$data->patternVatGap = NULL;
		$data->patternRefusal = NULL;
		$data->patternFromProof = (post_exists('proof') and $data->eStructure->canProof());

		// Depuis un justificatif, la pièce donne le montant, la date et l'exercice : rien n'en vient du client
		if($data->patternFromProof) {

			$eProof = \proof\WritingLib::getProof(POST('proof', 'int'));

			if($eProof->empty()) {
				throw new NotExpectedAction('Proof');
			}

			$data->eStructure['eFinancialYear'] = \proof\WritingLib::getFinancialYearForJournal($eProof, $data->eStructure['eFinancialYear']);

			$fw = new FailWatch();

			if(\proof\WritingLib::isWritable($data->eStructure, $eProof, $data->eStructure['eFinancialYear']) === FALSE) {

				// Une écriture passée depuis un autre onglet, le panneau restant ouvert, se dit sous le champ
				if($eProof['written']) {
					\journal\Pattern::fail('patternProofWritten', wrapper: 'patternChoice');
					$fw->validate();
				}

				throw new NotExpectedAction('Proof not writable');

			}

			['cOperationCharge' => $data->cPatternOperation, 'vatGap' => $data->patternVatGap] = \proof\WritingLib::choosePattern($data->eStructure, $eProof, $ePattern, $data->eStructure['eFinancialYear']);

			$data->patternNext = POST('patternNext', 'int', 1);
			$data->patternRemove = \journal\PatternLib::parseRemovedIndexes(POST('patternRemove', '?string'));

			$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->eStructure, NULL, FALSE, NULL);
			$data->hasVat = \financialYear\FinancialYearLib::getHasVatByFinancialYear($data->eStructure, $data->eStructure['eFinancialYear']);
			$data->restrictsIntracomGoods = (\vat\DeclarationLib::getCerfa($data->eStructure['eFinancialYear']) === \vat\Declaration::CA12);

			// Un refus défait la trame d'avant : la grille revient à la pièce seule, sans trame à rejouer ni
			// à compter à l'enregistrement, pour que ce qui s'enregistre soit ce que montre l'écran (décidé le 2026-11-12)
			$fw->validate(onKo: function(FailWatch $fw) use($data, $ePattern) {

				$data->ePatternSelected = new \journal\Pattern();
				$data->ePatternRefused = $ePattern;
				$data->patternRefusal = $fw;

				throw new ViewAction($data);

			});

			$data->ePatternSelected = $ePattern;

			throw new ViewAction($data);

		}

		$amount = POST('amountIncludingVAT', '?float') ?? POST('amount', '?float');
		$date = POST('date', '?string');

		$data->patternOverflow = NULL;

		$data->cPatternOperation = \journal\PatternLib::apply(
			$ePattern,
			$amount,
			POST('description', 'string', ''),
			$date,
			$data->eStructure['eFinancialYear'],
			$data->patternOverflow,
			eThirdPartyEntered: \thirdParty\ThirdPartyLib::getById(POST('thirdParty', '?int'))
		);

		$fw = new FailWatch();

		if($ePattern->notEmpty() and $ePattern['status'] !== \journal\Pattern::ACTIVE) {

			\journal\Pattern::fail('patternInactive', wrapper: 'patternChoice');

		} else if($ePattern->notEmpty()) {

			$hasAmount = ($amount !== NULL and $amount > 0);
			$hasDate = ($date !== NULL and $date !== '');

			if($hasAmount === FALSE and $hasDate === FALSE) {
				\journal\Pattern::fail('patternRequiresBoth', wrapper: 'patternChoice');
			} else if($hasAmount === FALSE) {
				\journal\Pattern::fail('patternRequiresAmount', wrapper: 'patternChoice');
			} else if($hasDate === FALSE) {
				\journal\Pattern::fail('patternRequiresDate', wrapper: 'patternChoice');
			}

		}

		if($data->patternOverflow !== NULL) {
			\journal\Pattern::fail('patternOverflow', $data->patternOverflow, wrapper: 'patternChoice');
		}

		$fw->validate();

		$data->ePatternSelected = $data->cPatternOperation->empty() ? new \journal\Pattern() : $ePattern;

		$data->patternNext = POST('patternNext', 'int', 1);
		$data->patternRemove = \journal\PatternLib::parseRemovedIndexes(POST('patternRemove', '?string'));

		$data->cPaymentMethod = \payment\MethodLib::getByStructure($data->eStructure, NULL, FALSE, NULL);
		$data->hasVat = \structure\ConfigurationLib::getHasVatByDate($data->eStructure, $data->eStructure['eFinancialYear']['endDate']);
		$data->restrictsIntracomGoods = (\vat\DeclarationLib::getCerfa($data->eStructure['eFinancialYear']) === \vat\Declaration::CA12);

		throw new ViewAction($data);

	})
	->post('checkProof', function($data) {

		$data->eStructure->validate('canProof');

		$eProof = new \proof\Proof(['eStructure' => $data->eStructure]);
		$eProof->validate('canCreate', 'acceptCreate');

		$data->proofName = \proof\FileLib::getUploadedName('proofFile');

		$fw = new FailWatch();

		// Le doublon se juge au choix du fichier, sans rien écrire : le fichier repart avec l'écriture
		\proof\ProofLib::buildDeposit($eProof, \proof\FileLib::getUploaded('proofFile'), ['fileName' => $data->proofName], wrapper: fn() => 'proofFile');

		$fw->validate();

		throw new ViewAction($data);

	})
	->post('doCreate', function($data) {

		$fw = new FailWatch();

		$proofName = \proof\FileLib::getUploadedName('proofFile');

		$eProofUploaded = new \proof\Proof(['eStructure' => $data->eStructure]);
		$eFileUploaded = new \proof\File();

		if($proofName !== NULL) {

			// La saisie depuis un justificatif a déjà le sien, le formulaire n'en offre pas un second
			if(post_exists('proof')) {
				throw new NotExpectedAction('Proof already written');
			}

			$data->eStructure->validate('canProof');
			$eProofUploaded->validate('canCreate', 'acceptCreate');

			$eFileUploaded = \proof\ProofLib::buildDeposit($eProofUploaded, \proof\FileLib::getUploaded('proofFile'), ['fileName' => $proofName], wrapper: fn() => 'proofFile');

		}

		$fw->validate();

		$input = $_POST;
		$correction = NULL;

		// L'écriture qui corrige l'écart d'un cahier avec son compte : le serveur relit l'écart, impose la date, et seul
		// ce chemin tire le hash qui ouvre le compte du cahier à la saisie. Elle ne part pas d'un justificatif, dont la
		// saisie redaterait ses lignes (`WritingLib::applyPaidAt()`)
		if(post_exists('cashLedger')) {

			if(post_exists('proof')) {
				throw new NotExpectedAction('Proof with a cash ledger correction');
			}

			$eRegister = \cash\RegisterLib::getById(POST('cashLedger', 'int'));

			if($eRegister->empty()) {
				throw new NotExpectedAction('Register');
			}

			$correction = \cash\LedgerGapLib::getCorrection($eRegister, POST('cashLedgerCause'), POST('cashLedgerAccount', '?string'));

			if($correction === NULL) {
				\journal\Operation::fail('cashLedger.gone');
			} else {
				$input = \cash\LedgerGapLib::prepareCorrection($correction, $input);
			}

			$fw->validate();

		}

		['cOperation' => $cOperation, 'hashes' => $hashes] = \journal\OperationCreateLib::create(
			$data->eStructure,
			$input,
			($proofName !== NULL) ? ['eProof' => $eProofUploaded, 'eFile' => $eFileUploaded] : NULL,
			($correction === NULL) ? '' : \journal\JournalSetting::HASH_LETTER_CASH_LEDGER,
			($correction === NULL) ? NULL : $correction['occurredAt'],
			($correction === NULL) ? [] : [$correction['accountLabel'] => $correction['amount']],
		);

		// La correction ramène au cahier, où la rangée « Solde » dit ce qu'il reste de l'écart
		if($correction !== NULL) {
			throw new RedirectAction(\structure\StructureUi::urlCash($correction['eRegister'], $data->eStructure).'&success=journal\\Operation::createdCashLedger');
		}

		$success = $cOperation->count() > 1 ? 'Operation::createdSeveral' : 'Operation::created';

		// L'utilisateur vient de désigner une immobilisation sur un produit de cession, et le bien est
		// toujours au bilan : il a dit ce qu'il enregistrait, autant lui ouvrir la cession pré-remplie
		// plutôt que de le renvoyer chercher la fiche.
		$eOperationAssetToDispose = \asset\AssetLib::getPendingDisposal($cOperation);

		if($eOperationAssetToDispose->notEmpty()) {
			throw new RedirectAction(
				\structure\StructureUi::urlConnected('/asset/:dispose', $data->eStructure)
				.'&id='.$eOperationAssetToDispose['asset']['id']
			);
		}

		// Le journal de l'exercice de l'écriture, et non celui qu'on consultait : au livre des recettes,
		// une date postérieure ouvre l'exercice suivant et y range l'écriture. Renvoyer sur l'exercice
		// d'avant affichait « aucune écriture ne correspond » sur une saisie qui venait de réussir.
		$journal = \structure\StructureUi::urlJournal($data->eStructure, $cOperation->first()['financialYear']).'/livre-journal';

		if(\journal\OperationLib::containsWithoutAsset($cOperation)) {
			throw new RedirectAction($journal.'?hash='.\journal\OperationLib::joinHashes($hashes).'&needsAsset=1&success=journal\\'.$success.'CreateAsset');
		}

		// Au livre des recettes, la section où l'écriture se range, celle du compte de sa première ligne
		if($cOperation->first()['financialYear']->isCashReceipts()) {
			$section = \journal\CashReceiptsBookLib::getSection($cOperation->first()['accountLabel']);
		} else {
			$section = NULL;
		}

		if($section !== NULL) {
			$journal .= '?journalCode='.$section.'&';
		} else {
			$journal .= '?';
		}

		throw new RedirectAction($journal.'hash='.\journal\OperationLib::joinHashes($hashes).'&success=journal\\'.$success);

	});

new \journal\OperationPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->get('updatePropertyCollection', function($data) {

		$data->properties = \journal\Operation::validateBatchProperties(GET('property', 'array'));

		$data->cOperation = \journal\OperationLib::getByHashes(
			\journal\OperationLib::getHashes(\journal\OperationLib::getByIds(GET('ids', 'array')))
		);

		if($data->cOperation->empty()) {
			throw new NotExistsAction();
		}

		\journal\Operation::validateBatch($data->cOperation);

		$data->eOperationCommon = \journal\OperationLib::getCommonValues($data->cOperation, $data->properties);

		// Restreint aux journaux que le livre-journal propose en onglet : basculer un groupe vers un
		// journal de bilan le ferait disparaître de l'onglet Banque, qui les écarte (getAllForBankJournal).
		$data->cJournalCode = \journal\JournalCodeLib::deferred()->find(fn($e) => $e['isDisplayed']);

		throw new ViewAction($data);

	})
	->writeCollection('doUpdateProperty', function($data) {

		$properties = \journal\Operation::validateBatchProperties(POST('property', 'array'));

		// La sélection ne désigne qu'une écriture par groupe, la modification porte sur le groupe
		// entier : c'est lui, et non la seule écriture postée, dont il faut vérifier qu'il s'écrit.
		$cOperation = \journal\OperationLib::getByHashes(\journal\OperationLib::getHashes($data->c));

		\journal\Operation::validateBatch($cOperation);

		$fw = new FailWatch();

		\journal\OperationLib::updateByHash($cOperation, $properties, $_POST);

		$fw->validate();

		throw new ReloadAction('journal', 'Operations::updated');

	}, validate: ['canWrite'])
	->read('lock', function($data) {

		$data->cRegister = \cash\RegisterLib::getAll(onlyActive: TRUE);

		throw new ViewAction($data);

	}, addValidate: ['acceptLockView'])
	->write('doLock', function($data) {

		$fw = new FailWatch();

			\journal\OperationLib::validateLockUntil($data->e);

		$fw->validate();

		$nOperationLocked = \journal\OperationLib::lockUntil($data->e);

		throw new ReloadAction('journal', ($nOperationLocked > 1 ? 'Operation::groups.validated' : 'Operation::group.validated'));

	}, addValidate: ['acceptLockView'])
;

new Page(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');
})
	->post('query', function($data) {

		$search = new Search([
			'query' => POST('query'),
			'cashflow' => \bank\CashflowLib::getById(POST('cashflow')),
			'thirdParty' => \thirdParty\ThirdPartyLib::getById(POST('thirdParty')),
			'excludedOperationIds' => explode(',', POST('excludedOperations')),
			'excludedPrefix' => explode(',', POST('excludedPrefix')),
		]);
		$data->eCashflow = $search->get('cashflow');

		$data->cOperation = \journal\OperationLib::getForAttachQuery($data->eCashflow, $search);
		\journal\CashReceiptsBookLib::fillAttachNature($data->cOperation, $data->eStructure['eFinancialYear']->isCashReceipts());

		throw new \ViewAction($data);

	})
	->post('queryForDeferral', function($data) {

		$accountClass = POST('accountClass', [\account\AccountSetting::CHARGE_ACCOUNT_CLASS, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS], \account\AccountSetting::CHARGE_ACCOUNT_CLASS);

		// L'exercice qu'on clôt, transmis par le formulaire, et non celui du menu, que le membre a pu
		// laisser sur un autre : ses bornes sont celles de la recherche. La page le relit dans l'état où
		// le point le régularise, celui que journal\Deferral accepte.
		$eFinancialYear = \financialYear\FinancialYearLib::getById(POST('financialYear', 'int'))->validate('acceptCheck', 'acceptAccountingWrite');

		$data->cOperation = \journal\OperationLib::getForDeferral(POST('query'), $eFinancialYear, $accountClass);

		throw new \ViewAction($data);

	})
	->post('queryDescription', function($data) {

		$accountLabel = POST('accountLabel');
		$eThirdParty = \thirdParty\ThirdPartyLib::getById(POST('thirdParty'));

		if($accountLabel or $eThirdParty->notEmpty()) {
			$data->descriptions = \journal\OperationLib::getDescriptions($accountLabel, $eThirdParty);
		} else {
			$data->descriptions = [];
		}

		throw new \ViewAction($data);

	})
;
?>
