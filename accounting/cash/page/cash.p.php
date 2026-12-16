<?php
new \cash\CashPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');
})
	->getCreateElement(function($data) {

		$eRegister = \cash\RegisterLib::getById(INPUT('register'))->validate('acceptCash');

		// Un cahier Stripe n'accepte une saisie libre que pour régulariser un écart que plus rien
		// n'explique. La question est posée ici, une fois, et sa réponse voyage sur le cahier :
		// `Register::acceptOperation()` et `Cash::acceptCreate()` la lisent, sans requête.
		$eRegister['stripeRegularization'] = \cash\RegisterLib::loadRegularization($eRegister);

		// Une écriture peut solder une transaction Stripe sans document à lui rapprocher. Elle tient
		// alors tout de la transaction — sens, montant, date, nature — et rien de l'URL : le cahier
		// ne doit pas pouvoir s'écarter du compte.
		$eTransaction = input_exists('transaction') ?
			\cash\TransactionLib::getById(INPUT('transaction', 'int'))->validate('canWrite') :
			new \cash\Transaction();

		if($eTransaction->notEmpty()) {

			$eTransaction['ePaymentMemorized'] = \cash\TransactionLib::getPaymentMemorized($eTransaction);
			$eTransaction->validate('acceptCreateCash');

			if($eTransaction['register']['id'] !== $eRegister['id']) {
				throw new NotExpectedAction();
			}

			$eCash = new \cash\Cash([
				'register' => $eRegister,
				'transaction' => $eTransaction,
				'source' => $eTransaction->getCashSource(),
				'type' => $eTransaction->getCashType(),
				'date' => substr($eTransaction['date'], 0, 10),
				'amountIncludingVat' => $eTransaction['amount'],
				'description' => ($eTransaction['source'] === \cash\Transaction::UNCLASSIFIED) ? $eTransaction['description'] : NULL,
			]);

		} else {

			$eCash = new \cash\Cash([
				'register' => $eRegister,
				'transaction' => $eTransaction,
				'source' => \cash\Cash::INPUT('source', 'source', fn() => throw new NotExpectedAction()),
				'type' => \cash\Cash::INPUT('type', 'type', fn() => throw new NotExpectedAction()),
				'date' => \cash\Cash::INPUT('date', 'date')
			]);

		}

		if($eCash['register']->acceptOperation($eCash['source'], $eCash['type'], $eTransaction) === FALSE) {
			throw new NotExpectedAction();
		}

		if(
			Page::getName() === 'create' and
			$eCash['date'] !== NULL and
			\util\DateLib::isValid($eCash['date']) and
			$eCash->isVatSource() and
			\financialYear\HasVatLib::prepare($data, \financialYear\FinancialYearLib::getByDate($eCash['date']), match($eCash['type']) {
				\cash\Cash::CREDIT => 'cashCredit',
				\cash\Cash::DEBIT => 'cashDebit',
			})
		) {
			$data->eRegister = $eCash['register'];
			throw new ViewAction($data, 'financialYear/hasVat:panel');
		}

		$fw = new FailWatch();

		if(
			Page::getName() === 'doCreate' or
			(Page::getName() === 'create' and $eCash['date'] !== NULL)
		) {
			$eCash->build(['date'], ['date' => $eCash['date']]);
		}

		$fw->validate();

		return $eCash;

	})
	->create(function($data) {

		// L'année du jour tant que la ligne neuve n'a pas de date, puis celle de la date choisie à l'ouverture du formulaire, qui se recharge alors
		$data->e['register']['isCashReceipts'] = ($data->e['date'] === NULL) ?
			\cash\RegisterLib::isCashReceipts() :
			\cash\RegisterLib::isCashReceiptsByDate($data->e['register'], $data->e['date']);

		if($data->e['date'] !== NULL) {

			\cash\CashLib::fill($data->e);

		}

		throw new ViewAction($data);

	}, method: ['get', 'post'])
	->doCreate(function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_CREATE, $data->e);

		$success = 'Cash::created';

		$url = \structure\StructureUi::urlCash($data->e['register']).'&success=cash\\'.$success.'&month='.substr($data->e['date'], 0, 7);

		// Saisie depuis la file « À traiter » : son panneau se rouvre sur ce qui reste
		if($data->e['transaction']->notEmpty()) {
			$url .= '&panel=todo';
		}

		throw new RedirectAction($url);

	});

