<?php
namespace plant;

class VarietyRatingUi {

	public function __construct() {

		\Asset::css('plant', 'varietyRating.css');
		\Asset::js('plant', 'varietyRating.js');

	}

	/**
	 * L'affiche des variétés préférées, sous les onglets de la bibliothèque, faite comme celle
	 * des calendriers des fermes (`CommunityHomeUi::getStart()`) : un texte et l'ardoise de la
	 * campagne d'avis.
	 */
	public static function getStart(int $votes): string {

		$h = '<p>'.s("Une ferme note les variétés qu'elle cultive sur ses propres critères, et sur ceux que les autres fermes retiennent le plus pour la même espèce.").'</p>';

		$h .= '<div class="util-block-info">';
			$h .= s("Donnez votre avis sur les variétés que vous cultivez. Vos notes rejoignent celles des autres producteurs et productrices.");
		$h .= '</div>';

		return \main\DesignUi::getStartPoster(
			title: s("Les variétés préférées de la communauté"),
			word: s("variétés préférées"),
			content: $h,
			slate: [
				'title' => s("La campagne d'avis"),
				'subtitle' => s("Toutes les fermes"),
				'rows' => [
					[s("Votes reçus"), \util\TextUi::number($votes)],
					[s("Objectif"), \util\TextUi::number(PlantSetting::CAMPAIGN_VOTES_GOAL)],
				],
			]
		);

	}

