<?php
namespace quotation;

class ResultUi {

	public function __construct() {

		\Asset::css('quotation', 'quotation.css');
		\Asset::js('quotation', 'quotation.js');

	}

	/**
	 * Le vide, dont la cause change ce qu'il faut dire.
	 *
	 * « Personne ne déclare ici » et « votre recherche ne trouve rien » demandent
	 * deux gestes opposés : le premier invite à participer, le second à effacer le
	 * champ. Les confondre ferait chercher un problème de données à qui vient de
	 * mal orthographier « aubergine ».
	 */
	/**
	 * L'avertissement qui accompagne les prix publiés, à l'écran comme sur le document.
	 *
	 * Le texte vit ici et pas dans chacun des deux : un relevé qui dirait deux choses
	 * différentes selon qu'on le lit à l'écran ou sur papier vaudrait moins que pas
	 * d'avertissement du tout.
	 *
	 * Rend le texte nu, sans habillage. La page l'enveloppe dans un `util-info`, le
	 * document dans sa propre trame : les deux châssis n'ont rien en commun, et la
	 * méthode n'a pas à choisir pour eux.
	 */
	public static function getDisclaimer(): string {

		return s("L'objectif de cette mercuriale est d'informer sur les prix moyens proposés en vente directe et en magasin. La définition des prix varie en fonction de nombreux facteurs d'une exploitation à une autre (mécanisation, irrigation, choix variétal, sol, climat, clientèle, choix politiques...). Ainsi, il est primordial de baser les réflexions autour de vos prix de vente sur le calcul de vos prix de revient. Vos réseaux GAB, Agribio ou FRAB peuvent vous y accompagner par la formation.");

	}

	public function getEmpty(array $filters = [], ?\structure\Structure $eStructure = NULL): string {

		// Le déverrouillage vit en tête de tableau, et la page retourne ici avant de le
		// rendre : sans ce rappel, un non-contributeur devant une recherche sans
		// résultat perdrait le message qu'il lit aujourd'hui.
		$unlock = ($eStructure !== NULL and ($filters['contributor'] ?? TRUE) === FALSE)
			? new PanelUi()->getUnlock($eStructure)
			: '';

		if(($filters['search'] ?? '') !== '') {
			return $unlock.\main\DesignUi::getBlockEmpty(s("Aucune cotation ne correspond à cette recherche sur cette zone"));
		}

		if($filters['mine'] ?? FALSE) {
			return $unlock.\main\DesignUi::getBlockEmpty(s("Vous n'avez déclaré aucun prix parmi les cotations affichées"));
		}

		return $unlock.\main\DesignUi::getBlockEmpty(
			s("Aucune cotation n'atteint le seuil sur cette zone"),
			s("Le seuil est de {minimum} producteurs pour la France, et de {minimumLocal} pour une région ou un département.", [
				'minimum' => ReferenceLib::MINIMUM,
				'minimumLocal' => ReferenceLib::MINIMUM_LOCAL,
			])
		);

	}

	/**
	 * L'URL de la page, avec les changements demandés.
	 *
	 * Elle repart de la **requête courante** et non des seuls filtres. L'écran lit
	 * neuf paramètres — les six filtres, plus `sort`, `date`, `quotation`,
	 * `previous` — et reconstruire depuis la liste blanche perdait les autres au
	 * premier clic : on triait par prix, on cochait « Bio », le tri disparaissait
	 * sans que rien ne le dise. Ce qui n'est pas explicitement changé survit.
	 *
	 * Une valeur NULL dans `$changes` reste la façon de retirer un paramètre.
	 */
	public static function url(\structure\Structure $eStructure, array $filters, array $changes = []): string {

		parse_str((string)parse_url(LIME_REQUEST, PHP_URL_QUERY), $current);

		$query = $changes + $filters + $current;

		// Les filières dépliées voyagent en liste séparée par des virgules : c'est ce
		// que getOpen() relit, et un tableau donnerait `open[0]=` qu'elle ne sait pas
		// lire.
		if(is_array($query['open'] ?? NULL)) {
			$query['open'] = implode(',', $query['open']);
		}

		$query = array_filter($query, fn($value) => ($value !== NULL and $value !== ''));

		return QuotationUi::url($eStructure).'/resultats'.($query ? '?'.http_build_query($query) : '');

	}

