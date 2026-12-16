<?php
namespace structure;

/**
 * Ce que `structure` montre sur l'accueil.
 *
 * La météo est dans le groupe Bureau du menu (L52) : le moment, puis aujourd'hui et demain (L187).
 * « À essayer » reprend les cartes de la page d'arrivée (L12, piste A).
 */
class DashboardUi {

	public function __construct() {
		\Asset::css('structure', 'weather.css');
	}

	public function getTitle(string $name, ?array $values = NULL): string {

		return match($name) {
			'structure-weather' => s("Météo"),
			'structure-start' => s("À essayer")
		};

	}

	public function getUrlLabel(string $name): string {

		return match($name) {
			'structure-weather' => s("Open-Meteo.com"),
			'structure-start' => ''
		};

	}

	public function render(string $name, Structure $eStructure, array $values): string {

		return match($name) {
			'structure-weather' => $this->getWeather($eStructure, $values),
			'structure-start' => $this->getStart($eStructure, $values),
			'structure-shortcut-bank' => s("Banque")
		};

	}

	/**
	 * Les cartes du catalogue de la page d'arrivée, dans son ordre, réduites à ce que la ferme n'a pas
	 * encore essayé. Le catalogue n'est pas recopié : une entrée qui y change change ici aussi.
	 *
	 * `util-cards-2` aligne les hauteurs des cartes d'une même rangée, que des textes de longueurs
	 * différentes laissaient inégales sur la planche.
	 */
	private function getStart(Structure $eStructure, array $values): string {

		$cards = '';

		foreach(new StructureUi()->getStartedFeatures($eStructure) as $feature) {

			if(($feature['display'] ?? TRUE) === FALSE or in_array($feature['name'], $values['remaining'], TRUE) === FALSE) {
				continue;
			}

			$cards .= \main\DesignUi::getDeckEntry($feature['url'], $feature['icon'], $feature['domain'], $feature['title'], $feature['text']);

		}

		return ($cards === '') ? '' : '<div class="util-cards util-cards-2">'.$cards.'</div>';

	}

