<?php
namespace quotation;

/**
 * La synthèse « Mes réponses », au-dessus du tableau des cotations.
 *
 * Cinq blocs qui répondent tous à la même base de comparaison — France ou la
 * région — et le sélecteur qui la choisit. Aucun ne va chercher sa donnée : tout
 * arrive en argument, préparé par la page. C'est ce qui permet au sélecteur de
 * gouverner les cinq d'un coup sans qu'aucun n'ait à savoir ce que font les
 * autres.
 *
 * Les blocs **nomment** la base active dans leur en-tête sans la commander : deux
 * endroits pour changer la même chose, et le lecteur ne sait plus lequel fait foi.
 */
class SynthesisUi {

	public function __construct() {
		\Asset::css('quotation', 'quotation.css');
		\Asset::css('quotation', 'synthesis.css');
	}

	/**
	 * Le nom de la base affichée, tel qu'il s'écrit dans un titre.
	 */
	/**
	 * La réserve sur la taille du panel de la base, au-dessus du verdict.
	 *
	 * Au-dessus et non en dessous : elle qualifie tout ce qui suit, et une réserve
	 * lue après la conclusion arrive trop tard.
	 *
	 * L'effectif est celui de la **zone**, pas des cotations affichées : une
	 * recherche à deux lignes ne doit pas faire croire à un panel réduit.
	 *
	 * Rien au-delà de SAMPLE_CAUTION : à ce compte la base se tient, et un
	 * avertissement permanent finit par ne plus être lu du tout.
	 */
	private function getSampleWarning(array $filters, int $baseRespondents): string {

		if($baseRespondents === 0 or $baseRespondents > QuotationSetting::SAMPLE_CAUTION) {
			return '';
		}

		$base = $this->getBaseName($filters);

		if($baseRespondents <= QuotationSetting::SAMPLE_ALERT) {

			$text = s("{value} fermes renseignent leurs prix en {base}. L'échantillon est réduit, nous vous suggérons d'interpréter ces chiffres avec prudence.", [
				'value' => \util\TextUi::number($baseRespondents),
				'base' => encode($base),
			]);

			// La sortie n'est proposée qu'au régional : sur la base nationale il n'y a pas
			// plus large où aller, et l'y renvoyer serait le renvoyer où il est.
			if($filters['level'] === \structure\Member::REGION) {
				$text .= ' '.s("Comparez-vous à la France entière pour une base plus large.");
			}

			return \main\DesignUi::getAccentCard('info', NULL, NULL, $text);

		}

		return \main\DesignUi::getCallout('info', s("{value} fermes renseignent leurs prix en {base}, l'échantillon reste modeste, ces écarts sont à lire avec prudence.", [
			'value' => \util\TextUi::number($baseRespondents),
			'base' => encode($base),
		]));

	}

	private function getBaseName(array $filters): string {

		return QuotationSetting::getAreaName(
			($filters['level'] === \structure\Member::REGION) ? $filters['region'] : $filters['area']
		);

	}

	/**
	 * La barre au-dessus du tableau : à gauche le périmètre, à droite la base.
	 *
	 * Le sélecteur de base est **au-dessus** du commutateur de périmètre et non
	 * dedans : il vaut aussi sur « Toutes les cotations », où il décide de la
	 * colonne à laquelle l'écart et la position se rapportent.
	 */
	public function getBar(\structure\Structure $eStructure, array $filters, array $counts, \Collection $cSector, bool $contributor = TRUE, ?array $sectors = NULL, array $plants = [], int $listed = 0, int $shown = 0): string {

		$url = fn(array $changes) => ResultUi::url($eStructure, $filters, $changes);

		$h = $this->getOptions(s("Périmètre"), [
			[$url(['mine' => NULL]), s("Tous les produits"), $filters['mine'] === FALSE, (string)$counts['all']],
			[$url(['mine' => '1']), s("Mes réponses"), $filters['mine'], (string)$counts['mine']],
		]);

		// Une région qui ne publie rien n'offre pas de seconde base : le groupe
		// disparaît plutôt que de proposer un choix qui viderait l'écran.
		if(($filters['region'] ?? NULL) !== NULL) {

			$h .= $this->getOptions(s("Me comparer à"), [
				[$url(['level' => \structure\Member::COUNTRY]), encode(QuotationSetting::getAreaName($filters['area'])), $filters['level'] === \structure\Member::COUNTRY],
				[$url(['level' => \structure\Member::REGION]), encode(QuotationSetting::getAreaName($filters['region'])), $filters['level'] === \structure\Member::REGION],
			]);

		}

		// Ce qui découpe l'échantillon vient après ce qui le choisit, comme le veut
		// le composant : on décide à qui on se compare avant ce qu'on regarde.
		$ui = new ResultUi();

		$h .= $this->getDropdown(s("Circuit"), $ui->getTypeChip($eStructure, $filters));
		$h .= $this->getDropdown(s("Mode de production"), $ui->getOrganicChip($eStructure, $filters));

		// Le compte ne s'affiche que s'il retranche : sans filtre actif, « 133 sur
		// 133 » n'apprend rien et occupe la ligne.
		$searchCount = ($shown < $listed) ? s("{shown} sur {listed}", ['shown' => $shown, 'listed' => $listed]) : NULL;

		$h .= \main\DesignUi::getFilter(NULL, $ui->getOmnibox($eStructure, $filters, $contributor, $sectors, $cSector, $plants, $searchCount), grow: TRUE);

		return \main\DesignUi::getFilters($h, 'mb-2');

	}

