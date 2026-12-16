<?php
namespace taxReturn;

/**
 * L'écran de la liasse fiscale 2139 (incrément 1), selon la planche validée le 24/09/2026 :
 * le formulaire en direction A, qui reprend le tableau `vat-cerfa` de la déclaration de TVA, le
 * détail d'une case en panneau (3A, R17 et R18), les écarts en un seul bloc (R19).
 *
 * Les libellés et l'ordre des lignes sont ceux du Cerfa 2026, pour qu'on recopie ligne à ligne
 * sans chercher.
 */
class TaxReturnUi {

	/**
	 * La correspondance du formulaire que l'écran montre, que la 2033 remplace (Form2033Ui).
	 *
	 * @var class-string<FormLib>
	 */
	protected const FORM = Form2139_2026Lib::class;

	/**
	 * L'écran d'un formulaire produit (TaxReturnLib::FORMS).
	 *
	 * @return class-string<TaxReturnUi>
	 */
	public static function getClass(string $form): string {

		return match($form) {
			TaxReturnLib::FORM_2139 => TaxReturnUi::class,
			TaxReturnLib::FORM_2065_2033 => Form2033Ui::class,
			TaxReturnLib::FORM_2143 => Form2143Ui::class,
		};

	}

	public static function url(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {
		return \structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/liasse-fiscale';
	}

	public static function urlDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code): string {
		return self::url($eStructure, $eFinancialYear).':detail?code='.$code;
	}

	/**
	 * Une liasse lue depuis la photo d'un dépôt n'ouvre le détail d'aucune case (R122) : la photo garde la
	 * valeur et l'origine de chaque case, pas les comptes qui la composent, et le détail recalculerait
	 * la comptabilité d'aujourd'hui.
	 */
	public static function isPhoto(\financialYear\FinancialYear $eFinancialYear): bool {
		return $eFinancialYear['eDepositShown']->notEmpty();
	}

	/**
	 * R123 : sous une case d'une liasse déposée que la comptabilité a changée depuis, sa valeur
	 * d'aujourd'hui, écrite comme la case l'écrit. Rien sous une case qui n'a pas bougé.
	 *
	 * @param \Closure $format Le formatage de la case dans son feuillet, qui reçoit la valeur d'aujourd'hui
	 */
	public static function getToday(\financialYear\FinancialYear $eFinancialYear, string $code, \Closure $format): string {

		if(self::isPhoto($eFinancialYear) === FALSE) {
			return '';
		}

		$changes = $eFinancialYear['eDepositShown']['changes']['cases'];

		if(array_key_exists($code, $changes) === FALSE) {
			return '';
		}

		return self::getTodayLine($format($changes[$code]['today']));

	}

	/**
	 * La valeur d'aujourd'hui d'une case d'une annexe (R123), par section, ligne et colonne
	 * (TaxReturnLib::getRowValues()), ou rien si elle n'a pas bougé.
	 */
	public static function getTodayRow(\financialYear\FinancialYear $eFinancialYear, string $section, string $row, string $column, \Closure $format): string {

		if(self::isPhoto($eFinancialYear) === FALSE) {
			return '';
		}

		$changes = $eFinancialYear['eDepositShown']['changes'][$section];

		if(
			array_key_exists($row, $changes) === FALSE or
			array_key_exists($column, $changes[$row]['cases']) === FALSE
		) {
			return '';
		}

		// Un formateur qui rend NULL dit que la valeur ne s'écrit pas dans cette cellule (sous-colonnes du cadre F)
		$value = $format($changes[$row]['cases'][$column]['today']);

		return ($value === NULL) ? '' : self::getTodayLine($value);

	}

	/**
	 * Le net d'aujourd'hui d'une ligne de l'actif, sous le net déposé (planche i5, scène r2).
	 */
	protected function getTodayNet(\financialYear\FinancialYear $eFinancialYear, string $gross): string {

		if(self::isPhoto($eFinancialYear) === FALSE) {
			return '';
		}

		$net = $eFinancialYear['eDepositShown']['changes']['net'];

		if(array_key_exists($gross, $net) === FALSE) {
			return '';
		}

		return self::getTodayLine($this->getCaseOrZero($net[$gross]));

	}

	protected function getCaseToday(\financialYear\FinancialYear $eFinancialYear, string $code): string {
		return self::getToday($eFinancialYear, $code, fn(int $value) => $this->getCaseOrZero($value));
	}

	protected static function getTodayLine(string $value): string {
		return '<div class="tax-return-today font-sm"><span class="color-warning">'.\Asset::icon('exclamation-triangle-fill').'</span> '.s("Aujourd'hui {value}", $value).'</div>';
	}

	/**
	 * R77 : sous une case saisie à la main, qui l'a saisie et quand.
	 *
	 * @param array $entry La saisie de la case (EntryLib::getByFinancialYear())
	 */
	public static function getManualEntry(array $entry): string {

		return '<div class="util-annotation tax-return-manual-entry">'.s("À la main le {date} par {user}", [
			'date' => \util\DateUi::numeric($entry['updatedAt'], \util\DateUi::DATE),
			'user' => \user\UserUi::name($entry['updatedBy']),
		]).'</div>';

	}

	/**
	 * Les attributs d'un lien vers une case de la liasse, dont l'onglet est peut-être masqué et que l'ancre seule
	 * n'ouvrirait pas (TaxReturnControl.go()).
	 */
	public static function getSheetLink(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $tab, string $anchor): string {
		return 'href="'.$anchor.'" data-tab="'.$tab.'" data-url="'.self::url($eStructure, $eFinancialYear).'" onclick="TaxReturnControl.go(this, event)"';
	}

	/**
	 * Une case d'aujourd'hui qui tombe à zéro s'écrit, là où la case déposée reste vide (R14) : sans le
	 * zéro, « Aujourd'hui » n'aurait rien à dire.
	 */
	public function getCaseOrZero(int $value): string {
		return ($value === 0) ? '0' : $this->getCase($value);
	}

	public function getTitle(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $state, string $tools = '', string $create = ''): string {

		return \main\DesignUi::getPageHeader(
			s("Liasse fiscale").'<span class="util-stamp ml-1">'.s("Bêta").'</span>',
			context: $eFinancialYear->isClosed() ?
				s("Exercice {value} clos", $eFinancialYear->getLabel()) :
				s("Exercice {value} en cours", $eFinancialYear->getLabel()),
			state: $state,
			back: \structure\StructureUi::urlOverview($eStructure, eFinancialYear: $eFinancialYear),
			tools: $tools,
			create: $create
		);

	}

	public function getEmpty(): string {
		return '<div class="util-empty">'.s("La liasse sera disponible lorsque vous aurez créé des écritures pour cet exercice.").'</div>';
	}

