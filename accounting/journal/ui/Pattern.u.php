<?php
namespace journal;

class PatternUi {

	public function __construct() {
		\Asset::css('journal', 'operation.css');
		\Asset::css('journal', 'pattern.css');
		\Asset::js('journal', 'pattern.js');
	}

	public static function getDefaultNames(): array {

		return [
			'fuel' => s("Carburant non stocké"),
			'fuelPassengerVehicle' => s("Carburant pour véhicule de tourisme"),
			'fuelStocked' => s("Carburant et lubrifiant stockés"),
			'electricity' => s("Électricité"),
			'water' => s("Eau"),
			'phone' => s("Téléphone et internet"),
			'bankFees' => s("Frais bancaires"),
			'accountantFees' => s("Honoraires du comptable"),
			'insuranceMultirisk' => s("Assurance multirisque"),
			'loanInterest' => s("Intérêts d'emprunt"),
		];

	}

	public static function getUrl(Pattern $ePattern = new Pattern()): string {

		if($ePattern->exists()) {
			return \structure\StructureUi::urlConnected('/journal/pattern:update').'&id='.$ePattern['id'];
		}

		return \structure\StructureUi::urlConnected('/journal/pattern:create');

	}

	/** L'écran qui propose la trame déduite d'un groupe d'écritures, et le lieu où il ramènera. */
	public static function getDraftUrl(Operation $eOperation, string $origin): string {

		return \structure\StructureUi::urlConnected('/journal/pattern:createFromOperations').'&operation='.$eOperation['id'].'&origin='.$origin;

	}

	/**
	 * Le lieu d'où l'utilisateur a demandé la trame, et où l'enregistrement le ramène.
	 *
	 * Le `default` n'est pas une précaution de forme : l'origine revient du navigateur, donc elle
	 * vaut n'importe quoi, et l'enregistrement l'appelle après que la trame a été créée. Un lieu
	 * inconnu ne peut donc pas lever — il ramène à la bibliothèque, où la trame vient d'atterrir.
	 * C'est aussi ce qu'un troisième point d'entrée obtiendrait tant qu'il n'est pas nommé ici.
	 *
	 * Le tri se fait ici et nulle part ailleurs : le match borne les sorties à trois URL du produit,
	 * ce qui est aussi ce qui empêche une origine forgée de rediriger où elle veut.
	 */
	public static function getOriginUrl(\structure\Structure $eStructure, Operation $eOperation, ?string $origin): string {

		return match($origin) {
			'book' => \structure\StructureUi::urlJournal($eStructure, $eOperation['financialYear']).'/livre-journal?hash='.$eOperation['hash'],
			'operation' => OperationUi::url($eOperation),
			default => \structure\StructureUi::urlJournal($eStructure).'/trames',
		};

	}

	public function getDraftTitle(\structure\Structure $eStructure, Operation $eOperation, ?string $origin, ?string $refusal = NULL): string {

		return \main\DesignUi::getPageHeader(
			($refusal === NULL) ? s("Nouvelle trame") : s("Pas de trame à tirer de cette écriture"),
			context: s("D'après {value}", ['value' => mb_strtolower(new OperationUi()->getTitle($eOperation, $eStructure['eFinancialYear']))]).' · '.encode($eOperation['description']),
			back: self::getOriginUrl($eStructure, $eOperation, $origin)
		);

	}

