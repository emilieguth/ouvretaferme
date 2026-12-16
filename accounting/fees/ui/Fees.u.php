<?php
namespace fees;

/**
 * L'écran du relevé des honoraires d'une année civile, en trois onglets comme la déclaration de TVA : les
 * bénéficiaires à reporter sur la déclaration, le contrôle de ce qui peut changer le relevé, l'historique des dépôts.
 * Un relevé déposé se lit dans la photo du dépôt (`DeclarationLib::getSnapshot()`), le brouillon dans le calcul.
 */
class FeesUi {

	public static function url(\structure\Structure $eStructure, int $year, ?string $tab = NULL): string {
		return \structure\StructureUi::urlConnected('/declaration-des-honoraires', $eStructure).'&year='.$year.($tab === NULL ? '' : '&tab='.$tab);
	}

	public function getHeader(\structure\Structure $eStructure, int $year, array $years, Declaration $eDeclaration, array $report): string {

		$choices = [];

		foreach(array_reverse($years) as $choice) {
			$choices[] = [
				'url' => self::url($eStructure, $choice),
				'label' => (string)$choice,
				'selected' => ($choice === $year),
			];
		}

		return \main\DesignUi::getPageHeader(
			s("Déclaration des honoraires"),
			context: s("Sommes versées du {from} au {to}", ['from' => \util\DateUi::numeric($year.'-01-01'), 'to' => \util\DateUi::numeric($year.'-12-31')]),
			state: $this->getState($eDeclaration, $report),
			back: \structure\StructureUi::urlOverview($eStructure),
			season: new \main\DesignUi()->getSeason((string)$year, $choices, title: s("Changer d'année"))
		);

	}

	/** L'état à côté du titre : déclarée, prête à reporter ou à compléter. Une année sans bénéficiaire retenu n'en a pas. */
	public function getState(Declaration $eDeclaration, array $report): string {
		return '<span id="fees-state">'.$this->getStateBadge($eDeclaration, $report).'</span>';
	}

	private function getStateBadge(Declaration $eDeclaration, array $report): string {

		if($eDeclaration->notEmpty() and $eDeclaration->isDeclared()) {
			return '<span class="badge badge-success badge-dot">'.s("Déclarée").'</span>';
		}

		$retained = array_filter($report['beneficiaries'], fn(array $beneficiary) => $beneficiary['isRetained']);

		if($retained === [] and $report['checkCount'] === 0) {
			return '';
		}

		if($report['checkCount'] > 0) {
			return '<span class="badge badge-info badge-dot">'.s("À compléter").'</span>';
		}

		return '<span class="badge badge-success badge-dot">'.s("Prête").'</span>';

	}

	public function getTabs(\structure\Structure $eStructure, int $year, ?string $tab, int $checkCount): string {

		$h = '<a class="tab-item'.($tab === NULL ? ' selected' : '').'" href="'.self::url($eStructure, $year).'">'.s("Bénéficiaires").'</a>';
		$h .= '<a class="tab-item'.($tab === 'check' ? ' selected' : '').'" href="'.self::url($eStructure, $year, 'check').'">'.s("Contrôle").($checkCount > 0 ? ' '.\main\DesignUi::getCounter($checkCount) : '').'</a>';
		$h .= '<a class="tab-item'.($tab === 'history' ? ' selected' : '').'" href="'.self::url($eStructure, $year, 'history').'">'.s("Historique").'</a>';

		return \main\DesignUi::getPageTabs($h, attributes: ['id' => 'fees'], fold: TRUE);

	}

	/**
	 * L'onglet des bénéficiaires d'un brouillon : chaque bénéficiaire au-delà du seuil, ses sommes par nature et ses
	 * écritures, puis ceux qui restent sous le seuil, repliés, et le geste qui enregistre le dépôt.
	 */
	public function getBeneficiaries(\structure\Structure $eStructure, int $year, array $report): string {

		$threshold = \util\TextUi::money(FeesSetting::THRESHOLD, precision: 0);
		$retained = array_filter($report['beneficiaries'], fn(array $beneficiary) => $beneficiary['isRetained']);
		$below = array_filter($report['beneficiaries'], fn(array $beneficiary) => $beneficiary['isRetained'] === FALSE);
		$canWrite = $eStructure->canManageAccounting();

		$h = '';

		if($retained === []) {

			$h .= '<div class="util-empty">';
				$h .= '<p>'.s("Aucun bénéficiaire ne dépasse {threshold} en {year}.", ['threshold' => $threshold, 'year' => $year]).'</p>';
				if($report['checkCount'] > 0) {
					$h .= '<p>'.s("Le contrôle montre des écritures qui peuvent changer ce relevé.").' <a href="'.self::url($eStructure, $year, 'check').'">'.s("Voir le contrôle").'</a></p>';
				}
			$h .= '</div>';

		} else {
			$h .= '<p>'.s("Ces montants sont les sommes versées à chaque bénéficiaire en {year}, TVA comprise, quand leur total dépasse {threshold}. Reportez-les sur la déclaration des honoraires du site des impôts.", ['year' => $year, 'threshold' => $threshold]).'</p>';
		}

		if($retained !== [] or $below !== []) {

			$h .= '<table class="tr-bordered tr-hover util-table-stack util-list-cards fees-beneficiaries">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Bénéficiaire").'</th>';
						$h .= '<th>'.s("Nature des sommes").'</th>';
						$h .= '<th class="text-end hide-sm-down">'.s("Écritures").'</th>';
						$h .= '<th class="text-end">'.s("Montant TTC (€)").'</th>';
						$h .= '<th>'.s("État").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				foreach($retained as $beneficiary) {
					$h .= $this->getBeneficiary($eStructure, $year, $beneficiary, $canWrite);
				}

				if($below !== []) {
					$h .= $this->getBelow($below, $threshold, $retained === []);
				}

			$h .= '</table>';

		}

		if($retained !== [] and $canWrite) {
			$h .= $this->getDeclare($eStructure, $year, $retained);
		}

		return $h;

	}

