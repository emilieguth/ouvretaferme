<?php
namespace bank;

class ImportUi {

	public function __construct() {
	}

	public function getHeader(\structure\Structure $eStructure, BankAccount $eBankAccount, bool $canImport, bool $isStart): string {

		// Sans relevé, la page ouvre sur l'affiche, qui porte le même import : un seul geste par écran.
		if($canImport and $isStart === FALSE) {
			$create = \main\DesignUi::getCreateButton($this->getDepositUrl($eStructure, $eBankAccount, 'imports'), s("Importer un relevé"), 'file-earmark-plus');
		} else {
			$create = '';
		}

		return \main\DesignUi::getPageHeader(
			s("Les imports"),
			context: encode(new BankAccountUi()->getName($eBankAccount)),
			back: \structure\StructureUi::urlBankOperations($eStructure).'?bankAccount='.$eBankAccount['id'],
			create: $create
		);

	}

	/**
	 * L'affiche d'un compte qui n'a encore aucun relevé, la même sur la page des opérations et sur celle
	 * des imports : seule change la page où l'import ramène, d'où `$origin`.
	 */
	public function getStart(\structure\Structure $eStructure, BankAccount $eBankAccount, bool $canImport, string $origin, bool $canConnect = FALSE): string {

		// Un compte relié reçoit ses opérations chaque matin : la connexion passe avant le relevé, qui reste à côté
		if($canConnect) {

			$buttons = '<a href="'.\structure\StructureUi::urlConnected('/bank/account:connect', $eStructure).'&id='.$eBankAccount['id'].'" class="btn btn-primary">'.\Asset::icon('bank').' '.s("Connecter mon compte bancaire").'</a>';

			if($canImport) {
				$buttons .= ' <a href="'.$this->getDepositUrl($eStructure, $eBankAccount, $origin).'" class="btn btn-outline-primary">'.\Asset::icon('file-earmark-plus').' '.s("Importer un relevé bancaire").'</a>';
			}

			return \main\DesignUi::getStartPoster(
				title: s("Connectez votre compte bancaire"),
				word: s("compte bancaire"),
				content: '<p>'.s("Les opérations de votre compte arrivent chaque matin sur {siteName}, sans relevé à importer. Vous voyez qui a payé vos factures, et vous créez vos écritures en un clic.").'</p>',
				buttons: $buttons
			);

		}

		$content = '<p>'.s("Importez un relevé de ce compte pour voir qui a payé vos factures, et créez vos écritures en un clic depuis ses opérations si vous tenez votre livre des recettes ou votre comptabilité sur {siteName}.").'</p>';

		return \main\DesignUi::getStartPoster(
			title: s("Importez votre premier relevé bancaire"),
			word: s("premier relevé bancaire"),
			content: $content,
			buttons: $canImport ? '<a href="'.$this->getDepositUrl($eStructure, $eBankAccount, $origin).'" class="btn btn-primary">'.\Asset::icon('file-earmark-plus').' '.s("Importer un relevé bancaire").'</a>' : ''
		);

	}

	/**
	 * La page d'un compte qui a des imports : en tête ce qui attend un geste, toutes années confondues, ou la
	 * ligne qui dit le compte à jour ; dessous, un onglet par année, sa frise des mois et le tableau du mois.
	 */
	public function getImport(\structure\Structure $eStructure, BankAccount $eBankAccount, array $timeline, ?string $month): string {

		\Asset::css('bank', 'import.css');

		$h = $this->getHead($eStructure, $eBankAccount, $timeline);

		if($timeline['years'] !== []) {
			$h .= $this->getYears($eStructure, $eBankAccount, $timeline, $month);
		}

		return $h;

	}

