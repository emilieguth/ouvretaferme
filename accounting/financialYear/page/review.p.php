<?php
new \financialYear\FinancialYearPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

	if(\financialYear\FinancialYearSetting::isReviewOpen(\user\ConnectionLib::getOnline(), $data->eStructure) === FALSE) {
		throw new NotExistsAction();
	}

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->read('index', function($data) {

		if(\financialYear\FinancialYearLib::isHasVatMissing($data->eStructure, $data->e)) {

			// L'écran de clôture pose la question à qui peut y répondre.
			if($data->eStructure->canManageAccounting()) {
				throw new RedirectAction(\structure\StructureUi::urlConnected('/financialYear/:close', $data->eStructure).'&id='.$data->e['id']);
			}

			\financialYear\HasVatLib::prepare($data, $data->e, 'closing');
			throw new ViewAction($data, ':hasVatGate');

		}

		$data->isClosed = $data->e->isClosed();

		$data->questions = \financialYear\ReviewLib::getQuestions($data->eStructure, $data->e);
		$data->states = \financialYear\ReviewLib::getStates($data->eStructure, $data->e, $data->questions);

		// Le grand livre renvoie ici par la question dont il a été ouvert, pour en rouvrir le panneau.
		$data->questionOpened = array_key_exists(GET('question'), $data->questions) ? GET('question') : NULL;

		$data->cycles = \financialYear\ReviewLib::groupByCycle($data->questions, $data->states, $data->questionOpened);
		$data->summary = \financialYear\ReviewLib::summarizeStates($data->states);

		throw new ViewAction($data);

	}, addValidate: ['acceptCloseView'])
	->read('question', function($data) {

		$data->questionKey = GET('question');
		$questions = \financialYear\ReviewLib::getQuestions($data->eStructure, $data->e);

		if(array_key_exists($data->questionKey, $questions) === FALSE) {
			throw new NotExistsAction();
		}

		$data->question = $questions[$data->questionKey];
		$data->state = \financialYear\ReviewLib::getStates($data->eStructure, $data->e, $questions)[$data->questionKey];
		// La borne au-delà de laquelle une dette est en retard, que la ligne d'un point absent rappelle.
		$data->state['overdueDays'] = \journal\ThirdPartyBalanceLib::getOverdueDays();

		$data->question['accounts'] = \financialYear\ReviewLib::getAccountsInPlan($data->eStructure, $data->e, $data->question['accounts']);
		$data->accounts = \financialYear\ReviewLib::getAccounts($data->eStructure, $data->e, $data->question);
		$data->book = \financialYear\ReviewLib::getBook($data->e, $data->accounts);

		$data->isWritable = ($data->eStructure->canManageAccounting() and $data->e->acceptReview());

		// Les questions des emprunts mènent à leurs échéanciers, et celle des intérêts courus dit ce que chacun
		// en compte à la clôture. Rien ne s'écrit : l'écriture reste à saisir.
		$acceptLoans = \loan\LoanSetting::acceptLinks($data->eStructure);

		$data->loansLink = ($acceptLoans and in_array($data->questionKey, ['B-EMPRUNTS-1', 'B-EMPRUNTS-2', 'B-EMPRUNTS-4'], TRUE));
		$cLoanAccrued = ($acceptLoans and $data->questionKey === 'B-EMPRUNTS-3')
			? \loan\LoanLib::getAccruedInterestAt($data->e['endDate'])
			: new Collection();

		// Le total se confronte au solde du 1688
		$data->loansAccrued = $cLoanAccrued->empty() ? [] : [
			'cLoan' => $cLoanAccrued,
			'total' => round($cLoanAccrued->sum('accruedInterest'), 2),
		];

		// Sans prise de position, le formulaire part de ce que dit le logiciel : une question qu'il
		// tranche est déjà vérifiée, et la décocher est le geste qui la fait repasser à vérifier.
		if($data->state['eReview']->empty()) {
			$data->state['eReview'] = new \financialYear\Review([
				'financialYear' => $data->e,
				'questionKey' => $data->questionKey,
				'verified' => ($data->state['state'] === \financialYear\ReviewLib::STATE_SOFTWARE),
				'comment' => NULL,
			]);
		}

		throw new ViewAction($data);

	}, addValidate: ['acceptCloseView'])
	->write('doUpdate', function($data) {

		$fw = new FailWatch();

		$eReview = new \financialYear\Review([
			'financialYear' => $data->e,
		]);

		$eReview->build(['questionKey', 'verified', 'comment'], $_POST);

		$fw->validate();

		\financialYear\ReviewLib::save($eReview);

		$questions = \financialYear\ReviewLib::getQuestions($data->eStructure, $data->e);

		$data->states = \financialYear\ReviewLib::getStates($data->eStructure, $data->e, $questions);
		$data->summary = \financialYear\ReviewLib::summarizeStates($data->states);

		// La réponse ne porte que le cycle de la question : l'ordre de ses lignes et son résumé changent avec elle.
		$cycle = $questions[$eReview['questionKey']]['cycle'];
		$data->cycle = array_find(\financialYear\ReviewLib::groupByCycle($questions, $data->states, $eReview['questionKey']), fn(array $group) => $group['cycle'] === $cycle);

		throw new ViewAction($data);

	}, addValidate: ['acceptCloseView', 'acceptReview']);
?>
