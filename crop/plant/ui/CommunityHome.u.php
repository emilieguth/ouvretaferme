<?php
namespace plant;

class CommunityHomeUi {

	public function get(\structure\Structure $eStructure, array $home, array $filters, \Search $search): string {

		// L'implantation du filtre teinte la page comme celle d'une espèce, la plantation quand le filtre les montre toutes
		$h = '<div class="community-crop is-'.CommunityUi::getActionShown(['action' => $filters['actionHome']]).'">';

			// Les filtres bâtissent leurs liens par urlCropPlan(), qui ne connaît l'implantation et le tri de l'arrivée que sous leur nom d'adresse.
			$chips = new CommunityUi()->getFilters($eStructure, [
				'action' => $filters['actionHome'],
				'sort' => $filters['sortHome'],
				'actionHome' => NULL,
				'sortHome' => NULL,
			] + $filters, withActionAll: TRUE);

			$h .= $this->getTitle($eStructure, $home['month'], $filters, $chips);

			$h .= $this->getPlants($eStructure, $home, $filters, $search);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Sans le tableau de la nuit, `$structures` vaut 0 et sa rangée ne s'affiche pas : l'accueil dit alors que le décompte n'est pas disponible.
	 */
	public function getStart(int $plants, int $structures, string $buttons = '', string $below = ''): string {

		$rows = [
			[s("Espèces"), \util\TextUi::number($plants)],
		];

		if($structures > 0) {
			$rows[] = [s("Fermes"), \util\TextUi::number($structures)];
		}

		$h = '<p>'.s("Combien de temps entre la plantation et la première récolte ? Jusqu'à quand récolte-t-on une série implantée en juillet ? Quelles variétés les autres producteurs retiennent-ils pour chaque créneau ?").'</p>';
		$h .= '<p>'.s("Nous avons rassemblé ici <b>les plans de culture de centaines de fermes</b> qui utilisent {siteName} pour y répondre d'un coup d'œil.", ['b' => '<b class="util-mark">']).'</p>';

		return \main\DesignUi::getStartPoster(
			title: s("Le plan de culture de la communauté"),
			word: s("plan de culture"),
			content: $h,
			buttons: $buttons,
			below: $below,
			slate: [
				'title' => s("La bibliothèque"),
				'subtitle' => s("Plans de culture partagés"),
				'rows' => $rows,
			]
		);

	}

	private function getTitle(\structure\Structure $eStructure, ?int $month, array $filters, string $chips): string {

		$planting = s("implantent");
		$harvest = s("récoltent");
		$year = s("l'année");

		$isHarvest = ($filters['harvest'] === 1);

		// Les deux menus de la phrase sont des jetons posés dans le texte, qui gardent le défilement comme les filtres qui la suivent.
		$keepScroll = [NULL, ['data-ajax-keep-scroll']];

		$verb = \main\DesignUi::getChipDropdown($isHarvest ? $harvest : $planting, [
			[CommunityUi::urlHome($eStructure, ['harvest' => 0] + $filters), $planting, $isHarvest === FALSE, ...$keepScroll],
			[CommunityUi::urlHome($eStructure, ['harvest' => 1] + $filters), $harvest, $isHarvest, ...$keepScroll],
		], state: 'is-inline');

		$periods = [
			[CommunityUi::urlHome($eStructure, ['month' => NULL] + $filters), $year, $month === NULL, ...$keepScroll],
			NULL,
		];

		foreach(\util\DateUi::months() as $value => $name) {
			$periods[] = [CommunityUi::urlHome($eStructure, ['month' => $value] + $filters), $name, $month === $value, ...$keepScroll];
		}

		$period = \main\DesignUi::getChipDropdown(($month === NULL) ? $year : \util\DateUi::months()[$month], $periods, state: 'is-inline');

		// La phrase, titre du tableau, et les filtres partagent la ligne de gestes. Pas de recherche d'une espèce (décidé le 2026-12-16) : la liste suit l'ordre alphabétique.
		return '<div class="community-home-title">'.\main\DesignUi::getGesturesBar(
			$chips,
			start: s("Ce que les fermes {verb} sur {period}", ['verb' => $verb, 'period' => $period]),
			startHeading: 'h3'
		).'</div>';

	}

	private function getPlants(\structure\Structure $eStructure, array $home, array $filters, \Search $search): string {

		if($home['isAvailable'] === FALSE) {
			return \main\DesignUi::getBlockEmpty(s("Aucun décompte pour le moment"), s("Le décompte des fermes se refait chaque nuit, il n'est pas disponible pour le moment."), attributes: ['class' => 'mt-1']);
		}

		$month = $home['month'];
		$isHarvest = ($filters['harvest'] === 1);

		if($month === NULL) {
			$empty = $isHarvest ?
				s("Trop peu de fermes récoltent une même espèce pour en montrer une.") :
				s("Trop peu de fermes implantent une même espèce pour en montrer une.");
		} else {
			$empty = $isHarvest ?
				s("Trop peu de fermes récoltent une même espèce en {month} pour en montrer une.", ['month' => \util\DateUi::months()[$month]]) :
				s("Trop peu de fermes implantent une même espèce en {month} pour en montrer une.", ['month' => \util\DateUi::months()[$month]]);
		}

		$cPlant = $home['cPlant'];
		$cPlantClimate = $cPlant->find(fn($ePlant) => $ePlant['isFallback'] === FALSE);
		$cPlantFallback = $cPlant->find(fn($ePlant) => $ePlant['isFallback']);

		$h = '';

		// Sous un climat, son bloc garde son intertitre même vide : c'est lui qui dit sous quel climat on lit.
		if($home['climate'] !== NULL) {
			$h .= '<h4 class="mt-2">'.CommunityUi::getClimateFilterNames()[$home['climate']].'</h4>';
		}

		$h .= $cPlantClimate->notEmpty() ? $this->getTable($eStructure, $cPlantClimate, $month, $home['hasGreenhouse'], $home['structuresPeak'], $filters, $search) : \main\DesignUi::getBlockEmpty(s("Aucune espèce à montrer"), $empty, attributes: ['class' => 'mt-1']);

		if($cPlantFallback->notEmpty()) {
			$h .= '<h4 class="mt-2">'.s("Tous les climats").'</h4>';
			$h .= $this->getTable($eStructure, $cPlantFallback, $month, $home['hasGreenhouse'], $home['structuresPeak'], $filters, $search);
		}

		return $h;

	}

	/**
	 * Une ligne par espèce, sœur de la liste des variétés d'une espèce. Les barres d'une ligne sont à son
	 * échelle : on y lit la forme de l'année, pas le volume, que dit la colonne des fermes. La ligne ouvre l'espèce, et
	 * chaque mois de ses barres ouvre son calendrier sur ce mois, sous les filtres de l'accueil.
	 */
	private function getTable(\structure\Structure $eStructure, \Collection $cPlant, ?int $month, bool $hasGreenhouse, int $structuresPeak, array $filters, \Search $search): string {

		$isHarvest = ($filters['harvest'] === 1);

		// Une colonne qui ne départage plus rien sous un filtre se retire : la conduite quand une seule est choisie, la part sous abri sous un seul mode ou quand aucune espèce ne l'écrit.
		$hasAction = ($filters['actionHome'] === NULL);
		$hasGreenhouse = ($hasGreenhouse and $filters['mode'] === NULL);

		$monthsLabel = ($isHarvest ? s("Mois de récolte") : s("Mois d'implantation"));

		$h = '<div class="util-table util-table-bordered util-table-hover util-table-stack util-list-cards community-home-plants'.($isHarvest ? ' is-harvest' : '').($hasAction ? ' has-action' : '').($hasGreenhouse ? ' has-greenhouse' : '').' mt-1">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.$search->linkSort('name', s("Espèce")).'</div>';
				$h .= '<div>'.$search->linkSort('structures', s("Fermes"), SORT_DESC).'</div>';
				$h .= '<div>'.$monthsLabel.'</div>';
				if($hasAction) {
					$h .= '<div>'.s("Implantation").'</div>';
				}
				if($hasGreenhouse) {
					$h .= '<div class="text-end">'.s("Abri").'</div>';
				}
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cPlant as $ePlant) {

				// Le rang s'ouvre entier par le lien de ses fermes, et chaque mois de l'histogramme passe au-dessus pour ouvrir le
				// calendrier de l'espèce sur ce mois : un lien ne peut pas en contenir d'autres, le rang reste un div.
				$h .= '<div class="util-table-row util-table-row-open">';

					$h .= '<div>'.\main\DesignUi::getVignette('div', PlantUi::getVignette($ePlant, '2rem'), '<b class="util-list-subject">'.encode($ePlant['name']).'</b>', truncate: TRUE).'</div>';
					$h .= '<div class="text-end util-table-stack-action community-home-structures"><a href="'.CommunityMonthUi::urlPlant($eStructure, $ePlant, $filters).'">'.CommunityUi::getStructuresShare($ePlant['structures'], $structuresPeak).'</a></div>';

					// Au téléphone, l'histogramme reprend le nom de sa colonne, que la feuille imprime au-dessus de lui. Un mois
					// sans ferme n'a rien à ouvrir, et le clavier passe d'une espèce à l'autre par le lien du rang.
					$h .= '<div class="community-variety-months" data-label="'.encode($monthsLabel).'">';
						$h .= '<div class="util-bars community-variety-bars">';
							foreach($ePlant['bars'] as $value => $bar) {
								$class = ($value === $month) ? ' class="community-month-selected"' : '';
								$h .= ($bar > 0) ?
									'<a href="'.CommunityMonthUi::urlPlant($eStructure, $ePlant, ['month' => $value] + $filters).'" tabindex="-1" style="--bar: '.$bar.'"'.$class.'></a>' :
									'<span style="--bar: '.$bar.'"'.$class.'></span>';
							}
						$h .= '</div>';
						$h .= \toolbox\CompositionUi::getMonthsAxis('community-variety-months-axis');
					$h .= '</div>';

					if($hasAction) {
						$h .= '<div class="hide-sm-down">'.CommunityUi::getAction($ePlant['conduct']['action']).'</div>';
					}
					if($hasGreenhouse) {
						$h .= CommunityUi::getGreenhouseCell('community-home-greenhouse', $ePlant['greenhouse']);
					}
					$h .= '<div class="text-end community-home-chevron">'.\Asset::icon('chevron-right').'</div>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

}
?>