	/**
	 * Pourquoi ce groupe d'écritures ne fait pas une trame.
	 *
	 * Chaque motif dit ce qui manque et non ce qui a échoué : l'utilisateur n'a rien fait de faux,
	 * c'est la saisie qui ne se met pas en modèle.
	 */
	public function getDraftRefusal(\structure\Structure $eStructure, Operation $eOperation, ?string $origin, string $refusal): string {

		$h = '<div class="util-empty">';

			$h .= match($refusal) {
				PatternDraftLib::OPENING => s("Les écritures de bilan d'ouverture et d'affectation du résultat ne se rejouent pas : elles n'appartiennent qu'à leur exercice."),
				PatternDraftLib::ASSET => s("Cette écriture est rattachée à une immobilisation. Une trame ne recrée que des écritures, jamais la fiche d'immobilisation qui va avec."),
				PatternDraftLib::AUTO_LIQUIDATION => s("Cette écriture porte de la TVA autoliquidée. Sa TVA s'ajoute au montant au lieu de s'en extraire, et une trame ne sait pas encore la reconstituer."),
				PatternDraftLib::NO_COUNTERPART => s("Le montant que cette trame ventilerait ne se devine pas : aucune écriture du groupe ne se distingue comme la contrepartie du règlement."),
				PatternDraftLib::SEVERAL_TREASURY => s("Ce groupe est réglé par plusieurs comptes de trésorerie. Le partage d'un règlement se refait à chaque saisie, une trame ne le fige pas."),
				PatternDraftLib::NO_LINE => s("Ce groupe n'a rien à ventiler autour de son écriture : c'est la saisie elle-même, il n'y a pas de modèle à en tirer."),
				PatternDraftLib::UNBALANCED => s("Les écritures de ce groupe ne s'équilibrent pas : les parts d'une trame en seraient fausses."),
				PatternDraftLib::VAT_PARTIAL => s("Une écriture de ce groupe ne déduit qu'une partie de sa TVA, et aucune autre ne porte le reste. Une trame exige les deux."),
				PatternDraftLib::ACCOUNT_UNKNOWN => s("Une écriture de ce groupe emploie un compte que votre plan comptable ne porte plus. Une trame ne peut écrire que sur les comptes du plan en cours."),
				PatternDraftLib::ACCOUNT_INCONSISTENT => s("Une écriture de ce groupe porte un compte détaillé qui ne descend pas de son compte. Corrigez l'écriture avant d'en tirer un modèle."),
			};

		$h .= '</div>';

		$back = match($origin) {
			'book' => s("Revenir au livre journal"),
			'operation' => s("Revenir à l'écriture"),
			default => s("Voir mes trames"),
		};

		$h .= '<a href="'.self::getOriginUrl($eStructure, $eOperation, $origin).'" class="btn btn-outline-primary">'.\Asset::icon('arrow-left').' '.$back.'</a>';

		return $h;

	}

	public function create(\structure\Structure $eStructure, Pattern $ePattern): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/journal/pattern:doCreate'));
			$h .= $form->dynamicGroups($ePattern, ['name', 'thirdParty']);
			$h .= $form->group(content: $form->submit(s("Créer la trame")));
		$h .= $form->close();