	/**
	 * Le jeton, et la liste de valeurs qu'il ouvre.
	 *
	 * Deux états portés par la classe : `is-active` quand le jeton porte une valeur —
	 * il affiche alors la réponse —, rien quand il est vide — il affiche la question.
	 * Le circuit et la zone n'ont pas de valeur neutre, ils sont donc toujours actifs.
	 *
	 * Le balisage est celui de `\main\DesignUi::getChipDropdown()`, qui ne code ni le libellé
	 * ni le titre : les appelants de la mercuriale passent du texte, que l'enveloppe code.
	 * `is-active` y devient l'état actif du jeton, le seul qui montre l'entrée de `$clear`.
	 */
	public function getChip(string $label, string $state, array $options, string $title = '', string $clear = ''): string {

		$active = ($state === 'is-active');

		return \main\DesignUi::getChipDropdown(encode($label), $options, $active, encode($title), $active ? '' : $state, $clear);

	}

	/**
	 * L'omnibox : un seul champ pour le nom, le référentiel et le périmètre.
	 *
	 * Le composant du design system, en mode navigation : chaque suggestion est une
	 * **URL**, jamais un filtrage local. C'est ce qui garde l'état dans la requête et le
	 * rendu côté serveur, et ce qui laisse justes le lien partagé et le bouton retour.
	 *
	 * Il n'y a donc ni formulaire ni champ caché : ce qu'on choisit part vers une page
	 * qui porte déjà tous les autres filtres, et ce qu'on tape ne fait que réduire les
	 * suggestions. Un critère actif est un jeton, et le jeton est un lien vers la page
	 * sans lui : l'effacer marche sans JS.
	 *
	 * Le référentiel et « mes cotations » ont quitté la barre pour venir ici : ils se
	 * cherchent plus qu'ils ne se parcourent. C'est ce qui remplace le menu « Plus de
	 * filtres », dont on ne voyait pas le contenu.
	 */
	public function getOmnibox(\structure\Structure $eStructure, array $filters, bool $contributor, ?array $sectors, \Collection $cSector, array $plants, ?string $count): string {

		$url = fn(array $changes) => self::url($eStructure, $filters, $changes);

		$tokens = [];

		if($filters['sector'] !== NULL) {
			$tokens[] = [
				'group' => s("Filière"),
				'label' => $cSector[$filters['sector']]['name'],
				'url' => $url(['sector' => NULL]),
			];
		}

		if($filters['search'] !== '') {
			$tokens[] = [
				'group' => s("Produits"),
				'label' => $filters['search'],
				'url' => $url(['search' => NULL]),
			];
		}

		return \main\OmniboxUi::get(
			suggestionsUrl: '/quotation/result:query',
				// Ce que le serveur doit savoir pour bâtir les mêmes liens que la page : sans
			// ce contexte, une suggestion mènerait à des relevés de prix d'une autre
			// filière ou d'un autre circuit.
			suggestionsBody: [
				'structure' => $eStructure['id'],
			] + array_filter($filters, fn($value) => is_scalar($value)),
			tokens: $tokens,
			placeholder: s("Chercher un produit, une filière..."),
			count: $count,
			clear: $url(['sector' => NULL, 'search' => NULL]),
			class: 'util-omnibox-md'
		);

	}