new \cash\RegisterPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');
})
	->read('updateBalance', function($data) {

		\cash\RegisterLib::computeBalanceForDate($data->e, ($data->e['closedAt'] !== NULL) ? date('Y-m-d', strtotime($data->e['closedAt'].' + 1 DAY')) : '');

		throw new ViewAction($data);

	}, addValidate: ['acceptUpdateBalance', 'canWrite'])
	->read('computeBalance', function($data) {

		\cash\RegisterLib::computeBalanceForDate($data->e, GET('date'));

		throw new ViewAction($data);

	})
	->write('doUpdateBalance', function($data) {

		$balance = POST('balance', '?float');

		\cash\RegisterLib::computeBalanceForDate($data->e, POST('date'));

		$eCash = new \cash\Cash([
			'register' => $data->e,
			'source' => \cash\Cash::BALANCE
		]);

		if($balance === null) {
			throw new FailAction('cash\Cash::balance.noValue');
		} else if($balance < 0) {
			throw new FailAction('cash\Cash::balance.negative');
		} else if($balance !== $data->e['balance']) {

			if($balance < $data->e['balance']) {

				$eCash->merge([
					'type' => \cash\Cash::DEBIT,
					'amountIncludingVat' => $data->e['balance'] - $balance
				]);

			} else {

				$eCash->merge([
					'type' => \cash\Cash::CREDIT,
					'amountIncludingVat' => $balance - $data->e['balance']
				]);

			}

			$fw = new FailWatch();

			$eCash->build(['date', 'description'], $_POST);

			$fw->validate();

			\cash\CashLib::create($eCash);

		}

		throw new RedirectAction(\structure\StructureUi::urlCash($data->e).'&success=cash\\Cash::updatedBalance');

	}, addValidate: ['acceptUpdateBalance', 'canWrite'])
	->read('updateInitial', function($data) {

		\cash\RegisterLib::fillInitialCorrection($data->e, \cash\CashLib::getInitialAmount($data->e));

		throw new ViewAction($data);

	}, addValidate: ['acceptUpdateInitial', 'canWrite'])
	// Le motif ne passe jamais par ici : il peut nommer quelqu'un, et une adresse reste dans les journaux du serveur
	->read('computeInitial', function($data) {

		\cash\RegisterLib::fillInitialCorrection($data->e, GET('expected', '?float'));

		throw new ViewAction($data);

	}, addValidate: ['acceptUpdateInitial', 'canWrite'])
	->write('doUpdateInitial', function($data) {

		$expected = POST('expected', '?float');

		\cash\RegisterLib::fillInitialCorrection($data->e, $expected, withKept: FALSE);

		if($expected === NULL or $expected < 0.0) {
			throw new FailAction('cash\Cash::expected.check', [$data->e]);
		} else if($data->e['initialCorrection'] === 0.0) {
			throw new FailAction('cash\Cash::expected.same');
		} else if($data->e['initialBalanceAfter'] < 0.0) {
			throw new FailAction('cash\Cash::expected.negative', [$data->e]);
		}

		// Le sens et le montant sont recalculés sous le verrou du cahier, depuis `expected` (`CashLib::create()`)
		$eCash = new \cash\Cash([
			'register' => $data->e,
			'source' => \cash\Cash::INITIAL_CORRECTION,
			'expected' => $expected,
			'type' => ($data->e['initialCorrection'] > 0) ? \cash\Cash::CREDIT : \cash\Cash::DEBIT,
			'amountIncludingVat' => abs($data->e['initialCorrection']),
		]);

		$fw = new FailWatch();

		$eCash->build(['date', 'description'], $_POST);

		$fw->validate();

		\cash\CashLib::create($eCash);

		throw new RedirectAction(\structure\StructureUi::urlCash($data->e).'&success=cash\\Cash::updatedInitial');

	}, addValidate: ['acceptUpdateInitial', 'canWrite']);

