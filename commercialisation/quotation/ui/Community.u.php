<?php
namespace quotation;

class CommunityUi {

	public function __construct() {

		\Asset::css('quotation', 'quotation.css');
		\Asset::js('quotation', 'community.js');

	}

	public static function getSectionName(\structure\Structure $eStructureCommunity): string {
		return s("Relevés de prix {of}", ['of' => \structure\StructureUi::getText($eStructureCommunity, 'of')]);
	}

	/**
	 * L'écran d'un groupe qui a éteint ses relevés de prix.
	 *
	 * ⚠️ La page se rend au lieu de rendre une 404 : rien n'a été supprimé, rien n'est secret, et
	 * celui qui arrive par un favori est un membre légitime. Un refus qui décrit mal ce qui s'est
	 * passé se lit comme une panne, et le membre qui voyait l'écran hier écrit à son administrateur.
	 *
	 * ⚠️ Le texte énonce un état du groupe que l'écran ne peut pas montrer autrement — c'est le cas
	 * légitime du bloc explicatif, pas une interface qui s'explique elle-même.
	 *
	 * ⚠️ Le lien vers le réglage n'apparaît qu'à qui peut l'actionner, et c'est un second chemin
	 * pour celui qui arrive ici par erreur, pas le chemin principal : le réglage vit dans le
	 * paramétrage du groupe, puisque l'éteindre fait disparaître cette page-ci de la navigation.
	 */
	public function getDisabled(\structure\Structure $eStructureCommunity): string {

		$buttons = '';

		if($eStructureCommunity->canManage()) {
			// `&tab=` : le bouton n'a qu'un but, il doit arriver sur l'onglet qui porte
			// l'interrupteur et non sur celui que ce lecteur avait ouvert la fois d'avant.
			$buttons = '<a href="'.\structure\StructureUi::urlStructureGeneral($eStructureCommunity).'&tab=structure-features" class="btn btn-primary">'.s("Activer les relevés de prix").'</a>';
		}

		$h = \main\DesignUi::getBlockEmpty(
			s("{this} ne tient pas de relevés de prix", ['this' => mb_ucfirst(\structure\StructureUi::getText($eStructureCommunity, 'this'))]),
			s("Ses administrateurs ne les ont pas activés."),
			$buttons,
			cta: ($buttons !== '')
		);

		return $h;

	}

	/**
	 * La tête des relevés d'un groupe, dans la bande de l'écran : leur nom, et le geste de l'onglet
	 * ouvert, qui porte sur toute la liste que l'onglet montre.
	 */
	public function getTitle(\structure\Structure $eStructureCommunity, string $create = ''): string {
		return \main\DesignUi::getPageHeader(self::getSectionName($eStructureCommunity), create: $create);
	}

	/**
	 * Les onglets des relevés d'un groupe, pour ses administrateurs, dans l'ordre de la planche :
	 * l'entrée est le tableau de bord des collectes. Ils se posent dans la bande de l'écran
	 * (`CommunityTemplate::$mainTabs`). Un membre n'a que les collectes, et une seule entrée ne fait
	 * pas une rangée d'onglets.
	 *
	 * ⚠️ Des routes et non `Lime.Tab` : chaque onglet ne prépare que ce qu'il affiche. Un
	 * enregistrement recharge l'onglet où il a eu lieu.
	 */
	public function getTabs(\structure\Structure $eStructureCommunity, string $selected, bool $manage): string {

		if($manage === FALSE) {
			return '';
		}

		$h = $this->getTab($eStructureCommunity, 'respondents', s("Collectes"), $selected === 'respondents');
		$h .= $this->getTab($eStructureCommunity, 'quotations', s("Cotations"), $selected === 'quotations');
		$h .= $this->getTab($eStructureCommunity, 'settings', s("Réglages"), in_array($selected, ['settings', 'sectors'], TRUE));
		$h .= $this->getTab($eStructureCommunity, 'mails', s("E-mails"), $selected === 'mails');

		return $h;

	}

	private function getTab(\structure\Structure $eStructureCommunity, string $tab, string $label, bool $selected): string {

		return '<a href="'.self::urlTab($eStructureCommunity, $tab).'" class="tab-item'.($selected ? ' selected' : '').'">'.$label.'</a>';

	}

	public static function url(\structure\Structure $eStructureCommunity): string {
		return \structure\StructureUi::urlCommunity($eStructureCommunity).'/releves-de-prix';
	}

	public static function urlTab(\structure\Structure $eStructureCommunity, string $tab): string {

		return self::url($eStructureCommunity).match($tab) {
			'respondents' => '',
			'quotations' => '/cotations',
			'settings' => '/reglages',
			'sectors' => '/reglages/filieres',
			'mails' => '/e-mails',
		};

	}

	/**
	 * Les réglages des relevés de prix, sous les boutons Général et Filières, à la forme du paramétrage
	 * d'une boutique (`ShopUi::update()`). Chaque bouton est un lien vers sa route et non un `Lime.Tab` : comme les
	 * onglets, chacun ne prépare que ce qu'il affiche.
	 */
	public function getSettings(\structure\Structure $eStructureCommunity, string $selected, string $content): string {

		$h = '<div class="tabs tabs-v" id="quotation-settings">';

			$h .= '<div class="tabs-item tabs-item-sticky">';
				$h .= $this->getTab($eStructureCommunity, 'settings', s("Général"), $selected === 'settings');
				$h .= $this->getTab($eStructureCommunity, 'sectors', s("Filières"), $selected === 'sectors');
			$h .= '</div>';

			$h .= '<div class="tab-panel util-block selected" data-tab="'.$selected.'">';
				$h .= $content;
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * ⚠️ L'interrupteur n'est pas ici : il vit dans le paramétrage du groupe, parce que l'éteindre
	 * fait disparaître cet écran. Ne restent que les deux réglages qui disent comment la
	 * mercuriale se comporte une fois allumée.
	 */
	public function getSettingsForm(\structure\Structure $eStructureCommunity, \structure\Community $eCommunity): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/quotation/community:doUpdateSettings', ['id' => 'quotation-settings-fields', 'onrender' => 'QuotationCommunity.watch(this)']);

			$h .= $form->hidden('id', $eStructureCommunity['id']);

			// quotationTrimHigh et quotationRatioLow ne sont pas de la liste : leurs jumelles
			// rendent les deux champs d'un seul groupe, une part écartée n'ayant pas de sens
			// sans celle d'en face.
			$h .= $form->dynamicGroups($eCommunity, ['quotationHelp', 'quotationResponseMinimum', 'quotationMinimum', 'quotationRegion', 'quotationTrimLow', 'quotationRatioHigh', 'quotationOutside'], [
				'quotationRegion' => function(\PropertyDescriber $d) use($eStructureCommunity) {
					$d->values = QuotationSetting::getRegions();
					$d->after = \util\FormUi::info(s("Si vous choisissez une région, vous pourrez aussi télécharger le relevé {of} complété des autres fermes de cette région, et comparer les prix {of} à ceux des régions.", ['of' => \structure\StructureUi::getText($eStructureCommunity, 'of')]));
				},
				'quotationTrimLow' => function(\PropertyDescriber $d) {
					$d->after = \util\FormUi::info(s("Aux deux extrêmes de chaque cotation, avant la moyenne et la fourchette. Réglage de Ouvretaferme : {value} % de chaque côté.", QuotationSetting::TRIM_SHARE_LOW));
				},
				'quotationRatioHigh' => function(\PropertyDescriber $d) {

					$d->wrapper = 'quotationRatioHigh quotationRatioLow';

					$rangeHigh = \structure\CommunityUi::getNumberRange('quotationRatioHigh');
					$rangeLow = \structure\CommunityUi::getNumberRange('quotationRatioLow');

					$d->field = fn(\util\FormUi $form, \structure\Community $e) => CommunityUi::getRatioField($form, 'quotationRatioHigh', $e['quotationRatioHigh'], $rangeHigh, 'quotationRatioLow', $e['quotationRatioLow'], $rangeLow);

					$d->after = \util\FormUi::info(s("Ce filtre passe avant l'écrêtage. Il n'attrape que les fautes de saisie ; un prix simplement haut reste. Décochée, la case retire les deux champs."));
				},
			]);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return $h;

	}