	/**
	 * Ce que l'omnibox propose : les référentiels, le périmètre, puis les espèces.
	 *
	 * L'ordre compte — les deux filtres d'abord, la centaine d'espèces ensuite : au
	 * champ vide, la liste doit montrer ce qu'on ne devinerait pas, et non commencer
	 * par un catalogue qu'on sait déjà parcourir dans le tableau.
	 *
	 * Une suggestion est une **URL**, jamais un filtrage local : c'est ce qui garde
	 * l'état dans la requête et le rendu côté serveur.
	 *
	 * Publique parce qu'elle sert deux transports : le rendu de la page autrefois, la
	 * réponse ajax aujourd'hui. Un seul constructeur pour les deux, sans quoi la liste
	 * cherchée et la liste affichée finiraient par diverger sans que rien ne le dise.
	 */
	public function getSuggestions(\structure\Structure $eStructure, array $filters, bool $contributor, ?array $sectors, \Collection $cSector, array $plants, string $query = ''): array {

		$url = fn(array $changes) => self::url($eStructure, $filters, $changes);

		$suggestions = [];

		if($filters['sector'] === NULL) {

			foreach($cSector as $eSector) {

				// Rien de suivi vaut « tout » : une structure qui n'a pas répondu voit la
				// liste entière, et non un menu réduit.
				if($sectors !== NULL and $sectors !== [] and isset($sectors[$eSector['id']]) === FALSE) {
					continue;
				}

				$suggestions[] = [
					'group' => s("Filière"),
					'label' => $eSector['name'],
					'url' => $url(['sector' => $eSector['id'], 'search' => NULL]),
				];

			}

		}

		// « Mes cotations » ne se pose plus depuis l'omnibox : le filtre existe
		// toujours et se lit dans l'URL, mais son point d'entrée vit ailleurs dans
		// l'écran. Le jeton qui le retire, lui, reste — sans quoi un lien porteur de
		// `mine=1` enfermerait son lecteur.
		foreach($plants as $plant => $fqn) {

			$suggestion = [
				'group' => s("Produits"),
				'label' => $plant,
				'url' => $url(['search' => $plant]),
			];

			// Seulement si le symbole existe vraiment : un <use> qui vise un symbole
			// absent laisse un trou à la place du dessin, sans rien signaler.
			if(\plant\PlantUi::hasVignette($fqn)) {
				$suggestion['icon'] = \plant\PlantUi::getVignetteHref($fqn);
			}

			$suggestions[] = $suggestion;

		}

		if($query === '') {
			return $suggestions;
		}

		// toFqn() rapproche « Épinard » de « epinard » : la recherche ne doit pas
		// dépendre des accents ni de la casse.
		$needle = toFqn($query);

		return array_values(array_filter($suggestions, fn($suggestion) => str_contains(toFqn($suggestion['label']), $needle)));

	}

	/**
	 * Le canal : vente directe ou professionnels.
	 *
	 * Il change le prix du tout au tout — TTC au détail, HT en volume — et n'est pas
	 * un filtre parmi d'autres : c'est le choix des relevés de prix qu'on lit.
	 */

	public function getTypeChip(\structure\Structure $eStructure, array $filters): string {

		$options = [
			[Reference::PRIVATE, s("Vente directe"), s("TTC")],
			[Reference::PRO, s("Vente en magasin"), s("HT")],
		];

		$label = '';
		$values = [];

		foreach($options as [$type, $optionLabel, $taxes]) {

			if($filters['type'] === $type) {
				$label = $optionLabel;
			}

			$values[] = [
				self::url($eStructure, $filters, ['type' => $type]),
				$optionLabel.' <span class="color-muted">'.$taxes.'</span>',
				$filters['type'] === $type,
			];

		}

		// Le circuit porte toujours une valeur — il n'a pas de « tous » — donc le jeton
		// est toujours dans l'état actif. C'est la même règle que pour les autres : la
		// bordure de marque dit « je porte une valeur », et non « j'ai été touché ».
		return $this->getChip($label, 'is-active', $values, s("Circuit"));

	}

	/**
	 * La zone, sur la fiche d'une cotation.
	 *
	 * Absent de la liste, où les deux colonnes de prix disent déjà le pays et la
	 * région : ici il n'y a qu'une courbe et qu'une dispersion, elles portent
	 * forcément sur une zone, et c'est celle-là qu'on choisit.
	 */
	private function getAreaChip(\structure\Structure $eStructure, array $filters): string {

		$url = fn(array $changes) => self::url($eStructure, $filters, $changes);

		$country = QuotationSetting::getCountry($eStructure['legalCountry']['code'] ?? NULL) ?? QuotationSetting::COUNTRY_SPLIT;

		$options = [
			[$url(['area' => $country]), QuotationSetting::getAreaName($country), $filters['area'] === $country],
		];

		// Les régions ne se proposent que là où le découpage existe : sous un prix
		// belge, la liste des régions françaises n'a rien à comparer.
		if(QuotationSetting::hasRegions($country)) {

			foreach(QuotationSetting::getRegions() as $code => $name) {
				$options[] = [$url(['area' => $code]), $name, $filters['area'] === $code];
			}

		}

		return $this->getChip(QuotationSetting::getAreaName($filters['area']), 'is-active', $options, s("Zone"));

	}