	/** Le geste du dépôt, ou ce qui manque pour le faire. */
	public function getDeclare(\structure\Structure $eStructure, int $year, array $retained): string {

		$h = '<div id="fees-declare">';

			if(array_any($retained, fn(array $beneficiary) => $beneficiary['isNatureMissing'])) {
				$h .= \main\DesignUi::getCallout('todo', s("Choisissez la nature des sommes de chaque bénéficiaire pour enregistrer la déclaration.").' <a href="'.self::url($eStructure, $year, 'check').'">'.s("Voir le contrôle").'</a>');
			} else {
				$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/fees/doDeclare', $eStructure).'" post-year="'.$year.'" class="btn btn-primary" data-confirm="'.s("Les montants de cette page seront enregistrés comme ceux que vous avez déclarés. Vous les avez bien reportés sur le site des impôts ?").'">'.s("J'ai déclaré sur le site des impôts").'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La ligne d'un bénéficiaire retenu, qui s'ouvre sur ses sommes par nature, ses écritures et la case DSN. Ses deux
	 * corps rendent leurs rangs à part : un geste fait dans la ligne remplace le contenu de l'un et l'autre, et la ligne
	 * garde son état ouvert, qui est sur le corps.
	 */
	private function getBeneficiary(\structure\Structure $eStructure, int $year, array $beneficiary, bool $canWrite): string {
		$id = $beneficiary['eThirdParty']['id'];

		$h = '<tbody id="fees-beneficiary-'.$id.'" class="tbody-group tbody-group-fold">'.$this->getBeneficiaryHead($beneficiary).'</tbody>';
		$h .= '<tbody id="fees-beneficiary-'.$id.'-detail" class="tbody-group-sub">'.$this->getBeneficiaryDetail($eStructure, $year, $beneficiary, $canWrite).'</tbody>';

		return $h;
	}

	public function getBeneficiaryHead(array $beneficiary): string {

		$eThirdParty = $beneficiary['eThirdParty'];
		$natures = AmountUi::p('nature')->values;

		$groupNatures = [];

		foreach(array_keys($beneficiary['groups']) as $group) {
			$nature = $beneficiary['declared'][$group]['nature'];
			if($nature !== NULL) {
				$groupNatures[$nature] = $natures[$nature];
			}
		}

		$h = '<tr>';
			$h .= '<td class="util-list-subject">';
				$h .= '<a class="tbody-group-toggle" '.attr('onclick', 'this.closest("tbody").classList.toggle("tbody-group-open")').'>';
					$h .= encode($eThirdParty['name']);
					$h .= \main\DesignUi::getFoldChevron();
				$h .= '</a>';
				if($eThirdParty['type'] !== NULL) {
					$h .= '<div class="util-annotation">'.\thirdParty\ThirdPartyUi::p('type')->values[$eThirdParty['type']].'</div>';
				}
			$h .= '</td>';
			$h .= '<td>'.($groupNatures === [] ? '<span class="color-muted">'.s("À choisir").'</span>' : implode(', ', $groupNatures)).'</td>';
			$h .= '<td class="text-end hide-sm-down">'.count($beneficiary['operations']).'</td>';
			$h .= '<td class="text-end t-highlight" data-label="'.s("Montant TTC (€)").'">'.\util\TextUi::number($beneficiary['declaredTotal'], 2).'</td>';
			$h .= '<td>'.$this->getBeneficiaryBadge($beneficiary).'</td>';
		$h .= '</tr>';

		return $h;

	}

	public function getBeneficiaryDetail(\structure\Structure $eStructure, int $year, array $beneficiary, bool $canWrite): string {

		$h = '';

		foreach($beneficiary['groups'] as $group => $computed) {

			$operations = array_filter($beneficiary['operations'], fn(array $operation) => $operation['group'] === $group);

			$h .= '<tr>';
				$h .= '<td colspan="2">';
					$h .= $this->getNatureField($eStructure, $year, $beneficiary, $group, $canWrite);
					$h .= '<div class="util-annotation">'.$this->getAccounts($operations).'</div>';
				$h .= '</td>';
				$h .= '<td class="hide-sm-down"></td>';
				$h .= '<td class="text-end">';
					$h .= $this->getAmountField($eStructure, $year, $beneficiary, $group, $computed, $canWrite);
				$h .= '</td>';
				$h .= '<td></td>';
			$h .= '</tr>';

			foreach($operations as $operation) {
				$h .= $this->getOperation($operation);
			}

		}

		if(array_any($beneficiary['operations'], fn(array $operation) => $operation['fromOpening'])) {
			$h .= '<tr>';
				$h .= '<td colspan="5">';
					$h .= \main\DesignUi::getCallout('info', s("Les écritures marquées « Réglée par un à-nouveau » sont comptées pour la part du règlement que l'à-nouveau leur attribue : il est imputé sur les factures les plus anciennes du bénéficiaire, et un avoir non lettré éteint d'abord les dettes de sa nature datées du même jour. Si le règlement portait sur une autre facture, déclarez un autre montant."), 'mb-0');
				$h .= '</td>';
			$h .= '</tr>';
		}

		$h .= '<tr>';
			$h .= '<td colspan="5">'.$this->getDsnField($eStructure, $year, $beneficiary, $canWrite).'</td>';
		$h .= '</tr>';


		return $h;

	}

	private function getBeneficiaryBadge(array $beneficiary): string {

		if($beneficiary['dsn']) {
			return '<span class="badge badge-neutral badge-dot">'.s("En DSN").'</span>';
		}

		if($beneficiary['isNatureMissing']) {
			return '<span class="badge badge-info badge-dot">'.s("Nature à choisir").'</span>';
		}

		if($beneficiary['missing'] !== []) {
			return '<span class="badge badge-info badge-dot">'.s("À compléter").'</span>';
		}

		return '<span class="badge badge-success badge-dot">'.s("Prête").'</span>';

	}

	/** Les comptes des écritures d'un groupe, chacun une fois. */
	private function getAccounts(array $operations): string {

		$accounts = array_values(array_unique(array_map(fn(array $operation) => $operation['eOperation']['accountLabel'], $operations)));

		return p("Compte {accounts}", "Comptes {accounts}", count($accounts), ['accounts' => implode(', ', array_map(encode(...), $accounts))]);

	}

	/**
	 * La nature d'un groupe, que la structure change d'un clic dans une bulle, comme une valeur de la fiche du tiers.
	 * La bulle poste la seule nature (`DeclarationLib::updateAmount()`).
	 */
	private function getNatureField(\structure\Structure $eStructure, int $year, array $beneficiary, string $group, bool $canWrite): string {

		$nature = $beneficiary['declared'][$group]['nature'];
		$label = ($nature === NULL) ? s("Nature à choisir") : AmountUi::p('nature')->values[$nature];

		if($canWrite === FALSE) {
			return '<b>'.$label.'</b>';
		}

		$h = '<div class="util-quick" data-dropdown="bottom-start"><b>'.$label.'</b></div>';
		$h .= '<div class="dropdown-list dropdown-list-minimalist util-quick-dropdown" data-dropdown-keep>';
			$h .= $this->getNatureForm($eStructure, $year, $beneficiary['eThirdParty'], $group, $nature);
		$h .= '</div>';

		return $h;

	}

	/** `$origin` dit à l'action où répondre : la ligne du bénéficiaire, ou le Contrôle, d'où la ligne choisie s'en va. */
	private function getNatureForm(\structure\Structure $eStructure, int $year, \thirdParty\ThirdParty $eThirdParty, string $group, ?string $nature, string $origin = 'beneficiaries'): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/fees/doUpdateAmount', $eStructure));
			$h .= $form->hidden('year', $year);
			$h .= $form->hidden('thirdParty', $eThirdParty);
			$h .= $form->hidden('computedGroup', $group);
			$h .= $form->hidden('property', 'nature');
			$h .= $form->hidden('origin', $origin);
			$h .= '<div class="util-quick-form">';
				$h .= '<h4>'.AmountUi::p('nature')->label.'</h4>';
				$h .= '<div>'.$form->radios('nature', AmountUi::p('nature')->values, $nature, ['required' => TRUE]).'</div>';
				$h .= $form->submit(s("Enregistrer"), ['class' => 'btn btn-outline-transparent']);
			$h .= '</div>';
		$h .= $form->close();

		return $h;

	}

	/**
	 * Le montant d'un groupe et « Déclarer un autre montant ». Un montant choisi montre le calculé dessous. Sur un compte
	 * sans nature proposée, le geste attend la nature (`Amount::nature.missing`).
	 */
	private function getAmountField(\structure\Structure $eStructure, int $year, array $beneficiary, string $group, float $computed, bool $canWrite): string {

		$declared = $beneficiary['declared'][$group]['amount'];
		$isChosen = ($declared !== $computed or ($beneficiary['cAmount']->offsetExists($group) and $beneficiary['cAmount'][$group]['amountDeclared'] !== NULL));

		$h = '<b>'.\util\TextUi::number($declared, 2).'</b>';

		if($isChosen) {
			$h .= '<div class="util-annotation">'.s("Calculé {value}", \util\TextUi::number($computed, 2)).'</div>';
		}

		if($canWrite === FALSE or $beneficiary['declared'][$group]['nature'] === NULL) {
			return $h;
		}

		$form = new \util\FormUi();

		$h .= '<div class="util-annotation">';
			$h .= '<a data-dropdown="bottom-end">'.s("Déclarer un autre montant").'</a>';
			$h .= '<div class="dropdown-list dropdown-list-minimalist util-quick-dropdown" data-dropdown-keep>';
				$h .= $form->openAjax(\structure\StructureUi::urlConnected('/fees/doUpdateAmount', $eStructure));
					$h .= $form->hidden('year', $year);
					$h .= $form->hidden('thirdParty', $beneficiary['eThirdParty']);
					$h .= $form->hidden('computedGroup', $group);
					$h .= $form->hidden('property', 'amountDeclared');
					$h .= '<div class="util-quick-form">';
						$h .= '<h4>'.AmountUi::p('amountDeclared')->label.'</h4>';
						$h .= '<div>'.$form->inputGroup($form->number('amountDeclared', $isChosen ? $declared : NULL, ['step' => 0.01, 'min' => 0, 'placeholder' => \util\TextUi::number($computed, 2)]).$form->unit('€')).'</div>';
						$h .= '<p class="util-annotation">'.s("Laissez vide pour déclarer le montant calculé.").'</p>';
						$h .= $form->submit(s("Enregistrer"), ['class' => 'btn btn-outline-transparent']);
					$h .= '</div>';
				$h .= $form->close();
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/** Une écriture du relevé, avec sa date, son libellé, sa part comptée et le lien vers l'écriture. */
	private function getOperation(array $operation): string {

		$eOperation = $operation['eOperation'];

		$h = '<tr class="fees-operation">';
			$h .= '<td>'.\util\DateUi::numeric($eOperation['date']).'</td>';
			$h .= '<td>';
				$h .= encode($eOperation['description']);
				if($operation['fromOpening']) {
					$h .= '<div class="util-annotation">'.s("Réglée par un à-nouveau").'</div>';
				}
				if($operation['assigned']) {
					$h .= '<div class="util-annotation">'.s("Écriture sans tiers, comptée pour ce bénéficiaire").'</div>';
				}
			$h .= '</td>';
			$h .= '<td class="hide-sm-down"></td>';
			$h .= '<td class="text-end">'.\util\TextUi::number($operation['amount'], 2).'</td>';
			$h .= '<td class="td-min-content"><a href="'.\journal\OperationUi::url($eOperation).'" class="btn btn-xs btn-outline-primary">'.s("Voir").'</a></td>';
		$h .= '</tr>';

		return $h;

	}

	private function getDsnField(\structure\Structure $eStructure, int $year, array $beneficiary, bool $canWrite): string {

		$label = s("Ces sommes sont déjà déclarées en DSN");

		if($canWrite === FALSE) {
			return $beneficiary['dsn'] ? $label : '';
		}

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/fees/doUpdateDsn', $eStructure));
			$h .= $form->hidden('year', $year);
			$h .= $form->hidden('thirdParty', $beneficiary['eThirdParty']);
			$h .= $form->checkbox('dsn', '1', [
				'checked' => $beneficiary['dsn'],
				'onchange' => 'this.form.requestSubmit()',
				'callbackLabel' => fn($input) => $input.' '.$label,
			]);
		$h .= $form->close();

		return $h;

	}

	/** Les bénéficiaires sous le seuil, repliés : une écriture rattachée au Contrôle peut en faire passer un au-delà. */
	private function getBelow(array $below, string $threshold, bool $open): string {

		$h = '<tbody class="tbody-group tbody-group-head tbody-group-fold'.($open ? ' tbody-group-open' : '').'">';
			$h .= '<tr class="tr-title">';
				$h .= '<td colspan="5">';
					$h .= '<a class="tbody-group-toggle" '.attr('onclick', 'this.closest("tbody").classList.toggle("tbody-group-open")').'>';
						$h .= s("Sous le seuil de {value}", $threshold).' '.\main\DesignUi::getCounter(count($below));
						$h .= \main\DesignUi::getFoldChevron();
					$h .= '</a>';
				$h .= '</td>';
			$h .= '</tr>';
		$h .= '</tbody>';

		$h .= '<tbody class="tbody-group-sub">';
			foreach($below as $beneficiary) {
				$h .= '<tr>';
					$h .= '<td>'.encode($beneficiary['eThirdParty']['name']).'</td>';
					$h .= '<td>'.implode(', ', array_map(fn(string $group) => $group === Amount::UNPROPOSED ? s("À choisir") : AmountUi::p('nature')->values[$group], array_keys($beneficiary['groups']))).'</td>';
					$h .= '<td class="text-end hide-sm-down">'.count($beneficiary['operations']).'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::number($beneficiary['total'], 2).'</td>';
					$h .= '<td></td>';
				$h .= '</tr>';
			}
		$h .= '</tbody>';

		return $h;

	}

	/**
	 * L'onglet des bénéficiaires d'une déclaration déposée : la photo du dépôt, sans geste, et « Corriger la déclaration »
	 * qui la rouvre. `$eHistory` est le dernier dépôt.
	 */
	public function getDeclared(\structure\Structure $eStructure, int $year, Declaration $eDeclaration, ?array $snapshot, History $eHistory): string {

		$h = '';

		if($eHistory->notEmpty()) {
			$h .= '<p>'.($eHistory['doneBy']->notEmpty()
				? s("Déclarée le {date} par {user}. Les montants sont ceux enregistrés ce jour-là.", ['date' => \util\DateUi::numeric($eHistory['doneAt'], \util\DateUi::DATE), 'user' => \user\UserUi::name($eHistory['doneBy'])])
				: s("Déclarée le {date}. Les montants sont ceux enregistrés ce jour-là.", ['date' => \util\DateUi::numeric($eHistory['doneAt'], \util\DateUi::DATE)])).'</p>';
		}

		$beneficiaries = ($snapshot === NULL) ? [] : $snapshot['beneficiaries'];

		if($beneficiaries === []) {
			$h .= '<div class="util-empty">'.s("Aucun bénéficiaire n'a été déclaré pour {value}.", $year).'</div>';
		} else {
			$h .= $this->getSnapshotTable($beneficiaries);
		}

		if($eStructure->canManageAccounting() and $eDeclaration->acceptReopen()) {
			$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/fees/doReopen', $eStructure).'" post-year="'.$year.'" class="btn btn-outline-primary" data-confirm="'.s("La déclaration repasse en brouillon pour être corrigée. Déposez ensuite la correction sur le site des impôts, puis enregistrez-la ici de nouveau.").'">'.s("Corriger la déclaration").'</a>';
		}

		return $h;

	}

	private function getSnapshotTable(array $beneficiaries): string {

		$natures = AmountUi::p('nature')->values;

		$h = '<table class="tr-even util-table-stack util-list-cards">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Bénéficiaire").'</th>';
					$h .= '<th>'.s("Nature des sommes").'</th>';
					$h .= '<th class="text-end">'.s("Montant TTC (€)").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';
				foreach($beneficiaries as $beneficiary) {

					$name = ($beneficiary['type'] === \thirdParty\ThirdParty::NATURAL and $beneficiary['lastName'] !== NULL)
						? trim($beneficiary['lastName'].' '.($beneficiary['firstNames'] ?? ''))
						: $beneficiary['legalName'];

					$first = TRUE;

					foreach($beneficiary['amounts'] as $nature => $amount) {
						$h .= '<tr>';
							$h .= '<td class="util-list-subject">';
								if($first) {
									$h .= encode($name);
									if($beneficiary['dsn']) {
										$h .= '<div class="util-annotation">'.s("Déjà déclaré en DSN").'</div>';
									}
								}
							$h .= '</td>';
							$h .= '<td>'.$natures[$nature].'</td>';
							$h .= '<td class="text-end t-highlight" data-label="'.s("Montant TTC (€)").'">';
								$h .= \util\TextUi::number($amount['declared'], 2);
								// Un montant corrigé à la main reste lisible comme tel dans le relevé déposé
								if(round($amount['declared'], 2) !== round($amount['computed'], 2)) {
									$h .= '<div class="util-annotation">'.s("Montant calculé {value}", \util\TextUi::number($amount['computed'], 2)).'</div>';
								}
							$h .= '</td>';
						$h .= '</tr>';
						$first = FALSE;
					}

				}
			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * L'onglet Contrôle, en tableau groupé et repliable : d'abord les groupes qui attendent un geste, puis ceux qui se
	 * lisent, chacun avec la phrase qui dit pourquoi ses sommes sont hors du relevé.
	 *
	 * @param array $updatable [id de l'écriture => bool], `BeneficiaryLib::getUpdatable()`
	 * @param array $balanceLinks [id de l'écriture => adresse des comptes de tiers], pour les factures à dater
	 */
	public function getCheck(\structure\Structure $eStructure, int $year, Declaration $eDeclaration, array $report, array $updatable, array $balanceLinks, \Collection $cThirdParty): string {

		$canWrite = $eStructure->canManageAccounting();
		$isDraft = $eDeclaration->acceptUpdate();
		$retained = array_filter($report['beneficiaries'], fn(array $beneficiary) => $beneficiary['isRetained']);
		$threshold = \util\TextUi::money(FeesSetting::THRESHOLD, precision: 0);
		// Un tiers des groupes en lecture est un bénéficiaire du relevé, sinon getOtherThirdParties() l'a chargé
		$name = fn(int $thirdParty) => encode(isset($report['beneficiaries'][$thirdParty]) ? $report['beneficiaries'][$thirdParty]['eThirdParty']['name'] : $cThirdParty[$thirdParty]['name']);

		$groups = [];

		// Les écritures sans tiers
		$rows = [];
		foreach($report['withoutThirdParty']['operations'] as $operation) {
			$eOperation = $operation['eOperation'];
			$isUpdatable = $updatable[$eOperation['id']];
			// Une écriture qui ne se modifie plus garde son absence de tiers dans la comptabilité, et la déclaration la
			// compte pour le bénéficiaire que la structure choisit
			$action = match($isUpdatable) {
				TRUE => '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:updatePropertyCollection', $eStructure).'&ids[]='.$eOperation['id'].'&property[]=thirdParty" class="btn btn-xs btn-outline-primary">'.s("Rattacher").'</a>',
				FALSE => $isDraft ? '<a href="'.AssignmentUi::url($eStructure, $year, $eOperation).'" class="btn btn-xs btn-outline-primary">'.s("Compter pour un bénéficiaire").'</a>' : '',
			};
			$rows[] = $this->getCheckRow(
				encode($eOperation['description']),
				\util\DateUi::numeric($eOperation['date']).' · '.s("Compte {value}", encode($eOperation['accountLabel'])).($isUpdatable ? '' : ' · '.s("ne peut plus être modifiée")),
				$operation['amount'],
				$canWrite ? $action : ''
			);
		}
		$groups[] = [s("Écritures d'honoraires sans bénéficiaire"), $rows, s("Rattachez chacune à son bénéficiaire pour savoir s'il dépasse {value}. Une écriture d'un exercice clos ou déjà validée ne peut plus être rattachée : comptez-la pour son bénéficiaire, elle reste sans tiers dans la comptabilité.", $threshold), ''];

		// Les factures sans date de règlement
		$rows = [];
		foreach($report['unpaid'] as $operation) {
			$eOperation = $operation['eOperation'];
			$link = $balanceLinks[$eOperation['id']] ?? NULL;
			$rows[] = $this->getCheckRow(
				encode($eOperation['description']),
				\util\DateUi::numeric($eOperation['date']).($eOperation['thirdParty']->empty() ? '' : ' · '.encode($eOperation['thirdParty']['name'])),
				$operation['amount'],
				($link !== NULL and $canWrite) ? '<a href="'.$link.'" class="btn btn-xs btn-outline-primary">'.s("Dater le règlement").'</a>' : ''
			);
		}
		$groups[] = [s("Factures d'honoraires sans date de règlement"), $rows, s("Une facture non réglée au 31 décembre ne compte pas dans l'année. Lettrez-la avec son règlement s'il a eu lieu en {value}.", $year), ''];

		// Les fiches à compléter
		$rows = [];
		$labels = [
			'type' => \thirdParty\ThirdPartyUi::p('type')->label,
			'lastName' => \thirdParty\ThirdPartyUi::p('lastName')->label,
			'firstNames' => \thirdParty\ThirdPartyUi::p('firstNames')->label,
			'legalStreet1' => s("Adresse"),
			'legalPostcode' => s("Code postal"),
			'legalCity' => s("Commune"),
			'legalCityCode' => \thirdParty\ThirdPartyUi::p('legalCityCode')->label,
		];
		$hasSiren = FALSE;
		foreach($retained as $beneficiary) {
			if($beneficiary['missing'] === []) {
				continue;
			}
			$eThirdParty = $beneficiary['eThirdParty'];
			$hasSiren = ($hasSiren or $eThirdParty['siren'] !== NULL);
			$rows[] = $this->getCheckRow(
				encode($eThirdParty['name']),
				implode(' · ', array_map(fn(string $property) => $labels[$property], $beneficiary['missing'])).($eThirdParty['siren'] === NULL ? ' · '.s("sans SIREN") : ''),
				$beneficiary['declaredTotal'],
				$canWrite ? '<a href="'.\thirdParty\ThirdPartyUi::urlUpdate($eThirdParty).'" class="btn btn-xs btn-outline-primary">'.s("Compléter la fiche").'</a>' : ''
			);
		}
		$directory = ($canWrite and $isDraft and $hasSiren)
			? '<a data-ajax="'.\structure\StructureUi::urlConnected('/fees/doCompleteFromDirectory', $eStructure).'" post-year="'.$year.'" class="btn btn-xs btn-outline-primary">'.s("Chercher dans l'annuaire").'</a>'
			: '';
		$groups[] = [s("Bénéficiaires à compléter"), $rows, s("La déclaration demande la nature du bénéficiaire, son nom et ses prénoms pour une personne physique, son adresse et, en France, le code INSEE de sa commune."), $directory];

		// Les natures à choisir
		$rows = [];
		foreach($retained as $beneficiary) {
			if($beneficiary['isNatureMissing'] === FALSE) {
				continue;
			}
			$operations = array_filter($beneficiary['operations'], fn(array $operation) => $operation['group'] === Amount::UNPROPOSED);
			$rows[] = $this->getCheckRow(
				encode($beneficiary['eThirdParty']['name']),
				$this->getAccounts($operations),
				$beneficiary['groups'][Amount::UNPROPOSED],
				($canWrite and $isDraft) ? $this->getChooseNature($eStructure, $year, $beneficiary['eThirdParty']) : ''
			);
		}
		$groups[] = [s("Nature à choisir"), $rows, s("Ces comptes ne disent pas la nature des sommes versées. Choisissez-la pour enregistrer la déclaration."), ''];

		$hasAction = array_any($groups, fn(array $group) => $group[1] !== []);

		// Ce qui se lit sans geste, et les écritures déjà comptées pour un bénéficiaire, dont le seul geste est de revenir
		$reads = [];

		$rows = [];
		foreach($report['assigned'] as $operation) {
			$eOperation = $operation['eOperation'];
			$rows[] = $this->getCheckRow(
				encode($eOperation['description']),
				\util\DateUi::numeric($eOperation['date']).' · '.s("Compte {value}", encode($eOperation['accountLabel'])).' · '.s("comptée pour {value}", encode($operation['eThirdParty']['name'])),
				$operation['amount'],
				($canWrite and $isDraft) ? '<a data-ajax="'.\structure\StructureUi::urlConnected('/fees/doUnassign', $eStructure).'" post-year="'.$year.'" post-operation="'.$eOperation['id'].'" class="btn btn-xs btn-outline-primary">'.s("Retirer").'</a>' : ''
			);
		}
		$reads[] = [s("Écritures sans tiers comptées pour un bénéficiaire"), $rows, s("Ces écritures ne peuvent plus être modifiées et restent sans tiers dans la comptabilité. La déclaration compte chacune pour le bénéficiaire choisi."), ''];

		$rows = [];
		foreach($report['openingWithoutPrevious'] as $line) {
			$rows[] = $this->getCheckRow($name($line['thirdParty']), '', $line['amount'], '');
		}
		$reads[] = [s("Règlements de dettes antérieures à la comptabilité"), $rows, s("Ces sommes réglées en {year} éteignent des dettes reprises en à-nouveaux, d'un exercice tenu hors de Ouvretaferme. Elles ne sont pas comptées : ajoutez-les par « Déclarer un autre montant » si elles rémunèrent des honoraires.", ['year' => $year]), ''];

		$rows = [];
		foreach($report['openingUnallocated'] as $line) {
			$rows[] = $this->getCheckRow($name($line['thirdParty']), '', $line['amount'], '');
		}
		$reads[] = [s("Règlements d'à-nouveaux sans facture retrouvée"), $rows, s("Cette part des règlements d'à-nouveaux dépasse les factures de l'exercice précédent restées dues. Elle n'est pas comptée."), ''];

		$rows = [];
		foreach($report['creditNoteOtherNature'] as $line) {
			$rows[] = $this->getCheckRow($name($line['thirdParty']), '', $line['amount'], '');
		}
		$reads[] = [s("Avoirs déduits d'une dette d'une autre nature"), $rows, s("Un avoir non lettré resté ouvert dans un à-nouveau est imputé sur les dettes les plus anciennes du tiers, même d'une autre nature que la sienne. Le montant d'honoraires de l'année n'en est pas diminué. Si l'avoir portait sur une facture d'honoraires, déclarez un autre montant."), ''];

		$rows = [];
		foreach($report['openFromAccrual'] as $operation) {
			$eOperation = $operation['eOperation'];
			$rows[] = $this->getCheckRow(encode($eOperation['description']), \util\DateUi::numeric($eOperation['date']).($eOperation['thirdParty']->empty() ? '' : ' · '.encode($eOperation['thirdParty']['name'])), $operation['amount'], '');
		}
		$reads[] = [s("Factures restées dues à la clôture d'un exercice à l'engagement"), $rows, s("L'exercice suivant est tenu en trésorerie, et aucune écriture ne date leur règlement. Elles ne sont pas comptées : si elles ont été réglées en {year}, ajoutez-les par « Déclarer un autre montant ».", ['year' => $year]), ''];

		$rows = [];
		foreach($report['paymentProvider']['operations'] as $operation) {
			$eOperation = $operation['eOperation'];
			$rows[] = $this->getCheckRow(encode($eOperation['thirdParty']['name']), \util\DateUi::numeric($eOperation['date']).' · '.encode($eOperation['description']), $operation['amount'], '');
		}
		$reads[] = [s("Commissions des prestataires de paiement"), $rows, s("Ces commissions retenues sur vos encaissements sont montrées à part, sans être comptées avec un bénéficiaire. Demandez à votre service des impôts des entreprises si elles font partie de celles à déclarer."), ''];

		$rows = [];
		foreach($report['deeds']['operations'] as $operation) {
			$eOperation = $operation['eOperation'];
			$rows[] = $this->getCheckRow(encode($eOperation['description']), \util\DateUi::numeric($eOperation['date']).($eOperation['thirdParty']->empty() ? '' : ' · '.encode($eOperation['thirdParty']['name'])), $operation['amount'], '');
		}
		$reads[] = [s("Frais d'actes et de contentieux"), $rows, s("Déclarez les honoraires d'un avocat ou d'un expert. Vous pouvez ne pas déclarer ceux d'un notaire ou d'un huissier fixés au tarif réglementaire pour les actes portés à son répertoire, et les frais qu'il a payés pour votre compte, comme l'enregistrement d'un acte, ne sont pas à déclarer. Ces écritures ne sont pas comptées : ajoutez celles à déclarer par « Déclarer un autre montant »."), ''];

		$hasRead = array_any($reads, fn(array $group) => $group[1] !== []);

		if($hasAction === FALSE and $hasRead === FALSE) {
			return '<div class="util-empty">'.s("Rien à corriger.").'</div>';
		}

		$h = '';

		if($hasAction === FALSE) {
			$h .= '<div class="util-empty">'.s("Rien à corriger.").'</div>';
		}

		$h .= '<table class="tr-even tr-hover util-table-stack util-list-cards">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Écriture ou bénéficiaire").'</th>';
					$h .= '<th class="text-end">'.s("Montant TTC (€)").'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach(array_merge($groups, $reads) as [$title, $rows, $lead, $action]) {

				if($rows === []) {
					continue;
				}

				// Un groupe court s'ouvre, comme les piles des cahiers de caisse
				$h .= '<tbody class="tbody-group tbody-group-head tbody-group-fold'.(count($rows) < \cash\CashSetting::SUMMARY_OPEN_LIMIT ? ' tbody-group-open' : '').'">';
					$h .= '<tr class="tr-title">';
						$h .= '<td colspan="'.($action === '' ? 3 : 2).'">';
							$h .= '<a class="tbody-group-toggle" '.attr('onclick', 'this.closest("tbody").classList.toggle("tbody-group-open")').'>';
								$h .= encode($title).' '.\main\DesignUi::getCounter(count($rows));
								$h .= \main\DesignUi::getFoldChevron();
							$h .= '</a>';
							$h .= '<div class="util-annotation">'.$lead.'</div>';
						$h .= '</td>';
						if($action !== '') {
							$h .= '<td class="text-center td-min-content">'.$action.'</td>';
						}
					$h .= '</tr>';
				$h .= '</tbody>';

				$h .= '<tbody class="tbody-group-sub">'.implode('', $rows).'</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	private function getCheckRow(string $label, string $annotation, float $amount, string $action): string {

		$h = '<tr>';
			$h .= '<td class="util-list-subject">'.$label.($annotation === '' ? '' : '<div class="util-annotation">'.$annotation.'</div>').'</td>';
			$h .= '<td class="text-end t-highlight" data-label="'.s("Montant TTC (€)").'">'.\util\TextUi::number($amount, 2).'</td>';
			$h .= '<td class="text-center td-min-content util-table-stack-action">'.$action.'</td>';
		$h .= '</tr>';

		return $h;

	}

	/** « Choisir la nature » au Contrôle : la même bulle que sur la ligne du bénéficiaire, aucune nature cochée. */
	private function getChooseNature(\structure\Structure $eStructure, int $year, \thirdParty\ThirdParty $eThirdParty): string {

		$h = '<a class="btn btn-xs btn-outline-primary" data-dropdown="bottom-end">'.s("Choisir la nature").'</a>';
		$h .= '<div class="dropdown-list dropdown-list-minimalist util-quick-dropdown text-start" data-dropdown-keep>';
			$h .= $this->getNatureForm($eStructure, $year, $eThirdParty, Amount::UNPROPOSED, NULL, 'check');
		$h .= '</div>';

		return $h;

	}

	/** L'onglet Historique : chaque dépôt et chaque réouverture, avec qui l'a fait. */
	public function getHistory(\Collection $cHistory, array $totals): string {

		if($cHistory->empty()) {
			return '<div class="util-empty">'.s("Cette déclaration n'a encore été ni déclarée ni rouverte.").'</div>';
		}

		$h = '<table class="tr-even util-table-stack util-list-cards">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Action").'</th>';
					$h .= '<th>'.s("Par").'</th>';
					$h .= '<th class="text-end">'.s("Bénéficiaires").'</th>';
					$h .= '<th class="text-end">'.s("Total déclaré (€)").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';
				foreach($cHistory as $eHistory) {

					$h .= '<tr>';
						$h .= '<td>'.\util\DateUi::numeric($eHistory['doneAt']).'</td>';
						$h .= '<td class="util-list-subject">'.HistoryUi::p('action')->values[$eHistory['action']].'</td>';
						$h .= '<td>'.($eHistory['doneBy']->empty() ? \util\TextUi::none() : \user\UserUi::name($eHistory['doneBy'])).'</td>';
						$h .= '<td class="text-end" data-label="'.s("Bénéficiaires").'">'.($eHistory['snapshot'] === NULL ? '' : count($eHistory['snapshot']['beneficiaries'])).'</td>';
						$h .= '<td class="text-end" data-label="'.s("Total déclaré (€)").'">'.($totals[$eHistory['id']] === NULL ? '' : \util\TextUi::number($totals[$eHistory['id']], 2)).'</td>';
					$h .= '</tr>';

				}
			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

}
?>