	/**
	 * Le moment, puis aujourd'hui et demain, deux cartes jumelles (planche L187). Le moment ne s'ouvre pas :
	 * chaque jour ouvre son détail sous sa carte, et un seul est ouvert à la fois (L174). Les jours suivants
	 * sont au bout du lien vers la page (L186).
	 */
	private function getWeather(Structure $eStructure, array $values): string {

		$h = '<div class="structure-weather">';

			$h .= $this->getCurrent($values);

			$h .= '<div class="structure-weather-forecast">';

				$h .= $this->getForecast($eStructure, $values['days'][0], s("Aujourd'hui"), $values['day']);
				$h .= $this->getForecast($eStructure, $values['days'][1], s("Demain"), $values['day']);

				$h .= '<div class="structure-weather-more">';
					$h .= '<a href="'.WeatherUi::url($eStructure).'" class="structure-weather-more-link">'.s("Prévisions sur {value} jours", WeatherLib::PAGE_DAYS).'</a>';
					$h .= $this->getModel($values);
				$h .= '</div>';

			$h .= '</div>';

			// Le visiteur n'a pas de menu où la lire (`getModel()`).
			if($values['member'] === NULL) {
				$h .= $this->getSource('structure-weather-source');
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le moment du menu sur une ligne : la commune, le ciel et la température de l'heure en face (planche
	 * L187).
	 */
	private function getCurrent(array $values): string {

		$now = $values['now'];

		$h = '<div class="structure-weather-current">';
			// Sans commune connue, le moment reprend le nom du bloc.
			$h .= '<span class="structure-weather-day-name structure-weather-current-name">'.($values['place'] !== NULL ? encode($values['place']) : s("Météo")).'</span>';
			$h .= \Asset::icon($this->getSky($now['code'], $now['day']));
			$h .= '<span class="structure-weather-temperature">'.s("{value}°", (int)round($now['temperature'])).'</span>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le moment en tête de la page de la météo (`WeatherUi`), puis la commune. La page se passe de la
	 * journée (L164) : posée en tête au-dessus de treize jours, elle se lisait comme leur résumé, et la
	 * colonne d'aujourd'hui la porte déjà. Le moment et la commune gardent la largeur d'une lecture, comme les
	 * heures du jour ouvert (`weather.css`).
	 */
	public function getNow(array $values): string {

		$now = $values['now'];

		$h = '<div class="structure-weather-heading">';
			$h .= '<span class="structure-weather-day-name">'.s("En ce moment").'</span>';
		$h .= '</div>';

		$h .= '<div class="structure-weather-now util-reading">';
			$h .= \Asset::icon($this->getSky($now['code'], $now['day']));
			$h .= '<div class="structure-weather-temperature">'.s("{value}°", (int)round($now['temperature'])).'</div>';
		$h .= '</div>';

		if($values['place'] !== NULL) {
			$h .= '<div class="structure-weather-place util-annotation util-reading">'.encode($values['place']).'</div>';
		}

		return $h;

	}

	/**
	 * Un jour du menu, puis son détail quand il est ouvert (planche L96, piste C3). La première ligne porte
	 * le nom, le ciel, le minimum puis le maximum ; la seconde, toujours, la pluie à gauche et la rafale à
	 * droite, pour qu'aujourd'hui et demain gardent la même hauteur quels que soient leurs chiffres
	 * (planche L187, disposition B). Le jour ouvre son détail, et ouvert le referme : son lien ne porte
	 * alors pas de date. La route rend toute la météo, menu du modèle compris, pour que le jour cerné, le
	 * détail montré et le jour que porte le lien du modèle ne puissent pas se contredire quand deux clics
	 * se suivent (`view/structure.v.php`).
	 *
	 * @param array|null $dayOpened le `day` que rend `WeatherLib::getByStructure()`, `NULL` quand aucun jour n'est ouvert
	 */
	private function getForecast(Structure $eStructure, array $day, string $name, ?array $dayOpened): string {

		$selected = ($dayOpened !== NULL and $dayOpened['date'] === $day['date']);
		$url = '/structure/structure:weatherDay?id='.$eStructure['id'].($selected ? '' : '&date='.$day['date']);
		$rain = $this->getRainBadge($day);

		$h = '<a data-ajax="'.$url.'" data-ajax-method="get" class="structure-weather-day'.($selected ? ' selected' : '').'">';
			$h .= '<span class="structure-weather-day-name">'.$name.'</span>';
			$h .= \Asset::icon($this->getSky($day['code']));
			$h .= $this->getRange($day);
			$h .= '<span class="structure-weather-day-more">';
				$h .= $rain;
				if($day['gust'] !== NULL) {
					$h .= $day['gustDanger'] ? $this->getGustBadge($day) : $this->getGust($day);
				}
			$h .= '</span>';
		$h .= '</a>';

		if($selected) {
			$h .= $this->getDay($eStructure, $dayOpened);
		}

		return $h;

	}

	/**
	 * La pluie d'un jour du menu, et du jour ouvert de la page de la météo (L188) : les millimètres en
	 * marque quand il en tombe assez pour qu'ils se lisent, le risque gris derrière quand le modèle le
	 * donne (Météo-France ne le donne jamais). Sans millimètres, la goutte grise et le risque, comme
	 * ailleurs (`getRain()`) ; un jour sec d'un modèle sans risque n'a rien (planche L187, piste C).
	 */
	public function getRainBadge(array $day): string {

		if($day['mm'] === NULL) {
			$rain = $this->getRain($day);
			return ($rain === '') ? '' : '<span class="structure-weather-rain">'.$rain.'</span>';
		}

		$h = '<span class="structure-weather-rain">';
			// À l'entier supérieur, comme partout ailleurs (`getMillimeters()`).
			$h .= '<span class="badge badge-tint structure-weather-mm">'.\Asset::icon('droplet-fill').s("{value} mm", (int)ceil($day['mm'])).'</span>';
			if($day['rain'] !== NULL) {
				$h .= '<span class="util-unit">'.\util\TextUi::pc($day['rain']).'</span>';
			}
		$h .= '</span>';

		return $h;

	}

	/**
	 * La rafale qui dépasse `WeatherLib::GUST_DANGER`, en marque rouge diluée comme celle des millimètres :
	 * l'alerte ne pèse pas moins que la pluie à côté d'elle (planche L187). La marque garde le corps de la
	 * rafale, donc la taille de celle des millimètres.
	 */
	public function getGustBadge(array $day): string {
		return '<span class="structure-weather-gust"><span class="badge badge-danger structure-weather-gust-badge">'.\Asset::icon('wind').s("{value} km/h", (int)round($day['gust'])).'</span></span>';
	}

	/**
	 * Un moment par diapositive, six heures chacune, en colonnes : l'heure, le ciel, la température et
	 * la rafale, que l'icône du vent nomme en tête de sa ligne. Deux chevrons mènent d'un moment à
	 * l'autre, le doigt fait aussi glisser la piste. Le moment montré d'abord vient de
	 * `WeatherLib::getDetail()`. La clé par structure et par date garde le moment regardé quand un autre
	 * modèle redessine le même jour (L159).
	 *
	 * La page de la météo nomme aussi chaque moment dans sa diapositive (`$named`, L166) : quand son
	 * détail a la place de toute la journée, les moments s'y alignent en une rangée, chacun sous son nom
	 * (`util-carousel-spread`), et chacun large de ses heures, un moment d'aujourd'hui pouvant n'en avoir
	 * qu'une partie.
	 *
	 * Aujourd'hui montre les vingt-quatre heures qui viennent : les moments du lendemain portent son nom,
	 * et le premier d'entre eux (`momentNext`) marque le passage de minuit (`structure-weather-moment-next`).
	 */
	public function getDay(Structure $eStructure, array $day, bool $named = FALSE): string {

		$slides = [];

		foreach($day['moments'] as $start => $hours) {

			$content = '';

			if($named) {
				$content .= '<span class="structure-weather-moment-name">'.$this->getMoment($start, $day).'</span>';
			}

			$content .= '<span class="structure-weather-moment-wind">'.\Asset::icon('wind').'</span>';

			// Les quatre cases d'une heure sont des cellules de la grille du moment, sans enveloppe commune.
			foreach($hours as $hour) {
				$content .= '<span class="structure-weather-moment-hour">'.s("{value} h", $hour['hour']).'</span>';
				$content .= \Asset::icon($this->getSky($hour['code'], $hour['day']), ['class' => 'structure-weather-moment-sky']);
				$content .= '<span class="structure-weather-moment-temperature">'.s("{value}°", (int)round($hour['temperature'])).'</span>';
				$content .= '<span class="structure-weather-moment-gust'.($hour['gustDanger'] ? ' structure-weather-gust-danger' : '').'">'.(($hour['gust'] === NULL) ? '' : (int)round($hour['gust'])).'</span>';
			}

			$slides[] = [
				'content' => $content,
				'label' => $this->getMoment($start, $day),
				'current' => ($start === $day['moment']),
				'class' => 'structure-weather-moment'.(($start === $day['momentNext']) ? ' structure-weather-moment-next' : ''),
				'attributes' => ['style' => '--hours: '.count($hours)]
			];

		}

		return \main\DesignUi::getCarousel($slides, nav: TRUE, layout: $named ? 'spread' : '', key: 'structure-weather-'.$eStructure['id'].'-'.$day['date'], class: 'structure-weather-hours');

	}

	/**
	 * Le nom d'un moment. Ceux du lendemain d'aujourd'hui (`WeatherLib::getMoments()`, clé de 24 ou plus)
	 * nomment leur jour, la nuit par les deux jours qu'elle sépare.
	 */
	private function getMoment(int $start, array $day): string {

		if($start < 24) {

			return match($start) {
				0 => s("Nuit"),
				6 => s("Matin"),
				12 => s("Après-midi"),
				18 => s("Soir")
			};

		}

		$next = \util\DateUi::getDayName((int)date('N', strtotime($day['next'])));

		return match($start - 24) {
			0 => s("Nuit de {from} à {to}", ['from' => lcfirst(\util\DateUi::getDayName((int)date('N', strtotime($day['date'])))), 'to' => lcfirst($next)]),
			6 => s("{day} matin", ['day' => $next]),
			12 => s("{day} après-midi", ['day' => $next]),
			18 => s("{day} soir", ['day' => $next])
		};

	}

	/**
	 * La source des prévisions, que leur licence demande de citer là où elles paraissent. Toute la ligne
	 * fait lien : un lien posé dans la phrase prendrait la couleur des liens, illisible sur le fond du menu.
	 */
	public function getSource(string $class): string {
		return '<a href="'.WeatherLib::SOURCE_URL.'" target="_blank" class="'.$class.'">'.s("Données météo fournies par {source}", ['source' => $this->getUrlLabel('structure-weather')]).'</a>';
	}

	/**
	 * La rafale d'un jour, en rouge au-dessus de `WeatherLib::GUST_DANGER` (`gustDanger`).
	 */
	public function getGust(array $day): string {
		return '<span class="structure-weather-gust'.($day['gustDanger'] ? ' structure-weather-gust-danger' : '').'">'.\Asset::icon('wind').s("{value} km/h", (int)round($day['gust'])).'</span>';
	}

	/**
	 * La minimale puis la maximale d'un jour, séparées par une barre, au même poids et la minimale en bleu,
	 * au menu comme sur la page de la météo (planches L187 et L188).
	 */
	public function getRange(array $day): string {

		$h = '<span class="structure-weather-range">';
			$h .= '<span class="structure-weather-min">'.s("{value}°", (int)round($day['min'])).'</span>';
			$h .= '<span class="structure-weather-separator">/</span>';
			$h .= '<span class="structure-weather-max">'.s("{value}°", (int)round($day['max'])).'</span>';
		$h .= '</span>';

		return $h;

	}

	/**
	 * Le risque de pluie quand le modèle le donne (Météo-France ne le donne jamais), puis les millimètres
	 * quand il en tombe assez pour qu'ils se lisent. La goutte précède le pourcentage, qui sans elle ne
	 * dit pas de quoi il est la probabilité (remarque sur la planche L52) ; les millimètres
	 * suivent derrière elle, sous la même goutte et sur la même ligne. Un
	 * jour sec d'un modèle sans risque n'a rien.
	 */
	public function getRain(array $day): string {

		$details = [];

		if($day['rain'] !== NULL) {
			$details[] = '<span class="util-unit">'.\util\TextUi::pc($day['rain']).'</span>';
		}

		if($day['mm'] !== NULL) {
			$details[] = $this->getMillimeters($day['mm']);
		}

		if($details === []) {
			return '';
		}

		return \Asset::icon('droplet').implode(' · ', $details);

	}

	/**
	 * Les millimètres à l'entier supérieur, partout où ils s'affichent (décidé le 2026-11-12) : une pluie
	 * de 0,3 mm se lit 1 mm et non 0, le seuil `WeatherLib::RAIN_MIN` ayant déjà écarté les jours secs.
	 */
	public function getMillimeters(float $mm): string {
		return '<span class="util-unit">'.s("{value} mm", (int)ceil($mm)).'</span>';
	}

	/**
	 * Le modèle montré, en marque qu'on ouvre pour en choisir un autre (« Un état qu'on peut changer »
	 * sur la page du design system). La marque nomme le modèle lu et le menu coche celui que le membre a
	 * choisi : les deux diffèrent quand le choix ne couvre pas l'heure et que le bloc s'est replié sur
	 * ICON. Un membre de l'équipe en visite n'a pas de ligne où écrire son choix, sa marque ne s'ouvre
	 * pas, et la source se lit sous les jours.
	 *
	 * Le menu se clôt sur la source des prévisions (L82), en texte et non en entrée, pour ne pas se lire
	 * comme un modèle de plus.
	 *
	 * Le choix ne renvoie que la météo du menu (`view/member.v.php`), avec le jour ouvert, que porte le
	 * lien, ou toute la page de la météo quand `$origin` la nomme : la page le pose sur l'étiquette de
	 * sa période (L167). La liste s'ouvre vers le bas sur la page, où l'étiquette est en haut, et vers le
	 * haut au menu, où elle est au bas de l'écran : son placement ne se retourne pas seul.
	 */
	public function getModel(array $values, string $origin = ''): string {

		$labels = MemberUi::p('viewWeatherModel')->values;
		$label = $labels[$values['model']];

		if($values['member'] === NULL) {
			return '<span class="btn btn-badge btn-xs btn-readonly badge badge-neutral">'.$label.'</span>';
		}

		$placement = match($origin) {
			'' => 'top-end',
			'weather' => 'bottom-end'
		};

		$h = '<a class="btn btn-badge btn-xs badge badge-neutral dropdown-toggle" data-dropdown="'.$placement.'">'.$label.'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.s("Modèle de prévision").'</div>';

			foreach($labels as $model => $modelLabel) {

				$h .= '<a data-ajax="/structure/member:doUpdateWeatherModel" post-id="'.$values['member'].'" post-view-weather-model="'.$model.'"'.(($values['day'] === NULL) ? '' : ' post-date="'.$values['day']['date'].'"').(($origin === '') ? '' : ' post-origin="'.$origin.'"').' class="dropdown-item'.($model === $values['chosen'] ? ' selected' : '').'">';
					$h .= $modelLabel;
					if($model === Member::METEOFRANCE) {
						$h .= '<div class="util-annotation">'.s("4 jours, sans probabilité de pluie").'</div>';
					}
				$h .= '</a>';

			}

			$h .= '<div class="dropdown-divider"></div>';
			$h .= $this->getSource('dropdown-text dropdown-info');

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le pictogramme d'un code WMO, la table qu'Open-Meteo documente. Il dit le ciel en une fois, et ne
	 * cherche pas à rendre les nuances d'intensité que la température et la pluie disent déjà.
	 *
	 * ⚠️ Un `default`, contre la règle des `match` sur un enum : la table n'est pas un enum du dépôt, et
	 * un code que la source ajouterait ferait lever le rendu, donc toute la page d'accueil, le bloc étant
	 * léger. Il rend le ciel couvert.
	 *
	 * La nuit, le soleil laisse la place à la lune. Un jour entier, aujourd'hui et demain comme ceux de la page, se
	 * dessine de jour.
	 */
	public function getSky(int $code, bool $day = TRUE): string {

		return match($code) {
			0, 1 => $day ? 'sun' : 'moon',
			2 => $day ? 'cloud-sun' : 'cloud-moon',
			3 => 'cloud',
			45, 48 => 'cloud-fog',
			51, 53, 55, 56, 57 => 'cloud-drizzle',
			61, 63, 66 => 'cloud-rain',
			65, 67 => 'cloud-rain-heavy',
			71, 73, 75, 77 => 'cloud-snow',
			80, 81, 82 => 'cloud-drizzle',
			85, 86 => 'cloud-snow',
			95 => 'cloud-lightning-rain',
			96, 99 => 'cloud-hail',
			default => 'cloud'
		};

	}

}
?>