	public function getOrganicChip(\structure\Structure $eStructure, array $filters): string {

		$url = fn(array $changes) => self::url($eStructure, $filters, $changes);

		$options = [
			// La valeur est posée explicitement : sans paramètre, l'URL retomberait sur le
			// mode de production de la ferme, et « Tous » serait inatteignable.
			[$url(['organic' => Reference::ALL]), s("Tous"), $filters['organic'] === Reference::ALL],
			[$url(['organic' => Reference::YES]), s("Bio"), $filters['organic'] === Reference::YES],
			[$url(['organic' => Reference::NO]), s("Conventionnel"), $filters['organic'] === Reference::NO],
		];

		$active = ($filters['organic'] !== Reference::ALL);

		// Au repos, le jeton pose la question ; réglé, il donne la réponse. C'est ce
		// qui permet de lire la barre d'un coup d'œil sans relire chaque intitulé.
		$label = $active ? $options[($filters['organic'] === Reference::YES) ? 1 : 2][1] : s("Mode de production");

		return $this->getChip($label, $active ? 'is-active' : '', $options, s("Mode de production"), $url(['organic' => Reference::ALL]));

	}

	/**
	 * L'évolution : sur quelle durée on lit la variation affichée dans le tableau.
	 *
	 * Muet tant que FEATURE_QUOTATION_VARIATION est éteint : c'est ce drapeau qui
	 * masque la colonne « Variation », et un sélecteur qui règle la période d'un
	 * chiffre qu'on n'affiche pas est un bouton sans effet — le pire des états, parce
	 * qu'il se manipule sans qu'aucun retour ne dise qu'il ne s'est rien passé.
	 *
	 * Un filtre à part entière et non un réglage replié : il change la colonne que la
	 * page met le plus en avant, et le lecteur doit pouvoir dire de quoi parle le
	 * « ▼ 45 % » qu'il a sous les yeux sans ouvrir un menu pour le vérifier.
	 */
	public function getEvolutionChip(\structure\Structure $eStructure, array $filters): string {

		if(FEATURE_QUOTATION_VARIATION === FALSE) {
			return '';
		}

		$url = fn(array $changes) => self::url($eStructure, $filters, $changes);

		// Un mois ou un an : des relevés de prix se lisent à ces deux pas. La veille ne dit
		// rien d'un prix agricole — deux arrêtés consécutifs partagent l'essentiel de
		// leurs déclarations, l'écart y mesure le bruit du calcul, pas le marché.
		$options = [
			[$url(['days' => NULL]), s("Sur un mois"), $filters['days'] !== 365],
			[$url(['days' => 365]), s("Sur un an"), $filters['days'] === 365],
		];

		// « Sur un mois » est le défaut, mais ce n'est pas une valeur neutre : la
		// colonne affiche toujours une évolution, le jeton porte donc toujours sa
		// réponse. Poser la question serait mentir sur l'existence d'un état vide.
		$label = $options[($filters['days'] === 365) ? 1 : 0][1];

		return $this->getChip($label, 'is-active', $options, s("Évolution"));

	}

