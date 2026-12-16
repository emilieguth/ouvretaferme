<?php
/**
 * Les emprunts ne demandent pas la comptabilité : une structure qui n'en tient pas saisit les siens pour son
 * prévisionnel. Ils demandent l'abonnement Gestion, comme le prévisionnel, et s'ouvrent avec lui.
 *
 * `->get()` et `->post()` ne valident aucun droit, et le chargement de la structure ne pèse que le droit de la
 * lire : le droit de lire les emprunts se vérifie ici, pour toutes les routes de la page.
 *
 * Le drapeau du prévisionnel se lit avant l'offre : lu après elle, il répondrait autrement à un non-membre selon que la
 * structure la tient.
 */
new \loan\LoanPage(function($data) {

	\structure\StructureLib::load($data);

	if(\loan\LoanSetting::isActive($data->eStructure) === FALSE) {
		throw new NotExistsAction();
	}

	if(\structure\StructureSetting::hasSubscriptionPackage()) {
		\structure\StructureLib::validateSoftware($data, 'accounting');
	}

	// `validate()` refuse un élément vide avant tout droit : le droit de lire les emprunts se demande donc à part
	if(new \loan\Loan()->canRead() === FALSE) {
		throw new NotAllowedAction();
	}

	$data->eFinancialYear = \loan\LoanLib::getFinancialYear($data->eStructure);
	$data->acceptAccount = \loan\LoanLib::acceptAccount($data->eFinancialYear);
	$data->acceptProof = \loan\LoanSetting::acceptProof($data->eStructure);
	$data->tosFeature = \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline());

})
	// Un emprunt saisi depuis le document de la banque porte sa lecture, que la création lui rattache
	->getCreateElement(function($data) {

		$eReading = \loan\ReadingLib::getById(INPUT('reading', '?int'));

		if($eReading->notEmpty()) {
			$eReading->validate('canRead', 'acceptCreateLoan');
		}

		return new \loan\Loan([
			'id' => NULL,
			'eFinancialYear' => $data->eFinancialYear,
			'eReading' => $eReading,
			'status' => \loan\Loan::model()->getDefaultValue('status'),
			'bankAccount' => new \bank\BankAccount(),
			'thirdParty' => new \thirdParty\ThirdParty(),
		]);

	})
	->applyElement(function($data, \loan\Loan $e) {
		$e['eFinancialYear'] = $data->eFinancialYear;
	})
	->get('/@/emprunts', function($data) {

		$data->cLoan = \loan\LoanLib::getAll();
		$data->timeline = \loan\LoanLib::prepareList($data->cLoan);
		$data->canCreate = new \loan\Loan()->assertCreate();

		throw new ViewAction($data);

	})
	->read('/@/emprunt/{id}', function($data) {

		\loan\LoanLib::prepareRead($data->e, $data->eFinancialYear);

		throw new ViewAction($data);

	})
	/*
	 * La phrase sous le nombre d'échéances lit l'échéance du contrat et sa dernière date, que le formulaire
	 * recalcule ensuite à chaque saisie : un emprunt neuf n'en a pas encore. Le type de différé ne se montre
	 * qu'avec un différé, que le schéma pose à 0. La rubrique du différé, de l'assurance et des frais lit les
	 * trois pour son résumé et pour savoir si elle s'ouvre : un emprunt neuf n'en porte aucun. Un document lu
	 * préremplit le contrat.
	 */
	->create(function($data) {

		$data->e['payment'] = NULL;
		$data->e['lastDueAt'] = NULL;
		$data->e['deferral'] = 0;
		$data->e['deferralType'] = NULL;
		$data->e['insurance'] = NULL;
		$data->e['fees'] = NULL;
		$data->e['knownAt'] = NULL;
		$data->e['knownCapital'] = NULL;

		if($data->e['eReading']->notEmpty() and $data->e['eReading']->isRead()) {
			$data->e->merge(array_intersect_key($data->e['eReading']['values'], array_flip(\loan\LoanLib::PROPERTIES)));
		}

		\loan\LoanLib::prepareForm($data->e, $data->acceptAccount);

		throw new ViewAction($data);

	})
	->doCreate(function($data) {

		throw new RedirectAction(\loan\LoanUi::url($data->e).'?success=loan\\Loan::created');

	})
	->update(function($data) {

		$data->e['payment'] = \loan\ScheduleLib::getContractPayment($data->e);
		$data->e['lastDueAt'] = $data->e->getLastDueAt($data->e['dues']);

		\loan\LoanLib::prepareForm($data->e, $data->acceptAccount);

		throw new ViewAction($data);

	})
	->doUpdate(function($data) {

		throw new ReloadAction('loan', 'Loan::updated');

	})
	->write('doSign', function($data) {

		\loan\LoanLib::sign($data->e);

		throw new ReloadAction('loan', 'Loan::signed');

	}, validate: ['canWrite', 'acceptSign'])
	->doDelete(function($data) {

		throw new RedirectAction(\loan\LoanUi::urlList($data->eStructure).'?success=loan\\Loan::deleted');

	})
	// Un emprunt se solde par défaut le jour même, un emprunt soldé rouvre sur la date de son solde ; `endedAt`
	// reste tel quel, pour que le panneau sache s'il solde ou s'il modifie un solde
	->update(function($data) {

		$data->e['settlementAt'] = $data->e['endedAt'] ?? \Clock::date();
		$data->e['settlement'] = \loan\ScheduleLib::getRemainingAtSettlement($data->e, $data->e['cRealignment'], $data->e['settlementAt']);

		throw new ViewAction($data);

	}, page: 'settle', validate: ['canWrite', 'acceptSettle'])
	->doUpdateProperties('doSettle', ['endedAt'], function($data) {

		throw new ReloadAction('loan', 'Loan::settled');

	}, validate: ['canWrite', 'acceptSettle'])
	// Annuler le solde ne prend aucune date : `endedAt` se construit à vide, quoi que la requête poste
	->write('doUnsettle', function($data) {

		$fw = new FailWatch();

		$data->e->build(['endedAt'], ['endedAt' => NULL], new \PropertyList('unsettle'));

		$fw->validate();

		\loan\LoanLib::update($data->e, ['endedAt']);

		throw new ReloadAction('loan', 'Loan::unsettled');

	}, validate: ['canWrite', 'acceptUnsettle'])
	// Ce qui reste dû à la date du solde, sous la date, recalculé à chaque saisie et sans rien écrire, comme `calculate`
	->read('calculateSettlement', function($data) {

		$fw = new FailWatch();

		$data->e->build(['endedAt'], $_POST);

		$fw->validate(
			onOk: function() use($data) {
				$data->settlement = \loan\ScheduleLib::getRemainingAtSettlement($data->e, $data->e['cRealignment'], $data->e['endedAt']);
			},
			onKo: function() use($data) {
				$data->settlement = NULL;
				throw new ViewAction($data);
			}
		);

		throw new ViewAction($data);

	}, method: 'post', validate: ['canWrite', 'acceptSettle'])
	/*
	 * La phrase « Soit 192,27 € par échéance » sous le nombre d'échéances, recalculée à chaque saisie et sans
	 * rien écrire. Un formulaire en cours de saisie est souvent incomplet : un refus ne s'y affiche pas, la
	 * phrase disparaît seulement, et les refus attendent la création.
	 */
	->post('calculate', function($data) {

		$eLoan = new \loan\Loan();

		if($eLoan->canWrite() === FALSE) {
			throw new NotAllowedAction();
		}

		$data->eLoan = $eLoan;

		$fw = new FailWatch();

		$eLoan->build(['capital', 'firstDueAt', 'frequency', 'dues', 'rate', 'method', 'deferral', 'deferralType', 'insurance'], $_POST);
		$eLoan['knownAt'] = NULL;
		$eLoan['knownCapital'] = NULL;
		$eLoan['endedAt'] = NULL;

		$fw->validate(
			onOk: function() use($data, $eLoan) {
				$data->payment = \loan\ScheduleLib::getContractPayment($eLoan);
				$data->lastDueAt = $eLoan->getLastDueAt($eLoan['dues']);
			},
			onKo: function() use($data) {
				$data->payment = NULL;
				$data->lastDueAt = NULL;
				throw new ViewAction($data);
			}
		);

		throw new ViewAction($data);

	});
?>