	/**
	 * La porte de la liasse (R27, R35) : sans impôt sur les bénéfices, la liasse ne peut pas se
	 * présenter, puisque l'impôt choisit entre la 2139 et la 2033 ; sans l'assujettissement à la TVA au début de
	 * l'exercice, le cadre D ne sait pas quelle colonne remplir. Le formulaire se place hors du bloc
	 * d'information, qui ne porte que la raison (planches de la porte, validées les 25/09/2026).
	 *
	 * L'entreprise individuelle qui a une activité annexe dit aussi si elle la rattache au bénéfice agricole :
	 * le compte de résultat de la 2139 en dépend (chantier multi-activités, bout 8).
	 *
	 * Au réel normal, l'impôt dit le formulaire de l'exercice (lot socle), et seule la 2143 se calcule : la TVA et
	 * l'activité annexe ne se demandent que pour elle, comme à la 2139.
	 */
	public function getGate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \structure\Configuration $eConfiguration, bool $isIncomeTaxMissing, bool $isHasVatMissing, bool $isAncillaryMissing, bool $isGateWritable): string {

		$reasons = [];
		$asks = [];

		$isReelNormal = $eFinancialYear->isReelNormal();

		// Au réel normal, une liasse à l'impôt sur les sociétés n'est pas encore produite : la réponse ne mène pas
		// forcément à une liasse
		$isAccessUnknown = ($isReelNormal and $isIncomeTaxMissing);

		if($isIncomeTaxMissing) {
			$reasons[] = $isReelNormal ?
				s("Au réel normal, la déclaration de résultat est une 2143 à l'impôt sur le revenu, et une 2065, avec une 2050, à l'impôt sur les sociétés.") :
				s("Au réel simplifié, la déclaration de résultat est une 2139 à l'impôt sur le revenu, et une 2065, avec une 2033, à l'impôt sur les sociétés.");
		}

		if($isIncomeTaxMissing and $isHasVatMissing) {
			$reasons[] = s("Les immobilisations de la liasse se déclarent hors TVA ou TVA comprise.");
			$asks[] = $isAccessUnknown ?
				s("Indiquez l'impôt sur les bénéfices, et si la structure était redevable de la TVA au début de l'exercice.") :
				s("Indiquez l'impôt sur les bénéfices, et si la structure était redevable de la TVA au début de l'exercice, pour accéder à votre liasse.");
		} else if($isIncomeTaxMissing) {
			$asks[] = $isAccessUnknown ?
				s("Indiquez l'impôt sur les bénéfices de l'exercice.") :
				s("Indiquez l'impôt sur les bénéfices de l'exercice pour accéder à votre liasse.");
		} else if($isHasVatMissing) {
			$reasons[] = s("Les immobilisations de la liasse se déclarent hors TVA ou TVA comprise.");
			$asks[] = s("Indiquez si la structure était redevable de la TVA au début de l'exercice pour accéder à votre liasse.");
		}

		if($isAncillaryMissing) {
			$reasons[] = s("Le compte de résultat de la liasse ne compte votre activité annexe que si vous la rattachez au bénéfice agricole.");
			$asks[] = ($isIncomeTaxMissing or $isHasVatMissing) ?
				s("Dites aussi ce que vous en faites sur cet exercice.") :
				s("Dites ce que vous en faites sur cet exercice pour accéder à votre liasse.");
		}

		$reason = implode(' ', $reasons);
		$ask = implode(' ', $asks);

		$h = '<div class="util-block-info">';

		if($isGateWritable === FALSE) {

				$h .= '<p>'.$reason.'</p>';
				$h .= '<p>'.s("Vous n'avez pas les droits pour compléter ces informations, demandez à une personne qui gère la structure de le faire.").'</p>';

			$h .= '</div>';

			return $h;

		}

			$h .= '<p>'.$reason.' '.$ask.'</p>';

		$h .= '</div>';

		$form = new \util\FormUi();

		$h .= $form->openAjax(self::url($eStructure, $eFinancialYear).':doUpdateGate', ['autocomplete' => 'off']);

			if($isIncomeTaxMissing) {
				$h .= $form->dynamicGroups($eFinancialYear, ['incomeTax*']);
			}

			// Le describer de la configuration parle des ventes à venir : la liasse demande l'état passé
			if($isHasVatMissing) {
				$h .= $form->dynamicGroup($eConfiguration, 'hasVat*', function(\PropertyDescriber $d) use($eFinancialYear) {
					$d->label = s("La structure était-elle redevable de la TVA au {value} ?", \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE));
					$d->after = NULL;
				});
			}

			if($isAncillaryMissing) {
				$h .= $this->getAncillaryField($form, $eFinancialYear);
			}

			if($isAccessUnknown) {
				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);
			} else {
				$h .= $form->group(
					content: $form->submit(s("Enregistrer et accéder à ma liasse"))
				);
			}

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le nom d'un formulaire de la liasse, tel qu'il suit « une » ou « la liasse » dans une phrase.
	 */
	public static function getFormLabel(string $form): string {

		return match($form) {
			TaxReturnLib::FORM_2139 => '2139',
			TaxReturnLib::FORM_2143 => '2143',
			TaxReturnLib::FORM_2065_2033 => s("2065, avec une 2033"),
			TaxReturnLib::FORM_2065_2050 => s("2065, avec une 2050"),
		};

	}

	/**
	 * Un formulaire que le logiciel ne prépare pas encore (R28) : l'écran ne corrige rien, l'impôt et le régime se
	 * corrigent dans le formulaire de l'exercice.
	 */
	public function getNotProduced(\financialYear\FinancialYear $eFinancialYear, string $form): string {

		$values = ['year' => $eFinancialYear->getLabel(), 'form' => self::getFormLabel($form)];

		return \main\DesignUi::getBlockEmpty(
			s("Pas encore de liasse au réel normal à l'impôt sur les sociétés"),
			s("L'exercice {year} est à l'impôt sur les sociétés. Sa déclaration de résultat est une {form}, que {siteName} ne fournit pas encore.", $values)
		);

	}

	/**
	 * Un réel hors bénéfice agricole à l'impôt sur le revenu : ni 2139 ni 2143, et pas de liasse que le logiciel produise
	 * (`TaxReturnLib::getForm()`). L'impôt et le régime se corrigent dans le formulaire de l'exercice.
	 */
	public function getNoReturn(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $canUpdate): string {

		$buttons = '';

		if($canUpdate) {
			$buttons .= '<a href="'.\structure\StructureUi::urlConnected('/financialYear/:update', $eStructure).'&id='.$eFinancialYear['id'].'" class="btn btn-primary">'.s("Modifier l'exercice").'</a>';
		}

		return \main\DesignUi::getBlockEmpty(
			s("Pas de liasse pour ce régime"),
			s("L'exercice {year} est au {taxSystem} à l'impôt sur le revenu. Sa déclaration de résultat n'est ni une 2139 ni une 2143, et {siteName} ne la produit pas.", [
				'year' => $eFinancialYear->getLabel(),
				'taxSystem' => lcfirst(\financialYear\FinancialYearUi::p('taxSystem')->values[$eFinancialYear['taxSystem']]),
			]),
			$buttons
		);

	}

	/**
	 * D7 : un micro à l'impôt sur les sociétés n'existe pas, l'écran le dit et mène au formulaire de l'exercice, où
	 * se corrigent le régime et l'impôt.
	 */
	public function getMicroCorporate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $canUpdate): string {

		$buttons = '';

		if($canUpdate) {
			$buttons .= '<a href="'.\structure\StructureUi::urlConnected('/financialYear/:update', $eStructure).'&id='.$eFinancialYear['id'].'" class="btn btn-primary">'.s("Modifier l'exercice").'</a>';
		}

		return \main\DesignUi::getBlockEmpty(
			s("Pas de micro à l'impôt sur les sociétés"),
			s("L'exercice {year} est en {taxSystem}, alors que la structure est à l'impôt sur les sociétés. Une société à l'impôt sur les sociétés est au réel simplifié ou au réel normal, et c'est le régime de l'exercice qui choisit sa liasse.", [
				'year' => $eFinancialYear->getLabel(),
				'taxSystem' => lcfirst(\financialYear\FinancialYearUi::p('taxSystem')->values[$eFinancialYear['taxSystem']]),
			]),
			$buttons
		);

	}

	/**
	 * Au réel normal, la seule liasse que le logiciel remplisse est la 2143.
	 */
	public function getPlan(\financialYear\FinancialYear $eFinancialYear): string {

		$form = $eFinancialYear->isReelNormal() ? TaxReturnLib::FORM_2143 : TaxReturnLib::FORM_2139;

		return \main\DesignUi::getBlockEmpty(
			s("Pas de liasse {form} hors du plan comptable agricole", ['form' => self::getFormLabel($form)]),
			s("L'exercice {year} est tenu au {plan}. {siteName} ne remplit la {form} que depuis le plan comptable agricole.", [
				'year' => $eFinancialYear->getLabel(),
				'plan' => lcfirst(\financialYear\FinancialYearUi::p('plan')->values[$eFinancialYear['plan']]),
				'form' => self::getFormLabel($form),
			])
		);

	}

	/**
	 * La réponse vaut pour toute l'activité annexe : l'option de l'article 75 ne se prend pas catégorie par
	 * catégorie (BOI-BA-CHAMP-10-40 § 360).
	 */
	protected function getAncillaryField(\util\FormUi $form, \financialYear\FinancialYear $eFinancialYear): string {

		return $form->dynamicGroup($eFinancialYear, 'ancillaryAttached*', function(\PropertyDescriber $d) use($eFinancialYear) {
			$d->label = s("Votre activité annexe en {value}", $eFinancialYear->getLabel()).\account\AncillaryUi::getBetaStamp();
			$d->after = \util\FormUi::info(s("Le choix vaut pour toutes les recettes de votre activité annexe."));
		});

	}

	public function getUpdateAncillary(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax(self::url($eStructure, $eFinancialYear).':doUpdateAncillary', ['autocomplete' => 'off']);

			$h .= $this->getAncillaryField($form, $eFinancialYear);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-tax-return-ancillary',
			title: s("Activité annexe"),
			documentTitle: s("Activité annexe"),
			body: $h
		);

	}

	/**
	 * Une société civile dont les recettes commerciales accessoires dépassent les seuils de l'article 75 est à
	 * l'impôt sur les sociétés pour tout l'exercice (BOI-BA-CHAMP-10-40 § 460) : il n'y a ni 2139 ni 2143.
	 */
	public function getAncillaryCorporate(\financialYear\FinancialYear $eFinancialYear, string $form): string {

		return \main\DesignUi::getBlockEmpty(
			s("Pas de liasse {form} pour cet exercice", ['form' => self::getFormLabel($eFinancialYear->isReelNormal() ? TaxReturnLib::FORM_2143 : TaxReturnLib::FORM_2139)]),
			$this->getAncillaryCorporateText($eFinancialYear, $form)
		);

	}

	/**
	 * La place de la carte de la liasse sur la synthèse, quand les seuils mettent la société à l'impôt sur les
	 * sociétés : le même texte que la page de la liasse, pour que les deux écrans ne disent pas deux régimes.
	 */
	public function getAncillaryCorporateSummary(\financialYear\FinancialYear $eFinancialYear, string $form): string {

		$h = '<h3 class="mt-2">'.s("La liasse fiscale").'</h3>';
		$h .= '<p class="mb-2">'.$this->getAncillaryCorporateText($eFinancialYear, $form).'</p>';

		return $h;

	}

	protected function getAncillaryCorporateText(\financialYear\FinancialYear $eFinancialYear, string $form): string {
		return s("Les recettes commerciales de votre activité annexe dépassent les seuils de l'article 75 du CGI. La structure est alors à l'impôt sur les sociétés pour tout l'exercice {year}, activité agricole comprise, et sa déclaration de résultat est une {form}, que {siteName} ne fournit pas encore.", ['year' => $eFinancialYear->getLabel(), 'form' => self::getFormLabel($form)]);
	}

	/**
	 * Une société ne choisit pas de rattacher son activité annexe : ses seuils décident, et la liasse attend de
	 * pouvoir les lire. Les gestes sont ceux de la carte des seuils sur la synthèse.
	 */
	public function getAncillaryIncomplete(\financialYear\FinancialYear $eFinancialYear, array $threshold, bool $canWriteIncome, bool $canUpdateAssociates): string {

		$h = '<div class="util-block-info">';
			$h .= '<p>'.s("Le compte de résultat de la liasse compte l'activité annexe de la société selon les seuils de l'article 75 du CGI, que {siteName} ne peut pas encore lire pour l'exercice {value}.", $eFinancialYear->getLabel()).'</p>';

			if($threshold['missing'] !== []) {

				$h .= '<p>'.s("Il manque les recettes de {years}.", ['years' => implode(', ', $threshold['missing'])]).'</p>';

				if($canWriteIncome) {

					$h .= '<div>';
						foreach($threshold['missing'] as $year) {
							$h .= '<a href="'.\financialYear\IncomeUi::url($year).'" class="btn btn-outline-primary btn-sm">'.s("Saisir {year}", ['year' => $year]).'</a> ';
						}
					$h .= '</div>';

				}

			}

			if($threshold['associatesMissing']) {

				$h .= '<p>'.s("Le nombre d'associés exploitants n'est pas renseigné sur l'exercice. La limite du groupement en dépend.").'</p>';

				if($canUpdateAssociates) {
					$h .= '<div><a href="'.\structure\StructureUi::urlConnected('/financialYear/:update').'&id='.$eFinancialYear['id'].'" class="btn btn-outline-primary btn-sm">'.s("Renseigner les associés").'</a></div>';
				}

			}

			if($canWriteIncome === FALSE and $canUpdateAssociates === FALSE) {
				$h .= '<p>'.s("Vous n'avez pas les droits pour compléter ces informations, demandez à une personne qui gère la structure de le faire.").'</p>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * @param string $form La 2139 ou la 2143, qui détachent toutes deux l'activité annexe
	 * @param array $ancillary Ce que la liasse fait de l'activité annexe (TaxReturnLib::getAncillary())
	 * @param bool $isAncillaryWritable L'entreprise individuelle peut changer sa réponse
	 */
	public function getDurations(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form, int $months, ?int $monthsPrevious, array $ancillary, bool $isAncillaryWritable): string {

		$h = '<dl class="util-presentation util-presentation-3 mb-2">';

			// En tête : une ligne pleine ne se pose sans trou qu'en début de rangée, et la grille passe de quatre à six colonnes selon la largeur
			if(in_array($ancillary['state'], [TaxReturnLib::ANCILLARY_ATTACHED, TaxReturnLib::ANCILLARY_DETACHED], TRUE)) {

				$h .= '<dt>'.s("Activité annexe").\account\AncillaryUi::getBetaStamp().'</dt>';
				$h .= '<dd class="util-presentation-fill">';
					$h .= match($ancillary['state']) {
						TaxReturnLib::ANCILLARY_ATTACHED => s("Rattachée au bénéfice agricole"),
						TaxReturnLib::ANCILLARY_DETACHED => s("Déclarée à part"),
					};
					if($isAncillaryWritable) {
						$h .= ' <a href="'.self::url($eStructure, $eFinancialYear).':updateAncillary" class="btn btn-outline-primary btn-xs">'.s("Modifier").'</a>';
					}
				$h .= '</dd>';

			}

			$h .= '<dt>'.s("Formulaire").'</dt>';
			$h .= '<dd>'.s("{form} de {year}", ['form' => self::getFormLabel($form), 'year' => TaxReturnLib::FORMS[$form]['year']]).'</dd>';
			$h .= '<dt>'.s("Durée de l'exercice").'</dt>';
			$h .= '<dd>'.p("{value} mois", "{value} mois", $months).'</dd>';
			$h .= '<dt>'.s("Durée de l'exercice précédent").'</dt>';
			if($monthsPrevious === NULL) {
				$h .= '<dd><span class="util-empty">'.s("Aucun exercice précédent dans {siteName}").'</span></dd>';
			} else {
				$h .= '<dd>'.p("{value} mois", "{value} mois", $monthsPrevious).'</dd>';
			}

		$h .= '</dl>';

		return $h;

	}

	/**
	 * Ce qui vaut pour toute la liasse avant qu'on la lise : un millésime qui n'est pas celui de
	 * l'exercice (R2, calqué sur la déclaration de TVA) et un exercice encore ouvert (S3), sauf sous une liasse
	 * déposée. La tenue de trésorerie d'un exercice ouvert (R20) est une alerte des contrôles.
	 *
	 * @param int $versionYear Le millésime de l'exercice (TaxReturnLib::getYear()), que le bandeau nomme
	 */
	public function getNotices(\financialYear\FinancialYear $eFinancialYear, string $form, ?string $versionGap, int $versionYear, array $ancillary): string {

		$h = '';

		if($versionGap !== NULL) {

			$h .= \main\DesignUi::getCallout('warning', match($versionGap) {
				TaxReturnLib::VERSION_AHEAD => s("La version de {expected} de ce formulaire, celle de cet exercice, n'est pas encore disponible. Vous lisez celle de {value}, dont les cases peuvent avoir changé. L'équipe la met à jour dès sa parution.", [
					'expected' => $versionYear,
					'value' => TaxReturnLib::FORMS[$form]['year'],
				]),
				TaxReturnLib::VERSION_BEHIND => s("Cet exercice est antérieur au plus ancien formulaire que {siteName} connaisse : c'est celui de {value} qui vous est proposé, dont les cases peuvent différer de celles de l'imprimé de l'époque. Vérifiez-le sur le formulaire que vous télédéclarez.", TaxReturnLib::FORMS[$form]['year']),
			});

		}

		// Une liasse déposée se lit depuis sa photo, que la clôture ne changera pas
		if(
			$eFinancialYear->isClosed() === FALSE and
			self::isPhoto($eFinancialYear) === FALSE
		) {

			$h .= '<div class="util-block-info">'.s("L'exercice n'est pas encore clôturé : les montants sont calculés depuis vos écritures du jour et changeront jusqu'à la clôture.").'</div>';

		}

		// Aucun texte ne dit comment partager le bilan entre deux déclarations : le bloc le dit plutôt que de le partager
		if($ancillary['state'] === TaxReturnLib::ANCILLARY_DETACHED) {

			$h .= '<div class="util-block-info">';
				$h .= '<p>'.s("Votre activité annexe est déclarée à part. Le compte de résultat de cette liasse ne compte ni ses produits ni ses charges, et son résultat se déclare sur sa propre déclaration.").'</p>';
				$h .= '<p>'.s("Le bilan reste celui de toute la structure, car aucun texte ne fixe comment le partager entre les deux déclarations. Voyez-le avec un comptable.").'</p>';
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * @param array $associates Ce que la liste des associés montre en plus d'eux (AssociateLib) : les comptes
	 * courants par tiers (`accounts`), les tiers proposés (`cThirdPartyProposed`) et l'exercice repris (`eFinancialYearCopied`)
	 */
	public function getSheets(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturnData, array $associates, array $descriptions, bool $isWritable): string {

		return $this->getTabs($eFinancialYear, $this->getSheetLabels($taxReturnData), $this->getPanels($eStructure, $eFinancialYear, $taxReturnData, $associates, $descriptions, $isWritable));

	}

	/**
	 * Les feuillets en onglets, chacun avec son libellé et son numéro (getSheetLabels()) au-dessus de son contenu.
	 */
	protected function getTabs(\financialYear\FinancialYear $eFinancialYear, array $labels, array $panels): string {

		$h = '';

		// Une liasse déposée ne marque plus aucune case à renseigner (DepositLib::getFromPhoto())
		if(self::isPhoto($eFinancialYear) === FALSE) {
			$h .= \main\DesignUi::getCallout('info', s("Les cases marquées <span>ainsi</span> ne sont pas calculées par {siteName}, elles sont à renseigner vous-même.", ['span' => '<span class="util-not-auto">']));
		}

		$h .= '<div class="tabs tabs-h" id="tax-return-sheets" onrender="'.encode('Lime.Tab.restore(this, "'.array_key_first($labels).'")').'">';

			$h .= '<div class="tabs-item">';
				foreach($labels as $key => [$label, $sheet]) {
					$h .= \main\DesignUi::getTabItem($key, $label.'<br>'.$sheet);
				}
			$h .= '</div>';

			foreach($panels as $key => $panel) {
				$h .= '<div class="tab-panel" data-tab="'.$key.'">'.$panel.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les feuillets de la liasse dans l'ordre du Cerfa, par clé d'onglet : leur libellé et leur numéro.
	 * Le 2139-Ter porte les associés d'une société, et les frais généraux d'une exploitation individuelle, selon la
	 * forme que la liasse a lue, qui reste celle de sa photo une fois déposée.
	 */
	public function getSheetLabels(array $taxReturnData): array {

		$isCompany = $taxReturnData['declaration']['isCompany'];

		$labels = [
			'p' => [s("Déclaration"), '2139'],
			'a' => [s("Bilan simplifié"), '2139-A'],
			'b' => [s("Compte de résultat"), '2139-B'],
			'c' => [s("Immobilisations"), '2139-Bis'],
		];

		if($isCompany) {
			$labels['t'] = [s("Associés"), '2139-Ter'];
			$labels['k'] = [s("Capital"), '2139-C'];
		} else {
			$labels['t'] = [s("Frais généraux"), '2139-Ter'];
		}

		$labels['f'] = [s("Filiales"), '2139-D'];
		$labels['d'] = [s("Provisions"), '2139-E'];

		return $labels + self::getCreditLabels();

	}

	/**
	 * Le contenu de chaque feuillet, par clé d'onglet (getSheetLabels()) : l'écran les range en onglets, le
	 * PDF une page chacun.
	 */
	public function getPanels(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturnData, array $associates, array $descriptions, bool $isWritable, bool $isPdf = FALSE): array {

		$taxReturn = $taxReturnData['taxReturn'];
		$isCompany = $taxReturnData['declaration']['isCompany'];

		$uiFixedAsset = new FixedAssetUi();
		$uiDeclaration = new DeclarationUi();

		$panels = [];

		$panels['p'] = $uiDeclaration->getPanel($eStructure, $eFinancialYear, $taxReturnData['declaration'], $isWritable, $isPdf);

		$panels['a'] = '<div class="vat-cerfa-form">';
			$panels['a'] .= '<div class="stick-sm util-overflow">';
				$panels['a'] .= $this->getAssets($eStructure, $eFinancialYear, $taxReturn);
				$panels['a'] .= $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getLiabilitiesRows($isCompany), $taxReturnData['toFill'], $isWritable);
			$panels['a'] .= '</div>';
		$panels['a'] .= '</div>';

		$panels['b'] = $this->getForm('<h3>'.s("Section A · Compte de résultat").'</h3>', $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getResultRows(), $taxReturnData['toFill'], $isWritable));
		$panels['b'] .= new ResultUi()->getSection($eStructure, $eFinancialYear, $taxReturnData['result'], $isWritable);

		$panels['c'] = $uiFixedAsset->getFixedAssets($eStructure, $eFinancialYear, $taxReturnData['fixedAssets'], $descriptions);
		$panels['c'] .= $uiFixedAsset->getDisposals($eStructure, $eFinancialYear, $taxReturnData['disposals'], $taxReturnData['disposalTotals']);

		if($isCompany) {
			$panels['t'] = new AssociateUi()->getList($eStructure, $eFinancialYear, TaxReturnLib::FORM_2139, $taxReturnData['cAssociate'], $associates['accounts'], $associates['cThirdPartyProposed'], $associates['eFinancialYearCopied'], $isWritable);
			$panels['t'] .= new ShareUi()->getShares($eStructure, $eFinancialYear, TaxReturnLib::FORM_2139, $taxReturnData['cAssociate'], $taxReturnData['shares'], $isWritable);
		} else {
			$panels['t'] = $uiDeclaration->getGeneralExpenses($eStructure, $eFinancialYear, $taxReturnData['declaration'], $isWritable);
		}
		$panels['t'] .= $uiDeclaration->getMember($eStructure, $eFinancialYear, $taxReturnData['declaration'], $isWritable);
		$panels['t'] .= $uiDeclaration->getForeignAccounts($eStructure, $eFinancialYear, $taxReturnData['declaration'], $isWritable);

		if($isCompany) {
			$panels['k'] = new ShareUi()->getCapital($eStructure, $eFinancialYear, TaxReturnLib::FORM_2139, $taxReturnData['capital'], $isWritable);
		}

		$panels['f'] = new SubsidiaryUi()->getList($eStructure, $eFinancialYear, $taxReturnData['cSubsidiary'], $isWritable);

		$panels['d'] = new ProvisionUi()->getProvisions($eStructure, $eFinancialYear, $taxReturnData['provisions'], $taxReturnData['excess'], $taxReturnData['result'], $isWritable);

		return $panels + self::getCreditPanels($eStructure, $eFinancialYear, $taxReturnData['credit'], $isWritable, $isPdf);

	}

	/**
	 * La 2079-BIO et la 2069-RCI, après les feuillets de la liasse à l'impôt sur le revenu, 2139 comme 2143.
	 */
	protected static function getCreditLabels(): array {

		return [
			'o' => [s("Agriculture biologique"), '2079-BIO'],
			'h' => [s("Crédits d'impôt"), '2069-RCI'],
		];

	}

	/**
	 * L'écran montre toujours les deux imprimés, pour qu'on y saisisse de quoi demander un crédit. Le PDF n'imprime
	 * la 2079-BIO que si le crédit biologique est demandé, et la 2069-RCI que si l'un des deux l'est.
	 */
	protected static function getCreditPanels(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $credit, bool $isWritable, bool $isPdf): array {

		$uiCredit = new CreditUi();

		$panels = [];

		if(
			$isPdf === FALSE or
			$credit['isBio']
		) {
			$panels['o'] = $uiCredit->getBio($eStructure, $eFinancialYear, $credit, $isWritable, $isPdf);
		}

		if(
			$isPdf === FALSE or
			$credit['isClaimed']
		) {
			$panels['h'] = $uiCredit->getRci($eStructure, $eFinancialYear, $credit, $isWritable, $isPdf);
		}

		return $panels;

	}

	protected function getAssets(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturn): string {

		$columns = $this->getAssetsColumns();

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("{value} (€)", $columns[0]).'</th>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("{value} (€)", $columns[1]).'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("{value} (€)", $columns[2]).'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($this->getAssetsRows() as $row) {

				[$kind, $label] = $row;

				switch($kind) {

					case 'chapter':
						$h .= '<tr><th class="vat-cerfa-chapter-title" colspan="6">'.$label.'</th></tr>';
						break;

					case 'section':
						$h .= '<tr><th class="vat-cerfa-title" colspan="6">'.$label.'</th></tr>';
						break;

					// Une ligne sans colonne d'amortissement, que le net reprend telle quelle : capital souscrit non appelé, frais d'émission d'emprunt et écarts de conversion de la 2144
					case 'single':
						$h .= '<tr id="tax-return-case-'.$row[2].'">';
							$h .= '<td>'.$label.'</td>';
							$h .= '<td class="vat-cerfa-identifier">'.self::getCode($row[2]).'</td>';
							$h .= '<td class="vat-cerfa-input text-end">'.$this->getCaseLink($eStructure, $eFinancialYear, $taxReturn, $row[2]).$this->getCaseToday($eFinancialYear, $row[2]).'</td>';
							$h .= '<td class="vat-cerfa-identifier"></td>';
							$h .= '<td class="vat-cerfa-input"></td>';
							$h .= '<td class="vat-cerfa-input text-end">'.$this->getCase($taxReturn['cases'][$row[2]]).$this->getCaseToday($eFinancialYear, $row[2]).'</td>';
						$h .= '</tr>';
						break;

					default:
						$gross = $row[2];
						$depreciation = static::FORM::DEPRECIATIONS[$gross];

						$h .= '<tr id="tax-return-case-'.$gross.'"'.($kind === 'total' ? ' class="tr-bold"' : '').'>';
							$h .= '<td>'.$label.'</td>';
							$h .= '<td class="vat-cerfa-identifier">'.self::getCode($gross).'</td>';
							$h .= '<td class="vat-cerfa-input text-end">'.$this->getCaseLink($eStructure, $eFinancialYear, $taxReturn, $gross).$this->getCaseToday($eFinancialYear, $gross).'</td>';
							$h .= '<td class="vat-cerfa-identifier">'.self::getCode($depreciation).'</td>';
							$h .= '<td class="vat-cerfa-input text-end">'.$this->getCaseLink($eStructure, $eFinancialYear, $taxReturn, $depreciation).$this->getCaseToday($eFinancialYear, $depreciation).'</td>';
							$h .= '<td class="vat-cerfa-input text-end">'.$this->getCase($taxReturn['net'][$gross]).$this->getTodayNet($eFinancialYear, $gross).'</td>';
						$h .= '</tr>';
						break;

				}

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les colonnes de l'actif : brut, amortissements et provisions, net.
	 */
	protected function getAssetsColumns(): array {

		return [
			s("Brut"),
			s("Amortissements, provisions"),
			s("Net"),
		];

	}

	/**
	 * Le libellé d'une case à renseigner, que la 2033 complète d'une note.
	 */
	protected function getToFillLabel(string $code, string $label, array $case): string {
		return $label;
	}

	protected function getSimple(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturn, array $rows, array $toFill, bool $isWritable, ?string $header = NULL): string {

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title text-center">'.($header ?? s("Montant (€)")).'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($rows as $row) {

				[$kind, $label] = $row;

				switch($kind) {

					case 'chapter':
						$h .= '<tr><th class="vat-cerfa-chapter-title" colspan="3">'.$label.'</th></tr>';
						break;

					case 'section':
						$h .= '<tr><th class="vat-cerfa-title" colspan="3">'.$label.'</th></tr>';
						break;

					case 'toFill':
					case 'entry':
						$h .= ResultUi::getBody($row[2], new ResultUi()->getToFillRows($eStructure, $eFinancialYear, $row[2], $this->getToFillLabel($row[2], $label, $toFill[$row[2]]), $toFill[$row[2]], $isWritable, $kind === 'toFill'));
						break;

					case 'computed':
					case 'computedTotal':
						$h .= ResultUi::getBody($row[2], $this->getComputedRows($eFinancialYear, $row[2], $label, $taxReturn['cases'][$row[2]], $kind === 'computedTotal'));
						break;

					default:
						$h .= '<tr id="tax-return-case-'.$row[2].'"'.($kind === 'total' ? ' class="tr-bold"' : '').'>';
							$h .= '<td>'.($kind === 'part' ? '<i>'.$label.'</i>' : $label).'</td>';
							$h .= '<td class="vat-cerfa-identifier">'.self::getCode($row[2]).'</td>';
							$h .= '<td class="vat-cerfa-input text-end">'.$this->getCaseLink($eStructure, $eFinancialYear, $taxReturn, $row[2]).$this->getCaseToday($eFinancialYear, $row[2]).'</td>';
						$h .= '</tr>';
						break;

				}

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le code d'une case tel que l'imprimé l'écrit : « 982 bis » avec l'espace que l'identifiant ne porte pas, 137 ou
	 * 310 sans la lettre que portent ces deux cases du 2033-E, leur numéro étant déjà pris par un autre feuillet
	 * (Form2033_2026Lib::VALUE_ADDED_TO_FILL), et les codes de la 2143 sans le préfixe du formulaire ni le rang que
	 * leur donne un code doublé du Cerfa (Form2143_2026Lib::TO_FILL), préfixe du feuillet 2148 compris
	 * (Form2143_2026Lib::EXCESS), ceux de la 2149 et de la 2150 qui commencent par un chiffre (2A, 6Y), et A2 et A5 de
	 * la 2151, une lettre puis un chiffre. La lettre ne
	 * tombe que derrière trois chiffres, la forme des numéros du 2033 : 8E est une case du 2148. Le code rendu
	 * pour une saisie que le Cerfa ne code pas (2143-6J3, 2143-VA3, 2143-VMI) ne nomme pas sa cellule : son lieu se dit
	 * par la case de sa cellule ou par son cadre (Form2143ControlUi::getCaseWhere()).
	 */
	public static function getCode(string $code): string {
		return preg_replace(['/^([0-9]+)(bis|ter)$/', '/^([0-9]{3})E$/', '/^[0-9]{4}-([A-Z]{2})[0-9]?$/', '/^[0-9]{4}-([0-9][A-Z])$/', '/^2148-([A-Z][0-9A-Z])$/', '/^2143-([A-Z][0-9])$/'], ['$1 $2', '$1', '$1', '$1', '$1', '$1'], $code);
	}

	public function getUnclassified(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $unclassified, array $descriptions): string {

		if($unclassified === []) {
			return '';
		}

		$h = '<div id="tax-return-unclassified">';

			$h .= '<h3 class="mt-2">'.s("Comptes non classés").'</h3>';

			$h .= '<div class="util-table util-table-even tax-return-unclassified">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Compte").'</div>';
					$h .= '<div>'.s("Libellé").'</div>';
					$h .= '<div class="text-end">'.s("Solde").'</div>';
				$h .= '</div>';

				foreach($unclassified as $accountLabel => $balance) {

					$accountLabel = (string)$accountLabel;

					$h .= '<div class="util-table-row">';
						$h .= '<div>'.new \overview\CommonUi()->getDropdownClass($eStructure, $eFinancialYear, $accountLabel, $descriptions[$accountLabel]).'</div>';
						$h .= '<div>'.encode($descriptions[$accountLabel]).'</div>';
						$h .= '<div class="text-end">'.$this->getBalance($balance).'</div>';
					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le détail d'une case (R17) : ses comptes, chacun au centime avec le sens de son solde, puis
	 * leur somme et la case arrondie. Une case totalisée (R18) s'ouvre sur les cases qu'elle
	 * additionne, chacune ouvrant à son tour son détail. Une case pré-calculée saisie manuellement
	 * (CO, FX) dit sa saisie au-dessus du calcul, comme une case de la 2139-B (ResultUi::getDetail()).
	 *
	 * @param array|null $entry La case pré-calculée saisie manuellement, NULL sans saisie
	 */
	public function getDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $taxReturn, array $descriptions, array $sums, bool $isCredit, ?array $entry = NULL): \Panel {

		$isTotal = array_key_exists($code, static::FORM::TOTALS);

		$context = [$this->getSheet($code)];

		if(array_key_exists($code, static::FORM::DEPRECIATIONS)) {
			$context[] = s("brut");
		} else if(in_array($code, static::FORM::DEPRECIATIONS, TRUE)) {
			$context[] = s("amortissements et provisions");
		}

		$context[] = s("exercice {value}", $eFinancialYear->getLabel());

		if($isTotal) {
			$count = p("somme de {value} case", "somme de {value} cases", count(static::getComponents($code, $taxReturn)));
		} else {
			$count = p("{value} compte", "{value} comptes", count($taxReturn['accounts'][$code]));
		}

		$h = '<p>';
			if(self::isPseudoCase($code) === FALSE) {
				$h .= '<span class="badge badge-reference">'.self::getCode($code).'</span> ';
			}
			$h .= implode(', ', $context).' · '.$count;
		$h .= '</p>';

		if($entry !== NULL) {
			$h .= '<div class="util-block-info">';
				$h .= s("{user} a saisi {value} le {date}, à la place du calcul {computed}.", [
					'date' => \util\DateUi::numeric($entry['entry']['updatedAt'], \util\DateUi::DATE),
					'user' => \user\UserUi::name($entry['entry']['updatedBy']),
					'value' => \util\TextUi::number($entry['value'], 0),
					'computed' => \util\TextUi::number($entry['computed'], 0),
				]);
			$h .= '</div>';
		}

		if($isTotal) {
			$h .= $this->getDetailTotal($eStructure, $eFinancialYear, $code, $taxReturn);
		} else {
			$h .= $this->getDetailAccounts($eStructure, $eFinancialYear, $code, $taxReturn, $descriptions, $sums, $isCredit);
		}

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: $this->getTitleByCode($code),
			body: $h
		);

	}

	/**
	 * Les comptes d'une case, le solde en débit et crédit comme la balance (BalanceUi::list()), puis
	 * la case arrondie dans la colonne de son côté.
	 */
	protected function getDetailAccounts(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $taxReturn, array $descriptions, array $sums, bool $isCredit): string {

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th rowspan="2" class="td-vertical-align-middle td-min-content">'.s("Compte").'</th>';
					$h .= '<th rowspan="2" class="td-vertical-align-middle">'.s("Libellé").'</th>';
					$h .= '<th colspan="2" class="text-center">'.s("Solde").'</th>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th class="text-end">'.s("Débit").'</th>';
					$h .= '<th class="text-end">'.s("Crédit").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($taxReturn['accounts'][$code] as $accountLabel => $balance) {

					$accountLabel = (string)$accountLabel;

					$h .= '<tr>';
						$h .= '<td class="td-min-content">';
							$h .= new \overview\CommonUi()->getDropdownClass($eStructure, $eFinancialYear, $accountLabel, $descriptions[$accountLabel]);
						$h .= '</td>';
						$h .= '<td>'.encode($descriptions[$accountLabel]).'</td>';
						$h .= '<td class="text-end t-highlight">'.(($balance > 0) ? \util\TextUi::money($balance) : '').'</td>';
						$h .= '<td class="text-end t-highlight">'.(($balance < 0) ? \util\TextUi::money(abs($balance)) : '').'</td>';
					$h .= '</tr>';

				}

				$h .= '<tr class="tr-bold">';
					$h .= '<td></td>';
					$h .= '<td>'.s("Somme des comptes").'</td>';
					foreach([\journal\Operation::DEBIT, \journal\Operation::CREDIT] as $type) {
						$h .= '<td class="text-end t-highlight">'.(($sums[$type] !== 0.0) ? \util\TextUi::money($sums[$type]) : '').'</td>';
					}
				$h .= '</tr>';

				if(self::isPseudoCase($code) === FALSE) {

					$value = $this->getCase($taxReturn['cases'][$code]);

					$h .= '<tr class="tr-bold">';
						$h .= '<td></td>';
						$h .= '<td>'.s("Case {value}, arrondie à l'euro", self::getCode($code)).'</td>';
						$h .= '<td class="text-end t-highlight">'.($isCredit ? '' : $value).'</td>';
						$h .= '<td class="text-end t-highlight">'.($isCredit ? $value : '').'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getDetailTotal(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $taxReturn): string {

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Case").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach(static::getComponents($code, $taxReturn) as $component => $sign) {

					$value = $this->getCase($sign * ($taxReturn['cases'][$component]));

					$h .= '<tr>';
						$h .= '<td class="td-min-content">';
							if(self::isPseudoCase($component) === FALSE) {
								$h .= '<span class="badge badge-reference">'.self::getCode($component).'</span>';
							}
						$h .= '</td>';
						$h .= '<td>'.$this->getTitleByCode($component).'</td>';
						$h .= '<td class="text-end">';
							if($value !== '') {
								$h .= '<a href="'.self::urlDetail($eStructure, $eFinancialYear, $component).'">'.$value.'</a>';
							}
						$h .= '</td>';
					$h .= '</tr>';

				}

				$h .= '<tr class="tr-bold">';
					$h .= '<td></td>';
					$h .= '<td>'.$this->getLabels()[$code].'</td>';
					$h .= '<td class="text-end">'.$this->getCase($taxReturn['cases'][$code]).'</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * L'entrée de la liasse sur la synthèse de l'exercice (1A), sœur de la carte de la TVA.
	 *
	 * @param ?int $gaps Les écarts de la liasse, qui ne se calculent pas tant que l'impôt n'est pas renseigné
	 */
	/**
	 * @param string $ancillaryState L'état de l'activité annexe de `TaxReturnLib::getAncillary()` : une liasse qui attend
	 * sa réponse ou ses seuils n'a pas de contrôle à compter, et `$blocking` est alors NULL
	 */
	public function getCard(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, ?string $form, ?int $blocking, string $ancillaryState): string {

		$h = '<h3 class="mt-2">'.s("La liasse fiscale").'</h3>';

		$h .= '<div class="util-cards util-cards-3 util-cards-start mb-2">';

			$figures = '<div class="util-deck-figures">';
				$figures .= \main\DesignUi::getDeckFigure(s("Statut"), $eFinancialYear->isClosed() ? s("Arrêtée") : s("Provisoire"));
				if($eFinancialYear['incomeTax'] === NULL) {
					$figures .= \main\DesignUi::getDeckFigure(s("Impôt"), '<span class="color-muted">'.s("Non renseigné").'</span>');
				} else if($form === NULL or array_key_exists($form, TaxReturnLib::FORMS) === FALSE) {
					$figures .= \main\DesignUi::getDeckFigure(s("Liasse"), '<span class="color-muted">'.s("Non produite").'</span>');
				} else if($ancillaryState === TaxReturnLib::ANCILLARY_MISSING) {
					$figures .= \main\DesignUi::getDeckFigure(s("Activité annexe"), '<span class="color-muted">'.s("Non renseignée").'</span>'.\account\AncillaryUi::getBetaStamp());
				} else if($ancillaryState === TaxReturnLib::ANCILLARY_INCOMPLETE) {
					$figures .= \main\DesignUi::getDeckFigure(s("Seuils de l'activité annexe"), '<span class="color-muted">'.s("Incomplets").'</span>'.\account\AncillaryUi::getBetaStamp());
				} else {
					$figures .= \main\DesignUi::getDeckFigure(s("Contrôles bloquants"), '<span'.($blocking > 0 ? ' class="color-danger"' : '').'>'.$blocking.'</span>');
				}
			$figures .= '</div>';

			$title = match($form) {
				TaxReturnLib::FORM_2139 => s("Formulaire 2139 de {value}", TaxReturnLib::FORMS[TaxReturnLib::FORM_2139]['year']),
				TaxReturnLib::FORM_2065_2033 => s("Formulaire 2033 de {value}", TaxReturnLib::FORMS[TaxReturnLib::FORM_2065_2033]['year']),
				TaxReturnLib::FORM_2143 => s("Formulaire 2143 de {value}", TaxReturnLib::FORMS[TaxReturnLib::FORM_2143]['year']),
				TaxReturnLib::FORM_2065_2050, NULL => s("Liasse de l'exercice {value}", $eFinancialYear->getLabel()),
			};

			$h .= \main\DesignUi::getDeckEntry(self::url($eStructure, $eFinancialYear), 'file-earmark-text', 'accounting', $title, more: $figures);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Au réel normal, la place de la carte de la liasse (lot régime). Le régime de Ouvretaferme doit être celui que
	 * connaissent les impôts : la carte demande lequel figure sur la déclaration, avec la mesure du seuil, et laisse la
	 * place, une fois la réponse enregistrée, à la carte de la 2143 ou à une ligne pour une liasse que le logiciel ne
	 * produit pas. À l'impôt sur les sociétés, il n'y a pas de régime du bénéfice agricole à demander, et la ligne
	 * vient d'emblée (R6).
	 *
	 * @param array $realNormal La mesure de `ThresholdLib::measureRealNormal()`, vide au premier exercice ou sans carte
	 */
	public function getTaxSystem(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form, array $realNormal, bool $canWriteIncome, bool $canWriteStartedAt): string {

		$year = \financialYear\FinancialYearUi::getYear($eFinancialYear);

		$h = '<h3 class="mt-2">'.s("La liasse fiscale").'</h3>';

		if($eFinancialYear->acceptConfirmTaxSystem() === FALSE or $eFinancialYear['taxSystemConfirmedAt'] !== NULL) {

			if($eFinancialYear->isCorporateTax()) {
				$text = s("L'exercice {year} est à l'impôt sur les sociétés, et {siteName} ne produit pas encore la liasse {form}.", ['year' => $year, 'form' => self::getFormLabel($form)]);
			} else {
				$text = s("L'exercice {year} est déclaré au réel normal, et {siteName} ne produit pas encore la liasse {form}.", ['year' => $year, 'form' => self::getFormLabel($form)]);
			}

			if($eFinancialYear->assertUpdate()) {
				$text .= ' <a href="'.\structure\StructureUi::urlConnected('/financialYear/:update', $eStructure).'&id='.$eFinancialYear['id'].'">'.s("Ce n'est pas mon régime").'</a>';
			}

			$h .= '<p class="mb-2">'.$text.'</p>';

			return $h;

		}

		$h .= '<div class="util-cards util-cards-2 util-cards-start mb-2">';

			$content = '<p>'.match($form) {
				TaxReturnLib::FORM_2143 => s("L'exercice {year} est déclaré au réel normal, et sa liasse est une 2143. Confirmez le régime pour la retrouver ici.", ['year' => $year]),
				TaxReturnLib::FORM_2065_2050 => s("L'exercice {year} est déclaré au réel normal. {siteName} ne produit pas encore la liasse {form}.", ['year' => $year, 'form' => self::getFormLabel($form)]),
			}.'</p>';

			if($realNormal !== []) {
				$content .= new \overview\ThresholdUi($eFinancialYear->isCashReceipts())->getRealNormalMeasure($realNormal, $canWriteIncome, $canWriteStartedAt);
			}

			if($eFinancialYear->assertWrite()) {

				$content .= '<p class="mb-0"><b>'.s("Quel régime figure sur votre déclaration aux impôts ?").'</b></p>';

				$content .= '<div class="util-card-buttons">';
					$content .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/financialYear/:doConfirmTaxSystem', $eStructure).'" post-id="'.$eFinancialYear['id'].'" class="btn btn-outline-primary">'.s("Réel normal").'</a>';
					$content .= ' <a data-ajax="'.\structure\StructureUi::urlConnected('/financialYear/:doUpdateReelSimplifie', $eStructure).'" post-id="'.$eFinancialYear['id'].'" class="btn btn-outline-primary">'.s("Réel simplifié").'</a>';
				$content .= '</div>';

			}

			$h .= \main\DesignUi::getAccentCard('todo', NULL, s("Réel normal"), $content, grid: FALSE);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les rangs d'une case saisissable, tels que les renvoie son enregistrement : une case à renseigner
	 * de l'incrément 1 dans son tableau (V7), ou une case de la section B.
	 */
	public function getEntryRows(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $taxReturnData, bool $isWritable): string {

		$uiResult = new ResultUi();

		if(array_key_exists($code, $taxReturnData['toFill'])) {
			return $uiResult->getToFillRows($eStructure, $eFinancialYear, $code, $this->getLabels()[$code], $taxReturnData['toFill'][$code], $isWritable);
		}

		return $uiResult->getCaseRows($eStructure, $eFinancialYear, $code, $taxReturnData['result'], $isWritable);

	}

	/**
	 * Une case calculée depuis d'autres cases et non depuis des comptes : sa valeur ne s'ouvre sur aucun détail,
	 * les cases qui la composent sont sur le même feuillet.
	 */
	protected function getComputedRows(\financialYear\FinancialYear $eFinancialYear, string $code, string $label, int $value, bool $isTotal): string {

		$h = '<tr'.($isTotal ? ' class="tr-bold"' : '').'>';
			$h .= '<td>'.$label.'</td>';
			$h .= '<td class="vat-cerfa-identifier">'.self::getCode($code).'</td>';
			$h .= '<td class="vat-cerfa-input text-end">'.$this->getCase($value).$this->getCaseToday($eFinancialYear, $code).'</td>';
		$h .= '</tr>';

		return $h;

	}

	protected function getCaseLink(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturn, string $code): string {

		$value = $this->getCase($taxReturn['cases'][$code]);

		if(
			$value === '' or
			self::isPhoto($eFinancialYear)
		) {
			return $value;
		}

		return '<a href="'.self::urlDetail($eStructure, $eFinancialYear, $code).'">'.$value.'</a>';

	}

	/**
	 * Un cadre du formulaire : son titre et ses notes dans le bloc, seul le tableau dans la zone qui
	 * défile. Sous 575 px, `stick-sm` étire la zone à la largeur de l'écran : un titre ou une note
	 * posés dedans colleraient au bord et se couperaient avec le tableau.
	 */
	public function getForm(string $header, string $table = '', string $footer = ''): string {

		$h = '<div class="vat-cerfa-form">';
			$h .= $header;
			if($table !== '') {
				$h .= '<div class="stick-sm util-overflow">';
					$h .= $table;
				$h .= '</div>';
			}
			$h .= $footer;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une case arrondie à l'euro, vide à zéro (R14) et entre parenthèses quand elle est négative
	 * (R13), comme sur l'imprimé.
	 */
	public function getCase(int $value): string {

		if($value === 0) {
			return '';
		}

		$number = \util\TextUi::number(abs($value), 0);

		return ($value < 0) ? '('.$number.')' : $number;

	}

	protected function getBalance(float $balance): string {

		return \util\TextUi::money(abs($balance)).' '.(($balance > 0) ? s("débiteur") : s("créditeur"));

	}

	/**
	 * Les cases qu'additionne un total. Un montant sans case n'est cité que lorsqu'un compte le porte : CE
	 * l'activité annexe déclarée à part, DI de la 2143 le résultat d'un exercice précédent resté au compte 12.
	 */
	protected static function getComponents(string $code, array $taxReturn): array {

		$components = static::FORM::TOTALS[$code];

		foreach([TaxReturnLib::ANCILLARY_RESULT, Form2143_2026Lib::RESULT_ACCOUNTS] as $pseudoCase) {

			if(
				array_key_exists($pseudoCase, $components) and
				$taxReturn['accounts'][$pseudoCase] === []
			) {
				unset($components[$pseudoCase]);
			}

		}

		return $components;

	}

	/** Un montant que la liasse calcule sans qu'il ait de case sur le formulaire. */
	private static function isPseudoCase(string $code): bool {
		return in_array($code, [TaxReturnLib::UNVENTILATED_SALES, TaxReturnLib::ANCILLARY_RESULT, Form2143_2026Lib::RESULT_ACCOUNTS], TRUE);
	}

	public function getSheet(string $code): string {

		if(
			self::isPseudoCase($code) or
			in_array($code, array_column($this->getResultRows(), 2), TRUE)
		) {
			return s("2139-B");
		}

		return s("2139-A");

	}

	/**
	 * Le titre du panneau d'une case : son libellé sur l'imprimé, sauf pour les totaux de l'actif et
	 * du passif, que l'imprimé numérote (« Total I ») sans les nommer.
	 */
	public function getTitleByCode(string $code): string {

		return match($code) {
			'AW', 'AX' => s("Total de l'actif immobilisé"),
			'BP', 'BQ' => s("Total de l'actif circulant"),
			'BR', 'BS' => s("Total de l'actif"),
			'CG' => s("Total des capitaux propres"),
			'CN' => s("Total des dettes"),
			'CP' => s("Total du passif"),
			TaxReturnLib::UNVENTILATED_SALES => s("Ventes et rabais restés aux comptes 701 et 709"),
			TaxReturnLib::ANCILLARY_RESULT => s("Résultat de l'activité annexe déclarée à part"),
			default => $this->getLabels()[$code],
		};

	}

	/**
	 * Le libellé d'une case lu hors de son feuillet, par un contrôle (R115) ou la carte d'une liasse déposée : une case
	 * d'un tableau à plusieurs colonnes se lit avec sa colonne, les cases d'une même ligne portant le libellé de la ligne.
	 */
	public function getCaseLabel(string $code): string {

		$columns = $this->getColumnLabels();

		if(array_key_exists($code, $columns)) {
			return s("{line}, {column}", ['line' => $this->getLineLabel($code), 'column' => $columns[$code]]);
		}

		return $this->getLineLabel($code);

	}

	/**
	 * La colonne de chaque case qui en a une, nommée par l'en-tête de son tableau : le brut et les amortissements de
	 * l'actif.
	 */
	protected function getColumnLabels(): array {

		$columns = [];

		// « Amortissements, provisions » se lirait après le libellé de la ligne comme une suite de trois éléments
		[$gross] = array_map(mb_lcfirst(...), $this->getAssetsColumns());

		foreach(static::FORM::DEPRECIATIONS as $grossCode => $depreciationCode) {
			$columns[$grossCode] = $gross;
			$columns[$depreciationCode] = s("amortissements et provisions");
		}

		return $columns;

	}

	/**
	 * La ligne d'une case, sans sa colonne : une sous-ligne « dont … » ne se comprend qu'avec la ligne au-dessus
	 * d'elle, qu'elle détaille.
	 */
	public function getLineLabel(string $code): string {

		$parent = '';

		foreach($this->getLabelledRows() as $row) {

			if(in_array($row[0], ['line', 'total', 'entry', 'computed', 'computedTotal'], TRUE)) {
				$parent = $row[1];
			}

			if(
				in_array($row[0], ['part', 'toFill'], TRUE) and
				$row[2] === $code
			) {
				return s("{parent}, {label}", ['parent' => $parent, 'label' => $row[1]]);
			}

		}

		return strip_tags($this->getTitleByCode($code));

	}

	/**
	 * Les lignes où un « dont » se rattache à la ligne qui le précède.
	 */
	protected function getLabelledRows(): array {
		return array_merge($this->getLiabilitiesRows(), $this->getResultRows());
	}

	/**
	 * Le libellé de chaque case sur l'imprimé ; les deux cases d'une ligne de l'actif partagent le
	 * sien.
	 */
	protected function getLabels(): array {

		$labels = [];

		foreach(array_merge($this->getAssetsRows(), $this->getLiabilitiesRows(), $this->getResultRows()) as $row) {
			if(in_array($row[0], ['chapter', 'section'], TRUE) === FALSE) {
				$labels[$row[2]] = $row[1];
			}
		}

		foreach(static::FORM::DEPRECIATIONS as $gross => $depreciation) {
			$labels[$depreciation] = $labels[$gross];
		}

		return $labels;

	}

	/**
	 * Les lignes de l'actif : type, libellé et case du brut ; la case des amortissements se lit dans
	 * Form2139_2026Lib::DEPRECIATIONS.
	 */
	protected function getAssetsRows(): array {

		return [
			['chapter', s("Actif immobilisé")],
			['section', s("Immobilisations incorporelles")],
			['line', s("Frais d'établissement"), 'AA'],
			['line', s("Autres"), 'AC'],
			['section', s("Immobilisations corporelles")],
			['line', s("Terrains"), 'AE'],
			['line', s("Améliorations du fonds"), 'AG'],
			['line', s("Constructions"), 'AJ'],
			['line', s("Installations techniques, matériels et outillage"), 'AL'],
			['line', s("Plantations pérennes"), 'AN'],
			['line', s("Autres immobilisations corporelles"), 'AQ'],
			['line', s("Immobilisations corporelles en cours"), 'AS'],
			['line', s("Immobilisations financières"), 'AU'],
			['total', s("Total I"), 'AW'],
			['chapter', s("Actif circulant")],
			['line', s("Stocks"), 'AY'],
			['line', s("Avances et acomptes versés sur commandes"), 'BA'],
			['line', s("Créances clients et comptes rattachés"), 'BC'],
			['line', s("Autres"), 'BE'],
			['line', s("Valeurs mobilières de placement"), 'BG'],
			['line', s("Caisse, banques et autres disponibilités"), 'BJ'],
			['line', s("Charges constatées d'avance"), 'BN'],
			['total', s("Total II"), 'BP'],
			['total', s("Total de l'actif (I + II)"), 'BR'],
		];

	}

	/**
	 * Les rangs du passif. Le capital versé n'est demandé qu'à une société (Y17) ; les libellés des cases
	 * le connaissent toujours.
	 */
	protected function getLiabilitiesRows(bool $isCompany = TRUE): array {

		return [
			['chapter', s("Capitaux propres")],
			['line', s("Capital social ou individuel"), 'CA'],
			...($isCompany ? [['toFill', s("dont capital versé"), TaxReturnLib::PAID_CAPITAL]] : []),
			['line', s("Écarts de réévaluation"), 'CB'],
			['line', s("Réserves et report à nouveau"), 'CC'],
			['part', s("dont report à nouveau"), 'CD'],
			['line', s("Résultat de l'exercice"), 'CE'],
			['line', s("Subventions d'investissement et provisions réglementées"), 'CF'],
			['part', s("dont subventions d'investissement"), 'CT'],
			['total', s("Total I"), 'CG'],
			['total', s("Provisions pour risques et charges (total II)"), 'CH'],
			['chapter', s("Dettes")],
			['line', s("Concours bancaires courants et découverts bancaires"), 'CR'],
			['line', s("Autres emprunts et dettes assimilées"), 'CS'],
			['toFill', s("dont emprunts fonciers"), 'CO'],
			['line', s("Avances et acomptes reçus sur commandes en cours"), 'CJ'],
			['line', s("Fournisseurs et comptes rattachés"), 'CK'],
			['line', s("Autres dettes"), 'CL'],
			['line', s("Produits constatés d'avance"), 'CM'],
			['total', s("Total III"), 'CN'],
			['total', s("Total du passif (I + II + III)"), 'CP'],
		];

	}

	protected function getResultRows(): array {

		return [
			['chapter', s("Produits d'exploitation")],
			['section', s("Production vendue")],
			['line', s("Produits végétaux"), 'EA'],
			['line', s("Produits animaux"), 'EB'],
			['line', s("Produits transformés"), 'EC'],
			['line', s("Animaux"), 'ED'],
			['line', s("Autre production vendue (biens et services)"), 'EE'],
			['line', s("Variation d'inventaire, animaux reproducteurs"), 'EF'],
			['line', s("Variation de production stockée"), 'EG'],
			['line', s("Production immobilisée"), 'EH'],
			['line', s("Production autoconsommée"), 'EJ'],
			['line', s("Indemnités et subventions d'exploitation"), 'EL'],
			['part', s("dont remboursement forfaitaire de TVA"), 'EK'],
			['line', s("Autres produits"), 'EN'],
			['part', s("dont quotes-parts de résultat sur opérations faites en commun"), 'EM'],
			['total', s("Total des produits d'exploitation (I)"), 'EP'],
			['chapter', s("Charges d'exploitation")],
			['section', s("Achats")],
			['line', s("D'approvisionnement"), 'EQ'],
			['line', s("D'animaux"), 'ER'],
			['line', s("Autres achats et charges externes"), 'ES'],
			['line', s("Variation de stock"), 'ET'],
			['line', s("Loyer, fermage et charges locatives"), 'EU'],
			['line', s("Impôts, taxes et versements assimilés"), 'EV'],
			['toFill', s("dont taxes foncières"), 'EO'],
			['line', s("Rémunération"), 'EX'],
			['part', s("dont rémunération du travail de l'exploitant"), 'EW'],
			['line', s("Cotisations personnelles de l'exploitant"), 'EY'],
			['toFill', s("dont cotisations obligatoires hors CSG et CRDS"), 'DH'],
			['toFill', s("dont cotisations facultatives Madelin"), 'DL'],
			['toFill', s("dont cotisations facultatives aux nouveaux plans d'épargne retraite"), 'DM'],
			['line', s("Autres charges sociales"), 'DG'],
			['line', s("Dotations aux amortissements et provisions"), 'EZ'],
			['part', s("dont provisions"), 'HJ'],
			['toFill', s("dont amortissement du fonds"), 'HI'],
			['line', s("Autres charges"), 'FB'],
			['part', s("dont quotes-parts de résultat sur opérations faites en commun"), 'FA'],
			['total', s("Total des charges d'exploitation (II)"), 'FC'],
			['total', s("Résultat d'exploitation (I − II)"), 'FD'],
			['chapter', s("Produits et charges divers")],
			['line', s("Produits financiers (III)"), 'FE'],
			['part', s("dont produits nets sur cessions de valeurs mobilières de placement"), 'DJ'],
			['line', s("Produits exceptionnels (IV)"), 'FF'],
			['line', s("Charges financières (V)"), 'FG'],
			['part', s("dont charges nettes sur cessions de valeurs mobilières de placement"), 'DK'],
			['line', s("Charges exceptionnelles (VI)"), 'FH'],
			['total', s("Bénéfice ou perte"), 'FJ'],
		];

	}

}
?>