	/**
	 * La fiche d'une cotation.
	 *
	 * Sept lectures d'un même prix, dans l'ordre des questions qu'on se pose : ce
	 * qu'il vaut aujourd'hui, comment il a bougé dans l'année, comment les autres se
	 * répartissent autour, ce que change le bio, ce que change la région, à quelle
	 * autre cotation il ressemble, et le détail chiffré pour qui veut vérifier.
	 */
	public function getProduct(\structure\Structure $eStructure, Quotation $eQuotation, array $filters, string $date): string {

		// Les propriétés que la page garantit. Sans cette ligne, chacune se
		// lit en `?? défaut` — et un renommage incomplet ou un oubli côté page ne
		// lèverait rien : le graphique concerné disparaîtrait de la fiche, sans
		// erreur ni trace. C'est exactement la panne dont on sort ce matin, où un
		// garde-fou de saisie et une carte de groupe se sont tus pendant des jours.
		$eQuotation->expects([
			'bins', 'country', 'modes', 'months', 'offSeason', 'previous',
			'regions', 'scale', 'withinRetention', 'years',
		]);

		$chart = new ChartUi();

		$channel = ($filters['type'] === Reference::PRO) ? 'Pro' : 'Private';
		$result = $eQuotation['result'.$channel] ?? NULL;
		$own = $eQuotation['own'.$channel] ?? NULL;

		$previous = $eQuotation['previous'] ?? TRUE;
		$years = $eQuotation['years'] ?? [];

		// Les mêmes jetons que la liste, et pour la même raison : sans le circuit, le
		// prix affiché juste dessous ne veut rien dire. Sous le titre et non au-dessus :
		// ce qu'on regarde d'abord, c'est la cotation.
		$chips = $this->getTypeChip($eStructure, $filters);
		$chips .= $this->getAreaChip($eStructure, $filters);
		// Le mode de production comme sur la liste : la fiche montre un bloc « bio et
		// conventionnel », mais tout le reste — courbe, dispersion, régions — reste sur
		// « tous » tant qu'on ne peut pas le changer d'ici.
		$chips .= $this->getOrganicChip($eStructure, $filters);

		$h = \main\DesignUi::getChips($chips, class: 'quotation-product-bar');

		// Hors saison et sans prix au relevé du jour, la tête montre le dernier prix
		// publié, celui de la ligne repliée de la liste d'où l'on vient, et le relevé
		// qui l'a publié. Le relevé du jour seul ne disait rien de ce qu'on vient
		// chercher hors saison : à combien la cotation se vendait.
		$last = ($result === NULL and $eQuotation['offSeason']) ? ($eQuotation['last'] ?? NULL) : NULL;

		$h .= $this->getProductFigures($eStructure, $eQuotation, $result, $last, $channel, $filters, $date);

		// Ne pas être publiée **aujourd'hui** n'efface pas ce qui l'a été avant : le
		// seuil de publication porte sur un arrêté, pas sur la cotation. Une mâche qui
		// n'atteint pas le seuil en août garde son historique de mars, et c'est
		// justement ce qu'on vient chercher hors saison. Seuls les blocs qui lisent
		// l'arrêté du jour — dispersion, bio, régions — se taisent.
		if($result === NULL) {
			// La date est écrite en toutes lettres : sans elle, « à cette date » renvoie à
			// un arrêté que rien n'affiche plus dès que le prix du jour a disparu de la
			// tête de fiche, et le message paraît parler de la cotation en général.
			// Sous un dernier prix, la raison est la saison et non le seuil : la tête vient
			// de dire combien de producteurs l'ont publié. L'historique se voit juste
			// dessous, la phrase n'a pas à l'annoncer.
			$h .= '<div class="util-empty">'.(($last === NULL) ?
				s("Cette cotation n'est pas publiée sur cette zone au {date}, pas assez de fermes y ont déclaré un prix. L'historique ci-dessous reste consultable.", [
					'date' => \util\DateUi::numeric($date),
				]) :
				s("Le relevé du {date} tombe hors de la saison de cette cotation.", [
					'date' => \util\DateUi::numeric($date),
				])
			).'</div>';
		}

		// L'état de la fiche — comparaison, année précédente — vit dans l'URL et non
		// dans un état de page : c'est ce qui rend le lien partageable et le bouton
		// retour du navigateur juste.
		$state = ['quotation' => $eQuotation['id']];

		if($previous) {
			$state['previous'] = '1';
		}

		$scale = $eQuotation['scale'] ?? NULL;

		// Pas d'échelle, pas de courbe : le bloc n'aurait qu'un titre, une légende qui
		// ne légende rien et un lien de comparaison sans rien à comparer. Une cotation
		// récente les affichait sur toute la largeur pour dire qu'il n'y a rien à voir.
		if($scale !== NULL) {

			$h .= self::getBlock(
				s("L'évolution semaine par semaine"),
				$chart->getLegend($years['year'], $scale, $previous).
				'<a href="'.self::url($eStructure, $filters, ['previous' => $previous ? '0' : '1'] + $state).'" class="quotation-toggle">'.
					($previous ? s("Masquer {year}", ['year' => $years['year'] - 1]) : s("Comparer à {year}", ['year' => $years['year'] - 1])).
				'</a>',
				'<div class="quotation-chart">'.$chart->getYears($years, $scale, $previous).'</div>'.
				$chart->getClipped($scale['clipped']['previous'] ?? NULL, (string)($years['year'] - 1))
			);

		}

		if($result !== NULL) {

			// Les déclarations une à une ne sont gardées que quelques jours : sur un
			// arrêté ancien, le bloc ne s'affiche pas du tout. Un titre suivi d'une
			// phrase d'excuse occupait un écran entier pour dire qu'il n'y a rien à
			// voir — et il le disait sur toutes les dates du menu sauf une.
			// Les deux côte à côte au-dessus de 992px : ils répondent à la même question
			// — comment les prix se répartissent autour de la médiane — l'un par la
			// dispersion, l'autre par le mode de production. Empilés, il fallait faire
			// défiler pour passer de l'un à l'autre.
			$h .= '<div class="quotation-pair">';

				if($eQuotation['withinRetention'] ?? FALSE) {

					$h .= self::getBlock(
						s("Dispersion des prix pratiqués"),
						'',
						'<div class="quotation-chart">'.$chart->getDistribution($eQuotation['bins'] ?? NULL, $result, $own).'</div>'
					);

				}

				$h .= self::getBlock(s("Bio et conventionnel"), '', $chart->getOrganic($eQuotation['modes'] ?? []));

			$h .= '</div>';

		}

		$regions = $eQuotation['regions'] ?? [];

		if($result !== NULL and $regions !== []) {

			$country = $eQuotation['country'];
			$national = ($country === NULL) ? NULL : $country['price'];
			$published = count(array_filter($regions, fn($region) => $region['price'] !== NULL));

			$h .= self::getBlock(
				s("Par région"),
				'<div>'.s("{published} régions publiées sur {total}", [
					'published' => $published,
					'total' => count($regions)
				]).'</div>',
				// Le classement d'abord dans le balisage, la carte ensuite : au-dessus de
				// 992px la grille les met côte à côte, carte à droite ; en dessous, c'est
				// le classement qu'on veut lire en premier — il porte les chiffres, la
				// carte ne porte que leur géographie.
				'<div class="quotation-regions-pair">'.
					$chart->getRegions($regions, $country, $filters['area']).
					$chart->getMap($regions, $national, $filters['area']).
				'</div>'
			);

		}

		$months = $eQuotation['months'] ?? [];

		$h .= $this->getSection(
			s("Le détail chiffré"),
			$chart->getMonths($months['current'], $months['previous'], $months['year'])
		);

		return $h;

	}

