<?php
namespace taxReturn;

class DepositUi {

	public static function url(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Deposit $eDeposit): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).'?deposit='.$eDeposit['id'];
	}

	public static function urlCreate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':createDeposit';
	}

	public static function urlUpdate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Deposit $eDeposit): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':updateDeposit?id='.$eDeposit['id'];
	}

	public static function urlDo(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $action): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':'.$action;
	}

	/**
	 * Une liasse envoyée aux impôts n'est déposée qu'une fois acceptée : jusque-là, son badge dit l'envoi, puis le refus
	 * (`$getDepositShown` y pose l'envoi de la liasse en vigueur).
	 */
	public function getStateBadge(\financialYear\FinancialYear $eFinancialYear, Deposit $eDepositShown, \Collection $cDeposit): ?array {

		if($eDepositShown->notEmpty()) {

			$date = \util\DateUi::numeric($eDepositShown['depositedOn']);

			if($eDepositShown['hasTransmissionPending']) {
				return [s("Envoyée le {value}, en attente des impôts", \util\DateUi::numeric($eDepositShown['transmissionSentAt'], \util\DateUi::DATE)), 'badge-info'];
			} else if($eDepositShown['isSentTransmissionRejected']) {
				return [s("Refusée par les impôts le {value}", \util\DateUi::numeric($eDepositShown['transmissionAnsweredAt'], \util\DateUi::DATE)), 'badge-danger'];
			} else if($eDepositShown->isWithdrawn() === FALSE) {
				return [s("Déposée le {value}", $date), 'badge-success'];
			} else if($cDeposit[$eDepositShown['id']]['eDepositNext']->notEmpty()) {
				return [s("Déposée le {value}, remplacée", $date), 'badge-off'];
			} else {
				return [s("Déposée le {value}, revenue au brouillon", $date), 'badge-off'];
			}

		} else if($eFinancialYear->isClosed() === FALSE) {
			return [s("Provisoire"), 'badge-primary'];
		} else if($cDeposit->notEmpty()) {
			return [s("Brouillon"), 'badge-primary'];
		} else {
			return NULL;
		}

	}

	public function getState(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Deposit $eDepositShown, \Collection $cDeposit): string {

		$state = $this->getStateBadge($eFinancialYear, $eDepositShown, $cDeposit);

		if($state === NULL) {
			return '';
		}

		[$label, $color] = $state;

		$isCorrectable = (
			$eDepositShown->notEmpty() and
			$eDepositShown->assertUpdate()
		);

		$isWithdrawable = (
			$eDepositShown->notEmpty() and
			$eDepositShown->assertWithdraw()
		);

		if(
			$cDeposit->empty() and
			$isCorrectable === FALSE
		) {
			return '<span class="btn btn-badge btn-sm btn-readonly badge '.$color.' badge-dot">'.$label.'</span>';
		}

		$h = '<a class="btn btn-badge btn-sm badge '.$color.' badge-dot dropdown-toggle" data-dropdown="bottom-start">'.$label.'</a>';
		$h .= '<div class="dropdown-list">';

			$h .= '<div class="dropdown-subtitle">'.s("Dépôts de l'exercice {value}", $eFinancialYear->getLabel()).'</div>';

			foreach($cDeposit as $eDeposit) {

				$date = \util\DateUi::numeric($eDeposit['depositedOn']);
				$isSelected = ($eDepositShown->notEmpty() and $eDeposit->is($eDepositShown));

				$h .= '<a href="'.self::url($eStructure, $eFinancialYear, $eDeposit).'" class="dropdown-item'.($isSelected ? ' selected' : '').'">';
					$h .= $eDeposit['isRectification'] ? s("Rectificative du {value}", $date) : s("Dépôt du {value}", $date);
				$h .= '</a>';

			}

			if($isCorrectable) {
				$h .= '<div class="dropdown-divider"></div>';
				$h .= '<a href="'.self::urlUpdate($eStructure, $eFinancialYear, $eDepositShown).'" class="dropdown-item">'.s("Corriger la date du dépôt").'</a>';
			}

			if($isWithdrawable) {
				$h .= '<div class="dropdown-divider"></div>';
				$h .= '<a data-ajax="'.self::urlDo($eStructure, $eFinancialYear, 'doWithdrawDeposit').'" post-id="'.$eDepositShown['id'].'" data-confirm="'.s("Revenir au brouillon ? La liasse suivra de nouveau votre comptabilité, et ce dépôt restera lisible dans l'historique.").'" class="dropdown-item">'.s("Revenir au brouillon").'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les gestes de dépôt en tête de la liasse. En Pilotage, une liasse qui peut partir aux impôts en fait le geste plein,
	 * « Marquer déposée » restant à côté (R-91) ; après un refus, elle se renvoie ; partie, elle se suit.
	 *
	 * @param Deposit $eDepositSend L'envoi que la liasse ferait (`DepositLib::getSend()`), vide pour un formulaire qui ne part pas
	 */
	public function getCreate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Deposit $eDepositShown, Deposit $eDepositSend = new Deposit()): string {

		$isShownCurrent = ($eDepositSend->notEmpty() and ($eDepositShown->empty() or $eDepositShown->is($eDepositSend['eDepositCurrent'])));

		$urlSend = \company\TeletransmissionUi::urlTaxReturnSend($eStructure, $eFinancialYear);

		if($urlSend !== NULL and $isShownCurrent and $eDepositSend->assertSend()) {

			$label = $eDepositSend['isTransmissionRejected'] ? s("Renvoyer aux impôts") : s("Envoyer aux impôts");

			// L'envoi, geste principal, ferme la rangée à droite
			$h = '';

			if($eDepositShown->empty()) {
				$h .= '<a href="'.self::urlCreate($eStructure, $eFinancialYear).'" class="btn btn-outline-primary">'.\main\DesignUi::getActionLabel('send-check', s("Marquer déposée")).'</a> ';
			}

			$h .= '<a href="'.$urlSend.'" class="btn btn-primary">'.\main\DesignUi::getActionLabel('send', $label).'</a>';

			return $h;

		}

		if($urlSend !== NULL and $isShownCurrent and $eDepositSend['hasTransmissionPending']) {
			return '<a href="'.$urlSend.'" class="btn btn-outline-primary">'.\main\DesignUi::getActionLabel('send', s("Suivre l'envoi")).'</a>';
		}

		if(
			$eDepositShown->notEmpty() or
			new Deposit(['financialYear' => $eFinancialYear])->assertCreate() === FALSE
		) {
			return '';
		}

		return \main\DesignUi::getActionButton(s("Marquer déposée"), 'send-check', ['href' => self::urlCreate($eStructure, $eFinancialYear)]);

	}

	public function getWithdrawn(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Deposit $eDepositShown, \Collection $cDeposit): string {

		if(
			$eDepositShown->empty() or
			$eDepositShown->isWithdrawn() === FALSE
		) {
			return '';
		}

		$h = '<p class="mb-0">';

			$eDepositNext = $cDeposit[$eDepositShown['id']]['eDepositNext'];

			if($eDepositNext->notEmpty()) {

				$h .= s("Ce dépôt a été remplacé par la rectificative du {value}.", \util\DateUi::numeric($eDepositNext['depositedOn'])).' ';
				$h .= '<a href="'.self::url($eStructure, $eFinancialYear, $eDepositNext).'">'.s("Afficher la rectificative").'</a>';

			} else {

				$h .= s("La liasse est revenue au brouillon après ce dépôt.").' ';
				$h .= '<a href="'.TaxReturnUi::url($eStructure, $eFinancialYear).'">'.s("Afficher le brouillon").'</a>';

			}

		$h .= '</p>';

		return \main\DesignUi::getAccentCard('info', NULL, NULL, $h);

	}

	public function getChanges(\financialYear\FinancialYear $eFinancialYear, Deposit $eDepositShown): string {

		$lines = $this->getChangeLines($eDepositShown['changes'], $eDepositShown->getForm());

		if($lines === []) {
			return '';
		}

		$h = '';

		// Le dernier exercice au réel est civil (TaxSystemChangeLib::isLastReal()), le suivant porte l'année d'après
		if($eDepositShown['isLastRealChange']) {
			$title = s("Votre passage au micro-BA en {next} change la liasse déposée le {date}", ['next' => (int)mb_substr($eFinancialYear['endDate'], 0, 4) + 1, 'date' => \util\DateUi::numeric($eDepositShown['depositedOn'])]);
			$h .= '<p>'.p("{year} est la dernière année imposée au réel, et {value} case de sa liasse ne correspond plus au dépôt.", "{year} est la dernière année imposée au réel, et {value} cases de sa liasse ne correspondent plus au dépôt.", count($lines), ['year' => (int)mb_substr($eFinancialYear['endDate'], 0, 4)]).'</p>';
		} else {
			$title = s("Vos écritures ont changé depuis le dépôt du {value}", \util\DateUi::numeric($eDepositShown['depositedOn']));
			$h .= '<p>'.p("{value} case de cette liasse ne correspond plus à votre comptabilité.", "{value} cases de cette liasse ne correspondent plus à votre comptabilité.", count($lines)).'</p>';
		}

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Case").'</th>';
					$h .= '<th class="text-end">'.s("Déposée").'</th>';
					$h .= '<th class="text-end">'.s("Aujourd'hui").'</th>';
					$h .= '<th class="text-end">'.s("Écart").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($lines as ['label' => $label, 'where' => $where, 'change' => $change]) {

					$difference = $change['today'] - $change['deposited'];

					$h .= '<tr>';
						$h .= '<td>';
							$h .= $label;
							$h .= '<div class="util-annotation">'.$where.'</div>';
						$h .= '</td>';
						$h .= '<td class="text-end">'.$this->getSigned($change['deposited']).'</td>';
						$h .= '<td class="text-end">'.$this->getSigned($change['today']).'</td>';
						$h .= '<td class="text-end">'.($difference > 0 ? '+' : '-').\util\TextUi::number(abs($difference), 0).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		if($eDepositShown->assertUpdate()) {
			$h .= '<p class="mb-0">'.s("La liasse déposée ne change pas. Pour déclarer ces écarts, revenez au brouillon puis déposez une rectificative.").'</p>';
		} else {
			$h .= '<p class="mb-0">'.s("La liasse déposée ne change pas.").'</p>';
		}

		return \main\DesignUi::getAccentCard('warning', NULL, $title, $h);

	}

	/**
	 * Une ligne par case et par colonne d'annexe qui a changé. La 2033 ne compare de ses annexes que les provisions et
	 * l'excédent d'amortissement du 2033-D (TaxReturnLib::getChanges2033()), la 2143 que le 2152 et le cadre C du
	 * 2143-SD (TaxReturnLib::getChanges2143()).
	 */
	protected function getChangeLines(array $changes, string $form): array {

		$uiControl = $this->getControlUi($form);
		$uiProvision = new ProvisionUi();
		$categoryLabels = match($form) {
			TaxReturnLib::FORM_2139 => $uiProvision->getCategoryLabels(),
			TaxReturnLib::FORM_2065_2033 => new Form2033Ui()->getCategoryLabels(),
			TaxReturnLib::FORM_2143 => [],
		};
		$uiForm2143 = new Form2143Ui();
		$disposalLineLabels = $uiForm2143->getDisposalLinesLabels();
		$lines = [];

		foreach($changes['cases'] as $code => $change) {
			$lines[] = [
				'label' => $uiControl->getCaseLabel($code, NULL),
				'where' => $uiControl->getCaseWhere($code, NULL),
				'change' => $change,
			];
		}

		foreach(['fixedAssets', 'disposals', 'shares', 'provisions', 'excess'] as $section) {

			foreach($changes[$section] as $row => ['name' => $name, 'cases' => $cases]) {

				$row = (string)$row;

				if($row === 'total' and $section === 'disposals' and $form === TaxReturnLib::FORM_2143) {
					$rowLabel = $uiForm2143->getDisposalNetLabel();
				} else if($row === 'total') {
					$rowLabel = s("Total");
				} else if($section === 'provisions') {
					$rowLabel = $uiProvision->getLabel($row);
				} else if($section === 'excess') {
					$rowLabel = $categoryLabels[$row];
				} else if(str_starts_with($row, 'line-')) {
					$rowLabel = $disposalLineLabels[(int)substr($row, strlen('line-'))];
				} else {
					$rowLabel = encode($name);
				}

				foreach($cases as $column => $change) {
					$lines[] = [
						'label' => s("{row}, {column}", ['row' => $rowLabel, 'column' => $this->getColumnLabel($form, $section, (string)$column)]),
						'where' => match($form) {
							TaxReturnLib::FORM_2139 => match($section) {
								'fixedAssets' => s("2139-Bis, cadre D, colonne {value}", $column),
								'disposals' => s("2139-Bis, cadre E, colonne {value}", $column),
								'provisions' => s("2139-E, cadre A"),
								'excess' => s("2139-E, cadre B"),
								'shares' => s("2139-Ter, cadre F"),
							},
							TaxReturnLib::FORM_2065_2033 => s("2033-D, cadre I"),
							TaxReturnLib::FORM_2143 => match($section) {
								'disposals' => $this->getDisposalWhere2143($row, (string)$column),
								'shares' => s("2143-SD, cadre C"),
							},
						},
						'change' => $change,
					];
				}

			}

		}

		return $lines;

	}

	/**
	 * Une cession est une ligne sans numéro des autres immobilisations, une ligne des autres éléments a le sien, et la
	 * ligne 22 porte les nettes.
	 */
	protected function getDisposalWhere2143(string $row, string $column): string {

		if($row === 'total') {
			return s("2152, ligne 22, colonne {column}", ['column' => $column]);
		}

		if(str_starts_with($row, 'line-')) {
			return s("2152, ligne {line}, colonne {column}", ['line' => substr($row, strlen('line-')), 'column' => $column]);
		}

		return s("2152, autres immobilisations, colonne {column}", ['column' => $column]);

	}

	protected function getColumnLabel(string $form, string $section, string $column): string {

		if($section === 'shares') {
			return lcfirst(new ShareUi()->getLabel($column));
		}

		if(
			$form === TaxReturnLib::FORM_2143 and
			$section === 'disposals'
		) {
			return match($column) {
				'2' => s("valeur d'origine"),
				'4' => s("amortissements pratiqués en franchise d'impôt"),
				'6' => s("valeur résiduelle"),
				'9' => s("prix de vente"),
				'10' => s("montant global de la plus-value ou de la moins-value"),
				'11' => s("court terme"),
				'12' => s("long terme"),
			};
		}

		return match($section) {
			'fixedAssets' => match($column) {
				'3', '5' => s("valeur d'origine"),
				'7' => s("amortissements antérieurs"),
				'8' => s("amortissements de l'exercice"),
			},
			'disposals' => match($column) {
				'11' => s("prix de cession"),
				'12' => s("plus-value à court terme"),
				'13' => s("plus-value à long terme"),
				'14' => s("moins-value à court terme"),
				'15' => s("moins-value à long terme"),
			},
			'provisions' => match($column) {
				'start' => s("montant au début de l'exercice"),
				'dotation' => s("dotations de l'exercice"),
				'recovery' => s("reprises de l'exercice"),
				'end' => s("montant à la fin de l'exercice"),
			},
			'excess' => match($column) {
				'dotation' => s("dotations"),
				'recovery' => s("reprises"),
			},
		};

	}

	protected function getControlUi(string $form): ControlUi {

		return match($form) {
			TaxReturnLib::FORM_2139 => new ControlUi(),
			TaxReturnLib::FORM_2065_2033 => new Form2033ControlUi(),
			TaxReturnLib::FORM_2143 => new Form2143ControlUi(),
		};

	}

	protected function getSigned(int $value): string {
		return ($value < 0 ? '-' : '').\util\TextUi::number(abs($value), 0);
	}

	public function create(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Deposit $eDeposit, array $controls, array $descriptions): \Panel {

		$uiControl = $this->getControlUi($eDeposit->getForm());

		$blocking = array_values(array_filter($controls, fn($control) => $control['level'] === ControlLib::BLOCKING));
		$alerts = array_values(array_filter($controls, fn($control) => ($control['level'] === ControlLib::ALERT and $control['code'] !== 'toFill')));
		$toFill = array_values(array_filter($controls, fn($control) => $control['code'] === 'toFill'));

		if($blocking !== []) {

			$h = \main\DesignUi::getAccentCard('danger', NULL, p("{value} contrôle bloque le dépôt", "{value} contrôles bloquent le dépôt", count($blocking)), $uiControl->getSummary($eStructure, $eFinancialYear, $blocking, $descriptions), margin: '');

			return new \Panel(
				id: 'panel-tax-return-deposit',
				title: s("Marquer la liasse déposée"),
				body: $h
			);

		}

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(self::urlDo($eStructure, $eFinancialYear, 'doCreateDeposit'), [
			'id' => 'tax-return-deposit-form',
			'class' => 'panel-dialog form-columns form-columns-33 form-columns-xs',
		]);

		$h = $form->dynamicGroup($eDeposit, 'depositedOn*');

		// Une alerte dit un risque à lire, une case vide un geste à faire : deux teintes, donc deux cartes.
		if($alerts !== []) {

			$h .= \main\DesignUi::getAccentCard('warning', NULL, p("{value} alerte à lire avant le dépôt", "{value} alertes à lire avant le dépôt", count($alerts)), $uiControl->getSummary($eStructure, $eFinancialYear, $alerts, $descriptions), margin: 'mt-1 mb-2');

		}

		if($toFill !== []) {

			$h .= \main\DesignUi::getAccentCard('todo', NULL, p("{value} case à renseigner", "{value} cases à renseigner", count($toFill)), '', margin: 'mt-1 mb-2');

		}

		if(
			$alerts !== [] or
			$toFill !== []
		) {

			$h .= $form->checkbox('isConfirmed', attributes: [
				'callbackLabel' => fn($input) => $input.' '.((count($alerts) + ($toFill !== [] ? 1 : 0)) > 1 ? s("Je confirme ces alertes") : s("Je confirme cette alerte")),
				'callbackFieldAttributes' => ['class' => 'mb-2'],
			]);

		}

		$h .= \main\DesignUi::getWeigh(
			'info',
			'send-check',
			s("Enregistrer la liasse comme déposée sur le site des impôts"),
			NULL,
			[
				['icon' => 'camera', 'text' => match($eDeposit->getForm()) {
					TaxReturnLib::FORM_2139 => s("<b>La liasse est gardée telle qu'elle s'affiche</b>, chaque case, les associés et les alertes, et ne suit plus votre comptabilité."),
					TaxReturnLib::FORM_2065_2033, TaxReturnLib::FORM_2143 => s("<b>La liasse est gardée telle qu'elle s'affiche</b>, chaque case et les alertes, et ne suit plus votre comptabilité."),
				}],
				['icon' => 'arrow-left-right', 'text' => s("<b>Une écriture modifiée ensuite</b> sera signalée case par case, sans rien changer à la liasse déposée.")],
			],
			[
				s("Vos écritures restent modifiables."),
			],
			TRUE
		);

		$h .= $form->group(content: $form->submit(s("Marquer déposée")));

		return new \Panel(
			id: 'panel-tax-return-deposit',
			title: s("Marquer la liasse déposée"),
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h
		);

	}

	public function update(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Deposit $eDeposit): \Panel {

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(self::urlDo($eStructure, $eFinancialYear, 'doUpdateDeposit'), [
			'id' => 'tax-return-deposit-form',
			'class' => 'panel-dialog form-columns form-columns-33 form-columns-xs',
		]);

		$h = $form->hidden('id', $eDeposit);
		$h .= $form->dynamicGroup($eDeposit, 'depositedOn*');
		$h .= $form->group(content: $form->submit(s("Enregistrer")));

		return new \Panel(
			id: 'panel-tax-return-deposit',
			title: s("Corriger la date du dépôt"),
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Deposit::model()->describer($property, [
			'depositedOn' => s("Date du dépôt sur impots.gouv"),
		]);

		switch($property) {

			case 'depositedOn' :
				$d->attributes = fn(\util\FormUi $form, Deposit $e) => [
					'min' => $e['financialYear']['endDate'],
					'max' => \Clock::date(),
					'style' => 'max-width: 12rem',
				];
				break;

		}

		return $d;

	}

}
?>