	/**
	 * Les deux facteurs qui écartent les prix très éloignés de la moyenne, et la case qui les allume,
	 * pour le réseau comme pour une collecte.
	 *
	 * La case ne porte aucune colonne : c'est la nullité de la paire qui dit si le filtre est allumé,
	 * et la case la pose des deux côtés à la fois. Décochée, elle vide les deux champs plutôt que de
	 * les désactiver, un contrôle grisé qui garde une valeur laissant croire qu'elle s'applique
	 * encore. Les champs sont repliés dès le rendu et non par le script : sinon ils paraissent le
	 * temps que la page s'anime, sur un filtre éteint.
	 */
	public static function getRatioField(\util\FormUi $form, string $nameHigh, ?float $high, array $rangeHigh, string $nameLow, ?float $low, array $rangeLow): string {

		return $form->checkbox('quotationRatio', '1', [
				'checked' => ($high !== NULL),
				'callbackLabel' => fn($input) => $input.' '.s("Les écarter aussi"),
				'onclick' => 'QuotationCommunity.toggleRatio(this)',
			]).
			'<div class="flex-align-center flex-wrap mt-1'.(($high === NULL) ? ' hide' : '').'" id="quotation-ratio-fields">'.
				$form->inputGroup(
					$form->addon(s("au-dessus de")).
					$form->number($nameHigh, $high, $rangeHigh + ['data-default' => QuotationSetting::RATIO_HIGH]).
					$form->unit(s("× la moyenne"))
				).
				$form->inputGroup(
					$form->addon(s("en dessous de")).
					$form->number($nameLow, $low, $rangeLow + ['data-default' => QuotationSetting::RATIO_LOW]).
					$form->unit(s("÷ la moyenne"))
				).
			'</div>';

	}

