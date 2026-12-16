<?php
namespace financialYear;

class ImportUi {

	public function __construct() {

		\Asset::js('financialYear', 'import.js');
		\Asset::css('main', 'onboarding.css');
		\Asset::css('financialYear', 'financialYear.css');
		\Asset::js('main', 'onboarding.js');
		\Asset::js('financialYear', 'importTunnel.js');

	}

	/**
	 * $hasDone dit qu'une carte de fin d'import est posée au-dessus : son bouton « Finir la reprise » reste alors
	 * le seul bouton plein de l'écran.
	 */
	public function getContent(\structure\Structure $eStructure, array $lot, array $problems, bool $accepted, \Collection $cImport, bool $hasDone): string {

		$h = $this->getTunnel($eStructure, $lot, $problems, $accepted, $hasDone);

		if($lot['cImport']->empty()) {
			$h .= $this->getHistory($cImport);
		}

		return $h;

	}

	/**
	 * Sous l'avancement, un import que l'avancement montre arrêté (ImportLib::getPhase()) se dit
	 * « Interrompu », le mot du panneau au-dessus, plutôt que le libellé de son statut.
	 */
	public function getHistory(\Collection $cImport, \Collection $cImportProgress = new \Collection()): string {

		if($cImport->empty()) {
			return '';
		}

		// La borne du tunnel et des cartes qu'il pose au-dessus, pour que l'historique s'aligne sur leurs bords.
		$h = '<div class="onboarding-bound">';
			$h .= '<h3 class="mt-2">'.s("Historique des imports").'</h3>';
			$h .= $this->history($cImport, $cImportProgress);
		$h .= '</div>';

		return $h;

	}