		return new \Panel(
			id: 'panel-pattern-create',
			title: s("Nouvelle trame"),
			body: $h
		);

	}

	public function getEditTitle(\structure\Structure $eStructure, Pattern $ePattern): string {

		return \main\DesignUi::getPageHeader(
			encode($ePattern['name']),
			back: \structure\StructureUi::urlJournal($eStructure).'/trames'
		);

	}

	public function update(Pattern $ePattern, \Collection $cPatternLine, bool $hasVat): string {

		$h = '';

		if($ePattern['used'] > 0) {
			$h .= \main\DesignUi::getCallout('info', s("Modifier cette trame ne change aucune écriture déjà enregistrée."));
		}

		return $h.$this->getForm(
			$ePattern, $cPatternLine, $hasVat,
			'/journal/pattern:doUpdate',
			['id' => $ePattern],
			s("Enregistrer")
		);

	}

	/**
	 * La trame déduite d'un groupe d'écritures, offerte à l'enregistrement.
	 *
	 * Même formulaire que la modification : la trame n'existe pas encore, mais rien de ce qu'elle
	 * porte ne se saisit autrement. L'écriture d'origine et le lieu d'où l'on vient voyagent en
	 * champs cachés pour que l'enregistrement ramène l'utilisateur à son point de départ.
	 */
	public function createFromOperations(Pattern $ePattern, \Collection $cPatternLine, bool $hasVat, Operation $eOperation, ?string $origin): string {

		return $this->getForm(
			$ePattern, $cPatternLine, $hasVat,
			'/journal/pattern:doCreateFromOperations',
			['operation' => $eOperation, 'origin' => $origin],
			s("Créer la trame")
		);

	}

	private function getForm(Pattern $ePattern, \Collection $cPatternLine, bool $hasVat, string $url, array $hiddens, string $submit): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected($url), ['id' => 'pattern-edit']);

			$h .= $form->asteriskInfo();

			$h .= $form->hiddens($hiddens);

			$h .= '<div class="pattern-header">';
				$h .= $form->dynamicGroups($ePattern, ['name*', 'thirdParty', 'document', 'privateShare', 'privateAccountNumber', 'privateAccountLabel']);
			$h .= '</div>';

			$index = 0;

			$h .= '<h3 class="mt-2">'.s("Écritures").'</h3>';

			$h .= '<div class="util-block">';

				$h .= '<div id="pattern-lines" data-columns="'.$cPatternLine->count().'">';

					$grid = '<div id="pattern-line-list" class="operation-create-several-container pattern-line-container" data-columns="'.max($cPatternLine->count(), 1).'" style="--columns-number:'.max($cPatternLine->count(), 1).'">';

						$grid .= $this->getLineHeaders($hasVat);

						foreach($cPatternLine as $ePatternLine) {
							$grid .= $this->getLineFields($form, $ePatternLine, $index, $hasVat);
							$index++;
						}

					$grid .= '</div>';

					// Les mêmes onglets qu'à la saisie, qui ne paraissent qu'au téléphone (pattern.css)
					$h .= \main\DesignUi::getPageTabs(
						OperationWriteUi::getCreateTabs(new \financialYear\FinancialYear(), $cPatternLine->count(), 0),
						panels: $grid,
						attributes: ['class' => 'pattern-line-tabs', 'onrender' => 'JournalPattern.refreshTabs()'],
					);

				$h .= '</div>';

				$h .= '<div class="pattern-actions-error" data-wrapper="patternLines"></div>';

				$h .= '<div class="pattern-actions mt-1">';
					$h .= '<a id="pattern-add-line" data-ajax="'.\structure\StructureUi::urlConnected('/journal/pattern:addLine').'" post-index="'.$index.'" post-id="'.$ePattern['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter une écriture").'</a>';
				$h .= '</div>';

			$h .= '</div>';

			$h .= '<div class="pattern-actions mt-1">';
				$h .= $form->submit($submit);
			$h .= '</div>';

		$h .= $form->close();

		return $h;

	}

	/**
	 * Les colonnes d'une ligne de trame, en-têtes et champs lisant la même liste : sur une structure
	 * non assujettie, les trois champs de TVA ne s'affichent pas. Ils restent en base, la trame
	 * redevient juste d'elle-même le jour où la structure le devient.
	 */
	private static function getLineProperties(bool $hasVat): array {

		$properties = ['accountNumber', 'accountLabel', 'description', 'type', 'amountMode', 'amountValue', 'amountFixed'];

		if($hasVat) {
			$properties = array_merge($properties, ['vatRate', 'vatCoefficient', 'vatRule']);
		}

		return $properties;

	}

	private function getLineHeaders(bool $hasVat): string {

		$h = '<div class="operation-create operation-create-headers">';

			$h .= '<h4>&nbsp;</h4>';

			$mandatory = ['accountNumber', 'accountLabel', 'type', 'amountMode'];

			foreach(self::getLineProperties($hasVat) as $property) {

				$h .= '<div class="operation-create-header" data-header="'.$property.'">';
					$h .= PatternLineUi::p($property)->label;

					if(in_array($property, $mandatory)) {
						$h .= ' '.\util\FormUi::asterisk();
					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getLineFields(\util\FormUi $form, PatternLine $ePatternLine, int $index, bool $hasVat): string {

		$suffix = '['.$index.']';

		// « std » : le compte n'ouvre sa TVA que sous la règle « Avec TVA » (PatternLine::acceptsVat())
		if($ePatternLine['accountAcceptsVat']) {
			$vat = '1';
		} else if($ePatternLine['accountAcceptsVatStd']) {
			$vat = 'std';
		} else {
			$vat = '0';
		}

		$h = '<div class="operation-create pattern-line" data-index="'.$index.'" data-tab="'.$index.'" data-vat="'.$vat.'">';

			$h .= '<h4>';
				$h .= '<span class="pattern-line-name">'.s("Écriture #{number}", ['number' => $index + 1]).'</span>';
				$h .= '<a onclick="JournalPattern.deleteLine(this)" data-pattern-line-delete class="btn btn-only-icon btn-outline-primary hide">'.\Asset::icon('trash').'</a>';
			$h .= '</h4>';

			$h .= $form->hidden('lineId'.$suffix, $ePatternLine['id'] ?? '');

			foreach(self::getLineProperties($hasVat) as $property) {

				$h .= '<div data-wrapper="'.$property.$suffix.'">';

					$h .= $form->dynamicField($ePatternLine, $property.$suffix, function($d) use($index, $property, $hasVat, $ePatternLine) {

						// Sans TVA, il n'y a pas de part non déduite à compléter : le mode disparaît
						// de la liste comme les trois champs de TVA disparaissent de la ligne. Sauf
						// si la ligne le porte déjà : le retirer viderait un champ obligatoire et
						// rendrait la trame inenregistrable sans que rien ne l'explique.
						if(
							$property === 'amountMode'
							and $hasVat === FALSE
							and ($ePatternLine['amountMode'] ?? NULL) !== PatternLine::VAT_COMPLEMENT
						) {
							unset($d->values[PatternLine::VAT_COMPLEMENT]);
						}

						if(in_array($property, ['accountNumber', 'accountLabel']) === FALSE) {
							return;
						}

						$attribute = ($property === 'accountNumber') ? 'data-pattern-account' : 'data-pattern-label';

						$d->autocompleteDispatch = '['.$attribute.'="pattern-line"][data-index="'.$index.'"]';
						$d->attributes[$attribute] = 'pattern-line';
						$d->attributes['data-index'] = $index;

					});

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getLibraryTitle(\structure\Structure $eStructure, bool $create, string $search): string {

		return \main\DesignUi::getPageHeader(
			s("Les trames"),
			back: \structure\StructureUi::urlSettingsAccounting($eStructure),
			tools: \learning\HelpUi::getButton(\learning\HelpUi::url('trame-definition'), blank: TRUE),
			create: $create ? \main\DesignUi::getCreateButton(self::getUrl(), s("Créer une trame")) : '',
			search: $search
		);

	}

	public function getEmpty(): string {

		return \main\DesignUi::getBlockEmpty(
			s("Aucune trame"),
			s("Paramétrez une trame avec ses comptes, ses libellés et ses règles de calcul, et utilisez-la comme modèle pour votre saisie comptable. Une trame n'enregistre pas les montants."),
			'<a href="'.self::getUrl().'" class="btn btn-primary">'.s("Créer une trame").'</a>'
		);

	}

	public function getLibrary(\structure\Structure $eStructure, \Collection $cPattern, ?string $accountNumber = NULL): string {

		// Sans filtre, une liste vide n'atteint pas la bibliothèque : son écran vide porte le geste de création
		if($cPattern->empty()) {
			return \main\DesignUi::getBlockEmpty(s("Aucune trame n'utilise le compte {value}", ['value' => encode($accountNumber)]));
		}

		$h = '';

		$h .= '<div class="util-overflow">';
			$h .= '<table class="tr-hover">';
				$h .= '<thead><tr>';
					$h .= '<th></th>';
					$h .= '<th>'.self::p('name')->label.'</th>';
					$h .= '<th class="hide-xs-down">'.self::p('thirdParty')->label.'</th>';
					$h .= '<th class="hide-xs-down">'.s("Comptes").'</th>';
					$h .= '<th class="text-center hide-xs-down">'.self::p('used')->label.'</th>';
					$h .= '<th></th>';
					$h .= '<th></th>';
				$h .= '</tr></thead>';
				$h .= '<tbody>';

				foreach($cPattern as $ePattern) {
					$h .= $this->getLibraryLine($eStructure, $ePattern);
				}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	public function getLibrarySearch(\structure\Structure $eStructure, \Collection $cPattern, array $accounts, ?string $accountNumber): string {

		if($accounts === [] and $accountNumber === NULL) {
			return '';
		}

		return \main\OmniboxUi::getFromSearch(
			new \Search(['account' => $accountNumber]),
			self::getLibrarySearchFields($accounts),
			\structure\StructureUi::urlJournal($eStructure).'/trames',
			placeholder: s("Chercher un compte..."),
			count: p("{value} trame", "{value} trames", $cPattern->count())
		);

	}

	/**
	 * Le déroulant nomme chaque compte par son intitulé, qui permet de choisir ; le jeton par son numéro, qui
	 * suffit à se rappeler ce qu'on a posé.
	 */
	public static function getLibrarySearchFields(array $accounts): array {

		$values = [];

		foreach($accounts as $value => $description) {
			$values[(string)$value] = $value.' '.$description;
		}

		return [
			[
				'name' => 'account',
				'group' => s("Compte"),
				'values' => $values,
				'tokens' => array_combine(array_keys($values), array_map(strval(...), array_keys($values))),
			],
		];

	}

	private function getLibraryLine(\structure\Structure $eStructure, Pattern $ePattern): string {

		$ePattern->setQuickAttribute('structure', $eStructure['id']);

		$accounts = $this->getAccountList($ePattern);

		$h = '<tr'.($ePattern['status'] === Pattern::INACTIVE ? ' class="tr-disabled"' : '').'>';

			$h .= '<td class="td-min-content">';
				$h .= '<a href="'.self::getUrl($ePattern).'" class="btn btn-outline-number">'.$ePattern['id'].'</a>';
			$h .= '</td>';

			$h .= '<td>';
				$h .= $ePattern->quick('name', encode($ePattern['name']));
				if($ePattern['privateShare'] !== NULL) {
					$h .= ' <span class="badge badge-info">'.s("part privée {value} %", ['value' => \util\TextUi::number($ePattern['privateShare'])]).'</span>';
				}
				if($accounts !== '') {
					$h .= '<div class="hide-sm-up util-annotation">'.$accounts.'</div>';
				}
			$h .= '</td>';

			$h .= '<td class="hide-xs-down">';
				$h .= self::getThirdPartyNames($ePattern) ?? '<span class="undefined">'.s("Aucun").'</span>';
			$h .= '</td>';

			$h .= '<td class="hide-xs-down">';
				$h .= $accounts;
			$h .= '</td>';

			$h .= '<td class="text-center hide-xs-down">';
				$h .= $ePattern['used'] > 0 ? $ePattern['used'] : \util\TextUi::none();
			$h .= '</td>';

			$h .= '<td>';
				$h .= \util\TextUi::switch([
					'id' => 'pattern-switch-'.$ePattern['id'],
					'data-ajax' => \structure\StructureUi::urlConnected('/journal/pattern:doUpdateStatus'),
					'post-id' => $ePattern['id'],
					'post-status' => ($ePattern['status'] === Pattern::ACTIVE) ? Pattern::INACTIVE : Pattern::ACTIVE
				], $ePattern['status'] === Pattern::ACTIVE, s("Activé"), s("Désactivé"));
			$h .= '</td>';

			$h .= '<td class="td-min-content">';

				if($ePattern['used'] === 1) {
					$confirm = s("Voulez-vous vraiment supprimer cette trame ? L'écriture déjà enregistrée ne sera pas modifiée.");
				} else if($ePattern['used'] > 1) {
					$confirm = s("Voulez-vous vraiment supprimer cette trame ? Les écritures déjà enregistrées ne seront pas modifiées.");
				} else {
					$confirm = s("Voulez-vous vraiment supprimer cette trame ?");
				}

				$items = '<a href="'.self::getUrl($ePattern).'" class="dropdown-item">'.s("Modifier la trame").'</a>';

				$items .= '<div class="dropdown-divider"></div>';

				$items .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/journal/pattern:doDelete').'" post-id="'.$ePattern['id'].'" data-confirm="'.$confirm.'" class="dropdown-item">'.s("Supprimer la trame").'</a>';

				$h .= \main\DesignUi::getGear($items, encode($ePattern['name']));

			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	private function getAccountList(Pattern $ePattern): string {

		$cPatternLine = $ePattern['cPatternLine'];

		if($cPatternLine->empty() and $ePattern['privateAccountNumber'] === NULL) {
			return '';
		}

		$accounts = [];

		foreach($cPatternLine as $ePatternLine) {
			$accounts[] = encode($ePatternLine['accountNumber']);
		}

		$h = implode(' + ', $accounts);

		if($ePattern['privateAccountNumber'] !== NULL) {
			$h .= ' <span class="badge badge-info">'.encode($ePattern['privateAccountNumber']).'</span>';
		}

		return $h;

	}

	public static function getChoiceField(
		\util\FormUi $form,
		\structure\Structure $eStructure,
		string $url,
		Pattern $ePatternSelected = new Pattern(),
		\thirdParty\ThirdParty $eThirdPartyContext = new \thirdParty\ThirdParty(),
		array $attributes = [],
		?string $wrapper = NULL,
		?string $context = NULL,
		?string $help = NULL,
		?array $overflow = NULL,
		Pattern $ePatternSuggested = new Pattern(),
		?string $suggestionReason = NULL,
		\bank\Cashflow $eCashflow = new \bank\Cashflow(),
	): string {

		// Une opération bancaire propose aussi les opérations similaires déjà affectées
		// (bank\CashflowLib::getSimilar()), d'où un libellé qui ne parle pas que de trames
		['query' => $query, 'results' => $results] = self::getChoiceAutocomplete(
			$form, $eStructure, $url, $ePatternSelected, $eThirdPartyContext, $eCashflow,
			$eCashflow->notEmpty() ? s("Chercher une opération similaire ou une trame...") : s("Chercher une trame..."),
			$attributes,
		);

		$content = '<div class="pattern-toolbar-field">';

			// Le bouton d'aide partage la ligne du champ : c'est sur sa hauteur qu'il se centre,
			// pas sur celle du bloc, qui grandit avec le texte d'aide et la liste des résultats.
			$content .= '<div class="pattern-toolbar-line">';
				$content .= $form->inputGroup($form->addon(\Asset::icon('file-earmark-ruled')).$query);
				$content .= \learning\HelpUi::getButton(\learning\HelpUi::url('trame-appliquer'), blank: TRUE, size: 'btn-xs');
			$content .= '</div>';

			if($ePatternSuggested->notEmpty()) {
				$content .= '<div id="pattern-suggestion">'.\util\FormUi::info(self::getSuggestion($ePatternSuggested, $suggestionReason)).'</div>';
			} else if($help !== NULL) {
				$content .= \util\FormUi::info($help);
			}

			$content .= $results;

		$content .= '</div>';

		$attributes = ['class' => 'util-block-inside pattern-toolbar'];

		if($wrapper !== NULL) {
			$attributes['data-wrapper'] = $wrapper;
		}

		$h = $form->group(
			$eCashflow->notEmpty() ? s("Repartir de") : s("Utiliser une trame"),
			$content,
			$attributes,
		);

		if($overflow !== NULL) {
			$h .= \main\DesignUi::getCallout('danger', self::getOverflow($overflow), 'mt-1');
		}

		if($ePatternSelected->notEmpty()) {
			$h .= $form->hidden('pattern', $ePatternSelected);
		}

		if($context !== NULL) {
			$h = '<div id="'.$context.'">'.$h.'</div>';
		}

		return $h;

	}

	/**
	 * Le champ de trame d'une saisie depuis un justificatif. Il se range sous le justificatif et en reprend
	 * la forme : la pièce donne les montants, la trame les comptes et les libellés, et les deux libellés le
	 * disent. La pièce donnant le montant et la date, rien n'est à reporter de la première écriture.
	 */
	public static function getProofChoiceField(\util\FormUi $form, \structure\Structure $eStructure, string $url, \thirdParty\ThirdParty $eThirdPartyContext): string {

		['query' => $query, 'results' => $results] = self::getChoiceAutocomplete(
			$form, $eStructure, $url, new Pattern(), $eThirdPartyContext, new \bank\Cashflow(),
			s("Chercher une trame..."),
			['data-pattern-proof' => ''],
		);

		$content = '<div class="pattern-toolbar-field">';
			$content .= '<div class="pattern-toolbar-line">';
				$content .= $form->inputGroup($form->addon(\Asset::icon('file-earmark-ruled')).$query);
			$content .= '</div>';
			$content .= $results;
		$content .= '</div>';

		$h = $form->group(
			s("Trame").\util\FormUi::info(s("Comptes et libellés repris")),
			$content,
			['data-wrapper' => 'patternChoice'],
		);

		return '<div id="pattern-choice-context">'.$h.'</div>';

	}

	/**
	 * L'écart entre la TVA que tire la trame et celle du justificatif, quand il est assez petit pour que la
	 * trame s'applique : il reste à corriger dans les colonnes avant d'enregistrer (`WritingLib::checkPatternVat()`).
	 */
	public static function getVatGap(array $gap): string {

		return \main\DesignUi::getCallout('todo', s("Avec cette trame, la TVA est de {vat} au lieu des {read} du justificatif. Corrigez la TVA d'une colonne avant d'enregistrer.", [
			'vat' => \util\TextUi::money($gap['vat']),
			'read' => \util\TextUi::money($gap['read']),
		]), 'pattern-vat-gap mt-1 mb-0');

	}

	private static function getChoiceAutocomplete(\util\FormUi $form, \structure\Structure $eStructure, string $url, Pattern $ePatternSelected, \thirdParty\ThirdParty $eThirdPartyContext, \bank\Cashflow $eCashflow, string $placeholder, array $attributes): array {

		return $form->autocomplete(
			'patternChoice',
			\structure\StructureUi::urlConnected('/journal/pattern:query', $eStructure),
			[
				'thirdParty' => $eThirdPartyContext->notEmpty() ? $eThirdPartyContext['id'] : NULL,
				'cashflow' => $eCashflow->notEmpty() ? $eCashflow['id'] : NULL,
			],
			NULL,
			$ePatternSelected->notEmpty() ? [self::getAutocomplete($ePatternSelected, $eThirdPartyContext)] : [],
			FALSE,
			FALSE,
			[
				'id' => 'pattern-choice',
				'placeholder' => $placeholder,
				'data-pattern-url' => $url,
				'data-pattern-applied' => $ePatternSelected->notEmpty() ? $ePatternSelected['name'] : NULL,
				'data-pattern-applied-id' => $ePatternSelected->notEmpty() ? $ePatternSelected['id'] : NULL,
			] + $attributes,
		);

	}

	/**
	 * Le libellé de certaines écritures livrées, quand celui de la saisie ne dirait pas ce qu'elles
	 * portent. Indexé par clé de trame puis par position de l'écriture.
	 */
	public static function getDefaultLineDescriptions(): array {

		return [
			'fuelPassengerVehicle' => [1 => s("TVA non déductible de l'achat de carburant")],
		];

	}

	/**
	 * Le texte de la suggestion. `FormUi::info()` n'échappe pas son argument : tout ce qui vient de
	 * la donnée est encodé ici.
	 */
	private static function getSuggestion(Pattern $ePattern, ?string $reason): string {

		$lien = '<a data-pattern-suggestion="'.$ePattern['id'].'">'.encode($ePattern['name']).'</a>';

		if($reason === NULL) {
			return s("Suggestion : {value}", ['value' => $lien]);
		}

		return s("Suggestion : {value} ({reason})", ['value' => $lien, 'reason' => encode($reason)]);

	}

	public static function getOverflow(array $overflow): string {

		return s("Cette trame ne peut pas être utilisée ici, car le total qu'elle attribue ({fixed}) dépasse le montant à ventiler ({amount}).", [
			'fixed' => \util\TextUi::money($overflow['fixed']),
			'amount' => \util\TextUi::money($overflow['amount']),
		]);

	}

	/**
	 * Les tiers d'une trame en une ligne : celui du mouvement en cours d'abord, quand la trame le
	 * connaît, puis les autres comptés. Rend NULL quand la trame n'a aucun tiers, pour laisser
	 * l'appelant décider de son état vide.
	 */
	private static function getThirdPartyNames(Pattern $ePattern, \thirdParty\ThirdParty $eThirdPartyContext = new \thirdParty\ThirdParty()): ?string {

		$names = [];

		foreach($ePattern['cPatternThirdParty'] as $ePatternThirdParty) {
			$names[$ePatternThirdParty['thirdParty']['id']] = $ePatternThirdParty['thirdParty']['name'];
		}

		if($names === []) {
			return NULL;
		}

		asort($names);

		if($eThirdPartyContext->notEmpty() and array_key_exists($eThirdPartyContext['id'], $names)) {

			$name = $names[$eThirdPartyContext['id']];
			unset($names[$eThirdPartyContext['id']]);

			return encode($name).($names === [] ? '' : ' +'.count($names));

		}

		$shown = array_slice($names, 0, \journal\JournalSetting::PATTERN_THIRD_PARTY_DISPLAY);
		$left = count($names) - count($shown);

		return implode(', ', array_map(encode(...), $shown)).($left > 0 ? ' +'.$left : '');

	}

	public static function getAutocomplete(Pattern $ePattern, \thirdParty\ThirdParty $eThirdPartyContext = new \thirdParty\ThirdParty()): array {

		$details = [];

		$thirdParties = self::getThirdPartyNames($ePattern, $eThirdPartyContext);

		if($thirdParties !== NULL) {
			$details[] = $thirdParties;
		}

		$details[] = p("{value} écriture", "{value} écritures", $ePattern['cPatternLine']->count());

		if($ePattern['used'] > 0) {
			$details[] = p("{value} usage", "{value} usages", $ePattern['used']);
		}

		$overflow = $ePattern['overflow'] ?? NULL;

		if($overflow !== NULL) {

			$details[] = s("non applicable");

			return [
				'type' => 'disabled',
				'itemHtml' => '<span class="pattern-menu-item pattern-menu-unavailable">'.
					encode($ePattern['name']).
					'<span class="pattern-menu-details">'.implode(' · ', $details).'</span>'.
				'</span>',
			];

		}

		// Nom et détails dans un seul élément : le <li> du composant est un conteneur flex en
		// align-items: center, qui alignerait deux textes de tailles différentes sur leurs centres
		// et non sur leur ligne de base. Réunis, ils forment un seul item et le texte se compose
		// normalement.
		$itemHtml = '<span class="pattern-menu-line">';
			$itemHtml .= encode($ePattern['name']);
			$itemHtml .= '<span class="pattern-menu-details">'.implode(' · ', $details).'</span>';
		$itemHtml .= '</span>';

		return [
			'value' => $ePattern['id'],
			'itemHtml' => $itemHtml,
			'itemText' => $ePattern['name'],
		];

	}

	/**
	 * Une opération similaire dans la liste des trames. Sa valeur se distingue d'un identifiant de
	 * trame (static/js/pattern.js, JournalPattern.apply()) : la choisir ne compte pas d'usage de trame.
	 * Le tiers manque souvent sur une opération bancaire : ce sont le montant et les comptes qui
	 * distinguent deux opérations similaires.
	 */
	public static function getSimilarAutocomplete(\bank\Cashflow $eCashflow): array {

		$accounts = [];

		foreach($eCashflow['ePattern']['cPatternLine'] as $ePatternLine) {
			$accounts[] = encode($ePatternLine['accountNumber'].' '.$ePatternLine['eAccount']['description']);
		}

		$shown = array_slice($accounts, 0, \bank\BankSetting::SIMILAR_ACCOUNTS_DISPLAY);
		$left = count($accounts) - count($shown);

		$details = \util\TextUi::money(abs($eCashflow['amount'])).' · '.implode(', ', $shown);

		if($left > 0) {
			$details .= ' '.p("et {value} autre", "et {value} autres", $left);
		}

		$itemHtml = '<span class="pattern-menu-line">';
			$itemHtml .= encode(self::getSimilarName($eCashflow));
			$itemHtml .= '<span class="pattern-menu-details">'.$details.'</span>';
		$itemHtml .= '</span>';

		return [
			'value' => 'similar-'.$eCashflow['id'],
			'itemHtml' => $itemHtml,
			'itemText' => self::getSimilarName($eCashflow),
		];

	}

	public static function getSimilarName(\bank\Cashflow $eCashflow): string {
		return s("Opération du {value}", \util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE));
	}

	public static function getPropertyLabel(string $property): string {
		return (string)Pattern::model()->describer($property, self::getPropertyLabels());
	}

	private static function getPropertyLabels(): array {

		return [
			'name' => s("Nom"),
			'thirdParty' => s("Tiers rattachés"),
			'document' => s("Pièce comptable"),
			'privateShare' => s("Part privée"),
			'privateAccountNumber' => s("Compte de la part privée"),
			'privateAccountLabel' => s("Numéro de compte de la part privée"),
			'used' => s("Utilisations"),
		];

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Pattern::model()->describer($property, self::getPropertyLabels());

		switch($property) {

			case 'name' :
				$d->quickTitle = s("Nom de la trame");
				$d->quickTitleIsLabel = TRUE;
				$d->placeholder = s("Plein de carburant, facture EDF...");
				break;

			case 'thirdParty' :
				// La liste se construit sous `thirdPartiesList`, qui nomme ses refus et que l'API écrit sous ce nom
				$d->wrapper = 'thirdParty thirdPartiesList';
				$d->after = \util\FormUi::info(s("Facultatif. La trame remonte en tête de liste quand l'un de ces tiers est saisi. Un tiers seul se pré-remplit à l'application ; à plusieurs, ils remontent dans la liste des tiers."));
				$d->autocompleteDefault = fn(Pattern $e) => $e['cPatternThirdParty']->getColumnCollection('thirdParty');
				new \thirdParty\ThirdPartyUi()->query($d, \structure\Structure::getConnected(), multiple: TRUE);
				break;

			case 'document' :
				$d->after = \util\FormUi::info(s("Facultatif. Cette pièce comptable est reprise sur chaque écriture saisie avec la trame, sauf sur celles qui en ont déjà une. Renseignez-la seulement si la pièce est la même à chaque saisie."));
				break;

			case 'privateAccountNumber' :
				$d->autocompleteDispatch = '[data-pattern-private-account]';
				$d->attributes['data-pattern-private-account'] = '';
				new \account\AccountUi()->query($d, \structure\Structure::getConnected());
				break;

			case 'privateAccountLabel' :
				new \account\AccountUi()->queryLabel($d, \structure\Structure::getConnected(), query: '');
				break;

			case 'privateShare' :
				$d->unit = '%';
				$d->after = \util\FormUi::info(s("Facultatif. La part privée se retire du montant TTC avant tout autre calcul, et part sur le compte indiqué ci-dessous."));
				break;

		}

		return $d;

	}

}
?>