	/**
	 * Ce que les réglages en cours de saisie écartent, avant enregistrement.
	 *
	 * Hors du formulaire : rien ne s'y saisit, et posé au-dessus du bouton il se lirait
	 * comme une partie de ce qu'on enregistre.
	 */
	public function getPreview(array $preview, bool $withinRetention, string $date): string {

		$h = '<div id="quotation-preview" class="util-card mt-1">';

			$h .= '<div class="util-card-title">'.s("Ce que ces réglages écartent aujourd'hui").'</div>';

			if($withinRetention === FALSE) {

				// Le détail par structure est purgé au bout de quelques jours : sans lui, il n'y a
				// pas de série à refiltrer. Le dire vaut mieux qu'un tableau vide, qui se lirait
				// comme « ces réglages n'écartent rien ».
				$h .= '<div class="util-empty">'.s("Le relevé du {date} est trop ancien pour tester ces réglages, car le détail par ferme n'est gardé que quelques jours.", ['date' => \util\DateUi::numeric($date, \util\DateUi::DATE)]).'</div>';

			} else if($preview === []) {

				$h .= '<div class="util-empty">'.s("Aucun prix publié ne change avec ces réglages.").'</div>';

			} else {

				// La portée, et pas une explication de l'écran : le calcul s'applique aux quatre
				// couples circuit × mode, la carte n'en montre qu'un, et sans cette ligne un réseau
				// prend soixante lignes pour la totalité de ce qu'il déplace.
				$h .= '<p class="color-muted">'.s("Sur la vente directe, tous modes de production confondus. Le réglage s'applique aussi aux prix professionnels et au détail par mode, qui ne sont pas listés ici.").'</p>';

				// Une colonne vide sur toute sa hauteur n'est pas une information : le ratio écarte
				// des fermes, les déciles déplacent le prix sans en écarter aucune, et le cas
				// courant est qu'aucune ligne ne la remplisse. Le tiret ne sert qu'à distinguer les
				// lignes entre elles quand les deux filtres se mêlent.
				$dropped = FALSE;

				foreach($preview as $row) {
					$dropped = ($dropped or $row['dropped'] > 0);
				}

				$shown = array_slice($preview, 0, self::PREVIEW_ROWS);

				$h .= '<div class="util-table util-table-even util-table-stack util-table-stack-compact quotation-preview'.($dropped ? '' : ' quotation-preview-without-dropped').'">';

					$h .= '<div class="util-table-head hide-sm-down">';
						$h .= '<div>'.s("Cotation").'</div>';
						$h .= '<div class="text-end">'.s("Fermes").'</div>';
						if($dropped) {
							$h .= '<div class="text-end">'.s("Fermes écartées").'</div>';
						}
						$h .= '<div class="text-end">'.s("Moyenne").'</div>';
						$h .= '<div class="text-end">'.s("Avant").'</div>';
						$h .= '<div class="text-end">'.s("Après").'</div>';
					$h .= '</div>';

					foreach($shown as $row) {
						$h .= $this->getPreviewRow($row, $dropped);
					}

					$h .= $this->getPreviewRest($preview, $shown);

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nombre de lignes montrées avant de résumer le reste.
	 *
	 * Quinze parce que le tableau tient alors dans une hauteur d'écran, et parce que la
	 * liste est triée par écart décroissant : ce que le plafond coupe est toujours le
	 * moins important. Sans lui, un réglage de déciles rend soixante lignes et
	 * dix mille pixels sur un téléphone, pour une carte qu'on lit et qu'on quitte.
	 */
	const PREVIEW_ROWS = 15;

	/**
	 * Ce que le plafond laisse dehors, borné par le plus gros écart restant.
	 *
	 * Pas de lien « voir tout » : la liste complète n'a pas de destination, et l'offrir
	 * derrière un geste serait la direction que l'arbitrage a écartée.
	 */
	private function getPreviewRest(array $preview, array $shown): string {

		$rest = array_slice($preview, count($shown));

		if($rest === []) {
			return '';
		}

		$widest = 0.0;

		foreach($rest as $row) {
			$widest = max($widest, abs($row['after'] - $row['before']));
		}

		return '<div class="util-table-full color-muted">'.s("Et {count} autres cotations, la plus forte à {value} d'écart.", ['count' => count($rest), 'value' => \util\TextUi::money($widest, precision: 2)]).'</div>';

	}

	private function getPreviewRow(array $row, bool $dropped): string {

		$eQuotation = $row['eQuotation'];
		// Le nom entier et non l'abrégé : « par p. » ne se lit pas, là où « TTC / p. » se lit
		// parce que la barre oblique porte déjà le sens.
		$unit = $eQuotation['unit']['singular'];
		$gap = $row['after'] - $row['before'];

		$h = '<div class="util-table-row">';

			$h .= '<div>'.encode($eQuotation['name']).' <span class="color-muted">'.s("par {value}", encode($unit)).'</span></div>';

			$h .= '<div class="text-end" data-label="'.s("Fermes").'">'.$row['structures'].'</div>';

			if($dropped) {

				// Un compte et non les prix eux-mêmes : l'administrateur du groupe voit la liste
				// des fermes qui contribuent, et un prix écarté sur un petit groupe se rattache
				// trop facilement à l'une d'elles.
				$h .= '<div class="text-end" data-label="'.s("Fermes écartées").'">';
					$h .= ($row['dropped'] === 0) ? \util\TextUi::none() : $row['dropped'];
				$h .= '</div>';

			}

			$h .= '<div class="text-end" data-label="'.s("Moyenne").'">'.\util\TextUi::money($row['mean'], precision: 2).'</div>';

			$h .= '<div class="text-end" data-label="'.s("Avant").'">'.\util\TextUi::money($row['before'], precision: 2).'</div>';

			$h .= '<div class="text-end" data-label="'.s("Après").'">';
				$h .= '<b>'.\util\TextUi::money($row['after'], precision: 2).'</b> ';
				$h .= ChartUi::getGapChip($gap, (($gap > 0) ? '+' : '-').\util\TextUi::money(abs($gap), precision: 2));
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le geste de l'onglet des cotations, dans la bande. Sans filière active, une cotation n'aurait
	 * aucune filière où se ranger : l'état vide du panneau mène aux filières à sa place. Le panneau
	 * s'ouvre sur la filière affichée.
	 */
	public function getQuotationsCreate(\structure\Structure $eStructureCommunity, Sector $eSector): string {

		if($eSector->empty()) {
			return '';
		}

		return '<a href="/quotation/community:createQuotation?id='.$eStructureCommunity['id'].'&sector='.$eSector['id'].'" class="btn btn-secondary">'.s("Ajouter une cotation").'</a>';

	}

	/**
	 * Le filtre de l'onglet des cotations, en tête de l'écran : la filière affichée, et la liste des
	 * filières actives avec leurs cotations actives. Le compte porte un identifiant, que
	 * l'interrupteur d'une cotation met à jour.
	 */
	public function getQuotationsFilter(\structure\Structure $eStructureCommunity, Sector $eSector, \Collection $cSectorEnabled, array $sectorQuotationsActive): string {

		if($eSector->empty()) {
			return '';
		}

		$chipOptions = [];

		foreach($cSectorEnabled as $eSectorEnabled) {
			$chipOptions[] = [
				self::urlTab($eStructureCommunity, 'quotations').'?sector='.$eSectorEnabled['id'],
				SectorUi::getLabel($eSectorEnabled).' '.$this->getQuotationsCounter($eSectorEnabled, $sectorQuotationsActive[$eSectorEnabled['id']]),
				$eSectorEnabled->is($eSector)
			];
		}

		return \main\DesignUi::getFilter(s("Filière"), '<div>'.\main\DesignUi::getChipDropdown(SectorUi::getLabel($eSector), $chipOptions, TRUE).'</div>', inline: TRUE);

	}

	public function getQuotationsCounter(Sector $eSector, int $quotations): string {
		return \main\DesignUi::getCounter($quotations, attributes: ['id' => 'quotation-sector-count-'.$eSector['id']]);
	}

	/**
	 * Les cotations de la filière affichée, rangées par espèce comme dans la mercuriale, chacune avec
	 * la vignette de son espèce (`TableUi::getVignette()`), une cotation sans espèce sous son propre
	 * nom, à sa place alphabétique (`SuggestionLib::sortByPlant()`). Le filtre au-dessus nomme la filière :
	 * le tableau ne la répète pas.
	 */
	public function getQuotations(\structure\Structure $eStructureCommunity, \Collection $cQuotation, \Collection $cSectorEnabled): string {

		if($cSectorEnabled->empty()) {
			return $this->getQuotationEmpty($eStructureCommunity);
		}

		if($cQuotation->empty()) {
			// Sans bouton : « Ajouter une cotation » est déjà dans la bande, sur cette filière.
			return \main\DesignUi::getBlockEmpty(s("Aucune cotation dans cette filière"));
		}

		$h = '<div class="util-table util-table-even util-table-sticky util-table-stack util-table-stack-compact util-list-cards util-table-plain util-table-middle quotation-community-quotations" data-batch="#batch-quotation-community">';

			$h .= '<div class="util-table-head">';
				$h .= $this->getSelectAll('quotation-community-batch-all', 'QuotationCatalog.toggleSelection(this)');
				$h .= '<div>'.s("Cotation").'</div>';
				$h .= '<div>'.QuotationUi::p('seasonMonths')->label.'</div>';
				$h .= '<div class="text-center">'.s("Active").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cQuotation as $eQuotation) {
				$h .= $this->getQuotationRow($eStructureCommunity, $eQuotation);
			}

		$h .= '</div>';

		$h .= $this->getQuotationsBatch($eStructureCommunity);

		return $h;

	}

	/**
	 * Toute cotation de l'onglet accepte une saison, hors d'une filière désactivée, et seule une cotation du
	 * réseau se supprime, comme dans le menu de sa ligne : chaque geste de la barre ne poste que les cases qui
	 * portent son test.
	 */
	private function getQuotationSelect(Quotation $eQuotation): string {

		$tests = [];

		if($eQuotation['locked'] === FALSE) {
			$tests[] = 'accept-season';
		}

		if($eQuotation['community']->notEmpty()) {
			$tests[] = 'accept-delete';
		}

		$h = '<div class="flex-align-center">';
			$h .= \main\DesignUi::getCheckbox('label', new \util\FormUi()->inputCheckbox('batch[]', $eQuotation['id'], [
				'class' => 'util-checkbox-select',
				'oninput' => 'QuotationCatalog.changeSelection()',
				'data-batch' => implode(' ', $tests),
			]));
		$h .= '</div>';

		return $h;

	}

	/**
	 * « Supprimer » ne se montre que si la sélection compte une cotation du réseau, avec le nombre de celles qui
	 * partiront quand elle en mêle d'autres.
	 */
	private function getQuotationsBatch(\structure\Structure $eStructureCommunity): string {

		$menu = '<a data-ajax="/quotation/community:updateSeasonCollection?id='.$eStructureCommunity['id'].'" data-ajax-method="get" data-batch-test="accept-season" data-batch-contains="get" data-batch-not-contains="hide" class="batch-item">';
			$menu .= \Asset::icon('calendar3');
			$menu .= '<span>'.s("Modifier la saison").'</span>';
		$menu .= '</a>';

		$confirm = s("Les cotations {of} parmi la sélection ne seront plus proposées aux fermes {of}. Leurs prix déjà déclarés sont conservés. Confirmez-vous ?", ['of' => \structure\StructureUi::getText($eStructureCommunity, 'of')]);

		$danger = '<a data-ajax="/quotation/community:doDeleteQuotationCollection" post-id="'.$eStructureCommunity['id'].'" data-batch-test="accept-delete" data-batch-contains="post" data-batch-not-contains="hide" data-confirm="'.encode($confirm).'" class="batch-item">';
			$danger .= \Asset::icon('trash');
			$danger .= '<span>'.s("Supprimer").' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-delete', 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']).'</span>';
		$danger .= '</a>';

		return \util\BatchUi::group('batch-quotation-community', $menu, $danger, title: s("Pour les cotations sélectionnées"), hide: 'QuotationCatalog.hideSelection()');

	}

	private function getQuotationRow(\structure\Structure $eStructureCommunity, Quotation $eQuotation): string {

		$h = '<div class="util-table-row" id="quotation-exclusion-'.$eQuotation['id'].'">';

			$h .= $this->getQuotationSelect($eQuotation);

			$name = '<div>';
				$name .= encode($eQuotation['name']);
				$name .= ' <span class="quotation-table-unit">'.s("par {unit}", ['unit' => encode($eQuotation['unit']['singular'])]).'</span>';
				if($eQuotation['community']->notEmpty()) {
					$name .= ' <span class="badge">'.s("Réseau").'</span>';
				}
			$name .= '</div>';

			$h .= TableUi::getVignette($eQuotation, $name);

			$h .= '<div data-label="'.QuotationUi::p('seasonMonths')->label.'">';
				$h .= $this->getSeason($eQuotation);
				if($eQuotation['seasonOwn']) {
					$h .= ' <span class="badge">'.s("Réseau").'</span>';
				}
			$h .= '</div>';

			$h .= '<div class="text-center" data-label="'.s("Active").'">'.$this->getQuotationSwitch($eStructureCommunity, $eQuotation).'</div>';

			// Une cotation de base ne se règle que pour le réseau, et seulement sa saison, hors d'une filière
			// qu'il a désactivée, comme son interrupteur.
			$h .= '<div class="util-table-stack-action text-end">';
				if($eQuotation['community']->notEmpty()) {
					$items = '<a href="/quotation/quotation:update?id='.$eQuotation['id'].'" class="dropdown-item">'.s("Modifier la cotation").'</a>';
					$items .= '<div class="dropdown-divider"></div>';
					$items .= '<a data-ajax="/quotation/community:doDeleteQuotation" post-id="'.$eStructureCommunity['id'].'" post-quotation="'.$eQuotation['id'].'" class="dropdown-item" data-confirm="'.encode(s("Cette cotation ne sera plus proposée aux fermes {of}. Leurs prix déjà déclarés sont conservés. Confirmez-vous ?", ['of' => \structure\StructureUi::getText($eStructureCommunity, 'of')])).'">'.s("Supprimer la cotation").'</a>';
					$h .= \main\DesignUi::getGear($items, $this->getQuotationLabel($eQuotation));
				} else if($eQuotation['locked'] === FALSE) {
					$items = '<a href="/quotation/community:updateSeason?id='.$eStructureCommunity['id'].'&quotation='.$eQuotation['id'].'" class="dropdown-item">'.s("Modifier la cotation").'</a>';
					$h .= \main\DesignUi::getGear($items, $this->getQuotationLabel($eQuotation));
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'interrupteur qui active la cotation pour le réseau. Son geste ne remplace que lui, seul à changer dans la ligne.
	 */
	public function getQuotationSwitch(\structure\Structure $eStructureCommunity, Quotation $eQuotation): string {

		$attributes = [
			'data-ajax' => '/quotation/community:doUpdateExclusion',
			'post-id' => $eStructureCommunity['id'],
			'post-quotation' => $eQuotation['id'],
			'post-active' => $eQuotation['excluded'] ? 1 : 0,
		];

		if($eQuotation['locked']) {
			$attributes['disabled'] = TRUE;
		}

		return \util\TextUi::switch($attributes, $eQuotation['excluded'] === FALSE);

	}

	/**
	 * Le nom de la cotation et son unité en texte seul, pour le titre de la roue et le sous-titre du
	 * panneau : le gris de `quotation-table-unit` ne se lit pas sur le fond sombre du menu.
	 */
	private function getQuotationLabel(Quotation $eQuotation): string {
		return encode($eQuotation['name']).' '.s("par {unit}", ['unit' => encode($eQuotation['unit']['singular'])]);
	}

	/**
	 * La saison en mots : « Toute l'année », « Juin », « Juin à novembre », « Septembre à mars ».
	 */
	private function getSeason(Quotation $eQuotation): string {

		if(count($eQuotation['seasonMonths']) === 12) {
			return s("Toute l'année");
		}

		$ranges = array_map(fn(array $range) => ($range[0] === $range[1]) ?
			\util\DateUi::getMonthName($range[0]) :
			s("{from} à {to}", ['from' => \util\DateUi::getMonthName($range[0]), 'to' => \util\DateUi::getMonthName($range[1])]), $eQuotation->getSeasonRanges());

		return ucfirst(implode(', ', $ranges));

	}

	public function createQuotation(\structure\Structure $eStructureCommunity, \Collection $cUnit, \Collection $cSectorEnabled, Sector $eSector): \Panel {

		return new \Panel(
			id: 'panel-quotation-community-quotation-create',
			title: s("Ajouter une cotation"),
			body: $this->getQuotationForm($eStructureCommunity, $cUnit, $cSectorEnabled, $eSector)
		);

	}

	/**
	 * Le formulaire d'ajout, monté sur le describer.
	 *
	 * dynamicGroups() pose le `data-wrapper` de chaque propriété : sans lui, un fail
	 * de build() ne trouve pas son champ et se perd. Les libellés et le rendu vivent
	 * une seule fois, dans QuotationUi.
	 */
	private function getQuotationForm(\structure\Structure $eStructureCommunity, \Collection $cUnit, \Collection $cSectorEnabled, Sector $eSector): string {

		$form = new \util\FormUi();

		$units = [];

		foreach($cUnit as $eUnit) {
			$units[$eUnit['id']] = $eUnit['singular'];
		}

		$sectors = [];

		// Le nom brut, comme les unités juste au-dessus : `FormUi::select()` encode déjà
		// chaque option, et `getLabel()` rendrait l'apostrophe en entité.
		foreach($cSectorEnabled as $eSectorEnabled) {
			$sectors[$eSectorEnabled['id']] = $eSectorEnabled['name'];
		}

		$eQuotation = new Quotation(['community' => $eStructureCommunity, 'sector' => $eSector, 'plant' => new \reference\Plant(), 'seasonMonths' => range(1, 12), 'unitValues' => $units, 'sectorValues' => $sectors]);

		$h = $form->openAjax('/quotation/community:doCreateQuotation');

			$h .= $form->hidden('id', $eStructureCommunity['id']);

			$h .= $form->dynamicGroups($eQuotation, ['name', 'plant', 'unit', 'sector', 'seasonMonths']);

			$h .= $form->group(content: $form->submit(s("Ajouter la cotation")));

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le panneau de modification d'une cotation du groupe, monté sur le describer comme celui
	 * d'ajout : le nom, l'espèce et la saison. L'unité et la filière restent celles de l'ajout, une
	 * autre unité faisant une autre cotation (décidé le 2026-11-22).
	 */
	public function updateQuotation(Quotation $eQuotation): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/quotation/quotation:doUpdate');

			$h .= $form->hidden('id', $eQuotation);

			$h .= $form->dynamicGroups($eQuotation, ['name', 'plant', 'seasonMonths']);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return $this->getQuotationPanel($eQuotation, $h);

	}

	/**
	 * Le même panneau sur une cotation de la mercuriale générale : son nom et son espèce se lisent, et le
	 * réseau n'y règle que la saison qu'elle a pour lui. Le champ montre celle qu'elle a aujourd'hui pour le
	 * réseau, et en cocher les mois de la mercuriale générale lui rend sa saison.
	 */
	public function updateSeason(\structure\Structure $eStructureCommunity, Quotation $eQuotation): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/quotation/community:doUpdateSeason');

			$h .= $form->hidden('id', $eStructureCommunity);
			$h .= $form->hidden('quotation', $eQuotation);

			$h .= $form->group(QuotationUi::p('name')->label, $form->fake($eQuotation['name']));

			if($eQuotation['plant']->notEmpty()) {
				$h .= $form->group(QuotationUi::p('plant')->label, $form->fake($eQuotation['plant']['name']));
			}

			$h .= $form->dynamicGroup($eQuotation, 'seasonMonths');

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return $this->getQuotationPanel($eQuotation, $h);

	}

	/**
	 * Le même panneau pour les cotations cochées, sans nom ni espèce. Les mois sont cochés quand elles ont
	 * toutes la même saison, aucun sinon.
	 */
	public function updateSeasonCollection(\structure\Structure $eStructureCommunity, \Collection $cQuotation, array $seasonMonths): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/quotation/community:doUpdateSeasonCollection');

			$h .= $form->hidden('id', $eStructureCommunity);

			foreach($cQuotation as $eQuotation) {
				$h .= $form->hidden('ids[]', $eQuotation);
			}

			$h .= $form->dynamicGroup(new Quotation(['seasonMonths' => $seasonMonths]), 'seasonMonths');

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-quotation-community-quotation-update',
			title: s("Modifier la saison"),
			subTitle: p("{value} cotation", "{value} cotations", $cQuotation->count()),
			body: $h
		);

	}

	private function getQuotationPanel(Quotation $eQuotation, string $body): \Panel {

		return new \Panel(
			id: 'panel-quotation-community-quotation-update',
			title: s("Modifier la cotation"),
			subTitle: $this->getQuotationLabel($eQuotation),
			body: $body
		);

	}

	private function getQuotationEmpty(\structure\Structure $eStructureCommunity): string {

		return \main\DesignUi::getBlockEmpty(
			s("Aucune filière n'est active"),
			s("Une cotation se range dans une filière. Réactivez une filière ou créez-en une pour ajouter des cotations."),
			'<a href="'.self::urlTab($eStructureCommunity, 'sectors').'" class="btn btn-primary">'.s("Voir les filières").'</a>'
		);

	}

	/**
	 * Le geste de l'onglet des collectes, dans la bande. Sans collecte en cours, l'état vide du
	 * panneau porte déjà l'ouverture, et elle ne se dit pas deux fois.
	 */
	public function getMembersCreate(\structure\Structure $eStructureCommunity, \Collection $cCollectOpen): string {

		if($cCollectOpen->empty()) {
			return '';
		}

		return new CollectUi()->getOpenButton($eStructureCommunity, 'btn-secondary');

	}

	/**
	 * Les fermes d'une collecte se lisent sur la page de cette collecte, et nulle part ailleurs :
	 * rien ne se saisit ni ne s'invite hors d'une collecte (décidé le 13/10/2026). Un réseau qui n'en
	 * a encore ouvert aucune n'a donc ici que le bloc qui l'y invite.
	 */
	public function getMembers(\structure\Structure $eStructureCommunity, \Collection $cCollectOpen, \Collection $cCollectClosed): string {

		if($cCollectOpen->empty() and $cCollectClosed->empty()) {
			return $this->getCollectEmpty($eStructureCommunity);
		}

		return new CollectUi()->getOpen($eStructureCommunity, $cCollectOpen, TRUE, withButton: FALSE).
			new CollectUi()->getClosed($eStructureCommunity, $cCollectClosed, TRUE);

	}

	/**
	 * Un réseau qui n'a encore jamais ouvert de collecte.
	 */
	private function getCollectEmpty(\structure\Structure $eStructureCommunity): string {

		return \main\DesignUi::getBlockEmpty(
			s("Aucune collecte pour le moment"),
			s("Ouvrez une collecte pour demander leurs prix aux fermes {of} jusqu'à la date de votre choix. Vous verrez ici qui a répondu.", ['of' => \structure\StructureUi::getText($eStructureCommunity, 'of')]),
			new CollectUi()->getOpenButton($eStructureCommunity, 'btn-primary'),
			attributes: ['class' => 'mb-2']
		);

	}

	/**
	 * Qui alimente les relevés du réseau, et qui reste à relancer, dans le périmètre de la collecte
	 * que le titre nomme.
	 *
	 * Deux populations dans un seul tableau, et c'est le sujet de l'écran : les fermes rattachées,
	 * qui saisissent depuis leur compte, et les réponses sans compte arrivées par les liens du
	 * réseau. Les distinguer en deux listes obligerait l'administrateur à faire la somme de tête à
	 * chaque coup d'oeil.
	 *
	 * La marque ne se pose que sur l'exception : une ferme rattachée est le cas ordinaire et n'en
	 * porte pas, une réponse sans compte en porte une.
	 */
	public function getRespondents(\structure\Structure $eStructureCommunity, \Collection $cMember, \Collection $cResponse, \Collection $cInvitationPending, Collect $eCollect, int $respondentsTotal, int $respondentsScoped): string {

		$invite = $eCollect->isOpen();

		// Les cases n'existent que s'il y a une rangée à cocher : « tout cocher » au-dessus de rangées qui
		// n'en ont aucune ne cocherait rien. Une rangée se coche pour lui écrire, ou pour l'exclure.
		$select = ($eCollect['messageTargets']['total'] > 0 or $eCollect['excludeTargets'] > 0);

		$actions = '';

		if($select) {
			$actions .= $this->getRespondentsSelectAnswer($eCollect['selectAnswers']);
		}

		// Le tableur porte les rangées du tableau : sans rangée, il n'a rien à donner.
		if($respondentsScoped > 0) {
			$actions .= '<a href="'.self::urlRespondentsSpreadsheet($eStructureCommunity, $eCollect).'" data-ajax-download class="btn btn-outline-primary">'.\Asset::icon('file-spreadsheet').' '.s("Télécharger").'</a>';
		}

		if($invite) {
			$actions .= new CollectUi()->getRespondentsActions($eStructureCommunity, $eCollect);
		}

		$h = \main\DesignUi::getTitle('h3', s("Fermes").' '.\main\DesignUi::getCounter($respondentsScoped), $actions !== '' ? '<div class="flex-buttons">'.$actions.'</div>' : '', 'mt-2');

		if($respondentsTotal === 0) {

			// L'invitation est dans le titre de la section, l'adresse dans la fiche de la collecte : le bloc les
			// explique sans les répéter.
			$h .= \main\DesignUi::getBlockEmpty(
				s("Aucune ferme n'a encore répondu"),
				$invite ? s("Envoyez l'adresse de la collecte aux fermes. Elles saisissent leurs prix sans avoir à créer de compte, et s'affichent ici dès qu'elles ont répondu.") : ''
			);

			return $h;

		}

		if($cMember->empty() and $cResponse->empty() and $cInvitationPending->empty() and $eCollect->hasExclusions()) {

			$h .= \main\DesignUi::getBlockEmpty(
				s("Toutes les fermes ont été exclues de cette collecte"),
				$invite ? s("Une ferme qui répond par l'adresse de la collecte apparait ici.") : ''
			);

			return $h;

		}

		if($cMember->empty() and $cResponse->empty() and $cInvitationPending->empty()) {

			$h .= \main\DesignUi::getBlockEmpty(
				s("Aucune ferme du réseau dans cette collecte"),
				s("Aucune ferme du réseau ne se trouve dans les sous-groupes ou les départements choisis. Les fermes qui répondent par l'adresse de la collecte s'afficheront ici.")
			);

			return $h;

		}

		$h .= '<div class="util-table util-table-even util-table-stack util-table-stack-compact util-list-cards quotation-respondents'.($select ? ' quotation-respondents-batch util-table-middle" data-batch="#batch-quotation-respondent' : '').'">';

			// La tête ne se cache au téléphone que sans cases. Avec des cases, elle reste, réduite à la case qui
			// coche tout (`util-table-stack-compact`), comme la liste des adhérents d'une AMAP.
			$h .= '<div class="util-table-head'.($select ? '' : ' hide-sm-down').'">';
				if($select) {
					$h .= $this->getSelectAll('quotation-respondents-batch-all', 'QuotationRespondent.toggleSelection(this)');
				}
				$h .= '<div>'.s("Ferme").'</div>';
				$h .= '<div>'.s("Département").'</div>';
				$h .= '<div>'.s("Réponse").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cInvitationPending as $eInvitation) {

				$h .= $this->getRespondentRow(
					'<span class="badge">'.s("Invitée le {value}", self::getInvitationLabel($eInvitation['createdAt'])).'</span>',
					$eInvitation['email'],
					NULL,
					$this->getRespondentAnswer($eCollect, $eInvitation),
					select: $select ? $this->getRespondentSelect($eInvitation) : ''
				);

			}

			foreach($cMember as $eStructureProducer) {

				$name = encode($eStructureProducer['name']);

				if($eStructureProducer['contributes'] === FALSE) {
					$name .= ' <span class="badge">'.($eStructureProducer['quotable'] ? s("Interrompue") : s("Aucune production à relever")).'</span>';
				}

				$h .= $this->getRespondentRow(
					$name,
					$eStructureProducer['legalEmail'],
					$eStructureProducer['department'],
					$this->getRespondentAnswer($eCollect, $eStructureProducer),
					select: $select ? $this->getRespondentSelect($eStructureProducer) : ''
				);

			}

			foreach($cResponse as $eResponse) {

				$name = encode($eResponse['name']).' <span class="badge">'.($eResponse['invitation']->notEmpty() ? s("Lien personnel") : s("Sans compte")).'</span>';

				// Le texte dit ce qui se passe et non « supprimer » : la ligne quitte
				// l'écran, les prix partent pour de bon, et les arrêtés déjà publiés ne
				// bougent pas. Trois promesses, trois vraies.
				$items = '<a data-ajax="/quotation/community:doDeleteResponse" post-id="'.$eStructureCommunity['id'].'" post-response="'.$eResponse['id'].'" class="dropdown-item" data-confirm="'.encode(s("Cette réponse ne comptera plus dans vos prochains relevés, et les prix qu'elle a saisis sont effacés. Les relevés déjà publiés ne changent pas. Confirmez-vous ?")).'">'.s("Supprimer la réponse").'</a>';

				$actions = \main\DesignUi::getGear($items, encode($eResponse['name']));

				$h .= $this->getRespondentRow(
					$name,
					$eResponse['email'],
					$eResponse['department'],
					$this->getRespondentAnswer($eCollect, $eResponse),
					$actions,
					$select ? $this->getRespondentSelect($eResponse) : ''
				);

			}

		$h .= '</div>';

		if($select) {
			$h .= $this->getRespondentsBatch($eStructureCommunity, $eCollect);
		}

		return $h;

	}