	public function display(\structure\Structure $eStructure, \Collection $cPlant, Plant $ePlantSelected): string {

		if($cPlant->empty()) {
			return $this->getEmpty($eStructure);
		}

		$cPlantShown = $ePlantSelected->notEmpty() ?
			new \Collection([$ePlantSelected]) :
			$cPlant;

		$h = $this->getTools($eStructure, $cPlant, $ePlantSelected);

		// util-table porte le châssis : la surface blanche, les filets, le survol et
		// les gouttières. Les colonnes se déclarent ici, les rangs les héritent en
		// subgrid.
		$h .= '<div id="variety-rating" class="util-table util-table-bordered util-table-hover">';

			foreach($cPlantShown as $ePlantShown) {
				$h .= $this->getPlant($ePlantShown);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le choix de l'espèce, posé juste au-dessus de la liste qu'il filtre : le titre
	 * de la page en est séparé par les onglets, l'affiche et la frise de la campagne,
	 * et un contrôle qui agit sur une liste se pose contre elle.
	 *
	 * Le filtre vit dans l'url et non dans le navigateur : après une écriture, la
	 * page rechargée montre la même liste, et le lien se partage.
	 *
	 * Un sélecteur plutôt que des jetons : une structure cultive couramment
	 * cinquante espèces, qui ne tiennent pas sur une ligne d'options.
	 */
	private function getTools(\structure\Structure $eStructure, \Collection $cPlant, Plant $ePlantSelected): string {

		if($cPlant->empty()) {
			return '';
		}

		$form = new \util\FormUi();

		$values = [];

		foreach($cPlant as $ePlant) {
			$values[$ePlant['id']] = $ePlant['name'].' ('.$ePlant['cVariety']->count().')';
		}

		$h = '<div class="variety-rating-tools">';

			$h .= $form->inputGroup(
				$form->addon(s("Espèce")).
				$form->select('plant', $values, $ePlantSelected, [
					'placeholder' => s("Toutes les espèces"),
					// L'URL de base est portée ici : le JS n'a plus qu'à y accrocher
					// l'espèce choisie, sans rien savoir de la route.
					'data-url' => \structure\StructureUi::urlIntelligenceVarietyRating($eStructure),
					'onchange' => 'VarietyRating.changePlant(this)',
				])
			);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une espèce et ses variétés, rangées de la plus employée à la moins employée.
	 *
	 * Au-delà des premières, les lignes sont servies mais repliées : une structure
	 * qui cultive quarante-quatre variétés de tomate n'a pas d'avis sur les
	 * quarante-quatre, et les déplier ne vaut pas un aller-retour au serveur, toute
	 * la liste tenant déjà dans la seule requête de l'écran.
	 */
	private function getPlant(Plant $ePlant): string {

		$cVariety = $ePlant['cVariety'];

		// La bande est dans le groupe et non à côté : quand la dernière variété d'une
		// espèce est ignorée, l'intertitre s'en va avec elle, sans que le serveur ait à
		// dire lequel des deux retirer.
		$h = '<div id="variety-plant-'.$ePlant['id'].'" class="variety-plant">';

			$h .= '<div class="util-table-title variety-line-plant">';
				$h .= PlantUi::getVignette($ePlant, '2rem');
				$h .= '<span class="variety-line-plant-name">'.encode($ePlant['name']).'</span>';
			$h .= '</div>';

			$position = 0;

			foreach($cVariety as $eVariety) {
				$h .= $this->getLine($ePlant, $eVariety, ($position++ >= PlantSetting::RATING_VARIETIES));
			}

			$rest = $cVariety->count() - PlantSetting::RATING_VARIETIES;

			if($rest > 0) {

				$h .= '<div class="util-table-full variety-line-more">';
					$h .= '<a data-action="variety-rating-more" data-plant="'.$ePlant['id'].'">';
						$h .= p("Afficher la variété suivante", "Afficher les {value} variétés suivantes", $rest);
					$h .= '</a>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/** Une variété repliée : son nom, et sa note globale. */
	public function getLine(Plant $ePlant, Variety $eVariety, bool $isRest = FALSE): string {

		$h = '<div id="variety-line-'.$eVariety['id'].'" class="util-table-row variety-line'.($isRest ? ' variety-line-rest' : '').'" data-structure="'.\structure\Structure::getConnected()['id'].'" data-variety="'.$eVariety['id'].'">';

			// La ligne entière ouvre le tiroir : le chevron et le nom n'ont donc pas de
			// geste propre, ils disent seulement où cliquer. Le chevron pivote quand le
			// tiroir est là — l'état se lit sur le document, il n'est pas tenu en double.
			$h .= '<span class="variety-line-toggle">'.\Asset::icon('chevron-right').'</span>';

			$h .= '<span class="variety-line-name">';
				$h .= encode($eVariety['name']);
			$h .= '</span>';

			// Ce que la structure a déjà fait de la variété, en clair sur la ligne :
			// noter demande de se souvenir, et cette phrase est le souvenir.
			$h .= '<div class="variety-line-usage">'.$this->getUsageHeadline($eVariety['usage']).'</div>';

			$h .= $this->getOverall($eVariety);

		$h .= '</div>';

		return $h;

	}

	/**
	 * La note globale posée sur la ligne repliée : elle se donne sans rien ouvrir,
	 * et le clic ouvre le tiroir avec la valeur déjà écrite.
	 *
	 * Rendue seule après un enregistrement, où la note a pu changer dans le tiroir.
	 *
	 * Le tiroir ouvert, les étoiles cèdent la place à la croix qui le referme : la
	 * note se donne alors dans le tiroir, à côté des critères, et deux contrôles pour
	 * la même note à quelques centimètres l'un de l'autre feraient hésiter. Les deux
	 * sont servis, c'est le CSS qui montre l'un ou l'autre — l'état vit sur le
	 * document, la ligne n'a pas à repartir du serveur pour changer de contrôle.
	 */
	public function getOverall(Variety $eVariety): string {

		$h = '<div class="variety-line-rating">';

			// Cinq étoiles vides sur une variété jamais ouverte, répétées sur trois cents
			// lignes, ne disent rien et couvrent la liste. Elles n'apparaissent qu'une fois
			// qu'on s'est prononcé — vides comprises, si l'avis ne porte que des critères.
			//
			// Un groupe de radios par variété, la liste en portant des centaines : le nom
			// est indexé comme un champ répété, mais le JS ne poste que `ratingOverall`.
			//
			// Sans croix « sans avis » : la note s'écrit dans la foulée du clic, et un avis
			// se retire depuis le tiroir, où l'on voit ce qu'on retire.
			if($eVariety['ratingStatus'] === Variety::RATED) {
				$h .= '<div class="variety-line-stars">';
					$h .= \main\DesignUi::getRatingField(new \util\FormUi(), 'ratingOverall['.$eVariety['id'].']', $eVariety['ratingOverall'], small: TRUE);
				$h .= '</div>';
			}

			$h .= '<a class="variety-line-close" data-action="variety-rating-close">'.\Asset::icon('x-lg').'</a>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le détail d'une variété, ouvert sous sa ligne.
	 *
	 * Deux colonnes sur grand écran : les notes d'un côté, ce qui décrit la variété
	 * de l'autre, pour que le tiroir tienne dans une hauteur d'écran et ne repousse
	 * pas la liste hors de vue.
	 */
	public function getDrawer(\structure\Structure $eStructure, Variety $eVariety, \Collection $cPlantCriterion, \Collection $cPlantCriterionCompletion, \Collection $cPlantTag): string {

		// Intitulés au-dessus des champs : le tiroir tient dans une demi-largeur, et
		// une question de deux lignes posée à gauche d'une case y mange le tiers de la
		// place que le champ réclame.
		$form = new \util\FormUi(['columns' => 1]);

		$h = '<div id="variety-drawer-'.$eVariety['id'].'" class="util-table-full variety-drawer">';

			$h .= $form->openAjax('/plant/varietyRating:doRate');

				// La structure ouvre la base où la variété se lit, avant que POST('id') ne la résolve.
				$h .= $form->hidden('structure', $eVariety['structure']);
				$h .= $form->hidden('id', $eVariety);

				$h .= $this->getUsage($eVariety['usage']);

				$h .= \main\DesignUi::getCallout('info', s("Tous les champs sont facultatifs, ne remplissez que ceux pour lesquels vous avez réellement un avis."));

				$h .= '<div class="variety-drawer-columns">';

					$h .= '<div>';
						$h .= $this->getCriteria($form, $eVariety, $cPlantCriterion, $cPlantCriterionCompletion);
					$h .= '</div>';

					$h .= '<div>';
						$h .= $this->getTags($form, $cPlantTag, $eVariety['tags']);
						$h .= $this->getSeedWeight($form, $eVariety);
						$h .= $form->dynamicGroups($eVariety, ['ratingComment']);
					$h .= '</div>';

				$h .= '</div>';

				$h .= '<div class="variety-rating-actions">';

					$h .= $form->submit(s("Enregistrer la note"), ['data-waiter' => s("Enregistrement...")]);

					$h .= $this->getSecondary($eVariety);

				$h .= '</div>';

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le geste opposé à l'enregistrement, un seul des deux à la fois.
	 *
	 * Qui s'est prononcé peut retirer son avis ; qui ne s'est pas prononcé peut
	 * retirer la variété de sa liste. Proposer les deux ensemble ferait passer pour
	 * équivalents un retrait d'avis et un retrait de variété, alors qu'ignorer une
	 * variété notée jetterait la note avec elle.
	 *
	 * Ignorer est sans retour depuis cet écran, la variété n'y étant plus affichée :
	 * d'où la confirmation, qui le dit avant plutôt qu'après.
	 */
	private function getSecondary(Variety $eVariety): string {

		if($eVariety['ratingStatus'] === Variety::RATED) {

			$body = ['structure' => \structure\Structure::getConnected()['id'], 'id' => $eVariety['id'], 'ratingOverall' => '', 'ratingComment' => ''];

			$h = '<a data-ajax="/plant/varietyRating:doDeleteRating" '.attrAjaxBody($body).' class="btn btn-outline-primary" data-confirm="'.s("Supprimer votre avis sur cette variété ?").'">';
				$h .= s("Supprimer mon avis");
			$h .= '</a>';

			return $h;

		}

		$body = ['structure' => \structure\Structure::getConnected()['id'], 'id' => $eVariety['id'], 'ratingStatus' => Variety::SKIPPED];

		$h = '<a data-ajax="/plant/varietyRating:doSkip" '.attrAjaxBody($body).' class="btn btn-outline-primary" data-confirm="'.s("Cette variété ne vous sera plus proposée dans cette liste. Continuer ?").'">';
			$h .= s("Ignorer cette variété");
		$h .= '</a>';

		return $h;

	}

	/**
	 * Les critères d'une variété, puis sa note globale.
	 *
	 * Sous une ligne de l'évaluation qui suit la clôture, plusieurs variétés se notent dans un même formulaire : les
	 * notes s'y indexent par variété (`value[<variété>][<critère>]`, que `buildIndex()` relit), et la note globale
	 * reste sur la ligne.
	 */
	private function getCriteria(\util\FormUi $form, Variety $eVariety, \Collection $cPlantCriterion, \Collection $cPlantCriterionCompletion, bool $byVariety = FALSE): string {

		$cVarietyRating = $eVariety['cVarietyRating'];
		$name = $byVariety ? 'value['.$eVariety['id'].']' : 'value';

		$h = '<div class="variety-rating-criteria">';

			// Critères propres à la plante, puis ceux de la communauté, puis la note
			// globale, qui reste transverse et n'est donc pas un critère.
			//
			// Chaque groupe porte son intitulé : les deux se notent de la même façon,
			// et rien d'autre ne dirait lesquels viennent de soi.
			if($cPlantCriterion->notEmpty()) {
				$h .= '<div class="variety-rating-criteria-title">'.s("Vos critères").'</div>';
			}

			foreach($cPlantCriterion as $ePlantCriterion) {

				$eVarietyRating = $cVarietyRating[$ePlantCriterion['id']] ?? NULL;

				// Nom indexé par critère : c'est ce que buildIndex() attend pour valider
				// chaque note contre le schéma.
				$h .= $this->getCriterion($form, $name.'['.$ePlantCriterion['id'].']', $ePlantCriterion['name'], $eVarietyRating['value'] ?? NULL);

			}

			if($cPlantCriterionCompletion->notEmpty()) {

				// Le filet ne sépare que de quelque chose : sans critère propre au-dessus,
				// il tomberait sous la frise d'usage et découperait le tiroir au hasard.
				$separatorCommunity = $cPlantCriterion->notEmpty() ? ' is-separated' : '';

				$h .= '<div class="variety-rating-criteria-title'.$separatorCommunity.'">'.s("Les critères préférés de la communauté").'</div>';

				foreach($cPlantCriterionCompletion as $ePlantCriterion) {

					$eVarietyRating = $cVarietyRating[$ePlantCriterion['id']] ?? NULL;

					$h .= $this->getCriterion($form, $name.'['.$ePlantCriterion['id'].']', $ePlantCriterion['name'], $eVarietyRating['value'] ?? NULL);

				}

			}

			if($byVariety === FALSE) {

				// Le séparateur ne se justifie que s'il y a des critères au-dessus.
				$separator = ($cPlantCriterion->notEmpty() or $cPlantCriterionCompletion->notEmpty()) ? 'variety-rating-criterion-overall' : '';

				$h .= $this->getCriterion($form, 'ratingOverall', '<b>'.VarietyUi::p('ratingOverall')->label.'</b>', $eVariety['ratingOverall'], $separator);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le poids de mille graines, demandé au passage.
	 *
	 * Pas sur les espèces plantées à partir d'un bulbe ou d'un tubercule : le
	 * produit leur réserve déjà « Nombre de plants pour 1 kg ».
	 */
	private function getSeedWeight(\util\FormUi $form, Variety $eVariety): string {

		if(in_array($eVariety['plant']['fqn'], PlantSetting::RATING_NO_SEED_WEIGHT, TRUE)) {
			return '';
		}

		// La mention « Adapté pour les graines » du describer distingue le champ de
		// son voisin « Nombre de plants pour 1 kg », qui n'est pas sur ce formulaire.
		return $form->dynamicGroup($eVariety, 'weightSeed1000', function(\PropertyDescriber $d) {
			$d->after = NULL;
		});

	}

	/**
	 * Les tags qui décrivent la variété, à cocher parmi ceux que la plante accepte.
	 *
	 * Rien du tout quand la plante n'en accepte aucun : la moitié du référentiel est
	 * dans ce cas, ses variétés n'étant décrites que par leur nom de cultivar, et un
	 * bloc vide n'apprendrait rien.
	 *
	 * Le champ porte le nom de la propriété, crochets compris — `tags[]` — parce que
	 * plusieurs valeurs remontent ensemble : c'est ce que build() attend pour valider
	 * la colonne contre le schéma, via le callback `tags.check` de l'élément.
	 */
	private function getTags(\util\FormUi $form, \Collection $cPlantTag, array $tags): string {

		if($cPlantTag->empty()) {
			return '';
		}

		$values = [];

		foreach($cPlantTag as $ePlantTag) {
			$values[$ePlantTag['id']] = encode($ePlantTag['name']);
		}

		return $form->group(
			s("Quels sont le ou les mots qui décrivent le mieux cette variété ?"),
			$form->checkboxes('tags[]', $values, $tags, [
				// Trois colonnes plutôt que la colonne unique par défaut : une plante en
				// accepte jusqu'à quinze, et le composant repasse seul à deux sous 575 px.
				'columns' => 3,
				// Pas de « tout cocher » : décrire une variété, c'est choisir, et l'inverse
				// de choisir n'a pas de sens ici.
				'all' => FALSE,
			])
		);

	}

	/**
	 * Ce que les cultures passées disent de la variété, pour noter en connaissance
	 * de cause plutôt que de mémoire.
	 */
	private function getUsage(array $usage): string {

		if($usage['cultivations'] === 0) {
			return '';
		}

		$h = '<div class="variety-rating-usage">';

			$h .= '<div class="variety-rating-usage-headline">'.$this->getUsageHeadline($usage).'</div>';

			foreach($usage['steps'] as $step) {
				$h .= $this->getUsageStep($step);
			}

			$h .= $this->getUsageMonths();

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que la structure a cultivé de cette variété, en une phrase.
	 *
	 * Écrite une seule fois pour la ligne et pour le tiroir : deux formulations du
	 * même relevé finiraient par annoncer deux chiffres différents au même endroit.
	 */
	private function getUsageHeadline(array $usage): string {

		if($usage['cultivations'] === 0) {
			return '';
		}

		$seasons = $usage['seasons'];

		$h = p("Cultivée {value} fois", "Cultivée {value} fois", $usage['cultivations']);

		if($seasons !== []) {

			$h .= ' · ';

			if(count($seasons) === 1) {
				$h .= s("{value}", $seasons[0]);
			} else {
				$h .= s("{first} à {last}", [
					'first' => $seasons[0],
					'last' => $seasons[count($seasons) - 1],
				]);
			}

		}

		return $h;

	}

	/**
	 * Une action posée sur la frise de l'année : chaque semaine est teintée selon
	 * la fréquence à laquelle l'action y a réellement eu lieu.
	 */
	private function getUsageStep(array $step): string {

		$h = '<div class="variety-rating-timeline-row">';

			$h .= '<span class="variety-rating-timeline-label">'.encode($step['label']).'</span>';

			$h .= '<span class="variety-rating-timeline-track">';

				foreach($step['weeks'] as $intensity) {

					$style = ($intensity > 0) ? ' style="background-color: '.$step['color'].'; opacity: '.$intensity.';"' : '';

					$h .= '<span class="variety-rating-timeline-week"'.$style.'></span>';

				}

			$h .= '</span>';

		$h .= '</div>';

		return $h;

	}

	private function getUsageMonths(): string {

		$h = '<div class="variety-rating-timeline-row">';

			$h .= '<span class="variety-rating-timeline-label"></span>';

			$h .= '<span class="variety-rating-timeline-months">';
				for($month = 1; $month <= 12; $month++) {
					$h .= '<span>'.mb_strtoupper(mb_substr(\util\DateUi::getMonthName($month), 0, 1)).'</span>';
				}
			$h .= '</span>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'évaluation des variétés des séries qu'on vient de clôturer, qui prend la place du panneau de clôture : la
	 * liste de Variétés préférées par espèce, chaque note s'enregistrant à l'envoi du panneau. Les étoiles posées sur
	 * une variété ouvrent sous sa ligne les critères du tiroir. Une note à actualiser arrive préremplie, avec le mois
	 * où elle a été donnée.
	 *
	 * Sans accord au partage, l'interrupteur des paramètres se pose au-dessus de la liste, qui reste désactivée tant
	 * qu'il est éteint : une note rejoint les moyennes de la communauté.
	 */
	public function getRateAfterClose(\structure\Structure $eStructure, \Collection $cSeries, \Collection $cPlant): \Panel {

		$consent = ($eStructure['consentData'] === TRUE);
		$varieties = $cPlant->sum(fn(Plant $ePlant) => $ePlant['cVariety']->count());

		$form = new \util\FormUi();

		$h = $form->hidden('structure', $eStructure);

		if($consent === FALSE) {

			$h .= '<div class="util-block-info">';
				$h .= \Asset::icon('people-fill', ['class' => 'util-block-icon']);
				$h .= s("Vos évaluations rejoignent celles des producteurs et productrices qui utilisent {siteName}, si vous acceptez de partager vos données.");
				$h .= '<div class="variety-rate-consent">';
					$h .= $form->switch('consentData', 0, ['valueOn' => 1, 'valueOff' => 0, 'onchange' => 'VarietyRating.consent(input)']);
					$h .= ' '.s("Contribuer aux fonctionnalités communautaires et participer à l'amélioration de Ouvretaferme");
				$h .= '</div>';
			$h .= '</div>';

		}

		$h .= '<fieldset id="variety-rate" class="variety-rate"'.($consent ? '' : ' disabled="disabled"').'>';

			$h .= '<div class="util-table variety-rate-table">';

				foreach($cPlant as $ePlant) {

					$h .= '<div class="variety-plant">';

						$h .= '<div class="util-table-title variety-line-plant">';
							$h .= PlantUi::getVignette($ePlant, '2rem');
							$h .= '<span class="variety-line-plant-name">'.encode($ePlant['name']).'</span>';
						$h .= '</div>';

						$position = 0;

						foreach($ePlant['cVariety'] as $eVariety) {
							$h .= $this->getRateLine($form, $ePlant, $eVariety, ($position++ >= PlantSetting::RATING_VARIETIES));
						}

						$rest = $ePlant['cVariety']->count() - PlantSetting::RATING_VARIETIES;

						if($rest > 0) {

							$h .= '<div class="util-table-full variety-line-more">';
								$h .= '<a data-action="variety-rating-more">';
									$h .= p("Afficher la variété suivante", "Afficher les {value} variétés suivantes", $rest);
								$h .= '</a>';
							$h .= '</div>';

						}

					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</fieldset>';

		$footer = $form->submit(p("Enregistrer l'évaluation", "Enregistrer les évaluations", $varieties), ['id' => 'variety-rate-submit', 'disabled' => $consent ? NULL : 'disabled', 'data-waiter' => s("Enregistrement en cours...")]);
		$footer .= ' <a onclick="Lime.Panel.closeLast()" class="btn btn-outline-primary">'.s("Plus tard").'</a>';

		return new \Panel(
			id: 'panel-series-close',
			title: s("Évaluer vos variétés"),
			subTitle: ($cSeries->count() === 1) ?
				s("Vous avez clôturé la série {value}.", encode($cSeries->first()['name'])) :
				s("Vous avez clôturé {value} séries.", $cSeries->count()),
			dialogOpen: $form->openAjax('/plant/varietyRating:doRateCollection', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $footer
		);

	}

	/**
	 * Une variété à évaluer : son nom, ses étoiles, puis ce que la structure en a cultivé. Les critères de l'espèce
	 * suivent, fermés : les étoiles posées les ouvrent, et seule une variété ouverte poste ses critères
	 * (`ratingList[<variété>]`), une variété qu'on ne fait que noter gardant ceux qu'elle avait.
	 */
	private function getRateLine(\util\FormUi $form, Plant $ePlant, Variety $eVariety, bool $isRest): string {

		$h = '<div class="util-table-row variety-line'.($isRest ? ' variety-line-rest' : '').'" data-variety="'.$eVariety['id'].'">';

			$h .= $form->hidden('ids[]', $eVariety);

			$h .= '<div class="variety-line-name">';
				$h .= encode($eVariety['name']);
				if($eVariety['ratingStatus'] === Variety::RATED and $eVariety['ratedAt'] !== NULL) {
					$h .= '<div class="util-annotation">'.s("Évaluée en {value}", \util\DateUi::textual($eVariety['ratedAt'], \util\DateUi::MONTH_YEAR)).'</div>';
				}
			$h .= '</div>';

			$h .= '<div class="variety-line-stars">';
				$h .= \main\DesignUi::getRatingField($form, 'ratingOverall['.$eVariety['id'].']', ($eVariety['ratingStatus'] === Variety::RATED) ? $eVariety['ratingOverall'] : NULL, small: TRUE);
			$h .= '</div>';

			$h .= '<div class="variety-line-usage">'.$this->getUsageHeadline($eVariety['usage']).'</div>';

		$h .= '</div>';

		if($ePlant['cPlantCriterion']->notEmpty() or $ePlant['cPlantCriterionCompletion']->notEmpty()) {

			$h .= '<fieldset id="variety-rate-criteria-'.$eVariety['id'].'" class="util-table-full variety-rate-criteria" disabled="disabled">';
				$h .= $form->hidden('ratingList['.$eVariety['id'].']', 1);
				$h .= $this->getCriteria($form, $eVariety, $ePlant['cPlantCriterion'], $ePlant['cPlantCriterionCompletion'], byVariety: TRUE);
			$h .= '</fieldset>';

		}

		return $h;

	}

	/**
	 * La structure n'utilise aucune variété de légume : il n'y a rien à noter, et la
	 * féliciter d'avoir tout noté serait doublement faux.
	 */
	private function getEmpty(\structure\Structure $eStructure): string {

		return \main\DesignUi::getBlockEmpty(
			s("Aucune variété à noter"),
			s("Les variétés se notent à partir de ce que vous cultivez : affectez des variétés à vos séries, et elles apparaîtront ici."),
			'<a href="'.\structure\StructureUi::urlCultivationSeries($eStructure).'" class="btn btn-primary">'.s("Voir mes séries").'</a>'
		);

	}

	/**
	 * Un critère noté en étoiles, dans le tiroir.
	 *
	 * La croix du champ ramène le critère à « sans avis » : elle poste une valeur
	 * vide, que `build()` rend NULL sur la note globale et que `buildFromInput()`
	 * écarte sur un critère, comme un critère qu'on n'a jamais touché.
	 */
	private function getCriterion(\util\FormUi $form, string $name, string $label, ?int $value, string $class = ''): string {

		$h = '<div class="variety-rating-criterion '.$class.'">';
			$h .= '<span class="variety-rating-criterion-label">'.$label.'</span>';
			$h .= \main\DesignUi::getRatingField($form, $name, $value, clearable: TRUE);
		$h .= '</div>';

		return $h;

	}

}
?>