	/**
	 * Les deux repères qu'on cherche en arrivant : où je suis, et où sont les autres.
	 *
	 * Le prix de référence ouvre la série, avec sa fourchette dessous : c'est la
	 * réponse, et le prix du producteur vient en regard.
	 */
	private function getProductFigures(\structure\Structure $eStructure, Quotation $eQuotation, ?array $result, ?array $last, string $channel, array $filters, string $date): string {

		$cards = [];
		$missing = FALSE;

		// « TTC / kg » et non « par kg TTC » : c'est la forme des champs de saisie, et
		// une même donnée écrite de deux façons dans le produit se relit deux fois.
		$unit = ' <small>'.(($filters['type'] === Reference::PRO) ? s("HT") : s("TTC")).' / '.encode($eQuotation['unit']['short'] ?? $eQuotation['unit']['singular']).'</small>';

		// Non publiée à cette date, la fiche garde quand même sa carte « Relevé » : elle
		// porte le sélecteur, et sans elle on ne pourrait plus revenir à un arrêté où la
		// cotation existe — la flèche de retour serait la seule issue.
		if($result !== NULL) {

			$own = $eQuotation['own'.$channel] ?? NULL;

			$deviation = ($own === NULL or ($result['price'] ?? 0) <= 0)
				? NULL
				: ($own - $result['price']) / $result['price'];

			$low = $result['min'] ?? NULL;
			$high = $result['max'] ?? NULL;

			$price = \util\TextUi::money($result['price'], precision: 2).$unit;

			// Même drapeau que la colonne du tableau : la variation se montre partout ou
			// nulle part, sinon l'écran de détail contredit la liste d'où l'on vient.
			if(FEATURE_QUOTATION_VARIATION !== FALSE) {
				$price .= ' '.new TableUi()->getChip($eQuotation['evolution'.$channel] ?? NULL);
			}

			// La fourchette sous le prix et non dans une carte à part : elle n'est pas une
			// troisième mesure, c'est la largeur de celle-là. Séparées, on lisait deux
			// chiffres sans voir que le second encadrait le premier.
			$interval = ($low === NULL or $high === NULL) ?
				'' :
				s("{low} – {high}", [
					'low' => \util\TextUi::money($low, precision: 2),
					'high' => \util\TextUi::money($high, precision: 2),
				]);

			$cards[] = [
				s("prix de référence"),
				$price,
				$interval,
			];

			if($own === NULL) {

				// Sans prix déclaré, la tuile reste mais change de nature : elle dit ce
				// qui manque et où le saisir. La supprimer ferait disparaître de l'écran
				// la seule chose que le producteur peut y faire, et laisserait la
				// fourchette seule sans le repère auquel elle sert à se comparer.
				$missing = TRUE;

				$cards[] = [
					s("Vous n'avez pas encore déclaré de prix sur cette cotation"),
					'<a href="'.QuotationUi::url($eStructure).'" class="btn btn-primary">'.s("Renseigner mon prix").'</a>',
					'',
				];

			} else {

				$cards[] = [
					s("votre prix"),
					\util\TextUi::money($own, precision: 2),
					// Le signe est porté à la main : TextUi::pc() n'en pose pas et rend du
					// markup, ce qui n'a pas sa place dans une phrase.
					($deviation === NULL) ?
						'' :
						s("{value} par rapport à la référence", [
							'value' => (($deviation >= 0) ? '+' : '-').\util\TextUi::number(abs($deviation) * 100, precision: 1).' %',
						]),
				];

			}

		} else if($last !== NULL) {

			// Sans « votre prix » : le prix déclaré est celui d'aujourd'hui, la référence
			// celle d'un autre relevé, et leur écart comparerait deux dates. Son relevé
			// en annotation et non en tuile : la date du relevé du jour est dans le
			// message qui suit, et deux dates au même poids ne disent pas laquelle compte.
			$cards[] = [
				s("dernier prix de référence"),
				\util\TextUi::money($last['price'], precision: 2).$unit,
				($last['n'] > 0) ?
					p("relevé du {date}, sur {value} producteur", "relevé du {date}, sur {value} producteurs", $last['n'], ['date' => \util\DateUi::numeric($last['date'])]) :
					s("relevé du {date}, d'après les ventes constatées", ['date' => \util\DateUi::numeric($last['date'])]),
			];

		}

		// La provenance dans sa propre tuile : la date et le nombre de structures ne
		// qualifient pas le seul prix de référence mais tout ce que la fiche montre,
		// graphiques compris. En note du prix, elle se lisait comme un détail de la
		// médiane. Sous un dernier prix, la tuile ne vient pas : le prix porte la date
		// de son propre relevé, et le message qui suit nomme le relevé du jour.
		if($last === NULL) {

			$cards[] = [
				s("relevé"),
				\util\DateUi::numeric($date),
				($result === NULL) ?
					'' :
					(($result['n'] > 0) ?
						p("sur {value} producteur", "sur {value} producteurs", $result['n']) :
						s("d'après les ventes constatées")),
			];

		}

		$figures = [];

		foreach($cards as $index => [$label, $value, $note]) {

			// La tuile du prix manquant porte son bouton à la place du chiffre : le
			// geste est la seule valeur que la tuile peut donner.
			if($missing and $index === 1) {
				$h = \main\DesignUi::getFigureQuick('<div>'.$value.'</div>', $label, tone: 'muted');
			} else {
				$h = \main\DesignUi::getFigure($value, $label, more: ($note === '') ? '' : '<div class="util-figure-variation">'.$note.'</div>');
			}

			$figures[] = $h;

		}

		// Le relevé seul, le dernier prix seul, ou le relevé avec le prix de référence
		// et celui du producteur.
		$layout = match(count($cards)) {
			1 => '',
			3 => '3',
		};

		return \main\DesignUi::getFigures($figures, layout: $layout);

	}