	/**
	 * Un groupe qui ouvre un déroulant plutôt que d'aligner ses options : trois
	 * valeurs ou plus, ou une valeur par défaut implicite qu'une rangée rendrait mal.
	 */
	private function getDropdown(string $label, string $chip): string {

		return \main\DesignUi::getFilter($label, '<div>'.$chip.'</div>');

	}

	/**
	 * @param array $options `[adresse, libellé déjà encodé, choisie]`, et le compte en quatrième élément quand l'option en porte un
	 */
	private function getOptions(string $label, array $options): string {

		$h = '';

		foreach($options as $option) {
			[$optionUrl, $optionLabel, $selected] = $option;
			$h .= \main\DesignUi::getFilterOption($optionLabel, ['href' => $optionUrl], $selected, $option[3] ?? NULL);
		}

		return \main\DesignUi::getFilter($label, \main\DesignUi::getFilterOptions($h));

	}

	/**
	 * Les deux chiffres : le relevé, la part au-dessus.
	 *
	 * L'écart n'a plus de tuile : c'est la phrase du bloc qui le porte, et une tuile
	 * l'aurait répété au chiffre près juste en dessous. « Au-dessus de la
	 * référence » et non « de la moyenne » : la référence n'est pas une moyenne, et
	 * c'est le mot que les podiums et la fiche emploient déjà.
	 */
	private function getMetrics(array $filters, string $date, array $summary): string {

		$base = $this->getBaseName($filters);

		$taxes = ($filters['type'] === Reference::PRO) ? s("Prix HT") : s("Prix TTC");
		$channel = ($filters['type'] === Reference::PRO) ? s("Vente aux magasins") : s("Vente directe");

		// En pied de la carte du verdict, dont le rembourrage fait déjà la marge du bas.
		return \main\DesignUi::getFigures([
			\main\DesignUi::getFigure(\util\DateUi::numeric($date), s("relevé"), more: '<div class="util-figure-variation">'.$channel.', '.$taxes.'</div>'),
			\main\DesignUi::getFigure($summary['above'].' <small>/ '.p("{value} réponse", "{value} réponses", $summary['comparables']).'</small>', s("au-dessus de la référence · {value}", encode($base))),
		], 'mb-0');

	}