	public function history(\Collection $cImport, \Collection $cImportProgress): string {

		// Au téléphone, chaque import se lit en carte : l'exercice en tête, son état à droite, le reste dessous.
		$h = '<div class="util-table util-table-stack util-table-even util-list-cards financial-year-import-history">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Exercice").'</div>';
				$h .= '<div>'.s("Statut").'</div>';
				$h .= '<div class="text-center">'.s("Créé le").'</div>';
				$h .= '<div class="text-center">'.s("Mis à jour le").'</div>';
				$h .= '<div class="text-center">'.s("Nombre d'écritures").'</div>';
			$h .= '</div>';

			foreach($cImport as $eImport) {

				$h .= '<div class="util-table-row">';
					$h .= '<div>'.($eImport['financialYear']->empty() ? self::getYears($eImport) : $eImport['financialYear']->getLabel()).'</div>';
					$h .= '<div class="util-table-stack-action">'.$this->getHistoryStatus($eImport, $cImportProgress).'</div>';
					$h .= '<div class="text-center" data-label="'.s("Créé le").'">'.\util\DateUi::numeric($eImport['createdAt'], \util\DateUi::DATE_HOUR_MINUTE).'</div>';
					$h .= '<div class="text-center" data-label="'.s("Mis à jour le").'">'.\util\DateUi::numeric($eImport['updatedAt'], \util\DateUi::DATE_HOUR_MINUTE).'</div>';
					$h .= '<div class="text-center" data-label="'.s("Écritures").'">'.\util\TextUi::number($eImport['lines']).'</div>';
					$h .= $this->getHistoryReason($eImport);
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'état d'un import en pastille, dans les teintes de la page « Finir la reprise » : ce qui est fait en
	 * vert, ce qui est à reprendre en rouge, ce qui attend, tourne ou attend une réponse de la personne en bleu,
	 * et ce qui a été abandonné en gris.
	 */
	private function getHistoryStatus(Import $eImport, \Collection $cImportProgress): string {

		if($eImport['errors'] !== NULL) {
			[$tint, $label] = ['danger', s("En erreur")];
		} else if(
			$cImportProgress->offsetExists($eImport['id']) and
			$cImportProgress[$eImport['id']]['phase'] === ImportLib::PHASE_STOPPED
		) {
			[$tint, $label] = ['danger', s("Interrompu")];
		} else {
			$tint = match($eImport['status']) {
				Import::DONE => 'success',
				Import::REFUSED_INTERNAL => 'danger',
				Import::CANCELLED, Import::WITHDRAWN => 'neutral',
				Import::CREATED, Import::WAITING, Import::IN_PROGRESS, Import::FEEDBACK_TO_TREAT, Import::FEEDBACK_REQUESTED => 'info',
			};
			$label = self::p('status')->values[$eImport['status']];
		}

		return '<span class="badge badge-'.$tint.' badge-dot">'.$label.'</span>';

	}

	/**
	 * Ce qui explique un import en erreur ou refusé, sous sa ligne et sur toute sa largeur.
	 */
	private function getHistoryReason(Import $eImport): string {

		if($eImport['errors'] !== NULL) {

			$reason = s("Le traitement n'est pas réalisable.");

			if($eImport['errors']->get() & Import::DATES) {
				$reason .= ' '.s("Certaines écritures ne correspondent pas aux dates de l'exercice choisi.");
			}

		} else if($eImport['status'] === Import::REFUSED_INTERNAL) {
			$reason = s("Certaines écritures correspondent à des ventes réalisées sur {siteName}.<br />Pour importer vos ventes réalisées sur {siteName}, rendez-vous sur la page <link><b>{icon} Import automatique</b></link>", ['link' => '<a href="'.\structure\StructureUi::urlBase(\structure\Structure::getConnected()).'/import/ventes:synthese">', 'icon' => \Asset::icon('magic')]);
		} else {
			return '';
		}

		return '<div class="util-annotation financial-year-import-history-reason">'.$reason.'</div>';

	}

	public static function getYears(Import $eImport): string {

		if(substr($eImport['startDate'], 0, 4) === substr($eImport['endDate'], 0, 4)) {
			return substr($eImport['startDate'], 0, 4);
		}

		return substr($eImport['startDate'], 0, 4).' - '.substr($eImport['endDate'], 0, 4);

	}

	public function getTunnel(\structure\Structure $eStructure, array $lot, array $problems, bool $accepted, bool $hasDone): string {

		$cImport = $lot['cImport'];
		$steps = self::getTunnelSteps($lot);

		if($lot['stepOpened'] !== NULL) {
			$current = $steps[$lot['stepOpened']];
		} else {
			$current = (
				$cImport->empty() or
				($problems !== [] and $accepted === FALSE) or
				$lot['answers']['controlsAnswered'] === FALSE
			) ? 1 : 2;
		}

		$form = new \util\FormUi(['firstColumnSize' => 40]);

		$h = '<div id="fec-import-tunnel" class="onboarding" data-step="'.$current.'" onrender="FinancialYearImportTunnel.start(this)">';

			if($cImport->notEmpty()) {
				$h .= $this->getWeigh($lot);
			}

			$h .= $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/fec:doImport', $eStructure), [
				'id' => 'fec-import',
				'binary' => TRUE,
				'novalidate',
				'data-weigh' => \structure\StructureUi::urlConnected('/financialYear/fec:weigh', $eStructure),
				'data-check' => \structure\StructureUi::urlConnected('/financialYear/fec:checkStep', $eStructure),
			]);

				$h .= '<div class="util-card onboarding-panel onboarding-panel-progress-top onboarding-panel-plain">';

					$h .= $this->getTunnelProgress($steps);

					$h .= '<div class="onboarding-steps">';

						$errors = '';

						foreach($problems as $filename => $problemsFile) {
							$errors .= $this->getProblems($filename, $problemsFile);
						}

						$h .= $this->getStepFiles($eStructure, $form, $current === 1 ? $errors : '', $lot, count($problems), $hasDone);

						if(isset($steps['exercises'])) {
							$h .= $this->getStepExercises($form, $steps, $lot, $current === $steps['exercises'] ? $errors : '');
						}

						if(isset($steps['journals'])) {
							$h .= $this->getStepJournals($form, $steps, $lot, $current === $steps['journals'] ? $errors : '');
						}

						if(isset($steps['accounts'])) {
							$h .= $this->getStepAccounts($eStructure, $form, $steps, $lot, $current === $steps['accounts'] ? $errors : '');
						}

						if(isset($steps['thirdParties'])) {
							$h .= $this->getStepThirdParties($form, $steps, $lot, $current === $steps['thirdParties'] ? $errors : '');
						}

						if(isset($steps['bank'])) {
							$h .= $this->getStepBank($form, $steps, $lot, $current === $steps['bank'] ? $errors : '');
						}

						if(isset($steps['import'])) {
							$h .= $this->getStepImport($eStructure, $form, $steps, $lot, $current === $steps['import'] ? $errors : '');
						}

						$h .= $this->getTunnelTip($steps, $lot);

					$h .= '</div>';

				$h .= '</div>';

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	protected static function getTunnelSteps(array $lot): array {

		$steps = ['files' => 1];

		if($lot['cImport']->empty()) {
			return $steps;
		}

		foreach($lot['steps'] as $step) {
			$steps[$step] = count($steps) + 1;
		}

		$steps['import'] = count($steps) + 1;

		return $steps;

	}

	protected function getTunnelProgress(array $steps): string {

		$names = self::getTunnelNames();

		$h = '<div class="onboarding-progress">';

			$h .= '<div class="onboarding-stepper">';

				foreach($names as $name => $label) {
					$h .= isset($steps[$name]) ? '<span data-step="'.$steps[$name].'"></span>' : '<span></span>';
				}

			$h .= '</div>';

			$h .= '<div class="onboarding-progress-label onboarding-progress-names">';

				foreach($names as $name => $label) {
					$h .= isset($steps[$name]) ? '<span data-onboarding-name="'.$steps[$name].'">'.$label.'</span>' : '<span>'.$label.'</span>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les sept étapes du parcours. Une étape sans question pour le lot n'a pas de clé dans getTunnelSteps()
	 * (ImportLib::getLotSteps()), et son nom reste gris dans la barre.
	 */
	protected static function getTunnelNames(): array {

		return [
			'files' => s("Déposer"),
			'exercises' => s("Exercices"),
			'journals' => s("Journaux"),
			'accounts' => s("Comptes"),
			'thirdParties' => s("Tiers"),
			'bank' => s("Banque, caisse"),
			'import' => s("Importer"),
		];

	}

	protected function getTunnelTip(array $steps, array $lot): string {

		$tips = [
			'files' => [s("Qu'est-ce qu'un FEC ?"), s("Le fichier des écritures comptables d'un exercice. Votre cabinet l'exporte au format texte, un fichier par exercice.")],
			'journals' => [s("Pourquoi faire correspondre les journaux ?"), s("Les journaux de votre ancienne comptabilité doivent correspondre à ceux qui existent sur {siteName}. Cela permet d'organiser vos écritures de la même manière qu'habituellement.")],
			'accounts' => [s("Et si un compte manque à votre plan ?"), s("Il n'est pas créé. Ses lignes passent sur le compte que vous choisissez.")],
			'thirdParties' => [s("Pourquoi créer des tiers ?"), s("Chaque ligne 401 ou 411 est rattachée à son fournisseur ou à son client, et le grand livre les suit un par un.")],
			'bank' => [],
			'exercises' => $this->getTunnelTipExercises($lot),
			'import' => [],
		];

		$h = '<div class="util-card onboarding-tip">';
			$h .= \Asset::icon('info-circle');
			$h .= '<div>';
				foreach($steps as $name => $step) {
					if($tips[$name] !== []) {
						$h .= '<span data-onboarding-tip="'.$step.'"><b>'.$tips[$name][0].'</b> '.$tips[$name][1].'</span>';
					}
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected function getTunnelTipExercises(array $lot): array {

		if($lot['hasVat'] !== [] and $lot['isHasVatWritable']) {
			return [s("Que change la TVA à l'import ?"), s("Chaque écriture du fichier reçoit sa règle de TVA selon la redevabilité de la structure. La réponse s'ajoute à l'historique de la structure, à la date d'ouverture de l'exercice.")];
		}

		if($lot['cImport']->find(fn($eImport) => $eImport['hasStatusQuestion'])->notEmpty()) {
			return [s("Quand clôturer l'exercice ?"), s("Quand le fichier est celui de l'exercice terminé, que votre cabinet remet une fois ses comptes arrêtés. Un exercice clôturé ne reçoit plus d'écriture.")];
		}

		if($lot['cImport']->find(fn($eImport) => $eImport['warningOpening'])->notEmpty()) {
			return [s("Qu'est-ce qu'un à-nouveau ?"), s("La reprise, au premier jour de l'exercice, des soldes de bilan de l'exercice précédent. Un exercice n'en porte qu'une fois.")];
		}

		return [];

	}

	protected function getTunnelFooter(string $action, bool $back = TRUE): string {

		$h = '<div class="onboarding-footer">';

			if($back) {
				$h .= '<div class="onboarding-footer-side"><a class="btn btn-outline-primary" data-onboarding-back>'.s("Retour").'</a></div>';
			}

			$h .= '<div class="onboarding-footer-main">'.$action.'</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getTunnelNext(string $step): string {

		return $this->getTunnelFooter('<a class="btn btn-primary" data-onboarding-next data-fec-import-check="'.$step.'">'.s("Continuer").' '.\Asset::icon('arrow-right').'</a>');

	}

	/**
	 * Quand la réponse refuse des fichiers, le titre les compte avec les fichiers lus : les chiffres et les
	 * contrôles qui suivent ne portent que sur ces derniers.
	 */
	protected function getStepFiles(\structure\Structure $eStructure, \util\FormUi $form, string $errors, array $lot, int $refused, bool $hasDone): string {

		$controls = $this->getControls($eStructure, $form, $lot);

		$cImport = $lot['cImport'];

		$h = '<section class="onboarding-step" data-step="1">';

			if($cImport->empty()) {
				$h .= '<h2>'.s("Quels fichiers importer ?").'</h2>';
			} else if($refused > 0) {
				$h .= '<h2>'.p("{value} FEC sur {total} est lu", "{value} FEC sur {total} sont lus", $cImport->count(), ['total' => $cImport->count() + $refused]).'</h2>';
			} else if($cImport->count() === 1) {
				$h .= '<h2>'.s("Le FEC {value} est lu", self::getYears($cImport->first())).'</h2>';
			} else {
				$h .= '<h2>'.s("Les {value} FEC sont lus", $cImport->count()).'</h2>';
			}

			$h .= $errors;

			if($cImport->notEmpty()) {
				$h .= $this->getFigures($lot);
			}

			$h .= $controls;

			$content = '';

			$link = ['icon' => \Asset::icon('magic'), 'link' => '<a href="'.\structure\StructureUi::urlBase($eStructure).'/import/ventes:synthese">'];
			if($eStructure['hasInvoicingIn']) {
				$content .= s("Le fichier FEC doit provenir d'un logiciel externe à {siteName}.<br />Si vous souhaitez importer vos ventes réalisées sur {siteName} et vos factures électroniques d'achat, rendez-vous sur la page <link><b>{icon} Import automatique</b></link>.", $link);
			} else {
				$content .= s("Le fichier FEC doit provenir d'un logiciel externe à {siteName}.<br />Si vous souhaitez importer vos ventes réalisées sur {siteName}, rendez-vous sur la page <link><b>{icon} Import automatique</b></link>.", $link);
			}

			$h .= \main\DesignUi::getCallout('info', $content);

			$h .= $form->group(s("Fichiers FEC"), $form->file('fec[]', ['accept' => '.txt', 'multiple' => 'multiple']), ['data-wrapper' => 'filename']);

			$deposit = $form->submit(s("Lire les fichiers"), [
				'class' => ($cImport->empty() and $hasDone === FALSE) ? 'btn btn-primary' : 'btn btn-outline-primary',
				'data-fec-import-action' => \structure\StructureUi::urlConnected('/financialYear/fec:doDeposit', $eStructure),
				'data-waiter' => s("Lecture des fichiers en cours, merci de patienter..."),
			]);

			// Les questions du dépôt se répondent avant les étapes suivantes, et « Continuer » les fait
			// vérifier : sans elles, le lot s'ouvre déjà sur l'étape 2, et l'étape garde « Continuer » pour
			// qui y revient lire les chiffres du dépôt.
			if($cImport->empty()) {
				$h .= $this->getTunnelFooter($deposit, back: FALSE);
			} else {
				$h .= $this->getTunnelFooter($deposit.'<a class="btn btn-primary" data-onboarding-next data-fec-import-check="files">'.s("Continuer").' '.\Asset::icon('arrow-right').'</a>', back: FALSE);
			}

		$h .= '</section>';

		return $h;

	}

	/**
	 * Une question par fichier signalé, que fec:doImport exige : les écritures déséquilibrées, puis
	 * le SIREN d'une autre structure. Le « non » retire le fichier du lot (importTunnel.js).
	 */
	protected function getControls(\structure\Structure $eStructure, \util\FormUi $form, array $lot): string {

		$h = '';

		foreach($lot['cImport'] as $eImport) {

			$filename = encode($eImport['filename']);

			if(array_key_exists($eImport['id'], $lot['answers']['unbalanced'])) {

				$unbalanced = $eImport['rules']['controles']['desequilibrees'];

				$content = '<ul>';

					foreach($unbalanced['items'] as $entry) {
						$content .= '<li>'.self::getEntry($entry).'</li>';
					}

					if($unbalanced['count'] > count($unbalanced['items'])) {
						$content .= '<li>'.p("Et {value} autre écriture.", "Et {value} autres écritures.", $unbalanced['count'] - count($unbalanced['items'])).'</li>';
					}

				$content .= '</ul>';

				$content .= $this->getControlGroup($eStructure, $form, $eImport, 'unbalanced', s("Les importer telles quelles ?"), $lot['answers']['unbalanced'][$eImport['id']]);

				$h .= \main\DesignUi::getAccentCard('warning', NULL, p("{value} écriture de {filename} n'est pas équilibrée", "{value} écritures de {filename} ne sont pas équilibrées", $unbalanced['count'], ['filename' => $filename]), $content, margin: 'mb-1');

			}

			if(array_key_exists($eImport['id'], $lot['answers']['siren'])) {

				$content = $this->getControlGroup($eStructure, $form, $eImport, 'siren', s("Ce fichier est-il celui de votre structure ?"), $lot['answers']['siren'][$eImport['id']]);

				$h .= \main\DesignUi::getAccentCard('warning', NULL, s("{filename} a le SIREN {value}, qui n'est pas celui de votre structure", ['filename' => $filename, 'value' => \taxReturn\SubsidiaryUi::getSiren($eImport['siren'])]), $content, margin: 'mb-1');

			}

		}

		return $h;

	}

	/**
	 * Ce que les fichiers lus contiennent, puis les contrôles qu'ils ont tous passés (ImportLib::getLotFigures()).
	 * Un contrôle qu'un fichier ne passe pas ne figure pas dans la liste.
	 */
	protected function getFigures(array $lot): string {

		$figures = $lot['figures'];
		$financialYears = $figures['financialYears'];
		$isLot = ($lot['cImport']->count() > 1);

		$tiles = [];

		if(count($financialYears) === 1) {
			$eFinancialYear = $financialYears[0];
			$tiles[] = \main\DesignUi::getFigure($eFinancialYear->getLabel(), s("Exercice, du {start} au {end}", ['start' => \util\DateUi::numeric($eFinancialYear['startDate']), 'end' => \util\DateUi::numeric($eFinancialYear['endDate'])]));
		} else if($financialYears !== []) {
			$tiles[] = \main\DesignUi::getFigure(implode(', ', array_map(fn(FinancialYear $eFinancialYear) => $eFinancialYear->getLabel(), $financialYears)), s("Exercices"));
		}

		if($figures['entries'] !== NULL) {
			$tiles[] = \main\DesignUi::getFigure(\util\TextUi::number($figures['entries']), p("Écriture", "Écritures", $figures['entries']));
		}

		$tiles[] = \main\DesignUi::getFigure(\util\TextUi::number($figures['lines']), p("Ligne d'écriture", "Lignes d'écriture", $figures['lines']));
		$tiles[] = \main\DesignUi::getFigure(\util\TextUi::number($lot['rules']['journals']), p("Journal", "Journaux", $lot['rules']['journals']));

		$h = \main\DesignUi::getFigures($tiles);

		$checks = [];

		if($figures['isBalanced']) {
			$checks[] = $isLot ? s("Dans chaque fichier, le total des débits est égal à celui des crédits.") : s("Le total des débits est égal à celui des crédits.");
		}

		if($figures['isEntriesBalanced']) {
			$checks[] = s("Chaque écriture est équilibrée.");
		}

		if($figures['isSirenChecked']) {
			$checks[] = $isLot ? s("Le SIREN de chaque fichier est celui de votre structure.") : s("Le SIREN du fichier est celui de votre structure.");
		}

		$eImport = $lot['cImport']->first();

		if($isLot) {
			$checks[] = s("Les lignes de chaque fichier sont datées dans son exercice.");
		} else if($eImport['eFinancialYearTarget']->notEmpty()) {
			$checks[] = $eImport['isCreated'] ?
				s("Toutes les lignes sont datées dans l'exercice {value}, qui sera créé.", $eImport['eFinancialYearTarget']->getLabel()) :
				s("Toutes les lignes sont datées dans l'exercice {value}.", $eImport['eFinancialYearTarget']->getLabel());
		}

		if($checks !== []) {

			$stepItems = '';
			foreach($checks as $check) {
				$stepItems .= \main\DesignUi::getProcedureStep('<div>'.$check.'</div>');
			}
			$h .= \main\DesignUi::getProcedure($stepItems, 'check');

		}

		return $h;

	}

	protected function getControlGroup(\structure\Structure $eStructure, \util\FormUi $form, Import $eImport, string $name, string $label, ?bool $answer): string {

		$wrapper = $name.'['.$eImport['id'].']';

		return $form->group($label, $form->yesNo($wrapper, $answer), [
			'data-wrapper' => $wrapper,
			'data-fec-import-cancel' => \structure\StructureUi::urlConnected('/financialYear/fec:doCancel', $eStructure),
			'data-import' => $eImport['id'],
			'data-status' => Import::CANCELLED,
			'data-fec-import-confirm' => s("Retirer le fichier {value} de l'import ?", $eImport['filename']),
		]);

	}

	protected function getStepJournals(\util\FormUi $form, array $steps, array $lot, string $errors): string {

		$journals = [];
		foreach($lot['cJournalCode'] as $eJournalCode) {
			$journals[$eJournalCode['id']] = $eJournalCode['name'].' ('.$eJournalCode['code'].')';
		}

		$h = '<section class="onboarding-step" data-step="'.$steps['journals'].'">';

			$h .= '<h2>'.s("À quel journal faire correspondre chaque journal de votre cabinet ?").'</h2>';

			$h .= $errors;

			$h .= '<div>';

				foreach($lot['journals'] as $key => $journal) {

					$name = $journal['code'].' · '.$journal['label'];
					$nameCreated = $journal['codeCreated'].' · '.$journal['label'];

					$values = $journals;

					foreach($lot['answers']['journalsCreated'] as $keyCreated) {
						if($keyCreated !== $key) {
							$values['create:'.$keyCreated] = s("{value} (créé à cet import)", $lot['journals'][$keyCreated]['codeCreated'].' · '.$lot['journals'][$keyCreated]['label']);
						}
					}

					$values['create'] = s("Créer le journal {value}", $nameCreated);

					$label = encode($name).'<br /><span class="color-muted">'.p("{value} ligne", "{value} lignes", $journal['lines'], ['value' => \util\TextUi::number($journal['lines'])]).'</span>';

					$h .= $form->group($label, $form->select('journaux['.$key.']', $values, $lot['answers']['journals'][$key], [
						'data-journal' => $key,
						'data-journal-created' => s("{value} (créé à cet import)", $nameCreated),
					]));

				}

			$h .= '</div>';

			$h .= $this->getTunnelNext('journals');

		$h .= '</section>';

		return $h;

	}

	protected function getStepAccounts(\structure\Structure $eStructure, \util\FormUi $form, array $steps, array $lot, string $errors): string {

		$h = '<section class="onboarding-step" data-step="'.$steps['accounts'].'">';

			$h .= '<h2>'.s("À quels comptes rattacher ceux de votre cabinet ?").'</h2>';

			$h .= $errors;

			$h .= '<div>';

				foreach($lot['accounts'] as $key => $account) {

					$eOperation = new \journal\Operation([
						'accountNumber' => $lot['answers']['accounts'][$key],
						'account' => $account['eAccount'],
					]);

					$field = $form->dynamicField($eOperation, 'accountNumber', function($d) use($key) {
						$d->name = 'comptes['.$key.']';
						// Réécrit en entier, autocompleteBody passant par __set.
						$d->autocompleteBody = ($d->autocompleteBody ?? []) + ['withInactive' => 1];
					});

					$h .= $form->group(encode($account['number'].' · '.$account['label']), $field, ['data-wrapper' => 'comptes['.$key.']']);

				}

				if($lot['payments'] !== []) {

					$methods = [];
					foreach($lot['cMethod'] as $eMethod) {
						$methods[$eMethod['id']] = $eMethod['name'];
					}

					foreach($lot['payments'] as $key => $payment) {
						$h .= $form->group(encode($payment['label']), $form->select('paiements['.$key.']', $methods, $lot['answers']['payments'][$key]));
					}

				}

			$h .= '</div>';

			$h .= $this->getTunnelNext('accounts');

		$h .= '</section>';

		return $h;

	}

	/**
	 * Une liste par groupe de libellés (ImportLib::getLotThirdParties()), comme à l'étape Journaux. Les
	 * premiers groupes s'affichent, les autres attendent « Afficher les autres tiers » et partent quand
	 * même avec leur réponse proposée ; un refus sur l'un d'eux l'affiche (importTunnel.js). Le champ du
	 * tiers existant ne s'affiche que quand « Rattacher » est choisi, par la feuille de style. Un tiers
	 * du même nom ne se crée pas : l'index du nom le refuserait, et le choix n'est pas offert. Les
	 * libellés viennent du fichier et passent tous par encode().
	 */
	protected function getStepThirdParties(\util\FormUi $form, array $steps, array $lot, string $errors): string {

		$groups = $lot['thirdParties']['groups'];
		$hidden = $lot['thirdParties']['hidden'];

		$labels = array_sum(array_map(fn(array $group) => count($group['labels']), $groups));
		$total = $labels + $hidden;

		$h = '<section class="onboarding-step" data-step="'.$steps['thirdParties'].'">';

			$h .= '<h2>'.s("Quels tiers créer depuis le fichier ?").'</h2>';

			$h .= '<p class="onboarding-help">';
				if($hidden === 0) {
					$h .= p("{value} libellé de tiers", "{value} libellés de tiers", $total, ['value' => \util\TextUi::number($total)]).', ';
					$h .= p("regroupé en {value} tiers.", "regroupés en {value} tiers.", $total, ['value' => \util\TextUi::number(count($groups))]);
				} else {
					$h .= p("{value} libellé de tiers.", "{value} libellés de tiers.", $total, ['value' => \util\TextUi::number($total)]).' ';
					$h .= p("Le tiers qui a le plus de lignes est proposé ci-dessous,", "Les {value} tiers qui ont le plus de lignes sont proposés ci-dessous,", count($groups), ['value' => \util\TextUi::number(count($groups))]).' ';
					$h .= p("l'autre libellé sera importé sans tiers.", "les {value} autres libellés seront importés sans tiers.", $hidden, ['value' => \util\TextUi::number($hidden)]);
				}
			$h .= '</p>';

			$h .= $errors;

			$fields = [];

			foreach($groups as $key => $group) {

				$values = [];

				if($group['isSameName'] === FALSE) {
					$values['create'] = s("Créer le tiers {value}", $group['name']);
				}

				$values['attach'] = s("Rattacher à un tiers existant");
				$values['none'] = s("Ne pas créer de tiers");

				// select() échappe ses libellés, le nom compris
				$field = $form->select('tiers['.$key.']', $values, $lot['answers']['thirdParties'][$key], ['required' => TRUE]);

				$eOperation = new \journal\Operation([
					'thirdParty' => $lot['answers']['thirdPartiesAttached'][$key],
				]);

				$attach = $form->dynamicField($eOperation, 'thirdParty', function(\PropertyDescriber $d) use($key) {
					$d->name = 'tiersExistant['.$key.']';
					// Après ThirdPartyUi::query(), qui pose le sien
					$d->wrapper = 'tiersExistant['.$key.']';
					$d->autocompleteBody = ['withCreate' => FALSE];
				});

				$field .= '<div class="financial-year-import-third-party-attach" data-wrapper="tiersExistant['.$key.']">'.$attach.'</div>';
				$field .= $this->getThirdPartyGroupLabels($group);

				$fields[] = $form->group($this->getThirdPartyGroupLabel($group), $field, ['data-wrapper' => 'tiers['.$key.']', 'class' => 'financial-year-import-third-party']);

			}

			$h .= '<div>'.implode('', array_slice($fields, 0, \cash\CashSetting::SUMMARY_OPEN_LIMIT)).'</div>';

			$more = count($fields) - \cash\CashSetting::SUMMARY_OPEN_LIMIT;

			if($more > 0) {
				$h .= '<div class="hide" data-fec-import-third-party-more>'.implode('', array_slice($fields, \cash\CashSetting::SUMMARY_OPEN_LIMIT)).'</div>';
				$h .= '<a class="btn btn-outline-primary" data-fec-import-third-party-show>'.p("Afficher l'autre tiers", "Afficher les {value} autres tiers", $more, ['value' => \util\TextUi::number($more)]).'</a>';
			}

			$h .= $this->getTunnelNext('thirdParties');

		$h .= '</section>';

		return $h;

	}

	/**
	 * Une question pour tout le lot, « oui » posé d'avance. Les nombres sont ceux que le rapprochement met en
	 * regard sur chaque exercice (ImportLib::getLotBank()), pas ceux qu'il rapprochera.
	 */
	protected function getStepBank(\util\FormUi $form, array $steps, array $lot, string $errors): string {

		$h = '<section class="onboarding-step" data-step="'.$steps['bank'].'">';

			$h .= '<h2>'.(($lot['bankAccounts'] !== []) ? s("Les numéros de compte comptable de vos comptes bancaires") : s("Que faire de ce que votre banque et votre caisse ont déjà ?")).'</h2>';

			$h .= $errors;

			if($lot['bankAccounts'] !== []) {
				$h .= $this->getBankAccounts($form, $lot['bankAccounts'], $lot['answers']['bankAccounts']);
			}

			if($lot['bank'] !== []) {

				// Les comptes de banque des FEC, 512 quand ils n'en portent pas d'autre
				$classes = implode(', ', $lot['bankClasses'] ?: [\account\AccountSetting::BANK_ACCOUNT_CLASS]);

				foreach($lot['bank'] as $financialYear) {

					$year = $financialYear['eFinancialYear']->getLabel();

					$h .= \main\DesignUi::getFigures([
						\main\DesignUi::getFigure(\util\TextUi::number($financialYear['waiting']), p("Opération bancaire en attente sur l'exercice {year}", "Opérations bancaires en attente sur l'exercice {year}", $financialYear['waiting'], ['year' => $year])),
						\main\DesignUi::getFigure(\util\TextUi::number($financialYear['lines']), p("Ligne {accounts} de vos FEC sur l'exercice {year}", "Lignes {accounts} de vos FEC sur l'exercice {year}", $financialYear['lines'], ['year' => $year, 'accounts' => $classes])),
					]);

				}

				$h .= $form->group(
					s("Souhaitez-vous que Ouvretaferme tente de rapprocher les opérations bancaires des lignes {accounts} après l'import ?", ['accounts' => $classes]),
					$form->yesNo('rapprochement', $lot['answers']['bank']),
					['data-wrapper' => 'rapprochement']
				);

				$h .= $form->hidden('rapprochementAtteint', $lot['answers']['bankReached'] ? '1' : '');

			}

			$h .= $this->getTunnelNext('bank');

		$h .= '</section>';

		return $h;

	}

	/**
	 * Le numéro de chaque compte bancaire face aux comptes de banque des FEC (ImportLib::getLotBankAccounts()) : ce
	 * qu'il est, ce qu'il sera après l'import, et ce que le changement emporte.
	 *
	 * @param array|null $answers les numéros envoyés, NULL avant tout envoi
	 */
	protected function getBankAccounts(\util\FormUi $form, array $bankAccounts, ?array $answers): string {

		$h = '<p>'.s("Le numéro de compte comptable paramétré sur votre compte bancaire ne correspond pas à celui de votre FEC à importer. Vérifiez son paramétrage ci-dessous pour les réaligner lors de l'import.").'</p>';

		$h .= '<table class="util-table-stack util-list-cards util-list-cards-rows util-list-cards-plain">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Compte bancaire").'</th>';
					$h .= '<th>'.s("FEC").'</th>';
					$h .= '<th>'.s("Compte bancaire aujourd'hui").'</th>';
					$h .= '<th>'.s("Compte bancaire après l'import").'</th>';
					$h .= '<th>'.s("Commentaire").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

			foreach($bankAccounts as $bankAccount) {

				$eBankAccount = $bankAccount['eBankAccount'];
				$accountNumber = encode($eBankAccount['accountNumber']);

				$h .= '<tr class="util-list-row">';
					$h .= '<td class="util-list-subject">'.encode($eBankAccount['description']).'</td>';
					$h .= '<td data-label="'.s("FEC").'">'.($bankAccount['fec'] === NULL ? '-' : encode($bankAccount['fec'])).'</td>';
					$h .= '<td data-label="'.s("Compte bancaire aujourd'hui").'">'.$accountNumber.'</td>';

					if($bankAccount['choices'] === []) {

						$h .= '<td data-label="'.s("Compte bancaire après l'import").'">'.$accountNumber.'</td>';
						$h .= '<td class="financial-year-import-bank-comment" data-label="'.s("Commentaire").'">'.s("Pas de changement").'</td>';

					} else if($bankAccount['accept'] === FALSE) {

						$h .= '<td data-label="'.s("Compte bancaire après l'import").'">'.$accountNumber.'</td>';
						$h .= '<td class="financial-year-import-bank-comment" data-label="'.s("Commentaire").'">'.match($bankAccount['reason']) {
							'validated' => s("Des écritures de ce compte bancaire sont validées, son numéro ne change plus."),
							'shared' => s("Un autre compte bancaire utilise aussi le compte {value}, et leurs écritures ne peuvent pas être séparées.", $accountNumber),
						}.'</td>';

					} else {

						$values = array_combine($bankAccount['choices'], $bankAccount['choices']);

						$selected = ($answers === NULL) ? $bankAccount['recommended'] : ($answers[$eBankAccount['id']] ?? NULL);

						$h .= '<td data-label="'.s("Compte bancaire après l'import").'" data-wrapper="bankAccountNumber['.$eBankAccount['id'].']">'.$form->select('bankAccountNumber['.$eBankAccount['id'].']', $values, ($selected === '') ? NULL : $selected, [
							'class' => 'financial-year-import-bank-number',
							'placeholder' => s("{value}, pas de changement", $eBankAccount['accountNumber']),
						]).'</td>';

						$comments = [];

						if($bankAccount['recommended'] !== NULL) {
							$comments[] = s("Recommandé");
						}

						if($bankAccount['moved'] > 0) {
							$comments[] = ($bankAccount['recommended'] === NULL) ?
								p("Votre écriture n'est pas encore validée, elle sera déplacée du compte {account} au compte choisi.", "Vos {value} écritures ne sont pas encore validées, elles seront déplacées du compte {account} au compte choisi.", $bankAccount['moved'], ['account' => $accountNumber]) :
								p("Votre écriture n'est pas encore validée, elle sera déplacée du compte {account} au compte {new}.", "Vos {value} écritures ne sont pas encore validées, elles seront déplacées du compte {account} au compte {new}.", $bankAccount['moved'], ['account' => $accountNumber, 'new' => encode($bankAccount['recommended'])]);
						}

						$h .= '<td class="financial-year-import-bank-comment" data-label="'.s("Commentaire").'">'.implode('<br/>', $comments).'</td>';

					}

				$h .= '</tr>';

			}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les libellés d'un groupe que son nom ne dit pas déjà. Chaque libellé est ramené à un seul espace,
	 * insécables compris, puis taillé : le HTML rend à l'identique deux libellés qui ne diffèrent que par
	 * leurs espaces, et les nommer tous deux montrerait deux fois le même. Ni ces doublons ni le libellé égal
	 * au nom du groupe ne sont redits, et rien ne s'affiche quand il n'en reste aucun. Un groupe peut réunir
	 * beaucoup de libellés : les premiers seulement sont nommés, les autres comptés.
	 */
	protected function getThirdPartyGroupLabels(array $group): string {

		$normalize = fn(string $label): string => trim(preg_replace('/\s+/u', ' ', $label));

		$labelsShown = [];

		foreach($group['labels'] as $label) {
			$labelsShown[$normalize($label)] = TRUE;
		}

		unset($labelsShown[$normalize($group['name'])]);

		if($labelsShown === []) {
			return '';
		}

		$labels = array_map(fn($label) => encode((string)$label), array_slice(array_keys($labelsShown), 0, \cash\CashSetting::SUMMARY_OPEN_LIMIT));
		$more = count($labelsShown) - count($labels);

		$h = '<div class="util-annotation">';
			$h .= implode(' / ', $labels);
			if($more > 0) {
				$h .= ' '.p("et un autre libellé", "et {value} autres libellés", $more, ['value' => \util\TextUi::number($more)]);
			}
		$h .= '</div>';

		return $h;

	}

	protected function getThirdPartyGroupLabel(array $group): string {

		if($group['supplier'] > 0 and $group['customer'] > 0) {
			$side = s("fournisseur et client");
		} else if($group['supplier'] > 0) {
			$side = s("fournisseur");
		} else {
			$side = s("client");
		}

		$h = encode($group['name']).'<br />';
		$h .= '<span class="util-annotation">';
			$h .= p("{value} libellé", "{value} libellés", count($group['labels'])).', ';
			$h .= p("{value} ligne", "{value} lignes", $group['lines'], ['value' => \util\TextUi::number($group['lines'])]).', ';
			$h .= $side;
		$h .= '</span>';

		return $h;

	}

	/**
	 * Ce que l'import demande ou montre exercice par exercice : la TVA, les champs du GAEC, l'état de
	 * l'exercice après l'import, les à-nouveaux, puis les écarts de reprise d'amortissement.
	 */
	protected function getStepExercises(\util\FormUi $form, array $steps, array $lot, string $errors): string {

		$cImport = $lot['cImport'];
		$cImportQuestion = $cImport->find(fn($eImport) => $eImport['hasStatusQuestion']);

		$years = [];

		foreach($cImportQuestion as $eImport) {
			$years[$eImport['eFinancialYearTarget']['startDate']] = $eImport['eFinancialYearTarget']->getLabel();
		}

		$yearsAsked = $years;

		foreach($lot['hasVat'] + $lot['gaec'] as $startDate => $eFinancialYear) {
			$yearsAsked[$startDate] = $eFinancialYear->getLabel();
		}

		ksort($yearsAsked);

		$cImportOpening = $cImport->find(fn($eImport) => $eImport['hasOpeningQuestion']);

		$openings = [];

		foreach($cImportOpening as $eImport) {
			$openings[$eImport['eFinancialYearTarget']['startDate']] = $eImport['eFinancialYearTarget']->getLabel();
		}

		$cImportResume = $cImport->find(fn($eImport) => $eImport['resumeDiscrepancies'] !== []);

		$h = '<section class="onboarding-step" data-step="'.$steps['exercises'].'">';

			if($lot['isLaunchable']) {

				if($lot['hasVat'] !== [] or $lot['gaec'] !== []) {
					$h .= '<h2>'.((count($yearsAsked) === 1) ?
						s("Comment traiter l'exercice {value} ?", first($yearsAsked)) :
						s("Comment traiter les exercices {list} et {last} ?", ['list' => implode(', ', array_slice($yearsAsked, 0, -1)), 'last' => last($yearsAsked)])
					).'</h2>';
				} else if(count($years) === 1) {
					$h .= '<h2>'.s("Que faire de l'exercice {value} après l'import ?", first($years)).'</h2>';
				} else if(count($years) > 1) {
					$h .= '<h2>'.s("Que faire des exercices après l'import ?").'</h2>';
				} else if($openings !== []) {
					$h .= '<h2>'.p("Que faire des à-nouveaux du fichier ?", "Que faire des à-nouveaux des fichiers ?", $lot['openingFiles']).'</h2>';
				} else {
					$h .= '<h2>'.p("Écart d'amortissements", "Écarts d'amortissements", $cImportResume->count()).'</h2>';
				}

			}

			$h .= $errors;

			if($lot['isLaunchable'] === FALSE) {
				$h .= '<div class="util-block-info">';
					$h .= '<p>'.s("Chaque écriture du fichier reçoit sa règle de TVA selon la redevabilité de la structure.").'</p>';
					$h .= '<p>'.s("Vous n'avez pas les droits pour compléter ces informations, demandez à une personne qui gère la structure de le faire.").'</p>';
				$h .= '</div>';
			} else if($cImportQuestion->notEmpty() or $openings !== [] or $lot['gaec'] !== [] or $lot['hasVat'] !== []) {

				$h .= '<div>';

					if(($lot['hasVat'] !== [] or $lot['gaec'] !== []) and count($yearsAsked) > 1) {

						foreach($yearsAsked as $startDate => $year) {

							$content = $this->getHasVatGroup($form, $lot, $startDate);
							$content .= $this->getGaecGroup($form, $lot, $startDate);

							if(array_key_exists($startDate, $years)) {
								$content .= $this->getStatusGroup($form, $lot, $cImportQuestion, $startDate, s("Après l'import"));
							}

							$h .= $form->rubricFieldset(s("Exercice {value}", $year), $content);

						}

					} else {

						foreach($lot['hasVat'] as $startDate => $eFinancialYear) {
							$h .= $this->getHasVatGroup($form, $lot, $startDate);
						}

						foreach($lot['gaec'] as $startDate => $eFinancialYear) {
							$h .= $this->getGaecGroup($form, $lot, $startDate);
						}

						foreach($years as $startDate => $year) {
							$h .= $this->getStatusGroup($form, $lot, $cImportQuestion, $startDate, (count($years) === 1) ? s("Après l'import") : s("Exercice {value}", $year));
						}

					}

					foreach($openings as $startDate => $year) {
						$h .= $this->getOpeningGroup($form, $lot, $startDate, $year, (count($openings) === 1) ? s("Lignes d'à-nouveaux") : s("À-nouveaux de l'exercice {value}", $year));
					}

				$h .= '</div>';

			}

			if($lot['isLaunchable']) {

				foreach($cImportResume as $eImport) {

					$h .= '<h4>'.(($cImportResume->count() === 1) ?
						s("Écart d'amortissements") :
						s("Écart d'amortissements du fichier {value}", encode($eImport['filename']))
					).'</h4>';

					$h .= $this->getResumeDiscrepancies($eImport['resumeDiscrepancies']);

				}

			}

			$h .= $lot['isLaunchable'] ? $this->getTunnelNext('exercises') : $this->getTunnelFooter('');

		$h .= '</section>';

		return $h;

	}

	/**
	 * La dernière étape ne porte plus que le lancement : ses questions sont à l'étape Exercices.
	 */
	protected function getStepImport(\structure\Structure $eStructure, \util\FormUi $form, array $steps, array $lot, string $errors): string {

		$cImport = $lot['cImport'];

		$h = '<section class="onboarding-step" data-step="'.$steps['import'].'">';

			if($lot['isLaunchable'] and $lot['hasHole'] === FALSE) {
				$h .= '<h2>'.(($cImport->count() === 1) ?
					s("Le FEC {value} est prêt à être importé", $cImport->first()['eFinancialYearTarget']->getLabel()) :
					s("Les {value} FEC sont prêts à être importés", $cImport->count())
				).'</h2>';
			}

			$h .= $errors;

			$h .= $this->getTunnelFooter($lot['isLaunchable'] ? $form->submit(self::getWeighTitle($cImport), [
				'class' => 'btn btn-primary',
				'data-fec-import-action' => \structure\StructureUi::urlConnected('/financialYear/fec:doImport', $eStructure),
				'data-waiter' => s("Import en cours, merci de patienter..."),
			]) : '');

		$h .= '</section>';

		return $h;

	}

	protected function getHasVatGroup(\util\FormUi $form, array $lot, string $startDate): string {

		if(
			$lot['isHasVatWritable'] === FALSE or
			array_key_exists($startDate, $lot['hasVat']) === FALSE
		) {
			return '';
		}

		$wrapper = 'hasVat['.$startDate.']';

		return $form->group(
			s("La structure était-elle redevable de la TVA au {value} ?", \util\DateUi::numeric($startDate, \util\DateUi::DATE)),
			$form->yesNo($wrapper, $lot['answers']['hasVat'][$startDate]),
			['data-wrapper' => $wrapper]
		);

	}

	protected function getGaecGroup(\util\FormUi $form, array $lot, string $startDate): string {

		if(array_key_exists($startDate, $lot['gaec']) === FALSE) {
			return '';
		}

		$eFinancialYear = $lot['gaec'][$startDate];

		$h = '';

		foreach($eFinancialYear['missing'] as $property) {
			$h .= $form->dynamicGroup($eFinancialYear, $property.'['.$startDate.']');
		}

		return $h;

	}

	protected function getStatusGroup(\util\FormUi $form, array $lot, \Collection $cImportQuestion, string $startDate, string $label): string {

		$cImportYear = $cImportQuestion->find(fn($eImport) => $eImport['eFinancialYearTarget']['startDate'] === $startDate);
		$year = $cImportYear->first()['eFinancialYearTarget']->getLabel();

		if($cImportYear->first()['isFinancialYearShared']) {
			foreach($cImportYear as $eImport) {
				$label .= '<br /><span class="color-muted">'.encode($eImport['filename']).'</span>';
			}
		}

		return $form->group($label, $form->select('financialYearStatus['.$startDate.']', [
			Import::OPEN => s("Ouvrir l'exercice {value}", $year),
			Import::CLOSED => s("Clôturer l'exercice {value}", $year),
		], $lot['answers']['financialYearStatus'][$startDate], [
			'placeholder' => s("Ne rien faire de spécial"),
		]));

	}

	protected function getOpeningGroup(\util\FormUi $form, array $lot, string $startDate, string $year, string $label): string {

		return $form->group($label, $form->select('openingAction['.$startDate.']', [
			Import::REPLACE => s("Remplacer ceux de l'exercice {value}", $year),
			Import::SKIP => s("Ne pas les importer"),
		], $lot['answers']['openingAction'][$startDate], [
			'required' => TRUE,
		]));

	}

	protected function getResumeDiscrepancies(array $discrepancies): string {

		$h = '<table class="tr-even tr-hover">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Compte").'</th>';
					$h .= '<th class="text-end">'.s("Fiches").'</th>';
					$h .= '<th class="text-end">'.s("FEC").'</th>';
					$h .= '<th class="text-end">'.s("Écart").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';
				foreach($discrepancies as $class => $discrepancy) {
					$h .= '<tr>';
						$h .= '<td>'.encode($class).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($discrepancy['register']).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($discrepancy['fec']).'</td>';
						$h .= '<td class="text-end color-danger">'.\util\TextUi::money($discrepancy['gap']).'</td>';
					$h .= '</tr>';
				}
			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	protected static function getWeighTitle(\Collection $cImport): string {

		if($cImport->count() === 1) {
			return s("Importer le FEC {value}", $cImport->first()['eFinancialYearTarget']->getLabel());
		}

		return s("Importer les {value} FEC", $cImport->count());

	}

	/**
	 * La page « Finir la reprise » d'un exercice importé : un deck par chose à regarder ou à faire, son état à
	 * droite (une pastille par état), ses gestes dans le pli. Quand tout est fait, la carte de fin.
	 */
	public function getFinish(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $finish): string {

		$year = $eFinancialYear->getLabel();

		$decks = [
			$this->getFinishChecks($eStructure, $eFinancialYear, $finish['sections'], ($finish['withdrawal'] !== [] and $finish['withdrawal']['refusals'] === [])),
			$this->getFinishBank($eStructure, $eFinancialYear, $finish['eImport'], $finish['bank']),
		];

		if($eFinancialYear->isClosed()) {

			$deckNext = $this->getFinishNext($eStructure, $eFinancialYear, $finish['eFinancialYearNext']);

			// Les contrôles d'un exercice clos font reclasser dans l'exercice suivant : tant qu'il reste à créer ou
			// à ouvrir, son bloc passe devant eux.
			if($deckNext['state'] === 'todo') {
				array_unshift($decks, $deckNext);
			} else {
				$decks[] = $deckNext;
			}

		}

		$decks[] = $this->getFinishAssets($eStructure, $finish['assets']);
		$decks[] = $this->getFinishThirdParties($finish['thirdParties']);
		$decks[] = $this->getFinishJournals($finish['journals'], $finish['accounts']);

		$states = array_count_values(array_column($decks, 'state'));

		$h = '<div class="onboarding-bound">';

			if(($states['done'] ?? 0) === count($decks)) {

				$content = '<ul>';
					foreach($decks as $deck) {
						$content .= '<li>'.$deck['summary'].'</li>';
					}
				$content .= '</ul>';
				$content .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/balance" class="btn btn-outline-primary">'.s("Voir la balance de l'exercice {value}", $year).'</a>';

				$h .= \main\DesignUi::getAccentCard('success', NULL, s("La reprise de l'exercice {value} est terminée", $year), $content);

				$h .= $this->getFinishWithdrawRefusals($eFinancialYear, $finish['withdrawal']);
				$h .= $this->getFinishWithdraw($eStructure, $eFinancialYear, $finish['eImport'], $finish['withdrawal']);

				$h .= '</div>';

				return $h;

			}

			$parts = [
				'success' => [$states['done'] ?? 0, fn(int $value) => p("{value} fait", "{value} faits", $value)],
				'danger' => [$states['fix'] ?? 0, fn(int $value) => p("{value} à corriger", "{value} à corriger", $value)],
				'secondary' => [($states['todo'] ?? 0) + ($states['running'] ?? 0), fn(int $value) => p("{value} à faire", "{value} à faire", $value)],
			];

			$h .= '<div class="mb-2">';
				$h .= \main\DesignUi::getProgress(array_map(fn(string $color) => [$parts[$color][0], $color], array_keys($parts)), count($decks));
				$entries = [];
				foreach($parts as $color => [$value, $label]) {
					if($value > 0) {
						$entries[] = \main\DesignUi::getLegendItem($label($value), \main\DesignUi::getLegendMark('bg-'.$color));
					}
				}
				$h .= \main\DesignUi::getLegend($entries, class: 'mt-1');
			$h .= '</div>';

			foreach($decks as $deck) {
				$h .= $this->getFinishDeck($deck);
			}

			$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/balance" class="btn btn-outline-primary mt-1">'.s("Voir la balance de l'exercice {value}", $year).'</a>';

			$h .= $this->getFinishWithdrawRefusals($eFinancialYear, $finish['withdrawal']);
			$h .= $this->getFinishWithdraw($eStructure, $eFinancialYear, $finish['eImport'], $finish['withdrawal']);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un deck de la page : la tête dit l'objet, sa phrase et son état, le pli porte une ligne par point.
	 * Un deck qui reste à faire s'ouvre d'avance, un deck fait reste fermé.
	 */
	private function getFinishDeck(array $deck): string {

		[$tint, $label] = match($deck['state']) {
			'done' => ['success', s("Fait")],
			'fix' => ['danger', s("À corriger")],
			'todo' => ['info', s("À faire")],
			// La barre compte un bloc en cours avec ceux à faire : sa pastille prend la même teinte que son segment.
			'running' => ['info', s("En cours")],
		};

		$aside = '<span class="badge badge-'.$tint.' badge-dot">'.$label.'</span>';

		$hasRows = ($deck['rows'] !== '');
		$isOpen = ($hasRows and $deck['state'] !== 'done');

		$h = '<div class="util-deck util-deck-aside-below-xs-down'.($isOpen ? ' util-deck-open' : '').' mb-1">';

			if($hasRows) {

				$h .= \main\DesignUi::getDeckHeadVisual('', $deck['title'], $deck['summary'], aside: $aside, toggle: \main\DesignUi::getDeckToggle());

				$h .= '<div class="util-deck-fold">'.$deck['rows'].'</div>';

			} else {
				$h .= \main\DesignUi::getDeckHeadVisual('', $deck['title'], $deck['summary'], aside: $aside);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne du pli : le point, sa précision dessous, puis à droite le chevron de l'écran où il se regarde
	 * ou se corrige, ou le bouton du geste. Les montants et les comptes restent dans le texte, pour que la
	 * droite de la ligne ne porte jamais qu'une destination ou un geste.
	 *
	 * Une ligne d'un bloc à faire ou à corriger se détache par son fond, comme le rang à traiter d'un relevé
	 * bancaire (`bank\ImportUi::getTableRow()`) : seul le rapprochement bancaire garde des lignes dans un bloc
	 * fait, celles des opérations sans écriture, qui se regardent sans attendre de geste.
	 */
	private function getFinishRow(string $name, string $annotation = '', ?string $url = NULL, string $gesture = '', bool $isTodo = TRUE): string {

		$class = 'util-deck-row'.($isTodo ? ' util-deck-row-state util-deck-accent-todo' : '');

		$content = '<div class="util-deck-row-name">';
			$content .= $name;
			if($annotation !== '') {
				$content .= '<div class="util-annotation">'.$annotation.'</div>';
			}
		$content .= '</div>';

		if($url !== NULL) {
			return '<a href="'.$url.'" class="'.$class.'">'.$content.'<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span></a>';
		}

		if($gesture !== '') {
			$content .= '<div class="util-deck-gestures">'.$gesture.'</div>';
		}

		return '<div class="'.$class.'">'.$content.'</div>';

	}

	/**
	 * @param bool $isWithdrawable la page offre le retrait de l'import (getFinishWithdraw())
	 */
	private function getFinishChecks(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $sections, bool $isWithdrawable): array {

		$urlJournal = \structure\StructureUi::urlJournal($eStructure, $eFinancialYear);
		$urlBalance = $urlJournal.'/balance';
		// Le plan comptable ne s'ouvre qu'à qui gère la comptabilité : les autres lisent les comptes sans y aller
		$urlAccounts = $eStructure->canManageAccounting() ? \structure\StructureUi::urlConnected('/account/', $eStructure).'&financialYear='.$eFinancialYear['id'] : NULL;

		$total = 0;
		$rows = '';
		$failed = 0;

		foreach($sections as $section) {

			foreach($section['checks'] as $check) {

				$total++;

				if($check['ok']) {
					continue;
				}

				$failed++;
				$values = $check['values'];

				$rows .= match($check['code']) {
					'balance' => $this->getFinishRow(s("Les débits et les crédits de l'exercice ne sont pas égaux"), $this->getFinishDebitCredit($values), $urlBalance),
					'entries' => $this->getFinishRow(p("{value} écriture déséquilibrée", "{value} écritures déséquilibrées", $values['entries']), url: $urlJournal.'/livre-journal?unbalanced=1'),
					'fidelityBalances' => $this->getFinishRow(p("{value} compte n'a pas le même solde que dans le fichier", "{value} comptes n'ont pas le même solde que dans le fichier", count($values['gaps'])), url: $urlBalance),
					'fidelityLines' => $this->getFinishRow(s("Le fichier compte {file} lignes et l'exercice {base}", ['file' => \util\TextUi::number($values['file']), 'base' => \util\TextUi::number($values['base'])]), url: $urlJournal.'/livre-journal'),
					'openingNone' => $this->getFinishRow(s("L'exercice est marqué avec ses à-nouveaux, mais n'en a aucun"), $this->getFinishOpeningMark($values['eFinancialYear'], $isWithdrawable)),
					'openingBalanced' => $this->getFinishRow(s("Les à-nouveaux de l'exercice ne sont pas équilibrés"), $this->getFinishDebitCredit($values), $urlBalance),
					'openingFlag' => $this->getFinishRow(s("L'exercice a des à-nouveaux sans être marqué avec eux"), $this->getFinishOpeningMark($values['eFinancialYear'], $isWithdrawable)),
					'continuity' => $this->getFinishRow(p("{value} compte de bilan de l'exercice {previous} est absent de l'ouverture de l'exercice {next}", "{value} comptes de bilan de l'exercice {previous} sont absents de l'ouverture de l'exercice {next}", count($values['gaps']), ['previous' => $values['eFinancialYearPrevious']->getLabel(), 'next' => $values['eFinancialYear']->getLabel()]), url: \structure\StructureUi::urlJournal($eStructure, $values['eFinancialYear']).'/balance'),
					'planAccounts' => $this->getFinishRow(p("{value} compte des écritures est absent de votre plan comptable", "{value} comptes des écritures sont absents de votre plan comptable", count($values['accounts'])), encode(implode(', ', array_slice($values['accounts'], 0, 5))), $urlAccounts),
					'planConsistent' => $this->getFinishRow(p("{value} compte est rattaché hors de sa branche du plan comptable", "{value} comptes sont rattachés hors de leur branche du plan comptable", count($values['accounts'])), encode(implode(', ', array_slice($values['accounts'], 0, 3))), $urlAccounts),
					'journalOrphan' => $this->getFinishRow(p("{value} écriture n'a pas de journal", "{value} écritures n'ont pas de journal", $values['lines']), url: $urlJournal.'/livre-journal'),
					'assetCumul' => $this->getFinishRow(p("Le cumul d'amortissement du registre diffère des à-nouveaux sur {value} compte", "Le cumul d'amortissement du registre diffère des à-nouveaux sur {value} comptes", count($values['gaps'])), url: \structure\StructureUi::urlAssets($eStructure)),
					'assetBrut' => $this->getFinishRow(p("Les valeurs brutes du registre diffèrent du bilan sur {value} compte", "Les valeurs brutes du registre diffèrent du bilan sur {value} comptes", count($values['gaps'])), url: \structure\StructureUi::urlAssets($eStructure)),
					'vatRule' => implode('', array_map(
						fn(string $accountLabel, int $lines) => $this->getFinishRow(
							p("{value} ligne du compte {account} a un taux de TVA", "{value} lignes du compte {account} ont un taux de TVA", $lines, ['account' => '<b>'.encode($accountLabel).'</b>']),
							p("La règle de TVA de la ligne n'en applique pas.", "La règle de TVA de ces lignes n'en applique pas.", $lines),
							$urlJournal.'/livre-journal?accountLabel='.urlencode($accountLabel)
						),
						array_map(strval(...), array_keys($values['accounts'])),
						$values['accounts']
					)),
					'waitingAccount' => implode('', array_map(
						fn(string $accountLabel, float $balance) => $this->getFinishRow(
							($balance < 0) ?
								s("Le compte {account} garde un solde débiteur de {amount} au {date}", ['account' => encode($accountLabel), 'amount' => '<b class="util-unit">'.\util\TextUi::money(abs($balance)).'</b>', 'date' => \util\DateUi::numeric($eFinancialYear['endDate'])]) :
								s("Le compte {account} garde un solde créditeur de {amount} au {date}", ['account' => encode($accountLabel), 'amount' => '<b class="util-unit">'.\util\TextUi::money(abs($balance)).'</b>', 'date' => \util\DateUi::numeric($eFinancialYear['endDate'])]),
							s("Reclassez-le dans l'exercice suivant."),
							$urlJournal.'/grand-livre?accountLabel='.urlencode($accountLabel)
						),
						array_map(strval(...), array_keys($values['accounts'])),
						$values['accounts']
					)),
				};

			}

		}

		return [
			'title' => s("Contrôles du fichier"),
			'summary' => ($failed === 0) ?
				p("{value} contrôle, aucun point relevé", "{value} contrôles, aucun point relevé", $total) :
				p("{value} point relevé sur {total} contrôles", "{value} points relevés sur {total} contrôles", $failed, ['total' => $total]),
			'state' => ($failed === 0) ? 'done' : 'fix',
			'rows' => $rows,
		];

	}

	private function getFinishDebitCredit(array $values): string {

		return s("{debit} au débit, {credit} au crédit", [
			'debit' => '<span class="util-unit">'.\util\TextUi::money($values['debit']).'</span>',
			'credit' => '<span class="util-unit">'.\util\TextUi::money($values['credit']).'</span>',
		]);

	}

	/**
	 * La marque des à-nouveaux n'a aucun écran : elle suit les écritures d'à-nouveaux de l'exercice
	 * (`FinancialYearLib::recalculateHasOpeningBalance()`), qu'un exercice clôturé ne reçoit plus
	 * (`FinancialYear::acceptAccountingWrite()`). La phrase ne renvoie qu'à un geste que la page offre
	 * (décidé le 2026-11-30) : le retrait de l'import, quand elle le propose.
	 */
	private function getFinishOpeningMark(FinancialYear $eFinancialYear, bool $isWithdrawable): string {

		if($eFinancialYear->isClosed()) {
			return s("Vous ne pouvez pas changer cette marque sur un exercice clôturé.");
		}

		return $isWithdrawable ?
			s("Vous ne pouvez pas changer cette marque. Retirez l'import, puis refaites-le.") :
			s("Vous ne pouvez pas changer cette marque.");

	}

	/**
	 * Le bouton qui retire l'import, sous les blocs : rien quand ImportLib::getWithdrawal() ne le propose pas (exercice
	 * clôturé, import sans ligne à son id, utilisateur qui ne gère pas la comptabilité), ni quand une raison le ferme
	 * (getFinishWithdrawRefusals()). La confirmation dit ce qui part et ce qui reste (décision du 29/11).
	 */
	private function getFinishWithdraw(\structure\Structure $eStructure, FinancialYear $eFinancialYear, Import $eImport, array $withdrawal): string {

		if($withdrawal === [] or $withdrawal['refusals'] !== []) {
			return '';
		}

		$confirm = [
			p("L'écriture de l'import du fichier {file} sera supprimée de l'exercice {year}, qui restera ouvert.", "Les {value} écritures de l'import du fichier {file} seront supprimées de l'exercice {year}, qui restera ouvert.", $withdrawal['operations'], ['file' => $eImport['filename'], 'year' => $eFinancialYear->getLabel()]),
		];

		if($withdrawal['importsOther'] > 0) {
			$confirm[] = p("L'autre import terminé de l'exercice restera en place.", "Les {value} autres imports terminés de l'exercice resteront en place.", $withdrawal['importsOther']);
		}

		if($withdrawal['cashflows'] > 0) {
			$confirm[] = p("{value} opération bancaire rapprochée de ces écritures sera de nouveau à rapprocher.", "{value} opérations bancaires rapprochées de ces écritures seront de nouveau à rapprocher.", $withdrawal['cashflows']);
		}

		$confirm[] = s("Le fichier restera dans la liste de vos imports. Retirer cet import ?");

		return '<div class="mt-2">'.
			'<a '.attrs([
				'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/fec:doWithdraw', $eStructure),
				'post-id' => $eImport['id'],
				'data-confirm' => implode(' ', $confirm),
				'class' => 'btn btn-outline-primary',
			]).'>'.\Asset::icon('trash').' '.s("Retirer cet import").'</a>'.
			// Seul le dernier import se retire : parmi plusieurs, le bouton dit lequel
			($withdrawal['importsOther'] > 0 ? '<div class="util-annotation mt-1">'.s("Import du fichier {value}", encode($eImport['filename'])).'</div>' : '').
		'</div>';

	}

	/**
	 * Ce qui ferme le retrait, au corps et à l'encre du texte : la raison dit quoi défaire pour retrouver le bouton,
	 * c'est elle qu'on vient lire. Une seule raison suit la phrase, plusieurs font une liste. Le bloc prend la place du
	 * bouton de getFinishWithdraw(), dont il exclut l'affichage : hors de la carte de fin, dont l'accent de succès
	 * teinterait les puces d'un refus.
	 */
	private function getFinishWithdrawRefusals(FinancialYear $eFinancialYear, array $withdrawal): string {

		if($withdrawal === [] or $withdrawal['refusals'] === []) {
			return '';
		}

		$refusals = [];

		foreach($withdrawal['refusals'] as $code => $value) {
			$refusals[] = $this->getWithdrawRefusal($code, $value, $eFinancialYear);
		}

		$h = '<div class="util-block-info mt-2">';

			if(count($refusals) === 1) {
				$h .= '<p>'.s("Cet import ne peut plus être retiré.").' '.$refusals[0].'</p>';
			} else {
				$h .= '<p>'.s("Cet import ne peut plus être retiré.").'</p>';
				$h .= '<ul>';
					foreach($refusals as $refusal) {
						$h .= '<li>'.$refusal.'</li>';
					}
				$h .= '</ul>';
			}

		$h .= '</div>';

		return $h;

	}

	private function getWithdrawRefusal(string $code, int $value, FinancialYear $eFinancialYear): string {

		return match($code) {
			'nextOpening' => s("L'exercice qui suit a ses à-nouveaux, qui partent du bilan de l'exercice {value}.", $eFinancialYear->getLabel()),
			'openingReplaced' => s("L'import a remplacé les à-nouveaux que l'exercice portait, et son retrait ne les rendrait pas."),
			'numberedAfter' => p("{value} écriture validée hors de l'import est numérotée après la première écriture de l'import, et le retrait romprait la suite des numéros de l'exercice.", "{value} écritures validées hors de l'import sont numérotées après la première écriture de l'import, et le retrait romprait la suite des numéros de l'exercice.", $value),
			'numberedSince' => p("{value} écriture de l'import a été validée après sa reprise, et le retrait supprimerait une écriture validée.", "{value} écritures de l'import ont été validées après leur reprise, et le retrait supprimerait des écritures validées.", $value),
			'asset' => p("{value} écriture de l'import est rattachée à une immobilisation.", "{value} écritures de l'import sont rattachées à une immobilisation.", $value),
			'deferral' => p("{value} écriture de l'import est rattachée à une charge ou un produit constaté d'avance.", "{value} écritures de l'import sont rattachées à une charge ou un produit constaté d'avance.", $value),
			'groupShared' => p("{value} pièce de l'import a reçu une écriture saisie depuis.", "{value} pièces de l'import ont reçu une écriture saisie depuis.", $value),
			'cashflowShared' => p("{value} opération bancaire est rapprochée d'une écriture de l'import et d'une autre écriture.", "{value} opérations bancaires sont rapprochées d'une écriture de l'import et d'une autre écriture.", $value),
			'lettering' => p("{value} lettrage relie une écriture de l'import à une autre écriture.", "{value} lettrages relient une écriture de l'import à une autre écriture.", $value),
			'linked' => p("{value} écriture saisie hors de l'import est liée à une écriture de l'import.", "{value} écritures saisies hors de l'import sont liées à une écriture de l'import.", $value),
			'vatDeclaration' => p("{value} écriture de l'import est prise par une déclaration de TVA déposée ou envoyée.", "{value} écritures de l'import sont prises par une déclaration de TVA déposée ou envoyée.", $value),
			'taxReturn' => s("La liasse fiscale de l'exercice est déposée."),
			'fecExported' => s("Le fichier FEC de l'exercice {value} a été exporté depuis Ouvretaferme.", $eFinancialYear->getLabel()),
			'archived' => p("{value} archive des données de comptabilité de l'exercice {year} a été créée.", "{value} archives des données de comptabilité de l'exercice {year} ont été créées.", $value, ['year' => $eFinancialYear->getLabel()]),
			'proof' => p("{value} pièce de l'import a un justificatif rattaché.", "{value} pièces de l'import ont un justificatif rattaché.", $value),
			'accounted' => p("{value} vente, facture ou règlement renvoie à une écriture de l'import.", "{value} ventes, factures ou règlements renvoient à une écriture de l'import.", $value),
		};

	}

	private function getFinishBank(\structure\Structure $eStructure, FinancialYear $eFinancialYear, Import $eImport, array $bank): array {

		$year = $eFinancialYear->getLabel();
		$rows = '';

		if($bank['running']) {
			$state = 'running';
			$summary = s("Le rapprochement des opérations bancaires de l'exercice {value} est en cours.", $year);
		} else {

			if($bank['matched'] > 0) {

				$name = p("{value} opération bancaire de l'exercice {year} a son écriture dans le fichier", "{value} opérations bancaires de l'exercice {year} ont leur écriture dans le fichier", $bank['matched'], ['year' => $year]);

				$rows .= $eStructure->canManageAccounting() ?
					$this->getFinishRow($name, gesture: '<a '.attrs([
						'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/fec:doAttach', $eStructure),
						'post-id' => $eImport['id'],
						'class' => 'btn btn-outline-primary btn-sm',
					]).'>'.s("Rapprocher").'</a>') :
					$this->getFinishRow($name, p("Seul un utilisateur qui gère la comptabilité peut la rapprocher.", "Seul un utilisateur qui gère la comptabilité peut les rapprocher.", $bank['matched']));

			}

			if($bank['ties'] !== []) {
				$rows .= $this->getFinishRow(
					p("{value} opération bancaire a plusieurs écritures possibles dans le fichier", "{value} opérations bancaires ont plusieurs écritures possibles dans le fichier", count($bank['ties'])),
					url: \structure\StructureUi::urlConnected('/financialYear/fec:ties', $eStructure).'&id='.$eFinancialYear['id']
				);
			}

			$state = ($rows === '') ? 'done' : 'todo';

			// Ce qui reste à rapprocher ou à trancher se compte dans les lignes du pli, ouvert : la tête ne le redit pas.
			if($state === 'todo') {
				$summary = '';
			} else if($bank['attached'] > 0) {
				$summary = p("{value} opération bancaire rapprochée de son écriture.", "{value} opérations bancaires rapprochées de leur écriture.", $bank['attached']);
			} else {
				// La phrase ne parle que des opérations bancaires qu'une écriture du fichier rapprocherait : une
				// opération sans écriture dans le fichier n'en est pas, et reste à rapprocher hors de l'import.
				$summary = s("Aucune opération bancaire à rapprocher d'une écriture du fichier.");
			}

		}

		if($bank['unmatched'] > 0) {
			$rows .= $this->getFinishRow(p("{value} opération bancaire de la période n'a pas d'écriture dans le fichier", "{value} opérations bancaires de la période n'ont pas d'écriture dans le fichier", $bank['unmatched']), url: \structure\StructureUi::urlBankOperations($eStructure), isTodo: ($state === 'todo'));
		}

		return [
			'title' => s("Rapprochement bancaire"),
			'summary' => $summary,
			'state' => $state,
			'rows' => $rows,
		];

	}

	/**
	 * Le panneau des opérations bancaires à plusieurs écritures possibles : une opération par bloc, ses écritures
	 * en boutons radio, aucune choisie d'avance (décidé le 2026-11-29), et un geste par opération. Une écriture se
	 * distingue d'une autre de même montant par sa date, sa pièce, son libellé et les comptes de sa contrepartie.
	 */
	public function getTies(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $ties): \Panel {

		$canAttach = ($eStructure->canManageAccounting() and $ties['running'] === FALSE);

		$h = '';

		if($ties['running']) {
			$h .= '<div class="util-block-info mb-2">'.s("Le rapprochement des opérations bancaires de l'exercice {value} est en cours.", $eFinancialYear->getLabel()).'</div>';
		} else if($eStructure->canManageAccounting() === FALSE) {
			$h .= '<div class="util-block-info mb-2">'.s("Seul un utilisateur qui gère la comptabilité peut rapprocher ces opérations.").'</div>';
		}

		if($ties['ties'] === []) {

			$h .= '<div class="util-empty">'.s("Aucune opération bancaire n'a plusieurs écritures possibles.").'</div>';

		} else {

			$h .= '<div class="util-board">';
				$h .= '<div class="util-board-columns util-board-columns-1">';

					foreach($ties['ties'] as $tie) {
						$h .= $this->getTie($eStructure, $ties['eImport'], $tie['eCashflow'], $tie['choices'], $canAttach);
					}

				$h .= '</div>';
			$h .= '</div>';

			$ids = array_map(fn(array $tie) => $tie['eCashflow']['id'], $ties['ties']);

			$h .= '<div class="util-mores mt-2">';
				$h .= '<a href="'.new \bank\CashflowOmniboxUi()->getUrl($eStructure, ['idsReason' => \bank\CashflowOmniboxUi::IDS_TIES], ['status' => \bank\Cashflow::WAITING, 'ids' => implode(',', $ids)], []).'" class="util-more">'.s("Voir dans les opérations bancaires").'</a>';
			$h .= '</div>';

		}

		return new \Panel(
			id: 'panel-financial-year-import-ties',
			title: s("Opérations à plusieurs écritures possibles"),
			body: $h,
		);

	}

	/**
	 * Une opération à égalité et ses écritures possibles. « Rapprocher » reste grisé tant qu'aucune n'est cochée.
	 *
	 * @param list<\journal\Operation> $choices
	 */
	private function getTie(\structure\Structure $eStructure, Import $eImport, \bank\Cashflow $eCashflow, array $choices, bool $canAttach): string {

		$h = '<div class="util-board-column">';

			$h .= '<h4 class="util-board-column-title">';
				$h .= \util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE).' · ';
				$h .= match($eCashflow['type']) {
					\bank\Cashflow::DEBIT => '<span class="color-danger">'.\util\TextUi::money($eCashflow['amount']).'</span>',
					\bank\Cashflow::OTHER => \util\TextUi::money($eCashflow['amount']),
					\bank\Cashflow::CREDIT => '<span class="color-success">'.\util\TextUi::money($eCashflow['amount']).'</span>',
				};
			$h .= '</h4>';

			$h .= '<div class="util-board-column-body">';

				$h .= '<div class="mb-1">'.\bank\CashflowUi::getMemo($eCashflow).'</div>';

				$values = [];

				foreach($choices as $eOperation) {
					$values[$eOperation['id']] = $this->getTieChoice($eOperation);
				}

				if($canAttach) {

					$form = new \util\FormUi();

					$h .= $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/fec:doAttachTie', $eStructure));

						$h .= $form->hidden('id', $eImport);
						$h .= $form->hidden('cashflow', $eCashflow);

						$h .= $form->radios('operation', $values, NULL, [
							'required' => TRUE,
							'callbackRadioAttributes' => fn() => ['oninput' => 'FinancialYearImport.chooseTie(this)'],
						]);

						$h .= '<div class="mt-1">'.$form->submit(s("Rapprocher"), ['disabled' => 'disabled']).'</div>';

					$h .= $form->close();

				} else {

					$rows = '';
					foreach($values as $value) {
						$rows .= \main\DesignUi::getRow('div', '<div>'.$value.'</div>');
					}
					$h .= \main\DesignUi::getRows($rows);

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une écriture possible : son libellé, qui la distingue le plus souvent d'une autre de même montant, puis en
	 * contexte sa date, sa pièce et les comptes de sa contrepartie, les deux premiers seulement au-delà de deux
	 * (décidé le 2026-11-30).
	 */
	private function getTieChoice(\journal\Operation $eOperation): string {

		$context = [\util\DateUi::numeric($eOperation['date'], \util\DateUi::DATE)];

		if($eOperation['document'] !== NULL) {
			$context[] = s("Pièce {value}", encode($eOperation['document']));
		}

		$accounts = array_map(
			fn(array $counterpart) => encode($counterpart['account']).($counterpart['label'] !== NULL ? ' '.encode($counterpart['label']) : ''),
			array_slice($eOperation['counterparts'], 0, 2)
		);

		$others = count($eOperation['counterparts']) - count($accounts);

		if($accounts !== []) {
			$context[] = ($others > 0) ?
				p("{accounts} et {value} autre", "{accounts} et {value} autres", $others, ['accounts' => implode(', ', $accounts)]) :
				implode(', ', $accounts);
		}

		$h = '<div>'.encode($eOperation['description']).'</div>';
		$h .= '<div class="util-annotation">'.implode(' · ', $context).'</div>';

		return $h;

	}

	private function getFinishNext(\structure\Structure $eStructure, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearNext): array {

		$year = $eFinancialYear->getLabel();

		if($eFinancialYearNext->empty()) {

			return [
				'title' => s("Exercice suivant"),
				'summary' => s("L'exercice qui suit l'exercice {value} n'est pas créé.", $year),
				'state' => 'todo',
				'rows' => $eStructure->canManageAccounting() ?
					$this->getFinishRow(s("Créer l'exercice suivant"), url: \structure\StructureUi::urlConnected('/financialYear/:create', $eStructure)) :
					'',
			];

		}

		$yearNext = $eFinancialYearNext->getLabel();

		if($eFinancialYearNext->hasOpeningBalance()) {

			return [
				'title' => s("Exercice {value}", $yearNext),
				'summary' => s("L'exercice {next} est ouvert avec les à-nouveaux de l'exercice {value}.", ['next' => $yearNext, 'value' => $year]),
				'state' => 'done',
				'rows' => '',
			];

		}

		return [
			'title' => s("Exercice {value}", $yearNext),
			'summary' => s("L'exercice {next} n'a pas les à-nouveaux de l'exercice {value}.", ['next' => $yearNext, 'value' => $year]),
			'state' => 'todo',
			'rows' => $eStructure->canManageAccounting() ?
				$this->getFinishRow(s("Réaliser le bilan d'ouverture"), url: \structure\StructureUi::urlConnected('/financialYear/:open', $eStructure).'&id='.$eFinancialYearNext['id']) :
				'',
		];

	}

	private function getFinishAssets(\structure\Structure $eStructure, array $assets): array {

		if($assets['accounts'] === 0) {
			$summary = s("Aucun compte d'immobilisation dans les écritures.");
			$state = 'done';
		} else if($assets['assets'] > 0) {
			$summary = p("{value} fiche au registre des immobilisations.", "{value} fiches au registre des immobilisations.", $assets['assets']);
			$state = 'done';
		} else {
			$summary = p("{value} compte d'immobilisation dans les écritures, aucune fiche au registre.", "{value} comptes d'immobilisations dans les écritures, aucune fiche au registre.", $assets['accounts']);
			$state = 'todo';
		}

		return [
			'title' => s("Immobilisations"),
			'summary' => $summary,
			'state' => $state,
			'rows' => ($state === 'todo') ? $this->getFinishRow(s("Voir le registre des immobilisations"), url: \structure\StructureUi::urlAssets($eStructure)) : '',
		];

	}

	private function getFinishThirdParties(array $thirdParties): array {

		return [
			'title' => s("Tiers"),
			'summary' => ($thirdParties['lines'] === 0) ?
				s("Aucune ligne de l'exercice n'est rattachée à un tiers.") :
				p("{value} ligne de l'exercice est rattachée à un tiers.", "{value} lignes de l'exercice sont rattachées à {thirdParties} tiers.", $thirdParties['lines'], ['value' => \util\TextUi::number($thirdParties['lines']), 'thirdParties' => \util\TextUi::number($thirdParties['thirdParties'])]),
			'state' => 'done',
			'rows' => '',
		];

	}

	private function getFinishJournals(int $journals, int $accounts): array {

		return [
			'title' => s("Journaux et comptes"),
			'summary' => p("{value} journal repris", "{value} journaux repris", $journals).', '.p("{value} compte rattaché à votre plan.", "{value} comptes rattachés à votre plan.", $accounts),
			'state' => 'done',
			'rows' => '',
		];

	}

	public function getDone(\structure\Structure $eStructure, \Collection $cFinancialYearDone): string {

		if($cFinancialYearDone->empty()) {
			return '';
		}

		$h = '<div class="onboarding-bound">';
			$h .= '<div class="util-cards mb-2">';

				foreach($cFinancialYearDone as $eFinancialYear) {

					$year = $eFinancialYear->getLabel();
					$date = \util\DateUi::numeric($eFinancialYear['doneAt'], \util\DateUi::DATE);
					$time = \util\DateUi::numeric($eFinancialYear['doneAt'], \util\DateUi::TIME_HOUR_MINUTE);

					$title = match($eFinancialYear['status']) {
						FinancialYear::OPEN => $eFinancialYear->hasOpeningBalance() ?
							s("Exercice {value} importé, ouvert avec ses à-nouveaux", $year) :
							s("Exercice {value} importé et ouvert", $year),
						FinancialYear::CLOSE => s("Exercice {value} importé et clôturé", $year),
					};

					$content = '<ul>';

						$content .= '<li>'.(($eFinancialYear['files'] === 1) ?
							p("La ligne d'écriture du fichier a été ajoutée le {date} à {time}.", "Les {value} lignes d'écriture du fichier ont été ajoutées le {date} à {time}.", $eFinancialYear['linesWritten'], ['value' => \util\TextUi::number($eFinancialYear['linesWritten']), 'date' => $date, 'time' => $time]) :
							p("La ligne d'écriture des fichiers a été ajoutée le {date} à {time}.", "Les {value} lignes d'écriture des fichiers ont été ajoutées le {date} à {time}.", $eFinancialYear['linesWritten'], ['value' => \util\TextUi::number($eFinancialYear['linesWritten']), 'date' => $date, 'time' => $time])
						).'</li>';

						if($eFinancialYear['journals'] > 0) {
							$content .= '<li>'.(($eFinancialYear['files'] === 1) ?
								p("Le journal du fichier a été importé dans le journal qui lui correspond.", "Les {value} journaux du fichier ont été importés dans les journaux qui leur correspondent.", $eFinancialYear['journals'], ['value' => \util\TextUi::number($eFinancialYear['journals'])]) :
								p("Le journal des fichiers a été importé dans le journal qui lui correspond.", "Les {value} journaux des fichiers ont été importés dans les journaux qui leur correspondent.", $eFinancialYear['journals'], ['value' => \util\TextUi::number($eFinancialYear['journals'])])
							).'</li>';
						}

						if($eFinancialYear['attached'] !== NULL) {
							$content .= '<li>'.p("{value} opération bancaire a été rapprochée de son écriture.", "{value} opérations bancaires ont été rapprochées de leur écriture.", $eFinancialYear['attached'], ['value' => \util\TextUi::number($eFinancialYear['attached'])]).'</li>';
						}

						foreach($eFinancialYear['numbers'] as $number) {

							$values = ['bankAccount' => encode($number['eBankAccount']['description']), 'before' => encode($number['before']), 'after' => '<b>'.encode($number['after']).'</b>', 'value' => \util\TextUi::number($number['moved'])];

							$content .= '<li>'.(($number['moved'] === 0) ?
								s("Le compte bancaire {bankAccount} est passé du compte {before} au compte {after}.", $values) :
								p("Le compte bancaire {bankAccount} est passé du compte {before} au compte {after}, avec son écriture.", "Le compte bancaire {bankAccount} est passé du compte {before} au compte {after}, avec ses {value} écritures.", $number['moved'], $values)
							).'</li>';

						}

						$content .= $this->getDoneLeftOut($eFinancialYear['leftOut']);

					$content .= '</ul>';

					$content .= '<div class="util-card-buttons">';
						$content .= '<a href="'.\structure\StructureUi::urlConnected('/financialYear/fec:finish', $eStructure).'&id='.$eFinancialYear['id'].'" class="btn btn-primary">'.s("Finir la reprise").'</a>';
						$content .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/balance" class="btn btn-outline-primary">'.s("Voir la balance de l'exercice {value}", $year).'</a>';
					$content .= '</div>';

					$h .= \main\DesignUi::getAccentCard('success', NULL, $title, $content, grid: FALSE);

				}

			$h .= '</div>';

			$h .= '<h3>'.s("Nouvel import").'</h3>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que les fichiers portent et que les écritures n'ont pas gardé (ImportLib::LEFT_OUT), une phrase par
	 * colonne, et rien pour une colonne que toutes les lignes ont gardée.
	 */
	private function getDoneLeftOut(array $leftOut): string {

		$sentences = [
			'lettres' => fn(int $value) => p("{value} ligne lettrée du fichier a été importée sans sa lettre.", "{value} lignes lettrées du fichier ont été importées sans leur lettre.", $value, ['value' => \util\TextUi::number($value)]),
			'auxiliaires' => fn(int $value) => p("{value} ligne du fichier a été importée sans son compte auxiliaire.", "{value} lignes du fichier ont été importées sans leur compte auxiliaire.", $value, ['value' => \util\TextUi::number($value)]),
			'devises' => fn(int $value) => p("{value} ligne du fichier a été importée sans son montant en devise, seul le montant en euros est gardé.", "{value} lignes du fichier ont été importées sans leur montant en devise, seul le montant en euros est gardé.", $value, ['value' => \util\TextUi::number($value)]),
			'reglements' => fn(int $value) => p("{value} ligne du fichier a été importée sans son mode de règlement.", "{value} lignes du fichier ont été importées sans leur mode de règlement.", $value, ['value' => \util\TextUi::number($value)]),
		];

		$h = '';

		foreach($sentences as $key => $sentence) {

			if($leftOut[$key] > 0) {
				$h .= '<li>'.$sentence($leftOut[$key]).'</li>';
			}

		}

		return $h;

	}

	public function getWeigh(array $lot): string {

		$cImport = $lot['cImport'];
		$answers = $lot['answers'];

		$consequences = [];

		$created = array_values(array_map(fn(FinancialYear $eFinancialYear) => $eFinancialYear->getLabel(), $lot['created']));

		if($created !== []) {
			$consequences[] = [
				'icon' => 'calendar-plus',
				'text' => (count($created) === 1) ?
					s("L'exercice {value} sera <b>créé</b>.", $created[0]) :
					s("Les exercices {list} et {last} seront <b>créés</b>.", ['list' => implode(', ', array_slice($created, 0, -1)), 'last' => last($created)]),
			];
		}

		foreach($cImport as $eImport) {

			$year = $eImport['eFinancialYearTarget']->getLabel();

			// Un fichier qui ne porte que des à-nouveaux n'écrit rien quand la structure garde ceux de l'exercice,
			// et sa période tient en un jour (ImportLib::extractPeriod())
			if($eImport['linesWritten'] === 0) {

				$text = s("L'import n'ajoutera aucune ligne d'écriture du fichier à l'exercice {value}.", $year);

			} else if($eImport['startDate'] === $eImport['endDate']) {

				$text = p(
					"L'import ajoutera la <b>{value} ligne d'écriture</b> du {date} à l'exercice {year}.",
					"L'import ajoutera les <b>{value} lignes d'écriture</b> du {date} à l'exercice {year}.",
					$eImport['linesWritten'],
					['value' => \util\TextUi::number($eImport['linesWritten']), 'date' => \util\DateUi::numeric($eImport['startDate']), 'year' => $year]
				);

			} else {

				$start = (substr($eImport['startDate'], 0, 4) === substr($eImport['endDate'], 0, 4)) ?
					\util\DateUi::numeric($eImport['startDate'], \util\DateUi::DAY_MONTH) :
					\util\DateUi::numeric($eImport['startDate']);

				$text = p(
					"La <b>{value} ligne d'écriture</b> du {start} au {end} sera ajoutée à l'exercice {year}.",
					"Les <b>{value} lignes d'écriture</b> du {start} au {end} seront ajoutées à l'exercice {year}.",
					$eImport['linesWritten'],
					['value' => \util\TextUi::number($eImport['linesWritten']), 'start' => $start, 'end' => \util\DateUi::numeric($eImport['endDate']), 'year' => $year]
				);

			}

			$consequences[] = [
				'icon' => 'calendar3',
				'text' => $text,
			];

		}

		foreach($cImport as $eImport) {

			if($eImport['warningOpening'] === FALSE) {
				continue;
			}

			$year = $eImport['eFinancialYearTarget']->getLabel();
			$file = ($cImport->count() === 1) ? s("du fichier") : s("du fichier {value}", encode($eImport['filename']));

			$consequences[] = [
				'icon' => 'exclamation-triangle',
				'text' => match($eImport['openingAction']) {
					Import::REPLACE => p(
						"Les <b>à-nouveaux calculés par {siteName}</b> à l'ouverture de l'exercice {year} seront remplacés par la {value} ligne d'à-nouveaux {file}.",
						"Les <b>à-nouveaux calculés par {siteName}</b> à l'ouverture de l'exercice {year} seront remplacés par les {value} lignes d'à-nouveaux {file}.",
						$eImport['opening'],
						['value' => \util\TextUi::number($eImport['opening']), 'year' => $year, 'file' => $file]
					),
					Import::SKIP => p(
						"La <b>{value} ligne d'à-nouveaux</b> {file} ne sera pas importée.",
						"Les <b>{value} lignes d'à-nouveaux</b> {file} ne seront pas importées.",
						$eImport['opening'],
						['value' => \util\TextUi::number($eImport['opening']), 'file' => $file]
					),
				},
			];

		}

		foreach($cImport as $eImport) {

			if($eImport['resumeDiscrepancies'] !== []) {
				$consequences[] = [
					'icon' => 'exclamation-triangle',
					'text' => p(
						"Les amortissements repris {file} diffèrent de vos fiches d'immobilisations sur <b>{value} compte</b>.",
						"Les amortissements repris {file} diffèrent de vos fiches d'immobilisations sur <b>{value} comptes</b>.",
						count($eImport['resumeDiscrepancies']),
						['file' => ($cImport->count() === 1) ? s("par le fichier") : s("par le fichier {value}", encode($eImport['filename']))]
					),
				];
			}

			if($eImport['siren'] !== NULL) {
				$consequences[] = [
					'icon' => 'building',
					'text' => s("{file} porte le SIREN <b>{value}</b>, qui n'est pas celui de votre structure.", [
						'file' => ($cImport->count() === 1) ? s("Le fichier") : s("Le fichier {value}", encode($eImport['filename'])),
						'value' => \taxReturn\SubsidiaryUi::getSiren($eImport['siren']),
					]),
				];
			}

		}

		if($answers['journalsCreated'] !== []) {

			$names = array_map(fn($key) => '<b>'.encode($lot['journals'][$key]['codeCreated'].' · '.$lot['journals'][$key]['label']).'</b>', $answers['journalsCreated']);

			$consequences[] = [
				'icon' => 'journal-text',
				'text' => (count($names) === 1) ?
					s("Le journal {value} sera créé.", $names[0]) :
					s("Les journaux {list} et {last} seront créés.", ['list' => implode(', ', array_slice($names, 0, -1)), 'last' => last($names)]),
			];

		}

		if($lot['accounts'] !== [] and $answers['accountsChosen']) {
			$consequences[] = [
				'icon' => '123',
				'text' => p("Les lignes du <b>{value} compte</b> absent de votre plan seront passées sur le compte choisi.", "Les lignes des <b>{value} comptes</b> absents de votre plan seront passées sur les comptes choisis.", count($lot['accounts'])),
			];
		}

		$thirdParties = array_count_values($answers['thirdParties']);

		if(($thirdParties['create'] ?? 0) > 0) {
			$consequences[] = [
				'icon' => 'people',
				'text' => p("Le <b>{value} tiers</b> choisi sera créé et rattaché à ses lignes 401 et 411.", "Les <b>{value} tiers</b> choisis seront créés et rattachés à leurs lignes 401 et 411.", $thirdParties['create']),
			];
		}

		if(($thirdParties['attach'] ?? 0) > 0) {
			$consequences[] = [
				'icon' => 'people',
				'text' => p("Les lignes 401 et 411 d'<b>un tiers</b> du fichier seront rattachées à un de vos tiers.", "Les lignes 401 et 411 de <b>{value} tiers</b> du fichier seront rattachées à vos tiers.", $thirdParties['attach']),
			];
		}

		if($lot['journals'] === [] and $lot['accounts'] === []) {
			$consequences[] = [
				'icon' => 'journal-text',
				'text' => s("{journals} et {accounts} {files} sont déjà rattachés aux vôtres par un import précédent.", [
					'journals' => p("Le <b>{value} journal</b>", "Les <b>{value} journaux</b>", $lot['rules']['journals']),
					'accounts' => p("le <b>{value} compte</b>", "les <b>{value} comptes</b>", $lot['rules']['accounts']),
					'files' => ($cImport->count() === 1) ? s("du fichier") : s("des fichiers"),
				]),
			];
		}

		foreach($answers['hasVat'] as $startDate => $hasVat) {

			if($hasVat === NULL) {
				continue;
			}

			$year = $lot['hasVat'][$startDate]->getLabel();

			$consequences[] = [
				'icon' => 'percent',
				'text' => $hasVat ?
					s("La structure sera <b>redevable de la TVA</b> sur l'exercice {value}.", $year) :
					s("La structure ne sera <b>pas redevable de la TVA</b> sur l'exercice {value}.", $year),
			];

		}

		foreach($lot['bankAccountsChanged'] as $changed) {

			$eBankAccount = $changed['eBankAccount'];

			$consequences[] = [
				'icon' => 'bank',
				'text' => ($changed['moved'] === 0) ?
					s("Le compte bancaire {bankAccount} passera du compte {account} au compte <b>{new}</b>.", ['bankAccount' => encode($eBankAccount['description']), 'account' => encode($eBankAccount['accountNumber']), 'new' => encode($changed['class'])]) :
					p(
						"Le compte bancaire {bankAccount} passera du compte {account} au compte <b>{new}</b>, avec son écriture.",
						"Le compte bancaire {bankAccount} passera du compte {account} au compte <b>{new}</b>, avec ses {value} écritures.",
						$changed['moved'],
						['bankAccount' => encode($eBankAccount['description']), 'account' => encode($eBankAccount['accountNumber']), 'new' => encode($changed['class'])]
					),
			];

		}

		if($lot['bank'] !== [] and $answers['bankReached'] and $answers['bank']) {

			$years = array_values(array_map(fn(array $financialYear) => $financialYear['eFinancialYear']->getLabel(), $lot['bank']));
			$classes = implode(', ', $lot['bankClasses'] ?: [\account\AccountSetting::BANK_ACCOUNT_CLASS]);

			$consequences[] = [
				'icon' => 'bank',
				'text' => (count($years) === 1) ?
					s("Les opérations bancaires en attente sur l'exercice {value} qui ont une ligne {accounts} du même montant, à {days} jours près, seront <b>rapprochées</b>.", ['value' => $years[0], 'accounts' => $classes, 'days' => \bank\FecAttachLib::DAYS]) :
					s("Les opérations bancaires en attente sur les exercices {list} et {last} qui ont une ligne {accounts} du même montant, à {days} jours près, seront <b>rapprochées</b>.", ['list' => implode(', ', array_slice($years, 0, -1)), 'last' => last($years), 'accounts' => $classes, 'days' => \bank\FecAttachLib::DAYS]),
			];

		}

		$closed = $answers['cImportClosed']->makeArray(fn($eImport) => $eImport['eFinancialYearTarget']->getLabel());

		if($closed !== []) {
			$consequences[] = [
				'icon' => 'lock',
				'text' => (count($closed) === 1) ?
					s("L'exercice {value} sera <b>clôturé</b>.", $closed[0]) :
					s("Les exercices {list} et {last} seront <b>clôturés</b>.", ['list' => implode(', ', array_slice($closed, 0, -1)), 'last' => last($closed)]),
			];
		}

		foreach($answers['cImportOpened'] as $eImport) {
			$consequences[] = [
				'icon' => 'unlock',
				'text' => ($eImport['opening'] > 0) ?
					s("L'exercice {value} sera <b>ouvert</b> avec les à-nouveaux du fichier.", $eImport['eFinancialYearTarget']->getLabel()) :
					s("L'exercice {value} sera <b>ouvert</b>.", $eImport['eFinancialYearTarget']->getLabel()),
			];
		}

		// Le compte qu'une banque prend entre au plan s'il n'y est pas
		$rest = ($answers['journalsCreated'] === [] and $answers['journalsChosen'] and $lot['bankAccountsChanged'] === []) ? [s("Vos journaux et votre plan comptable ne changent pas.")] : [];

		$h = '<div id="fec-import-weigh" class="onboarding-bound">';
			$h .= \main\DesignUi::getWeigh('info', $cImport->count() === 1 ? 'upload' : 'files', self::getWeighTitle($cImport), NULL, $consequences, $rest, FALSE);
		$h .= '</div>';

		return $h;

	}

	public function getProblems(string $filename, array $problems): string {

		$count = array_sum(array_column($problems, 'count'));

		$h = '<ul>';

			foreach($problems as $code => $problem) {

				foreach($problem['items'] as $arguments) {
					$h .= '<li>'.self::getProblem($code, $arguments).'</li>';
				}

				if($problem['count'] > count($problem['items'])) {
					$h .= '<li>'.p("Et {value} autre problème du même type.", "Et {value} autres problèmes du même type.", $problem['count'] - count($problem['items'])).'</li>';
				}

			}

		$h .= '</ul>';

		if(array_intersect(array_keys($problems), ['header.incorrect', 'header.column', 'header.count', 'content.delimiter', 'content.date', 'content.dateEmpty', 'content.amount', 'content.sens']) !== []) {
			$h .= '<p>'.s("Demandez à votre cabinet un nouvel export au format FEC.").'</p>';
		}

		if(array_intersect(array_keys($problems), ['content.unbalanced', 'content.unbalancedOpening']) !== []) {
			$h .= '<p>'.self::getUnbalancedProcedure($problems).'</p>';
		}

		return \main\DesignUi::getAccentCard('danger', NULL, p("{value} problème empêche l'import du fichier {filename}", "{value} problèmes empêchent l'import du fichier {filename}", $count, ['filename' => encode($filename)]), $h, margin: 'mb-1');

	}

	/**
	 * Ce qu'il y a à corriger dans le logiciel qui a produit le fichier, d'après la cause du refus : un
	 * export incomplet ou des écritures fausses pour le total, les écritures d'à-nouveau pour les
	 * à-nouveaux, des montants à plus de deux décimales quand l'arrondi fait ou change l'écart.
	 */
	protected static function getUnbalancedProcedure(array $problems): string {

		$sentences = [];

		if(isset($problems['content.unbalanced'])) {

			[, $entries, , $rounding] = $problems['content.unbalanced']['items'][0];

			if($rounding === 'all') {
				$sentences[] = s("Pour corriger ce fichier, ouvrez la comptabilité dans le logiciel qui l'a produit et corrigez les montants écrits avec plus de deux décimales, pour que chaque écriture soit équilibrée au centime.");
			} else {
				$sentences[] = s("Pour corriger ce fichier, ouvrez la comptabilité dans le logiciel qui l'a produit et vérifiez que l'export contient l'exercice entier et tous ses journaux.");
			}

			if($entries !== []) {
				$sentences[] = s("Corrigez les écritures signalées.");
			}

			if($rounding === 'some') {
				$sentences[] = s("Corrigez aussi les montants écrits avec plus de deux décimales, pour que chaque écriture soit équilibrée au centime.");
			}

		}

		if(isset($problems['content.unbalancedOpening'])) {

			$date = \util\DateUi::numeric($problems['content.unbalancedOpening']['items'][0][1]);

			$sentences[] = ($sentences === []) ?
				s("Pour corriger ce fichier, ouvrez la comptabilité dans le logiciel qui l'a produit et vérifiez les écritures d'à-nouveau du {value}.", $date) :
				s("Vérifiez aussi les écritures d'à-nouveau du {value}.", $date);

		}

		$sentences[] = s("Exportez ensuite un nouveau FEC et déposez-le ici. Si le fichier vient de votre cabinet, demandez-lui cet export corrigé.");

		return implode(' ', $sentences);

	}

	protected static function getProblem(string $code, array $arguments): string {

		$sales = ['icon' => \Asset::icon('magic'), 'link' => '<a href="'.\structure\StructureUi::urlBase(\structure\Structure::getConnected()).'/import/ventes:synthese">'];

		return match($code) {
			'content.export' => s("Ce fichier est un export de {siteName}, il ne s'importe pas comme un FEC. Pour passer en comptabilité vos ventes réalisées sur {siteName}, rendez-vous sur la page <link>{icon} Import automatique</link>.", $sales),
			'content.internal' => s("Des écritures de ce fichier correspondent à des ventes réalisées sur {siteName}, il ne s'importe pas comme un FEC. Pour passer en comptabilité vos ventes réalisées sur {siteName}, rendez-vous sur la page <link>{icon} Import automatique</link>.", $sales),
			'header.incorrect' => s("Les en-têtes de colonnes du fichier n'ont pas été reconnus."),
			'content.delimiter' => s("Les colonnes de votre fichier FEC doivent être séparées par une tabulation ou par le caractère |."),
			'header.column' => s("La colonne {position} de l'en-tête s'appelle « {found} » alors que la norme attend « {expected} ».", ['position' => $arguments[0], 'found' => encode($arguments[1]), 'expected' => $arguments[2]]),
			'header.count' => s("L'en-tête de votre fichier compte {value} colonnes, la norme en impose au moins {minimum}.", ['value' => $arguments[0], 'minimum' => $arguments[1]]),
			'content.date' => s("Ligne {line}, la date « {value} » de la colonne {column} n'est pas une date au format AAAAMMJJ.", ['line' => $arguments[0], 'column' => $arguments[1], 'value' => encode($arguments[2])]),
			'content.dateEmpty' => s("Ligne {line}, la colonne EcritureDate est vide. Chaque ligne d'un FEC a sa date d'écriture au format AAAAMMJJ.", ['line' => $arguments[0]]),
			'content.amount' => s("Ligne {line}, le montant « {value} » de la colonne {column} doit s'écrire avec une virgule décimale et sans séparateur de milliers, par exemple 1234,56.", ['line' => $arguments[0], 'column' => $arguments[1], 'value' => encode($arguments[2])]),
			'content.sens' => s("Ligne {line}, le sens « {value} » n'est pas autorisé. La colonne Sens vaut D ou +1 pour un débit, C ou -1 pour un crédit.", ['line' => $arguments[0], 'value' => encode($arguments[1])]),
			'content.empty' => s("Le fichier ne porte aucune écriture datée."),
			'content.hole' => s("Le fichier commence le {value}, une date qui tombe entre deux de vos exercices et pour laquelle aucun exercice ne peut être créé.", \util\DateUi::numeric($arguments[0])),
			'content.closed' => s("Le fichier commence dans l'exercice {value}, qui est clôturé.", $arguments[0]->getLabel()),
			'content.duplicate' => s("Ce fichier a déjà été déposé sur cet exercice comptable, ses écritures y sont ou vont y être écrites. Pour importer une autre période, choisissez le fichier qui la couvre."),
			'content.openingOnly' => s("Ce fichier ne contient que des à-nouveaux, et l'exercice {value} a déjà les siens, si bien que l'import n'ajouterait aucune écriture. Pour reprendre les écritures de l'exercice, déposez le FEC exporté après leur saisie.", $arguments[0]->getLabel()),
			'content.unbalanced' => self::getProblemUnbalanced($arguments[0], $arguments[1], $arguments[2], $arguments[3]),
			'content.unbalancedOpening' => s("Les à-nouveaux du {date} totalisent {debit} au débit et {credit} au crédit, soit {gap} d'écart. {siteName} importe des à-nouveaux seulement quand leurs débits et leurs crédits sont égaux.", self::getProblemTotal($arguments[0]) + ['date' => \util\DateUi::numeric($arguments[1])]),
			'content.outside' => p(
				"{value} ligne de ce fichier est datée du {first}, après la fin de l'exercice {financialYear}, qui commence avec sa première écriture. Un fichier FEC ne porte qu'un exercice.",
				"{value} lignes de ce fichier sont datées du {first} au {last}, après la fin de l'exercice {financialYear}, qui commence avec sa première écriture. Un fichier FEC ne porte qu'un exercice.",
				$arguments[0],
				['first' => \util\DateUi::numeric($arguments[1]), 'last' => \util\DateUi::numeric($arguments[2]), 'financialYear' => $arguments[3]->getLabel()]
			),
		};

	}

	/**
	 * Le refus d'un fichier dont les débits et les crédits diffèrent, et les écritures qui font l'écart,
	 * pour que la structure les retrouve dans le logiciel qui a produit le fichier. Quand l'écart ne vaut
	 * pas la différence des deux totaux ($rounding), l'arrondi des montants à plus de deux décimales en est
	 * la seule cause ('all') ou l'a changé, en plus ou en moins ('some') (ImportLib::extractBalance()), et
	 * la phrase le dit.
	 */
	protected static function getProblemUnbalanced(array $total, array $entries, int $count, ?string $rounding): string {

		$values = self::getProblemTotal($total);

		$h = s("Les débits de ce fichier totalisent {debit} et ses crédits {credit}, soit {gap} d'écart. {siteName} importe un fichier seulement quand ses débits et ses crédits sont égaux.", $values);

		if($rounding !== NULL) {
			$h .= ' '.match($rounding) {
				'all' => s("L'écart vient des montants écrits avec plus de deux décimales, que {siteName} arrondit au centime ligne par ligne."),
				'some' => s("{siteName} arrondit au centime, ligne par ligne, les montants écrits avec plus de deux décimales, et l'écart est calculé sur ces montants arrondis."),
			};
		}

		if($entries !== []) {

			$h .= '<br />'.p("Cette écriture a un débit et un crédit différents :", "Ces écritures ont un débit et un crédit différents :", $count);

			$h .= '<ul>';

				foreach($entries as $entry) {
					$h .= '<li>'.self::getEntry($entry).'</li>';
				}

				if($count > count($entries)) {
					$h .= '<li>'.p("Et {value} autre écriture.", "Et {value} autres écritures.", $count - count($entries)).'</li>';
				}

			$h .= '</ul>';

		}

		return $h;

	}

	protected static function getProblemTotal(array $total): array {

		return [
			'debit' => '<span class="util-unit">'.\util\TextUi::money($total['debit']).'</span>',
			'credit' => '<span class="util-unit">'.\util\TextUi::money($total['credit']).'</span>',
			'gap' => '<span class="util-unit">'.\util\TextUi::money(abs($total['net'])).'</span>',
		];

	}

	/**
	 * Une écriture déséquilibrée, à la question du dépôt comme au refus d'un fichier.
	 */
	protected static function getEntry(array $entry): string {

		$values = [
			'debit' => '<span class="util-unit">'.\util\TextUi::money($entry['debit']).'</span>',
			'credit' => '<span class="util-unit">'.\util\TextUi::money($entry['credit']).'</span>',
			'date' => \util\DateUi::numeric($entry['date']),
			'journal' => encode($entry['journal']),
			'number' => encode($entry['number']),
		];

		return ($entry['number'] === '') ?
			s("{journal} du {date} · débit {debit}, crédit {credit}", $values) :
			s("{journal} {number} du {date} · débit {debit}, crédit {credit}", $values);

	}

	/**
	 * L'étape Importer d'un lot lancé : la barre, figée, puis l'avancement de chaque import dans une seule
	 * zone, que fec:check remplace (`#fec-import-progress`). La sonde (`#load-fec-check`) est hors de cette
	 * zone, que chaque réponse réécrit : elle ne se relance donc pas, et quand plus aucun import n'avance,
	 * la réponse recharge la page, qui ne la pose plus.
	 */
	public function getProgress(\structure\Structure $eStructure, \Collection $cImport): string {

		$h = '<div class="onboarding">';

			$h .= '<div class="util-card onboarding-panel onboarding-panel-progress-top onboarding-panel-plain">';

				$h .= $this->getProgressBar($cImport);

				$h .= '<div class="onboarding-steps">';
					$h .= '<section id="fec-import-progress" class="onboarding-step is-current">'.$this->getProgressContent($eStructure, $cImport).'</section>';
				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		if(self::isProgressing($cImport) and OTF_DEMO === FALSE) {
			$h .= '<div id="load-fec-check" onrender="FinancialYearImport.check(\''.\structure\StructureUi::urlConnected('/financialYear/fec:check', $eStructure).'\')"></div>';
		}

		return $h;

	}

	/**
	 * La même règle que ImportLib::isProgressing(), que la page lit pour arrêter la sonde : une UI
	 * n'appelle pas de Lib (LayerSentinel). Les deux lisent ImportLib::PHASES_PROGRESSING.
	 */
	protected static function isProgressing(\Collection $cImport): bool {

		return $cImport->find(fn($eImport) => in_array($eImport['phase'], ImportLib::PHASES_PROGRESSING))->notEmpty();

	}

	/**
	 * Les réponses sont parties avec le lancement : les étapes passées ne se rouvrent pas. La barre ne
	 * porte ni `data-step` ni `data-onboarding-name`, que le parcours rendrait cliquables, et
	 * `onboarding-progress-frozen` ôte aux noms des étapes faites le curseur et le survol d'un lien.
	 *
	 * Seules les étapes que le lot a eues sont faites, lues dans ce que le lancement a posé
	 * (ImportLib::importLot()). Un import lancé hors du parcours n'en porte aucune : seul Déposer l'est.
	 */
	protected function getProgressBar(\Collection $cImport): string {

		$names = self::getTunnelNames();

		$done = ['files'];

		foreach($cImport as $eImport) {

			$lancement = $eImport['rules']['lancement'] ?? NULL;

			if($lancement !== NULL) {
				$done = array_merge($done, $lancement['etapes']);
			}

		}

		$states = [];

		foreach(array_keys($names) as $name) {

			if($name === 'import') {
				$states[$name] = 'is-current';
			} else {
				$states[$name] = in_array($name, $done) ? 'is-done' : '';
			}

		}

		$h = '<div class="onboarding-progress onboarding-progress-frozen">';

			$h .= '<div class="onboarding-stepper">';
				foreach($names as $name => $label) {
					$h .= '<span class="'.$states[$name].'"></span>';
				}
			$h .= '</div>';

			$h .= '<div class="onboarding-progress-label onboarding-progress-names">';
				foreach($names as $name => $label) {
					$h .= '<span class="'.$states[$name].'">'.$label.'</span>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getProgressContent(\structure\Structure $eStructure, \Collection $cImport): string {

		$h = '';

		$isLot = ($cImport->count() > 1);

		if($isLot) {
			$h .= '<h2>'.s("Import de {value} FEC", $cImport->count()).'</h2>';
		} else {
			$h .= '<h2>'.$this->getProgressTitle($cImport->first()).'</h2>';
		}

		if(self::isProgressing($cImport)) {
			// Dans un lot, la marge détache l'information du titre du premier fichier qui la suit.
			$h .= \main\DesignUi::getCallout('info', s("Vous pouvez quitter cette page. L'import continue, et vous retrouverez ici son résultat."), $isLot ? '' : 'mb-0');
		}

		foreach($cImport as $eImport) {

			if($isLot) {
				$h .= '<h3>'.$this->getProgressTitle($eImport).'</h3>';
			}

			$h .= $this->getProgressImport($eStructure, $eImport, $isLot);

		}

		return $h;

	}

	protected function getProgressTitle(Import $eImport): string {

		$year = $eImport['financialYear']->empty() ? self::getYears($eImport) : $eImport['financialYear']->getLabel();

		return p("Import du FEC {year}, {value} ligne d'écriture", "Import du FEC {year}, {value} lignes d'écriture", $eImport['lines'], ['year' => $year, 'value' => \util\TextUi::number($eImport['lines'])]);

	}

	/**
	 * Le bouton d'annulation suit ce qui l'appelle, l'alerte d'un import arrêté ou les phases d'un import
	 * en attente, dans le même `div` : l'étape, en flex colonne, met son écart entre ce groupe et la
	 * présentation, et non entre le bouton et ce qu'il annule. Le bouton a son propre `div`, sans quoi il
	 * prendrait toute la largeur.
	 */
	protected function getProgressImport(\structure\Structure $eStructure, Import $eImport, bool $isLot): string {

		$isCancellable = ($eImport->canWrite() and $eImport['cancellable']);

		$h = '<div>';

		$h .= match($eImport['phase']) {
			ImportLib::PHASE_WAITING, ImportLib::PHASE_READING, ImportLib::PHASE_WRITING, ImportLib::PHASE_DONE => $this->getPhases($eImport['phase']),
			ImportLib::PHASE_STOPPED => \main\DesignUi::getCallout('warning', s("Le traitement de cet import a été interrompu avant l'écriture de ses lignes.").($isCancellable ? ' '.s("Annulez-le, puis déposez à nouveau le fichier.") : '')),
			ImportLib::PHASE_CONFIRMATION => $this->getConfirmation($eImport, $isLot),
		};

		if($isCancellable) {
			$h .= '<div>';
				$h .= '<a class="btn btn-outline-primary" data-ajax="'.\structure\StructureUi::urlConnected('/financialYear/fec:doCancel', $eStructure).'" post-status="'.Import::CANCELLED.'" post-id="'.$eImport['id'].'" data-confirm="'.s("Confirmez-vous annuler cet import ?").'">'.\Asset::icon('trash').' '.s("Annuler cet import").'</a>';
			$h .= '</div>';
		}

		$h .= '</div>';

		$h .= $this->getPresentation($eImport);

		return $h;

	}

	/**
	 * Le balisage de `util-steps` écrit ici plutôt que par `StepsUi::display()`, qui écrit une date sous
	 * le nom et laisse vide la pastille d'une phase à venir : celle-ci porte le rang de la phase, comme le
	 * tunnel du relevé de prix.
	 */
	protected function getPhases(string $phase): string {

		\Asset::css('util', 'steps.css');

		$phases = [
			ImportLib::PHASE_WAITING => s("En attente"),
			ImportLib::PHASE_READING => s("Lecture du fichier"),
			ImportLib::PHASE_WRITING => s("Écriture des lignes"),
			ImportLib::PHASE_DONE => s("Terminé"),
		];

		$position = array_search($phase, array_keys($phases), TRUE);

		$h = '<div class="util-steps">';

			foreach(array_keys($phases) as $index => $key) {

				// La dernière phase est la fin du cycle, non une étape en cours : rien n'y reste actif.
				if($index < $position or $phase === ImportLib::PHASE_DONE) {
					$state = 'done';
				} else if($index === $position) {
					$state = 'active';
				} else {
					$state = '';
				}

				$h .= '<div class="util-steps-step '.$state.'">';
					$h .= '<div class="util-steps-label">'.$phases[$key].'</div>';
					$h .= '<div class="util-steps-who"></div>';
					$h .= '<div class="util-steps-circle">'.($state === 'done' ? \Asset::icon('check-lg') : $index + 1).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getPresentation(Import $eImport): string {

		$h = '<div class="util-block">';
			$h .= '<dl class="util-presentation util-presentation-2">';

				$h .= '<dt>'.s("Date d'import").'</dt>';
				$h .= '<dd>'.\util\DateUi::numeric($eImport['createdAt']).'</dd>';

				$h .= '<dt>'.s("Fichier").'</dt>';
				$h .= '<dd>'.encode($eImport['filename']).'</dd>';

				$h .= '<dt>'.self::p('delimiter')->label.'</dt>';
				$h .= '<dd>'.encode($eImport['delimiter']).'</dd>';

				$h .= '<dt>'.s("Dernière mise à jour").'</dt>';
				$h .= '<dd>'.\util\DateUi::numeric($eImport['updatedAt']).'</dd>';

				$h .= '<dt>'.s("Nombre de lignes d'écritures").'</dt>';
				$h .= '<dd>'.\util\TextUi::number($eImport['lines']).'</dd>';

				if($eImport['startDate'] !== NULL) {
					$h .= '<dt>'.s("Écritures").'</dt>';
					$h .= '<dd>'.s("du {startDate} au {endDate}", ['startDate' => \util\DateUi::numeric($eImport['startDate']), 'endDate' => \util\DateUi::numeric($eImport['endDate'])]).'</dd>';
				}

				if($eImport['financialYearStatus'] !== NULL) {
					$h .= '<dt>'.s("État de l'exercice comptable<br />à la fin de l'import").'</dt>';
					$h .= '<dd>';
						$h .= $eImport['financialYearStatus'] === Import::OPEN ? s("Ouvert") : s("Clôturé");
					$h .= '</dd>';
				}

			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un import lancé avant que ses questions ne se posent dans le parcours (ImportLib::isWaitingConfirmation()).
	 */
	protected function getConfirmation(Import $eImport, bool $isLot): string {

		if($eImport->canWrite() === FALSE) {
			return \main\DesignUi::getCallout('info', s("Cet import attend la confirmation d'une personne qui gère la structure."));
		}

		$h = '';

		if($eImport['warningOpening'] and $eImport['openingAction'] === NULL and $eImport['warningOpeningAction'] === NULL) {

			$h .= $this->getConfirmationTitle($isLot);

			$h .= '<div class="mb-2">';

				$content = s("Des écritures d'à-nouveau ont été trouvées dans le fichier FEC.");
				$content .= '<br />';
				$content .= s("Vous avez déjà réalisé votre bilan d'ouverture site {siteName} et risquez d'avoir des écritures en doublon. Que souhaitez-vous faire ?");

				$h .= \main\DesignUi::getCallout('warning', $content);

				$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/financialYear/fec:doConfirmWarningOpening').'" post-value="1" post-id="'.$eImport['id'].'"  class="btn btn-primary">';
					$h .= s("Confirmer l'import");
				$h .= '</a>';
				$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/financialYear/fec:doConfirmWarningOpening').'" post-value="0" post-id="'.$eImport['id'].'"  class="ml-2 btn btn-outline-primary">';
					$h .= s("Ne pas réaliser l'import");
				$h .= '</a>';

			$h .= '</div>';


		} else if($eImport['warningResume'] and $eImport['warningResumeAction'] === NULL) {

			$discrepancies = $eImport['resumeDiscrepancies'] ?? [];

			$h .= $this->getConfirmationTitle($isLot);

			$h .= '<div class="mb-2">';

				$h .= \main\DesignUi::getCallout('warning', s("Le montant déjà amorti déclaré sur vos fiches d'immobilisations ne correspond pas, compte par compte, avec les amortissements (comptes {value}) repris dans le FEC :", \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS));

				$h .= $this->getResumeDiscrepancies($discrepancies);

				$h .= '<p>'.s("Vérifiez la reprise de vos amortissements : corrigez le montant déjà amorti de vos fiches puis relancez l'import, ou passez outre pour importer malgré l'écart.").'</p>';

				$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/financialYear/fec:doConfirmWarningResume').'" post-value="1" post-id="'.$eImport['id'].'" class="btn btn-primary">';
					$h .= s("Passer outre et importer");
				$h .= '</a>';
				$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/financialYear/fec:doConfirmWarningResume').'" post-value="0" post-id="'.$eImport['id'].'" class="ml-2 btn btn-outline-primary">';
					$h .= s("Ne pas réaliser l'import");
				$h .= '</a>';

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Dans un lot, l'import a déjà son h3 : la confirmation se range dessous.
	 */
	protected function getConfirmationTitle(bool $isLot): string {

		$tag = $isLot ? 'h4' : 'h3';

		return '<'.$tag.'>'.s("Une confirmation est nécessaire").'</'.$tag.'>';

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Import::model()->describer($property, [
			'delimiter' => s("Caractère de délimitation"),
			'status' => s("État"),
			'financialYear' => s("Exercice comptable"),
			'financialYearStatus' => s("Après l'import"),
			'filename' => s("Nom du fichier"),
		]);

		switch($property) {

			case 'status':
				$d->values = [
					Import::DONE => s("Terminé"),
					Import::CANCELLED => s("Annulé"),
					Import::CREATED => s("En attente de traitement"),
					Import::IN_PROGRESS => s("En cours"),
					Import::FEEDBACK_TO_TREAT => s("En attente de retraitement"),
					Import::FEEDBACK_REQUESTED => s("Action à réaliser"),
					Import::WAITING => s("En attente de traitement"),
					Import::REFUSED_INTERNAL => s("Refusé"),
					Import::WITHDRAWN => s("Retiré"),
				];
				break;

		}
		return $d;

	}
}
?>