	/**
	 * L'identité de la cotation : ce qu'on regarde, et quand elle se récolte.
	 *
	 * Le prix n'est plus ici mais dans les cartes juste dessous, avec les deux autres
	 * chiffres auxquels il se compare — un prix seul en haut à droite se lisait comme
	 * un ornement du titre plutôt que comme la première des trois mesures.
	 *
	 * Le calendrier de saison n'y est plus non plus : depuis que la date se change
	 * dans la carte « Relevé », douze initiales dont une encadrée redisaient le mois
	 * de l'arrêté à deux endroits, sans jamais dire lequel des deux commande.
	 */
	public function getProductTitle(\structure\Structure $eStructure, Quotation $eQuotation, array $filters): string {

		return \main\DesignUi::getPageHeader(
			encode($eQuotation['name']),
			logo: $eQuotation['plant']->notEmpty() ? \plant\PlantUi::getVignette($eQuotation['plant'], '3rem') : '',
			// `quotation => NULL` explicitement : `url()` recopie la query string
			// courante, et sans cette annulation le retour repointait sur la fiche qu'on
			// vient de quitter, un lien qui ne fait rien.
			back: self::url($eStructure, $filters, ['quotation' => NULL]),
			settings: ($eStructure['consentData'] === TRUE) ? new SuggestionUi()->getActions($eStructure) : ''
		);

	}

