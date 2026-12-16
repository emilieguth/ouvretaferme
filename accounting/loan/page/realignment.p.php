<?php
/**
 * Les recalages d'un emprunt, aux conditions des pages des emprunts (`index.p.php`) : l'abonnement Gestion,
 * le drapeau du prévisionnel et le droit de lire les emprunts, vérifiés ici pour toutes les routes.
 */
new \loan\RealignmentPage(function($data) {

	\structure\StructureLib::load($data);

	if(\loan\LoanSetting::isActive($data->eStructure) === FALSE) {
		throw new NotExistsAction();
	}

	if(\structure\StructureSetting::hasSubscriptionPackage()) {
		\structure\StructureLib::validateSoftware($data, 'accounting');
	}

	if(new \loan\Loan()->canRead() === FALSE) {
		throw new NotAllowedAction();
	}

	$data->acceptProof = \loan\LoanSetting::acceptProof($data->eStructure);
	$data->tosFeature = \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline());

})
	/*
	 * Les étapes de `Realignment::properties()` partent de l'emprunt entier et de ses autres recalages. Le
	 * formulaire propose un recalage au jour même, au taux et au nombre d'échéances qui courent ce jour-là,
	 * sauf quand un recalage tombe déjà ce jour-là ou après : un recalage suit le dernier, la date reste alors
	 * à saisir et la proposition vient avec elle (`calculate`). Un recalage saisi depuis le nouveau tableau de
	 * la banque porte sa lecture, que la création lui rattache.
	 */
	->getCreateElement(function($data) {

		$eLoan = \loan\LoanLib::getById(INPUT('loan', '?int'))->validate();

		$eReading = \loan\ReadingLib::getById(INPUT('reading', '?int'));

		if($eReading->notEmpty()) {
			$eReading->validate('canRead', 'acceptRealign');
		}

		$today = \Clock::date();

		$eRealignment = new \loan\Realignment([
			'id' => NULL,
			'loan' => $eLoan,
			'date' => NULL,
			'capital' => NULL,
			'rate' => NULL,
			'dues' => NULL,
			'remaining' => NULL,
			'eReading' => $eReading,
		]);

		if($eLoan['cRealignment']->empty() or max($eLoan['cRealignment']->getColumn('date')) < $today) {
			$eRealignment['date'] = $today;
			$eRealignment->merge(\loan\RealignmentLib::getProposal($eRealignment));
		}

		return $eRealignment;

	})
	->applyElement(function($data, \loan\Realignment $e) {
		$e['loan'] = \loan\LoanLib::getById($e['loan']['id']);
	})
	/*
	 * Un document lu préremplit le recalage à la date de la ligne retenue, et la proposition se recalcule à
	 * cette date. Le taux lu égal à celui qui court se dit à part : reposté tel quel, il ne change rien
	 * (`Realignment::properties()`). La date lue passe les mêmes étapes que celle qu'on saisit : refusée,
	 * elle reste affichée avec son refus, et rien ne se calcule à une date que l'envoi refuserait.
	 */
	->create(function($data) {

		$data->e['isRateUnchanged'] = FALSE;
		$data->fwDate = NULL;

		if($data->e['eReading']->notEmpty() and $data->e['eReading']->isRead()) {

			$values = $data->e['eReading']['values'];

			$valuesRead = array_filter(
				array_intersect_key($values, array_flip(\loan\RealignmentLib::getPropertiesCreate())),
				fn($value) => $value !== NULL
			);

			$fw = new FailWatch();

			$data->e->build(['date'], ['date' => $values['date']]);

			$fw->validate(onKo: function(\FailWatch $fw) use($data, $valuesRead) {

				$data->fwDate = $fw;

				$data->e->merge($valuesRead);
				$data->e['remaining'] = NULL;
				$data->e['payment'] = [];

				throw new ViewAction($data);

			});

			$data->e->merge(\loan\RealignmentLib::getProposal($data->e));
			$data->e->merge($valuesRead);

			$data->e['isRateUnchanged'] = (
				$values['rate'] !== NULL and
				$values['rate'] === \loan\ScheduleLib::getRateAt($data->e['loan'], $data->e->getOthers(), $data->e['date'])
			);

		}

		$data->e['payment'] = \loan\RealignmentLib::getPayment($data->e);

		throw new ViewAction($data);

	})
	// La fiche de l'emprunt, et non la page d'où le recalage est parti : celle-ci porte la lecture, que le recalage vient de prendre
	->doCreate(function($data) {

		throw new RedirectAction(\loan\LoanUi::url($data->e['loan']).'?success=loan\\Realignment::created');

	})
	// Un taux ou un nombre d'échéances inchangés se montrent tels qu'ils courent à la date du recalage
	->update(function($data) {

		$proposal = \loan\RealignmentLib::getProposal($data->e);

		$data->e['rate'] ??= $proposal['rate'];
		$data->e['dues'] ??= $proposal['dues'];
		$data->e['remaining'] = $proposal['remaining'];
		$data->e['payment'] = \loan\RealignmentLib::getPayment($data->e);

		throw new ViewAction($data);

	})
	/*
	 * Le formulaire se recalcule sans rien écrire. Une autre date (`propose`) change ce qu'il propose, le taux
	 * et les échéances qui courent ce jour-là, et le capital restant dû du tableau actuel. Chaque saisie
	 * recalcule l'échéance du tableau recalé, sur la proposition quand la date vient de la changer. Une date
	 * refusée se dit sous elle dès qu'elle change ; un autre champ refusé efface la phrase qu'il nourrit, et son
	 * refus attend l'envoi.
	 */
	->post('calculate', function($data) {

		$eRealignment = (POST('id', '?int') === NULL) ?
			new \loan\Realignment(['id' => NULL, 'loan' => \loan\LoanLib::getById(POST('loan', '?int'))]) :
			\loan\RealignmentLib::getById(POST('id', '?int'));

		$eRealignment->validate();

		$eRealignment['loan'] = \loan\LoanLib::getById($eRealignment['loan']['id']);

		$eRealignment->validate('canWrite', 'acceptWrite');

		$data->propose = POST('propose', 'bool');

		$data->fwDate = NULL;

		$fw = new FailWatch();

		$eRealignment->build(['date'], $_POST);

		// Le refus de la date suit la réponse, qui l'affiche sous elle et éteint les phrases qu'elle nourrit
		$fw->validate(onKo: function(\FailWatch $fw) use($data) {
			$data->fwDate = $fw;
			$data->proposed = [];
			$data->proposal = [];
			$data->remaining = NULL;
			$data->payment = [];
			throw new ViewAction($data);
		});

		$data->proposal = \loan\RealignmentLib::getProposal($eRealignment);
		$data->remaining = $data->proposal['remaining'];

		// Un taux ou des échéances changés depuis la date restent ceux de l'utilisateur
		$data->proposed = $data->propose ? array_diff(['rate', 'dues'], array_filter(POST('keep', 'array'), is_string(...))) : [];

		$input = array_intersect_key($data->proposal, array_flip($data->proposed)) + $_POST;

		$fw = new FailWatch();

		$eRealignment->build(['date', 'capital', 'rate', 'dues'], $input);

		$fw->validate(
			onOk: function() use($data, $eRealignment) {
				$data->payment = \loan\RealignmentLib::getPayment($eRealignment);
			},
			onKo: function() use($data) {
				$data->payment = [];
				throw new ViewAction($data);
			}
		);

		throw new ViewAction($data);

	})
	->doUpdate(function($data) {

		throw new ReloadAction('loan', 'Realignment::updated');

	})
	->doDelete(function($data) {

		throw new ReloadAction('loan', 'Realignment::deleted');

	});
?>