	/**
	 * La tête de la colonne des cases, dans la section Fermes d'une collecte comme dans l'onglet Cotations : la
	 * case qui coche tout, seule, pour que la piste garde la largeur d'une case.
	 */
	private function getSelectAll(string $id, string $toggle): string {

		$h = '<div class="flex-align-center">';
			$h .= \main\DesignUi::getCheckbox('label', new \util\FormUi()->inputCheckbox(NULL, '1', [
				'id' => $id,
				'class' => 'util-checkbox-select batch-all',
				'oninput' => $toggle
			]));
			// Au bureau, la case se lit en tête de la colonne des cases ; au téléphone, la tête ne garde
			// qu'elle, seule au-dessus des cartes, et le libellé dit ce qu'elle fait.
			$h .= '<label for="'.$id.'" class="hide-md-up">'.s("Tout sélectionner").'</label>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le menu qui coche les rangées d'une même réponse (`CommunityLib::fillSelectAnswers()`), comme
	 * celui de la tête des séries d'une intervention. Il se pose dans le titre de la section, devant le
	 * tableur, et non dans la tête du tableau, où il élargissait la piste des cases au détriment des
	 * colonnes (décidé le 2026-11-24). Un raccourci sans rangée se grise.
	 */
	private function getRespondentsSelectAnswer(array $targets): string {

		$h = '<a class="btn btn-outline-primary dropdown-toggle" data-dropdown="bottom-start">'.\Asset::icon('check2-square').'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.s("Cocher les fermes").'</div>';
			foreach([
				CommunityMail::MESSAGE_UNANSWERED => s("Sans réponse"),
				CommunityMail::MESSAGE_ANSWERED => s("Ayant répondu"),
			] as $answer => $label) {
				$h .= '<a '.attr('onclick', 'QuotationRespondent.selectAnswer("'.$answer.'")').' class="dropdown-item'.(($targets[$answer] === 0) ? ' disabled' : '').'">'.$label.' '.\main\DesignUi::getCounter($targets[$answer]).'</a>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * La cellule se pose même sans case : la grille place les cellules dans l'ordre, et le nom glisserait
	 * sinon dans la piste des cases. Au téléphone, `util-table-stack` retire une cellule vide de la rangée.
	 */
	private function getRespondentSelect(\Element $e): string {

		$h = '<div class="quotation-respondents-select flex-align-center">';

			// Une même case pour les deux gestes, sous la même clé : chacun ne poste que les cases qui
			// portent son test, un message ne partant qu'aux rangées qui ont une adresse.
			$key = $e['messageKey'] ?? $e['excludeKey'];

			if($key !== NULL) {

				$tests = [];

				if($e['messageKey'] !== NULL) {
					$tests[] = 'accept-message';
				}

				if($e['excludeKey'] !== NULL) {
					$tests[] = 'accept-exclude';
				}

				$attributes = [
					'class' => 'util-checkbox-select',
					'oninput' => 'QuotationRespondent.changeSelection()',
					'data-batch' => implode(' ', $tests),
				];

				if($e['selectAnswer'] !== NULL) {
					$attributes['data-answer'] = $e['selectAnswer'];
				}

				$h .= \main\DesignUi::getCheckbox('label', new \util\FormUi()->inputCheckbox('batch[]', $key, $attributes));

			}

		$h .= '</div>';

		return $h;

	}

	private function getRespondentsBatch(\structure\Structure $eStructureCommunity, Collect $eCollect): string {

		$menu = '<a data-ajax="/quotation/community:writeCollect?id='.$eStructureCommunity['id'].'&collect='.$eCollect['id'].'" data-ajax-method="get" data-batch-test="accept-message" data-batch-contains="get" data-batch-not-contains="hide" class="batch-item">';
			$menu .= \Asset::icon('chat-left-text');
			$menu .= '<span>'.s("Écrire un message").'</span>';
		$menu .= '</a>';

		$danger = NULL;

		if($eCollect['excludeTargets'] > 0) {

			$confirm = $eCollect->isFrozen() ?
				s("Les fermes sélectionnées ne seront plus comptées dans cette collecte, et ses prix seront recalculés sans les leurs. Leurs prix restent enregistrés chez elles. L'exclusion ne pourra pas être annulée. Confirmez-vous ?") :
				s("Les fermes sélectionnées ne seront plus attendues ni comptées dans cette collecte, et leurs prix n'entreront pas dans ses résultats. Leurs prix restent enregistrés chez elles. L'exclusion ne pourra pas être annulée. Confirmez-vous ?");

			$danger = '<a data-ajax="/quotation/community:doExcludeCollect" post-id="'.$eStructureCommunity['id'].'" post-collect="'.$eCollect['id'].'" data-batch-test="accept-exclude" data-batch-contains="post" data-confirm="'.encode($confirm).'" class="batch-item">';
				$danger .= \Asset::icon('person-x');
				$danger .= '<span>'.s("Exclure des relevés").'</span>';
			$danger .= '</a>';

		}

		return \util\BatchUi::group('batch-quotation-respondent', $menu, $danger, title: s("Pour les fermes sélectionnées"), hide: 'QuotationRespondent.hideSelection()');

	}

	/**
	 * Une invitation se date hors du plan de la collecte, qu'elle peut précéder de plusieurs mois :
	 * l'année en cours se tait, les autres s'écrivent, sinon deux invitations d'octobre ne se
	 * distinguent plus.
	 */
	private static function getInvitationLabel(string $date): string {

		$format = (substr($date, 0, 4) === (string)\Clock::year()) ? \util\DateUi::DAY_MONTH : \util\DateUi::DATE;

		return \util\DateUi::numeric($date, $format);

	}

	private function getRespondentRow(string $name, ?string $email, ?string $department, string $answer, string $actions = '', string $select = ''): string {

		$h = '<div class="util-table-row">';
			$h .= $select;
			$h .= '<div class="quotation-respondents-name">';
				$h .= $name;
				if($email !== NULL) {
					$h .= '<div class="quotation-respondents-email util-annotation">'.str_replace('@', '@<wbr>', encode($email)).'</div>';
				}
			$h .= '</div>';
			$h .= '<div class="quotation-respondents-department" data-label="'.s("Département").'">'.(($department === NULL) ? '' : encode($department)).'</div>';
			$h .= $answer;
			$h .= '<div class="quotation-respondents-actions util-table-stack-action text-end">'.$actions.'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Où en est cette ferme, en une colonne.
	 *
	 * Le mot est celui que la ferme a lu de son côté : le formulaire de saisie ne lui parle que
	 * d'envoi (`Response.u.php`, « Envoyer mes prix », « Vos prix sont envoyés »), et le réseau
	 * nomme le même fait du même mot. Il ne change pas avec l'état de la collecte : la clôture
	 * ferme la saisie, elle ne rend pas envoyé ce qui ne l'était pas.
	 *
	 * `unanswered` passe avant la date, et non l'inverse : une réponse dont les prix ont tous
	 * expiré ou ont été retirés garde la date de son dernier envoi, et l'indicateur du haut la
	 * compte parmi celles qu'on attend. La colonne dit donc ce que l'indicateur dit, sinon la
	 * page se contredit d'un bloc à l'autre.
	 *
	 * Une ferme sans réponse le dit d'abord, puisque c'est ce que compte l'indicateur du haut, puis,
	 * si elle a des prix, combien le relevé en reprend, qu'elle soit membre ou sans compte : ses
	 * prix ouverts y entrent sans qu'elle les confirme (`ReferenceLib::getDaily()`). Les dire non
	 * envoyés ferait croire qu'ils n'y entrent pas (décidé le 2026-11-11), et « à confirmer » ne
	 * disait pas qui confirme (décidé le 2026-11-12). Une réponse sans compte n'écrit ses prix
	 * qu'en les envoyant, dans une autre collecte ou avant celle-ci.
	 *
	 * Une ferme qui ne contribue pas n'a pas de réponse à donner : elle n'est ni répondante ni
	 * attendue, la cellule est sans objet (`TextUi::none()`), et c'est la marque posée sur son nom
	 * qui porte son état. Hors « même adresse que », c'est le seul cas où `unanswered` est faux
	 * sans qu'une réponse ait été envoyée.
	 */
	public function getRespondentAnswer(Collect $eCollect, \Element $e): string {

		$h = '<div class="quotation-respondents-answer">';

			if($e['sameEmailAs'] !== NULL) {

				$h .= '<span class="color-muted">'.s("même adresse que {value}", encode($e['sameEmailAs'])).'</span>';

			} else if($e['unanswered']) {

				$h .= '<span class="color-muted">'.(($e['pricesCollect'] > 0) ? p("sans réponse, {value} prix repris", "sans réponse, {value} prix repris", $e['pricesCollect']) : s("sans réponse")).'</span>';

			} else if($e['answeredAt'] !== NULL) {

				// La date d'une réponse automatique est presque toujours celle de la nuit dernière, et
				// ne dit rien.
				$h .= $e['answeredAutomatic'] ?
					s("Envoyée automatiquement") :
					s("Envoyée le {value}", CollectUi::getDateLabel($eCollect, $e['answeredAt']));

				if($e['pricesCollect'] > 0) {
					$h .= '<div class="util-helper">'.p("{value} prix", "{value} prix", $e['pricesCollect']).'</div>';
				}

			} else {

				$h .= \util\TextUi::none();

			}

		$h .= '</div>';

		return $h;

	}

	public static function urlRespondentsSpreadsheet(\structure\Structure $eStructureCommunity, Collect $eCollect): string {
		return CollectUi::url($eStructureCommunity, $eCollect).'/fermes/tableur';
	}

	/**
	 * Les fermes de la section en tableur, pour `\util\XlsxLib::build()`, qu'un réseau reprend hors
	 * du logiciel pour leur écrire : les rangées de `getRespondents()`, dans son ordre, et aucun prix,
	 * seulement combien chaque rangée en a.
	 *
	 * Une invitation n'a pas de nom, seulement une adresse : sa cellule Ferme reste vide. Une invitation
	 * portée par une autre rangée est déjà absente de `$cInvitationPending`, comme du tableau.
	 */
	public function getRespondentsXlsx(Collect $eCollect, \Collection $cMember, \Collection $cResponse, \Collection $cInvitationPending): array {

		$rows = [[
			s("Ferme"),
			s("E-mail"),
			s("Département"),
			s("Réponse"),
			s("Date d'envoi"),
			s("Nombre de prix"),
		]];

		foreach($cInvitationPending as $eInvitation) {
			$rows[] = [NULL, $eInvitation['email'], NULL, s("Invitée le {value}", self::getInvitationLabel($eInvitation['createdAt'])), NULL, 0];
		}

		foreach($cMember as $eStructureProducer) {
			$rows[] = $this->getRespondentXlsxRow($eCollect, $eStructureProducer['name'], $eStructureProducer['legalEmail'], $eStructureProducer['department'], $eStructureProducer);
		}

		foreach($cResponse as $eResponse) {
			$rows[] = $this->getRespondentXlsxRow($eCollect, $eResponse['name'], $eResponse['email'], $eResponse['department'], $eResponse);
		}

		return [
			s("Fermes") => ['rows' => $rows, 'columns' => [4 => \util\XlsxLib::DATE], 'bold' => [0]],
		];

	}

	/**
	 * La colonne Réponse de `getRespondentAnswer()`, sur ses branches, dans leur ordre et avec ses mots :
	 * un tableur se filtre sur une colonne, et une rangée « même adresse que » se distingue ainsi d'une
	 * rangée sans réponse, que la date vide ne sépare pas. La date n'est posée que sur une rangée qui a
	 * envoyé elle-même. Une réponse automatique garde la sienne, celle de la dernière nuit, que l'écran
	 * tait : vide, la colonne la lirait comme une rangée sans envoi et ne se trierait plus. Le nombre de
	 * prix reste vide là où l'écran dit la cellule sans objet, une ferme qui ne contribue pas.
	 */
	private function getRespondentXlsxRow(Collect $eCollect, string $name, ?string $email, ?string $department, \Element $e): array {

		$answer = NULL;
		$answeredAt = NULL;
		$prices = $e['pricesCollect'];

		if($e['sameEmailAs'] !== NULL) {
			$answer = s("même adresse que {value}", $e['sameEmailAs']);
		} else if($e['unanswered']) {
			$answer = s("sans réponse");
		} else if($e['answeredAt'] !== NULL) {
			$answer = $e['answeredAutomatic'] ?
				s("Envoyée automatiquement") :
				s("Envoyée le {value}", CollectUi::getDateLabel($eCollect, $e['answeredAt']));
			$answeredAt = substr($e['answeredAt'], 0, 10);
		} else {
			$prices = NULL;
		}

		return [$name, $email, $department, $answer, $answeredAt, $prices];

	}

}
?>
