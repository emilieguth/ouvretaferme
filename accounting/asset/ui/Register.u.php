<?php
namespace asset;

Class RegisterUi {

	public function __construct() {
		\Asset::css('company', 'company.css');
		\Asset::css('asset', 'asset.css');
	}

	public function number(mixed $number, ?string $valueIfEmpty, ?int $decimals = NULL): string {

		$decimals ??= 2;

		if(is_null($number) === true or $number === 0 or $number === 0.0) {

			if(is_null($valueIfEmpty) === FALSE) {
				return $valueIfEmpty;
			}

			return \util\TextUi::number(0, $decimals);

		}

		return \util\TextUi::number($number, $decimals);

	}

	public function attach(\structure\Structure $eStructure, \journal\Operation $eOperation, Asset $eAssetSuggested = new Asset()): \Panel {

		\Asset::js('asset', 'asset.js');

		// La suggestion ne vaut que sur une écriture encore vierge : après un premier rattachement, elle
		// reproposerait la même fiche et le montant entier, alors qu'il ne reste qu'un solde à ventiler.
		if($eOperation['cOperationAsset']->notEmpty()) {
			$eAssetSuggested = new Asset();
		}

		$h = '';

		if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::CHARGE_ACCOUNT_CLASS)) {
			$h .= \main\DesignUi::getCallout('info', s("Extournez l'écriture de classe <b>{charge}</b> vers la classe <b>{asset}</b>, puis rattachez cette dernière à l'immobilisation.", ['charge' => \account\AccountSetting::CHARGE_ACCOUNT_CLASS, 'asset' => \account\AccountSetting::ASSET_GENERAL_CLASS]));
		}

		$h .= new \journal\OperationReadUi()->getSummary($eOperation);

		if($eOperation->amountLeftToAttachToAsset() === $eOperation['amount']) {
			$content = s("Il y a {value} à ventiler pour cette écriture comptable.", '<b>'.\util\TextUi::money($eOperation->amountLeftToAttachToAsset()).'</b>');
		} else {
			$content = s("Il reste {value} à ventiler pour cette écriture comptable.", '<b>'.\util\TextUi::money($eOperation->amountLeftToAttachToAsset()).'</b>');
		}

		$h .= \main\DesignUi::getCallout('info', $content, attributes: ['data-operation-value' => $eOperation->amountLeftToAttachToAsset()]);

		$isDisposal = $eOperation->isAssetDisposalProduct();

		if($eOperation['cOperationAsset']->notEmpty()) {

			// Un produit de cession n'est ni un compte d'immobilisation ni un compte de subvention : sans
			// ce cas, il tombait dans la branche par défaut et le panneau parlait de subvention.
			if(AssetLib::isGrant($eOperation['accountLabel'])) {
				$h .= '<h3>'.p("Subvention déjà rattachée", "Subventions déjà rattachées", $eOperation['cOperationAsset']->count()).'</h3>';
			} else {
				$h .= '<h3>'.p("Immobilisation déjà rattachée", "Immobilisations déjà rattachées", $eOperation['cOperationAsset']->count()).'</h3>';
			}

			$h .= new \journal\OperationReadUi()->assetList($eOperation['cOperationAsset']);
		}

		$form = new \util\FormUi();

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/asset/:doAttach', $eStructure), ['id' => 'operation-doAttach']);

			$h .= $form->hidden('id', $eOperation['id']);

			$add = '<div>';
				$add .= '<h4>'.s("C'est une <b>dépense complémentaire</b>").'</h4>';
				if(AssetLib::isGrant($eOperation['accountLabel'])) {
					$add .= s("Le rattachement augmentera la valeur de la subvention");
				} else {
					$add .= s("Le rattachement augmentera la valeur d'acquisition de l'immobilisation");
				}
			$add .= '</div>';

			$match = '<div>';
				if(AssetLib::isGrant($eOperation['accountLabel'])) {
					$match .= '<h4>'.s("C'est une <b>justification</b> d'une subvention existante").'</h4>';
				} else {
					$match .= '<h4>'.s("C'est une <b>justification</b> d'une immobilisation existante").'</h4>';
				}
				$match .= s("L'écriture rattachée est déjà incluse dans la valeur d'acquisition");
			$match .= '</div>';

			// Sur un produit de cession, la question ne se pose pas : le rattachement ne peut décrire que
			// la sortie du bien, jamais une dépense qui aurait fait sa valeur brute. Le mode voyage donc
			// en champ caché, et le sélecteur s'ouvre sans qu'on ait rien à choisir avant.
			if($isDisposal) {

				$h .= $form->hidden('mode', \journal\OperationAsset::DISPOSAL);

			} else {

				// La justification d'abord : le panneau part d'une écriture qui attend sa fiche, et l'achat d'un bien
				// dont la fiche est saisie à part s'y justifie, il ne s'y ajoute pas
				$h .= $form->group(
					s("Type de rattachement").\util\FormUi::asterisk(),
					$form->radios('mode', [\journal\OperationAsset::MATCH => $match, \journal\OperationAsset::ADD => $add], attributes: [
						'required' => TRUE,
						'oninput' => 'AssetAttach.showAssetSelect();',
					])
				);

			}

			if(AssetLib::isGrant($eOperation['accountLabel'])) {
				$label = s("Subvention");
			} else {
				$label = s("Immobilisation");
			}

			if($isDisposal) {
				$label = s("Immobilisation cédée");
			}

			$h .= $form->group(
				$label.\util\FormUi::asterisk(),
				$form->dynamicField(new \journal\OperationAsset(), 'asset', function($d) use($form, $eOperation, $isDisposal, $eAssetSuggested) {
					$d->autocompleteDispatch = '[data-asset="'.$form->getId().'"]';
					$d->attributes['data-asset'] = $form->getId();
					// Le sélecteur n'attend qu'un mode choisi pour s'activer. Sur une cession il n'y a rien
					// à choisir, donc rien à attendre : le laisser désactivé le rendrait inutilisable.
					if($isDisposal === FALSE) {
						$d->attributes['class'] = 'disabled';
					}
					// La fiche que le contrôle de clôture a appariée : le panneau s'ouvre déjà rempli, et le
					// rapprochement proposé ne demande plus qu'une confirmation.
					$d->autocompleteDefault = $eAssetSuggested->notEmpty() ? $eAssetSuggested : NULL;
					$d->label = '';
					$d->wrapper = 'asset';
					$d->autocompleteBody = function() {
						return [
						];
					};
					new \asset\AssetUi()->query($d, GET('structure', 'structure\Structure'), query: ['accountLabel' => $eOperation['accountLabel']], action: 'attach', eOperation: $eOperation);

				}),
				['data-wrapper' => 'asset']
			);

			// Le montant vaut par défaut tout ce qui reste à ventiler : une écriture ne concerne qu'un
			// seul bien dans la très grande majorité des cas, et le laisser vide faisait échouer la
			// validation sur un champ dont personne ne devinait ce qu'il attendait.
			if($isDisposal) {
				$amountInfo = s("La part du produit de cette vente qui revient à cette immobilisation. Laissez le montant proposé si la vente ne porte que sur elle.");
			} else {
				$amountInfo = s("La part de cette écriture qui concerne cette immobilisation. Laissez le montant proposé si l'écriture ne porte que sur elle.");
			}

			$h .= $form->group(
				s("Montant à rattacher").' '.\util\FormUi::asterisk(),
				$form->inputGroup(
					$form->number('amount', $eOperation->amountLeftToAttachToAsset(), attributes: [
						'class' => $isDisposal ? '' : 'disabled',
						'step' => 0.01,
						'min' => 0,
						'max' => $eOperation->amountLeftToAttachToAsset(),
					]).$form->unit('€')
				).\util\FormUi::info($amountInfo),
				['data-wrapper' => 'amount']
			);

			// Pour une fiche sinistrée, que le choix de la fiche montre : la date de la 2139 n'est pas toujours celle
			// où l'indemnité arrive en banque (`AssetLib::buildIndemnity()`)
			if($isDisposal) {

				$h .= $form->group(
					AssetUi::p('indemnityDate')->label,
					$form->date('indemnityDate', $eOperation['indemnityDate']),
					['class' => $eOperation['isIndemnityDateAsked'] ? '' : 'hide', 'data-wrapper' => 'indemnityDate']
				);

			}

			$h .= '<div class="operation-attach-panel-validate">';
					$h .= $form->submit(s("Rattacher"), ['class' => 'btn btn-secondary']);
				$h .= '</div>';
		$h .= $form->close();

		if(AssetLib::isGrant($eOperation['accountLabel'])) {
			$title = s("Rattacher une écriture comptable à une subvention");
		} else {
			$title = s("Rattacher une écriture comptable à une immobilisation");
		}

		return new \Panel(
			id: 'panel-operation-attach',
			title: $title,
			body: $h,
			close: 'passthrough',
		);

	}

	/**
	 * Le libellé de la valeur à la saisie au livre, qui suit la réponse à la TVA déduite (`AssetUi::getValueLabel()`) :
	 * les trois formes sont rendues, `Asset.toggleValueLabel()` montre celle de la réponse cochée.
	 */
	private function getValueFormLabel(?bool $acquisitionVat): string {

		$labels = [
			'1' => s("Valeur d'acquisition (HT)"),
			'0' => s("Valeur d'acquisition (TTC)"),
			'' => s("Valeur d'acquisition"),
		];
		$selected = match($acquisitionVat) {
			TRUE => '1',
			FALSE => '0',
			NULL => '',
		};

		$h = '';
		foreach($labels as $value => $label) {
			$h .= '<span data-value-label="'.$value.'" class="'.((string)$value === $selected ? '' : 'hide').'">'.$label.'</span>';
		}

		return $h;

	}

	public function createOrUpdate(
		\structure\Structure $eStructure,
		\Collection $cFinancialYear,
		Asset $eAsset,
		\journal\Operation $eOperation,
		Asset $eAssetInProgress,
		\Collection $cAmortizationDuration,
		bool $isFiscal = FALSE
	): \Panel {

		\Asset::js('asset', 'asset.js');
		$isCashReceipts = $eStructure['eFinancialYear']->isCashReceipts();
		$fromInProgressOperation = FALSE;

		$script = '<script type="text/javascript">';
			$script .= 'Asset.initFiscalDurations('.json_encode($cAmortizationDuration).', '.AssetSetting::AMORTIZATION_DURATION_TOLERANCE.')';
		$script .= '</script>';

		if($eAssetInProgress->notEmpty()) {
			$title = s("Mettre en service une immobilisation en cours");
		} else if($fromInProgressOperation) {
			$title = s("Créer une immobilisation en cours");
		} else if($eAsset->exists()) {
			if(AssetLib::isAsset($eAsset['accountLabel'])) {
				$title = s("Modifier une immobilisation");
			} else {
				$title = s("Modifier une subvention");
			}
		} else if($eOperation->notEmpty()) {
			if(($eOperation['accountLabel'] ?? NULL) !== NULL and AssetLib::isAsset($eOperation['accountLabel'])) {
				$title = s("Créer une immobilisation");
			} else {
				$title = s("Créer une subvention");
			}
		} else if($isCashReceipts) {
			$title = s("Créer une immobilisation");
		} else {
			$title = s("Créer une immobilisation ou une subvention");
		}

		$form = new \util\FormUi();

		$h = $script;

		// Un bien sorti ne garde que ce que sa sortie fiscale demande (`Asset::acceptUpdateFiscal()`) : les mêmes champs, sans les autres
		if($isFiscal) {

			$h .= $form->openAjax(\structure\StructureUi::urlConnected('/asset/:doUpdateFiscal', $eStructure), ['id' => 'asset-asset-create', 'autocomplete' => 'off']);

				$h .= $form->asteriskInfo();
				$h .= $form->hidden('id', $eAsset);

				$h .= '<h3>'.s("Informations générales").'</h3>';
				$h .= $form->dynamicGroups($eAsset, ['acquisitionDate*', 'startDate'], [
					'acquisitionDate*' => fn(\PropertyDescriber $d) => $d->label = AssetUi::getAcquisitionDateLabel($eAsset),
				]);

				// Au livre, un bien qui ne se déprécie pas n'a pas de durée (`Asset::fiscalDuration.months`)
				if($isCashReceipts === FALSE or $eAsset['isAmortizableAccount']) {
					$h .= '<h3>'.s("Amortissement fiscal").'</h3>';
					$h .= '<div class="util-block">';
						$h .= $this->getFiscalGroups($form, $eAsset, $isCashReceipts);
					$h .= '</div>';
				}

				$h .= $this->getFiscalAmortizationBeforeBlock($form, $eAsset);

				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			$h .= $form->close();

			return new \Panel(
				id: 'panel-asset-create',
				title: $title,
				body: $h,
				close: 'passthrough',
			);

		}

		if($eOperation->notEmpty()) {

			$h .= new \journal\OperationReadUi()->getSummary($eOperation);

		}

		if($eAsset->exists()) {
			$page = 'doUpdate';
		} else {
			$page = 'doCreate';
		}

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/asset/:'.$page, $eStructure), ['id' => 'asset-asset-create', 'autocomplete' => 'off']);

		$h .= $form->asteriskInfo();

		$h .= '<h3>'.s("Informations générales").'</h3>';
		if($eAssetInProgress->exists()) {

			$h .= $form->hidden('assetInProgress', $eAssetInProgress['id']);

		} else if($eAsset->exists()) {

			$h .= $form->hidden('id', $eAsset['id']);
			$fromInProgressOperation = \account\AccountLabelLib::isFromClass($eAsset['accountNumber'], \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS);

		} else if($eOperation->notEmpty()) {

			$value = 0;
			$h .= $form->hidden('operation', $eOperation['id']);

			$fromInProgressOperation = \account\AccountLabelLib::isFromClass($eOperation['accountNumber'], \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS);

			$eAsset['accountNumber'] = $eOperation['accountNumber'];
			$eAsset['account?'] = $eOperation['account?'];
			$eAsset['accountLabel'] = $eOperation['accountLabel'];

			$eAsset['description'] = $eOperation['description'];
			$eAsset['acquisitionDate'] = $eOperation['date'];
			$eAsset['startDate'] = $eOperation['date'];
			if($eOperation['type'] === \journal\Operation::DEBIT) {
				$value += $eOperation['amount'];
			} else {
				$value -= $eOperation['amount'];
			}

			$eAsset['value'] = abs($value);

		}

		$properties = array_merge(
			['description*', 'accountNumber*'],
			$isCashReceipts === FALSE ? ['accountLabel*'] : [],
			['value*'],
			($isCashReceipts === FALSE and $fromInProgressOperation === FALSE) ? ['residualValue'] : [],
			$fromInProgressOperation === FALSE ? ['acquisitionDate*'] : [],
			['acquisitionVat'],
			$fromInProgressOperation === FALSE ? ['startDate'] : [],
		);

		if($eAssetInProgress->notEmpty()) {

			$eAsset['value'] = $eAssetInProgress['value'];
			$eAsset['description'] = $eAssetInProgress['description'];

		}

		// Au livre, une structure qui n'est pas assujettie à la date d'acquisition n'a déduit aucune TVA : la question
		// ne se pose pas (`Asset::acquisitionVat.notSubject`) et la valeur saisie est toutes taxes comprises
		$isAcquisitionVatHidden = ($isCashReceipts and $eAsset['hasVatAcquisition'] === FALSE);

		$h .= $form->dynamicGroups($eAsset, $properties, ['acquisitionDate*' => fn(\PropertyDescriber $d) => $d->label = AssetUi::getAcquisitionDateLabel($eAsset), 'value*' => function($d) use($form, $eAssetInProgress, $eAsset, $isCashReceipts, $isAcquisitionVatHidden) {
				if($eAssetInProgress->notEmpty()) {
					$d->attributes['class'] = 'disabled';
				}
				if($isCashReceipts) {
					$d->label = $this->getValueFormLabel($isAcquisitionVatHidden ? FALSE : $eAsset['acquisitionVat']);
				}
			},
			'acquisitionVat' => function($d) use($eAsset, $isCashReceipts, $isAcquisitionVatHidden) {
				if($isCashReceipts) {
					$d->group = [
						'class' => $isAcquisitionVatHidden ? 'hide' : '',
						'data-has-vat-timeline' => json_encode($eAsset['hasVatTimeline']),
						'data-has-vat-financial-year' => json_encode($eAsset['hasVatFinancialYear']),
					];
				}
			},
			'accountNumber*' => function($d) use($form, $eAsset, $fromInProgressOperation, $eAssetInProgress, $isCashReceipts) {
				$d->autocompleteDispatch = '[data-account-number="'.$form->getId().'"]';
				$d->attributes['data-wrapper'] = 'accountNumber';
				$d->attributes['data-account-number'] = $form->getId();
				$d->autocompleteDefault = ($eAsset->exists() or ($eAsset['account?'] ?? NULL) !== NULL) ? $eAsset['account?']()->fetch() :
					$eAsset['account'] ?? new \account\Account();
				if($fromInProgressOperation) {
					$d->autocompleteBody = [
						'classPrefix' => \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS,
					];
				} else {
					$autocompleteBody = [
						'classPrefixExclude' => \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS,
					];
					// Le registre du livre ne tient pas de subvention (`Asset::accountNumber.grant`)
					if($eAssetInProgress->notEmpty() or $isCashReceipts) {
						$autocompleteBody['classPrefixes'] = [\account\AccountSetting::ASSET_GENERAL_CLASS];
					} else {
						$autocompleteBody['classPrefixes'] = [\account\AccountSetting::ASSET_GENERAL_CLASS, \account\AccountSetting::GRANT_ASSET_CLASS];
					}
					$d->autocompleteBody = $autocompleteBody;
				}
			}, 'accountLabel*' => function($d) use($form) {
				$d->autocompleteDispatch = '[data-account-label="'.$form->getId().'"]';
				$d->attributes['data-account-label'] = $form->getId();
			}]
		);

		// Au livre, la plus-value d'une cession se calcule sur des amortissements linéaires réputés, dont le mode ne
		// se choisit pas (`Asset::fiscalMode.forced`) : seule leur durée se demande, pour un bien qui se déprécie
		if($isCashReceipts and $fromInProgressOperation === FALSE) {

			$h .= '<div data-cash-receipts-duration class="'.($eAsset['isAmortizableAccount'] ? '' : 'hide').'">';
				$h .= $this->getDurationRecommandationBlock($eStructure, $eAsset, $eOperation, $cAmortizationDuration);
				$h .= '<h3>'.s("Amortissement fiscal").'</h3>';
				$h .= '<div class="util-block">';
					$h .= $this->getFiscalGroups($form, $eAsset, TRUE);
				$h .= '</div>';
			$h .= '</div>';

		}

		if($isCashReceipts === FALSE and $fromInProgressOperation === FALSE) {

			if($eAsset->exists() === FALSE and $eAssetInProgress->exists() === FALSE) {

				// Une fiche ne porte pas à la fois sa reprise et un cumul d'avant le réputé : le bloc ouvert de l'un cache le
				// lien de l'autre (`Asset.showAlreadyAmortizePart()`)
				$h .= '<div class="mb-1'.($eAsset['fiscalAmortizationBeforeBlock']['isOpen'] ? ' hide' : '').'" data-already-amortize-link><a onclick="Asset.showAlreadyAmortizePart(this);" class="color-muted font-md" data-already-amortize-icon>';
					$h .= \Asset::icon('chevron-down', ['class' => 'hide']).\Asset::icon('chevron-right');
					$h .= ' ';
					$h .= s("L'amortissement de cette immobilisation a déjà commencé");
				$h .= '</a></div>';

				$h .= '<div data-already-amortize-part class="hide">';
					$h .= '<h3>'.s("Réintégration de l'immobilisation").'</h3>';
					$h .= $form->group(
						s("Exercice"),
						$form->select(
							'resumeDate',
							// Les exercices ouverts seulement : resumeDate.notOpen les exige déjà, et
							// proposer un exercice clos revenait à faire choisir ce que le serveur refuse.
							$cFinancialYear
								->find(fn($e) => $e['status'] === \financialYear\FinancialYear::OPEN)
								->makeArray(fn($e) => [
									'value' => $e['startDate'], 'label' => s("Exercice {value}", $e->getLabel())
								])
						).\util\FormUi::info(s("Exercice à partir duquel réintégrer l'immobilisation dans {siteName}"))
					);

				$h .= '</div>';

			}

			$h .= $this->getDurationRecommandationBlock($eStructure, $eAsset, $eOperation, $cAmortizationDuration);

			$h .= '<h3>'.s("Amortissement économique").'</h3>';
			$h .= '<div class="util-block">';
				$h .= $form->dynamicGroups($eAsset, ['economicMode*', 'economicDuration'], [
					'economicMode*' => function($d) use($eAsset) {

						$hidden = (($eAsset['economicMode'] ?? NULL) !== Asset::DEGRESSIVE and ($eAsset['fiscalMode'] ?? NULL) !== Asset::DEGRESSIVE);

						$notice = '<div data-degressive-notice class="util-block-info mt-1'.($hidden ? ' hide' : '').'">';
							$notice .= '<p>'.s("L'amortissement dégressif est réservé aux biens acquis neufs. Si cette immobilisation a été achetée d'occasion, utilisez l'amortissement linéaire.").'</p>';
						$notice .= '</div>';

						$d->after = $notice;

					},
					'economicDuration' => function($d) use($form, $eAsset) {
						$form = new \util\FormUi();
						$d->append = $form->select('economicDurationScale', ['month' => s("mois"), 'year' => s("années")], $eAsset->exists() ? 'month' : 'year', ['required' => TRUE]);
						$d->group += ['class' => 'company_form_group-with-tip'];

						$append = '<a data-economic-duration-suggested class="btn btn-only-icon btn-outline-warning hide" data-dropdown="bottom" data-dropdown-hover="true">';
							$append .= \Asset::icon('exclamation-triangle');
						$append .= '</a>';
						$append .= '<div class="dropdown-list dropdown-list-bottom">';
							$append .= '<span class="dropdown-item">';
								$append .= '<span data-suggestion-one-year class="hide">'.s("La durée recommandée par l'administration fiscale est <br />de {minYear} ans, soit, avec la marge de tolérance, <br /> entre <b>{minMois} et {maxMois}</b> mois.", [
									'minYear' => '<span data-min-year></span>',
									'minMois' => '<span data-min-month></span>',
									'maxMois' => '<span data-max-month></span>',
								]).'</span>';
								$append .= '<span data-suggestion-several-years class="hide">'.s("La durée recommandée par l'administration fiscale est comprise <br />entre {minYear} et {maxYear} ans, soit, avec la marge de tolérance, <br />entre <b>{minMois} et {maxMois}</b> mois.", [
									'minYear' => '<span data-min-year></span>',
									'maxYear' => '<span data-max-year></span>',
									'minMois' => '<span data-min-month></span>',
									'maxMois' => '<span data-max-month></span>',
								]).'</span>';
							$append .= '</span>';
						$append .= '</div>';
						$d->after = $append;
					}
				]);

				// Permettre de corriger le montant déjà amorti (immo reprise)
				if($eAsset->exists() and $eAsset['resumeDate'] !== NULL and AssetLib::hasAmortization($eAsset) === FALSE) {

					$h .= $form->dynamicGroups($eAsset, ['economicAmortization']);

					if($eAsset->isExcessProfile() or (float)($eAsset['excessAmortization'] ?? 0) > 0) {
						$h .= $form->dynamicGroups($eAsset, ['excessAmortization']);
					}

				}

			$h .= '</div>';

			$h .= '<div class="mb-1"><a onclick="Asset.showFiscalAmortization(this);" class="color-muted font-md" data-fiscal-amortization-icon>';
				$h .= \Asset::icon('chevron-down', ['class' => 'hide']).\Asset::icon('chevron-right');
				$h .= ' ';
				$h .= s("L'amortissement fiscal est différent");
			$h .= '</a></div>';

			$hide = ($eAsset->exists() === FALSE or $eAsset['fiscalDuration'] === $eAsset['economicDuration']);
			$h .= '<div data-fiscal-amortization class="'.($hide ? 'hide' : '').'">';
				$h .= '<h3>'.s("Amortissement fiscal").'</h3>';
				$h .= '<div class="util-block">';
					$h .= $this->getFiscalGroups($form, $eAsset, FALSE);
				$h .= '</div>';
			$h .= '</div>';
		}

		if($fromInProgressOperation === FALSE and $eAssetInProgress->empty()) {
			$h .= $this->getFiscalAmortizationBeforeBlock($form, $eAsset);
		}

		if($eAssetInProgress->notEmpty()) {
			$text = s("Mettre en service");
		} else if($fromInProgressOperation) {
			$text = s("Créer l'immobilisation en cours");
		} else if($eAsset->exists()) {
			$text = s("Enregistrer");
		} else {
			$text = s("Créer l'immobilisation");
		}

		if($eAssetInProgress->notEmpty()) {

			$h .= \main\DesignUi::getWeigh(
				'info',
				'play-circle',
				s("Mettre en service l'immobilisation en cours {value}", encode($eAssetInProgress['description'])),
				NULL,
				[
					['icon' => 'journal-plus', 'text' => s("<b>L'immobilisation en cours {description}</b> sera soldée par deux écritures de {money}, au débit du compte indiqué et au crédit du compte {account}.", ['description' => encode($eAssetInProgress['description']), 'money' => \util\TextUi::money($eAssetInProgress['value']), 'account' => encode($eAssetInProgress['accountLabel'])])],
					['icon' => 'file-earmark-plus', 'text' => s("<b>Une nouvelle fiche d'immobilisation</b> sera créée.")]
				],
				[],
				TRUE
			);

		}

		$h .= $form->group(
			content: $form->submit($text)
		);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-asset-create',
			title: $title,
			body: $h,
			close: 'passthrough',
		);

	}

	private function getDurationRecommandationBlock(\structure\Structure $eStructure, Asset $eAsset, \journal\Operation $eOperation, \Collection $cAmortizationDuration): string {

		if($eAsset->exists()) {
			$recommendationText = $this->getDurationRecommandation($eAsset['accountLabel'], $cAmortizationDuration);
		} else if($eOperation->notEmpty()) {
			$recommendationText = $this->getDurationRecommandation($eOperation['accountLabel'], $cAmortizationDuration);
		} else {
			$recommendationText = '';
		}

		$h = '<div id="amortization-duration-recommandation" class="util-block-info mt-2 '.($recommendationText ? '' : 'hide').'" data-url="'.\structure\StructureUi::urlConnected('/asset/:getRecommendedDuration', $eStructure).'">';
			$h .= $recommendationText;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les amortissements déduits fiscalement avant le réputé, pour un bien mis en service avant le premier
	 * exercice quand celui-ci est réputé (`Asset::acceptFiscalAmortizationBefore()`). Le bloc suit le compte et
	 * la date saisis (`Asset.toggleFiscalAmortizationBefore()`), et s'ouvre de lui-même avant le micro-BA, où le
	 * cumul est dû (`Asset::fiscalAmortizationBefore.before2016`). Une fiche reprise ne le montre pas : sa
	 * reprise couvre déjà ces années.
	 */
	private function getFiscalAmortizationBeforeBlock(\util\FormUi $form, Asset $eAsset): string {

		$block = $eAsset['fiscalAmortizationBeforeBlock'];

		if($block['isRendered'] === FALSE) {
			return '';
		}

		$isShown = $block['isShown'];
		$isOpen = $block['isOpen'];

		$h = '<div data-fiscal-amortization-before="'.$block['firstStartDate'].'" data-micro-from="'.AssetSetting::REPUTED_MICRO_FROM.'" data-amortizable="'.($eAsset['isAmortizableAccount'] ? '1' : '0').'" class="'.($isShown ? '' : 'hide').'">';

			$h .= '<div class="mb-1'.($block['isLocked'] ? ' hide' : '').'" data-fiscal-amortization-before-link><a onclick="Asset.showFiscalAmortizationBefore();" class="font-md" data-fiscal-amortization-before-icon>';
				$h .= \Asset::icon('chevron-down', ['class' => $isOpen ? '' : 'hide']).\Asset::icon('chevron-right', ['class' => $isOpen ? 'hide' : '']);
				$h .= ' ';
				// Le régime vers lequel le bien est passé est celui du premier exercice
				$h .= $block['isFirstCashReceipts'] ? s("Ce bien a été amorti au réel avant son passage au livre des recettes") : s("Ce bien a été amorti au réel avant son passage au micro");
			$h .= '</a></div>';

			$h .= '<div data-fiscal-amortization-before-part class="'.($isOpen ? '' : 'hide').'">';
				$h .= '<h3>'.s("Amortissement fiscal avant {siteName}").'</h3>';
				$h .= '<div class="util-block">';
					$h .= $form->dynamicGroups($eAsset, ['fiscalAmortizationBefore', 'reputedFrom']);
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Au livre des recettes, le mode fiscal est linéaire d'office (`Asset::fiscalMode.forced`) : seule la durée
	 * se saisit, et elle est due pour tout bien qui se déprécie (`Asset::fiscalDuration.missing`).
	 */
	private function getFiscalGroups(\util\FormUi $form, Asset $eAsset, bool $isCashReceipts): string {

		$fiscalDuration = $isCashReceipts ? 'fiscalDuration*' : 'fiscalDuration';

		return $form->dynamicGroups($eAsset, $isCashReceipts ? [$fiscalDuration] : ['fiscalMode*', $fiscalDuration], [
			$fiscalDuration => function($d) use($eAsset) {
				$form = new \util\FormUi();
				$d->append = $form->select('fiscalDurationScale', ['month' => s("mois"), 'year' => s("années")], $eAsset->exists() ? 'month' : 'year', ['required' => TRUE]);
			}
		]);

	}

	public function getDurationRecommandation(string $accountLabel, \Collection $cAmortizationDuration): string {

		foreach($cAmortizationDuration as $eAmortizationDuration) {

			if(\account\AccountLabelLib::isFromClass($accountLabel, $eAmortizationDuration['class'])) {

				$minYear = $eAmortizationDuration['durationMin'];
				$maxYear = $eAmortizationDuration['durationMax'];
				$minMonth = $minYear * 12 * (1 - AssetSetting::AMORTIZATION_DURATION_TOLERANCE);
				$maxMonth = $maxYear * 12 * (1 + AssetSetting::AMORTIZATION_DURATION_TOLERANCE);

				if($minYear === $maxYear) {

					return s(
						"La durée recommandée d'amortissement pour les immobilisations avec le numéro de compte {account} est de <b>{year} ans</b> (soit {minMonth} mois à {maxMonth} mois avec un écart de {tolerance}%).", [
						'year' => $minYear,
						'minMonth' => $minMonth,
						'maxMonth' => $maxMonth,
						'account' => '<b>'.encode($accountLabel).'</b>',
						'tolerance' => AssetSetting::AMORTIZATION_DURATION_TOLERANCE * 100,
					]);

				}

				return s(
					"La durée recommandée d'amortissement pour les immobilisations avec le numéro de compte {account} est de <b>{minYear} à {maxYear} ans</b> (soit {minMonth} mois à {maxMonth} mois avec un écart de {tolerance}%).", [
					'minYear' => $minYear,
					'maxYear' => $maxYear,
					'minMonth' => $minMonth,
					'maxMonth' => $maxMonth,
					'account' => '<b>'.encode($accountLabel).'</b>',
					'tolerance' => AssetSetting::AMORTIZATION_DURATION_TOLERANCE * 100,
				]);
			}

		}

		return '';
	}

	public function getTHead(bool $isPdf): string {

		$h = '<tr>';
			$h .= '<th class="" rowspan="2">'.AssetUi::p('accountLabel')->label.'</th>';
			$h .= '<th class="" rowspan="2">'.AssetUi::p('description')->label.'</th>';
			$h .= '<th class="text-center" colspan="2">'.s("Type").'</th>';
			$h .= '<th class="text-center" colspan="2">'.s("Durée (en mois)").'</th>';
			$h .= '<th class="text-center" rowspan="2">'.s("Date d'acquisition").'</th>';
			$h .= '<th class="text-center" rowspan="2">'.s("Date de mise en service").'</th>';
			// L'unité ne s'écrit qu'une fois par montant, et le PDF la porte dans chaque cellule
			$h .= '<th class="text-end" rowspan="2">'.($isPdf ? s("Valeur d'acquisition") : s("Valeur d'acquisition (€)")).'</th>';
			$h .= '<th class="text-end" rowspan="2">'.($isPdf ? s("Base amortissable") : s("Base amortissable (€)")).'</th>';
		$h .= '</tr>';
		$h .= '<tr>';
			$h .= '<th class="text-center" style="border-left: 0;">'.s("Eco").'</th>';
			$h .= '<th class="text-center" style="border-right: 0;">'.s("Fiscal").'</th>';
			$h .= '<th class="text-center" style="border-left: 0;">'.s("Eco").'</th>';
			$h .= '<th class="text-center" style="border-right: 0;">'.s("Fiscal").'</th>';
		$h .= '</tr>';

		return $h;
	}

	public function getPdfTBody(\structure\Structure $eStructure, \Collection $cAsset, string $type): string {

		$h = '';
		$total = 0;
		$totalAmortizable = 0;

		$totalByAccount = [];
		$lastAccount = NULL;

		foreach($cAsset as $eAsset) {

			if(isset($totalByAccount[$eAsset['accountLabel']]) === FALSE) {
				$totalByAccount[$eAsset['accountLabel']] = ['value' => 0, 'amortizableBase' => 0, 'accountNumber' => $eAsset['accountNumber'], 'description' => $eAsset['account?']()->fetch()['description']];
			}

			if($lastAccount !== NULL and $lastAccount !== $eAsset['accountLabel']) {
				$h .= $this->getPdfAccountTotal($lastAccount, $totalByAccount[$lastAccount]);
			}

			$amortizableBase = AssetLib::getAmortizableBase($eAsset, 'economic');

			$totalByAccount[$eAsset['accountLabel']]['value'] += $eAsset['value'];
			$totalByAccount[$eAsset['accountLabel']]['amortizableBase'] += $amortizableBase;

			$h .= '<tr>';
				$h .= '<td>';
					$h .= encode($eAsset['accountLabel']);
				$h .= '</td>';
				$h .= '<td>'.encode($eAsset['description']).'</td>';
				$h .= '<td class="text-center">';
					$h .= match($eAsset['economicMode']) {
						AssetElement::LINEAR => s("LIN"),
						AssetElement::DEGRESSIVE => s("DEG"),
						AssetElement::WITHOUT => s("SANS"),
					};
				$h .= '</td>';
				$h .= '<td class="text-center">';
					$h .= match($eAsset['fiscalMode']) {
						AssetElement::LINEAR => s("LIN"),
						AssetElement::DEGRESSIVE => s("DEG"),
						AssetElement::WITHOUT => s("SANS"),
					};
				$h .= '</td>';
				$h .= '<td class="text-center">';
					if($eAsset['economicDuration']) {
						$h .= $eAsset['economicDuration'];
					} else if($eAsset['economicMode'] !== AssetElement::WITHOUT) {
						$h .= \util\TextUi::none();
					}
				$h .= '</td>';
				$h .= '<td class="text-center">';
					if($eAsset['fiscalDuration']) {
						$h .= $eAsset['fiscalDuration'];
					} else if($eAsset['fiscalMode'] !== AssetElement::WITHOUT) {
						$h .= \util\TextUi::none();
					}
				$h .= '</td>';
				$h .= '<td class="text-center">';
					$h .= \util\DateUi::numeric($eAsset['acquisitionDate'], \util\DateUi::DATE);
				$h .= '</td>';
				$h .= '<td class="text-center">';
					if($eAsset['startDate']) {
						$h .= \util\DateUi::numeric($eAsset['startDate'], \util\DateUi::DATE);
					} else if($eAsset['economicMode'] === AssetElement::LINEAR) {
						// Seul le linéaire part de la mise en service (le dégressif part du mois d'acquisition) : ailleurs son absence n'est pas un manque
						$h .= \util\TextUi::none();
					}
				$h .= '</td>';
				$h .= '<td class="text-end">'.\util\TextUi::money($eAsset['value'], precision: 2).'</td>';
				$h .= '<td class="text-end">'.\util\TextUi::money($amortizableBase, precision: 2).'</td>';

			$h .= '</tr>';
			$total += $eAsset['value'];
			$totalAmortizable += $amortizableBase;

			$lastAccount = $eAsset['accountLabel'];

		}

		// Le dernier compte n'a pas de successeur pour déclencher son total : il se
		// fermait donc sans le sien, seul de tout le document à en manquer.
		if($lastAccount !== NULL) {
			$h .= $this->getPdfAccountTotal($lastAccount, $totalByAccount[$lastAccount]);
		}

		$h .= '<tr class="overview_line tr-bold pdf-tr-title text-upper">';
			$h .= '<td colspan="8">';
				$h .= match($type) {
					'asset' => s("Total immobilisations"),
					'grant' => s("Total subventions"),
				};
			$h .= '</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($total, precision: 2).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($totalAmortizable, precision: 2).'</td>';
		$h .= '</tr>';

		return $h;
	}

	private function getPdfAccountTotal(string $accountLabel, array $totals): string {

		$h = '<tr class="overview_group-total tr-bold">';
			$h .= '<td>'.encode($accountLabel).'</td>';
			$h .= '<td colspan="7">'.encode($totals['description']).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($totals['value'], precision: 2).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($totals['amortizableBase'], precision: 2).'</td>';
		$h .= '</tr>';

		return $h;

	}

	public function getAcquisitionTable(\structure\Structure $eStructure, \Collection $cAsset, string $type): string {

		if($cAsset->empty() === TRUE) {

				return '<div class="util-empty">'.s("Aucune fiche n'a encore été enregistrée").'</div>';

		}

		$h = '<div class="stick-sm util-overflow-lg">';

			$h .= '<table class="tr-even tr-hover">';

				$h .= '<thead class="thead-sticky">';
					$h .= $this->getTHead(FALSE);
				$h .= '</thead>';

				$h .= '<tbody>';

					$total = 0;
					$totalAmortizable = 0;

					foreach($cAsset as $eAsset) {

						$amortizableBase = AssetLib::getAmortizableBase($eAsset, 'economic');

						$h .= '<tr>';
							$h .= '<td>';
								$h .= '<div data-dropdown="bottom" data-dropdown-hover="true">';
									$h .= encode($eAsset['accountLabel']);
								$h .= '</div>';
								$h .= '<div class="dropdown-list">';
									$h .= '<span class="dropdown-item">'.encode($eAsset['accountNumber']).' '.encode($eAsset['account?']()->fetch($eStructure)['description']).'</span>';
								$h .= '</div>';
							$h .= '</td>';
							$h .= '<td><a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'">'.encode($eAsset['description']).'</a></td>';
							$h .= '<td class="text-center">';
								$h .= match($eAsset['economicMode']) {
									AssetElement::LINEAR => s("LIN"),
									AssetElement::DEGRESSIVE => s("DEG"),
									AssetElement::WITHOUT => s("SANS"),
								};
							$h .= '</td>';
							$h .= '<td class="text-center">';
								$h .= match($eAsset['fiscalMode']) {
									AssetElement::LINEAR => s("LIN"),
									AssetElement::DEGRESSIVE => s("DEG"),
									AssetElement::WITHOUT => s("SANS"),
								};
							$h .= '</td>';
							$h .= '<td class="text-center">';
								if($eAsset['economicDuration']) {
									$h .= $eAsset['economicDuration'];
								} else if($eAsset['economicMode'] !== AssetElement::WITHOUT) {
									$h .= \util\TextUi::none();
								}
							$h .= '</td>';
							$h .= '<td class="text-center">';
								if($eAsset['fiscalDuration']) {
									$h .= $eAsset['fiscalDuration'];
								} else if($eAsset['fiscalMode'] !== AssetElement::WITHOUT) {
									$h .= \util\TextUi::none();
								}
							$h .= '</td>';
							$h .= '<td class="text-center">';
								$h .= \util\DateUi::numeric($eAsset['acquisitionDate'], \util\DateUi::DATE);
							$h .= '</td>';
							$h .= '<td class="text-center">';
								if($eAsset['startDate']) {
									$h .= \util\DateUi::numeric($eAsset['startDate'], \util\DateUi::DATE);
								} else if($eAsset['economicMode'] === AssetElement::LINEAR) {
									// Seul le linéaire part de la mise en service (le dégressif part du mois d'acquisition) : ailleurs son absence n'est pas un manque
									$h .= \util\TextUi::none();
								}
							$h .= '</td>';
							$h .= '<td class="text-end t-highlight">'.$this->number($eAsset['value'], '', 2).'</td>';
							$h .= '<td class="text-end t-highlight">'.$this->number($amortizableBase, '', 2).'</td>';

						$h .= '</tr>';
						$total += $eAsset['value'];
						$totalAmortizable += $amortizableBase;

					}

					$h .= '<tr class="tr-bold">';
						$h .= '<td></td>';
						$h .= '<td>';
							$h .= match($type) {
								'asset' => s("Total immobilisations"),
								'grant' => s("Total subventions"),
							};
						$h .= '</td>';
						$h .= '<td></td>';
						$h .= '<td></td>';
						$h .= '<td></td>';
						$h .= '<td></td>';
						$h .= '<td></td>';
						$h .= '<td></td>';
						$h .= '<td class="text-end t-highlight">'.$this->number($total, '', 2).'</td>';
						$h .= '<td class="text-end t-highlight">'.$this->number($totalAmortizable, '', 2).'</td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}


	public function dispose(\structure\Structure $eStructure, Asset $eAsset, bool $isSaleOnDisposal, string $endedDateDefault, \Collection $cOperationSold = new \Collection(), \Collection $cAssetOtherPending = new \Collection(), ?float $vatRateDefault = NULL, ?string $dateSoldMin = NULL, ?array $endedDateRange = NULL, bool $isVatRateAsked = FALSE, ?float $amountSoldDefault = NULL): \Panel {

		\Asset::js('asset', 'asset.js');

		// L'exercice qui reçoit la sortie, que la page choisit (`read('dispose')`, `asset/page/index.p.php`)
		$eFinancialYearDisposal = $eAsset['eFinancialYearDisposal'];

		$h = new AssetUi()->getSummary($eStructure, $eAsset);

		// Le produit est déjà au journal : on le dit, on reprend son montant et sa date, et on ne
		// réclame pas une saisie qui a déjà eu lieu. La sortie du bilan que ce panneau écrit
		// (amortissements, valeur nette comptable, valeur brute) ne recoupe aucune de ces écritures.
		//
		// Plusieurs écritures possibles : une vente réglée en deux fois, ou détaillée ligne par ligne.
		// Leur somme est le prix de vente, et la dernière date celle où la cession s'achève.
		$amountSold = $cOperationSold->sum(fn($e) => $e['amount']);
		$dateSold = max($cOperationSold->getColumn('date') ?: [NULL]);

		if($cOperationSold->notEmpty()) {

			$h .= '<div class="util-block-info">';
				$h .= p(
					"Le produit de cession de <b>{amount}</b> est déjà enregistré au journal, en date du {date}.",
					"Les <b>{count}</b> écritures de produit de cession déjà enregistrées totalisent <b>{amount}</b>, la dernière en date du {date}.",
					$cOperationSold->count(),
					[
						'amount' => \util\TextUi::money($amountSold),
						'date' => \util\DateUi::numeric($dateSold),
					]
				);
				$h .= '<p>'.s("Enregistrez ici la sortie du bien du bilan : amortissement, valeur nette comptable et valeur brute, que la cession soit totale ou partielle.").'</p>';
			$h .= '</div>';

		}

		// La même vente en a soldé d'autres : on ne les ouvre pas d'office, on les nomme et on y mène.
		// Sans ça, l'utilisateur traite le premier bien et oublie les suivants jusqu'à la clôture.
		if($cAssetOtherPending->notEmpty()) {

			$content = p(
				"Cette vente solde aussi <b>{value}</b> autre immobilisation, qui reste à sortir du bilan :",
				"Cette vente solde aussi <b>{value}</b> autres immobilisations, qui restent à sortir du bilan :",
				$cAssetOtherPending->count()
			);

			$content .= '<ul>';

				foreach($cAssetOtherPending as $eAssetOther) {
					$content .= '<li>';
						$content .= '<a href="'.\structure\StructureUi::urlConnected('/asset/:dispose', $eStructure).'&id='.$eAssetOther['id'].'">';
							$content .= encode($eAssetOther['description']);
						$content .= '</a>';
					$content .= '</li>';
				}

			$content .= '</ul>';

			$h .= \main\DesignUi::getCallout('todo', $content);

		}

		$form = new \util\FormUi();

		// Les motifs que la page retient pour la structure, dans son ordre (`AssetLib::getDisposalReasons()`)
		$reasons = array_combine($eAsset['disposalReasons'], array_map(fn(string $reason) => AssetUi::getDisposalReasonLabel($eAsset, $reason), $eAsset['disposalReasons']));

		// Préselectionné quand le produit est déjà au journal : un compte de produit de cession ne peut
		// décrire qu'une vente. Le panneau se rend alors dans l'état de ce motif, que Asset.onchangeStatus()
		// ne peut pas poser au rendu : le pied, qui porte le bouton, se peint après le corps.
		$disposalReason = $cOperationSold->notEmpty() ? AssetElement::SALE : NULL;

		// Une vente déjà au journal n'a plus que sa sortie à enregistrer, ce que le bandeau du panneau annonce
		$submitLabels = [
			AssetElement::SALE => $cOperationSold->notEmpty() ? s("Enregistrer la sortie") : s("Enregistrer la vente"),
			AssetElement::CONTRIBUTION => s("Enregistrer l'apport"),
			AssetElement::WITHDRAWAL => s("Enregistrer le retrait"),
			AssetElement::SCRAPPING => $eAsset->isFinancial() ? s("Enregistrer l'annulation") : s("Enregistrer la mise au rebut"),
			AssetElement::LOSS => s("Enregistrer la sortie"),
			Asset::ASSOCIATE => s("Enregistrer la vente"),
		];

		$hasAmount = in_array($disposalReason, $eAsset['disposalAmountReasons'], TRUE);
		$hasAmountRequired = in_array($disposalReason, $eAsset['disposalAmountRequiredReasons'], TRUE);
		$hasThirdParty = in_array($disposalReason, $eAsset['disposalThirdPartyReasons'], TRUE);

		$h .= \main\DesignUi::getCallout('info', '', 'hide', ['id' => 'asset-dispose-information']);

		$dialogOpen = $form->openAjax(
			\structure\StructureUi::urlConnected('/asset/:doDispose', $eStructure),
			[
				'id' => 'panel-asset-dispose',
				'class' => 'panel-dialog'.($isSaleOnDisposal ? ' field-toggle-wrapper' : ''),
				'data-url-calculate' => \structure\StructureUi::urlConnected('/asset/:calculateDispose', $eStructure),
			]
		);

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('id', $eAsset['id']);

			// D'où l'on vient se transmet, ne se devine pas : le formulaire réémet ce que le lien
			// portait, et l'action le relit pour choisir où rendre la main.
			$h .= $form->hidden('origin', GET('origin'));
			$h .= $form->hidden('originFinancialYear', GET('originFinancialYear'));

			$h .= $form->asteriskInfo();

			$dateLabel = $this->getDisposeLabel(fn(?string $reason) => match($reason) {
				AssetElement::CONTRIBUTION => s("Date de l'apport"),
				AssetElement::WITHDRAWAL => s("Date du retrait"),
				AssetElement::LOSS => s("Date du sinistre ou du vol"),
				AssetElement::SCRAPPING => $eAsset->isFinancial() ? s("Date de l'annulation") : s("Date de cession"),
				AssetElement::SALE, Asset::ASSOCIATE, NULL => s("Date de cession"),
			}, $disposalReason);

			if($dateSoldMin === NULL) {

				$fields = $form->group(
					$dateLabel.' '.\util\FormUi::asterisk(),
					$form->date('endedDate', $endedDateDefault, attributes: [
						'min' => $eFinancialYearDisposal['startDate'],
						'max' => $eFinancialYearDisposal['endDate'],
						'onchange' => 'Asset.recalculate();',
					])
				);

			} else {

				// La borne est la consigne de saisie, sous le champ ; le remède pour la franchir n'en est pas
				// une et se lit sous le libellé.
				$fields = $form->group(
					$dateLabel.' '.\util\FormUi::asterisk().\util\FormUi::info(s("Pour une vente livrée avant son paiement, supprimez d'abord l'écriture du {value}.", \util\DateUi::numeric($dateSoldMin))),
					$form->date('endedDate', $endedDateDefault, attributes: [
						'min' => $endedDateRange[0],
						'max' => $endedDateRange[1],
						'onchange' => 'Asset.recalculate();',
					]).\util\FormUi::info(s("Pas avant le {value}, date de l'encaissement de la vente.", \util\DateUi::numeric($dateSoldMin)))
				);

			}

			// Cession partielle : le champ reste facultatif et se lit de lui-même. Le cocher aurait
			// demandé un aller-retour JS pour un cas où la valeur suffit à dire l'intention.
			//
			// Ce n'est pas le prix de vente, qui se saisit plus bas : c'est la part de la valeur
			// d'acquisition qui sort du bilan, seule façon de dire quelle fraction du bien est cédée.
			$fields .= $form->group(
				$eAsset->isFinancial() ? s("Part de la valeur d'acquisition cédée") : AssetUi::getValueLabel($eAsset, 'disposedValue'),
				$form->inputGroup(
					$form->number('disposedValue', attributes: [
						'placeholder' => \util\TextUi::money($eAsset['value']),
						'step' => '0.01',
						'min' => '0',
						'max' => $eAsset['value'],
						'onkeyup' => 'Asset.amountChange();',
					]).$form->unit('€')
				).\util\FormUi::info(
					s(
						"À remplir seulement pour une cession partielle. Laissé vide, le bien sort en entier, pour ses {value} de valeur d'acquisition.",
						\util\TextUi::money($eAsset['value'])
					)
				)
			);

			// Une société n'a que la vente pour céder un bien à son associé : la phrase l'y mène avant le choix du motif,
			// et le redit à la reprise, sans rien dire des autres motifs (décision 18)
			$fields .= $form->group(
				AssetUi::p('disposalReason')->label.' '.\util\FormUi::asterisk()
					.(in_array(Asset::ASSOCIATE, $eAsset['disposalReasons'], TRUE) ? \util\FormUi::info(
						s("Dans une société, la reprise d'un bien par un associé est une vente, enregistrée au prix convenu avec lui."),
						in_array($disposalReason, [NULL, Asset::ASSOCIATE], TRUE) ? '' : 'hide',
						'asset-dispose-associate-info'
					) : ''),
				$form->select('disposalReason', $reasons, $disposalReason, attributes: [
					'placeholder' => s("Choisir le motif de sortie"),
					'onchange' => 'Asset.onchangeStatus(this);',
					// Un motif posé par le serveur ne déclenche pas onchange : sans ce rappel au rendu,
					// les écritures ne se calculent jamais.
					...($disposalReason !== NULL ? ['onrender' => 'Asset.recalculate();'] : []),
					'data-amount-reasons' => implode(',', $eAsset['disposalAmountReasons']),
					'data-amount-required-reasons' => implode(',', $eAsset['disposalAmountRequiredReasons']),
					'data-third-party-reasons' => implode(',', $eAsset['disposalThirdPartyReasons']),
					'data-in-kind-reasons' => implode(',', $eAsset['disposalInKindReasons']),
				]),
			);

			// L'écran ne connaît que la valeur nette comptable, alors que le retrait se fait à la valeur vénale. Le prix
			// prérempli d'une part sociale de coopérative (`AssetLib::getAmountSoldDefault()`) dit d'où il vient.
			$fields .= $form->group(
				$this->getDisposeLabel(fn(?string $reason) => ($reason === NULL) ? AssetUi::getAmountSoldLabel($eAsset) : $this->getDisposalAmountLabel($eAsset, $reason), $disposalReason)
				.' <span data-amount-sold-required'.($hasAmountRequired ? '' : ' class="hide"').'>'.\util\FormUi::asterisk().'</span>'
				.($amountSoldDefault !== NULL ? \util\FormUi::info(s("Les parts sociales se remboursent à leur valeur nominale, sauf si les statuts de la coopérative en prévoient une autre."), ($disposalReason === AssetElement::SALE) ? '' : 'hide', 'asset-dispose-nominal-info') : ''),
				// Le nominal proposé, que `calculateDispose` compare au prix saisi pour le faire suivre la part cédée
				$form->hidden('amountSoldDefault', $cOperationSold->notEmpty() ? NULL : $amountSoldDefault)
				.$form->inputGroup(
				$form->number('amountSold', $cOperationSold->notEmpty() ? $amountSold : $amountSoldDefault).$form->unit('€'),
				)
				.\util\FormUi::info(s("La valeur du bien au jour du retrait, et non sa valeur nette comptable."), ($disposalReason === AssetElement::WITHDRAWAL) ? '' : 'hide', 'asset-dispose-withdrawal-info'),
				attributes: ['class' => $hasAmount ? '' : 'hide', 'onkeyup' => 'Asset.amountChange();'],
			);

			// À l'engagement, l'indemnité d'un sinistre s'écrit à cette date, que la page montre dès qu'un montant est saisi
			$fields .= $form->group(
				AssetUi::p('indemnityDate')->label.' '.\util\FormUi::asterisk().\util\FormUi::info(s("L'indemnité est enregistrée au journal à cette date.")),
				$form->date('indemnityDate', attributes: [
					'min' => $eFinancialYearDisposal['startDate'],
					'onchange' => 'Asset.recalculate();',
				]),
				attributes: ['class' => 'hide', 'data-wrapper' => 'indemnityDate']
			);

			$fields .= $form->group(
				$this->getDisposeLabel(fn(?string $reason) => match($reason) {
					AssetElement::CONTRIBUTION => s("Société bénéficiaire"),
					Asset::ASSOCIATE => s("Associé acquéreur"),
					AssetElement::SALE, AssetElement::WITHDRAWAL, AssetElement::SCRAPPING, AssetElement::LOSS, NULL => AssetUi::p('thirdParty')->label,
				}, $disposalReason),
				$form->dynamicField($eAsset, 'thirdParty'),
				attributes: ['class' => $hasThirdParty ? '' : 'hide', 'data-wrapper' => 'thirdPartyGroup']
			);

			$cGrant = $eAsset['cGrantAllocatable'] ?? new \Collection();

			// Rattraper le rattachement au moment où il compte : un bien cédé sans subvention
			// rattachée ne solde rien, et personne ne le saura. Affiché seulement si la structure
			// a une subvention disponible — la plupart n'en ont aucune.
			if($cGrant->notEmpty()) {

				$fields .= '<div class="mb-1"><a onclick="Asset.showGrantPart(this);" class="color-muted font-md" data-grant-icon>';
					$fields .= \Asset::icon('chevron-down', ['class' => 'hide']).\Asset::icon('chevron-right');
					$fields .= ' ';
					$fields .= s("Une subvention finance-t-elle cette immobilisation ?");
				$fields .= '</a></div>';

				$fields .= '<div data-grant-part class="hide">';

					$fields .= $form->group(
						s("Subvention"),
						$form->select(
							'grant',
							$cGrant->makeArray(fn($eGrant) => [
								'value' => $eGrant['id'],
								'label' => $eGrant['description'].' — '.s("{value} à affecter", \util\TextUi::money($eGrant['remainingAmount'] ?? 0)),
							]),
							attributes: ['placeholder' => s("Choisir la subvention"), 'onchange' => 'Asset.amountChange();']
						).\util\FormUi::info(s("Son solde non encore repris sera porté au résultat sur cet exercice."))
					);

					$fields .= $form->group(
						s("Montant financé par cette subvention (HT)"),
						$form->inputGroup(
							$form->number('grantAmount', attributes: ['step' => '0.01', 'min' => '0', 'onkeyup' => 'Asset.amountChange();']).$form->unit('€')
						)
					);

				$fields .= '</div>';

			}

			$isCashReceipts = $eFinancialYearDisposal->isCashReceipts();

			if($isSaleOnDisposal and $cOperationSold->empty() and $eAsset->hasSaleOperation()) {

				$fields .= $form->group(
					s("Enregistrer aussi l'écriture de vente ?").\util\FormUi::info(s("Le prix de vente est enregistré au journal à la date de la cession. Sur non, vous pourrez le faire plus tard depuis la fiche de l'immobilisation.")),
					$form->yesNo('saleOperation', 1).($isCashReceipts ? \util\FormUi::info(s("La vente sera inscrite au livre des recettes."), 'field-toggle') : ''),
					attributes: ['class' => 'hide', 'data-wrapper' => 'saleOperation']
				);

				$fields .= $this->getDisposeVatRateGroup(TRUE, $vatRateDefault, $disposalReason);

			} else if($isVatRateAsked or ($cOperationSold->empty() and $eAsset->hasSaleOperation())) {
				// Celui d'une vente sans taux proposé, ou d'un apport ou d'un retrait, que la page montre d'après la date saisie
				$fields .= $this->getDisposeVatRateGroup(FALSE, $vatRateDefault, $disposalReason);
			}

			// Le compte des titres d'un apport, que la page montre pour ce seul motif, et seulement si la sortie
			// les fait naître à la date saisie (`AssetLib::acceptDisposalTitles()`), que `calculateDispose` relit
			$titlesReasons = $eAsset['acceptDisposalTitles'] ? AssetElement::CONTRIBUTION : '';

			$fields .= $form->dynamicGroup($eAsset, 'accountNumber', function(\PropertyDescriber $d) use($eAsset, $titlesReasons) {
				$d->name = 'titlesAccount';
				$d->label = s("Compte des titres reçus");
				$d->asterisk = TRUE;
				$d->labelAfter = \util\FormUi::info(s("Le compte 261 vaut pour plus de 10 % du capital de la société, ou un lien durable avec elle. Sinon, choisissez 271."));
				$d->autocompleteDefault = $eAsset['eAccountTitles'];
				$d->autocompleteBody = ['classPrefixes' => \account\AccountSetting::FINANCIAL_ASSETS_CLASSES];
				$d->wrapper = 'titlesAccount';
				$d->group = ['class' => 'hide', 'data-dispose-reasons' => $titlesReasons];
			});

			$fields .= $this->getDisposeVatReversalGroup(NULL);

			$fields .= $form->group(
				s("Résultat de la cession"),
				'<div id="asset-dispose-result"></div>',
				attributes: ['class' => 'hide', 'data-wrapper' => 'result']
			);

			$fields .= $this->getDisposeFiscalGroup($eStructure, $eAsset, [], NULL);

			$fields .= $form->group(
				s("Écritures automatiquement créées à la validation"),
				'<div id="asset-dispose-table"></div>',
				attributes: ['class' => 'hide', 'data-wrapper' => 'operations']
			);

			$fields .= $this->getDisposeManualGroup($isSaleOnDisposal, '', TRUE);
			$fields .= $this->getDisposeSettlementGroup($isSaleOnDisposal, '', TRUE);

			// La ligne suit le champ du compte des titres, dont elle dit la conséquence
			$titles = [
				'icon' => 'box-arrow-in-right',
				'text' => s("<b>Les titres reçus</b> entreront à l'actif sur une nouvelle fiche, non amortie, pour la valeur d'apport."),
				'attributes' => ['id' => 'asset-dispose-titles', 'class' => 'hide', 'data-dispose-reasons' => $titlesReasons],
			];

			$h .= \main\DesignUi::getWeigh(
				'info',
				'box-arrow-right',
				s("Enregistrer la sortie de l'immobilisation {value}", encode($eAsset['description'])),
				NULL,
				// Le livre des recettes n'a pas de bilan, et la sortie n'y écrit ni amortissement ni valeur nette (AssetLib::dispose())
				$isCashReceipts
					? [
						['icon' => 'box-arrow-right', 'text' => s("<b>L'immobilisation {value}</b> sortira du registre des immobilisations.", encode($eAsset['description']))],
						['icon' => 'scissors', 'text' => s("<b>Une cession partielle</b> gardera sur cette fiche la valeur d'acquisition, l'historique et la part cédée, et créera une nouvelle fiche pour la part conservée.")],
						$titles,
					]
					: [
						['icon' => 'box-arrow-right', 'text' => s("<b>L'immobilisation {value}</b> sortira du bilan, et les écritures de cession seront enregistrées immédiatement.", encode($eAsset['description']))],
						['icon' => 'scissors', 'text' => $eAsset->isFinancial()
							? s("<b>Une cession partielle</b> gardera sur cette fiche la valeur d'acquisition, l'historique et la part cédée, et créera une nouvelle fiche pour la part conservée.")
							: s("<b>Une cession partielle</b> gardera sur cette fiche la valeur d'acquisition, l'historique et la part cédée, et créera une nouvelle fiche pour la part conservée, avec son plan d'amortissement.")],
						$titles,
					],
				[],
				FALSE
			);

			$h .= $fields;

		return new \Panel(
			id         : 'panel-asset-dispose',
			title      : s("Cession de l'immobilisation <b>{value}</b>", encode($eAsset['description'])),
			dialogOpen : $dialogOpen,
			dialogClose: $form->close(),
			body       : $h,
			footer     : $form->submit($disposalReason !== NULL ? $submitLabels[$disposalReason] : s("Enregistrer la sortie"), [
				'id' => 'submit-dispose-asset',
				'data-label-'.AssetElement::SALE => $submitLabels[AssetElement::SALE],
				'data-label-'.AssetElement::CONTRIBUTION => $submitLabels[AssetElement::CONTRIBUTION],
				'data-label-'.AssetElement::WITHDRAWAL => $submitLabels[AssetElement::WITHDRAWAL],
				'data-label-'.AssetElement::SCRAPPING => $submitLabels[AssetElement::SCRAPPING],
				'data-label-'.AssetElement::LOSS => $submitLabels[AssetElement::LOSS],
				'data-label-'.Asset::ASSOCIATE => $submitLabels[Asset::ASSOCIATE],
			]),
		);
	}

	public function disposeClosed(\structure\Structure $eStructure, Asset $eAsset): \Panel {

		$h = new AssetUi()->getSummary($eStructure, $eAsset);

		$h .= '<div class="util-block-info">';
			$h .= s("Un exercice déjà clôturé une fois ne peut plus recevoir de sortie de l'actif. Créez l'exercice comptable suivant pour y enregistrer celle-ci.");
		$h .= '</div>';

		return new \Panel(
			id   : 'panel-asset-dispose',
			title: s("Cession de l'immobilisation <b>{value}</b>", encode($eAsset['description'])),
			body : $h,
		);

	}

	/** La vente de titres est exonérée de TVA (`AssetLib::isSaleTaxable()`) : leurs montants ne sont pas hors taxe. */
	public function getDisposalAmountLabel(Asset $eAsset, ?string $disposalReason): string {

		if($eAsset->isFinancial()) {
			return match($disposalReason) {
				AssetElement::CONTRIBUTION => s("Valeur d'apport"),
				AssetElement::WITHDRAWAL => s("Valeur vénale"),
				AssetElement::LOSS => s("Indemnité d'assurance"),
				AssetElement::SALE, Asset::ASSOCIATE, AssetElement::SCRAPPING, NULL => s("Prix de vente"),
			};
		}

		return match($disposalReason) {
			AssetElement::CONTRIBUTION => s("Valeur d'apport (HT)"),
			AssetElement::WITHDRAWAL => s("Valeur vénale (HT)"),
			AssetElement::LOSS => s("Indemnité d'assurance"),
			AssetElement::SALE, Asset::ASSOCIATE, AssetElement::SCRAPPING, NULL => s("Prix de vente (HT)"),
		};

	}

	public function getDisposeResult(array $disposal, Asset $eAsset): string {

		$h = '<dl class="util-presentation util-presentation-2">';

			if($disposal['amortization'] > 0) {
				$h .= '<dt>'.s("Amortissement de l'exercice jusqu'à cette date").'</dt>';
				$h .= '<dd>'.\util\TextUi::money($disposal['amortization']).'</dd>';
			}

			$h .= '<dt>'.s("Valeur nette comptable à la date de cession").'</dt>';
			$h .= '<dd>'.\util\TextUi::money($disposal['netValue']).'</dd>';

			if($disposal['amountSold'] !== NULL) {

				$h .= '<dt>'.$this->getDisposalAmountLabel($eAsset, $disposal['disposalReason']).'</dt>';
				$h .= '<dd>'.\util\TextUi::money($disposal['amountSold']).'</dd>';

				$h .= AssetUi::getDisposalResultPresentation($disposal['result']);

			}

		$h .= '</dl>';

		if($disposal['amortization'] > 0) {
			$h .= \util\FormUi::info(s("L'amortissement court jusqu'à la date de sortie saisie et fixe la valeur nette comptable, qui change donc avec la date."));
		}

		return $h;

	}

	/**
	 * La plus-value ou la moins-value fiscale de la sortie simulée, sous son résultat comptable, que la
	 * page remplace en entier à chaque calcul : son libellé dit le sens du résultat.
	 */
	public function getDisposeFiscalGroup(\structure\Structure $eStructure, Asset $eAsset, array $disposal, ?float $fiscalNetValue, array $exemption = [], ?array $fiscalNetValueCalculation = NULL): string {

		$uiAsset = new AssetUi();

		if($uiAsset->hasFiscalDisposal($disposal) === FALSE) {
			return new \util\FormUi()->group(
				NULL,
				'',
				attributes: ['class' => 'hide', 'data-wrapper' => 'fiscal']
			);
		}

		return new \util\FormUi()->group(
			$uiAsset->getFiscalDisposalTitle($disposal),
			'<div>'.$uiAsset->getFiscalDisposalValues($eStructure, $eAsset, $disposal, $fiscalNetValue, $fiscalNetValueCalculation).$uiAsset->getFiscalExemption($eStructure, $exemption, FALSE).'</div>',
			attributes: ['data-wrapper' => 'fiscal']
		);

	}

	public function getDisposeManualGroup(bool $isSaleOnDisposal, string $content, bool $hide, ?string $disposalReason = NULL): string {

		return new \util\FormUi()->group(
			match($disposalReason) {
				AssetElement::CONTRIBUTION => s("Écriture de l'apport, créée à la validation"),
				AssetElement::WITHDRAWAL => s("Écriture du retrait, créée à la validation"),
				AssetElement::LOSS => $isSaleOnDisposal
					? s("Écriture de l'indemnité, créée à la validation")
					: s("À enregistrer vous-même, depuis l'opération bancaire"),
				AssetElement::SALE, Asset::ASSOCIATE, AssetElement::SCRAPPING, NULL => $isSaleOnDisposal
					? s("Écriture de la vente")
					: s("À enregistrer vous-même, depuis l'opération bancaire"),
			},
			'<div id="asset-dispose-manual">'.$content.'</div>',
			attributes: ['class' => $this->getDisposeSaleGroupClass($isSaleOnDisposal, $hide, $disposalReason), 'data-wrapper' => 'manual']
		);

	}

	/**
	 * Le reversement de la TVA déduite à l'achat, quand la sortie le rend dû (AssetLib::writeVatReversal()).
	 * Masqué tant qu'aucun montant n'est proposé : la page le pose à la date de sortie saisie, et ce groupe
	 * remplace alors celui du panneau.
	 *
	 * Les deux champs cachés renvoient au serveur ce que le groupe montre, l'état affiché et le montant
	 * proposé : c'est lui qui décide de le redessiner (AssetLib::isVatReversalRender()), jamais à chaque
	 * frappe. Aucune écriture ne les lit.
	 */
	public function getDisposeVatReversalGroup(?float $vatReversal): string {

		$form = new \util\FormUi();

		return $form->group(
			AssetUi::p('vatReversal')->label,
			$form->hidden('vatReversalShown', (int)($vatReversal !== NULL)).
			$form->hidden('vatReversalDefault', $vatReversal).
			$form->inputGroup(
				$form->number('vatReversal', $vatReversal, attributes: ['step' => '0.01', 'min' => '0', 'onkeyup' => 'Asset.amountChange();']).$form->unit('€')
			),
			attributes: ['class' => $vatReversal === NULL ? 'hide' : '', 'data-wrapper' => 'vatReversal']
		);

	}

	public function getDisposeSettlementGroup(bool $isSaleOnDisposal, string $content, bool $hide, ?string $disposalReason = NULL): string {

		return new \util\FormUi()->group(
			match($disposalReason) {
				AssetElement::CONTRIBUTION => s("Puis, depuis l'opération bancaire de la TVA versée par la société"),
				AssetElement::LOSS => s("Puis, depuis l'opération bancaire de l'indemnité"),
				AssetElement::SALE, AssetElement::WITHDRAWAL, Asset::ASSOCIATE, AssetElement::SCRAPPING, NULL => s("Puis, depuis l'opération bancaire de la vente"),
			},
			'<div id="asset-dispose-settlement">'.$content.'</div>',
			attributes: ['class' => $this->getDisposeSaleGroupClass($isSaleOnDisposal, $hide, $disposalReason), 'data-wrapper' => 'settlement']
		);

	}

	/**
	 * Seule une vente que le panneau écrit lie ces écritures au oui / non : la règle `field-toggle` de
	 * `component.css` les masquerait sinon sur un « non » resté coché, aux encaissements où elles sont à saisir.
	 * Un apport ou un retrait s'écrit sans qu'on le demande, et la page le rend donc avec `$isSaleOnDisposal` à faux.
	 * L'indemnité d'un sinistre n'a pas non plus de oui / non : la sortie l'écrit dès que sa date est saisie.
	 */
	protected function getDisposeSaleGroupClass(bool $isSaleOnDisposal, bool $hide, ?string $disposalReason): string {

		$isToggled = ($isSaleOnDisposal and $disposalReason !== AssetElement::LOSS);

		return implode(' ', array_filter([$hide ? 'hide' : '', $isToggled ? 'field-toggle' : '']));

	}

	/**
	 * Un libellé qui suit le motif choisi, sans attendre le serveur : chaque motif porte le sien en
	 * `data-label-*`, que `Asset.onchangeStatus()` pose au changement.
	 */
	protected function getDisposeLabel(\Closure $label, ?string $disposalReason): string {

		$h = '<span data-dispose-label';

		foreach([...AssetElement::model()->getPropertyEnum('disposalReason'), Asset::ASSOCIATE] as $reason) {
			$h .= ' data-label-'.$reason.'="'.encode($label($reason)).'"';
		}

		$h .= '>'.$label($disposalReason).'</span>';

		return $h;

	}

	/**
	 * La bascule de TVA des règlements de cession saisis à l'affectation d'une opération bancaire, sous
	 * la grille et sur ses colonnes. Un règlement qui solde la cession d'un coup n'a pas de phrase : le
	 * tableau suffit.
	 */
	public function getVatFlip(\Collection $cAsset): string {

		if($cAsset->empty()) {
			return '';
		}

		$cOperationFlip = new \Collection();
		$info = '';

		foreach($cAsset as $eAsset) {

			foreach($eAsset['cOperationFlip'] as $eOperationFlip) {
				$cOperationFlip->append($eOperationFlip);
			}

			if($eAsset['amountLeft'] > 0.0) {
				$info .= '<div class="form-info">'.s("Règlement de {amount} sur {total} TTC, il reste {left} à régler.", [
					'amount' => \util\TextUi::money($eAsset['settled']),
					'total' => \util\TextUi::money($eAsset['amountIncludingVat']),
					'left' => \util\TextUi::money($eAsset['amountLeft']),
				]).'</div>';
			} else if($eAsset['settled'] < $eAsset['amountIncludingVat']) {
				$info .= '<div class="form-info">'.s("Règlement des {amount} qui restaient à régler sur {total} TTC.", [
					'amount' => \util\TextUi::money($eAsset['settled']),
					'total' => \util\TextUi::money($eAsset['amountIncludingVat']),
				]).'</div>';
			}

		}

		if($cOperationFlip->empty()) {
			return '';
		}

		$h = '<div class="operation-create-vat-flip">';
			$h .= '<div class="operation-create-vat-flip-label">'.s("TVA de la vente devenue exigible").'</div>';
			$h .= '<div>'.$this->getOperationsTable($cOperationFlip, $this->isDated($cOperationFlip)).$info.'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La pièce de la vente saisie depuis l'opération bancaire, sous la grille et sur ses colonnes, avec la
	 * forme de la bascule de TVA d'un règlement.
	 */
	public function getSaleFromCashflow(\Collection $cOperation, bool $isIndemnity = FALSE): string {

		if($cOperation->empty()) {
			return '';
		}

		$h = '<div class="operation-create-vat-flip">';
			$h .= '<div class="operation-create-vat-flip-label">'.($isIndemnity ? s("Écriture de l'indemnité") : s("Écriture de la vente")).'</div>';
			$h .= '<div>'.$this->getOperationsTable($cOperation, $this->isDated($cOperation)).'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Dans les panneaux de cession et de vente, chaque écriture est à la date de cession, que le panneau
	 * affiche déjà : la colonne Date n'y sert pas, et la retirer aligne les tables empilées du panneau.
	 */
	public function getPanelOperationsTable(\Collection $cOperation): string {

		return $this->getOperationsTable($cOperation, FALSE);

	}

	/**
	 * Sous la grille d'une opération bancaire, la date de la pièce est celle que la ligne saisit, et le
	 * champ peut être vide le temps de la saisie : la colonne ne se montre que si chaque écriture en a une.
	 */
	protected function isDated(\Collection $cOperation): bool {

		return $cOperation->find(fn($eOperation) => $eOperation['date'] === NULL)->empty();

	}

	/**
	 * Une seule forme pour toutes les pièces : en table-layout fixed, les colonnes de deux tables
	 * empilées tombent au même endroit, et sur téléphone la date et le libellé s'effacent pour garder les
	 * montants.
	 */
	protected function getOperationsTable(\Collection $cOperation, bool $displayDate): string {

		$operationTable = '<table class="tr-even tr-hover asset-operations">';

			$operationTable .= '<thead>';
				$operationTable .= '<tr>';
					if($displayDate) {
						$operationTable .= '<th class="hide-sm-down asset-operations-date">'.s("Date").'</th>';
					}
					$operationTable .= '<th class="asset-operations-account">'.s("Numéro de compte").'</th>';
					$operationTable .= '<th class="hide-sm-down">'.s("Libellé").'</th>';
					$operationTable .= '<th class="text-end asset-operations-amount">'.s("Débit (€)").'</th>';
					$operationTable .= '<th class="text-end asset-operations-amount">'.s("Crédit (€)").'</th>';
				$operationTable .= '</tr>';
			$operationTable .= '</thead>';

			$operationTable .= '<tbody>';
				foreach($cOperation as $eOperation) {

					$operationTable .= '<tr>';
						if($displayDate) {
							$operationTable .= '<td class="hide-sm-down">'.\util\DateUi::numeric($eOperation['date']).'</td>';
						}
						$operationTable .= '<td><span class="badge badge-reference">'.encode($eOperation['accountLabel']).'</span></td>';
						$operationTable .= '<td class="hide-sm-down">'.encode($eOperation['description']).'</td>';
						$operationTable .= '<td class="text-end">'.match($eOperation['type']) {
							\journal\Operation::CREDIT => '',
							\journal\Operation::DEBIT => \util\TextUi::money($eOperation['amount']),
						}.'</td>';
						$operationTable .= '<td class="text-end">'.match($eOperation['type']) {
							\journal\Operation::DEBIT => '',
							\journal\Operation::CREDIT => \util\TextUi::money($eOperation['amount']),
						}.'</td>';
					$operationTable .= '</tr>';

				}
			$operationTable .= '</tbody>';
		$operationTable .= '</table>';

		return $operationTable;
	}

	/**
	 * Le champ du taux du panneau Céder, masqué jusqu'à ce que `calculateDispose` le montre. Celui d'une vente
	 * que le panneau écrit suit le oui / non (`getDisposeSaleGroupClass()`), celui d'une vente seulement
	 * demandée ne le suit pas. La page le redessine quand le défaut de la date saisie change
	 * (`AssetLib::isSaleVatRateRender()`).
	 */
	public function getDisposeVatRateGroup(bool $isSaleOnDisposal, ?float $vatRateDefault, ?string $disposalReason = NULL): string {

		$form = new \util\FormUi();

		// Les deux cachés se rendent avec le champ, de la même valeur : ils disent à `calculateDispose` que le
		// panneau a ce champ, et si la saisie est restée au défaut proposé (`AssetLib::isSaleVatRateRender()`).
		$hidden = $form->hidden('vatRateShown', 1).$form->hidden('vatRateDefault', $vatRateDefault);

		$label = $this->getDisposeLabel(fn(?string $reason) => match($reason) {
			AssetElement::CONTRIBUTION => s("Taux de TVA de l'apport"),
			AssetElement::WITHDRAWAL => s("Taux de TVA du retrait"),
			AssetElement::SALE, Asset::ASSOCIATE, AssetElement::SCRAPPING, AssetElement::LOSS, NULL => AssetUi::p('vatRate')->label,
		}, $disposalReason);

		return $this->getSaleVatRateGroup($form, $vatRateDefault, [
			'class' => $this->getDisposeSaleGroupClass($isSaleOnDisposal, TRUE, $disposalReason),
			'onkeyup' => 'Asset.amountChange();',
		], $hidden, $label);

	}

	protected function getSaleVatRateGroup(\util\FormUi $form, ?float $vatRate, array $attributes, string $hidden = '', ?string $label = NULL): string {

		return $form->group(
			($label ?? AssetUi::p('vatRate')->label).' '.\util\FormUi::asterisk(),
			$hidden.
			$form->inputGroup(
				$form->number('vatRate', $vatRate, attributes: ['step' => '0.01', 'min' => '0', 'max' => '100']).$form->unit('%')
			),
			attributes: $attributes + ['data-wrapper' => 'vatRate']
		);

	}

	public function sale(\structure\Structure $eStructure, Asset $eAsset, ?float $vatRate, array $saleOperations): \Panel {

		\Asset::js('asset', 'asset.js');

		$form = new \util\FormUi();

		$h = '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';
				$h .= '<dt>'.s("Date de cession").'</dt>';
				$h .= '<dd>'.\util\DateUi::numeric($eAsset['endedDate']).'</dd>';
				$h .= '<dt>'.$this->getDisposalAmountLabel($eAsset, AssetElement::SALE).'</dt>';
				$h .= '<dd>'.\util\TextUi::money($eAsset['amountSold']).'</dd>';
				if($eAsset['thirdParty']->notEmpty()) {
					$h .= '<dt>'.AssetUi::p('thirdParty')->label.'</dt>';
					$h .= '<dd>'.encode($eAsset['thirdParty']['name']).'</dd>';
				}
				if($eAsset['isSaleTaxable']) {
					$h .= '<dt>'.AssetUi::p('acquisitionVat')->label.'</dt>';
					$h .= '<dd>'.AssetUi::p('acquisitionVat')->values[$eAsset['acquisitionVat']].'</dd>';
				}
			$h .= '</dl>';
		$h .= '</div>';

		$dialogOpen = $form->openAjax(
			\structure\StructureUi::urlConnected('/asset/:doSale', $eStructure),
			[
				'id' => 'panel-asset-sale',
				'class' => 'panel-dialog',
				'data-url-calculate' => \structure\StructureUi::urlConnected('/asset/:calculateSale', $eStructure),
			]
		);

			$h .= $form->hidden('structure', $eStructure);
			$h .= $form->hidden('id', $eAsset);
			$h .= $form->hidden('origin', GET('origin'));
			$h .= $form->hidden('originFinancialYear', GET('originFinancialYear'));

			if($eAsset['isSaleTaxable']) {
				$h .= $this->getSaleVatRateGroup($form, $vatRate, ['onkeyup' => 'Asset.saleChange();']);
			}

			$h .= $form->group(
				s("Écriture de la vente"),
				'<div id="asset-sale-table">'.$this->getPanelOperationsTable($saleOperations['sale']).'</div>',
				attributes: ['class' => $saleOperations['sale']->empty() ? 'hide' : '', 'data-wrapper' => 'sale']
			);

			$h .= $form->group(
				s("Puis, depuis l'opération bancaire de la vente"),
				'<div id="asset-sale-settlement">'.$this->getPanelOperationsTable($saleOperations['settlement']).'</div>',
				attributes: ['class' => $saleOperations['settlement']->empty() ? 'hide' : '', 'data-wrapper' => 'settlement']
			);

			$h .= $form->group(content: $form->submit(s("Créer l'écriture de vente")));

		return new \Panel(
			id         : 'panel-asset-sale',
			title      : s("Écriture de vente de l'immobilisation <b>{value}</b>", encode($eAsset['description'])),
			dialogOpen : $dialogOpen,
			dialogClose: $form->close(),
			body       : $h,
		);

	}


	public function listForClosing(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cAsset): string {

		$tableContent = '';
		$byAccount = [];
		$total = 0.0;
		$nAsset = 0;

		foreach($cAsset as $eAsset) {

			$currentPeriod = NULL;
			foreach($eAsset['table'] as $period) {
				if(
					$period['financialYear']['startDate'] === $eFinancialYear['startDate'] and
					$period['financialYear']['endDate'] === $eFinancialYear['endDate']
				) {
					$currentPeriod = $period;
					break;
				}
			}

			if($currentPeriod === NULL) {
				continue;
			}

			$tableContent .= '<tr id="'.$eAsset['id'].'">';

				$tableContent .= '<td>';
					$tableContent .= '<div data-dropdown="bottom" data-dropdown-hover="true">';
						$tableContent .= encode($eAsset['accountLabel']);
					$tableContent .= '</div>';
					$tableContent .= '<div class="dropdown-list">';
					$tableContent .= '<span class="dropdown-item">'.encode($eAsset['accountNumber']).' '.encode($eAsset['account?']()->fetch($eStructure)['description']).'</span>';
					$tableContent .= '</div>';
				$tableContent .= '</td>';
				$tableContent .= '<td><a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'">'.encode($eAsset['description']).'</a></td>';
				$tableContent .= '<td class="text-end t-highlight">'.\util\TextUi::money($period['base']).'</td>';
				$tableContent .= '<td class="text-end t-highlight">'.\util\TextUi::money($period['amortizationValue']).'</td>';
				$tableContent .= '<td class="text-end t-highlight">'.\util\TextUi::money($period['endValue']).'</td>';
				$tableContent .= '<td class="text-center">';
					foreach($eAsset['operations'] as $eOperation) {
						if($eOperation['type'] === \journal\Operation::DEBIT) {
							$tableContent .= '<div>'.$eOperation['accountLabel'].'</div>';
						}
					}
				$tableContent .= '</td>';
				$tableContent .= '<td class="text-center">';
					foreach($eAsset['operations'] as $eOperation) {
						if($eOperation['type'] === \journal\Operation::CREDIT) {
							$tableContent .= '<div>'.$eOperation['accountLabel'].'</div>';
						}
					}
				$tableContent .= '</td>';

			$tableContent .= '</tr>';

			// L'en-tête se lit sur les écritures proposées, jamais sur la période du plan : une fiche
			// cédée dans l'exercice a déjà sa dotation au journal et n'en propose aucune.
			$cOperationCharge = $eAsset['operations']->find(
				fn($eOperation) => $eOperation['type'] === \journal\Operation::DEBIT
					and \account\AccountLabelLib::isChargeClass($eOperation['accountLabel'])
			);

			if($cOperationCharge->empty()) {
				continue;
			}

			$nAsset++;

			foreach($cOperationCharge as $eOperation) {

				$account = $eOperation['accountLabel'];

				$byAccount[$account] ??= ['count' => 0, 'amount' => 0.0, 'class' => mb_substr($eAsset['accountLabel'], 0, 3)];
				$byAccount[$account]['count']++;
				$byAccount[$account]['amount'] += $eOperation['amount'];

				$total += $eOperation['amount'];

			}

		}

		if(mb_strlen($tableContent) === 0) {
			return '';
		}

		$h = '';

		arsort($byAccount);

		// Le numéro d'un compte de dotation est composé — la classe 6811x suivie du préfixe de
		// l'immobilisation — donc illisible seul. C'est la classe d'immobilisation qui le nomme.
		$cAccountClass = \account\AccountLib::askByClasses(array_column($byAccount, 'class'));

		// Le détail tient sous une pile : la clôture n'a pas besoin de dérouler soixante-dix lignes
		// pour dire ce qu'elle va écrire, le total et la ventilation par compte suffisent à valider.
		$layers = min(count($byAccount) - 1, 3);

		$h .= '<div class="util-deck '.($layers > 0 ? 'util-deck-'.$layers : '').' mb-2">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				'<div class="util-icon util-icon-sm util-icon-round util-icon-accounting">'.\Asset::icon('journal-bookmark').'</div>',
				p("{value} dotation aux amortissements", "{value} dotations aux amortissements", $nAsset),
				s("{amount} sur {value}", [
					'amount' => \util\TextUi::money($total),
					'value' => p("{value} compte", "{value} comptes", count($byAccount)),
				]),
				toggle: \main\DesignUi::getDeckToggle()
			);

			$h .= '<div class="util-deck-fold">';

				foreach($byAccount as $account => $line) {

					$eAccountClass = $cAccountClass->find(fn($e) => $e['class'] === $line['class'], limit: 1, default: new \account\Account());

					$h .= '<div class="util-deck-row">';
						$h .= '<span class="util-deck-row-name">';
							$h .= encode($account);
							if($eAccountClass->notEmpty()) {
								$h .= ' <span class="color-muted">'.encode($eAccountClass['description']).'</span>';
							}
						$h .= '</span>';
						$h .= '<span class="color-muted asset-closing-count">'.p("{value} fiche", "{value} fiches", $line['count']).'</span>';
						$h .= '<span class="t-highlight asset-closing-amount">'.\util\TextUi::money($line['amount']).'</span>';
					$h .= '</div>';

				}

				$h .= '<div class="util-deck-content">';

					$h .= '<div class="stick-sm util-overflow-sm">';

			$h .= '<table class="financial-year-asset-table tr-even tr-hover">';

				$h .= '<thead>';

					$h .= '<tr>';

						$h .= '<th rowspan="2">'.s("Numéro de compte").'</th>';
						$h .= '<th rowspan="2">'.s("Immobilisation").'</th>';
						$h .= '<th rowspan="2" class="text-end">'.s("Base amortissable").'</th>';
						$h .= '<th rowspan="2" class="text-end">'.s("Amortissement économique").'</th>';
						$h .= '<th rowspan="2" class="text-end">'.s("VNC fin").'</th>';
						$h .= '<th colspan="2" class="text-center">'.s("Écritures proposées").'</th>';

					$h .= '</tr>';

					$h .= '<tr>';

						$h .= '<th class="text-center">'.s("Numéro de compte Débit").'</th>';
						$h .= '<th class="text-center">'.s("Numéro de compte Crédit").'</th>';

					$h .= '</tr>';

				$h .= '</thead>';

				$h .= '<tbody>';

					$h .= $tableContent;

				$h .= '</tbody>';

			$h .= '</table>';

					$h .= '</div>';

				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;
	}

	public function listGrantsForClosing(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cAssetGrant): string {

		$hasData = FALSE;
		$nGrant = 0;
		$total = 0.0;
		$catchUp = 0.0;
		$isAmortizationMissing = FALSE;

		$h = '';

		$h .= '<div class="stick-sm util-overflow-sm">';

			$h .= '<table class="financial-year-stock-table tr-even tr-hover">';

				$h .= '<thead>';

					$h .= '<tr>';

						$h .= '<th rowspan="2">'.s("Numéro compte").'</th>';
						$h .= '<th rowspan="2">'.s("Immobilisation").'</th>';
						$h .= '<th rowspan="2" class="text-end">'.s("Base amortissable").'</th>';
						$h .= '<th rowspan="2" class="text-end">'.s("Amortissement économique").'</th>';
						$h .= '<th rowspan="2" class="text-end">'.s("VNC fin").'</th>';
						$h .= '<th colspan="2" class="text-center">'.s("Écritures").'</th>';

					$h .= '</tr>';

					$h .= '<tr>';

						$h .= '<th class="text-center">'.s("Numéro de compte Débit").'</th>';
						$h .= '<th class="text-center">'.s("Numéro de compte Crédit").'</th>';

					$h .= '</tr>';

				$h .= '</thead>';

				$h .= '<tbody>';
					foreach($cAssetGrant as $eAsset) {

						$isAmortizationMissing = ($isAmortizationMissing or $eAsset['isAmortizationMissing']);

						$currentPeriod = $eAsset['closingPeriod'];

						if($currentPeriod === []) {
							continue;
						}

						$hasData = TRUE;
						$nGrant++;
						$total += $currentPeriod['amortizationValue'];
						$catchUp += (float)$currentPeriod['catchUp'];

						$h .= '<tr id="'.$eAsset['id'].'">';

							$h .= '<td>';
								$h .= '<div data-dropdown="bottom" data-dropdown-hover="true">';
									$h .= encode($eAsset['accountLabel']);
								$h .= '</div>';
								$h .= '<div class="dropdown-list">';
								$h .= '<span class="dropdown-item">'.encode($eAsset['accountNumber']).' '.encode($eAsset['account?']()->fetch($eStructure)['description']).'</span>';
								$h .= '</div>';
							$h .= '</td>';
							$h .= '<td><a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'">'.encode($eAsset['description']).'</a></td>';
							$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($currentPeriod['base']).'</td>';
							$h .= '<td class="text-end t-highlight">';
								$h .= \util\TextUi::money($currentPeriod['amortizationValue']);
								if($currentPeriod['catchUp'] !== NULL) {
									$h .= '<div class="util-annotation">'.s("dont {value} au titre des exercices précédents", \util\TextUi::money($currentPeriod['catchUp'])).'</div>';
								}
							$h .= '</td>';
							$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($currentPeriod['endValue']).'</td>';
							$h .= '<td class="text-center">';
								foreach($eAsset['operations'] as $eOperation) {
									if($eOperation['type'] === \journal\Operation::DEBIT) {
										$h .= '<div>'.$eOperation['accountLabel'].'</div>';
									}
								}
								$h .= '</td>';
								$h .= '<td class="text-center">';
								foreach($eAsset['operations'] as $eOperation) {
									if($eOperation['type'] === \journal\Operation::CREDIT) {
										$h .= '<div>'.$eOperation['accountLabel'].'</div>';
									}
								}
							$h .= '</td>';

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		if($hasData === FALSE) {

			if($isAmortizationMissing === FALSE) {
				return '';
			}

			// Seule la mention reste à dire, aucune reprise n'est à écrire
			$h = '';

		}

		if($catchUp > 0) {

			$h .= '<div class="util-block-info mt-1">';
				$h .= '<p>'.s("{value} correspondent à l'amortissement des biens sur les exercices précédents, que la subvention n'avait pas encore suivi. Ce montant est repris en une seule fois dans le résultat de cet exercice.", \util\TextUi::money($catchUp)).'</p>';
				if($eFinancialYear['taxSystem'] === \financialYear\FinancialYear::MICRO_BA) {
					$h .= '<p>'.s("Au micro-BA, cette reprise n'a aucun effet sur votre impôt.").'</p>';
				} else if($eFinancialYear->isMicro() === FALSE) {
					$h .= '<p>'.s("Si vous avez opté pour l'étalement de la subvention, l'administration fiscale compte la reprise exercice par exercice. Demandez à votre service des impôts des entreprises sur quel exercice cette part est imposable.").'</p>';
				}
			$h .= '</div>';

		}

		if($isAmortizationMissing) {

			$h .= '<div class="util-block-info mt-1">';
				$h .= '<p>'.s("Des biens financés par ces subventions n'ont pas de dotation enregistrée sur tous leurs exercices passés. La part de subvention correspondante n'est pas reprise dans le résultat. Si ces amortissements ont été pratiqués avant votre arrivée sur {siteName}, saisissez leur cumul sur la fiche du bien.").'</p>';
			$h .= '</div>';

		}

		return \financialYear\FinancialYearUi::closeWriting(
			'gift',
			p("{value} étalement de subvention", "{value} étalements de subvention", $nGrant),
			\util\TextUi::money($total),
			$h,
			$nGrant
		);

	}

}
?>