	public static function getBlock(string $title, string $aside, string $body): string {

		$h = '<div class="util-card quotation-block">';

			$h .= '<div class="util-card-title quotation-block-head">';
				$h .= '<h3 class="font-xl">'.$title.'</h3>';
				$h .= $aside;
			$h .= '</div>';

			$h .= $body;

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le même bloc, sans la carte.
	 *
	 * Pour un corps qui porte déjà son propre châssis — un `table`, une `util-table` :
	 * ceux-là ont leur fond blanc, leur ombre et leur rayon, et les poser dans une
	 * carte donne un encadré dans un encadré, avec deux ombres qui se superposent le
	 * long du même bord.
	 */
	private function getSection(string $title, string $body): string {

		$h = '<div class="quotation-section">';

			$h .= '<div class="quotation-block-head">';
				$h .= '<h3 class="font-xl">'.$title.'</h3>';
			$h .= '</div>';

			$h .= $body;

		$h .= '</div>';

		return $h;

	}

	/**
	 * La synthèse en tête : de qui parle-t-on, et à quelle date.
	 */
	public function getSummary(int $respondents, \Collection $cQuotation, string $date, int $offSeason = 0): string {

		// Les publiées et non les listées : depuis que la liste part du référentiel,
		// elle porte aussi les cotations que la zone ne publie pas, et les compter
		// ferait annoncer un chiffre que la page dément trois lignes plus bas.
		$figures = [
			[\util\TextUi::number($respondents), s("producteurs"), ''],
			[\util\TextUi::number($cQuotation->count()), s("produits publiés"), ''],
			// S'efface sous 576 px, pour gagner un rang : des quatre chiffres, c'est le seul qui ne dit
			// ni de qui ni de quand parle la page
			[\util\TextUi::number($offSeason), s("produits hors saison"), 'hide-xs-down'],
			[\util\DateUi::numeric($date), s("relevé"), ''],
		];

		$items = [];

		foreach($figures as [$value, $label, $class]) {

			$items[] = \main\DesignUi::getFiguresLineItem($value, $label, class: $class);

		}

		return \main\DesignUi::getFiguresLine($items, 'mb-2');

	}


}
?>