	public function getHead(\structure\Structure $eStructure, BankAccount $eBankAccount, array $timeline): string {

		$alerts = CashflowUi::getInactive($eStructure, $eBankAccount).CashflowUi::getConnection($eStructure, $eBankAccount);

		$h = '<div id="bank-import-head">';

			$h .= $alerts;

			if($timeline['natures'] !== []) {
				$h .= $this->getNatures($eStructure, $eBankAccount, $timeline);
			} else {

				$cards = '';

				foreach($timeline['todo'] as $period) {
					$cards .= $this->getTodoCard($eStructure, $eBankAccount, $period);
				}

				if($timeline['cImportReading']->notEmpty()) {
					$cards .= $this->getReadingCard($timeline['cImportReading']);
				}

				if($cards !== '') {
					$h .= '<div class="util-cards util-cards-fit mb-2">'.$cards.'</div>';
				} else if($alerts === '') {
					$h .= \main\DesignUi::getCallout('success', $this->getUpToDate($eBankAccount['eImportSync'], $timeline['lastDay']), 'mb-2');
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Au-delà de deux choses à faire, un bloc par nature, fermé, une ligne par chose avec ses gestes (piste N,
	 * décidée le 2026-11-03). Une nature d'une seule chose n'a rien à replier : ses gestes vont dans la tête.
	 */
	protected function getNatures(\structure\Structure $eStructure, BankAccount $eBankAccount, array $timeline): string {

		\Asset::js('bank', 'import.js');

		$h = '<h3 class="mb-1">'.s("À faire").' '.\main\DesignUi::getCounter(count($timeline['todo']), 'solid').'</h3>';

		$h .= '<div class="util-cards util-cards-1 mb-2">';

			foreach($timeline['natures'] as $nature => $natureData) {

				$items = array_map(fn(array $period) => $this->getTodoItem($eStructure, $eBankAccount, $period), $natureData['periods']);

				[$icon, $title, $summary] = match($nature) {
					'gap' => ['calendar-x', p("{value} période sans import", "{value} périodes sans import", count($items)), p("{value} jour en tout", "{value} jours en tout", $natureData['total'])],
					'pending' => ['file-earmark-text', p("{value} relevé à trancher", "{value} relevés à trancher", count($items)), p("{value} mouvement en tout", "{value} mouvements en tout", $natureData['total'])],
					'frontier' => ['intersect', p("{value} relevé à vérifier", "{value} relevés à vérifier", count($items)), p("{value} mouvement en tout", "{value} mouvements en tout", $natureData['total'])],
					'refused' => ['file-earmark-x', p("{value} relevé refusé", "{value} relevés refusés", count($items)), s("Rien n'a été importé.")],
				};

				$visual = '<div class="util-icon util-icon-round util-icon-accounting">'.\Asset::icon($icon).'</div>';

				if(count($items) === 1) {

					$item = $items[0];

					$h .= '<div class="util-deck util-deck-accent-todo">';
						$h .= \main\DesignUi::getDeckHeadVisual($visual, $item['title'], $item['text'], aside: $item['gestures'] ?: NULL);
					$h .= '</div>';

					continue;

				}

				// Chaque geste d'une ligne remplace la tête entière, et le pli d'où il part doit rester ouvert
				$h .= '<div class="util-deck util-deck-accent-todo" data-fold="'.$eBankAccount['id'].'-'.$nature.'" onrender="BankImport.restoreFold(this)">';

					$h .= \main\DesignUi::getDeckHeadVisual($visual, $title, $summary, toggle: attr('onclick', 'BankImport.toggleFold(this)'));

					$h .= '<div class="util-deck-fold">';

						foreach($items as $item) {

							$h .= '<div class="util-deck-row">';
								$h .= '<div class="util-deck-row-name">';
									$h .= $item['name'];
									$h .= '<p class="util-annotation">'.$item['note'].'</p>';
								$h .= '</div>';
								$h .= $item['gestures'];
							$h .= '</div>';

						}

					$h .= '</div>';

				$h .= '</div>';

			}

			if($timeline['cImportReading']->notEmpty()) {

				$names = $timeline['cImportReading']->makeArray(fn(Import $eImport) => '<i>'.encode($eImport['filename']).'</i>');

				$h .= '<div class="util-deck">';
					$h .= \main\DesignUi::getDeckHead('hourglass-split', 'accounting', p("{value} relevé en lecture", "{value} relevés en lecture", count($names)), implode(', ', $names));
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une chose à faire dite en ligne : ce qu'elle est, quand, la phrase qui la précise et ses gestes, le
	 * premier en bouton, les autres derrière la roue.
	 */
	protected function getTodoItem(\structure\Structure $eStructure, BankAccount $eBankAccount, array $period): array {

		$eImport = $period['import'];

		$main = '';
		$items = '';

		if($eImport->empty()) {

			$title = p("{value} jour sans import", "{value} jours sans import", $period['days']);
			$name = $this->getTodoPeriod($period['from'], $period['to']);

			if($eBankAccount->acceptImport()) {
				$main = '<a href="'.$this->getDepositUrl($eStructure, $eBankAccount, 'imports').'" class="btn btn-sm btn-outline-primary">'.\Asset::icon('file-earmark-plus').' '.s("Importer un relevé").'</a>';
			}

			if($period['cImportRefused']->empty()) {

				$detail = p("Aucun import ne couvre ce jour.", "Aucun import ne couvre ces jours.", $period['days']);

				if($period['declarable']) {
					$items .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/bank/emptyPeriod:doCreate', $eStructure).'" post-account="'.$eBankAccount['id'].'" post-start-date="'.$period['from'].'" post-end-date="'.$period['to'].'" post-origin="imports" class="dropdown-item" data-confirm="'.s("Cette période ne vous sera plus signalée. Vous pourrez annuler cette déclaration depuis le mois concerné, sur cette page. Continuer ?").'">'.s("Pas d'opération").'</a>';
				}

			} else {

				$sentences = [];

				foreach($period['cImportRefused'] as $eImportRefused) {
					$sentences[] = $this->getRefusalSentence($eImportRefused);
					$items .= $this->getRefusalItems($eStructure, $eImportRefused, $period['cImportRefused']->count() > 1);
				}

				$detail = implode(' ', $sentences).' '.s("Rien n'a été importé.");

			}

			$note = $title.'. '.$detail;

		} else if($eImport['status'] === Import::REFUSED) {

			$title = p("{value} relevé refusé", "{value} relevés refusés", 1);
			// Sans période lue, le dépôt nomme la ligne, à la minute : plusieurs relevés du même nom peuvent être refusés le même jour
			$name = ($period['from'] === NULL) ? s("Déposé le {date} à {time}", ['date' => \util\DateUi::numeric($eImport['createdAt'], \util\DateUi::DATE), 'time' => \util\DateUi::numeric($eImport['createdAt'], \util\DateUi::TIME_HOUR_MINUTE)]) : $this->getTodoPeriod($period['from'], $period['to']);
			$detail = $this->getRefusalSentence($eImport).' '.s("Rien n'a été importé.");

			// Sous la tête des relevés refusés, qui dit déjà que rien n'a été importé, la ligne ne dit que le refus
			$note = $this->getRefusalSentence($eImport);

			$main = $this->getDeleteButton($eStructure, $eImport, 'btn btn-sm btn-outline-primary');

			if($eBankAccount->acceptImport()) {
				$items .= '<a href="'.$this->getDepositUrl($eStructure, $eBankAccount, 'imports').'" class="dropdown-item">'.s("Déposer de nouveau").'</a>';
			}

			if($eImport['hash'] !== NULL) {
				$items .= '<a href="'.$this->getPdfUrl($eStructure, $eImport).'" target="_blank" class="dropdown-item">'.s("Voir le PDF").'</a>';
			}

		} else {

			$name = $this->getTodoPeriod(substr($eImport['startDate'], 0, 10), substr($eImport['endDate'], 0, 10));

			if($eImport->acceptPending()) {
				$title = p("{value} mouvement à trancher", "{value} mouvements à trancher", count($eImport->getPending()));
				$main = '<a href="'.\structure\StructureUi::urlConnected('/bank/import:pending', $eStructure).'&id='.$eImport['id'].'" class="btn btn-sm btn-outline-primary">'.s("Importer ou ignorer").'</a>';
			} else {

				$title = p("{value} mouvement à vérifier", "{value} mouvements à vérifier", $eImport->countFrontier());

				// Le premier jour frontière a le bouton, un second, de l'autre côté du relevé, passe dans la roue
				foreach($eImport['result']['frontier'] as $position => $frontier) {
					if($position === 0) {
						$main = '<a href="'.$this->getFrontierUrl($eStructure, $eImport, $frontier).'" class="btn btn-sm btn-outline-primary">'.p("Le voir", "Les voir", $frontier['count']).'</a>';
					} else {
						$items .= '<a href="'.$this->getFrontierUrl($eStructure, $eImport, $frontier).'" class="dropdown-item">'.s("Voir ceux du {day}", ['day' => \util\DateUi::numeric($frontier['day'], \util\DateUi::DAY_MONTH)]).'</a>';
					}
				}

			}

			// Ce qui couvre déjà les mouvements à trancher se lit dans le panneau qui les tranche ; les jours
			// frontière se montrent par le bouton de la ligne, leur phrase n'a donc pas de lien
			$detail = implode(' ', array_merge(
				[s("Relevé {name}.", ['name' => '<i>'.encode($eImport['filename']).'</i>'])],
				$this->getFrontierLines($eStructure, $eImport, withLink: FALSE)
			));

			$note = $title.'. '.$detail;

			$items .= $this->getImportItems($eStructure, $eImport);

		}

		$gestures = $main;

		if($items !== '') {
			$gestures .= \main\DesignUi::getGear($items, class: 'btn-sm');
		}

		if($gestures !== '') {
			$gestures = '<div class="util-deck-gestures">'.$gestures.'</div>';
		}

		return [
			'title' => $title,
			'name' => $name,
			'text' => $name.'. '.$detail,
			'note' => $note,
			'gestures' => $gestures,
		];

	}

	/** La période d'une chose à faire, en tête de page, toutes années confondues : elle porte toujours son année. */
	protected function getTodoPeriod(string $from, string $to): string {

		if($from === $to) {
			return s("Le {date}", ['date' => \util\DateUi::numeric($from, \util\DateUi::DATE)]);
		}

		$type = (substr($from, 0, 4) === substr($to, 0, 4)) ? \util\DateUi::DAY_MONTH : \util\DateUi::DATE;

		return s("Du {from} au {to}", ['from' => \util\DateUi::numeric($from, $type), 'to' => \util\DateUi::numeric($to, \util\DateUi::DATE)]);

	}

	/** Le PDF et la suppression d'un relevé refusé porté par un trou, nommés par leur fichier quand le trou en porte plusieurs. */
	protected function getRefusalItems(\structure\Structure $eStructure, Import $eImport, bool $withName): string {

		$h = '';

		if($withName) {
			$h .= '<div class="dropdown-subtitle">'.encode($eImport['filename']).'</div>';
		}

		if($eImport['hash'] !== NULL) {
			$h .= '<a href="'.$this->getPdfUrl($eStructure, $eImport).'" target="_blank" class="dropdown-item">'.s("Voir le PDF").'</a>';
		}

		// Dans la roue d'un trou, « Supprimer » seul se lirait comme la suppression du trou
		$h .= $this->getDeleteButton($eStructure, $eImport, 'dropdown-item', s("Supprimer le relevé"));

		return $h;

	}

	/** Sans synchronisation, le compte est à jour jusqu'au dernier jour qu'un import couvre. */
	protected function getUpToDate(Import $eImportSync, ?string $lastDay): string {

		if($eImportSync->notEmpty()) {

			$at = $eImportSync['processedAt'] ?? $eImportSync['createdAt'];
			$time = \util\DateUi::numeric($at, \util\DateUi::TIME_HOUR_MINUTE);

			if(substr($at, 0, 10) === \Clock::date()) {
				return s("Ce compte est à jour. La synchronisation avec votre banque est passée aujourd'hui à {time}.", ['time' => $time]);
			} else {
				return s("Ce compte est à jour. La synchronisation avec votre banque est passée le {date} à {time}.", ['date' => \util\DateUi::numeric($at, \util\DateUi::DATE), 'time' => $time]);
			}

		}

		if($lastDay === NULL) {
			return s("Ce compte est à jour.");
		}

		return s("Ce compte est à jour au {date}.", ['date' => \util\DateUi::numeric($lastDay, \util\DateUi::DATE)]);

	}

	protected function getTodoCard(\structure\Structure $eStructure, BankAccount $eBankAccount, array $period): string {

		$eImport = $period['import'];

		if($eImport->empty()) {
			return $this->getGapCard($eStructure, $eBankAccount, $period);
		} else if($eImport['status'] === Import::REFUSED) {
			return \main\DesignUi::getActionCard(NULL, s("relevé refusé"), $this->getRefusalSentence($eImport).' '.s("Rien n'a été importé."), $this->getRefusalButtons($eStructure, $eImport, $eBankAccount, TRUE), '1');
		} else {
			return $this->getStatementCard($eStructure, $eImport);
		}

	}

	/**
	 * Un trou, et sous lui les relevés refusés qui le recoupent (G2, décidé le 2026-11-03) : le relevé
	 * refusé est la cause du trou, il se redépose ou se supprime d'ici, et le trou ne se déclare pas sans
	 * opération tant qu'un relevé de ces jours existe.
	 */
	protected function getGapCard(\structure\Structure $eStructure, BankAccount $eBankAccount, array $period): string {

		if($period['from'] === $period['to']) {
			$text = s("Aucun import ne couvre le {date}.", ['date' => \util\DateUi::numeric($period['from'], \util\DateUi::DATE)]);
		} else {
			$text = s("Aucun import ne couvre les jours du {from} au {to}.", ['from' => \util\DateUi::numeric($period['from'], \util\DateUi::DATE), 'to' => \util\DateUi::numeric($period['to'], \util\DateUi::DATE)]);
		}

		$buttons = '';

		if($period['cImportRefused']->empty()) {

			if($eBankAccount->acceptImport()) {
				$buttons .= '<a href="'.$this->getDepositUrl($eStructure, $eBankAccount, 'imports').'" class="btn btn-sm btn-primary">'.\Asset::icon('file-earmark-plus').' '.s("Importer un relevé").'</a>';
			}

			if($period['declarable']) {
				$buttons .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/bank/emptyPeriod:doCreate', $eStructure).'" post-account="'.$eBankAccount['id'].'" post-start-date="'.$period['from'].'" post-end-date="'.$period['to'].'" post-origin="imports" class="btn btn-sm btn-outline-primary" data-confirm="'.s("Cette période ne vous sera plus signalée. Vous pourrez annuler cette déclaration depuis le mois concerné, sur cette page. Continuer ?").'">'.s("Pas d'opération").'</a>';
			}

		} else {

			foreach($period['cImportRefused'] as $eImportRefused) {
				$text .= ' '.$this->getRefusalSentence($eImportRefused);
			}

			$text .= ' '.s("Rien n'a été importé.");

			if($eBankAccount->acceptImport()) {
				$buttons .= '<a href="'.$this->getDepositUrl($eStructure, $eBankAccount, 'imports').'" class="btn btn-sm btn-outline-primary">'.\Asset::icon('cloud-upload').' '.s("Déposer de nouveau").'</a>';
			}

			foreach($period['cImportRefused'] as $eImportRefused) {
				$buttons .= $this->getRefusalButtons($eStructure, $eImportRefused, $eBankAccount, FALSE);
			}

		}

		return \main\DesignUi::getActionCard(NULL, p("jour sans import", "jours sans import", $period['days']), $text, $buttons, (string)$period['days']);

	}

	/** Un relevé importé qui attend un geste : des mouvements à trancher, ou d'autres du jour frontière à vérifier. */
	protected function getStatementCard(\structure\Structure $eStructure, Import $eImport): string {

		$text = s("Le relevé {name} couvre les jours du {from} au {to}.", [
			'name' => '<i>'.encode($eImport['filename']).'</i>',
			'from' => \util\DateUi::numeric($eImport['startDate'], \util\DateUi::DATE),
			'to' => \util\DateUi::numeric($eImport['endDate'], \util\DateUi::DATE),
		]);

		foreach(array_merge($this->getPendingLines($eImport), $this->getFrontierLines($eStructure, $eImport)) as $line) {
			$text .= '<br />'.$line;
		}

		$buttons = '';

		if($eImport->acceptPending()) {
			$value = count($eImport->getPending());
			$title = p("mouvement à trancher", "mouvements à trancher", $value);
			$buttons .= '<a href="'.\structure\StructureUi::urlConnected('/bank/import:pending', $eStructure).'&id='.$eImport['id'].'" class="btn btn-sm btn-primary">'.s("Importer ou ignorer").'</a>';
		} else {
			$value = $eImport->countFrontier();
			$title = p("mouvement à vérifier", "mouvements à vérifier", $value);
		}

		if($this->getDeleteRefusal($eImport, $eStructure['eFinancialYear']->isCashReceipts()) === '') {
			$buttons .= $this->getDeleteButton($eStructure, $eImport, 'btn btn-sm btn-outline-primary');
		}

		return \main\DesignUi::getActionCard(NULL, $title, $text, $buttons, (string)$value);

	}

	protected function getReadingCard(\Collection $cImport): string {

		$names = $cImport->makeArray(fn(Import $eImport) => '<i>'.encode($eImport['filename']).'</i>');

		return \main\DesignUi::getActionCard('info', p("relevé en lecture", "relevés en lecture", count($names)), implode(', ', $names), '', (string)count($names));

	}

	/**
	 * Un onglet par année, ouvert sur celle du mois affiché : sans identifiant, `Lime.Tab` ne retient pas la
	 * dernière année cliquée, qui vaudrait pour tous les comptes et cacherait le mois demandé.
	 */
	protected function getYears(\structure\Structure $eStructure, BankAccount $eBankAccount, array $timeline, string $month): string {

		$yearSelected = (int)substr($month, 0, 4);

		$h = '<div class="tabs tabs-h mt-2" onrender="'.encode('Lime.Tab.restore(this, "bank-import-'.$yearSelected.'")').'">';

			$h .= '<div class="tabs-item">';

				foreach($timeline['years'] as $year => $yearData) {

					$label = $year;

					if($yearData['count'] > 0) {
						$label .= ' '.\main\DesignUi::getCounter($yearData['count'], 'solid');
					}

					$h .= \main\DesignUi::getTabItem('bank-import-'.$year, $label);

				}

			$h .= '</div>';

			foreach($timeline['years'] as $year => $yearData) {

				$monthShown = ($year === $yearSelected) ? $month : $yearData['month'];

				$h .= '<div data-tab="bank-import-'.$year.'" class="tab-panel">';

					$h .= '<div class="util-overflow-xs">';
						$h .= '<div class="util-timeline">';
							foreach($yearData['months'] as $monthTimeline => $monthData) {
								$h .= $this->getMonth($eStructure, $eBankAccount, $monthTimeline, $monthData, $monthShown);
							}
						$h .= '</div>';
					$h .= '</div>';

					$h .= $this->getMonthTable($eStructure, $eBankAccount, $monthShown, $yearData['months'][$monthShown]['rows']);

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une case de la frise, comme celle du cahier de caisse : la couleur porte l'état, la valeur ce qui reste
	 * à faire, une coche s'il n'y a rien, un tiret pour un mois sans import ni trou, qu'il soit avant le
	 * premier import, après le dernier ou à venir.
	 */
	protected function getMonth(\structure\Structure $eStructure, BankAccount $eBankAccount, string $month, array $monthData, string $monthShown): string {

		$name = mb_ucfirst(\util\DateUi::getMonthName((int)substr($month, 5, 2), type: 'short'));

		$class = 'util-timeline-month util-timeline-'.$monthData['state'].(($month === $monthShown) ? ' util-timeline-selected' : '');

		if($monthData['state'] === 'none') {
			return '<span class="'.$class.'"><small>'.$name.'</small><b>–</b></span>';
		}

		$h = '<a href="'.\structure\StructureUi::urlConnected('/banque/imports', $eStructure).'&id='.$eBankAccount['id'].'&month='.$month.'" class="'.$class.'">';
			$h .= '<small>'.$name.'</small>';
			$h .= '<b>'.(($monthData['state'] === 'todo') ? $monthData['count'] : \Asset::icon('check-lg')).'</b>';
		$h .= '</a>';

		return $h;

	}

	protected function getMonthTable(\structure\Structure $eStructure, BankAccount $eBankAccount, string $month, array $rows): string {

		$h = '<h3 class="mt-2">'.mb_ucfirst(\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR)).'</h3>';

		if($rows === []) {
			return $h.'<div class="util-empty">'.s("Aucun import ce mois-ci.").'</div>';
		}

		$h .= '<div class="util-table util-table-even bank-import-list">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Période").'</div>';
				$h .= '<div>'.s("Origine").'</div>';
				$h .= '<div class="text-end">'.s("Nouveaux").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($rows as $row) {

				$period = $row['period'];

				if($period['emptyPeriod']->notEmpty()) {
					$h .= $this->getEmptyPeriodRow($eStructure, $period['emptyPeriod']);
				} else if($period['import']->empty()) {
					$h .= $this->getGapRow($row);
				} else {
					$h .= $this->getImportRow($eStructure, $period['import'], $row['isTodo']);
				}

			}

		$h .= '</div>';

		return $h;

	}

	/** Le morceau d'un trou dans son mois, qui dit où il continue quand il déborde du mois. */
	protected function getGapRow(array $row): string {

		$period = $row['period'];
		$year = substr($row['from'], 0, 4);

		$notes = [];

		if($row['isBefore'] and $row['isAfter']) {
			$notes[] = s("Du {from} au {to}", ['from' => $this->getDayText($period['from'], $year), 'to' => $this->getDayText($period['to'], $year)]);
		} else if($row['isBefore']) {
			$notes[] = s("Depuis le {date}", ['date' => $this->getDayText($period['from'], $year)]);
		} else if($row['isAfter']) {
			$notes[] = s("Jusqu'au {date}", ['date' => $this->getDayText($period['to'], $year)]);
		}

		foreach($period['cImportRefused'] as $eImportRefused) {
			$notes[] = s("Relevé {name} refusé", ['name' => '<i>'.encode($eImportRefused['filename']).'</i>']);
		}

		return $this->getTableRow($this->getPeriodText($row['from'], $row['to']), s("Aucun import"), $notes, '', '', TRUE);

	}

	protected function getEmptyPeriodRow(\structure\Structure $eStructure, EmptyPeriod $eEmptyPeriod): string {

		$note = s("Déclarée par {user} le {date}", ['user' => \user\UserUi::name($eEmptyPeriod['createdBy']), 'date' => \util\DateUi::numeric($eEmptyPeriod['createdAt'], \util\DateUi::DATE)]);

		$gear = \main\DesignUi::getGear('<a data-ajax="'.\structure\StructureUi::urlConnected('/bank/emptyPeriod:doDelete', $eStructure).'" post-id="'.$eEmptyPeriod['id'].'" class="dropdown-item">'.s("Retirer la déclaration").'</a>', class: 'btn-sm');

		return $this->getTableRow($this->getPeriodText($eEmptyPeriod['startDate'], $eEmptyPeriod['endDate']), s("Pas d'opération"), [$note], '', $gear, FALSE);

	}

	/**
	 * La ligne d'un import, entière dans chaque mois qu'elle touche. Les mouvements déjà connus ne se comptent
	 * pas (K1, décidé le 2026-11-03) : un mouvement déjà importé n'est pas un problème, quelle que soit
	 * l'origine. Un même import paraît dans plusieurs tableaux, d'où `data-bank-import` et non un identifiant.
	 */
	public function getImportRow(\structure\Structure $eStructure, Import $eImport, bool $isTodo): string {

		$name = '<i>'.encode($eImport['filename']).'</i>';

		$origin = match($eImport['source']) {
			Import::ENABLE_BANKING => s("Synchronisation du {date}", ['date' => \util\DateUi::numeric($eImport['processedAt'] ?? $eImport['createdAt'], \util\DateUi::DATE_HOUR_MINUTE)]),
			Import::OFX => s("Fichier {name}", ['name' => $name]),
			Import::PDF => s("Relevé {name}", ['name' => $name]),
		};

		$notes = $this->getImportNotes($eImport);

		if($eImport['status'] === Import::REFUSED) {
			$new = '';
		} else {

			$imported = count($eImport['result']['imported']);

			$new = ($imported > 0) ?
				'<a href="'.\structure\StructureUi::urlBankOperations($eStructure).'?bankAccount='.$eImport['account']['id'].'&import='.$eImport['id'].'">'.$imported.'</a>' :
				'0';

		}

		// Un relevé refusé ne couvre aucun jour : sa ligne dit ceux qu'il portait
		$period = ($eImport['status'] === Import::REFUSED) ? $eImport->getRefusedPeriod() : ['from' => substr($eImport['startDate'], 0, 10), 'to' => substr($eImport['endDate'], 0, 10)];

		return $this->getTableRow($this->getPeriodText($period['from'], $period['to']), $origin, $notes, $new, $this->getImportGear($eStructure, $eImport), $isTodo, ' data-bank-import="'.$eImport['id'].'"');

	}

	protected function getImportNotes(Import $eImport): array {

		// Seul un refus de soldes ou de totaux garde une période, donc une ligne
		if($eImport['status'] === Import::REFUSED) {
			return [match($eImport['refusal']) {
				Import::BALANCE => s("Refusé, ses soldes ne correspondent pas"),
				Import::TOTALS => s("Refusé, ses totaux ne correspondent pas"),
			}];
		}

		$notes = [];

		$pending = count($eImport->getPending());

		if($pending > 0) {
			$notes[] = p("{value} mouvement à trancher", "{value} mouvements à trancher", $pending);
		}

		if($eImport->hasFrontier()) {
			$notes[] = p("{value} mouvement à vérifier", "{value} mouvements à vérifier", $eImport->countFrontier());
		}

		$ignored = count($eImport->getIgnored());

		if($ignored > 0) {
			$notes[] = p("{value} mouvement écarté à la main", "{value} mouvements écartés à la main", $ignored);
		}

		// Les imports antérieurs au comptage des lignes non datées et des mouvements sans référence ne portent pas les clés
		if(empty($eImport['result']['undated']) === FALSE) {
			$notes[] = p("{value} ligne sans date lisible", "{value} lignes sans date lisible", count($eImport['result']['undated']));
		}

		if(empty($eImport['result']['unidentified']) === FALSE) {
			$notes[] = p("{value} mouvement en cours d'enregistrement", "{value} mouvements en cours d'enregistrement", $eImport['result']['unidentified']);
		}

		return $notes;

	}

	protected function getImportGear(\structure\Structure $eStructure, Import $eImport): string {

		$items = $this->getImportItems($eStructure, $eImport);

		return ($items === '') ? '' : \main\DesignUi::getGear($items, class: 'btn-sm');

	}

	/** Le PDF déposé et la suppression d'un relevé, ou la raison qui l'empêche. */
	protected function getImportItems(\structure\Structure $eStructure, Import $eImport): string {

		$items = '';

		if($eImport['hash'] !== NULL) {
			$items .= '<a href="'.$this->getPdfUrl($eStructure, $eImport).'" target="_blank" class="dropdown-item">'.s("Voir le PDF").'</a>';
		}

		if($eImport->acceptDeleteStatement()) {

			$reason = ($eImport['status'] === Import::REFUSED) ? '' : $this->getDeleteRefusal($eImport, $eStructure['eFinancialYear']->isCashReceipts());

			if($reason === '') {
				$items .= $this->getDeleteButton($eStructure, $eImport, 'dropdown-item');
			} else {
				$items .= '<a class="dropdown-item disabled"><div class="util-item-label">'.s("Supprimer").'</div><div class="util-item-more">'.$reason.'</div></a>';
			}

		}

		return $items;

	}

	protected function getTableRow(string $period, string $origin, array $notes, string $new, string $gear, bool $isTodo, string $attributes = ''): string {

		$h = '<div class="util-table-row'.($isTodo ? ' util-table-row-state util-deck-accent-todo' : '').'"'.$attributes.'>';
			$h .= '<div class="bank-import-list-period">'.$period.'</div>';
			$h .= '<div>';
				$h .= $origin;
				if($notes !== []) {
					$h .= '<div class="util-annotation">'.implode(' · ', $notes).'</div>';
				}
			$h .= '</div>';
			$h .= '<div class="text-end">'.$new.'</div>';
			$h .= '<div class="text-end">'.$gear.'</div>';
		$h .= '</div>';

		return $h;

	}

	/** Un jour sans son année quand c'est celle du tableau, avec elle sinon. */
	protected function getDayText(string $day, string $year): string {
		return \util\DateUi::numeric($day, (substr($day, 0, 4) === $year) ? \util\DateUi::DAY_MONTH : \util\DateUi::DATE);
	}

	/**
	 * Une période tenue dans une année est celle de l'onglet, et se lit sans elle ; une période qui change
	 * d'année la porte à ses deux bouts, sans quoi son début se lirait dans l'année de l'onglet.
	 */
	protected function getPeriodText(string $from, string $to): string {

		if($from === $to) {
			return \util\DateUi::numeric($from, \util\DateUi::DAY_MONTH);
		}

		$type = (substr($from, 0, 4) === substr($to, 0, 4)) ? \util\DateUi::DAY_MONTH : \util\DateUi::DATE;

		return s("{from} au {to}", ['from' => \util\DateUi::numeric($from, $type), 'to' => \util\DateUi::numeric($to, $type)]);

	}

	public function getDepositUrl(\structure\Structure $eStructure, BankAccount $eBankAccount, string $origin): string {
		return \structure\StructureUi::urlConnected('/banque/imports:import', $eStructure).'&id='.$eBankAccount['id'].'&origin='.$origin;
	}

	/**
	 * Où ramène un import ou un compte ouvert depuis un autre écran : l'appel à importer la banque d'un
	 * cahier Stripe ou SumUp renvoie à la création du cahier, qu'on était venu faire. NULL pour les autres
	 * origines, qui gardent leur retour.
	 */
	public static function getOriginUrl(\structure\Structure $eStructure, string $origin): ?string {

		return match($origin) {
			'register' => \structure\StructureUi::urlConnected('/cash/register:create', $eStructure),
			default => NULL
		};

	}

	protected function getPdfUrl(\structure\Structure $eStructure, Import $eImport): string {
		return \structure\StructureUi::urlConnected('/bank/import:pdf', $eStructure).'&id='.$eImport['id'];
	}

	/** Ce qui a fait refuser un relevé, dit en le nommant : sur la carte d'un trou, plusieurs relevés peuvent se suivre. */
	protected function getRefusalSentence(Import $eImport): string {

		$name = '<i>'.encode($eImport['filename']).'</i>';

		if($eImport['refusal'] === Import::ACCOUNT) {
			return s("{name} est le relevé d'un autre compte ({iban}).", ['name' => $name, 'iban' => $eImport['result']['ibanStart'].' •••• '.$eImport['result']['ibanEnd']]);
		}

		if($eImport['refusal'] === Import::BALANCE) {

			if(isset($eImport['result']['movements']) === FALSE) {
				return s("Les soldes de début et de fin de {name} n'ont pas pu être lus.", ['name' => $name]);
			}

			return s("Les soldes de {name} ne correspondent pas à ses mouvements, à {gap} près.", ['name' => $name, 'gap' => \util\TextUi::money(abs($eImport['result']['gap']) / 100)]);

		}

		return s("Le relevé {name} est refusé.", ['name' => $name]).' '.self::p('refusal')->values[$eImport['refusal']];

	}

	/** Les mouvements à trancher, rangés par l'import qui couvre déjà leurs jours sans les avoir importés. */
	protected function getPendingLines(Import $eImport): array {

		$pendingByImport = $eImport->getPendingByImport();

		$lines = [];

		foreach($pendingByImport as $pending) {

			$args = [
				'number' => $pending['count'],
				'from' => \util\DateUi::numeric($pending['from'], \util\DateUi::DAY_MONTH),
				'to' => \util\DateUi::numeric($pending['to'], \util\DateUi::DAY_MONTH),
				'import' => $pending['import'],
			];

			if($pending['import'] === NULL) {
				$lines[] = p("Ce mouvement avait été écarté. Importez-le s'il ne figure pas dans vos opérations.", "Ces {number} mouvements avaient été écartés. Importez-les s'ils ne figurent pas dans vos opérations.", $pending['count'], $args);
			} else if($pending['from'] === $pending['to']) {
				$lines[] = p("L'import #{import} couvre déjà le {from} mais n'importe pas cette opération.", "L'import #{import} couvre déjà le {from} mais n'importe pas ces {number} opérations.", $pending['count'], $args);
			} else {
				$lines[] = p("L'import #{import} couvre déjà la période du {from} au {to} mais n'importe pas cette opération.", "L'import #{import} couvre déjà la période du {from} au {to} mais n'importe pas ces {number} opérations.", $pending['count'], $args);
			}

		}

		return $lines;

	}

	/** Les mouvements du jour frontière qu'un candidat de même montant rend peut-être déjà importés (CL-25). */
	protected function getFrontierLines(\structure\Structure $eStructure, Import $eImport, bool $withLink = TRUE): array {

		if($eImport->hasFrontier() === FALSE) {
			return [];
		}

		$lines = [];

		foreach($eImport['result']['frontier'] as $frontier) {

			$args = [
				'number' => $frontier['count'],
				'day' => \util\DateUi::numeric($frontier['day'], \util\DateUi::DAY_MONTH),
				'import' => $frontier['import'],
			];

			if($withLink) {

				$args['link'] = '<a href="'.$this->getFrontierUrl($eStructure, $eImport, $frontier).'">';

				$lines[] = match($frontier['side']) {
					'before' => p("{number} mouvement du {day}, veille de l'import #{import}, est peut-être déjà importé <link>(le voir)</link>", "{number} mouvements du {day}, veille de l'import #{import}, sont peut-être déjà importés <link>(les voir)</link>", $frontier['count'], $args),
					'after' => p("{number} mouvement du {day}, lendemain de l'import #{import}, est peut-être déjà importé <link>(le voir)</link>", "{number} mouvements du {day}, lendemain de l'import #{import}, sont peut-être déjà importés <link>(les voir)</link>", $frontier['count'], $args),
				};

			} else {

				$lines[] = match($frontier['side']) {
					'before' => p("{number} mouvement du {day}, veille de l'import #{import}, est peut-être déjà importé.", "{number} mouvements du {day}, veille de l'import #{import}, sont peut-être déjà importés.", $frontier['count'], $args),
					'after' => p("{number} mouvement du {day}, lendemain de l'import #{import}, est peut-être déjà importé.", "{number} mouvements du {day}, lendemain de l'import #{import}, sont peut-être déjà importés.", $frontier['count'], $args),
				};

			}

		}

		return $lines;

	}

	protected function getFrontierUrl(\structure\Structure $eStructure, Import $eImport, array $frontier): string {
		return \structure\StructureUi::urlBankOperations($eStructure).'?bankAccount='.$eImport['account']['id'].'&import='.$eImport['id'].'&periodStart='.$frontier['from'].'&periodEnd='.$frontier['to'];
	}

	protected function getDeleteRefusal(Import $eImport, bool $isCashReceipts): string {

		$linked = ($eImport['nCashflowLinked'] > 0);
		$dependents = count($eImport['dependents']);
		$imports = implode(', ', array_map(fn(int $import) => '#'.$import, $eImport['dependents']));

		if($dependents > 0 and $linked and $isCashReceipts) {
			return p(
				"Pour supprimer ce relevé, supprimez d'abord l'import {imports}, qui s'appuie sur lui, puis annulez les rapprochements de ses opérations et supprimez les écritures liées.",
				"Pour supprimer ce relevé, supprimez d'abord les imports {imports}, qui s'appuient sur lui, puis annulez les rapprochements de ses opérations et supprimez les écritures liées.",
				$dependents,
				['imports' => $imports]
			);
		} else if($dependents > 0 and $linked) {
			return p(
				"Pour supprimer ce relevé, supprimez d'abord l'import {imports}, qui s'appuie sur lui, puis annulez les rapprochements de ses opérations et supprimez les écritures comptables liées.",
				"Pour supprimer ce relevé, supprimez d'abord les imports {imports}, qui s'appuient sur lui, puis annulez les rapprochements de ses opérations et supprimez les écritures comptables liées.",
				$dependents,
				['imports' => $imports]
			);
		} else if($dependents > 0) {
			return p(
				"Pour supprimer ce relevé, supprimez d'abord l'import {imports}, qui s'appuie sur lui. Vous pourrez redéposer son relevé ensuite.",
				"Pour supprimer ce relevé, supprimez d'abord les imports {imports}, qui s'appuient sur lui. Vous pourrez redéposer leurs relevés ensuite.",
				$dependents,
				['imports' => $imports]
			);
		} else if($linked) {
			return $isCashReceipts ?
				s("Pour supprimer ce relevé, annulez d'abord les rapprochements de ses opérations et supprimez les écritures liées.") :
				s("Pour supprimer ce relevé, annulez d'abord les rapprochements de ses opérations et supprimez les écritures comptables liées.");
		} else {
			return '';
		}

	}

	protected function getDeleteButton(\structure\Structure $eStructure, Import $eImport, string $class, string $label = ''): string {

		return '<a data-ajax="'.\structure\StructureUi::urlConnected('/bank/import:doDelete', $eStructure).'" post-id="'.$eImport['id'].'" class="'.$class.'" data-confirm="'.$this->getDeleteConfirm($eImport).'">'.\Asset::icon('trash').' '.($label === '' ? s("Supprimer") : $label).'</a>';

	}

	protected function getDeleteConfirm(Import $eImport): string {

		if($eImport['status'] === Import::REFUSED) {
			return s("L'import et son relevé PDF seront supprimés. Continuer ?");
		}

		$nPending = count($eImport->getPending());

		$cashflows = p("son opération", "ses {value} opérations", $eImport['nCashflow']);
		$pending = p("son mouvement à trancher", "ses {value} mouvements à trancher", $nPending);

		if($eImport['nCashflow'] > 0 and $nPending > 0) {
			$h = s("L'import, son relevé PDF, {cashflows} et {pending} seront supprimés.", ['cashflows' => $cashflows, 'pending' => $pending]);
		} else if($eImport['nCashflow'] > 0) {
			$h = s("L'import, son relevé PDF et {cashflows} seront supprimés.", ['cashflows' => $cashflows]);
		} else if($nPending > 0) {
			$h = s("L'import, son relevé PDF et {pending} seront supprimés.", ['pending' => $pending]);
		} else {
			$h = s("L'import et son relevé PDF seront supprimés.");
		}

		if($eImport['nProofDetached'] > 0) {
			$h .= ' '.p("Le justificatif rapproché de ses opérations restera parmi vos justificatifs.", "Les {value} justificatifs rapprochés de ses opérations resteront parmi vos justificatifs.", $eImport['nProofDetached']);
		}

		return $h.' '.s("Continuer ?");

	}

	public function pending(\structure\Structure $eStructure, Import $eImport, array $matched): \Panel {

		return new \Panel(
			id: 'panel-import-pending',
			title: s("Les mouvements à trancher"),
			body: '<div id="bank-import-pending">'.$this->getPendingBody($eStructure, $eImport, $matched).'</div>'
		);

	}

	/**
	 * @param array<string, array> $matched les mouvements écartés au geste, que leur ligne dit jusqu'à l'affichage suivant
	 */
	public function getPendingBody(\structure\Structure $eStructure, Import $eImport, array $matched): string {

		$url = fn(string $page) => \structure\StructureUi::urlConnected('/bank/import:'.$page, $eStructure);

		$h = implode('', array_map(fn(string $line) => '<p>'.$line.'</p>', $this->getPendingLines($eImport)));

		if($eImport->hasPending()) {
			$h .= '<div class="flex-buttons mt-1">';
				$h .= '<a data-ajax="'.$url('doImportPending').'" post-id="'.$eImport['id'].'" post-all="1" class="btn btn-outline-primary" data-confirm="'.p("Vous allez importer {value} mouvement dans vos opérations bancaires. Continuer ?", "Vous allez importer {value} mouvements dans vos opérations bancaires. Continuer ?", count($eImport->getPending())).'">'.s("Tout importer").'</a>';
				$h .= '<a data-ajax="'.$url('doIgnorePending').'" post-id="'.$eImport['id'].'" post-all="1" class="btn btn-outline-primary" data-confirm="'.p("{value} mouvement sera ignoré et n'entrera pas dans vos opérations bancaires. Continuer ?", "{value} mouvements seront ignorés et n'entreront pas dans vos opérations bancaires. Continuer ?", count($eImport->getPending())).'">'.s("Tout ignorer").'</a>';
			$h .= '</div>';
		}

		$h .= '<div class="util-overflow-sm mt-1">';
			$h .= '<table class="table-unstyled tr-even">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Date").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						$h .= '<th class="text-end">'.($eStructure['eFinancialYear']->isCashReceipts() ? s("Sortie") : s("Débit")).'</th>';
						$h .= '<th class="text-end">'.($eStructure['eFinancialYear']->isCashReceipts() ? s("Entrée") : s("Crédit")).'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					foreach($eImport->getPending($matched) as $fitid => $entry) {

						$h .= '<tr>';
							$h .= '<td>'.\util\DateUi::numeric($entry['date']).'</td>';
							$h .= '<td>'.encode($entry['memo']).'</td>';
							$h .= '<td class="text-end t-highlight">'.($entry['type'] === Cashflow::DEBIT ? \util\TextUi::money(abs($entry['amount']) / 100) : '').'</td>';
							$h .= '<td class="text-end t-highlight">'.($entry['type'] === Cashflow::CREDIT ? \util\TextUi::money($entry['amount'] / 100) : '').'</td>';
							$h .= '<td class="text-end">';

								if(isset($matched[$fitid])) {
									$h .= '<span class="color-muted">'.s("Ignoré, une opération équivalente existe désormais").'</span>';
								} else {
									$h .= '<div class="flex-buttons" style="justify-content: end">';
										$h .= '<a data-ajax="'.$url('doImportPending').'" post-id="'.$eImport['id'].'" post-fitid="'.encode($fitid).'" class="btn btn-outline-primary">'.s("Importer").'</a>';
										$h .= '<a data-ajax="'.$url('doIgnorePending').'" post-id="'.$eImport['id'].'" post-fitid="'.encode($fitid).'" class="btn btn-outline-primary">'.s("Ignorer").'</a>';
									$h .= '</div>';
								}

							$h .= '</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/** Les gestes d'un relevé refusé ; sur la carte d'un trou, « Déposer de nouveau » ne se pose qu'une fois pour tous. */
	protected function getRefusalButtons(\structure\Structure $eStructure, Import $eImport, BankAccount $eBankAccount, bool $withDeposit): string {

		$h = '';

		if($withDeposit and $eBankAccount->acceptImport()) {
			$h .= '<a href="'.$this->getDepositUrl($eStructure, $eBankAccount, 'imports').'" class="btn btn-sm btn-outline-primary">'.\Asset::icon('cloud-upload').' '.s("Déposer de nouveau").'</a>';
		}

		if($eImport['hash'] !== NULL) {
			$h .= '<a href="'.$this->getPdfUrl($eStructure, $eImport).'" target="_blank" class="btn btn-sm btn-outline-primary">'.\Asset::icon('file-pdf').' '.s("Voir le PDF").'</a>';
		}

		$h .= $this->getDeleteButton($eStructure, $eImport, 'btn btn-sm btn-outline-primary');

		return $h;

	}

	public function update(\structure\Structure $eStructure, Import $eImport, \Collection $cBankAccount): \Panel {

		$h = \main\DesignUi::getCallout('info', s("Le compte bancaire de votre import n°{number} n'a pas pu être détecté. Choisissez le compte bancaire de rattachement ou <link>créez-en un nouveau</link>", ['number' => $eImport['id'], 'link' => '<a href="'.\structure\StructureUi::urlConnected('/bank/account:create', $eStructure).'&origin=ofx">']));

		$form = new \util\FormUi();
		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/bank/import:doUpdateAccount', $eStructure));

			$h .= $form->hidden('id', $eImport['id']);

			$h .= $form->group(s("Compte bancaire"), $form->select('account', $cBankAccount->makeArray(function($e, &$key) {
				$key = $e['id'];
				return new BankAccountUi()->getName($e);
			})));

			$h .= $form->group('', $form->submit(s("Sélectionner")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-import-account',
			title: s("Sélectionner le compte bancaire"),
			body: $h
		);
	}

	public static function p(string $property): \PropertyDescriber {

		$d = Import::model()->describer($property);

		switch($property) {

			case 'refusal' :
				$d->values = [
					Import::NOT_STATEMENT => s("Ce fichier n'a pas pu être lu comme un relevé bancaire."),
					Import::BALANCE => s("Les soldes du relevé ne correspondent pas à ses mouvements, l'import est refusé."),
					Import::TOTALS => s("Les mouvements lus ne correspondent pas aux totaux des débits et des crédits imprimés sur le relevé."),
					Import::PERIOD => s("La période du relevé ou la date d'un mouvement n'a pas pu être lue."),
					Import::ACCOUNT => s("Ce relevé est celui d'un autre compte."),
					Import::SEVERAL_ACCOUNTS => s("Ce fichier porte les opérations de plusieurs comptes, déposez un relevé par compte."),
					Import::CURRENCY => s("Ce relevé n'est pas tenu en euros."),
					Import::UNREADABLE => s("Un mouvement du relevé n'a pas pu être lu comme un débit ou un crédit."),
					Import::INTERRUPTED => s("La lecture de ce relevé a été interrompue."),
					Import::INACTIVE_ACCOUNT => s("Le compte bancaire a été désactivé pendant la lecture de ce relevé, rien n'a été importé."),
					Import::CARD_STATEMENT => s("Ce fichier est un relevé de carte bancaire. Ses paiements figurent déjà sur vos relevés de compte, ce sont eux qu'il faut déposer."),
				];
				break;

		}

		return $d;

	}

}
?>