new \cash\CashPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE);
	$data->eStructure->validate('canObserveAccounting');
})
	->update(function($data) {

		// Le panneau redessiné à une autre date (`Cash.reloadDate()`) garde ce qui est tapé et suit l'année de la
		// nouvelle date, jusqu'à la garde de TVA, qui lit l'exercice. Une valeur que le formulaire refuserait laisse
		// celle de la ligne. Rien ne s'écrit avant « Enregistrer ». Le redessin part en POST : un libellé peut
		// nommer quelqu'un, et une URL finit dans l'historique et les journaux du serveur. Le panneau ouvert se
		// repeint alors (`:updateDate`), porte de TVA comprise : un panneau ne s'ouvre que sur GET
		// Une ligne adossée à une transaction tient sa date et son montant du mouvement
		if($data->e['status'] === \cash\Cash::DRAFT and $data->e['transaction']->empty()) {
			$data->e['date'] = \cash\Cash::INPUT('date', 'date', $data->e['date']);
			$data->e['description'] = \cash\Cash::INPUT('description', 'description', $data->e['description']);
			$data->e['amountIncludingVat'] = \cash\Cash::INPUT('amountIncludingVat', 'amountIncludingVat', $data->e['amountIncludingVat']);

			if(input_exists('thirdParty')) {

				$thirdParty = INPUT('thirdParty', '?int');
				$eThirdParty = \thirdParty\ThirdPartyLib::getById($thirdParty);

				if($thirdParty === NULL or $eThirdParty->notEmpty()) {
					$data->e['thirdParty'] = $eThirdParty;
				}

			}

		}

		$data->isHasVat = (
			$data->e->isVatSource() and
			\financialYear\HasVatLib::prepare($data, \financialYear\FinancialYearLib::getByDate($data->e['date']), 'cashUpdate')
		);

		if($data->isHasVat) {

			if(Route::getRequestMethod() === 'POST') {
				throw new ViewAction($data, path: ':updateDate');
			}

			throw new ViewAction($data, 'financialYear/hasVat:panel');

		}

		// Le libellé de l'opération se lit sur sa transaction (`CashUi::getCashOperation()`), chargée ici plutôt que par
		// `Cash::getSelection()`, que toutes les lectures d'une écriture partagent
		if($data->e['transaction']->notEmpty()) {
			$data->e['transaction'] = \cash\TransactionLib::getById($data->e['transaction']['id']);
		}

		\cash\CashLib::fill($data->e);
		\cash\CashLib::fillWithoutProof($data->e, NULL);

		$data->e['register']['isCashReceipts'] = \cash\RegisterLib::isCashReceiptsByCash($data->e);

		$data->e['proofWriting'] = (
			$data->eStructure->canProof() and
			$data->e['status'] === \cash\Cash::DRAFT and
			$data->e['accountNumber'] === NULL
		)
			? \proof\WritingLib::prepareCash($data->e, GET('proof') !== 'none')
			: NULL;

		if($data->e['proofWriting'] !== NULL) {
			\proof\WritingLib::fillCash($data->e, $data->e['proofWriting']);
		}

		$data->e['cProof'] = $data->eStructure->canProof() ? \proof\WritingLib::getByCash($data->e) : new Collection();

		if($data->e->acceptReconcile()) {

			$eRegister = \cash\RegisterLib::getById($data->e['register']['id']);

			$startDate = \cash\CashLib::getInitialByRegister($eRegister)['date'];
			$cCashflow = \cash\SuggestionLib::getForCashflow($eRegister, $startDate, $eRegister['closedAt']);

			$data->e['cCashflowMatch'] = $cCashflow->find(fn($eSuggestion) =>
				$eSuggestion['type'] === $data->e['type'] and
				abs($eSuggestion['amountIncludingVat'] - $data->e['amountIncludingVat']) < 0.01
			);

		}

		if(Route::getRequestMethod() === 'POST') {
			throw new ViewAction($data, path: ':updateDate');
		}

		throw new ViewAction($data);

	}, method: ['get', 'post'])
	->read(['withoutProof', 'withoutProofTreatment'], function($data) {

		// Le choix se décide sur ce que la personne a tapé et n'a pas encore enregistré : le compte, qui
		// dit s'il reçoit le choix (R-100b), la date, qui dit l'exercice du cumul, et le montant, qui s'y
		// ajoute (R-88). Le traitement déjà coché reste coché. Une valeur que le formulaire refuserait
		// laisse celle de la ligne.
		$data->e['accountNumber'] = \cash\Cash::GET('accountNumber', 'accountNumber');
		$data->e['date'] = \cash\Cash::GET('date', 'date', $data->e['date']);
		$data->e['amountIncludingVat'] = \cash\Cash::GET('amountIncludingVat', 'amountIncludingVat', $data->e['amountIncludingVat']);

		\cash\CashLib::fill($data->e);
		\cash\CashLib::fillWithoutProof($data->e, GET('missingTreatment'));

		throw new ViewAction($data);

	}, validate: ['canProofStatus', 'acceptWithoutProof'])
	->doUpdate(function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_UPDATE, $data->e);

		throw new ReloadAction('cash', 'Cash::updated');

	})
	->doDelete(function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_DELETE, $data->e);

		// Le message dit ce que le geste a fait : retirer une vente ou une facture du cahier, supprimer une autre opération
		$success = match($data->e['source']) {
			\cash\Cash::SELL_INVOICE => 'Cash::deletedInvoice',
			\cash\Cash::SELL_SALE => $data->e['sale']->isCreditNote() ? 'Cash::deletedCreditNote' : 'Cash::deletedSale',
			default => 'Cash::deleted'
		};

		// L'opération supprimée n'a plus de page : le geste ramène au mois où elle était, à la place de la page dans
		// l'historique, qu'un retour arrière redemanderait sinon
		if(POST('origin') === 'operation') {
			throw new RedirectAction(\cash\CashUi::getMonthUrl($data->e['register'], $data->e['date']).'&success=cash\\'.$success, 'replace');
		}

		throw new ReloadAction('cash', $success);

	})
	->read('updateProofStatus', function($data) {

		$data->e['register'] = \cash\RegisterLib::getById($data->e['register']);
		$cOperation = \proof\WithoutProofLib::getOperationsByElement($data->e);
		$data->e['vatDeductible'] = \proof\WithoutProofLib::getDeductibleVat($cOperation);
		$eOperationVat = \proof\WithoutProofLib::getDeductibleVatOperation($cOperation);

		// Le lien vers l'écriture se décide par assertUpdateFromRead(), qui lit la sélection complète
		$data->e['eOperationVat'] = $eOperationVat->empty() ? $eOperationVat : \journal\OperationLib::getById($eOperationVat['id']);

		throw new ViewAction($data);

	}, validate: ['canProofStatus', 'acceptProofStatus'])
	->doUpdateProperties('doUpdateProofStatus', ['proofStatus', 'proofReason', 'proofReasonText'], function($data) {

		throw new ReloadAction('cash', match($data->e['proofStatus']) {
			\cash\Cash::NOT_REQUIRED => 'Cash::proofNotRequired',
			\cash\Cash::MISSING => 'Cash::proofMissing',
			NULL => 'Cash::proofUnmarked',
		});

	}, validate: ['canProofStatus', 'acceptProofStatus']);

