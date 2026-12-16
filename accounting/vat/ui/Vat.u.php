<?php
namespace vat;

class VatUi {

	/** Au-delà, la liste des lignes non comptées repousserait le formulaire hors de l'écran */
	private const UNLINKED_REPORT_LIMIT = 5;

	public function __construct() {
		\Asset::css('vat', 'vat.css');
		\Asset::js('vat', 'vat.js');
	}

	/**
	 * Écran d'attente d'une structure dont la déclaration de TVA n'est pas paramétrée.
	 *
	 * L'exigibilité décide de la date à laquelle une opération entre dans une période : sans elle,
	 * aucune déclaration ne peut être remplie. On la demande avant tout, plutôt que de servir un
	 * écran vide. Le régime et la fréquence, eux, se demandent sur l'exercice (getVatSettingsStep()).
	 *
	 * Comme pour le GAEC, le formulaire poste sur la configuration de la structure : les contrôles
	 * de build() et les libellés des champs restent en un seul endroit.
	 */
	public function getVatConfiguration(\structure\Structure $eStructure): string {

		$h = '<div class="util-block-info">';

			$h .= '<h4>'.s("Votre TVA n'est pas encore paramétrée").'</h4>';
			$h .= '<p>'.s("L'<b>exigibilité</b> détermine la date à laquelle une opération entre dans une période de déclaration. Renseignez-la pour accéder à votre déclaration.").'</p>';

			$eConfiguration = $eStructure->conf();

			if($eConfiguration->canWrite() === FALSE) {

				$h .= '<p class="mb-0">'.s("Vous n'avez pas les droits pour modifier ce paramétrage : demandez à une personne qui gère la structure de le compléter.").'</p>';
				$h .= '</div>';

				return $h;

			}

			$form = new \util\FormUi();

			$h .= $form->openAjax(\structure\StructureUi::urlConnected('/structure/configuration:doUpdateVatDeclaration', $eStructure), ['autocomplete' => 'off']);

				$h .= $form->hidden('id', $eConfiguration['id']);

				$h .= $form->dynamicGroups($eConfiguration, ['vatChargeability*']);

				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les gestes rares de la déclaration, en disques à droite de sa fiche : ce qui se règle sur l'exercice de la période
	 * affichée, puis ce qui se règle sur la structure. Un exercice gelé par une déclaration déposée n'a pas de disque, sa
	 * fiche dit pourquoi sous le régime de TVA (getVatSettingsFrozen()).
	 */
	public function getDiscs(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		$h = '';

		if($eFinancialYear->notEmpty() and $eFinancialYear->assertUpdateVat()) {

			$attributes = ['href' => \structure\StructureUi::urlConnected('/financialYear/:updateVat', $eStructure).'&id='.$eFinancialYear['id']];

			$confirm = $this->getSettingsConfirm($eStructure, $eFinancialYear);

			if($confirm !== NULL) {
				$attributes['data-confirm'] = $confirm;
			}

			$label = $eFinancialYear->isCashReceipts()
				? s("Régime et fréquence de TVA de l'année {value}", $eFinancialYear->getLabel())
				: s("Régime et fréquence de TVA de l'exercice {value}", $eFinancialYear->getLabel());

			$h .= \main\DesignUi::getDiscLink($label, 'sliders', $attributes);

		}

		$h .= \main\DesignUi::getDiscLink(s("Paramètres de TVA de la structure"), 'building-gear', ['href' => '/structure/configuration:updateVat?id='.$eStructure['id']]);

		return '<div class="util-record-actions util-discs">'.$h.'</div>';

	}

	/**
	 * Un contenu à gauche, les disques à droite : la fiche de l'onglet général, ou l'écran qui demande la forme du GAEC,
	 * d'où les paramètres de TVA restent atteignables.
	 */
	private function getWithDiscs(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $content): string {

		return \main\DesignUi::getLayoutAside($content, $this->getDiscs($eStructure, $eFinancialYear), 'md', attributes: ['class' => 'mt-1 mb-2']);

	}

	/**
	 * Pourquoi le régime et la fréquence de l'exercice ne se modifient plus : ce qui ne peut plus changer reste dit, avec
	 * l'endroit où le changer. NULL quand ils se modifient encore, ou qu'ils ne se modifieraient pas de toute façon
	 * (exercice clos, sans TVA, personne sans le droit).
	 */
	public function getVatSettingsFrozen(\financialYear\FinancialYear $eFinancialYear): ?string {

		if($eFinancialYear->empty() or $eFinancialYear->assertUpdateVat()) {
			return NULL;
		}

		$vatSettingsFrozenBy = $eFinancialYear->getVatSettingsFrozenBy();

		if(
			$eFinancialYear->canUpdate() === FALSE or
			$eFinancialYear->isClosed() or
			$eFinancialYear['hasVat'] === FALSE or
			$vatSettingsFrozenBy === NULL
		) {
			return NULL;
		}

		return match($vatSettingsFrozenBy) {
			\financialYear\FinancialYear::VAT_FROZEN_BY_LAW => s("Une déclaration de cet exercice est déposée : changez le régime sur l'exercice suivant."),
			\financialYear\FinancialYear::VAT_FROZEN_BY_OTF => s("Une déclaration de cet exercice est déposée : écrivez à l'équipe de {siteName} sur Discord."),
		};

	}

	/**
	 * Ce que le changement emporte, dit avant le clic : les brouillons de l'exercice, supprimés. Rien à
	 * confirmer quand il n'en a aucun.
	 */
	private function getSettingsConfirm(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): ?string {

		$eFinancialYear->expects(['cDeclarationDraft', 'vatFrequency']);

		$confirm = [];

		foreach($eFinancialYear['cDeclarationDraft'] as $eDeclaration) {
			$confirm[] = s("Votre brouillon de déclaration de {period} sera supprimé.", [
				'period' => $this->getPeriod($eStructure, [
					'from' => $eDeclaration['from'],
					'to' => $eDeclaration['to'],
					'financialYear' => $eFinancialYear,
				]),
			]);
		}

		if($confirm === []) {
			return NULL;
		}

		$confirm[] = s("Les périodes de l'exercice seront recalculées. Continuer ?");

		return join(' ', $confirm);

	}

	/**
	 * L'étape qui ouvre la première déclaration d'un exercice, tant qu'il n'a ni régime ni fréquence.
	 *
	 * Une étape de frise plutôt qu'un bloc : elle prend la place de la première période dans la
	 * grille des déclarations, et c'est bien d'un temps du calendrier qu'il s'agit. Son marqueur ne
	 * porte pas de rang, il n'y a qu'une étape.
	 *
	 * La synthèse est le seul écran qui la porte : l'écran de TVA dédié renvoie ici plutôt que de
	 * servir une page sans période (vat.p.php).
	 */
	public function getVatSettingsStep(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		if($eFinancialYear->assertUpdateVat() === FALSE) {
			return $this->getVatSettingsEmpty($eFinancialYear);
		}

		$h = '<h3 class="mt-2">'.s("La déclaration de TVA").'</h3>';

		$h .= '<div class="util-cards util-cards-3 util-cards-start mb-2">';

			$h .= '<div class="util-campaign">';

				// Un href simple, comme les autres liens de panneau du dépôt : il passe par
				// Ajax.Navigation, qui pose le panneau au-dessus de l'écran. data-ajax, lui, poste
				// (mesuré, « not found Page::post('updateVat') ») et la route est un ->update() en GET.
				$h .= '<a class="util-campaign-step is-active" href="'.\structure\StructureUi::urlConnected('/financialYear/:updateVat', $eStructure).'&id='.$eFinancialYear['id'].'">';

					$h .= '<div class="util-campaign-marker">'.\Asset::icon('receipt').'</div>';

					$h .= '<div class="util-campaign-content">';
						$h .= '<div class="util-campaign-date">'.($eFinancialYear->isCashReceipts() ? s("Année {value}", $eFinancialYear->getLabel()) : s("Exercice {value}", $eFinancialYear->getLabel())).'</div>';
						$h .= '<div class="util-campaign-label">'.s("Ouvrir ma première déclaration").'</div>';
						$h .= '<div class="util-campaign-description">'.(
							($eFinancialYear['vatSystem'] !== NULL and $eFinancialYear['vatFrequency'] !== NULL)
								? s("Votre exercice ne suit pas l'année civile : confirmez sur quelle période porte votre déclaration annuelle.")
								: s("Confirmez le régime de TVA et la fréquence de vos déclarations : les périodes à déclarer en découlent.")
						).'</div>';
					$h .= '</div>';

				$h .= '</a>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getLegalStep(\structure\Structure $eStructure): string {

		$h = '<h3 class="mt-2">'.s("La déclaration de TVA").'</h3>';

		$h .= '<div class="util-cards util-cards-3 util-cards-start mb-2">';

			$h .= '<div class="util-campaign">';

				$h .= '<a class="util-campaign-step is-active" href="/structure/structure:updateLegal?id='.$eStructure['id'].'">';

					$h .= '<div class="util-campaign-marker">'.\Asset::icon('person-vcard').'</div>';

					$h .= '<div class="util-campaign-content">';
						$h .= '<div class="util-campaign-label">'.s("Compléter les informations légales").'</div>';
						$h .= '<div class="util-campaign-description">'.s("La date limite de vos déclarations dépend de l'adresse et du nom légal de votre structure.").'</div>';
					$h .= '</div>';

				$h .= '</a>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'exercice n'a pas de régime de TVA et n'en aura pas.
	 *
	 * Deux causes, et une seule s'affiche. Quand c'est la personne qui n'a pas le droit, il n'y a
	 * rien à dire : on ne montre pas une case vide à qui ne pourrait pas la remplir, titre compris
	 * (décision de l'utilisatrice en recette). Quand c'est l'exercice qui refuse, parce qu'il est clos
	 * ou qu'il n'était pas assujetti, le titre suffit à le dire.
	 */
	private function getVatSettingsEmpty(\financialYear\FinancialYear $eFinancialYear): string {

		if($eFinancialYear->canUpdate() === FALSE) {
			return '';
		}

		$h = '<h3 class="mt-2">'.s("La déclaration de TVA").'</h3>';

		$h .= \main\DesignUi::getBlockEmpty(s("Pas de déclaration de TVA sur cet exercice"));

		return $h;

	}

	/**
	 * Écran d'attente d'un GAEC dont on ignore la forme ou le nombre d'associés.
	 *
	 * Les deux commandent la taxe sur le chiffre d'affaires des exploitants agricoles : un GAEC total
	 * multiplie le forfait et le seuil des tranches par son nombre d'associés, un GAEC partiel en est
	 * dispensé parce que ses associés déclarent chacun de leur côté. Sans l'information, la
	 * déclaration serait fausse — mieux vaut la demander que de la deviner.
	 *
	 * Le formulaire poste sur la mise à jour de l'exercice, et non sur une route dédiée : les
	 * contrôles de build() et les libellés des champs restent ceux de l'exercice, en un seul endroit.
	 *
	 * Les disques de l'onglet général l'accompagnent : les paramètres de TVA ne s'atteignent pas ailleurs depuis l'écran.
	 */
	public function getGaecInformation(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		$h = '<div class="util-block-info">';

			$h .= '<h4>'.s("Votre GAEC n'est pas complètement renseigné").'</h4>';
			$h .= '<p>'.s("La déclaration de TVA comporte la <b>taxe sur le chiffre d'affaires des exploitants agricoles</b>, dont le montant dépend de la forme de votre GAEC et de son nombre d'associé·e·s. Renseignez-les pour accéder à votre déclaration.").'</p>';

			if($eFinancialYear->canWrite() === FALSE) {

				$h .= '<p class="mb-0">'.s("Vous n'avez pas les droits pour modifier l'exercice {value} : demandez à une personne qui gère la structure de le compléter.", $eFinancialYear->getLabel()).'</p>';
				$h .= '</div>';

				return $this->getWithDiscs($eStructure, $eFinancialYear, $h);

			}

			$form = new \util\FormUi();

			$h .= $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/:doUpdateGaec', $eStructure), ['autocomplete' => 'off']);

				$h .= $form->hidden('structure', $eStructure['id']);
				$h .= $form->hidden('id', $eFinancialYear['id']);

				$h .= $form->dynamicGroups($eFinancialYear, ['gaecFormat*', 'associates']);

				$h .= $form->group(
					content: $form->submit(s("Enregistrer et accéder à ma déclaration"))
				);

			$h .= $form->close();

		$h .= '</div>';

		return $this->getWithDiscs($eStructure, $eFinancialYear, $h);

	}

	/**
	 * @param \financialYear\FinancialYear $eFinancialYearVatToConfirm L'exercice précédent, ouvert, dont seule l'option de
	 *                                    l'annuelle manque : son étape prend la place de ses périodes.
	 */
	public function list(\structure\Structure $eStructure, array $allPeriods, \Collection $cDeclaration, \financialYear\FinancialYear $eFinancialYearVatToConfirm = new \financialYear\FinancialYear()): string {

		$h = '';

		// Le nombre de déclarations affichées, et non la fréquence de l'exercice : la récapitulative, les
		// déclarations d'avant le paramétrage par exercice, les périodes reprises des exercices antérieurs et
		// l'étape qui confirme l'annuelle de l'exercice précédent en ajoutent.
		$declarations = count($allPeriods) + ($eFinancialYearVatToConfirm->notEmpty() ? 1 : 0);

		if($declarations > 1) {

			$h .= '<h3 class="mt-2">'.s("Les déclarations de TVA").'</h3>';

		} else {

			$h .= '<h3 class="mt-2">'.s("La déclaration de TVA").'</h3>';

		}

		// Trois blocs au plus, toujours dans cet ordre : ce qui est derrière, ce qui est à faire
		// maintenant, ce qui attend. En mensuel, les douze périodes tenaient sur douze cartes.
		$today = \Clock::date();
		$declarable = [];
		$future = [];

		// Une période ne se déclare qu'une fois terminée : celle en cours n'est pas déclarable,
		// elle rejoint donc les suivantes
		foreach($allPeriods as $period) {

			if($period['to'] < $today) {
				$declarable[] = $period;
			} else {
				$future[] = $period;
			}

		}

		// La déclaration à traiter maintenant est celle de la dernière période échue
		$current = ($declarable === []) ? [] : [array_pop($declarable)];

		// Les plus récentes en premier : c'est la dernière déclarée qu'on vient revoir
		$past = array_reverse($declarable);

		$h .= '<div class="util-cards util-cards-3 util-cards-start mb-2">';

			if($eFinancialYearVatToConfirm->notEmpty()) {
				$h .= $this->getVatOptionStep($eStructure, $eFinancialYearVatToConfirm);
			}

			$h .= $this->getPeriodGroup($eStructure, $cDeclaration, $past, s("Déclarations passées"), 'clock-history');

			foreach($current as $period) {
				$h .= $this->getPeriodCard($eStructure, $cDeclaration, $period, isCurrent: TRUE);
			}

			$h .= $this->getPeriodGroup($eStructure, $cDeclaration, $future, s("Déclarations à venir"), 'calendar3');

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un paquet de déclarations : une pile dépliable dès qu'il y en a deux, une carte pleine s'il
	 * n'y en a qu'une — une pile à un élément annoncerait une épaisseur qui n'existe pas.
	 */
	private function getPeriodGroup(\structure\Structure $eStructure, \Collection $cDeclaration, array $periods, string $title, string $icon): string {

		if($periods === []) {
			return '';
		}

		if(count($periods) === 1) {
			return $this->getPeriodCard($eStructure, $cDeclaration, first($periods));
		}

		$layers = min(count($periods) - 1, 3);

		$h = '<div class="util-deck util-deck-'.$layers.'">';

			$h .= \main\DesignUi::getDeckHead($icon, 'accounting', $title, p("{value} déclaration", "{value} déclarations", count($periods)), toggle: \main\DesignUi::getDeckToggle());

			$h .= '<div class="util-deck-fold">';

				foreach($periods as $period) {

					$eDeclaration = $cDeclaration->offsetExists($period['from']) ? $cDeclaration->offsetGet($period['from']) : new Declaration();
					$isInFuture = ($period['from'] > \Clock::date());

					$detail = $this->getPeriodDetail($period);
					$name = '<div class="util-deck-row-name">'.$this->getPeriod($eStructure, $period).($detail === NULL ? '' : '<div class="util-annotation">'.implode(' ', $detail).'</div>').$this->getDeclaredAt($eDeclaration).'</div>';

					$status = $this->getStatus($eDeclaration, $isInFuture);

					if($isInFuture) {
						$h .= '<div class="util-deck-row">'.$name.'</div>';
					} else {
						$h .= '<a href="'.\structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&from='.$period['from'].'" class="util-deck-row">';
							$h .= $name;
							$h .= $status;
							$h .= '<span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span>';
						$h .= '</a>';
					}

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	private function getPeriodCard(\structure\Structure $eStructure, \Collection $cDeclaration, array $period, bool $isCurrent = FALSE): string {

		$eDeclaration = $cDeclaration->offsetExists($period['from']) ? $cDeclaration->offsetGet($period['from']) : new Declaration();

		$isInFuture = ($period['from'] > \Clock::date());

		$detail = $this->getPeriodDetail($period);

		$figures = '';

		$status = $this->getStatus($eDeclaration, $isInFuture);

		if($status !== '') {
			$figures .= \main\DesignUi::getDeckFigure(s("Statut"), $status);
		} else if($isCurrent) {
			// La période en cours est la seule sur laquelle il reste quelque chose à faire
			$figures .= \main\DesignUi::getDeckFigure(s("Statut"), '<span class="color-muted">'.s("Non renseignée").'</span>');
		}

		// Sans déclaration, seule la période en cours annonce son échéance : une structure qui a déposé ses
		// anciennes périodes hors de Ouvretaferme verrait sinon tout son historique en retard
		if($eDeclaration->exists()) {
			$limit = ($eDeclaration['declaredAt'] === NULL) ? $eDeclaration['limit'] : NULL;
		} else {
			$limit = $isCurrent ? $period['limit'] : NULL;
		}

		if($limit !== NULL) {
			$figures .= \main\DesignUi::getDeckFigure(s("Date limite"), '<span '.($limit < \Clock::date() ? 'class="color-warning"' : '').'>'.\util\DateUi::numeric($limit).'</span>');
		}

		$text = ($detail === NULL) ? '' : implode(' ', $detail);
		$more = $this->getDeclaredAt($eDeclaration).(($figures === '') ? '' : '<div class="util-deck-figures">'.$figures.'</div>');

		if($isInFuture) {

			$h = '<div class="util-deck">';
				$h .= \main\DesignUi::getDeckHead('receipt', 'inactive', $this->getPeriod($eStructure, $period), $text, more: $more);
			$h .= '</div>';

			return $h;

		}

		return \main\DesignUi::getDeckEntry(\structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&from='.$period['from'], 'receipt', 'accounting', $this->getPeriod($eStructure, $period), $text, more: $more);

	}

	/**
	 * La ligne de détail d'une période que la déclaration annuelle rend singulière : intercalaire, ou à
	 * cheval sur plusieurs exercices. NULL pour toutes les autres, qui n'ont rien à dire de plus. Le deck et
	 * la pile joignent libellé et valeur en seconde ligne : un seul jeu de textes.
	 *
	 * @return array{string, string}|null Libellé, valeur
	 */
	private function getPeriodDetail(array $period): ?array {

		if($period['intercalaire'] !== NULL) {

			return [
				s("Période intercalaire"),
				match($period['intercalaire']) {
					'before' => s("avant l'exercice {value}", \financialYear\FinancialYearUi::getUnbreakableLabel($period['eFinancialYearOption'])),
					'after' => s("après l'exercice {value}", \financialYear\FinancialYearUi::getUnbreakableLabel($period['eFinancialYearOption'])),
				},
			];

		}

		if($period['cFinancialYearCrossed']->count() > 1 or $period['isBeyondLastFinancialYear']) {
			return [s("Exercices"), $this->getFinancialYearLabels($period)];
		}

		return NULL;

	}

	/**
	 * Les exercices que la période traverse, dans l'ordre. Ils se nomment d'après les dates : une période qui
	 * dépasse la clôture du dernier exercice existant traverse aussi le suivant, même s'il n'est pas créé.
	 */
	private function getFinancialYearLabels(array $period): string {

		$labels = [];

		foreach($period['cFinancialYearCrossed'] as $eFinancialYear) {
			$labels[] = \financialYear\FinancialYearUi::getUnbreakableLabel($eFinancialYear);
		}

		if($period['isBeyondLastFinancialYear']) {
			return s("{list} et le suivant", ['list' => join(', ', $labels)]);
		}

		$last = array_pop($labels);

		return s("{list} et {last}", ['list' => join(', ', $labels), 'last' => $last]);

	}

	/**
	 * L'étape de l'exercice précédent dont l'option de l'annuelle manque : son réglage change les déclarations
	 * de l'année où s'ouvre l'exercice regardé (`vatYearCoveringNext`, posé par la page), et l'étape ouvre son
	 * panneau à lui.
	 */
	private function getVatOptionStep(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		$eFinancialYear->expects(['vatYearCoveringNext']);

		$h = '<div class="util-campaign">';

			$h .= '<a class="util-campaign-step is-active" href="'.\structure\StructureUi::urlConnected('/financialYear/:updateVat', $eStructure).'&id='.$eFinancialYear['id'].'">';

				$h .= '<div class="util-campaign-marker">'.\Asset::icon('receipt').'</div>';

				$h .= '<div class="util-campaign-content">';
					$h .= '<div class="util-campaign-date">'.($eFinancialYear->isCashReceipts() ? s("Année {value}", \financialYear\FinancialYearUi::getUnbreakableLabel($eFinancialYear)) : s("Exercice {value}", \financialYear\FinancialYearUi::getUnbreakableLabel($eFinancialYear))).'</div>';
					$h .= '<div class="util-campaign-label">'.s("Confirmer la période de la déclaration annuelle").'</div>';
					$h .= '<div class="util-campaign-description">'.s("Vos déclarations de {year} couvrent aussi cet exercice : leur période dépend du réglage de l'exercice {label}.", ['year' => $eFinancialYear['vatYearCoveringNext'], 'label' => \financialYear\FinancialYearUi::getUnbreakableLabel($eFinancialYear)]).'</div>';
				$h .= '</div>';

			$h .= '</a>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Chaîne vide quand il n'y a rien à dire : une période à venir n'aura jamais de statut, et
	 * une période passée sans déclaration n'a pas à afficher un « Non renseignée » qu'on ne peut
	 * plus corriger. Seule la période en cours mérite qu'on le signale, cf. getPeriodCard().
	 */
	private function getStatus(Declaration $eDeclaration, bool $isInFuture): string {

		if($isInFuture or $eDeclaration->empty()) {
			return '';
		}

		if($eDeclaration['accountedAt'] !== NULL) {
			return '<span class="color-success">'.\Asset::icon('journal-check').' '.s("Comptabilisée").'</span>';
		}

		if($eDeclaration['declaredAt'] !== NULL) {
			return '<span>'.\Asset::icon('building-check').' '.s("Déclarée").'</span>';
		}

		if($eDeclaration['updatedAt'] !== NULL) {
			return '<span>'.\Asset::icon('floppy-fill').' '.s("Brouillon").'</span>';
		}

		return '';

	}

	/**
	 * La date de dépôt se lit sous le nom de la période : posée à côté du statut, dans la colonne étroite, elle écraserait le nom
	 */
	private function getDeclaredAt(Declaration $eDeclaration): string {

		if($eDeclaration->empty() or $eDeclaration['accountedAt'] !== NULL or $eDeclaration['declaredAt'] === NULL) {
			return '';
		}

		return '<div class="util-annotation">'.s("le {value}", \util\DateUi::numeric($eDeclaration['declaredAt'], \util\DateUi::DATE)).'</div>';

	}

	/**
	 * Le nom d'une période, tiré de ses seules bornes et non de la fréquence de son exercice : une
	 * récapitulative ou une déclaration déposée à une autre fréquence n'a pas la forme de celle-ci, et
	 * un exercice sans fréquence peut porter des déclarations déposées.
	 */
	public function getPeriod(\structure\Structure $eStructure, array $vatParameters): string {

		$from = $vatParameters['from'];
		$to = $vatParameters['to'];

		$monthFrom = ucfirst(\util\DateUi::getMonthName(mb_substr($from, 5, 2)));
		$monthTo = ucfirst(\util\DateUi::getMonthName(mb_substr($to, 5, 2)));

		if(mb_substr($from, 0, 4) !== mb_substr($to, 0, 4)) {

			return s("{month1} {year1} à {month2} {year2}", [
				'month1' => $monthFrom,
				'month2' => $monthTo,
				'year1' => mb_substr($from, 0, 4),
				'year2' => mb_substr($to, 0, 4),
			]);

		}

		if(mb_substr($from, 0, 7) === mb_substr($to, 0, 7)) {

			return s("{month} {year}", [
				'month' => $monthFrom,
				'year' => mb_substr($from, 0, 4)
			]);

		}

		return s("{month1} à {month2} {year}", [
			'month1' => $monthFrom,
			'month2' => $monthTo,
			'year' => mb_substr($from, 0, 4),
		]);

	}

	/**
	 * Nom du formulaire tel que l'utilisateur le lit sur l'imprimé, le CA12A agricole n'ayant pas
	 * le même que le CA12 de droit commun. Une annuelle agricole sur l'exercice ou intercalaire se dépose
	 * sur le même imprimé, sous le nom CA12AE : c'est la période qui le dit, pas le formulaire.
	 */
	private function getCerfaName(string $cerfa, array $vatParameters): string {

		if($cerfa === Declaration::CA12A and $vatParameters['isVatFinancialYear']) {
			return s("Formulaire {name}", ['name' => s("CA12AE")]);
		}

		return s("Formulaire {name}", ['name' => DeclarationUi::p('cerfa')->values[$cerfa] ?? $cerfa]);

	}

	public function getVatTabs(\structure\Structure $eStructure, array $vatParameters, string $cerfa, ?string $selectedTab = NULL, bool $withDeduction = FALSE): string {

		$baseUrl = \structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&from='.$vatParameters['from'];

		$h = '<a class="tab-item'.($selectedTab === NULL ? ' selected' : '').'" data-tab="journal" href="'.$baseUrl.'">'.s("Général").'</a>';
		$h .= '<a class="tab-item'.($selectedTab === 'journal-sell' ? ' selected' : '').'" data-tab="journal-sell" href="'.$baseUrl.'&tab=journal-sell">';
			$h .= '<div class="text-center">';
				$h .= s("Écritures de vente");
				$h .= '<br /><small><span style="font-weight: lighter" class="opacity-75">('.s("TVA collectée").')</span></small>';
			$h .= '</div>';
		$h .= '</a>';
		$h .= '<a class="tab-item'.($selectedTab === 'journal-buy' ? ' selected' : '').'" data-tab="journal-buy" href="'.$baseUrl.'&tab=journal-buy">';
			$h .= '<div class="text-center">';
				$h .= s("Écritures d'achat");
				$h .= '<br /><small><span style="font-weight: lighter" class="opacity-75">('.s("TVA déductible").')</span></small>';
			$h .= '</div>';
		$h .= '</a>';
		if($withDeduction) {
			$h .= '<a class="tab-item'.($selectedTab === 'deduction' ? ' selected' : '').'" data-tab="deduction" href="'.$baseUrl.'&tab=deduction">';
				$h .= '<div class="text-center">';
					$h .= s("Factures d'achat");
					$h .= '<br /><small><span style="font-weight: lighter" class="opacity-75">('.s("date de déduction").')</span></small>';
				$h .= '</div>';
			$h .= '</a>';
		}
		$h .= '<a class="tab-item'.($selectedTab === 'check' ? ' selected' : '').'" data-tab="journal-check" href="'.$baseUrl.'&tab=check">'.s("Contrôle").'</a>';
		$h .= '<a class="tab-item'.($selectedTab === 'cerfa' ? ' selected' : '').'" data-tab="cerfa" href="'.$baseUrl.'&tab=cerfa">'.$this->getCerfaName($cerfa, $vatParameters).'</a>';

		$h .= '<a class="tab-item'.($selectedTab === 'history' ? ' selected' : '').'" data-tab="history" href="'.$baseUrl.'&tab=history">'.s("Historique").'</a>';

		return \main\DesignUi::getPageTabs($h, attributes: ['id' => 'vat'], fold: TRUE);

	}

	/**
	 * Le régime de la période : la déclaration annuelle agricole dit sur quoi elle porte dès que l'année
	 * civile et l'exercice ne se confondent plus.
	 */
	private function getVatSystemDescription(\financialYear\FinancialYear $eFinancialYear, array $vatParameters, string $cerfa): string {

		$arguments = [
			'system' => \financialYear\FinancialYearUi::p('vatSystem')->values[$eFinancialYear['vatSystem']],
			'frequency' => mb_strtolower(\financialYear\FinancialYearUi::p('vatFrequency')->values[$eFinancialYear['vatFrequency']]),
			'cerfa' => $this->getCerfaName($cerfa, $vatParameters),
		];

		if($cerfa !== Declaration::CA12A or $eFinancialYear->isVatOptionFinancialYearAsked() === FALSE) {
			return s("{system} · déclaration {frequency} · {cerfa}", $arguments);
		}

		if($vatParameters['intercalaire'] !== NULL) {
			return s("{system} · période intercalaire · {cerfa}", $arguments);
		}

		return $vatParameters['isVatFinancialYear']
			? s("{system} · déclaration {frequency} sur l'exercice · {cerfa}", $arguments)
			: s("{system} · déclaration {frequency} sur l'année civile · {cerfa}", $arguments);

	}

	/**
	 * L'onglet général, sur la disposition de la fiche d'un exercice : la fiche de la déclaration et ses disques, puis la
	 * frise de ses étapes, puis l'étape en cours en entier, avec ses gestes et les règles qui l'encadrent.
	 *
	 * @param \structure\Structure $eStructureDeclarant La personne qui déclare la période (FinancialYearLib::getDeclarant())
	 * @param \financialYear\FinancialYear $eFinancialYearCerfa L'exercice qui gouverne la période : son régime et sa fréquence la décrivent.
	 * @param array<string, string> $vatChargeabilities L'exigibilité au premier jour de la période, puis à chacun de ses changements, par date d'effet.
	 * @param bool $ediOpen L'envoi aux impôts est ouvert à la structure (\company\TeletransmissionLib::isOpen()) : le dépôt porte alors
	 * les deux gestes, envoyer par {siteName} ou dire qu'elle est déposée (R-91).
	 */
	public function getGeneralTab(\structure\Structure $eStructure, \structure\Structure $eStructureDeclarant, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearCerfa, array $vatParameters, string $cerfa, Declaration $eDeclaration, array $vatChargeabilities, bool $ediOpen = FALSE): string {

		if($eDeclaration->empty()) {
			$eDeclaration = new Declaration([
				'from' => $vatParameters['from'],
				'to' => $vatParameters['to'],
				'limit' => $vatParameters['limit'],
				'financialYear' => $vatParameters['financialYear'],
				'accountedWithOperations' => FALSE,
				'declaredAt' => NULL,
				'accountedAt' => NULL,
				'updatedAt' => NULL,
				'paidAt' => NULL,
				'status' => Declaration::DRAFT,
				'cDeclarationHistory' => new \Collection(),
				'eDeclarationHistoryLast' => new DeclarationHistory(),
				'eDeclarationHistoryDeclare' => new DeclarationHistory(),
			]);
		}

		$h = '<div class="tab-panel selected" data-tab="journal">';

			$h .= $this->getWithDiscs($eStructure, $eFinancialYear, $this->getRecord($eStructure, $eStructureDeclarant, $eFinancialYear, $eFinancialYearCerfa, $vatParameters, $cerfa, $eDeclaration, $vatChargeabilities, $ediOpen));

			if(
				$eFinancialYear['vatOnDebits'] and
				$eFinancialYear->isAccrualEnabled() === FALSE
			) {

				$h .= \main\DesignUi::getCallout('info', s("{siteName} n'est pas optimisé pour la comptabilité à l'engagement ni l'exigibilité de la TVA avec option sur les débits. Il est donc à votre charge de vous assurer d'avoir saisi vos factures à leur date d'émission (et non à leur date de paiement) pour être en règle avec vos paramètres fiscaux."));

			}

			$steps = $this->getSteps($eFinancialYear, $eDeclaration, $vatParameters, $ediOpen);
			$current = $this->getStepCurrent($steps);

			// Une période qui n'est pas terminée ne se déclare pas encore : son étape à venir n'est pas en cours, et son bloc
			// dit déjà comment la faire. La clôture de l'exercice ne ferme pas une déclaration qui n'est pas encore déposée
			// (Declaration::acceptUpdate()).
			$isActive = ($eDeclaration['to'] < \Clock::date());

			$display = [];

			foreach($steps as $position => $step) {

				if($current === NULL or $position < $current) {
					$class = 'done';
				} else if($position === $current and $isActive) {
					$class = 'active';
				} else {
					$class = '';
				}

				$display[] = [
					'class' => $class,
					'label' => $step['label'],
					'who' => $step['who'],
					'date' => $step['date'],
				];

			}

			$h .= '<h3 class="mt-2">'.s("Les étapes de la déclaration").'</h3>';
			$h .= new \util\StepsUi()->display($display);

			if($current === NULL) {
				$h .= $this->getStepsDone($eFinancialYear, $eDeclaration);
			} else {
				$h .= $this->getStepBlock($eStructure, $eFinancialYear, $vatParameters, $cerfa, $eDeclaration, $current + 1, $steps[$current], $ediOpen);
			}

		$h .= '</div>';

		// L'historique ne s'affiche qu'une fois la déclaration rouverte : avant, la frise dit déjà tout ce qu'il dirait
		if($eDeclaration['cDeclarationHistory']->notEmpty()) {
			$h .= new DeclarationHistoryUi()->getList($eDeclaration['cDeclarationHistory']);
		}

		return $h;

	}

	/**
	 * L'état de la déclaration de la période, à côté du titre. Ce qui la bloque l'emporte sur l'endroit où elle en est :
	 * un envoi, un refus, puis un retard. Une déclaration jamais enregistrée n'en a pas, comme dans la liste des périodes
	 * (getStatus()).
	 */
	public function getStatusBadge(\financialYear\FinancialYear $eFinancialYear, Declaration $eDeclaration, bool $ediOpen): string {

		if($eDeclaration->exists() === FALSE) {
			return '';
		}

		[$label, $color] = $this->getDeclarationStatus($eFinancialYear, $eDeclaration, $ediOpen);

		return '<span class="badge badge-'.$color.' badge-dot">'.$label.'</span>';

	}

	/**
	 * @return array{string, string} Libellé, couleur du badge
	 */
	private function getDeclarationStatus(\financialYear\FinancialYear $eFinancialYear, Declaration $eDeclaration, bool $ediOpen): array {

		$answer = $ediOpen ? $eDeclaration['transmissionAnswer'] : NULL;

		if($ediOpen and $eDeclaration['hasTransmissionPending']) {
			return ($eDeclaration['transmissionFailedType'] !== NULL) ? [s("Envoi échoué"), 'danger'] : [s("En attente des impôts"), 'info'];
		}

		if($answer === \company\TeletransmissionLib::ANSWER_REJECTED and $eDeclaration->isDeclared() === FALSE) {
			return [s("Refusée"), 'danger'];
		}

		if($answer === \company\TeletransmissionLib::ANSWER_PAYMENT_REJECTED and $eDeclaration->isPaid() === FALSE) {
			return [s("Paiement refusé"), 'danger'];
		}

		// Une déclaration rouverte, déposée une première fois, a sa rectificative en cours et non un retard
		if($eDeclaration->isLate() and $this->isReopened($eDeclaration) === FALSE) {
			return [s("En retard"), 'danger'];
		}

		if($eDeclaration->isDeclared() === FALSE) {
			return [s("Brouillon"), 'neutral'];
		}

		if($eFinancialYear->isCashReceipts()) {

			if($eDeclaration->isCredit()) {

				if($eDeclaration->getRefundRequested() <= 0) {
					return [s("Crédit reporté"), 'success'];
				}

				if($eDeclaration['refundReceived'] === TRUE) {
					return [s("Remboursée"), 'success'];
				}

			} else if($eDeclaration->isPaid()) {
				return [s("Payée"), 'success'];
			} else if($eDeclaration->getDue() === 0) {
				// Rien à payer : le dépôt la termine, comme la frise le dit à l'étape « Paiement »
				return [s("Néant"), 'success'];
			}

			return [s("Déclarée"), 'info'];

		}

		return $eDeclaration->isAccounted() ? [s("Comptabilisée"), 'success'] : [s("Déclarée"), 'info'];

	}

	/**
	 * La fiche de la déclaration : son dépôt en tête, qui dit où elle en est et son échéance, puis ce qu'elle règle, son
	 * régime et son déclarant. La période n'y revient pas, la tête de page la porte.
	 */
	private function getRecord(\structure\Structure $eStructure, \structure\Structure $eStructureDeclarant, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearCerfa, array $vatParameters, string $cerfa, Declaration $eDeclaration, array $vatChargeabilities, bool $ediOpen): string {

		$items = $this->getRecordDeposit($eStructure, $eFinancialYear, $vatParameters, $eDeclaration, $ediOpen);

		// Au livre des recettes, la TVA due se paie dès le dépôt (Declaration::acceptPay()) : la fiche la dit avant lui
		if(
			$eFinancialYear->isCashReceipts() and
			$eDeclaration->exists() and
			$eDeclaration->isCredit() === FALSE and
			$eDeclaration->getDue() > 0
		) {

			$items .= \main\DesignUi::getRecordItem(s("Paiement"), $eDeclaration->isPaid()
				? s("Payée le {date}", ['date' => \util\DateUi::numeric($eDeclaration['paidAt'], \util\DateUi::DATE)])
				: '<b>'.s("{amount} dus", ['amount' => \util\TextUi::money($eDeclaration->getDue(), precision: 0)]).'</b>'
			);

		}

		$items .= new RefundUi()->getRecordItem($eStructure, $eDeclaration, \structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&from='.$vatParameters['from'].'&tab=cerfa');

		$frozen = $this->getVatSettingsFrozen($eFinancialYear);

		$items .= \main\DesignUi::getRecordItem(
			\financialYear\FinancialYearUi::p('vatSystem')->label,
			$this->getVatSystemDescription($eFinancialYearCerfa, $vatParameters, $cerfa).($frozen === NULL ? '' : '<div class="util-annotation">'.$frozen.'</div>')
		);

		$chargeability = '';

		foreach($vatChargeabilities as $date => $vatChargeability) {

			$label = match($vatChargeability) {
				\structure\Configuration::CASH => s("TVA sur les encaissements"),
				\structure\Configuration::DEBIT => s("TVA sur les débits"),
			};

			$chargeability .= ($chargeability === '') ? $label : '<div class="util-annotation">'.s("{value} à partir du {date}", ['value' => $label, 'date' => \util\DateUi::numeric($date)]).'</div>';

		}

		$items .= \main\DesignUi::getRecordItem(\structure\ConfigurationUi::p('vatChargeability')->label, $chargeability);

		$items .= \main\DesignUi::getRecordItem(\financialYear\FinancialYearUi::p('taxSystem')->label, \financialYear\FinancialYearUi::p('taxSystem')->values[$eFinancialYear['taxSystem']]);

		// Le nom et le SIRET sur une rangée, l'adresse et l'e-mail sur la suivante : une valeur ne porte qu'une précision,
		// que la fiche pose à côté d'elle (component.css, .util-record-value:has(> .util-annotation))
		$items .= \main\DesignUi::getRecordItem(s("Déclarant"),
			encode($eStructureDeclarant['legalName']).
			($eStructureDeclarant['siret'] === NULL ? '' : '<div class="util-annotation">'.s("SIRET {value}", encode($eStructureDeclarant['siret'])).'</div>')
		);

		if($eStructureDeclarant->hasLegalAddress() or $eStructureDeclarant['legalEmail'] !== NULL) {

			$items .= \main\DesignUi::getRecordItem(s("Coordonnées"),
				($eStructureDeclarant->hasLegalAddress() ? encode(str_replace("\n", ', ', $eStructureDeclarant->getLegalAddress())) : '').
				($eStructureDeclarant['legalEmail'] === NULL ? '' : '<div class="util-annotation">'.encode($eStructureDeclarant['legalEmail']).'</div>')
			);

		}

		return \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', fit: 'wide');

	}

	/**
	 * Le dépôt : sa date une fois déposée, avec qui l'a enregistré ou envoyé, l'échéance avant. La correction d'une
	 * déclaration déposée au livre des recettes, qui la rouvre, est son geste.
	 */
	private function getRecordDeposit(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $vatParameters, Declaration $eDeclaration, bool $ediOpen): string {

		$limit = \util\DateUi::numeric($vatParameters['limit']);

		if($eDeclaration->isDeclared() === FALSE) {

			$value = '<b>'.s("À déposer avant le {date}", ['date' => $limit]).'</b>';

			if($eFinancialYear->isCurrent()) {
				$value .= '<div class="util-annotation">'.s("Cette date est indicative. Celle de votre espace professionnel sur <link>impots.gouv.fr</link> fait foi.", ['link' => '<a href="https://impots.gouv.fr/" target="_blank">']).'</div>';
			}

			return \main\DesignUi::getRecordItem(s("Dépôt"), $value);

		}

		$value = '<b>'.s("Déclarée le {date}", ['date' => \util\DateUi::numeric($eDeclaration['declaredAt'], \util\DateUi::DATE)]).'</b>';

		$answer = $ediOpen ? $eDeclaration['transmissionAnswer'] : NULL;
		$isAccepted = ($answer === \company\TeletransmissionLib::ANSWER_ACCEPTED or $answer === \company\TeletransmissionLib::ANSWER_PAYMENT_REJECTED);

		if($isAccepted) {
			$annotation = s("Acceptée par les impôts le {answered}, envoyée par {user}.", ['answered' => \util\DateUi::numeric($eDeclaration['transmissionAnsweredAt'], \util\DateUi::DATE), 'user' => \user\UserUi::name($eDeclaration['eUserTransmissionSent'])]);
		} else if($eDeclaration['declaredBy']->notEmpty()) {
			$annotation = s("Enregistrée par {user}. La date limite était le {limit}.", ['user' => \user\UserUi::name($eDeclaration['declaredBy']), 'limit' => $limit]);
		} else {
			$annotation = s("La date limite était le {limit}.", ['limit' => $limit]);
		}

		// Au livre des recettes, une déclaration déposée se fige et ne se corrige qu'en la rouvrant
		if($eFinancialYear->isCashReceipts()) {
			$annotation .= ' '.s("La déclaration n'est plus modifiable.");
		}

		$value .= '<div class="util-annotation">'.$annotation.'</div>';

		$actions = [];

		if($isAccepted) {
			$actions[] = $this->getSendLink($eStructure, $eDeclaration, s("Voir l'envoi"));
		}

		if($eFinancialYear->isCashReceipts()) {
			$actions[] = $this->getReopenButton($eStructure, $eDeclaration);
		}

		$action = implode('<br />', array_filter($actions, fn(string $link) => $link !== ''));

		return \main\DesignUi::getRecordItem(s("Dépôt"), $value, $action, $action === '' ? '' : 'util-record-item-action-below');

	}

	/**
	 * Les étapes de la déclaration, chacune avec ce qui la dit faite. Au livre des recettes, la déclaration ne passe pas
	 * d'écritures (Declaration::acceptAccount()) : son règlement suit le dépôt.
	 *
	 * @return list<array{key: string, label: string, title: string, done: bool, who: string, date: ?string}>
	 */
	private function getSteps(\financialYear\FinancialYear $eFinancialYear, Declaration $eDeclaration, array $vatParameters, bool $ediOpen): array {

		$exists = $eDeclaration->exists();
		$answer = ($ediOpen and $exists) ? $eDeclaration['transmissionAnswer'] : NULL;
		$isPaymentRejected = ($answer === \company\TeletransmissionLib::ANSWER_PAYMENT_REJECTED);

		$steps = [];

		$steps[] = [
			'key' => 'open',
			'label' => s("Ouverture"),
			'title' => s("Ouverture de la déclaration"),
			'done' => $exists,
			'who' => $exists ? s("Pré-remplie") : s("À faire"),
			'date' => date('Y-m-d', strtotime($vatParameters['to'].' + 1 day')),
		];

		if($eDeclaration->isDeclared()) {
			$who = s("Déclarée");
		} else if($ediOpen and $exists and $eDeclaration['hasTransmissionPending']) {
			$who = ($eDeclaration['transmissionFailedType'] !== NULL) ? s("Envoi échoué") : s("Envoyée");
		} else if($answer === \company\TeletransmissionLib::ANSWER_REJECTED) {
			$who = s("Refusée");
		} else if($exists and $eDeclaration->isLate() and $this->isReopened($eDeclaration) === FALSE) {
			$who = s("En retard");
		} else {
			$who = s("À faire");
		}

		$steps[] = [
			'key' => 'deposit',
			'label' => s("Dépôt"),
			'title' => s("Dépôt de la déclaration"),
			'done' => $eDeclaration->isDeclared(),
			'who' => $who,
			'date' => $eDeclaration->isDeclared() ? $eDeclaration['declaredAt'] : $vatParameters['limit'],
		];

		if($eFinancialYear->isCashReceipts()) {

			$steps[] = $this->getStepPaymentCashReceipts($eDeclaration, $isPaymentRejected);

		} else {

			$steps[] = [
				'key' => 'accounting',
				'label' => s("Écritures"),
				'title' => s("Écritures de la déclaration"),
				'done' => $eDeclaration->isAccounted(),
				'who' => $eDeclaration->isAccounted() ? s("Enregistrées") : s("À faire"),
				'date' => $eDeclaration['accountedAt'],
			];

			// Un crédit sans demande de remboursement se reporte sur la déclaration suivante : aucune opération bancaire ne le
			// règle, ses écritures le terminent
			$isCreditCarried = ($eDeclaration->isCredit() and $eDeclaration->getRefundRequested() <= 0);

			if($eDeclaration->isPaid()) {
				$who = $eDeclaration->isCredit() ? s("Reçu") : s("Payé");
			} else if($isPaymentRejected) {
				$who = s("Paiement refusé");
			} else if($isCreditCarried) {
				$who = s("Crédit reporté");
			} else {
				$who = s("Attendu");
			}

			$steps[] = [
				'key' => 'payment',
				'label' => s("Règlement"),
				'title' => s("Règlement de la TVA"),
				'done' => ($eDeclaration->isPaid() or ($isCreditCarried and $eDeclaration->isAccounted())),
				'who' => $who,
				'date' => ($eDeclaration->isPaid() or $isCreditCarried === FALSE) ? $eDeclaration['paidAt'] : $eDeclaration['accountedAt'],
			];

		}

		return $steps;

	}

	/**
	 * Le règlement au livre des recettes : le paiement de la TVA due, ou le remboursement du crédit demandé. Un crédit sans
	 * demande se reporte sur la déclaration suivante, et une déclaration sans TVA due n'a rien à payer : leur dépôt les
	 * règle.
	 */
	private function getStepPaymentCashReceipts(Declaration $eDeclaration, bool $isPaymentRejected): array {

		$step = [
			'key' => 'payment',
			'title' => s("Règlement de la TVA"),
			'date' => NULL,
		];

		if($eDeclaration->isCredit()) {

			$step['label'] = s("Remboursement");

			// L'arrivée d'un remboursement n'a pas de date : la structure répond seulement oui (refundReceived)
			if($eDeclaration->getRefundRequested() > 0) {
				$step['done'] = ($eDeclaration['refundReceived'] === TRUE);
				$step['who'] = $step['done'] ? s("Reçu") : s("Attendu");
			} else {
				$step['done'] = $eDeclaration->isDeclared();
				$step['who'] = s("Crédit reporté");
				$step['date'] = $eDeclaration['declaredAt'];
			}

			return $step;

		}

		$step['label'] = s("Paiement");
		$step['date'] = $eDeclaration['paidAt'];

		if($eDeclaration->isPaid()) {
			$step['done'] = TRUE;
			$step['who'] = s("Payé");
		} else if($eDeclaration->isDeclared() and $eDeclaration->getDue() === 0) {
			$step['done'] = TRUE;
			$step['who'] = s("Néant");
			$step['date'] = $eDeclaration['declaredAt'];
		} else {
			$step['done'] = FALSE;
			$step['who'] = $isPaymentRejected ? s("Paiement refusé") : s("Attendu");
		}

		return $step;

	}

	/**
	 * L'étape en cours est la première qui n'est pas faite : celles qui la suivent restent à venir, même faites une
	 * première fois, comme le paiement d'une déclaration rouverte. Toutes faites, il n'y en a plus.
	 */
	private function getStepCurrent(array $steps): ?int {

		foreach($steps as $position => $step) {
			if($step['done'] === FALSE) {
				return $position;
			}
		}

		return NULL;

	}

	/**
	 * Toutes les étapes faites : la frise et le badge le disent, la phrase ne reste que pour ce qu'ils ne disent pas.
	 */
	private function getStepsDone(\financialYear\FinancialYear $eFinancialYear, Declaration $eDeclaration): string {

		if($eFinancialYear->isCashReceipts()) {

			if($eDeclaration->isCredit() and $eDeclaration->getRefundRequested() <= 0) {
				return '<p class="mt-1">'.s("Le crédit de {amount} est reporté sur la déclaration suivante.", ['amount' => \util\TextUi::money($eDeclaration->getCredit(), precision: 0)]).'</p>';
			}

			if($eDeclaration->isCredit() === FALSE and $eDeclaration->isPaid() === FALSE) {
				return '<p class="mt-1">'.s("Aucune TVA n'est due sur cette période.").'</p>';
			}

		}

		return '<p class="mt-1">'.s("Cette déclaration est maintenant entièrement terminée.").'</p>';

	}

	/**
	 * L'étape en cours en entier, sous la frise : ce qu'il faut faire, ses gestes, puis les règles qui l'encadrent. Une
	 * période encore ouverte montre l'étape qui l'attend, sans la dire en cours.
	 */
	private function getStepBlock(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $vatParameters, string $cerfa, Declaration $eDeclaration, int $rank, array $step, bool $ediOpen): string {

		$h = '<div class="util-block mt-1">';

			$h .= '<h3>'.s("Étape {rank} · {title}", ['rank' => $rank, 'title' => $step['title']]).'</h3>';

			$h .= match($step['key']) {
				'open' => $this->getStepOpen($eStructure, $vatParameters, $cerfa),
				'deposit' => $ediOpen ? $this->getStepSend($eStructure, $eFinancialYear, $eDeclaration) : $this->getStepDeposit($eStructure, $eFinancialYear, $vatParameters, $eDeclaration),
				'accounting' => $this->getStepAccounting($eStructure, $eDeclaration),
				'payment' => $eFinancialYear->isCashReceipts() ? $this->getStepPayment($eStructure, $eDeclaration) : $this->getStepPaymentAccounting($eStructure, $eDeclaration),
			};

			// Les règles qui encadrent l'étape, détachées de son geste quelle que soit celle qui s'affiche en premier
			$h .= '<div class="mt-1">';

			if($eDeclaration->acceptUpdate()) {
				$h .= '<p class="util-annotation">'.\Asset::icon('info-circle').' '.($eFinancialYear->isCashReceipts()
					? s("Votre déclaration reste modifiable jusqu'à ce que vous la déclariez sur {siteName}.")
					: s("Votre déclaration reste modifiable tant que vous n'avez pas enregistré ses écritures en comptabilité. Après la clôture de son exercice, elle le reste jusqu'à ce que vous la déclariez.")
				).'</p>';
			}

			// Le livre des recettes ne valide pas d'écritures par la déclaration
			if($eFinancialYear->isCashReceipts() === FALSE) {

				$h .= '<p class="util-annotation">'.\Asset::icon('lock-fill').' ';
					$h .= s("Une fois vos écritures vérifiées, validez les opérations jusqu'au <b>{date}</b>, dernier jour de la période déclarée. La validation fige les écritures, comme le demande le <link>BOI-BIC-DECLA-30-10-20-40 sur l'irréversibilité des écritures validées</link>.", ['link' => '<a href="https://bofip.impots.gouv.fr/doctrine/BOI-BIC-DECLA-30-10-20-40#Principe_du_caractere_intan_53" target="_blank">', 'date' => \util\DateUi::numeric($vatParameters['to'])]);

					// C'est le dépôt, et lui seul, qui valide les écritures prises par la déclaration (DeclarationLib::declare() puis
					// OperationLib::lockByVatDeclaration()) : la promesse ne vaut que tant qu'il est à venir
					if($eDeclaration->isDeclared() === FALSE) {
						$h .= ' '.s("L'enregistrement du dépôt valide automatiquement les écritures prises par la déclaration.");
					}

				$h .= '</p>';

			}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	private function getStepOpen(\structure\Structure $eStructure, array $vatParameters, string $cerfa): string {

		$h = '<p>'.s("Les cases de la déclaration sont pré-remplies depuis vos écritures du {from} au {to}. Votre déclaration est disponible dès que cette période est terminée, le {date}.", [
			'from' => \util\DateUi::numeric($vatParameters['from']),
			'to' => \util\DateUi::numeric($vatParameters['to']),
			'date' => \util\DateUi::numeric(date('Y-m-d', strtotime($vatParameters['to'].' + 1 day'))),
		]).'</p>';

		$h .= '<p>'.s("Rendez vous dans l'onglet <link>{tab}</link> pour la compléter et la mettre à jour, puis enregistrez-la.", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&from='.$vatParameters['from'].'&tab=cerfa'.'">', 'tab' => $this->getCerfaName($cerfa, $vatParameters)]).'</p>';

		return $h;

	}

	/**
	 * Le dépôt sans envoi par {siteName} : la structure télédéclare elle-même, puis enregistre son dépôt ici.
	 */
	private function getStepDeposit(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $vatParameters, Declaration $eDeclaration): string {

		$h = '<p>'.s("Télédéclarez votre déclaration de TVA sur le site <link>impots.gouv.fr</link>", ['link' => '<a href="https://impots.gouv.fr/" target="_blank">']).'</p>';

		$h .= '<p>';

			if($this->isReopened($eDeclaration)) {
				$h .= $this->getReopened($eDeclaration).'<br />';
				$h .= s("Une fois la déclaration rectificative télédéclarée, enregistrez son dépôt.");
			} else if($eDeclaration->exists() === FALSE and $eDeclaration->acceptUpdate()) {
				$h .= s("Sauvegardez d'abord <link>le formulaire</link>, puis enregistrez le dépôt une fois la déclaration télédéclarée.", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&from='.$vatParameters['from'].'&tab=cerfa'.'">']);
			} else {
				$h .= s("Une fois la déclaration télédéclarée, enregistrez son dépôt.");
			}

		$h .= '</p>';

		// Le livre des recettes ne passe pas d'écritures de déclaration
		if($eFinancialYear->isCashReceipts() === FALSE) {
			$h .= '<p>'.\Asset::icon('exclamation-triangle').' '.s("Vérifiez que la déclaration sur {siteName} et votre télédéclaration sont bien identiques pour que les écritures comptables de déclaration soient correctes.").'</p>';
		}

		$h .= $this->getStepCreditCarried($eFinancialYear, $eDeclaration);

		if($eDeclaration->acceptDeclare()) {
			$h .= '<div class="flex-buttons">'.$this->getDeclareButton($eStructure, $eFinancialYear, $eDeclaration, 'btn btn-primary').'</div>';
		}

		return $h;

	}

	/**
	 * Le dépôt quand {siteName} envoie aux impôts : la structure le fait envoyer, ou télédéclare elle-même puis le dit (R-91).
	 * Les deux gestes restent offerts après l'échéance, pour un dépôt en retard.
	 */
	private function getStepSend(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Declaration $eDeclaration): string {

		$answer = $eDeclaration->exists() ? $eDeclaration['transmissionAnswer'] : NULL;

		$h = '';

		if($this->isReopened($eDeclaration)) {
			$h .= '<p>'.$this->getReopened($eDeclaration).'</p>';
		}

		if($eDeclaration->exists() and $eDeclaration['hasTransmissionPending']) {

			$h .= '<p>'.($eDeclaration['transmissionFailedType'] !== NULL
				? new \company\TeletransmissionUi()->getDeclarationFailed($eDeclaration)
				: s("Envoyée le {date} par {user}. Les impôts répondent sous deux jours ouvrés.", ['date' => \util\DateUi::numeric($eDeclaration['transmissionSentAt'], \util\DateUi::DATE), 'user' => \user\UserUi::name($eDeclaration['eUserTransmissionSent'])])
			).'</p>';

			$h .= $this->getStepButtons([$this->getSendLink($eStructure, $eDeclaration, s("Suivre l'envoi"), 'btn btn-primary')]);

		} else if($answer === \company\TeletransmissionLib::ANSWER_ACCEPTED or $answer === \company\TeletransmissionLib::ANSWER_PAYMENT_REJECTED) {

			$h .= '<p>'.s("Acceptée par les impôts le {answered}, envoyée le {date} par {user}.", ['answered' => \util\DateUi::numeric($eDeclaration['transmissionAnsweredAt'], \util\DateUi::DATE), 'date' => \util\DateUi::numeric($eDeclaration['transmissionSentAt'], \util\DateUi::DATE), 'user' => \user\UserUi::name($eDeclaration['eUserTransmissionSent'])]).'</p>';
			$h .= $this->getStepButtons([$this->getSendLink($eStructure, $eDeclaration, s("Voir l'envoi"), 'btn btn-outline-primary')]);

		} else if($answer === \company\TeletransmissionLib::ANSWER_REJECTED) {

			$answeredAt = \util\DateUi::numeric($eDeclaration['transmissionAnsweredAt'], \util\DateUi::DATE);

			// Un remplacement dont le reste à payer est inconnu ne se renvoie pas : il se régularise dans l'espace
			// professionnel (R-100)
			if($eDeclaration['isTransmissionPaidUnknown']) {
				$h .= '<p>'.s("Les impôts ont refusé la déclaration le {date}, et ont pu prélever deux fois. Vérifiez les prélèvements dans votre espace professionnel.", ['date' => $answeredAt]).'</p>';
			} else {
				$h .= '<p>'.s("Les impôts ont refusé la déclaration le {date}. Corrigez-la puis renvoyez-la avant le {limit}, ou télédéclarez-la vous-même.", ['date' => $answeredAt, 'limit' => \util\DateUi::numeric($eDeclaration['transmissionLimit'])]).'</p>';
			}

			$buttons = [$this->getSendLink($eStructure, $eDeclaration, s("Voir le refus"), 'btn btn-primary')];

			// Télédéclarée à la main après le refus, elle se dit ici comme avant tout envoi
			if($eStructure->canManageAccounting() and $eDeclaration->acceptDeclare()) {
				$buttons[] = $this->getDeclareButton($eStructure, $eFinancialYear, $eDeclaration, 'btn btn-outline-primary');
			}

			$h .= $this->getStepButtons($buttons);

		} else {

			$h .= '<p>'.s("Vous pouvez faire envoyer la déclaration et son paiement aux impôts depuis cette page, ou la télédéclarer vous-même sur <link>impots.gouv.fr</link>, puis l'indiquer ici.", ['link' => '<a href="https://impots.gouv.fr/" target="_blank">']).'</p>';

			$h .= $this->getStepCreditCarried($eFinancialYear, $eDeclaration);

			if($eDeclaration->acceptDeclare()) {

				if($eStructure->canManageAccounting()) {

					$buttons = [];

					$urlSend = \company\TeletransmissionUi::urlVatSend($eStructure, $eDeclaration);

					// La page d'envoi lit la déclaration enregistrée : sans donnée, il n'y a rien à vérifier ni à envoyer
					if($urlSend !== NULL and $eDeclaration->hasData()) {
						$buttons[] = '<a href="'.$urlSend.'" class="btn btn-primary">'.\Asset::icon('send').' '.s("Envoyer aux impôts").'</a>';
					}

					$buttons[] = $this->getDeclareButton($eStructure, $eFinancialYear, $eDeclaration, $buttons === [] ? 'btn btn-primary' : 'btn btn-outline-primary');

					$h .= $this->getStepButtons($buttons);

				} else {
					$h .= '<p class="color-muted">'.s("Seul un utilisateur qui gère la comptabilité peut l'envoyer.").'</p>';
				}

			}

		}

		return $h;

	}

	/**
	 * Au livre des recettes, un crédit sans demande de remboursement n'a rien à régler après le dépôt : le dire avant lui.
	 */
	private function getStepCreditCarried(\financialYear\FinancialYear $eFinancialYear, Declaration $eDeclaration): string {

		if(
			$eFinancialYear->isCashReceipts() === FALSE or
			$eDeclaration->isCredit() === FALSE or
			$eDeclaration->getRefundRequested() > 0
		) {
			return '';
		}

		return '<p>'.s("Le crédit de {amount} sera reporté sur la déclaration suivante, sauf si vous en demandez le remboursement sur le formulaire.", ['amount' => \util\TextUi::money($eDeclaration->getCredit(), precision: 0)]).'</p>';

	}

	private function getStepAccounting(\structure\Structure $eStructure, Declaration $eDeclaration): string {

		$h = '<p>'.s("Enregistrez en un clic les écritures proposées, calculées depuis vos écritures et votre déclaration, ou saisissez-les vous-même dans le livre-journal.").'</p>';
		$h .= $this->getStepButtons(['<a href="'.\structure\StructureUi::urlConnected('/etats-financiers/declaration-de-tva/operations', $eStructure).'&id='.$eDeclaration['id'].'" class="btn btn-primary">'.s("Consulter les écritures").'</a>']);

		return $h;

	}

	/**
	 * Le règlement d'une déclaration comptabilisée : l'opération bancaire de paiement ou de remboursement, dont les
	 * écritures sont proposées.
	 */
	private function getStepPaymentAccounting(\structure\Structure $eStructure, Declaration $eDeclaration): string {

		$link = '<a href="'.\structure\StructureUi::urlConnected('/etats-financiers/declaration-de-tva/operations', $eStructure).'&id='.$eDeclaration['id'].'">';

		$h = '<p>'.($eDeclaration->isCredit()
			? s("Une fois le remboursement effectué, importez votre relevé bancaire et enregistrez les écritures liées. {siteName} vous <link>propose les écritures à enregistrer</link> pour cette opération bancaire.", ['link' => $link])
			: s("Une fois le paiement effectué, importez votre relevé bancaire et enregistrez les écritures liées. {siteName} vous <link>propose les écritures à enregistrer</link> pour cette opération bancaire.", ['link' => $link])
		).'</p>';

		if($eDeclaration->acceptPay()) {
			$h .= $this->getStepButtons([
				'<a data-ajax="'.\structure\StructureUi::urlConnected('/vat/declaration:doUpdatePaymentStatus', $eStructure).'" post-id="'.$eDeclaration['id'].'" class="btn btn-primary" data-confirm="'.s("Vous avez bien tout vérifié, on valide ?").'">'.($eDeclaration->isCredit() ? s("J'ai comptabilisé le remboursement") : s("J'ai comptabilisé le paiement")).'</a>',
			]);
		}

		return $h;

	}

	/**
	 * Au livre des recettes, la déclaration n'est pas comptabilisée : le paiement suit le dépôt, et un crédit demandé se
	 * rembourse.
	 */
	private function getStepPayment(\structure\Structure $eStructure, Declaration $eDeclaration): string {

		if($eDeclaration->isCredit()) {

			$h = '<p>'.s("Vous avez demandé le remboursement de {amount}. Indiquez-le ici quand il est arrivé.", ['amount' => \util\TextUi::money($eDeclaration->getRefundRequested(), precision: 0)]).'</p>';

			if($eStructure->canManageAccounting() and $eDeclaration->acceptUpdateRefundReceived()) {
				$h .= $this->getStepButtons(['<a data-ajax="'.\structure\StructureUi::urlConnected('/vat/declaration:doUpdateRefundReceived', $eStructure).'" post-id="'.$eDeclaration['id'].'" post-refund-received="1" class="btn btn-primary">'.s("J'ai reçu le remboursement").'</a>']);
			}

			return $h;

		}

		$h = '<p>'.s("Payez les {amount} de TVA dus sur impots.gouv.fr, puis indiquez-le ici.", ['amount' => \util\TextUi::money($eDeclaration->getDue(), precision: 0)]).'</p>';

		if($eStructure->canManageAccounting() and $eDeclaration->acceptPay()) {
			$h .= $this->getStepButtons(['<a data-ajax="'.\structure\StructureUi::urlConnected('/vat/declaration:doUpdatePaymentStatus', $eStructure).'" post-id="'.$eDeclaration['id'].'" class="btn btn-primary">'.s("J'ai payé").'</a>']);
		}

		return $h;

	}

	private function getStepButtons(array $buttons): string {

		$buttons = array_filter($buttons, fn(string $button) => $button !== '');

		return ($buttons === []) ? '' : '<div class="flex-buttons">'.implode('', $buttons).'</div>';

	}

	/**
	 * Le lien vers la page d'envoi, que seule une installation qui envoie aux impôts sert.
	 */
	private function getSendLink(\structure\Structure $eStructure, Declaration $eDeclaration, string $label, string $class = ''): string {

		$url = \company\TeletransmissionUi::urlVatSend($eStructure, $eDeclaration);

		return $url === NULL ? '' : '<a href="'.$url.'"'.($class === '' ? '' : ' class="'.$class.'"').'>'.$label.'</a>';

	}

	private function getDeclareButton(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Declaration $eDeclaration, string $class): string {

		// C'est le dépôt, et lui seul, qui valide les écritures prises par la déclaration (DeclarationLib::declare() puis
		// OperationLib::lockByVatDeclaration()) : la promesse vit ici plutôt que sur les deux boutons du panneau des
		// écritures, qui ne valident rien.
		if($eFinancialYear->isCashReceipts()) {
			$confirm = s("Vous avez bien tout vérifié, on valide ?");
		} else {
			$confirm = s("Vous avez bien tout vérifié, on valide ? Si la déclaration prend des écritures, elles seront validées et ne pourront plus être modifiées.");
		}

		return '<a data-ajax="'.\structure\StructureUi::urlConnected('/vat/declaration:doUpdateDeclareStatus', $eStructure).'" post-id="'.$eDeclaration['id'].'" class="'.$class.'" data-confirm="'.$confirm.'">'.s("J'ai déclaré sur le site des impôts").'</a>';

	}

	/**
	 * Une déclaration rouverte n'est plus déposée : la fiche et la frise le disent par son historique, dont la dernière
	 * ligne est la réouverture.
	 */
	private function isReopened(Declaration $eDeclaration): bool {

		return (
			$eDeclaration->isDeclared() === FALSE and
			$eDeclaration['eDeclarationHistoryLast']->notEmpty() and
			$eDeclaration['eDeclarationHistoryLast']['action'] === DeclarationHistory::REOPEN
		);

	}

	private function getReopened(Declaration $eDeclaration): string {

		$eDeclarationHistoryReopen = $eDeclaration['eDeclarationHistoryLast'];
		$eDeclarationHistoryDeclare = $eDeclaration['eDeclarationHistoryDeclare'];

		$hasUser = $eDeclarationHistoryReopen['doneBy']->notEmpty();

		$arguments = [
			'date' => \util\DateUi::numeric($eDeclarationHistoryReopen['doneAt'], \util\DateUi::DATE),
			'user' => $hasUser ? \user\UserUi::name($eDeclarationHistoryReopen['doneBy']) : '',
		];

		// Une déclaration déposée avant l'historique n'a pas de dépôt à rappeler
		if($eDeclarationHistoryDeclare->notEmpty()) {

			$arguments['declared'] = \util\DateUi::numeric($eDeclarationHistoryDeclare['doneAt'], \util\DateUi::DATE);

			return $hasUser
				? s("Rouverte le {date} par {user} pour être corrigée, après une déclaration du {declared}.", $arguments)
				: s("Rouverte le {date} pour être corrigée, après une déclaration du {declared}.", $arguments);

		}

		return $hasUser
			? s("Rouverte le {date} par {user} pour être corrigée.", $arguments)
			: s("Rouverte le {date} pour être corrigée.", $arguments);

	}

	private function getReopenButton(\structure\Structure $eStructure, Declaration $eDeclaration): string {

		if($eStructure->canManageAccounting() === FALSE or $eDeclaration->acceptReopen() === FALSE) {
			return '';
		}

		return '<a data-ajax="'.\structure\StructureUi::urlConnected('/vat/declaration:doReopen', $eStructure).'" post-id="'.$eDeclaration['id'].'" data-confirm="'.s("La déclaration repasse en brouillon pour être corrigée. Déposez ensuite la déclaration rectificative sur impots.gouv.fr, puis déclarez-la ici de nouveau.").'">'.s("Corriger la déclaration").'</a>';

	}

	public function getOperationsTab(\structure\Structure $eStructure, string $type, \Collection $cOperation, array $vatParameters): string {

		$hasDifferences = $cOperation->find(fn($eOperation) => $eOperation['operation']->notEmpty() and round($eOperation['operation']['vatRate'], 1) !== round(($eOperation['amount'] / $eOperation['operation']['amount']) * 100, 1))->notEmpty();


		$h = '<div class="tab-panel selected" data-tab="journal-'.$type.'">';

			$h .= $this->displayPeriod($vatParameters);

			if($hasDifferences) {
				$form = new \util\FormUi();

				$h .= '<div class="mb-1">'.$form->checkbox(NULL, '1', [
					'onchange' => 'Vat.toggleJournalFilter(this.checked);',
					'checked' => FALSE,
					'callbackLabel' => fn($input) => $input.' '.s("Filtrer sur les écarts de TVA"),
				]).'</div>';

			}

			$h .= '<div class="stick-sm util-overflow-sm">';

				if($cOperation->empty()) {

					$h .= '<div class="util-empty">'.s("Il n'y a eu aucune écriture comptable enregistrée pour la période du {from} au {to}.", ['from' => \util\DateUi::numeric($vatParameters['from']), 'to' => \util\DateUi::numeric($vatParameters['to'])]).'</div>';

				} else {

					$h .= '<table id="vat-journal" class="tr-even tr-hover">';

						$h .= '<thead class="thead-sticky">';
							$h .= '<tr>';
								$h .= '<th rowspan="2">'.s("Date").'</th>';
								$h .= '<th rowspan="2">'.s("Numéro compte").'</th>';
								$h .= '<th rowspan="2">'.s("Pièce comptable").'</th>';
								$h .= '<th rowspan="2">'.s("Description").'</th>';
								$h .= '<th rowspan="2">'.s("Tiers").'</th>';
								$h .= '<th colspan="2" class="text-center">'.s("Taux TVA (%)").'</th>';
								$h .= '<th rowspan="2" class="text-end">'.s("Montant TTC").'</th>';
								$h .= '<th rowspan="2" class="text-end">'.s("Montant HT").'</th>';
								$h .= '<th rowspan="2" class="text-end">'.s("TVA (€)").'</th>';
							$h .= '</tr>';
							$h .= '<tr>';
								$h .= '<th class="td-min-content text-end rowspaned-center">'.s("déclaré").'</th>';
								$h .= '<th class="td-min-content text-end rowspaned-center">'.s("calculé").'</th>';
							$h .= '</tr>';
						$h .= '</thead>';

						$h .= '<tbody>';
							foreach($cOperation as $eOperation) {

								$eOperationInitial = $eOperation['operation'];

								$h .= '<tr class="">';

									$h .= '<td>';
										if($eOperationInitial->notEmpty()) {
											$h .= \util\DateUi::numeric($eOperationInitial['date']);
										} else {
											$h .= \util\DateUi::numeric($eOperation['date']);
										}
									$h .= '</td>';

									$h .= '<td>';
										$h .= '<div class="journal-operation-description btn btn-outline-number" data-dropdown="bottom" data-dropdown-hover="true">';
										if($eOperation['accountLabel'] !== NULL) {
											$h .= encode(trim($eOperation['accountLabel'], '0'));
										} else {
											$h .= encode($eOperation['accountNumber']);
										}
										$h .= '</div>';
										$h .= '<div class="dropdown-list">';
										$h .= '<span class="dropdown-item">'.encode($eOperation['accountNumber']).' '.encode($eOperation['account?']()->fetch(eFinancialYear: $vatParameters['financialYear'])['description']).'</span>';
										$h .= '</div>';
									$h .= '</td>';

									$h .= '<td>';
										$h .= '<div class="operation-info">';
											if($eOperationInitial->notEmpty()) {
												if($eOperationInitial['document'] !== NULL) {
													$h .= '<a href="'.new \journal\JournalUi()->getBaseUrl($eStructure, $eOperationInitial['financialYear']).'&document='.urlencode($eOperationInitial['document']).'">'.encode($eOperationInitial['document']).'</a>';
												}
											} else {
												if($eOperation['document'] !== NULL) {
													$h .= '<a href="'.new \journal\JournalUi()->getBaseUrl($eStructure, $eOperation['financialYear']).'&document='.urlencode($eOperation['document']).'">'.encode($eOperation['document']).'</a>';
												}
											}
										$h .= '</div>';
									$h .= '</td>';

									$h .= '<td class="td-description">';
										$h .= '<div class="description">';
											if($eOperationInitial->notEmpty()) {
												$h .= encode($eOperationInitial['description']);
											} else {
												$h .= encode($eOperation['description']);
											}
										$h .= '</div>';
									$h .= '</td>';

									$h .= '<td>';
										if($eOperationInitial->notEmpty()) {
											if($eOperationInitial['thirdParty']->exists() === TRUE) {
												$h .= '<a href="'.\structure\StructureUi::urlConnected('/thirdParty/:view').'&id='.$eOperationInitial['thirdParty']['id'].'">'.encode($eOperationInitial['thirdParty']['name']).'</a>';
											}
										} else {
											if($eOperation['thirdParty']->exists() === TRUE) {
												$h .= '<a href="'.\structure\StructureUi::urlConnected('/thirdParty/:view').'&id='.$eOperation['thirdParty']['id'].'">'.encode($eOperation['thirdParty']['name']).'</a>';
											}
										}
									$h .= '</td>';

									$h .= '<td class="td-min-content text-end">';
										if($eOperationInitial->notEmpty()) {
											$h .= round($eOperationInitial['vatRate'], 1);
										} else {
											$h .= '';
										}
									$h .= '</td>';

									if($eOperationInitial->notEmpty()) {
										$calculatedVatRate = round(($eOperation['amount'] / $eOperationInitial['amount']) * 100, 1);
										$class = (round($eOperationInitial['vatRate'], 1) !== $calculatedVatRate ? 'color-danger' : '');
									} else {
										$calculatedVatRate = '';
										$class = '';
									}
									$h .= '<td class="td-min-content text-end '.($class).'">';
										$h .= $calculatedVatRate;
									$h .= '</td>';

									$h .= '<td class="text-end td-min-content t-highlight td-vertical-align-top">';
										if($eOperationInitial->notEmpty()) {
											$h .= \util\TextUi::money($eOperationInitial['amount'] + $eOperation['amount']);
										}
									$h .= '</td>';

									$h .= '<td class="text-end td-min-content t-highlight td-vertical-align-top">';
										if($eOperationInitial->notEmpty()) {
											$h .= \util\TextUi::money($eOperationInitial['amount']);
										}
									$h .= '</td>';

									$h .= '<td class="text-end td-min-content t-highlight td-vertical-align-top">';
										$h .= \util\TextUi::money($eOperation['amount']);
									$h .= '</td>';

								$h .= '</tr>';

							}
						$h .= '</tbody>';

					$h .= '</table>';

				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/** L'onglet Factures d'achat, en trésorerie assujettie (`DeclarationPurchaseUi::getTab()`). */
	public function getDeductionTab(\structure\Structure $eStructure, array $purchaseCheck, \Collection $cThirdParty, array $vatParameters, ?string $cerfaType, bool $isCashReceipts): string {

		$h = '<div class="tab-panel selected" data-tab="deduction">';
			$h .= $this->displayPeriod($vatParameters);
			$h .= new DeclarationPurchaseUi()->getTab($eStructure, $purchaseCheck, $cThirdParty, $vatParameters, $cerfaType, $isCashReceipts);
		$h .= '</div>';

		return $h;

	}

	private function displayPeriod(array $vatParameters): string {

		$h = '<div class="vat-period-block">';
			$h .= '<h3>';
				$h .= s(
				"Période du {from} au {to}",
				['from' => \util\DateUi::numeric($vatParameters['from']), 'to' => \util\DateUi::numeric($vatParameters['to'])]
			);
			$h .= '</h3>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Régime simplifié et acquisition intracommunautaire de biens ne vont pas ensemble : le 3517-S
	 * n'a aucune ligne pour ces acquisitions, et les réaliser fait basculer au réel normal
	 * (BOI-TVA-DECLA-10-20, § 20). La déclaration annuelle ne peut donc pas être juste en l'état.
	 */
	protected function getIntracomGoodsNotice(bool $hasIntracomGoodsIncompatibility): string {

		if($hasIntracomGoodsIncompatibility === FALSE) {
			return '';
		}

		return \main\DesignUi::getAccentCard(
			'danger', NULL,
			s("Des acquisitions intracommunautaires de biens sur un formulaire 3517-S"),
			'<p>'.s("Votre période comporte des achats de biens autoliquidés auprès d'un fournisseur d'un autre État membre. Ces acquisitions ne sont pas compatibles avec le régime simplifié du 3517-S : elles imposent de relever du régime réel normal, avec des déclarations CA3 mensuelles ou trimestrielles.").'</p>'.
			'<p>'.s("Le 3517-S n'a pas de ligne pour les déclarer : {siteName} reporte leur taxe dans la ligne du taux, mais votre déclaration restera irrégulière tant que votre régime n'aura pas changé. Rapprochez-vous de votre service des impôts des entreprises.").'</p>'.
			'<p class="mb-0">'.s("Les achats de prestations de services auprès d'un prestataire non établi en France ne sont pas concernés : ils se déclarent ligne AC, sans changer de régime.").'</p>',
		);

	}

	public function getCheck(\structure\Structure $eStructure, array $check, array $vatParameters, array $pendingBalances, \Collection $cOperationUnlinked, bool $hasIntracomGoodsIncompatibility = FALSE, array $purchaseSummary = []): string {

		$taxes = $check['taxes'];
		$rows = $check['rows'];
		$deposits = $check['deposits'];

		$hasIncoherence = $rows['hasIncoherence'];

		$h = '<div class="tab-panel selected" data-tab="check">';

			$h .= $this->displayPeriod($vatParameters);

			$h .= $this->getIntracomGoodsNotice($hasIntracomGoodsIncompatibility);

			$h .= '<h3>'.s("Contrôles de cohérence").'</h3>';

			$h .= '<table class="tr-even tr-hover vat-width-100">';

				$h .= '<thead>';
					$h .= '<th class="text-end td-min-content">'.s("Taux").'</th>';
					$h .= '<th class="text-end">'.s("Montant (HT)").'</th>';
					$h .= '<th class="text-end">'.s("Montant de TVA<br />(calculé)").'</th>';
					$h .= '<th class="text-end">'.s("TVA collectée<br />(compte {value})", \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT).'</th>';
					$h .= '<th class="text-center td-min-content">'.s("Contrôle").'</th>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($rows['rates'] as $row) {

						$h .= '<tr>';
							$h .= '<th class="td-min-content text-end">'.round($row['vatRate'], 1).'</th>';
							$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($row['amount'], precision: 0).'</td>';
							$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($row['calculated'], precision: 0).'</td>';
							$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($row['collected'], precision: 0).'</td>';
							$h .= '<td class="text-center td-min-content">'.$this->getCheckGap($row['gap']).'</td>';
						$h .= '</tr>';

					}

					$h .= '<tr class="tr-bold">';
						$h .= '<th class="td-min-content text-end">'.s("Totaux").'</th>';
						$h .= '<td class="text-end t-highlight"></td>';
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($rows['total']['calculated'], precision: 0).'</td>';
						$h .= '<td class="text-end t-highlight">'.\Asset::icon('1-circle').' '.\util\TextUi::money($rows['total']['collected'], precision: 0).'</td>';
						$h .= '<td class="text-center">'.$this->getCheckGap($rows['total']['gap']).'</td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';

			if($hasIncoherence) {

				$content = s("Il y a une incohérence entre les opérations de vente et les opérations de TVA enregistrées dans votre journal : la somme de la TVA sur le compte {value} ne correspond pas avec le montant de TVA qui est calculé.", \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT);
				if($rows['hasSmallGapOnly']) {
					$content .= '<p>';
						$content .= s("Cette différence étant faible, vous pourrez utiliser les comptes {charge} ou {product} pour équilibrer vos écritures si nécessaire.", ['charge' => \account\AccountSetting::CHARGES_OTHER_CLASS, 'product' => \account\AccountSetting::PRODUCT_OTHER_CLASS]);
					$content .= '</p>';
				}

				$h .= \main\DesignUi::getCallout('warning', $content, 'vat-width-100');

			} else if($rows['rates'] !== []) {

				$h .= '<div class="util-block-success vat-width-100">'.s("Félicitations ! Vos écritures de TVA sont cohérentes avec vos écritures de ventes, vous pouvez passer à l'étape suivante.").'</div>';

			}

			$h .= $this->getUnlinkedOperations($eStructure, $cOperationUnlinked);

			$h .= new DeclarationPurchaseUi()->getCheckSummary($eStructure, $purchaseSummary, $vatParameters);

			$abs44566 = 0;
			$immo44562 = 0;
			foreach($taxes as $account => $taxesByRate) {

				if(mb_strpos($account, \account\AccountSetting::VAT_BUY_CLASS_PREFIX) === FALSE) {
					continue;
				}

				switch(mb_substr($account, 4, 1)) {
					case '2':
						foreach($taxesByRate as $tax) {
							$immo44562 += $tax['amount'];
						}
						break;

					case '6':
						foreach($taxesByRate as $tax) {
							$abs44566 += $tax['amount'];
						}
						break;

				}

			}

			$vatCredit = $deposits[\account\AccountSetting::VAT_CREDIT_CLASS];
			$vatDeposit = $deposits[\account\AccountSetting::VAT_DEPOSIT_CLASS];

			$vatBalance = $rows['total']['collected'] - $abs44566 - $immo44562 - $vatCredit;
			$h .= '<h3>'.s("Récapitulatif").'</h3>';

			$h .= '<table class="vat-summary-table tr-even tr-hover vat-width-100">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th></th>';
						$h .= '<th class="text-center">'.s("Compte ou calcul").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tr>';
					$h .= '<th>'.s("TVA déductible sur biens et services").'</th>';
					$h .= '<td class="text-center">'.\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT.'</td>';
					$h .= '<td class="text-end t-highlight">'.\util\TextUi::money(round($abs44566), precision: 0).'</td>';
					$h .= '<td>'.\Asset::icon('2-circle').'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<th>'.s("TVA sur immobilisations").'</th>';
					$h .= '<td class="text-center">'.\account\AccountSetting::VAT_ASSET_CLASS.'</td>';
					$h .= '<td class="text-end t-highlight">'.\util\TextUi::money(round($immo44562), precision: 0).'</td>';
					$h .= '<td>'.\Asset::icon('3-circle').'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<th>'.s("Crédit de TVA à reporter").'</th>';
					$h .= '<td class="text-center">'.($check['isCashReceipts'] ? s("déclaration précédente") : \account\AccountSetting::VAT_CREDIT_CLASS).'</td>';
					$h .= '<td class="text-end t-highlight">'.\util\TextUi::money(round($vatCredit), precision: 0).'</td>';
					$h .= '<td>'.\Asset::icon('4-circle').'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<th>';
					if($vatBalance > 0) {
						$h .= s("<b>TVA à payer</b> ou TVA à déduire");
					} else {
						$h .= s("TVA à payer ou <b>TVA à déduire</b>");
					}
					$h .= '</th>';
					$h .= '<td class="text-center">';
						$h .= '+ '.\Asset::icon('1-circle').' - '.\Asset::icon('2-circle').' - '.\Asset::icon('3-circle').' - '.\Asset::icon('4-circle');
					$h .= '</td>';
					$h .= '<td class="text-end t-highlight">'.\util\TextUi::money(round($vatBalance), precision: 0).'</td>';
					$h .= '<td>'.\Asset::icon('5-circle').'</td>';
				$h .= '</tr>';

				if($check['isCashReceipts'] === FALSE) {

					$h .= '<tr>';
						$h .= '<th>'.s("Acomptes de TVA").'</th>';
						$h .= '<td class="text-center">'.\account\AccountSetting::VAT_DEPOSIT_CLASS.'</td>';
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money(round($vatDeposit), precision: 0).'</td>';
						$h .= '<td>'.\Asset::icon('6-circle').'</td>';
					$h .= '</tr>';

					$h .= '<tr class="tr-bold">';
						$h .= '<th>'.s("Total : ");
						if($vatBalance - $vatDeposit < 0) {
							$h .= s("Crédit de TVA");
						} else {
							$h .= s("TVA à payer");
						}
						$h .= '</th>';
						$h .= '<td class="text-center">+ '.\Asset::icon('5-circle').' -  '.\Asset::icon('6-circle').'</td>';
						$h .= '<th class="text-end">'.\util\TextUi::money(abs(round($vatBalance) - round($vatDeposit)), precision: 0).'</th>';
					$h .= '<td></td>';
					$h .= '</tr>';

				}

				foreach($pendingBalances as $side => $balance) {

					$arguments = ['date' => \util\DateUi::numeric($vatParameters['to'])];

					$h .= '<tr class="color-muted">';
						$h .= '<th>'.match($side) {
							'collected' => s("TVA collectée en attente d'encaissement au {date}", $arguments),
							'deductible' => s("TVA déductible en attente de paiement au {date}", $arguments),
						}.'</th>';
						$h .= '<td class="text-center">'.match($side) {
							'collected' => \account\AccountSetting::VAT_SELL_PENDING_CLASS,
							'deductible' => \account\AccountSetting::VAT_BUY_PENDING_CLASS,
						}.'</td>';
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money(round($balance), precision: 0).'</td>';
						$h .= '<td></td>';
					$h .= '</tr>';

				}

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	private function getCheckGap(string $gap): string {

		return match($gap) {
			VatSetting::GAP_NONE => '<span class="color-success">'.\Asset::icon('check').'</span>',
			VatSetting::GAP_SMALL => '<span class="color-warning">'.\Asset::icon('exclamation-triangle').'</span>',
			VatSetting::GAP_LARGE => '<span class="color-danger">'.\Asset::icon('exclamation-triangle').'</span>',
		};

	}

	/**
	 * Au-dessus du formulaire, la TVA déductible reprise aux à-nouveaux qu'aucune déclaration n'a déduite
	 * (VatLib::getOpeningDeductibleTaxReport()), avec un geste par origine possible : la déduire sur la ligne des
	 * omissions, la passer en charge si elle n'est pas déductible, corriger le compte si elle a déjà été déduite.
	 */
	public function getOpeningReport(\structure\Structure $eStructure, ?array $openingTax, ?string $cerfaType, bool $canDeduct): string {

		// Sans formulaire, il n'y a pas de ligne où la déduire
		if($openingTax === NULL or $cerfaType === NULL) {
			return '';
		}

		$amount = $openingTax['amount'];
		$eFinancialYear = $openingTax['eFinancialYear'];

		$line = match($cerfaType) {
			Declaration::CA3 => '21',
			Declaration::CA12 => '25',
			Declaration::CA12A => '20',
		};

		$accountMain = array_key_first($openingTax['byClass']);

		$urlCharge = \structure\StructureUi::urlConnected('/journal/operation:create', $eStructure).'&financialYear='.$eFinancialYear['id'].'&account='.\account\AccountSetting::CHARGES_EXCEPTIONAL_OTHER_CLASS.'&accountLabel='.urlencode($openingTax['accountLabelCharge']).'&type='.\journal\Operation::DEBIT.'&amount='.$amount.'&amountIncludingVAT='.$amount.'&vatRate=0&description='.urlencode(s("TVA non déductible de l'exercice précédent"));
		$urlAccount = \structure\StructureUi::urlJournal(eFinancialYear: $eFinancialYear).'/grand-livre?accountLabel='.$accountMain;

		$h = '<p>'.s("Cette TVA vient de l'exercice précédent.").'</p>';

		$h .= '<div class="mb-1">';
			if($openingTax['deadline'] === NULL) {
				// Le reste ne se date pas : l'article 208, I de l'annexe II au CGI borne la déduction, que la structure vérifie
				$h .= '<p class="mb-0">'.s("Si elle n'a jamais été déduite et que la déduction a été omise sur une déclaration déposée depuis le {date}, déduisez-la sur cette déclaration, ligne {line}.", ['date' => \util\DateUi::numeric($openingTax['deadlineFrom']), 'line' => $line]).'</p>';
			} else if($openingTax['isWithinDeadline'] === FALSE) {
				$h .= '<p class="mb-0">'.s("Si elle n'a jamais été déduite, le délai pour la déduire a pris fin le {date}.", ['date' => \util\DateUi::numeric($openingTax['deadline'])]).'</p>';
			} else if($canDeduct) {
				$h .= '<p class="mb-0">'.s("Si elle n'a jamais été déduite, déduisez-la sur cette déclaration, ligne {line}, en la déposant au plus tard le {date}.", ['line' => $line, 'date' => \util\DateUi::numeric($openingTax['deadline'])]).'</p>';
				$h .= '<a onclick="VatCerfa.add(\'0059\', '.$amount.')" class="btn btn-sm btn-outline-warning">'.s("Ajouter {amount} à la ligne {line}", ['amount' => \util\TextUi::money($amount, precision: $openingTax['precision']), 'line' => $line]).'</a>';
			} else {
				$h .= '<p class="mb-0">'.s("Si elle n'a jamais été déduite, déduisez-la sur cette déclaration, ligne {line}, une fois sa période terminée et au plus tard le {date}.", ['line' => $line, 'date' => \util\DateUi::numeric($openingTax['deadline'])]).'</p>';
			}
		$h .= '</div>';

		$h .= '<div class="mb-1">';
			// L'écriture qui la passe en charge, au résultat exceptionnel de l'exercice qui la constate (PCG, art. 122-6 et
			// 1141-2), crédite chaque compte des à-nouveaux de sa part
			$h .= '<p class="mb-0">'.p(
				"Si elle n'est pas déductible, passez-la en charge avec le compte 678 au débit et le compte {accounts} au crédit.",
				"Si elle n'est pas déductible, passez-la en charge avec le compte 678 au débit et les comptes {accounts} au crédit.",
				count($openingTax['byClass']),
				['accounts' => implode(' '.s("et").' ', array_keys($openingTax['byClass']))]
			).'</p>';
			$h .= '<a href="'.$urlCharge.'" class="btn btn-sm btn-outline-warning">'.s("Saisir l'écriture").'</a>';
		$h .= '</div>';

		$h .= '<div class="mb-1">';
			$h .= '<p class="mb-0">'.s("Si elle a déjà été déduite sur une déclaration, corrigez l'écriture qui l'a laissée au compte.").'</p>';
			$h .= '<a href="'.$urlAccount.'" class="btn btn-sm btn-outline-warning">'.s("Voir le compte {account}", ['account' => $accountMain]).'</a>';
		$h .= '</div>';

		if($openingTax['cOperationOrigin']->notEmpty()) {

			$h .= '<p>'.p(
				"Cette ligne de l'exercice précédent n'est rattachée à aucune charge et peut l'expliquer.",
				"Ces lignes de l'exercice précédent ne sont rattachées à aucune charge et peuvent l'expliquer.",
				$openingTax['cOperationOrigin']->count()
			).'</p>';

			$h .= $this->getUnlinkedTable($eStructure, $openingTax['cOperationOrigin'], inCard: TRUE);

		}

		return \main\DesignUi::getAccentCard('warning', NULL, s("Aucune déclaration n'a déduit les {amount} de TVA de vos à-nouveaux", ['amount' => \util\TextUi::money($amount)]), $h);

	}

	/**
	 * Au-dessus du formulaire, les lignes de TVA que la déclaration ne compte pas. Les premières seulement : l'onglet
	 * « Contrôle » les a toutes.
	 */
	public function getUnlinkedReport(\structure\Structure $eStructure, \Collection $cOperationUnlinked, string $urlCheck): string {

		if($cOperationUnlinked->empty()) {
			return '';
		}

		$count = $cOperationUnlinked->count();

		$h = '<p>'.p(
			"Elle n'est rattachée à aucune écriture de charge ou de produit. Régularisez cette écriture avant de faire votre déclaration.",
			"Elles ne sont rattachées à aucune écriture de charge ou de produit. Régularisez ces écritures avant de faire votre déclaration.",
			$count
		).'</p>';

		$h .= $this->getUnlinkedTable($eStructure, $cOperationUnlinked->slice(0, min($count, self::UNLINKED_REPORT_LIMIT)), inCard: TRUE);

		if($count > self::UNLINKED_REPORT_LIMIT) {
			$h .= '<p class="mb-0"><a href="'.$urlCheck.'">'.s("Voir les {value} lignes dans le contrôle", $count).'</a></p>';
		}

		return \main\DesignUi::getAccentCard('warning', NULL, p(
			"{value} ligne de TVA n'est pas comptée dans le calcul des cases",
			"{value} lignes de TVA ne sont pas comptées dans le calcul des cases",
			$count
		), $h);

	}

	/**
	 * Une ligne avec un taux a été saisie seule, et se reprend sur sa charge ou son produit. Une ligne sans taux vient d'un
	 * import ou d'une TVA payée seule : sa pièce peut être validée, sans charge, ou sa TVA ne pas être déductible.
	 */
	private function getUnlinkedOperations(\structure\Structure $eStructure, \Collection $cOperationUnlinked): string {

		if($cOperationUnlinked->empty()) {
			return '';
		}

		$cOperationWithRate = $cOperationUnlinked->find(fn(\journal\Operation $eOperation) => $eOperation['vatRate'] > 0);
		$cOperationWithoutRate = $cOperationUnlinked->find(fn(\journal\Operation $eOperation) => $eOperation['vatRate'] <= 0);

		$h = '<h3>'.s("TVA saisie sans écriture liée").'</h3>';

		if($cOperationWithRate->notEmpty()) {

			$h .= \main\DesignUi::getCallout('warning', p(
				"{value} ligne de TVA de la période n'est rattachée à aucune écriture de charge ou de produit. Elle n'est comptée ni dans ce contrôle, ni dans la déclaration. Pour la déclarer, supprimez-la et saisissez sa TVA sur la ligne de la charge ou du produit.",
				"{value} lignes de TVA de la période ne sont rattachées à aucune écriture de charge ou de produit. Elles ne sont comptées ni dans ce contrôle, ni dans la déclaration. Pour les déclarer, supprimez-les et saisissez leur TVA sur la ligne de la charge ou du produit.",
				$cOperationWithRate->count()
			), 'vat-width-100');

			$h .= $this->getUnlinkedTable($eStructure, $cOperationWithRate);

		}

		if($cOperationWithoutRate->notEmpty()) {

			$h .= \main\DesignUi::getCallout('warning', p(
				"{value} ligne de TVA sans taux de la période n'est rattachée à aucune écriture de charge ou de produit. Elle n'est comptée ni dans ce contrôle, ni dans le calcul des cases de la déclaration. Régularisez cette écriture.",
				"{value} lignes de TVA sans taux de la période ne sont rattachées à aucune écriture de charge ou de produit. Elles ne sont comptées ni dans ce contrôle, ni dans le calcul des cases de la déclaration. Régularisez ces écritures.",
				$cOperationWithoutRate->count()
			), 'vat-width-100');

			$h .= $this->getUnlinkedTable($eStructure, $cOperationWithoutRate);

		}

		return $h;

	}

	/**
	 * @param bool $inCard Dans la carte du formulaire, les lignes gardent leurs rangs : une carte ne contient pas de cartes
	 */
	private function getUnlinkedTable(\structure\Structure $eStructure, \Collection $cOperationUnlinked, bool $inCard = FALSE): string {

		// Une TVA importée ou payée seule n'a pas de taux : la colonne ne se montre que s'il y en a un
		$hasRate = $cOperationUnlinked->contains(fn(\journal\Operation $eOperation) => $eOperation['vatRate'] > 0);

		$h = '<table class="tr-hover util-table-stack'.($inCard ? '' : ' util-list-cards util-list-cards-rows util-list-cards-end-top').'">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Description").'</th>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Numéro compte").'</th>';
					$h .= '<th>'.s("Pièce comptable").'</th>';
					if($hasRate) {
						$h .= '<th class="td-min-content text-end">'.s("Taux TVA (%)").'</th>';
					}
					$h .= '<th class="text-end">'.s("TVA (€)").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cOperationUnlinked as $eOperation) {

					$h .= '<tr'.($inCard ? '' : ' class="util-list-row"').'>';
						$h .= '<td'.($inCard ? '' : ' class="util-list-subject"').'><a href="'.\structure\StructureUi::urlConnected('/journal/livre-journal', $eStructure).'&hash='.$eOperation['hash'].'&financialYearReset">'.encode($eOperation['description']).'</a></td>';
						$h .= '<td data-label="'.s("Date").'">'.\util\DateUi::numeric($eOperation['date']).'</td>';
						$h .= '<td data-label="'.s("Compte").'"><span class="badge badge-reference">'.encode(trim($eOperation['accountLabel'], '0')).'</span></td>';
						$h .= '<td data-label="'.s("Pièce").'">';
							if($eOperation['document'] !== NULL) {
								$h .= '<a href="'.new \journal\JournalUi()->getBaseUrl($eStructure, $eOperation['financialYear']).'&document='.urlencode($eOperation['document']).'">'.encode($eOperation['document']).'</a>';
							}
						$h .= '</td>';
						if($hasRate) {
							$h .= '<td class="td-min-content text-end" data-label="'.s("Taux").'">'.($eOperation['vatRate'] > 0 ? \util\TextUi::pc($eOperation['vatRate'], 1) : '').'</td>';
						}
						$h .= '<td class="text-end td-min-content t-highlight" data-label="'.s("TVA").'">'.\util\TextUi::money($eOperation['amount']).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les comptes de subvention de la période, pour que la structure reconnaisse ses aides et
	 * compose la part qui entre dans l'assiette de la taxe ADAR.
	 */
	/**
	 * Une subvention écartée de la case 0033 sans texte qui fonde l'exclusion (RawLib::getUnverifiedSubsidies())
	 * se dit avec son compte et son montant : c'est à la structure de trancher, pas au calcul.
	 */
	private static function getUnverifiedSubsidiesNotice(array $unverifiedSubsidies): string {

		$h = '';

		foreach($unverifiedSubsidies as $account => $amount) {

			$arguments = [
				'amount' => \util\TextUi::money($amount, precision: 0),
				'link' => '<a onclick="Vat.scrollTo(\'0033\')">',
			];

			$h .= '<div class="util-block-info">';
				$h .= match((string)$account) {
					\account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS => s("Le solde du compte 747 ({amount}) n'a pas été ajouté à la ligne 02, car aucun texte ne dit si la quote-part d'une subvention d'investissement fait partie des primes et aides de cette ligne. Renseignez-vous et ajoutez-le s'il le faut. <link>Aller à la cellule correspondante</link>.", $arguments),
					(string)\account\AccountSetting::PRODUCT_SUBVENTION_ACCOUNT_CLASS => s("Le solde de vos comptes de subventions 74 ({amount}) n'a pas été ajouté à la ligne E2, car aucun texte ne dit si une subvention sans lien direct avec le prix d'une vente ou d'une prestation fait partie des opérations de cette ligne. Renseignez-vous et ajoutez-le s'il le faut. <link>Aller à la cellule correspondante</link>.", $arguments),
				};
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Les aides de la ligne 02 passées contre un compte à recevoir plutôt que contre leur versement
	 * (RawLib::getSubsidiesToReceive()), une par écriture, comptées sans qu'un texte dise si elles le sont
	 * sur la bonne année.
	 */
	private static function getSubsidiesToReceiveNotice(\Collection $cOperationToReceive): string {

		if($cOperationToReceive->empty()) {
			return '';
		}

		$h = '<div class="util-block-info">';

			$h .= s("Ces écritures de subvention sont comptées en ligne 02 l'année où elles sont passées, et non l'année où l'aide est versée, car elles constatent une aide à recevoir ou l'annulent à l'ouverture de l'exercice. Vérifiez la ligne 02 et renseignez-vous auprès de votre service des impôts des entreprises (SIE). <link>Aller à la cellule correspondante</link>.", ['link' => '<a onclick="Vat.scrollTo(\'0033\')">']);

			$h .= '<div class="util-table util-table-even vat-subsidies-to-receive">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Date").'</div>';
					$h .= '<div>'.s("Compte").'</div>';
					$h .= '<div class="text-end">'.s("Montant").'</div>';
				$h .= '</div>';

				foreach($cOperationToReceive as $eOperation) {

					$h .= '<div class="util-table-row">';
						$h .= '<div>'.\util\DateUi::numeric($eOperation['date']).'</div>';
						$h .= '<div>'.$eOperation['accountLabel'].'</div>';
						$h .= '<div class="text-end">'.\util\TextUi::money($eOperation['amount'], precision: 0).'</div>';
					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	private static function getAdarSubsidyAccounts(array $adarSubsidyAccounts): string {

		$h = '<div class="util-table util-table-even vat-adar-subsidies">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Compte").'</div>';
				$h .= '<div class="text-end">'.s("Montant de la période").'</div>';
			$h .= '</div>';

			foreach($adarSubsidyAccounts as $account) {

				$h .= '<div class="util-table-row">';
					$h .= '<div>';
						$h .= $account['accountLabel'];
						if($account['description'] !== NULL) {
							$h .= ' <span class="color-muted">'.encode($account['description']).'</span>';
						}
					$h .= '</div>';
					$h .= '<div class="text-end">'.\util\TextUi::money($account['amount']).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le détail de la ligne 14 du 3517-AGR (`RawLib::getVatReversalDetail()`), un groupe par origine, puis les
	 * reversements qu'aucune écriture ne montre et que la structure ajoute elle-même. La notice de la ligne y range
	 * « les factures d’avoirs fournisseurs, les déductions opérées à tort », le crédit « remis en cause au titre des
	 * années précédentes », avec une note annexe qui en précise la nature (notice 3517-AGR-SD 2025, ligne 14).
	 *
	 * L'aide suit les textes : les marchandises disparues, hors vol ou destruction justifiés, et la régularisation
	 * d'une immobilisation gardée (CGI, annexe II, article 207, VI, III et II) ; la facture
	 * restée impayée, à réception du duplicata ou de l'état récapitulatif du fournisseur, et la dette remise dans
	 * une procédure collective ou de conciliation (BOI-TVA-DED-40-10-20-20170405, § 110 et § 120). Une remise
	 * commerciale passe par une note d'avoir (même BOI, § 80), que le groupe des avoirs compte déjà.
	 */
	public function getVatReversalDetail(\financialYear\FinancialYear $eFinancialYear, array $detail, float $total, float $totalRounded): \Panel {

		$isCashReceipts = $eFinancialYear->isCashReceipts();
		$isEmpty = ($detail['credit'] === [] and $detail['disposal'] === [] and $detail['selfConsumption'] === [] and $detail['entered'] === []);

		$year = $eFinancialYear->getLabel();

		if($isEmpty) {
			$intro = s("Exercice {year}. Aucune écriture de l'exercice n'est reprise en ligne 14.", ['year' => $year]);
		} else if($isCashReceipts) {
			$intro = s("Exercice {year}. Le montant pré-rempli additionne la TVA de vos avoirs de fournisseurs et la TVA reversée sur vos sorties d'immobilisations et sur votre autoconsommation.", ['year' => $year]);
		} else {
			$intro = s("Exercice {year}. Le montant pré-rempli additionne la TVA de vos avoirs de fournisseurs et les crédits du compte 44552.", ['year' => $year]);
		}

		$h = '<p class="color-muted">'.$intro.'</p>';

		$groups = [
			'credit' => [s("Avoirs de vos fournisseurs"), s("La TVA de vos avoirs est reprise ici, et non retirée des lignes 17 et 18.")],
			'disposal' => [s("Sorties d'immobilisations"), NULL],
			'selfConsumption' => [s("Autoconsommation"), NULL],
			'entered' => [s("Saisies sur le compte 44552"), NULL],
		];

		foreach($groups as $group => [$title, $note]) {

			if($detail[$group] === []) {
				continue;
			}

			$h .= '<h4>'.$title.'</h4>';

			if($note !== NULL) {
				$h .= '<p class="color-muted">'.$note.'</p>';
			}

			$h .= '<table class="tr-bordered">';
				$h .= '<tbody>';

					foreach($detail[$group] as $row) {

						$h .= '<tr>';
							$h .= '<td>'.\util\DateUi::numeric($row['date']).'</td>';
							// La ligne de la TVA rendue sur l'autoconsommation, au livre des recettes, n'a pas de libellé à elle
							$h .= '<td>'.($row['description'] === NULL ? s("TVA reversée sur l'autoconsommation") : encode($row['description'])).'</td>';
							if($row['accountNumber'] !== NULL) {
								$h .= '<td>'.encode($row['accountNumber']).'</td>';
							}
							$h .= '<td class="text-end">'.\util\TextUi::money($row['amount']).'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';

		}

		if($isEmpty === FALSE) {

			$h .= '<table class="tr-bordered mt-1">';
				$h .= '<tbody>';
					$h .= '<tr class="tr-bold">';
						$h .= '<td>'.s("Total").'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($total).'</td>';
					$h .= '</tr>';
					$h .= '<tr>';
						$h .= '<td>'.s("Montant pré-rempli, arrondi à l'euro").'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($totalRounded, precision: 0).'</td>';
					$h .= '</tr>';
				$h .= '</tbody>';
			$h .= '</table>';

		}

		$h .= '<div class="util-block-info mt-2">';
			$h .= '<p>'.s("Certains reversements ne sont pas visibles dans vos écritures. Ajoutez-les vous-même au montant de la ligne 14 :").'</p>';
			$h .= '<ul>';
				$h .= '<li>'.s("une TVA déduite à tort ;").'</li>';
				$h .= '<li>'.s("des marchandises disparues, sauf si vous justifiez d'un vol ou d'une destruction ;").'</li>';
				$h .= '<li>'.s("une facture restée impayée, quand votre fournisseur vous a adressé le duplicata ou l'état qui le mentionne ;").'</li>';
				$h .= '<li>'.s("une dette que votre fournisseur vous a remise dans une procédure de redressement, de liquidation, de conciliation ou de sauvegarde ;").'</li>';
				$h .= '<li>'.s("un crédit de TVA remis en cause au titre des années précédentes ;").'</li>';
				$h .= '<li>'.s("la régularisation de la TVA d'une immobilisation que vous gardez, quand son usage change.").'</li>';
			$h .= '</ul>';
			$h .= '<p>'.s("Expliquez la nature de chaque montant ajouté dans une note jointe à la déclaration.").'</p>';
		$h .= '</div>';

		return new \Panel(
			id: 'panel-vat-reversal-detail',
			title: s("Ligne 14 · TVA antérieurement déduite à reverser"),
			body: $h
		);

	}

	/**
	 * Les crédits du 44552 comptés en ligne de reversement sans venir d'une sortie d'immobilisation ni de la TVA
	 * rendue sur l'autoconsommation (RawLib::getVatReversalEntered()). Pour une déduction opérée à tort, la notice
	 * de la CA3 demande au cadre de la correspondance la nature de l'erreur, la déclaration qu'elle entache et le
	 * calcul de la régularisation (notice 3310-CA3-SD 2026, ligne 15) ; celles des déclarations annuelles ne
	 * demandent que la nature de l'erreur, dans une note annexe (notices 3517-S-SD 2025, ligne 18, et 3517-AGR-SD
	 * 2025, ligne 14).
	 */
	private static function getVatReversalEnteredNotice(\Collection $cOperationEntered, string $cerfaType): string {

		if($cOperationEntered->empty()) {
			return '';
		}

		$line = match($cerfaType) {
			Declaration::CA3 => '15',
			Declaration::CA12 => '18',
			Declaration::CA12A => '14',
		};

		$h = '<div class="util-block-info">';

			$h .= match($cerfaType) {
				Declaration::CA3 => s("Ces crédits du compte 44552 sont comptés en ligne {line} sans venir de la sortie d'une immobilisation ni de la TVA rendue sur l'autoconsommation. Si vous reversez une TVA déduite à tort, indiquez dans le cadre réservé à la correspondance la nature de l'erreur, la déclaration sur laquelle elle a été commise et le calcul du montant reversé. En cas de doute, renseignez-vous auprès de votre service des impôts des entreprises (SIE). <link>Aller à la cellule correspondante</link>.", ['line' => $line, 'link' => '<a onclick="Vat.scrollTo(\'0600\')">']),
				Declaration::CA12, Declaration::CA12A => s("Ces crédits du compte 44552 sont comptés en ligne {line} sans venir de la sortie d'une immobilisation ni de la TVA rendue sur l'autoconsommation. Si vous reversez une TVA déduite à tort, précisez la nature de l'erreur dans une note annexe à la déclaration. En cas de doute, renseignez-vous auprès de votre service des impôts des entreprises (SIE). <link>Aller à la cellule correspondante</link>.", ['line' => $line, 'link' => '<a onclick="Vat.scrollTo(\'0600\')">']),
			};

			$h .= '<div class="util-table util-table-even vat-reversal-entered">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Date").'</div>';
					$h .= '<div>'.s("Compte").'</div>';
					$h .= '<div>'.s("Libellé").'</div>';
					$h .= '<div class="text-end">'.s("Montant").'</div>';
				$h .= '</div>';

				foreach($cOperationEntered as $eOperation) {

					$h .= '<div class="util-table-row">';
						$h .= '<div>'.\util\DateUi::numeric($eOperation['date']).'</div>';
						$h .= '<div>'.$eOperation['accountLabel'].'</div>';
						$h .= '<div>'.encode($eOperation['description']).'</div>';
						$h .= '<div class="text-end">'.\util\TextUi::money($eOperation['amount']).'</div>';
					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * @param class-string<CerfaLib> $cerfaClass Classe de calcul résolue par la page ; son pendant
	 *                               de rendu porte le même nom, suffixé Ui.
	 */
	public function getCerfa(\structure\Structure $eStructure, string $cerfaClass, array $cerfaData, int $precision, array $vatParameters, bool $hasData, float $adarBase, float $adarTax, bool $adarIsDue, array $adarSubsidyAccounts = [], array $unverifiedSubsidies = [], \Collection $cOperationSubsidyToReceive = new \Collection(), \Collection $cOperationVatReversalEntered = new \Collection(), ?string $cerfaVersionGap = NULL, array $computedFields = [], bool $expertMode = FALSE, array $collectedData = [], array $rateTax = ['gaps' => [], 'undeclared' => []], bool $isDeclared = FALSE, array $accountingChanges = [], Declaration $eDeclarationPrevious = new Declaration(), array $caughtUp = [], Declaration $eDeclarationRefundUnanswered = new Declaration()): string {

		$eDeclaration = $cerfaData['eDeclaration'] ?? new Declaration([
			'from' => $vatParameters['from'],
			'to' => $vatParameters['to'],
			'limit' => $vatParameters['limit'],
			'financialYear' => $vatParameters['financialYear'],
			'accountedWithOperations' => FALSE,
			'declaredAt' => NULL,
		]);

		$h = '<div class="tab-panel selected" data-tab="cerfa">';

			$h .= $this->displayPeriod($vatParameters);

			if(\Clock::date() <= $vatParameters['to']) {

				$openDate = date('Y-m-d', strtotime($vatParameters['to'].' + 1 day'));
				$h .= \main\DesignUi::getCallout('info', p("La déclaration sera ouverte à compter du <b>{date}</b>. Encore <b>{value} jour</b> à patienter !", "La déclaration sera ouverte à compter du <b>{date}</b>. Encore <b>{value} jours</b> à patienter !", ceil(\util\DateLib::interval($openDate, \Clock::date()) / 60 / 60 / 24), ['date' => \util\DateUi::numeric($openDate)]));

			} else if($eDeclaration->acceptUpdate()) {

				$h .= \main\DesignUi::getCallout('info', s("La déclaration est encore modifiable. Vous pouvez reporter les informations que vous avez télédéclarées ici afin d'en conserver une trace et de bénéficier de la proposition d'enregistrement comptable de {siteName}."));

			}

			if($hasData === FALSE and $eDeclaration->acceptUpdate()) {
				$h .= \main\DesignUi::getCallout('info', s("Il semblerait que la période du {from} au {to} ne contienne aucune donnée pertinente d'après vos écritures, mais vous pouvez toujours remplir le formulaire à titre de conservation de données.", ['from' => \util\DateUi::numeric($vatParameters['from']), 'to' => \util\DateUi::numeric($vatParameters['to'])]));
			}

			// Montré aussi sur un exercice clos ou une déclaration déposée : la structure peut encore la
			// corriger auprès de l'administration, et c'est à elle de trancher ce que le calcul écarte
			if(\Clock::date() > $vatParameters['to']) {
				$h .= self::getUnverifiedSubsidiesNotice($unverifiedSubsidies);
				$h .= self::getSubsidiesToReceiveNotice($cOperationSubsidyToReceive);
			}

			$h .= self::getVatReversalEnteredNotice($cOperationVatReversalEntered, $cerfaClass::getType());


			// Le millésime de la période n'est pas au registre : c'est celui d'une autre année qui
			// s'affiche, avec ses lignes et ses taux. On le dit plutôt que de laisser croire que
			// l'imprimé est celui de l'année déclarée.
			if($cerfaVersionGap !== NULL) {

				$h .= \main\DesignUi::getCallout('warning', match($cerfaVersionGap) {
					\vat\CerfaLib::VERSION_AHEAD => s("La nouvelle version de ce formulaire n'est pas encore disponible : {siteName} vous propose celle de {value}, dont les lignes et les taux peuvent avoir changé. L'équipe a été informée et la met à jour dès sa parution.", $cerfaClass::getYear()),
					\vat\CerfaLib::VERSION_BEHIND => s("Cette période est antérieure au plus ancien formulaire que {siteName} connaisse : c'est celui de {value} qui vous est proposé, dont les lignes et les taux peuvent différer de ceux de l'imprimé de l'époque. Vérifiez-le sur le formulaire que vous télédéclarez.", $cerfaClass::getYear()),
				});

			}

			// Le report du crédit se lit sur la déclaration déposée de la période précédente
			// (VatLib::getPreviousCredit()) : sans elle, la case reste à zéro et c'est à l'utilisateur de la servir.
			// La ligne d'origine du crédit appartient au formulaire de la déclaration précédente, qui peut
			// différer de celui-ci, et se lit dans sa notice : n° 5426 (CA3, millésime 2026), n° 5424 (3517-S,
			// millésime 2025, qui exclut le crédit imputé sur un acompte), n° 5406 (3517-AGR, millésime 2025).
			// Sans déclaration enregistrée, ce formulaire est inconnu : le message le nomme avec la ligne.
			if($eDeclarationPrevious->empty() or $eDeclarationPrevious['status'] === Declaration::DRAFT) {

				[$carryOverField, $carryOverLine] = match($cerfaClass::getType()) {
					\vat\Declaration::CA3 => ['8001', s("ligne 22")],
					\vat\Declaration::CA12 => ['0058', s("ligne 24")],
					\vat\Declaration::CA12A => ['0058', s("ligne 19")],
				};

				$creditOrigin = match($eDeclarationPrevious->empty() ? $cerfaClass::getType() : $eDeclarationPrevious['cerfa']) {
					\vat\Declaration::CA3 => s("le montant de la ligne 27 de votre précédente déclaration CA3"),
					\vat\Declaration::CA12 => s("le montant de la ligne 51 de votre précédente déclaration 3517-S, s'il n'a pas été imputé sur un acompte"),
					\vat\Declaration::CA12A => s("le montant de la ligne 38 de votre précédente déclaration 3517-AGR"),
				};

				$arguments = [
					'field' => $carryOverField,
					'line' => $carryOverLine,
					'origin' => $creditOrigin,
				];

				$h .= \main\DesignUi::getCallout('info', $eDeclarationPrevious->empty()
					? s("Aucune déclaration n'est enregistrée dans {siteName} sur la période qui précède celle-ci, donc le report du crédit de TVA n'a pas pu être pré-rempli. Si votre déclaration précédente dégageait un crédit, reportez dans la <b>case {field}</b> ({line}) {origin}.", $arguments)
					: s("La déclaration de la période qui précède celle-ci est encore en brouillon dans {siteName}, donc son crédit de TVA n'est pas reporté. Si elle dégageait un crédit, reportez dans la <b>case {field}</b> ({line}) {origin}.", $arguments));

			}

			// L'année de création est exonérée (BOI-TCA-CAEA § 200). On ne le dit que si on en est
			// sûr : sans année de création connue, la taxe est présentée comme due.
			if($adarIsDue === FALSE and $eStructure['startedAt'] !== NULL) {

				$h .= \main\DesignUi::getCallout('info', s("La <b>taxe sur le chiffre d'affaires des exploitants agricoles</b> n'est pas due sur cette période."));

			}

			// Infos sur la taxe adar, la redevance d'abattage et la redevance de découpage
			//
			// Les liens légaux ne portent jamais de date : un lien Légifrance suffixé d'une date fige
			// la version de l'article à cette date, et un lien BOFiP suffixé de la sienne fige la
			// version de la doctrine. Sans suffixe, les deux servent la version en vigueur. Ne pas
			// les re-dater : ils annonçaient un article 302 bis MB abrogé au 01/01/2025 et un
			// article 302 bis S dans sa rédaction de 2010, remplacée en 2021.
			if($eDeclaration->acceptUpdate()) {

				if($adarIsDue) {

					$h .= '<div class="util-block-info">';
						$arguments = [
							'base' => \util\TextUi::money($adarBase, precision: 0),
							'tax' => \util\TextUi::money($adarTax, precision: 0),
							'fixed' => \util\TextUi::money($vatParameters['adarFixed'], precision: 0),
							'link1' => '<a href="https://www.legifrance.gouv.fr/codes/article_lc/LEGIARTI000048826666" target="_blank">',
							'link2' => '<a href="https://bofip.impots.gouv.fr/doctrine/BOI-TCA-CAEA" target="_blank">',
							'link4' => '<a onclick="Vat.scrollTo(\'4220\')">',
						];
						$isAnnually = ($vatParameters['financialYearCerfa']['vatFrequency'] === \financialYear\FinancialYear::ANNUALLY);

						// Dès qu'une subvention figure sur la période, le montant de la taxe n'est plus
						// annoncé : l'assiette porte les paiements directs de la PAC, et aucun numéro de
						// compte ne sépare ceux qui y entrent de ceux qui n'y entrent pas (AdarLib::getSubsidyAccounts()).
						if($adarSubsidyAccounts === []) {

							if($isAnnually) {

								$h .= s("Une <b>taxe sur le chiffre d'affaires des exploitants agricoles</b> doit être déclarée et acquittée. D'après vos écritures, sa base est de {base} et son montant de <b>{tax}</b>, dont {fixed} de partie forfaitaire et le reste calculé sur la base. Lire l'<link1>Article 302 bis MB du CGI</link1>, et le <link2>BOI-TCA-CAEA</link2> pour plus de détails. <link4>Aller à la cellule correspondante</link4>.", $arguments);

							} else {

								$h .= s("Une fois par an, une <b>taxe sur le chiffre d'affaires des exploitants agricoles</b> doit être déclarée et acquittée. D'après vos écritures, sa base est de {base} et son montant de <b>{tax}</b>, dont {fixed} de partie forfaitaire et le reste calculé sur la base. Lire l'<link1>Article 302 bis MB du CGI</link1>, et le <link2>BOI-TCA-CAEA</link2> pour plus de détails. <link4>Aller à la cellule correspondante</link4>.", $arguments);

							}

						} else {

							$arguments['link3'] = '<a href="https://www.telepac.agriculture.gouv.fr/" target="_blank">';

							if($isAnnually) {

								$h .= s("Une <b>taxe sur le chiffre d'affaires des exploitants agricoles</b> doit être déclarée et acquittée. Sa base est votre chiffre d'affaires, {base}, auquel s'ajoutent les paiements directs de la PAC que vous avez perçus. Lire l'<link1>Article 302 bis MB du CGI</link1>, et le <link2>BOI-TCA-CAEA</link2> pour plus de détails. <link4>Aller à la cellule correspondante</link4>.", $arguments);

							} else {

								$h .= s("Une fois par an, une <b>taxe sur le chiffre d'affaires des exploitants agricoles</b> doit être déclarée et acquittée. Sa base est votre chiffre d'affaires, {base}, auquel s'ajoutent les paiements directs de la PAC que vous avez perçus. Lire l'<link1>Article 302 bis MB du CGI</link1>, et le <link2>BOI-TCA-CAEA</link2> pour plus de détails. <link4>Aller à la cellule correspondante</link4>.", $arguments);

							}

							$h .= '<p>'.s("Vos écritures ne permettent pas d'isoler ces paiements : les aides découplées et les aides couplées entrent dans la base, l'ICHN, les MAEC et l'aide bio n'y entrent pas, et aucun numéro de compte ne les sépare. Relevez le montant sur <link3>telepac</link3>, écran « Paiements par aide », et ajoutez-le au chiffre d'affaires ci-dessus.", $arguments).'</p>';

							$h .= self::getAdarSubsidyAccounts($adarSubsidyAccounts);

						}
						if((float)($cerfaData[4220] ?? 0.0) !== 0.0) {
							$h .= '<div class="color-success">'.\Asset::icon('check-lg').' '.s("Vous avez indiqué un montant pour cette taxe.").'</div>';
						}
					$h .= '</div>';

				}
				$h .= '<div class="util-block-info">';
					$h .= s("Une <b>redevance sanitaire d'abattage</b> doit être déclarée et acquittée si vous avez effectué des opérations d'abattage. Lire l'<link1>Article 302 bis N du CGI</link1>, le <link2>BOI-TCA-RSAB</link2>, et les tarifs dans l'<link3>Article 50 terdecies du CGI, annexe IV</link3> pour plus de détails. <link4>Aller à la cellule correspondante</link4>.", [
						'link1' => '<a href="https://www.legifrance.gouv.fr/codes/article_lc/LEGIARTI000022328089" target="_blank">',
						'link2' => '<a href="https://bofip.impots.gouv.fr/doctrine/BOI-TCA-RSAB" target="_blank">',
						'link3' => '<a href="https://www.legifrance.gouv.fr/codes/article_lc/LEGIARTI000026852293" target="_blank">',
						'link4' => '<a onclick="Vat.scrollTo(\'4253\')">',
					]);
					if((float)($cerfaData[4253] ?? 0.0) !== 0.0) {
						$h .= '<div class="color-success">'.\Asset::icon('check-lg').' '.s("Vous avez indiqué un montant pour cette redevance.").'</div>';
					}
				$h .= '</div>';
				$h .= '<div class="util-block-info">';
					$h .= s("Une <b>redevance sanitaire de découpage</b> doit être déclarée et acquittée si vous avez procédé à des opérations de découpage de viande avec os en France métropolitaine. Lire l'<link1>Article 302 bis S du CGI</link1>, le <link2>BOI-TCA-RSD</link2>, et les tarifs dans l'<link3>Article 302 bis T du CGI</link3> pour plus de détails. <link4>Aller à la cellule correspondante</link4>.", [
						'link1' => '<a href="https://www.legifrance.gouv.fr/codes/article_lc/LEGIARTI000041471216" target="_blank">',
						'link2' => '<a href="https://bofip.impots.gouv.fr/doctrine/BOI-TCA-RSD" target="_blank">',
						'link3' => '<a href="https://www.legifrance.gouv.fr/codes/article_lc/LEGIARTI000021664460" target="_blank">',
						'link4' => '<a onclick="Vat.scrollTo(\'4254\')">',
					]);
					if((float)($cerfaData[4254] ?? 0.0) !== 0.0) {
						$h .= '<div class="color-success">'.\Asset::icon('check-lg').' '.s("Vous avez indiqué un montant pour cette redevance.").'</div>';
					}
				$h .= '</div>';

			}

			$h .= \main\DesignUi::getCallout('info', s("Les cellules marquées <span>ainsi</span> ne sont pas pré-remplies par {siteName}.", ['span' => '<span class="vat-not-auto">']));


			// La classe de rendu est le pendant de la classe de calcul résolue par la page : c'est
			// elle qui a produit les cases verrouillées et les valeurs comptables passées ici, et
			// rendre un autre formulaire qu'elle les rendrait incohérentes.
			$class = str_replace('Lib', 'Ui', $cerfaClass);

			$h .= new $class($precision)->getCerfa($eStructure, $cerfaData, $vatParameters, $computedFields, $expertMode, $collectedData, $rateTax, $isDeclared, $accountingChanges, $caughtUp, $eDeclarationRefundUnanswered);

		$h .= '</div>';

		return $h;

	}









	/**
	 * @param float $operationsBalance Solde des écritures proposées, nul quand elles s'équilibrent.
	 * @param float $unbookedAssimilatedTaxes Taxes assimilées déclarées qui ne seront pas écrites.
	 * @param bool $isLiquidatedByClosing Le virement de TVA de la clôture a déjà passé la liquidation.
	 */
	public function showSuggestedOperations(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Declaration $eDeclaration, \Collection $cOperation, array $cerfaCalculated, array $cerfaDeclared, \financialYear\FinancialYear $eFinancialYearOperations, bool $hasIntracomGoodsIncompatibility = FALSE, float $operationsBalance = 0.0, float $unbookedAssimilatedTaxes = 0.0, array $rateTaxUndeclared = [], bool $isLiquidatedByClosing = FALSE): \Panel {

		if($eDeclaration->acceptAccount()) {
			$title = s("Créer les écritures suite à une déclaration de TVA");
		} else {
			$title = s("Consulter les écritures proposées suite à la déclaration de TVA");
		}
		$panelId = 'panel-create-operations-from-vat-declaration';

		if($eDeclaration['declaredAt'] === NULL) {

			$h = \main\DesignUi::getCallout('todo', s("Enregistrez d'abord que vous avez rempli votre déclaration."));

			return new \Panel(
				id: $panelId,
				title: $title,
				body: $h,
			);

		}

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(
			\structure\StructureUi::urlConnected('/vat/declaration:doCreateOperations', $eStructure),
			[
				'id' => 'vat-declaration-create-operations',
				'class' => 'panel-dialog',
			]
		);

		$h = $form->hidden('structure', $eStructure['id']);
		$h .= $form->hidden('id', $eDeclaration['id']);

		// Le même signalement qu'à l'onglet de contrôle, répété ici : la comptabilisation reste
		// possible — c'est le régime de TVA qui est en cause, pas les écritures proposées — mais
		// elle ne doit pas se faire sans que l'utilisateur ait vu de quoi il s'agit
		$h .= $this->getIntracomGoodsNotice($hasIntracomGoodsIncompatibility);

		// Seule la taxe sur le chiffre d'affaires des exploitants agricoles est comptabilisée : les
		// autres taxes assimilées n'ont pas toutes le même compte de charge, et une écriture devinée
		// serait fausse plutôt qu'absente. On dit donc ce qui manquera.
		if($unbookedAssimilatedTaxes > 0) {

			$h .= \main\DesignUi::getCallout('todo', s("Votre déclaration porte <b>{value}</b> de taxes assimilées que ces écritures n'enregistrent pas : seule la taxe sur le chiffre d'affaires des exploitants agricoles est comptabilisée automatiquement. Pensez à saisir vous-même l'écriture correspondante, sur le compte de charge qui convient.", [
				'value' => \util\TextUi::money($unbookedAssimilatedTaxes),
			]));

		}

		$content = '';

		if($isLiquidatedByClosing) {
			$content .= '<p>'.s("Le virement de vos comptes de TVA a été enregistré dans la clôture de l'exercice. {siteName} ne propose donc pas ces écritures une seconde fois.").'</p>';
			if($cOperation->notEmpty()) {
				$content .= '<p>'.s("Il reste à enregistrer la taxe sur le chiffre d'affaires des exploitants agricoles, qui n'est pas enregistrée automatiquement lors de la clôture.").'</p>';
			}
		} else {
			$content .= '<p>'.s("{siteName} vous propose les écritures comptables suivantes pour enregistrer votre déclaration de TVA").'</p>';
			$content .= s("Ces écritures sont basées sur : ");
			$content .= '<ul>';
				$content .= '<li>'.s("Les écritures enregistrées au débit et au crédit sur les comptes de TVA (comptes commençant par {value})", \account\AccountSetting::VAT_CLASS).'</li>';
				$content .= '<li>'.s("La présente déclaration de TVA").'</li>';
			$content .= '</ul>';
		}

		$content .= \Asset::icon('exclamation-square', ['class' => 'mr-1']).s("Vérifiez que <link>vos écritures comptables {icon}</link> correspondent bien à <link2>ce que vous avez déclaré {icon}</link2> pour que les écritures proposées soient correctes.",
			[
				'link' => '<a href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?accountLabel='.\account\AccountSetting::VAT_CLASS.'" target="_blank">',
				'link2' => '<a href="'.\structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&from='.$eDeclaration['from'].'&tab=cerfa&id='.$eDeclaration['id'].'" target="_blank">',
				'icon' => \Asset::icon('box-arrow-up-right'),
			]);

		$h .= \main\DesignUi::getCallout('info', $content);

		$h .= '<h3 class="mt-2">'.\Asset::icon('1-circle').' '.s("Écritures comptables suggérées d'après vos écritures et votre déclaration").'</h3>';

		if($eDeclaration->isAccounted()) {
			if($eDeclaration['accountedWithOperations']) {
				$h .= '<div class="util-block-success">'.s("Les écritures comptables ont bien été créées au moment de la comptabilisation.").'</div>';
			} else {
				$h .= '<div class="util-block-success">'.s("Vous avez indiqué que les écritures comptables ont bien été créées.").'</div>';
			}
		}

		if($cOperation->empty()) {
			$h .= '<p>'.s("Il n'y a aucune écriture à créer.").'</p>';
		} else {

			$h .= '<table class="tr-even tr-hover">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Numéro de compte").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						$h .= '<th>'.s("Tiers").'</th>';
						$h .= '<th class="text-end">'.s("Débit (D)").'</th>';
						$h .= '<th class="text-end">'.s("Crédit (C)").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';
					foreach($cOperation as $eOperation) {
						$h .= '<tr>';
							$h .= '<td>';
								$h .= '<div class="journal-operation-description" data-dropdown="bottom" data-dropdown-hover="true">'.encode($eOperation['accountLabel']).'</div>';
								$h .= '<div class="dropdown-list"><span class="dropdown-item">';
									if(isset($eOperation['account'])) {
										$h .= encode($eOperation['account']['description']);
									}
									$h .= '</span></div>';
							$h .= '</td>';
							$h .= '<td><div class="description"><span class="'.($eOperation['type'] === \journal\Operation::CREDIT ? 'ml-3' : '').'">'.encode($eOperation['description']).'</span></div></td>';
							$h .= '<td>'.encode($eOperation['thirdParty']['name'] ?? '').'</td>';
							$h .= '<td class="text-end t-highlight td-vertical-align-top">'.($eOperation['type'] === \journal\Operation::DEBIT ? \util\TextUi::money($eOperation['amount']) : '').'</td>';
							$h .= '<td class="text-end t-highlight td-vertical-align-top">'.($eOperation['type'] === \journal\Operation::CREDIT ? \util\TextUi::money($eOperation['amount']) : '').'</td>';
						$h .= '</tr>';
					}
				$h .= '</tbody>';
			$h .= '</table>';

		}

		$h .= '<h3 class="mt-2">'.\Asset::icon('2-circle').' ';
			if($eDeclaration->isCredit()) {
				$h .= s("Écritures comptables de remboursement");
			} else {
				$h .= s("Écritures comptables de paiement");
			}
		$h .='</h3>';

		if($eDeclaration->isPaid()) {
			if($eDeclaration->isCredit()) {
				$h .= '<div class="util-block-success">'.s("Vous avez enregistré que les écritures comptables de remboursement ont bien été créées.").'</div>';
			} else {
				$h .= '<div class="util-block-success">'.s("Vous avez enregistré que les écritures comptables de paiement ont bien été créées.").'</div>';
			}
		} else {
			if($eFinancialYear->isCashAccounting()) {
				$h .= \main\DesignUi::getCallout('info', s("Ces écritures comptables devront être créées <b>directement depuis l'opération bancaire</b>."));
			} else {
				$h .= \main\DesignUi::getCallout('info', s("Ces écritures comptables peuvent être créées immédiatement, puis vous pourrez créer les écritures de paiement directement depuis l'opération bancaire."));
			}
		}

		if($eDeclaration->isCredit()) {

			$h .= $this->getAssimilatedTaxesAdvice($eDeclaration);

			if((int)$eDeclaration['data'][8002] === 0 and (int)$eDeclaration['data'][8003] > 0) {

				$h .= '<p>'.s("Le crédit de TVA (compte <b>{account}</b>) d'un montant de <b>{amount}</b> sera automatiquement déduit de votre prochaine déclaration.", ['amount' => \util\TextUi::money($eDeclaration['data']['8003']), 'account' => \account\AccountSetting::VAT_CREDIT_CLASS]).'</p>';

			} else if((int)$eDeclaration['data'][8002] > 0 and (int)$eDeclaration['data'][8003] > 0) {

				$h .= '<p>'.s("Vous avez fait une demande de remboursement partiel d'un montant de <b>{value}</b>. À réception du remboursement, vous pourrez le comptabiliser en :", \util\TextUi::money($eDeclaration['data'][8002])).'</p>';

				$h .= '<ul>';

					$h .= '<li>'.s("débitant votre compte de banque <b>{value}</b>", \account\AccountSetting::BANK_ACCOUNT_CLASS).'</li>';
					$h .= '<li>'.s("créditant le compte <b>{value}</b>.", \account\AccountSetting::VAT_REIMBURSE_CLASS).'</li>';

				$h .= '</ul>';

				$h .= '<p>'.s("Le crédit de TVA (compte <b>{account}</b>) d'un montant de <b>{amount}</b> sera automatiquement déduit de votre prochaine déclaration.", ['amount' => \util\TextUi::money($eDeclaration['data']['8003']), 'account' => \account\AccountSetting::VAT_CREDIT_CLASS]).'</p>';

			} else if((int)$eDeclaration['data'][8002] > 0 and (int)$eDeclaration['data'][8003] === 0) {

				$h .= '<p>'.s("Vous avez fait une demande de remboursement total d'un montant de <b>{value}</b>. À réception du remboursement, vous pourrez le comptabiliser en :", \util\TextUi::money($eDeclaration['data'][8002])).'</p>';

				$h .= '<ul>';

					$h .= '<li>'.s("débitant votre compte de banque <b>{value}</b>", \account\AccountSetting::BANK_ACCOUNT_CLASS).'</li>';
					$h .= '<li>'.s("créditant le compte <b>{value}</b>.", \account\AccountSetting::VAT_REIMBURSE_CLASS).'</li>';

				$h .= '</ul>';

			}

		} else if($cOperation->offsetExists(\account\AccountSetting::VAT_DEBIT_CLASS)) {

			// Le total à payer porte la même case sur les trois formulaires, mais pas le même numéro
			// de ligne — et c'est par son numéro de ligne que l'utilisateur le lit
			$totalLine = match($eDeclaration['cerfa']) {
				\vat\Declaration::CA3 => s("ligne 32"),
				\vat\Declaration::CA12 => s("ligne 56"),
				\vat\Declaration::CA12A => s("ligne 41"),
			};

			$h .= '<p>';
				$h .= s("Le montant total à régler au <b>Trésor public</b> est indiqué <b>{line} (case 9992)</b> de votre déclaration : {value}.", ['line' => $totalLine, 'value' => '<b>'.\util\TextUi::money($eDeclaration['data']['9992']).'</b>']);
			$h .= '</p>';

			$h .= '<p>';
				$h .= s("Une fois le paiement effectué, vous pouvez saisir les écritures suivantes : ");
			$h .= '</p>';

			$h .= '<ul>';

				$h .= '<li>'.s("Pour la TVA nette due, débitez le compte <b>{vatAccount}</b> et créditez votre compte de banque <b>{bankAccount}</b>.", ['vatAccount' => \account\AccountSetting::VAT_DEBIT_CLASS, 'bankAccount' => \account\AccountSetting::BANK_ACCOUNT_CLASS]).'</li>';

			$h .= '</ul>';

			$h .= $this->getAssimilatedTaxesAdvice($eDeclaration);

		}

		if($eDeclaration->acceptPay()) {

			if($eDeclaration->isCredit()) {
				$h .= \main\DesignUi::getCallout('info', s("Confirmez que le remboursement a été comptabilisé pour clôturer votre déclaration de TVA."));
			} else {
				$h .= \main\DesignUi::getCallout('info', s("Confirmez que le paiement a été comptabilisé pour clôturer votre déclaration de TVA."));
			}

		}

		// Un livre-journal déséquilibré coûte bien plus cher à rattraper qu'une comptabilisation
		// remise à plus tard : on le dit ici, devant les écritures concernées, plutôt que de
		// laisser l'utilisateur le découvrir en cliquant
		if($operationsBalance !== 0.0) {

			$h .= \main\DesignUi::getAccentCard(
				'danger', NULL,
				s("Les écritures proposées ne sont pas équilibrées"),
				'<p>'.s("Leur solde s'écarte de {value} : les enregistrer déséquilibrerait votre livre-journal, {siteName} ne le fera donc pas.", \util\TextUi::money($operationsBalance, precision: 2)).'</p>'.
				'<p class="mb-0">'.s("C'est un défaut de notre côté, pas de votre déclaration : celle-ci reste juste et peut être déposée. Signalez-nous la période concernée, et enregistrez les écritures vous-même en attendant.").'</p>',
			);

		}

		// Le refus de VatLib::createOperations() dit avant le clic, ligne par ligne
		if($rateTaxUndeclared !== []) {

			$cerfaClass = $eDeclaration->getCerfaClass();

			$lines = '';
			foreach($rateTaxUndeclared as $field => $excess) {
				$lines .= '<li>'.s("En ligne {line}, votre comptabilité a {value} de TVA collectée de plus que la déclaration.", ['line' => $cerfaClass::RATE_TAX_FIELDS[$field], 'value' => \util\TextUi::money($excess, precision: 2)]).'</li>';
			}

			$h .= \main\DesignUi::getAccentCard(
				'danger', NULL,
				s("La TVA collectée de votre comptabilité dépasse celle de la déclaration"),
				'<ul>'.$lines.'</ul>'.
				'<p class="mb-0">'.s("Si c'est une erreur de saisie, corrigez l'écriture. Si vous avez facturé cette taxe, elle reste due et doit être déclarée sur la ligne du taux. Tant que ni l'un ni l'autre n'est fait, {siteName} ne crée pas les écritures.").'</p>',
			);

		}

		if($eDeclaration->acceptAccount()) {
			$h .= '<h3 class="mt-2">'.\Asset::icon('3-circle').' '.s("Exercice comptable").'</h3>';

			if($operationsBalance !== 0.0 or $rateTaxUndeclared !== [] or ($isLiquidatedByClosing and $cOperation->empty())) {
				$canCreate = FALSE;
			} else if($eFinancialYearOperations->empty()) {
				$h .= \main\DesignUi::getCallout('todo', s("Il n'y a pas d'exercice comptable qui puisse recevoir ces écritures. Créez-le, ou enregistrez vous-même les écritures dans le bon exercice."));
				$canCreate = FALSE;
			} else {
				$h .= '<p>'.s("L'exercice comptable dans lequel seront enregistrées ces écritures est l'<b>exercice {value}</b>.", \financialYear\FinancialYearUi::getYear($eFinancialYearOperations)).'</p>';
				$h .= '<p>'.s("Si cela ne correspond pas à ce que vous souhaitez faire, enregistrez plutôt les écritures vous-même, à l'aide des écritures suggérées ci-dessus.").'</p>';
				$canCreate = TRUE;
			}

			$h .= '<h3 class="mt-2">'.\Asset::icon('4-circle').' '.s("Comptabiliser la déclaration").'</h3>';

			$h .= '<p>'.s("En cliquant sur <b>Bien compris</b>, {siteName} ne fera rien.").'</p>';
			$h .= '<p>'.s("En cliquant sur <b>J'ai créé les écritures</b>, {siteName} enregistrera que votre déclaration, déjà déposée, est comptabilisée.").'</p>';
			$h .= '<p>'.s("En cliquant sur <b>Créer les écritures de l'étape {step1}</b>, {siteName} créera les écritures présentées à l'étape {step1} dans l'exercice indiqué à l'étape {step3}, et enregistrera que votre déclaration, déjà déposée, est comptabilisée.", ['step1' => \Asset::icon('1-circle'), 'step3' => \Asset::icon('3-circle')]).'</p>';

			$h .= '<div class="vat-timeline-action-lock">';
				$h .= '<p>'.\Asset::icon('lock-fill').' '.s("Pour être conforme au <link>BOI-BIC-DECLA-30-10-20-40 sur la traçabilité des modifications</link>, les écritures prises par cette déclaration ont été validées à son dépôt.", [
					'link' => '<a href="https://bofip.impots.gouv.fr/doctrine/BOI-BIC-DECLA-30-10-20-40#La_tracabilite_des_modifica_514" target="_blank">',
				]).'</p>';
			$h .= '</div>';

			if($eDeclaration->isCredit()) {
				$h .= \main\DesignUi::getCallout('info', s("Il vous restera ensuite à indiquer que le remboursement est comptabilisé."));
			} else {
				$h .= \main\DesignUi::getCallout('info', s("Il vous restera ensuite à indiquer que le paiement est comptabilisé."));
			}

		}

		$saveButton = '<div class="text-end">';

			$saveButton .= $form->button(s("Bien compris"), ['class' => 'btn btn-outline-primary', 'onclick' => 'Lime.Panel.closeLast()']).' ';

			if($eDeclaration->acceptAccount()) {

				$confirm = s("Confirmez-vous la comptabilisation de votre déclaration ?");

				$saveButton .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/vat/declaration:doUpdateAccountStatus', $eStructure).'" post-id="'.$eDeclaration['id'].'" class="btn btn-outline-primary" data-confirm="'.$confirm.'" data-waiter="'.s("Enregistrement en cours...").'">'.s("J'ai créé les écritures").'</a>';
				$saveButton .= ' ';

				$createButton = [
					'data-confirm' => $confirm,
				];
				if($canCreate === FALSE) {
					$createButton['class'] = 'btn btn-primary disabled';
					$createButton['disabled'] = 'disabled';
				}
				$saveButton .= $form->submit(s("Créer les écritures de l'étape {value}", \Asset::icon('1-circle')), $createButton);

			}

			if($eDeclaration->acceptPay()) {

				$saveButton .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/vat/declaration:doUpdatePaymentStatus', $eStructure).'" post-id="'.$eDeclaration['id'].'" post-status="'.Declaration::PAID.'" class="btn btn-secondary">';
					if($eDeclaration->isCredit()) {
						$saveButton .= s("Le remboursement a été comptabilisé");
					} else {
						$saveButton .= s("Le paiement a été comptabilisé");
					}
				$saveButton .= '</a>';

			}

		$saveButton .= '</div>';

		return new \Panel(
			id         : $panelId,
			title      : $title,
			dialogOpen : $dialogOpen,
			dialogClose: $form->close(),
			body       : $h,
			header     : '<h2>'.$title.'</h2>',
			footer     : $saveButton,
		);

	}

	/**
	 * Comment comptabiliser les taxes assimilées de la ligne 29 (CA3), 55 (3517-S) ou 40 (3517-AGR).
	 *
	 * Elles ne se traitent pas toutes pareil, et c'est ce que cet écran doit dire : la liquidation
	 * constate la seule taxe sur le chiffre d'affaires, dont l'écriture crédite le 44551 — il ne
	 * reste qu'à en enregistrer le paiement. Les autres ne sont constatées nulle part : les payer en
	 * débitant le 44551 laisserait ce compte débiteur du montant de la taxe, faute d'écriture
	 * l'ayant crédité.
	 */
	protected function getAssimilatedTaxesAdvice(Declaration $eDeclaration): string {

		[$field, $line] = match($eDeclaration['cerfa']) {
			\vat\Declaration::CA3 => ['9979', s("ligne 29")],
			\vat\Declaration::CA12 => ['55-number', s("ligne 55")],
			\vat\Declaration::CA12A => ['40-number', s("ligne 40")],
		};

		$total = round((float)($eDeclaration['data'][$field] ?? 0), 2);

		if($total <= 0) {
			return '';
		}

		$turnoverTax = round((float)($eDeclaration['data']['4220'] ?? 0), 2);
		$otherTaxes = round($total - $turnoverTax, 2);

		$h = '<p>'.s("Le montant des taxes assimilées à régler est indiqué <b>{line}</b> : <b>{amount}</b>.", [
			'line' => $line,
			'amount' => \util\TextUi::money($total),
		]).'</p>';

		$h .= '<ul>';

			if($turnoverTax > 0) {
				$h .= '<li>'.s("La taxe sur le chiffre d'affaires ({amount}) est déjà constatée par les écritures ci-dessus. Une fois le paiement visible sur votre compte bancaire, débitez le compte <b>{vatAccount}</b> et créditez votre compte de banque <b>{bankAccount}</b>.", [
					'amount' => \util\TextUi::money($turnoverTax),
					'vatAccount' => \account\AccountSetting::VAT_DEBIT_CLASS,
					'bankAccount' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
				]).'</li>';
			}

			if($otherTaxes > 0) {
				$h .= '<li>'.s("Les autres taxes assimilées ({amount}) ne sont pas comptabilisées par {siteName}. Constatez chacune d'elles en débitant son compte de charge, par exemple le <b>{chargeAccount}</b>, et en créditant le compte <b>{vatAccount}</b> ; enregistrez ensuite leur paiement en débitant le <b>{vatAccount}</b> et en créditant votre compte de banque <b>{bankAccount}</b>.", [
					'amount' => \util\TextUi::money($otherTaxes),
					'chargeAccount' => \account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS,
					'vatAccount' => \account\AccountSetting::VAT_DEBIT_CLASS,
					'bankAccount' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
				]).'</li>';
			}

		$h .= '</ul>';

		if($otherTaxes > 0) {
			$h .= \main\DesignUi::getCallout('info', s("Pensez à comptabiliser chaque taxe assimilée séparément."));
		}

		return $h;

	}

	public static function getTranslations(string|int $code, array $params = []): string {

		return match($code) {
			\account\AccountSetting::VAT_ASSET_CLASS => s("TVA déductible sur immobilisations"),
			\account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS => s("TVA déductible intracommunautaire"),
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => s("TVA déductible sur achats"),
			\account\AccountSetting::VAT_DEPOSIT_CLASS => s("Acompte de TVA"),
			\account\AccountSetting::VAT_REIMBURSE_CLASS => s("Remboursement de TVA"),
			\account\AccountSetting::PRODUCT_OTHER_CLASS => s("Arrondi déclaration de TVA"),
			\account\AccountSetting::CHARGES_OTHER_CLASS => s("Arrondi déclaration de TVA"),
			\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT => s("TVA collectée"),
			\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS => s("TVA due intracommunautaire"),
			\account\AccountSetting::VAT_CREDIT_CLASS => s("Crédit de TVA"),
			\account\AccountSetting::VAT_DEBIT_CLASS => s("TVA à décaisser"),
			\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS => s("TVA antérieurement déduite à reverser"),
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => s("TVA déduite sur facture non réglée"),
			\account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS => s("Taxe sur le chiffre d'affaires non récupérable"),
			'document' => s("Déclaration TVA du {from} au {to}", $params),
			'purchase-right' => s("TVA de la pièce {number} déduite au {date} avant son règlement", $params),
			'purchase-right-paid' => s("TVA de la pièce {number} déduite au {date}, réglée le {paymentDate}", $params),
			'tresor-public' => s("Trésor public"),
		};

	}

}

?>