	/**
	 * Le bloc de synthèse : la phrase d'écart, les deux métriques, et la
	 * distribution des écarts à droite.
	 *
	 * Un seul bloc et non deux : la phrase tient sur une ligne dans une colonne
	 * large, et une rangée de cartes juste au-dessus cherchait la place que cette
	 * colonne perdait. Les métriques y descendent, le graphique donne sa hauteur.
	 *
	 * Le bloc parle en prix : la phrase, la part au-dessus et la distribution lisent
	 * les mêmes écarts. Il a parlé en rang — la part des fermes qui déclarent moins
	 * cher — et le lecteur mettait la phrase en face de la carte d'écart : « 40 % des
	 * fermes les moins chères » à côté de « -11,8 % » pour l'un, « 30 % » à côté de
	 * « -6,6 % » pour l'autre, deux mesures justes qui se contredisaient à l'écran.
	 * C'est l'écart de prix que le producteur vient chercher ; le rang le complète,
	 * dans la même phrase, sans histogramme à lui.
	 */
	public function getBlock(array $filters, string $date, array $summary, ?array $positions, int $baseRespondents = 0): string {

		$h = '<div class="synthesis-perch">';

			$h .= '<div class="synthesis-friend">'.\Asset::svg('main', 'friends/poule.svg').'</div>';

		$h .= '</div>';

		$h .= '<div class="util-card synthesis-gap mb-2">';

			$h .= '<div class="synthesis-gap-said">';

				$h .= $this->getSampleWarning($filters, $baseRespondents);

				if($summary['average'] !== NULL) {

					$base = $this->getBaseName($filters);

					// Au dixième : c'est une médiane sur des dizaines de cotations, et l'unité
					// effacerait la différence entre les deux bases, qui est justement ce que
					// le sélecteur fait varier. Sans signe : le sens est dit par le mot.
					$value = round(abs($summary['average']) * 100, 1);
					$percent = \util\TextUi::number($value, 1).' %';

					$h .= '<p class="synthesis-gap-verdict">';

						// « qu'en » et non « que la » : la base est parfois une région à initiale
						// vocalique, et « que l'Auvergne » demanderait une élision que « en »
						// évite pour toutes les zones, France comprise.
						// Le seuil se lit sur le nombre **affiché** : un écart qui s'écrit 0,0 %
						// ne se dit ni plus cher ni moins cher.
						if($value == 0) {

							$h .= s("Dans l'ensemble de mes réponses, je suis <b>au prix de la référence</b> en {base}.", ['base' => encode($base)]);

						} else if($summary['average'] < 0) {

							$h .= s("Dans l'ensemble de mes réponses, je suis {value} qu'en {base}.",
								['value' => '<b class="synthesis-metric-below">'.s("{value} moins cher", $percent).'</b>', 'base' => encode($base)]
							);

						} else {

							$h .= s("Dans l'ensemble de mes réponses, je suis {value} qu'en {base}.",
								['value' => '<b class="synthesis-metric-above">'.s("{value} plus cher", $percent).'</b>', 'base' => encode($base)]
							);

						}

						if($positions !== NULL) {
							$h .= ' '.$this->getRank($positions);
						}

					$h .= '</p>';

				}

				$h .= $this->getMetrics($filters, $date, $summary);

			$h .= '</div>';

			if($summary['comparables'] > 0) {
				$h .= $this->getDistribution($summary);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le rang, en seconde phrase : où le producteur se place parmi les fermes, après
	 * ce qu'il coûte de plus ou de moins.
	 *
	 * Trois tournures et non une seule : « dans les 90 % des fermes les moins
	 * chères » est vrai et se lit comme un compliment alors qu'il dit l'inverse.
	 * Au-dessus du milieu, on nomme donc le haut du panier — et au milieu, on ne
	 * classe pas. Le seuil se lit sur le nombre **affiché**, pas sur le percentile :
	 * 40 % affiché correspond à un rang médian entre 30 et 40. Les deux déciles qui
	 * enjambent le milieu, soit un rang médian entre 40 et 60 %, se disent « dans la
	 * moyenne » : la bande est centrée sur la médiane, et les deux tournures
	 * classantes s'arrêtent à 40 % de chaque côté.
	 */
	private function getRank(array $positions): string {

		$decile = min((int)floor($positions['median'] * 10) * 10 + 10, 100);

		if($decile === 50 or $decile === 60) {
			return s("Cela me place <b>dans la moyenne</b> des fermes.");
		}

		if($decile < 50) {
			return s("Cela me place dans les {value}.", ['value' => '<b class="synthesis-metric-below">'.s("{value} % des fermes les moins chères", $decile).'</b>']);
		}

		return s("Cela me place dans les {value}.", ['value' => '<b class="synthesis-metric-above">'.s("{value} % des fermes les plus chères", 110 - $decile).'</b>']);

	}

	/**
	 * La distribution des écarts par tranche de dix pour cent, la plus chère en haut.
	 *
	 * L'axe est **vertical et à gauche** plutôt qu'en deux lignes au-dessus et en
	 * dessous : il occupe la hauteur qui existe déjà, là où deux lignes de texte en
	 * auraient ajouté, et c'est lui qui tient la hauteur du bloc alignée sur celle
	 * de la colonne de gauche.
	 */
	private function getDistribution(array $summary): string {

		$steps = SynthesisLib::DISTRIBUTION_STEPS;
		$bins = $steps * 2;
		$width = (int)round(SynthesisLib::DISTRIBUTION_STEP * 100);

		$peak = max($summary['bins']);
		$median = SynthesisLib::getBin($summary['average']);

		$h = '<div class="synthesis-gap-chart">';

			$h .= '<h4>'.p("Ma réponse", "Mes {value} réponses", $summary['comparables']).'</h4>';

			$h .= '<div class="synthesis-dist">';

				$h .= '<div class="synthesis-dist-axis">';
					$h .= '<span class="color-muted">'.s("plus cher").'</span>';
					$h .= '<span class="synthesis-dist-line"></span>';
					$h .= '<span class="color-muted">'.s("moins cher").'</span>';
				$h .= '</div>';

				$h .= '<div class="synthesis-dist-rows">';

					// De la tranche la plus chère à la moins chère : l'axe se lit de haut
					// en bas, les tranches doivent suivre.
					for($bin = $bins - 1; $bin >= 0; $bin--) {

						$count = $summary['bins'][$bin];
						$teinte = (int)round(($bin + 0.5) / $bins * 100);

						$h .= '<div class="synthesis-dist-row'.(($bin === $median) ? ' is-me' : '').'">';
							$h .= '<span class="synthesis-dist-label color-muted text-end">'.$this->getBinLabel($bin, $steps, $width).'</span>';
							$h .= \main\DesignUi::getProgress([[$count, ['color' => 'color-mix(in srgb, var(--quotation-above) '.$teinte.'%, var(--quotation-below))']]], $peak);
							$h .= '<span class="synthesis-dist-count color-muted">'.($count === 0 ? '' : $count).'</span>';
						$h .= '</div>';

					}

				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le libellé d'une tranche : ses deux bornes signées, ou une seule borne pour
	 * les deux tranches ouvertes des extrémités.
	 */
	private function getBinLabel(int $bin, int $steps, int $width): string {

		$above = ($bin >= $steps);
		$distance = $above ? ($bin - $steps) : ($steps - 1 - $bin);

		$sign = $above ? '+' : '-';
		$near = $distance * $width;
		$far = $near + $width;

		if($distance === $steps - 1) {
			return ($above ? '> ' : '< ').$sign.$near.' %';
		}

		return ($near === 0 ? '0' : $sign.$near).' à '.$sign.$far.' %';

	}

	/**
	 * Les deux podiums, en tableaux plutôt qu'en listes.
	 *
	 * « Moi » et le nom de la base sont dans les `<th>` : nommés une fois en tête
	 * de colonne au lieu d'être répétés sur chaque ligne, et les prix s'alignent.
	 */
	public function getPodiums(array $filters, array $podiums): string {

		if($podiums['expensive']->empty()) {
			return '';
		}

		$base = $this->getBaseName($filters);

		$h = '<div class="synthesis-podiums mt-1 mb-2">';
			$h .= $this->getPodium(s("Là où je suis plus cher"), $podiums['expensive'], $base, $filters);
			$h .= $this->getPodium(s("Là où je suis bon marché"), $podiums['cheap'], $base, $filters);
		$h .= '</div>';

		return $h;

	}

	private function getPodium(string $title, \Collection $cQuotation, string $base, array $filters): string {

		$channel = ($filters['type'] === Reference::PRO) ? 'Pro' : 'Private';

		// Un seul TableUi pour tout le podium : son constructeur déclare deux feuilles
		// de style, et l'instancier par ligne les redéclarait à chaque tour.
		$table = new TableUi();

		$h = '<div>';

			$h .= '<h3>'.$title.'</h3>';

			$h .= '<table>';

				$h .= '<thead><tr>';
					$h .= '<th></th>';
					$h .= '<th>'.s("Produit").'</th>';
					$h .= '<th class="text-end">'.s("Moi").'</th>';
					$h .= '<th class="text-end">'.encode($base).'</th>';
					$h .= '<th class="text-end">'.s("Écart").'</th>';
				$h .= '</tr></thead>';

				$h .= '<tbody>';

					$rank = 1;

					foreach($cQuotation as $eQuotation) {

						$h .= '<tr>';
							$h .= '<td class="synthesis-podium-rank">'.$rank.'</td>';
							$h .= '<td>'.encode($eQuotation['name']).$this->getUnit($eQuotation).'</td>';
							$h .= '<td class="synthesis-podium-own text-end">'.\util\TextUi::money($eQuotation['own'.$channel], precision: 2).'</td>';
							$h .= '<td class="synthesis-podium-reference color-muted text-end">'.\util\TextUi::money($eQuotation['reference']['price'], precision: 2).'</td>';
							$h .= '<td class="text-end">'.$table->getChip($eQuotation['deviation'] * 100, s("= référence")).'</td>';
						$h .= '</tr>';

						$rank++;

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	private function getUnit(Quotation $eQuotation): string {

		if($eQuotation['unit']->empty()) {
			return '';
		}

		return '<span class="color-muted"> / '.encode($eQuotation['unit']['singular']).'</span>';

	}

}
?>