// La page d'une opération, ouverte par le chevron de sa ligne : mêmes droits que le cahier, qui la lit
// (canObserveAccounting), et les gestes de l'ancienne roue gardés par leurs propres routes
new \cash\CashPage(function($data) {
	\structure\StructureLib::load($data, accounting: TRUE, closed: 'cash');
	$data->eStructure->validate('canObserveAccounting');
})
	->read('/@/cahier-de-caisse/operation/{id}', function($data) {

		$eRegister = \cash\RegisterLib::getById($data->e['register']);

		// Une opération supprimée garde son adresse, que rouvrent l'historique du navigateur ou un onglet resté ouvert :
		// elle ramène au mois de son cahier, comme le geste qui la supprime. Un cahier supprimé emporte ses opérations
		// en gardant leur id de cahier, que la table a pu rendre à un cahier créé depuis (`RegisterLib::delete()`)
		if($data->e['status'] === \cash\Cash::DELETED) {

			if($eRegister->empty() or $eRegister['createdAt'] > $data->e['createdAt']) {
				throw new NotExistsAction();
			}

			throw new RedirectAction(\cash\CashUi::getMonthUrl($eRegister, $data->e['date']));

		}

		$eRegister['isCashReceipts'] = \cash\RegisterLib::isCashReceipts();
		$data->e['register'] = $eRegister;

		\cash\CashLib::fillOperation($data->e);
		\cash\CashLib::fillInitialCorrected($eRegister, new Collection([new Collection([$data->e])]));

		// L'historique d'abord : `fillCashes()` remplace l'opération bancaire par celle de son justificatif, sans sa date
		$data->events = \cash\CashLib::getEvents($data->e, $data->eStructure->canManageAccounting());

		if($data->eStructure->canProof()) {
			\proof\CashLib::fillCashes(new Collection([$data->e['id'] => $data->e]));
		}

		throw new ViewAction($data);

	});
