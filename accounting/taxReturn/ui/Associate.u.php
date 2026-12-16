<?php
namespace taxReturn;

class AssociateUi {

	public function __construct() {
		\Asset::js('taxReturn', 'associate.js');
	}

	public static function urlCreate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':createAssociate'.($eThirdParty->empty() ? '' : '?thirdParty='.$eThirdParty['id']);
	}

	public static function urlUpdate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Associate $eAssociate): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':updateAssociate?id='.$eAssociate['id'];
	}

	public static function urlDo(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $action): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':'.$action;
	}

	/**
	 * La liste des associés de la 2139-Ter, celle du cadre C du 2143-SD, dont la naissance n'est pas saisie parce que,
	 * sans dépôt EDI, rien ne la transmettrait (C1 du lot 2143), ou celle du 2033-F, qui ne demande ni la naissance ni la rémunération statutaire (R4 du lot 2065) : sans
	 * naissance, chaque ligne dit la nature de l'associé.
	 */
	public function getList(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form, \Collection $cAssociate, array $accounts, \Collection $cThirdPartyProposed, \financialYear\FinancialYear $eFinancialYearCopied, bool $isWritable): string {

		$uiTaxReturn = new TaxReturnUi();

		$h = '<div id="tax-return-associates">';

		if(
			$cAssociate->empty() and
			$cThirdPartyProposed->empty()
		) {

			$header = match($form) {
				TaxReturnLib::FORM_2139 => '<h3>'.s("Cadre F · Répartition entre les associés").'</h3>',
				TaxReturnLib::FORM_2143 => '<h3>'.s("Cadre C · Déclaration spéciale des sociétés").'</h3>',
				TaxReturnLib::FORM_2065_2033 => '',
			};

			if($isWritable) {
				$h .= $uiTaxReturn->getForm($header.$this->getEmptyCta($eStructure, $eFinancialYear, $form));
			} else if($form === TaxReturnLib::FORM_2065_2033) {
				$h .= $uiTaxReturn->getForm('<h3>'.s("Associés de l'exercice").'</h3><p class="util-empty">'.s("Aucun associé pour l'exercice {year}", ['year' => $eFinancialYear->getLabel()]).'</p>');
			} else {
				$h .= $uiTaxReturn->getForm($header.'<p class="util-empty">'.s("Aucun associé pour l'exercice {year}", ['year' => $eFinancialYear->getLabel()]).'</p>');
			}

		} else {

			$header = \main\DesignUi::getTitle(
				'h3',
				s("Associés de l'exercice").' '.\main\DesignUi::getCounter($cAssociate->count()),
				$isWritable ? '<div><a href="'.self::urlCreate($eStructure, $eFinancialYear).'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter un associé").'</a></div>' : ''
			);

			if(
				$eFinancialYearCopied->notEmpty() and
				$cAssociate->notEmpty()
			) {
				$header .= \main\DesignUi::getCallout('info', s("Repris de l'exercice {previous} à la première ouverture de cette liasse. Une correction ne vaut que pour l'exercice {year}.", ['previous' => $eFinancialYearCopied->getLabel(), 'year' => $eFinancialYear->getLabel()]), 'mb-1');
			}

			if($cAssociate->empty()) {
				$h .= $uiTaxReturn->getForm($header.'<p class="util-empty">'.s("Aucun associé pour l'exercice {year}", ['year' => $eFinancialYear->getLabel()]).'</p>');
			} else {
				$h .= $uiTaxReturn->getForm($header, $this->getTable($eStructure, $eFinancialYear, $form, $cAssociate, $accounts, $isWritable));
			}

			if(
				$isWritable and
				$cThirdPartyProposed->notEmpty()
			) {
				$h .= $uiTaxReturn->getForm($this->getProposals($eStructure, $eFinancialYear, $cThirdPartyProposed, $accounts));
			}

		}

		$h .= '</div>';

		return $h;

	}

	protected function getEmptyCta(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form): string {

		return \main\DesignUi::getBlockEmpty(
			s("Aucun associé pour l'exercice {year}", ['year' => $eFinancialYear->getLabel()]),
			match($form) {
				TaxReturnLib::FORM_2139 => s("Le cadre F et la 2139-C demandent chaque associé de la structure, personne physique ou morale."),
				TaxReturnLib::FORM_2143 => s("Le cadre C du 2143-SD et la 2153 demandent chaque associé de la structure, personne physique ou morale."),
				TaxReturnLib::FORM_2065_2033 => s("Le taux de 15 % de l'impôt sur les sociétés dépend de la part du capital que détiennent des personnes physiques."),
			},
			'<a href="'.self::urlCreate($eStructure, $eFinancialYear).'" class="btn btn-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter un associé").'</a>'
		);

	}

	protected function getTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form, \Collection $cAssociate, array $accounts, bool $isWritable): string {

		$hasBirth = in_array($form, [TaxReturnLib::FORM_2139, TaxReturnLib::FORM_2143], TRUE);
		$hasCompensation = in_array($form, [TaxReturnLib::FORM_2139, TaxReturnLib::FORM_2143], TRUE);

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Associé").'</th>';
					$h .= '<th>'.s("Qualité").'</th>';
					$h .= '<th class="text-end">'.s("Capital").'</th>';
					$h .= '<th class="text-end">'.s("Droits dans les bénéfices").'</th>';
					if($hasCompensation) {
						$h .= '<th class="text-end">'.s("Rémunération statutaire").'</th>';
					}
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cAssociate as $eAssociate) {

					$name = '<b>'.encode($eAssociate->getName()).'</b>';

					$h .= '<tr>';
						$h .= '<td class="tax-return-partner">';
							$h .= $isWritable ? '<a href="'.self::urlUpdate($eStructure, $eFinancialYear, $eAssociate).'">'.$name.'</a>' : $name;
							if($hasBirth === FALSE) {
								$h .= '<div class="font-sm">'.self::p('type')->values[$eAssociate['type']].'</div>';
							} else if(
								$eAssociate->isNatural() and
								// Un associé repris d'un exercice à la 2033 n'a pas de naissance, que le contrôle 049 demande
								$eAssociate['birthDate'] !== NULL
							) {
								$h .= '<div class="font-sm">'.$this->getBirth($eAssociate).'</div>';
							}
							$h .= '<div class="font-sm">'.encode($this->getAddress($eAssociate)).'</div>';
							if(
								$eAssociate['thirdParty']->notEmpty() and
								array_key_exists($eAssociate['thirdParty']['id'], $accounts)
							) {
								$h .= '<div class="font-sm">'.self::getAccounts($eStructure, $eFinancialYear, $eAssociate['thirdParty']['id'], $accounts[$eAssociate['thirdParty']['id']], TaxReturnUi::isPhoto($eFinancialYear) === FALSE).'</div>';
							}
							if($hasCompensation and $eAssociate['youngFarmerAllowance']) {
								$h .= '<div class="font-sm">'.s("Abattement jeunes agriculteurs de {value}", \util\TextUi::money($eAssociate['youngFarmerAllowance'], precision: 0)).'</div>';
							}
						$h .= '</td>';
						$h .= '<td>'.self::p('quality')->values[$eAssociate['quality']].'</td>';
						$h .= '<td class="text-end">';
							$h .= $this->getPercent($eAssociate['capitalShare']);
							$h .= '<div class="util-annotation tax-return-associate-shares">'.p("{value} part", "{value} parts", $eAssociate['shares']).'</div>';
						$h .= '</td>';
						$h .= '<td class="text-end">'.$this->getPercent($eAssociate['profitShare']).'</td>';
						// Y15 : la rémunération statutaire comprend les intérêts alloués au capital (BOI-BIC-BASE-10-20-10 § 30),
						// saisis à part parce qu'ils ne sont pas réintégrés en FM
						if($hasCompensation) {
							$h .= '<td class="text-end">';
								if($eAssociate['compensation'] or $eAssociate['interest']) {
									$h .= \util\TextUi::money((int)$eAssociate['compensation'] + (int)$eAssociate['interest'], precision: 0);
								}
								if($eAssociate['interest']) {
									$h .= '<div class="font-sm">'.s("dont intérêts statutaires {value}", \util\TextUi::money($eAssociate['interest'], precision: 0)).'</div>';
								}
							$h .= '</td>';
						}
						$h .= '<td class="td-min-content">';
							if($isWritable) {
								$h .= $this->getAction($eStructure, $eFinancialYear, $eAssociate);
							}
						$h .= '</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getAction(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Associate $eAssociate): string {

		$items = '<a href="'.self::urlUpdate($eStructure, $eFinancialYear, $eAssociate).'" class="dropdown-item">'.s("Modifier l'associé").'</a>';
		$items .= '<div class="dropdown-divider"></div>';
		$items .= '<a data-ajax="'.self::urlDo($eStructure, $eFinancialYear, 'doDeleteAssociate').'" post-id="'.$eAssociate['id'].'" data-confirm="'.s("Supprimer cet associé de la liasse de l'exercice {year} ?", ['year' => $eFinancialYear->getLabel()]).'" class="dropdown-item">'.s("Supprimer l'associé").'</a>';

		return \main\DesignUi::getGear($items, encode($eAssociate->getName()));

	}

	protected function getProposals(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cThirdParty, array $accounts): string {

		$h = '<h3>'.s("Tiers proposés").' '.\main\DesignUi::getCounter($cThirdParty->count()).'</h3>';

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Tiers").'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cThirdParty as $eThirdParty) {

					$h .= '<tr>';
						$h .= '<td class="tax-return-partner">';
							$h .= encode($eThirdParty['name']);
							$h .= '<div class="font-sm">'.self::getAccounts($eStructure, $eFinancialYear, $eThirdParty['id'], $accounts[$eThirdParty['id']]).'</div>';
						$h .= '</td>';
						$h .= '<td class="text-end">';
							$h .= '<a href="'.self::urlCreate($eStructure, $eFinancialYear, $eThirdParty).'" class="btn btn-sm btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter comme associé").'</a>';
						$h .= '</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	public static function getAccounts(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, int $thirdParty, array $classes, bool $isLinked = TRUE): string {

		$links = [];

		foreach($classes as $class => $accountLabel) {
			$links[] = $isLinked ? '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/grand-livre?'.http_build_query(['accountLabel' => $accountLabel, 'thirdParty' => $thirdParty]).'">'.encode($class).'</a>' : encode($class);
		}

		if(count($links) === 1) {
			return s("Compte courant {value}", $links[0]);
		}

		return s("Comptes courants {list} et {last}", ['list' => implode(', ', array_slice($links, 0, -1)), 'last' => $links[array_key_last($links)]]);

	}

	public function getBirth(Associate $eAssociate): string {

		$arguments = [
			'date' => \util\DateUi::numeric($eAssociate['birthDate']),
			'place' => $this->getBirthPlace($eAssociate),
		];

		return match($eAssociate['title']) {
			Associate::MRS => s("Née le {date} à {place}", $arguments),
			Associate::MR => s("Né le {date} à {place}", $arguments),
		};

	}

	public function getBirthPlace(Associate $eAssociate): string {

		$place = encode($eAssociate['birthCity']);

		if($eAssociate['birthDepartment'] !== NULL) {
			$place .= ' ('.encode($eAssociate['birthDepartment']).')';
		} else if($eAssociate['birthCountry']->isFrance() === FALSE) {
			$place .= ', '.encode($eAssociate['birthCountry']['name']);
		}

		return $place;

	}

	public function getAddress(Associate $eAssociate): string {

		$address = $eAssociate['street1'];

		if($eAssociate['street2'] !== NULL) {
			$address .= ', '.$eAssociate['street2'];
		}

		$address .= ', '.$eAssociate['postcode'].' '.$eAssociate['city'];

		if($eAssociate['country']->isFrance() === FALSE) {
			$address .= ', '.$eAssociate['country']['name'];
		}

		return $address;

	}

	protected function getPercent(float $value): string {
		return \util\TextUi::pc($value, 2, fixed: floor($value) !== $value);
	}

	public function create(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Associate $eAssociate, array $accounts): \Panel {

		return $this->getForm($eStructure, $eFinancialYear, $eAssociate, $accounts, 'doCreateAssociate', s("Ajouter un associé"), s("Ajouter l'associé"));

	}

	public function update(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Associate $eAssociate, array $accounts): \Panel {

		return $this->getForm($eStructure, $eFinancialYear, $eAssociate, $accounts, 'doUpdateAssociate', s("Modifier un associé"), s("Enregistrer"));

	}

	protected function getForm(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Associate $eAssociate, array $accounts, string $action, string $title, string $submit): \Panel {

		$form = new \util\FormUi();

		$type = $eAssociate['type'];
		// Sans valeur, la liste obligatoire des pays montre la France, sa première option
		$eCountryBirth = $eAssociate['birthCountry'];
		$isFrance = ($eCountryBirth->empty() or $eCountryBirth->isFrance());

		$dialogOpen = $form->openAjax(self::urlDo($eStructure, $eFinancialYear, $action), [
			'id' => 'tax-return-associate-form',
			'class' => 'panel-dialog tax-return-associate-'.$type.($isFrance ? ' tax-return-associate-france' : '').($eAssociate['title'] === Associate::MRS ? ' tax-return-associate-mrs' : ''),
			'data-france' => implode(' ', \user\UserSetting::COUNTRY_FRANCE),
		]);

		$h = $form->asteriskInfo(NULL);

		if($eAssociate->offsetExists('id')) {
			$h .= $form->hidden('id', $eAssociate);
		}

		$h .= $form->dynamicGroup($eAssociate, 'thirdParty', function(\PropertyDescriber $d) use($eStructure, $eFinancialYear, $eAssociate, $accounts) {
			$d->after = $this->getThirdPartyInfo($eStructure, $eFinancialYear, $eAssociate['thirdParty'], $accounts);
		});

		$h .= $form->dynamicGroup($eAssociate, 'type*');

		$natural = ['class' => 'tax-return-associate-type tax-return-associate-natural'];
		$legal = ['class' => 'tax-return-associate-type tax-return-associate-legal'];

		$h .= $form->dynamicGroup($eAssociate, 'title*', fn(\PropertyDescriber $d) => $d->group = $natural);
		$h .= $form->dynamicGroup($eAssociate, 'lastName*', fn(\PropertyDescriber $d) => $d->group = $natural);
		$h .= $form->dynamicGroup($eAssociate, 'usageName', fn(\PropertyDescriber $d) => $d->group = $natural);
		$h .= $form->dynamicGroup($eAssociate, 'firstNames*', fn(\PropertyDescriber $d) => $d->group = $natural);

		$h .= $form->dynamicGroup($eAssociate, 'siren', fn(\PropertyDescriber $d) => $d->group = $legal);
		$h .= $form->dynamicGroup($eAssociate, 'legalCategory*', fn(\PropertyDescriber $d) => $d->group = $legal);
		$h .= $form->dynamicGroup($eAssociate, 'legalName*', fn(\PropertyDescriber $d) => $d->group = $legal);

		$label = '<span class="tax-return-associate-type tax-return-associate-natural">'.s("Domicile").'</span>';
		$label .= '<span class="tax-return-associate-type tax-return-associate-legal">'.s("Siège").'</span>';
		$label .= \util\FormUi::asterisk();

		$h .= $form->addressGroup($label, '', $eAssociate);

		// Les champs que demande le formulaire de l'écran (AssociateLib::getPropertiesCreate())
		$hasCompensation = in_array($eAssociate['form'], [TaxReturnLib::FORM_2139, TaxReturnLib::FORM_2143], TRUE);

		if(in_array($eAssociate['form'], [TaxReturnLib::FORM_2139, TaxReturnLib::FORM_2143], TRUE)) {
			$h .= $this->getBirthGroup($form, $eAssociate, $natural);
		}

		$h .= '<h3 class="mt-2">'.s("Rôle dans {structure}", ['structure' => encode($eStructure['name'])]).'</h3>';
		$h .= $form->dynamicGroup($eAssociate, 'quality*');
		$h .= $form->dynamicGroup($eAssociate, 'capitalShare*');
		$h .= $form->dynamicGroup($eAssociate, 'shares*');
		$h .= $form->dynamicGroup($eAssociate, 'profitShare*');

		if($hasCompensation) {

			// La 2151 réintègre les appointements en WB, là où la 2139-B les réintègre en FM
			$reintegration = ($eAssociate['form'] === TaxReturnLib::FORM_2143) ? 'WB' : 'FM';

			$h .= '<h3 class="mt-2">'.s("Exercice {year}", ['year' => $eFinancialYear->getLabel()]).'</h3>';
			$h .= $form->dynamicGroup($eAssociate, 'compensation', fn(\PropertyDescriber $d) => $d->labelAfter = \util\FormUi::info(s("Déduits du résultat comptable, réintégrés en {case}", ['case' => $reintegration])));
			$h .= $form->dynamicGroup($eAssociate, 'interest', fn(\PropertyDescriber $d) => $d->labelAfter = \util\FormUi::info(s("Intérêts alloués au capital, comptés dans la part de l'associé sans être réintégrés en {case}", ['case' => $reintegration])));
			$h .= $form->dynamicGroup($eAssociate, 'youngFarmerAllowance', fn(\PropertyDescriber $d) => $d->group = $natural);
		}

		return new \Panel(
			id: 'panel-tax-return-associate',
			title: $title,
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit($submit)
		);

	}

	protected function getBirthGroup(\util\FormUi $form, Associate $eAssociate, array $natural): string {

		$label = '<span class="tax-return-associate-born-mr">'.s("Né le").'</span>';
		$label .= '<span class="tax-return-associate-born-mrs">'.s("Née le").'</span>';
		$label .= \util\FormUi::asterisk();

		$birth = '<div class="tax-return-associate-birth">';
			$birth .= $form->dynamicField($eAssociate, 'birthDate');
			$birth .= '<span>'.s("à").'</span>';
			$birth .= $form->dynamicField($eAssociate, 'birthCity');
			$birth .= '<div class="tax-return-associate-department">'.$form->dynamicField($eAssociate, 'birthDepartment').'</div>';
		$birth .= '</div>';

		$birth .= $form->group(
			s("Pays"),
			$form->dynamicField($eAssociate, 'birthCountry'),
			nested: TRUE
		);

		return $form->group(
			$label,
			'<div class="form-control-block">'.$birth.'</div>',
			$natural + ['data-wrapper' => 'birthDate birthCity birthDepartment birthCountry']
		);

	}

	/**
	 * L'aide sous le tiers, et les aides des autres tiers de l'exercice, que le script échange au choix
	 * d'un tiers sans passer par le serveur.
	 */
	protected function getThirdPartyInfo(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdParty, array $accounts): string {

		$none = s("Aucun compte courant d'associé n'est rattaché à ce tiers");

		if($eThirdParty->empty()) {
			$info = '';
		} else if(array_key_exists($eThirdParty['id'], $accounts)) {
			$info = self::getAccounts($eStructure, $eFinancialYear, $eThirdParty['id'], $accounts[$eThirdParty['id']]);
		} else {
			$info = $none;
		}

		$h = '<div class="form-info'.($info === '' ? ' hide' : '').'" data-third-party-info>'.$info.'</div>';

		$h .= '<div class="hide">';
			foreach($accounts as $thirdParty => $classes) {
				$h .= '<span data-third-party-accounts="'.$thirdParty.'">'.self::getAccounts($eStructure, $eFinancialYear, $thirdParty, $classes).'</span>';
			}
			$h .= '<span data-third-party-accounts="none">'.$none.'</span>';
		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Associate::model()->describer($property, [
			'thirdParty' => s("Tiers"),
			'type' => s("Associé"),
			'title' => s("Titre"),
			'lastName' => s("Nom de famille"),
			'usageName' => s("Nom d'usage"),
			'firstNames' => s("Prénoms"),
			'birthDate' => s("Date"),
			'birthCity' => s("Commune"),
			'birthDepartment' => s("Département"),
			'birthCountry' => s("Pays"),
			'legalCategory' => s("Forme juridique"),
			'legalName' => s("Dénomination"),
			'siren' => s("SIREN"),
			'quality' => s("Qualité"),
			'capitalShare' => s("Part du capital"),
			'shares' => s("Nombre de parts"),
			'profitShare' => s("Droits dans les bénéfices"),
			'compensation' => s("Appointements statutaires"),
			'interest' => s("Intérêts statutaires"),
			'youngFarmerAllowance' => s("Abattement jeunes agriculteurs"),
		]);

		switch($property) {

			case 'thirdParty' :
				$d->autocompleteDefault = fn(Associate $e) => $e['thirdParty'];
				$d->autocompleteBody = ['withCreate' => FALSE];
				new \thirdParty\ThirdPartyUi()->query($d, \structure\Structure::getConnected());
				break;

			case 'type' :
				$d->field = 'radio';
				$d->values = [
					Associate::NATURAL => s("Personne physique"),
					Associate::LEGAL => s("Personne morale"),
				];
				$d->required = TRUE;
				$d->attributes = [
					'callbackRadioAttributes' => fn() => ['oninput' => 'TaxReturnAssociate.changeType(this)']
				];
				break;

			case 'title' :
				$d->field = 'radio';
				$d->values = [
					Associate::MRS => s("Madame"),
					Associate::MR => s("Monsieur"),
				];
				$d->required = TRUE;
				$d->attributes = [
					'callbackRadioAttributes' => fn() => ['oninput' => 'TaxReturnAssociate.changeTitle(this)']
				];
				break;

			case 'birthCity' :
				\main\PlaceUi::queryCity($d, \structure\Structure::getConnected(), 'birth');
				break;

			case 'birthDepartment' :
				$d->placeholder = s("Département");
				break;

			case 'birthCountry' :
				$d->required = TRUE;
				$d->values = fn(Associate $e) => \user\Country::form();
				$d->attributes = fn(\util\FormUi $form, Associate $e) => [
					'group' => is_array(\user\Country::form()),
					'onchange' => 'TaxReturnAssociate.changeBirthCountry(this)'
				];
				break;

			case 'country' :
				$d->required = TRUE;
				$d->values = fn(Associate $e) => \user\Country::form();
				$d->attributes = fn(\util\FormUi $form, Associate $e) => [
					'group' => is_array(\user\Country::form())
				];
				break;

			case 'legalCategory' :
				// Sans required : le navigateur refuse d'envoyer un formulaire dont un champ requis est masqué, ce qu'il est pour une personne physique
				$d->field = 'select';
				$d->values = array_diff_key(\structure\StructureUi::getLegalCategories(), [
					\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL => TRUE,
					\structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE => TRUE,
				]) + [
					AssociateLib::LEGAL_CATEGORY_SCI => s("Société civile immobilière (SCI)"),
					\structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE => \structure\StructureUi::getLegalCategories()[\structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE],
				];
				break;

			case 'siren' :
				\main\PlaceUi::querySiren($d, '');
				$d->labelAfter = \util\FormUi::info(s("Si la société est établie en France")).$d->labelAfter;
				break;

			case 'street1' :
				\main\PlaceUi::queryAddress($d, \structure\Structure::getConnected(), '');
				break;

			case 'quality' :
				$d->field = 'radio';
				$d->values = [
					Associate::MANAGER => s("Associé gérant"),
					Associate::PARTNER => s("Associé"),
				];
				$d->required = TRUE;
				break;

			case 'capitalShare' :
			case 'profitShare' :
				$d->unit = '%';
				$d->inputGroup = ['style' => 'width: 10rem'];
				if($property === 'profitShare') {
					$d->labelAfter = \util\FormUi::info(s("Les statuts peuvent répartir le résultat autrement que le capital, dans un GAEC notamment"));
				}
				break;

			case 'compensation' :
				$d->unit = '€';
				$d->inputGroup = ['style' => 'width: 12rem'];
				break;

			case 'interest' :
				$d->unit = '€';
				$d->inputGroup = ['style' => 'width: 12rem'];
				break;

			case 'youngFarmerAllowance' :
				$d->unit = '€';
				$d->inputGroup = ['style' => 'width: 12rem'];
				$d->labelAfter = \util\FormUi::info(s("Abattement de l'article 73 B du code général des impôts, retiré de la part de cet associé et porté en ligne e de la page 1"));
				break;

		}

		return $d;

	}

}
?>
